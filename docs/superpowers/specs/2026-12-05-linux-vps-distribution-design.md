# Desain Distribusi & Instalasi Native VPS Linux Ubuntu/Debian (`newSIKAS`)

**Tanggal:** 2026-12-05  
**Status:** Siap Review Pengguna  
**Target Deployment:** VPS / Server Linux Ubuntu 22.04/24.04 LTS & Debian 12/13 (1 VPS = 1 Sekolah, Instalasi 1-Perintah Native), dengan kompatibilitas mundur penuh terhadap installer Windows Inno Setup (`install_beta.iss`).

---

## 1. Latar Belakang & Ringkasan Temuan Audit

Hasil audit menyeluruh terhadap installer Inno Setup (`install_beta.iss`), skrip build (`protect.ps1`, `yakpro-po.cnf`), dan seluruh codebase Laravel (`newSIKAS/`) menunjukkan hal-hal berikut:

1. **Installer `.exe` Inno Setup tidak dapat dijalankan di VPS Linux Ubuntu/Debian:**
   `install_beta.iss` membundel binary PE khusus Windows (`httpd.exe`, `php.exe`, `postgres.exe`, `VC_redist.x64.exe`) dan menggunakan utilitas sistem operasi Windows (`net.exe`, `sc.exe`, `icacls.exe`, `netsh.exe`) untuk mendaftarkan Windows Service serta aturan Firewall. Menjalankan `.exe` tersebut lewat Wine di server produksi tidak layak dan rawan gagal pada manajemen service Apache/PostgreSQL.
2. **Aplikasi inti (`newSIKAS`) siap diadaptasi ke Linux secara native:**
   Stack utama (Laravel 13, PHP 8.3, PostgreSQL, React/Inertia) sudah mendukung Linux secara bawaan, dan sejumlah fondasi mode online sudah tersedia (`config/database.php` berbasis `.env`, `TrustProxies`, `FORCE_HTTPS`, `LICENSE_ENABLED`, serta upload `arkas.db` / Agent Sync).
3. **Titik kegagalan (*crash points*) khusus Windows pada codebase saat ini:**
   - **Engine ARKAS (`ArkasEngineService` + `storage/app/arkas_engine/*.py`):** `ArkasEngineService` mencari `python3` di dalam `storage/app/arkas_engine/` yang hanya berisi `python.exe` Windows; ke-8 skrip `.py` memanggil `import sqlite3` yang di Windows mengandalkan `_sqlite3.pyd` build SQLCipher sedangkan di Linux membutuhkan `sqlcipher3`; dan `protect.ps1` menghasilkan `pyarmor_runtime.pyd` khusus Windows.
   - **Backup & Restore PostgreSQL (`DatabaseController::getPostgresBinaryPath`):** hanya memindai jalur folder Windows dan `where.exe`, sehingga `/usr/bin/pg_dump` dan `/usr/bin/psql` di Linux tidak otomatis terdeteksi tanpa `PG_DUMP_PATH`.
   - **Auto-Updater (`SystemUpdaterService` & `config/updater.php`):** hanya mengenali asset `.exe`, memvalidasi header PE `"MZ"`, dan memicu `cmd.exe`/`powershell.exe`/`taskkill httpd.exe`.
   - **Auto-Backup Terjadwal (`WindowsTaskSchedulerService`):** bergantung pada Windows Task Scheduler (`wscript.exe`), sehingga di Linux perlu dijalankan lewat `cron`.
   - **Folder aman `.env` (`bootstrap/app.php` & `SecureEnvCommand`):** hanya memetakan `C:\ProgramData\SIKAS\.env` di Windows, belum menyediakan jalur standar Linux `/etc/newsikas/.env`.
4. **Temuan Keamanan & Inkonsistensi pada Build Saat Ini:**
   - **Kredensial SMTP dan Whitelist NPSN tidak ter-obfuscate:** `yakpro-po.cnf` memasukkan `'config'` ke daftar `$conf->t_skip`, dan `protect.ps1` (langkah 4.5) menimpa ulang `config/` dengan file sumber asli. Akibatnya kredensial SMTP Gmail di `config/mail.php` serta `allowed_npsn` di `config/license.php` terdistribusi sebagai teks biasa (*plain text*).
   - **Daftar NPSN tidak sinkron:** `install_beta.iss` memiliki 16 NPSN, sementara `config/license.php` hanya 11 NPSN (5 NPSN baru — `40202297`, `40206716`, `20218349`, `40202250`, `69960746` — lolos installer namun akan diblokir di `/license-invalid`).
   - **Versi aplikasi tidak sinkron:** `install_beta.iss` memakai `2026.33`, sementara `config/updater.php` memakai `2026.34`.

---

## 2. Keputusan Arsitektur (Pendekatan A — Satu Codebase Lintas-OS + `build_linux.ps1` + `linux/`)

Seluruh keputusan desain berikut telah disepakati dan menjadi acuan tunggal implementasi:

1. **Model Deployment:** Instalasi mandiri oleh pengguna/sekolah pada VPS Linux Ubuntu 22.04/24.04 atau Debian 12/13 (1 VPS = 1 sekolah) melalui **1 perintah instalasi native** (`install.sh` + arsip `.tar.gz` di GitHub Releases `Mohdarsana79/newSIKAS-releases`).
2. **Proteksi Kode & Lisensi Ketat:** Kode PHP tetap di-obfuscate penuh menggunakan YAK Pro, skrip Python ARKAS dikompilasi ke bytecode `.pyc` pada server target (tanpa menyisakan `.py` mentah dan dikunci izin file-nya), serta instalasi VPS tetap mewajibkan input & validasi kode NPSN resmi.
3. **Web Stack Native Linux:** Menggunakan **Nginx + PHP 8.3-FPM + Certbot (opsional) + PostgreSQL + LibreOffice Writer & font**. Mendukung akses via IP:Port (HTTP), Domain + SSL Let's Encrypt otomatis (HTTPS), maupun di balik Cloudflare Tunnel.
4. **Alur Update di Linux:** Deteksi rilis terbaru tetap berjalan di UI web (membaca aset `newSIKAS_Linux_*.tar.gz`), sementara eksekusi pembaruan dilakukan aman lewat perintah CLI `sudo newsikas-update` (auto-backup, update atomik, migrasi, reload PHP-FPM, auto-rollback).
5. **Alur Build dari Windows:** Pembuatan paket rilis Linux dilakukan 100% dari laptop Windows lewat `build_linux.ps1` tanpa memerlukan WSL maupun Docker.
6. **Perbaikan Keamanan & Sinkronisasi:** Memindahkan whitelist 16 NPSN ke dalam class di `app/` agar benar-benar ter-obfuscate YAK Pro, menyamakan versi ke `2026.34`, serta mengembalikan `MAIL_USERNAME` dan `MAIL_PASSWORD` di `config/mail.php` ke `env()`.

---

## 3. Unit 1 — Adaptasi Lintas-OS Aplikasi Laravel & Pengamanan Lisensi/Mail

### 3.1 Whitelist NPSN Ter-obfuscate (`newSIKAS/app/Support/LicensedNpsnRegistry.php`)
- Membuat class `App\Support\LicensedNpsnRegistry` di `newSIKAS/app/Support/LicensedNpsnRegistry.php` yang menyimpan daftar lengkap 16 NPSN berlisensi resmi:
  - `40202255`, `60726693`, `40204209`, `40202161`, `40202325`, `40202282`, `40204366`, `40204180`, `40202297`, `40206716`, `20218349`, `40202250`, `70009721`, `69960746`, `20221601`, `69900809`.
- Karena berada di bawah `app/`, file ini diproses penuh oleh YAK Pro dengan `$conf->obfuscate_string_literal = true` sehingga daftar NPSN tidak lagi terlihat dalam bentuk teks biasa di hasil distribusi produksi.
- Menyediakan metode statis `all(): array<int, string>` dan `isValid(string $npsn): bool`.

### 3.2 Command Verifikasi NPSN untuk Installer (`newSIKAS/app/Console/Commands/VerifyNpsnCommand.php`)
- Membuat command Artisan `sikas:verify-npsn {npsn}` dengan opsi `--json`.
- Command membaca `LicensedNpsnRegistry::isValid($npsn)` (dan tetap memperhitungkan `config('license.allowed_npsn', [])` bila diisi untuk keperluan pengujian).
- Mengembalikan exit code `0` jika NPSN valid dan exit code `1` jika tidak valid.
- Digunakan oleh `linux/install.sh` setelah arsip diekstrak sehingga skrip Bash publik tidak pernah mengandung daftar NPSN secara *hardcoded*.

### 3.3 Pembaruan `CheckNpsnLicense` & `config/license.php`
- `newSIKAS/config/license.php`: mengosongkan array `'allowed_npsn' => []` sebagai fallback override (tetap mendukung injeksi konfigurasi saat testing) dan merujuk ke `App\Support\LicensedNpsnRegistry` sebagai sumber utama produksi.
- `newSIKAS/app/Http/Middleware/CheckNpsnLicense.php`: menggabungkan `LicensedNpsnRegistry::all()` dan `(array) config('license.allowed_npsn', [])` menggunakan `array_values(array_unique(...))` dengan tetap mempertahankan perilaku `LICENSE_ENABLED=false`.

### 3.4 Pengamanan Kredensial Email (`newSIKAS/config/mail.php`)
- Mengembalikan konfigurasi `mailers.smtp.username` dan `mailers.smtp.password` di `newSIKAS/config/mail.php` menjadi `env('MAIL_USERNAME')` dan `env('MAIL_PASSWORD')`.
- Menghapus kredensial Gmail yang sebelumnya di-hardcode agar tidak bocor dalam bentuk plain text di paket produksi maupun repositori.
- **Catatan operasional:** App Password Gmail lama yang sempat tersimpan pada `config/mail.php` dan `PANDUAN_DISTRIBUSI_AMAN.md` harus segera di-revoke/rotasi pada pengaturan Google Account pengembang.

### 3.5 Sinkronisasi Versi Aplikasi
- Menyamakan `#define MyAppVersion` pada `install_beta.iss` dan `newSIKAS/config/updater.php` (`'version'`) ke nilai yang identik (`'2026.34'`).

### 3.6 Deteksi Binary PostgreSQL di Linux (`newSIKAS/app/Http/Controllers/DatabaseController.php`)
- Memperbarui `getPostgresBinaryPath(string $binary = 'psql'): string` agar mendukung pencarian otomatis lintas-OS:
  - Saat `PHP_OS_FAMILY === 'Windows'`: tetap menggunakan daftar kandidat direktori Windows + `where.exe`.
  - Saat `PHP_OS_FAMILY !== 'Windows'`: mencari pada `PG_DUMP_PATH` (bila diset di `.env`), `/usr/bin`, `/usr/local/bin`, direktori `/usr/lib/postgresql/*/bin` (diurutkan versi terbaru lebih dulu), serta fallback `ExecutableFinder` / `command -v <binary>`.
- Dengan demikian fitur backup `.rsv` dan restore database di Linux langsung berfungsi tanpa konfigurasi manual `PG_DUMP_PATH`.

### 3.7 Folder Aman `.env` Lintas-OS (`bootstrap/app.php`, `SecureEnvCommand`, `NetworkAccessService`)
- `newSIKAS/bootstrap/app.php`:
  - Di Windows (`PHP_OS_FAMILY === 'Windows'`): tetap memeriksa `%ProgramData%\SIKAS\.env`.
  - Di Linux/Unix (`PHP_OS_FAMILY !== 'Windows'`): memeriksa `/etc/newsikas/.env` (atau override `SIKAS_SECURE_ENV_DIR`), dan jika berkas tersebut ada, memanggil `$app->useEnvironmentPath($secureDir)`.
- `newSIKAS/app/Console/Commands/SecureEnvCommand.php`:
  - Mendukung `--target`, deteksi otomatis default direktori aman per OS (`C:\ProgramData\SIKAS` di Windows, `/etc/newsikas` di Linux), serta mode `--status` dan `--restore` pada kedua OS.
- `newSIKAS/app/Services/NetworkAccessService.php`:
  - `getNetworkSummary()` mengenali lokasi `.env` aman baik `programdata` (Windows) maupun `/etc/newsikas` (Linux, dilaporkan sebagai `secure_etc` / `system`) serta tetap mendukung `updateEnvKeys()` ketika `/etc/newsikas/.env` memiliki kepemilikan `root:www-data` dan izin `0660`.
  - Deteksi IP LAN pada non-Windows menggunakan `hostname -I` / `gethostbynamel()` dengan tetap menghindari error jika perintah sistem dibatasi.

### 3.8 Deteksi & Panduan Update Lintas-OS (`config/updater.php`, `SystemUpdaterService`, `SystemUpdateController`)
- `newSIKAS/config/updater.php`:
  - Menambahkan `'linux_asset_pattern' => '/^newSIKAS_Linux_.*\.tar\.gz$/i'` di bawah kunci `'github'`.
- `newSIKAS/app/Services/SystemUpdaterService.php`:
  - Pada `fetchLatestGithubRelease()`, memilih pola aset berdasarkan `PHP_OS_FAMILY`:
    - Windows: memprioritaskan `/^newSIKAS_(Patch|Update)_.*\.exe$/i` lalu `config('updater.github.asset_pattern')`.
    - Linux: mencari aset yang cocok dengan `config('updater.github.linux_asset_pattern')` (`newSIKAS_Linux_*.tar.gz`) beserta file checksum `.sha256` bila tersedia.
  - Menyertakan metadata platform pada payload hasil pengecekan (`'platform' => PHP_OS_FAMILY === 'Windows' ? 'windows' : 'linux'`, `'update_mode' => PHP_OS_FAMILY === 'Windows' ? 'exe' : 'cli'`, `'cli_command' => 'sudo newsikas-update'`).
  - Memastikan `getCurrentVersion()` tidak bergantung pada `../configapp/install.ini` ketika berjalan di Linux (langsung menggunakan `config('updater.version')`).
- `newSIKAS/app/Http/Controllers/SystemUpdateController.php`:
  - Pada `startOnline()` dan `uploadManual()`: jika `PHP_OS_FAMILY !== 'Windows'`, mengembalikan HTTP `422` JSON dengan pesan instruktif agar administrator menjalankan `sudo newsikas-update` lewat SSH VPS (dan tidak memvalidasi/menjalankan binary `.exe`).

---

## 4. Unit 2 — Engine ARKAS Lintas-OS (Python + SQLCipher)

### 4.1 Konfigurasi & Resolusi Python di `config/arkas.php` dan `ArkasEngineService.php`
- `newSIKAS/config/arkas.php`:
  - Menambahkan `'python_binary' => env('ARKAS_PYTHON_PATH', '')`.
- `newSIKAS/app/Services/ArkasEngineService.php`:
  - Menambahkan metode `resolvePythonExecutable(): ?string`:
    - **Windows:** mengembalikan `storage/app/arkas_engine/python.exe` jika file tersedia.
    - **Linux/Unix:** memeriksa secara berurutan:
      1. Nilai `config('arkas.python_binary')` bila diisi dan `is_file`.
      2. `storage/app/arkas_engine/.venv/bin/python3`
      3. `storage/app/arkas_engine/.venv/bin/python`
      4. `storage/app/arkas_engine/python3`
      5. `ExecutableFinder::find('python3')` (jalur sistem seperti `/usr/bin/python3`).
  - Menambahkan metode `resolveScriptPath(string $engineDir, string $scriptName): ?string`:
    - Mengecek `$engineDir . DIRECTORY_SEPARATOR . $scriptName` (`.py`).
    - Jika tidak ada dan `$scriptName` berakhiran `.py`, otomatis mencari file bytecode dengan nama dasar sama berakhiran `.pyc` (hasil `python3 -m compileall -b` saat instalasi di Linux).
  - Memastikan `buildExecutionEnvironment()` pada non-Windows tetap mewarisi `PATH`, `HOME`, `LANG`, `LC_ALL` yang bersih (tanpa menjalankan PowerShell).
  - Menjaga perilaku `autoDetectWindowsDatabasePath()` dan `autoDetectWindowsDatabasePathFast()` langsung mengembalikan `null` pada non-Windows sehingga mode VPS Linux murni memakai file upload `storage/app/arkas_uploads/arkas.db` (via upload browser atau Agent Sync).

### 4.2 Pembaruan 8 Skrip Python (`newSIKAS/storage/app/arkas_engine/*.py`)
- Berlaku untuk seluruh 8 skrip:
  1. `query.py`
  2. `dump_bku.py`
  3. `dump_reference.py`
  4. `dump_rkas.py`
  5. `dump_rkas_perubahan.py`
  6. `diagnose_arkas.py`
  7. `check_anggaran.py`
  8. `check_penerimaan.py`
- Pada bagian atas masing-masing skrip, mengganti `import sqlite3` menjadi:
  ```python
  try:
      from sqlcipher3 import dbapi2 as sqlite3
  except ImportError:
      import sqlite3
  ```
- **Kompatibilitas mundur Windows:** pada Windows, `sqlcipher3` tidak terpasang di `python.exe` portable sehingga langsung jatuh ke `import sqlite3` (`_sqlite3.pyd` SQLCipher bawaan) dengan perilaku identik 100%.
- **Kompatibilitas Linux:** pada VPS Ubuntu/Debian, `.venv` memuat paket `sqlcipher3` sehingga `PRAGMA cipher_compatibility = 4` dan `PRAGMA key` berjalan identik untuk mendekripsi `arkas.db`.

---

## 5. Unit 3 — Skrip Build Rilis Linux di Windows (`build_linux.ps1`)

Membuat skrip baru `build_linux.ps1` di root proyek (`C:\laragon\www\newSIKAS2\build_linux.ps1`) yang dapat dieksekusi langsung di Windows tanpa WSL maupun Docker, serta tidak menyentuh `protect.ps1` atau `install_demo.iss`.

### 5.1 Output yang Dihasilkan
- Membaca versi aplikasi otomatis dari `newSIKAS/config/updater.php` (misalnya `2026.34`).
- Menghasilkan 2 berkas di `Output/`:
  - `Output/newSIKAS_Linux_<versi_underscore>.tar.gz` (contoh: `Output/newSIKAS_Linux_2026_34.tar.gz`)
  - `Output/newSIKAS_Linux_<versi_underscore>.tar.gz.sha256` (hash SHA-256 format standar `sha256sum`: `<hash>  <filename>`)
- Mengemas arsip menggunakan `C:\Windows\System32\tar.exe` (`tar -czf ...`) agar siap diekstrak oleh GNU `tar` di Ubuntu/Debian.

### 5.2 Tahapan Eksekusi `build_linux.ps1`
1. **Validasi Pra-Build:** memeriksa keberadaan `newSIKAS/public/build/manifest.json` (hasil `npm run build`), `tools/yakpro-po/yakpro-po.php`, `yakpro-po.cnf`, folder `linux/`, `C:\Windows\System32\tar.exe`, dan `php` CLI di PATH.
2. **Staging Clean Copy:** membersihkan folder sementara `wwwroot_linux_dist` & `newSIKAS_temp_linux_php`, lalu menyalin `newSIKAS` via `robocopy` dengan mengecualikan `node_modules`, `.git`, `.github`, `.agents`, `.claude`, `.vscode`, `docs`, `scratch`, `tests`, `public/storage`, `resources/js`, `resources/css`, seluruh data runtime `storage/app/*` (kecuali `arkas_engine`), `storage/logs`, `storage/framework/*`, dan `bootstrap/cache`.
3. **Obfuscation PHP (YAK Pro):** menjalankan YAK Pro pada `newSIKAS` lalu menyalin hasil ter-obfuscate ke `wwwroot_linux_dist` (termasuk `app/Support/LicensedNpsnRegistry.php`).
4. **Safety Restore:** memulihkan `routes`, `database/migrations`, `config`, dan `resources/views` asli agar kompatibel penuh dengan Laravel, lalu membersihkan `database/seeders/DatabaseSeeder.php`, `database/factories`, file konfigurasi dev, dan skrip debug root (`.editorconfig`, `phpunit.xml`, `fix_*.php`, `test_*.php`, dll.).
5. **Pertahankan Data Referensi Awal VPS:** berbeda dengan build Windows yang membawa `dbapp` siap pakai, build Linux **mempertahankan** `database/seeders/ReferensiKodeSeeder.php` serta `database/data/arkas_kode_kegiatan.json` dan `database/data/arkas_rekening_belanja.json` agar database PostgreSQL kosong di VPS baru otomatis terisi 313 Kode Kegiatan & 280 Rekening Belanja.
6. **Sanitasi `arkas_engine` untuk Linux:** menghapus seluruh binary khusus Windows di `wwwroot_linux_dist/storage/app/arkas_engine/` (`*.exe`, `*.dll`, `*.pyd`, `*.cat`, `python311.zip`, `python311._pth`, `LICENSE.txt`, folder `pyarmor_runtime_*`, `__pycache__`) sehingga hanya menyisakan 8 skrip `.py` lintas-OS serta `requirements-linux.txt`.
7. **Sanitasi Aset, Env & Linux Scripts:**
   - Menghapus `public/hot` dan file `*.map` di `public/build`.
   - Menghapus `.env` development agar tidak pernah terbawa, dan menyalin `linux/templates/.env.linux.example` ke root paket.
   - Menyalin folder `linux/` ke dalam arsip rilis (sehingga `newsikas-update` maupun instalasi `--archive` punya template dan skrip utilitas lengkap).
   - Memastikan struktur direktori kosong `storage/app/{arkas_uploads,backups,public,private,temp}`, `storage/framework/{cache,sessions,views}`, `storage/logs`, dan `bootstrap/cache` ada.
8. **Normalisasi Line Endings (LF Tanpa BOM):** mengonversi seluruh berkas teks Linux (`linux/install.sh`, `linux/newsikas-update`, `linux/newsikas-uninstall`, `linux/requirements-linux.txt`, `linux/templates/*`, `artisan`, dan 8 file `storage/app/arkas_engine/*.py`) ke **LF (`\n`) tanpa UTF-8 BOM** sebelum kompresi agar tidak pernah menimbulkan error `\r` di Bash atau Python Linux.
9. **Kompresi & Checksum:** membuat `.tar.gz` dan `.sha256` di `Output/`, kemudian menghapus folder staging sementara `wwwroot_linux_dist`.

---

## 6. Unit 4 — Installer & Utilitas Operasi VPS Ubuntu/Debian (`linux/`)

Membuat direktori `C:\laragon\www\newSIKAS2\linux\` berisi aset berikut:
- `linux/install.sh`
- `linux/newsikas-update`
- `linux/newsikas-uninstall`
- `linux/requirements-linux.txt` (berisi `sqlcipher3-binary`)
- `linux/templates/nginx-site.conf.tpl`
- `linux/templates/php-newsikas.ini`
- `linux/templates/.env.linux.example`

### 6.1 Alur Kerja `linux/install.sh`
Didesain idempoten, `set -euo pipefail`, mendukung mode interaktif sekaligus flag CLI non-interaktif (`--npsn=`, `--domain=`, `--port=`, `--email=`, `--archive=`):

1. **Pre-flight & Swap:**
   - Memastikan dijalankan sebagai `root` (`sudo`).
   - Memeriksa `/etc/os-release`: mendukung **Ubuntu 22.04 / 24.04** dan **Debian 12 / 13** (menolak OS lain dengan pesan jelas).
   - Jika total RAM < 2048 MB dan belum ada swap aktif, otomatis membuat swapfile `/swapfile` ukuran 2 GB agar kompilasi PHP/LibreOffice tidak kehabisan memori.
2. **Instalasi Paket Sistem:**
   - Menambahkan repositori PHP 8.3 (`ppa:ondrej/php` di Ubuntu atau `packages.sury.org/php` di Debian jika `php8.3-fpm` belum tersedia di repo bawaan).
   - Memasang: `nginx`, `postgresql`, `postgresql-client`, `php8.3-fpm`, `php8.3-cli`, `php8.3-pgsql`, `php8.3-mbstring`, `php8.3-xml`, `php8.3-curl`, `php8.3-gd`, `php8.3-zip`, `php8.3-intl`, `php8.3-bcmath`, `php8.3-bz2`, `php8.3-sqlite3`, `python3`, `python3-venv`, `python3-pip`, `curl`, `tar`, `unzip`, `openssl`, `ufw`.
   - Memasang **LibreOffice Writer + font lengkap secara otomatis tanpa tanya**: `libreoffice-writer`, `fonts-liberation`, `fonts-dejavu-core`, `fonts-noto-core`.
3. **Pengunduhan & Ekstraksi Rilis:**
   - Mengunduh rilis terbaru `newSIKAS_Linux_*.tar.gz` dan `.sha256` dari GitHub Releases `Mohdarsana79/newSIKAS-releases` (atau memakai berkas lokal bila `--archive=/path/ke/file.tar.gz` diberikan).
   - Memverifikasi integritas checksum via `sha256sum -c`.
   - Mengekstrak ke direktori staging sementara lalu memindahkan ke `/var/www/newsikas`.
4. **Validasi NPSN Wajib (Menggunakan Binary Ter-obfuscate):**
   - Meminta input kode NPSN (atau dari `--npsn=`).
   - Menjalankan `php /var/www/newsikas/artisan sikas:verify-npsn "$NPSN"`.
   - Jika gagal (exit code != 0), instalasi langsung dihentikan dan folder `/var/www/newsikas` dibersihkan.
5. **Setup PostgreSQL & `/etc/newsikas/.env`:**
   - Membuat role PostgreSQL `newsikas` dengan password acak 32 karakter (`openssl rand -hex 16`) dan database `newsikas` (`ENCODING 'UTF8'`) jika belum ada.
   - Menyimpan konfigurasi produksi di `/etc/newsikas/.env` (dari template `.env.linux.example`), mengisi `APP_URL`, `DB_*`, `APP_NPSN_CODE`, `LICENSE_ENABLED=true`, `TRUSTED_PROXIES=*`, `PG_DUMP_PATH=/usr/bin`, `LIBREOFFICE_PATH=/usr/bin/libreoffice`, `ARKAS_PYTHON_PATH=/var/www/newsikas/storage/app/arkas_engine/.venv/bin/python3`.
   - Mengatur kepemilikan `chown root:www-data /etc/newsikas/.env` dan `chmod 660 /etc/newsikas/.env` (memastikan folder `/etc/newsikas` berizin `750 root:www-data`) agar aman dari akses user biasa namun tetap bisa diperbarui dari Panel Pengaturan Jaringan UI.
6. **Setup Python `.venv` + SQLCipher + Bytecode `.pyc`:**
   - Membuat virtual environment `/var/www/newsikas/storage/app/arkas_engine/.venv`.
   - Memasang `sqlcipher3-binary` dari `requirements-linux.txt`; jika arsitektur bukan `x86_64` atau wheel gagal, otomatis memasang `build-essential python3-dev libsqlcipher-dev` lalu `pip install sqlcipher3`.
   - Menjalankan self-test impor: `.venv/bin/python3 -c "from sqlcipher3 import dbapi2; print('OK')"`.
   - Mengompilasi 8 file `.py` menjadi `.pyc` (`python3 -m compileall -b`) dan **menghapus seluruh berkas `.py` mentah** dari `/var/www/newsikas/storage/app/arkas_engine/`.
   - Mengatur `chown -R root:www-data` dan `chmod 640 *.pyc` pada `arkas_engine`.
7. **Inisialisasi Laravel & Hak Akses:**
   - Mengatur kepemilikan `/var/www/newsikas` ke `www-data:www-data` untuk `storage/` dan `bootstrap/cache/`, serta `root:www-data` (read-only bagi `www-data`) untuk `app/`, `config/`, `routes/`, `vendor/`.
   - Menjalankan sebagai `www-data`: `php artisan key:generate --force`, `php artisan storage:link`, `php artisan migrate --force`, `php artisan db:seed --class=ReferensiKodeSeeder --force`, dan `php artisan optimize`.
8. **Konfigurasi PHP-FPM, Nginx & SSL Certbot:**
   - Memasang `/etc/php/8.3/fpm/conf.d/99-newsikas.ini` (`upload_max_filesize = 550M`, `post_max_size = 560M`, `memory_limit = 512M`, `max_execution_time = 300`, `opcache.enable = 1`, `opcache.memory_consumption = 128`).
   - Memilih mode akses:
     - **Mode Domain + HTTPS:** menulis vhost Nginx dengan `server_name <domain>`, mengaktifkan `certbot --nginx -d <domain> --non-interactive --agree-tos -m <email> --redirect`, dan memperbarui `APP_URL=https://<domain>` serta `FORCE_HTTPS=true` di `/etc/newsikas/.env`.
     - **Mode IP:Port / Cloudflare Tunnel:** menulis vhost Nginx pada port pilihan (default `80` atau `8773`), `APP_URL=http://<ip-vps>:<port>`, `FORCE_HTTPS=false`, `TRUSTED_PROXIES=*`.
   - Mengatur `client_max_body_size 550M;` dan `fastcgi_read_timeout 300;` pada Nginx agar upload chunk `arkas.db` dan restore backup `.rsv` berukuran besar berjalan lancar.
9. **Cron, Utilitas CLI & Firewall:**
   - Memasang `/etc/cron.d/newsikas`: `* * * * * www-data cd /var/www/newsikas && /usr/bin/php artisan schedule:run >> /dev/null 2>&1` untuk menjalankan Auto-Backup Terjadwal.
   - Memasang `/usr/local/bin/newsikas-update` dan `/usr/local/bin/newsikas-uninstall` (`chmod +x`).
   - Jika `ufw` aktif, membuka port HTTP/HTTPS (atau port kustom) dengan tetap memastikan aturan OpenSSH dipertahankan agar tidak mengunci akses VPS.
   - Menampilkan ringkasan instalasi lengkap (URL akses, lokasi `/etc/newsikas/.env`, perintah `sudo newsikas-update`, dan status seluruh service).

### 6.2 Alur Kerja `linux/newsikas-update` (`/usr/local/bin/newsikas-update`)
1. Memastikan hak akses `root`, lalu memeriksa versi terpasang vs rilis terbaru `newSIKAS_Linux_*.tar.gz` di GitHub Releases (atau menerima `--archive=` untuk update offline).
2. Mengunduh arsip + `.sha256` dan memvalidasi checksum sebelum menyentuh instalasi berjalan.
3. Membuat backup database PostgreSQL otomatis via `pg_dump` ke `/var/backups/newsikas/pre-update-<timestamp>.sql.gz`.
4. Mengekstrak paket baru ke `/var/www/newsikas.new`, menyalin ulang `storage/app/arkas_uploads`, `storage/app/backups`, `storage/app/public`, `storage/app/private`, `storage/app/sk_surat`, `storage/app/rekening_koran`, `storage/app/external_storage.json`, dan `.venv` dari instalasi aktif.
5. Mengompilasi skrip `.py` baru menjadi `.pyc` memakai `.venv/bin/python3 -m compileall -b` dan menghapus berkas `.py` mentah.
6. Menyalakan maintenance mode (`php artisan down`), melakukan swap folder atomik (`/var/www/newsikas` → `/var/www/newsikas.prev`, `/var/www/newsikas.new` → `/var/www/newsikas`), lalu menjalankan `php artisan migrate --force`, `php artisan storage:link`, dan `php artisan optimize`.
7. Jika migrasi gagal, otomatis melakukan *rollback* ke `/var/www/newsikas.prev`, menyalakan ulang aplikasi (`php artisan up`), dan melaporkan error.
8. Jika sukses, me-reload `php8.3-fpm` dan `nginx`, menonaktifkan maintenance mode (`php artisan up`), serta menghapus `/var/www/newsikas.prev`.

### 6.3 Alur Kerja `linux/newsikas-uninstall` (`/usr/local/bin/newsikas-uninstall`)
1. Meminta konfirmasi sebelum menghapus aplikasi.
2. Menghapus vhost Nginx, konfigurasi PHP-FPM `99-newsikas.ini`, cron `/etc/cron.d/newsikas`, serta `/var/www/newsikas` dan `/etc/newsikas`.
3. Menanyakan konfirmasi eksplisit kedua secara terpisah sebelum melakukan `DROP DATABASE` dan `DROP ROLE` PostgreSQL (agar data sekolah aman apabila hanya ingin reinstall aplikasi).

---

## 7. Batasan & Non-Scope

- Tidak mengubah `protect.ps1`, `protectdemo.ps1`, atau `install_demo.iss`.
- Tidak mengubah `install_beta.iss` kecuali menyelaraskan `#define MyAppVersion` bila diperlukan saat rilis berikutnya (daftar 16 NPSN di `install_beta.iss` sudah lengkap dan menjadi acuan).
- Tidak mengubah skema tabel bisnis varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
- Tidak menggunakan emulator Wine untuk menjalankan `.exe` di Linux.

---

## 8. Rencana Verifikasi & Pengujian

1. **Pengujian Otomatis PHPUnit (`newSIKAS/tests/Feature/`):**
   - `LicensedNpsnRegistryTest`: memastikan seluruh 16 NPSN valid, NPSN tak terdaftar ditolak, dan command `sikas:verify-npsn` mengembalikan exit code `0`/`1` sesuai ekspektasi.
   - `CrossPlatformLinuxReadinessTest`:
     - Pengujian `DatabaseController::getPostgresBinaryPath()` pada skenario path terkonfigurasi & fallback lintas-OS.
     - Pengujian `ArkasEngineService::resolvePythonExecutable()` dan `resolveScriptPath()` untuk `.venv/bin/python3` serta fallback `.pyc`.
     - Pengujian `SystemUpdaterService` membaca `linux_asset_pattern` dan `SystemUpdateController::startOnline()` menolak eksekusi `.exe` di non-Windows dengan pesan CLI `sudo newsikas-update`.
     - Pengujian `SecureEnvCommand` mendukung `--target` custom (simulasi `/etc/newsikas`).
2. **Kualitas Kode & Build Frontend:**
   - Menjalankan `vendor/bin/pint --test` pada berkas PHP yang berubah.
   - Menjalankan `npm run build` di `newSIKAS/` untuk memastikan aset produksi up-to-date.
   - Menjalankan `composer test` (atau suite PHPUnit terkait + baseline yang relevan).
3. **Verifikasi Build Paket Linux di Windows (`./build_linux.ps1`):**
   - Menjalankan `./build_linux.ps1` sampai selesai (`exit 0`).
   - Memeriksa isi `Output/newSIKAS_Linux_<versi>.tar.gz` via `tar -tzf`:
     - Memastikan **tidak ada** file `*.exe`, `*.dll`, `*.pyd`, `.env` development, `public/hot`, maupun `*.map`.
     - Memastikan `linux/install.sh`, `linux/newsikas-update`, `linux/newsikas-uninstall`, `database/seeders/ReferensiKodeSeeder.php`, dan `database/data/arkas_*.json` ada di dalam arsip.
     - Memverifikasi seluruh skrip `linux/*` dan `*.py` memiliki line ending LF (`\n`) tanpa `\r` dan tanpa BOM.
     - Memverifikasi `app/Support/LicensedNpsnRegistry.php` di dalam arsip benar-benar sudah ter-obfuscate YAK Pro (tidak ada string NPSN plain text).
     - Memverifikasi kecocokan hash pada `Output/newSIKAS_Linux_<versi>.tar.gz.sha256`.
4. **Verifikasi Kompatibilitas Mundur Windows:**
   - Menjalankan `storage\app\arkas_engine\python.exe` pada `query.py` di Windows untuk memastikan blok `try: from sqlcipher3 ... except ImportError: import sqlite3` tetap bekerja mulus dengan `_sqlite3.pyd`.
