<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\KinerjaPenganggaran;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\SilpaPenganggaran;
use App\Models\User;
use App\Services\ArkasEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class PenerimaanDanaArkasCheckTest extends TestCase
{
    use RefreshDatabase;

    private function createSekolah(): SekolahProfile
    {
        return SekolahProfile::create([
            'nama_sekolah' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Santa No. 150',
        ]);
    }

    private function createPenganggaran(string $modelClass, SekolahProfile $sekolah, int $tahun = 2026)
    {
        return $modelClass::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 29000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Dra. Masitah Abdullah',
            'nip_kepala_sekolah' => '196909172007012017',
            'sk_kepala_sekolah' => 'SK-KS-2026',
            'tanggal_sk_kepala_sekolah' => "{$tahun}-01-02",
            'bendahara' => 'Siti Aminah',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BEND-2026',
            'tanggal_sk_bendahara' => "{$tahun}-01-02",
            'komite' => 'Sapri Hi Sabe',
        ]);
    }

    public function test_check_arkas_maps_stages_saldo_awal_and_already_recorded_flag_for_reguler(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2026);

        // Tahap 1 sudah tercatat di SIKAS, Tahap 2 belum tercatat
        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-20',
            'jumlah_dana' => 14500000,
        ]);

        $mock = Mockery::mock(ArkasEngineService::class);
        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2026', '1'], 30)
            ->andReturn([
                'status' => 'success',
                'exists' => true,
                'tahun' => 2026,
                'sumber_dana_id' => 1,
                'sumber_dana' => 'BOS Reguler',
                'saldo_awal' => 1250000,
                'tanggal_saldo_awal' => '2026-01-01',
                'items' => [
                    [
                        'tahap' => 1,
                        'tanggal_terima' => '2026-01-20',
                        'jumlah_dana' => 14500000,
                        'uraian' => 'Terima Dana BOSP Tahap 1 2026',
                        'source' => 'bku',
                    ],
                    [
                        'tahap' => 2,
                        'tanggal_terima' => '2026-08-06',
                        'jumlah_dana' => 14500000,
                        'uraian' => 'Salur BOS Reguler Tahap 2 2026',
                        'source' => 'salur',
                    ],
                ],
            ]);
        $this->app->instance(ArkasEngineService::class, $mock);

        $this->actingAs($bendahara)
            ->getJson("/penerimaan-dana/check-arkas/{$penganggaran->id}")
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'exists' => true,
                'tahun' => 2026,
                'sumber_dana_label' => 'BOS Reguler',
                'items' => [
                    [
                        'tahap' => 1,
                        'sumber_dana' => 'Bosp Reguler Tahap 1',
                        'tanggal_terima' => '2026-01-20',
                        'jumlah_dana' => 14500000,
                        'saldo_awal' => 1250000,
                        'tanggal_saldo_awal' => '2026-01-01',
                        'source' => 'bku',
                        'already_recorded' => true,
                    ],
                    [
                        'tahap' => 2,
                        'sumber_dana' => 'Bosp Reguler Tahap 2',
                        'tanggal_terima' => '2026-08-06',
                        'jumlah_dana' => 14500000,
                        'saldo_awal' => null,
                        'tanggal_saldo_awal' => null,
                        'source' => 'salur',
                        'already_recorded' => false,
                    ],
                ],
            ]);
    }

    public function test_check_arkas_supports_kinerja_and_silpa_variants(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $kinerja = $this->createPenganggaran(KinerjaPenganggaran::class, $sekolah, 2026);
        $silpa = $this->createPenganggaran(SilpaPenganggaran::class, $sekolah, 2026);

        $mock = Mockery::mock(ArkasEngineService::class);
        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2026', '12'], 30)
            ->andReturn([
                'status' => 'success',
                'exists' => true,
                'tahun' => 2026,
                'sumber_dana_id' => 12,
                'sumber_dana' => 'BOS Kinerja',
                'saldo_awal' => 0,
                'tanggal_saldo_awal' => null,
                'items' => [
                    [
                        'tahap' => 1,
                        'tanggal_terima' => '2026-05-10',
                        'jumlah_dana' => 45000000,
                        'uraian' => 'Terima Dana BOSP Kinerja Tahap 1',
                        'source' => 'bku',
                    ],
                ],
            ]);

        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2026', '33'], 30)
            ->andReturn([
                'status' => 'success',
                'exists' => true,
                'tahun' => 2026,
                'sumber_dana_id' => 33,
                'sumber_dana' => 'SiLPA BOS Reguler',
                'saldo_awal' => 500000,
                'tanggal_saldo_awal' => '2026-01-01',
                'items' => [
                    [
                        'tahap' => null,
                        'tanggal_terima' => '2026-01-05',
                        'jumlah_dana' => 5000000,
                        'uraian' => 'Penerimaan SiLPA Reguler',
                        'source' => 'bku',
                    ],
                ],
            ]);
        $this->app->instance(ArkasEngineService::class, $mock);

        $this->actingAs($bendahara)
            ->getJson("/kinerja/penerimaan-dana/check-arkas/{$kinerja->id}")
            ->assertOk()
            ->assertJsonPath('items.0.sumber_dana', 'Bosp Kinerja Tahap 1')
            ->assertJsonPath('items.0.already_recorded', false);

        $this->actingAs($bendahara)
            ->getJson("/silpa/penerimaan-dana/check-arkas/{$silpa->id}")
            ->assertOk()
            ->assertJsonPath('items.0.sumber_dana', 'SiLPA BOSP Reguler')
            ->assertJsonPath('items.0.saldo_awal', null)
            ->assertJsonPath('items.0.already_recorded', false);
    }

    public function test_check_arkas_handles_empty_result_and_engine_error(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2026);

        $mock = Mockery::mock(ArkasEngineService::class);
        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2026', '1'], 30)
            ->andReturn([
                'status' => 'success',
                'exists' => false,
                'tahun' => 2026,
                'sumber_dana_id' => 1,
                'sumber_dana' => 'BOS Reguler',
                'items' => [],
                'message' => 'Tidak ditemukan data penerimaan dana BOS Reguler di ARKAS untuk Tahun 2026.',
            ]);

        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2026', '1'], 30)
            ->andReturn([
                'status' => 'error',
                'error_type' => 'DB_NOT_FOUND',
                'message' => 'Database arkas.db tidak ditemukan.',
            ]);
        $this->app->instance(ArkasEngineService::class, $mock);

        $this->actingAs($bendahara)
            ->getJson("/penerimaan-dana/check-arkas/{$penganggaran->id}")
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'exists' => false,
                'items' => [],
            ]);

        $this->actingAs($bendahara)
            ->getJson("/penerimaan-dana/check-arkas/{$penganggaran->id}")
            ->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'error_type' => 'DB_NOT_FOUND',
            ]);
    }

    public function test_check_arkas_blocks_unauthorized_role_via_rbac(): void
    {
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2026);

        Role::create([
            'slug' => 'tanpa_penatausahaan',
            'name' => 'Tanpa Penatausahaan',
            'is_system' => false,
            'permissions' => PermissionCatalog::defaultPermissionsForRole('tanpa_penatausahaan'),
        ]);
        $limited = User::factory()->create(['role' => 'tanpa_penatausahaan']);

        $this->actingAs($limited)
            ->getJson("/penerimaan-dana/check-arkas/{$penganggaran->id}")
            ->assertForbidden();
    }

    public function test_penatausahaan_index_exposes_sumber_dana_tahap_2_prop_per_variant(): void
    {
        $this->withoutVite();
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $this->actingAs($bendahara)
            ->get('/penatausahaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Index')
                ->where('sumberDanaTahap2', 'Bosp Reguler Tahap 2')
            );

        $this->actingAs($bendahara)
            ->get('/silpa/penatausahaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Index')
                ->where('sumberDanaTahap2', null)
            );
    }

    public function test_check_arkas_ignores_silpa_stage_zero_and_explains_zero_amount_tahap2(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2025);

        $mock = Mockery::mock(ArkasEngineService::class);
        $mock->shouldReceive('runScriptRaw')
            ->once()
            ->with('check_penerimaan.py', ['2025', '1'], 30)
            ->andReturn([
                'status' => 'success',
                'exists' => true,
                'tahun' => 2025,
                'sumber_dana_id' => 1,
                'sumber_dana' => 'BOS Reguler',
                'saldo_awal' => 51850000.0,
                'tanggal_saldo_awal' => '2025-01-01',
                'items' => [
                    [
                        'tahap' => 0,
                        'jenis' => 'silpa',
                        'tanggal_terima' => '2025-01-02',
                        'jumlah_dana' => 51850000.0,
                        'uraian' => 'Salur BOS Reguler Tahap 0 2025',
                        'source' => 'salur',
                    ],
                    [
                        'tahap' => 1,
                        'tanggal_terima' => '2025-01-21',
                        'jumlah_dana' => 51850000.0,
                        'uraian' => 'Terima Dana BOSP Tahap 1 2025',
                        'source' => 'bku',
                    ],
                ],
                'zero_amount_stages' => [
                    [
                        'tahap' => 2,
                        'tanggal_terima' => '2025-10-28',
                        'jumlah_dana' => 0.0,
                        'uraian' => 'Terima Dana BOSP Tahap 2 2025',
                        'source' => 'bku',
                    ],
                ],
            ]);
        $this->app->instance(ArkasEngineService::class, $mock);

        $this->actingAs($bendahara)
            ->getJson("/penerimaan-dana/check-arkas/{$penganggaran->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('exists', true)
            ->assertJsonPath('saldo_awal', 51850000)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.tahap', 1)
            ->assertJsonPath('items.0.sumber_dana', 'Bosp Reguler Tahap 1')
            ->assertJsonPath('items.0.saldo_awal', 51850000)
            ->assertJsonCount(1, 'zero_amount_stages')
            ->assertJsonPath('zero_amount_stages.0.tahap', 2)
            ->assertJsonPath('zero_amount_stages.0.sumber_dana', 'Bosp Reguler Tahap 2')
            ->assertJsonCount(1, 'info_notes')
            ->assertJsonPath('info_notes.0', fn (string $note) => str_contains($note, 'Bosp Reguler Tahap 2')
                && str_contains($note, 'Rp 0')
                && str_contains($note, '51.850.000'));
    }

    public function test_penatausahaan_index_unlocks_tahap_2_automatically_when_tahap_1_plus_saldo_awal_meets_pagu(): void
    {
        $this->withoutVite();
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2025);
        $penganggaran->update(['pagu_anggaran' => 103700000]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-21',
            'jumlah_dana' => 51850000,
            'saldo_awal' => 51850000,
            'tanggal_saldo_awal' => '2025-01-02',
        ]);

        $this->actingAs($bendahara)
            ->get('/penatausahaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Index')
                ->where('penganggaranList.0.has_tahap_2', true)
            );
    }

    public function test_penatausahaan_index_keeps_tahap_2_locked_when_total_funds_below_pagu_and_no_tahap_2_record(): void
    {
        $this->withoutVite();
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2026);
        $penganggaran->update(['pagu_anggaran' => 137860000]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-20',
            'jumlah_dana' => 68930000,
            'saldo_awal' => 3283917,
            'tanggal_saldo_awal' => '2026-01-02',
        ]);

        $this->actingAs($bendahara)
            ->get('/penatausahaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Index')
                ->where('penganggaranList.0.has_tahap_2', false)
            );
    }

    public function test_penerimaan_dana_store_allows_zero_jumlah_dana(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = $this->createSekolah();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, $sekolah, 2025);
        $penganggaran->update(['pagu_anggaran' => 103700000]);

        $this->actingAs($bendahara)
            ->post('/penerimaan-dana', [
                'penganggaran_id' => $penganggaran->id,
                'sumber_dana' => 'Bosp Reguler Tahap 2',
                'tanggal_terima' => '2025-07-01',
                'jumlah_dana' => 'Rp 0',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('penerimaan_danas', [
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 2',
            'jumlah_dana' => 0,
        ]);
    }
}
