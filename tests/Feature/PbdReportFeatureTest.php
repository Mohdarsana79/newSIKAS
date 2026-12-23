<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\PbdArkasItem;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use App\Models\PbdReport;
use App\Models\PbdRkjpItem;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Mockery;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

class PbdReportFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private User $kepalaSekolah;

    private SekolahProfile $sekolah;

    private PbdPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMPN 1 Uji PBD',
            'npsn' => '60726693',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Puse',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Sardam No. 1',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_pbd_rep',
            'role' => 'bendahara',
        ]);

        $this->kepalaSekolah = User::factory()->create([
            'username' => 'kepsek_pbd_rep',
            'role' => 'kepala_sekolah',
        ]);

        $this->plan = PbdPlan::create([
            'tahun_rapor' => 2026,
            'tahun_perencanaan' => 2027,
            'nama_satuan' => 'SMPN 1 Uji PBD',
            'npsn' => '60726693',
            'tanggal_update_rapor' => '25 Nov 2026',
            'sumber_dana_acuan' => 'BOSP Reguler',
            'target_pagu_anggaran' => 50000000,
            'status' => PbdPlan::STATUS_DRAFT,
        ]);
    }

    private function seedFullPrerequisites(): void
    {
        PbdRaporIndicator::create([
            'pbd_plan_id' => $this->plan->id,
            'kode_indikator' => 'A.1',
            'is_parent' => true,
            'nama_indikator' => 'Kemampuan Literasi',
            'capaian_label' => 'Sedang',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_SEDANG,
            'skor_sekarang' => '69,23%',
            'skor_sekarang_numeric' => 69.23,
            'skor_tahun_lalu' => '44,44%',
            'perubahan_skor_label' => 'Naik 24,79',
            'perubahan_arah' => 'naik',
            'urutan' => 1,
        ]);
        PbdRaporIndicator::create([
            'pbd_plan_id' => $this->plan->id,
            'kode_indikator' => 'A.1.1',
            'parent_kode' => 'A.1',
            'is_parent' => false,
            'nama_indikator' => 'Kompetensi Membaca Teks Informasi',
            'capaian_label' => 'Sedang',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_SEDANG,
            'skor_sekarang' => '58,39',
            'skor_sekarang_numeric' => 58.39,
            'perubahan_skor_label' => 'Naik 10,91',
            'perubahan_arah' => 'naik',
            'urutan' => 2,
        ]);
        PbdRaporIndicator::create([
            'pbd_plan_id' => $this->plan->id,
            'kode_indikator' => 'D.4',
            'is_parent' => true,
            'nama_indikator' => 'Iklim Keamanan Satuan Pendidikan',
            'capaian_label' => 'Kurang',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_KURANG,
            'skor_sekarang' => '48,50',
            'skor_sekarang_numeric' => 48.5,
            'skor_tahun_lalu' => '60,00',
            'perubahan_skor_label' => 'Turun 11,50',
            'perubahan_arah' => 'turun',
            'urutan' => 3,
        ]);

        $rec = PbdRaporRecommendation::create([
            'pbd_plan_id' => $this->plan->id,
            'sumber_sheet' => PbdRaporRecommendation::SHEET_PRIORITAS,
            'no_urut' => 1,
            'identifikasi_kode' => 'D.4',
            'identifikasi_nama' => 'Iklim Keamanan Satuan Pendidikan',
            'capaian_label' => 'Kurang',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_KURANG,
            'skor' => '48,50',
            'akar_masalah_l1' => 'D.4 Iklim Keamanan',
            'akar_masalah_l2' => 'D.4.8 Keamanan dari Kekerasan Seksual',
            'kegiatan_benahi' => 'Penguatan budaya sekolah aman dan kanal lapor.',
        ]);

        $rkjp1 = PbdRkjpItem::create([
            'pbd_plan_id' => $this->plan->id,
            'recommendation_id' => $rec->id,
            'kode_indikator' => 'A.1',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_SEDANG,
            'identifikasi' => 'A.1 Kemampuan Literasi',
            'akar_masalah' => 'A.1.1 Membaca Teks Informasi',
            'kegiatan_benahi' => 'Penguatan literasi dan perpustakaan',
            'penjelasan_implementasi' => 'Menambah buku bacaan bermutu dan jadwal baca rutin.',
            'butuh_biaya' => true,
            'urutan' => 1,
        ]);

        $rkjp2 = PbdRkjpItem::create([
            'pbd_plan_id' => $this->plan->id,
            'kode_indikator' => 'D.4',
            'capaian_level' => PbdRaporIndicator::CAPAIAN_KURANG,
            'identifikasi' => 'D.4 Iklim Keamanan',
            'akar_masalah' => 'D.4.8 Keamanan Murid',
            'kegiatan_benahi' => 'Pemeliharaan sarana dan prasarana keamanan',
            'penjelasan_implementasi' => 'Perbaikan ringan ruang kelas dan jamban sekolah.',
            'butuh_biaya' => true,
            'urutan' => 2,
        ]);

        PbdArkasItem::create([
            'pbd_plan_id' => $this->plan->id,
            'rkjp_item_id' => $rkjp1->id,
            'kegiatan_benahi' => 'Penguatan literasi dan perpustakaan',
            'penjelasan_implementasi' => 'Penyediaan buku teks dan nonteks.',
            'kegiatan_arkas' => 'Pengembangan perpustakaan',
            'uraian_kegiatan_arkas' => 'Buku Nonteks Bacaan Bermutu',
            'kode_rekening_ref' => '5.2.05.01.01.0006',
            'bulan_dianggarkan' => 'Jan, Jul',
            'jumlah' => 200,
            'satuan' => 'Eksemplar',
            'harga_satuan' => 50000,
            'total' => 10000000,
            'urutan' => 1,
        ]);

        PbdArkasItem::create([
            'pbd_plan_id' => $this->plan->id,
            'rkjp_item_id' => $rkjp2->id,
            'kegiatan_benahi' => 'Pemeliharaan sarana dan prasarana keamanan',
            'penjelasan_implementasi' => 'Perbaikan ruang kelas.',
            'kegiatan_arkas' => 'Pemeliharaan sarana dan prasarana',
            'uraian_kegiatan_arkas' => 'Perbaikan Ringan Ruang Kelas',
            'kode_rekening_ref' => '5.1.02.03.03.0001',
            'bulan_dianggarkan' => 'Feb–Apr',
            'jumlah' => 1,
            'satuan' => 'Paket',
            'harga_satuan' => 6000000,
            'total' => 6000000,
            'urutan' => 2,
        ]);

        PbdArkasItem::create([
            'pbd_plan_id' => $this->plan->id,
            'rkjp_item_id' => $rkjp1->id,
            'kegiatan_benahi' => 'Penguatan literasi dan perpustakaan',
            'penjelasan_implementasi' => 'Operasional layanan.',
            'kegiatan_arkas' => 'Langganan daya dan jasa',
            'uraian_kegiatan_arkas' => 'Langganan Listrik Sekolah',
            'kode_rekening_ref' => '5.1.02.02.01.0061',
            'bulan_dianggarkan' => 'Jan–Des',
            'jumlah' => 12,
            'satuan' => 'Bulan',
            'harga_satuan' => 250000,
            'total' => 3000000,
            'urutan' => 3,
        ]);
    }

    private function buildSyntheticDapodikFile(): UploadedFile
    {
        $spreadsheet = new Spreadsheet;

        // Sheet 1: Profil
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Profil SMPN 1 UJI');
        $rows1 = [
            1 => ['Profil Sekolah'],
            4 => ['1', 'Nama Sekolah', ':', 'SMP SATU ATAP BULU MINUNG BANGKIR'],
            5 => ['2*', 'NPSN', ':', '60726693'],
            6 => ['3*', 'Jenjang Pendidikan', ':', 'SMP'],
            7 => ['4*', 'Status Sekolah', ':', 'Negeri'],
            8 => ['5*', 'Alamat Sekolah', ':', 'JL. SARDAM NO. 1'],
            9 => ['', 'RT / RW', ':', '1', '/', '1'],
            10 => ['', 'Kode Pos', ':', '94554'],
            11 => ['', 'Kelurahan', ':', 'PUSE'],
            12 => ['', 'Kecamatan', ':', 'Kec. Dampal Selatan'],
            13 => ['', 'Kabupaten/Kota', ':', 'Kab. Tolitoli'],
            14 => ['', 'Provinsi', ':', 'Prov. Sulawesi Tengah'],
            16 => ['6*', 'Posisi Geografis', ':', '0.7612', '', '', 'Lintang'],
            17 => ['', '', '', '120.2541', '', '', 'Bujur'],
            43 => ['27*', 'Sumber Listrik', ':', 'PLN'],
            44 => ['28*', 'Total Daya Listrik (watt)', ':', '1300'],
            45 => ['29*', 'Akses Internet', ':', '-'],
            49 => ['31', 'Sumber air', ':', 'Sumur terlindungi'],
            56 => ['38', 'Jumlah tempat cuci tangan', ':', '0'],
            58 => ['40', 'Apakah sabun dan air mengalir pada tempat cuci tangan', ':', 'Ya'],
            70 => ['51', 'Ada kemitraan dengan pihak luar untuk sanitasi sekolah', ':', '', 'Ada, dengan pemerintah daerah'],
            72 => ['', '', '', '✓', 'Ada, dengan puskesmas'],
            74 => ['52', 'Jumlah jamban dapat digunakan', ':', 'Jamban laki-laki', '', 'Jamban perempuan', '', 'Jamban bersama'],
            75 => ['', '', '', '0', '', '0', '', '0'],
        ];
        foreach ($rows1 as $r => $cols) {
            foreach ($cols as $idx => $val) {
                $col = chr(ord('A') + $idx);
                $s1->setCellValue("{$col}{$r}", $val);
            }
        }

        // Sheet 2: PTK
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('PTK');
        $s2->setCellValue('A4', 'Tanggal Unduh: 2026-12-22 19:11:57');
        $s2->fromArray(['No', 'Nama', 'NUPTK', 'JK', 'Tempat Lahir', 'Tanggal Lahir', 'NIP', 'Status Kepegawaian', 'Jenis PTK', 'Keterangan'], null, 'A5');
        $s2->fromArray(['', '', '', '', '', '', '', '', '', 'Gelar Depan', 'Gelar Belakang', 'Jenjang', 'Jurusan/Prodi', 'Sertifikasi', 'TMT Kerja', 'Tugas Tambahan', 'Mengajar', 'Jam TT', 'JJM', 'Total JJM', 'Siswa', 'Kompetensi', 'NIK', 'Jabatan PTK'], null, 'A6');
        $s2->fromArray([1, 'EKO BAMBANG', '0456754', 'L', 'Malang', '1976-01-24', '197601242009041001', 'PNS', 'Kepala Sekolah', '', 'S.Pd.I', 'S1', 'PAI', 'PAI', '2004-01-01', 'Kepala Sekolah', '', 24, '', 24, '', 'PAI', '720401', 'Kepala Sekolah'], null, 'A7');
        $s2->fromArray([2, 'WARDI', '5534773', 'L', 'Tampiala', '1995-12-02', '199512022020121011', 'PNS', 'Guru', '', 'S.Pd', 'S1', 'Kimia', 'IPA', '2019-01-01', 'Bendahara BOS/BOP', 'IPA', 14, 15, 29, '', 'Kimia', '720402', 'Guru IPA'], null, 'A8');

        // Sheet 3: Peserta Didik
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('Peserta Didik');
        $s3->fromArray(['Laki-laki', 'Perempuan', 'Total'], null, 'A7');
        $s3->fromArray([22, 17, 39], null, 'A8');
        $s3->setCellValue('L6', '5. Jumlah Siswa Berdasarkan Tingkat Pendidikan');
        $s3->fromArray(['Tingkat Pendidikan', 'L', 'P', 'Total'], null, 'L7');
        $s3->fromArray(['Tingkat 8', 5, 3, 8], null, 'L8');
        $s3->fromArray(['Tingkat 7', 12, 10, 22], null, 'L9');
        $s3->fromArray(['Tingkat 9', 5, 4, 9], null, 'L10');
        $s3->fromArray(['Total', 22, 17, 39], null, 'L11');

        // Sheet 4: Rombongan Belajar (intentional mismatch on Tingkat 8: 10 vs 8)
        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('Rombongan Belajar');
        $s4->fromArray(['No', 'Nama Rombel', 'Tingkat Kelas', 'Jumlah Siswa', '', '', 'Wali Kelas', 'Kurikulum', 'Ruangan'], null, 'A6');
        $s4->fromArray(['', '', '', 'L', 'P', 'Total'], null, 'A7');
        $s4->fromArray([1, 'Kelas VII', 7, 12, 10, 22, 'Ritawati', 'Kurikulum SMP Merdeka', 'Ruang Kelas 7'], null, 'A8');
        $s4->fromArray([2, 'Kelas VIII', 8, 6, 4, 10, 'Nispa', 'Kurikulum SMP Merdeka', 'Ruang Kelas 8'], null, 'A9');
        $s4->fromArray([3, 'Kelas IX', 9, 5, 4, 9, 'Ramsah', 'Kurikulum SMP Merdeka', 'Ruang Kelas 9'], null, 'A10');

        // Sheet 5: Prasarana
        $s5 = $spreadsheet->createSheet();
        $s5->setTitle('Prasarana');
        $s5->fromArray(['No', 'Nama Prasarana', 'Keterangan', 'Panjang', 'Lebar', 'Status'], null, 'A6');
        $s5->fromArray([1, 'Ruang Kelas 7', '', 9.5, 7.1, ''], null, 'A8');
        $s5->fromArray([2, 'WC SISWA', '', 1.5, 1.31, ''], null, 'A9');

        // Sheet 6: Sarana
        $s6 = $spreadsheet->createSheet();
        $s6->setTitle('Sarana');
        $s6->fromArray(['No', 'Jenis Sarana', 'Letak', 'Kepemilikan', 'Spesifikasi', 'Jumlah', 'Laik', 'Tidak Laik'], null, 'A6');
        $s6->fromArray([1, 'Laptop', 'RUANG GURU', 'Milik', 'Campuran', 15, 14, 1], null, 'A7');
        $s6->fromArray([2, 'Printer', 'RUANG ADMIN', 'Milik', 'Canon', 2, 1, 1], null, 'A8');

        // Sheet 7: Blockgrant
        $s7 = $spreadsheet->createSheet();
        $s7->setTitle('Blockgrant');
        $s7->fromArray(['No', 'Tahun', 'Jenis Bantuan', 'Sumber Bantuan', 'Besar Bantuan', 'Dana Pendamping', 'Peruntukan Dana'], null, 'A6');
        $s7->fromArray([1, 2020, 'Bantuan TIK', 'Direktorat PSMP', 0, 0, '15 Unit Komputer'], null, 'A7');

        $tmpPath = tempnam(sys_get_temp_dir(), 'dapodik_test_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);

        return new UploadedFile(
            $tmpPath,
            'profil_dapodik.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_upload_dapodik_parses_all_sheets_and_detects_validation_anomalies(): void
    {
        $file = $this->buildSyntheticDapodikFile();

        $res = $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.dapodik.upload', $this->plan->id), [
                'file' => $file,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pairing_summary.source', 'dapodik')
            ->assertJsonPath('pairing_summary.counts.ptk', 2)
            ->assertJsonPath('pairing_summary.counts.murid', 39)
            ->assertJsonPath('pairing_summary.counts.rombel', 3)
            ->assertJsonPath('pairing_summary.counts.prasarana', 2)
            ->assertJsonPath('pairing_summary.counts.sarana_tidak_laik', 2);

        $notes = implode(' | ', $res->json('pairing_summary.validation_notes'));
        $this->assertStringContainsString('Tingkat 8', $notes);
        $this->assertStringContainsString('jamban bernilai 0', $notes);
        $this->assertStringContainsString('cuci tangan tercatat 0', $notes);
        $this->assertStringContainsString('Akses internet sekolah belum tercatat', $notes);
        $this->assertStringContainsString('laptop', strtolower($notes));
        $this->assertStringContainsString('tenaga administrasi', $notes);

        $this->plan->refresh();
        $this->assertSame('2026-12-22 19:11:57', $this->plan->dapodik_downloaded_at);
        $this->assertNotEmpty($this->plan->dapodik_profile_json['blockgrants']);

        // Deleting Dapodik reverts to sikas_fallback
        $this->actingAs($this->bendahara)
            ->deleteJson(route('pbd-arkas.dapodik.destroy', $this->plan->id))
            ->assertOk()
            ->assertJsonPath('pairing_summary.source', 'sikas_fallback');
    }

    public function test_prerequisite_gate_blocks_generate_and_export_without_rkjp_or_arkas(): void
    {
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'docx']))
            ->assertStatus(422);
    }

    public function test_template_generation_pairing_ai_section_update_and_final_lock(): void
    {
        $this->seedFullPrerequisites();

        // Generate all sections with Template Sistem
        $genRes = $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('report.generation_mode', PbdReport::MODE_TEMPLATE);

        $report = PbdReport::where('pbd_plan_id', $this->plan->id)->firstOrFail();
        $this->assertArrayHasKey('intro_analysis', $report->sections_json);
        $this->assertArrayHasKey('rkjm', $report->sections_json);
        $this->assertArrayHasKey('rkt_programs', $report->sections_json);
        $this->assertArrayHasKey('monev_closing', $report->sections_json);

        // Verify UI summary math (Buku 10jt / 19jt = 52.6%, Sarpras 6jt / 19jt = 31.6%, cash sum = 19jt)
        $indexRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.index', ['plan_id' => $this->plan->id]))
            ->assertOk();
        $summary = $indexRes->viewData('page')['props']['reportPairingSummary'];
        $this->assertEquals(19000000.0, (float) $summary['grand_total']);
        $this->assertEquals(19000000.0, round(array_sum($summary['monthly_cash']), 2));
        $this->assertSame('Memenuhi', $summary['uji_batas_komponen'][0]['hasil']);
        $this->assertSame('Melebihi Batas', $summary['uji_batas_komponen'][1]['hasil']);

        // AI unconfigured returns 403 NO_API_KEY
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-ai-section', $this->plan->id), [
                'section_key' => 'rkjm',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_type', 'NO_API_KEY');

        // Mock AI configured using real deepseek_api_key on a user + AiLlmService response for single section 'rkjm'
        $bendaharaWithKey = User::factory()->create([
            'username' => 'bendahara_pbd_ai',
            'role' => 'bendahara',
            'deepseek_api_key' => 'sk-test-pbd-report',
        ]);

        Http::fake([
            'api.deepseek.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'visi' => 'Visi AI Khusus SMPN 1 Uji PBD',
                                'misi' => ['Misi AI 1', 'Misi AI 2'],
                                'arah_anggaran' => 'Arahan anggaran berbasis data.',
                            ]),
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
            ], 200),
        ]);

        // Save custom manual edit in intro_analysis first
        $editedIntro = $report->sections_json['intro_analysis'];
        $editedIntro['kata_pengantar'] = ['Paragraf manual kustom.'];
        $this->actingAs($bendaharaWithKey)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'pengawas_nama' => 'Dr. Pengawas Uji',
                'pengawas_nip' => '196501011990011001',
                'sections_json' => ['intro_analysis' => $editedIntro],
            ])
            ->assertOk();

        // Run AI only for 'rkjm' -> must keep intro_analysis manual edit intact
        $this->actingAs($bendaharaWithKey)
            ->postJson(route('pbd-arkas.report.generate-ai-section', $this->plan->id), [
                'section_key' => 'rkjm',
            ])
            ->assertOk()
            ->assertJsonPath('report.generation_mode', PbdReport::MODE_HYBRID)
            ->assertJsonPath('report.sections_json.rkjm.visi', 'Visi AI Khusus SMPN 1 Uji PBD')
            ->assertJsonPath('report.sections_json.intro_analysis.kata_pengantar.0', 'Paragraf manual kustom.');

        // Lock plan as final -> write blocked (422), export allowed
        $this->plan->update(['status' => PbdPlan::STATUS_FINAL]);
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertStatus(422);
        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), ['pengawas_nama' => 'Blocked'])
            ->assertStatus(422);
    }

    public function test_export_docx_and_pdf_for_all_three_doc_types_and_rbac(): void
    {
        $this->seedFullPrerequisites();
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        // Export DOCX for PBD (with only lampiran 3 & 6), RKJM, and RKTS
        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            $url = route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'docx']);
            if ($docType === 'pbd') {
                $url .= '?lampiran=3,6';
            }

            $response = $this->actingAs($this->kepalaSekolah)->get($url)->assertOk();
            $filePath = $response->getFile()->getPathname();
            $this->assertFileExists($filePath);

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($filePath) === true);
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            @unlink($filePath);

            $this->assertIsString($xml);
            $this->assertStringContainsString('SMPN 1 UJI PBD', $xml);
            if ($docType === 'pbd') {
                $this->assertStringContainsString('LAMPIRAN 3', $xml);
                $this->assertStringContainsString('LAMPIRAN 6', $xml);
                $this->assertStringNotContainsString('LAMPIRAN 1', $xml);
            }
        }

        // Export PDF for PBD, RKJM, RKTS (mock DomPDF output)
        $fakePdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $fakePdf->shouldReceive('setPaper')->times(3)->andReturnSelf();
        $fakePdf->shouldReceive('setOption')->times(9)->andReturnSelf();
        $fakePdf->shouldReceive('output')->times(3)->andReturn('%PDF-1.4 fake');

        $capturedHtml = [];
        Pdf::shouldReceive('loadView')
            ->times(3)
            ->andReturnUsing(function (string $view, array $data) use (&$capturedHtml, $fakePdf) {
                $capturedHtml[$view] = view($view, $data)->render();

                return $fakePdf;
            });

        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            $this->actingAs($this->bendahara)
                ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'pdf']))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }

        $this->assertStringContainsString('BERBASIS DATA (PBD)', $capturedHtml['pbd.reports.pbd_pdf']);
        $this->assertStringContainsString('JANGKA MENENGAH (RKJM)', $capturedHtml['pbd.reports.rkjm_pdf']);
        $this->assertStringContainsString('RENCANA KERJA TAHUNAN SEKOLAH', $capturedHtml['pbd.reports.rkts_pdf']);

        // RBAC: custom read-only role gets 403 on write, 200 on export
        Role::create([
            'name' => 'Peninjau PBD',
            'slug' => 'peninjau_pbd',
            'description' => 'Read-only PBD report reviewer',
            'is_system' => false,
            'permissions' => [
                'modules' => ['pbd_arkas' => PermissionCatalog::LEVEL_READ],
                'abilities' => [],
            ],
        ]);
        $viewer = User::factory()->create([
            'username' => 'viewer_pbd',
            'role' => 'peninjau_pbd',
        ]);

        $this->actingAs($viewer)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertStatus(403);

        $this->actingAs($viewer)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), ['pengawas_nama' => 'X'])
            ->assertStatus(403);
    }

    public function test_interactive_cover_upload_arial_narrow_docx_pdf_and_lock_rbac(): void
    {
        $this->seedFullPrerequisites();
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        // Build minimal valid 1x1 PNG
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $coverPng = UploadedFile::fake()->createWithContent('cover_pbd.png', $pngBytes);
        $photoPng = UploadedFile::fake()->createWithContent('foto_sekolah.png', $pngBytes);

        // Save cover config & upload custom photo + rendered cover PNG
        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'cover_mode' => PbdReport::COVER_MODE_INTERACTIVE,
                'cover_config_json' => [
                    'layout' => 'bosp_wave',
                    'palette' => 'royal_bosp',
                    'use_kop_surat_pengesahan' => true,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('report.cover_mode', 'interactive');

        $photoRes = $this->actingAs($this->bendahara)
            ->post(route('pbd-arkas.report.cover-photo.upload', $this->plan->id), [
                'photo' => $photoPng,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $photoRes->json('photo_data_uri'));

        $this->actingAs($this->bendahara)
            ->post(route('pbd-arkas.report.cover-image', ['plan' => $this->plan->id, 'docType' => 'pbd']), [
                'image' => $coverPng,
            ])
            ->assertOk()
            ->assertJsonPath('doc_type', 'pbd');

        // Verify interactive DOCX embeds PNG in word/media/ and uses Arial Narrow
        $docxRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'docx']))
            ->assertOk();
        $docxPath = $docxRes->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($docxPath) === true);
        $stylesXml = (string) $zip->getFromName('word/styles.xml');
        $hasMediaImage = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with((string) $zip->getNameIndex($i), 'word/media/')) {
                $hasMediaImage = true;
                break;
            }
        }
        $zip->close();
        @unlink($docxPath);
        $this->assertTrue($hasMediaImage);
        $this->assertStringContainsString('Arial Narrow', $stylesXml);

        // Verify REAL DomPDF render compiles Arial Narrow + cover-page-bleed cleanly (no mock!)
        $pdfRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());

        // Switch to classic cover mode -> DOCX has no cover media from cover_images_json, PDF renders classic frame
        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'cover_mode' => PbdReport::COVER_MODE_CLASSIC,
            ])
            ->assertOk()
            ->assertJsonPath('report.cover_mode', 'classic');

        $fakePdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $fakePdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $fakePdf->shouldReceive('setOption')->times(3)->andReturnSelf();
        $fakePdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 fake');
        $classicHtml = '';
        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(function (string $view, array $data) use (&$classicHtml, $fakePdf) {
                $classicHtml = view($view, $data)->render();

                return $fakePdf;
            });

        $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'rkts', 'format' => 'pdf']))
            ->assertOk();
        $this->assertStringContainsString('Arial Narrow', $classicHtml);
        $this->assertStringContainsString('cover-classic', $classicHtml);

        // Delete custom photo
        $this->actingAs($this->bendahara)
            ->deleteJson(route('pbd-arkas.report.cover-photo.delete', $this->plan->id))
            ->assertOk();

        // Final lock blocks cover upload (422)
        $this->plan->update(['status' => PbdPlan::STATUS_FINAL]);
        $this->actingAs($this->bendahara)
            ->post(route('pbd-arkas.report.cover-image', ['plan' => $this->plan->id, 'docType' => 'rkjm']), [
                'image' => UploadedFile::fake()->createWithContent('cover_rkjm.png', $pngBytes),
            ])
            ->assertStatus(422);

        // RBAC read-only user blocked from cover upload (403)
        Role::create([
            'name' => 'Peninjau Cover',
            'slug' => 'peninjau_cover',
            'description' => 'Read-only cover reviewer',
            'is_system' => false,
            'permissions' => [
                'modules' => ['pbd_arkas' => PermissionCatalog::LEVEL_READ],
                'abilities' => [],
            ],
        ]);
        $viewer = User::factory()->create(['username' => 'viewer_cover', 'role' => 'peninjau_cover']);
        $this->actingAs($viewer)
            ->post(route('pbd-arkas.report.cover-image', ['plan' => $this->plan->id, 'docType' => 'rkts']), [
                'image' => UploadedFile::fake()->createWithContent('cover_rkts.png', $pngBytes),
            ])
            ->assertStatus(403);
    }

    public function test_docx_xml_validity_with_special_chars_and_pdf_cover_page_one_alignment(): void
    {
        $this->seedFullPrerequisites();
        $this->sekolah->update([
            'nama_sekolah' => 'SMPN 1 & Uji <PBD>',
        ]);
        PbdRkjpItem::where('pbd_plan_id', $this->plan->id)->first()?->update([
            'kegiatan_benahi' => 'Penguatan literasi & numerasi <prioritas>',
        ]);
        PbdArkasItem::where('pbd_plan_id', $this->plan->id)->first()?->update([
            'uraian_kegiatan_arkas' => 'Buku Nonteks & Referensi "Bermutu" <2027>',
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            $this->actingAs($this->bendahara)
                ->post(route('pbd-arkas.report.cover-image', ['plan' => $this->plan->id, 'docType' => $docType]), [
                    'image' => UploadedFile::fake()->createWithContent("cover_{$docType}.png", $pngBytes),
                ])
                ->assertOk();
        }

        // Verify ALL .xml and .rels files in interactive DOCX exports (pbd, rkjm, rkts)
        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            $this->assertValidDocxExport($docType, true);
        }

        // Also verify classic cover mode DOCX export
        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'cover_mode' => PbdReport::COVER_MODE_CLASSIC,
            ])
            ->assertOk();
        $this->assertValidDocxExport('pbd', false);

        // Switch back to interactive mode and verify real PDF cover alignment on Page 1
        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'cover_mode' => PbdReport::COVER_MODE_INTERACTIVE,
            ])
            ->assertOk();

        $pdfRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $pdfBytes = (string) $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        $this->assertGreaterThan(0, preg_match_all('/\/Contents\s+(\d+)\s+0\s+R/', $pdfBytes, $contentMatches));
        $this->assertGreaterThanOrEqual(2, count($contentMatches[1]));

        $page1Stream = $this->extractPdfStream($pdfBytes, (int) $contentMatches[1][0]);
        $page2Stream = $this->extractPdfStream($pdfBytes, (int) $contentMatches[1][1]);

        $this->assertMatchesRegularExpression(
            '/([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+cm\s+\/I\d+\s+Do/',
            $page1Stream,
            'Page 1 must contain the full-bleed cover image.'
        );
        preg_match(
            '/([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+cm\s+\/I\d+\s+Do/',
            $page1Stream,
            $imgDraw
        );
        $this->assertEqualsWithDelta(595.28, (float) $imgDraw[1], 1.5);
        $this->assertEqualsWithDelta(841.89, (float) $imgDraw[4], 1.5);
        $this->assertEqualsWithDelta(0.0, (float) $imgDraw[5], 2.0);
        $this->assertEqualsWithDelta(0.0, (float) $imgDraw[6], 2.0);

        $imgPos = strpos($page1Stream, $imgDraw[0]);
        $headerPos = strpos($page1Stream, 'Laporan PBD');
        $this->assertNotFalse($imgPos);
        if ($headerPos !== false) {
            $this->assertGreaterThan(
                $headerPos,
                $imgPos,
                'Cover image on Page 1 must be painted after the running header so it occludes it.'
            );
        }

        $this->assertTrue(
            str_contains($page2Stream, ' Tj') || str_contains($page2Stream, ' TJ'),
            'Page 2 must contain text (Lembar Pengesahan), not a blank overflow page.'
        );
    }

    private function assertValidDocxExport(string $docType, bool $expectBehindCover): void
    {
        $docxRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'docx']))
            ->assertOk();
        $docxPath = $docxRes->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($docxPath) === true);

        $prevErrors = libxml_use_internal_errors(true);
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (! preg_match('/\.(xml|rels)$/i', $name)) {
                    continue;
                }
                $xml = (string) $zip->getFromIndex($i);
                libxml_clear_errors();
                $dom = new \DOMDocument;
                $loaded = $dom->loadXML($xml);
                $errors = array_map(static fn ($e) => trim($e->message), libxml_get_errors());
                $this->assertTrue($loaded, "Invalid XML in {$docType}:{$name}: ".implode('; ', $errors));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }

        $docXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($docxPath);

        $this->assertStringContainsString('&amp;', $docXml);
        $this->assertDoesNotMatchRegularExpression('/<w:pgSz[^>]*\.\d+/', $docXml);
        if ($expectBehindCover) {
            $this->assertStringContainsString('position:absolute', $docXml);
            $this->assertStringContainsString('z-index:-2147483647', $docXml);
        }
    }

    public function test_classic_cover_pdf_borders_fit_symmetrically_within_a4_margins(): void
    {
        $this->seedFullPrerequisites();
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        $this->actingAs($this->bendahara)
            ->patchJson(route('pbd-arkas.report.update', $this->plan->id), [
                'cover_mode' => PbdReport::COVER_MODE_CLASSIC,
            ])
            ->assertOk();

        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            $pdfRes = $this->actingAs($this->bendahara)
                ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'pdf']))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $pdfBytes = (string) $pdfRes->getContent();
            $this->assertStringStartsWith('%PDF-', $pdfBytes);

            $this->assertGreaterThan(0, preg_match_all('/\/Contents\s+(\d+)\s+0\s+R/', $pdfBytes, $contentMatches));
            $this->assertGreaterThanOrEqual(2, count($contentMatches[1]), "{$docType} must have at least 2 pages.");

            $page1Stream = $this->extractPdfStream($pdfBytes, (int) $contentMatches[1][0]);
            $page2Stream = $this->extractPdfStream($pdfBytes, (int) $contentMatches[1][1]);

            $navyBox = $this->extractBorderBoundingBox($page1Stream, 0.059, 0.161, 0.290, 2.0);
            $goldBox = $this->extractBorderBoundingBox($page1Stream, 0.851, 0.608, 0.149, 0.6);

            $this->assertNotNull($navyBox, "{$docType}: navy outer border (#0F294A) not found on Page 1.");
            $this->assertNotNull($goldBox, "{$docType}: gold inner border (#D99B26) not found on Page 1.");

            // Outer navy frame stays strictly within A4 margins (approx 15mm ≈ 42.5pt)
            $this->assertGreaterThanOrEqual(35.0, $navyBox['minX'], "{$docType}: navy left border too close to edge.");
            $this->assertLessThanOrEqual(560.0, $navyBox['maxX'], "{$docType}: navy right border overflows A4.");
            $this->assertGreaterThanOrEqual(35.0, $navyBox['minY'], "{$docType}: navy bottom border too close to edge.");
            $this->assertLessThanOrEqual(807.0, $navyBox['maxY'], "{$docType}: navy top border overflows A4.");

            // Inner gold frame sits strictly inside outer navy frame on all 4 sides
            $this->assertGreaterThan($navyBox['minX'], $goldBox['minX'], "{$docType}: gold left must be inside navy left.");
            $this->assertLessThan($navyBox['maxX'], $goldBox['maxX'], "{$docType}: gold right must be inside navy right.");
            $this->assertGreaterThan($navyBox['minY'], $goldBox['minY'], "{$docType}: gold bottom must be inside navy bottom.");
            $this->assertLessThan($navyBox['maxY'], $goldBox['maxY'], "{$docType}: gold top must be inside navy top.");

            $this->assertTrue(
                str_contains($page2Stream, ' Tj') || str_contains($page2Stream, ' TJ'),
                "{$docType}: Page 2 must contain text (Lembar Pengesahan)."
            );
        }
    }

    /**
     * Parse PDF stroke color blocks to find bounding box of a border matching RGB + min line width.
     *
     * @return array{minX: float, maxX: float, minY: float, maxY: float}|null
     */
    private function extractBorderBoundingBox(string $stream, float $r, float $g, float $b, float $minWidth): ?array
    {
        $xs = [];
        $ys = [];
        $currentStroke = null;
        $currentWidth = 0.0;

        foreach (preg_split('/\r?\n/', $stream) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^([0-9.]+)\s+w\b/', $line, $m)) {
                $currentWidth = (float) $m[1];
            } elseif (preg_match('/^([0-9.]+)\s+([0-9.]+)\s+([0-9.]+)\s+RG$/', $line, $m)) {
                $currentStroke = [(float) $m[1], (float) $m[2], (float) $m[3]];
            } elseif ($currentStroke !== null && $currentWidth >= $minWidth
                && abs($currentStroke[0] - $r) < 0.02
                && abs($currentStroke[1] - $g) < 0.02
                && abs($currentStroke[2] - $b) < 0.02) {
                if (preg_match('/^([0-9.-]+)\s+([0-9.-]+)\s+[ml]$/', $line, $m)) {
                    $xs[] = (float) $m[1];
                    $ys[] = (float) $m[2];
                } elseif (preg_match('/^([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+([0-9.-]+)\s+re(?:\s+S)?$/', $line, $m)) {
                    $x = (float) $m[1];
                    $y = (float) $m[2];
                    $xs[] = $x;
                    $xs[] = $x + (float) $m[3];
                    $ys[] = $y;
                    $ys[] = $y + (float) $m[4];
                }
            }
        }

        if ($xs === [] || $ys === []) {
            return null;
        }

        return [
            'minX' => min($xs),
            'maxX' => max($xs),
            'minY' => min($ys),
            'maxY' => max($ys),
        ];
    }

    public function test_formal_daftar_isi_dot_leaders_and_exact_page_numbers_in_pdf_and_docx(): void
    {
        $this->seedFullPrerequisites();
        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        foreach (['pbd', 'rkjm', 'rkts'] as $docType) {
            // 1. Verify REAL PDF formal Daftar Isi + Roman/Arabic footer numbering
            $pdfRes = $this->actingAs($this->bendahara)
                ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'pdf']))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $pdfBytes = (string) $pdfRes->getContent();
            $this->assertStringStartsWith('%PDF-', $pdfBytes);

            $this->assertGreaterThan(0, preg_match_all('/\/Contents\s+(\d+)\s+0\s+R/', $pdfBytes, $cm));
            $this->assertGreaterThanOrEqual(5, count($cm[1]), "{$docType} must have Cover, Pengesahan, Kata Pengantar, Daftar Isi, and BAB I+.");

            $page2 = $this->extractPdfStream($pdfBytes, (int) $cm[1][1]); // Pengesahan (i)
            $page3 = $this->extractPdfStream($pdfBytes, (int) $cm[1][2]); // Kata Pengantar (ii)
            $page4 = $this->extractPdfStream($pdfBytes, (int) $cm[1][3]); // Daftar Isi (iii)
            $page5 = $this->extractPdfStream($pdfBytes, (int) $cm[1][4]); // BAB I (1) or Daftar Isi p.2

            $this->assertStringContainsString('Halaman i', $page2, "{$docType}: Pengesahan footer must be 'Halaman i'.");
            $this->assertStringContainsString('Halaman ii', $page3, "{$docType}: Kata Pengantar footer must be 'Halaman ii'.");
            $this->assertStringContainsString('Halaman iii', $page4, "{$docType}: Daftar Isi footer must be 'Halaman iii'.");

            $daftarIsiText = $this->extractPdfText($page4);
            // If Daftar Isi spilled to page 5, append it
            if (str_contains($page5, 'DAFTAR') || ! str_contains($daftarIsiText, 'BAB VI')) {
                $daftarIsiText .= ' '.$this->extractPdfText($page5);
                $bab1Stream = $this->extractPdfStream($pdfBytes, (int) $cm[1][5]);
                $this->assertStringContainsString('Halaman 1', $bab1Stream, "{$docType}: BAB I footer must restart at 'Halaman 1'.");
            } else {
                $this->assertStringContainsString('Halaman 1', $page5, "{$docType}: BAB I footer must restart at 'Halaman 1'.");
            }

            $this->assertStringContainsString('DAFTAR ISI', $daftarIsiText);
            $this->assertStringContainsString('LEMBAR PENGESAHAN', $daftarIsiText);
            $this->assertStringContainsString('KATA PENGANTAR', $daftarIsiText);
            $this->assertStringContainsString('BAB I', $daftarIsiText);
            $this->assertStringContainsString('A. Latar Belakang', $daftarIsiText);
            $this->assertStringContainsString('F. Profil Singkat Satuan Pendidikan', $daftarIsiText);
            $this->assertStringContainsString('BAB VI', $daftarIsiText);
            $this->assertStringNotContainsString('99', $daftarIsiText, "{$docType}: Daftar Isi must not contain unresolved '99' placeholder.");

            // Verify exact row alignment & right-aligned page numbers & no leading dots on Level-2 rows
            $this->assertTocRowAligned($page4, 'LEMBAR PENGESAHAN', 'i', $docType);
            $this->assertTocRowAligned($page4, 'BAB I', '1', $docType);
            $subRow = $this->assertTocRowAligned($page4, 'A. Latar Belakang', '1', $docType);
            $dotStart = $this->findDotLineStartXNearY($page4, $subRow['y']);
            $this->assertNotNull($dotStart, "{$docType}: dot leader line not found for 'A. Latar Belakang'.");
            $this->assertGreaterThanOrEqual(
                $subRow['x'] - 2.0,
                $dotStart,
                "{$docType}: dot leader for indented sub-BAB must not start before the label."
            );

            // 2. Verify DOCX native TOC with dot leaders and updateFields
            $docxRes = $this->actingAs($this->bendahara)
                ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => $docType, 'format' => 'docx']))
                ->assertOk();
            $docxPath = $docxRes->getFile()->getPathname();

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($docxPath) === true);

            $prevErrors = libxml_use_internal_errors(true);
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (! preg_match('/\.(xml|rels)$/i', $name)) {
                        continue;
                    }
                    $xml = (string) $zip->getFromIndex($i);
                    libxml_clear_errors();
                    $dom = new \DOMDocument;
                    $loaded = $dom->loadXML($xml);
                    $errors = array_map(static fn ($e) => trim($e->message), libxml_get_errors());
                    $this->assertTrue($loaded, "Invalid XML in {$docType}:{$name}: ".implode('; ', $errors));
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($prevErrors);
            }

            $settingsXml = (string) $zip->getFromName('word/settings.xml');
            $docXml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            @unlink($docxPath);

            $this->assertStringContainsString('<w:updateFields w:val="true"/>', $settingsXml);
            $this->assertStringContainsString('TOC \o 1-2 \h \z \u', $docXml);
            $this->assertStringContainsString('<w:tab w:val="right" w:leader="dot" w:pos="9350"/>', $docXml);
            $this->assertStringContainsString('<w:ind w:left="360"/>', $docXml);
            $this->assertStringContainsString('Heading1', $docXml);
            $this->assertStringContainsString('Heading2', $docXml);
            $this->assertStringContainsString('BAB I – PENDAHULUAN', $docXml);
            $this->assertStringContainsString('A. Latar Belakang', $docXml);
        }
    }

    /**
     * @return array{x: float, y: float}
     */
    private function assertTocRowAligned(string $stream, string $labelPrefix, string $expectedPage, string $docType): array
    {
        $items = [];
        foreach (preg_split('/\r?\n/', $stream) ?: [] as $line) {
            if (preg_match('/BT\s+([0-9.-]+)\s+([0-9.-]+)\s+Td\s+(?:[0-9.-]+\s+Tc\s+)?\/F\d+\s+[0-9.-]+\s+Tf\s+\[\(([^)]*)\)\]\s+TJ/', $line, $m)) {
                $items[] = [
                    'x' => (float) $m[1],
                    'y' => (float) $m[2],
                    'text' => trim($m[3]),
                ];
            }
        }

        $labelItem = null;
        foreach ($items as $item) {
            if (str_starts_with($item['text'], $labelPrefix)) {
                $labelItem = $item;
                break;
            }
        }
        $this->assertNotNull($labelItem, "{$docType}: TOC label '{$labelPrefix}' not found on Daftar Isi page.");

        $pageItem = null;
        foreach ($items as $item) {
            if ($item['text'] === $expectedPage && $item['x'] >= 500.0 && abs($item['y'] - $labelItem['y']) <= 4.0) {
                $pageItem = $item;
                break;
            }
        }
        $this->assertNotNull(
            $pageItem,
            "{$docType}: page number '{$expectedPage}' for '{$labelPrefix}' (y={$labelItem['y']}) must sit on the same row and be right-aligned (x>=500)."
        );
        $this->assertLessThanOrEqual(545.0, $pageItem['x']);

        return ['x' => $labelItem['x'], 'y' => $labelItem['y']];
    }

    private function findDotLineStartXNearY(string $stream, float $targetY): ?float
    {
        $lines = preg_split('/\r?\n/', $stream) ?: [];
        foreach ($lines as $idx => $line) {
            if (str_contains($line, '[ 0 ') && str_contains($line, '] 0 d') && isset($lines[$idx + 1])) {
                if (preg_match('/^([0-9.-]+)\s+([0-9.-]+)\s+m\s+[0-9.-]+\s+[0-9.-]+\s+l\s+S$/', trim($lines[$idx + 1]), $m)) {
                    if (abs((float) $m[2] - $targetY) <= 6.0) {
                        return (float) $m[1];
                    }
                }
            }
        }

        return null;
    }

    public function test_pengesahan_and_ttd_dates_render_formatted_in_pdf_and_docx(): void
    {
        $this->seedFullPrerequisites();
        $this->plan->update([
            'tanggal_pengesahan' => '2026-12-23',
            'tempat_pengesahan' => 'Dampal Selatan',
            'mengetahui_jabatan' => 'Ketua Komite Sekolah',
            'mengetahui_nama' => 'Sapri Hi Sabe',
            'mengesahkan_nama' => 'Dra. Masitah Abdullah',
            'mengesahkan_nip' => '196909172007012017',
            'mengesahkan_jenis_nip' => 'NIP',
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('pbd-arkas.report.generate-template', $this->plan->id))
            ->assertOk();

        // DOCX with tanggal_pengesahan filled
        $docxRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'docx']))
            ->assertOk();
        $docxPath = $docxRes->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($docxPath) === true);
        $docXml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($docxPath);

        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($docXml));
        $this->assertStringContainsString('Ditetapkan di Dampal Selatan pada tanggal 23 Desember 2026', $docXml);
        $this->assertStringContainsString('Dampal Selatan, 23 Desember 2026', $docXml);
        $this->assertStringContainsString('Pada hari ini, Rabu tanggal 23 bulan Desember tahun 2026', $docXml);
        $this->assertStringContainsString('Sapri Hi Sabe', $docXml);
        $this->assertStringNotContainsString('20....', $docXml);

        // PDF with tanggal_pengesahan filled
        $pdfRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $pdfBytes = (string) $pdfRes->getContent();
        $this->assertGreaterThan(0, preg_match_all('/\/Contents\s+(\d+)\s+0\s+R/', $pdfBytes, $cm));

        $page2Text = $this->extractPdfText($this->extractPdfStream($pdfBytes, (int) $cm[1][1]));
        $page3Text = $this->extractPdfText($this->extractPdfStream($pdfBytes, (int) $cm[1][2]));
        $lastPageText = $this->extractPdfText($this->extractPdfStream($pdfBytes, (int) $cm[1][count($cm[1]) - 1]));

        $this->assertStringContainsString('23 Desember 2026', $page2Text);
        $this->assertStringNotContainsString('20....', $page2Text);
        $this->assertStringContainsString('Dampal Selatan, 23 Desember 2026', $page3Text);
        $this->assertStringNotContainsString('20....', $page3Text);
        $this->assertStringContainsString('Rabu tanggal 23 bulan Desember tahun 2026', $lastPageText);
        $this->assertStringContainsString('Sapri Hi Sabe', $lastPageText);

        // Fallback when tanggal_pengesahan is null
        $this->plan->update(['tanggal_pengesahan' => null]);
        $docxNullRes = $this->actingAs($this->bendahara)
            ->get(route('pbd-arkas.report.export', ['plan' => $this->plan->id, 'docType' => 'pbd', 'format' => 'docx']))
            ->assertOk();
        $docxNullPath = $docxNullRes->getFile()->getPathname();
        $zip2 = new ZipArchive;
        $this->assertTrue($zip2->open($docxNullPath) === true);
        $docNullXml = (string) $zip2->getFromName('word/document.xml');
        $zip2->close();
        @unlink($docxNullPath);

        $this->assertStringContainsString('20....', $docNullXml);
    }

    private function extractPdfText(string $stream): string
    {
        preg_match_all('/\(([^)]*)\)/', $stream, $matches);
        $raw = implode(' ', $matches[1] ?? []);

        return str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $raw);
    }

    private function extractPdfStream(string $pdfBytes, int $objId): string
    {
        $matched = preg_match('/\b'.$objId.'\s+0\s+obj\b.*?stream\r?\n(.*?)\r?\nendstream/s', $pdfBytes, $sm);
        $this->assertSame(1, $matched, "Could not locate PDF stream for object {$objId}.");
        $raw = @gzuncompress($sm[1]);

        return $raw === false ? $sm[1] : $raw;
    }
}
