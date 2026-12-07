# Spesifikasi Desain: Skalabilitas Storage & Backup Bertahap (Opsi C — 4 Fase)

- **Tanggal:** 2026-12-03
- **Status:** Disetujui untuk Implementasi Bertahap (Fase 1 Aktif)
- **Target Lingkungan:** Dominan Desktop/Lokal (Inno Setup / Laragon) & tetap mendukung Server Online / VPS
- **Konteks Masalah:** Arsip cadangan `.rsv` saat ini mengemas seluruh database dan seluruh folder `storage/app/public` + `storage/app/private` ke dalam satu file ZIP setiap kali backup berjalan. Ketika arsip foto/PDF/Word tumbuh mencapai ~2 GB:
  1. Validasi restore (`max:2097152` KB = 2 GB) langsung menolak pemulihan berkas.
  2. Retensi auto-backup (default 14 file) + sinkronisasi folder menggandakan pemakaian disk (`14 × 2 GB = 28 GB` hingga `56 GB`).
  3. Kompresi ulang file biner (`.pdf`, `.jpg`, `.png`, `.docx`) membebani CPU tanpa penghematan ukuran berarti dan berisiko timeout.
  4. Unggahan ke Google Drive API terancam batas waktu dan kuota gratis 15 GB karena belum ada retensi otomatis di sisi cloud.

---

## 1. Peta Klasifikasi Storage SIKAS (Hasil Audit Kode)

| Kategori | Direktori Aktual | Sifat & Ukuran |
| :--- | :--- | :--- |
| **Esensial / Ringan** | `database.sql`, `public/kop_surat`, `public/rekening_koran_logos`, `public/spj_cover_photos`, `public/templates`, `private/kwitansi_templates`, `private/spj_templates` (+ sub-template lainnya), `private/sk_surat/templates` | Kecil (**5–30 MB**), kritikal, berubah rutin |
| **Arsip Media Berat** | `public/bap_dokumentasi`, `private/rekening_koran_arsip`, `private/spj_attachments`, `private/sk_surat/archives` | Besar (ratusan MB – multi-GB), statis setelah diunggah |
| **Non-Backup (Temporer/Engine)** | `storage/app/temp`, `storage/app/arkas_uploads`, `storage/app/libreoffice`, `storage/app/backups` | Tidak disertakan ke `.rsv`; perlu pembersihan berkala |

> **Prinsip keamanan:** Mode **Ringan (`light`)** memakai *daftar pengecualian eksplisit* (`HEAVY_MEDIA_PUBLIC_EXCLUDES` dan `HEAVY_MEDIA_PRIVATE_EXCLUDES`) terhadap 4 folder media berat di atas, bukan allowlist kaku. Fitur baru yang menyimpan aset/template di luar 4 folder berat tersebut tetap aman ikut ter-backup.

---

## 2. Roadmap 4 Fase (Opsi C)

1. **Fase 1 (Fokus Saat Ini):** Backup Terpisah (`light` vs `full`), Optimasi `ZipArchive::CM_STORE`, Sinkronisasi Media Inkremental ke Folder Lokal (`media_archive/`), dan Retensi Otomatis di Google Drive.
2. **Fase 2:** Auto-Kompresi & Resize Gambar saat Upload (`ImageOptimizationService` via PHP `GD` + `EXIF`) di upload BAP, Rekening Koran, Cover SPJ, Kop Surat + peringatan UI untuk PDF scan > 10 MB.
3. **Fase 3:** Restore Aman > 2 GB (Chunked Upload Restore untuk VPS/browser + Restore Langsung dari File Lokal untuk Desktop/Laragon + cek `disk_free_space` + urutan restore DB sebelum menimpa storage).
4. **Fase 4:** Dashboard Monitor Storage per Kategori, Pembersih `temp` & File Orphan, serta Ekspor/Arsip Media per Tahun Anggaran.

---

## 3. Desain Detail Fase 1

### 3.1 Skema Database

Migrasi `2026_12_03_220000_add_backup_mode_and_media_sync_to_backup_tables.php` (kompatibel PostgreSQL & SQLite `:memory:`):

- **`backup_settings`:**
  - `backup_mode` (`string(16)`, default `'light'`) — mode arsip default untuk auto-backup (`'light'` | `'full'`).
  - `sync_media_incremental` (`boolean`, default `false`) — salin folder media berat secara inkremental ke `<local_sync_path>/media_archive/` saat mode `'light'`.
  - `gdrive_apply_retention` (`boolean`, default `true`) — terapkan pembersihan berkas `auto_backup_*.rsv` lama di folder Google Drive tujuan.
- **`backup_runs`:**
  - `backup_mode` (`string(16)`, default `'light'`) — mode backup yang dijalankan pada run tersebut.
  - `gdrive_pruned_count` (`unsignedInteger`, default `0`) — jumlah berkas `auto_backup_*.rsv` lama yang dibersihkan dari Google Drive.
  - `media_synced_count` (`unsignedInteger`, default `0`) — jumlah berkas media baru/berubah yang disalin secara inkremental.

### 3.2 Mesin Arsip (`DatabaseController`)

- Konstanta eksplisit:
  - `HEAVY_MEDIA_PUBLIC_EXCLUDES = ['bap_dokumentasi']`
  - `HEAVY_MEDIA_PRIVATE_EXCLUDES = ['rekening_koran_arsip', 'spj_attachments', 'sk_surat/archives']`
  - `PRECOMPRESSED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'docx', 'xlsx', 'pptx', 'zip', 'gz', 'bz2', '7z', 'rar', 'mp4', 'mov', 'avi', 'mp3']`
- **`addFolderToZip(...)`:**
  - Berkas dengan ekstensi pada `PRECOMPRESSED_EXTENSIONS` diatur ke `ZipArchive::CM_STORE` (tanpa re-kompresi CPU), sementara `database.sql` dan `manifest.json` tetap dikompresi (`CM_DEFLATE`).
- **`createBackupArchive(?string $customPrefix = null, string $mode = BackupSetting::MODE_FULL)`:**
  - Mode `'light'` mengecualikan 4 folder media berat saat memanggil `addFolderToZip`.
  - `manifest.json` v1.1 menyimpan `backup_mode` dan `excluded_media_dirs` (100% kompatibel mundur dengan restore `.rsv` v1.0).
  - Karena `extractZipSubdir` melakukan *merge & overwrite*, restore arsip `'light'` memulihkan database dan template tanpa menghapus media lokal yang sudah ada.
- **Estimasi Ukuran & Deteksi Mode:**
  - `computeStorageEstimates(int $dbSizeBytes)` menghitung estimasi ukuran paket `Ringan`, `Penuh`, dan total `Arsip Media Berat` untuk ditampilkan di UI.
  - `getBackupFiles()` membaca `manifest.json` dari masing-masing arsip untuk menandai badge `light`, `full`, atau `sql`.

### 3.3 Sinkronisasi Media Inkremental & Retensi Google Drive

- **`AutoBackupService::syncMediaIncrementalToLocalFolder(...)`:**
  - Hanya menyalin berkas dari 4 folder media berat ke `<local_sync_path>/media_archive/{public|private}/...`.
  - Membandingkan ukuran berkas dan `mtime` (toleransi <= 2 detik); berkas identik dilewati (`skipped`), sedangkan berkas baru/berubah disalin secara atomik (`.tmp` -> `rename`) lalu `touch($dest, $srcMtime)`.
- **`GoogleDriveSyncService::pruneOldAutoBackups(...)`:**
  - Memindai folder Google Drive (`q = "'{$folderId}' in parents and trashed = false"`), hanya memfilter berkas dengan pola nama `/^auto_backup_[A-Za-z0-9_-]+\.rsv$/`.
  - Mengurutkan terbaru -> terlama, selalu melindungi berkas terbaru (indeks `0`) dan berkas yang baru diunggah, lalu menghapus kelebihan batas `retention_max_files` atau umur `retention_max_days`. Tidak pernah menyentuh backup manual.

### 3.4 Antarmuka Pengguna (UI)

- **Backup Manual (`Backup/Index.tsx` & `MobileBackupView.tsx`):**
  - Pemilih mode `Ringan (DB + Template & Kop)` vs `Penuh (All-in-One + Media)` beserta estimasi ukuran.
  - Badge `Ringan` / `Penuh` / `SQL` di daftar riwayat berkas backup.
  - Informasi aman di modal Restore bahwa arsip `Ringan` tidak menghapus file media lokal yang ada.
- **Auto-Backup (`AutoBackupPanel.tsx`):**
  - Pemilih mode paket Auto-Backup (`Ringan` default/direkomendasikan vs `Penuh`).
  - Opsi **Sinkronisasi Media Inkremental** (muncul saat mode `Ringan` dan folder lokal terisi).
  - Opsi **Retensi Otomatis Google Drive** pada kartu Cloud API.
  - Banner peringatan proaktif bila user memilih `Penuh` + `Google Drive API` ketika media berat > 500 MB.

### 3.5 Rencana Pengujian Fase 1

- Unit test `BackupStorageArchiveTest`: memastikan `CM_STORE` diterapkan untuk file biner terkompresi dan `CM_DEFLATE` untuk `database.sql`, serta verifikasi pengecualian folder berat pada mode `light`.
- Feature test `AutoBackupTest`: persistensi pengaturan baru (`backup_mode`, `sync_media_incremental`, `gdrive_apply_retention`), pengujian `syncMediaIncrementalToLocalFolder()`, dan pengujian `GoogleDriveSyncService::pruneOldAutoBackups()` via `Http::fake()`.
- Verifikasi migrasi PostgreSQL, `composer test`, dan `npm run build` (`tsc && vite build`).


---

## 4. Desain Detail Fase 2: Auto-Kompresi & Resize Gambar Upload + Peringatan PDF Besar

### 4.1 Layanan `App\Services\ImageOptimizationService`

Berbasis ekstensi PHP bawaan (`GD` + `EXIF`), tanpa ketergantungan biner eksternal:

1. **Preset Standar:**
   - `PRESET_DOCUMENT_PHOTO`: `maxDimension = 1800` px, kualitas JPEG `82`, tidak mempertahankan alpha (`preferJpegForPhotos = true`) — dipakai oleh upload foto dokumentasi BAP (`BapController`), arsip gambar Rekening Koran (`RekeningKoranController::arsipStore`), dan scan arsip gambar SK (`SkSuratController::uploadArsip`).
   - `PRESET_COVER_PHOTO`: `maxDimension = 2000` px, kualitas JPEG `84`, tidak mempertahankan alpha — dipakai oleh foto gedung Studio Cover (`CetakSpjController::uploadCoverPhoto`).
   - `PRESET_KOP_AND_LOGO`: `maxDimension = 2000` px, kualitas JPEG `85`, mempertahankan alpha transparansi (`preserveTransparency = true`, `preferJpegForPhotos = false`) — dipakai oleh Kop Surat & Logo (`SekolahProfileController` dan `RekeningKoranController` `logo_bank`).

2. **Format Output Aman PDF & Browser (`JPEG` / `PNG`):**
   - Hasil optimasi disimpan hanya sebagai **JPEG** (foto/non-transparan, dengan background putih bersih & progressive interlace) atau **PNG** (aset dengan alpha transparency), bukan WebP, agar 100% kompatibel dengan `DomPDF`, `pdf-lib`, dan `PhpWord` saat menyusun dokumen maupun Cetak SPJ Gabungan.
   - Berkas **SVG** atau berkas non-raster / gagal decode tidak dipaksa diproses; sistem otomatis fallback ke penyimpanan asli (`optimized: false`).

3. **Auto-Orientasi EXIF & Guardrail Anti-Membesar:**
   - Untuk JPEG kamera/ponsel dengan tag EXIF `Orientation` (3, 6, 8), gambar otomatis diputar tegak sebelum di-resize.
   - Dimensi di-downscale secara proporsional hanya jika sisi terpanjang melebihi `maxDimension` (tidak pernah di-upscale).
   - Bila gambar tidak di-resize/di-rotate dan hasil encode ulang tidak lebih kecil dari berkas asli, berkas asli dipertahankan (`never-grow guard`).
   - Seluruh penulisan menggunakan `Storage::disk($disk)->put()` agar kompatibel penuh dengan disk lokal produksi maupun `Storage::fake()` pada test suite.

### 4.2 Peringatan Non-Blocking PDF Besar (`LargePdfWarning.tsx`)

- Komponen UI bersama `resources/js/Components/ui/LargePdfWarning.tsx` menampilkan peringatan non-blocking (upload tetap bisa dilanjutkan) apabila berkas PDF yang dipilih berukuran `> 10 MB`:
  - `ExternalAttachmentManager.tsx` (Lampiran PDF Eksternal BAB V Cetak SPJ).
  - `ModalUploadArsip.tsx` (Upload Arsip Rekening Koran).
  - `UploadArsipModal.tsx` (Upload Arsip/Scan SK & Surat).


---

## 5. Desain Detail Fase 3: Restore Aman > 2 GB (Desktop/Lokal & VPS/Online)

### 5.1 Mendukung Tiga Jalur Restore Tanpa Batas 2 GB

1. **Upload Bertahap (Chunked Upload — VPS / Online & Browser):**
   - Layanan `App\Services\BackupChunkUploadService` menerima berkas hingga **10 GB** dalam potongan **8 MB** per request (`POST /backup/restore-chunk/init`, `POST /backup/restore-chunk/upload`, `POST /backup/restore-chunk/finalize`, `POST /backup/restore-chunk/abort`).
   - Penggabungan (`assembleToFile`) dilakukan secara streaming dan langsung menghapus `part_i` setelah disalin agar tidak menahan ruang disk berlipat.
   - Sesi terbengkalai otomatis dibersihkan oleh TTL 6 jam (`pruneExpiredSessions`) atau saat client membatalkan (`abort`).
   - Pre-flight check di `initUpload` memastikan ruang kosong disk mencukupi (`>= max(100 MB, 2.2 × ukuran_file)`).

2. **Restore Langsung dari File Lokal (0 Upload HTTP — Desktop / Laragon):**
   - `LocalFolderBrowserService::browseBackupFiles()` dan `validateLocalBackupFile()` memungkinkan pengguna menelusuri folder aman (termasuk pintasan langsung ke `storage/app/backups`, Drive D, Documents, dan Google Drive Desktop) melalui modal `LocalBackupFilePickerModal.tsx`.
   - Keamanan mutlak: symlink ditolak, UNC/relative path ditolak, hanya ekstensi `.rsv`/`.btb`/`.sql` yang diizinkan, serta direktori aplikasi/`.env`/OS terlindungi dari pembacaan.

3. **Restore 1-Klik dari Riwayat Server:**
   - Tombol **Restore** pada baris tabel Riwayat Backup (`Backup/Index.tsx`) dan `MobileActionSheet` (`MobileBackupView.tsx`) memanggil `POST /backup/restore-existing` tanpa mengunduh lalu mengunggah ulang berkas `.rsv`.

### 5.2 Keamanan Urutan Restore & Cek Ruang Disk (`DatabaseController::executeRestoreFromFilePath`)

1. **Pre-flight `checkRestoreDiskSpace()`:** Menghitung total ukuran tak terkompresi dari entry `ZipArchive` (ditambah margin 100 MB) sebelum menyentuh skema PostgreSQL maupun folder storage.
2. **Urutan Aman Database-First:**
   - Dari arsip `.rsv`, hanya `database.sql` yang diekstrak ke direktori sementara lebih dulu.
   - PostgreSQL dipulihkan (`DROP SCHEMA public CASCADE`, `psql -f`, `resetSequences()`, `migrate --force`). Jika impor SQL gagal, berkas media lokal **belum tersentuh** dan emergency migration menjaga sesi tetap aktif.
   - Setelah database pulih 100%, barulah `storage/public` dan `storage/private` diekstrak.


---

## 6. Desain Detail Fase 4: Monitor Kesehatan Storage, Pembersih & Arsip Media Tahunan

### 6.1 Layanan `App\Services\StorageHealthService`

1. **Dashboard Analisis Storage (`getStorageOverview`):**
   - Menghitung status ruang disk host (`healthy` < 75%, `warning` 75–90%, `critical` >= 90%) dan total storage yang dikelola SIKAS.
   - Rincian **9 Kategori** (`Database PostgreSQL`, `Arsip Backup`, `Foto Dokumentasi BAP`, `Arsip Rekening Koran`, `Lampiran PDF Eksternal SPJ`, `Arsip Scan SK & Surat`, `Kop Surat, Logo & Template`, `Berkas Temporer`, dan `Engine & Database ARKAS`) lengkap dengan jumlah file, ukuran, dan persentase.
   - Statistik potensi pembersihan (`temp` > 24 jam + `arkas_uploads/chunks` > 24 jam, dan file *orphan* > 1 jam).
   - Rincian media per Tahun Anggaran lintas **5 varian BOSP** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).

2. **Pembersih File Temporer (`cleanTemporaryFiles`):**
   - Menghapus berkas di `storage/app/temp` dan sub-folder potongan di `storage/app/arkas_uploads/chunks` yang berumur > 24 jam (selalu menjaga file < 10 menit), tanpa pernah menyentuh `arkas_uploads/arkas.db` maupun `state.json`.

3. **Pembersih File Orphan Aman (`scanOrphanMediaFiles` & `cleanOrphanMediaFiles`):**
   - Memindai **hanya 4 direktori media berat** (`public/bap_dokumentasi`, `private/rekening_koran_arsip`, `private/spj_attachments`, `private/sk_surat/archives`) dengan masa tenggang **1 jam** untuk mencegah bentrok dengan upload yang sedang berlangsung.
   - Mengumpulkan referensi aktif lintas seluruh 5 varian (`Bap`, `KinerjaBap`, `SilpaBap`, `KinerjaSilpaBap`, `BosdaBap`, `RekeningKoranArsip`, `SpjExternalAttachment`, dan `SkDokumen`), lalu hanya menghapus file tak terujuk yang aman.

4. **Ekspor ZIP & Pemangkasan Media per Tahun Anggaran (`exportYearMediaArchive` & `pruneYearMedia`):**
   - `GET /backup/storage/export-year-media/{tahun}` mengemas seluruh berkas media Tahun Anggaran terkait ke dalam satu arsip ZIP (`CM_STORE` untuk file terkompresi) + `manifest.json` untuk diunduh dan disimpan ke penyimpanan eksternal.
   - `POST /backup/storage/prune-year-media` dilindungi konfirmasi checkbox UI + verifikasi password akun pengguna (`Hash::check`), menghapus berkas fisik tahun tersebut dan memperbarui referensi media di DB **tanpa menghapus data transaksi inti** (RKAS, BKU, teks BAP, catatan Rekening Koran, dan metadata SK).

### 6.2 Antarmuka Pengguna (`StorageMonitorPanel.tsx`)

- Ditambahkan sebagai tab ke-3 (**Monitor & Pembersih Storage**) pada [Backup/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Backup/Index.tsx) dan tab **Storage** pada [MobileBackupView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Components/Mobile/MobileBackupView.tsx).
- **Pemindaian Manual On-Demand:** Membuka tab ini tidak langsung memicu pemindaian disk otomatis. Pemindaian `GET /backup/storage-health` hanya berjalan saat pengguna mengklik **Pindai Storage Sekarang** / **Pindai Ulang** (atau sekali setelah aksi pembersihan berhasil), dengan `useVariantRoute()` stabil via `useCallback` dan proteksi `AbortController`.
