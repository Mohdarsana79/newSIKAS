<?php

namespace App\Support;

/**
 * Kredensial default PostgreSQL lokal (Windows Inno Setup / pengembangan).
 * Disimpan di dalam app/ agar ikut di-obfuscate penuh oleh YAK Pro saat build produksi.
 */
class InternalDatabaseDefaults
{
    public static function host(): string
    {
        return '127.0.0.1';
    }

    public static function port(): string
    {
        return '5432';
    }

    public static function database(): string
    {
        return 'newSIKAS';
    }

    public static function username(): string
    {
        return 'postgres';
    }

    public static function password(): string
    {
        return 'sikas';
    }
}
