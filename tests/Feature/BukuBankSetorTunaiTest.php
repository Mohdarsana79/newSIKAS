<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\SekolahProfile;
use App\Models\SetorTunai;
use App\Models\User;
use App\Services\ArkasBkuSyncService;
use App\Services\ArkasEngineService;
use App\Services\BukuKasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class BukuBankSetorTunaiTest extends TestCase
{
    use RefreshDatabase;

    private function createPenganggaran2025(): Penganggaran
    {
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Test Setor Tunai',
            'npsn' => '70009721',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        return Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 103700000,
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
    }

    public function test_bkp_bank_includes_setor_tunai_as_debit_and_prevents_negative_balances(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $penganggaran = $this->createPenganggaran2025();

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-21',
            'jumlah_dana' => 51850000,
            'saldo_awal' => 51850000,
            'tanggal_saldo_awal' => '2025-01-01',
        ]);

        // Penarikan tunai sepanjang 2025 (total 105.757.760)
        $penarikans = [
            ['2025-03-20', 14204950],
            ['2025-04-21', 11052480],
            ['2025-05-14', 20103000],
            ['2025-06-17', 2349000],
            ['2025-07-14', 10107500],
            ['2025-10-08', 44693730],
            ['2025-11-25', 2400550],
            ['2025-12-08', 846550],
        ];
        foreach ($penarikans as [$tgl, $jml]) {
            PenarikanTunai::create([
                'penganggaran_id' => $penganggaran->id,
                'tanggal_penarikan' => $tgl,
                'jumlah_penarikan' => $jml,
            ]);
        }

        // Setor tunai kembali ke bank (total 2.092.420)
        $setors = [
            ['2025-04-29', 360000],
            ['2025-06-10', 705180],
            ['2025-06-26', 470550],
            ['2025-08-05', 522030],
            ['2025-12-05', 34660],
        ];
        foreach ($setors as [$tgl, $jml]) {
            SetorTunai::create([
                'penganggaran_id' => $penganggaran->id,
                'tanggal_setor' => $tgl,
                'jumlah_setor' => $jml,
            ]);
        }

        // April: baris Setor Tunai 360.000 muncul di kolom Penerimaan (Debit)
        $aprilResponse = $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=april')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_setor_tunai', 360000)
            ->assertJsonPath('data.saldo_akhir', 78802570);

        $aprilItems = collect($aprilResponse->json('items'));
        $setorItem = $aprilItems->firstWhere('type', 'setor_tunai');
        $this->assertNotNull($setorItem);
        $this->assertEquals(360000, (float) $setorItem['penerimaan']);
        $this->assertEquals(0, (float) $setorItem['pengeluaran']);

        // November: saldo awal 3.247.100 - penarikan 2.400.550 = 846.550 (tidak minus -1.211.210)
        $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=november')
            ->assertOk()
            ->assertJsonPath('data.saldo_awal', 3247100)
            ->assertJsonPath('data.saldo_akhir', 846550);

        // Desember: saldo awal 846.550 + setor tunai 34.660 - penarikan 846.550 = 34.660 (tidak minus -846.550)
        $this->actingAs($bendahara)
            ->getJson('/api/bkp-bank/data?tahun=2025&bulan=desember')
            ->assertOk()
            ->assertJsonPath('data.saldo_awal', 846550)
            ->assertJsonPath('data.total_setor_tunai', 34660)
            ->assertJsonPath('data.saldo_akhir', 34660);

        // BukuKasService bank & BKP Umum harus 100% sinkron (Bank + Tunai == BKP Umum)
        $service = app(BukuKasService::class);
        $this->assertEquals(3247100.0, (float) $service->hitungSaldoAkhirBkpBank($penganggaran->id, 2025, 'Oktober'));
        $this->assertEquals(846550.0, (float) $service->hitungSaldoAkhirBkpBank($penganggaran->id, 2025, 'November'));
        $this->assertEquals(34660.0, (float) $service->hitungSaldoAkhirBkpBank($penganggaran->id, 2025, 'Desember'));

        foreach ([4 => 'April', 6 => 'Juni', 8 => 'Agustus', 11 => 'November', 12 => 'Desember'] as $mNum => $mName) {
            $bankAkhir = (float) $service->hitungSaldoAkhirBkpBank($penganggaran->id, 2025, $mName);
            $tunaiAkhir = (float) $service->getSaldoKasFromPembantu($penganggaran->id, 2025, $mName, $mNum);
            $umum = $service->getDataFromBkpUmumCalculation($penganggaran->id, 2025, $mName, $mNum);
            $umumAkhir = (float) $umum['totalPenerimaan'] - (float) $umum['totalPengeluaran'];

            $this->assertEquals(
                $bankAkhir + $tunaiAkhir,
                $umumAkhir,
                "Saldo akhir BKP Umum bulan {$mName} harus sama dengan Bank + Tunai"
            );
        }
    }

    public function test_arkas_bku_sync_auto_settles_siplah_tax_in_import_and_pairing_modes(): void
    {
        $penganggaran = $this->createPenganggaran2025();

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2025,
            'sumber_dana' => 'reguler',
            'kode' => '05.05.01',
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pengadaan',
            'uraian' => 'Pengadaan Peralatan',
        ]);
        $rekening = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'kategori' => 'Operasi',
        ]);
        Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pengadaan',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'uraian' => 'Router Mikrotik',
            'harga_satuan' => 5000000,
            'bulan' => 'Maret',
            'jumlah' => 2,
            'satuan' => 'unit',
        ]);

        $syncService = app(ArkasBkuSyncService::class);

        // Mode 2 (bulan kosong): impor 3 transaksi (1 SIPLah berpajak, 1 Non-SIPLah dengan NTPN, 1 Non-SIPLah belum setor)
        $dumpResult = [
            'transaksi_belanja' => [
                [
                    'no_bukti' => 'BPU07',
                    'no_nota' => 'NOTA-SIPLAH-01',
                    'nomor_nota' => 'BPU07',
                    'tanggal_transaksi' => '2025-03-21',
                    'jenis_transaksi' => 'tunai',
                    'nama_toko' => 'CV SILA BAROKAH',
                    'alamat_toko' => 'Tolitoli',
                    'npwp' => '',
                    'is_siplah' => true,
                    'kode_kegiatan' => '05.05.01',
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'uraian' => 'Router Mikrotik',
                    'total_transaksi_kotor' => 5000000,
                    'dibelanjakan' => 5000000,
                    'pajak' => 'PPN',
                    'persen_pajak' => 11,
                    'total_pajak' => 495496,
                    'has_setor_pajak' => true,
                    'tanggal_setor_pajak' => '2025-03-21',
                    'ntpn' => '',
                    'tanggal_lapor' => '',
                    'items' => [
                        [
                            'uraian' => 'Router Mikrotik',
                            'volume' => 1,
                            'item_total' => 5000000,
                            'harga_satuan' => 5000000,
                            'satuan' => 'unit',
                            'kode_kegiatan' => '05.05.01',
                            'kode_rekening' => '5.1.02.01.01.0024',
                        ],
                    ],
                ],
                [
                    'no_bukti' => 'BPU34',
                    'no_nota' => 'NOTA-NONSIPLAH-01',
                    'nomor_nota' => 'BPU34',
                    'tanggal_transaksi' => '2025-03-22',
                    'jenis_transaksi' => 'tunai',
                    'nama_toko' => 'Narasumber A',
                    'alamat_toko' => '',
                    'npwp' => '',
                    'is_siplah' => false,
                    'kode_kegiatan' => '05.05.01',
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'uraian' => 'Honorarium',
                    'total_transaksi_kotor' => 600000,
                    'dibelanjakan' => 600000,
                    'pajak' => 'PPh 21',
                    'persen_pajak' => 5,
                    'total_pajak' => 15000,
                    'has_setor_pajak' => true,
                    'tanggal_setor_pajak' => '2025-03-22',
                    'ntpn' => '000000025045XR91',
                    'tanggal_lapor' => '2025-04-05',
                    'items' => [
                        [
                            'uraian' => 'Honorarium',
                            'volume' => 1,
                            'item_total' => 600000,
                            'harga_satuan' => 600000,
                            'satuan' => 'oj',
                            'kode_kegiatan' => '05.05.01',
                            'kode_rekening' => '5.1.02.01.01.0024',
                        ],
                    ],
                ],
                [
                    'no_bukti' => 'BPU35',
                    'no_nota' => 'NOTA-NONSIPLAH-02',
                    'nomor_nota' => 'BPU35',
                    'tanggal_transaksi' => '2025-03-25',
                    'jenis_transaksi' => 'tunai',
                    'nama_toko' => 'Toko Offline',
                    'alamat_toko' => '',
                    'npwp' => '',
                    'is_siplah' => false,
                    'kode_kegiatan' => '05.05.01',
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'uraian' => 'Jasa Servis',
                    'total_transaksi_kotor' => 500000,
                    'dibelanjakan' => 500000,
                    'pajak' => 'PPh 23',
                    'persen_pajak' => 2,
                    'total_pajak' => 10000,
                    'has_setor_pajak' => false,
                    'tanggal_setor_pajak' => '',
                    'ntpn' => '',
                    'tanggal_lapor' => '',
                    'items' => [
                        [
                            'uraian' => 'Jasa Servis',
                            'volume' => 1,
                            'item_total' => 500000,
                            'harga_satuan' => 500000,
                            'satuan' => 'pkt',
                            'kode_kegiatan' => '05.05.01',
                            'kode_rekening' => '5.1.02.01.01.0024',
                        ],
                    ],
                ],
            ],
        ];

        $syncService->sync('reguler', $penganggaran, $dumpResult, 3);

        // 1. SIPLah otomatis setor dengan ntpn '-' dan tanggal_lapor = tanggal setor
        $siplahBku = BukuKasUmum::where('id_transaksi_arkas', 'BPU07')->firstOrFail();
        $this->assertTrue($siplahBku->is_siplah);
        $this->assertSame('-', $siplahBku->ntpn);
        $this->assertSame('2025-03-21', substr((string) $siplahBku->tanggal_lapor, 0, 10));

        // 2. Non-SIPLah dengan NTPN tetap menggunakan NTPN & tanggal_lapor asli
        $nonSiplahSettled = BukuKasUmum::where('id_transaksi_arkas', 'BPU34')->firstOrFail();
        $this->assertFalse($nonSiplahSettled->is_siplah);
        $this->assertSame('000000025045XR91', $nonSiplahSettled->ntpn);
        $this->assertSame('2025-04-05', substr((string) $nonSiplahSettled->tanggal_lapor, 0, 10));

        // 3. Non-SIPLah tanpa NTPN tetap belum setor (null)
        $nonSiplahUnpaid = BukuKasUmum::where('id_transaksi_arkas', 'BPU35')->firstOrFail();
        $this->assertNull($nonSiplahUnpaid->ntpn);
        $this->assertNull($nonSiplahUnpaid->tanggal_lapor);

        // Mode 1 (pairing bulan existing): jika BKU SIPLah sebelumnya masih kosong ntpn & tanggal_lapor, pairing otomatis menyetorkannya
        $siplahBku->update(['ntpn' => null, 'tanggal_lapor' => null]);
        $originalSikasId = $siplahBku->id_transaksi;

        $syncService->sync('reguler', $penganggaran, $dumpResult, 3);

        $siplahBku->refresh();
        $this->assertSame($originalSikasId, $siplahBku->id_transaksi);
        $this->assertSame('-', $siplahBku->ntpn);
        $this->assertSame('2025-03-21', substr((string) $siplahBku->tanggal_lapor, 0, 10));
    }

    public function test_check_arkas_siplah_endpoint_filters_and_resolves_rkas_items_and_manual_store_auto_settles(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $penganggaran = $this->createPenganggaran2025();

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-21',
            'jumlah_dana' => 51850000,
            'saldo_awal' => 51850000,
            'tanggal_saldo_awal' => '2025-01-01',
        ]);
        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2025-03-20',
            'jumlah_penarikan' => 15000000,
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2025,
            'sumber_dana' => 'reguler',
            'kode' => '05.05.01',
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pengadaan',
            'uraian' => 'Pengadaan Peralatan',
        ]);
        $rekening = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'kategori' => 'Operasi',
        ]);
        $rkas = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pengadaan',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'uraian' => 'Router Mikrotik',
            'uraian_arkas' => 'Router Mikrotik 5 Port',
            'harga_satuan' => 5000000,
            'bulan' => 'Maret',
            'jumlah' => 2,
            'satuan' => 'unit',
        ]);

        $mock = Mockery::mock(ArkasEngineService::class);
        $mock->shouldReceive('runScriptOrThrow')
            ->once()
            ->with('dump_bku.py', ['dump', '2025', '1', 'Maret'], 120)
            ->andReturn([
                'status' => 'success',
                'transaksi_belanja' => [
                    [
                        'no_bukti' => 'BPU07',
                        'no_nota' => '9601896/INV/PO1',
                        'tanggal_transaksi' => '2025-03-21',
                        'jenis_transaksi' => 'tunai',
                        'nama_toko' => 'CV SILA BAROKAH',
                        'alamat_toko' => 'Tolitoli',
                        'nomor_telepon' => '08123456789',
                        'npwp' => '816342174721000',
                        'is_siplah' => true,
                        'siplah_marketplace' => 'SIPLah Toko Ladang',
                        'siplah_invoice' => '9601896/INV/PO1',
                        'kode_kegiatan' => '05.05.01',
                        'kode_rekening' => '5.1.02.01.01.0024',
                        'uraian' => 'Router Mikrotik 5 Port',
                        'total_transaksi_kotor' => 5000000,
                        'pajak' => 'PPN',
                        'persen_pajak' => 11,
                        'total_pajak' => 495496,
                        'items' => [
                            [
                                'uraian' => 'Router Mikrotik 5 Port',
                                'volume' => 1,
                                'item_total' => 5000000,
                                'harga_satuan' => 5000000,
                                'satuan' => 'unit',
                                'kode_kegiatan' => '05.05.01',
                                'kode_rekening' => '5.1.02.01.01.0024',
                            ],
                        ],
                    ],
                    [
                        'no_bukti' => 'BPU09',
                        'no_nota' => 'NON-SIPLAH-1',
                        'tanggal_transaksi' => '2025-03-22',
                        'jenis_transaksi' => 'tunai',
                        'nama_toko' => 'Toko Biasa',
                        'is_siplah' => false,
                        'total_transaksi_kotor' => 300000,
                        'items' => [],
                    ],
                ],
            ]);
        $this->app->instance(ArkasEngineService::class, $mock);

        // 1. Endpoint check-arkas-siplah hanya mengembalikan transaksi SIPLah dan me-resolve item RKAS
        $this->actingAs($bendahara)
            ->getJson('/api/bku/check-arkas-siplah?tahun=2025&bulan=Maret')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('supports_arkas', true)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.no_bukti', 'BPU07')
            ->assertJsonPath('items.0.siplah_marketplace', 'SIPLah Toko Ladang')
            ->assertJsonPath('items.0.already_recorded', false)
            ->assertJsonPath('items.0.matched_item_count', 1)
            ->assertJsonPath('items.0.resolved_items.0.rkas_id', $rkas->id);

        // 2. BOSDA mengembalikan supports_arkas=false dengan aman (tanpa error)
        $this->actingAs($bendahara)
            ->getJson('/bosda/api/bku/check-arkas-siplah?tahun=2025&bulan=Maret')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('supports_arkas', false)
            ->assertJsonCount(0, 'items');

        // 3. Manual store dengan is_siplah = true & total_pajak > 0 otomatis menyetorkan pajak (ntpn='-', tanggal_lapor=tanggal_nota)
        $this->actingAs($bendahara)
            ->post('/bku/store', [
                'penganggaran_id' => $penganggaran->id,
                'bulan' => 'Maret',
                'is_siplah' => true,
                'id_transaksi_arkas' => 'BPU07',
                'nomor_nota_arkas' => '9601896/INV/PO1',
                'kode_kegiatan_id' => [$kegiatan->id],
                'kode_rekening_id' => [$rekening->id],
                'tanggal_nota' => '2025-03-21',
                'jenis_transaksi' => 'tunai',
                'nomor_nota' => 'BPU-001',
                'nama_toko' => 'CV SILA BAROKAH',
                'nama_penerima_pembayaran' => null,
                'alamat_toko' => 'Tolitoli',
                'npwp' => '816342174721000',
                'uraian_opsional' => 'Lunas bayar belanja router',
                'pajak' => 'PPN',
                'persen_pajak' => 11,
                'total_pajak' => 495496,
                'uraian_items' => [
                    [
                        'id' => $rkas->id,
                        'uraian_text' => 'Router Mikrotik',
                        'uraian_arkas' => 'Router Mikrotik 5 Port',
                        'satuan' => 'unit',
                        'jumlah_belanja' => 5000000,
                        'volume' => 1,
                        'harga_satuan' => 5000000,
                        'kegiatan_id' => $kegiatan->id,
                        'rekening_id' => $rekening->id,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $saved = BukuKasUmum::where('id_transaksi', 'BPU-001')->firstOrFail();
        $this->assertTrue($saved->is_siplah);
        $this->assertSame('-', $saved->ntpn);
        $this->assertSame('2025-03-21', substr((string) $saved->tanggal_lapor, 0, 10));
        $this->assertSame('BPU07', $saved->id_transaksi_arkas);
    }
}
