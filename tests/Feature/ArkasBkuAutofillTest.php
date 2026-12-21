<?php

namespace Tests\Feature;

use App\Models\ArkasBkuAutofillProgress;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaSilpaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SetorTunai;
use App\Models\SilpaPenganggaran;
use App\Services\ArkasStateStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ArkasBkuAutofillTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = storage_path('app/temp/test_arkas_bku_autofill_'.uniqid());
        @mkdir($this->tempRoot.'/uploads', 0755, true);

        Config::set('arkas.state_path', $this->tempRoot.'/uploads/state.json');
        RateLimiter::clear('arkas-agent-auth:127.0.0.1');
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('arkas-agent-auth:127.0.0.1');
        if (is_dir($this->tempRoot)) {
            foreach (scandir($this->tempRoot.'/uploads') ?: [] as $item) {
                if ($item !== '.' && $item !== '..') {
                    @unlink($this->tempRoot.'/uploads/'.$item);
                }
            }
            @rmdir($this->tempRoot.'/uploads');
            @rmdir($this->tempRoot);
        }

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function seedHelperHeaders(string $pin = '123456'): array
    {
        $stateStore = app(ArkasStateStore::class);
        $stateStore->setAgentPin($pin);
        $helperToken = $stateStore->rotateHelperToken();

        return [
            'X-Arkas-Sync-Token' => $helperToken,
            'X-Arkas-Sync-Pin' => $pin,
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

    /**
     * @return array{0: KodeKegiatan, 1: RekeningBelanja}
     */
    private function createMasterRefs(int $tahun = 2026): array
    {
        $kode = KodeKegiatan::create([
            'tahun' => $tahun,
            'sumber_dana' => KodeKegiatan::SUMBER_SEMUA,
            'kode' => '05.08.02.',
            'program' => 'Standar Sarpras',
            'sub_program' => 'Pemeliharaan Sarpras',
            'uraian' => 'Pengadaan Peralatan Sekolah',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => $tahun,
            'kode_rekening' => '5.1.02.01.01.0018',
            'rincian_objek' => 'Belanja Suku Cadang',
            'kategori' => 'Operasi',
        ]);

        return [$kode, $rekening];
    }

    public function test_bku_options_requires_auth_and_excludes_bosda(): void
    {
        $this->getJson('/arkas-agent/bku/options')->assertStatus(401);

        $headers = $this->seedHelperHeaders();
        $reguler = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        $this->createPenganggaran(KinerjaPenganggaran::class, 5000000, 2026);
        $this->createPenganggaran(SilpaPenganggaran::class, 2000000, 2026);
        $this->createPenganggaran(KinerjaSilpaPenganggaran::class, 1000000, 2026);
        $this->createPenganggaran(BosdaPenganggaran::class, 3000000, 2026);

        PenerimaanDana::create([
            'penganggaran_id' => $reguler->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'tanggal_terima' => '2026-03-05',
            'jumlah_dana' => 5000000,
        ]);

        $res = $this->getJson('/arkas-agent/bku/options', $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $variants = collect($res->json('supported_variants'))->pluck('key')->all();
        $this->assertSame(['reguler', 'kinerja', 'silpa', 'kinerja_silpa'], $variants);
        $this->assertNotContains('bosda', $variants);

        $regEntry = collect($res->json('penganggarans'))->firstWhere('variant', 'reguler');
        $this->assertSame([3], $regEntry['available_months']);

        $this->getJson("/arkas-agent/bku/queue?variant=bosda&penganggaran_id={$reguler->id}&bulan=3", $headers)
            ->assertStatus(422);
    }

    public function test_bku_queue_orders_chronologically_and_separates_belanja_from_kas_checklists(): void
    {
        $headers = $this->seedHelperHeaders();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        [$kode, $rekening] = $this->createMasterRefs(2026);

        // Semua pada tanggal yang sama: 2026-06-10
        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'tanggal_terima' => '2026-06-10',
            'jumlah_dana' => 5000000,
        ]);
        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2026-06-10',
            'jumlah_penarikan' => 1000000,
        ]);
        SetorTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_setor' => '2026-06-10',
            'jumlah_setor' => 100000,
        ]);
        $belanja = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'id_transaksi' => '010/BOSP/2026',
            'nomor_nota' => 'BNU-010',
            'tanggal_transaksi' => '2026-06-10',
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'uraian' => 'Belanja ATK & Konsumsi',
            'jenis_transaksi' => 'non-tunai',
            'is_siplah' => true,
            'nama_toko' => 'Toko Surya',
            'alamat_toko' => 'Tolitoli',
            'nomor_telepon' => '081234567890',
            'npwp' => '01.234.567.8-901.000',
            'anggaran' => 500000,
            'dibelanjakan' => 500000,
            'total_transaksi_kotor' => 500000,
            'pajak' => 'PPh 23',
            'persen_pajak' => 2,
            'total_pajak' => 10000,
            'pajak_daerah' => 'PB1',
            'persen_pajak_daerah' => 10,
            'total_pajak_daerah' => 50000,
            'tanggal_lapor' => '2026-06-10',
            'ntpn' => 'NTPN123456789',
            'kode_masa_pajak' => '06-2026',
            'is_bunga_record' => false,
        ]);
        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $belanja->id,
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'uraian' => 'Kertas HVS A4',
            'uraian_arkas' => 'Kertas HVS A4 70gr',
            'volume' => 5,
            'satuan' => 'rim',
            'harga_satuan' => 60000,
            'jumlah' => 300000,
        ]);
        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $belanja->id,
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'uraian' => 'Tinta Printer',
            'uraian_arkas' => 'Tinta Printer Hitam',
            'volume' => 2,
            'satuan' => 'botol',
            'harga_satuan' => 100000,
            'jumlah' => 200000,
        ]);
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'id_transaksi' => 'BUNGA-06',
            'tanggal_transaksi' => '2026-06-10',
            'uraian' => 'Bunga Bank Juni 2026',
            'jenis_transaksi' => 'non-tunai',
            'is_bunga_record' => true,
            'bunga_bank' => 25000,
            'pajak_bunga_bank' => 5000,
            'anggaran' => 0,
            'dibelanjakan' => 0,
        ]);

        $res = $this->getJson("/arkas-agent/bku/queue?variant=reguler&penganggaran_id={$penganggaran->id}&bulan=6", $headers)
            ->assertOk()
            ->assertJsonPath('summary.total', 6)
            ->assertJsonPath('summary.belanja_total', 1)
            ->assertJsonPath('summary.kas_total', 5);

        $items = $res->json('items');
        $this->assertSame(
            ['penerimaan', 'penarikan', 'setor', 'belanja', 'lapor_pajak', 'bunga'],
            array_column($items, 'entry_type')
        );

        foreach ($items as $item) {
            $this->assertSame(
                in_array($item['entry_type'], ['belanja', 'lapor_pajak'], true),
                $item['can_autofill']
            );
        }

        $belanjaCard = $items[3];
        $this->assertCount(2, $belanjaCard['items']);
        $this->assertTrue($belanjaCard['is_siplah']);
        $this->assertSame('081234567890', $belanjaCard['nomor_telepon']);
        $this->assertTrue($belanjaCard['pajak']['has_pajak']);
        $this->assertSame('PPh 23', $belanjaCard['pajak']['jenis']);
        $this->assertSame(50000.0, (float) $belanjaCard['pajak']['nominal_daerah']);

        $pajakCard = $items[4];
        $this->assertSame('NTPN123456789', $pajakCard['ntpn']);
        $this->assertSame(60000.0, (float) $pajakCard['nominal']);
        $this->assertCount(1, $pajakCard['ntpn_entries']);
        $this->assertSame('2026-06-10', $pajakCard['tanggal_transaksi']);
        $this->assertSame(1, $res->json('summary.lapor_pajak_total'));
    }

    public function test_bku_lapor_pajak_appears_in_transaction_month_even_when_reported_in_later_month(): void
    {
        $headers = $this->seedHelperHeaders();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        [$kode, $rekening] = $this->createMasterRefs(2026);

        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'id_transaksi' => '099/BOSP/2026',
            'tanggal_transaksi' => '2026-09-14',
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'uraian' => 'Belanja Konsumsi September',
            'jenis_transaksi' => 'non-tunai',
            'nama_toko' => 'Bendahara KKKS',
            'anggaran' => 400000,
            'dibelanjakan' => 400000,
            'total_transaksi_kotor' => 400000,
            'pajak' => 'PPh 23',
            'persen_pajak' => 2,
            'total_pajak' => 8000,
            'tanggal_lapor' => '2026-12-14',
            'ntpn' => 'OB3992MF24FMEONT',
            'pajak_daerah' => 'PB1',
            'persen_pajak_daerah' => 10,
            'total_pajak_daerah' => 40000,
            'tanggal_lapor_pajak_daerah' => '2026-12-14',
            'nomor_bukti_lapor_pajak_daerah' => 'OB3992MF24FMEONT',
            'is_bunga_record' => false,
        ]);

        // Muncul di bulan transaksi (September), bukan Desember, dan duplikat NTPN digabung jadi 1 baris
        $sepRes = $this->getJson("/arkas-agent/bku/queue?variant=reguler&penganggaran_id={$penganggaran->id}&bulan=9", $headers)
            ->assertOk()
            ->assertJsonPath('summary.lapor_pajak_total', 1);

        $laporCard = collect($sepRes->json('items'))->firstWhere('entry_type', 'lapor_pajak');
        $this->assertNotNull($laporCard);
        $this->assertTrue($laporCard['can_autofill']);
        $this->assertSame('2026-09-14', $laporCard['tanggal_transaksi']);
        $this->assertSame('2026-12-14', $laporCard['tanggal']);
        $this->assertCount(1, $laporCard['ntpn_entries']);

        // Bulan Desember tidak boleh memunculkan kartu Lapor Pajak milik transaksi September
        $this->getJson("/arkas-agent/bku/queue?variant=reguler&penganggaran_id={$penganggaran->id}&bulan=12", $headers)
            ->assertOk()
            ->assertJsonPath('summary.lapor_pajak_total', 0)
            ->assertJsonPath('summary.total', 0);
    }

    public function test_bku_progress_upsert_stale_detection_and_validation_guard(): void
    {
        $headers = $this->seedHelperHeaders();
        $penganggaran = $this->createPenganggaran(Penganggaran::class, 10000000, 2026);
        [$kode, $rekening] = $this->createMasterRefs(2026);

        $belanja = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'id_transaksi' => '020/BOSP/2026',
            'tanggal_transaksi' => '2026-07-15',
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'uraian' => 'Belanja Pemeliharaan',
            'jenis_transaksi' => 'tunai',
            'nama_toko' => 'Toko Bangunan',
            'anggaran' => 200000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
            'is_bunga_record' => false,
        ]);

        // Validasi menolak penganggaran fiktif / bulan di luar 1-12 tanpa menulis DB
        $this->postJson('/arkas-agent/bku/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => 999999,
            'bulan' => 7,
            'item_key' => str_repeat('a', 64),
            'item_fingerprint' => str_repeat('b', 64),
            'status' => 'done',
        ], $headers)->assertStatus(422);

        $this->postJson('/arkas-agent/bku/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'bulan' => 13,
            'item_key' => str_repeat('a', 64),
            'item_fingerprint' => str_repeat('b', 64),
            'status' => 'done',
        ], $headers)->assertStatus(422);

        $this->assertSame(0, ArkasBkuAutofillProgress::count());

        $queueRes = $this->getJson("/arkas-agent/bku/queue?variant=reguler&penganggaran_id={$penganggaran->id}&bulan=7", $headers)
            ->assertOk();
        $item = $queueRes->json('items.0');

        // Tandai selesai
        $this->postJson('/arkas-agent/bku/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'bulan' => 7,
            'item_key' => $item['item_key'],
            'item_fingerprint' => $item['item_fingerprint'],
            'status' => 'done',
            'device_name' => 'Laptop-Bendahara',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('summary.done', 1);

        // Ubah nomor telepon di SIKAS -> otomatis jadi 'stale' (Cek Ulang)
        $belanja->update(['nomor_telepon' => '082233445566']);

        $this->getJson("/arkas-agent/bku/queue?variant=reguler&penganggaran_id={$penganggaran->id}&bulan=7", $headers)
            ->assertOk()
            ->assertJsonPath('items.0.nomor_telepon', '082233445566')
            ->assertJsonPath('items.0.progress_status', 'stale')
            ->assertJsonPath('summary.stale', 1);

        // Reset ke pending -> baris dihapus
        $this->postJson('/arkas-agent/bku/progress', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'bulan' => 7,
            'item_key' => $item['item_key'],
            'item_fingerprint' => $item['item_fingerprint'],
            'status' => 'pending',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('summary.pending', 1);

        $this->assertSame(0, ArkasBkuAutofillProgress::count());
    }
}
