<?php

namespace Tests\Unit;

use App\Services\ImageOptimizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOptimizationServiceTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'img_opt_test_'.uniqid('', true);
        @mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_large_jpeg_is_downscaled_proportionally_and_shrunk(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'large_photo.jpg';
        $img = imagecreatetruecolor(3000, 2000);
        // Isi pola kompleks agar JPEG berkualitas 100 berukuran jauh lebih besar daripada hasil optimasi
        for ($y = 0; $y < 2000; $y += 20) {
            for ($x = 0; $x < 3000; $x += 20) {
                $col = imagecolorallocate($img, ($x * 3) % 255, ($y * 5) % 255, (($x + $y) * 7) % 255);
                imagefilledrectangle($img, $x, $y, $x + 19, $y + 19, $col);
            }
        }
        imagejpeg($img, $srcPath, 100);
        imagedestroy($img);

        $uploaded = new UploadedFile($srcPath, 'foto_lapangan.jpg', 'image/jpeg', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'bap_dokumentasi', 'public', ImageOptimizationService::PRESET_DOCUMENT_PHOTO);

        $this->assertTrue($result['optimized']);
        $this->assertSame('image/jpeg', $result['mime_type']);
        $this->assertStringEndsWith('.jpg', $result['path']);
        $this->assertSame(1800, $result['width']);
        $this->assertSame(1200, $result['height']);
        $this->assertLessThan($result['original_size'], $result['size']);
        Storage::disk('public')->assertExists($result['path']);
    }

    public function test_opaque_png_document_photo_converts_to_smaller_jpeg(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'scan_opaque.png';
        $img = imagecreatetruecolor(1200, 900);
        for ($y = 0; $y < 900; $y += 8) {
            for ($x = 0; $x < 1200; $x += 8) {
                $col = imagecolorallocate($img, ($x * 7) % 255, ($y * 11) % 255, (($x * $y) % 255));
                imagefilledrectangle($img, $x, $y, $x + 7, $y + 7, $col);
            }
        }
        imagepng($img, $srcPath, 0);
        imagedestroy($img);

        $uploaded = new UploadedFile($srcPath, 'scan_nota.png', 'image/png', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'bap_dokumentasi', 'public', ImageOptimizationService::PRESET_DOCUMENT_PHOTO);

        $this->assertTrue($result['optimized']);
        $this->assertSame('image/jpeg', $result['mime_type']);
        $this->assertStringEndsWith('.jpg', $result['path']);
        $this->assertLessThan($result['original_size'], $result['size']);
        Storage::disk('public')->assertExists($result['path']);
    }

    public function test_transparent_png_logo_preserves_png_format_and_alpha_channel(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'logo_transparan.png';
        $img = imagecreatetruecolor(400, 400);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, 399, 399, $transparent);
        $solid = imagecolorallocatealpha($img, 20, 120, 90, 0);
        imagefilledrectangle($img, 80, 80, 320, 320, $solid);
        imagepng($img, $srcPath, 0);
        imagedestroy($img);

        $uploaded = new UploadedFile($srcPath, 'logo_sekolah.png', 'image/png', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'kop_surat', 'public', ImageOptimizationService::PRESET_KOP_AND_LOGO);

        $this->assertTrue($result['optimized']);
        $this->assertSame('image/png', $result['mime_type']);
        $this->assertStringEndsWith('.png', $result['path']);
        Storage::disk('public')->assertExists($result['path']);

        $storedBytes = Storage::disk('public')->get($result['path']);
        $decoded = imagecreatefromstring($storedBytes);
        $this->assertNotFalse($decoded);
        $cornerAlpha = (imagecolorat($decoded, 5, 5) >> 24) & 0x7F;
        $this->assertGreaterThan(0, $cornerAlpha, 'Transparansi di sudut logo PNG harus tetap terjaga');
        imagedestroy($decoded);
    }

    public function test_svg_logo_passes_through_untouched(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'logo.svg';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><circle cx="50" cy="50" r="40" fill="#10b981"/></svg>';
        file_put_contents($srcPath, $svg);

        $uploaded = new UploadedFile($srcPath, 'logo.svg', 'image/svg+xml', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'kop_surat', 'public', ImageOptimizationService::PRESET_KOP_AND_LOGO);

        $this->assertFalse($result['optimized']);
        $this->assertStringEndsWith('.svg', $result['path']);
        Storage::disk('public')->assertExists($result['path']);
        $this->assertSame($svg, Storage::disk('public')->get($result['path']));
    }

    public function test_never_grow_guard_keeps_already_small_jpeg_untouched(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'tiny.jpg';
        $img = imagecreatetruecolor(120, 120);
        for ($y = 0; $y < 120; $y += 6) {
            for ($x = 0; $x < 120; $x += 6) {
                $col = imagecolorallocate($img, ($x * 9) % 255, ($y * 13) % 255, (($x + $y) * 5) % 255);
                imagefilledrectangle($img, $x, $y, $x + 5, $y + 5, $col);
            }
        }
        // Simpan pada kualitas sangat rendah sehingga re-encode q=82 akan lebih besar -> guardrail aktif
        imagejpeg($img, $srcPath, 15);
        imagedestroy($img);

        $origSize = filesize($srcPath);
        $uploaded = new UploadedFile($srcPath, 'tiny.jpg', 'image/jpeg', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'bap_dokumentasi', 'public', ImageOptimizationService::PRESET_DOCUMENT_PHOTO);

        $this->assertFalse($result['optimized']);
        $this->assertSame($origSize, $result['size']);
        Storage::disk('public')->assertExists($result['path']);
    }

    public function test_corrupt_image_safely_falls_back_to_passthrough_without_throwing(): void
    {
        $srcPath = $this->tempDir.DIRECTORY_SEPARATOR.'corrupt.jpg';
        file_put_contents($srcPath, 'NOT_A_REAL_JPEG_CONTENT');

        $uploaded = new UploadedFile($srcPath, 'corrupt.jpg', 'image/jpeg', null, true);
        $service = app(ImageOptimizationService::class);
        $result = $service->storeWithPreset($uploaded, 'bap_dokumentasi', 'public', ImageOptimizationService::PRESET_DOCUMENT_PHOTO);

        $this->assertFalse($result['optimized']);
        $this->assertNotEmpty($result['path']);
        Storage::disk('public')->assertExists($result['path']);
    }
}
