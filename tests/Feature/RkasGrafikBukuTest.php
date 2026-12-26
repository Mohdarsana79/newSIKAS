<?php

namespace Tests\Feature;

use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RkasGrafikBukuTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Penganggaran $penganggaran;

    protected function setUp(): void
    {
        parent::setUp();

        SekolahProfile::create([
            'nama_sekolah' => 'SMP Negeri Uji Grafik Buku',
            'npsn' => '60729999',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Soni',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 10',
        ]);

        $this->user = User::factory()->create([
            'username' => 'bendahara_grafik',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 10000000,
            'kepala_sekolah' => 'Kepala Sekolah',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
        ]);
    }

    public function test_grafik_buku_counts_only_rekening_5_2_05_01_01_across_rkas_perubahan_and_canvas(): void
    {
        $kegPerpustakaan = KodeKegiatan::create([
            'kode' => '05.02.01',
            'program' => 'Pengembangan Sarana dan Prasarana Sekolah',
            'sub_program' => 'Pengembangan Perpustakaan',
            'uraian' => 'Pengelolaan Perpustakaan dan Buku',
            'tahun' => 2026,
        ]);

        $kegNonPerpustakaan = KodeKegiatan::create([
            'kode' => '03.03.01',
            'program' => 'Pengembangan Standar Proses',
            'sub_program' => 'Pelaksanaan Kegiatan Pembelajaran',
            'uraian' => 'Pembelajaran Kontekstual',
            'tahun' => 2026,
        ]);

        $rekAtk = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja ATK',
            'kategori' => 'Belanja Barang dan Jasa',
            'tahun' => 2026,
        ]);

        $rekBuku = RekeningBelanja::create([
            'kode_rekening' => '5.2.05.01.01.0001',
            'rincian_objek' => 'Belanja Modal Buku Umum',
            'kategori' => 'Belanja Modal',
            'tahun' => 2026,
        ]);

        $rekModalNonBuku = RekeningBelanja::create([
            'kode_rekening' => '5.2.05.02.01.0001',
            'rincian_objek' => 'Belanja Modal Aset Lainnya Non Buku',
            'kategori' => 'Belanja Modal',
            'tahun' => 2026,
        ]);

        // 1. RKAS Awal:
        // - Item non-buku di kegiatan perpustakaan (TIDAK boleh dihitung) -> 2.000.000
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegPerpustakaan->id,
            'kode_rekening_id' => $rekAtk->id,
            'uraian' => 'Rak dan ATK Perpustakaan',
            'bulan' => 'Januari',
            'jumlah' => 2,
            'satuan' => 'Set',
            'harga_satuan' => 1000000,
        ]);

        // - Item modal 5.2.05.02 (bukan 5.2.05.01.01) di kegiatan perpustakaan (TIDAK boleh dihitung) -> 1.000.000
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegPerpustakaan->id,
            'kode_rekening_id' => $rekModalNonBuku->id,
            'uraian' => 'Aset Lain Perpustakaan',
            'bulan' => 'Februari',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'harga_satuan' => 1000000,
        ]);

        // - Item buku 5.2.05.01.01.0001 di kegiatan NON-perpustakaan (HARUS dihitung) -> 1.500.000 (15%)
        Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegNonPerpustakaan->id,
            'kode_rekening_id' => $rekBuku->id,
            'uraian' => 'Buku Teks Pelajaran',
            'bulan' => 'Maret',
            'jumlah' => 15,
            'satuan' => 'Eks',
            'harga_satuan' => 100000,
        ]);

        // 2. RKAS Perubahan:
        // - Item non-buku di kegiatan perpustakaan (TIDAK boleh dihitung) -> 3.000.000
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegPerpustakaan->id,
            'kode_rekening_id' => $rekAtk->id,
            'uraian' => 'ATK Perpustakaan Perubahan',
            'bulan' => 'Juli',
            'jumlah' => 3,
            'satuan' => 'Set',
            'harga_satuan' => 1000000,
        ]);

        // - Item buku 5.2.05.01.01.0001 di kegiatan NON-perpustakaan (HARUS dihitung) -> 500.000 (5%, belum sesuai 10%)
        RkasPerubahan::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $kegNonPerpustakaan->id,
            'kode_rekening_id' => $rekBuku->id,
            'uraian' => 'Buku Referensi Perubahan',
            'bulan' => 'Agustus',
            'jumlah' => 5,
            'satuan' => 'Eks',
            'harga_satuan' => 100000,
        ]);

        // Assert RKAS Awal Summary
        $this->actingAs($this->user)
            ->get(route('rkas.summary', ['id' => $this->penganggaran->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grafikData.buku.value', 1500000)
                ->where('grafikData.buku.percentage', 15)
                ->where('grafikData.buku.valid', true)
            );

        // Assert RKAS Perubahan Summary
        $this->actingAs($this->user)
            ->get(route('rkas-perubahan.summary', ['id' => $this->penganggaran->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('grafikData.buku.value', 500000)
                ->where('grafikData.buku.percentage', 5)
                ->where('grafikData.buku.valid', false)
            );

        // Assert SIKAS Canvas grafik_anggaran (RKAS Awal)
        $this->actingAs($this->user)
            ->getJson(route('canvas.block', [
                'blockKey' => 'grafik_anggaran',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
            ]))
            ->assertOk()
            ->assertJsonPath('data.compliance.buku.value', 1500000)
            ->assertJsonPath('data.compliance.buku.percentage', 15)
            ->assertJsonPath('data.compliance.buku.valid', true);

        // Assert SIKAS Canvas grafik_anggaran (RKAS Perubahan)
        $this->actingAs($this->user)
            ->getJson(route('canvas.block', [
                'blockKey' => 'grafik_anggaran',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'perubahan',
            ]))
            ->assertOk()
            ->assertJsonPath('data.compliance.buku.value', 500000)
            ->assertJsonPath('data.compliance.buku.percentage', 5)
            ->assertJsonPath('data.compliance.buku.valid', false);
    }
}
