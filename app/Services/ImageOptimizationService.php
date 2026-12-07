<?php

namespace App\Services;

use App\Exceptions\ExternalStorageNotReadyException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ImageOptimizationService
{
    public const PRESET_DOCUMENT_PHOTO = 'document_photo';

    public const PRESET_COVER_PHOTO = 'cover_photo';

    public const PRESET_KOP_AND_LOGO = 'kop_and_logo';

    /**
     * @var array<string, array{maxDimension: int, jpegQuality: int, preserveTransparency: bool, preferJpegForPhotos: bool}>
     */
    private const PRESETS = [
        self::PRESET_DOCUMENT_PHOTO => [
            'maxDimension' => 1800,
            'jpegQuality' => 82,
            'preserveTransparency' => false,
            'preferJpegForPhotos' => true,
        ],
        self::PRESET_COVER_PHOTO => [
            'maxDimension' => 2000,
            'jpegQuality' => 84,
            'preserveTransparency' => false,
            'preferJpegForPhotos' => true,
        ],
        self::PRESET_KOP_AND_LOGO => [
            'maxDimension' => 2000,
            'jpegQuality' => 85,
            'preserveTransparency' => true,
            'preferJpegForPhotos' => false,
        ],
    ];

    /**
     * Mengoptimasi dan menyimpan berkas gambar unggahan menggunakan preset standar SIKAS.
     *
     * @return array{
     *     path: string,
     *     mime_type: string,
     *     size: int,
     *     original_size: int,
     *     optimized: bool,
     *     width: ?int,
     *     height: ?int
     * }
     */
    public function storeWithPreset(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        string $preset = self::PRESET_DOCUMENT_PHOTO,
        ?string $customFileNameWithoutExt = null,
    ): array {
        $cfg = self::PRESETS[$preset] ?? self::PRESETS[self::PRESET_DOCUMENT_PHOTO];

        return $this->storeOptimized(
            $file,
            $directory,
            $disk,
            $cfg['maxDimension'],
            $cfg['jpegQuality'],
            $cfg['preserveTransparency'],
            $cfg['preferJpegForPhotos'],
            $customFileNameWithoutExt,
        );
    }

    /**
     * Mengubah ukuran secara proporsional, menerapkan rotasi EXIF, dan mengompresi gambar dengan PHP GD.
     * Menggunakan Storage::disk($disk)->put() agar kompatibel dengan disk lokal maupun Storage::fake().
     *
     * @return array{
     *     path: string,
     *     mime_type: string,
     *     size: int,
     *     original_size: int,
     *     optimized: bool,
     *     width: ?int,
     *     height: ?int
     * }
     */
    public function storeOptimized(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxDimension = 1800,
        int $jpegQuality = 82,
        bool $preserveTransparency = false,
        bool $preferJpegForPhotos = true,
        ?string $customFileNameWithoutExt = null,
    ): array {
        $normalizedDir = trim(str_replace('\\', '/', $directory), '/');
        $realPath = $file->getRealPath();
        $originalSize = (int) ($file->getSize() ?: ($realPath && is_file($realPath) ? @filesize($realPath) : 0));

        $origExt = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension() ?: ''));
        $origMime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType() ?: ''));

        // SVG atau ekstensi GD tidak aktif -> simpan langsung apa adanya
        if (
            ! extension_loaded('gd')
            || $origExt === 'svg'
            || str_contains($origMime, 'svg')
            || ! is_string($realPath)
            || $realPath === ''
            || ! is_file($realPath)
        ) {
            return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
        }

        $imgInfo = @getimagesize($realPath);
        if (! is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1]) || empty($imgInfo[2])) {
            return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
        }

        $imageType = (int) $imgInfo[2];
        if (! in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
        }

        $src = null;
        $dst = null;

        try {
            $src = $this->createGdImageFromPath($realPath, $imageType);
            if (! $src instanceof GdImage) {
                return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
            }

            if (! imageistruecolor($src) && function_exists('imagepalettetotruecolor')) {
                imagepalettetotruecolor($src);
            }

            // Terapkan rotasi EXIF untuk foto JPEG kamera/ponsel
            $rotated = false;
            if ($imageType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $orientation = $this->readExifOrientation($realPath);
                $angle = match ($orientation) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rotatedImg = @imagerotate($src, $angle, 0);
                    if ($rotatedImg instanceof GdImage) {
                        imagedestroy($src);
                        $src = $rotatedImg;
                        $rotated = true;
                    }
                }
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            $longest = max($origW, $origH);
            $safeMaxDim = max(16, $maxDimension);

            $resized = false;
            if ($longest > $safeMaxDim) {
                $scale = $safeMaxDim / $longest;
                $newW = max(1, (int) round($origW * $scale));
                $newH = max(1, (int) round($origH * $scale));
                $resized = ($newW !== $origW || $newH !== $origH);
            } else {
                $newW = $origW;
                $newH = $origH;
            }

            $hasAlpha = in_array($imageType, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)
                && $this->hasMeaningfulTransparency($src);

            // Output hanya PNG atau JPEG agar kompatibel penuh dengan DomPDF, pdf-lib, dan PhpWord
            $outputAsPng = ($preserveTransparency && in_array($imageType, [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true))
                || $hasAlpha
                || (! $preferJpegForPhotos && $imageType === IMAGETYPE_PNG);

            $dst = imagecreatetruecolor($newW, $newH);
            if (! $dst instanceof GdImage) {
                return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
            }

            if ($outputAsPng) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

                ob_start();
                $encodedOk = imagepng($dst, null, 8);
                $encodedBytes = ob_get_clean();

                $targetExt = 'png';
                $targetMime = 'image/png';
            } else {
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefill($dst, 0, 0, $white);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                imageinterlace($dst, true);

                $safeQuality = max(40, min(95, $jpegQuality));
                ob_start();
                $encodedOk = imagejpeg($dst, null, $safeQuality);
                $encodedBytes = ob_get_clean();

                $targetExt = 'jpg';
                $targetMime = 'image/jpeg';
            }

            if (! $encodedOk || ! is_string($encodedBytes) || $encodedBytes === '') {
                return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
            }

            $encodedSize = strlen($encodedBytes);

            // Guardrail anti-membesar: jika dimensi/orientasi tidak berubah dan hasil kompresi tidak lebih kecil
            if (
                ! $resized
                && ! $rotated
                && in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
                && $originalSize > 0
                && $encodedSize >= $originalSize
            ) {
                return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt, $newW, $newH);
            }

            $baseName = $this->sanitizeBaseFileName($customFileNameWithoutExt) ?: Str::uuid()->toString();
            $targetPath = ($normalizedDir !== '' ? $normalizedDir.'/' : '').$baseName.'.'.$targetExt;

            $visibility = strtolower($disk) === 'public'
                ? ExternalStorageService::VISIBILITY_PUBLIC
                : ExternalStorageService::VISIBILITY_PRIVATE;

            app(ExternalStorageService::class)->put($visibility, $targetPath, $encodedBytes);

            return [
                'path' => $targetPath,
                'mime_type' => $targetMime,
                'size' => $encodedSize,
                'original_size' => $originalSize,
                'optimized' => true,
                'width' => $newW,
                'height' => $newH,
            ];
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('ImageOptimizationService fallback ke penyimpanan asli.', [
                'file' => $file->getClientOriginalName(),
                'error' => $e->getMessage(),
            ]);

            return $this->storePassthrough($file, $normalizedDir, $disk, $originalSize, $customFileNameWithoutExt);
        } finally {
            if ($dst instanceof GdImage) {
                imagedestroy($dst);
            }
            if ($src instanceof GdImage) {
                imagedestroy($src);
            }
        }
    }

    protected function createGdImageFromPath(string $realPath, int $imageType): GdImage|false
    {
        return match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($realPath),
            IMAGETYPE_PNG => @imagecreatefrompng($realPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($realPath),
            default => false,
        };
    }

    protected function readExifOrientation(string $realPath): int
    {
        try {
            $exif = @exif_read_data($realPath);
            if (is_array($exif) && isset($exif['Orientation'])) {
                return (int) $exif['Orientation'];
            }
        } catch (Throwable) {
            // Abaikan error EXIF pada JPEG non-standar
        }

        return 1;
    }

    protected function hasMeaningfulTransparency(GdImage $img): bool
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= 0 || $h <= 0) {
            return false;
        }

        $stepX = max(1, intdiv($w, 40));
        $stepY = max(1, intdiv($h, 40));

        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                $rgba = imagecolorat($img, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 0) {
                    return true;
                }
            }
        }

        // Pastikan sudut terjauh ikut diperiksa
        foreach ([[$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$cx, $cy]) {
            $rgba = imagecolorat($img, $cx, $cy);
            if ((($rgba >> 24) & 0x7F) > 0) {
                return true;
            }
        }

        return false;
    }

    protected function sanitizeBaseFileName(?string $name): ?string
    {
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', basename($name));

        return ($clean !== null && $clean !== '') ? $clean : null;
    }

    /**
     * @return array{
     *     path: string,
     *     mime_type: string,
     *     size: int,
     *     original_size: int,
     *     optimized: bool,
     *     width: ?int,
     *     height: ?int
     * }
     */
    protected function storePassthrough(
        UploadedFile $file,
        string $normalizedDir,
        string $disk,
        int $originalSize,
        ?string $customFileNameWithoutExt = null,
        ?int $width = null,
        ?int $height = null,
    ): array {
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin'));
        $customBase = $this->sanitizeBaseFileName($customFileNameWithoutExt);
        $visibility = strtolower($disk) === 'public'
            ? ExternalStorageService::VISIBILITY_PUBLIC
            : ExternalStorageService::VISIBILITY_PRIVATE;

        $storedPath = app(ExternalStorageService::class)->storeUploadedFile(
            $file,
            $normalizedDir,
            $visibility,
            $customBase !== null ? $customBase.'.'.$ext : null,
        );

        $mimeType = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream');

        return [
            'path' => is_string($storedPath) ? $storedPath : '',
            'mime_type' => $mimeType,
            'size' => $originalSize,
            'original_size' => $originalSize,
            'optimized' => false,
            'width' => $width,
            'height' => $height,
        ];
    }
}
