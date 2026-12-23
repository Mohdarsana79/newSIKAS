# Spesifikasi Desain: Security Hardening Fase 1 & Anti-Cloning Web (Hybrid VPS + Lokal)

**Tanggal:** 2026-12-14  
**Status:** Disetujui  
**Ruang Lingkup:** Backend Laravel (`config/security.php`, `BlockScraperBots`, `SecurityHeaders`, `OtpPasswordResetController`, `HandleInertiaRequests`, `config/ziggy.php`, `routes/auth.php`, `routes/web.php`, `routes/variant.php`, `bootstrap/app.php`) & Frontend/Publik (`app.blade.php`, `Welcome.tsx`, `public/robots.txt`, `vite.config.js`)

---

## 1. Latar Belakang & Model Deployment

**newSIKAS** digunakan dalam dua mode sekaligus:
1. **VPS / Server Online (HTTPS publik)** — terpapar langsung ke internet sehingga menjadi target pemindaian bot, crawler AI, brute-force login/OTP, clickjacking/iframe mirroring, dan site-cloner otomatis.
2. **PC / LAN Lokal Sekolah (Laragon HTTP)** — berjalan di `http://localhost` / IP lokal tanpa sertifikat HTTPS.

Oleh karena itu, seluruh proteksi harus memenuhi prinsip **Defense-in-Depth** tanpa merusak akses HTTP lokal maupun fitur aplikasi (termasuk mikrofon STT Copilot, audio Neural TTS, PDF `blob:`, ApexCharts, dan sinkronisasi `arkas-agent`).

---

## 2. Arsitektur Solusi

### 2.1 Konfigurasi Terpusat (`config/security.php`) & 2 Middleware (`bootstrap/app.php`)
- **`config/security.php`:**
  - `block_scrapers` (default `true`): mengaktifkan pemblokiran crawler AI & tool site-cloner.
  - `blocked_user_agents`: daftar signature lowercase untuk site-cloner dan AI bot (`httrack`, `webcopier`, `sitesucker`, `offline explorer`, `webstripper`, `webzip`, `teleport pro`, `scrapy`, `gptbot`, `chatgpt-user`, `oai-searchbot`, `claudebot`, `claude-web`, `anthropic-ai`, `ccbot`, `perplexitybot`, `google-extended`, `bytespider`, `amazonbot`, `applebot-extended`, `meta-externalagent`, `diffbot`, `cohere-ai`, `omgili`, `facebookbot`).
  - `scraper_exempt_paths`: `['up', 'arkas-agent/*']`.
  - `headers`: `enabled`, `hsts_enabled`, `hsts_max_age` (`31536000`), `robots_tag` (`noindex, nofollow, noai, noimageai`), `csp_enabled`.
  - `otp`: `ttl_minutes` (`15`), `max_attempts` (`5`).
- **`App\Http\Middleware\BlockScraperBots`** (di-prepend ke grup `web`):
  - Mengecek pengecualian path (`up`, `arkas-agent/*`).
  - Memeriksa `User-Agent` (case-insensitive) terhadap `config('security.blocked_user_agents')`. Jika cocok, langsung mengembalikan **HTTP 403** (`Access denied.` atau JSON 403) dengan header `X-Robots-Tag`. Browser pengguna normal tidak terpengaruh.
- **`App\Http\Middleware\SecurityHeaders`** (di-append ke grup `web`):
  - Memasang `X-Frame-Options: SAMEORIGIN` (anti-clickjacking eksternal & mengizinkan modal pratinjau PDF internal same-origin).
  - Memasang `X-Content-Type-Options: nosniff`.
  - Memasang `Referrer-Policy: strict-origin-when-cross-origin`.
  - Memasang `Permissions-Policy: camera=(), geolocation=(), payment=(), usb=(), microphone=(self)` (menjaga fitur STT Copilot tetap berjalan).
  - Memasang `X-Robots-Tag: noindex, nofollow, noai, noimageai` di seluruh respons aplikasi (blokir pengindeksan Google & pelatihan AI sambil tetap dapat diakses langsung via tautan oleh warga/sekolah).
  - Menghapus header `X-Powered-By`.
  - Memasang `Content-Security-Policy` (`default-src 'self'`, `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'self'`, `object-src 'none'` pada HTML serta `object-src 'self' blob:` khusus respons `application/pdf`, `img-src 'self' data: blob: https:`, `media-src 'self' blob: data:`, `font-src 'self' data:`, `frame-src 'self' blob:`, `worker-src 'self' blob:`, serta penyesuaian otomatis host `localhost`/`127.0.0.1`/IPv6 dev hanya saat file `public/hot` Vite dev mode aktif).
  - Memasang `Strict-Transport-Security: max-age=31536000; includeSubDomains` **hanya** jika `$request->isSecure()` bernilai `true`, sehingga aman 100% untuk `http://localhost` Laragon.

### 2.2 Perbaikan Kritis Reset Password OTP & Rate Limiting Menyeluruh
- **`App\Http\Controllers\Auth\OtpPasswordResetController`:**
  1. Mengganti `rand(100000, 999999)` menjadi `(string) random_int(100000, 999999)`.
  2. Menyimpan token OTP dalam bentuk **hash** (`Hash::make($otp)`) dan memverifikasi menggunakan `Hash::check(...)`.
  3. Memperbaiki bug Carbon 3 (`now()->diffInMinutes($created_at) > 15` yang dapat bernilai negatif untuk waktu lampau) menjadi `Carbon::parse($record->created_at)->addMinutes($ttlMinutes)->isPast()`.
  4. Menambahkan `RateLimiter` berbasis email (maksimal `5` percobaan gagal per email): bila melewati batas, token OTP pada `password_reset_tokens` langsung dihapus/hangus dan mengembalikan HTTP `429`.
  5. Menghilangkan kebocoran enumerasi email pada `sendOtp()` (hapus rule `exists:users,email`; selalu kembalikan pesan netral HTTP 200 bila email belum terdaftar).
  6. Menyamakan kebijakan password baru pada `resetPassword()` dengan `RegisteredUserController` (`Password::min(8)->mixedCase()->symbols()`).
- **Rate Limiting & Validasi Parameter Route:**
  - `routes/auth.php`: `POST /register` (`throttle:5,1`), `POST /login` (`throttle:10,1`), `POST /forgot-password/send-otp` (`throttle:3,1`), `POST /forgot-password/verify-otp` (`throttle:5,1`), `POST /forgot-password/reset` (`throttle:5,1`).
  - `routes/web.php`: `POST /profile/ai-test` (`throttle:15,1`), `GET /backup/restore-progress/{restoreId}` & `GET /pembaharuan/progress/{updateId}` (`where(..., '[A-Za-z0-9._-]+')` + `throttle:60,1`).
  - `routes/variant.php`: `POST /api/ai/copilot/chat` (`throttle:30,1`).

### 2.3 Zero Info-Leak Halaman Publik / Guest
- **`config/ziggy.php` & `resources/views/app.blade.php`:**
  - Mendefinisikan grup `'guest'` berisi khusus 10 route publik (`login`, `register`, `password.request`, `password.otp.send`, `password.otp.verify`, `password.otp.reset`, `transparansi.index`, `api.public.transparansi.data`, `api.public.transparansi.rka-tahapan`, `license.invalid`).
  - Mengganti `@routes` menjadi `@auth @routes @else @routes('guest') @endauth` agar peta route internal/admin/BKU/RKAS/backup tidak bocor ke HTML publik sebelum login.
- **`app/Http/Middleware/HandleInertiaRequests.php`:**
  - Mengembalikan `null` untuk `systemUpdate`, `arkasStatus`, dan `externalStorage` (termasuk `root_path` server) apabila `$request->user()` belum terautentikasi.
- **`routes/web.php` & `resources/js/Pages/Welcome.tsx`:**
  - Menghapus pengiriman `laravelVersion` dan `phpVersion` dari route publik `/`.

### 2.4 Anti-Crawler `public/robots.txt` & Hardening Production Build (`vite.config.js`)
- **`public/robots.txt`:** Menetapkan `Disallow: /` untuk `*` serta blok eksplisit bagi `GPTBot`, `ChatGPT-User`, `OAI-SearchBot`, `ClaudeBot`, `Claude-Web`, `anthropic-ai`, `CCBot`, `PerplexityBot`, `Google-Extended`, `Bytespider`, `Amazonbot`, `Applebot-Extended`, `Meta-ExternalAgent`, `Diffbot`, dan `cohere-ai`.
- **`vite.config.js`:** Eksplisit mengonfigurasi `build.sourcemap: false` dan `esbuild.drop: ['console', 'debugger']` saat `command === 'build'` agar bundle produksi tidak membocorkan source map atau log debug.

---

## 3. Rencana Pengujian & Verifikasi

1. **`tests/Feature/SecurityHardeningTest.php`:** Menguji seluruh HTTP Security Headers (termasuk HSTS hanya di HTTPS, bukan HTTP localhost), pemblokiran User-Agent cloner/AI bot (`403`) vs browser biasa (`200`) dan pengecualian `/up`, filter Ziggy `@routes('guest')` pada `/login`, penyembunyian `externalStorage`/`systemUpdate`/`arkasStatus`/`laravelVersion`/`phpVersion` dari guest, serta isi `public/robots.txt`.
2. **`tests/Feature/OtpPasswordResetSecurityTest.php`:** Menguji OTP tersimpan ter-hash, anti-enumerasi email pada `sendOtp`, penolakan OTP kedaluwarsa (>15 menit) pada `verifyOtp` & `resetPassword`, lockout (`429`) + penghapusan token setelah 5 gagal, serta kewajiban strong password saat reset.
3. **Regresi & Build:** Pembaruan fixture OTP ter-hash pada `tests/Feature/ActivityLogTest.php`, lolos `vendor/bin/pint`, `php artisan test`, `npm run build` (`tsc && vite build`), dan `/code-review` dua sumbu (**Standards** & **Spec**).
