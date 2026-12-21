<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\ArkasAutofillProgress;
use App\Models\KodeKegiatan;
use App\Models\RekeningBelanja;
use App\Models\RkasPergeseran;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ArkasRkasAutofillService
{
    public const MODE_AWAL = 'awal';

    public const MODE_PERUBAHAN = 'perubahan';

    public const MODE_PERGESERAN = 'pergeseran';

    /** @var list<string> */
    public const SUPPORTED_VARIANTS = [
        VariantConfig::REGULER,
        VariantConfig::KINERJA,
        VariantConfig::SILPA,
        VariantConfig::KINERJA_SILPA,
    ];

    /** @var list<string> */
    public const SUPPORTED_MODES = [
        self::MODE_AWAL,
        self::MODE_PERUBAHAN,
        self::MODE_PERGESERAN,
    ];

    /** @var array<string, int> */
    private const MONTH_ORDER = [
        'januari' => 1,
        'februari' => 2,
        'maret' => 3,
        'april' => 4,
        'mei' => 5,
        'juni' => 6,
        'juli' => 7,
        'agustus' => 8,
        'september' => 9,
        'oktober' => 10,
        'november' => 11,
        'desember' => 12,
    ];

    /** @var array<int, string> */
    private const MONTH_LABELS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function __construct(
        private readonly RkasPergeseranService $pergeseranService
    ) {}

    /**
     * Daftar tahun anggaran, varian BOSP aktif (tanpa BOSDA), ketersediaan perubahan, dan sesi pergeseran.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        $hasPergeseranTable = Schema::hasTable('rkas_pergeserans');
        $penganggarans = [];
        $yearsMap = [];

        foreach (self::SUPPORTED_VARIANTS as $variant) {
            $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
            $rkasClass = VariantConfig::getModelClass('rkas', $variant);
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            $fk = VariantConfig::penganggaranFk($variant);

            if (! $penganggaranClass || ! $rkasClass) {
                continue;
            }

            $rows = $penganggaranClass::query()
                ->orderByDesc('tahun_anggaran')
                ->orderByDesc('id')
                ->get(['id', 'tahun_anggaran', 'pagu_anggaran']);

            foreach ($rows as $row) {
                $id = (int) $row->id;
                $tahun = (int) $row->tahun_anggaran;
                $hasRkasAwal = $rkasClass::query()->where($fk, $id)->exists();
                $supportsPerubahan = $rkasPerubahanClass !== null;
                $hasPerubahan = $supportsPerubahan && $rkasPerubahanClass::query()->where($fk, $id)->exists();

                $pergeserans = [];
                if ($hasPergeseranTable) {
                    $sessions = RkasPergeseran::query()
                        ->where('variant', $variant)
                        ->where('penganggaran_id', $id)
                        ->whereIn('status', array_merge(
                            [RkasPergeseran::STATUS_AKTIF],
                            RkasPergeseran::HISTORY_STATUSES
                        ))
                        ->orderByDesc('urutan')
                        ->orderByDesc('id')
                        ->get();

                    foreach ($sessions as $session) {
                        $pergeserans[] = [
                            'id' => (int) $session->id,
                            'scope' => (string) $session->scope,
                            'scope_label' => $session->scopeLabel(),
                            'urutan' => (int) $session->urutan,
                            'status' => (string) $session->status,
                            'catatan' => $session->catatan,
                            'started_at' => $session->started_at?->format('d/m/Y H:i'),
                            'submitted_at' => $session->submitted_at?->format('d/m/Y H:i'),
                            'approved_at' => $session->approved_at?->format('d/m/Y H:i'),
                        ];
                    }
                }

                $entry = [
                    'penganggaran_id' => $id,
                    'tahun_anggaran' => $tahun,
                    'variant' => $variant,
                    'variant_title' => VariantConfig::title($variant),
                    'pagu_anggaran' => round((float) ($row->pagu_anggaran ?? 0), 2),
                    'has_rkas_awal' => $hasRkasAwal,
                    'supports_perubahan' => $supportsPerubahan,
                    'has_perubahan' => $hasPerubahan,
                    'pergeserans' => $pergeserans,
                ];

                $penganggarans[] = $entry;
                $yearsMap[$tahun][] = $entry;
            }
        }

        krsort($yearsMap);

        $years = [];
        foreach ($yearsMap as $tahun => $entries) {
            $years[] = [
                'tahun_anggaran' => (int) $tahun,
                'variants' => $entries,
            ];
        }

        return [
            'supported_variants' => array_map(
                fn (string $v) => ['key' => $v, 'label' => VariantConfig::title($v)],
                self::SUPPORTED_VARIANTS
            ),
            'years' => $years,
            'penganggarans' => $penganggarans,
        ];
    }

    /**
     * Memvalidasi dan menyelesaikan konteks antrean (varian, penganggaran, mode, sesi pergeseran).
     *
     * @return array{penganggaran: mixed, normalized_pergeseran_id: int, session: ?RkasPergeseran, session_meta: ?array<string, mixed>, rkas_perubahan_class: ?string}
     */
    private function resolveQueueContext(string $variant, int $penganggaranId, string $mode, int $pergeseranId): array
    {
        $this->assertSupportedVariant($variant);
        $this->assertSupportedMode($mode);

        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        $penganggaran = $penganggaranClass::query()->find($penganggaranId);
        if (! $penganggaran) {
            throw ValidationException::withMessages([
                'penganggaran_id' => 'Data penganggaran tidak ditemukan untuk varian yang dipilih.',
            ]);
        }

        $normalizedPergeseranId = 0;
        $session = null;
        $sessionMeta = null;
        $rkasPerubahanClass = null;

        if ($mode === self::MODE_PERUBAHAN) {
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if (! $rkasPerubahanClass) {
                throw ValidationException::withMessages([
                    'mode' => "Varian '".VariantConfig::title($variant)."' tidak memiliki mode RKAS Perubahan.",
                ]);
            }
        } elseif ($mode === self::MODE_PERGESERAN) {
            if ($pergeseranId <= 0) {
                throw ValidationException::withMessages([
                    'pergeseran_id' => 'Parameter pergeseran_id wajib diisi untuk mode pergeseran.',
                ]);
            }

            $session = RkasPergeseran::query()
                ->where('id', $pergeseranId)
                ->where('variant', $variant)
                ->where('penganggaran_id', $penganggaranId)
                ->first();

            if (! $session) {
                throw ValidationException::withMessages([
                    'pergeseran_id' => 'Sesi pergeseran tidak ditemukan untuk penganggaran dan varian tersebut.',
                ]);
            }

            $normalizedPergeseranId = (int) $session->id;
            $sessionMeta = [
                'id' => (int) $session->id,
                'scope' => (string) $session->scope,
                'scope_label' => $session->scopeLabel(),
                'urutan' => (int) $session->urutan,
                'status' => (string) $session->status,
                'catatan' => $session->catatan,
            ];
        }

        return [
            'penganggaran' => $penganggaran,
            'normalized_pergeseran_id' => $normalizedPergeseranId,
            'session' => $session,
            'session_meta' => $sessionMeta,
            'rkas_perubahan_class' => $rkasPerubahanClass,
        ];
    }

    /**
     * Mengambil antrean RKAS terkelompok multi-bulan beserta status progres masing-masing item.
     *
     * @return array<string, mixed>
     */
    public function getQueue(string $variant, int $penganggaranId, string $mode, int $pergeseranId = 0): array
    {
        $context = $this->resolveQueueContext($variant, $penganggaranId, $mode, $pergeseranId);
        $penganggaran = $context['penganggaran'];
        $normalizedPergeseranId = $context['normalized_pergeseran_id'];
        $sessionMeta = $context['session_meta'];

        if ($mode === self::MODE_PERUBAHAN) {
            $items = $this->buildItemsFromModel($variant, $mode, (string) $context['rkas_perubahan_class'], $penganggaranId);
        } elseif ($mode === self::MODE_AWAL) {
            $rkasClass = (string) VariantConfig::getModelClass('rkas', $variant);
            $items = $this->buildItemsFromModel($variant, $mode, $rkasClass, $penganggaranId);
        } else {
            /** @var RkasPergeseran $session */
            $session = $context['session'];
            $items = $this->buildItemsFromPergeseran($variant, $session);
        }

        $progressRows = Schema::hasTable('arkas_autofill_progress')
            ? ArkasAutofillProgress::query()
                ->where('variant', $variant)
                ->where('penganggaran_id', $penganggaranId)
                ->where('mode', $mode)
                ->where('pergeseran_id', $normalizedPergeseranId)
                ->get()
                ->keyBy('item_key')
            : collect();

        $summary = [
            'total' => 0,
            'pending' => 0,
            'done' => 0,
            'skipped' => 0,
            'stale' => 0,
        ];

        $enrichedItems = [];
        foreach ($items as $item) {
            $record = $progressRows->get($item['item_key']);
            $progressStatus = 'pending';
            $markedAt = null;
            $deviceName = null;

            if ($record) {
                if (hash_equals((string) $record->item_fingerprint, (string) $item['item_fingerprint'])) {
                    $progressStatus = (string) $record->status;
                } else {
                    $progressStatus = 'stale';
                }
                $markedAt = $record->marked_at?->toIso8601String();
                $deviceName = $record->device_name;
            }

            $item['progress_status'] = $progressStatus;
            $item['progress_marked_at'] = $markedAt;
            $item['progress_device_name'] = $deviceName;

            $summary['total']++;
            if (array_key_exists($progressStatus, $summary)) {
                $summary[$progressStatus]++;
            }

            $enrichedItems[] = $item;
        }

        return [
            'meta' => [
                'variant' => $variant,
                'variant_title' => VariantConfig::title($variant),
                'penganggaran_id' => (int) $penganggaran->id,
                'tahun_anggaran' => (int) $penganggaran->tahun_anggaran,
                'pagu_anggaran' => round((float) ($penganggaran->pagu_anggaran ?? 0), 2),
                'mode' => $mode,
                'pergeseran_id' => $normalizedPergeseranId,
                'pergeseran' => $sessionMeta,
            ],
            'summary' => $summary,
            'items' => $enrichedItems,
        ];
    }

    /**
     * Menyimpan / menghapus status progres auto-fill untuk satu kartu antrean.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function saveProgress(array $payload): array
    {
        $variant = (string) $payload['variant'];
        $penganggaranId = (int) $payload['penganggaran_id'];
        $mode = (string) $payload['mode'];
        $pergeseranId = $mode === self::MODE_PERGESERAN ? (int) ($payload['pergeseran_id'] ?? 0) : 0;
        $itemKey = (string) $payload['item_key'];
        $itemFingerprint = (string) $payload['item_fingerprint'];
        $status = (string) $payload['status'];
        $deviceName = isset($payload['device_name']) && trim((string) $payload['device_name']) !== ''
            ? mb_substr(trim((string) $payload['device_name']), 0, 120)
            : null;

        $context = $this->resolveQueueContext($variant, $penganggaranId, $mode, $pergeseranId);
        $pergeseranId = $context['normalized_pergeseran_id'];

        if (! Schema::hasTable('arkas_autofill_progress')) {
            throw ValidationException::withMessages([
                'progress' => 'Tabel progres auto-fill belum dimigrasi. Jalankan php artisan migrate di server SIKAS.',
            ]);
        }

        $lookup = [
            'variant' => $variant,
            'penganggaran_id' => $penganggaranId,
            'mode' => $mode,
            'pergeseran_id' => $pergeseranId,
            'item_key' => $itemKey,
        ];

        if ($status === 'pending') {
            ArkasAutofillProgress::query()->where($lookup)->delete();
            $markedAt = null;
        } else {
            $record = ArkasAutofillProgress::query()->updateOrCreate(
                $lookup,
                [
                    'item_fingerprint' => $itemFingerprint,
                    'status' => $status,
                    'device_name' => $deviceName,
                    'marked_at' => now(),
                ]
            );
            $markedAt = $record->marked_at?->toIso8601String();
        }

        $queue = $this->getQueue($variant, $penganggaranId, $mode, $pergeseranId);

        return [
            'status' => 'ok',
            'item_key' => $itemKey,
            'progress_status' => $status,
            'progress_marked_at' => $markedAt,
            'summary' => $queue['summary'],
        ];
    }

    /**
     * Memuat JSON profil selector UI ARKAS 4 untuk dikirim ke Desktop Helper.
     *
     * @return array<string, mixed>
     */
    public function getProfile(?string $arkasVersion = null): array
    {
        $rawVersion = trim((string) ($arkasVersion ?? ''));
        if ($rawVersion === '' || str_contains($rawVersion, '..') || str_contains($rawVersion, '/') || str_contains($rawVersion, '\\')) {
            $version = '4.3.3';
        } else {
            $sanitized = trim((string) preg_replace('/[^A-Za-z0-9._-]/', '', $rawVersion), '.');
            $version = ($sanitized === '' || str_contains($sanitized, '..')) ? '4.3.3' : $sanitized;
        }

        $configuredPath = (string) config('arkas.helper_profile_path', storage_path('app/arkas_helper/profiles/arkas-4.3.3.json'));
        $candidates = [
            storage_path("app/arkas_helper/profiles/arkas-{$version}.json"),
            base_path("tools/sikas-arkas-helper/profiles/arkas-{$version}.json"),
            $configuredPath,
            base_path('tools/sikas-arkas-helper/profiles/arkas-4.3.3.json'),
        ];

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                $decoded = json_decode((string) file_get_contents($path), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return [
            'profile_version' => '2.3.0',
            'arkas_version' => '4.3.3',
            'updated_at' => '2026-12-22',
            'window' => [
                'title_contains' => ['ARKAS'],
                'process_name_contains' => ['arkas_desktop'],
                'exclude_process_contains' => ['sikas', 'helper'],
            ],
            'dialog_root' => [
                'automation_id' => 'dialog-content',
                'fallback_automation_id' => 'dialog-description',
            ],
            'form_guard' => [
                'expected_labels' => ['Kegiatan', 'Rekening Belanja', 'Uraian', 'Dianggarkan untuk Bulan'],
                'expected_automation_ids' => ['harga_satuan'],
            ],
            'forbidden_button_labels' => [
                'button-submit',
                'Simpan',
                'Masukkan ke Anggaran',
                'Hapus',
                'Ya, Hapus',
            ],
            'selectors' => [
                'kegiatan_input' => [
                    'control_type' => 'EditControl',
                    'name_contains' => ['Apa kegiatan yang ingin Anda anggarkan'],
                ],
                'rekening_input' => [
                    'control_type' => 'EditControl',
                    'name_contains' => ['Apa jenis rekening belanja'],
                ],
                'uraian_input' => [
                    'control_type' => 'EditControl',
                    'automation_id' => 'uraian',
                    'name_contains' => ['Apa detail barang atau jasanya', 'uraian'],
                    'strategy' => 'label_sibling',
                ],
                'harga_satuan_input' => [
                    'control_type' => 'EditControl',
                    'automation_id' => 'harga_satuan',
                ],
                'tambah_bulan_button' => [
                    'control_type' => 'TextControl',
                    'name_contains' => ['Tambah Bulan'],
                    'click_parent_if_text' => true,
                ],
                'bulan_select' => [
                    'control_type' => 'ButtonControl',
                    'automation_id_prefix' => 'headlessui-listbox-button-',
                ],
                'jumlah_input' => [
                    'control_type' => 'EditControl',
                    'automation_id_template' => 'anggaran_bulan.{index}.jumlah',
                ],
                'satuan_input' => [
                    'control_type' => 'EditControl',
                    'automation_id_template' => 'anggaran_bulan.{index}.satuan',
                ],
            ],
            'bku' => [
                'dialog_root' => [
                    'automation_id' => 'dialog-content',
                    'fallback_automation_id' => 'dialog-description',
                ],
                'forbidden_button_labels' => [
                    'button-submit',
                    'Simpan',
                    'Simpan Pembelanjaan',
                    'Hapus',
                    'Ya, Hapus',
                    'Tutup BKU',
                ],
                'stepper_labels' => [
                    '1' => 'Detail Transaksi',
                    '2' => 'Detail Barang/Jasa',
                    '3' => 'Perhitungan Pajak',
                ],
                'selectors' => [
                    'siplah_checkbox' => [
                        'control_type' => 'CheckBoxControl',
                        'name_contains' => ['checkbox-is-siplah'],
                    ],
                    'tanggal_transaksi_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'transactionDate',
                    ],
                    'jenis_transaksi_select' => [
                        'control_type' => 'ButtonControl',
                        'automation_id_prefix' => 'headlessui-listbox-button-',
                    ],
                    'nama_toko_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'storeName',
                    ],
                    'alamat_toko_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'storeAddress',
                    ],
                    'telepon_toko_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'storeTelephone',
                    ],
                    'npwp_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'storeNPWP',
                    ],
                    'nomor_nota_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'noNota',
                    ],
                    'tanggal_nota_input' => [
                        'control_type' => 'EditControl',
                        'automation_id' => 'shoppingDate',
                    ],
                    'kegiatan_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'kegiatanList.{index}.kegiatan',
                    ],
                    'rekening_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'kegiatanList.{index}.rekeningBelanja',
                    ],
                    'uraian_jumlah_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'kegiatanList.{keg_index}.uraianList.{index}.jumlah',
                    ],
                    'uraian_harga_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'kegiatanList.{keg_index}.uraianList.{index}.hargaSatuan',
                    ],
                    'tambah_kegiatan_btn' => [
                        'control_type' => 'TextControl',
                        'name_contains' => ['Tambah Kegiatan'],
                        'click_parent_if_text' => true,
                    ],
                    'step_action_button' => [
                        'control_type' => 'ButtonControl',
                        'name_contains' => ['button-submit'],
                    ],
                    'lapor_pajak_tanggal_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'ntpns.{index}.tanggalLapor',
                    ],
                    'lapor_pajak_ntpn_input' => [
                        'control_type' => 'EditControl',
                        'automation_id_template' => 'ntpns.{index}.ntpn',
                    ],
                    'lapor_pajak_tambah_btn' => [
                        'control_type' => 'TextControl',
                        'name_contains' => ['Tambah NTPN'],
                        'click_parent_if_text' => true,
                    ],
                ],
            ],
            'timings_ms' => [
                'normal' => [
                    'after_focus' => 120,
                    'after_type' => 300,
                    'dropdown_wait' => 2500,
                    'wait_enabled' => 3000,
                    'poll_interval' => 150,
                    'after_select' => 300,
                ],
                'slow' => [
                    'after_focus' => 250,
                    'after_type' => 500,
                    'dropdown_wait' => 5000,
                    'wait_enabled' => 6000,
                    'poll_interval' => 250,
                    'after_select' => 500,
                ],
            ],
        ];
    }

    /**
     * @param  class-string  $rkasModelClass
     * @return array<int, array<string, mixed>>
     */
    private function buildItemsFromModel(string $variant, string $mode, string $rkasModelClass, int $penganggaranId): array
    {
        $fk = VariantConfig::penganggaranFk($variant);

        $rows = $rkasModelClass::query()
            ->with(['kodeKegiatan', 'rekeningBelanja'])
            ->where($fk, $penganggaranId)
            ->orderBy('id')
            ->get();

        $normalized = $rows->map(function ($row): array {
            $kodeKegiatan = trim((string) ($row->kodeKegiatan?->kode ?? ''));
            $namaKegiatan = trim((string) ($row->kodeKegiatan?->uraian ?? $row->kodeKegiatan?->sub_program ?? $row->kodeKegiatan?->program ?? ''));
            $kodeRekening = trim((string) ($row->rekeningBelanja?->kode_rekening ?? ''));
            $namaRekening = trim((string) ($row->rekeningBelanja?->rincian_objek ?? ''));

            return [
                'id' => (int) $row->id,
                'kode_id' => (int) ($row->kode_id ?? 0),
                'kode_rekening_id' => (int) ($row->kode_rekening_id ?? 0),
                'kode_kegiatan' => $kodeKegiatan,
                'nama_kegiatan' => $namaKegiatan,
                'kode_rekening' => $kodeRekening,
                'nama_rekening' => $namaRekening,
                'uraian' => (string) ($row->uraian ?? ''),
                'uraian_arkas' => $row->uraian_arkas !== null && trim((string) $row->uraian_arkas) !== ''
                    ? trim((string) $row->uraian_arkas)
                    : null,
                'id_barang_arkas' => $row->id_barang_arkas !== null && trim((string) $row->id_barang_arkas) !== ''
                    ? trim((string) $row->id_barang_arkas)
                    : null,
                'harga_satuan' => (float) ($row->harga_satuan ?? 0),
                'satuan' => trim((string) ($row->satuan ?? '')),
                'bulan' => trim((string) ($row->bulan ?? '')),
                'jumlah' => (int) ($row->jumlah ?? 0),
            ];
        })->all();

        return $this->groupMultiMonthItems($variant, $mode, 0, 'add', $normalized);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildItemsFromPergeseran(string $variant, RkasPergeseran $session): array
    {
        $summary = is_array($session->changes_summary) ? $session->changes_summary : [];
        $hasStoredSummary = ! empty($summary['added']) || ! empty($summary['updated']) || ! empty($summary['deleted']);

        if ($session->status === RkasPergeseran::STATUS_AKTIF && ! $hasStoredSummary) {
            $baseline = is_array($session->baseline_items) ? $session->baseline_items : [];
            $current = $this->pergeseranService->captureItemsSnapshot($variant, (string) $session->scope, (int) $session->penganggaran_id);
            $diff = $this->computeLiveDiff($baseline, $current);
        } else {
            $diff = [
                'added' => is_array($summary['added'] ?? null) ? $summary['added'] : [],
                'updated' => is_array($summary['updated'] ?? null) ? $summary['updated'] : [],
                'deleted' => is_array($summary['deleted'] ?? null) ? $summary['deleted'] : [],
            ];
        }

        $kodeIds = [];
        $rekeningIds = [];

        $collectIds = function (array $row) use (&$kodeIds, &$rekeningIds): void {
            if (! empty($row['kode_id'])) {
                $kodeIds[] = (int) $row['kode_id'];
            }
            if (! empty($row['kode_rekening_id'])) {
                $rekeningIds[] = (int) $row['kode_rekening_id'];
            }
        };

        foreach ($diff['added'] as $row) {
            if (is_array($row)) {
                $collectIds($row);
            }
        }
        foreach ($diff['deleted'] as $row) {
            if (is_array($row)) {
                $collectIds($row);
            }
        }
        foreach ($diff['updated'] as $entry) {
            if (is_array($entry['before'] ?? null)) {
                $collectIds($entry['before']);
            }
            if (is_array($entry['after'] ?? null)) {
                $collectIds($entry['after']);
            }
        }

        $kodeMap = ! empty($kodeIds)
            ? KodeKegiatan::query()->whereIn('id', array_unique($kodeIds))->get()->keyBy('id')
            : collect();
        $rekeningMap = ! empty($rekeningIds)
            ? RekeningBelanja::query()->whereIn('id', array_unique($rekeningIds))->get()->keyBy('id')
            : collect();

        $pergeseranId = (int) $session->id;

        $addedNormalized = array_map(
            fn (array $row) => $this->normalizeSnapshotRow($row, $kodeMap, $rekeningMap),
            array_values(array_filter($diff['added'], 'is_array'))
        );
        $deletedNormalized = array_map(
            fn (array $row) => $this->normalizeSnapshotRow($row, $kodeMap, $rekeningMap),
            array_values(array_filter($diff['deleted'], 'is_array'))
        );

        $items = array_merge(
            $this->groupMultiMonthItems($variant, self::MODE_PERGESERAN, $pergeseranId, 'add', $addedNormalized),
            $this->buildUpdatedItems($variant, $pergeseranId, $diff['updated'], $kodeMap, $rekeningMap),
            $this->groupMultiMonthItems($variant, self::MODE_PERGESERAN, $pergeseranId, 'delete', $deletedNormalized)
        );

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function groupMultiMonthItems(
        string $variant,
        string $mode,
        int $pergeseranId,
        string $actionType,
        array $rows
    ): array {
        $groups = [];

        foreach ($rows as $row) {
            $uraianTarget = $row['uraian_arkas'] !== null && trim((string) $row['uraian_arkas']) !== ''
                ? trim((string) $row['uraian_arkas'])
                : trim((string) $row['uraian']);
            $normUraian = $this->normalizeText($uraianTarget);
            $hargaCents = (int) round(((float) $row['harga_satuan']) * 100);
            $normSatuan = $this->normalizeText((string) $row['satuan']);
            $kodeId = (int) $row['kode_id'];
            $kodeRekId = (int) $row['kode_rekening_id'];

            $groupKeyParts = [
                $variant,
                $mode,
                $pergeseranId,
                $actionType,
                $kodeId,
                $kodeRekId,
                $normUraian,
                $hargaCents,
                $normSatuan,
            ];
            $itemKey = hash('sha256', (string) json_encode($groupKeyParts));

            if (! isset($groups[$itemKey])) {
                $groups[$itemKey] = [
                    'item_key' => $itemKey,
                    'action_type' => $actionType,
                    'kode_kegiatan' => (string) $row['kode_kegiatan'],
                    'nama_kegiatan' => (string) $row['nama_kegiatan'],
                    'kode_rekening' => (string) $row['kode_rekening'],
                    'nama_rekening' => (string) $row['nama_rekening'],
                    'uraian' => (string) $row['uraian'],
                    'uraian_arkas' => $row['uraian_arkas'],
                    'id_barang_arkas' => $row['id_barang_arkas'],
                    'uraian_target' => $uraianTarget,
                    'harga_satuan' => round((float) $row['harga_satuan'], 2),
                    'harga_satuan_cents' => $hargaCents,
                    'satuan' => (string) $row['satuan'],
                    'norm_satuan' => $normSatuan,
                    'months' => [],
                    'row_ids' => [],
                ];
            }

            if ($groups[$itemKey]['id_barang_arkas'] === null && $row['id_barang_arkas'] !== null) {
                $groups[$itemKey]['id_barang_arkas'] = $row['id_barang_arkas'];
            }

            $monthInfo = $this->parseMonth((string) $row['bulan']);
            $monthKey = $monthInfo['num'].':'.$monthInfo['label'];
            if (! isset($groups[$itemKey]['months'][$monthKey])) {
                $groups[$itemKey]['months'][$monthKey] = [
                    'bulan' => $monthInfo['label'],
                    'bulan_num' => $monthInfo['num'],
                    'jumlah' => 0,
                ];
            }
            $groups[$itemKey]['months'][$monthKey]['jumlah'] += (int) $row['jumlah'];
            $groups[$itemKey]['row_ids'][] = (int) $row['id'];
        }

        $result = [];
        foreach ($groups as $group) {
            $months = array_values($group['months']);
            usort($months, fn (array $a, array $b) => $a['bulan_num'] <=> $b['bulan_num']);

            $alokasi = [];
            $totalVolume = 0;
            $totalAnggaran = 0.0;
            $canonicalMonths = [];

            foreach ($months as $m) {
                $subtotal = round($m['jumlah'] * $group['harga_satuan'], 2);
                $alokasi[] = [
                    'bulan' => $m['bulan'],
                    'bulan_num' => $m['bulan_num'],
                    'jumlah' => $m['jumlah'],
                    'subtotal' => $subtotal,
                ];
                $canonicalMonths[] = [$m['bulan_num'], $m['jumlah']];
                $totalVolume += $m['jumlah'];
                $totalAnggaran += $subtotal;
            }

            $fingerprint = hash('sha256', (string) json_encode([
                $group['kode_kegiatan'],
                $group['kode_rekening'],
                $group['uraian_target'],
                $group['id_barang_arkas'],
                $group['harga_satuan_cents'],
                $group['norm_satuan'],
                $canonicalMonths,
            ]));

            $rowIds = array_values(array_unique($group['row_ids']));
            sort($rowIds);

            $result[] = [
                'item_key' => $group['item_key'],
                'item_fingerprint' => $fingerprint,
                'action_type' => $group['action_type'],
                'kode_kegiatan' => $group['kode_kegiatan'],
                'nama_kegiatan' => $group['nama_kegiatan'],
                'kode_rekening' => $group['kode_rekening'],
                'nama_rekening' => $group['nama_rekening'],
                'uraian' => $group['uraian'],
                'uraian_arkas' => $group['uraian_arkas'],
                'id_barang_arkas' => $group['id_barang_arkas'],
                'harga_satuan' => $group['harga_satuan'],
                'satuan' => $group['satuan'],
                'alokasi_bulanan' => $alokasi,
                'total_volume' => $totalVolume,
                'total_anggaran' => round($totalAnggaran, 2),
                'row_ids' => $rowIds,
                'before' => null,
                'after' => null,
            ];
        }

        usort($result, function (array $a, array $b): int {
            $cmp = strcmp($a['kode_kegiatan'], $b['kode_kegiatan']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp($a['kode_rekening'], $b['kode_rekening']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(
                $a['uraian_arkas'] ?? $a['uraian'],
                $b['uraian_arkas'] ?? $b['uraian']
            );
        });

        return $result;
    }

    /**
     * @param  array<int, mixed>  $updatedEntries
     * @param  Collection<int, KodeKegiatan>  $kodeMap
     * @param  Collection<int, RekeningBelanja>  $rekeningMap
     * @return array<int, array<string, mixed>>
     */
    private function buildUpdatedItems(
        string $variant,
        int $pergeseranId,
        array $updatedEntries,
        Collection $kodeMap,
        Collection $rekeningMap
    ): array {
        $items = [];

        foreach ($updatedEntries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $beforeRaw = is_array($entry['before'] ?? null) ? $entry['before'] : null;
            $afterRaw = is_array($entry['after'] ?? null) ? $entry['after'] : null;
            if (! $beforeRaw || ! $afterRaw) {
                continue;
            }

            $before = $this->normalizeSnapshotRow($beforeRaw, $kodeMap, $rekeningMap);
            $after = $this->normalizeSnapshotRow($afterRaw, $kodeMap, $rekeningMap);
            $rowId = (int) ($entry['id'] ?? $after['id'] ?? 0);

            $monthInfo = $this->parseMonth((string) $after['bulan']);
            $subtotal = round($after['jumlah'] * $after['harga_satuan'], 2);
            $uraianTarget = $after['uraian_arkas'] !== null && trim((string) $after['uraian_arkas']) !== ''
                ? trim((string) $after['uraian_arkas'])
                : trim((string) $after['uraian']);

            $itemKey = hash('sha256', (string) json_encode([
                $variant,
                self::MODE_PERGESERAN,
                $pergeseranId,
                'update',
                $rowId,
            ]));

            $fingerprint = hash('sha256', (string) json_encode([
                'update',
                $before['kode_kegiatan'],
                $before['kode_rekening'],
                $before['uraian_arkas'] ?? $before['uraian'],
                $before['bulan'],
                $before['jumlah'],
                (int) round($before['harga_satuan'] * 100),
                $after['kode_kegiatan'],
                $after['kode_rekening'],
                $uraianTarget,
                $after['id_barang_arkas'],
                $monthInfo['num'],
                $after['jumlah'],
                $this->normalizeText($after['satuan']),
                (int) round($after['harga_satuan'] * 100),
            ]));

            $items[] = [
                'item_key' => $itemKey,
                'item_fingerprint' => $fingerprint,
                'action_type' => 'update',
                'kode_kegiatan' => $after['kode_kegiatan'],
                'nama_kegiatan' => $after['nama_kegiatan'],
                'kode_rekening' => $after['kode_rekening'],
                'nama_rekening' => $after['nama_rekening'],
                'uraian' => $after['uraian'],
                'uraian_arkas' => $after['uraian_arkas'],
                'id_barang_arkas' => $after['id_barang_arkas'],
                'harga_satuan' => round($after['harga_satuan'], 2),
                'satuan' => $after['satuan'],
                'alokasi_bulanan' => [
                    [
                        'bulan' => $monthInfo['label'],
                        'bulan_num' => $monthInfo['num'],
                        'jumlah' => $after['jumlah'],
                        'subtotal' => $subtotal,
                    ],
                ],
                'total_volume' => $after['jumlah'],
                'total_anggaran' => $subtotal,
                'row_ids' => $rowId > 0 ? [$rowId] : [],
                'before' => [
                    'kode_kegiatan' => $before['kode_kegiatan'],
                    'nama_kegiatan' => $before['nama_kegiatan'],
                    'kode_rekening' => $before['kode_rekening'],
                    'nama_rekening' => $before['nama_rekening'],
                    'uraian' => $before['uraian'],
                    'uraian_arkas' => $before['uraian_arkas'],
                    'bulan' => $this->parseMonth((string) $before['bulan'])['label'],
                    'jumlah' => $before['jumlah'],
                    'satuan' => $before['satuan'],
                    'harga_satuan' => round($before['harga_satuan'], 2),
                    'total' => round($before['jumlah'] * $before['harga_satuan'], 2),
                ],
                'after' => [
                    'kode_kegiatan' => $after['kode_kegiatan'],
                    'nama_kegiatan' => $after['nama_kegiatan'],
                    'kode_rekening' => $after['kode_rekening'],
                    'nama_rekening' => $after['nama_rekening'],
                    'uraian' => $after['uraian'],
                    'uraian_arkas' => $after['uraian_arkas'],
                    'bulan' => $monthInfo['label'],
                    'jumlah' => $after['jumlah'],
                    'satuan' => $after['satuan'],
                    'harga_satuan' => round($after['harga_satuan'], 2),
                    'total' => $subtotal,
                ],
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, KodeKegiatan>  $kodeMap
     * @param  Collection<int, RekeningBelanja>  $rekeningMap
     * @return array<string, mixed>
     */
    private function normalizeSnapshotRow(array $row, Collection $kodeMap, Collection $rekeningMap): array
    {
        $kodeId = (int) ($row['kode_id'] ?? 0);
        $rekeningId = (int) ($row['kode_rekening_id'] ?? 0);
        $kodeModel = $kodeId > 0 ? $kodeMap->get($kodeId) : null;
        $rekeningModel = $rekeningId > 0 ? $rekeningMap->get($rekeningId) : null;

        [$fallbackKodeKeg, $fallbackNamaKeg] = $this->splitLabel((string) ($row['kegiatan_label'] ?? ''));
        [$fallbackKodeRek, $fallbackNamaRek] = $this->splitLabel((string) ($row['rekening_nama'] ?? ''));

        $kodeKegiatan = $kodeModel ? trim((string) $kodeModel->kode) : $fallbackKodeKeg;
        $namaKegiatan = $kodeModel
            ? trim((string) ($kodeModel->uraian ?? $kodeModel->sub_program ?? $kodeModel->program ?? ''))
            : $fallbackNamaKeg;
        $kodeRekening = $rekeningModel
            ? trim((string) $rekeningModel->kode_rekening)
            : (trim((string) ($row['kode_rekening'] ?? '')) ?: $fallbackKodeRek);
        $namaRekening = $rekeningModel
            ? trim((string) ($rekeningModel->rincian_objek ?? ''))
            : $fallbackNamaRek;

        $uraianArkas = isset($row['uraian_arkas']) && trim((string) $row['uraian_arkas']) !== ''
            ? trim((string) $row['uraian_arkas'])
            : null;
        $idBarangArkas = isset($row['id_barang_arkas']) && trim((string) $row['id_barang_arkas']) !== ''
            ? trim((string) $row['id_barang_arkas'])
            : null;

        return [
            'id' => (int) ($row['id'] ?? 0),
            'kode_id' => $kodeId,
            'kode_rekening_id' => $rekeningId,
            'kode_kegiatan' => $kodeKegiatan,
            'nama_kegiatan' => $namaKegiatan,
            'kode_rekening' => $kodeRekening,
            'nama_rekening' => $namaRekening,
            'uraian' => (string) ($row['uraian'] ?? ''),
            'uraian_arkas' => $uraianArkas,
            'id_barang_arkas' => $idBarangArkas,
            'harga_satuan' => (float) ($row['harga_satuan'] ?? 0),
            'satuan' => trim((string) ($row['satuan'] ?? '')),
            'bulan' => trim((string) ($row['bulan'] ?? '')),
            'jumlah' => (int) ($row['jumlah'] ?? 0),
        ];
    }

    /**
     * Live diff untuk sesi pergeseran yang masih berstatus 'aktif'.
     *
     * @param  array<int, array<string, mixed>>  $baselineItems
     * @param  array<int, array<string, mixed>>  $currentItems
     * @return array{added: array<int, array<string, mixed>>, updated: array<int, array<string, mixed>>, deleted: array<int, array<string, mixed>>}
     */
    private function computeLiveDiff(array $baselineItems, array $currentItems): array
    {
        $baseById = [];
        foreach ($baselineItems as $item) {
            if (is_array($item) && isset($item['id'])) {
                $baseById[(int) $item['id']] = $item;
            }
        }

        $currById = [];
        foreach ($currentItems as $item) {
            if (is_array($item) && isset($item['id'])) {
                $currById[(int) $item['id']] = $item;
            }
        }

        $added = [];
        $updated = [];
        $deleted = [];

        foreach ($currById as $id => $curr) {
            if (! isset($baseById[$id])) {
                $added[] = $curr;

                continue;
            }

            $base = $baseById[$id];
            $changed = (int) ($base['kode_id'] ?? 0) !== (int) ($curr['kode_id'] ?? 0)
                || (int) ($base['kode_rekening_id'] ?? 0) !== (int) ($curr['kode_rekening_id'] ?? 0)
                || (string) ($base['uraian'] ?? '') !== (string) ($curr['uraian'] ?? '')
                || (string) ($base['uraian_arkas'] ?? '') !== (string) ($curr['uraian_arkas'] ?? '')
                || (string) ($base['bulan'] ?? '') !== (string) ($curr['bulan'] ?? '')
                || (int) ($base['jumlah'] ?? 0) !== (int) ($curr['jumlah'] ?? 0)
                || (string) ($base['satuan'] ?? '') !== (string) ($curr['satuan'] ?? '')
                || abs((float) ($base['harga_satuan'] ?? 0) - (float) ($curr['harga_satuan'] ?? 0)) >= 0.01;

            if ($changed) {
                $updated[] = [
                    'id' => $id,
                    'before' => $base,
                    'after' => $curr,
                ];
            }
        }

        foreach ($baseById as $id => $base) {
            if (! isset($currById[$id])) {
                $deleted[] = $base;
            }
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'deleted' => $deleted,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitLabel(string $label): array
    {
        $trimmed = trim($label);
        if ($trimmed === '' || $trimmed === '-') {
            return ['', ''];
        }

        $parts = explode(' - ', $trimmed, 2);

        return [trim($parts[0]), isset($parts[1]) ? trim($parts[1]) : ''];
    }

    private function normalizeText(string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($collapsed);
    }

    /**
     * @return array{num: int, label: string}
     */
    private function parseMonth(string $bulan): array
    {
        $norm = mb_strtolower(trim($bulan));
        if (isset(self::MONTH_ORDER[$norm])) {
            $num = self::MONTH_ORDER[$norm];

            return ['num' => $num, 'label' => self::MONTH_LABELS[$num]];
        }

        foreach (self::MONTH_ORDER as $name => $num) {
            if ($norm !== '' && str_starts_with($norm, substr($name, 0, 3))) {
                return ['num' => $num, 'label' => self::MONTH_LABELS[$num]];
            }
        }

        return ['num' => 99, 'label' => trim($bulan) !== '' ? trim($bulan) : '-'];
    }

    private function assertSupportedVariant(string $variant): void
    {
        if (! in_array($variant, self::SUPPORTED_VARIANTS, true)) {
            throw ValidationException::withMessages([
                'variant' => "Varian '{$variant}' tidak didukung untuk auto-fill ARKAS.",
            ]);
        }
    }

    private function assertSupportedMode(string $mode): void
    {
        if (! in_array($mode, self::SUPPORTED_MODES, true)) {
            throw ValidationException::withMessages([
                'mode' => "Mode '{$mode}' tidak didukung. Gunakan: awal, perubahan, atau pergeseran.",
            ]);
        }
    }
}
