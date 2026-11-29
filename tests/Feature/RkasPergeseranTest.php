<?php

namespace Tests\Feature;

use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkas;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPergeseran;
use App\Models\RkasPerubahan;
use App\Models\SekolahProfile;
use App\Models\SilpaPenganggaran;
use App\Models\SilpaRkas;
use App\Models\User;
use App\Services\SmartNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RkasPergeseranTest extends TestCase
{
    use RefreshDatabase;

    private function seedBaseData(): array
    {
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Pergeseran 1',
            'npsn' => '20209999',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Cibadak',
            'kabupaten_kota' => 'Kab. Sukabumi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-01',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Siti Aminah',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-02',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Budi Santoso',
            'status_persetujuan' => 'disetujui',
            'tanggal_persetujuan' => now(),
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Kurikulum',
            'uraian' => 'Penyusunan Kurikulum',
        ]);

        $rekOperasional = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasi',
        ]);

        $rekAlatMesin = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.2.02.10.01.0002',
            'rincian_objek' => 'Belanja Modal Personal Computer',
            'kategori' => 'Modal Peralatan dan Mesin',
        ]);

        $rekAset = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.2.05.01.01.0001',
            'rincian_objek' => 'Belanja Modal Buku Umum',
            'kategori' => 'Modal Aset Tetap Lainnya',
        ]);

        $rekJalan = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.2.04.01.01.0001',
            'rincian_objek' => 'Belanja Modal Jaringan Air',
            'kategori' => 'Modal Jalan, Jaringan, dan Irigasi',
        ]);

        return compact(
            'sekolah',
            'penganggaran',
            'kegiatan',
            'rekOperasional',
            'rekAlatMesin',
            'rekAset',
            'rekJalan',
        );
    }

    public function test_pergeseran_blocks_cross_category_shift_and_records_balanced_history_diff(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $seed = $this->seedBaseData();
        $penganggaran = $seed['penganggaran'];

        $itemOp = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'Kertas HVS A4',
            'harga_satuan' => 100000,
            'bulan' => 'Januari',
            'jumlah' => 10, // 1.000.000
            'satuan' => 'Rim',
        ]);

        $itemAlat = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAlatMesin']->id,
            'uraian' => 'Printer Sekolah',
            'harga_satuan' => 2000000,
            'bulan' => 'Februari',
            'jumlah' => 1, // 2.000.000
            'satuan' => 'Unit',
        ]);

        $itemAset = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAset']->id,
            'uraian' => 'Buku Perpustakaan',
            'harga_satuan' => 50000,
            'bulan' => 'Maret',
            'jumlah' => 20, // 1.000.000
            'satuan' => 'Eks',
        ]);

        $itemJalan = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekJalan']->id,
            'uraian' => 'Pipa Jaringan Air',
            'harga_satuan' => 500000,
            'bulan' => 'April',
            'jumlah' => 1, // 500.000
            'satuan' => 'Paket',
        ]);

        // 1. Mulai sesi pergeseran
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.urutan', 1)
            ->assertJsonPath('data.baseline_totals.operasional', 1000000)
            ->assertJsonPath('data.baseline_totals.alat_mesin', 2000000)
            ->assertJsonPath('data.baseline_totals.aset', 1000000)
            ->assertJsonPath('data.baseline_totals.jalan_jaringan', 500000);

        // 2. Coba geser lintas kategori: kurangi Operasional 200.000 lalu tambahkan ke Alat & Mesin 200.000
        $itemOp->update(['jumlah' => 8]); // 800.000 (-200.000)
        $itemAlat->update(['harga_satuan' => 2200000]); // 2.200.000 (+200.000)

        // Pengajuan WAJIB ditolak 422 karena Operasional & Alat Mesin tidak seimbang
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Coba geser lintas kategori',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pergeseran', 'categories']);

        // Pastikan sesi masih aktif
        $this->assertDatabaseHas('rkas_pergeserans', [
            'penganggaran_id' => $penganggaran->id,
            'status' => RkasPergeseran::STATUS_AKTIF,
        ]);

        // 3. Perbaiki agar sesuai kategori masing-masing:
        //    - Kembalikan Alat & Mesin ke 2.000.000
        //    - Tambahkan item Operasional baru senilai 200.000 (sehingga Operasional kembali 1.000.000)
        //    - Hapus item Aset lama 1.000.000 dan ganti item Aset baru 1.000.000
        $itemAlat->update(['harga_satuan' => 2000000]);
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'Spidol Boardmarker',
            'harga_satuan' => 20000,
            'bulan' => 'Mei',
            'jumlah' => 10, // 200.000
            'satuan' => 'Buah',
        ]);
        $itemAset->delete();
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAset']->id,
            'uraian' => 'Buku Referensi IPA',
            'harga_satuan' => 100000,
            'bulan' => 'Juni',
            'jumlah' => 10, // 1.000.000
            'satuan' => 'Eks',
        ]);

        // 4. Pengajuan sekarang SUKSES dan langsung disahkan otomatis (tidak ada akun Kepala Sekolah)
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Pergeseran ATK dan Buku sesuai kebutuhan semester 1',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_DISETUJUI)
            ->assertJsonPath('data.requires_approval', false)
            ->assertJsonPath('data.changes_summary.stats.added', 2)
            ->assertJsonPath('data.changes_summary.stats.updated', 1)
            ->assertJsonPath('data.changes_summary.stats.deleted', 1);

        // 5. Riwayat Pergeseran merekam sesi lengkap
        $this->actingAs($bendahara)
            ->getJson("/rkas/{$penganggaran->id}/pergeseran/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.urutan', 1)
            ->assertJsonPath('data.0.catatan', 'Pergeseran ATK dan Buku sesuai kebutuhan semester 1')
            ->assertJsonPath('data.0.final_totals.operasional', 1000000)
            ->assertJsonPath('data.0.final_totals.jalan_jaringan', 500000);

        // Pastikan itemJalan tidak tersentuh
        $this->assertDatabaseHas('rkas', ['id' => $itemJalan->id, 'uraian' => 'Pipa Jaringan Air']);
    }

    public function test_cancel_pergeseran_rolls_back_items_preserving_original_ids(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $seed = $this->seedBaseData();
        $penganggaran = $seed['penganggaran'];

        $item1 = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'Kertas Awal',
            'harga_satuan' => 100000,
            'bulan' => 'Januari',
            'jumlah' => 5,
            'satuan' => 'Rim',
        ]);

        $item2 = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAset']->id,
            'uraian' => 'Buku Awal',
            'harga_satuan' => 50000,
            'bulan' => 'Februari',
            'jumlah' => 10,
            'satuan' => 'Eks',
        ]);

        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertOk();

        // Ubah item1, hapus item2, dan tambah item baru
        $item1->update(['jumlah' => 2, 'uraian' => 'Kertas Diedit']);
        $item2->delete();
        $added = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAlatMesin']->id,
            'uraian' => 'Item Salah Masuk',
            'harga_satuan' => 300000,
            'bulan' => 'Maret',
            'jumlah' => 1,
            'satuan' => 'Unit',
        ]);

        // Batalkan pergeseran -> rollback penuh
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/cancel")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('rkas', [
            'id' => $item1->id,
            'uraian' => 'Kertas Awal',
            'jumlah' => 5,
        ]);
        $this->assertDatabaseHas('rkas', [
            'id' => $item2->id,
            'uraian' => 'Buku Awal',
            'jumlah' => 10,
        ]);
        $this->assertDatabaseMissing('rkas', ['id' => $added->id]);

        // Riwayat tidak memuat sesi yang dibatalkan
        $this->actingAs($bendahara)
            ->getJson("/rkas/{$penganggaran->id}/pergeseran/history")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pergeseran_works_on_rkas_perubahan_blocks_locked_rkas_awal_and_enforces_rbac(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah']);
        $seed = $this->seedBaseData();
        $penganggaran = $seed['penganggaran'];

        // Buat item di RKAS Perubahan (otomatis mengunci RKAS Awal)
        $perubahanItem = RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'ATK Perubahan',
            'harga_satuan' => 100000,
            'bulan' => 'Juli',
            'jumlah' => 5,
            'satuan' => 'Rim',
        ]);

        // Mulai pergeseran di RKAS Awal harus ditolak 422 karena RKAS Perubahan sudah ada
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertUnprocessable();

        // Kepala Sekolah boleh melihat riwayat (200), tapi ditolak 403 pada seluruh mutasi (start/submit/cancel)
        $this->actingAs($kepsek)
            ->getJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/history")
            ->assertOk();
        $this->actingAs($kepsek)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/start")
            ->assertForbidden();
        $this->actingAs($kepsek)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/submit")
            ->assertForbidden();
        $this->actingAs($kepsek)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/cancel")
            ->assertForbidden();

        // Bendahara memulai, menggeser bulan di kategori sama, dan mengajukan di RKAS Perubahan
        $this->actingAs($bendahara)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/start")
            ->assertOk()
            ->assertJsonPath('data.baseline_totals.operasional', 500000);

        $perubahanItem->update(['bulan' => 'Agustus']);

        $this->actingAs($bendahara)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Geser jadwal belanja ke Agustus',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN)
            ->assertJsonPath('data.requires_approval', true)
            ->assertJsonPath('data.changes_summary.stats.updated', 1);

        // Kepala Sekolah dapat mengesahkan pengajuan pergeseran RKAS Perubahan
        $this->actingAs($kepsek)
            ->postJson("/rkas-perubahan/{$penganggaran->id}/pergeseran/approve", [
                'catatan' => 'Disetujui Kepsek untuk RKAS Perubahan',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_DISETUJUI)
            ->assertJsonPath('data.approved_by_name', $kepsek->name);

        // Uji juga lintas varian: Kinerja & SiLPA
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $seed['sekolah']->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-01',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Siti Aminah',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-02',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Budi Santoso',
        ]);
        KinerjaRkas::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'Pelatihan Guru',
            'harga_satuan' => 500000,
            'bulan' => 'Maret',
            'jumlah' => 2,
            'satuan' => 'OK',
        ]);

        $this->actingAs($bendahara)
            ->postJson("/kinerja/rkas/{$kinerjaPenganggaran->id}/pergeseran/start")
            ->assertOk()
            ->assertJsonPath('data.baseline_totals.operasional', 1000000);

        $silpaPenganggaran = SilpaPenganggaran::create([
            'sekolah_id' => $seed['sekolah']->id,
            'pagu_anggaran' => 5000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-01',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Siti Aminah',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-02',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Budi Santoso',
        ]);
        SilpaRkas::create([
            'silpa_penganggaran_id' => $silpaPenganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekAset']->id,
            'uraian' => 'Buku SiLPA',
            'harga_satuan' => 100000,
            'bulan' => 'Februari',
            'jumlah' => 3,
            'satuan' => 'Eks',
        ]);

        $this->actingAs($bendahara)
            ->postJson("/silpa/rkas/{$silpaPenganggaran->id}/pergeseran/start")
            ->assertOk()
            ->assertJsonPath('data.baseline_totals.aset', 300000);
    }

    public function test_pergeseran_requires_kepala_sekolah_approval_when_account_exists_with_revise_withdraw_and_notifications(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara', 'name' => 'Bendahara BOS']);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah', 'name' => 'Kepala Sekolah SDN 1']);
        $seed = $this->seedBaseData();
        $penganggaran = $seed['penganggaran'];

        $itemOp = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekOperasional']->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 100000,
            'bulan' => 'Januari',
            'jumlah' => 10,
            'satuan' => 'Rim',
        ]);

        // 1. Bendahara mulai & geser di dalam kategori sama, lalu ajukan
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertOk();

        $itemOp->update(['bulan' => 'Februari']);

        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Geser jadwal ATK ke Februari',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN)
            ->assertJsonPath('data.requires_approval', true);

        // 2. Selama menunggu pengesahan: tidak bisa start sesi baru, mutasi RKAS diblokir (422), dan Bendahara ditolak 403 pada approve/revise
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertUnprocessable();
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}", [
                'kegiatan_id' => $seed['kegiatan']->id,
                'rekening_id' => $seed['rekOperasional']->id,
                'uraian' => 'Coba tambah saat pending',
                'harga_satuan' => 50000,
                'alokasi' => [['month' => 'Januari', 'quantity' => 1, 'unit' => 'Rim']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pergeseran']);
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/approve")
            ->assertForbidden();
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/revise", ['catatan' => 'Coba revisi sendiri'])
            ->assertForbidden();

        // 3. Notifikasi lonceng Kepala Sekolah memuat antrean live + notifikasi DB
        $notifService = app(SmartNotificationService::class);
        $kepsekFeed = $notifService->getUnifiedFeed($kepsek);
        $kepsekTypes = array_column($kepsekFeed['items'], 'type');
        $this->assertContains('live_pergeseran_pending_approval', $kepsekTypes);
        $this->assertContains('pergeseran_submitted', $kepsekTypes);

        // 4. Bendahara menarik pengajuan -> kembali aktif, antrean live Kepsek hilang, lalu ajukan ulang
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/withdraw")
            ->assertOk()
            ->assertJsonPath('data.urutan', 1);

        $this->assertDatabaseHas('rkas_pergeserans', [
            'penganggaran_id' => $penganggaran->id,
            'status' => RkasPergeseran::STATUS_AKTIF,
        ]);
        $kepsekFeedAfterWithdraw = $notifService->getUnifiedFeed($kepsek);
        $this->assertNotContains(
            'live_pergeseran_pending_approval',
            array_column($kepsekFeedAfterWithdraw['items'], 'type'),
        );

        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Pengajuan ulang setelah cek ulang',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN);

        // 5. Kepala Sekolah meminta revisi (tanpa catatan ditolak 422, dengan catatan berhasil)
        $this->actingAs($kepsek)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/revise", ['catatan' => ''])
            ->assertUnprocessable();

        $this->actingAs($kepsek)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/revise", [
                'catatan' => 'Mohon ubah ke bulan Maret saja',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_AKTIF)
            ->assertJsonPath('data.approval_note', 'Mohon ubah ke bulan Maret saja')
            ->assertJsonPath('data.revision_count', 1);

        // Perubahan Bendahara tetap utuh & Bendahara menerima notif revisi
        $this->assertDatabaseHas('rkas', ['id' => $itemOp->id, 'bulan' => 'Februari']);
        $bendaharaFeedRevise = $notifService->getUnifiedFeed($bendahara);
        $this->assertContains(
            'pergeseran_revision_requested',
            array_column($bendaharaFeedRevise['items'], 'type'),
        );

        // 6. Bendahara memperbaiki sesuai catatan Kepsek dan mengajukan lagi, lalu Kepsek mengesahkan
        $itemOp->update(['bulan' => 'Maret']);
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/submit", [
                'catatan' => 'Sudah disesuaikan ke bulan Maret',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN);

        // Notifikasi revisi lama pada Bendahara otomatis dibersihkan saat diajukan ulang
        $bendaharaFeedAfterResubmit = $notifService->getUnifiedFeed($bendahara);
        $this->assertNotContains(
            'pergeseran_revision_requested',
            array_column($bendaharaFeedAfterResubmit['items'], 'type'),
        );

        $this->actingAs($kepsek)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/approve", [
                'catatan' => 'Disetujui sesuai kebutuhan sekolah',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', RkasPergeseran::STATUS_DISETUJUI)
            ->assertJsonPath('data.approved_by_name', 'Kepala Sekolah SDN 1')
            ->assertJsonPath('data.approval_note', 'Disetujui sesuai kebutuhan sekolah');

        // Antrean live Kepsek hilang & Bendahara menerima notifikasi pengesahan
        $kepsekFeedFinal = $notifService->getUnifiedFeed($kepsek);
        $this->assertNotContains(
            'live_pergeseran_pending_approval',
            array_column($kepsekFeedFinal['items'], 'type'),
        );
        $bendaharaFeedApproved = $notifService->getUnifiedFeed($bendahara);
        $this->assertContains(
            'pergeseran_approved',
            array_column($bendaharaFeedApproved['items'], 'type'),
        );

        // Riwayat mencatat detail pengesahan lengkap
        $this->actingAs($bendahara)
            ->getJson("/rkas/{$penganggaran->id}/pergeseran/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', RkasPergeseran::STATUS_DISETUJUI)
            ->assertJsonPath('data.0.requires_approval', true)
            ->assertJsonPath('data.0.approved_by_name', 'Kepala Sekolah SDN 1')
            ->assertJsonPath('data.0.approval_note', 'Disetujui sesuai kebutuhan sekolah');
    }
}
