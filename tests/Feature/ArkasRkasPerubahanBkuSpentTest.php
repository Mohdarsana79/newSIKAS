<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Services\ArkasRkasSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArkasRkasPerubahanBkuSpentTest extends TestCase
{
    use RefreshDatabase;

    private function seedCrossMonthPaidScenario(): array
    {
        $penganggaran = Penganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 375000,
            'kepala_sekolah' => 'Kepala Sekolah',
            'nip_kepala_sekolah' => '198001012005011001',
            'sk_kepala_sekolah' => 'SK-KS-001/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara',
            'nip_bendahara' => '198501012010012002',
            'sk_bendahara' => 'SK-BD-001/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '03.03.19.',
            'program' => 'Pengembangan Standar Proses',
            'sub_program' => 'Pelaksanaan Kegiatan Pembelajaran',
            'uraian' => 'Kegiatan Transportasi',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.04.01.0003',
            'rincian_objek' => 'Belanja Perjalanan Dinas Dalam Kota',
            'kategori' => 'Operasi',
        ]);

        $uraian = 'Uang Transportasi Tipe 4-Uang Transportasi Peserta/Kader/Petugas/Pendamping';

        $rkasApr = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'April',
            'uraian' => $uraian,
            'jumlah' => 1,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        $rkasMei = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'Mei',
            'uraian' => $uraian,
            'jumlah' => 1,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        $rkasJun = Rkas::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'Juni',
            'uraian' => $uraian,
            'jumlah' => 3,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        $perubApr = RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'April',
            'uraian' => $uraian,
            'jumlah' => 1,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        $perubMei = RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'Mei',
            'uraian' => $uraian,
            'jumlah' => 1,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        $perubJun = RkasPerubahan::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'bulan' => 'Juni',
            'uraian' => $uraian,
            'jumlah' => 3,
            'satuan' => 'orang / hari',
            'harga_satuan' => 75000,
        ]);

        // Ketiga realisasi (alokasi April, Mei, Juni) sama-sama dibayar pada 12 Juni 2026
        // dengan rkas_id menunjuk alokasi masing-masing dan rkas_perubahan_id = null.
        foreach ([$rkasApr, $rkasMei, $rkasJun] as $idx => $rkasRow) {
            $bku = BukuKasUmum::create([
                'penganggaran_id' => $penganggaran->id,
                'kode_kegiatan_id' => $kegiatan->id,
                'rekening_belanja_id' => $rekening->id,
                'id_transaksi' => '03'.($idx + 4).'/BOSP/THP-I/2026',
                'tanggal_transaksi' => '2026-06-12',
                'jenis_transaksi' => 'tunai',
                'uraian' => 'Lunas Bayar Belanja Perjalanan Dinas',
                'total_transaksi_kotor' => 75000,
                'is_bunga_record' => false,
            ]);

            BukuKasUmumUraianDetail::create([
                'buku_kas_umum_id' => $bku->id,
                'kode_kegiatan_id' => $kegiatan->id,
                'rekening_belanja_id' => $rekening->id,
                'rkas_id' => $rkasRow->id,
                'rkas_perubahan_id' => null,
                'uraian' => $uraian,
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
                'jumlah' => 75000,
            ]);
        }

        return compact('penganggaran', 'kegiatan', 'rekening', 'uraian', 'perubApr', 'perubMei', 'perubJun');
    }

    public function test_tahap1_bku_paid_in_june_attributes_spent_volume_to_original_rkas_months(): void
    {
        $ctx = $this->seedCrossMonthPaidScenario();
        $sync = app(ArkasRkasSyncService::class);

        $spentById = $sync->loadSpentVolumeByRkasId(
            'reguler',
            RkasPerubahan::class,
            BukuKasUmum::class,
            BukuKasUmumUraianDetail::class,
            'penganggaran_id',
            $ctx['penganggaran']->id,
            isPerubahan: true,
            includeTahap1: true,
        );

        // Masing-masing bulan April, Mei, dan Juni terpakai tepat 1 — tidak menumpuk menjadi 3 di Juni!
        $this->assertSame(1.0, (float) ($spentById[$ctx['perubApr']->id] ?? 0));
        $this->assertSame(1.0, (float) ($spentById[$ctx['perubMei']->id] ?? 0));
        $this->assertSame(1.0, (float) ($spentById[$ctx['perubJun']->id] ?? 0));

        // Saat ARKAS Perubahan mengurangi Juni dari 3 -> 1 (Rp 225.000 -> Rp 75.000), rekonsiliasi 100% cocok (selisih Rp 0)
        ['kegiatanMap' => $kegiatanMap, 'rekenings' => $rekenings] = $sync->loadMasterMaps(2026);
        $arkasItems = [
            [
                'kode_kegiatan' => '03.03.19.',
                'kode_rekening' => '5.1.02.04.01.0003',
                'bulan' => 'April',
                'uraian' => $ctx['uraian'],
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
            ],
            [
                'kode_kegiatan' => '03.03.19.',
                'kode_rekening' => '5.1.02.04.01.0003',
                'bulan' => 'Mei',
                'uraian' => $ctx['uraian'],
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
            ],
            [
                'kode_kegiatan' => '03.03.19.',
                'kode_rekening' => '5.1.02.04.01.0003',
                'bulan' => 'Juni',
                'uraian' => $ctx['uraian'],
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
            ],
        ];

        $stats = $sync->syncFromArkas(
            RkasPerubahan::class,
            'penganggaran_id',
            $ctx['penganggaran']->id,
            2026,
            $arkasItems,
            $kegiatanMap,
            $rekenings,
            reconcilePerubahan: true,
            protectedRowIds: [],
            reconcileAwal: false,
            spentVolumeByRowId: $spentById,
            dryRun: false,
            includeTahap1: true,
        );

        $this->assertFalse($stats['is_budget_mismatch']);
        $this->assertSame(0.0, (float) $stats['selisih_rp']);
        $this->assertCount(0, $stats['unmatched_arkas']);
        $this->assertCount(0, $stats['unpaired_sikas']);
        $this->assertSame(1, (int) $ctx['perubJun']->fresh()->jumlah);
    }

    public function test_bku_protection_still_blocks_reducing_below_actual_month_spent_volume(): void
    {
        $ctx = $this->seedCrossMonthPaidScenario();
        $sync = app(ArkasRkasSyncService::class);

        $spentById = $sync->loadSpentVolumeByRkasId(
            'reguler',
            RkasPerubahan::class,
            BukuKasUmum::class,
            BukuKasUmumUraianDetail::class,
            'penganggaran_id',
            $ctx['penganggaran']->id,
            isPerubahan: true,
            includeTahap1: true,
        );

        ['kegiatanMap' => $kegiatanMap, 'rekenings' => $rekenings] = $sync->loadMasterMaps(2026);
        // Jika ARKAS menghapus alokasi Juni sepenuhnya, Juni tetap dilindungi karena sudah terpakai 1 di BKU
        $arkasItemsWithoutJune = [
            [
                'kode_kegiatan' => '03.03.19.',
                'kode_rekening' => '5.1.02.04.01.0003',
                'bulan' => 'April',
                'uraian' => $ctx['uraian'],
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
            ],
            [
                'kode_kegiatan' => '03.03.19.',
                'kode_rekening' => '5.1.02.04.01.0003',
                'bulan' => 'Mei',
                'uraian' => $ctx['uraian'],
                'volume' => 1,
                'satuan' => 'orang / hari',
                'harga_satuan' => 75000,
            ],
        ];

        $stats = $sync->syncFromArkas(
            RkasPerubahan::class,
            'penganggaran_id',
            $ctx['penganggaran']->id,
            2026,
            $arkasItemsWithoutJune,
            $kegiatanMap,
            $rekenings,
            reconcilePerubahan: true,
            protectedRowIds: [],
            reconcileAwal: false,
            spentVolumeByRowId: $spentById,
            dryRun: true,
            includeTahap1: true,
        );

        $this->assertTrue($stats['is_budget_mismatch']);
        $this->assertCount(1, $stats['preview_changes']['protected_bku']);
        $this->assertSame($ctx['perubJun']->id, $stats['preview_changes']['protected_bku'][0]['id']);
        $this->assertStringContainsString('terpakai 1', $stats['preview_changes']['protected_bku'][0]['keterangan']);
    }
}
