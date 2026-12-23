<?php

namespace App\Services\Sarpras;

use App\Config\VariantConfig;
use App\Models\SarprasBarang;
use App\Models\SarprasMutasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SarprasBkuImportService
{
    public function __construct(
        protected SarprasRegisterService $registerService,
    ) {}

    /**
     * List BKU expenditure detail lines across variants eligible for Sarpras import.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listCandidates(array $filters = []): array
    {
        $variantFilter = trim((string) ($filters['variant'] ?? ''));
        $tahunFilter = isset($filters['tahun']) && $filters['tahun'] !== '' ? (int) $filters['tahun'] : null;
        $includeEkstra = filter_var($filters['include_ekstrakomptabel'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $variants = ($variantFilter !== '' && VariantConfig::isValid($variantFilter))
            ? [$variantFilter]
            : VariantConfig::VARIANTS;

        $importedMap = SarprasBarang::query()
            ->whereNotNull('source_variant')
            ->whereNotNull('source_bku_detail_id')
            ->selectRaw('source_variant, source_bku_detail_id, SUM(jumlah_total) as qty_imported')
            ->groupBy('source_variant', 'source_bku_detail_id')
            ->get()
            ->mapWithKeys(static fn ($row) => ["{$row->source_variant}:{$row->source_bku_detail_id}" => (int) $row->qty_imported]);

        $results = [];

        foreach ($variants as $variant) {
            $detailClass = VariantConfig::getModelClass('bku_uraian_detail', $variant);
            $bkuClass = VariantConfig::getModelClass('buku_kas_umum', $variant);
            $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);

            if (! $detailClass || ! $bkuClass || ! $penganggaranClass) {
                continue;
            }

            $detailTable = (new $detailClass)->getTable();
            $bkuTable = (new $bkuClass)->getTable();
            $penganggaranTable = (new $penganggaranClass)->getTable();

            if (! Schema::hasTable($detailTable) || ! Schema::hasTable($bkuTable) || ! Schema::hasTable($penganggaranTable)) {
                continue;
            }

            $bkuFk = VariantConfig::bkuFk($variant);
            $pengFk = VariantConfig::penganggaranFk($variant);

            if (! Schema::hasColumn($detailTable, $bkuFk) || ! Schema::hasColumn($bkuTable, $pengFk)) {
                continue;
            }

            $query = DB::table("{$detailTable} as d")
                ->join("{$bkuTable} as b", 'b.id', '=', "d.{$bkuFk}")
                ->join("{$penganggaranTable} as p", 'p.id', '=', "b.{$pengFk}")
                ->leftJoin('rekening_belanjas as rb', 'rb.id', '=', DB::raw('COALESCE(d.rekening_belanja_id, b.rekening_belanja_id)'))
                ->select([
                    'd.id as detail_id',
                    'b.id as bku_id',
                    'b.tanggal_transaksi',
                    'b.nomor_nota',
                    'b.id_transaksi',
                    'b.nama_toko',
                    'p.tahun_anggaran',
                    'd.uraian',
                    'd.volume',
                    'd.satuan',
                    'd.harga_satuan',
                    'd.jumlah',
                    'rb.kode_rekening',
                    'rb.rincian_objek as nama_rekening',
                ])
                ->where(function ($q) use ($includeEkstra): void {
                    $q->where('rb.kode_rekening', 'like', '5.2.%');
                    if ($includeEkstra) {
                        $q->orWhere('rb.kode_rekening', 'like', '5.1.02.01.%')
                            ->orWhere('rb.kode_rekening', 'like', '5.1.02.02.%');
                    }
                });

            if ($tahunFilter !== null) {
                $query->where('p.tahun_anggaran', $tahunFilter);
            }

            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereRaw('LOWER(d.uraian) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(rb.kode_rekening, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(b.nomor_nota, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(b.nama_toko, \'\')) LIKE ?', [$like]);
                });
            }

            $rows = $query
                ->orderByDesc('b.tanggal_transaksi')
                ->orderByDesc('d.id')
                ->limit(150)
                ->get();

            foreach ($rows as $row) {
                $qtyNota = max(1, (int) round((float) $row->volume));
                $key = "{$variant}:{$row->detail_id}";
                $qtyImported = (int) ($importedMap[$key] ?? 0);
                $sisaQty = max(0, $qtyNota - $qtyImported);
                $kodeRek = (string) ($row->kode_rekening ?? '');

                $results[] = [
                    'source_variant' => $variant,
                    'variant_title' => VariantConfig::title($variant),
                    'source_bku_id' => (int) $row->bku_id,
                    'source_bku_detail_id' => (int) $row->detail_id,
                    'tahun_anggaran' => (int) $row->tahun_anggaran,
                    'tanggal_transaksi' => (string) $row->tanggal_transaksi,
                    'no_bukti' => (string) ($row->nomor_nota ?: $row->id_transaksi ?: ''),
                    'nama_toko' => (string) ($row->nama_toko ?? ''),
                    'uraian' => (string) $row->uraian,
                    'kode_rekening' => $kodeRek,
                    'nama_rekening' => (string) ($row->nama_rekening ?? ''),
                    'is_belanja_modal' => str_starts_with($kodeRek, '5.2.'),
                    'satuan' => (string) ($row->satuan ?: 'unit'),
                    'harga_satuan' => (float) $row->harga_satuan,
                    'jumlah_rupiah' => (float) $row->jumlah,
                    'qty_nota' => $qtyNota,
                    'qty_sudah_diimpor' => $qtyImported,
                    'sisa_qty' => $sisaQty,
                    'suggested_kategori_kib' => $this->registerService->guessKategoriKibFromRekening($kodeRek, (string) $row->uraian),
                ];
            }
        }

        usort($results, static fn (array $a, array $b) => strcmp($b['tanggal_transaksi'], $a['tanggal_transaksi']));

        return $results;
    }

    /**
     * Commit selected BKU lines to sarpras_barangs (batch or split per unit) with strict anti-over-import check.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{created_count: int, total_unit: int}
     */
    public function commit(array $items, ?int $userId): array
    {
        return DB::transaction(function () use ($items, $userId): array {
            $createdCount = 0;
            $totalUnit = 0;

            foreach ($items as $idx => $item) {
                $variant = (string) ($item['source_variant'] ?? '');
                $detailId = (int) ($item['source_bku_detail_id'] ?? 0);
                $qtyImport = (int) ($item['qty_impor'] ?? 0);

                if (! VariantConfig::isValid($variant) || $detailId <= 0 || $qtyImport < 1) {
                    throw ValidationException::withMessages([
                        "items.{$idx}" => 'Baris impor BKU tidak valid.',
                    ]);
                }

                $detailRow = $this->findBkuDetail($variant, $detailId);
                if (! $detailRow) {
                    throw ValidationException::withMessages([
                        "items.{$idx}" => "Rincian BKU #{$detailId} pada varian {$variant} tidak ditemukan.",
                    ]);
                }

                $qtyNota = max(1, (int) round((float) $detailRow->volume));
                $alreadyImported = (int) SarprasBarang::query()
                    ->where('source_variant', $variant)
                    ->where('source_bku_detail_id', $detailId)
                    ->lockForUpdate()
                    ->get(['id', 'jumlah_total'])
                    ->sum('jumlah_total');
                $sisaQty = max(0, $qtyNota - $alreadyImported);

                if ($qtyImport > $sisaQty) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.qty_impor" => "Jumlah impor ({$qtyImport}) untuk \"{$detailRow->uraian}\" melebihi sisa nota ({$sisaQty}).",
                    ]);
                }

                $trackingMode = ($item['tracking_mode'] ?? SarprasBarang::TRACKING_BATCH) === SarprasBarang::TRACKING_UNIT
                    ? SarprasBarang::TRACKING_UNIT
                    : SarprasBarang::TRACKING_BATCH;

                $namaBarang = trim((string) ($item['nama_barang'] ?? $detailRow->uraian));
                $kategori = (string) ($item['kategori_kib'] ?? $this->registerService->guessKategoriKibFromRekening($detailRow->kode_rekening ?? null, $namaBarang));
                if (! array_key_exists($kategori, SarprasBarang::KATEGORI_KIB)) {
                    $kategori = 'kib_b';
                }

                $tahun = (int) ($detailRow->tahun_anggaran ?? now()->year);
                $ruanganId = ! empty($item['ruangan_id']) ? (int) $item['ruangan_id'] : null;
                $asalPerolehan = $this->mapVariantToAsal($variant);
                $kodeBarang = $this->registerService->generateKodeBarang($kategori);
                $noBukti = (string) ($detailRow->nomor_nota ?: $detailRow->id_transaksi ?: '');
                $hargaSatuan = (float) ($detailRow->harga_satuan ?? 0);
                $merk = trim((string) ($item['merk_model'] ?? '')) ?: null;
                $bahan = trim((string) ($item['bahan'] ?? '')) ?: null;
                $ukuran = trim((string) ($item['ukuran'] ?? '')) ?: null;

                if ($trackingMode === SarprasBarang::TRACKING_UNIT) {
                    [$regStart] = $this->registerService->allocateRegisterRange($kodeBarang, $tahun, $qtyImport);
                    for ($u = 0; $u < $qtyImport; $u++) {
                        $reg = $regStart + $u;
                        $created = SarprasBarang::create([
                            'ruangan_id' => $ruanganId,
                            'kode_barang' => $kodeBarang,
                            'kategori_kib' => $kategori,
                            'tracking_mode' => SarprasBarang::TRACKING_UNIT,
                            'register_awal' => $reg,
                            'register_akhir' => $reg,
                            'nama_barang' => $namaBarang,
                            'merk_model' => $merk,
                            'ukuran' => $ukuran,
                            'bahan' => $bahan,
                            'tahun_perolehan' => $tahun,
                            'asal_perolehan' => $asalPerolehan,
                            'harga_satuan' => $hargaSatuan,
                            'jumlah_total' => 1,
                            'jumlah_baik' => 1,
                            'jumlah_rusak_ringan' => 0,
                            'jumlah_rusak_berat' => 0,
                            'status_aset' => SarprasBarang::STATUS_AKTIF,
                            'source_type' => 'bku',
                            'source_variant' => $variant,
                            'source_bku_id' => (int) $detailRow->bku_id,
                            'source_bku_detail_id' => $detailId,
                            'no_bukti_perolehan' => $noBukti !== '' ? $noBukti : null,
                            'keterangan' => 'Tarik dari BKU '.VariantConfig::title($variant).($noBukti !== '' ? " (Nota {$noBukti})" : ''),
                            'created_by' => $userId,
                            'updated_by' => $userId,
                        ]);
                        SarprasMutasi::create([
                            'barang_id' => $created->id,
                            'jenis_mutasi' => SarprasMutasi::JENIS_PEROLEHAN,
                            'tanggal_mutasi' => $detailRow->tanggal_transaksi ?: now()->toDateString(),
                            'ke_ruangan_id' => $ruanganId,
                            'jumlah_diproses' => 1,
                            'kondisi_sesudah' => $created->kondisiSummary(),
                            'no_dokumen' => $noBukti !== '' ? $noBukti : null,
                            'catatan' => 'Perolehan dari BKU '.VariantConfig::title($variant).' (Pecah per unit)',
                            'created_by' => $userId,
                        ]);
                        $createdCount++;
                        $totalUnit++;
                    }
                } else {
                    [$regAwal, $regAkhir] = $this->registerService->allocateRegisterRange($kodeBarang, $tahun, $qtyImport);
                    $created = SarprasBarang::create([
                        'ruangan_id' => $ruanganId,
                        'kode_barang' => $kodeBarang,
                        'kategori_kib' => $kategori,
                        'tracking_mode' => SarprasBarang::TRACKING_BATCH,
                        'register_awal' => $regAwal,
                        'register_akhir' => $regAkhir,
                        'nama_barang' => $namaBarang,
                        'merk_model' => $merk,
                        'ukuran' => $ukuran,
                        'bahan' => $bahan,
                        'tahun_perolehan' => $tahun,
                        'asal_perolehan' => $asalPerolehan,
                        'harga_satuan' => $hargaSatuan,
                        'jumlah_total' => $qtyImport,
                        'jumlah_baik' => $qtyImport,
                        'jumlah_rusak_ringan' => 0,
                        'jumlah_rusak_berat' => 0,
                        'status_aset' => SarprasBarang::STATUS_AKTIF,
                        'source_type' => 'bku',
                        'source_variant' => $variant,
                        'source_bku_id' => (int) $detailRow->bku_id,
                        'source_bku_detail_id' => $detailId,
                        'no_bukti_perolehan' => $noBukti !== '' ? $noBukti : null,
                        'keterangan' => 'Tarik dari BKU '.VariantConfig::title($variant).($noBukti !== '' ? " (Nota {$noBukti})" : ''),
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);
                    SarprasMutasi::create([
                        'barang_id' => $created->id,
                        'jenis_mutasi' => SarprasMutasi::JENIS_PEROLEHAN,
                        'tanggal_mutasi' => $detailRow->tanggal_transaksi ?: now()->toDateString(),
                        'ke_ruangan_id' => $ruanganId,
                        'jumlah_diproses' => $qtyImport,
                        'kondisi_sesudah' => $created->kondisiSummary(),
                        'no_dokumen' => $noBukti !== '' ? $noBukti : null,
                        'catatan' => 'Perolehan dari BKU '.VariantConfig::title($variant),
                        'created_by' => $userId,
                    ]);
                    $createdCount++;
                    $totalUnit += $qtyImport;
                }
            }

            return [
                'created_count' => $createdCount,
                'total_unit' => $totalUnit,
            ];
        });
    }

    private function findBkuDetail(string $variant, int $detailId): ?object
    {
        $detailClass = VariantConfig::getModelClass('bku_uraian_detail', $variant);
        $bkuClass = VariantConfig::getModelClass('buku_kas_umum', $variant);
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        if (! $detailClass || ! $bkuClass || ! $penganggaranClass) {
            return null;
        }

        $detailTable = (new $detailClass)->getTable();
        $bkuTable = (new $bkuClass)->getTable();
        $penganggaranTable = (new $penganggaranClass)->getTable();
        if (! Schema::hasTable($detailTable) || ! Schema::hasTable($bkuTable) || ! Schema::hasTable($penganggaranTable)) {
            return null;
        }

        $bkuFk = VariantConfig::bkuFk($variant);
        $pengFk = VariantConfig::penganggaranFk($variant);

        return DB::table("{$detailTable} as d")
            ->join("{$bkuTable} as b", 'b.id', '=', "d.{$bkuFk}")
            ->join("{$penganggaranTable} as p", 'p.id', '=', "b.{$pengFk}")
            ->leftJoin('rekening_belanjas as rb', 'rb.id', '=', DB::raw('COALESCE(d.rekening_belanja_id, b.rekening_belanja_id)'))
            ->select([
                'd.id as detail_id',
                'b.id as bku_id',
                'b.tanggal_transaksi',
                'b.nomor_nota',
                'b.id_transaksi',
                'p.tahun_anggaran',
                'd.uraian',
                'd.volume',
                'd.harga_satuan',
                'rb.kode_rekening',
            ])
            ->where('d.id', $detailId)
            ->first();
    }

    private function mapVariantToAsal(string $variant): string
    {
        return match ($variant) {
            VariantConfig::REGULER => 'bosp_reguler',
            VariantConfig::KINERJA => 'bosp_kinerja',
            VariantConfig::SILPA => 'silpa',
            VariantConfig::KINERJA_SILPA => 'kinerja_silpa',
            VariantConfig::BOSDA => 'bosda',
            default => 'lainnya',
        };
    }
}
