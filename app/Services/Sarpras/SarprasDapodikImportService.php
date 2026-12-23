<?php

namespace App\Services\Sarpras;

use App\Models\SarprasBarang;
use App\Models\SarprasMutasi;
use App\Models\SarprasRuangan;
use App\Services\Pbd\DapodikProfilExcelParser;
use Illuminate\Support\Facades\DB;

class SarprasDapodikImportService
{
    public function __construct(
        protected DapodikProfilExcelParser $parser,
        protected SarprasRegisterService $registerService,
    ) {}

    /**
     * Parse Dapodik Excel file and return dry-run preview of rooms & sarana items.
     *
     * @return array<string, mixed>
     */
    public function preview(string $filePath): array
    {
        $parsed = $this->parser->parse($filePath);
        $downloadedAt = $parsed['downloaded_at'] ?? null;
        $tahunDefault = $this->extractYear($downloadedAt);

        $existingRuangansBySig = SarprasRuangan::query()
            ->whereNotNull('dapodik_signature')
            ->get()
            ->keyBy('dapodik_signature');

        $existingBarangsBySig = SarprasBarang::query()
            ->whereNotNull('dapodik_signature')
            ->get()
            ->keyBy('dapodik_signature');

        $ruanganCandidates = [];
        $roomNamesLookup = [];
        foreach ($parsed['prasarana'] ?? [] as $row) {
            $nama = trim((string) ($row['nama'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $sig = $this->ruanganSignature($nama);
            $panjang = isset($row['panjang']) && (float) $row['panjang'] > 0 ? (float) $row['panjang'] : null;
            $lebar = isset($row['lebar']) && (float) $row['lebar'] > 0 ? (float) $row['lebar'] : null;
            $existing = $existingRuangansBySig->get($sig);

            $ruanganCandidates[] = [
                'signature' => $sig,
                'action' => $existing ? 'update' : 'create',
                'existing_id' => $existing?->id,
                'nama_ruangan' => $nama,
                'jenis_ruangan' => $existing?->jenis_ruangan ?: $this->registerService->guessJenisRuangan($nama),
                'panjang_m' => $panjang,
                'lebar_m' => $lebar,
                'luas_m2' => ($panjang && $lebar) ? round($panjang * $lebar, 2) : null,
                'keterangan' => trim((string) ($row['keterangan'] ?? '')) ?: null,
            ];
            $roomNamesLookup[$this->normalize($nama)] = $sig;
        }

        $existingAllRuangans = SarprasRuangan::query()->get();
        foreach ($existingAllRuangans as $r) {
            $norm = $this->normalize($r->nama_ruangan);
            if (! isset($roomNamesLookup[$norm])) {
                $roomNamesLookup[$norm] = $r->dapodik_signature ?: ('db:'.$r->id);
            }
        }

        $saranaItems = $parsed['sarana_summary']['items'] ?? [];
        $barangCandidates = [];
        foreach ($saranaItems as $item) {
            $jenis = trim((string) ($item['jenis'] ?? ''));
            if ($jenis === '') {
                continue;
            }
            $letak = trim((string) ($item['letak'] ?? ''));
            $kepemilikan = trim((string) ($item['kepemilikan'] ?? ''));
            $spesifikasi = trim((string) ($item['spesifikasi'] ?? ''));
            $jumlah = max(1, (int) ($item['jumlah'] ?? 1));
            $laik = max(0, (int) ($item['laik'] ?? 0));
            $tidakLaik = max(0, (int) ($item['tidak_laik'] ?? 0));

            if ($laik + $tidakLaik !== $jumlah) {
                if ($tidakLaik > $jumlah) {
                    $tidakLaik = $jumlah;
                    $laik = 0;
                } else {
                    $laik = $jumlah - $tidakLaik;
                }
            }

            $sig = $this->barangSignature($jenis, $letak, $spesifikasi, $kepemilikan);
            $existing = $existingBarangsBySig->get($sig);

            $barangCandidates[] = [
                'signature' => $sig,
                'action' => $existing ? 'update' : 'create',
                'existing_id' => $existing?->id,
                'nama_barang' => $jenis,
                'letak' => $letak,
                'ruangan_signature' => $letak !== '' ? ($roomNamesLookup[$this->normalize($letak)] ?? null) : null,
                'merk_model' => $spesifikasi !== '' && $spesifikasi !== '-' ? $spesifikasi : null,
                'kepemilikan' => $kepemilikan,
                'kategori_kib' => $existing?->kategori_kib ?: $this->registerService->guessKategoriKibFromRekening(null, $jenis),
                'tahun_perolehan' => $existing?->tahun_perolehan ?: $tahunDefault,
                'jumlah_total' => $jumlah,
                'jumlah_baik' => $laik,
                'jumlah_rusak_berat' => $tidakLaik,
            ];
        }

        return [
            'downloaded_at' => $downloadedAt,
            'sekolah_nama' => $parsed['identitas']['nama_sekolah'] ?? null,
            'summary' => [
                'ruangan_create' => count(array_filter($ruanganCandidates, static fn ($r) => $r['action'] === 'create')),
                'ruangan_update' => count(array_filter($ruanganCandidates, static fn ($r) => $r['action'] === 'update')),
                'barang_create' => count(array_filter($barangCandidates, static fn ($b) => $b['action'] === 'create')),
                'barang_update' => count(array_filter($barangCandidates, static fn ($b) => $b['action'] === 'update')),
                'blockgrants' => count($parsed['blockgrants'] ?? []),
            ],
            'ruangans' => $ruanganCandidates,
            'barangs' => $barangCandidates,
            'blockgrants' => $parsed['blockgrants'] ?? [],
        ];
    }

    /**
     * Commit selected Dapodik preview rows idempotently inside a DB transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, int>
     */
    public function commit(array $payload, ?int $userId): array
    {
        $ruangans = is_array($payload['ruangans'] ?? null) ? $payload['ruangans'] : [];
        $barangs = is_array($payload['barangs'] ?? null) ? $payload['barangs'] : [];

        return DB::transaction(function () use ($ruangans, $barangs, $userId): array {
            $sigToRoomId = [];
            $nameToRoomId = [];
            $ruanganCreated = 0;
            $ruanganUpdated = 0;
            $barangCreated = 0;
            $barangUpdated = 0;

            foreach (SarprasRuangan::query()->get() as $existingRoom) {
                $nameToRoomId[$this->normalize($existingRoom->nama_ruangan)] = $existingRoom->id;
                if ($existingRoom->dapodik_signature) {
                    $sigToRoomId[$existingRoom->dapodik_signature] = $existingRoom->id;
                }
            }

            foreach ($ruangans as $row) {
                $nama = trim((string) ($row['nama_ruangan'] ?? ''));
                if ($nama === '') {
                    continue;
                }
                $sig = trim((string) ($row['signature'] ?? '')) ?: $this->ruanganSignature($nama);
                $jenis = trim((string) ($row['jenis_ruangan'] ?? '')) ?: $this->registerService->guessJenisRuangan($nama);
                $panjang = isset($row['panjang_m']) && $row['panjang_m'] !== null && $row['panjang_m'] !== '' ? (float) $row['panjang_m'] : null;
                $lebar = isset($row['lebar_m']) && $row['lebar_m'] !== null && $row['lebar_m'] !== '' ? (float) $row['lebar_m'] : null;

                $existing = SarprasRuangan::query()->where('dapodik_signature', $sig)->first();
                if ($existing) {
                    $existing->fill([
                        'nama_ruangan' => $nama,
                        'panjang_m' => $panjang ?? $existing->panjang_m,
                        'lebar_m' => $lebar ?? $existing->lebar_m,
                        'luas_m2' => ($panjang && $lebar) ? round($panjang * $lebar, 2) : $existing->luas_m2,
                        'keterangan' => $row['keterangan'] ?? $existing->keterangan,
                        'updated_by' => $userId,
                    ])->save();
                    $sigToRoomId[$sig] = $existing->id;
                    $nameToRoomId[$this->normalize($nama)] = $existing->id;
                    $ruanganUpdated++;
                } else {
                    $created = SarprasRuangan::create([
                        'kode_ruangan' => $this->registerService->generateRuanganCode($nama, $jenis),
                        'nama_ruangan' => $nama,
                        'jenis_ruangan' => array_key_exists($jenis, SarprasRuangan::JENIS_RUANGAN) ? $jenis : 'lainnya',
                        'panjang_m' => $panjang,
                        'lebar_m' => $lebar,
                        'luas_m2' => ($panjang && $lebar) ? round($panjang * $lebar, 2) : null,
                        'kondisi_ruangan' => 'baik',
                        'dapodik_signature' => $sig,
                        'is_active' => true,
                        'keterangan' => $row['keterangan'] ?? null,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);
                    $sigToRoomId[$sig] = $created->id;
                    $nameToRoomId[$this->normalize($nama)] = $created->id;
                    $ruanganCreated++;
                }
            }

            foreach ($barangs as $row) {
                $nama = trim((string) ($row['nama_barang'] ?? ''));
                if ($nama === '') {
                    continue;
                }
                $letak = trim((string) ($row['letak'] ?? ''));
                $merk = trim((string) ($row['merk_model'] ?? ''));
                $kepemilikan = trim((string) ($row['kepemilikan'] ?? ''));
                $sig = trim((string) ($row['signature'] ?? '')) ?: $this->barangSignature($nama, $letak, $merk, $kepemilikan);

                $jumlah = max(1, (int) ($row['jumlah_total'] ?? 1));
                $baik = max(0, (int) ($row['jumlah_baik'] ?? $jumlah));
                $rb = max(0, (int) ($row['jumlah_rusak_berat'] ?? 0));
                $rr = max(0, (int) ($row['jumlah_rusak_ringan'] ?? 0));
                if ($baik + $rr + $rb !== $jumlah) {
                    $rb = min($rb, $jumlah);
                    $rr = min($rr, $jumlah - $rb);
                    $baik = $jumlah - $rb - $rr;
                }

                $ruanganId = null;
                $rSig = trim((string) ($row['ruangan_signature'] ?? ''));
                if ($rSig !== '' && str_starts_with($rSig, 'db:')) {
                    $candidateId = (int) substr($rSig, 3);
                    if (SarprasRuangan::whereKey($candidateId)->exists()) {
                        $ruanganId = $candidateId;
                    }
                } elseif ($rSig !== '' && isset($sigToRoomId[$rSig])) {
                    $ruanganId = $sigToRoomId[$rSig];
                } elseif ($letak !== '' && isset($nameToRoomId[$this->normalize($letak)])) {
                    $ruanganId = $nameToRoomId[$this->normalize($letak)];
                }

                $kategori = trim((string) ($row['kategori_kib'] ?? '')) ?: $this->registerService->guessKategoriKibFromRekening(null, $nama);
                if (! array_key_exists($kategori, SarprasBarang::KATEGORI_KIB)) {
                    $kategori = 'kib_b';
                }
                $tahun = max(1990, min(2099, (int) ($row['tahun_perolehan'] ?? now()->year)));

                $existing = SarprasBarang::query()->where('dapodik_signature', $sig)->first();
                if ($existing) {
                    $existing->fill([
                        'ruangan_id' => $ruanganId ?? $existing->ruangan_id,
                        'nama_barang' => $nama,
                        'merk_model' => $merk !== '' ? $merk : $existing->merk_model,
                        'jumlah_baik' => $baik,
                        'jumlah_rusak_ringan' => $rr,
                        'jumlah_rusak_berat' => $rb,
                        'updated_by' => $userId,
                    ])->save();
                    $barangUpdated++;
                } else {
                    $kodeBarang = $this->registerService->generateKodeBarang($kategori);
                    [$regAwal, $regAkhir] = $this->registerService->allocateRegisterRange($kodeBarang, $tahun, $jumlah);
                    $created = SarprasBarang::create([
                        'ruangan_id' => $ruanganId,
                        'kode_barang' => $kodeBarang,
                        'kategori_kib' => $kategori,
                        'tracking_mode' => SarprasBarang::TRACKING_BATCH,
                        'register_awal' => $regAwal,
                        'register_akhir' => $regAkhir,
                        'nama_barang' => $nama,
                        'merk_model' => $merk !== '' ? $merk : null,
                        'tahun_perolehan' => $tahun,
                        'asal_perolehan' => str_contains(strtolower($kepemilikan), 'bantuan') ? 'blockgrant' : 'lainnya',
                        'harga_satuan' => 0,
                        'jumlah_total' => $jumlah,
                        'jumlah_baik' => $baik,
                        'jumlah_rusak_ringan' => $rr,
                        'jumlah_rusak_berat' => $rb,
                        'status_aset' => SarprasBarang::STATUS_AKTIF,
                        'source_type' => 'dapodik',
                        'dapodik_signature' => $sig,
                        'keterangan' => $kepemilikan !== '' ? "Kepemilikan Dapodik: {$kepemilikan}" : 'Impor dari Profil Dapodik',
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    SarprasMutasi::create([
                        'barang_id' => $created->id,
                        'jenis_mutasi' => SarprasMutasi::JENIS_PEROLEHAN,
                        'tanggal_mutasi' => now()->toDateString(),
                        'ke_ruangan_id' => $ruanganId,
                        'jumlah_diproses' => $jumlah,
                        'kondisi_sesudah' => $created->kondisiSummary(),
                        'catatan' => 'Impor awal dari Excel Profil Dapodik',
                        'created_by' => $userId,
                    ]);

                    $barangCreated++;
                }
            }

            return [
                'ruangan_created' => $ruanganCreated,
                'ruangan_updated' => $ruanganUpdated,
                'barang_created' => $barangCreated,
                'barang_updated' => $barangUpdated,
            ];
        });
    }

    private function ruanganSignature(string $nama): string
    {
        return hash('sha256', 'ruangan|'.$this->normalize($nama));
    }

    private function barangSignature(string $jenis, string $letak, string $spesifikasi, string $kepemilikan): string
    {
        return hash('sha256', 'sarana|'.$this->normalize($jenis).'|'.$this->normalize($letak).'|'.$this->normalize($spesifikasi).'|'.$this->normalize($kepemilikan));
    }

    private function normalize(string $value): string
    {
        $clean = strtolower(trim($value));

        return preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    }

    private function extractYear(?string $downloadedAt): int
    {
        if ($downloadedAt && preg_match('/\b(20\d{2}|19\d{2})\b/', $downloadedAt, $m)) {
            return (int) $m[1];
        }

        return (int) now()->year;
    }
}
