<?php

namespace Tests\Feature;

use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\Ai\Audit\Scanners\BkpPajakAuditScanner;
use App\Services\BukuKasService;
use App\Services\RekapPajakSettingService;
use App\Services\SmartNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BkuLaporPajakDaerahTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Lapor Pajak Daerah',
            'npsn' => config('app.npsn_code') ?: '40209922',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 22',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_pajak_daerah',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 25000000,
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

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Pelaksanaan Kegiatan',
            'uraian' => 'Belanja Konsumsi Rapat',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0052',
            'rincian_objek' => 'Belanja Makanan dan Minuman Rapat',
            'kategori' => 'Barang dan Jasa',
        ]);
    }

    private function createDualTaxBku(array $overrides = []): BukuKasUmum
    {
        return BukuKasUmum::create(array_merge([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU05',
            'uraian' => 'Belanja Makanan dan Minuman Rapat',
            'uraian_opsional' => 'Snack dan Nasi Kotak Rapat',
            'total_transaksi_kotor' => 160000,
            'pajak' => 'PPh 23',
            'persen_pajak' => 2,
            'total_pajak' => 3200,
            'pajak_daerah' => 'PB1',
            'persen_pajak_daerah' => 10,
            'total_pajak_daerah' => 16000,
            'is_bunga_record' => false,
        ], $overrides));
    }

    public function test_lapor_pajak_daerah_saves_independently_across_variants_without_touching_central_tax(): void
    {
        $bku = $this->createDualTaxBku([
            'tanggal_lapor' => '2026-03-20',
            'kode_masa_pajak' => '032026',
            'ntpn' => '081562MEKE6UDEOS',
        ]);

        $this->actingAs($this->bendahara)
            ->post(route('bku.lapor-pajak-daerah', $bku->id), [
                'tanggal_lapor_pajak_daerah' => '2026-03-25',
                'nomor_bukti_lapor_pajak_daerah' => '  SSPD-2026-0091  ',
            ])
            ->assertRedirect();

        $bku->refresh();
        $this->assertSame('2026-03-25', substr((string) $bku->tanggal_lapor_pajak_daerah, 0, 10));
        $this->assertSame('SSPD-2026-0091', $bku->nomor_bukti_lapor_pajak_daerah);

        // Pajak pusat tetap tidak berubah
        $this->assertSame('2026-03-20', substr((string) $bku->tanggal_lapor, 0, 10));
        $this->assertSame('032026', $bku->kode_masa_pajak);
        $this->assertSame('081562MEKE6UDEOS', $bku->ntpn);

        // Uji juga varian kinerja
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 5000000,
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

        $kinerjaBku = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-12',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BNU01',
            'uraian' => 'Konsumsi Workshop Kinerja',
            'total_transaksi_kotor' => 500000,
            'pajak_daerah' => 'PB1',
            'persen_pajak_daerah' => 10,
            'total_pajak_daerah' => 50000,
            'is_bunga_record' => false,
        ]);

        $this->actingAs($this->bendahara)
            ->post(route('kinerja-bku.lapor-pajak-daerah', $kinerjaBku->id), [
                'tanggal_lapor_pajak_daerah' => '2026-04-18',
                'nomor_bukti_lapor_pajak_daerah' => 'SSPD-KIN-77',
            ])
            ->assertRedirect();

        $kinerjaBku->refresh();
        $this->assertSame('2026-04-18', substr((string) $kinerjaBku->tanggal_lapor_pajak_daerah, 0, 10));
        $this->assertSame('SSPD-KIN-77', $kinerjaBku->nomor_bukti_lapor_pajak_daerah);
    }

    public function test_lapor_pajak_daerah_validation_rejects_blank_proof_missing_date_and_zero_local_tax(): void
    {
        $bkuWithTax = $this->createDualTaxBku();
        $bkuWithoutLocalTax = $this->createDualTaxBku([
            'id_transaksi' => 'BPU06',
            'pajak_daerah' => null,
            'persen_pajak_daerah' => null,
            'total_pajak_daerah' => 0,
        ]);

        $this->actingAs($this->bendahara);

        $this->postJson(route('bku.lapor-pajak-daerah', $bkuWithTax->id), [
            'tanggal_lapor_pajak_daerah' => '',
            'nomor_bukti_lapor_pajak_daerah' => '   ',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_lapor_pajak_daerah', 'nomor_bukti_lapor_pajak_daerah']);

        $this->postJson(route('bku.lapor-pajak-daerah', $bkuWithTax->id), [
            'tanggal_lapor_pajak_daerah' => '2026-03-20',
            'nomor_bukti_lapor_pajak_daerah' => '   ',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_bukti_lapor_pajak_daerah']);

        $this->postJson(route('bku.lapor-pajak-daerah', $bkuWithoutLocalTax->id), [
            'tanggal_lapor_pajak_daerah' => '2026-03-20',
            'nomor_bukti_lapor_pajak_daerah' => 'SSPD-INVALID',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nomor_bukti_lapor_pajak_daerah']);
    }

    public function test_central_and_local_taxes_are_booked_and_reported_independently_across_reports(): void
    {
        // Dana masuk Januari Rp 5.000.000, tarik tunai Maret Rp 1.000.000
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-15',
            'jumlah_dana' => 5000000,
            'saldo_awal' => 0,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $this->penganggaran->id,
            'tanggal_penarikan' => '2026-03-02',
            'jumlah_penarikan' => 1000000,
        ]);

        // Belanja Maret dengan Pajak Pusat (3.200) DAN Pajak Daerah (16.000)
        // Pajak Pusat disetor Maret, Pajak Daerah belum disetor
        $bku = $this->createDualTaxBku([
            'tanggal_transaksi' => '2026-03-10',
            'jenis_transaksi' => 'tunai',
            'total_pajak' => 3200,
            'ntpn' => 'NTPN-PUSAT-01',
            'tanggal_lapor' => '2026-03-20',
            'total_pajak_daerah' => 16000,
            'tanggal_lapor_pajak_daerah' => null,
            'nomor_bukti_lapor_pajak_daerah' => null,
        ]);

        // Tutup bulan Januari & Februari terlebih dahulu agar Maret aktif (sesuai aturan urutan getBulanStatus)
        foreach (['2026-01-31', '2026-02-28', '2026-03-31'] as $closingDate) {
            BukuKasUmum::create([
                'penganggaran_id' => $this->penganggaran->id,
                'tanggal_transaksi' => $closingDate,
                'jenis_transaksi' => 'non-tunai',
                'uraian' => 'Bunga Bank',
                'bunga_bank' => 0,
                'pajak_bunga_bank' => 0,
                'is_bunga_record' => true,
            ]);
        }

        $this->assertSame('lapor_pajak', $this->penganggaran->getBulanStatus()['Maret']);

        $svc = app(BukuKasService::class);
        // Sebelum April: hanya Pajak Pusat (3.200) yang sudah disetor; Pajak Daerah (16.000) masih jadi saldo pajak
        $this->assertEquals(16000.0, (float) $svc->hitungSaldoPajakSebelumBulan($this->penganggaran->id, 4, 2026));

        $this->actingAs($this->bendahara);

        // BKP Pajak Maret: harus tampil Setor Pajak Pusat (NTPN-PUSAT-01), TIDAK boleh tampil Setor Pajak PB 1
        $bkpPajakMaret = $this->getJson('/api/bkp-pajak/data?tahun=2026&bulan=maret')
            ->assertOk()
            ->json();
        $setorMaretUraians = collect($bkpPajakMaret['items'])->pluck('uraian')->implode(' | ');
        $this->assertStringContainsString('Setor Pajak PPh 23', $setorMaretUraians);
        $this->assertStringNotContainsString('Setor Pajak PB1', $setorMaretUraians);
        $this->assertStringNotContainsString('Setor Pajak PB 1', $setorMaretUraians);
        $this->assertEquals(16000.0, (float) $bkpPajakMaret['data']['saldo_akhir']);

        // BKP Umum Maret: tidak boleh muncul Setor Pajak Daerah sebelum SSPD diisi
        $bkpUmumMaret = $this->getJson('/api/bkp-umum/data?tahun=2026&bulan=maret')
            ->assertOk()
            ->json();
        $umumMaretUraians = collect($bkpUmumMaret['items'])->pluck('uraian')->implode(' | ');
        $this->assertStringContainsString('Setor Pajak PPh 23', $umumMaretUraians);
        $this->assertStringNotContainsString('Setor Pajak Daerah', $umumMaretUraians);

        // BKP Tunai Maret: Setor Pajak Daerah belum boleh muncul, saldo kas tunai masih menahan titipan PB1 16.000
        $bkpTunaiMaret = $this->getJson('/api/bkp-pembantu/data?tahun=2026&bulan=maret')
            ->assertOk()
            ->json();
        $tunaiMaretSetorPb1 = collect($bkpTunaiMaret['items'])->first(
            fn ($row) => str_contains((string) ($row['uraian'] ?? ''), 'Setor Pajak PB1')
        );
        $this->assertNull($tunaiMaretSetorPb1);
        // 1.000.000 (tarik) - 160.000 (belanja) + 16.000 (pajak daerah belum setor) = 856.000
        $this->assertEquals(856000.0, (float) $svc->getSaldoKasFromPembantu($this->penganggaran->id, 2026, 'Maret', 3));

        // Sekarang bendahara melaporkan Pajak Daerah di bulan April dengan nomor bukti SSPD
        $this->post(route('bku.lapor-pajak-daerah', $bku->id), [
            'tanggal_lapor_pajak_daerah' => '2026-04-06',
            'nomor_bukti_lapor_pajak_daerah' => 'SSPD-APRIL-998',
        ])->assertRedirect();

        // Status bulan Maret berubah menjadi 'closed' karena Pajak Pusat & Pajak Daerah sama-sama sudah dilaporkan
        $this->assertSame('closed', $this->penganggaran->fresh()->getBulanStatus()['Maret']);

        // Saldo pajak sebelum Mei (setelah April) kembali 0
        $this->assertEquals(0.0, (float) $svc->hitungSaldoPajakSebelumBulan($this->penganggaran->id, 5, 2026));

        // BKP Pajak April: muncul baris Setor Pajak PB1 dengan no_buku = SSPD-APRIL-998 dan saldo_akhir = 0
        $bkpPajakApril = $this->getJson('/api/bkp-pajak/data?tahun=2026&bulan=april')
            ->assertOk()
            ->json();
        $setorPb1April = collect($bkpPajakApril['items'])->first(
            fn ($row) => str_contains((string) ($row['uraian'] ?? ''), 'Setor Pajak PB1')
        );
        $this->assertNotNull($setorPb1April);
        $this->assertSame('SSPD-APRIL-998', $setorPb1April['no_buku']);
        $this->assertEquals(16000.0, (float) $setorPb1April['pb1']);
        $this->assertEquals(0.0, (float) $bkpPajakApril['data']['saldo_akhir']);

        // BKP Umum April: muncul Setor Pajak Daerah dengan no_bukti = SSPD-APRIL-998
        $bkpUmumApril = $this->getJson('/api/bkp-umum/data?tahun=2026&bulan=april')
            ->assertOk()
            ->json();
        $umumSetorPb1April = collect($bkpUmumApril['items'])->first(
            fn ($row) => str_contains((string) ($row['uraian'] ?? ''), 'Setor Pajak Daerah PB1')
        );
        $this->assertNotNull($umumSetorPb1April);
        $this->assertSame('SSPD-APRIL-998', $umumSetorPb1April['no_bukti']);

        // BKP Tunai April: muncul Setor Pajak PB1 dengan no_bukti = SSPD-APRIL-998
        $bkpTunaiApril = $this->getJson('/api/bkp-pembantu/data?tahun=2026&bulan=april')
            ->assertOk()
            ->json();
        $tunaiSetorPb1April = collect($bkpTunaiApril['items'])->first(
            fn ($row) => str_contains((string) ($row['uraian'] ?? ''), 'Setor Pajak PB1')
        );
        $this->assertNotNull($tunaiSetorPb1April);
        $this->assertSame('SSPD-APRIL-998', $tunaiSetorPb1April['no_bukti']);

        // Pastikan setting "Sesuaikan Tanggal Setor Pajak dengan Tanggal Belanja" memindahkan Setor Pajak Daerah ke Maret
        $settingSvc = app(RekapPajakSettingService::class);
        $settingSvc->update([
            'nonaktifkan_pajak_bkp_tunai' => false,
            'nonaktifkan_pajak_bkp_bank' => false,
            'sesuaikan_setor_pajak_tanggal_belanja' => true,
        ]);
        $settingSvc->clearCache();

        $bkpPajakMaretSynced = $this->getJson('/api/bkp-pajak/data?tahun=2026&bulan=maret')
            ->assertOk()
            ->json();
        $setorPb1MaretSynced = collect($bkpPajakMaretSynced['items'])->first(
            fn ($row) => str_contains((string) ($row['uraian'] ?? ''), 'Setor Pajak PB1')
        );
        $this->assertNotNull($setorPb1MaretSynced);
        $this->assertSame('SSPD-APRIL-998', $setorPb1MaretSynced['no_buku']);
        $this->assertEquals(0.0, (float) $bkpPajakMaretSynced['data']['saldo_akhir']);

        // Uji juga BKP Bank (non-tunai) menggunakan no_bukti SSPD
        $settingSvc->update([
            'nonaktifkan_pajak_bkp_tunai' => false,
            'nonaktifkan_pajak_bkp_bank' => false,
            'sesuaikan_setor_pajak_tanggal_belanja' => false,
        ]);
        $settingSvc->clearCache();

        $this->createDualTaxBku([
            'id_transaksi' => 'BNU-09',
            'tanggal_transaksi' => '2026-05-05',
            'jenis_transaksi' => 'non-tunai',
            'total_pajak' => 0,
            'total_pajak_daerah' => 25000,
            'tanggal_lapor_pajak_daerah' => '2026-05-12',
            'nomor_bukti_lapor_pajak_daerah' => 'SSPD-BANK-55',
        ]);

        $bkpBankMei = $this->getJson('/api/bkp-bank/data?tahun=2026&bulan=mei')
            ->assertOk()
            ->json();
        $bankSetorPb1 = collect($bkpBankMei['items'])->first(
            fn ($row) => ($row['type'] ?? null) === 'setor_pajak_daerah'
        );
        $this->assertNotNull($bankSetorPb1);
        $this->assertSame('SSPD-BANK-55', $bankSetorPb1['no_bukti']);
        $this->assertEquals(25000.0, (float) $bankSetorPb1['pengeluaran']);

        // Cek endpoint BKP Pajak PDF tidak error dan tetap mengembalikan response 200 PDF
        $pdfRes = $this->get('/bkp-pajak/cetak?tahun=2026&bulan=april');
        $pdfRes->assertOk();
    }

    public function test_bosda_variant_notifications_audit_scanner_and_update_clearing_local_tax(): void
    {
        $bosdaPenganggaran = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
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

        // Transaksi BOSDA khusus Pajak Daerah (tanpa Pajak Pusat) — belum dilaporkan
        $bosdaBku = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-06-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BOSDA-01',
            'uraian' => 'Konsumsi Rapat BOSDA',
            'dibelanjakan' => 400000,
            'total_transaksi_kotor' => 400000,
            'total_pajak' => 0,
            'pajak_daerah' => 'PB1',
            'persen_pajak_daerah' => 10,
            'total_pajak_daerah' => 40000,
            'is_bunga_record' => false,
        ]);

        // SmartNotificationService & BkpPajakAuditScanner wajib mendeteksi PB1 yang belum lapor
        $notifSvc = app(SmartNotificationService::class);
        $summaryBefore = $notifSvc->getPajakSummaryForVariant('bosda');
        $this->assertNotEmpty($summaryBefore);
        $this->assertSame('terima_pajak', $summaryBefore[0]['type']);
        $detailsBefore = $notifSvc->getPajakDetailsForVariant('bosda', 'terima_pajak', 6, 2026);
        $this->assertCount(1, $detailsBefore);
        $this->assertStringContainsString('PB1', $detailsBefore[0]['uraian']);

        $scanner = new class(app(BukuKasService::class)) extends BkpPajakAuditScanner
        {
            protected function getPeriodTransactions(string $variant, $penganggaran, int $tahun, int $startMonth, int $endMonth)
            {
                return BosdaBukuKasUmum::where('bosda_penganggaran_id', $penganggaran->id)
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->orderBy('tanggal_transaksi', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            }
        };
        $scanBefore = $scanner->scanDeterministic($this->bendahara, 'bosda', 2026, 'bulan', 'juni', $bosdaPenganggaran);
        $this->assertSame(1, $scanBefore['summary']['transaksi_pajak_count']);
        $this->assertSame(1, $scanBefore['summary']['pajak_tanpa_ntpn_count']);
        $this->assertEquals(40000.0, (float) $scanBefore['summary']['saldo_pajak_mengendap']);

        // Laporkan PB1 BOSDA via route bosda-bku.lapor-pajak-daerah
        $this->actingAs($this->bendahara)
            ->post(route('bosda-bku.lapor-pajak-daerah', $bosdaBku->id), [
                'tanggal_lapor_pajak_daerah' => '2026-06-15',
                'nomor_bukti_lapor_pajak_daerah' => 'SSPD-BOSDA-007',
            ])
            ->assertRedirect();

        $scanAfter = $scanner->scanDeterministic($this->bendahara, 'bosda', 2026, 'bulan', 'juni', $bosdaPenganggaran);
        $this->assertSame(0, $scanAfter['summary']['pajak_tanpa_ntpn_count']);
        $this->assertEquals(0.0, (float) $scanAfter['summary']['saldo_pajak_mengendap']);

        $detailsSetor = $notifSvc->getPajakDetailsForVariant('bosda', 'setor_pajak', 6, 2026);
        $this->assertCount(1, $detailsSetor);
        $this->assertSame('SSPD-BOSDA-007', $detailsSetor[0]['ntpn']);

        // Verifikasi edit BKU reguler menghapus bukti lapor pajak daerah jika total_pajak_daerah dikosongkan ke 0
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 5000000,
            'saldo_awal' => 0,
        ]);

        $rkas = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Konsumsi Rapat',
            'bulan' => 'Februari',
            'jumlah' => 2,
            'satuan' => 'paket',
            'harga_satuan' => 160000,
        ]);

        $bkuEdit = $this->createDualTaxBku([
            'id_transaksi' => 'BNU-CLEAR-01',
            'tanggal_transaksi' => '2026-02-10',
            'jenis_transaksi' => 'non-tunai',
            'total_pajak' => 3200,
            'ntpn' => 'NTPN-EDIT-01',
            'tanggal_lapor' => '2026-02-15',
            'kode_masa_pajak' => '022026',
            'total_pajak_daerah' => 16000,
            'tanggal_lapor_pajak_daerah' => '2026-02-16',
            'nomor_bukti_lapor_pajak_daerah' => 'SSPD-EDIT-01',
        ]);

        $this->actingAs($this->bendahara)
            ->put(route('bku.update', $bkuEdit->id), [
                'penganggaran_id' => $this->penganggaran->id,
                'kode_kegiatan_id' => [$this->kegiatan->id],
                'kode_rekening_id' => [$this->rekening->id],
                'bulan' => 'Februari',
                'tanggal_nota' => '2026-02-10',
                'jenis_transaksi' => 'non-tunai',
                'nomor_nota' => 'BNU-CLEAR-01',
                'nama_toko' => 'Warung Konsumsi',
                'alamat_toko' => 'Jl. Merdeka No. 1',
                'npwp' => '01.234.567.8-901.000',
                'uraian_items' => [[
                    'id' => $rkas->id,
                    'uraian_text' => 'Konsumsi Rapat',
                    'satuan' => 'paket',
                    'jumlah_belanja' => 160000,
                    'volume' => 1,
                    'harga_satuan' => 160000,
                    'kegiatan_id' => $this->kegiatan->id,
                    'rekening_id' => $this->rekening->id,
                ]],
                'total_pajak' => 0,
                'total_pajak_daerah' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $bkuEdit->refresh();
        $this->assertEquals(0.0, (float) $bkuEdit->total_pajak);
        $this->assertNull($bkuEdit->ntpn);
        $this->assertNull($bkuEdit->tanggal_lapor);
        $this->assertNull($bkuEdit->kode_masa_pajak);
        $this->assertEquals(0.0, (float) $bkuEdit->total_pajak_daerah);
        $this->assertNull($bkuEdit->tanggal_lapor_pajak_daerah);
        $this->assertNull($bkuEdit->nomor_bukti_lapor_pajak_daerah);
    }
}
