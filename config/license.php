<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mode Lisensi NPSN
    |--------------------------------------------------------------------------
    | Atur LICENSE_ENABLED=false di .env jika aplikasi dijalankan bebas di VPS/server sendiri
    | tanpa verifikasi whitelist NPSN. Nilai APP_NPSN_CODE dibaca lewat config() agar aman
    | ketika `php artisan config:cache` aktif.
    */
    'enabled' => filter_var(env('LICENSE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'npsn_code' => trim((string) env('APP_NPSN_CODE', '')),

    /*
    |--------------------------------------------------------------------------
    | Whitelist NPSN Berlisensi Resmi
    |--------------------------------------------------------------------------
    | Daftar NPSN resmi utama dikelola di App\Support\LicensedNpsnRegistry (di dalam
    | folder app/ agar ikut di-obfuscate penuh oleh YAK Pro saat build produksi).
    | Array di bawah ini bersifat opsional sebagai tambahan/override (mis. testing).
    */
    'allowed_npsn' => [],
];
