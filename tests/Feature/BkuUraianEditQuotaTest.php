<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\RkasPerubahan;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BkuUraianEditQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_bku_oktober_preserves_sisa_volume_when_november_bku_linked_to_juli_plan(): void
    {
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Kuota Edit BKU',
            'npsn' => '40207777',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 77',
        ]);

        $bendahara = User::factory()->create([
            'username' => 'bendahara_edit_kuota',
            'role' => 'bendahara',
        ]);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Kepala Uji',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Ibu Bendahara Uji',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Uji',
            'status_persetujuan' => 'disetujui',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 2',
            'tanggal_terima' => '2026-08-01',
            'jumlah_dana' => 5000000,
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '06.03.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'KKG',
            'uraian' => 'Kegiatan KKG',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0052',
            'rincian_objek' => 'Belanja Makanan dan Minuman Rapat',
            'kategori' => 'Barang dan Jasa',
        ]);

        $plans = [];
        foreach (['Juli' => 8, 'Agustus' => 6, 'September' => 6, 'Oktober' => 6, 'November' => 6] as $bulan => $qty) {
            $plans[$bulan] = RkasPerubahan::create([
                'penganggaran_id' => $penganggaran->id,
                'kode_id' => $kegiatan->id,
                'kode_rekening_id' => $rekening->id,
                'uraian' => 'Konsumsi KKG',
                'bulan' => $bulan,
                'jumlah' => $qty,
                'satuan' => 'orang / kali',
                'harga_satuan' => 30000,
            ]);
        }

        $bkuSep = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'tanggal_transaksi' => '2026-09-14',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => '055/THP-II/2026',
            'uraian' => 'Belanja Makanan dan Minuman Rapat',
            'anggaran' => 180000,
            'dibelanjakan' => 600000,
            'total_transaksi_kotor' => 600000,
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bkuSep->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'rkas_perubahan_id' => $plans['September']->id,
            'uraian' => 'Konsumsi KKG',
            'satuan' => 'orang / kali',
            'harga_satuan' => 30000,
            'volume' => 20,
            'jumlah' => 600000,
        ]);

        $bkuOkt = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'tanggal_transaksi' => '2026-10-13',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => '087/THP-II/2026',
            'uraian' => 'Belanja Makanan dan Minuman Rapat',
            'anggaran' => 180000,
            'dibelanjakan' => 180000,
            'total_transaksi_kotor' => 180000,
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bkuOkt->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'rkas_perubahan_id' => $plans['September']->id,
            'uraian' => 'Konsumsi KKG',
            'satuan' => 'orang / kali',
            'harga_satuan' => 30000,
            'volume' => 6,
            'jumlah' => 180000,
        ]);

        $bkuNov = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'tanggal_transaksi' => '2026-11-13',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => '096/THP-II/2026',
            'uraian' => 'Belanja Makanan dan Minuman Rapat',
            'anggaran' => 180000,
            'dibelanjakan' => 180000,
            'total_transaksi_kotor' => 180000,
        ]);

        // FIFO assigns November BKU onto Juli RkasPerubahan row
        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bkuNov->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'rkas_perubahan_id' => $plans['Juli']->id,
            'uraian' => 'Konsumsi KKG',
            'satuan' => 'orang / kali',
            'harga_satuan' => 30000,
            'volume' => 6,
            'jumlah' => 180000,
        ]);

        $uraianResp = $this->actingAs($bendahara)->getJson(route('api.bku.uraian', [
            'tahun' => 2026,
            'bulan' => 'Oktober',
            'rekeningId' => $rekening->id,
            'kegiatan_id' => $kegiatan->id,
            'exclude_bku_id' => $bkuOkt->id,
        ]));

        $uraianResp->assertOk()->assertJsonPath('success', true);
        $items = $uraianResp->json('data');
        $this->assertCount(1, $items);
        $this->assertSame(6, (int) $items[0]['sisa_volume']);

        $kegResp = $this->actingAs($bendahara)->getJson(route('api.bku.kegiatan-rekening', [
            'tahun' => 2026,
            'bulan' => 'Oktober',
            'exclude_bku_id' => $bkuOkt->id,
        ]));
        $kegResp->assertOk()->assertJsonPath('success', true);
        $this->assertNotEmpty($kegResp->json('kegiatan_list'));
        $this->assertNotEmpty($kegResp->json('rekening_list'));

        $updateResp = $this->actingAs($bendahara)->put(route('bku.update', ['id' => $bkuOkt->id]), [
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => [$kegiatan->id],
            'kode_rekening_id' => [$rekening->id],
            'tanggal_nota' => '2026-10-13',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => '087-REVISI/THP-II/2026',
            'nama_toko' => 'Warung KKG',
            'nama_penerima_pembayaran' => null,
            'alamat_toko' => 'Jl. Pendidikan No. 77',
            'nomor_telepon' => null,
            'npwp' => '-',
            'bulan' => 'Oktober',
            'uraian_items' => [[
                'id' => $items[0]['id'],
                'uraian_text' => 'Konsumsi KKG',
                'satuan' => 'orang / kali',
                'jumlah_belanja' => 180000,
                'volume' => 6,
                'harga_satuan' => 30000,
                'kegiatan_id' => $kegiatan->id,
                'rekening_id' => $rekening->id,
            ]],
        ]);

        $updateResp->assertSessionHasNoErrors();
        $updateResp->assertSessionHas('success');
        $this->assertDatabaseHas('buku_kas_umums', [
            'id' => $bkuOkt->id,
            'id_transaksi' => '087-REVISI/THP-II/2026',
            'dibelanjakan' => 180000,
        ]);
    }
}
