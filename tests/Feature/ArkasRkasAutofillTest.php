<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\ArkasAutofillProgress;
use App\Models\BosdaPenganggaran;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkasPerubahan;
use App\Models\KinerjaSilpaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPergeseran;
use App\Models\RkasPerubahan;
use App\Models\Role;
use App\Models\SilpaPenganggaran;
use App\Models\User;
use App\Services\ArkasStateStore;
use App\Services\RkasPergeseranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ArkasRkasAutofillTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    private string $helperBinaryPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = storage_path('app/temp/test_arkas_autofill_'.uniqid());
        @mkdir($this->tempRoot.'/uploads', 0755, true);
        @mkdir($this->tempRoot.'/helper/profiles', 0755, true);

        $this->helperBinaryPath = $this->tempRoot.'/helper/SIKAS-ARKAS-Helper.exe';

        Config::set('arkas.state_path', $this->tempRoot.'/uploads/state.json');
        Config::set('arkas.helper_binary_path', $this->helperBinaryPath);
        Config::set('arkas.helper_profile_path', storage_path('app/arkas_helper/profiles/arkas-4.3.3.json'));

        RateLimiter::clear('arkas-agent-auth:127.0.0.1');
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('arkas-agent-auth:127.0.0.1');
        $this->deleteDir($this->tempRoot);

        parent::tearDown();
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return array{agent_token: string, helper_token: string, pin: string, headers_agent: array<string, string>, headers_helper: array<string, string>}
     */
    private function seedAgentAndHelperCredentials(string $pin = '123456'): array
    {
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin($pin);
        $agentToken = $stateStore->rotateAgentToken();
        $helperToken = $stateStore->rotateHelperToken();

        return [
            'agent_token' => $agentToken,
            'helper_token' => $helperToken,
            'pin' => $pin,
            'headers_agent' => [
                'X-Arkas-Sync-Token' => $agentToken,
                'X-Arkas-Sync-Pin' => $pin,
            ],
            'headers_helper' => [
                'X-Arkas-Sync-Token' => $helperToken,
                'X-Arkas-Sync-Pin' => $pin,
            ],
        ];
    }

    private function createPenganggaran(string $modelClass, float $pagu = 10000000, int $tahun = 2026): mixed
    {
        return $modelClass::create([
            'pagu_anggaran' => $pagu,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Kepala Sekolah Uji',
            'nip_kepala_sekolah' => '198001012005011001',
            'sk_kepala_sekolah' => 'SK-KS-001/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Uji',
            'nip_bendahara' => '198501012010012002',
            'sk_bendahara' => 'SK-BD-001/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Uji',
        ]);
    }

    private function createMasterRefs(int $tahun = 2026): array
    {
        $kode = KodeKegiatan::create([
            'tahun' => $tahun,
            'sumber_dana' => KodeKegiatan::SUMBER_SEMUA,
            'kode' => '03.03.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Penyusunan Kurikulum',
            'uraian' => 'Penyusunan Dokumen Perencanaan Sekolah',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor',
            'kategori' => 'Belanja Operasi',
        ]);

        return [$kode, $rekening];
    }

    public function test_auth_accepts_both_agent_and_helper_tokens_and_rate_limits(): void
    {
        $creds = $this->seedAgentAndHelperCredentials('654321');

        // Tanpa header -> 401
        $this->getJson('/arkas-agent/rkas/options')->assertStatus(401);

        // Token Agent (.bat) diterima
        $this->getJson('/arkas-agent/rkas/options', $creds['headers_agent'])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        // Token Helper (sikas-helper.json) juga diterima secara independen
        $this->getJson('/arkas-agent/rkas/options', $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        // 5x salah PIN -> percobaan ke-6 kena 429
        for ($i = 0; $i < 5; $i++) {
            $this->getJson('/arkas-agent/rkas/options', [
                'X-Arkas-Sync-Token' => $creds['helper_token'],
                'X-Arkas-Sync-Pin' => '000000',
            ])->assertStatus(401);
        }

        $this->getJson('/arkas-agent/rkas/options', $creds['headers_helper'])
            ->assertStatus(429);
    }

    public function test_options_returns_four_bosp_variants_without_bosda(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();
        [$kode, $rekening] = $this->createMasterRefs(2026);

        $reguler = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        Rkas::create([
            'penganggaran_id' => $reguler->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 50000,
            'bulan' => 'Januari',
            'jumlah' => 2,
            'satuan' => 'Rim',
        ]);
        RkasPerubahan::create([
            'penganggaran_id' => $reguler->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 55000,
            'bulan' => 'Juli',
            'jumlah' => 3,
            'satuan' => 'Rim',
        ]);

        $this->createPenganggaran(KinerjaPenganggaran::class, 5000000, 2026);
        $this->createPenganggaran(SilpaPenganggaran::class, 2000000, 2026);
        $this->createPenganggaran(KinerjaSilpaPenganggaran::class, 1000000, 2026);
        $this->createPenganggaran(BosdaPenganggaran::class, 3000000, 2026);

        RkasPergeseran::create([
            'variant' => 'reguler',
            'scope' => RkasPergeseran::SCOPE_RKAS,
            'penganggaran_id' => $reguler->id,
            'urutan' => 1,
            'status' => RkasPergeseran::STATUS_DISETUJUI,
            'baseline_totals' => [],
            'final_totals' => [],
            'baseline_items' => [],
            'changes_summary' => ['added' => [], 'updated' => [], 'deleted' => [], 'stats' => ['added' => 0, 'updated' => 0, 'deleted' => 0]],
            'started_at' => now(),
            'approved_at' => now(),
        ]);

        $res = $this->getJson('/arkas-agent/rkas/options', $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $variantKeys = collect($res->json('supported_variants'))->pluck('key')->all();
        $this->assertSame(['reguler', 'kinerja', 'silpa', 'kinerja_silpa'], $variantKeys);
        $this->assertNotContains('bosda', $variantKeys);

        $penganggaranVariants = collect($res->json('penganggarans'))->pluck('variant')->all();
        $this->assertContains('reguler', $penganggaranVariants);
        $this->assertContains('kinerja', $penganggaranVariants);
        $this->assertContains('silpa', $penganggaranVariants);
        $this->assertContains('kinerja_silpa', $penganggaranVariants);
        $this->assertNotContains('bosda', $penganggaranVariants);

        $regulerEntry = collect($res->json('penganggarans'))->firstWhere('variant', 'reguler');
        $this->assertTrue($regulerEntry['has_rkas_awal']);
        $this->assertTrue($regulerEntry['has_perubahan']);
        $this->assertCount(1, $regulerEntry['pergeserans']);
    }

    public function test_queue_groups_multi_month_items_sorted_and_separates_distinct_prices_or_uraian(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();
        [$kode, $rekening] = $this->createMasterRefs(2026);
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);

        // 2 bulan identik (input tidak urut) -> harus tergabung & urut Januari -> April
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS A4',
            'uraian_arkas' => 'Kertas HVS A4 70 gram',
            'id_barang_arkas' => 'BRG-001',
            'harga_satuan' => 55000,
            'bulan' => 'April',
            'jumlah' => 3,
            'satuan' => 'Rim',
        ]);
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS A4',
            'uraian_arkas' => 'Kertas HVS A4 70 gram',
            'id_barang_arkas' => 'BRG-001',
            'harga_satuan' => 55000,
            'bulan' => 'Januari',
            'jumlah' => 2,
            'satuan' => 'Rim',
        ]);

        // Harga satuan berbeda -> harus terpisah
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS A4',
            'uraian_arkas' => 'Kertas HVS A4 70 gram',
            'harga_satuan' => 60000,
            'bulan' => 'Mei',
            'jumlah' => 1,
            'satuan' => 'Rim',
        ]);

        // Uraian ARKAS berbeda -> harus terpisah
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Spidol Papan Tulis',
            'uraian_arkas' => 'Spidol Whiteboard Hitam',
            'harga_satuan' => 12000,
            'bulan' => 'Februari',
            'jumlah' => 5,
            'satuan' => 'Buah',
        ]);

        $res = $this->getJson(
            "/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$penganggaran->id}&mode=awal",
            $creds['headers_helper']
        )->assertOk();

        $res->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.pending', 3);

        $items = $res->json('items');
        $grouped = collect($items)->first(
            fn (array $it) => ($it['uraian_arkas'] ?? '') === 'Kertas HVS A4 70 gram' && (float) $it['harga_satuan'] === 55000.0
        );

        $this->assertNotNull($grouped);
        $this->assertSame(['Januari', 'April'], collect($grouped['alokasi_bulanan'])->pluck('bulan')->all());
        $this->assertSame([2, 3], collect($grouped['alokasi_bulanan'])->pluck('jumlah')->all());
        $this->assertSame(5, $grouped['total_volume']);
        $this->assertEquals(275000.0, $grouped['total_anggaran']);
        $this->assertCount(2, $grouped['row_ids']);
    }

    public function test_perubahan_mode_works_for_reguler_and_kinerja_but_rejects_silpa(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();
        [$kode, $rekening] = $this->createMasterRefs(2026);

        $reguler = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        RkasPerubahan::create([
            'penganggaran_id' => $reguler->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Tinta Printer',
            'harga_satuan' => 95000,
            'bulan' => 'Agustus',
            'jumlah' => 2,
            'satuan' => 'Botol',
        ]);

        $kinerja = $this->createPenganggaran(KinerjaPenganggaran::class, 5000000, 2026);
        KinerjaRkasPerubahan::create([
            'kinerja_penganggaran_id' => $kinerja->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Buku Referensi',
            'harga_satuan' => 80000,
            'bulan' => 'Oktober',
            'jumlah' => 4,
            'satuan' => 'Eksemplar',
        ]);

        $silpa = $this->createPenganggaran(SilpaPenganggaran::class, 1000000, 2026);
        $kinerjaSilpa = $this->createPenganggaran(KinerjaSilpaPenganggaran::class, 1000000, 2026);

        $this->getJson("/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$reguler->id}&mode=perubahan", $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('summary.total', 1);

        $this->getJson("/arkas-agent/rkas/queue?variant=kinerja&penganggaran_id={$kinerja->id}&mode=perubahan", $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('summary.total', 1);

        $this->getJson("/arkas-agent/rkas/queue?variant=silpa&penganggaran_id={$silpa->id}&mode=perubahan", $creds['headers_helper'])
            ->assertStatus(422);

        $this->getJson("/arkas-agent/rkas/queue?variant=kinerja_silpa&penganggaran_id={$kinerjaSilpa->id}&mode=perubahan", $creds['headers_helper'])
            ->assertStatus(422);
    }

    public function test_pergeseran_mode_maps_added_updated_deleted_for_approved_and_active_sessions(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();
        [$kode, $rekening] = $this->createMasterRefs(2026);
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);

        // Sesi disetujui (menggunakan changes_summary tersimpan)
        $approved = RkasPergeseran::create([
            'variant' => 'reguler',
            'scope' => RkasPergeseran::SCOPE_RKAS,
            'penganggaran_id' => $penganggaran->id,
            'urutan' => 1,
            'status' => RkasPergeseran::STATUS_DISETUJUI,
            'baseline_totals' => [],
            'final_totals' => [],
            'baseline_items' => [],
            'changes_summary' => [
                'added' => [[
                    'id' => 901,
                    'kode_id' => $kode->id,
                    'kode_rekening_id' => $rekening->id,
                    'uraian' => 'Item Tambah',
                    'uraian_arkas' => 'Item Tambah ARKAS',
                    'bulan' => 'Mei',
                    'jumlah' => 2,
                    'satuan' => 'Buah',
                    'harga_satuan' => 25000,
                ]],
                'updated' => [[
                    'id' => 902,
                    'before' => [
                        'id' => 902,
                        'kode_id' => $kode->id,
                        'kode_rekening_id' => $rekening->id,
                        'uraian' => 'Item Ubah',
                        'bulan' => 'Juni',
                        'jumlah' => 1,
                        'satuan' => 'Paket',
                        'harga_satuan' => 100000,
                    ],
                    'after' => [
                        'id' => 902,
                        'kode_id' => $kode->id,
                        'kode_rekening_id' => $rekening->id,
                        'uraian' => 'Item Ubah',
                        'bulan' => 'Juni',
                        'jumlah' => 3,
                        'satuan' => 'Paket',
                        'harga_satuan' => 100000,
                    ],
                ]],
                'deleted' => [[
                    'id' => 903,
                    'kode_id' => $kode->id,
                    'kode_rekening_id' => $rekening->id,
                    'uraian' => 'Item Hapus',
                    'bulan' => 'Juli',
                    'jumlah' => 1,
                    'satuan' => 'Unit',
                    'harga_satuan' => 500000,
                ]],
                'stats' => ['added' => 1, 'updated' => 1, 'deleted' => 1],
            ],
            'started_at' => now(),
            'approved_at' => now(),
        ]);

        $resApproved = $this->getJson(
            "/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$penganggaran->id}&mode=pergeseran&pergeseran_id={$approved->id}",
            $creds['headers_helper']
        )->assertOk()->assertJsonPath('summary.total', 3);

        $actions = collect($resApproved->json('items'))->pluck('action_type')->all();
        $this->assertEqualsCanonicalizing(['add', 'update', 'delete'], $actions);

        $updatedItem = collect($resApproved->json('items'))->firstWhere('action_type', 'update');
        $this->assertSame(1, $updatedItem['before']['jumlah']);
        $this->assertSame(3, $updatedItem['after']['jumlah']);

        // Sesi aktif (live diff dari baseline_items vs data RKAS terkini)
        $rowUpdate = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Pulpen Gel',
            'harga_satuan' => 5000,
            'bulan' => 'Maret',
            'jumlah' => 10,
            'satuan' => 'Buah',
        ]);
        $rowDelete = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Penghapus Karet',
            'harga_satuan' => 3000,
            'bulan' => 'Maret',
            'jumlah' => 5,
            'satuan' => 'Buah',
        ]);

        $baseline = app(RkasPergeseranService::class)->captureItemsSnapshot('reguler', RkasPergeseran::SCOPE_RKAS, $penganggaran->id);
        $activeSession = RkasPergeseran::create([
            'variant' => 'reguler',
            'scope' => RkasPergeseran::SCOPE_RKAS,
            'penganggaran_id' => $penganggaran->id,
            'urutan' => 2,
            'status' => RkasPergeseran::STATUS_AKTIF,
            'baseline_totals' => [],
            'baseline_items' => $baseline,
            'changes_summary' => null,
            'started_at' => now(),
        ]);

        // Lakukan perubahan live: ubah $rowUpdate, hapus $rowDelete, tambah item baru
        $rowUpdate->update(['jumlah' => 20]);
        $rowDelete->delete();
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Map Plastik',
            'harga_satuan' => 4000,
            'bulan' => 'April',
            'jumlah' => 15,
            'satuan' => 'Buah',
        ]);

        $resActive = $this->getJson(
            "/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$penganggaran->id}&mode=pergeseran&pergeseran_id={$activeSession->id}",
            $creds['headers_helper']
        )->assertOk()->assertJsonPath('summary.total', 3);

        $activeActions = collect($resActive->json('items'))->pluck('action_type')->all();
        $this->assertEqualsCanonicalizing(['add', 'update', 'delete'], $activeActions);
    }

    public function test_progress_upsert_reset_and_stale_detection_without_duplicates(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();
        [$kode, $rekening] = $this->createMasterRefs(2026);
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);

        $rkas = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kode->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 50000,
            'bulan' => 'Januari',
            'jumlah' => 4,
            'satuan' => 'Rim',
        ]);

        $queue1 = $this->getJson(
            "/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$penganggaran->id}&mode=awal",
            $creds['headers_helper']
        )->assertOk();
        $item = $queue1->json('items.0');

        // Tandai done
        $this->postJson('/arkas-agent/rkas/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'mode' => 'awal',
            'item_key' => $item['item_key'],
            'item_fingerprint' => $item['item_fingerprint'],
            'status' => 'done',
            'device_name' => 'LAPTOP-TEST',
        ], $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('progress_status', 'done')
            ->assertJsonPath('summary.done', 1);

        // Upsert skipped (tidak boleh membuat baris duplikat pada pergeseran_id = 0)
        $this->postJson('/arkas-agent/rkas/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'mode' => 'awal',
            'item_key' => $item['item_key'],
            'item_fingerprint' => $item['item_fingerprint'],
            'status' => 'skipped',
            'device_name' => 'LAPTOP-TEST',
        ], $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('progress_status', 'skipped')
            ->assertJsonPath('summary.skipped', 1);

        $this->assertSame(1, ArkasAutofillProgress::query()->count());
        $this->assertSame(0, (int) ArkasAutofillProgress::query()->first()->pergeseran_id);

        // Ubah jumlah di SIKAS -> status harus otomatis menjadi 'stale'
        $rkas->update(['jumlah' => 6]);
        $this->getJson(
            "/arkas-agent/rkas/queue?variant=reguler&penganggaran_id={$penganggaran->id}&mode=awal",
            $creds['headers_helper']
        )->assertOk()
            ->assertJsonPath('items.0.progress_status', 'stale')
            ->assertJsonPath('summary.stale', 1);

        // Reset ke pending -> baris dihapus
        $this->postJson('/arkas-agent/rkas/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'mode' => 'awal',
            'item_key' => $item['item_key'],
            'item_fingerprint' => $item['item_fingerprint'],
            'status' => 'pending',
        ], $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('progress_status', 'pending')
            ->assertJsonPath('summary.pending', 1);

        $this->assertSame(0, ArkasAutofillProgress::query()->count());
    }

    public function test_profile_endpoint_returns_valid_selector_schema(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();

        $this->getJson('/arkas-agent/rkas/profile?arkas_version=4.3.3', $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('arkas_version', '4.3.3')
            ->assertJsonStructure([
                'profile_version',
                'arkas_version',
                'updated_at',
                'window',
                'form_guard',
                'forbidden_button_labels',
                'selectors',
                'timings_ms',
            ]);
    }

    public function test_profile_endpoint_sanitizes_path_traversal_version(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();

        $res = $this->getJson('/arkas-agent/rkas/profile?arkas_version=../../etc/passwd', $creds['headers_helper'])
            ->assertOk()
            ->assertJsonPath('arkas_version', '4.3.3')
            ->assertJsonPath('profile_version', '2.4.0');

        $this->assertContains('button-submit', $res->json('forbidden_button_labels'));
    }

    public function test_progress_endpoint_rejects_missing_penganggaran_without_writing_row(): void
    {
        $creds = $this->seedAgentAndHelperCredentials();

        $this->postJson('/arkas-agent/rkas/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => 999999,
            'mode' => 'awal',
            'pergeseran_id' => 0,
            'item_key' => str_repeat('a', 64),
            'item_fingerprint' => str_repeat('b', 64),
            'status' => 'done',
        ], $creds['headers_helper'])->assertStatus(422);

        $this->assertDatabaseCount('arkas_autofill_progress', 0);
    }

    public function test_download_endpoints_enforce_permissions_and_isolate_tokens(): void
    {
        $readOnlyRole = Role::create([
            'name' => 'Read Only Tester',
            'slug' => 'read_only_tester',
            'permissions' => ['path_arkas' => PermissionCatalog::LEVEL_READ],
        ]);
        $readOnlyUser = User::factory()->create(['role' => $readOnlyRole->slug]);

        $bendahara = User::factory()->create(['role' => 'bendahara']);

        // User tanpa izin Kelola path_arkas ditolak 403
        $this->actingAs($readOnlyUser)->get('/arkas-tools/helper/download-exe')->assertStatus(403);
        $this->actingAs($readOnlyUser)->postJson('/arkas-tools/helper/download-config')->assertStatus(403);
        $this->actingAs($readOnlyUser)->deleteJson('/arkas-tools/helper/token')->assertStatus(403);

        // Sebelum PIN diatur -> download-config mengembalikan 422
        $this->actingAs($bendahara)
            ->postJson('/arkas-tools/helper/download-config')
            ->assertStatus(422);

        // Binary belum ada -> 404 dengan pesan ramah
        $this->actingAs($bendahara)
            ->getJson('/arkas-tools/helper/download-exe')
            ->assertStatus(404);

        // Simpan file binary dummy -> 200 download
        file_put_contents($this->helperBinaryPath, 'MZ-FAKE-EXE');
        $this->actingAs($bendahara)
            ->get('/arkas-tools/helper/download-exe')
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=SIKAS-ARKAS-Helper.exe');

        // Atur PIN & buat token Agent Sync (.bat)
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin('246810');
        $agentToken = $stateStore->rotateAgentToken();

        // Download sikas-helper.json -> tanpa key 'pin', tidak mematikan token .bat
        $configRes = $this->actingAs($bendahara)
            ->post('/arkas-tools/helper/download-config')
            ->assertOk();
        $configData = json_decode((string) $configRes->getContent(), true);
        $this->assertIsArray($configData);
        $this->assertArrayHasKey('server_url', $configData);
        $this->assertArrayHasKey('sync_token', $configData);
        $this->assertArrayNotHasKey('pin', $configData);
        $helperToken = (string) $configData['sync_token'];
        $this->assertNotSame($agentToken, $helperToken);

        // Kedua token aktif bersamaan
        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));
        $this->assertTrue($stateStore->verifyAgentCredentials($helperToken, '246810'));

        // Cabut token Helper -> token Agent Sync (.bat) tetap aktif!
        $this->actingAs($bendahara)
            ->deleteJson('/arkas-tools/helper/token')
            ->assertOk()
            ->assertJsonPath('agent.has_helper_token', false)
            ->assertJsonPath('agent.has_token', true);

        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));
        $this->assertFalse($stateStore->verifyAgentCredentials($helperToken, '246810'));
    }

    public function test_download_bundle_zip_enforces_permissions_and_contains_exe_config_and_guide(): void
    {
        $readOnlyRole = Role::create([
            'name' => 'Read Only Zip Tester',
            'slug' => 'read_only_zip_tester',
            'permissions' => ['path_arkas' => PermissionCatalog::LEVEL_READ],
        ]);
        $readOnlyUser = User::factory()->create(['role' => $readOnlyRole->slug]);
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        // 1. User tanpa izin Kelola path_arkas ditolak 403
        $this->actingAs($readOnlyUser)->postJson('/arkas-tools/helper/download-bundle')->assertStatus(403);

        // 2. Sebelum PIN diatur -> 422
        $this->actingAs($bendahara)->postJson('/arkas-tools/helper/download-bundle')->assertStatus(422);

        // 3. PIN sudah diatur, binary belum ada -> 404
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin('246810');
        $agentToken = $stateStore->rotateAgentToken();
        $this->actingAs($bendahara)->postJson('/arkas-tools/helper/download-bundle')->assertStatus(404);

        // 4. Binary tersedia -> 200 download ZIP berisi exe + sikas-helper.json (tanpa PIN) + panduan
        file_put_contents($this->helperBinaryPath, 'MZ-FAKE-BUNDLE-EXE');

        $res = $this->actingAs($bendahara)
            ->post('/arkas-tools/helper/download-bundle')
            ->assertOk()
            ->assertHeader('content-type', 'application/zip')
            ->assertHeader('content-disposition', 'attachment; filename=SIKAS-ARKAS-Helper-Paket.zip');

        /** @var BinaryFileResponse $binaryResponse */
        $binaryResponse = $res->baseResponse;
        $zipPath = $binaryResponse->getFile()->getPathname();
        $this->assertFileExists($zipPath);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        try {
            $exeBytes = $zip->getFromName('SIKAS-ARKAS-Helper/SIKAS-ARKAS-Helper.exe');
            $configRaw = $zip->getFromName('SIKAS-ARKAS-Helper/sikas-helper.json');
            $guideText = $zip->getFromName('SIKAS-ARKAS-Helper/BACA-PANDUAN.txt');

            $this->assertSame('MZ-FAKE-BUNDLE-EXE', $exeBytes);
            $this->assertIsString($configRaw);
            $this->assertIsString($guideText);
            $this->assertNotEmpty(trim($guideText));
            $this->assertStringContainsString('v2.2.0', $guideText);
            $this->assertStringContainsString('BKU', $guideText);
            $this->assertStringContainsString('Lapor Pajak', $guideText);

            $configData = json_decode($configRaw, true);
            $this->assertIsArray($configData);
            $this->assertArrayHasKey('server_url', $configData);
            $this->assertArrayHasKey('sync_token', $configData);
            $this->assertArrayNotHasKey('pin', $configData);

            // Token .bat lama tetap aktif bersamaan dengan token Helper baru di dalam ZIP
            $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));
            $this->assertTrue($stateStore->verifyAgentCredentials((string) $configData['sync_token'], '246810'));
        } finally {
            $zip->close();
            @unlink($zipPath);
        }
    }

    public function test_helper_pairing_code_flow_single_use_and_isolated_from_bat_token(): void
    {
        $readOnlyRole = Role::create([
            'name' => 'Read Only Pair Tester',
            'slug' => 'read_only_pair_tester',
            'permissions' => ['path_arkas' => PermissionCatalog::LEVEL_READ],
        ]);
        $readOnlyUser = User::factory()->create(['role' => $readOnlyRole->slug]);
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        // 1. User tanpa izin ditolak 403
        $this->actingAs($readOnlyUser)->postJson('/arkas-tools/helper/pairing-code')->assertStatus(403);

        // 2. Sebelum PIN diatur -> 422
        $this->actingAs($bendahara)->postJson('/arkas-tools/helper/pairing-code')->assertStatus(422);

        // 3. Set PIN & rotasi token .bat lama
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin('246810');
        $agentToken = $stateStore->rotateAgentToken();

        // 4. Buat Kode Pairing 6 digit
        $gen = $this->actingAs($bendahara)
            ->postJson('/arkas-tools/helper/pairing-code')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('ttl_seconds', 300);

        $code = (string) $gen->json('pairing_code');
        $formatted = (string) $gen->json('formatted_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(substr($code, 0, 3).'-'.substr($code, 3, 3), $formatted);

        // 5. PIN salah ditolak 401 (kode pairing tidak hangus)
        $this->postJson('/arkas-agent/helper/pair', [
            'pairing_code' => $code,
            'pin' => '999999',
        ])->assertStatus(401);

        // 6. Kode valid (dengan format XXX-XXX) + PIN benar -> dapat sync_token
        $pairRes = $this->postJson('/arkas-agent/helper/pair', [
            'pairing_code' => $formatted,
            'pin' => '246810',
        ])->assertOk()->assertJsonPath('status', 'ok');

        $helperToken = (string) $pairRes->json('sync_token');
        $this->assertSame(64, strlen($helperToken));
        $this->assertTrue($stateStore->verifyAgentCredentials($helperToken, '246810'));
        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));

        // 7. Single-use: kode tidak bisa dipakai ulang
        $this->postJson('/arkas-agent/helper/pair', [
            'pairing_code' => $code,
            'pin' => '246810',
        ])->assertStatus(401);

        // 8. Revoke Helper menghapus kode pairing baru & token Helper, tapi token .bat tetap aktif
        $gen2 = $this->actingAs($bendahara)->postJson('/arkas-tools/helper/pairing-code')->assertOk();
        $code2 = (string) $gen2->json('pairing_code');
        $this->actingAs($bendahara)->deleteJson('/arkas-tools/helper/token')->assertOk();

        $this->postJson('/arkas-agent/helper/pair', [
            'pairing_code' => $code2,
            'pin' => '246810',
        ])->assertStatus(401);
        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));
    }

    public function test_generate_and_reveal_helper_token_stores_hash_and_encrypted_copy_safely(): void
    {
        $readOnlyRole = Role::create([
            'name' => 'Read Only Token Tester',
            'slug' => 'read_only_token_tester',
            'permissions' => ['path_arkas' => PermissionCatalog::LEVEL_READ],
        ]);
        $readOnlyUser = User::factory()->create(['role' => $readOnlyRole->slug]);
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        // 1. User tanpa izin tulis path_arkas ditolak 403
        $this->actingAs($readOnlyUser)->postJson('/arkas-tools/helper/token')->assertStatus(403);
        $this->actingAs($readOnlyUser)->postJson('/arkas-tools/helper/token/reveal')->assertStatus(403);

        // 2. Sebelum PIN diatur -> 422
        $this->actingAs($bendahara)->postJson('/arkas-tools/helper/token')->assertStatus(422);

        // 3. Set PIN & token .bat Agent Sync
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin('246810');
        $agentToken = $stateStore->rotateAgentToken();

        // 4. Buat Token Helper baru
        $gen = $this->actingAs($bendahara)
            ->postJson('/arkas-tools/helper/token')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('agent.has_helper_token', true)
            ->assertJsonPath('agent.can_copy_helper_token', true)
            ->assertJsonPath('agent.has_token', true);

        $token = (string) $gen->json('token');
        $this->assertSame(64, strlen($token));

        // 5. Pastikan plaintext TIDAK tersimpan mentah di state.json, hanya hash + encrypted
        $rawState = (string) file_get_contents($stateStore->getStatePath());
        $this->assertStringNotContainsString($token, $rawState);
        $decodedState = json_decode($rawState, true);
        $this->assertSame(hash('sha256', $token), $decodedState['agent']['helper_token_hash'] ?? null);
        $this->assertNotEmpty($decodedState['agent']['helper_token_encrypted'] ?? null);

        // 6. Kredensial Helper & .bat Agent Sync sama-sama aktif
        $this->assertTrue($stateStore->verifyAgentCredentials($token, '246810'));
        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));

        // 7. Reveal mengembalikan token identik
        $this->actingAs($bendahara)
            ->postJson('/arkas-tools/helper/token/reveal')
            ->assertOk()
            ->assertJsonPath('token', $token);

        // 8. Summary /arkas-tools/path tidak pernah membocorkan hash/encrypted/token
        $pathRes = $this->actingAs($bendahara)->getJson('/arkas-tools/path')->assertOk();
        $this->assertArrayNotHasKey('helper_token_hash', (array) $pathRes->json('agent'));
        $this->assertArrayNotHasKey('helper_token_encrypted', (array) $pathRes->json('agent'));
        $this->assertTrue((bool) $pathRes->json('agent.can_copy_helper_token'));

        // 9. Revoke menghapus hash & salinan terenkripsi -> reveal 404
        $this->actingAs($bendahara)
            ->deleteJson('/arkas-tools/helper/token')
            ->assertOk()
            ->assertJsonPath('agent.has_helper_token', false)
            ->assertJsonPath('agent.can_copy_helper_token', false);

        $this->actingAs($bendahara)->postJson('/arkas-tools/helper/token/reveal')->assertStatus(404);
        $this->assertFalse($stateStore->verifyAgentCredentials($token, '246810'));
        $this->assertTrue($stateStore->verifyAgentCredentials($agentToken, '246810'));
    }
}
