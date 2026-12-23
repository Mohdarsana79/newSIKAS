<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Exports\Pbd\PbdArkasSheet;
use App\Models\PbdArkasItem;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use App\Models\PbdRkjpItem;
use App\Models\RefBarang;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\Pbd\RaporPendidikanExcelParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PbdArkasTest extends TestCase
{
    use RefreshDatabase;

    private function createRaporWorkbookUploadedFile(bool $includeCustomWorksheetRow = false): UploadedFile
    {
        $spreadsheet = new Spreadsheet;

        // 1. PANDUAN PBD
        $panduan = $spreadsheet->getActiveSheet();
        $panduan->setTitle('1. PANDUAN PBD');
        $panduan->setCellValue('A1', 'PANDUAN UMUM PEMANFAATAN UNDUHAN RAPOR PENDIDIKAN & PBD');

        // 2. LAPORAN RAPOR
        $rapor = $spreadsheet->createSheet();
        $rapor->setTitle('2. LAPORAN RAPOR');
        $rapor->setCellValue('A1', 'LAPORAN RAPOR PENDIDIKAN SMP MUHAMMADIYAH SONI TAHUN 2026');
        $rapor->setCellValue('J5', 'Laporan diperbarui 25 Nov 2026');
        $rapor->fromArray(
            ['No', 'Indikator', 'Capaian', 'Skor Rapor 2026', 'Definisi Capaian', 'Perubahan Skor dari Tahun 2025', 'Skor Rapor 2025', 'Peringkat di Kab/Kota', 'Peringkat secara Nasional', 'Sumber Data'],
            null,
            'A7'
        );

        // Baris 8: Hijau / Baik
        $rapor->fromArray([
            'A.1',
            "Kemampuan Literasi\nPersentase murid berdasarkan kemampuan literasi.",
            'Baik (80% murid sudah mencapai kompetensi minimum)',
            '80%',
            'Sebagian besar murid mencapai kompetensi minimum.',
            'Naik 13,33',
            '66,67%',
            'Peringkat menengah atas (21-40%)',
            'Peringkat menengah (41-60%)',
            'Asesmen Nasional 2026',
        ], null, 'A8');
        $rapor->getStyle('C8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFCEE0D6');

        // Baris 9: Merah / Kurang
        $rapor->fromArray([
            'A.3',
            "Karakter\nNilai rerata karakter murid.",
            'Kurang',
            '49,53',
            'Kecenderungan murid masih terbatas.',
            'Turun 1,20',
            '50,73',
            'Peringkat bawah (81-100%)',
            'Peringkat bawah (81-100%)',
            'Asesmen Nasional 2026',
        ], null, 'A9');
        $rapor->getStyle('C9')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFEED0D3');

        // Baris 10: Sub-indikator Kuning / Sedang (deteksi kombinasi teks + warna)
        $rapor->fromArray([
            'D.1.1',
            "Manajemen Kelas\nNilai rerata keteraturan kelas.",
            'Sedang',
            '53,23',
            'Sebagian kelas kondusif.',
            'Turun 11,27',
            '64,5',
            'Peringkat bawah (81-100%)',
            'Peringkat menengah bawah (61-80%)',
            'Asesmen Nasional 2026',
        ], null, 'A10');
        $rapor->getStyle('C10')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFEED1A0');

        // 2.1 REKOM. KESELURUHAN
        $keseluruhan = $spreadsheet->createSheet();
        $keseluruhan->setTitle('2.1 REKOM. KESELURUHAN');
        $keseluruhan->fromArray(['No', 'Identifikasi', 'Capaian', 'Skor', 'Akar Masalah', '', 'Kegiatan Benahi', 'Inspirasi Kegiatan Benahi', 'Tautan Referensi Benahi', 'Kegiatan ARKAS'], null, 'A6');
        $keseluruhan->fromArray(['', '', '', '', 'Level 1', 'Level 2', '', '', '', ''], null, 'A7');
        $keseluruhan->fromArray([
            1,
            'D.1 Kualitas Pembelajaran',
            'Sedang',
            '58,52',
            'D.1 Kualitas pembelajaran',
            'D.1.1 Manajemen Kelas',
            'Peningkatan kompetensi manajemen kelas.',
            '1. Pendidik berdiskusi di kombel.',
            'https://guru.kemendikdasmen.go.id/',
            "Kegiatan BOS Reguler\n\n- Pelatihan pembelajaran mendalam\n- Peningkatan kompetensi Guru untuk pembelajaran berorientasi pada murid",
        ], null, 'A8');

        // 2.2 REKOM. PRIORITAS
        $prioritas = $spreadsheet->createSheet();
        $prioritas->setTitle('2.2 REKOM. PRIORITAS');
        $prioritas->fromArray(['No', 'Identifikasi', 'Capaian', 'Skor', 'Akar Masalah', '', 'Kegiatan Benahi', 'Inspirasi Kegiatan Benahi', 'Tautan Referensi Benahi', 'Kegiatan ARKAS'], null, 'A6');
        $prioritas->fromArray(['', '', '', '', 'Level 1', 'Level 2', '', '', '', ''], null, 'A7');
        $prioritas->fromArray([
            1,
            'A.3 Karakter',
            'Kurang',
            '49,53',
            'A.3 Karakter',
            'A.3.12 Kemandirian',
            'Penguatan karakter kemandirian murid melalui pembiasaan dan kepramukaan.',
            '1. Menguatkan pembiasaan tanggung jawab dan kegiatan kepramukaan.',
            'https://cerdasberkarakter.kemendikdasmen.go.id/',
            "Kegiatan BOS Reguler\n\n- Penguatan pendidikan karakter dan penumbuhan budi pekerti\n- Pelaksanaan Ekstrakurikuler Kepramukaan",
        ], null, 'A8');
        $prioritas->getStyle('C8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFEED0D3');

        // 3. LEMBAR KERJA RKJP
        $rkjp = $spreadsheet->createSheet();
        $rkjp->setTitle('3. LEMBAR KERJA RKJP');
        $rkjp->fromArray(['No', 'Identifikasi', 'Akar Masalah', 'Kegiatan Benahi', 'Penjelasan Implementasi Kegiatan', 'Apakah Kegiatan Membutuhkan Biaya?'], null, 'A10');
        $rkjp->fromArray(['', '[CONTOH] Kemampuan Literasi', '[CONTOH] Teks Sastra', '[CONTOH] Diskusi', '[CONTOH] Kombel', '[CONTOH] Tidak'], null, 'A11');
        if ($includeCustomWorksheetRow) {
            $rkjp->fromArray([1, 'A.3 Karakter', 'A.3.12 Kemandirian', 'Ekstrakurikuler Pramuka', 'Latihan rutin mingguan', 'Ya'], null, 'A13');
        }

        // 4. LEMBAR KERJA ARKAS
        $arkas = $spreadsheet->createSheet();
        $arkas->setTitle('4. LEMBAR KERJA ARKAS');
        $arkas->fromArray(['No', 'Kegiatan Benahi', 'Penjelasan Implementasi Kegiatan', 'Kegiatan ARKAS', 'Uraian Kegiatan ARKAS', 'Bulan Dianggarkan', 'Jumlah', 'Satuan', 'Harga Satuan', 'Total'], null, 'A7');
        $arkas->fromArray(['', '[CONTOH] Literasi', '[CONTOH] Diskusi', '[CONTOH] Kombel', '[CONTOH] Narasumber', '[CONTOH] Juni', 1, 'orang', 1000000, 1000000], null, 'A8');

        $tmpPath = tempnam(sys_get_temp_dir(), 'rapor_pbd_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        return new UploadedFile(
            $tmpPath,
            'Rapor_Pendidikan_2026_Test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_upload_rapor_pendidikan_excel_parses_indicators_recommendations_and_tahun_perencanaan(): void
    {
        Storage::fake('local');

        $bendahara = User::factory()->create(['role' => 'bendahara']);
        SekolahProfile::create([
            'nama_sekolah' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Santa No. 150',
            'nama_kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
        ]);

        $file = $this->createRaporWorkbookUploadedFile(true);

        $response = $this->actingAs($bendahara)
            ->post(route('pbd-arkas.plans.store'), [
                'file' => $file,
                'sumber_dana_acuan' => 'BOSP Reguler',
                'target_pagu_anggaran' => 50000000,
                'import_existing_worksheets' => true,
            ]);

        $plan = PbdPlan::firstOrFail();
        $response->assertRedirect(route('pbd-arkas.index', ['plan_id' => $plan->id]));

        $this->assertSame(2026, $plan->tahun_rapor);
        $this->assertSame(2027, $plan->tahun_perencanaan);
        $this->assertSame('SMP MUHAMMADIYAH SONI', $plan->nama_satuan);

        $this->assertSame(3, $plan->indicators()->count());
        $this->assertSame(1, $plan->indicators()->where('capaian_level', PbdRaporIndicator::CAPAIAN_KURANG)->count());
        $this->assertSame(1, $plan->indicators()->where('capaian_level', PbdRaporIndicator::CAPAIAN_SEDANG)->count());
        $this->assertSame(1, $plan->indicators()->where('capaian_level', PbdRaporIndicator::CAPAIAN_BAIK)->count());

        $prioritas = $plan->recommendations()->where('sumber_sheet', 'prioritas')->firstOrFail();
        $this->assertSame('A.3', $prioritas->identifikasi_kode);
        $this->assertSame([
            'Penguatan pendidikan karakter dan penumbuhan budi pekerti',
            'Pelaksanaan Ekstrakurikuler Kepramukaan',
        ], $prioritas->kegiatan_arkas_list);

        // Baris [CONTOH] terfilter, hanya baris isi asli (1 row) yang terimpor
        $this->assertSame(1, $plan->rkjpItems()->count());
        $this->assertSame('A.3 Karakter', $plan->rkjpItems()->first()->identifikasi);
    }

    public function test_rkjp_and_arkas_crud_computes_server_total_and_respects_final_lock(): void
    {
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah']);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMP Test PBD',
            'npsn' => '40202255',
            'sumber_dana_acuan' => 'BOSP Reguler',
            'target_pagu_anggaran' => 20000000,
            'status' => PbdPlan::STATUS_DRAFT,
        ]);

        // Tambah RKJP manual (Ya)
        $this->actingAs($kepsek)
            ->postJson(route('pbd-arkas.rkjp.store', $plan), [
                'kode_indikator' => 'A.3',
                'capaian_level' => 'kurang',
                'identifikasi' => 'A.3 Karakter',
                'akar_masalah' => 'A.3.12 Kemandirian',
                'kegiatan_benahi' => 'Penguatan kepramukaan murid',
                'penjelasan_implementasi' => 'Pengadaan perlengkapan pramuka',
                'butuh_biaya' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $rkjp = PbdRkjpItem::firstOrFail();

        // Tambah Lembar Kerja ARKAS dan verifikasi kalkulasi total di server
        $this->actingAs($kepsek)
            ->postJson(route('pbd-arkas.arkas.store', $plan), [
                'rkjp_item_id' => $rkjp->id,
                'kegiatan_benahi' => $rkjp->kegiatan_benahi,
                'penjelasan_implementasi' => $rkjp->penjelasan_implementasi,
                'kegiatan_arkas' => 'Pelaksanaan Ekstrakurikuler Kepramukaan',
                'kode_kegiatan_ref' => '03.03.01',
                'uraian_kegiatan_arkas' => 'Tenda Pramuka Regu',
                'bulan_dianggarkan' => 'April',
                'jumlah' => 3,
                'satuan' => 'unit',
                'harga_satuan' => 750000,
            ])
            ->assertOk()
            ->assertJsonPath('item.total', 2250000);

        $arkasItem = PbdArkasItem::firstOrFail();
        $this->assertEquals(2250000.0, $arkasItem->total);

        // Kunci menjadi Final -> mutasi ditolak 422
        $this->actingAs($kepsek)
            ->patch(route('pbd-arkas.plans.update', $plan), ['status' => 'final'])
            ->assertRedirect();

        $this->assertTrue($plan->fresh()->isFinal());

        $this->actingAs($kepsek)
            ->postJson(route('pbd-arkas.rkjp.store', $plan), [
                'identifikasi' => 'D.1',
                'akar_masalah' => 'D.1.1',
                'kegiatan_benahi' => 'Tes',
                'penjelasan_implementasi' => 'Tes',
                'butuh_biaya' => false,
            ])
            ->assertStatus(422);

        // Kembalikan ke Draft -> mutasi kembali diizinkan
        $this->actingAs($kepsek)
            ->patch(route('pbd-arkas.plans.update', $plan), ['status' => 'draft'])
            ->assertRedirect();

        $this->assertFalse($plan->fresh()->isFinal());
    }

    public function test_ai_endpoints_return_403_without_key_and_preview_with_mocked_deepseek(): void
    {
        $userWithoutKey = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => null]);
        $userWithKey = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => 'sk-test-123']);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'target_pagu_anggaran' => 15000000,
        ]);

        $plan->indicators()->create([
            'kode_indikator' => 'A.3',
            'dimensi' => 'A',
            'is_parent' => true,
            'nama_indikator' => 'Karakter',
            'capaian_label' => 'Kurang',
            'capaian_level' => 'kurang',
            'skor_sekarang' => '49,53',
            'urutan' => 1,
        ]);

        $rec = $plan->recommendations()->create([
            'sumber_sheet' => 'prioritas',
            'no_urut' => 1,
            'identifikasi_kode' => 'A.3',
            'identifikasi_nama' => 'A.3 Karakter',
            'capaian_level' => 'kurang',
            'skor' => '49,53',
            'akar_masalah_l1' => 'A.3 Karakter',
            'akar_masalah_l2' => 'A.3.12 Kemandirian',
            'kegiatan_benahi' => 'Penguatan kemandirian murid.',
            'kegiatan_arkas_list' => ['Pelaksanaan Ekstrakurikuler Kepramukaan'],
        ]);

        $rkjp = $plan->rkjpItems()->create([
            'recommendation_id' => $rec->id,
            'identifikasi' => 'A.3 Karakter',
            'akar_masalah' => 'A.3.12 Kemandirian',
            'kegiatan_benahi' => 'Penguatan karakter kemandirian murid',
            'penjelasan_implementasi' => 'Latihan kepramukaan terstruktur setiap pekan',
            'butuh_biaya' => true,
        ]);

        // Tanpa API key -> 403 NO_API_KEY
        $this->actingAs($userWithoutKey)
            ->postJson(route('pbd-arkas.ai.analyze-rapor', $plan))
            ->assertStatus(403)
            ->assertJsonPath('error_type', 'NO_API_KEY');

        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'ringkasan_eksekutif' => 'Sekolah unggul di literasi namun perlu pembenahan karakter.',
                                'kekuatan_utama' => ['Literasi mencapai Baik (80%)'],
                                'masalah_prioritas' => [[
                                    'kode' => 'A.3',
                                    'nama' => 'Karakter',
                                    'capaian' => 'kurang',
                                    'skor' => '49,53',
                                    'alasan_prioritas' => 'Skor kemandirian dan kesehatan masih rendah.',
                                ]],
                                'strategi_benahi' => ['Aktivasi kegiatan kepramukaan dan pembiasaan pagi'],
                                'catatan_penganggaran' => 'Seimbangkan program pembiasaan tanpa biaya dan dukungan sarana.',
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'items' => [[
                                    'recommendation_id' => $rec->id,
                                    'kode_indikator' => 'A.3',
                                    'capaian_level' => 'kurang',
                                    'identifikasi' => 'A.3 Karakter',
                                    'akar_masalah' => 'A.3.12 Kemandirian',
                                    'kegiatan_benahi' => 'Penguatan karakter kemandirian murid',
                                    'penjelasan_implementasi' => 'Latihan kepramukaan terstruktur setiap pekan',
                                    'butuh_biaya' => true,
                                    'alasan' => 'Prioritas merah dengan kebutuhan perlengkapan latihan.',
                                ]],
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'items' => [[
                                    'rkjp_item_id' => $rkjp->id,
                                    'kegiatan_benahi' => 'Penguatan karakter kemandirian murid',
                                    'penjelasan_implementasi' => 'Latihan kepramukaan terstruktur setiap pekan',
                                    'kegiatan_arkas' => 'Pelaksanaan Ekstrakurikuler Kepramukaan',
                                    'kode_kegiatan_ref' => null,
                                    'uraian_kegiatan_arkas' => 'Honorarium Pembina Pramuka Eksternal',
                                    'bulan_dianggarkan' => 'April',
                                    'jumlah' => 4,
                                    'satuan' => 'orang',
                                    'harga_satuan' => 250000,
                                ]],
                            ]),
                        ],
                    ]],
                ], 200),
        ]);

        // 1. Analisis Rapor AI
        $this->actingAs($userWithKey)
            ->postJson(route('pbd-arkas.ai.analyze-rapor', $plan))
            ->assertOk()
            ->assertJsonPath('data.masalah_prioritas.0.kode', 'A.3');

        // 2. Suggest RKJP (pratinjau saja, DB rkjp_items tetap 1)
        $this->actingAs($userWithKey)
            ->postJson(route('pbd-arkas.ai.suggest-rkjp', $plan), ['focus' => 'kurang', 'max_items' => 5])
            ->assertOk()
            ->assertJsonPath('items.0.recommendation_id', $rec->id)
            ->assertJsonPath('items.0.butuh_biaya', true);
        $this->assertSame(1, $plan->rkjpItems()->count());

        // 3. Suggest ARKAS (pratinjau saja, DB arkas_items belum bertambah)
        $this->actingAs($userWithKey)
            ->postJson(route('pbd-arkas.ai.suggest-arkas', $plan), ['rkjp_item_ids' => [$rkjp->id]])
            ->assertOk()
            ->assertJsonPath('items.0.rkjp_item_id', $rkjp->id)
            ->assertJsonPath('items.0.total', 1000000)
            ->assertJsonPath('total_estimasi', 1000000);
        $this->assertSame(0, $plan->arkasItems()->count());

        $sentPayloads = [];
        Http::assertSent(function (HttpClientRequest $request) use (&$sentPayloads) {
            if (str_contains($request->url(), '/chat/completions')) {
                $sentPayloads[] = $request->data();
            }

            return true;
        });

        $this->assertCount(3, $sentPayloads);
        foreach ($sentPayloads as $payload) {
            $this->assertArrayNotHasKey('timeout', $payload);
        }
        $this->assertGreaterThanOrEqual(8192, $sentPayloads[1]['max_tokens'] ?? 0);
        $this->assertGreaterThanOrEqual(8192, $sentPayloads[2]['max_tokens'] ?? 0);
    }

    public function test_ai_suggest_rkjp_recovers_complete_items_from_truncated_json_response(): void
    {
        $userWithKey = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => 'sk-test-trunc']);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2025,
            'tahun_perencanaan' => 2026,
            'nama_satuan' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'target_pagu_anggaran' => 15000000,
        ]);

        $rec = $plan->recommendations()->create([
            'sumber_sheet' => 'prioritas',
            'no_urut' => 1,
            'identifikasi_kode' => 'A.3',
            'identifikasi_nama' => 'A.3 Karakter',
            'capaian_level' => 'kurang',
            'skor' => '49,53',
            'akar_masalah_l1' => 'A.3 Karakter',
            'akar_masalah_l2' => 'A.3.12 Kemandirian',
            'kegiatan_benahi' => 'Penguatan kemandirian murid.',
            'kegiatan_arkas_list' => ['Pelaksanaan Ekstrakurikuler Kepramukaan'],
        ]);

        // Item ke-1 utuh (termasuk kurung kurawal di teks), item ke-2 terpotong di tengah jalan
        $truncatedJson = '{"items": ['
            .json_encode([
                'recommendation_id' => $rec->id,
                'kode_indikator' => 'A.3',
                'capaian_level' => 'kurang',
                'identifikasi' => 'A.3 Karakter',
                'akar_masalah' => 'A.3.12 Kemandirian',
                'kegiatan_benahi' => 'Penguatan kemandirian {program} ekstrakurikuler',
                'penjelasan_implementasi' => 'Latihan kepramukaan rutin mingguan',
                'butuh_biaya' => true,
                'alasan' => 'Prioritas merah.',
            ])
            .', {"recommendation_id": null, "kode_indikator": "D.1", "identifikasi": "D.1 Kualitas Pembelajaran", "kegiatan_benahi": "Terpotong di tengah';

        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'length',
                        'message' => ['content' => $truncatedJson],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'finish_reason' => 'length',
                        'message' => ['content' => '{"items": [{"identifikasi": "Terpotong tanpa penutup"'],
                    ]],
                ], 200),
        ]);

        // 1. Berhasil memulihkan item ke-1 yang utuh meski respons terpotong
        $this->actingAs($userWithKey)
            ->postJson(route('pbd-arkas.ai.suggest-rkjp', $plan), ['focus' => 'semua', 'max_items' => 20])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.recommendation_id', $rec->id);

        // 2. Jika terpotong sebelum ada satupun objek utuh -> 422 dengan pesan yang jelas
        $this->actingAs($userWithKey)
            ->postJson(route('pbd-arkas.ai.suggest-rkjp', $plan), ['focus' => 'semua', 'max_items' => 20])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Respons AI terpotong karena jumlah baris terlalu banyak. Coba kurangi Jumlah Usulan Baris (misal 8–12) lalu ulangi.');
    }

    public function test_arkas_ssh_grounding_sikas_uraian_search_and_mode_exports(): void
    {
        $user = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => 'sk-test-ssh']);

        $ssh = RefBarang::create([
            'id_barang' => '8.1.02.02.01.0003.00022-4-510202010003',
            'nama_barang' => 'Beban Honorarium Narasumber atau Pembahas, Moderator, Pembawa Acara, dan Panitia-MC/Pembawa Acara',
            'kode_rekening' => '5.1.02.02.01.0003',
            'rekening' => 'Honorarium Narasumber atau Pembahas, Moderator, Pembawa Acara, dan Panitia',
            'satuan' => 'Orang/Kali',
            'batas_atas' => 250000,
            'is_expired' => false,
            'tahun' => 2027,
        ]);

        // 1. Endpoint ssh-search
        $this->actingAs($user)
            ->getJson(route('pbd-arkas.ssh-search', ['q' => 'Narasumber', 'year' => 2027]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('year', 2027)
            ->assertJsonPath('items.0.id_barang', $ssh->id_barang)
            ->assertJsonPath('items.0.kode_rekening', '5.1.02.02.01.0003')
            ->assertJsonPath('items.0.batas_atas', 250000);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMP Muhammadiyah Soni',
            'npsn' => '40202255',
            'target_pagu_anggaran' => 20000000,
        ]);

        $rkjp = $plan->rkjpItems()->create([
            'identifikasi' => 'A.2 Kemampuan Numerasi',
            'akar_masalah' => 'A.2.1 Kompetensi Bilangan',
            'kegiatan_benahi' => 'Workshop peningkatan numerasi guru',
            'penjelasan_implementasi' => 'Menghadirkan narasumber pembinaan numerasi',
            'butuh_biaya' => true,
        ]);

        // Mock AI mengembalikan ID SSH + harga di atas batas_atas (900.000 > 250.000) -> harus diklem ke 250.000
        Http::fake([
            '*/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'items' => [[
                                'rkjp_item_id' => $rkjp->id,
                                'kegiatan_benahi' => 'Workshop peningkatan numerasi guru',
                                'penjelasan_implementasi' => 'Menghadirkan narasumber pembinaan numerasi',
                                'kegiatan_arkas' => 'Peningkatan kompetensi guru numerasi',
                                'kode_kegiatan_ref' => '04.06.01',
                                'id_barang_ssh' => $ssh->id_barang,
                                'uraian_kegiatan_arkas' => 'Nama asal dari AI (harus diganti nama SSH resmi)',
                                'kode_rekening_ref' => '5.9.99.99.99.9999',
                                'uraian_sikas' => 'Honorarium Narasumber Kegiatan Numerasi',
                                'bulan_dianggarkan' => 'Mei',
                                'jumlah' => 2,
                                'satuan' => 'unit',
                                'harga_satuan' => 900000,
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        // 2. Suggest ARKAS grounding SSH + clamp harga + Uraian SIKAS
        $this->actingAs($user)
            ->postJson(route('pbd-arkas.ai.suggest-arkas', $plan), ['rkjp_item_ids' => [$rkjp->id]])
            ->assertOk()
            ->assertJsonPath('items.0.id_barang_ssh', $ssh->id_barang)
            ->assertJsonPath('items.0.uraian_kegiatan_arkas', $ssh->nama_barang)
            ->assertJsonPath('items.0.kode_rekening_ref', '5.1.02.02.01.0003')
            ->assertJsonPath('items.0.uraian_sikas', 'Honorarium Narasumber Kegiatan Numerasi')
            ->assertJsonPath('items.0.satuan', 'Orang/Kali')
            ->assertJsonPath('items.0.harga_satuan', 250000)
            ->assertJsonPath('items.0.total', 500000);

        // 3. Simpan batch + cek helper formattedUraianArkas / resolvedUraianSikas
        $this->actingAs($user)
            ->postJson(route('pbd-arkas.arkas.batch', $plan), [
                'items' => [[
                    'rkjp_item_id' => $rkjp->id,
                    'kegiatan_benahi' => 'Workshop peningkatan numerasi guru',
                    'penjelasan_implementasi' => 'Menghadirkan narasumber pembinaan numerasi',
                    'kegiatan_arkas' => 'Peningkatan kompetensi guru numerasi',
                    'kode_kegiatan_ref' => '04.06.01',
                    'id_barang_ssh' => $ssh->id_barang,
                    'uraian_kegiatan_arkas' => $ssh->nama_barang,
                    'kode_rekening_ref' => '5.1.02.02.01.0003',
                    'uraian_sikas' => 'Honorarium Narasumber Kegiatan Numerasi',
                    'bulan_dianggarkan' => 'Mei',
                    'jumlah' => 2,
                    'satuan' => 'Orang/Kali',
                    'harga_satuan' => 250000,
                    'sumber_input' => 'ai',
                ]],
            ])
            ->assertOk();

        $saved = PbdArkasItem::firstOrFail();
        $this->assertSame("{$ssh->nama_barang} (5.1.02.02.01.0003)", $saved->formattedUraianArkas());
        $this->assertSame('Honorarium Narasumber Kegiatan Numerasi', $saved->resolvedUraianSikas());
        $this->assertSame('Honorarium Narasumber Kegiatan Numerasi (5.1.02.02.01.0003)', $saved->formattedUraianSikas());

        // 4. Cek cetak PDF & Excel sheet untuk mode arkas & sikas
        $this->actingAs($user)
            ->get(route('pbd-arkas.export.arkas-pdf', $plan).'?uraian_mode=arkas')
            ->assertOk();
        $this->actingAs($user)
            ->get(route('pbd-arkas.export.arkas-pdf', $plan).'?uraian_mode=sikas')
            ->assertOk();

        $arkasRows = (new PbdArkasSheet($plan, null, 'arkas'))->array();
        $sikasRows = (new PbdArkasSheet($plan, null, 'sikas'))->array();
        $this->assertSame('Uraian Kegiatan ARKAS (SSH)', $arkasRows[3][4]);
        $this->assertSame("{$ssh->nama_barang} (5.1.02.02.01.0003)", $arkasRows[4][4]);
        $this->assertSame('Uraian Kegiatan (SIKAS)', $sikasRows[3][4]);
        $this->assertSame('Honorarium Narasumber Kegiatan Numerasi (5.1.02.02.01.0003)', $sikasRows[4][4]);
    }

    public function test_rbac_allows_read_and_exports_for_read_only_while_blocking_mutations(): void
    {
        Role::create([
            'slug' => 'pemeriksa_pbd',
            'name' => 'Pemeriksa PBD',
            'description' => 'Hanya melihat PBD ARKAS & mencetak PDF/Excel',
            'is_system' => false,
            'permissions' => [
                'modules' => [
                    'dashboard' => PermissionCatalog::LEVEL_READ,
                    'pbd_arkas' => PermissionCatalog::LEVEL_READ,
                ],
                'abilities' => [],
            ],
        ]);

        $reader = User::factory()->create(['role' => 'pemeriksa_pbd', 'deepseek_api_key' => 'sk-test']);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah']);

        $this->assertTrue($kepsek->canAccessModule('pbd_arkas', PermissionCatalog::LEVEL_WRITE));

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMP Test RBAC',
            'npsn' => '40202255',
        ]);
        $plan->rkjpItems()->create([
            'identifikasi' => 'A.3 Karakter',
            'akar_masalah' => 'A.3.12 Kemandirian',
            'kegiatan_benahi' => 'Penguatan kepramukaan',
            'penjelasan_implementasi' => 'Latihan rutin',
            'butuh_biaya' => true,
        ]);
        $plan->arkasItems()->create([
            'kegiatan_benahi' => 'Penguatan kepramukaan',
            'penjelasan_implementasi' => 'Latihan rutin',
            'kegiatan_arkas' => 'Pelaksanaan Ekstrakurikuler Kepramukaan',
            'uraian_kegiatan_arkas' => 'Tali Pramuka',
            'bulan_dianggarkan' => 'Mei',
            'jumlah' => 2,
            'satuan' => 'rol',
            'harga_satuan' => 50000,
        ]);

        // Read & Export -> 200 OK
        $this->actingAs($reader)->get(route('pbd-arkas.index'))->assertOk();
        $this->actingAs($reader)->get(route('pbd-arkas.export.rkjp-pdf', $plan))->assertOk();
        $this->actingAs($reader)->get(route('pbd-arkas.export.arkas-pdf', $plan))->assertOk();
        $this->actingAs($reader)->get(route('pbd-arkas.export.excel', $plan))->assertOk();

        // Mutations & AI -> 403 Forbidden
        $this->actingAs($reader)->postJson(route('pbd-arkas.rkjp.store', $plan), [
            'identifikasi' => 'X',
            'akar_masalah' => 'Y',
            'kegiatan_benahi' => 'Z',
            'penjelasan_implementasi' => 'W',
            'butuh_biaya' => false,
        ])->assertForbidden();

        $this->actingAs($reader)->postJson(route('pbd-arkas.ai.analyze-rapor', $plan))->assertForbidden();
    }

    public function test_detect_capaian_level_recognizes_belum_memadai_without_breaking_tidak_tersedia(): void
    {
        $parser = app(RaporPendidikanExcelParser::class);

        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            $parser->detectCapaianLevel('Capaian Belum Memadai', 'FFFFFFFF')
        );
        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            $parser->detectCapaianLevel('Belum Memadai', null)
        );
        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            $parser->detectCapaianLevel('Capaian Tidak Tersedia', 'FFFFFFFF')
        );
    }

    public function test_upload_workbook_with_capaian_belum_memadai_on_prioritas_and_keseluruhan_sets_belum_memadai(): void
    {
        Storage::fake('local');
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $spreadsheet = new Spreadsheet;
        $rapor = $spreadsheet->getActiveSheet();
        $rapor->setTitle('2. LAPORAN RAPOR');
        $rapor->setCellValue('A1', 'LAPORAN RAPOR PENDIDIKAN SD NEGERI 1 BANGKIR TAHUN 2026');
        $rapor->fromArray(['No', 'Indikator', 'Capaian', 'Skor Rapor 2026'], null, 'A7');
        $rapor->fromArray(['D.4', "Iklim Keamanan\nDeskripsi", 'Capaian Tidak Tersedia', '49,37'], null, 'A8');

        $keseluruhan = $spreadsheet->createSheet();
        $keseluruhan->setTitle('2.1 REKOM. KESELURUHAN');
        $keseluruhan->fromArray(['No', 'Identifikasi', 'Capaian', 'Skor', 'Akar Masalah', '', 'Kegiatan Benahi'], null, 'A6');
        $keseluruhan->fromArray([1, 'D.4 Iklim Keamanan Satuan Pendidikan', 'Capaian Belum Memadai', '49,37', 'D.4 Iklim keamanan', 'D.4.4 Perundungan', 'Pencegahan perundungan'], null, 'A8');

        $prioritas = $spreadsheet->createSheet();
        $prioritas->setTitle('2.2 REKOM. PRIORITAS');
        $prioritas->fromArray(['No', 'Identifikasi', 'Capaian', 'Skor', 'Akar Masalah', '', 'Kegiatan Benahi'], null, 'A6');
        $prioritas->fromArray([1, 'D.4 Iklim Keamanan Satuan Pendidikan', 'Capaian Belum Memadai', '49,37', 'D.4 Iklim keamanan', 'D.4.4 Perundungan', 'Pencegahan perundungan'], null, 'A8');

        $tmpPath = tempnam(sys_get_temp_dir(), 'rapor_bm_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);
        $uploaded = new UploadedFile(
            $tmpPath,
            'Rapor_Belum_Memadai_2026.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($bendahara)
            ->post(route('pbd-arkas.plans.store'), ['file' => $uploaded])
            ->assertRedirect();

        $plan = PbdPlan::firstOrFail();
        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            $plan->indicators()->firstOrFail()->capaian_level
        );
        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            $plan->recommendations()->where('sumber_sheet', PbdRaporRecommendation::SHEET_PRIORITAS)->firstOrFail()->capaian_level
        );
        $this->assertSame(
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            $plan->recommendations()->where('sumber_sheet', PbdRaporRecommendation::SHEET_KESELURUHAN)->firstOrFail()->capaian_level
        );
    }

    public function test_rkjp_single_and_batch_store_accepts_belum_memadai_capaian_level(): void
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SD Negeri 1 Bangkir',
        ]);

        $this->actingAs($bendahara)
            ->postJson(route('pbd-arkas.rkjp.store', $plan), [
                'kode_indikator' => 'D.4',
                'capaian_level' => PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
                'identifikasi' => 'D.4 Iklim Keamanan',
                'akar_masalah' => 'D.4.4 Perundungan',
                'kegiatan_benahi' => 'Pencegahan perundungan',
                'penjelasan_implementasi' => 'Sosialisasi anti perundungan',
                'butuh_biaya' => false,
                'sumber_input' => 'rekomendasi',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($bendahara)
            ->postJson(route('pbd-arkas.rkjp.batch', $plan), [
                'items' => [[
                    'kode_indikator' => 'A.1',
                    'capaian_level' => PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
                    'identifikasi' => 'A.1 Kemampuan Literasi',
                    'akar_masalah' => 'A.1.2 Membaca Teks Sastra',
                    'kegiatan_benahi' => 'Penguatan literasi',
                    'penjelasan_implementasi' => 'Membaca 15 menit',
                    'butuh_biaya' => true,
                    'sumber_input' => 'rekomendasi',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(
            2,
            $plan->rkjpItems()->where('capaian_level', PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI)->count()
        );
    }

    public function test_backfill_migration_updates_legacy_belum_memadai_rows_only(): void
    {
        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SD Negeri 1 Bangkir',
        ]);

        $indBm = $plan->indicators()->create([
            'kode_indikator' => 'A.1',
            'nama_indikator' => 'Literasi',
            'capaian_label' => 'Capaian Belum Memadai',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            'urutan' => 1,
        ]);
        $indTersedia = $plan->indicators()->create([
            'kode_indikator' => 'C.3',
            'nama_indikator' => 'Pelatihan',
            'capaian_label' => 'Capaian Tidak Tersedia',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            'urutan' => 2,
        ]);

        $recBm = $plan->recommendations()->create([
            'sumber_sheet' => PbdRaporRecommendation::SHEET_PRIORITAS,
            'no_urut' => 1,
            'identifikasi_kode' => 'D.4',
            'identifikasi_nama' => 'D.4 Iklim Keamanan',
            'capaian_label' => 'Capaian Belum Memadai',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            'kegiatan_benahi' => 'Benahi keamanan',
        ]);
        $recTersedia = $plan->recommendations()->create([
            'sumber_sheet' => PbdRaporRecommendation::SHEET_KESELURUHAN,
            'no_urut' => 2,
            'identifikasi_kode' => 'C.3',
            'identifikasi_nama' => 'C.3 Pelatihan',
            'capaian_label' => 'Capaian Tidak Tersedia',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA,
            'kegiatan_benahi' => 'Benahi pelatihan',
        ]);

        $migration = require database_path('migrations/2026_12_15_110000_backfill_belum_memadai_capaian_level.php');
        $migration->up();
        $migration->up(); // Idempotent saat dijalankan ulang

        $this->assertSame(PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI, $indBm->fresh()->capaian_level);
        $this->assertSame(PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA, $indTersedia->fresh()->capaian_level);
        $this->assertSame(PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI, $recBm->fresh()->capaian_level);
        $this->assertSame(PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA, $recTersedia->fresh()->capaian_level);
    }

    public function test_suggest_arkas_retries_on_max_tokens_and_reports_clear_truncation_error(): void
    {
        $user = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => 'sk-test-retry']);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMPN Uji Retry',
            'npsn' => '40201111',
            'target_pagu_anggaran' => 10000000,
        ]);

        $rkjp = $plan->rkjpItems()->create([
            'identifikasi' => 'A.1 Literasi',
            'akar_masalah' => 'A.1.1 Membaca Teks Informasi',
            'kegiatan_benahi' => 'Pengadaan buku bacaan',
            'penjelasan_implementasi' => 'Menambah koleksi buku nonteks',
            'butuh_biaya' => true,
        ]);

        // 1st call hits max_tokens with empty content; 2nd retry (without response_format) succeeds with array content blocks
        Http::fakeSequence('*/chat/completions')
            ->push([
                'choices' => [[
                    'finish_reason' => 'max_tokens',
                    'message' => ['content' => ''],
                ]],
            ], 200)
            ->push([
                'choices' => [[
                    'finish_reason' => 'stop',
                    'message' => [
                        'content' => [
                            ['type' => 'thinking', 'text' => 'internal reasoning ignored'],
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'items' => [[
                                        'rkjp_item_id' => $rkjp->id,
                                        'kegiatan_benahi' => 'Pengadaan buku bacaan',
                                        'penjelasan_implementasi' => 'Menambah buku nonteks',
                                        'kegiatan_arkas' => 'Pengembangan perpustakaan',
                                        'uraian_kegiatan_arkas' => 'Buku Nonteks Bermutu',
                                        'uraian_sikas' => 'Buku Bacaan Nonteks',
                                        'bulan_dianggarkan' => 'Maret',
                                        'jumlah' => 10,
                                        'satuan' => 'Eksemplar',
                                        'harga_satuan' => 50000,
                                    ]],
                                ]),
                            ],
                        ],
                    ],
                ]],
            ], 200)
            // Exhausted retries return clear Indonesian truncation message
            ->push([
                'choices' => [[
                    'finish_reason' => 'max_tokens',
                    'message' => ['content' => ''],
                ]],
            ], 200)
            ->push([
                'choices' => [[
                    'finish_reason' => 'MAX_TOKENS',
                    'message' => ['content' => ''],
                ]],
            ], 200);

        $this->actingAs($user)
            ->postJson(route('pbd-arkas.ai.suggest-arkas', $plan), ['rkjp_item_ids' => [$rkjp->id]])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('items.0.uraian_sikas', 'Buku Bacaan Nonteks')
            ->assertJsonPath('items.0.total', 500000)
            ->assertJsonPath('total_estimasi', 500000);

        $failRes = $this->actingAs($user)
            ->postJson(route('pbd-arkas.ai.suggest-arkas', $plan), ['rkjp_item_ids' => [$rkjp->id]])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString('batas token model tercapai', (string) $failRes->json('message'));
    }

    public function test_suggest_arkas_auto_chunks_more_than_three_rkjp_items(): void
    {
        $user = User::factory()->create(['role' => 'bendahara', 'deepseek_api_key' => 'sk-test-chunk']);

        $plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMPN Uji Chunk',
            'npsn' => '40202222',
            'target_pagu_anggaran' => 50000000,
        ]);

        $ids = [];
        for ($i = 1; $i <= 5; $i++) {
            $ids[] = $plan->rkjpItems()->create([
                'identifikasi' => "Indikator {$i}",
                'akar_masalah' => "Akar {$i}",
                'kegiatan_benahi' => "Program {$i}",
                'penjelasan_implementasi' => "Langkah {$i}",
                'butuh_biaya' => true,
            ])->id;
        }

        $callCount = 0;
        Http::fake([
            '*/chat/completions' => function () use (&$callCount, $ids) {
                $callCount++;
                $slice = $callCount === 1 ? array_slice($ids, 0, 3) : array_slice($ids, 3, 2);
                $items = array_map(static fn (int $id) => [
                    'rkjp_item_id' => $id,
                    'kegiatan_benahi' => "Program {$id}",
                    'penjelasan_implementasi' => "Langkah {$id}",
                    'kegiatan_arkas' => 'Kegiatan ARKAS',
                    'uraian_kegiatan_arkas' => "Belanja {$id}",
                    'uraian_sikas' => "Belanja SIKAS {$id}",
                    'bulan_dianggarkan' => 'April',
                    'jumlah' => 2,
                    'satuan' => 'Paket',
                    'harga_satuan' => 100000,
                ], $slice);

                return Http::response([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => json_encode(['items' => $items])],
                    ]],
                ], 200);
            },
        ]);

        $res = $this->actingAs($user)
            ->postJson(route('pbd-arkas.ai.suggest-arkas', $plan), ['rkjp_item_ids' => $ids])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(5, 'items')
            ->assertJsonPath('total_estimasi', 1000000);

        $this->assertSame(2, $callCount);
        $this->assertNotEmpty($res->json('items.4.uraian_sikas'));
    }
}
