<?php

namespace Tests\Feature;

use App\Http\Controllers\BukuKasUmumController;
use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplateDataResolver;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplatePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class BkpUmumSaldoAwalSplitTest extends TestCase
{
    use RefreshDatabase;

    private function createBaseScenario(int $tahun = 2026): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $sekolah = SekolahProfile::create([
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

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS',
            'tanggal_sk_kepala_sekolah' => "{$tahun}-01-02",
            'bendahara' => 'Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BEND',
            'tanggal_sk_bendahara' => "{$tahun}-01-02",
            'komite' => 'Komite Sekolah',
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => $tahun,
            'sumber_dana' => 'reguler',
            'kode' => '07.05.01',
            'program' => 'Pengembangan Standar',
            'sub_program' => 'Administrasi',
            'uraian' => 'Belanja Materai',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.01.01.0027',
            'rincian_objek' => 'Belanja Benda Pos',
            'kategori' => 'Operasi',
        ]);

        return compact('bendahara', 'sekolah', 'penganggaran', 'kegiatan', 'rekening');
    }

    public function test_bkp_umum_maret_splits_bank_and_tunai_opening_balances_when_februari_withdrawn_in_full(): void
    {
        $ctx = $this->createBaseScenario(2026);
        $penganggaran = $ctx['penganggaran'];

        // Februari: terima 14.500.000, lalu tarik tunai seluruhnya 14.500.000
        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-02-10',
            'jumlah_dana' => 14500000,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2026-02-15',
            'jumlah_penarikan' => 14500000,
        ]);

        // Maret: belanja tunai 100.000
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $ctx['kegiatan']->id,
            'rekening_belanja_id' => $ctx['rekening']->id,
            'id_transaksi' => '001/BOSP/THP-I/2026',
            'tanggal_transaksi' => '2026-03-02',
            'jenis_transaksi' => 'tunai',
            'uraian' => 'Lunas bayar belanja materai',
            'anggaran' => 100000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
            'is_bunga_record' => false,
        ]);

        // 1. Web UI / API endpoint (api.bkp-umum.data)
        $apiResponse = $this->actingAs($ctx['bendahara'])
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2026, 'bulan' => 'maret', 'tab_type' => 'Umum']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.saldo_awal_bank', 0)
            ->assertJsonPath('data.saldo_awal_tunai', 14500000)
            ->assertJsonPath('data.saldo_awal', 14500000)
            ->assertJsonPath('data.uraian_saldo_awal_bank', 'Saldo Bank Bulan Februari 2026')
            ->assertJsonPath('data.uraian_saldo_awal_tunai', 'Saldo Tunai Bulan Februari 2026')
            ->assertJsonPath('data.total_penerimaan', 14500000)
            ->assertJsonPath('data.total_pengeluaran', 100000)
            ->assertJsonPath('data.saldo_akhir', 14400000);

        $apiItems = $apiResponse->json('items');
        $this->assertCount(1, $apiItems);
        $this->assertSame('Lunas bayar belanja materai', $apiItems[0]['uraian']);

        $html = $apiResponse->json('html');
        $this->assertStringContainsString('Saldo Bank Bulan Februari 2026', $html);
        $this->assertStringContainsString('Saldo Tunai Bulan Februari 2026', $html);

        // 2. PDF & Excel export endpoints & internal dataset
        $this->actingAs($ctx['bendahara'])
            ->get(route('bkp-umum.cetak', ['tahun' => 2026, 'bulan' => 'maret']))
            ->assertOk();

        $this->actingAs($ctx['bendahara'])
            ->get(route('bkp-umum.excel', ['tahun' => 2026, 'bulan' => 'maret']))
            ->assertOk();

        $controller = app(BukuKasUmumController::class);
        $internalMethod = new ReflectionMethod($controller, 'dataBkpUmumInternal');
        $internalMethod->setAccessible(true);
        $internal = $internalMethod->invoke($controller, 2026, 'maret', false);

        $this->assertCount(3, $internal['items']);
        $this->assertSame('Saldo Bank Bulan Februari 2026', $internal['items'][0]['uraian']);
        $this->assertEquals(0, (float) $internal['items'][0]['penerimaan']);
        $this->assertSame('Saldo Tunai Bulan Februari 2026', $internal['items'][1]['uraian']);
        $this->assertEquals(14500000, (float) $internal['items'][1]['penerimaan']);
        $this->assertSame('Lunas bayar belanja materai', $internal['items'][2]['uraian']);
        $this->assertEquals(14400000, (float) $internal['data']['saldo_akhir']);

        // 3. Custom DOCX template payload builder
        $resolved = app(RekapitulasiTemplateDataResolver::class)->resolve(
            type: SpjTemplate::TYPE_BKP_UMUM,
            variant: 'reguler',
            params: [
                'tahun' => 2026,
                'bulan' => 'maret',
            ],
        );
        $payload = app(RekapitulasiTemplatePayloadBuilder::class)->build(
            type: SpjTemplate::TYPE_BKP_UMUM,
            resolved: $resolved,
            baseSchoolText: [],
            formatNumber: static fn (float|int $v): string => number_format((float) $v, 0, ',', '.'),
            formatRupiah: static fn (float|int $v): string => 'Rp. '.number_format((float) $v, 0, ',', '.'),
            terbilang: static fn (float|int $v): string => (string) $v,
        );

        $this->assertCount(3, $payload['items']);
        $this->assertSame('1', $payload['items'][0]['item_no']);
        $this->assertSame('Saldo Bank Bulan Februari 2026', $payload['items'][0]['item_uraian']);
        $this->assertSame('0', $payload['items'][0]['item_penerimaan']);
        $this->assertSame('0', $payload['items'][0]['item_saldo']);

        $this->assertSame('2', $payload['items'][1]['item_no']);
        $this->assertSame('Saldo Tunai Bulan Februari 2026', $payload['items'][1]['item_uraian']);
        $this->assertSame('14.500.000', $payload['items'][1]['item_penerimaan']);
        $this->assertSame('14.500.000', $payload['items'][1]['item_saldo']);

        $this->assertSame('3', $payload['items'][2]['item_no']);
        $this->assertSame('Lunas bayar belanja materai', $payload['items'][2]['item_uraian']);
        $this->assertSame('14.400.000', $payload['items'][2]['item_saldo']);

        $this->assertSame('0', $payload['text']['saldo_awal_bank']);
        $this->assertSame('14.500.000', $payload['text']['saldo_awal_tunai']);
        $this->assertSame('14.400.000', $payload['text']['saldo_akhir']);
    }

    public function test_bkp_umum_januari_shows_both_desember_opening_rows_even_when_tunai_is_zero(): void
    {
        $ctx = $this->createBaseScenario(2026);
        $penganggaran = $ctx['penganggaran'];

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-20',
            'jumlah_dana' => 20000000,
            'saldo_awal' => 2500000,
            'tanggal_saldo_awal' => '2026-01-01',
        ]);

        $this->actingAs($ctx['bendahara'])
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2026, 'bulan' => 'januari', 'tab_type' => 'Umum']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.saldo_awal_bank', 2500000)
            ->assertJsonPath('data.saldo_awal_tunai', 0)
            ->assertJsonPath('data.saldo_awal', 2500000)
            ->assertJsonPath('data.uraian_saldo_awal_bank', 'Saldo Bank Bulan Desember 2025')
            ->assertJsonPath('data.uraian_saldo_awal_tunai', 'Saldo Tunai Bulan Desember 2025');

        $controller = app(BukuKasUmumController::class);
        $internalMethod = new ReflectionMethod($controller, 'dataBkpUmumInternal');
        $internalMethod->setAccessible(true);
        $internal = $internalMethod->invoke($controller, 2026, 'januari', false);

        $this->assertSame('Saldo Bank Bulan Desember 2025', $internal['items'][0]['uraian']);
        $this->assertEquals(2500000, (float) $internal['items'][0]['penerimaan']);
        $this->assertSame('Saldo Tunai Bulan Desember 2025', $internal['items'][1]['uraian']);
        $this->assertEquals(0, (float) $internal['items'][1]['penerimaan']);
    }
}
