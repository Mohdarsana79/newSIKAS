<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\ArkasBkuAutofillProgress;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ArkasBkuAutofillService
{
    public const SUPPORTED_VARIANTS = [
        VariantConfig::REGULER,
        VariantConfig::KINERJA,
        VariantConfig::SILPA,
        VariantConfig::KINERJA_SILPA,
    ];

    public const ENTRY_TYPES = [
        'penerimaan',
        'penarikan',
        'setor',
        'belanja',
        'lapor_pajak',
        'bunga',
    ];

    public const MONTH_NAMES = [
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

    /**
     * Daftar varian BOSP, tahun anggaran, dan ringkasan bulan yang memiliki transaksi BKU.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        $supportedVariants = array_map(
            static fn (string $variant): array => [
                'key' => $variant,
                'title' => VariantConfig::title($variant),
            ],
            self::SUPPORTED_VARIANTS
        );

        $years = [];
        $penganggarans = [];

        foreach (self::SUPPORTED_VARIANTS as $variant) {
            $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
            if (! $penganggaranClass) {
                continue;
            }

            $rows = $penganggaranClass::query()
                ->orderByDesc('tahun_anggaran')
                ->orderByDesc('id')
                ->get();

            foreach ($rows as $row) {
                $tahun = (int) $row->tahun_anggaran;
                $years[$tahun] = $tahun;

                $monthStats = $this->summarizeMonths($variant, (int) $row->id);
                $penganggarans[] = [
                    'variant' => $variant,
                    'variant_title' => VariantConfig::title($variant),
                    'penganggaran_id' => (int) $row->id,
                    'tahun_anggaran' => $tahun,
                    'pagu_anggaran' => round((float) ($row->pagu_anggaran ?? 0), 2),
                    'months' => $monthStats,
                    'available_months' => array_column($monthStats, 'bulan'),
                ];
            }
        }

        rsort($years);

        return [
            'supported_variants' => $supportedVariants,
            'years' => array_values($years),
            'penganggarans' => $penganggarans,
        ];
    }

    /**
     * Mengambil antrean BKU kronologis untuk 1 bulan beserta status progres masing-masing kartu.
     *
     * @return array<string, mixed>
     */
    public function getQueue(string $variant, int $penganggaranId, int $bulan): array
    {
        $context = $this->resolveBkuContext($variant, $penganggaranId, $bulan);
        $penganggaran = $context['penganggaran'];

        $items = $this->collectMonthlyItems($variant, $penganggaranId, $bulan);

        usort($items, static function (array $a, array $b): int {
            return ($a['tanggal'] <=> $b['tanggal'])
                ?: ($a['sort_priority'] <=> $b['sort_priority'])
                ?: ($a['record_id'] <=> $b['record_id']);
        });

        $progressRows = Schema::hasTable('arkas_bku_autofill_progress')
            ? ArkasBkuAutofillProgress::query()
                ->where('variant', $variant)
                ->where('penganggaran_id', $penganggaranId)
                ->where('bulan', $bulan)
                ->get()
                ->keyBy('item_key')
            : collect();

        $summary = [
            'total' => 0,
            'pending' => 0,
            'done' => 0,
            'skipped' => 0,
            'stale' => 0,
            'belanja_total' => 0,
            'lapor_pajak_total' => 0,
            'kas_total' => 0,
        ];

        $enriched = [];
        foreach ($items as $item) {
            $record = $progressRows->get($item['item_key']);
            $progressStatus = ArkasBkuAutofillProgress::STATUS_PENDING;
            $markedAt = null;
            $deviceName = null;

            if ($record) {
                if (hash_equals((string) $record->item_fingerprint, (string) $item['item_fingerprint'])) {
                    $progressStatus = (string) $record->status;
                } else {
                    $progressStatus = ArkasBkuAutofillProgress::STATUS_STALE;
                }
                $markedAt = $record->marked_at?->toIso8601String();
                $deviceName = $record->device_name;
            }

            $item['progress_status'] = $progressStatus;
            $item['progress_marked_at'] = $markedAt;
            $item['progress_device_name'] = $deviceName;

            $summary['total']++;
            if ($item['entry_type'] === 'belanja') {
                $summary['belanja_total']++;
            } else {
                $summary['kas_total']++;
                if ($item['entry_type'] === 'lapor_pajak') {
                    $summary['lapor_pajak_total']++;
                }
            }
            if (array_key_exists($progressStatus, $summary)) {
                $summary[$progressStatus]++;
            }

            $enriched[] = $item;
        }

        return [
            'meta' => [
                'variant' => $variant,
                'variant_title' => VariantConfig::title($variant),
                'penganggaran_id' => (int) $penganggaran->id,
                'tahun_anggaran' => (int) $penganggaran->tahun_anggaran,
                'bulan' => $bulan,
                'bulan_label' => self::MONTH_NAMES[$bulan] ?? (string) $bulan,
            ],
            'summary' => $summary,
            'items' => $enriched,
        ];
    }

    /**
     * Menyimpan / menghapus status progres auto-fill BKU untuk 1 kartu antrean.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function saveProgress(array $payload): array
    {
        $variant = (string) $payload['variant'];
        $penganggaranId = (int) $payload['penganggaran_id'];
        $bulan = (int) $payload['bulan'];
        $itemKey = (string) $payload['item_key'];
        $itemFingerprint = (string) $payload['item_fingerprint'];
        $status = (string) $payload['status'];
        $deviceName = isset($payload['device_name']) && trim((string) $payload['device_name']) !== ''
            ? mb_substr(trim((string) $payload['device_name']), 0, 120)
            : null;

        $this->resolveBkuContext($variant, $penganggaranId, $bulan);

        if (! Schema::hasTable('arkas_bku_autofill_progress')) {
            throw ValidationException::withMessages([
                'progress' => 'Tabel progres auto-fill BKU belum dimigrasi. Jalankan php artisan migrate di server SIKAS.',
            ]);
        }

        $lookup = [
            'variant' => $variant,
            'penganggaran_id' => $penganggaranId,
            'bulan' => $bulan,
            'item_key' => $itemKey,
        ];

        if ($status === ArkasBkuAutofillProgress::STATUS_PENDING) {
            ArkasBkuAutofillProgress::query()->where($lookup)->delete();
            $markedAt = null;
        } else {
            $record = ArkasBkuAutofillProgress::query()->updateOrCreate(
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

        $queue = $this->getQueue($variant, $penganggaranId, $bulan);

        return [
            'status' => 'ok',
            'item_key' => $itemKey,
            'progress_status' => $status,
            'progress_marked_at' => $markedAt,
            'summary' => $queue['summary'],
        ];
    }

    /**
     * Memvalidasi varian BOSP, bulan (1-12), dan keberadaan data penganggaran.
     *
     * @return array{penganggaran: mixed}
     */
    private function resolveBkuContext(string $variant, int $penganggaranId, int $bulan): array
    {
        if (! in_array($variant, self::SUPPORTED_VARIANTS, true)) {
            throw ValidationException::withMessages([
                'variant' => "Varian '{$variant}' tidak didukung untuk Auto-Fill BKU ARKAS.",
            ]);
        }

        if ($bulan < 1 || $bulan > 12) {
            throw ValidationException::withMessages([
                'bulan' => 'Parameter bulan harus di antara 1 sampai 12.',
            ]);
        }

        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        $penganggaran = $penganggaranClass::query()->find($penganggaranId);
        if (! $penganggaran) {
            throw ValidationException::withMessages([
                'penganggaran_id' => 'Data penganggaran tidak ditemukan untuk varian yang dipilih.',
            ]);
        }

        return ['penganggaran' => $penganggaran];
    }

    /**
     * Ringkasan jumlah transaksi per bulan (1..12) untuk dropdown Bulan pada Helper.
     *
     * @return array<int, array<string, mixed>>
     */
    private function summarizeMonths(string $variant, int $penganggaranId): array
    {
        $fk = VariantConfig::penganggaranFk($variant);
        $stats = [];
        for ($m = 1; $m <= 12; $m++) {
            $stats[$m] = [
                'bulan' => $m,
                'label' => self::MONTH_NAMES[$m],
                'belanja_count' => 0,
                'kas_count' => 0,
                'total_count' => 0,
                'total_belanja' => 0.0,
            ];
        }

        $penerimaanClass = VariantConfig::getModelClass('penerimaan_dana', $variant);
        if ($penerimaanClass) {
            foreach ($penerimaanClass::query()->where($fk, $penganggaranId)->get(['tanggal_terima']) as $r) {
                $m = $this->extractMonth($r->tanggal_terima);
                if ($m !== null) {
                    $stats[$m]['kas_count']++;
                }
            }
        }

        $penarikanClass = VariantConfig::getModelClass('penarikan_tunai', $variant);
        if ($penarikanClass) {
            foreach ($penarikanClass::query()->where($fk, $penganggaranId)->get(['tanggal_penarikan']) as $r) {
                $m = $this->extractMonth($r->tanggal_penarikan);
                if ($m !== null) {
                    $stats[$m]['kas_count']++;
                }
            }
        }

        $setorClass = VariantConfig::getModelClass('setor_tunai', $variant);
        if ($setorClass) {
            foreach ($setorClass::query()->where($fk, $penganggaranId)->get(['tanggal_setor']) as $r) {
                $m = $this->extractMonth($r->tanggal_setor);
                if ($m !== null) {
                    $stats[$m]['kas_count']++;
                }
            }
        }

        $bkuClass = VariantConfig::getModelClass('bku', $variant);
        if ($bkuClass) {
            $rows = $bkuClass::query()
                ->where($fk, $penganggaranId)
                ->get([
                    'tanggal_transaksi',
                    'tanggal_lapor',
                    'ntpn',
                    'tanggal_lapor_pajak_daerah',
                    'nomor_bukti_lapor_pajak_daerah',
                    'pajak',
                    'pajak_daerah',
                    'is_bunga_record',
                    'dibelanjakan',
                    'total_pajak',
                    'total_pajak_daerah',
                ]);

            foreach ($rows as $r) {
                if ((bool) $r->is_bunga_record) {
                    $m = $this->extractMonth($r->tanggal_transaksi);
                    if ($m !== null) {
                        $stats[$m]['kas_count']++;
                    }

                    continue;
                }

                $mTx = $this->extractMonth($r->tanggal_transaksi);
                if ($mTx !== null) {
                    $stats[$mTx]['belanja_count']++;
                    $stats[$mTx]['total_belanja'] += (float) ($r->dibelanjakan ?? 0);

                    $totalTax = (float) ($r->total_pajak ?? 0) + (float) ($r->total_pajak_daerah ?? 0);
                    if ($totalTax > 0 && $this->buildNtpnEntries($r) !== []) {
                        $stats[$mTx]['kas_count']++;
                    }
                }
            }
        }

        $result = [];
        foreach ($stats as $entry) {
            $entry['total_count'] = $entry['belanja_count'] + $entry['kas_count'];
            $entry['total_belanja'] = round($entry['total_belanja'], 2);
            if ($entry['total_count'] > 0) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /**
     * Mengumpulkan seluruh transaksi BKU (6 jenis) khusus pada bulan tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    private function collectMonthlyItems(string $variant, int $penganggaranId, int $bulan): array
    {
        $fk = VariantConfig::penganggaranFk($variant);
        $items = [];

        // 1. Penerimaan Dana
        $penerimaanClass = VariantConfig::getModelClass('penerimaan_dana', $variant);
        if ($penerimaanClass) {
            $rows = $penerimaanClass::query()->where($fk, $penganggaranId)->orderBy('id')->get();
            foreach ($rows as $row) {
                if ($this->extractMonth($row->tanggal_terima) !== $bulan) {
                    continue;
                }
                $dateStr = $this->formatIsoDate($row->tanggal_terima);
                $nominal = round((float) ($row->jumlah_dana ?? 0), 2);
                $uraian = trim((string) ($row->sumber_dana ?: 'Penerimaan Dana BOSP'));
                $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, [
                    'entry_type' => 'penerimaan',
                    'sort_priority' => 1,
                    'can_autofill' => false,
                    'record_id' => (int) $row->id,
                    'tanggal' => $dateStr,
                    'tanggal_label' => $this->formatDateLabel($dateStr),
                    'uraian' => $uraian,
                    'uraian_arkas' => $uraian,
                    'nominal' => $nominal,
                    'sumber_dana' => (string) ($row->sumber_dana ?? ''),
                    'is_dana_lainnya' => (bool) ($row->is_dana_lainnya ?? false),
                ], [
                    'tanggal' => $dateStr,
                    'uraian' => $uraian,
                    'nominal' => $nominal,
                ]);
            }
        }

        // 2. Tarik Tunai
        $penarikanClass = VariantConfig::getModelClass('penarikan_tunai', $variant);
        if ($penarikanClass) {
            $rows = $penarikanClass::query()->where($fk, $penganggaranId)->orderBy('id')->get();
            foreach ($rows as $row) {
                if ($this->extractMonth($row->tanggal_penarikan) !== $bulan) {
                    continue;
                }
                $dateStr = $this->formatIsoDate($row->tanggal_penarikan);
                $nominal = round((float) ($row->jumlah_penarikan ?? 0), 2);
                $uraian = 'Tarik Tunai dari Bank';
                $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, [
                    'entry_type' => 'penarikan',
                    'sort_priority' => 2,
                    'can_autofill' => false,
                    'record_id' => (int) $row->id,
                    'tanggal' => $dateStr,
                    'tanggal_label' => $this->formatDateLabel($dateStr),
                    'uraian' => $uraian,
                    'uraian_arkas' => $uraian,
                    'nominal' => $nominal,
                ], [
                    'tanggal' => $dateStr,
                    'nominal' => $nominal,
                ]);
            }
        }

        // 3. Setor Tunai
        $setorClass = VariantConfig::getModelClass('setor_tunai', $variant);
        if ($setorClass) {
            $rows = $setorClass::query()->where($fk, $penganggaranId)->orderBy('id')->get();
            foreach ($rows as $row) {
                if ($this->extractMonth($row->tanggal_setor) !== $bulan) {
                    continue;
                }
                $dateStr = $this->formatIsoDate($row->tanggal_setor);
                $nominal = round((float) ($row->jumlah_setor ?? 0), 2);
                $uraian = 'Setor Tunai ke Bank';
                $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, [
                    'entry_type' => 'setor',
                    'sort_priority' => 3,
                    'can_autofill' => false,
                    'record_id' => (int) $row->id,
                    'tanggal' => $dateStr,
                    'tanggal_label' => $this->formatDateLabel($dateStr),
                    'uraian' => $uraian,
                    'uraian_arkas' => $uraian,
                    'nominal' => $nominal,
                ], [
                    'tanggal' => $dateStr,
                    'nominal' => $nominal,
                ]);
            }
        }

        // 4. Belanja, 5. Lapor Pajak (NTPN), 6. Bunga Bank
        $bkuClass = VariantConfig::getModelClass('bku', $variant);
        if ($bkuClass) {
            $rows = $bkuClass::query()
                ->with(['kodeKegiatan', 'rekeningBelanja', 'uraianDetails.kodeKegiatan', 'uraianDetails.rekeningBelanja'])
                ->where($fk, $penganggaranId)
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                if ((bool) $row->is_bunga_record) {
                    if ($this->extractMonth($row->tanggal_transaksi) !== $bulan) {
                        continue;
                    }
                    $dateStr = $this->formatIsoDate($row->tanggal_transaksi);
                    $bunga = round((float) ($row->bunga_bank ?? 0), 2);
                    $pajakBunga = round((float) ($row->pajak_bunga_bank ?? 0), 2);
                    $uraian = trim((string) ($row->uraian ?: 'Bunga Bank & Pajak Bunga'));
                    $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, [
                        'entry_type' => 'bunga',
                        'sort_priority' => 6,
                        'can_autofill' => false,
                        'record_id' => (int) $row->id,
                        'tanggal' => $dateStr,
                        'tanggal_label' => $this->formatDateLabel($dateStr),
                        'uraian' => $uraian,
                        'uraian_arkas' => $uraian,
                        'nominal' => $bunga,
                        'bunga_bank' => $bunga,
                        'pajak_bunga_bank' => $pajakBunga,
                    ], [
                        'tanggal' => $dateStr,
                        'bunga_bank' => $bunga,
                        'pajak_bunga_bank' => $pajakBunga,
                    ]);

                    continue;
                }

                // 4. Transaksi Belanja (Auto-Fill)
                if ($this->extractMonth($row->tanggal_transaksi) === $bulan) {
                    $dateStr = $this->formatIsoDate($row->tanggal_transaksi);
                    $kodeKegiatan = trim((string) ($row->kodeKegiatan?->kode ?? ''));
                    $namaKegiatan = trim((string) ($row->kodeKegiatan?->uraian ?? ''));
                    $kodeRekening = trim((string) ($row->rekeningBelanja?->kode_rekening ?? ''));
                    $namaRekening = trim((string) ($row->rekeningBelanja?->rincian_objek ?? ''));
                    $totalKotor = round((float) ($row->total_transaksi_kotor ?? $row->dibelanjakan ?? 0), 2);
                    $dibelanjakan = round((float) ($row->dibelanjakan ?? $totalKotor), 2);
                    $nomorNota = trim((string) ($row->nomor_nota ?: ($row->id_transaksi ?? '')));

                    $details = [];
                    foreach ($row->uraianDetails ?? [] as $detail) {
                        $details[] = [
                            'id' => (int) $detail->id,
                            'uraian' => trim((string) ($detail->uraian ?? '')),
                            'uraian_arkas' => trim((string) ($detail->uraian_arkas ?: ($detail->uraian ?? ''))),
                            'volume' => (float) ($detail->volume ?? 1),
                            'satuan' => trim((string) ($detail->satuan ?? '')),
                            'harga_satuan' => round((float) ($detail->harga_satuan ?? 0), 2),
                            'jumlah' => round((float) ($detail->jumlah ?? 0), 2),
                            'kode_kegiatan' => trim((string) ($detail->kodeKegiatan?->kode ?? $kodeKegiatan)),
                            'kode_rekening' => trim((string) ($detail->rekeningBelanja?->kode_rekening ?? $kodeRekening)),
                        ];
                    }

                    if ($details === []) {
                        $details[] = [
                            'id' => 0,
                            'uraian' => trim((string) ($row->uraian ?? '')),
                            'uraian_arkas' => trim((string) ($row->uraian_arkas ?: ($row->uraian ?? ''))),
                            'volume' => 1.0,
                            'satuan' => '',
                            'harga_satuan' => $dibelanjakan,
                            'jumlah' => $dibelanjakan,
                            'kode_kegiatan' => $kodeKegiatan,
                            'kode_rekening' => $kodeRekening,
                        ];
                    }

                    $pajakNominal = round((float) ($row->total_pajak ?? 0), 2);
                    $pajakDaerahNominal = round((float) ($row->total_pajak_daerah ?? 0), 2);
                    $pajakInfo = [
                        'jenis' => $row->pajak ? trim((string) $row->pajak) : null,
                        'persen' => $row->persen_pajak !== null ? round((float) $row->persen_pajak, 2) : null,
                        'nominal' => $pajakNominal,
                        'pajak_daerah' => $row->pajak_daerah ? trim((string) $row->pajak_daerah) : null,
                        'persen_daerah' => $row->persen_pajak_daerah !== null ? round((float) $row->persen_pajak_daerah, 2) : null,
                        'nominal_daerah' => $pajakDaerahNominal,
                        'has_pajak' => ($pajakNominal > 0 || $pajakDaerahNominal > 0 || ($row->pajak !== null && trim((string) $row->pajak) !== '') || ($row->pajak_daerah !== null && trim((string) $row->pajak_daerah) !== '')),
                        'tanggal_lapor' => $row->tanggal_lapor ? $this->formatIsoDate($row->tanggal_lapor) : null,
                        'ntpn' => $row->ntpn ? trim((string) $row->ntpn) : null,
                        'kode_masa_pajak' => $row->kode_masa_pajak ? trim((string) $row->kode_masa_pajak) : null,
                    ];

                    $card = [
                        'entry_type' => 'belanja',
                        'sort_priority' => 4,
                        'can_autofill' => true,
                        'record_id' => (int) $row->id,
                        'tanggal' => $dateStr,
                        'tanggal_label' => $this->formatDateLabel($dateStr),
                        'jenis_transaksi' => strtolower(trim((string) ($row->jenis_transaksi ?? 'tunai'))),
                        'is_siplah' => (bool) ($row->is_siplah ?? false),
                        'id_transaksi' => trim((string) ($row->id_transaksi ?? '')),
                        'nomor_nota' => $nomorNota,
                        'nama_toko' => trim((string) ($row->nama_toko ?? '')),
                        'nama_penerima_pembayaran' => trim((string) ($row->nama_penerima_pembayaran ?? '')),
                        'alamat_toko' => trim((string) ($row->alamat_toko ?? '')),
                        'nomor_telepon' => trim((string) ($row->nomor_telepon ?? '')),
                        'npwp' => trim((string) ($row->npwp ?? '')),
                        'kode_kegiatan' => $kodeKegiatan,
                        'nama_kegiatan' => $namaKegiatan,
                        'kode_rekening' => $kodeRekening,
                        'nama_rekening' => $namaRekening,
                        'uraian' => trim((string) ($row->uraian ?? '')),
                        'uraian_arkas' => trim((string) ($row->uraian_arkas ?: ($row->uraian ?? ''))),
                        'nominal' => $dibelanjakan,
                        'dibelanjakan' => $dibelanjakan,
                        'total_kotor' => $totalKotor,
                        'items' => $details,
                        'pajak' => $pajakInfo,
                    ];

                    $fingerprintPayload = [
                        'tanggal' => $dateStr,
                        'jenis_transaksi' => $card['jenis_transaksi'],
                        'is_siplah' => $card['is_siplah'],
                        'nomor_nota' => $nomorNota,
                        'nama_toko' => $card['nama_toko'],
                        'nama_penerima_pembayaran' => $card['nama_penerima_pembayaran'],
                        'alamat_toko' => $card['alamat_toko'],
                        'nomor_telepon' => $card['nomor_telepon'],
                        'npwp' => $card['npwp'],
                        'kode_kegiatan' => $kodeKegiatan,
                        'kode_rekening' => $kodeRekening,
                        'dibelanjakan' => $dibelanjakan,
                        'total_kotor' => $totalKotor,
                        'items' => $details,
                        'pajak' => $pajakInfo,
                    ];

                    $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, $card, $fingerprintPayload);
                }

                // 5. Lapor Pajak (NTPN) — ditampilkan di bulan Tanggal Transaksi (bulan BKU tempat tombol Lapor Pajak berada di ARKAS)
                $totalTax = round((float) ($row->total_pajak ?? 0) + (float) ($row->total_pajak_daerah ?? 0), 2);
                $ntpnEntries = $this->buildNtpnEntries($row);
                if ($this->extractMonth($row->tanggal_transaksi) === $bulan && $totalTax > 0 && $ntpnEntries !== []) {
                    $txDateStr = $this->formatIsoDate($row->tanggal_transaksi);
                    $laporDateStr = $ntpnEntries[0]['tanggal_lapor'] ?: $txDateStr;
                    $jenisList = array_filter([
                        $row->pajak ? trim((string) $row->pajak) : null,
                        $row->pajak_daerah ? trim((string) $row->pajak_daerah) : null,
                    ]);
                    $pajakLabel = $jenisList !== [] ? implode(' + ', $jenisList) : 'Pajak';
                    $namaToko = trim((string) ($row->nama_toko ?? ''));
                    $namaPenerima = trim((string) ($row->nama_penerima_pembayaran ?? ''));
                    $uraian = "Lapor {$pajakLabel} — ".trim((string) ($namaToko ?: ($namaPenerima ?: ($row->uraian ?: 'Belanja'))));
                    $ntpn = $ntpnEntries[0]['ntpn'];
                    $nomorNota = trim((string) ($row->nomor_nota ?: ($row->id_transaksi ?? '')));
                    $items[] = $this->finalizeCard($variant, $penganggaranId, $bulan, [
                        'entry_type' => 'lapor_pajak',
                        'sort_priority' => 5,
                        'can_autofill' => true,
                        'record_id' => (int) $row->id,
                        'tanggal' => $laporDateStr,
                        'tanggal_label' => $this->formatDateLabel($laporDateStr),
                        'tanggal_transaksi' => $txDateStr,
                        'tanggal_transaksi_label' => $this->formatDateLabel($txDateStr),
                        'uraian' => $uraian,
                        'uraian_arkas' => $uraian,
                        'nominal' => $totalTax,
                        'pajak_jenis' => $pajakLabel,
                        'nama_toko' => $namaToko,
                        'nama_penerima_pembayaran' => $namaPenerima,
                        'nomor_nota' => $nomorNota,
                        'id_transaksi' => trim((string) ($row->id_transaksi ?? '')),
                        'ntpn' => $ntpn,
                        'ntpn_entries' => $ntpnEntries,
                        'kode_masa_pajak' => trim((string) ($row->kode_masa_pajak ?? '')),
                    ], [
                        'tanggal_transaksi' => $txDateStr,
                        'tanggal' => $laporDateStr,
                        'pajak_jenis' => $pajakLabel,
                        'nominal' => $totalTax,
                        'ntpn' => $ntpn,
                        'ntpn_entries' => $ntpnEntries,
                    ]);
                }
            }
        }

        return $items;
    }

    /**
     * Menyusun daftar baris NTPN (pajak pusat + pajak daerah PB1) dengan deduplikasi pasangan (tanggal_lapor, NTPN).
     * Mengabaikan placeholder SIPLah '-' karena belanja SIPLah bebas lapor pajak otomatis.
     *
     * @return array<int, array{tanggal_lapor: string, tanggal_lapor_label: string, ntpn: string, jenis: string, nominal: float}>
     */
    private function buildNtpnEntries(object $row): array
    {
        $entries = [];
        $seenKeys = [];

        $appendEntry = function (string $tgl, string $ntpn, string $jenis, float $nominal) use (&$entries, &$seenKeys): void {
            $cleanTgl = trim($tgl);
            $cleanNtpn = trim($ntpn);
            if ($cleanTgl === '' && $cleanNtpn === '') {
                return;
            }
            $dedupKey = $cleanTgl.'|'.strtoupper($cleanNtpn);
            if (isset($seenKeys[$dedupKey])) {
                return;
            }
            $seenKeys[$dedupKey] = true;
            $entries[] = [
                'tanggal_lapor' => $cleanTgl,
                'tanggal_lapor_label' => $this->formatDateLabel($cleanTgl),
                'ntpn' => $cleanNtpn,
                'jenis' => $jenis,
                'nominal' => round($nominal, 2),
            ];
        };

        $totalPajak = (float) ($row->total_pajak ?? 0);
        if ($totalPajak > 0) {
            $ntpn = trim((string) ($row->ntpn ?? ''));
            if ($ntpn !== '-') {
                $tgl = $this->formatIsoDate($row->tanggal_lapor ?? null);
                $appendEntry(
                    $tgl,
                    $ntpn,
                    trim((string) ($row->pajak ?: 'Pajak Pusat')),
                    $totalPajak
                );
            }
        }

        $totalPajakDaerah = (float) ($row->total_pajak_daerah ?? 0);
        if ($totalPajakDaerah > 0) {
            $bukti = trim((string) ($row->nomor_bukti_lapor_pajak_daerah ?? ''));
            $tglDaerah = $this->formatIsoDate($row->tanggal_lapor_pajak_daerah ?? null);
            $appendEntry(
                $tglDaerah,
                $bukti,
                trim((string) ($row->pajak_daerah ?: 'PB1')),
                $totalPajakDaerah
            );
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $fingerprintPayload
     * @return array<string, mixed>
     */
    private function finalizeCard(
        string $variant,
        int $penganggaranId,
        int $bulan,
        array $card,
        array $fingerprintPayload
    ): array {
        $entryType = (string) $card['entry_type'];
        $recordId = (int) $card['record_id'];
        $card['item_key'] = hash('sha256', "{$variant}|{$penganggaranId}|{$bulan}|{$entryType}|{$recordId}");
        $card['item_fingerprint'] = hash('sha256', (string) json_encode($fingerprintPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $card;
    }

    private function extractMonth(mixed $dateValue): ?int
    {
        if ($dateValue === null || $dateValue === '') {
            return null;
        }
        try {
            return (int) Carbon::parse($dateValue)->month;
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatIsoDate(mixed $dateValue): string
    {
        if ($dateValue === null || $dateValue === '') {
            return '';
        }
        try {
            return Carbon::parse($dateValue)->format('Y-m-d');
        } catch (\Throwable) {
            return (string) $dateValue;
        }
    }

    private function formatDateLabel(string $isoDate): string
    {
        if ($isoDate === '') {
            return '-';
        }
        try {
            $dt = Carbon::parse($isoDate);
            $monthName = self::MONTH_NAMES[(int) $dt->month] ?? $dt->format('M');

            return sprintf('%02d %s %d', (int) $dt->day, $monthName, (int) $dt->year);
        } catch (\Throwable) {
            return $isoDate;
        }
    }
}
