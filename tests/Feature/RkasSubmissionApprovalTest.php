<?php

namespace Tests\Feature;

use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkas;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\PenganggaranApprovalService;
use App\Services\SmartNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RkasSubmissionApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Pengajuan 1',
            'npsn' => '20208888',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Cibadak',
            'kabupaten_kota' => 'Kab. Sukabumi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Pendidikan No. 8',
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
            'status_persetujuan' => 'draft',
            'status_persetujuan_perubahan' => 'draft',
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Kurikulum',
            'uraian' => 'Penyusunan Kurikulum',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasi',
        ]);

        return compact('sekolah', 'penganggaran', 'kegiatan', 'rekening');
    }

    public function test_submit_rkas_awal_and_perubahan_auto_approve_when_no_kepala_sekolah_exists(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara', 'name' => 'Bendahara 1']);
        $seed = $this->seedBase();
        $penganggaran = $seed['penganggaran'];

        // Kosong -> ditolak 422
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pengajuan']);

        // Tambah 1 item RKAS Awal lalu ajukan -> langsung disahkan otomatis karena tidak ada akun Kepsek
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'Kertas HVS',
            'harga_satuan' => 100000,
            'bulan' => 'Januari',
            'jumlah' => 5,
            'satuan' => 'Rim',
        ]);

        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", [
                'scope' => 'rkas',
                'catatan' => 'Pengajuan RKAS Awal TA 2026',
            ])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_DISETUJUI)
            ->assertJsonPath('auto_approved', true);

        $penganggaran->refresh();
        $this->assertSame('disetujui', $penganggaran->status_persetujuan);
        $this->assertTrue((bool) $penganggaran->disahkan_otomatis);
        $this->assertSame('draft', $penganggaran->status_persetujuan_perubahan);

        // Bendahara bisa buka kembali draft bila disahkan otomatis
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/reopen", ['scope' => 'rkas'])
            ->assertOk();
        $this->assertSame('draft', $penganggaran->fresh()->status_persetujuan);

        // Ajukan ulang RKAS Awal
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertOk();

        // Buat item RKAS Perubahan -> status Perubahan independen (masih draft) dan bisa diajukan auto-approve
        RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'Kertas HVS Perubahan',
            'harga_satuan' => 120000,
            'bulan' => 'Juli',
            'jumlah' => 5,
            'satuan' => 'Rim',
        ]);

        // RKAS Awal sekarang terkunci oleh RKAS Perubahan -> reopen RKAS Awal ditolak 422
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/reopen", ['scope' => 'rkas'])
            ->assertUnprocessable();

        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", [
                'scope' => 'rkas_perubahan',
                'catatan' => 'Pengajuan RKAS Perubahan TA 2026',
            ])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_DISETUJUI)
            ->assertJsonPath('auto_approved', true);

        $penganggaran->refresh();
        $this->assertSame('disetujui', $penganggaran->status_persetujuan_perubahan);
        $this->assertTrue((bool) $penganggaran->disahkan_otomatis_perubahan);
    }

    public function test_submit_rkas_awal_and_perubahan_route_to_kepala_sekolah_with_locks_withdraw_revise_and_approve(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara', 'name' => 'Bendahara Utama']);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah', 'name' => 'Drs. Kepala Sekolah']);
        $seed = $this->seedBase();
        $penganggaran = $seed['penganggaran'];

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'ATK Semester 1',
            'harga_satuan' => 50000,
            'bulan' => 'Februari',
            'jumlah' => 10,
            'satuan' => 'Paket',
        ]);

        // 1. Bendahara mengajukan RKAS Awal -> menunggu_pengesahan (karena ada role kepala_sekolah)
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", [
                'scope' => 'rkas',
                'catatan' => 'Mohon disahkan Pak Kepsek',
            ])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_MENUNGGU_PENGESAHAN)
            ->assertJsonPath('auto_approved', false);

        // 2. Selama menunggu_pengesahan: mutasi RKAS & start pergeseran dikunci 422; Bendahara ditolak 403 pada approve/revise
        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}", [
                'kegiatan_id' => $seed['kegiatan']->id,
                'rekening_id' => $seed['rekening']->id,
                'uraian' => 'Coba tambah saat pending',
                'harga_satuan' => 50000,
                'alokasi' => [['month' => 'Maret', 'quantity' => 1, 'unit' => 'Paket']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pengajuan']);

        $this->actingAs($bendahara)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pengajuan']);

        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/approve", ['scope' => 'rkas'])
            ->assertForbidden();
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/revise", ['scope' => 'rkas', 'catatan' => 'x'])
            ->assertForbidden();

        // 3. Tampil pada notifikasi lonceng Kepala Sekolah (live + DB)
        $notifService = app(SmartNotificationService::class);
        $kepsekTypes = array_column($notifService->getUnifiedFeed($kepsek)['items'], 'type');
        $this->assertContains('rkas_submitted', $kepsekTypes);
        $this->assertContains('live_rkas_pending_approval', $kepsekTypes);

        // 4. Bendahara tarik pengajuan -> kembali draft & notif live hilang, lalu ajukan ulang
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/withdraw", ['scope' => 'rkas'])
            ->assertOk();
        $this->assertSame('draft', $penganggaran->fresh()->status_persetujuan);
        $this->assertNotContains(
            'live_rkas_pending_approval',
            array_column($notifService->getUnifiedFeed($kepsek)['items'], 'type'),
        );

        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertOk();

        // 5. Kepala Sekolah minta revisi (catatan wajib -> kosong ditolak 422)
        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/revise", ['scope' => 'rkas', 'catatan' => ''])
            ->assertUnprocessable();

        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/revise", [
                'scope' => 'rkas',
                'catatan' => 'Tambahkan alokasi buku perpustakaan',
            ])
            ->assertOk();

        $penganggaran->refresh();
        $this->assertSame('draft', $penganggaran->status_persetujuan);
        $this->assertSame('Tambahkan alokasi buku perpustakaan', $penganggaran->catatan_persetujuan);
        $this->assertContains(
            'rkas_submission_revision_requested',
            array_column($notifService->getUnifiedFeed($bendahara)['items'], 'type'),
        );

        // 6. Bendahara ajukan ulang lalu Kepala Sekolah sahkan RKAS Awal
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertOk();

        $this->assertNotContains(
            'rkas_submission_revision_requested',
            array_column($notifService->getUnifiedFeed($bendahara)['items'], 'type'),
        );

        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/approve", [
                'scope' => 'rkas',
                'catatan_persetujuan' => 'RKAS Awal disetujui',
            ])
            ->assertOk();

        $penganggaran->refresh();
        $this->assertSame('disetujui', $penganggaran->status_persetujuan);
        $this->assertSame($kepsek->id, $penganggaran->persetujuan_oleh);
        $this->assertFalse((bool) $penganggaran->disahkan_otomatis);

        // 7. Buat RKAS Perubahan -> status Perubahan masih draft (mandiri dari RKAS Awal)
        $this->assertSame('draft', $penganggaran->status_persetujuan_perubahan);
        RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'ATK Perubahan',
            'harga_satuan' => 60000,
            'bulan' => 'Agustus',
            'jumlah' => 10,
            'satuan' => 'Paket',
        ]);

        // Bendahara ajukan RKAS Perubahan -> tampil di live feed Kepsek sebagai live_rkas_perubahan_pending_approval
        $this->actingAs($bendahara)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", [
                'scope' => 'rkas_perubahan',
                'catatan' => 'Pengajuan RKAS Perubahan semester 2',
            ])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_MENUNGGU_PENGESAHAN);

        $kepsekTypesPerubahan = array_column($notifService->getUnifiedFeed($kepsek)['items'], 'type');
        $this->assertContains('live_rkas_perubahan_pending_approval', $kepsekTypesPerubahan);

        // Kepala Sekolah mengesahkan RKAS Perubahan
        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/approve", [
                'scope' => 'rkas_perubahan',
                'catatan_persetujuan' => 'RKAS Perubahan sah',
            ])
            ->assertOk();

        $penganggaran->refresh();
        $this->assertSame('disetujui', $penganggaran->status_persetujuan_perubahan);
        $this->assertSame($kepsek->id, $penganggaran->persetujuan_perubahan_oleh);
        $this->assertNotContains(
            'live_rkas_perubahan_pending_approval',
            array_column($notifService->getUnifiedFeed($kepsek)['items'], 'type'),
        );

        // 8. Uji lintas varian: Kinerja auto-pending ketika ada Kepsek
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $seed['sekolah']->id,
            'pagu_anggaran' => 20000000,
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
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'Pelatihan Guru',
            'harga_satuan' => 500000,
            'bulan' => 'April',
            'jumlah' => 2,
            'satuan' => 'OK',
        ]);

        $this->actingAs($bendahara)
            ->postJson("/kinerja/penganggaran/{$kinerjaPenganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_MENUNGGU_PENGESAHAN);
    }

    public function test_edge_cases_anti_self_approval_unapprove_guard_and_locks(): void
    {
        $seed = $this->seedBase();
        $penganggaran = $seed['penganggaran'];

        $dualUser = User::factory()->create([
            'role' => 'bendahara',
            'name' => 'Admin Dual Permission',
            'custom_permissions' => [
                'modules' => ['penganggaran' => 'write'],
                'abilities' => ['rkas_approve' => true],
            ],
        ]);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah', 'name' => 'Kepsek Lain']);

        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'ATK Uji Edge Case',
            'harga_satuan' => 100000,
            'bulan' => 'Januari',
            'jumlah' => 5,
            'satuan' => 'Rim',
        ]);

        // 1. Submit ditolak saat sesi Pergeseran sedang aktif
        $this->actingAs($dualUser)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/start")
            ->assertOk();
        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pengajuan']);
        $this->actingAs($dualUser)
            ->postJson("/rkas/{$penganggaran->id}/pergeseran/cancel")
            ->assertOk();

        // 2. Dual-permission user mengajukan -> tidak boleh self-approve / self-revise (403) & tidak muncul di live feed sendiri
        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertOk()
            ->assertJsonPath('status', PenganggaranApprovalService::STATUS_MENUNGGU_PENGESAHAN);

        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/approve", ['scope' => 'rkas'])
            ->assertForbidden();
        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/revise", ['scope' => 'rkas', 'catatan' => 'Self revise'])
            ->assertForbidden();

        $notifService = app(SmartNotificationService::class);
        $this->assertNotContains(
            'live_rkas_pending_approval',
            array_column($notifService->getUnifiedFeed($dualUser)['items'], 'type'),
        );

        // 3. unapprove ditolak 422 saat masih menunggu_pengesahan (bukan disetujui)
        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/unapprove", ['scope' => 'rkas'])
            ->assertUnprocessable();

        // 4. Kepsek mengesahkan lalu membatalkan pengesahan -> kembali draft
        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/approve", ['scope' => 'rkas'])
            ->assertOk();
        $this->actingAs($kepsek)
            ->postJson("/penganggaran/{$penganggaran->id}/unapprove", ['scope' => 'rkas'])
            ->assertOk();
        $this->assertSame('draft', $penganggaran->fresh()->status_persetujuan);

        // 5. RKAS Perubahan pending mengunci mutasi RKAS Perubahan & mencegah submit RKAS Awal
        RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $seed['kegiatan']->id,
            'kode_rekening_id' => $seed['rekening']->id,
            'uraian' => 'ATK Perubahan Edge',
            'harga_satuan' => 100000,
            'bulan' => 'Juli',
            'jumlah' => 2,
            'satuan' => 'Rim',
        ]);
        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas'])
            ->assertUnprocessable();
        $this->actingAs($dualUser)
            ->postJson("/penganggaran/{$penganggaran->id}/submit", ['scope' => 'rkas_perubahan'])
            ->assertOk();

        $this->actingAs($dualUser)
            ->postJson('/rkas-perubahan', [
                'tahun_anggaran' => 2026,
                'kode_id' => $seed['kegiatan']->id,
                'kode_rekening_id' => $seed['rekening']->id,
                'uraian' => 'Coba tambah saat perubahan pending',
                'harga_satuan' => 50000,
                'bulan' => ['Agustus'],
                'jumlah' => [1],
                'satuan' => ['Rim'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pengajuan']);
    }
}
