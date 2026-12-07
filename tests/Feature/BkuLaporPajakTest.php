<?php

namespace Tests\Feature;

use App\Http\Controllers\BukuPajakController;
use App\Models\BukuKasUmum;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BkuLaporPajakTest extends TestCase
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
            'nama_sekolah' => 'SDN Uji Lapor Pajak',
            'npsn' => '40209911',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 11',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_lapor_pajak',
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
            'uraian' => 'Kegiatan Uji Lapor Pajak',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan Kantor',
            'kategori' => 'Barang dan Jasa',
        ]);
    }

    private function createRegulerBku(): BukuKasUmum
    {
        return BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-10',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU01',
            'uraian' => 'Belanja ATK Uji Pajak',
            'uraian_opsional' => 'Belanja ATK Uji Pajak',
            'total_transaksi_kotor' => 1110000,
            'pajak' => 'PPN',
            'persen_pajak' => 11,
            'total_pajak' => 110000,
        ]);
    }

    public function test_lapor_pajak_with_disabled_kode_masa_pajak_always_saves_dash(): void
    {
        $bku = $this->createRegulerBku();
        $this->actingAs($this->bendahara);

        // 1. Toggle ON dengan kode_masa_pajak = '-'
        $this->post(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-15',
            'disable_kode_masa_pajak' => true,
            'kode_masa_pajak' => '-',
            'ntpn' => '1234567890ABCDEF',
        ])->assertRedirect();

        $bku->refresh();
        $this->assertSame('-', $bku->kode_masa_pajak);
        $this->assertSame('1234567890ABCDEF', $bku->ntpn);
        $this->assertSame('2026-04-15', substr((string) $bku->tanggal_lapor, 0, 10));

        // 2. Toggle ON dengan kode_masa_pajak kosong/null tetap tersimpan '-'
        $this->post(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-16',
            'disable_kode_masa_pajak' => true,
            'kode_masa_pajak' => null,
            'ntpn' => 'ABCDEF1234567890',
        ])->assertRedirect();
        $this->assertSame('-', $bku->fresh()->kode_masa_pajak);

        // 3. Toggle ON dengan payload dimanipulasi di client tetap dipaksa '-' oleh server
        $this->post(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-17',
            'disable_kode_masa_pajak' => true,
            'kode_masa_pajak' => '042026',
            'ntpn' => 'FEDCBA0987654321',
        ])->assertRedirect();
        $this->assertSame('-', $bku->fresh()->kode_masa_pajak);
    }

    public function test_lapor_pajak_normal_saves_code_and_rejects_blank_when_not_disabled(): void
    {
        $bku = $this->createRegulerBku();
        $this->actingAs($this->bendahara);

        // 1. Normal mode dengan kode masa pajak valid
        $this->post(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-15',
            'disable_kode_masa_pajak' => false,
            'kode_masa_pajak' => '042026',
            'ntpn' => '1234567890ABCDEF',
        ])->assertRedirect();
        $this->assertSame('042026', $bku->fresh()->kode_masa_pajak);

        // 2. Normal mode dengan kode masa pajak kosong ditolak 422
        $this->postJson(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-15',
            'disable_kode_masa_pajak' => false,
            'kode_masa_pajak' => '',
            'ntpn' => '1234567890ABCDEF',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kode_masa_pajak']);

        // 3. Normal mode dengan spasi kosong saja ditolak 422
        $this->postJson(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-15',
            'disable_kode_masa_pajak' => false,
            'kode_masa_pajak' => '   ',
            'ntpn' => '1234567890ABCDEF',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kode_masa_pajak']);

        // 4. Backward compatibility: mengirim '-' tanpa flag tetap diterima
        $this->post(route('bku.lapor-pajak', $bku->id), [
            'tanggal_lapor' => '2026-04-18',
            'kode_masa_pajak' => '-',
            'ntpn' => '1234567890ABCDEF',
        ])->assertRedirect();
        $this->assertSame('-', $bku->fresh()->kode_masa_pajak);
    }

    public function test_lapor_pajak_with_disabled_kode_masa_works_on_kinerja_variant(): void
    {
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
            'kode_rekening_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-12',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU02',
            'uraian' => 'Belanja Kinerja Uji Pajak',
            'uraian_opsional' => 'Belanja Kinerja Uji Pajak',
            'total_transaksi_kotor' => 1110000,
            'pajak' => 'PPN',
            'persen_pajak' => 11,
            'total_pajak' => 110000,
        ]);

        $this->actingAs($this->bendahara)
            ->post(route('kinerja-bku.lapor-pajak', $kinerjaBku->id), [
                'tanggal_lapor' => '2026-04-20',
                'disable_kode_masa_pajak' => true,
                'kode_masa_pajak' => '-',
                'ntpn' => '1111222233334444',
            ])->assertRedirect();

        $kinerjaBku->refresh();
        $this->assertSame('-', $kinerjaBku->kode_masa_pajak);
        $this->assertSame('1111222233334444', $kinerjaBku->ntpn);
    }

    public function test_buku_pajak_controller_lapor_pajak_supports_disable_kode_masa_pajak(): void
    {
        $bku = $this->createRegulerBku();

        Route::middleware(['web', 'variant:reguler'])
            ->post('/_test/buku-pajak/lapor/{id}', [BukuPajakController::class, 'laporPajak']);

        $this->actingAs($this->bendahara)
            ->postJson('/_test/buku-pajak/lapor/'.$bku->id, [
                'tanggal_lapor' => '2026-04-22',
                'disable_kode_masa_pajak' => true,
                'kode_masa_pajak' => null,
                'ntpn' => '1234567890ABCDEF',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('-', $bku->fresh()->kode_masa_pajak);
    }
}
