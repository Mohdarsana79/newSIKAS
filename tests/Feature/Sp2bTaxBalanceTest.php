<?php

namespace Tests\Feature;

use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenerimaanDana;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SilpaBukuKasUmum;
use App\Models\SilpaPenerimaanDana;
use App\Models\SilpaPenganggaran;
use App\Models\User;
use App\Services\BukuKasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Sp2bTaxBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private SekolahProfile $sekolah;

    private Penganggaran $penganggaran;

    private KodeKegiatan $kegiatan;

    private RekeningBelanja $rekening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji SP2B Pajak',
            'npsn' => config('app.npsn_code') ?: '20288123',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Cibadak',
            'kabupaten_kota' => 'Kab. Sukabumi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Pendidikan No. 9',
        ]);

        $this->bendahara = User::factory()->create([
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '03.01.01',
            'program' => 'Pengembangan Standar Proses',
            'sub_program' => 'Pembelajaran',
            'uraian' => 'Belanja Operasional Pembelajaran',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasi',
        ]);
    }

    public function test_sp2b_august_and_tahap_2_exclude_tahap_1_unpaid_tax_remitted_in_august(): void
    {
        // Tahap 1 cair Maret Rp 13.630.000, dibelanjakan penuh Maret–April (total pajak 661.531 baru disetor Agustus)
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-03-01',
            'jumlah_dana' => 13630000,
            'saldo_awal' => 0,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $this->penganggaran->id,
            'tanggal_penarikan' => '2026-03-05',
            'jumlah_penarikan' => 13630000,
        ]);

        BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'id_transaksi' => 'BKU-01',
            'tanggal_transaksi' => '2026-03-09',
            'uraian' => 'Belanja Tahap 1',
            'jenis_transaksi' => 'tunai',
            'anggaran' => 13630000,
            'dibelanjakan' => 13630000,
            'total_transaksi_kotor' => 13630000,
            'total_pajak' => 661531,
            'total_pajak_daerah' => 0,
            'ntpn' => '504C12MEUJBA9B15',
            'tanggal_lapor' => '2026-08-08',
            'is_bunga_record' => false,
        ]);

        // BKP Tunai sebelum Agustus memang masih menampung kas fisik titipan pajak Rp 661.531
        $svc = app(BukuKasService::class);
        $this->assertEquals(661531.0, (float) $svc->hitungSaldoTunaiSebelumBulan($this->penganggaran->id, 8));

        // Tahap 2 cair Agustus Rp 13.630.000, belum ada belanja di Agustus
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 2',
            'tanggal_terima' => '2026-08-10',
            'jumlah_dana' => 13630000,
            'saldo_awal' => 0,
        ]);

        $augRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'bulan',
                'bulan' => 8,
            ]));

        $augRes->assertOk()->assertJson([
            'saldo_awal' => 0,
            'pendapatan' => 13630000,
            'belanja' => 0,
            'saldo_akhir' => 13630000,
        ]);

        // Seluruh Tahap 2 (13.630.000) dibelanjakan pada Oktober–Desember
        BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'id_transaksi' => 'BKU-02',
            'tanggal_transaksi' => '2026-10-09',
            'uraian' => 'Belanja Tahap 2',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 13630000,
            'dibelanjakan' => 13630000,
            'total_transaksi_kotor' => 13630000,
            'total_pajak' => 0,
            'is_bunga_record' => false,
        ]);

        $tahap2Res = $this->actingAs($this->bendahara)
            ->getJson(route('api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'tahap',
                'tahap' => '2',
            ]));

        $tahap2Res->assertOk()->assertJson([
            'saldo_awal' => 0,
            'pendapatan' => 13630000,
            'belanja' => 13630000,
            'saldo_akhir' => 0,
        ]);
    }

    public function test_sp2b_december_excludes_october_tax_remitted_in_december(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 2',
            'tanggal_terima' => '2026-08-10',
            'jumlah_dana' => 2000000,
            'saldo_awal' => 0,
        ]);

        // Belanja Oktober Rp 1.195.000 ber-pajak Rp 12.000 yang disetor 14 Desember
        BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'id_transaksi' => 'BKU-OCT-01',
            'tanggal_transaksi' => '2026-10-09',
            'uraian' => 'Belanja Oktober berpajak',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 1195000,
            'dibelanjakan' => 1195000,
            'total_transaksi_kotor' => 1195000,
            'total_pajak' => 12000,
            'total_pajak_daerah' => 0,
            'ntpn' => '516545BNL23UT8VK',
            'tanggal_lapor' => '2026-12-14',
            'is_bunga_record' => false,
        ]);

        // Belanja Desember tepat memakai seluruh sisa dana murni Rp 805.000
        BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'id_transaksi' => 'BKU-DEC-01',
            'tanggal_transaksi' => '2026-12-10',
            'uraian' => 'Belanja penutup Desember',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 805000,
            'dibelanjakan' => 805000,
            'total_transaksi_kotor' => 805000,
            'total_pajak' => 0,
            'is_bunga_record' => false,
        ]);

        // BKP Bank fisik sebelum Desember menunjukkan Rp 817.000 (termasuk titipan Rp 12.000)
        $svc = app(BukuKasService::class);
        $this->assertEquals(817000.0, (float) $svc->hitungSaldoBankSebelumBulan($this->penganggaran->id, 12));

        // SP2B Desember wajib mencatat Saldo Awal = 805.000, Belanja = 805.000, Saldo Akhir = 0
        $decRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'bulan',
                'bulan' => 12,
            ]));

        $decRes->assertOk()->assertJson([
            'saldo_awal' => 805000,
            'pendapatan' => 0,
            'belanja' => 805000,
            'saldo_akhir' => 0,
        ]);
    }

    public function test_pure_balance_avoids_per_bucket_clamping_distortion_across_tunai_and_bank(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 1000000,
            'saldo_awal' => 0,
        ]);

        // Penarikan Tunai Rp 400.000 namun Belanja Tunai tercatat Rp 500.000 (selisih Rp 100.000)
        PenarikanTunai::create([
            'penganggaran_id' => $this->penganggaran->id,
            'tanggal_penarikan' => '2026-01-12',
            'jumlah_penarikan' => 400000,
        ]);

        BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'id_transaksi' => 'BKU-CLAMP-01',
            'tanggal_transaksi' => '2026-01-15',
            'uraian' => 'Belanja melebihi tarikan tunai',
            'jenis_transaksi' => 'tunai',
            'anggaran' => 500000,
            'dibelanjakan' => 500000,
            'total_transaksi_kotor' => 500000,
            'total_pajak' => 0,
            'is_bunga_record' => false,
        ]);

        $svc = app(BukuKasService::class);
        // Dana murni harus 1.000.000 - 500.000 = 500.000 (bukan 0 + 600.000 = 600.000)
        $this->assertEquals(500000.0, $svc->hitungSaldoDanaMurniSebelumBulan($this->penganggaran->id, 2));
        $this->assertEquals(500000.0, $svc->hitungSaldoDanaMurniSampaiTanggal($this->penganggaran->id, '2026-02-01', false));
    }

    public function test_bosda_dynamic_cutoff_sp2b_tahap_2_excludes_tahap_1_unpaid_tax(): void
    {
        $bosdaPenganggaran = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 40000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-BOSDA-01/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-BOSDA-01/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        BosdaPenerimaanDana::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 1',
            'tanggal_terima' => '2026-03-01',
            'jumlah_dana' => 5000000,
        ]);

        BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BKU-BOSDA-01',
            'uraian' => 'Belanja BOSDA Tahap 1',
            'total_transaksi_kotor' => 5000000,
            'dibelanjakan' => 5000000,
            'total_pajak' => 250000,
            'ntpn' => 'BOSDA12345',
            'tanggal_lapor' => '2026-10-15',
            'is_bunga_record' => false,
        ]);

        BosdaPenerimaanDana::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 2',
            'tanggal_terima' => '2026-09-01',
            'jumlah_dana' => 10000000,
        ]);

        BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-11-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BKU-BOSDA-02',
            'uraian' => 'Belanja BOSDA Tahap 2',
            'total_transaksi_kotor' => 10000000,
            'dibelanjakan' => 10000000,
            'total_pajak' => 0,
            'is_bunga_record' => false,
        ]);

        // BKP Bank fisik sebelum cutoff 1 September tetap menampung titipan pajak Rp 250.000
        $bosdaSvc = new BukuKasService('bosda');
        $this->assertEquals(250000.0, (float) $bosdaSvc->hitungSaldoBankSampaiTanggal($bosdaPenganggaran->id, '2026-09-01', false));

        $res = $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'tahap',
                'tahap' => '2',
            ]));

        $res->assertOk()->assertJson([
            'saldo_awal' => 0,
            'pendapatan' => 10000000,
            'belanja' => 10000000,
            'saldo_akhir' => 0,
        ]);
    }

    public function test_kinerja_and_silpa_variants_also_exclude_unpaid_tax_from_sp2b_balance(): void
    {
        // Varian Kinerja
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 20000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-KNR-01/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-KNR-01/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        KinerjaPenerimaanDana::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'sumber_dana' => 'BOSP Kinerja Tahap 1',
            'tanggal_terima' => '2026-04-01',
            'jumlah_dana' => 5000000,
            'saldo_awal' => 0,
        ]);

        KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-05-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BKU-KNR-01',
            'uraian' => 'Belanja Kinerja Tahap 1',
            'total_transaksi_kotor' => 5000000,
            'dibelanjakan' => 5000000,
            'total_pajak' => 150000,
            'ntpn' => 'KNR999',
            'tanggal_lapor' => '2026-08-05',
            'is_bunga_record' => false,
        ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('kinerja-api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'bulan',
                'bulan' => 8,
            ]))
            ->assertOk()
            ->assertJson([
                'saldo_awal' => 0,
                'pendapatan' => 0,
                'belanja' => 0,
                'saldo_akhir' => 0,
            ]);

        // Varian SiLPA
        $silpaPenganggaran = SilpaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-SLP-01/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-SLP-01/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        SilpaPenerimaanDana::create([
            'silpa_penganggaran_id' => $silpaPenganggaran->id,
            'sumber_dana' => 'SiLPA BOSP Reguler',
            'tanggal_terima' => '2026-02-01',
            'jumlah_dana' => 3000000,
            'saldo_awal' => 0,
        ]);

        SilpaBukuKasUmum::create([
            'silpa_penganggaran_id' => $silpaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BKU-SLP-01',
            'uraian' => 'Belanja SiLPA',
            'total_transaksi_kotor' => 3000000,
            'dibelanjakan' => 3000000,
            'total_pajak' => 75000,
            'ntpn' => 'SLP888',
            'tanggal_lapor' => '2026-09-01',
            'is_bunga_record' => false,
        ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('silpa-api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'bulan',
                'bulan' => 9,
            ]))
            ->assertOk()
            ->assertJson([
                'saldo_awal' => 0,
                'pendapatan' => 0,
                'belanja' => 0,
                'saldo_akhir' => 0,
            ]);
    }
}
