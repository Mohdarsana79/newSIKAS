<?php

namespace App\Exceptions;

use RuntimeException;

class ExternalStorageNotReadyException extends RuntimeException
{
    public const CODE_NOT_CONFIGURED = 'EXTERNAL_STORAGE_NOT_CONFIGURED';

    public const CODE_UNAVAILABLE = 'EXTERNAL_STORAGE_UNAVAILABLE';

    public readonly string $errorCode;

    public readonly ?string $configuredPath;

    public function __construct(string $message, string $errorCode, ?string $configuredPath = null)
    {
        parent::__construct($message, 422);
        $this->errorCode = $errorCode;
        $this->configuredPath = $configuredPath;
    }

    public static function notConfigured(): self
    {
        return new self(
            'Folder penyimpanan eksternal belum diatur. Silakan atur folder penyimpanan di menu Backup > Tab Storage terlebih dahulu sebelum mengunggah berkas.',
            self::CODE_NOT_CONFIGURED,
            null
        );
    }

    public static function unavailable(string $path, ?string $detail = null): self
    {
        $suffix = $detail ? " ({$detail})" : '';

        return new self(
            "Folder penyimpanan eksternal sedang tidak tersedia atau tidak dapat ditulis: {$path}{$suffix}. Pastikan drive/folder eksternal terpasang sebelum mengunggah berkas.",
            self::CODE_UNAVAILABLE,
            $path
        );
    }
}
