# Spesifikasi Desain — Hardening Keamanan Aplikasi Fase 2 & Proteksi Infrastruktur VPS

**Tanggal:** 2026-12-14  
**Konteks:** Lanjutan dari Fase 1 (`2026-12-14-security-hardening-phase1-anti-cloning-design.md`) untuk menutup celah keamanan tingkat aplikasi (*deep application security*) pada `newSIKAS` sekaligus menyediakan template konfigurasi Nginx & panduan proteksi Cloudflare/VPS.

---

## 1. Tujuan & Prinsip Hybrid Deployment

Semua perbaikan pada Fase 2 wajib bekerja mulus pada dua mode deployment `newSIKAS`:
1. **Online HTTPS VPS** (reverse proxy Nginx / Cloudflare dengan domain publik).
2. **Lokal HTTP Laragon / Offline Sekolah** (Apache Windows tanpa memutus fitur STT/TTS Copilot, cetak PDF/DomPDF, sinkronisasi ARKAS, external storage, maupun 4 varian penganggaran BOSP).

---

## 2. Cakupan Perbaikan Aplikasi (6 Item)

### 2.1 Sanitasi HTML Laporan AI RKAS (Anti-XSS Backend + Frontend)
- **Masalah:** `RkasAiReviewController::review()` mengembalikan HTML mentah dari penyedia AI, dan `RkasAiReviewModal.tsx` merender via `dangerouslySetInnerHTML`, `div.innerHTML` (`handleCopy`), serta `printWindow.document.write` (`handlePrint`) hanya dengan pembersihan blok kode markdown.
- **Solusi Backend:**
  - Tambah `PdfHtmlSanitizer::sanitizeAiReportHtml(string $html): string` di `app/Support/PdfHtmlSanitizer.php` menggunakan `DOMDocument` allowlist:
    - Hapus pembungkus markdown dan jalankan `sanitizeHtml()`.
    - Hapus elemen berbahaya beserta seluruh sub-pohonnya (`script`, `style`, `iframe`, `object`, `embed`, `svg`, `math`, `form`, `input`, `textarea`, `select`, `button`, `link`, `meta`, `base`, `template`, `noscript`, `audio`, `video`, `source`, `canvas`).
    - Izinkan tag struktural/tipografi/tabel aman (`div`, `section`, `article`, `header`, `footer`, `main`, `aside`, `h1`-`h6`, `p`, `br`, `hr`, `strong`, `b`, `em`, `i`, `u`, `s`, `small`, `span`, `mark`, `ul`, `ol`, `li`, `dl`, `dt`, `dd`, `table`, `thead`, `tbody`, `tfoot`, `tr`, `th`, `td`, `caption`, `blockquote`, `code`, `pre`).
    - Unwrap tag tak dikenal dengan mempertahankan isi teks/anak yang aman.
    - Saring atribut ketat: hanya `class` (token aman), `colspan`/`rowspan` (angka 1-3 digit), `scope` (`col`/`row`/`colgroup`/`rowgroup`), serta `style` yang lolos `sanitizeInlineStyle()`.
  - `RkasAiReviewController::review()` memanggil `PdfHtmlSanitizer::sanitizeAiReportHtml()` sebelum mengembalikan JSON, serta menyamarkan pesan exception mentah pada respons error 500 agar tidak membocorkan detail internal server.
- **Solusi Frontend (*Defense-in-Depth*):**
  - Buat `resources/js/Utils/sanitizeAiReportHtml.ts` dengan `sanitizeAiReportHtml()` (berbasis `DOMParser`) dan `extractPlainTextFromAiHtml()` (`doc.body.textContent` tanpa menyentuh `innerHTML` elemen live DOM).
  - Perbarui `resources/js/Components/Rkas/RkasAiReviewModal.tsx` untuk memakai helper tersebut dan menyetel `printWindow.opener = null;` setelah `window.open('', '_blank')`.

### 2.2 Pencegahan Zip Slip & Allowlist Biner PostgreSQL (`DatabaseController`)
- **Masalah:** `DatabaseController::extractZipSubdir()` belum memvalidasi path traversal (`..`, Windows drive, null byte, symlink) maupun ekstensi skrip server; `getPostgresBinaryPath()` menerima `$binary` string bebas ke `where.exe`.
- **Solusi:**
  - Tambah `resolveSafeExtractionPath(string $baseRealPath, string $relativePath): ?string` yang menolak null byte, kontrol karakter, prefix drive Windows, path absolut, segmen kosong/`.`/`..`, serta ekstensi eksekusi server (`php`, `php3`-`php8`, `phtml`, `phar`, `htaccess`, `htpasswd`, `cgi`, `pl`, `jsp`, `asp`, `aspx`).
  - Pada `extractZipSubdir()`, lewati entri symlink ZIP (`external_attributes`), pastikan jalur berada di bawah `realpath($destinationPath)`, dan verifikasi ulang `realpath($parentDir)` sebelum menulis berkas.
  - Pada `getPostgresBinaryPath()`, batasi `$binary` hanya `psql` atau `pg_dump` (lempar `\InvalidArgumentException` jika di luar allowlist) dan escape argumen `where.exe` dengan `escapeshellarg()`.

### 2.3 Hardening Kode Keamanan 2FA (`security_code`)
- **Masalah:** Kode 6 digit dibuat dengan `mt_rand()`, kolom `users.security_code` bertipe `VARCHAR(6)` plaintext, verifikasi memakai `!==`, dan tidak ada lockout khusus 2FA setelah `LoginRequest::authenticate()` mereset rate limiter password.
- **Solusi:**
  - Tambah konfigurasi `security.two_factor` di `config/security.php` (`max_attempts` default `5`, `decay_seconds` default `900`).
  - Buat migrasi untuk memperlebar kolom `users.security_code` menjadi `VARCHAR(255)` nullable.
  - Pada `ProfileController::generateSecurityCode()`, gunakan `random_int(0, 999999)` dan simpan hasil `Hash::make($code)` ke database sambil mengembalikan kode asli sekali saat modal tampil.
  - Pada `AuthenticatedSessionController::store()`, terapkan per-akun & per-akun+IP `RateLimiter` lockout 2FA, verifikasi melalui helper `verifySecurityCode()` (mendukung hash `Hash::check` sekaligus *backward-compatible* auto-upgrade untuk kode plaintext lama via `hash_equals`), log event `two_factor_locked`, serta bersihkan limiter ketika login berhasil.

### 2.4 Proteksi XSS Upload SVG (`SekolahProfileController`)
- **Masalah:** Builder kop surat menerima upload `.svg` untuk `logo_daerah` / `logo_sekolah` yang disimpan ke disk `public` dan berisiko dieksekusi jika dibuka langsung melalui `/storage/`.
- **Solusi:**
  - Tambah `PdfHtmlSanitizer::isSafeSvgContent(string $svgContent): bool` yang menolak deklarasi `DOCTYPE`/`ENTITY` (XXE), memeriksa root `<svg>`, menolak elemen berbahaya (`script`, `foreignobject`, `iframe`, `object`, `embed`, `applet`, `audio`, `video`, `meta`, `link`, `base`, `form`, `input`, `button`, `set`, `animate*`, `handler`), memblokir atribut `on*`, skema `javascript:`/`vbscript:`/`data:text/html`/`data:image/svg+xml`, CSS berbahaya di `<style>`, serta membatasi `href`/`xlink:href`/`src`/`action`/`formaction` hanya ke referensi lokal `#...` atau raster `data:image/(png|jpeg|jpg|webp|gif);base64,...`.
  - Validasi SVG pada `SekolahProfileController::saveBuilderKop()` dan kembalikan `ValidationException` bila tidak aman.

### 2.5 Penjagaan Injeksi `.env` & Isolasi Variant (`NetworkAccessService`, `BkuAuditController`)
- **Masalah:** `NetworkAccessService::updateEnvKeys()` belum menolak karakter newline/null pada nilai atau nama key tak valid; `BkuAuditController::exportPdf()` memanggil `findOrFail($id)` tanpa mengunci `variant`.
- **Solusi:**
  - Validasi pola key `/^[A-Z][A-Z0-9_]*$/`, tolak `[\r\n\0]` pada value, dan gunakan helper `formatEnvValue()` di `NetworkAccessService::updateEnvKeys()`.
  - Ubah query di `BkuAuditController::exportPdf()` menjadi `BkuAuditLog::where('variant', $this->variant)->findOrFail($id)`.

### 2.6 Hardening `public/.htaccess` (Apache / Laragon)
- Blokir akses dotfiles selain `.well-known/`, blokir eksekusi skrip PHP/PHAR di dalam `storage/`, tolak akses berkas sensitif (`.env`, `.bak`, `.old`, `.orig`, `.sql`, `.log`, `.rsv`, `.ini`, `.sh`, `.yml`, `.yaml`, `.lock`, `.dist`, manifest `composer`/`package`), dan pasang header CSP sandbox + `X-Content-Type-Options: nosniff` untuk `.svg`/`.svgz`.

---

## 3. Paket Konfigurasi VPS & Cloudflare (`docs/security/`)
- **`docs/security/nginx-newsikas-hardened.conf`**: Server block Nginx terhardening untuk `newSIKAS` (TLS 1.2/1.3, `server_tokens off`, rate limit endpoint sensitif, pemblokiran bot scraper, blokir dotfile/file sensitif, nonaktifkan PHP di `/storage/`, CSP sandbox SVG, header keamanan).
- **`docs/security/vps-cloudflare-hardening-guide.md`**: Panduan lengkap (Bahasa Indonesia) mencakup checklist `.env` produksi, konfigurasi Cloudflare WAF / Bot Fight Mode / AI Scrapers / Turnstile / SSL Strict / Origin Firewall, pengerasan OS Linux (UFW, Fail2ban, PostgreSQL loopback binding, izin berkas `.env`), dan catatan kompatibilitas Laragon lokal.

---

## 4. Rencana Verifikasi
- Pengujian otomatis PHPUnit pada `tests/Feature/SecurityHardeningPhase2Test.php` mencakup 10 skenario inti + regresi `SecurityHardeningTest` & `OtpPasswordResetSecurityTest`.
- Formatting PHP dengan `vendor/bin/pint`.
- Type-check dan build produksi frontend via `npm run build` (`tsc && vite build`).
