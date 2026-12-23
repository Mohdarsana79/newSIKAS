<?php

namespace App\Services\Sarpras;

use App\Models\SarprasBarang;
use App\Models\SarprasMutasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SarprasMutasiService
{
    /**
     * Move all or part of a SarprasBarang to another room atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function pindahRuangan(SarprasBarang $barang, array $data, ?int $userId): SarprasMutasi
    {
        return DB::transaction(function () use ($barang, $data, $userId): SarprasMutasi {
            $locked = SarprasBarang::whereKey($barang->id)->lockForUpdate()->firstOrFail();

            if ($locked->status_aset === SarprasBarang::STATUS_DIHAPUSKAN) {
                throw ValidationException::withMessages(['jenis_mutasi' => 'Aset yang sudah dihapuskan tidak dapat dipindahkan.']);
            }

            $keRuanganId = isset($data['ke_ruangan_id']) && $data['ke_ruangan_id'] !== '' ? (int) $data['ke_ruangan_id'] : null;
            if ($keRuanganId === $locked->ruangan_id) {
                throw ValidationException::withMessages(['ke_ruangan_id' => 'Ruangan tujuan harus berbeda dari ruangan saat ini.']);
            }

            $qty = max(1, (int) ($data['jumlah_diproses'] ?? $locked->jumlah_total));
            if ($qty > $locked->jumlah_total) {
                throw ValidationException::withMessages(['jumlah_diproses' => "Jumlah dipindahkan ({$qty}) melebihi stok barang ({$locked->jumlah_total})."]);
            }

            $tanggal = (string) ($data['tanggal_mutasi'] ?? now()->toDateString());
            $dariRuanganId = $locked->ruangan_id;
            $kondisiSebelum = $locked->kondisiSummary();

            // Full move (or unit mode)
            if ($qty === $locked->jumlah_total || $locked->tracking_mode === SarprasBarang::TRACKING_UNIT) {
                $locked->update([
                    'ruangan_id' => $keRuanganId,
                    'updated_by' => $userId,
                ]);

                return SarprasMutasi::create([
                    'barang_id' => $locked->id,
                    'jenis_mutasi' => SarprasMutasi::JENIS_PINDAH_RUANGAN,
                    'tanggal_mutasi' => $tanggal,
                    'dari_ruangan_id' => $dariRuanganId,
                    'ke_ruangan_id' => $keRuanganId,
                    'jumlah_diproses' => $locked->jumlah_total,
                    'kondisi_sebelum' => $kondisiSebelum,
                    'kondisi_sesudah' => $locked->kondisiSummary(),
                    'no_dokumen' => $data['no_dokumen'] ?? null,
                    'catatan' => $data['catatan'] ?? null,
                    'created_by' => $userId,
                ]);
            }

            // Partial split on batch
            $moveBaik = isset($data['move_baik']) ? max(0, (int) $data['move_baik']) : min($qty, $locked->jumlah_baik);
            $moveRr = isset($data['move_rusak_ringan']) ? max(0, (int) $data['move_rusak_ringan']) : min($qty - $moveBaik, $locked->jumlah_rusak_ringan);
            $moveRb = isset($data['move_rusak_berat']) ? max(0, (int) $data['move_rusak_berat']) : ($qty - $moveBaik - $moveRr);

            if ($moveBaik + $moveRr + $moveRb !== $qty) {
                throw ValidationException::withMessages(['jumlah_diproses' => 'Rincian kondisi yang dipindahkan (B+RR+RB) harus sama dengan jumlah dipindahkan.']);
            }
            if ($moveBaik > $locked->jumlah_baik || $moveRr > $locked->jumlah_rusak_ringan || $moveRb > $locked->jumlah_rusak_berat) {
                throw ValidationException::withMessages(['jumlah_diproses' => 'Rincian kondisi yang dipindahkan melebihi jumlah tersedia pada barang sumber.']);
            }

            $movedRegAkhir = $locked->register_akhir;
            $movedRegAwal = max($locked->register_awal, $movedRegAkhir - $qty + 1);
            $newSourceRegAkhir = max($locked->register_awal, $movedRegAwal - 1);

            $locked->fill([
                'jumlah_baik' => $locked->jumlah_baik - $moveBaik,
                'jumlah_rusak_ringan' => $locked->jumlah_rusak_ringan - $moveRr,
                'jumlah_rusak_berat' => $locked->jumlah_rusak_berat - $moveRb,
                'register_akhir' => $newSourceRegAkhir,
                'updated_by' => $userId,
            ])->save();

            $target = SarprasBarang::create([
                'ruangan_id' => $keRuanganId,
                'kode_barang' => $locked->kode_barang,
                'kategori_kib' => $locked->kategori_kib,
                'tracking_mode' => SarprasBarang::TRACKING_BATCH,
                'register_awal' => $movedRegAwal,
                'register_akhir' => $movedRegAkhir,
                'nama_barang' => $locked->nama_barang,
                'merk_model' => $locked->merk_model,
                'ukuran' => $locked->ukuran,
                'bahan' => $locked->bahan,
                'tahun_perolehan' => $locked->tahun_perolehan,
                'asal_perolehan' => $locked->asal_perolehan,
                'harga_satuan' => $locked->harga_satuan,
                'jumlah_total' => $qty,
                'jumlah_baik' => $moveBaik,
                'jumlah_rusak_ringan' => $moveRr,
                'jumlah_rusak_berat' => $moveRb,
                'status_aset' => SarprasBarang::STATUS_AKTIF,
                'source_type' => $locked->source_type,
                'source_variant' => $locked->source_variant,
                'source_bku_id' => $locked->source_bku_id,
                'source_bku_detail_id' => $locked->source_bku_detail_id,
                'no_bukti_perolehan' => $locked->no_bukti_perolehan,
                'keterangan' => "Hasil mutasi parsial dari barang #{$locked->id}",
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            return SarprasMutasi::create([
                'barang_id' => $locked->id,
                'barang_tujuan_id' => $target->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_PINDAH_RUANGAN,
                'tanggal_mutasi' => $tanggal,
                'dari_ruangan_id' => $dariRuanganId,
                'ke_ruangan_id' => $keRuanganId,
                'jumlah_diproses' => $qty,
                'kondisi_sebelum' => $kondisiSebelum,
                'kondisi_sesudah' => "Sumber [{$locked->kondisiSummary()}] → Tujuan [{$target->kondisiSummary()}]",
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Update condition breakdown (B/RR/RB) while preserving jumlah_total.
     *
     * @param  array<string, mixed>  $data
     */
    public function ubahKondisi(SarprasBarang $barang, array $data, ?int $userId): SarprasMutasi
    {
        return DB::transaction(function () use ($barang, $data, $userId): SarprasMutasi {
            $locked = SarprasBarang::whereKey($barang->id)->lockForUpdate()->firstOrFail();

            $baik = max(0, (int) ($data['jumlah_baik'] ?? 0));
            $rr = max(0, (int) ($data['jumlah_rusak_ringan'] ?? 0));
            $rb = max(0, (int) ($data['jumlah_rusak_berat'] ?? 0));

            if ($baik + $rr + $rb !== $locked->jumlah_total) {
                throw ValidationException::withMessages([
                    'jumlah_baik' => "Total kondisi baru (B+RR+RB) harus tepat {$locked->jumlah_total} unit.",
                ]);
            }

            $sebelum = $locked->kondisiSummary();
            $locked->fill([
                'jumlah_baik' => $baik,
                'jumlah_rusak_ringan' => $rr,
                'jumlah_rusak_berat' => $rb,
                'updated_by' => $userId,
            ])->save();

            return SarprasMutasi::create([
                'barang_id' => $locked->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_UBAH_KONDISI,
                'tanggal_mutasi' => (string) ($data['tanggal_mutasi'] ?? now()->toDateString()),
                'dari_ruangan_id' => $locked->ruangan_id,
                'ke_ruangan_id' => $locked->ruangan_id,
                'jumlah_diproses' => $locked->jumlah_total,
                'kondisi_sebelum' => $sebelum,
                'kondisi_sesudah' => $locked->kondisiSummary(),
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Record a repair moving units from RR/RB back to Baik.
     *
     * @param  array<string, mixed>  $data
     */
    public function perbaikan(SarprasBarang $barang, array $data, ?int $userId): SarprasMutasi
    {
        return DB::transaction(function () use ($barang, $data, $userId): SarprasMutasi {
            $locked = SarprasBarang::whereKey($barang->id)->lockForUpdate()->firstOrFail();

            $fromRr = max(0, (int) ($data['from_rusak_ringan'] ?? 0));
            $fromRb = max(0, (int) ($data['from_rusak_berat'] ?? 0));
            $totalFixed = $fromRr + $fromRb;

            if ($totalFixed < 1) {
                throw ValidationException::withMessages(['from_rusak_ringan' => 'Jumlah unit yang diperbaiki minimal 1.']);
            }
            if ($fromRr > $locked->jumlah_rusak_ringan || $fromRb > $locked->jumlah_rusak_berat) {
                throw ValidationException::withMessages(['from_rusak_ringan' => 'Jumlah perbaikan melebihi jumlah unit rusak yang tersedia.']);
            }

            $sebelum = $locked->kondisiSummary();
            $locked->fill([
                'jumlah_baik' => $locked->jumlah_baik + $totalFixed,
                'jumlah_rusak_ringan' => $locked->jumlah_rusak_ringan - $fromRr,
                'jumlah_rusak_berat' => $locked->jumlah_rusak_berat - $fromRb,
                'updated_by' => $userId,
            ])->save();

            return SarprasMutasi::create([
                'barang_id' => $locked->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_PERBAIKAN,
                'tanggal_mutasi' => (string) ($data['tanggal_mutasi'] ?? now()->toDateString()),
                'dari_ruangan_id' => $locked->ruangan_id,
                'ke_ruangan_id' => $locked->ruangan_id,
                'jumlah_diproses' => $totalFixed,
                'kondisi_sebelum' => $sebelum,
                'kondisi_sesudah' => $locked->kondisiSummary(),
                'biaya_perbaikan' => isset($data['biaya_perbaikan']) && $data['biaya_perbaikan'] !== '' ? (float) $data['biaya_perbaikan'] : null,
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Soft-archive asset (excluded from active KIR/Inventaris, audit log kept).
     *
     * @param  array<string, mixed>  $data
     */
    public function penghapusan(SarprasBarang $barang, array $data, ?int $userId): SarprasMutasi
    {
        return DB::transaction(function () use ($barang, $data, $userId): SarprasMutasi {
            $locked = SarprasBarang::whereKey($barang->id)->lockForUpdate()->firstOrFail();

            $targetStatus = ($data['status_aset'] ?? SarprasBarang::STATUS_DIHAPUSKAN) === SarprasBarang::STATUS_DIUSULKAN_HAPUS
                ? SarprasBarang::STATUS_DIUSULKAN_HAPUS
                : SarprasBarang::STATUS_DIHAPUSKAN;

            $locked->update([
                'status_aset' => $targetStatus,
                'updated_by' => $userId,
            ]);

            return SarprasMutasi::create([
                'barang_id' => $locked->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_PENGHAPUSAN,
                'tanggal_mutasi' => (string) ($data['tanggal_mutasi'] ?? now()->toDateString()),
                'dari_ruangan_id' => $locked->ruangan_id,
                'jumlah_diproses' => $locked->jumlah_total,
                'kondisi_sebelum' => $locked->kondisiSummary(),
                'kondisi_sesudah' => $targetStatus === SarprasBarang::STATUS_DIHAPUSKAN ? 'Dihapuskan / Arsip' : 'Diusulkan Hapus',
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Restore a soft-archived asset back to active status.
     *
     * @param  array<string, mixed>  $data
     */
    public function pemulihan(SarprasBarang $barang, array $data, ?int $userId): SarprasMutasi
    {
        return DB::transaction(function () use ($barang, $data, $userId): SarprasMutasi {
            $locked = SarprasBarang::whereKey($barang->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'status_aset' => SarprasBarang::STATUS_AKTIF,
                'updated_by' => $userId,
            ]);

            return SarprasMutasi::create([
                'barang_id' => $locked->id,
                'jenis_mutasi' => SarprasMutasi::JENIS_PEMULIHAN,
                'tanggal_mutasi' => (string) ($data['tanggal_mutasi'] ?? now()->toDateString()),
                'ke_ruangan_id' => $locked->ruangan_id,
                'jumlah_diproses' => $locked->jumlah_total,
                'kondisi_sebelum' => 'Dihapuskan / Arsip',
                'kondisi_sesudah' => $locked->kondisiSummary(),
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'catatan' => $data['catatan'] ?? 'Pemulihan aset ke daftar aktif',
                'created_by' => $userId,
            ]);
        });
    }
}
