# Rencana Implementasi: SIKAS → ARKAS 4 RKAS Auto-Fill Helper

**Tanggal:** 2026-12-21  
**Referensi Desain:** [2026-12-21-sikas-arkas-rkas-autofill-helper-design.md](./2026-12-21-sikas-arkas-rkas-autofill-helper-design.md)  
**Target:** SIKAS (Laravel 13 + Inertia React/TypeScript) + **ARKAS 4.3.3 Desktop (Electron)** di Windows 10/11  
**Strategi Eksekusi:** 4 Fase terisolasi — Backend API SIKAS → UI Download SIKAS → Desktop Helper Python + Unit Tests → Kalibrasi Langsung ARKAS 4.3.3 & Build `.exe`.

---

## Catatan Temuan Codebase (Wajib Diikuti Saat Implementasi)

1. **Isolasi Token Helper vs Token Agent Sync (`ArkasStateStore`):**
   - `app/Services/ArkasStateStore.php` saat ini hanya menyimpan satu `agent.token_hash` (SHA-256) yang dirotasi setiap kali `SIKAS-Arkas-Sync.bat` diunduh.
   - Agar pengunduhan `sikas-helper.json` **tidak mematikan** file `.bat` Agent Sync yang sudah dipakai (dan sebaliknya), tambahkan slot independen `agent.helper_token_hash` + `agent.helper_token_created_at` dengan method `rotateHelperToken()`, `revokeHelperToken()`, dan `hasHelperToken()`.
   - `verifyAgentCredentials()` menerima token yang cocok dengan `token_hash` **atau** `helper_token_hash` (keduanya dicek *constant-time* menggunakan `hash_equals` dan tetap wajib cocok dengan `pin_hash`).
   - `VerifyArkasAgentCredentials` memeriksa apakah salah satu token tersedia (`hasAgentToken() || hasHelperToken()`). Pencabutan token di UI disediakan terpisah/jelas agar tidak memutus tool yang masih digunakan tanpa sengaja.

2. **Lokasi Route Pengaturan & Izin Modul (`path_arkas`):**
   - Seluruh route pengaturan ARKAS (`arkas-tools.*`) berada di `routes/variant.php` (bukan `routes/web.php`).
   - Setiap nama route baru di bawah `arkas-tools.*` wajib didaftarkan di `app/Config/PermissionCatalog.php` (kelompok izin `path_arkas`) dan `app/Services/ActivityLogger.php`.

3. **Sumber Diff pada Sesi Pergeseran (`RkasPergeseranService`):**
   - Snapshot pada `RkasPergeseranService::captureItemsSnapshot()` sudah menyediakan field `kode_id`, `kode_rekening_id`, `kode_rekening`, `rekening_nama`, `kegiatan_label`, `uraian`, `uraian_arkas`, `id_barang_arkas`, `bulan`, `jumlah`, `satuan`, `harga_satuan`, dan `total`.
   - Untuk sesi berstatus **`aktif`** yang belum menyimpan `changes_summary` final, hitung diff *live* dari `baseline_items` terhadap baris RKAS terkini.
   - Untuk sesi berstatus riwayat (**`menunggu_pengesahan`**, **`disetujui`**, **`diajukan`**), baca langsung dari `changes_summary` (`added`, `updated`, `deleted`).

---

## Fase 1: Backend SIKAS — Konfigurasi, Migrasi, Auth Token Independen & API `/arkas-agent/rkas/*`

### Task 1.1: Tambah Konfigurasi Helper di `config/arkas.php`
- File: `config/arkas.php`
- Tambahkan:
  - `'helper_binary_path' => storage_path('app/arkas_helper/SIKAS-ARKAS-Helper.exe')`
  - `'helper_profile_path' => storage_path('app/arkas_helper/profiles/arkas-4.3.3.json')`

### Task 1.2: Siapkan Profil Selector Default Server
- File: `storage/app/arkas_helper/profiles/arkas-4.3.3.json`
- Isi skema awal sesuai bagian 4.2 desain (`profile_version`, `arkas_version`, `updated_at`, `window`, `form_guard`, `forbidden_button_labels`, `selectors`, `timings_ms`).
- Pastikan di `ArkasRkasAutofillService::getProfile()` terdapat fallback ke `base_path('tools/sikas-arkas-helper/profiles/arkas-4.3.3.json')` bila berkas di `storage/app/arkas_helper/profiles/` belum tersedia.
- Cek `.gitignore` agar profil default di `tools/sikas-arkas-helper/profiles/` ter-track di git.

### Task 1.3: Slot Token Independen untuk Helper di `ArkasStateStore` & Middleware
- File:
  - `app/Services/ArkasStateStore.php`
  - `app/Http/Middleware/VerifyArkasAgentCredentials.php`
- Tambahan method di `ArkasStateStore`:
  - `rotateHelperToken(): string` — menghasilkan 64-char hex token baru, simpan SHA-256 ke `agent.helper_token_hash` & timestamp ke `agent.helper_token_created_at`, kembalikan plaintext sekali.
  - `revokeHelperToken(): void` — mengosongkan `agent.helper_token_hash` & `agent.helper_token_created_at`.
  - `hasHelperToken(): bool`
  - `hasAnyAgentToken(): bool` — `hasAgentToken() || hasHelperToken()`.
- Perbarui `verifyAgentCredentials()` agar mencocokkan *constant-time* terhadap `token_hash` maupun `helper_token_hash` + `Hash::check($plainPin, $storedPinHash)`.
- Perbarui `getAgentSummary()` agar menyertakan `has_helper_token` dan `helper_token_created_at`.
- Perbarui `VerifyArkasAgentCredentials::handle()` agar memakai `$this->stateStore->hasAnyAgentToken()`.

### Task 1.4: Migrasi & Model `arkas_autofill_progress`
- File:
  - `database/migrations/2026_12_21_000001_create_arkas_autofill_progress_table.php`
  - `app/Models/ArkasAutofillProgress.php`
- Kolom:
  - `id`, `variant` (`string(32)`), `penganggaran_id` (`unsignedBigInteger`), `mode` (`string(20)`), `pergeseran_id` (`unsignedBigInteger()->default(0)`), `item_key` (`string(64)`), `item_fingerprint` (`string(64)`), `status` (`string(16)`), `device_name` (`string(120)->nullable()`), `marked_at` (`timestamp`), `timestamps`.
- Unique index: `('variant', 'penganggaran_id', 'mode', 'pergeseran_id', 'item_key')` dengan nama eksplisit yang pendek (mis. `arkas_autofill_progress_unique`).

### Task 1.5: Implementasi `app/Services/ArkasRkasAutofillService.php`
- Konstanta: `SUPPORTED_VARIANTS = ['reguler', 'kinerja', 'silpa', 'kinerja_silpa']`.
- Method utama:
  - `getOptions(): array` — mengembalikan daftar tahun anggaran, varian BOSP yang memiliki penganggaran di tahun tersebut, `penganggaran_id`, `has_perubahan`, dan daftar sesi `RkasPergeseran` terurut terbaru.
  - `getQueue(string $variant, int $penganggaranId, string $mode, int $pergeseranId = 0): array` — validasi varian/mode (`422` jika `perubahan` diminta untuk `silpa`/`kinerja_silpa`), ambil & kelompokkan baris RKAS multi-bulan secara deterministik, susun `item_key` & `item_fingerprint`, dukung mode `pergeseran` (diff *live* untuk status `aktif`, `changes_summary` untuk status riwayat) dengan `action_type` (`add` | `update` + `before`/`after` | `delete`), gabungkan dengan `arkas_autofill_progress` untuk status `pending` / `done` / `skipped` / `stale`, dan hitung ringkasan statistik.
  - `saveProgress(array $payload): array` — hapus baris jika `status === 'pending'`; `updateOrCreate` jika `done`/`skipped`; kembalikan status item & ringkasan progres terbaru.
  - `getProfile(?string $arkasVersion = null): array` — memuat JSON profil selector untuk versi ARKAS yang diminta (default `4.3.3`).

### Task 1.6: Controller & Route `/arkas-agent/rkas/*`
- File:
  - `app/Http/Controllers/ArkasRkasAutofillController.php`
  - `routes/web.php` (di dalam grup `Route::prefix('arkas-agent')`)
- Endpoint:
  - `GET /arkas-agent/rkas/options` → `arkas-agent.rkas-options`
  - `GET /arkas-agent/rkas/queue` → `arkas-agent.rkas-queue`
  - `POST /arkas-agent/rkas/progress` → `arkas-agent.rkas-progress`
  - `GET /arkas-agent/rkas/profile` → `arkas-agent.rkas-profile`

### Task 1.7: Feature Test Backend (`tests/Feature/ArkasRkasAutofillTest.php`)
- Skenario uji (berjalan di SQLite `:memory:`):
  1. Autentikasi: tolak tanpa header / token salah (`401`), terima `token_hash` maupun `helper_token_hash`, dan verifikasi rate-limit (`429`).
  2. `options`: mengembalikan 4 varian BOSP (tanpa `bosda`), `has_perubahan`, dan sesi pergeseran.
  3. Pengelompokan multi-bulan: baris bulan sama tergabung jadi 1 kartu terurut Januari–Desember; baris dengan `harga_satuan` atau `uraian_arkas` berbeda tetap terpisah.
  4. Mode `perubahan`: berhasil pada `reguler` & `kinerja`; HTTP `422` pada `silpa` & `kinerja_silpa`.
  5. Mode `pergeseran`: memetakan `added` → `add`, `updated` → `update` (dengan `before` & `after`), `deleted` → `delete` (baik sesi `aktif` maupun `disetujui`).
  6. Tracking progres: simpan `done`/`skipped`, hapus saat reset ke `pending`, tidak duplikat pada `pergeseran_id = 0`, dan otomatis berubah ke `stale` bila nominal/volume di SIKAS dimodifikasi.
  7. `profile`: mengembalikan JSON profil valid lengkap dengan `form_guard`, `forbidden_button_labels`, `selectors`, dan `timings_ms`.

### Verifikasi Fase 1
```powershell
php artisan test --filter=ArkasRkasAutofillTest
vendor/bin/pint --test config/arkas.php app/Services/ArkasStateStore.php app/Http/Middleware/VerifyArkasAgentCredentials.php app/Models/ArkasAutofillProgress.php app/Services/ArkasRkasAutofillService.php app/Http/Controllers/ArkasRkasAutofillController.php routes/web.php database/migrations/2026_12_21_000001_create_arkas_autofill_progress_table.php tests/Feature/ArkasRkasAutofillTest.php
composer test
```

---

## Fase 2: Download Helper & Konfigurasi di SIKAS Web UI

### Task 2.1: Perluas `app/Http/Controllers/ArkasSettingController.php`
- Tambahkan `helper_binary_exists` dan `helper_binary_size` pada respons `getPath()`.
- Tambahkan method:
  - `downloadHelperExe()` — mengirim `SIKAS-ARKAS-Helper.exe` dari `config('arkas.helper_binary_path')` (atau HTTP `404` dengan pesan ramah bila binary belum diunggah/dibuild).
  - `downloadHelperConfig()` — validasi `hasAgentPin()`, panggil `rotateHelperToken()`, lalu kirim file `sikas-helper.json` berisi `server_url`, `sync_token`, `generated_at` (**tanpa PIN**), dengan header `Cache-Control: no-store, no-cache, must-revalidate`.
  - `revokeHelperToken()` — mencabut `helper_token_hash` secara independen.

### Task 2.2: Daftarkan Route di `routes/variant.php`
- `GET /arkas-tools/helper/download-exe` → `arkas-tools.helper-download-exe`
- `POST /arkas-tools/helper/download-config` → `arkas-tools.helper-download-config`
- `DELETE /arkas-tools/helper/token` → `arkas-tools.helper-revoke`

### Task 2.3: Daftarkan Izin & Log Aktivitas
- `app/Config/PermissionCatalog.php`: tambahkan ketiga nama route baru ke kelompok `path_arkas`.
- `app/Services/ActivityLogger.php`: tambahkan deskripsi aktivitas berbahasa Indonesia untuk ketiga route tersebut.

### Task 2.4: UI Download di `resources/js/Components/Arkas/ArkasConfigModal.tsx`
- Tambahkan seksi **"Auto-Fill RKAS ke ARKAS 4 (Desktop Helper)"** pada modal konfigurasi ARKAS:
  - Status ketersediaan `SIKAS-ARKAS-Helper.exe` (+ ukuran file) dan status token Helper (`has_helper_token`, `helper_token_created_at`).
  - Tombol **Unduh `SIKAS-ARKAS-Helper.exe`** (nonaktif bila file belum ada di server).
  - Tombol **Unduh `sikas-helper.json`** (memerlukan PIN aktif; merotasi token Helper tanpa mematikan `.bat` Agent Sync).
  - Tombol **Cabut Token Helper** (bila token Helper aktif).
  - Panduan 3 langkah singkat bagi bendahara.

### Task 2.5: Tambah Test Download & Permission
- Perluas `tests/Feature/ArkasRkasAutofillTest.php` untuk memverifikasi:
  - User tanpa izin `path_arkas` ditolak (`403`).
  - `downloadHelperConfig()` menolak (`422`) bila PIN belum diatur.
  - `downloadHelperConfig()` menghasilkan JSON valid tanpa key `pin`, dan tidak mematikan token `.bat` Agent Sync yang sudah ada.
  - `downloadHelperExe()` mengembalikan `404` ramah saat file tidak ada, dan mengunduh file saat ada.

### Verifikasi Fase 2
```powershell
php artisan test --filter=ArkasRkasAutofillTest
npm run build
```

---

## Fase 3: Desktop Helper Python (`tools/sikas-arkas-helper/`) & Unit Tests

### Task 3.1: Setup Struktur Proyek Python & `.gitignore`
- Buat folder `tools/sikas-arkas-helper/` beserta `requirements.txt` (`requests`, `uiautomation`, `customtkinter`, `pyperclip`, `pytest`, `pyinstaller`).
- Buat virtual environment lokal `tools/sikas-arkas-helper/.venv` dan pasang dependensi.
- Tambahkan entri berikut ke `.gitignore`:
  - `tools/sikas-arkas-helper/.venv/`
  - `tools/sikas-arkas-helper/build/`
  - `tools/sikas-arkas-helper/dist/`
  - `tools/sikas-arkas-helper/__pycache__/`

### Task 3.2: Modul Inti (`config_loader.py`, `api_client.py`, `selector_profile.py`, `matcher.py`)
- `config_loader.py`: auto-load `sikas-helper.json` dari folder executable/cwd + baca/tulis preferensi non-rahasia di `%LOCALAPPDATA%\SIKAS-ARKAS-Helper\settings.json`. Tidak pernah menyimpan PIN.
- `api_client.py`: klien HTTP (`requests.Session`) untuk `POST /arkas-agent/ping`, `GET /arkas-agent/rkas/options`, `GET /arkas-agent/rkas/queue`, `POST /arkas-agent/rkas/progress`, `GET /arkas-agent/rkas/profile`, lengkap dengan pemetaan error ramah `401` / `422` / `429` (`retry_after`) / `5xx` / network.
- `selector_profile.py`: load `profiles/arkas-4.3.3.json` bawaan + sinkronisasi dari `/arkas-agent/rkas/profile` jika versi server lebih baru (fallback lokal bila gagal/offline).
- `matcher.py`: fungsi murni untuk pencocokan kode kegiatan, kode rekening, `uraian_arkas` (`exact` / `ambiguous` / `not_found`), normalisasi nama bulan Januari–Desember, dan format angka harga satuan.

### Task 3.3: Mesin UIA & Inspektor (`uia_inspector.py`, `arkas_uia.py`)
- `uia_inspector.py`: merekam snapshot Accessibility Tree jendela ARKAS 4 aktif (`ControlType`, `Name`, `AutomationId`, `ClassName`, `Depth`, bounding rect) ke file JSON diagnostik.
- `arkas_uia.py`:
  - Deteksi jendela ARKAS 4 berdasarkan `window.title_contains` / `process_name_contains`.
  - Validasi `form_guard` sebelum mengirim keystroke.
  - Alur pengisian per field & penuh (Kegiatan, Rekening, Uraian dengan stop-on-ambiguous/not-found, Harga Satuan, loop Multi-Bulan + tombol `+ Tambah Bulan`).
  - Mendukung kecepatan `normal` dan `slow`.
  - Guardrail wajib: hard-block `forbidden_button_labels`, polling global `ESC` (`GetAsyncKeyState(0x1B)`), dan *window focus guard* sebelum setiap aksi.

### Task 3.4: Antarmuka Floating Side-Panel (`ui_app.py`, `main.py`)
- `main.py`: setup DPI awareness Windows + rotasi log lokal di `%LOCALAPPDATA%\SIKAS-ARKAS-Helper\logs\helper.log` (tanpa pernah mencatat Token/PIN).
- `ui_app.py` (`~380×680 px`, toggle *Always-on-Top*):
  - **Layar Koneksi:** `URL SIKAS`, `Sync Token`, `PIN` (masked), tombol `Hubungkan & Verifikasi`.
  - **Layar Antrean RKAS:** filter `Tahun`, `Varian`, `Mode`, `Sesi Pergeseran`, `Status`, kotak cari, ringkasan `X / Y Selesai`, kartu item + badge `TAMBAH`/`UBAH`/`HAPUS` & `Perlu Cek Ulang`.
  - **Detail Item:** rincian lengkap, perbandingan `Sebelum → Sesudah` (untuk `update`), checkbox bulan, pilihan kecepatan `Normal`/`Lambat`, tombol `Isi Form ARKAS`, `Isi Per Field`, `Tandai Selesai` / `Lewati` / `Reset ke Belum`, serta catatan manual untuk `delete`.
  - Footer log ringkas + tombol `Inspeksi Form ARKAS`.

### Task 3.5: Unit Tests `pytest`
- `tools/sikas-arkas-helper/tests/test_config_loader.py`
- `tools/sikas-arkas-helper/tests/test_matcher.py`
- `tools/sikas-arkas-helper/tests/test_api_client.py`
- `tools/sikas-arkas-helper/tests/test_selector_profile.py`

### Verifikasi Fase 3
```powershell
tools\sikas-arkas-helper\.venv\Scripts\pytest.exe tools\sikas-arkas-helper\tests -v
```

---

## Fase 4: Kalibrasi Langsung ARKAS 4.3.3, Build `.exe` & Verifikasi End-to-End

### Task 4.1: Kalibrasi Langsung dengan `uia_inspector.py`
- Minta pengguna membuka **ARKAS 4.3.3** pada form **Tambah Kegiatan** dan **Ubah Kegiatan**.
- Jalankan `uia_inspector.py` dan analisis Accessibility Tree aktual Electron ARKAS 4.3.3.
- Perbarui `tools/sikas-arkas-helper/profiles/arkas-4.3.3.json` dan salin ke `storage/app/arkas_helper/profiles/arkas-4.3.3.json`.

### Task 4.2: Dry-Run Auto-Fill pada ARKAS 4.3.3
- Uji pengisian 1 item RKAS multi-bulan (minimal 3 bulan) dari SIKAS lokal ke form Tambah Kegiatan ARKAS 4.3.3.
- Verifikasi:
  - Dropdown Kegiatan, Rekening, dan Uraian terpilih akurat (termasuk berhenti kuning jika `uraian_arkas` tidak cocok).
  - Harga Satuan dan seluruh bulan yang dicentang terisi benar.
  - Helper **berhenti tepat sebelum tombol Simpan**.
  - Menekan `ESC` menghentikan proses seketika.
  - Berpindah jendela (`Alt+Tab`) langsung memicu *window focus guard*.

### Task 4.3: Build Portable `.exe` & Distribusi Lokal
- Buat `tools/sikas-arkas-helper/build.spec` dan `tools/sikas-arkas-helper/build_exe.ps1` (PyInstaller `--onefile --windowed --name SIKAS-ARKAS-Helper --add-data "profiles;profiles"`).
- Jalankan build hingga menghasilkan `tools/sikas-arkas-helper/dist/SIKAS-ARKAS-Helper.exe`.
- Salin ke `storage/app/arkas_helper/SIKAS-ARKAS-Helper.exe`.

### Task 4.4: Verifikasi End-to-End
1. Unduh `SIKAS-ARKAS-Helper.exe` dan `sikas-helper.json` dari modal Pengaturan ARKAS di SIKAS.
2. Letakkan keduanya di folder uji terpisah lalu jalankan `.exe` (tanpa terminal).
3. Verifikasi URL & Token terisi otomatis, ketik PIN, muat antrean RKAS, uji `Isi Form ARKAS`, klik Simpan manual di ARKAS, klik `Tandai Selesai`, lalu pastikan status terbarui di database SIKAS.
4. Jalankan regresi akhir:
   ```powershell
   composer test
   npm run build
   ```
