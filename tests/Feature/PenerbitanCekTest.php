<?php

namespace Tests\Feature;

use App\Models\BosdaPenganggaran;
use App\Models\KinerjaPenganggaran;
use App\Models\PenarikanTunai;
use App\Models\PenerbitanCek;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PenerbitanCekTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Penerbitan Cek',
            'npsn' => '40209922',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 10',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_cek',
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

    public function test_can_save_and_load_multiple_penerbitan_cek_cards(): void
    {
        $response = $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-01-15',
                        'keterangan' => 'Penerbitan Cek Tahap 1',
                        'mutasi_debit' => 5000000,
                        'mutasi_kredit' => 5000000,
                    ],
                    [
                        'tanggal' => '2024-02-10',
                        'keterangan' => 'Biaya Administrasi Cek',
                        'mutasi_debit' => 0,
                        'mutasi_kredit' => 50000,
                    ],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_penerbitan_cek', true)
            ->assertJsonPath('data.count', 2);

        $this->penganggaran->refresh();
        $this->assertTrue($this->penganggaran->is_penerbitan_cek);
        $this->assertDatabaseCount('penerbitan_ceks', 2);

        $getResponse = $this->actingAs($this->bendahara)
            ->getJson(route('api.rekapitulasi.penerbitan-cek.get', ['tahun' => 2024]))
            ->assertOk()
            ->assertJsonPath('data.is_penerbitan_cek', true)
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.items.0.keterangan', 'Penerbitan Cek Tahap 1')
            ->assertJsonPath('data.items.1.keterangan', 'Biaya Administrasi Cek');

        $this->assertEquals(5000000, $getResponse->json('data.items.0.mutasi_debit'));
        $this->assertEquals(5000000, $getResponse->json('data.items.0.mutasi_kredit'));

        // Inertia prop summary on Rekapitulasi page
        $this->actingAs($this->bendahara)
            ->get(route('penatausahaan.rekapitulasi', ['tahun' => 2024, 'bulan' => 'januari']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Rekapitulasi')
                ->where('penerbitanCekSummary.is_enabled', true)
                ->where('penerbitanCekSummary.count', 2)
            );
    }

    public function test_penerbitan_cek_records_single_row_per_card_on_bkp_bank_and_bkp_umum_with_carryover(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2024-01-05',
            'jumlah_dana' => 2000000,
            'is_dana_lainnya' => false,
        ]);

        // Card 1 (Januari): seimbang debet = kredit (5.000.000 / 5.000.000 -> net 0)
        // Card 2 (Januari): debet 1.000.000 (pengeluaran), kredit 250.000 (penerimaan) -> net -750.000
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-01-10',
                        'keterangan' => 'Penerbitan Cek Giro BOSP',
                        'mutasi_debit' => 5000000,
                        'mutasi_kredit' => 5000000,
                    ],
                    [
                        'tanggal' => '2024-01-20',
                        'keterangan' => 'Biaya & Koreksi Cek Bersih',
                        'mutasi_debit' => 1000000,
                        'mutasi_kredit' => 250000,
                    ],
                ],
            ])
            ->assertOk();

        // Januari expected (Mutasi Debet -> Pengeluaran, Mutasi Kredit -> Penerimaan):
        // Total Penerimaan = 2,000,000 + 5,000,000 + 250,000 = 7,250,000
        // Total Pengeluaran = 5,000,000 + 1,000,000 = 6,000,000
        // Saldo Akhir = 1,250,000
        $bkpBankJan = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_penerimaan', 7250000)
            ->assertJsonPath('data.total_pengeluaran', 6000000)
            ->assertJsonPath('data.saldo_akhir', 1250000);

        $cekRowsBank = collect($bkpBankJan->json('items'))
            ->where('type', 'penerbitan_cek')
            ->values();

        $this->assertCount(2, $cekRowsBank);
        $this->assertSame('Penerbitan Cek Giro BOSP', $cekRowsBank[0]['uraian']);
        $this->assertSame('-', $cekRowsBank[0]['kode_rekening']);
        $this->assertSame('-', $cekRowsBank[0]['no_bukti']);
        $this->assertEquals(5000000, $cekRowsBank[0]['penerimaan']);
        $this->assertEquals(5000000, $cekRowsBank[0]['pengeluaran']);

        $bkpUmumJan = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_penerimaan', 7250000)
            ->assertJsonPath('data.total_pengeluaran', 6000000)
            ->assertJsonPath('data.saldo_akhir', 1250000)
            ->assertJsonPath('data.saldo_bank', 1250000);

        $cekRowsUmum = collect($bkpUmumJan->json('items'))
            ->where('type', 'penerbitan_cek')
            ->values();

        $this->assertCount(2, $cekRowsUmum);
        $this->assertSame('Biaya & Koreksi Cek Bersih', $cekRowsUmum[1]['uraian']);
        $this->assertEquals(250000, $cekRowsUmum[1]['penerimaan']);
        $this->assertEquals(1000000, $cekRowsUmum[1]['pengeluaran']);

        // Februari carry-over: saldo_awal harus 1,250,000 di BKP Bank dan BKP Umum
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Februari']))
            ->assertOk()
            ->assertJsonPath('data.saldo_awal', 1250000)
            ->assertJsonPath('data.saldo_akhir', 1250000);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'Februari']))
            ->assertOk()
            ->assertJsonPath('data.saldo_awal_bank', 1250000)
            ->assertJsonPath('data.saldo_bank', 1250000);
    }

    public function test_unchecking_penerbitan_cek_preserves_records_and_hides_from_bkp_and_balance(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2024-01-05',
            'jumlah_dana' => 2000000,
            'is_dana_lainnya' => false,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-01-12',
                        'keterangan' => 'Cek Tabungan Awal',
                        'mutasi_debit' => 1500000,
                        'mutasi_kredit' => 500000,
                    ],
                ],
            ])
            ->assertOk();

        // Uncheck & Save -> data must remain in DB, but hidden from BKP Bank / Umum & balances
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_penerbitan_cek', false)
            ->assertJsonPath('data.count', 1);

        $this->assertDatabaseHas('penerbitan_ceks', [
            'variant' => 'reguler',
            'penganggaran_id' => $this->penganggaran->id,
            'keterangan' => 'Cek Tabungan Awal',
        ]);

        $bankAfterUncheck = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('data.total_penerimaan', 2000000)
            ->assertJsonPath('data.total_pengeluaran', 0)
            ->assertJsonPath('data.saldo_akhir', 2000000);

        $this->assertCount(0, collect($bankAfterUncheck->json('items'))->where('type', 'penerbitan_cek'));

        $umumFebAfterUncheck = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'Februari']))
            ->assertOk()
            ->assertJsonPath('data.saldo_awal_bank', 2000000);

        $this->assertNotNull($umumFebAfterUncheck);

        // Modal GET still returns preserved row for easy re-activation
        $this->actingAs($this->bendahara)
            ->getJson(route('api.rekapitulasi.penerbitan-cek.get', ['tahun' => 2024]))
            ->assertOk()
            ->assertJsonPath('data.is_penerbitan_cek', false)
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.items.0.keterangan', 'Cek Tabungan Awal');
    }

    public function test_penerbitan_cek_is_isolated_across_variants(): void
    {
        $kinerjaPenganggaran = $this->createPenganggaran(KinerjaPenganggaran::class, 2024, 5000000);
        $bosdaPenganggaran = $this->createPenganggaran(BosdaPenganggaran::class, 2024, 3000000);

        $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-03-01',
                        'keterangan' => 'Cek Kinerja Khusus',
                        'mutasi_debit' => 0,
                        'mutasi_kredit' => 750000,
                    ],
                ],
            ])
            ->assertOk();

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-03-02',
                        'keterangan' => 'Cek Bosda Khusus',
                        'mutasi_debit' => 100000,
                        'mutasi_kredit' => 300000,
                    ],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('penerbitan_ceks', [
            'variant' => 'kinerja',
            'penganggaran_id' => $kinerjaPenganggaran->id,
            'keterangan' => 'Cek Kinerja Khusus',
        ]);

        $this->assertDatabaseHas('penerbitan_ceks', [
            'variant' => 'bosda',
            'penganggaran_id' => $bosdaPenganggaran->id,
            'keterangan' => 'Cek Bosda Khusus',
        ]);

        // Reguler must remain unaffected
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Maret']))
            ->assertOk()
            ->assertJsonPath('data.total_penerimaan', 0);

        // Kinerja sees only Kinerja entry
        $kinerjaBank = $this->actingAs($this->bendahara)
            ->getJson(route('kinerja-api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'Maret']))
            ->assertOk()
            ->assertJsonPath('data.total_penerimaan', 750000)
            ->assertJsonPath('data.saldo_akhir', 750000);

        $this->assertCount(1, collect($kinerjaBank->json('items'))->where('type', 'penerbitan_cek'));
        $this->assertSame('Cek Kinerja Khusus', collect($kinerjaBank->json('items'))->firstWhere('type', 'penerbitan_cek')['uraian']);

        // Bosda sees only Bosda entry
        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'Maret']))
            ->assertOk()
            ->assertJsonPath('data.total_penerimaan', 300000)
            ->assertJsonPath('data.total_pengeluaran', 100000)
            ->assertJsonPath('data.saldo_akhir', 200000);
    }

    public function test_penerbitan_cek_validation_rules(): void
    {
        // Out of budget year
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2025-01-10',
                        'keterangan' => 'Tahun Salah',
                        'mutasi_debit' => 100000,
                        'mutasi_kredit' => 0,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.tanggal']);

        // Both debit & kredit 0
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-01-10',
                        'keterangan' => 'Nominal Kosong',
                        'mutasi_debit' => 0,
                        'mutasi_kredit' => 0,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.mutasi_debit']);

        // Empty keterangan
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-01-10',
                        'keterangan' => '',
                        'mutasi_debit' => 100000,
                        'mutasi_kredit' => 0,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.keterangan']);

        // Missing penganggaran year -> 404
        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2099]), [
                'is_penerbitan_cek' => false,
            ])
            ->assertNotFound();

        $this->assertSame(0, PenerbitanCek::count());
    }

    public function test_penerbitan_cek_appears_before_penarikan_tunai_and_terima_tunai_on_same_date(): void
    {
        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2024-04-01',
            'jumlah_dana' => 30000000,
            'is_dana_lainnya' => false,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $this->penganggaran->id,
            'tanggal_penarikan' => '2024-04-17',
            'jumlah_penarikan' => 24940000,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('api.rekapitulasi.penerbitan-cek.save', ['tahun' => 2024]), [
                'is_penerbitan_cek' => true,
                'items' => [
                    [
                        'tanggal' => '2024-04-17',
                        'keterangan' => 'PENERBITAN CEK',
                        'mutasi_debit' => 110230,
                        'mutasi_kredit' => 0,
                    ],
                    [
                        'tanggal' => '2024-04-17',
                        'keterangan' => 'BIAYA FEE CEK',
                        'mutasi_debit' => 39770,
                        'mutasi_kredit' => 0,
                    ],
                    [
                        'tanggal' => '2024-04-17',
                        'keterangan' => 'SET AMIRUDDIN',
                        'mutasi_debit' => 0,
                        'mutasi_kredit' => 150000,
                    ],
                ],
            ])
            ->assertOk();

        // BKP Bank: Penerbitan Cek (urutan 1-3) harus tampil sebelum Penarikan Tunai pada 17 April 2024
        $bkpBank = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-bank.data', ['tahun' => 2024, 'bulan' => 'April']))
            ->assertOk();

        $bankUraians = collect($bkpBank->json('items'))->pluck('uraian')->values()->all();
        $idxCek1 = array_search('PENERBITAN CEK', $bankUraians, true);
        $idxCek2 = array_search('BIAYA FEE CEK', $bankUraians, true);
        $idxCek3 = array_search('SET AMIRUDDIN', $bankUraians, true);
        $idxPenarikanBank = array_search('Penarikan Tunai', $bankUraians, true);

        $this->assertNotFalse($idxCek1);
        $this->assertNotFalse($idxCek2);
        $this->assertNotFalse($idxCek3);
        $this->assertNotFalse($idxPenarikanBank);
        $this->assertLessThan($idxCek2, $idxCek1);
        $this->assertLessThan($idxCek3, $idxCek2);
        $this->assertLessThan($idxPenarikanBank, $idxCek3);

        // BKP Umum: Penerbitan Cek harus tampil sebelum Penarikan Tunai, dan Penarikan Tunai sebelum Terima Tunai
        $bkpUmum = $this->actingAs($this->bendahara)
            ->getJson(route('api.bkp-umum.data', ['tahun' => 2024, 'bulan' => 'April']))
            ->assertOk();

        $umumUraians = collect($bkpUmum->json('items'))->pluck('uraian')->values()->all();
        $idxUmumCek1 = array_search('PENERBITAN CEK', $umumUraians, true);
        $idxUmumCek2 = array_search('BIAYA FEE CEK', $umumUraians, true);
        $idxUmumCek3 = array_search('SET AMIRUDDIN', $umumUraians, true);
        $idxUmumPenarikan = array_search('Penarikan Tunai BOSP Reguler Tahap 1 T.A 2024', $umumUraians, true);
        $idxUmumTerima = array_search('Terima Tunai BOSP Reguler Tahap 1 T.A 2024', $umumUraians, true);

        $this->assertNotFalse($idxUmumCek1);
        $this->assertNotFalse($idxUmumCek2);
        $this->assertNotFalse($idxUmumCek3);
        $this->assertNotFalse($idxUmumPenarikan);
        $this->assertNotFalse($idxUmumTerima);
        $this->assertLessThan($idxUmumCek2, $idxUmumCek1);
        $this->assertLessThan($idxUmumCek3, $idxUmumCek2);
        $this->assertLessThan($idxUmumPenarikan, $idxUmumCek3);
        $this->assertLessThan($idxUmumTerima, $idxUmumPenarikan);

        // Pastikan Mutasi Debet memotong saldo berjalan dan Mutasi Kredit menambahkannya sesuai Rekening Koran
        $umumItems = collect($bkpUmum->json('items'));
        $cek1 = $umumItems->firstWhere('uraian', 'PENERBITAN CEK');
        $cek2 = $umumItems->firstWhere('uraian', 'BIAYA FEE CEK');
        $cek3 = $umumItems->firstWhere('uraian', 'SET AMIRUDDIN');

        $this->assertEquals(0, $cek1['penerimaan']);
        $this->assertEquals(110230, $cek1['pengeluaran']);
        $this->assertEquals(0, $cek2['penerimaan']);
        $this->assertEquals(39770, $cek2['pengeluaran']);
        $this->assertEquals(150000, $cek3['penerimaan']);
        $this->assertEquals(0, $cek3['pengeluaran']);
    }
}
