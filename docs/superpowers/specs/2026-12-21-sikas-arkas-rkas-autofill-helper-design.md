# Desain SIKAS → ARKAS 4 RKAS Auto-Fill Helper (Frontend UI Automation)

**Tanggal:** 2026-12-21  
**Status:** Draft untuk Review Pengguna (Belum Dieksekusi)  
**Target Lingkungan:** SIKAS (Laravel 13 + Inertia React/TypeScript, berjalan lokal di PC yang sama maupun online/VPS) dan **ARKAS 4.3.3 Desktop (Electron)** di Windows 10/11.

---

## 1. Latar Belakang, Prinsip Utama & Cakupan

### 1.1 Latar Belakang
Integrasi SIKAS ↔ ARKAS yang sudah ada saat ini (`ArkasRkasSyncService`, `ArkasAgentController`) berfokus pada arah **ARKAS → SIKAS** dengan membaca file `arkas.db` secara *read-only*. Menulis langsung ke `arkas.db` dari luar aplikasi berisiko tinggi menimbulkan korupsi data, melewati validasi internal ARKAS, menghasilkan UUID/relasi yang tidak konsisten, serta mengganggu sinkronisasi ke MARKAS.

Solusi yang dirancang memindahkan arah **SIKAS → ARKAS** ke lapisan antarmuka pengguna (frontend UI) ARKAS 4 melalui sebuah *companion desktop tool* berbasis **Windows UI Automation (UIA)**.

### 1.2 Prinsip Utama
1. **Tidak menyentuh `arkas.db`:** seluruh pengisian dilakukan melalui kontrol UI resmi pada jendela aplikasi ARKAS 4.
2. **Tidak memodifikasi binary/ASAR ARKAS:** tidak mengaktifkan remote debugging Chromium/Electron dan tidak mengubah berkas instalasi ARKAS.
3. **Human-in-the-loop & Full Manual-Trigger:** pengguna membuka form Tambah/Ubah Kegiatan di ARKAS 4 secara mandiri, memilih 1 item di Helper, lalu menekan tombol **Isi Form ARKAS**. Helper mengisi field dan **selalu berhenti sebelum tombol Simpan**.
4. **Tidak pernah menekan Simpan atau Hapus otomatis:** pengguna memeriksa kembali hasil isian di ARKAS, menekan Simpan sendiri, lalu menandai item selesai di Helper.

### 1.3 Cakupan v1
- **Modul:** RKAS (Kertas Kerja / Penganggaran).
- **Varian BOSP (4 varian):** `reguler`, `kinerja`, `silpa`, `kinerja_silpa` (menggunakan `VariantConfig`; `bosda` dikecualikan karena tidak tersinkronisasi dengan ARKAS).
- **Mode RKAS (3 mode):**
  - **RKAS Awal** (`rkas` untuk keempat varian BOSP).
  - **RKAS Perubahan** (`rkas_perubahan` untuk varian yang memilikinya: `reguler` dan `kinerja`).
  - **RKAS Pergeseran** (`RkasPergeseran` pada scope `rkas` dan `rkas_perubahan` untuk keempat varian yang relevan).
- **Distribusi:** 1 file Windows portable `SIKAS-ARKAS-Helper.exe` (*zero-install*, dibangun dengan PyInstaller `--onefile --windowed`).

### 1.4 Non-Goals v1
- Belum mencakup input BKU / Penatausahaan (di luar cakupan v1).
- Tidak melakukan navigasi halaman otomatis antar-tab/menu di ARKAS 4 (pengguna tetap membuka form target secara manual).
- Tidak melakukan *auto-save*, *auto-submit*, atau *auto-delete* data di ARKAS 4.

---

## 2. Arsitektur Sistem, Autentikasi & Distribusi Zero-Install

### 2.1 Dua Komponen Utama
```mermaid
flowchart LR
    A["SIKAS Server (Laravel 13)\nLokal (localhost) / Online (HTTPS)"]
    B["SIKAS-ARKAS-Helper.exe\n(Python 3.12 + PyInstaller)\nFloating Side-Panel Windows"]
    C["ARKAS 4.3.3 Desktop\n(Electron Window)"]

    A <-->|"HTTPS/HTTP REST API\nX-Arkas-Sync-Token + X-Arkas-Sync-Pin"| B
    B -->|"Windows UI Automation (UIA)\n+ Keyboard/Clipboard Fallback"| C
    U["Bendahara / Operator"] -->|"Pilih item & klik Isi Form"| B
    U -->|"Cek hasil & klik Simpan manual"| C
```

1. **Backend SIKAS (Laravel 13):**
   - Menambahkan endpoint API di bawah grup route `/arkas-agent/rkas/*` (memperluas grup `/arkas-agent` yang sudah ada di `routes/web.php`).
   - Menambahkan tabel tracking progres `arkas_autofill_progress`.
   - Menyediakan endpoint web terautentikasi di pengaturan / ARKAS Tools SIKAS untuk mengunduh `SIKAS-ARKAS-Helper.exe` dan `sikas-helper.json`.
2. **Desktop Floating Helper (`tools/sikas-arkas-helper/` → `SIKAS-ARKAS-Helper.exe`):**
   - Source code Python 3.12 terpisah rapi dan modular di direktori `tools/sikas-arkas-helper/`.
   - Dibangun dengan PyInstaller menjadi 1 file executable portable tanpa terminal (`--onefile --windowed`).

### 2.2 Autentikasi & Kompatibilitas Lokal/Online
- Seluruh endpoint `/arkas-agent/rkas/*` menggunakan ulang middleware `App\Http\Middleware\VerifyArkasAgentCredentials` yang sudah ada:
  - Header `X-Arkas-Sync-Token` (token 64 karakter dari `ArkasStateStore`).
  - Header `X-Arkas-Sync-Pin` (PIN 4–6 digit dari `ArkasStateStore`).
  - Rate limiter anti brute-force per IP (maksimal 5 percobaan gagal → dikunci 300 detik, HTTP `429`).
- Karena Helper adalah aplikasi desktop native (bukan JavaScript di browser), pemanggilan API tidak terpengaruh kebijakan CORS maupun *Private Network Access* browser. Alur kerja identik untuk:
  - Lokal: `http://127.0.0.1` / `http://localhost` / URL Laragon.
  - Online/VPS: `https://domain-sekolah.id` (termasuk di balik Cloudflare Tunnel / ngrok / Nginx).

### 2.3 Distribusi Zero-Install ke Sekolah
- Berkas distribusi binary diletakkan di lokasi yang dikonfigurasi pada `config/arkas.php`:
  - `helper_binary_path`: `storage_path('app/arkas_helper/SIKAS-ARKAS-Helper.exe')`
  - `helper_profile_path`: `storage_path('app/arkas_helper/profiles/arkas-4.3.3.json')`
- Pada halaman pengaturan / ARKAS Tools SIKAS (dilindungi izin modul `path_arkas` / `Kelola`, selaras dengan `PermissionCatalog`), tersedia 2 tombol unduh:
  1. **Unduh Helper (`SIKAS-ARKAS-Helper.exe`)** — mengirim file binary executable dari `helper_binary_path` (mengembalikan HTTP `404` dengan pesan informatif jika file belum tersedia di server).
  2. **Unduh Konfigurasi (`sikas-helper.json`)** — menghasilkan JSON dinamis berisi:
     ```json
     {
       "server_url": "https://sikas.sekolah.sch.id",
       "sync_token": "<token-aktif-dari-ArkasStateStore>",
       "generated_at": "2026-12-21T14:15:00+08:00"
     }
     ```
     **PIN tidak pernah dimasukkan ke `sikas-helper.json`.** Saat pengguna menjalankan `SIKAS-ARKAS-Helper.exe`, jika `sikas-helper.json` berada di folder yang sama dengan `.exe`, kolom `URL Server` dan `Sync Token` langsung terisi otomatis; pengguna cukup mengetik **PIN** tiap kali membuka sesi. Input manual URL dan Token tetap tersedia jika file konfigurasi tidak ada.

---

## 3. Spesifikasi Backend API SIKAS & Model Data

### 3.1 Tabel Migrasi `arkas_autofill_progress`
Menyimpan status pengisian manual per item antrean di database SIKAS (PostgreSQL di produksi, SQLite `:memory:` di PHPUnit) tanpa menyentuh `arkas.db`.

| Kolom | Tipe | Keterangan |
| :--- | :--- | :--- |
| `id` | `bigIncrements` | Primary key. |
| `variant` | `string(32)` | `reguler`, `kinerja`, `silpa`, `kinerja_silpa`. |
| `penganggaran_id` | `unsignedBigInteger` | ID record penganggaran pada varian terkait. |
| `mode` | `string(20)` | `awal`, `perubahan`, atau `pergeseran`. |
| `pergeseran_id` | `unsignedBigInteger` (`default 0`) | ID `rkas_pergeserans.id` untuk mode `pergeseran`; **`0`** untuk mode `awal`/`perubahan`. |
| `item_key` | `string(64)` | SHA-256 hex stabil sebagai identitas kartu antrean. |
| `item_fingerprint` | `string(64)` | SHA-256 hex dari seluruh nilai item termasuk daftar bulan & jumlah. |
| `status` | `string(16)` | `done` atau `skipped` (menandai `pending` menghapus baris progress). |
| `device_name` | `string(120)` nullable | Nama laptop/perangkat Windows operator. |
| `marked_at` | `timestamp` | Waktu terakhir status diubah. |
| `created_at` / `updated_at` | `timestamps` | Timestamp Laravel. |

**Unique Constraint:**
```text
UNIQUE (variant, penganggaran_id, mode, pergeseran_id, item_key)
```
> **Catatan kompatibilitas PostgreSQL & SQLite:** `pergeseran_id` wajib `NOT NULL DEFAULT 0` (bukan `NULL`) karena di PostgreSQL dan SQLite nilai `NULL` dianggap berbeda pada unique index dan berpotensi menciptakan baris duplikat saat upsert.

### 3.2 Service `App\Services\ArkasRkasAutofillService`

Bertanggung jawab membentuk opsi filter, mengelompokkan baris RKAS multi-bulan menjadi kartu antrean, memetakan sesi pergeseran, menghitung `item_key` & `item_fingerprint`, serta menggabungkan status dari `arkas_autofill_progress`.

#### Resolusi Varian & Model
- Hanya menerima 4 varian BOSP: `reguler`, `kinerja`, `silpa`, `kinerja_silpa`.
- Menggunakan `VariantConfig::getModelClass('penganggaran', $variant)`, `VariantConfig::getModelClass('rkas', $variant)`, `VariantConfig::getModelClass('rkas_perubahan', $variant)`, dan `VariantConfig::penganggaranFk($variant)`.
- Jika `mode === 'perubahan'` diminta pada varian tanpa `rkas_perubahan` (`silpa`, `kinerja_silpa`), API mengembalikan HTTP `422` dengan pesan jelas.

#### Pengelompokan Multi-Bulan (`awal` & `perubahan`)
Di tabel `rkas` / `rkas_perubahan`, satu item barang/kegiatan disimpan **per baris bulan**. Agar sesuai dengan form Tambah Kegiatan ARKAS 4 yang menerima banyak bulan sekaligus, service mengelompokkan baris dengan kunci kanonik berikut:

1. `kode_id` (int)
2. `kode_rekening_id` (int)
3. `normalized_uraian_target` (`uraian_arkas` jika tidak kosong, fallback ke `uraian`; di-`trim`, spasi ganda diringkas, huruf kecil)
4. `harga_satuan_cents` (`(int) round((float) $row->harga_satuan * 100)`)
5. `normalized_satuan` (`trim` + huruf kecil)

**Rumus Hash:**
- `item_key = hash('sha256', json_encode([variant, mode, pergeseran_id, kode_id, kode_rekening_id, normalized_uraian_target, harga_satuan_cents, normalized_satuan]))`
- `item_fingerprint = hash('sha256', json_encode([kode_kegiatan, kode_rekening, uraian_target, id_barang_arkas, harga_satuan_cents, normalized_satuan, sorted_alokasi_bulanan]))`

**Struktur 1 Kartu Antrean (`queue_item`):**
```json
{
  "item_key": "<64-char-sha256>",
  "item_fingerprint": "<64-char-sha256>",
  "action_type": "add",
  "kode_kegiatan": "03.03.01",
  "nama_kegiatan": "Penyusunan Dokumen Perencanaan Sekolah",
  "kode_rekening": "5.1.02.01.01.0024",
  "nama_rekening": "Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor",
  "uraian": "Kertas HVS A4 70 gram",
  "uraian_arkas": "Kertas HVS A4 70 gram",
  "id_barang_arkas": "12345",
  "harga_satuan": 55000.0,
  "satuan": "Rim",
  "alokasi_bulanan": [
    { "bulan": "Januari", "bulan_num": 1, "jumlah": 2, "subtotal": 110000.0 },
    { "bulan": "April", "bulan_num": 4, "jumlah": 3, "subtotal": 165000.0 }
  ],
  "total_volume": 5,
  "total_anggaran": 275000.0,
  "row_ids": [101, 145],
  "before": null,
  "after": null,
  "progress_status": "pending",
  "progress_marked_at": null,
  "progress_device_name": null
}
```

#### Aturan Status Progres (`progress_status`)
- Tidak ada baris di `arkas_autofill_progress` → `pending`.
- Ada baris dengan `item_fingerprint` sama persis → `done` atau `skipped` sesuai kolom `status`.
- Ada baris (`done` atau `skipped`), tetapi `item_fingerprint` berbeda dari hasil kalkulasi terbaru → **`stale`** (*"Diubah di SIKAS — Perlu Cek Ulang"*).

#### Penanganan Mode Pergeseran (`mode = 'pergeseran'`)
- Membaca record `RkasPergeseran` berdasarkan `pergeseran_id` (dan memvalidasi kecocokan `variant` serta `penganggaran_id`).
- Membaca `changes_summary`:
  - `added` → dikelompokkan dengan aturan multi-bulan yang sama, diberi `action_type: "add"`.
  - `updated` → diberi `action_type: "update"`, menyertakan objek perbandingan `before` dan `after` (berisi kode kegiatan, rekening, uraian, harga satuan, satuan, dan daftar perubahan bulan/jumlah).
  - `deleted` → diberi `action_type: "delete"`, hanya sebagai daftar pengingat manual (tidak ada fungsi hapus otomatis di Helper).
- Urutan pengelompokan `item_key` untuk mode pergeseran menyertakan `action_type` sehingga item tambah/ubah/hapus tidak saling menimpa.

### 3.3 Daftar Endpoint API Baru (`/arkas-agent/rkas/*`)
Ditambahkan di dalam grup `/arkas-agent` pada `routes/web.php` (mewarisi penghapusan middleware session/CSRF/Inertia dan proteksi `VerifyArkasAgentCredentials`), ditangani oleh `App\Http\Controllers\ArkasRkasAutofillController`:

1. **`GET /arkas-agent/rkas/options`**
   - Mengembalikan daftar tahun anggaran yang tersedia beserta varian BOSP aktif, ID `penganggaran_id`, flag `has_perubahan`, dan daftar sesi `pergeseran` (status `aktif`, `menunggu_pengesahan`, `disetujui`, `diajukan`) terurut terbaru.
2. **`GET /arkas-agent/rkas/queue`**
   - Query params tervalidasi:
     - `variant` (`in:reguler,kinerja,silpa,kinerja_silpa`, wajib)
     - `penganggaran_id` (integer, wajib)
     - `mode` (`in:awal,perubahan,pergeseran`, wajib)
     - `pergeseran_id` (integer, wajib jika `mode=pergeseran`)
   - Mengembalikan metadata penganggaran, ringkasan statistik (`total`, `pending`, `done`, `skipped`, `stale`), dan array `items`.
3. **`POST /arkas-agent/rkas/progress`**
   - Payload JSON tervalidasi:
     - `variant`, `penganggaran_id`, `mode`, `pergeseran_id` (opsional, default `0`)
     - `item_key` (string 64), `item_fingerprint` (string 64)
     - `status` (`in:pending,done,skipped`)
     - `device_name` (nullable string max 120)
   - Jika `status === 'pending'`, baris progress dihapus. Jika `done` atau `skipped`, lakukan `updateOrCreate` pada unique key. Mengembalikan status terbaru item dan ringkasan progres terkini.
4. **`GET /arkas-agent/rkas/profile`**
   - Query param opsional: `arkas_version` (default `4.3.3`).
   - Mengembalikan JSON profil selector UI (`profile_version`, `arkas_version`, `updated_at`, `window`, `form_guard`, `forbidden_button_labels`, `selectors`, `timings_ms`) dari `helper_profile_path`.

### 3.4 Endpoint Web Terautentikasi (Download di SIKAS)
Ditambahkan pada pengaturan ARKAS di SIKAS (middleware `auth` + izin modul `path_arkas` / `Kelola`, selaras dengan `PermissionCatalog`):
- `GET /arkas-helper/download-exe` — mengunduh `SIKAS-ARKAS-Helper.exe`.
- `GET /arkas-helper/download-config` — mengunduh `sikas-helper.json` berisi `server_url` dan `sync_token` aktif (tanpa PIN). Jika token belum dibuat di `ArkasStateStore`, kembalikan HTTP `422` dengan instruksi agar mengaktifkan token Agent Sync terlebih dahulu.

---

## 4. Arsitektur Desktop Helper Python (`tools/sikas-arkas-helper/`)

### 4.1 Struktur Direktori & Tanggung Jawab Modul
```text
tools/sikas-arkas-helper/
├── main.py                    # Entry point, setup logging & inisialisasi GUI
├── config_loader.py           # Auto-load sikas-helper.json & preferensi non-rahasia lokal
├── api_client.py              # Klien HTTP REST ke /arkas-agent/*
├── selector_profile.py        # Loader profil JSON (arkas-4.3.3.json) + sync dari server
├── matcher.py                 # Normalisasi & exact/code matching dropdown ARKAS
├── arkas_uia.py               # Mesin UI Automation (UIA + fallback keyboard/clipboard)
├── uia_inspector.py           # Alat diagnostik snapshot Accessibility Tree ARKAS 4.3.3
├── ui_app.py                  # Floating Side-Panel GUI (CustomTkinter/Tkinter)
├── profiles/
│   └── arkas-4.3.3.json       # Profil selector default bawaan (terverifikasi pada 4.3.3)
├── tests/
│   ├── test_config_loader.py
│   ├── test_matcher.py
│   ├── test_api_client.py
│   └── test_selector_profile.py
├── requirements.txt           # requests, uiautomation, customtkinter, pyperclip, pytest, pyinstaller
├── build.spec                 # Konfigurasi PyInstaller --onefile --windowed
└── build_exe.ps1              # Skrip build menjadi dist/SIKAS-ARKAS-Helper.exe
```

- **`main.py`**: menyiapkan logging rotasi di `%LOCALAPPDATA%\SIKAS-ARKAS-Helper\logs\helper.log` (tanpa pernah mencatat Token maupun PIN ke log), menginisialisasi DPI awareness Windows agar elemen UIA tajam pada skala 100%/125%/150%, lalu membuka `ui_app.py`.
- **`config_loader.py`**: mencari `sikas-helper.json` di direktori executable (atau `cwd` saat dev), memuat `server_url` & `sync_token`, serta menyimpan preferensi ringan (ukuran/posisi jendela, `always_on_top`, kecepatan ketik) di `%LOCALAPPDATA%\SIKAS-ARKAS-Helper\settings.json`. **Tidak pernah menyimpan PIN ke disk.**
- **`api_client.py`**: membungkus `requests.Session` dengan header `X-Arkas-Sync-Token`, `X-Arkas-Sync-Pin`, dan `Accept: application/json`, timeout terkontrol, serta pemetaan pesan error ramah untuk `401` (Token/PIN salah), `429` (rate limit + tampilkan `retry_after`), `422` (validasi), `5xx`, dan kegagalan jaringan/TLS.
- **`selector_profile.py`**: memuat profil bawaan `profiles/arkas-4.3.3.json`, lalu saat terkoneksi mencoba mengambil versi terbaru dari `GET /arkas-agent/rkas/profile`. Jika `profile_version` di server lebih baru dan valid, simpan ke cache lokal `%LOCALAPPDATA%\SIKAS-ARKAS-Helper\profiles\`; jika server tidak bisa dijangkau/gagal, fallback aman ke profil bawaan.
- **`matcher.py`**: fungsi murni (mudah diuji unit test tanpa jendela ARKAS) untuk mengekstrak & membandingkan:
  - Kode kegiatan (`03.03.01` vs `03.03.01.`).
  - Kode rekening (`5.1.02.01.01.0024`).
  - Teks `uraian_arkas` (normalisasi spasi/tanda baca/case) dengan deteksi *ambiguous match* jika lebih dari 1 opsi katalog sama persis.
  - Format angka harga satuan dan nama bulan Januari–Desember.
- **`arkas_uia.py`**: mesin eksekusi UI Automation berbasis `uiautomation` (COM Windows):
  - Mencari jendela utama ARKAS berdasarkan judul/proses dari profil JSON.
  - Memastikan form target RKAS sedang terbuka sebelum mengetik apa pun.
  - Menggunakan strategi pengisian aman: fokus elemen → bersihkan nilai (`Ctrl+A` → `Backspace`) → ketik/tempel nilai → tunggu daftar dropdown → verifikasi kecocokan via `matcher.py` → pilih opsi.
  - Mendukung 2 profil kecepatan: **Normal** dan **Lambat** (mengalikan jeda tunggu antar-langkah untuk laptop berspesifikasi rendah).
  - Menyertakan *window focus guard* dan *ESC abort monitor* (`ctypes.windll.user32.GetAsyncKeyState(0x1B)`).
- **`uia_inspector.py`**: utilitas diagnostik yang dipanggil dari tombol **"Inspeksi Form ARKAS"** di Helper. Merekam struktur Accessibility Tree (`ControlType`, `Name`, `AutomationId`, `ClassName`, kedalaman elemen) jendela ARKAS aktif ke file JSON di folder logs/Downloads agar kalibrasi selector awal ARKAS 4.3.3 dan pembaruan saat ARKAS naik versi menjadi cepat dan akurat.
- **`ui_app.py`**: Floating Side-Panel (~`380×680 px`, opsi **Always-on-Top**):
  - **Layar Koneksi:** input `URL SIKAS`, `Sync Token`, `PIN` (masked), tombol `Hubungkan & Verifikasi` (`POST /arkas-agent/ping`).
  - **Layar Antrean RKAS:**
    - Filter: `Tahun`, `Varian BOSP`, `Mode` (`Awal` / `Perubahan` / `Pergeseran`), pemilih `Sesi Pergeseran` (saat mode Pergeseran), `Status` (`Semua` / `Belum` / `Selesai` / `Lewati` / `Perlu Cek Ulang`), dan kolom pencarian teks.
    - Ringkasan progres (`X / Y Selesai`) + daftar kartu item dengan badge status dan badge aksi Pergeseran (`TAMBAH` / `UBAH` / `HAPUS`).
    - **Panel Detail Item Terpilih:**
      - Info lengkap Kegiatan, Rekening, Uraian, Harga Satuan, Satuan, Total Anggaran.
      - Untuk `action_type=update`: tampilan ringkas perbandingan **Sebelum → Sesudah**.
      - Daftar checkbox bulan (`Januari`–`Desember`) sehingga pengguna dapat memilih sebagian bulan bila sisanya sudah ada di ARKAS.
      - Dropdown kecepatan ketik (`Normal` / `Lambat`).
      - 3 tombol utama: **`Isi Form ARKAS`**, **`Isi Per Field`** (popover tombol individual: Kegiatan, Rekening, Uraian, Harga, Bulan), dan **`Tandai Selesai`** (plus aksi sekunder `Lewati` / `Reset ke Belum`).
      - Untuk `action_type=delete`: tombol `Isi Form ARKAS` dinonaktifkan dan diganti catatan pengingat penghapusan manual + tombol `Tandai Selesai`.
    - Panel log aktivitas singkat di bagian bawah + tombol **`Inspeksi Form ARKAS`**.

### 4.2 Skema Profil Selector JSON (`profiles/arkas-4.3.3.json`)
Setiap elemen UI didefinisikan secara deklaratif sehingga pembaruan struktur UI ARKAS tidak selalu menuntut kompilasi ulang `.exe`:

```json
{
  "profile_version": "1.0.0",
  "arkas_version": "4.3.3",
  "updated_at": "2026-12-21",
  "window": {
    "title_contains": ["ARKAS"],
    "process_name_contains": ["arkas"]
  },
  "form_guard": {
    "expected_labels": ["Kegiatan", "Rekening Belanja", "Uraian", "Harga Satuan"]
  },
  "forbidden_button_labels": [
    "Simpan",
    "Masukkan ke Anggaran",
    "Hapus",
    "Ya, Hapus"
  ],
  "selectors": {
    "kegiatan_input": { "control_type": "ComboBoxControl", "name_contains": ["Kegiatan"], "strategy": "label_sibling" },
    "rekening_input": { "control_type": "ComboBoxControl", "name_contains": ["Rekening"], "strategy": "label_sibling" },
    "uraian_input": { "control_type": "EditControl", "name_contains": ["Uraian"], "strategy": "label_sibling" },
    "harga_satuan_input": { "control_type": "EditControl", "name_contains": ["Harga"], "strategy": "label_sibling" },
    "tambah_bulan_button": { "control_type": "ButtonControl", "name_contains": ["Tambah Bulan"] },
    "bulan_select": { "control_type": "ComboBoxControl", "name_contains": ["Bulan"] },
    "jumlah_input": { "control_type": "EditControl", "name_contains": ["Jumlah", "Volume"] },
    "satuan_input": { "control_type": "ComboBoxControl", "name_contains": ["Satuan"] }
  },
  "timings_ms": {
    "normal": { "after_focus": 120, "after_type": 250, "dropdown_wait": 2500, "poll_interval": 150, "after_select": 250 },
    "slow": { "after_focus": 250, "after_type": 450, "dropdown_wait": 5000, "poll_interval": 250, "after_select": 500 }
  }
}
```
> **Catatan:** selector final pada `profiles/arkas-4.3.3.json` akan dikalibrasi menggunakan hasil rekaman langsung `uia_inspector.py` terhadap aplikasi **ARKAS 4.3.3** saat tahap implementasi sebelum `.exe` dibuild.

---

## 5. Alur Eksekusi Auto-Fill, Penanganan Error & Safety Guardrails

### 5.1 Urutan Pengisian 1 Item (`action_type = "add"`)
1. Validasi pra-eksekusi: jendela ARKAS ditemukan, berada di layar, dan `form_guard` mengonfirmasi form RKAS terbuka.
2. **Kegiatan** *(searchable dropdown)*: fokus input → ketik **kode kegiatan** (mis. `03.03.01`) → tunggu opsi muncul → pilih opsi yang kodenya cocok persis.
3. **Rekening Belanja** *(searchable dropdown)*: fokus input → ketik **kode rekening** (mis. `5.1.02.01.01.0024`) → tunggu opsi muncul → pilih opsi yang kodenya cocok persis.
4. **Uraian** *(katalog/autocomplete)*: fokus input → ketik/tempel `uraian_arkas` → tunggu daftar muncul:
   - Jika tepat 1 opsi cocok persis → pilih opsi tersebut.
   - Jika **0 opsi cocok persis** atau **> 1 opsi ambigu** → **berhenti di field Uraian**, tampilkan peringatan kuning *"Uraian tidak cocok persis — silakan pilih manual di ARKAS, lalu gunakan Isi Per Field untuk Harga & Bulan"*. Tidak pernah memilih opsi tebakan.
5. **Harga Satuan**: fokus input → bersihkan nilai lama → isi nominal sesuai format ARKAS 4.3.3 (diuji saat kalibrasi).
6. **Multi-Bulan** (untuk setiap bulan yang dicentang):
   - Baris ke-1: pilih `Bulan`, isi `Jumlah`, isi/pilih `Satuan` jika belum otomatis terisi oleh katalog.
   - Baris ke-2 dst.: klik tombol **+ Tambah Bulan**, tunggu baris baru muncul, lalu isi `Bulan`, `Jumlah`, dan `Satuan`.
7. Selesai: tampilkan banner hijau *"Form terisi — silakan periksa kembali di ARKAS lalu klik Simpan secara manual."* Helper **tidak** menyentuh tombol Simpan.

### 5.2 Alur Mode Ubah (`action_type = "update"`) & Mode Hapus (`action_type = "delete"`)
- **`update`:** pengguna membuka form **Edit** item terkait di ARKAS. Helper menyediakan pengisian selektif (hanya field yang berubah dibandingkan objek `before`, atau seluruh field melalui tombol `Isi Per Field`). Pengguna memeriksa selisih `Sebelum → Sesudah`, menekan Simpan di ARKAS, lalu klik `Tandai Selesai`.
- **`delete`:** hanya menampilkan instruksi item yang harus dihapus manual oleh pengguna di ARKAS + checkbox pengingat `Tandai Selesai`.

### 5.3 Safety Guardrails Wajib
1. **Hard-Block Tombol Konfirmasi/Hapus:** helper menolak mengklik kontrol tombol apa pun yang labelnya cocok dengan `forbidden_button_labels` (`Simpan`, `Masukkan ke Anggaran`, `Hapus`, `Ya, Hapus`, case-insensitive).
2. **Global Abort `ESC`:** di antara setiap langkah dan di dalam loop tunggu dropdown, Helper memeriksa tombol `ESC`. Jika ditekan, eksekusi langsung dihentikan dengan status *"Dibatalkan pengguna (ESC)"*.
3. **Window Focus Guard:** tepat sebelum setiap aksi ketik/klik/tempel, Helper memeriksa apakah jendela aktif (*foreground window*) masih merupakan jendela ARKAS. Jika pengguna berpindah aplikasi (`Alt+Tab`), eksekusi langsung berhenti agar tidak salah ketik ke aplikasi lain.
4. **Proteksi Data Kredensial:** `sync_token` dan `PIN` di-masking pada UI dan tidak pernah ditulis ke file log. PIN tidak pernah disimpan ke disk.

### 5.4 Penanganan Error
| Kondisi | Perilaku Helper |
| :--- | :--- |
| ARKAS 4 belum terbuka | Tampilkan pesan merah jelas; jangan mengirim keystroke apa pun. |
| Form RKAS belum terbuka | Tampilkan pengingat: *"Silakan buka form Tambah/Ubah Kegiatan di ARKAS terlebih dahulu."* |
| Dropdown timeout / jaringan ARKAS lambat | Hentikan di field terkait, sarankan ubah kecepatan ke **Lambat** atau gunakan **Isi Per Field**. |
| Uraian tidak cocok persis / ambigu | Berhenti di field Uraian dengan peringatan kuning; biarkan pengguna memilih manual. |
| HTTP `401` (Token dicabut / PIN salah) | Kembali ke Layar Koneksi dengan pesan dari server SIKAS. |
| HTTP `429` (Terlalu banyak gagal login) | Tampilkan hitung mundur `retry_after` detik sesuai respon `VerifyArkasAgentCredentials`. |
| Item berubah di SIKAS (`stale`) | Tampilkan badge kuning **"Perlu Cek Ulang"** di antrean agar tidak terlewat. |
| Koneksi terputus saat `Tandai Selesai` | Antrean lokal tetap menampilkan error & tombol **Coba Lagi**; tidak mengubah status diam-diam. |

---

## 6. Strategi Pengujian, Kalibrasi ARKAS 4.3.3 & Kriteria Selesai

### 6.1 Backend Laravel (PHPUnit)
Buat feature test `tests/Feature/ArkasRkasAutofillTest.php` (berjalan di SQLite `:memory:` via `composer test` / `php artisan test --filter=ArkasRkasAutofillTest`):
- Autentikasi: tolak tanpa header / token salah (`401`), verifikasi rate-limit (`429`).
- Endpoint `options`: mengembalikan 4 varian BOSP (tanpa `bosda`), status `has_perubahan`, dan sesi pergeseran.
- Pengelompokan multi-bulan: beberapa baris bulan identik tergabung menjadi 1 `queue_item` berurutan Januari–Desember; baris dengan `harga_satuan` atau `uraian_arkas` berbeda tetap terpisah.
- Mode `perubahan`: berhasil untuk `reguler` & `kinerja`, mengembalikan `422` untuk `silpa` & `kinerja_silpa`.
- Mode `pergeseran`: memetakan `added` → `add`, `updated` → `update` (lengkap dengan `before`/`after`), `deleted` → `delete`.
- Tracking progres: upsert `done`/`skipped`, hapus saat reset `pending`, transisi otomatis ke `stale` ketika nominal/volume di SIKAS berubah, dan tidak duplikat pada `pergeseran_id = 0`.
- Endpoint `profile`: mengembalikan JSON profil selector valid.
- Endpoint web download: menolak user tanpa izin `path_arkas`, menghasilkan `sikas-helper.json` tanpa field `pin`.

### 6.2 Helper Python (`pytest`)
Unit test di `tools/sikas-arkas-helper/tests/`:
- `test_config_loader.py`: auto-load `sikas-helper.json`, memastikan PIN tidak pernah tersimpan ke disk.
- `test_matcher.py`: pencocokan kode kegiatan, kode rekening, `uraian_arkas` exact vs ambigu vs tidak cocok, normalisasi bulan & harga.
- `test_api_client.py`: mocking response `200`, `401`, `429`, `422`, dan network error.
- `test_selector_profile.py`: load lokal, pembaruan dari server jika versi lebih baru, fallback saat server gagal.

### 6.3 Kalibrasi Langsung ARKAS 4.3.3 & Verifikasi Build `.exe`
1. Buka **ARKAS 4.3.3** di laptop pengembangan pada form **Tambah Kegiatan** dan **Ubah Kegiatan**.
2. Jalankan `uia_inspector.py` untuk merekam Accessibility Tree aktual kedua form tersebut.
3. Perbarui `profiles/arkas-4.3.3.json` agar sesuai kontrol aktual ARKAS 4.3.3 (termasuk cara Electron mengekspos dropdown searchable dan format input angka rupiah).
4. Uji *dry-run* pengisian 1 item multi-bulan (minimal 3 bulan) dari SIKAS lokal → pastikan seluruh field terisi benar dan Helper **berhenti tepat sebelum Simpan**, lalu uji tombol darurat `ESC` dan *window focus guard* (`Alt+Tab`).
5. Jalankan `build_exe.ps1` untuk menghasilkan `SIKAS-ARKAS-Helper.exe` portable; uji dijalankan tanpa jendela terminal dengan `sikas-helper.json` di folder yang sama.

### 6.4 Kriteria Selesai (Definition of Done)
- Seluruh test PHPUnit dan `pytest` lulus tanpa error.
- `SIKAS-ARKAS-Helper.exe` berjalan portable di Windows 10/11, terhubung ke SIKAS lokal dan online dengan Token+PIN yang sama seperti Agent Sync.
- Mendukung 4 varian BOSP (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`) untuk mode **Awal**, **Perubahan**, dan **Pergeseran**.
- Terverifikasi mengisi form **ARKAS 4.3.3** dengan benar, berhenti sebelum tombol Simpan, menghormati `ESC` dan *window focus guard*, serta tidak menyentuh `arkas.db`.
