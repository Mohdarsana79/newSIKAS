<?php

namespace Tests\Feature;

use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\SekolahProfile;
use App\Models\SilpaPenganggaran;
use App\Models\SilpaRkas;
use App\Models\User;
use App\Services\RkaRekapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RkaRekapBelanjaPegawaiTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private SekolahProfile $sekolah;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji RKA Rekap',
            'npsn' => config('app.npsn_code') ?: '40202325',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Bangkir',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        $this->bendahara = User::factory()->create(['role' => 'bendahara']);
    }

    public function test_service_classifies_0712_operating_items_as_belanja_pegawai_without_double_counting(): void
    {
        $service = app(RkaRekapService::class);

        $items = collect([
            // Kegiatan 07.12* + rekening 5.1.02.02* -> masuk 5.1.01 BELANJA PEGAWAI, keluar dari 5.1.02 & 5.1.02.02
            $this->makeItem('07.12.01.', '5.1.02.02.01.0013', 2, 1500000),
            $this->makeItem('07.12.03.', '5.1.02.02.01.0013', 1, 1500000),
            // Kegiatan non-07.12* dengan rekening 5.1.01* -> TIDAK masuk 5.1.01 (aturan murni 07.12* saja)
            $this->makeItem('03.01.01.', '5.1.01.01.01.0001', 1, 500000),
            // Kegiatan 07.12* tetapi rekening Belanja Modal 5.2* -> masuk 5.2*, bukan 5.1.01
            $this->makeItem('07.12.01.', '5.2.02.05.01.0001', 1, 900000),
            // Kegiatan non-07.12* dengan rekening 5.1.02.02* -> tetap di 5.1.02 & 5.1.02.02
            $this->makeItem('04.06.01.', '5.1.02.02.01.0026', 1, 2160000),
            // Belanja Barang 5.1.02.01*
            $this->makeItem('03.01.01.', '5.1.02.01.01.0024', 1, 1000000),
        ]);

        $rekap = collect($service->buildRekapData($items, 20000000))->keyBy(
            fn (array $row): string => $row['kode_rekening'] !== '' ? $row['kode_rekening'] : $row['uraian']
        );

        $this->assertSame(4500000.0, (float) $rekap['5.1.01']['jumlah']);
        $this->assertSame('BELANJA PEGAWAI', $rekap['5.1.01']['uraian']);
        $this->assertSame(3160000.0, (float) $rekap['5.1.02']['jumlah']);
        $this->assertSame(1000000.0, (float) $rekap['5.1.02.01']['jumlah']);
        $this->assertSame(2160000.0, (float) $rekap['5.1.02.02']['jumlah']);
        // 5.1 mencakup 5.1.01 (4.5M) + 5.1.02 (3.16M) + 5.1.01 non-07.12 (0.5M) = 8.16M
        $this->assertSame(8160000.0, (float) $rekap['5.1']['jumlah']);
        $this->assertSame(900000.0, (float) $rekap['5.2']['jumlah']);
        $this->assertSame(900000.0, (float) $rekap['5.2.02']['jumlah']);
        $this->assertSame(9060000.0, (float) $rekap['5']['jumlah']);
        $this->assertSame(9060000.0, (float) $rekap['JUMLAH BELANJA']['jumlah']);
        $this->assertSame(10940000.0, (float) $rekap['DEFISIT']['jumlah']);
    }

    public function test_rkas_summary_and_pdf_include_5101_belanja_pegawai_and_preserve_tahap_table(): void
    {
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 2026);
        [$kegHonor, $kegLain, $rekJasa, $rekBarang, $rekModal] = $this->createFixtures(2026);

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegHonor->id,
            'kode_rekening_id' => $rekJasa->id,
            'uraian' => 'Honorarium Guru Honorer',
            'harga_satuan' => 1500000,
            'bulan' => 'Januari',
            'jumlah' => 2,
            'satuan' => 'OB',
        ]);

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegLain->id,
            'kode_rekening_id' => $rekJasa->id,
            'uraian' => 'Jasa Internet Sekolah',
            'harga_satuan' => 500000,
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Bulan',
        ]);

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegLain->id,
            'kode_rekening_id' => $rekBarang->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 250000,
            'bulan' => 'Juli',
            'jumlah' => 2,
            'satuan' => 'Rim',
        ]);

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegLain->id,
            'kode_rekening_id' => $rekModal->id,
            'uraian' => 'Printer Sekolah',
            'harga_satuan' => 2000000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Unit',
        ]);

        $response = $this->actingAs($this->bendahara)
            ->get(route('rkas.summary', $penganggaran->id));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('rekapData.0.kode_rekening', '5')
            ->where('rekapData.0.jumlah', 6000000)
            ->where('rekapData.1.kode_rekening', '5.1')
            ->where('rekapData.1.jumlah', 4000000)
            ->where('rekapData.2.kode_rekening', '5.1.01')
            ->where('rekapData.2.uraian', 'BELANJA PEGAWAI')
            ->where('rekapData.2.jumlah', 3000000)
            ->where('rekapData.3.kode_rekening', '5.1.02')
            ->where('rekapData.3.jumlah', 1000000)
            ->where('rekapData.5.kode_rekening', '5.1.02.02')
            ->where('rekapData.5.jumlah', 500000)
            ->where('rekapData.8.kode_rekening', '5.2')
            ->where('rekapData.8.jumlah', 2000000)
            ->has('perTahapData', 3)
            ->where('perTahapData.0.uraian', 'Pendapatan')
            ->where('perTahapData.1.uraian', 'Belanja Operasi')
            ->where('perTahapData.2.uraian', 'Belanja Modal')
        );

        $this->actingAs($this->bendahara)
            ->get(route('rkas.export-rekap-pdf', $penganggaran->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_rkas_perubahan_and_silpa_variant_include_5101_belanja_pegawai_on_summary_and_pdf(): void
    {
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 2026);
        $silpaPenganggaran = $this->createPenganggaran(SilpaPenganggaran::class, 2026);
        [$kegHonor, $kegLain, $rekJasa] = $this->createFixtures(2026);

        RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegHonor->id,
            'kode_rekening_id' => $rekJasa->id,
            'uraian' => 'Honorarium Guru Perubahan',
            'harga_satuan' => 1200000,
            'bulan' => 'September',
            'jumlah' => 2,
            'satuan' => 'OB',
        ]);

        RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegLain->id,
            'kode_rekening_id' => $rekJasa->id,
            'uraian' => 'Jasa Lainnya Perubahan',
            'harga_satuan' => 600000,
            'bulan' => 'Oktober',
            'jumlah' => 1,
            'satuan' => 'Paket',
        ]);

        SilpaRkas::create([
            'silpa_penganggaran_id' => $silpaPenganggaran->id,
            'kode_id' => $kegHonor->id,
            'kode_rekening_id' => $rekJasa->id,
            'uraian' => 'Honorarium SiLPA',
            'harga_satuan' => 1000000,
            'bulan' => 'Januari',
            'jumlah' => 1,
            'satuan' => 'OB',
        ]);

        $this->actingAs($this->bendahara)
            ->get(route('rkas-perubahan.summary', $penganggaran->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rekapData.1.jumlah', 3000000)
                ->where('rekapData.2.kode_rekening', '5.1.01')
                ->where('rekapData.2.jumlah', 2400000)
                ->where('rekapData.3.kode_rekening', '5.1.02')
                ->where('rekapData.3.jumlah', 600000)
                ->has('perTahapData', 3)
            );

        $this->actingAs($this->bendahara)
            ->get(route('rkas-perubahan.export-rekap-pdf', $penganggaran->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->bendahara)
            ->get(route('silpa-rkas.summary', $silpaPenganggaran->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rekapData.2.kode_rekening', '5.1.01')
                ->where('rekapData.2.jumlah', 1000000)
                ->where('rekapData.3.kode_rekening', '5.1.02')
                ->where('rekapData.3.jumlah', 0)
            );

        $this->actingAs($this->bendahara)
            ->get(route('silpa-rkas.export-rekap-pdf', $silpaPenganggaran->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    private function makeItem(string $kodeKegiatan, string $kodeRekening, float $jumlah, float $hargaSatuan): object
    {
        return (object) [
            'jumlah' => $jumlah,
            'harga_satuan' => $hargaSatuan,
            'kodeKegiatan' => (object) ['kode' => $kodeKegiatan],
            'rekeningBelanja' => (object) ['kode_rekening' => $kodeRekening],
        ];
    }

    /**
     * @return array{0: KodeKegiatan, 1: KodeKegiatan, 2: RekeningBelanja, 3: RekeningBelanja, 4: RekeningBelanja}
     */
    private function createFixtures(int $tahun): array
    {
        $kegHonor = KodeKegiatan::create([
            'tahun' => $tahun,
            'kode' => '07.12.01.',
            'program' => 'Pembiayaan',
            'sub_program' => 'Honor',
            'uraian' => 'Pembayaran Honor Guru',
        ]);

        $kegLain = KodeKegiatan::create([
            'tahun' => $tahun,
            'kode' => '03.01.01.',
            'program' => 'Pembelajaran',
            'sub_program' => 'Operasional',
            'uraian' => 'Belanja Operasional',
        ]);

        $rekJasa = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.02.01.0013',
            'rincian_objek' => 'Belanja Jasa Tenaga Pendidikan',
            'kategori' => 'Operasi',
        ]);

        $rekBarang = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasi',
        ]);

        $rekModal = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.2.02.05.01.0001',
            'rincian_objek' => 'Belanja Modal Peralatan Komputer',
            'kategori' => 'Modal',
        ]);

        return [$kegHonor, $kegLain, $rekJasa, $rekBarang, $rekModal];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel
     */
    private function createPenganggaran(string $modelClass, int $tahun)
    {
        return $modelClass::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-KS-01/'.$tahun,
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-01/'.$tahun,
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => $tahun.'-01-03',
            'tanggal_sk_bendahara' => $tahun.'-01-03',
        ]);
    }
}
