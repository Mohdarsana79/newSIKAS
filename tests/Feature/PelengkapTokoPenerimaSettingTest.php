<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\Kwitansi;
use App\Models\PelengkapPrintSetting;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\TandaTerima;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PelengkapTokoPenerimaSettingTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepsek;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kodeKegiatan;

    protected RekeningBelanja $rekeningBelanja;

    protected PenerimaanDana $penerimaanDana;

    protected BukuKasUmum $bku;

    protected BukuKasUmumUraianDetail $detail;

    protected Kwitansi $kwitansi;

    protected TandaTerima $tandaTerima;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_setting',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_setting',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN 01 Contoh Maju',
            'npsn' => config('app.npsn_code') ?: '70001122',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Kecamatan Tengah',
            'kabupaten_kota' => 'Kota Contoh',
            'provinsi' => 'Provinsi Contoh',
            'alamat' => 'Jl. Pendidikan No. 1',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 100000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Ahmad Kepala, S.Pd',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Siti Bendahara, S.Pd',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'Budi Komite',
            'nip_kepala_sekolah' => '197501012000031001',
            'jenis_nip_kepala_sekolah' => 'NIP',
            'nip_bendahara' => '198505052010012005',
            'jenis_nip_bendahara' => 'NIP',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $this->kodeKegiatan = KodeKegiatan::create([
            'kode' => '05.08.01',
            'program' => 'Pengelolaan Pendidikan',
            'sub_program' => 'Operasional Sekolah',
            'uraian' => 'Belanja Perlengkapan Kantor',
        ]);

        $this->rekeningBelanja = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasional',
        ]);

        $this->penerimaanDana = PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'jumlah_dana' => 50000000,
            'tanggal_terima' => '2026-01-15',
        ]);

        $this->bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => 'BKU-SET-001',
            'tanggal_transaksi' => '2026-02-10',
            'uraian' => 'Pembelian Kertas HVS dan Tinta Printer',
            'uraian_opsional' => 'Belanja ATK Bulan Februari',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 750000,
            'dibelanjakan' => 750000,
            'total_transaksi_kotor' => 750000,
            'nama_toko' => 'CV. Sumber Makmur Jaya',
            'nama_penerima_pembayaran' => 'Rudi Hartono',
        ]);

        $this->detail = BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $this->bku->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'uraian' => 'Kertas HVS A4',
            'volume' => 10,
            'satuan' => 'Rim',
            'harga_satuan' => 75000,
            'jumlah' => 750000,
            'kondisi' => 'Baik',
        ]);

        $this->kwitansi = Kwitansi::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'kode_rekening_id' => $this->rekeningBelanja->id,
            'penerimaan_dana_id' => $this->penerimaanDana->id,
            'buku_kas_umum_id' => $this->bku->id,
            'bku_uraian_detail_id' => $this->detail->id,
        ]);

        $this->tandaTerima = TandaTerima::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'kode_rekening_id' => $this->rekeningBelanja->id,
            'penerimaan_dana_id' => $this->penerimaanDana->id,
            'buku_kas_umum_id' => $this->bku->id,
        ]);
    }

    public function test_kwitansi_settings_default_to_false_persist_across_variants_and_enforce_rbac(): void
    {
        $this->actingAs($this->bendahara)
            ->getJson(route('api.kwitansi.print-settings.get'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.show_toko_penerima', false);

        // Inertia page props reflect false initially on Kwitansi
        $this->actingAs($this->bendahara)
            ->get(route('kwitansi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('FiturPelengkap/Kwitansi/Index')
                ->where('showTokoPenerima', false)
            );

        // Enable Kwitansi setting
        $this->actingAs($this->bendahara)
            ->postJson(route('api.kwitansi.print-settings.save'), [
                'show_toko_penerima' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.show_toko_penerima', true);

        $this->assertTrue(PelengkapPrintSetting::showTokoPenerimaForKwitansi());

        // Verified persisted on Inertia & shared across variants (e.g., bosda)
        $this->actingAs($this->bendahara)
            ->get(route('bosda-kwitansi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('FiturPelengkap/Kwitansi/Index')
                ->where('showTokoPenerima', true)
            );

        // Disable Kwitansi setting
        $this->actingAs($this->bendahara)
            ->postJson(route('api.kwitansi.print-settings.save'), [
                'show_toko_penerima' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.show_toko_penerima', false);

        $this->assertFalse(PelengkapPrintSetting::showTokoPenerimaForKwitansi());

        // Tanda Terima index loads cleanly without toggle setting prop
        $this->actingAs($this->bendahara)
            ->get(route('tanda-terima.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('FiturPelengkap/TandaTerima/Index')
            );

        // RBAC: kepala_sekolah is read-only
        $this->actingAs($this->kepsek)
            ->getJson(route('api.kwitansi.print-settings.get'))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->postJson(route('api.kwitansi.print-settings.save'), ['show_toko_penerima' => true])
            ->assertForbidden();
    }

    public function test_kwitansi_all_four_formats_and_download_all_toggle_toko_penerima_rendering(): void
    {
        $parsedKode = [
            'kode_full' => '05.08.01',
            'kode_program' => '05',
            'kode_sub_program' => '05.08',
            'kode_uraian' => '05.08.01',
            'program' => 'Pengelolaan Pendidikan',
            'sub_program' => 'Operasional Sekolah',
            'uraian' => 'Belanja Perlengkapan Kantor',
        ];

        $singleBase = [
            'kwitansi' => $this->kwitansi,
            'parsedKode' => $parsedKode,
            'jumlahUangText' => 'Tujuh Ratus Lima Puluh Ribu Rupiah',
            'totalAmount' => 750000,
            'pajakData' => ['ppn' => 0, 'pph' => 0, 'pb1' => 0],
            'tanggalLunas' => '10 Februari 2026',
            'sekolah' => $this->sekolah,
            'ta' => '2026',
            'tahap' => 'I',
            'sumberDana' => 'BOSP Reguler',
            'fontSize' => '10pt',
        ];

        $singleViews = [
            'pelengkap.kwitansi_pdf',
            'pelengkap.kwitansi_dua_pdf',
            'pelengkap.kwitansi_tiga_pdf',
            'pelengkap.kwitansi_empat_pdf',
        ];

        foreach ($singleViews as $viewName) {
            $htmlOff = view($viewName, array_merge($singleBase, ['showTokoPenerima' => false]))->render();
            $this->assertStringContainsString('.....', $htmlOff, "{$viewName} OFF must show dots");
            $this->assertStringNotContainsString('Rudi Hartono', $htmlOff, "{$viewName} OFF must hide recipient name");
            $this->assertStringNotContainsString('CV. Sumber Makmur Jaya', $htmlOff, "{$viewName} OFF must hide shop name");

            $htmlOn = view($viewName, array_merge($singleBase, ['showTokoPenerima' => true]))->render();
            $this->assertStringContainsString('Rudi Hartono', $htmlOn, "{$viewName} ON must show recipient name");
            $this->assertStringContainsString('CV. Sumber Makmur Jaya', $htmlOn, "{$viewName} ON must show shop name");
        }

        // Download All formats (1-4)
        $itemCollection = [[
            'kwitansi' => $this->kwitansi,
            'parsedKode' => $parsedKode,
            'jumlahUangText' => 'Tujuh Ratus Lima Puluh Ribu Rupiah',
            'totalAmount' => 750000,
            'pajakData' => ['ppn' => 0, 'pph' => 0, 'pb1' => 0],
            'tanggalLunas' => '10 Februari 2026',
            'sekolah' => $this->sekolah,
            'tahapRoman' => 'THP-I',
            'tahap' => 'I',
            'ta' => '2026',
        ]];

        $allBase = [
            'kwitansis' => $itemCollection,
            'totalKwitansi' => 1,
            'tanggalDownload' => '03/12/2026 20:00',
            'sekolah' => $this->sekolah,
            'sumberDana' => 'BOSP Reguler',
            'fontSize' => '10pt',
        ];

        $allViews = [
            'pelengkap.download_all_pdf',
            'pelengkap.download_all_dua_pdf',
            'pelengkap.kwitansi_tiga_pdf_all',
            'pelengkap.kwitansi_empat_pdf_all',
        ];

        foreach ($allViews as $viewName) {
            $htmlOff = view($viewName, array_merge($allBase, ['showTokoPenerima' => false]))->render();
            $this->assertStringContainsString('.....', $htmlOff, "{$viewName} OFF must show dots");
            $this->assertStringNotContainsString('Rudi Hartono', $htmlOff, "{$viewName} OFF must hide recipient name");
            $this->assertStringNotContainsString('CV. Sumber Makmur Jaya', $htmlOff, "{$viewName} OFF must hide shop name");

            $htmlOn = view($viewName, array_merge($allBase, ['showTokoPenerima' => true]))->render();
            $this->assertStringContainsString('Rudi Hartono', $htmlOn, "{$viewName} ON must show recipient name");
            $this->assertStringContainsString('CV. Sumber Makmur Jaya', $htmlOn, "{$viewName} ON must show shop name");
        }

        // Edge cases on signature partial
        $onlyRecipientBku = (object) ['nama_penerima_pembayaran' => 'Andi Penerima', 'nama_toko' => ''];
        $htmlOnlyRecipient = view('pelengkap.partials.kwitansi_penerima_signature', [
            'bku' => $onlyRecipientBku,
            'showTokoPenerima' => true,
            'style' => 'block',
            'dots' => '..........',
        ])->render();
        $this->assertStringContainsString('Andi Penerima', $htmlOnlyRecipient);

        $identicalBku = (object) ['nama_penerima_pembayaran' => 'Toko Sama', 'nama_toko' => 'Toko Sama'];
        $htmlIdentical = view('pelengkap.partials.kwitansi_penerima_signature', [
            'bku' => $identicalBku,
            'showTokoPenerima' => true,
            'style' => 'inline',
            'dots' => '..........',
        ])->render();
        $this->assertSame(1, substr_count($htmlIdentical, 'Toko Sama'));

        $emptyBku = (object) ['nama_penerima_pembayaran' => '', 'nama_toko' => ''];
        $htmlEmptyFallback = view('pelengkap.partials.kwitansi_penerima_signature', [
            'bku' => $emptyBku,
            'showTokoPenerima' => true,
            'style' => 'block',
            'dots' => '..........',
        ])->render();
        $this->assertStringContainsString('..........', $htmlEmptyFallback);

        // HTTP PDF routes return valid application/pdf with setting ON
        PelengkapPrintSetting::updateFlag(PelengkapPrintSetting::COLUMN_KWITANSI, true);

        foreach (['kwitansi.pdf', 'kwitansi.pdf2', 'kwitansi.pdf3', 'kwitansi.pdf4', 'kwitansi.preview'] as $routeName) {
            $resp = $this->actingAs($this->bendahara)
                ->get(route($routeName, $this->kwitansi->id));
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('Content-Type'));
        }

        foreach (['kwitansi.download-all', 'kwitansi.download-all2', 'kwitansi.download-all3', 'kwitansi.download-all4'] as $routeName) {
            $resp = $this->actingAs($this->bendahara)
                ->get(route($routeName));
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('Content-Type'));
        }
    }

    public function test_tanda_terima_single_and_download_all_always_display_penerima_and_nama_toko(): void
    {
        $singleBase = [
            'sumberDana' => 'BOSP Reguler',
            'tandaTerima' => $this->tandaTerima,
            'kodeKegiatan' => $this->kodeKegiatan,
            'rekeningBelanja' => $this->rekeningBelanja,
            'bukuKasUmum' => $this->bku,
            'jumlahUangText' => 'Tujuh Ratus Lima Puluh Ribu Rupiah',
            'totalAmount' => 750000,
            'pajakPusat' => 0,
            'jumlahTerima' => 750000,
            'tanggalLunas' => '10 Februari 2026',
            'sekolah' => $this->sekolah,
            'fontSize' => '10pt',
        ];

        $singleHtml = view('pelengkap.tanda_terima_pdf', $singleBase)->render();
        $this->assertStringContainsString('Rudi Hartono', $singleHtml);
        $this->assertStringContainsString('CV. Sumber Makmur Jaya', $singleHtml);

        $allBase = [
            'sumberDana' => 'BOSP Reguler',
            'tandaTerimas' => [[
                'tandaTerima' => $this->tandaTerima,
                'penganggaran' => $this->penganggaran,
                'kodeKegiatan' => $this->kodeKegiatan,
                'rekeningBelanja' => $this->rekeningBelanja,
                'bukuKasUmum' => $this->bku,
                'jumlahUangText' => 'Tujuh Ratus Lima Puluh Ribu Rupiah',
                'totalAmount' => 750000,
                'pajakPusat' => 0,
                'jumlahTerima' => 750000,
                'tanggalLunas' => '10 Februari 2026',
            ]],
            'totalTandaTerima' => 1,
            'tanggalDownload' => '03/12/2026 20:00',
            'sekolah' => $this->sekolah,
            'fontSize' => '10pt',
        ];

        $allHtml = view('pelengkap.download_all_tanda_terima_pdf', $allBase)->render();
        $this->assertStringContainsString('Rudi Hartono', $allHtml);
        $this->assertStringContainsString('CV. Sumber Makmur Jaya', $allHtml);

        // Edge case: identical penerima and nama_toko should not duplicate
        $identicalHtml = view('pelengkap.partials.tanda_terima_nama_cell', [
            'bku' => (object) ['nama_penerima_pembayaran' => 'Toko Sama', 'nama_toko' => 'Toko Sama'],
        ])->render();
        $this->assertSame(1, substr_count($identicalHtml, 'Toko Sama'));

        // HTTP PDF routes return valid application/pdf
        foreach (['tanda-terima.pdf', 'tanda-terima.preview'] as $routeName) {
            $resp = $this->actingAs($this->bendahara)
                ->get(route($routeName, $this->tandaTerima->id));
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('Content-Type'));
        }

        $allResp = $this->actingAs($this->bendahara)
            ->get(route('tanda-terima.download-all'));
        $allResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $allResp->headers->get('Content-Type'));
    }

    public function test_tanda_terima_check_available_and_generate_batch_includes_nama_toko_only_bku(): void
    {
        $bkuTokoOnly = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => 'BKU-TOKO-ONLY',
            'tanggal_transaksi' => '2026-03-01',
            'uraian' => 'Belanja ATK Toko Sejahtera',
            'uraian_opsional' => 'Belanja ATK Toko Sejahtera',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 300000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
            'nama_toko' => 'Toko Alat Tulis Sejahtera',
            'nama_penerima_pembayaran' => null,
        ]);

        $bkuPenerimaOnly = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => 'BKU-PENERIMA-ONLY',
            'tanggal_transaksi' => '2026-03-02',
            'uraian' => 'Honorarium Budi Penerima',
            'uraian_opsional' => 'Honorarium Budi Penerima',
            'jenis_transaksi' => 'tunai',
            'anggaran' => 250000,
            'dibelanjakan' => 250000,
            'total_transaksi_kotor' => 250000,
            'nama_toko' => null,
            'nama_penerima_pembayaran' => 'Budi Penerima',
        ]);

        $bkuEmptyBoth = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => 'BKU-EMPTY-BOTH',
            'tanggal_transaksi' => '2026-03-03',
            'uraian' => 'Transaksi Tanpa Toko dan Penerima',
            'jenis_transaksi' => 'tunai',
            'anggaran' => 100000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
            'nama_toko' => '   ',
            'nama_penerima_pembayaran' => '',
        ]);

        // Must count both nama_toko-only and nama_penerima_pembayaran-only (and support tahun param)
        $this->actingAs($this->bendahara)
            ->getJson(route('api.tanda-terima.check-available', ['tahun' => $this->penganggaran->id]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.availableCount', 2);

        // Batch generate creates TandaTerima for both eligible rows and skips empty-both
        $this->actingAs($this->bendahara)
            ->postJson(route('tanda-terima.generate-batch'), [
                'tahun' => $this->penganggaran->id,
                'offset' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.success', 2)
            ->assertJsonPath('data.remaining', 0);

        $this->assertDatabaseHas('tanda_terimas', ['buku_kas_umum_id' => $bkuTokoOnly->id]);
        $this->assertDatabaseHas('tanda_terimas', ['buku_kas_umum_id' => $bkuPenerimaOnly->id]);
        $this->assertDatabaseMissing('tanda_terimas', ['buku_kas_umum_id' => $bkuEmptyBoth->id]);

        // Remaining eligible data is now 0
        $this->actingAs($this->bendahara)
            ->getJson(route('api.tanda-terima.check-available'))
            ->assertOk()
            ->assertJsonPath('data.availableCount', 0);

        // Search finds generated TandaTerima by nama_toko
        $this->actingAs($this->bendahara)
            ->getJson(route('api.tanda-terima.search', ['search' => 'Sejahtera']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Verify Blade rendering for nama_toko-only TandaTerima always displays Toko Alat Tulis Sejahtera
        $tokoOnlyTandaTerima = TandaTerima::with([
            'kodeKegiatan',
            'rekeningBelanja',
            'penganggaran',
            'bukuKasUmum.uraianDetails',
        ])->where('buku_kas_umum_id', $bkuTokoOnly->id)->firstOrFail();

        $renderArgs = [
            'sumberDana' => 'BOSP Reguler',
            'tandaTerima' => $tokoOnlyTandaTerima,
            'kodeKegiatan' => $this->kodeKegiatan,
            'rekeningBelanja' => $this->rekeningBelanja,
            'bukuKasUmum' => $tokoOnlyTandaTerima->bukuKasUmum,
            'jumlahUangText' => 'Tiga Ratus Ribu Rupiah',
            'totalAmount' => 300000,
            'pajakPusat' => 0,
            'jumlahTerima' => 300000,
            'tanggalLunas' => '01 Maret 2026',
            'sekolah' => $this->sekolah,
            'fontSize' => '10pt',
        ];

        $htmlTokoOnly = view('pelengkap.tanda_terima_pdf', $renderArgs)->render();
        $this->assertStringContainsString('Toko Alat Tulis Sejahtera', $htmlTokoOnly);
    }
}
