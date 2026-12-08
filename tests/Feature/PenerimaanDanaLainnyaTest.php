<?php

namespace Tests\Feature;

use App\Models\BosdaPenerimaanDana;
use App\Models\BosdaPenganggaran;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PenerimaanDanaLainnyaTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Dana Lainnya',
            'npsn' => '40209911',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 99',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_dana_lainnya',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = $this->createPenganggaran(Penganggaran::class, 2024, 10000000);
    }

    private function createPenganggaran(string $modelClass, int $tahun, int|float $pagu)
    {
        return $modelClass::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => $pagu,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/'.$tahun,
            'tanggal_sk_kepala_sekolah' => $tahun.'-01-02',
            'bendahara' => 'Ibu Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/'.$tahun,
            'tanggal_sk_bendahara' => $tahun.'-01-02',
            'komite' => 'Ketua Komite',
            'status_persetujuan' => 'disetujui',
        ]);
    }

    public function test_can_store_multiple_dana_lainnya_in_same_year_and_ignores_saldo_awal(): void
    {
        $firstResponse = $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
                'tanggal_terima' => '2024-01-01',
                'jumlah_dana' => 1400000,
                'saldo_awal' => 500000,
                'tanggal_saldo_awal' => '2024-01-01',
            ]);

        $firstResponse->assertRedirect();
        $firstResponse->assertSessionHasNoErrors();

        $secondResponse = $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Jasa Giro Tidak Teridentifikasi',
                'tanggal_terima' => '2024-02-15',
                'jumlah_dana' => 250000,
            ]);

        $secondResponse->assertRedirect();
        $secondResponse->assertSessionHasNoErrors();

        $this->assertDatabaseHas('penerimaan_danas', [
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
            'jumlah_dana' => 1400000,
            'is_dana_lainnya' => true,
            'saldo_awal' => null,
            'tanggal_saldo_awal' => null,
        ]);

        $this->assertDatabaseHas('penerimaan_danas', [
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Jasa Giro Tidak Teridentifikasi',
            'jumlah_dana' => 250000,
            'is_dana_lainnya' => true,
        ]);

        $this->assertSame(
            2,
            PenerimaanDana::where('penganggaran_id', $this->penganggaran->id)
                ->where('is_dana_lainnya', true)
                ->count()
        );
    }

    public function test_dana_lainnya_rejects_wrong_budget_year_and_non_positive_amount(): void
    {
        $wrongYearResponse = $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
                'tanggal_terima' => '2025-01-01',
                'jumlah_dana' => 1400000,
            ]);

        $wrongYearResponse->assertSessionHasErrors('tanggal_terima');

        $zeroAmountResponse = $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
                'tanggal_terima' => '2024-01-01',
                'jumlah_dana' => 0,
            ]);

        $zeroAmountResponse->assertSessionHasErrors('jumlah_dana');
        $this->assertSame(0, PenerimaanDana::count());
    }

    public function test_dana_lainnya_appears_on_bku_bkp_bank_and_bkp_umum_with_exact_description(): void
    {
        $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
                'tanggal_terima' => '2024-01-01',
                'jumlah_dana' => 1400000,
            ])
            ->assertRedirect();

        // 1. BKU page props
        $this->actingAs($this->bendahara)
            ->get(route('penatausahaan.bku', ['tahun' => 2024, 'bulan' => 'januari']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Bku')
                ->where('saldoNonTunai', 1400000)
                ->where('totalDanaTersedia', 1400000)
                ->has('penerimaanDanas', 1, fn (Assert $item) => $item
                    ->where('sumber_dana', 'Saldo Kas Tak Di Ketahui')
                    ->where('jumlah_dana', '1400000.00')
                    ->where('is_dana_lainnya', true)
                    ->etc()
                )
            );

        // 2. BKP Bank API endpoint
        $bkpBankResponse = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_penerimaan_dana', 1400000)
            ->assertJsonPath('data.saldo_akhir', 1400000);

        $bkpBankUraians = collect($bkpBankResponse->json('items'))->pluck('uraian')->all();
        $this->assertContains('Saldo Kas Tak Di Ketahui', $bkpBankUraians);
        $this->assertNotContains('Terima Dana Saldo Kas Tak Di Ketahui', $bkpBankUraians);

        // 3. BKP Umum API endpoint
        $bkpUmumResponse = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_penerimaan', 1400000)
            ->assertJsonPath('data.saldo_akhir', 1400000);

        $bkpUmumItem = collect($bkpUmumResponse->json('items'))
            ->firstWhere('uraian', 'Saldo Kas Tak Di Ketahui');

        $this->assertNotNull($bkpUmumItem);
        $this->assertSame('-', $bkpUmumItem['kode_rekening']);
        $this->assertEquals(1400000, $bkpUmumItem['penerimaan']);
    }

    public function test_dana_lainnya_does_not_fulfill_tahap_2_pagu_requirement(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2024-01-15',
            'jumlah_dana' => 8600000,
            'is_dana_lainnya' => false,
        ]);

        // Even though 8,600,000 + 1,400,000 == pagu 10,000,000, Dana Lainnya must NOT satisfy Tahap 2.
        $this->actingAs($this->bendahara)
            ->post(route('penerimaan-dana.store'), [
                'penganggaran_id' => $this->penganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Kas Tak Di Ketahui',
                'tanggal_terima' => '2024-01-01',
                'jumlah_dana' => 1400000,
            ])
            ->assertRedirect();

        $this->actingAs($this->bendahara)
            ->get(route('penatausahaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Index')
                ->has('penganggaranList', 1, fn (Assert $row) => $row
                    ->where('id', $this->penganggaran->id)
                    ->where('has_tahap_2', false)
                    ->where('has_tahap_2_record', false)
                    ->has('penerimaan_danas', 2)
                    ->etc()
                )
            );
    }

    public function test_dana_lainnya_works_across_variants_and_can_be_deleted(): void
    {
        $kinerjaPenganggaran = $this->createPenganggaran(KinerjaPenganggaran::class, 2024, 5000000);
        $bosdaPenganggaran = $this->createPenganggaran(BosdaPenganggaran::class, 2024, 3000000);

        $this->actingAs($this->bendahara)
            ->post(route('kinerja-penerimaan-dana.store'), [
                'penganggaran_id' => $kinerjaPenganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Pengembalian Kas Kinerja',
                'tanggal_terima' => '2024-01-05',
                'jumlah_dana' => 750000,
            ])
            ->assertRedirect();

        $this->actingAs($this->bendahara)
            ->post(route('bosda-penerimaan-dana.store'), [
                'penganggaran_id' => $bosdaPenganggaran->id,
                'is_dana_lainnya' => true,
                'sumber_dana' => 'Saldo Bosda Tak Terduga',
                'tanggal_terima' => '2024-01-06',
                'jumlah_dana' => 300000,
            ])
            ->assertRedirect();

        $kinerjaRecord = KinerjaPenerimaanDana::first();
        $bosdaRecord = BosdaPenerimaanDana::first();

        $this->assertNotNull($kinerjaRecord);
        $this->assertTrue($kinerjaRecord->is_dana_lainnya);
        $this->assertSame('Pengembalian Kas Kinerja', $kinerjaRecord->sumber_dana);

        $this->assertNotNull($bosdaRecord);
        $this->assertTrue($bosdaRecord->is_dana_lainnya);
        $this->assertSame('Saldo Bosda Tak Terduga', $bosdaRecord->sumber_dana);

        $this->actingAs($this->bendahara)
            ->getJson(route('kinerja-api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('data.total_penerimaan_dana', 750000);

        $this->actingAs($this->bendahara)
            ->delete(route('kinerja-penerimaan-dana.destroy', ['id' => $kinerjaRecord->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('kinerja_penerimaan_danas', ['id' => $kinerjaRecord->id]);
    }
}
