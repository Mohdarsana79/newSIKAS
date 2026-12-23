<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\SilpaPenganggaran;
use App\Models\SilpaRkas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RkasDetailPembayaranTest extends TestCase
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
            'nama_sekolah' => 'SDN Uji Detail Pembayaran',
            'npsn' => config('app.npsn_code') ?: '20299111',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Cibadak',
            'kabupaten_kota' => 'Kab. Sukabumi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        $this->bendahara = User::factory()->create([
            'role' => 'bendahara',
        ]);

        $this->penganggaran = $this->createPenganggaran(Penganggaran::class, 2026);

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

    public function test_rkas_detail_pembayaran_aggregates_by_normalized_rekening_and_name_and_locks_tahap_1(): void
    {
        // Dua item dengan nomor rekening & nama sama namun beda spasi/format harus digabung
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Honorarium Guru Januari',
            'harga_satuan' => 1000000,
            'bulan' => 'Januari',
            'jumlah' => 2,
            'satuan' => 'OB',
            'nama_penerima' => 'Budi Santoso',
            'jabatan' => 'Guru Honorer',
            'nomor_rekening' => '1234-5678 90',
            'bank' => 'Bank BJB',
            'pot_ppn' => 0,
            'pot_pph23' => 0,
            'pot_pph21' => 50000,
            'pot_pph21_narasumber' => 25000,
        ]);

        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Honorarium Guru Februari',
            'harga_satuan' => 1500000,
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'OB',
            'nama_penerima' => 'budi   santoso',
            'nomor_rekening' => '1234567890',
            'bank' => 'Bank BJB',
            'pot_ppn' => 0,
            'pot_pph23' => 0,
            'pot_pph21' => 30000,
            'pot_pph21_narasumber' => 0,
        ]);

        // Penerima berbeda (Toko ATK)
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Pembelian Kertas HVS',
            'harga_satuan' => 2220000,
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'CV Sumber Makmur',
            'nomor_rekening' => '9988776655',
            'bank' => 'BRI',
            'pot_ppn' => 220000,
            'pot_pph23' => 40000,
            'pot_pph21' => 0,
        ]);

        // Item Tahap 2 (Agustus) harus diabaikan di RKAS Awal meski diminta ?tahap=2
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Agustus',
            'harga_satuan' => 9000000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Vendor Tahap 2',
            'nomor_rekening' => '555666777',
            'bank' => 'Mandiri',
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id, 'tahap' => 2])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Penganggaran/DetailPembayaran')
            ->where('filters.tahap', 1)
            ->where('filters.allowed_tahaps', [1])
            ->where('summary.total_penghasilan', 5720000)
            ->where('summary.total_ppn', 220000)
            ->where('summary.total_pph23', 40000)
            ->where('summary.total_pph21', 105000)
            ->where('summary.total_pajak', 365000)
            ->where('summary.total_diterima', 5355000)
            ->where('summary.assigned_recipient_count', 2)
            ->has('recipients', 2)
            ->has('trend_entries', 3)
            ->where('recipients.0.nama_penerima', 'Budi Santoso')
            ->where('recipients.0.penghasilan', 3500000)
            ->where('recipients.0.pajak', 105000)
            ->where('recipients.0.diterima', 3395000)
            ->where('recipients.0.item_count', 2)
            ->where('recipients.1.nama_penerima', 'CV Sumber Makmur')
            ->where('recipients.1.penghasilan', 2220000)
            ->where('recipients.1.pajak', 260000)
            ->where('recipients.1.diterima', 1960000)
        );
    }

    public function test_month_filter_narrows_recipients_while_preserving_six_month_trend(): void
    {
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Januari',
            'harga_satuan' => 1000000,
            'bulan' => 'Januari',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Toko Januari',
            'nomor_rekening' => '111000111',
            'bank' => 'BRI',
        ]);

        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Februari',
            'harga_satuan' => 2500000,
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Toko Februari',
            'nomor_rekening' => '222000222',
            'bank' => 'BNI',
            'pot_ppn' => 250000,
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id, 'tahap' => 1, 'bulan' => 'Februari'])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('filters.bulan', 'Februari')
            ->where('summary.total_penghasilan', 2500000)
            ->where('summary.total_pajak', 250000)
            ->where('summary.total_diterima', 2250000)
            ->has('recipients', 1)
            ->where('recipients.0.nama_penerima', 'Toko Februari')
            ->has('monthly_trend', 6)
            ->has('trend_entries', 2)
            ->where('monthly_trend.0.bulan', 'Januari')
            ->where('monthly_trend.0.penghasilan', 1000000)
            ->where('monthly_trend.1.bulan', 'Februari')
            ->where('monthly_trend.1.penghasilan', 2500000)
        );
    }

    public function test_unassigned_items_grouped_last_and_exports_match_group_filters(): void
    {
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Item Tanpa Rekening 1',
            'harga_satuan' => 500000,
            'bulan' => 'Maret',
            'jumlah' => 2,
            'satuan' => 'Unit',
        ]);

        // Penerima Resmi punya 2 item: satu cocok search 'UnikJanuari' + bank Mandiri, satu di Maret tanpa bank
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja UnikJanuari',
            'harga_satuan' => 600000,
            'bulan' => 'Januari',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'nama_penerima' => 'Penerima Resmi',
            'nomor_rekening' => '0099887766',
            'bank' => 'Mandiri',
        ]);

        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Maret Lanjutan',
            'harga_satuan' => 400000,
            'bulan' => 'Maret',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'nama_penerima' => 'Penerima Resmi',
            'nomor_rekening' => '0099887766',
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('summary.assigned_recipient_count', 1)
            ->where('summary.unassigned_item_count', 1)
            ->has('recipients', 2)
            ->where('recipients.0.nama_penerima', 'Penerima Resmi')
            ->where('recipients.0.penghasilan', 1000000)
            ->where('recipients.1.key', '__unassigned__')
            ->where('recipients.1.is_unassigned', true)
            ->where('recipients.1.penghasilan', 1000000)
        );

        // Export Excel (.xlsx via maatwebsite/excel) dengan include_unassigned=0 & search=UnikJanuari & bank=Mandiri
        // harus tetap menjumlahkan seluruh item milik Penerima Resmi (1.000.000) dan menjaga leading zero rekening
        $excelExcluded = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran.export-excel', [
                'id' => $this->penganggaran->id,
                'tahap' => 1,
                'bulan' => 'Semua',
                'include_unassigned' => 0,
                'bank' => 'Mandiri',
                'search' => 'UnikJanuari',
            ])
        );

        $excelExcluded->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excelExcluded->headers->get('Content-Type')
        );

        $spreadsheet = IOFactory::load($excelExcluded->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('0099887766', (string) $sheet->getCell('B8')->getValue());
        $this->assertSame('Mandiri', (string) $sheet->getCell('C8')->getValue());
        $this->assertSame('Penerima Resmi', (string) $sheet->getCell('D8')->getValue());
        $this->assertSame(1000000.0, (float) $sheet->getCell('G8')->getValue());
        $this->assertSame('TOTAL KESELURUHAN', (string) $sheet->getCell('A9')->getValue());
        $this->assertSame(1000000.0, (float) $sheet->getCell('G9')->getValue());

        // Export PDF mengembalikan application/pdf
        $pdfResponse = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran.export-pdf', [
                'id' => $this->penganggaran->id,
                'tahap' => 1,
                'bulan' => 'Semua',
            ])
        );

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
    }

    public function test_rkas_perubahan_detail_pembayaran_locks_tahap_2_and_reads_perubahan_table(): void
    {
        // RKAS murni tidak boleh masuk ke RKAS Perubahan Detail Pembayaran
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Murni Juli',
            'harga_satuan' => 5000000,
            'bulan' => 'Juli',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Vendor Murni',
            'nomor_rekening' => '101010',
        ]);

        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Perubahan September',
            'harga_satuan' => 3000000,
            'bulan' => 'September',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Vendor Perubahan',
            'nomor_rekening' => '202020',
            'bank' => 'BCA',
            'pot_pph23' => 60000,
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas-perubahan.detail-pembayaran', ['id' => $this->penganggaran->id, 'tahap' => 1])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Penganggaran/DetailPembayaran')
            ->where('filters.is_perubahan', true)
            ->where('filters.tahap', 2)
            ->where('filters.allowed_tahaps', [2])
            ->where('summary.total_penghasilan', 3000000)
            ->where('summary.total_pajak', 60000)
            ->where('summary.total_diterima', 2940000)
            ->has('recipients', 1)
            ->where('recipients.0.nama_penerima', 'Vendor Perubahan')
        );
    }

    public function test_silpa_variant_supports_both_tahap_1_and_tahap_2_and_is_isolated(): void
    {
        $silpaAnggaran = $this->createPenganggaran(SilpaPenganggaran::class, 2026);

        SilpaRkas::create([
            'silpa_penganggaran_id' => $silpaAnggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja SiLPA Tahap 1',
            'harga_satuan' => 1200000,
            'bulan' => 'April',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Penerima SiLPA T1',
            'nomor_rekening' => '777111',
        ]);

        SilpaRkas::create([
            'silpa_penganggaran_id' => $silpaAnggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja SiLPA Tahap 2',
            'harga_satuan' => 4500000,
            'bulan' => 'Oktober',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Penerima SiLPA T2',
            'nomor_rekening' => '888222',
        ]);

        $responseT2 = $this->actingAs($this->bendahara)->get(
            route('silpa-rkas.detail-pembayaran', ['id' => $silpaAnggaran->id, 'tahap' => 2])
        );

        $responseT2->assertOk();
        $responseT2->assertInertia(fn (Assert $page) => $page
            ->component('Penganggaran/DetailPembayaran')
            ->where('variant', 'silpa')
            ->where('filters.is_silpa', true)
            ->where('filters.tahap', 2)
            ->where('filters.allowed_tahaps', [1, 2])
            ->where('summary.total_penghasilan', 4500000)
            ->has('recipients', 1)
            ->where('recipients.0.nama_penerima', 'Penerima SiLPA T2')
        );
    }

    public function test_rbac_enforces_penganggaran_read_permission(): void
    {
        Role::create([
            'slug' => 'tanpa_penganggaran',
            'name' => 'Tanpa Penganggaran',
            'is_system' => false,
            'permissions' => [
                'modules' => [
                    'penganggaran' => PermissionCatalog::LEVEL_NONE,
                ],
                'abilities' => [],
            ],
        ]);

        Role::create([
            'slug' => 'viewer_penganggaran',
            'name' => 'Viewer Penganggaran',
            'is_system' => false,
            'permissions' => [
                'modules' => [
                    'penganggaran' => PermissionCatalog::LEVEL_READ,
                ],
                'abilities' => [],
            ],
        ]);

        $forbiddenUser = User::factory()->create(['role' => 'tanpa_penganggaran']);
        $readerUser = User::factory()->create(['role' => 'viewer_penganggaran']);

        $this->actingAs($forbiddenUser)
            ->get(route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id]))
            ->assertForbidden();

        $this->actingAs($readerUser)
            ->get(route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id]))
            ->assertOk();
    }

    public function test_rkas_perubahan_inherits_missing_recipients_from_murni_without_mixing_explicit_recipients_or_taxes(): void
    {
        // Tagihan listrik: Murni Juli-Okt adalah HASRIANI + punya pajak Murni yang TIDAK boleh ikut terhitung di Perubahan
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Tagihan listrik',
            'harga_satuan' => 105000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Bulan',
            'nama_penerima' => 'HASRIANI',
            'nomor_rekening' => '2020205001290',
            'bank' => 'BPD',
            'pot_ppn' => 99999,
        ]);

        // Perubahan Agustus kosong (harus mewarisi HASRIANI dari Murni Agustus, bukan RAMLAN di Perubahan November)
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Tagihan listrik',
            'harga_satuan' => 105000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Bulan',
        ]);

        // Perubahan November punya penerima sendiri (RAMLAN)
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Tagihan listrik',
            'harga_satuan' => 105000,
            'bulan' => 'November',
            'jumlah' => 1,
            'satuan' => 'Bulan',
            'nama_penerima' => 'RAMLAN',
            'nomor_rekening' => '2020205005486',
            'bank' => 'BPD',
        ]);

        // Item beda bulan & beda harga di Perubahan harus mewarisi penerima dari Murni (loose fallback kode_rekening_id + uraian)
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Mardiana',
            'harga_satuan' => 300000,
            'bulan' => 'Juli',
            'jumlah' => 1,
            'satuan' => 'OB',
            'nama_penerima' => 'MARDIANA',
            'nomor_rekening' => '2020204012551',
            'bank' => 'BPD',
        ]);

        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Mardiana',
            'harga_satuan' => 350000,
            'bulan' => 'September',
            'jumlah' => 1,
            'satuan' => 'OB',
            'pot_pph21' => 15000,
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas-perubahan.detail-pembayaran', ['id' => $this->penganggaran->id, 'tahap' => 2])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_penghasilan', 560000)
            ->where('summary.total_pajak', 15000)
            ->where('summary.total_diterima', 545000)
            ->where('summary.unassigned_item_count', 0)
            ->where('summary.assigned_recipient_count', 3)
            ->has('recipients', 3)
            ->where('recipients.0.nama_penerima', 'MARDIANA')
            ->where('recipients.0.penghasilan', 350000)
            ->where('recipients.0.pajak', 15000)
            ->where('recipients.1.nama_penerima', 'HASRIANI')
            ->where('recipients.1.penghasilan', 105000)
            ->where('recipients.1.pajak', 0)
            ->where('recipients.2.nama_penerima', 'RAMLAN')
            ->where('recipients.2.penghasilan', 105000)
        );
    }

    public function test_same_table_uraian_gabungan_and_other_month_fallback_on_rkas_awal(): void
    {
        $opA = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Honor Operator A',
            'harga_satuan' => 500000,
            'bulan' => 'Januari',
            'jumlah' => 1,
            'satuan' => 'OB',
            'nama_penerima' => 'Operator Sekolah',
            'nomor_rekening' => '11223344',
            'bank' => 'BRI',
        ]);

        // Item berbeda uraian asli tapi sama uraian_gabungan -> mewarisi penerima dari grup gabungan
        $opB = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Honor Operator B',
            'harga_satuan' => 250000,
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'OB',
        ]);

        // RkasController::gabungRincian menyetel uraian_gabungan melalui query builder update
        Rkas::whereIn('id', [$opA->id, $opB->id])->update(['uraian_gabungan' => 'Honor Operator Gabungan']);

        // Item sama uraian di bulan berbeda -> mewarisi penerima dari bulan lain di tabel yang sama
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Rutin',
            'harga_satuan' => 400000,
            'bulan' => 'Maret',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Toko Rutin',
            'nomor_rekening' => '55667788',
            'bank' => 'BNI',
        ]);

        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Belanja Rutin',
            'harga_satuan' => 400000,
            'bulan' => 'April',
            'jumlah' => 1,
            'satuan' => 'Paket',
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas.detail-pembayaran', ['id' => $this->penganggaran->id])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('summary.unassigned_item_count', 0)
            ->where('summary.assigned_recipient_count', 2)
            ->where('recipients.0.nama_penerima', 'Toko Rutin')
            ->where('recipients.0.penghasilan', 800000)
            ->where('recipients.1.nama_penerima', 'Operator Sekolah')
            ->where('recipients.1.penghasilan', 750000)
        );
    }

    public function test_kegiatan_scope_prevents_cross_activity_collision_and_inherits_murni_gabungan(): void
    {
        $kegiatanLain = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '03.02.99',
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pemeliharaan',
            'uraian' => 'Kegiatan Lain',
        ]);

        // Murni pada kegiatan 1 memiliki penerima A & uraian_gabungan
        $m1 = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Item Serupa A',
            'harga_satuan' => 200000,
            'bulan' => 'Juli',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'nama_penerima' => 'Penerima Kegiatan 1',
            'nomor_rekening' => '111222333',
            'bank' => 'BRI',
        ]);
        Rkas::whereKey($m1->id)->update(['uraian_gabungan' => 'Grup Murni Gabungan']);

        // Perubahan pada kegiatan 1 mewarisi lewat murni_gabungan
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Item Perubahan Gabung Murni',
            'uraian_gabungan' => 'Grup Murni Gabungan',
            'harga_satuan' => 500000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Paket',
        ]);

        // Perubahan pada kegiatan BERBEDA dengan uraian sama ("Item Serupa A") tidak boleh tertukar ke Penerima Kegiatan 1
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegiatanLain->id,
            'kode_rekening_id' => $this->rekening->id,
            'uraian' => 'Item Serupa A',
            'harga_satuan' => 200000,
            'bulan' => 'Agustus',
            'jumlah' => 1,
            'satuan' => 'Paket',
        ]);

        $response = $this->actingAs($this->bendahara)->get(
            route('rkas-perubahan.detail-pembayaran', ['id' => $this->penganggaran->id, 'tahap' => 2])
        );

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('summary.assigned_recipient_count', 1)
            ->where('summary.unassigned_item_count', 1)
            ->where('recipients.0.nama_penerima', 'Penerima Kegiatan 1')
            ->where('recipients.0.penghasilan', 500000)
            ->where('recipients.1.key', '__unassigned__')
            ->where('recipients.1.penghasilan', 200000)
        );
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
