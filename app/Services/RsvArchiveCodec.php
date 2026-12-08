<?php

namespace App\Services;

use RuntimeException;

/**
 * Codec pembungkus kontainer biner `.rsv` milik SIKAS (`SIKASRSV`).
 *
 * File `.rsv` generasi baru tidak diawali signature ZIP (`PK\x03\x04`) agar
 * layanan chat/browser (seperti WhatsApp, Edge, Chrome) tidak mengendus tipe MIME
 * `application/zip` dan mengubah ekstensi `.rsv` menjadi `.zip`, sekaligus tetap
 * mendukung pembacaan arsip `.rsv`/`.btb`/`.zip` lama secara transparan.
 */
class RsvArchiveCodec
{
    public const MAGIC = 'SIKASRSV';

    public const HEADER_SIZE = 16;

    public const VERSION_CONTIGUOUS = 2;

    private const MASK_KEY = 'SIKAS26!';

    private const CHUNK_BYTES = 1048576; // 1 MB (kelipatan 8 byte)

    public static function isCustomRsvContainer(string $filePath): bool
    {
        if ($filePath === '' || ! is_file($filePath) || ! is_readable($filePath)) {
            return false;
        }

        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $magic = fread($handle, strlen(self::MAGIC));

            return $magic === self::MAGIC;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Membungkus arsip ZIP temporer ke dalam berkas `.rsv` berformat kontainer `SIKASRSV`.
     */
    public static function encodeFromZipFile(string $zipPath, string $rsvOutputPath): void
    {
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new RuntimeException('Berkas ZIP sementara tidak terbaca untuk dikemas menjadi .rsv.');
        }

        $in = @fopen($zipPath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Gagal membuka berkas ZIP sementara.');
        }

        $out = @fopen($rsvOutputPath, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException('Gagal membuat berkas cadangan .rsv.');
        }

        try {
            $header = self::MAGIC.pack('CC', self::VERSION_CONTIGUOUS, 1).str_repeat("\0", 6);
            self::writeAll($out, $header);

            $offset = 0;
            while (! feof($in)) {
                $chunk = fread($in, self::CHUNK_BYTES);
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca stream ZIP sementara saat mengemas .rsv.');
                }
                if ($chunk === '') {
                    break;
                }

                $masked = self::xorBuffer($chunk, $offset);
                self::writeAll($out, $masked);
                $offset += strlen($chunk);
            }

            if (! fflush($out)) {
                throw new RuntimeException('Gagal melakukan flush penulisan berkas .rsv.');
            }
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            if (is_file($rsvOutputPath)) {
                @unlink($rsvOutputPath);
            }
            throw $e;
        }

        fclose($in);
        fclose($out);
    }

    /**
     * Mengembalikan path berkas ZIP siap baca untuk `ZipArchive`:
     * jika kontainer `SIKASRSV`, ekstrak stream ZIP ke file temporer terlebih dahulu;
     * jika arsip ZIP/legacy lama, kembalikan path aslinya tanpa salinan ekstra.
     *
     * @return array{zip_path: string, is_temp: bool}
     */
    public static function resolveReadableZipPath(string $sourceFilePath, string $tempWorkDir): array
    {
        if (! self::isCustomRsvContainer($sourceFilePath)) {
            return [
                'zip_path' => $sourceFilePath,
                'is_temp' => false,
            ];
        }

        if (! is_dir($tempWorkDir) && ! @mkdir($tempWorkDir, 0755, true) && ! is_dir($tempWorkDir)) {
            throw new RuntimeException('Gagal menyiapkan direktori sementara untuk membaca berkas .rsv.');
        }

        $in = @fopen($sourceFilePath, 'rb');
        if ($in === false) {
            throw new RuntimeException('Gagal membuka berkas cadangan .rsv.');
        }

        $tempZipPath = rtrim($tempWorkDir, '\\/').DIRECTORY_SEPARATOR.'rsv_unwrap_'.uniqid('', true).'.zip';
        $out = @fopen($tempZipPath, 'wb');
        if ($out === false) {
            fclose($in);
            throw new RuntimeException('Gagal membuat berkas sementara untuk mengekstrak paket .rsv.');
        }

        try {
            $header = fread($in, self::HEADER_SIZE);
            if ($header === false || strlen($header) !== self::HEADER_SIZE) {
                throw new RuntimeException('Header kontainer .rsv tidak lengkap atau rusak.');
            }

            $magic = substr($header, 0, strlen(self::MAGIC));
            $meta = unpack('Cversion/Cmasked', substr($header, strlen(self::MAGIC), 2));
            $version = (int) ($meta['version'] ?? 0);
            $isMasked = ((int) ($meta['masked'] ?? 0)) === 1;

            if ($magic !== self::MAGIC || $version !== self::VERSION_CONTIGUOUS) {
                throw new RuntimeException('Versi kontainer .rsv tidak dikenali.');
            }

            $offset = 0;
            while (! feof($in)) {
                $chunk = fread($in, self::CHUNK_BYTES);
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca payload kontainer .rsv.');
                }
                if ($chunk === '') {
                    break;
                }

                $plain = $isMasked ? self::xorBuffer($chunk, $offset) : $chunk;
                self::writeAll($out, $plain);
                $offset += strlen($chunk);
            }

            fflush($out);
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            if (is_file($tempZipPath)) {
                @unlink($tempZipPath);
            }
            throw $e;
        }

        fclose($in);
        fclose($out);

        return [
            'zip_path' => $tempZipPath,
            'is_temp' => true,
        ];
    }

    private static function xorBuffer(string $buffer, int $byteOffset): string
    {
        $len = strlen($buffer);
        if ($len === 0) {
            return '';
        }

        $keyLen = strlen(self::MASK_KEY);
        $startMod = $byteOffset % $keyLen;
        $repeats = (int) ceil(($len + $startMod) / $keyLen);
        $mask = substr(str_repeat(self::MASK_KEY, $repeats), $startMod, $len);

        return $buffer ^ $mask;
    }

    /**
     * @param  resource  $handle
     */
    private static function writeAll($handle, string $bytes): void
    {
        $total = strlen($bytes);
        $written = 0;

        while ($written < $total) {
            $chunkWritten = fwrite($handle, substr($bytes, $written));
            if ($chunkWritten === false || $chunkWritten === 0) {
                throw new RuntimeException('Gagal menulis data berkas .rsv ke disk.');
            }
            $written += $chunkWritten;
        }
    }
}
