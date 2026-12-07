<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkas;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\ArkasBkuSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BkuUraianFormatTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected Rkas $rkas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Format Uraian BKU',
            'npsn' => '40209991',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 99',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_uraian_bku',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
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

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Pelaksanaan Kegiatan',
            'uraian' => 'Kegiatan Uji Uraian',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan Kantor',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->rkas = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Kertas A4 70gr',
            'bulan' => 'Januari',
            'jumlah' => 20,
            'satuan' => 'Rim',
            'harga_satuan' => 50000,
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 5000000,
        ]);
    }

    private function buildPayload(array $overrides = []): array
    {
        return array_merge([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => [$this->kegiatan->id],
            'kode_rekening_id' => [$this->rekening->id],
            'tanggal_nota' => '2026-01-20',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => '001/BOSP/THP-I/2026',
            'nama_toko' => 'Toko ATK Sejahtera',
            'nama_penerima_pembayaran' => null,
            'alamat_toko' => 'Jl. Ahmad Yani No. 10',
            'npwp' => '01.234.567.8-901.000',
            'uraian_opsional' => null,
            'bulan' => 'Januari',
            'uraian_items' => [[
                'id' => $this->rkas->id,
                'uraian_text' => 'Kertas A4 70gr',
                'satuan' => 'Rim',
                'jumlah_belanja' => 250000,
                'volume' => 5,
                'harga_satuan' => 50000,
                'kegiatan_id' => $this->kegiatan->id,
                'rekening_id' => $this->rekening->id,
            ]],
        ], $overrides);
    }

    public function test_store_without_uraian_opsional_saves_rekening_rincian_objek_without_lunas_bayar(): void
    {
        $this->actingAs($this->bendahara)
            ->post(route('bku.store'), $this->buildPayload(['uraian_opsional' => null]))
            ->assertSessionHasNoErrors();

        $bku = BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->first();
        $this->assertNotNull($bku);
        $this->assertSame('Belanja Alat/Bahan Kantor', $bku->uraian);
        $this->assertNull($bku->uraian_opsional);
    }

    public function test_update_without_uraian_opsional_saves_rekening_rincian_objek_without_lunas_bayar(): void
    {
        $this->actingAs($this->bendahara)
            ->post(route('bku.store'), $this->buildPayload(['uraian_opsional' => 'Belanja kertas HVS F4']))
            ->assertSessionHasNoErrors();

        $bku = BukuKasUmum::where('penganggaran_id', $this->penganggaran->id)->firstOrFail();
        $this->assertSame('Belanja kertas HVS F4', $bku->uraian_opsional);

        $this->actingAs($this->bendahara)
            ->put(route('bku.update', $bku->id), $this->buildPayload([
                'nomor_nota' => $bku->id_transaksi,
                'uraian_opsional' => '',
            ]))
            ->assertSessionHasNoErrors();

        $bku->refresh();
        $this->assertSame('Belanja Alat/Bahan Kantor', $bku->uraian);
        $this->assertNull($bku->uraian_opsional);
    }

    public function test_kinerja_variant_store_without_uraian_opsional_excludes_lunas_bayar(): void
    {
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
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

        KinerjaPenerimaanDana::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'sumber_dana' => 'Bosp Kinerja',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 5000000,
        ]);

        $kinerjaRkas = KinerjaRkas::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Kertas A4 Kinerja',
            'bulan' => 'Januari',
            'jumlah' => 10,
            'satuan' => 'Rim',
            'harga_satuan' => 50000,
        ]);

        $this->actingAs($this->bendahara)
            ->post(route('kinerja-bku.store'), [
                'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
                'kode_kegiatan_id' => [$this->kegiatan->id],
                'kode_rekening_id' => [$this->rekening->id],
                'tanggal_nota' => '2026-01-22',
                'jenis_transaksi' => 'non-tunai',
                'nomor_nota' => 'KIN-001/2026',
                'nama_toko' => 'Toko ATK Sejahtera',
                'nama_penerima_pembayaran' => null,
                'alamat_toko' => 'Jl. Ahmad Yani No. 10',
                'npwp' => '-',
                'uraian_opsional' => '   ',
                'bulan' => 'Januari',
                'uraian_items' => [[
                    'id' => $kinerjaRkas->id,
                    'uraian_text' => 'Kertas A4 Kinerja',
                    'satuan' => 'Rim',
                    'jumlah_belanja' => 200000,
                    'volume' => 4,
                    'harga_satuan' => 50000,
                    'kegiatan_id' => $this->kegiatan->id,
                    'rekening_id' => $this->rekening->id,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $bku = KinerjaBukuKasUmum::where('kinerja_penganggaran_id', $kinerjaPenganggaran->id)->firstOrFail();
        $this->assertSame('Belanja Alat/Bahan Kantor', $bku->uraian);
        $this->assertNull($bku->uraian_opsional);
    }

    public function test_arkas_mode2_sync_leaves_uraian_opsional_null_and_uses_rincian_objek_for_uraian(): void
    {
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Kebersihan Sekolah',
            'uraian_arkas' => 'Alat Kebersihan-',
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'harga_satuan' => 150000,
        ]);

        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Pembelian Pulsa Data Internet',
            'uraian_arkas' => 'Pulsa Internet-',
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Bulan',
            'harga_satuan' => 300000,
        ]);

        $stats = app(ArkasBkuSyncService::class)->sync('reguler', $this->penganggaran, [
            'penerimaan_dana' => [],
            'penarikan_tunai' => [],
            'setor_tunai' => [],
            'transaksi_belanja' => [
                [
                    'no_bukti' => 'BNU01',
                    'tanggal_transaksi' => '2026-02-10',
                    'kode_kegiatan' => '01.01.01',
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'uraian' => 'Pulsa Internet-',
                    'jenis_transaksi' => 'non-tunai',
                    'total_transaksi_kotor' => 300000,
                    'dibelanjakan' => 300000,
                    'pajak' => 'Tanpa Pajak',
                    'persen_pajak' => 0,
                    'total_pajak' => 0,
                    'nama_toko' => 'Counter Pulsa',
                    'alamat_toko' => '-',
                    'npwp' => '-',
                    'items' => [[
                        'uraian' => 'Pulsa Internet-',
                        'volume' => 1,
                        'satuan' => 'Bulan',
                        'harga_satuan' => 300000,
                        'item_total' => 300000,
                        'kode_kegiatan' => '01.01.01',
                        'kode_rekening' => '5.1.02.01.01.0024',
                    ]],
                ],
                [
                    'no_bukti' => 'BNU02',
                    'tanggal_transaksi' => '2026-02-12',
                    'kode_kegiatan' => '01.01.01',
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'uraian' => 'Alat Kebersihan-',
                    'jenis_transaksi' => 'non-tunai',
                    'total_transaksi_kotor' => 150000,
                    'dibelanjakan' => 150000,
                    'pajak' => 'Tanpa Pajak',
                    'persen_pajak' => 0,
                    'total_pajak' => 0,
                    'nama_toko' => 'Toko Bersih',
                    'alamat_toko' => '-',
                    'npwp' => '-',
                    'items' => [[
                        'uraian' => 'Alat Kebersihan-',
                        'volume' => 1,
                        'satuan' => 'Paket',
                        'harga_satuan' => 150000,
                        'item_total' => 150000,
                        'kode_kegiatan' => '01.01.01',
                        'kode_rekening' => '5.1.02.01.01.0024',
                    ]],
                ],
            ],
            'penutupan_bulan' => [],
        ], 2);

        $this->assertSame(2, $stats['imported_belanja']);

        $bnu01 = BukuKasUmum::where('id_transaksi_arkas', 'BNU01')->firstOrFail();
        $this->assertSame('Belanja Alat/Bahan Kantor', $bnu01->uraian);
        $this->assertNull($bnu01->uraian_opsional);

        $bnu02 = BukuKasUmum::where('id_transaksi_arkas', 'BNU02')->firstOrFail();
        $this->assertSame('Belanja Alat/Bahan Kantor', $bnu02->uraian);
        $this->assertNull($bnu02->uraian_opsional);
    }

    public function test_tanda_terima_blade_falls_back_to_bku_uraian_when_uraian_opsional_is_null(): void
    {
        $bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-01-25',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => '002/BOSP/THP-I/2026',
            'uraian' => 'Belanja Alat/Bahan Kantor',
            'uraian_opsional' => null,
            'anggaran' => 500000,
            'dibelanjakan' => 250000,
            'total_transaksi_kotor' => 250000,
        ]);

        $bku->setRelation('uraianDetails', collect([]));

        $tandaTerima = (object) [
            'bukuKasUmum' => $bku,
            'kodeKegiatan' => $this->kegiatan,
            'rekeningBelanja' => $this->rekening,
            'penganggaran' => $this->penganggaran,
            'sekolah' => $this->sekolah,
            'tanggal_transaksi' => '2026-01-25',
            'jumlah' => 250000,
        ];

        $html = view('pelengkap.tanda_terima_pdf', [
            'tandaTerima' => $tandaTerima,
            'bukuKasUmum' => $bku,
            'kodeKegiatan' => $this->kegiatan,
            'rekeningBelanja' => $this->rekening,
            'penganggaran' => $this->penganggaran,
            'sekolah' => $this->sekolah,
            'sumberDana' => 'BOSP Reguler',
            'tanggalLunas' => 'Lunas Bayar, 25 Januari 2026',
            'jumlahUangText' => 'Dua Ratus Lima Puluh Ribu Rupiah',
            'totalAmount' => 250000,
            'pajakPusat' => 0,
            'jumlahTerima' => 250000,
            'fontSize' => '10pt',
        ])->render();

        $this->assertStringContainsString('Belanja Alat/Bahan Kantor', $html);
        $this->assertStringNotContainsString('<td colspan="2">-</td>', $html);
    }

    public function test_kwitansi_standard_filename_falls_back_to_uraian_and_sanitizes_slashes(): void
    {
        $bku = new BukuKasUmum([
            'uraian' => 'Belanja Alat/Bahan Kantor',
            'uraian_opsional' => null,
        ]);
        $kwitansi = (object) ['id' => 99, 'bukuKasUmum' => $bku];

        $method = new \ReflectionMethod(\App\Http\Controllers\KwitansiController::class, 'buildKwitansiUraianFilename');
        $method->setAccessible(true);

        $filename = $method->invoke(app(\App\Http\Controllers\KwitansiController::class), 'Kwitansi', $kwitansi);

        $this->assertSame('Kwitansi_Belanja Alat-Bahan Kantor.pdf', $filename);
    }
}
