<?php

namespace Tests\Feature;

use App\Models\BukuKasUmum;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkas;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BkuMultiKegiatanTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kegiatanA;

    protected KodeKegiatan $kegiatanB;

    protected RekeningBelanja $rekening1;

    protected RekeningBelanja $rekening2;

    protected Rkas $rkasA1;

    protected Rkas $rkasA2;

    protected Rkas $rkasB2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Multi Kegiatan BKU',
            'npsn' => '40209922',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 77',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_multi_kegiatan',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 20000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Ibu Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-05',
            'jumlah_dana' => 15000000,
        ]);

        $this->kegiatanA = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '05.02.01',
            'program' => 'Pengembangan Standar Sarpras',
            'sub_program' => 'Perpustakaan',
            'uraian' => 'Pengadaan Buku Koleksi Perpustakaan',
        ]);

        $this->kegiatanB = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '05.02.02',
            'program' => 'Pengembangan Standar Sarpras',
            'sub_program' => 'Pengayaan',
            'uraian' => 'Pengadaan Buku Pengayaan',
        ]);

        $this->rekening1 = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0012',
            'rincian_objek' => 'Belanja Bahan-Bahan Lainnya',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->rekening2 = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->rkasA1 = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatanA->id,
            'kode_rekening_id' => $this->rekening1->id,
            'uraian' => 'Buku Pelajaran Utama',
            'bulan' => 'Februari',
            'jumlah' => 10,
            'satuan' => 'exemplar',
            'harga_satuan' => 250000,
        ]);

        $this->rkasA2 = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatanA->id,
            'kode_rekening_id' => $this->rekening2->id,
            'uraian' => 'Spidol & Kertas',
            'bulan' => 'Februari',
            'jumlah' => 5,
            'satuan' => 'pak',
            'harga_satuan' => 50000,
        ]);

        $this->rkasB2 = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatanB->id,
            'kode_rekening_id' => $this->rekening1->id,
            'uraian' => 'Buku Pengayaan Literasi',
            'bulan' => 'Februari',
            'jumlah' => 4,
            'satuan' => 'exemplar',
            'harga_satuan' => 100000,
        ]);
    }

    public function test_store_multi_kegiatan_in_single_nota_preserves_same_nomor_nota_and_per_kegiatan_taxes(): void
    {
        $response = $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-10',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU77',
            'nama_toko' => 'CV Pustaka Mandiri',
            'alamat_toko' => 'Jl. Ahmad Yani No. 12',
            'npwp' => '1234567890123456',
            'is_siplah' => false,
            'kode_kegiatan_id' => [$this->kegiatanA->id, $this->kegiatanB->id],
            'kode_rekening_id' => [$this->rekening1->id, $this->rekening1->id],
            'uraian_items' => [
                [
                    'id' => $this->rkasA1->id,
                    'uraian_text' => $this->rkasA1->uraian,
                    'satuan' => $this->rkasA1->satuan,
                    'volume' => 10,
                    'harga_satuan' => 250000,
                    'jumlah_belanja' => 2500000,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                ],
                [
                    'id' => $this->rkasB2->id,
                    'uraian_text' => $this->rkasB2->uraian,
                    'satuan' => $this->rkasB2->satuan,
                    'volume' => 2,
                    'harga_satuan' => 100000,
                    'jumlah_belanja' => 200000,
                    'kegiatan_id' => $this->kegiatanB->id,
                    'rekening_id' => $this->rekening1->id,
                ],
            ],
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Belanja buku koleksi perpustakaan',
                    'pajak' => 'PPN',
                    'persen_pajak' => '11',
                    'total_pajak' => 247747,
                    'pajak_daerah' => null,
                    'persen_pajak_daerah' => null,
                    'total_pajak_daerah' => 0,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 10,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 2500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'kegiatan_id' => $this->kegiatanB->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Belanja buku pengayaan literasi',
                    'pajak' => 'PPh 23',
                    'persen_pajak' => '2',
                    'total_pajak' => 4000,
                    'pajak_daerah' => 'PB1',
                    'persen_pajak_daerah' => '10',
                    'total_pajak_daerah' => 20000,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasB2->id,
                            'uraian_text' => $this->rkasB2->uraian,
                            'satuan' => $this->rkasB2->satuan,
                            'volume' => 2,
                            'harga_satuan' => 100000,
                            'jumlah_belanja' => 200000,
                            'kegiatan_id' => $this->kegiatanB->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $rows = BukuKasUmum::where('id_transaksi', 'BPU77')->orderBy('id')->get();
        $this->assertCount(2, $rows);

        $this->assertSame($this->kegiatanA->id, (int) $rows[0]->kode_kegiatan_id);
        $this->assertSame('Belanja buku koleksi perpustakaan', $rows[0]->uraian_opsional);
        $this->assertEquals(2500000, (float) $rows[0]->total_transaksi_kotor);
        $this->assertSame('PPN', $rows[0]->pajak);
        $this->assertEquals(247747, (float) $rows[0]->total_pajak);
        $this->assertEquals(0, (float) $rows[0]->total_pajak_daerah);

        $this->assertSame($this->kegiatanB->id, (int) $rows[1]->kode_kegiatan_id);
        $this->assertSame('Belanja buku pengayaan literasi', $rows[1]->uraian_opsional);
        $this->assertEquals(200000, (float) $rows[1]->total_transaksi_kotor);
        $this->assertSame('PPh 23', $rows[1]->pajak);
        $this->assertEquals(4000, (float) $rows[1]->total_pajak);
        $this->assertSame('PB1', $rows[1]->pajak_daerah);
        $this->assertEquals(20000, (float) $rows[1]->total_pajak_daerah);
    }

    public function test_store_auto_generated_nota_and_manual_duplicate_nota_same_kegiatan_different_rekening(): void
    {
        // Auto-generated BPU-001 shared by 2 different rekening under the SAME kegiatan
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-11',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => '',
            'nama_toko' => 'Toko Sama Nota',
            'alamat_toko' => 'Jl. Diponegoro No. 1',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Item Rek 1',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening2->id,
                    'uraian_opsional' => 'Item Rek 2',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA2->id,
                            'uraian_text' => $this->rkasA2->uraian,
                            'satuan' => $this->rkasA2->satuan,
                            'volume' => 3,
                            'harga_satuan' => 50000,
                            'jumlah_belanja' => 150000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening2->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bpu1Rows = BukuKasUmum::where('id_transaksi', 'BPU-001')->get();
        $this->assertCount(2, $bpu1Rows);

        // Manually reuse BPU-001 in another store request (no duplicate block)
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-12',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-001',
            'nama_toko' => 'Toko Tambahan',
            'alamat_toko' => 'Jl. Diponegoro No. 2',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanB->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Susulan nota BPU-001',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasB2->id,
                            'uraian_text' => $this->rkasB2->uraian,
                            'satuan' => $this->rkasB2->satuan,
                            'volume' => 1,
                            'harga_satuan' => 100000,
                            'jumlah_belanja' => 100000,
                            'kegiatan_id' => $this->kegiatanB->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(3, BukuKasUmum::where('id_transaksi', 'BPU-001')->count());
    }

    public function test_update_multi_kegiatan_updates_in_place_adds_new_deletes_removed_and_excludes_all_siblings_quota(): void
    {
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-10',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU88',
            'nama_toko' => 'Toko Awal',
            'alamat_toko' => 'Jl. Mawar',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Baris Pertama',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 10,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 2500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'kegiatan_id' => $this->kegiatanB->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Baris Kedua Akan Dihapus',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasB2->id,
                            'uraian_text' => $this->rkasB2->uraian,
                            'satuan' => $this->rkasB2->satuan,
                            'volume' => 4,
                            'harga_satuan' => 100000,
                            'jumlah_belanja' => 400000,
                            'kegiatan_id' => $this->kegiatanB->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect();

        $rows = BukuKasUmum::where('id_transaksi', 'BPU88')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $row1 = $rows[0];
        $row2 = $rows[1];
        $row1->update(['ntpn' => 'NTPN-MANUAL-001', 'tanggal_lapor' => '2026-02-20']);

        // Verify comma-separated exclude_bku_id restores full RKAS quota for BOTH siblings
        $excludeParam = $row1->id.','.$row2->id;
        $uraianBRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.bku.uraian', [
                'tahun' => 2026,
                'bulan' => 'Februari',
                'rekeningId' => $this->rekening1->id,
                'kegiatan_id' => $this->kegiatanB->id,
                'exclude_bku_id' => $excludeParam,
            ]))
            ->assertOk();

        $this->assertEquals(4, (float) $uraianBRes->json('data.0.sisa_volume'));

        // Update: keep row1 (updated), remove row2, and add a new 3rd card (rkasA2)
        $this->actingAs($this->bendahara)->put(route('bku.update', $row1->id), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-15',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU88-REV',
            'nama_toko' => 'Toko Revisi',
            'alamat_toko' => 'Jl. Melati',
            'sibling_bku_ids' => [$row1->id, $row2->id],
            'kegiatan_entries' => [
                [
                    'bku_id' => $row1->id,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Baris Pertama Diedit',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 6,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 1500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'bku_id' => null,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening2->id,
                    'uraian_opsional' => 'Baris Baru Tambahan',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA2->id,
                            'uraian_text' => $this->rkasA2->uraian,
                            'satuan' => $this->rkasA2->satuan,
                            'volume' => 4,
                            'harga_satuan' => 50000,
                            'jumlah_belanja' => 200000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening2->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('buku_kas_umums', ['id' => $row2->id]);
        $this->assertDatabaseHas('buku_kas_umums', [
            'id' => $row1->id,
            'id_transaksi' => 'BPU88-REV',
            'uraian_opsional' => 'Baris Pertama Diedit',
            'ntpn' => 'NTPN-MANUAL-001',
        ]);

        $updatedRows = BukuKasUmum::where('id_transaksi', 'BPU88-REV')->orderBy('id')->get();
        $this->assertCount(2, $updatedRows);
        $this->assertSame('Baris Baru Tambahan', $updatedRows[1]->uraian_opsional);
        $this->assertEquals(200000, (float) $updatedRows[1]->total_transaksi_kotor);
    }

    public function test_multi_kegiatan_works_for_kinerja_variant(): void
    {
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-02/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Ibu Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-02/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        KinerjaPenerimaanDana::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'sumber_dana' => 'Bosp Kinerja Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 8000000,
        ]);

        $kegKinerja1 = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_KINERJA,
            'kode' => '05.05.01',
            'program' => 'Kinerja',
            'sub_program' => 'Sub 1',
            'uraian' => 'Kegiatan Kinerja 1',
        ]);
        $kegKinerja2 = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_KINERJA,
            'kode' => '05.05.02',
            'program' => 'Kinerja',
            'sub_program' => 'Sub 2',
            'uraian' => 'Kegiatan Kinerja 2',
        ]);

        $rkasK1 = KinerjaRkas::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_id' => $kegKinerja1->id,
            'kode_rekening_id' => $this->rekening1->id,
            'uraian' => 'Modul Kinerja 1',
            'bulan' => 'Februari',
            'jumlah' => 2,
            'satuan' => 'paket',
            'harga_satuan' => 500000,
        ]);

        $rkasK2 = KinerjaRkas::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_id' => $kegKinerja2->id,
            'kode_rekening_id' => $this->rekening2->id,
            'uraian' => 'ATK Kinerja 2',
            'bulan' => 'Februari',
            'jumlah' => 5,
            'satuan' => 'pak',
            'harga_satuan' => 60000,
        ]);

        $this->actingAs($this->bendahara)->post(route('kinerja-bku.store'), [
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-14',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'KNR-01',
            'nama_toko' => 'CV Mitra Kinerja',
            'alamat_toko' => 'Jl. Sudirman',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $kegKinerja1->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Nota Kinerja Bagian 1',
                    'uraian_items' => [
                        [
                            'id' => $rkasK1->id,
                            'uraian_text' => $rkasK1->uraian,
                            'satuan' => $rkasK1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 500000,
                            'jumlah_belanja' => 1000000,
                            'kegiatan_id' => $kegKinerja1->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'kegiatan_id' => $kegKinerja2->id,
                    'rekening_id' => $this->rekening2->id,
                    'uraian_opsional' => 'Nota Kinerja Bagian 2',
                    'uraian_items' => [
                        [
                            'id' => $rkasK2->id,
                            'uraian_text' => $rkasK2->uraian,
                            'satuan' => $rkasK2->satuan,
                            'volume' => 5,
                            'harga_satuan' => 60000,
                            'jumlah_belanja' => 300000,
                            'kegiatan_id' => $kegKinerja2->id,
                            'rekening_id' => $this->rekening2->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $rows = KinerjaBukuKasUmum::where('id_transaksi', 'KNR-01')->get();
        $this->assertCount(2, $rows);
    }

    public function test_store_rejects_duplicate_nomor_nota_kegiatan_and_rekening_across_months_and_case_insensitive(): void
    {
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-10',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'NOTA-SAMA-01',
            'nama_toko' => 'Toko Pertama',
            'alamat_toko' => 'Jl. Raya 1',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Transaksi pertama',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Maret RKAS plan for same kegiatan + rekening
        $rkasMaret = Rkas::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_id' => $this->kegiatanA->id,
            'kode_rekening_id' => $this->rekening1->id,
            'uraian' => 'Buku Pelajaran Tambahan',
            'bulan' => 'Maret',
            'jumlah' => 5,
            'satuan' => 'exemplar',
            'harga_satuan' => 250000,
        ]);

        // Duplicate (trimmed & lowercase) across another month with SAME kegiatan + rekening must be rejected
        $duplicateResponse = $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Maret',
            'tanggal_nota' => '2026-03-05',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => '  nota-sama-01  ',
            'nama_toko' => 'Toko Kedua',
            'alamat_toko' => 'Jl. Raya 2',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Bentrok 3-tuple',
                    'uraian_items' => [
                        [
                            'id' => $rkasMaret->id,
                            'uraian_text' => $rkasMaret->uraian,
                            'satuan' => $rkasMaret->satuan,
                            'volume' => 1,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 250000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ]);

        $duplicateResponse->assertSessionHasErrors('nomor_nota');
        $this->assertSame(1, BukuKasUmum::where('id_transaksi', 'NOTA-SAMA-01')->count());
    }

    public function test_store_rejects_duplicate_kegiatan_and_rekening_inside_same_request(): void
    {
        $response = $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-11',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'NOTA-INTRA-01',
            'nama_toko' => 'Toko Intra',
            'alamat_toko' => 'Jl. Intra 1',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Kartu 1',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 1,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 250000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Kartu 2 duplikat',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 1,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 250000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertSessionHasErrors('nomor_nota');
        $this->assertSame(0, BukuKasUmum::where('id_transaksi', 'NOTA-INTRA-01')->count());
    }

    public function test_update_allows_unchanged_siblings_and_rejects_colliding_with_other_nota_and_exposes_all_used_notes(): void
    {
        // Nota existing lain: BPU-OTHER (kegiatanA + rekening1)
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-08',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-OTHER',
            'nama_toko' => 'Toko Lain',
            'alamat_toko' => 'Jl. Lain',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Nota kedua yang akan diedit: BPU-EDIT (kegiatanA + rekening1 berbeda nota)
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-09',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-EDIT',
            'nama_toko' => 'Toko Edit',
            'alamat_toko' => 'Jl. Edit',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bkuEdit = BukuKasUmum::where('id_transaksi', 'BPU-EDIT')->firstOrFail();

        // Saving with its own unchanged nomor_nota + kegiatan + rekening must succeed
        $this->actingAs($this->bendahara)->put(route('bku.update', $bkuEdit->id), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-09',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-EDIT',
            'nama_toko' => 'Toko Edit Updated',
            'alamat_toko' => 'Jl. Edit',
            'sibling_bku_ids' => [$bkuEdit->id],
            'kegiatan_entries' => [
                [
                    'bku_id' => $bkuEdit->id,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_opsional' => 'Diubah tanpa bentrok',
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Attempting to rename nomor_nota to BPU-OTHER with same kegiatan + rekening must fail
        $this->actingAs($this->bendahara)->put(route('bku.update', $bkuEdit->id), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-09',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-OTHER',
            'nama_toko' => 'Toko Edit',
            'alamat_toko' => 'Jl. Edit',
            'sibling_bku_ids' => [$bkuEdit->id],
            'kegiatan_entries' => [
                [
                    'bku_id' => $bkuEdit->id,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 250000,
                            'jumlah_belanja' => 500000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertSessionHasErrors('nomor_nota');

        // Verify penatausahaan.bku Inertia prop allUsedNotes includes kode_kegiatan_id & rekening_belanja_id
        $this->actingAs($this->bendahara)
            ->get(route('penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'februari']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penatausahaan/Bku')
                ->has('allUsedNotes', 2, fn (Assert $note) => $note
                    ->has('id')
                    ->has('id_transaksi')
                    ->has('kode_kegiatan_id')
                    ->has('rekening_belanja_id')
                    ->etc()
                )
            );
    }

    public function test_store_and_update_bku_persists_custom_harga_satuan_different_from_rkas(): void
    {
        // RKAS A1 memiliki harga_satuan rencana 250.000; realisasi diubah ke 275.000 x 2 = 550.000
        $this->actingAs($this->bendahara)->post(route('bku.store'), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-12',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-HARGA-01',
            'nama_toko' => 'Toko Uji Harga',
            'alamat_toko' => 'Jl. Uji Harga No. 1',
            'kegiatan_entries' => [
                [
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 275000,
                            'jumlah_belanja' => 550000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bku = BukuKasUmum::where('id_transaksi', 'BPU-HARGA-01')->firstOrFail();
        $this->assertEquals(550000, (float) $bku->dibelanjakan);
        $this->assertEquals(550000, (float) $bku->total_transaksi_kotor);

        $detail = $bku->uraianDetails()->firstOrFail();
        $this->assertEquals($this->rkasA1->id, (int) $detail->rkas_id);
        $this->assertEquals(275000, (float) $detail->harga_satuan);
        $this->assertEquals(2, (float) $detail->volume);
        $this->assertEquals(550000, (float) $detail->jumlah);

        // Update pembelanjaan: ubah harga_satuan ke 200.000 x 2 = 400.000
        $this->actingAs($this->bendahara)->put(route('bku.update', $bku->id), [
            'penganggaran_id' => $this->penganggaran->id,
            'bulan' => 'Februari',
            'tanggal_nota' => '2026-02-12',
            'jenis_transaksi' => 'non-tunai',
            'nomor_nota' => 'BPU-HARGA-01',
            'nama_toko' => 'Toko Uji Harga',
            'alamat_toko' => 'Jl. Uji Harga No. 1',
            'sibling_bku_ids' => [$bku->id],
            'kegiatan_entries' => [
                [
                    'bku_id' => $bku->id,
                    'kegiatan_id' => $this->kegiatanA->id,
                    'rekening_id' => $this->rekening1->id,
                    'uraian_items' => [
                        [
                            'id' => $this->rkasA1->id,
                            'uraian_text' => $this->rkasA1->uraian,
                            'satuan' => $this->rkasA1->satuan,
                            'volume' => 2,
                            'harga_satuan' => 200000,
                            'jumlah_belanja' => 400000,
                            'kegiatan_id' => $this->kegiatanA->id,
                            'rekening_id' => $this->rekening1->id,
                        ],
                    ],
                ],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bku->refresh();
        $this->assertEquals(400000, (float) $bku->dibelanjakan);
        $this->assertEquals(400000, (float) $bku->total_transaksi_kotor);

        $detailUpdated = $bku->uraianDetails()->firstOrFail();
        $this->assertEquals($this->rkasA1->id, (int) $detailUpdated->rkas_id);
        $this->assertEquals(200000, (float) $detailUpdated->harga_satuan);
        $this->assertEquals(2, (float) $detailUpdated->volume);
        $this->assertEquals(400000, (float) $detailUpdated->jumlah);
    }
}
