<?php

namespace Tests\Feature;

use App\Models\SekolahProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SekolahKopModeTest extends TestCase
{
    use RefreshDatabase;

    private function seedSekolah(): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Negeri 1 Kop Test',
            'npsn' => '70009788',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 8',
        ]);

        return compact('bendahara', 'sekolah');
    }

    private function fakePng(string $name): UploadedFile
    {
        // Minimal valid 1x1 PNG binary
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('kop_').'_'.$name;
        file_put_contents($tmpPath, $png);

        return new UploadedFile($tmpPath, $name, 'image/png', null, true);
    }

    public function test_upload_and_builder_kop_are_stored_separately_and_switchable_losslessly(): void
    {
        Storage::fake('public');
        $ctx = $this->seedSekolah();
        $this->actingAs($ctx['bendahara']);

        // 1. Upload Gambar Kop Sekolah
        $uploadFile = $this->fakePng('kop_upload.png');
        $this->post(route('sekolah-profile.upload-kop', $ctx['sekolah']->id), [
            'kop_surat' => $uploadFile,
        ])->assertRedirect();

        $sekolah = $ctx['sekolah']->fresh();
        $this->assertSame('upload', $sekolah->kop_jenis);
        $this->assertNotEmpty($sekolah->kop_surat_upload);
        $this->assertSame($sekolah->kop_surat_upload, $sekolah->kop_surat);
        $uploadedPath = $sekolah->kop_surat_upload;
        Storage::disk('public')->assertExists($uploadedPath);

        // 2. Simpan Kop Surat Builder — tidak boleh menghapus kop_surat_upload!
        $builderFile = $this->fakePng('kop_builder.png');
        $this->post(route('sekolah-profile.save-builder-kop', $sekolah->id), [
            'generated_kop' => $builderFile,
            'kop_mode' => '2_logo',
            'kop_border' => 'double',
            'kop_teks_html' => '<p><strong>PEMERINTAH KABUPATEN TOLITOLI</strong></p><p>SMP NEGERI 1 KOP TEST</p>',
            'kop_dokumen' => json_encode([
                'bku_bkp_bank' => true,
                'pelengkap_bast' => true,
                'pelengkap_surat_pesanan' => true,
                'bku_audit' => true,
            ]),
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('builder', $sekolah->kop_jenis);
        $this->assertNotEmpty($sekolah->kop_surat_builder);
        $this->assertSame($sekolah->kop_surat_builder, $sekolah->kop_surat);
        $this->assertSame($uploadedPath, $sekolah->kop_surat_upload);
        Storage::disk('public')->assertExists($uploadedPath);
        Storage::disk('public')->assertExists($sekolah->kop_surat_builder);

        $builderPath = $sekolah->kop_surat_builder;

        // 3. Beralih kembali ke mode Upload tanpa upload ulang
        $this->postJson(route('sekolah-profile.update-kop-jenis', $sekolah->id), [
            'kop_jenis' => 'upload',
        ])->assertOk()
            ->assertJsonPath('kop_jenis', 'upload')
            ->assertJsonPath('kop_surat', $uploadedPath);

        $sekolah->refresh();
        $this->assertSame('upload', $sekolah->kop_jenis);
        $this->assertSame($uploadedPath, $sekolah->kop_surat);
        $this->assertSame($builderPath, $sekolah->kop_surat_builder);

        // 4. Beralih kembali ke mode Builder
        $this->postJson(route('sekolah-profile.update-kop-jenis', $sekolah->id), [
            'kop_jenis' => 'builder',
        ])->assertOk()
            ->assertJsonPath('kop_jenis', 'builder')
            ->assertJsonPath('kop_surat', $builderPath);

        // 5. Hapus hanya scope 'upload' -> builder tetap aman & aktif
        $this->delete(route('sekolah-profile.delete-kop', $sekolah->id), [
            'scope' => 'upload',
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertNull($sekolah->kop_surat_upload);
        $this->assertSame('builder', $sekolah->kop_jenis);
        $this->assertSame($builderPath, $sekolah->kop_surat);
        Storage::disk('public')->assertMissing($uploadedPath);
        Storage::disk('public')->assertExists($builderPath);
    }

    public function test_doc_kop_surat_partial_respects_mode_and_document_checklist(): void
    {
        $ctx = $this->seedSekolah();

        // Buat file PNG nyata di storage/app/public/kop_surat agar realpath() pada doc_kop_surat.blade.php lulus
        $relDir = 'kop_surat';
        $fullDir = storage_path('app/public/'.$relDir);
        if (! is_dir($fullDir)) {
            mkdir($fullDir, 0755, true);
        }
        $testImgName = 'test_kop_mode_'.uniqid().'.png';
        $relPath = $relDir.'/'.$testImgName;
        $fullPath = $fullDir.DIRECTORY_SEPARATOR.$testImgName;
        file_put_contents($fullPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        try {
            $ctx['sekolah']->update([
                'kop_surat' => $relPath,
                'kop_surat_upload' => $relPath,
                'kop_jenis' => 'upload',
                'kop_border' => 'double',
                'kop_teks_html' => '<p><strong>TEKS BUILDER LAMA</strong></p>',
                'kop_dokumen' => [
                    'bku_bkp_bank' => true,
                    'pelengkap_bast' => true,
                    'pelengkap_surat_pesanan' => true,
                    'bku_audit' => true,
                    'bku_bhp' => false,
                ],
            ]);

            $sekolah = $ctx['sekolah']->fresh();

            // Mode Upload pada dokumen yang dicentang dengan default kop_border_upload ('none'):
            // tampilkan <img> data URI, BUKAN teks builder lama, dan TANPA garis border ekstra meski kop_border Builder = 'double'
            $uploadHtml = view('partials.doc_kop_surat', [
                'docKey' => 'bku_bkp_bank',
                'sekolah' => $sekolah,
            ])->render();
            $this->assertStringContainsString('data:image/png;base64,', $uploadHtml);
            $this->assertStringNotContainsString('TEKS BUILDER LAMA', $uploadHtml);
            $this->assertStringNotContainsString('border-top: 3px solid', $uploadHtml);
            $this->assertStringNotContainsString('border-top: 2px solid', $uploadHtml);

            // Mode Upload dengan kop_border_upload = 'double' (Garis 2)
            $sekolah->update(['kop_border_upload' => 'double']);
            $uploadDoubleHtml = view('partials.doc_kop_surat', [
                'docKey' => 'bku_bkp_bank',
                'sekolah' => $sekolah->fresh(),
            ])->render();
            $this->assertStringContainsString('data:image/png;base64,', $uploadDoubleHtml);
            $this->assertStringContainsString('border-top: 3px solid #000', $uploadDoubleHtml);
            $this->assertStringContainsString('border-bottom: 1px solid #000', $uploadDoubleHtml);

            // Mode Upload dengan kop_border_upload = 'single' (Garis 1)
            $sekolah->update(['kop_border_upload' => 'single']);
            $uploadSingleHtml = view('partials.doc_kop_surat', [
                'docKey' => 'bku_bkp_bank',
                'sekolah' => $sekolah->fresh(),
            ])->render();
            $this->assertStringContainsString('data:image/png;base64,', $uploadSingleHtml);
            $this->assertStringContainsString('border-top: 2px solid #000', $uploadSingleHtml);
            $this->assertStringNotContainsString('border-bottom: 1px solid #000', $uploadSingleHtml);

            // Kembalikan ke 'none' untuk verifikasi lanjutan
            $sekolah->update(['kop_border_upload' => 'none']);
            $sekolah->refresh();

            // Dokumen yang TIDAK dicentang: kosong (tidak tampil kop)
            $uncheckedHtml = view('partials.doc_kop_surat', [
                'docKey' => 'bku_bhp',
                'sekolah' => $sekolah,
            ])->render();
            $this->assertSame('', trim($uncheckedHtml));

            // BAST, Surat Pesanan, & Audit BKU yang dicentang tampilkan kop upload
            foreach (['pelengkap_bast', 'pelengkap_surat_pesanan', 'bku_audit'] as $docKey) {
                $html = view('partials.doc_kop_surat', [
                    'docKey' => $docKey,
                    'sekolah' => $sekolah,
                ])->render();
                $this->assertStringContainsString('data:image/png;base64,', $html, "Kop should render for {$docKey}");
            }

            // Beralih ke Mode Builder: tampilkan HTML Builder + kop_border (tetap 'double' meski kop_border_upload = 'none')
            $sekolah->update(['kop_jenis' => 'builder']);
            $builderHtml = view('partials.doc_kop_surat', [
                'docKey' => 'bku_bkp_bank',
                'sekolah' => $sekolah->fresh(),
            ])->render();
            $this->assertStringContainsString('TEKS BUILDER LAMA', $builderHtml);
            $this->assertStringContainsString('doc-kop-table', $builderHtml);
            $this->assertStringContainsString('border-top: 3px solid #000', $builderHtml);
        } finally {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    public function test_kop_media_endpoint_serves_uploaded_image_safely_without_public_storage_symlink(): void
    {
        Storage::fake('public');
        $ctx = $this->seedSekolah();
        $kepalaSekolah = User::factory()->create(['role' => 'kepala_sekolah']);

        $this->actingAs($ctx['bendahara']);
        $uploadFile = $this->fakePng('kop_media_check.png');
        $this->post(route('sekolah-profile.upload-kop', $ctx['sekolah']->id), [
            'kop_surat' => $uploadFile,
        ])->assertRedirect();

        $sekolah = $ctx['sekolah']->fresh();
        $filename = basename((string) $sekolah->kop_surat_upload);

        // Non-bendahara (mis. Kepala Sekolah) juga bisa memuat gambar kop untuk pratinjau dokumen
        $this->actingAs($kepalaSekolah)
            ->get(route('kop-media.show', ['filename' => $filename]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // File tidak ada atau bukan gambar harus ditolak 404
        Storage::disk('public')->put('kop_surat/not_an_image.txt', 'hello');
        $this->get(route('kop-media.show', ['filename' => 'not_an_image.txt']))
            ->assertNotFound();
        $this->get(route('kop-media.show', ['filename' => 'missing_kop.png']))
            ->assertNotFound();
    }

    public function test_upload_kop_border_options_are_independent_from_builder_and_updatable_without_reupload(): void
    {
        Storage::fake('public');
        $ctx = $this->seedSekolah();
        $kepalaSekolah = User::factory()->create(['role' => 'kepala_sekolah']);
        $this->actingAs($ctx['bendahara']);

        // Default kop_border_upload adalah 'none', sedangkan kop_border Builder adalah 'double'
        $sekolah = $ctx['sekolah']->fresh();
        $this->assertSame('none', $sekolah->kop_border_upload);
        $this->assertSame('double', $sekolah->kop_border);

        // 1. Upload gambar kop dengan kop_border_upload = 'single' (sementara kop_border Builder tetap 'double')
        $this->post(route('sekolah-profile.upload-kop', $sekolah->id), [
            'kop_surat' => $this->fakePng('kop_with_single.png'),
            'kop_border_upload' => 'single',
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('upload', $sekolah->kop_jenis);
        $this->assertSame('single', $sekolah->kop_border_upload);
        $this->assertSame('double', $sekolah->kop_border);
        $this->assertSame('single', $sekolah->resolveActiveKopBorder());

        // 1b. Re-upload tanpa mengirim kop_border_upload -> pertahankan nilai eksisting ('single')
        $this->post(route('sekolah-profile.upload-kop', $sekolah->id), [
            'kop_surat' => $this->fakePng('kop_preserve_border.png'),
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('single', $sekolah->kop_border_upload);

        // 1c. Upload dengan kop_border_upload = 'none' dan kemudian 'double' (tetap tidak mengubah kop_border Builder)
        $this->post(route('sekolah-profile.upload-kop', $sekolah->id), [
            'kop_surat' => $this->fakePng('kop_with_none.png'),
            'kop_border_upload' => 'none',
        ])->assertRedirect();
        $this->assertSame('none', $sekolah->fresh()->kop_border_upload);
        $this->assertSame('double', $sekolah->fresh()->kop_border);

        $this->post(route('sekolah-profile.upload-kop', $sekolah->id), [
            'kop_surat' => $this->fakePng('kop_with_double.png'),
            'kop_border_upload' => 'double',
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('upload', $sekolah->kop_jenis);
        $this->assertSame('double', $sekolah->kop_border_upload);
        $this->assertSame('double', $sekolah->resolveActiveKopBorder());

        // 1d. Upload dengan kop_border_upload ilegal ditolak 422
        $this->postJson(route('sekolah-profile.upload-kop', $sekolah->id), [
            'kop_surat' => $this->fakePng('kop_invalid_border.png'),
            'kop_border_upload' => 'dotted',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kop_border_upload']);

        // 2. Simpan Kop Builder dengan kop_border = 'single' -> tidak mengubah kop_border_upload!
        $this->post(route('sekolah-profile.save-builder-kop', $sekolah->id), [
            'generated_kop' => $this->fakePng('kop_builder_single.png'),
            'kop_mode' => '2_logo',
            'kop_border' => 'single',
            'kop_teks_html' => '<p><strong>PEMERINTAH KABUPATEN</strong></p>',
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('builder', $sekolah->kop_jenis);
        $this->assertSame('single', $sekolah->kop_border);
        $this->assertSame('double', $sekolah->kop_border_upload);
        $this->assertSame('single', $sekolah->resolveActiveKopBorder());

        // 3. Ubah garis kop upload tanpa upload ulang (Inertia redirect) -> tidak mengubah kop_border Builder maupun kop_jenis
        $this->post(route('sekolah-profile.update-kop-border-upload', $sekolah->id), [
            'kop_border_upload' => 'single',
        ])->assertRedirect();

        $sekolah->refresh();
        $this->assertSame('single', $sekolah->kop_border_upload);
        $this->assertSame('single', $sekolah->kop_border);
        $this->assertSame('builder', $sekolah->kop_jenis);

        // 4. Ubah garis kop upload via JSON -> 'none'
        $this->postJson(route('sekolah-profile.update-kop-border-upload', $sekolah->id), [
            'kop_border_upload' => 'none',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('kop_border_upload', 'none');

        $sekolah->refresh();
        $this->assertSame('none', $sekolah->kop_border_upload);
        $this->assertSame('single', $sekolah->kop_border);

        // 5. Validasi nilai ilegal ditolak 422
        $this->postJson(route('sekolah-profile.update-kop-border-upload', $sekolah->id), [
            'kop_border_upload' => 'dashed',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kop_border_upload']);

        // 6. Kepala Sekolah (read-only) ditolak 403
        $this->actingAs($kepalaSekolah)
            ->post(route('sekolah-profile.update-kop-border-upload', $sekolah->id), [
                'kop_border_upload' => 'double',
            ])->assertForbidden();
    }

    public function test_resolve_active_kop_border_handles_modes_and_fallbacks(): void
    {
        $sekolah = new SekolahProfile([
            'kop_jenis' => 'upload',
            'kop_border' => 'double',
            'kop_border_upload' => null,
        ]);
        $this->assertSame('none', $sekolah->resolveActiveKopBorder());

        $sekolah->kop_border_upload = 'invalid_value';
        $this->assertSame('none', $sekolah->resolveActiveKopBorder());

        $sekolah->kop_border_upload = 'single';
        $this->assertSame('single', $sekolah->resolveActiveKopBorder());

        $sekolah->kop_jenis = 'builder';
        $sekolah->kop_border = null;
        $this->assertSame('double', $sekolah->resolveActiveKopBorder());

        $sekolah->kop_border = 'none';
        $this->assertSame('none', $sekolah->resolveActiveKopBorder());
    }

    public function test_all_active_controller_pdf_views_include_doc_kop_surat_partial(): void
    {
        $controllerFiles = glob(app_path('Http/Controllers/*.php')) ?: [];
        $nonKopViews = [
            'pelengkap.rekening_koran_pdf',
            'pelengkap.rekening_koran_arsip_image_pdf',
            'laporan.realisasi-pdf', // legacy dead view reference (file does not exist)
        ];

        $checkedViews = [];
        foreach ($controllerFiles as $file) {
            $contents = file_get_contents($file);
            if ($contents === false) {
                continue;
            }
            if (preg_match_all('/(?:Pdf::loadView|loadSanitizedPdf)\(\s*[\'"]([^\'"]+)[\'"]/', $contents, $matches)) {
                foreach ($matches[1] as $viewName) {
                    if (in_array($viewName, $nonKopViews, true)) {
                        continue;
                    }
                    $bladePath = resource_path('views/'.str_replace('.', DIRECTORY_SEPARATOR, $viewName).'.blade.php');
                    $this->assertFileExists($bladePath, "Active PDF view {$viewName} referenced in ".basename($file).' should exist');
                    $bladeContent = file_get_contents($bladePath) ?: '';
                    $this->assertStringContainsString(
                        'partials.doc_kop_surat',
                        $bladeContent,
                        "Active PDF view {$viewName} must include partials.doc_kop_surat so upload kop & border apply consistently",
                    );
                    $checkedViews[$viewName] = true;
                }
            }
        }

        $this->assertGreaterThanOrEqual(40, count($checkedViews));
    }
}
