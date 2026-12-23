<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaBukuKasUmumUraianDetail;
use App\Models\KinerjaPenganggaran;
use App\Models\PbdPlan;
use App\Models\Penganggaran;
use App\Models\RefPtk;
use App\Models\RekeningBelanja;
use App\Models\Role;
use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use App\Models\SarprasMutasi;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SarprasFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private SekolahProfile $sekolah;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Negeri 1 Sarpras',
            'npsn' => '60729999',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Soni',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 10',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_sarpras',
            'role' => 'bendahara',
        ]);
    }

    public function test_ruangan_and_barang_hybrid_crud_and_invariants(): void
    {
        $ptk = RefPtk::create([
            'tahun' => 2026,
            'nama' => 'Guru Penanggung Jawab',
            'nuptk' => '1234567890123456',
            'jenis_ptk_arkas' => RefPtk::JENIS_GURU,
            'is_active' => true,
        ]);

        // Create room with auto-generated code and luas_m2
        $rRes = $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.ruangan.store'), [
                'nama_ruangan' => 'Ruang Kelas VII A',
                'jenis_ruangan' => 'kelas',
                'panjang_m' => 9,
                'lebar_m' => 7,
                'kondisi_ruangan' => 'baik',
                'penanggung_jawab_ptk_id' => $ptk->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->actingAs($this->bendahara)
            ->get(route('sarpras.index'))
            ->assertOk();

        $ruanganId = (int) $rRes->json('ruangan.id');
        $ruangan = SarprasRuangan::findOrFail($ruanganId);
        $this->assertEquals(63.0, $ruangan->luas_m2);
        $this->assertStringStartsWith('KLS-', $ruangan->kode_ruangan);

        // Create batch barang
        $bRes = $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.store'), [
                'ruangan_id' => $ruanganId,
                'kategori_kib' => 'kib_b',
                'tracking_mode' => 'batch',
                'nama_barang' => 'Kursi Siswa Kayu',
                'tahun_perolehan' => 2026,
                'asal_perolehan' => 'bosp_reguler',
                'harga_satuan' => 250000,
                'jumlah_baik' => 18,
                'jumlah_rusak_ringan' => 2,
                'jumlah_rusak_berat' => 0,
            ])
            ->assertStatus(201);

        $batch = SarprasBarang::findOrFail((int) $bRes->json('barang.id'));
        $this->assertSame(20, $batch->jumlah_total);
        $this->assertSame(5000000.0, $batch->total_harga);
        $this->assertSame('0001–0020', $batch->registerLabel());
        $this->assertNotEmpty($batch->qr_token);

        // Unit mode rejects qty != 1
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.store'), [
                'ruangan_id' => $ruanganId,
                'kategori_kib' => 'kib_b',
                'tracking_mode' => 'unit',
                'nama_barang' => 'Laptop Lenovo',
                'tahun_perolehan' => 2026,
                'asal_perolehan' => 'bosp_reguler',
                'harga_satuan' => 7500000,
                'jumlah_baik' => 2,
                'jumlah_rusak_ringan' => 0,
                'jumlah_rusak_berat' => 0,
            ])
            ->assertStatus(422);

        // Valid unit item
        $uRes = $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.store'), [
                'ruangan_id' => $ruanganId,
                'kategori_kib' => 'kib_b',
                'tracking_mode' => 'unit',
                'nama_barang' => 'Laptop Lenovo V14',
                'no_seri_pabrik' => 'SN-12345',
                'tahun_perolehan' => 2026,
                'asal_perolehan' => 'bosp_reguler',
                'harga_satuan' => 7500000,
                'jumlah_baik' => 1,
                'jumlah_rusak_ringan' => 0,
                'jumlah_rusak_berat' => 0,
            ])
            ->assertStatus(201);

        $unit = SarprasBarang::findOrFail((int) $uRes->json('barang.id'));
        $this->assertSame(1, $unit->jumlah_total);
        $this->assertSame($unit->register_awal, $unit->register_akhir);

        // Cannot delete room containing active assets
        $this->actingAs($this->bendahara)
            ->deleteJson(route('sarpras.ruangan.destroy', $ruanganId))
            ->assertStatus(422);
    }

    public function test_dapodik_excel_import_is_idempotent(): void
    {
        $file = $this->buildSyntheticDapodikFile();

        $preview = $this->actingAs($this->bendahara)
            ->post(route('sarpras.import.dapodik.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.summary.ruangan_create', 2)
            ->assertJsonPath('data.summary.barang_create', 2)
            ->json('data');

        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.import.dapodik.commit'), [
                'ruangans' => $preview['ruangans'],
                'barangs' => $preview['barangs'],
            ])
            ->assertOk()
            ->assertJsonPath('stats.ruangan_created', 2)
            ->assertJsonPath('stats.barang_created', 2);

        $this->assertDatabaseCount('sarpras_ruangans', 2);
        $this->assertDatabaseCount('sarpras_barangs', 2);

        $laptop = SarprasBarang::where('nama_barang', 'Laptop')->firstOrFail();
        $this->assertSame(15, $laptop->jumlah_total);
        $this->assertSame(14, $laptop->jumlah_baik);
        $this->assertSame(1, $laptop->jumlah_rusak_berat);
        $this->assertSame('RUANG GURU', $laptop->ruangan?->nama_ruangan);

        // Re-import must UPDATE, not duplicate
        $preview2 = $this->actingAs($this->bendahara)
            ->post(route('sarpras.import.dapodik.preview'), ['file' => $this->buildSyntheticDapodikFile()])
            ->assertOk()
            ->assertJsonPath('data.summary.ruangan_create', 0)
            ->assertJsonPath('data.summary.ruangan_update', 2)
            ->assertJsonPath('data.summary.barang_create', 0)
            ->assertJsonPath('data.summary.barang_update', 2)
            ->json('data');

        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.import.dapodik.commit'), [
                'ruangans' => $preview2['ruangans'],
                'barangs' => $preview2['barangs'],
            ])
            ->assertOk()
            ->assertJsonPath('stats.ruangan_created', 0)
            ->assertJsonPath('stats.barang_created', 0);

        $this->assertDatabaseCount('sarpras_ruangans', 2);
        $this->assertDatabaseCount('sarpras_barangs', 2);
    }

    public function test_bku_cross_variant_import_split_unit_and_prevent_over_import(): void
    {
        $rekModal = RekeningBelanja::create([
            'kode_rekening' => '5.2.02.10.01.0002',
            'rincian_objek' => 'Belanja Modal Personal Computer',
            'kategori' => 'Belanja Modal',
            'tahun' => 2026,
        ]);
        $rekEkstra = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan Kegiatan',
            'kategori' => 'Belanja Operasi',
            'tahun' => 2026,
        ]);

        // Reguler: Belanja Modal (qty 3) + Ekstrakomptabel (qty 4)
        $pengReg = Penganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 100000000,
            'kepala_sekolah' => 'Kepsek Uji',
            'sk_kepala_sekolah' => 'SK-KP-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Uji',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite Uji',
        ]);
        $bkuReg = BukuKasUmum::create([
            'penganggaran_id' => $pengReg->id,
            'tanggal_transaksi' => '2026-05-10',
            'jenis_transaksi' => 'non-tunai',
            'rekening_belanja_id' => $rekModal->id,
            'uraian' => 'Belanja Laptop',
            'nomor_nota' => 'NOTA-001',
            'dibelanjakan' => 21000000,
        ]);
        $detModal = BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bkuReg->id,
            'rekening_belanja_id' => $rekModal->id,
            'uraian' => 'Laptop Guru 14 Inch',
            'volume' => 3,
            'satuan' => 'Unit',
            'harga_satuan' => 7000000,
            'jumlah' => 21000000,
        ]);
        $detEkstra = BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bkuReg->id,
            'rekening_belanja_id' => $rekEkstra->id,
            'uraian' => 'Jam Dinding Kelas',
            'volume' => 4,
            'satuan' => 'Buah',
            'harga_satuan' => 75000,
            'jumlah' => 300000,
        ]);

        // Kinerja: Belanja Modal (qty 1)
        $pengKin = KinerjaPenganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 30000000,
            'kepala_sekolah' => 'Kepsek Uji',
            'sk_kepala_sekolah' => 'SK-KP-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Uji',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite Uji',
        ]);
        $bkuKin = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $pengKin->id,
            'tanggal_transaksi' => '2026-06-12',
            'jenis_transaksi' => 'non-tunai',
            'rekening_belanja_id' => $rekModal->id,
            'uraian' => 'Belanja Printer',
            'nomor_nota' => 'NOTA-KIN-01',
            'dibelanjakan' => 3500000,
        ]);
        KinerjaBukuKasUmumUraianDetail::create([
            'kinerja_buku_kas_umum_id' => $bkuKin->id,
            'rekening_belanja_id' => $rekModal->id,
            'uraian' => 'Printer Inkjet Kinerja',
            'volume' => 1,
            'satuan' => 'Unit',
            'harga_satuan' => 3500000,
            'jumlah' => 3500000,
        ]);

        // Default list excludes 5.1.* ekstrakomptabel
        $defaultItems = $this->actingAs($this->bendahara)
            ->getJson(route('sarpras.import.bku.candidates', ['tahun' => 2026]))
            ->assertOk()
            ->json('items');
        $this->assertCount(2, $defaultItems);

        // Toggle includes 5.1.*
        $withEkstra = $this->actingAs($this->bendahara)
            ->getJson(route('sarpras.import.bku.candidates', ['tahun' => 2026, 'include_ekstrakomptabel' => 1]))
            ->assertOk()
            ->json('items');
        $this->assertCount(3, $withEkstra);

        // Split 2 of 3 laptops as individual units
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.import.bku.commit'), [
                'items' => [
                    [
                        'source_variant' => 'reguler',
                        'source_bku_detail_id' => $detModal->id,
                        'qty_impor' => 2,
                        'tracking_mode' => 'unit',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('stats.created_count', 2)
            ->assertJsonPath('stats.total_unit', 2);

        $laptops = SarprasBarang::where('source_bku_detail_id', $detModal->id)->orderBy('register_awal')->get();
        $this->assertCount(2, $laptops);
        $this->assertSame(1, $laptops[0]->register_awal);
        $this->assertSame(2, $laptops[1]->register_awal);
        $this->assertNotSame($laptops[0]->qr_token, $laptops[1]->qr_token);

        // Attempt to over-import remaining (only 1 left, trying 2) -> 422
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.import.bku.commit'), [
                'items' => [
                    [
                        'source_variant' => 'reguler',
                        'source_bku_detail_id' => $detModal->id,
                        'qty_impor' => 2,
                        'tracking_mode' => 'batch',
                    ],
                ],
            ])
            ->assertStatus(422);

        // Import 1 batch of ekstrakomptabel
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.import.bku.commit'), [
                'items' => [
                    [
                        'source_variant' => 'reguler',
                        'source_bku_detail_id' => $detEkstra->id,
                        'qty_impor' => 4,
                        'tracking_mode' => 'batch',
                        'kategori_kib' => 'ekstrakomptabel',
                    ],
                ],
            ])
            ->assertOk();
    }

    public function test_atomic_partial_mutasi_condition_repair_archive_and_restore(): void
    {
        $r1 = SarprasRuangan::create(['kode_ruangan' => 'KLS-1', 'nama_ruangan' => 'Kelas 1', 'jenis_ruangan' => 'kelas', 'kondisi_ruangan' => 'baik']);
        $r2 = SarprasRuangan::create(['kode_ruangan' => 'KLS-2', 'nama_ruangan' => 'Kelas 2', 'jenis_ruangan' => 'kelas', 'kondisi_ruangan' => 'baik']);

        $barang = SarprasBarang::create([
            'ruangan_id' => $r1->id,
            'kode_barang' => 'INV-B-001',
            'kategori_kib' => 'kib_b',
            'tracking_mode' => 'batch',
            'register_awal' => 1,
            'register_akhir' => 20,
            'nama_barang' => 'Meja Siswa',
            'tahun_perolehan' => 2026,
            'asal_perolehan' => 'bosp_reguler',
            'harga_satuan' => 500000,
            'jumlah_total' => 20,
            'jumlah_baik' => 20,
            'jumlah_rusak_ringan' => 0,
            'jumlah_rusak_berat' => 0,
            'status_aset' => 'aktif',
        ]);

        // Partial move 5 units from r1 to r2
        $mRes = $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.mutasi', $barang->id), [
                'jenis_mutasi' => 'pindah_ruangan',
                'ke_ruangan_id' => $r2->id,
                'jumlah_diproses' => 5,
                'move_baik' => 5,
                'move_rusak_ringan' => 0,
                'move_rusak_berat' => 0,
                'no_dokumen' => 'BA-MUT-01',
            ])
            ->assertStatus(201);

        $barang->refresh();
        $moved = SarprasBarang::findOrFail((int) $mRes->json('mutasi.barang_tujuan_id'));

        $this->assertSame(15, $barang->jumlah_total);
        $this->assertSame(15, $barang->register_akhir);
        $this->assertSame(5, $moved->jumlah_total);
        $this->assertSame(16, $moved->register_awal);
        $this->assertSame(20, $moved->register_akhir);
        $this->assertSame($r2->id, $moved->ruangan_id);

        // Update condition on moved batch
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.mutasi', $moved->id), [
                'jenis_mutasi' => 'ubah_kondisi',
                'jumlah_baik' => 2,
                'jumlah_rusak_ringan' => 2,
                'jumlah_rusak_berat' => 1,
            ])
            ->assertStatus(201);

        $moved->refresh();
        $this->assertSame(2, $moved->jumlah_baik);
        $this->assertSame(2, $moved->jumlah_rusak_ringan);
        $this->assertSame(1, $moved->jumlah_rusak_berat);

        // Repair 1 RR unit back to Baik
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.mutasi', $moved->id), [
                'jenis_mutasi' => 'perbaikan',
                'from_rusak_ringan' => 1,
                'from_rusak_berat' => 0,
                'biaya_perbaikan' => 150000,
            ])
            ->assertStatus(201);

        $moved->refresh();
        $this->assertSame(3, $moved->jumlah_baik);
        $this->assertSame(1, $moved->jumlah_rusak_ringan);

        // Archive / soft-delete and restore
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.mutasi', $moved->id), [
                'jenis_mutasi' => 'penghapusan',
                'status_aset' => 'dihapuskan',
                'no_dokumen' => 'BA-HPS-01',
            ])
            ->assertStatus(201);
        $this->assertSame('dihapuskan', $moved->fresh()->status_aset);

        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.barang.mutasi', $moved->id), [
                'jenis_mutasi' => 'pemulihan',
            ])
            ->assertStatus(201);
        $this->assertSame('aktif', $moved->fresh()->status_aset);

        $this->assertSame(5, SarprasMutasi::count());
    }

    public function test_kebutuhan_auto_suggestions_and_push_to_pbd_arkas(): void
    {
        $ruangRusak = SarprasRuangan::create([
            'kode_ruangan' => 'KLS-9',
            'nama_ruangan' => 'Kelas IX',
            'jenis_ruangan' => 'kelas',
            'kondisi_ruangan' => 'rusak_berat',
        ]);
        $barangRusak = SarprasBarang::create([
            'ruangan_id' => $ruangRusak->id,
            'kode_barang' => 'INV-B-010',
            'kategori_kib' => 'kib_b',
            'tracking_mode' => 'batch',
            'register_awal' => 1,
            'register_akhir' => 3,
            'nama_barang' => 'Proyektor Epson',
            'tahun_perolehan' => 2023,
            'asal_perolehan' => 'bosp_reguler',
            'harga_satuan' => 6000000,
            'jumlah_total' => 3,
            'jumlah_baik' => 1,
            'jumlah_rusak_ringan' => 0,
            'jumlah_rusak_berat' => 2,
            'status_aset' => 'aktif',
        ]);

        $suggestions = $this->actingAs($this->bendahara)
            ->getJson(route('sarpras.kebutuhan.suggestions', ['tahun_rencana' => 2027]))
            ->assertOk()
            ->json('items');
        $this->assertCount(2, $suggestions);

        $kRes = $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.kebutuhan.store'), [
                'tahun_rencana' => 2027,
                'ruangan_id' => $ruangRusak->id,
                'barang_referensi_id' => $barangRusak->id,
                'jenis_kebutuhan' => 'penggantian_rusak',
                'kategori_kib' => 'kib_b',
                'nama_kebutuhan' => 'Penggantian Proyektor Epson',
                'volume' => 2,
                'satuan' => 'unit',
                'estimasi_harga_satuan' => 6000000,
                'kode_rekening_ref' => '5.2.02.10.01.0002',
                'sumber_dana_rencana' => 'BOSP Reguler',
                'prioritas' => 'tinggi',
            ])
            ->assertStatus(201);

        $keb = SarprasKebutuhan::findOrFail((int) $kRes->json('kebutuhan.id'));
        $this->assertSame(12000000.0, $keb->estimasi_total);

        // Final PBD plan rejects push
        $finalPlan = PbdPlan::create([
            'tahun_rapor' => 2025,
            'tahun_perencanaan' => 2026,
            'status' => PbdPlan::STATUS_FINAL,
        ]);
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.kebutuhan.push-pbd', $keb->id), ['pbd_plan_id' => $finalPlan->id])
            ->assertStatus(422);

        // Draft PBD plan accepts push
        $draftPlan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'status' => PbdPlan::STATUS_DRAFT,
        ]);
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.kebutuhan.push-pbd', $keb->id), [
                'pbd_plan_id' => $draftPlan->id,
                'bulan_dianggarkan' => 'Mar',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $keb->refresh();
        $this->assertSame('masuk_pbd', $keb->status);
        $this->assertNotNull($keb->pbd_arkas_item_id);
        $this->assertDatabaseHas('pbd_arkas_items', [
            'id' => $keb->pbd_arkas_item_id,
            'pbd_plan_id' => $draftPlan->id,
            'uraian_kegiatan_arkas' => 'Penggantian Proyektor Epson',
            'total' => 12000000,
        ]);

        // Duplicate push rejected
        $this->actingAs($this->bendahara)
            ->postJson(route('sarpras.kebutuhan.push-pbd', $keb->id), ['pbd_plan_id' => $draftPlan->id])
            ->assertStatus(422);
    }

    public function test_exports_public_qr_label_and_rbac(): void
    {
        $ruang = SarprasRuangan::create([
            'kode_ruangan' => 'LAB-01',
            'nama_ruangan' => 'Laboratorium IPA',
            'jenis_ruangan' => 'lab',
            'kondisi_ruangan' => 'baik',
        ]);
        $barang = SarprasBarang::create([
            'ruangan_id' => $ruang->id,
            'kode_barang' => 'INV-B-005',
            'kategori_kib' => 'kib_b',
            'tracking_mode' => 'unit',
            'register_awal' => 1,
            'register_akhir' => 1,
            'nama_barang' => 'Mikroskop Digital',
            'tahun_perolehan' => 2026,
            'asal_perolehan' => 'bosp_reguler',
            'harga_satuan' => 4500000,
            'jumlah_total' => 1,
            'jumlah_baik' => 1,
            'jumlah_rusak_ringan' => 0,
            'jumlah_rusak_berat' => 0,
            'no_bukti_perolehan' => 'RAHASIA-NOTA-999',
            'status_aset' => 'aktif',
        ]);
        SarprasKebutuhan::create([
            'tahun_rencana' => 2027,
            'ruangan_id' => $ruang->id,
            'jenis_kebutuhan' => 'pengadaan_baru',
            'kategori_kib' => 'kib_b',
            'nama_kebutuhan' => 'Timbangan Analitik',
            'volume' => 2,
            'satuan' => 'unit',
            'estimasi_harga_satuan' => 1500000,
            'sumber_dana_rencana' => 'BOSP Reguler',
            'prioritas' => 'sedang',
            'status' => 'usulan',
        ]);

        // Public QR scan view does NOT leak price or receipt number
        Storage::fake('public');
        $fakePng = UploadedFile::fake()->image('mikroskop.png', 40, 40);
        $storedPath = $fakePng->store('sarpras/barang', 'public');
        $barang->update(['foto_path' => $storedPath]);
        $this->assertStringContainsString('/sarpras/label/'.$barang->qr_token.'/foto', (string) $barang->fresh()->foto_url);
        $this->get(route('sarpras.label.foto', $barang->qr_token))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $qrPage = $this->get(route('sarpras.label.show', $barang->qr_token))->assertOk();
        $qrPage->assertSee('Mikroskop Digital');
        $qrPage->assertDontSee('4500000');
        $qrPage->assertDontSee('RAHASIA-NOTA-999');

        // Read-only RBAC user can read index & exports, blocked from mutations
        Role::create([
            'name' => 'Pengawas Sarpras',
            'slug' => 'pengawas_sarpras',
            'description' => 'Read-only Sarpras reviewer',
            'is_system' => false,
            'permissions' => [
                'modules' => ['sarpras' => PermissionCatalog::LEVEL_READ],
                'abilities' => [],
            ],
        ]);
        $viewer = User::factory()->create(['username' => 'viewer_sarpras', 'role' => 'pengawas_sarpras']);

        // Bendahara can save Pengurus Barang sekolah; viewer gets 403
        $this->actingAs($this->bendahara)
            ->putJson(route('sarpras.pengurus-barang.update'), [
                'pengurus_barang_nama' => 'Budi Santoso, S.Pd',
                'pengurus_barang_nip' => '198501012010011005',
                'pengurus_barang_jenis_id' => 'NIP',
                'pengurus_barang_jabatan' => 'Wakasek Sarpras',
                'pengurus_barang_sk' => 'SK-SARPRAS-01/2026',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame('Budi Santoso, S.Pd', $this->sekolah->fresh()->pengurus_barang_nama);
        $this->assertSame('Wakasek Sarpras', $this->sekolah->fresh()->pengurus_barang_jabatan);

        $this->actingAs($viewer)
            ->putJson(route('sarpras.pengurus-barang.update'), ['pengurus_barang_nama' => 'Unauthorized'])
            ->assertStatus(403);

        $this->actingAs($viewer)->get(route('sarpras.index'))->assertOk();
        $kirPdf = $this->actingAs($viewer)->get(route('sarpras.export.kir', ['ruangan' => $ruang->id, 'format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $kirPdf->getContent());
        $this->actingAs($viewer)->get(route('sarpras.export.kir', ['ruangan' => $ruang->id, 'format' => 'xlsx']))->assertOk();

        $invPdf = $this->actingAs($viewer)->get(route('sarpras.export.inventaris', ['format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $invPdf->getContent());
        $this->actingAs($viewer)->get(route('sarpras.export.inventaris', ['format' => 'xlsx']))->assertOk();

        $kebPdf = $this->actingAs($viewer)->get(route('sarpras.export.kebutuhan', ['format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $kebPdf->getContent());
        $this->actingAs($viewer)->get(route('sarpras.export.kebutuhan', ['format' => 'xlsx']))->assertOk();

        $qrPdf = $this->actingAs($viewer)->get(route('sarpras.export.qr-labels', ['ids' => $barang->id]))->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $qrPdf->getContent());

        // Mutations forbidden for read-only role
        $this->actingAs($viewer)->postJson(route('sarpras.ruangan.store'), ['nama_ruangan' => 'X', 'jenis_ruangan' => 'kelas', 'kondisi_ruangan' => 'baik'])->assertStatus(403);
        $this->actingAs($viewer)->postJson(route('sarpras.barang.store'), ['nama_barang' => 'X'])->assertStatus(403);

        // Role with 'none' access gets 403
        Role::create([
            'name' => 'Tanpa Sarpras',
            'slug' => 'tanpa_sarpras',
            'description' => 'No access',
            'is_system' => false,
            'permissions' => ['modules' => ['sarpras' => PermissionCatalog::LEVEL_NONE], 'abilities' => []],
        ]);
        $blocked = User::factory()->create(['username' => 'blocked_sarpras', 'role' => 'tanpa_sarpras']);
        $this->actingAs($blocked)->get(route('sarpras.index'))->assertStatus(403);
    }

    private function buildSyntheticDapodikFile(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Profil Sekolah');
        $s1->fromArray(['1', 'Nama Sekolah', ':', 'SMP Negeri 1 Sarpras'], null, 'A4');
        $s1->fromArray(['2*', 'NPSN', ':', '60729999'], null, 'A5');

        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('PTK');
        $s2->setCellValue('A4', 'Tanggal Unduh: 2026-12-23 10:00:00');
        $s2->fromArray(['No', 'Nama'], null, 'A5');

        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('Prasarana');
        $s3->fromArray(['No', 'Nama Prasarana', 'Keterangan', 'Panjang', 'Lebar', 'Status'], null, 'A6');
        $s3->fromArray([1, 'RUANG GURU', 'Gedung A', 9, 7, 'Milik'], null, 'A8');
        $s3->fromArray([2, 'RUANG ADMIN', 'Gedung A', 6, 5, 'Milik'], null, 'A9');

        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('Sarana');
        $s4->fromArray(['No', 'Jenis Sarana', 'Letak', 'Kepemilikan', 'Spesifikasi', 'Jumlah', 'Laik', 'Tidak Laik'], null, 'A6');
        $s4->fromArray([1, 'Laptop', 'RUANG GURU', 'Milik', 'Core i5', 15, 14, 1], null, 'A7');
        $s4->fromArray([2, 'Printer', 'RUANG ADMIN', 'Milik', 'Canon', 2, 2, 0], null, 'A8');

        $tmpPath = tempnam(sys_get_temp_dir(), 'sarpras_dapo_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);

        return new UploadedFile($tmpPath, 'profil-dapodik.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
