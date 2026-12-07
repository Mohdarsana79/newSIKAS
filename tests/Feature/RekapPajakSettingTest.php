<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\BukuKasService;
use App\Services\RekapPajakSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RekapPajakSettingTest extends TestCase
{
    use RefreshDatabase;

    private function seedScenario(): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Setting Pajak',
            'npsn' => '70009721',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 100000000,
            'tahun_anggaran' => 2025,
            'kepala_sekolah' => 'Kepala Sekolah',
            'nip_kepala_sekolah' => '196909172007012017',
            'sk_kepala_sekolah' => 'SK-KS-2025',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BEND-2025',
            'tanggal_sk_bendahara' => '2025-01-02',
            'komite' => 'Komite Sekolah',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-20',
            'jumlah_dana' => 50000000,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2025-07-05',
            'jumlah_penarikan' => 5000000,
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2025,
            'sumber_dana' => 'reguler',
            'kode' => '05.05.01',
            'program' => 'Pengembangan',
            'sub_program' => 'Kegiatan',
            'uraian' => 'Kegiatan Test',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Honor & ATK',
            'kategori' => 'Operasi',
        ]);

        // Belanja Tunai 18 Juli 2025, PPh 21 Rp 15.000, dilapor 15 Agustus 2025
        $tunaiTx = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'id_transaksi' => 'BPU-001',
            'tanggal_transaksi' => '2025-07-18',
            'jenis_transaksi' => 'tunai',
            'uraian' => 'Honor Narasumber',
            'anggaran' => 1000000,
            'dibelanjakan' => 600000,
            'total_transaksi_kotor' => 600000,
            'pajak' => 'PPh 21',
            'persen_pajak' => 5,
            'total_pajak' => 15000,
            'ntpn' => '000000025045XR91',
            'tanggal_lapor' => '2025-08-15',
            'is_bunga_record' => false,
        ]);

        // Belanja Non-Tunai 20 Juli 2025, PPN Rp 100.000, dilapor 10 Agustus 2025
        $nonTunaiTx = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'id_transaksi' => 'BNU-001',
            'tanggal_transaksi' => '2025-07-20',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Belanja ATK Non Tunai',
            'anggaran' => 2000000,
            'dibelanjakan' => 1100000,
            'total_transaksi_kotor' => 1100000,
            'pajak' => 'PPN',
            'persen_pajak' => 11,
            'total_pajak' => 100000,
            'ntpn' => '111111125045XR91',
            'tanggal_lapor' => '2025-08-10',
            'is_bunga_record' => false,
        ]);

        // Bunga Bank Juli 2025 (harus tetap tampil di BKP Bank walau pajak belanja dinonaktifkan)
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_transaksi' => '2025-07-31',
            'tanggal_tutup' => '2025-07-31',
            'jenis_transaksi' => 'non-tunai',
            'is_bunga_record' => true,
            'bunga_bank' => 5000,
            'pajak_bunga_bank' => 1000,
            'total_transaksi_kotor' => 0,
            'dibelanjakan' => 0,
            'total_pajak' => 0,
        ]);

        return [$bendahara, $penganggaran, $tunaiTx, $nonTunaiTx];
    }

    public function test_pajak_settings_can_be_saved_and_control_bkp_tunai_bank_and_setor_date(): void
    {
        [$bendahara, $penganggaran, $tunaiTx] = $this->seedScenario();

        // 1. Default: semua false -> BKP Tunai Juli menampilkan Terima Pajak 15.000, BKP Bank Juli menampilkan Terima Pajak 100.000
        $this->actingAs($bendahara)
            ->getJson('/api/rekapitulasi/pajak-settings')
            ->assertOk()
            ->assertJsonPath('data.nonaktifkan_pajak_bkp_tunai', false)
            ->assertJsonPath('data.nonaktifkan_pajak_bkp_bank', false)
            ->assertJsonPath('data.sesuaikan_setor_pajak_tanggal_belanja', false);

        $defaultTunai = $this->actingAs($bendahara)
            ->getJson('/api/bkp-pembantu/data?tahun=2025&bulan=juli')
            ->assertOk();
        $this->assertTrue(
            collect($defaultTunai->json('items'))->contains(fn ($it) => str_contains((string) ($it['uraian'] ?? ''), 'Terima Pajak'))
        );

        $defaultBank = $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=juli')
            ->assertOk()
            ->assertJsonPath('data.total_pajak_diterima', 100000);
        $this->assertTrue(
            collect($defaultBank->json('items'))->contains(fn ($it) => ($it['type'] ?? '') === 'terima_pajak')
        );

        // 2. Aktifkan Opsi 1 (hide BKP Tunai) & Opsi 2 (hide BKP Bank)
        $this->actingAs($bendahara)
            ->postJson('/api/rekapitulasi/pajak-settings', [
                'nonaktifkan_pajak_bkp_tunai' => true,
                'nonaktifkan_pajak_bkp_bank' => true,
                'sesuaikan_setor_pajak_tanggal_belanja' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.nonaktifkan_pajak_bkp_tunai', true)
            ->assertJsonPath('data.nonaktifkan_pajak_bkp_bank', true);

        $hiddenTunai = $this->actingAs($bendahara)
            ->getJson('/api/bkp-pembantu/data?tahun=2025&bulan=juli')
            ->assertOk();
        $this->assertFalse(
            collect($hiddenTunai->json('items'))->contains(fn ($it) => str_contains((string) ($it['uraian'] ?? ''), 'Pajak'))
        );
        // Saldo akhir BKP Tunai = 5.000.000 - 600.000 = 4.400.000 (tanpa +15.000 pajak)
        $this->assertEquals(4400000.0, (float) app(BukuKasService::class)->getSaldoKasFromPembantu($penganggaran->id, 2025, 'Juli', 7));

        $hiddenBank = $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=juli')
            ->assertOk()
            ->assertJsonPath('data.total_pajak_diterima', 0)
            ->assertJsonPath('data.total_pajak_disetor', 0);
        $bankItems = collect($hiddenBank->json('items'));
        $this->assertFalse($bankItems->contains(fn ($it) => in_array($it['type'] ?? '', ['terima_pajak', 'setor_pajak'], true)));
        // Bunga Bank & Pajak Bunga Bank tetap tampil
        $this->assertTrue($bankItems->contains(fn ($it) => ($it['type'] ?? '') === 'bunga'));
        $this->assertTrue($bankItems->contains(fn ($it) => ($it['type'] ?? '') === 'pajak_bunga'));

        // 3. Aktifkan Opsi 3 saja (sesuaikan setor pajak dengan tanggal transaksi belanja seperti di ARKAS)
        $this->actingAs($bendahara)
            ->postJson('/api/rekapitulasi/pajak-settings', [
                'nonaktifkan_pajak_bkp_tunai' => false,
                'nonaktifkan_pajak_bkp_bank' => false,
                'sesuaikan_setor_pajak_tanggal_belanja' => true,
            ])
            ->assertOk();

        app(RekapPajakSettingService::class)->clearCache();

        // Di BKP Tunai Juli, Setor Pajak PPh 21 (aslinya 15 Ags) sekarang muncul pada 18 Juli 2025
        $syncedTunaiJuli = $this->actingAs($bendahara)
            ->getJson('/api/bkp-pembantu/data?tahun=2025&bulan=juli')
            ->assertOk();
        $setorTunaiItem = collect($syncedTunaiJuli->json('items'))
            ->first(fn ($it) => str_contains((string) ($it['uraian'] ?? ''), 'Setor Pajak'));
        $this->assertNotNull($setorTunaiItem);
        $this->assertSame('2025-07-18', substr((string) $setorTunaiItem['tanggal'], 0, 10));

        // Di BKP Bank Juli, Setor Pajak PPN (aslinya 10 Ags) sekarang muncul pada 20 Juli 2025
        $syncedBankJuli = $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=juli')
            ->assertOk()
            ->assertJsonPath('data.total_pajak_disetor', 100000);
        $setorBankItem = collect($syncedBankJuli->json('items'))
            ->first(fn ($it) => ($it['type'] ?? '') === 'setor_pajak');
        $this->assertNotNull($setorBankItem);
        $this->assertSame('2025-07-20', substr((string) $setorBankItem['tanggal'], 0, 10));

        // Di BKP Pajak Juli, Setor Pajak juga jatuh pada tanggal transaksi (tidak ada sisa pajak ke Agustus)
        $this->assertEquals(0.0, (float) app(BukuKasService::class)->hitungSaldoPajakSebelumBulan($penganggaran->id, 8, 2025));

        // Pastikan tanggal_lapor asli di database TIDAK pernah diubah
        $tunaiTx->refresh();
        $this->assertSame('2025-08-15', substr((string) $tunaiTx->tanggal_lapor, 0, 10));
    }
}
