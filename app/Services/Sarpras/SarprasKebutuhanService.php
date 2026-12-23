<?php

namespace App\Services\Sarpras;

use App\Models\PbdArkasItem;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRkjpItem;
use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use App\Models\SarprasRuangan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SarprasKebutuhanService
{
    /**
     * Suggest replacement/rehab needs from severely damaged assets & rooms not yet proposed for the target year.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildSuggestions(int $tahunRencana): array
    {
        $existingBarangIds = SarprasKebutuhan::query()
            ->where('tahun_rencana', $tahunRencana)
            ->where('status', '!=', SarprasKebutuhan::STATUS_DITOLAK)
            ->whereNotNull('barang_referensi_id')
            ->pluck('barang_referensi_id')
            ->all();

        $existingRehabRuanganIds = SarprasKebutuhan::query()
            ->where('tahun_rencana', $tahunRencana)
            ->where('status', '!=', SarprasKebutuhan::STATUS_DITOLAK)
            ->where('jenis_kebutuhan', SarprasKebutuhan::JENIS_REHABILITASI_RUANG)
            ->whereNotNull('ruangan_id')
            ->pluck('ruangan_id')
            ->all();

        $suggestions = [];

        $damagedBarangs = SarprasBarang::query()
            ->with('ruangan:id,nama_ruangan,kode_ruangan')
            ->where('status_aset', '!=', SarprasBarang::STATUS_DIHAPUSKAN)
            ->where('jumlah_rusak_berat', '>', 0)
            ->when($existingBarangIds !== [], fn ($q) => $q->whereNotIn('id', $existingBarangIds))
            ->orderByDesc('jumlah_rusak_berat')
            ->get();

        foreach ($damagedBarangs as $b) {
            $suggestions[] = [
                'source_key' => "barang:{$b->id}",
                'tahun_rencana' => $tahunRencana,
                'ruangan_id' => $b->ruangan_id,
                'ruangan_nama' => $b->ruangan?->nama_ruangan ?? 'Belum Ditempatkan',
                'barang_referensi_id' => $b->id,
                'jenis_kebutuhan' => SarprasKebutuhan::JENIS_PENGGANTIAN_RUSAK,
                'kategori_kib' => $b->kategori_kib,
                'nama_kebutuhan' => "Penggantian {$b->nama_barang}",
                'spesifikasi' => $b->merk_model,
                'volume' => (float) $b->jumlah_rusak_berat,
                'satuan' => 'unit',
                'estimasi_harga_satuan' => (float) $b->harga_satuan,
                'sumber_dana_rencana' => 'BOSP Reguler',
                'prioritas' => 'tinggi',
                'alasan_kebutuhan' => "Terdapat {$b->jumlah_rusak_berat} unit {$b->nama_barang} dalam kondisi Rusak Berat (Kode {$b->kode_barang}).",
            ];
        }

        $damagedRuangans = SarprasRuangan::query()
            ->where('is_active', true)
            ->whereIn('kondisi_ruangan', ['rusak_sedang', 'rusak_berat'])
            ->when($existingRehabRuanganIds !== [], fn ($q) => $q->whereNotIn('id', $existingRehabRuanganIds))
            ->get();

        foreach ($damagedRuangans as $r) {
            $labelKondisi = SarprasRuangan::KONDISI[$r->kondisi_ruangan] ?? $r->kondisi_ruangan;
            $suggestions[] = [
                'source_key' => "ruangan:{$r->id}",
                'tahun_rencana' => $tahunRencana,
                'ruangan_id' => $r->id,
                'ruangan_nama' => $r->nama_ruangan,
                'barang_referensi_id' => null,
                'jenis_kebutuhan' => SarprasKebutuhan::JENIS_REHABILITASI_RUANG,
                'kategori_kib' => 'kib_c',
                'nama_kebutuhan' => "Rehabilitasi {$r->nama_ruangan}",
                'spesifikasi' => $r->luas_m2 ? "Luas ruangan ±{$r->luas_m2} m²" : null,
                'volume' => 1.0,
                'satuan' => 'paket',
                'estimasi_harga_satuan' => 0.0,
                'sumber_dana_rencana' => $r->kondisi_ruangan === 'rusak_berat' ? 'DAK Fisik' : 'BOSP Reguler',
                'prioritas' => 'tinggi',
                'alasan_kebutuhan' => "Ruangan {$r->nama_ruangan} ({$r->kode_ruangan}) berstatus kondisi {$labelKondisi}.",
            ];
        }

        return $suggestions;
    }

    /**
     * Push a SarprasKebutuhan row into a draft PbdPlan as a PbdArkasItem.
     *
     * @param  array<string, mixed>  $options
     */
    public function pushToPbdArkas(SarprasKebutuhan $kebutuhan, PbdPlan $plan, array $options = [], ?int $userId = null): PbdArkasItem
    {
        if ($plan->isFinal()) {
            throw ValidationException::withMessages([
                'pbd_plan_id' => 'Rencana PBD sudah berstatus FINAL dan terkunci. Pilih rencana berstatus Draft.',
            ]);
        }

        if (in_array($kebutuhan->status, [SarprasKebutuhan::STATUS_MASUK_PBD, SarprasKebutuhan::STATUS_TEREALISASI], true)) {
            throw ValidationException::withMessages([
                'kebutuhan' => 'Usulan kebutuhan ini sudah dikirim ke PBD ARKAS atau telah terealisasi.',
            ]);
        }

        return DB::transaction(function () use ($kebutuhan, $plan, $options, $userId): PbdArkasItem {
            $locked = SarprasKebutuhan::whereKey($kebutuhan->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [SarprasKebutuhan::STATUS_MASUK_PBD, SarprasKebutuhan::STATUS_TEREALISASI], true)) {
                throw ValidationException::withMessages([
                    'kebutuhan' => 'Usulan kebutuhan ini sudah dikirim ke PBD ARKAS.',
                ]);
            }

            $rkjpItemId = ! empty($options['rkjp_item_id']) ? (int) $options['rkjp_item_id'] : null;
            $rkjpItem = $rkjpItemId
                ? PbdRkjpItem::where('pbd_plan_id', $plan->id)->whereKey($rkjpItemId)->first()
                : null;

            if (! $rkjpItem) {
                $nextUrutan = (int) PbdRkjpItem::where('pbd_plan_id', $plan->id)->max('urutan') + 1;
                $rkjpItem = PbdRkjpItem::create([
                    'pbd_plan_id' => $plan->id,
                    'kode_indikator' => 'D.4',
                    'capaian_level' => PbdRaporIndicator::CAPAIAN_SEDANG,
                    'identifikasi' => 'Pemenuhan & Pemeliharaan Sarana Prasarana Sekolah',
                    'akar_masalah' => $locked->alasan_kebutuhan ?: 'Kebutuhan sarpras pendukung pembelajaran dan keamanan sekolah',
                    'kegiatan_benahi' => trim((string) ($options['kegiatan_benahi'] ?? 'Pemenuhan dan pemeliharaan sarpras sekolah')),
                    'penjelasan_implementasi' => trim((string) ($locked->nama_kebutuhan.($locked->spesifikasi ? ' — '.$locked->spesifikasi : ''))),
                    'butuh_biaya' => true,
                    'urutan' => $nextUrutan,
                ]);
            }

            $nextArkasUrutan = (int) PbdArkasItem::where('pbd_plan_id', $plan->id)->max('urutan') + 1;
            $kegiatanArkas = trim((string) ($options['kegiatan_arkas'] ?? match ($locked->jenis_kebutuhan) {
                SarprasKebutuhan::JENIS_REHABILITASI_RUANG, SarprasKebutuhan::JENIS_PEMELIHARAAN => 'Pemeliharaan Sarana dan Prasarana Sekolah',
                default => 'Pengadaan Sarana dan Prasarana Sekolah',
            }));

            $arkasItem = PbdArkasItem::create([
                'pbd_plan_id' => $plan->id,
                'rkjp_item_id' => $rkjpItem->id,
                'kegiatan_benahi' => $rkjpItem->kegiatan_benahi,
                'penjelasan_implementasi' => $rkjpItem->penjelasan_implementasi,
                'kegiatan_arkas' => $kegiatanArkas,
                'uraian_kegiatan_arkas' => $locked->nama_kebutuhan,
                'kode_rekening_ref' => $locked->kode_rekening_ref,
                'id_barang_ssh' => $locked->id_barang_ssh,
                'bulan_dianggarkan' => trim((string) ($options['bulan_dianggarkan'] ?? 'Jan')),
                'jumlah' => (float) $locked->volume,
                'satuan' => $locked->satuan ?: 'unit',
                'harga_satuan' => (float) $locked->estimasi_harga_satuan,
                'sumber_input' => 'sarpras',
                'urutan' => $nextArkasUrutan,
            ]);

            $locked->update([
                'status' => SarprasKebutuhan::STATUS_MASUK_PBD,
                'pbd_plan_id' => $plan->id,
                'pbd_arkas_item_id' => $arkasItem->id,
                'updated_by' => $userId,
            ]);

            return $arkasItem;
        });
    }
}
