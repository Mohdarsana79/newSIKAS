# Desain Sistem Penyimpanan File Eksternal & Backup Database Saja

- **Tanggal:** 2026-12-04
- **Status:** Selesai — Fase 1–4 Terimplementasi & Terverifikasi
- **Konteks:** Mengatasi pembengkakan ukuran arsip backup dan kepadatan drive instalasi aplikasi (Laragon/C:) akibat tumpukan file PDF, gambar dokumentasi, dokumen Word/Excel, kop surat, dan lampiran SPJ di folder internal `storage/app`.

---

## 1. Tujuan & Keputusan Arsitektur

1. **Satu Folder Root Eksternal Terkelola**
   - Pengguna menentukan 1 folder eksternal pada komputer/server (mis. `D:\Arsip_SIKAS` atau folder sinkronisasi Google Drive / OneDrive Desktop) melalui browser folder lokal yang sudah tersedia (`LocalFolderBrowserService` + `FolderPickerModal`).
   - Upload tetap dilakukan melalui form aplikasi seperti biasa (tetap bekerja saat diakses dari perangkat lain di LAN).
   - Di dalam folder eksternal, aplikasi mengelola dua subfolder terstruktur:
     - `{EXTERNAL_ROOT}/public/` — foto dokumentasi BAP (`bap_dokumentasi`), kop surat (`kop_surat`), logo sekolah/daerah/bank (`rekening_koran_logos`, dll.), template publik.
     - `{EXTERNAL_ROOT}/private/` — arsip rekening koran (`rekening_koran_arsip`), lampiran PDF SPJ (`spj_attachments`), template & arsip SK (`sk_surat/templates`, `sk_surat/archives`), template kwitansi (`kwitansi_templates`), template SPJ (`spj_templates`).
   - Database hanya menyimpan **path relatif** (mis. `bap_dokumentasi/xxx.webp`, `spj_attachments/reguler/2026/xxx.pdf`), sehingga perpindahan drive/komputer cukup mengubah 1 path root di pengaturan tanpa memodifikasi database.

2. **Cakupan File**
   - Seluruh file upload pengguna diarahkan ke Folder Eksternal: Foto BAP, Scan/PDF Rekening Koran, Lampiran PDF SPJ, Arsip & Template SK, Template Word/Excel Kwitansi/SPJ, serta Kop Surat & Logo.

3. **Penyimpanan Konfigurasi Lokal Mesin (`storage/app/external_storage.json`)**
   - Jalur Folder Eksternal disimpan di file lokal mesin (`storage/app/external_storage.json`), **bukan** di tabel PostgreSQL, sehingga:
     - Setiap komputer/server dapat memakai jalur foldernya sendiri (mis. `D:\Arsip_SIKAS` di PC A dan `E:\SIKAS_Files` di PC B).
     - Restore database tidak akan menimpa pengaturan path Folder Eksternal milik mesin lokal.

4. **Wajib Atur Sebelum Upload (Fail-Closed Write Guard)**
   - Upload file baru **diblokir** (HTTP `422` + kode `EXTERNAL_STORAGE_NOT_CONFIGURED` / `EXTERNAL_STORAGE_UNAVAILABLE`) jika:
     1. Folder Eksternal belum dikonfigurasi, atau
     2. Folder/drive eksternal yang dikonfigurasi sedang tidak ditemukan / tidak dapat ditulis (mis. harddisk eksternal belum terpasang).
   - Aplikasi tidak pernah diam-diam menulis ke `storage/app` internal agar file tidak terpecah antara dua lokasi.
   - Status ringan `externalStorage` dibagikan secara global melalui Inertia (`HandleInertiaRequests`) untuk menampilkan banner panduan + tombol cepat menuju Pengaturan Folder Eksternal.

5. **Fallback Baca Otomatis & Alat Migrasi Aman File Lama**
   - Pembacaan/unduhan/pratinjau/cetak PDF selalu memeriksa Folder Eksternal terlebih dahulu, lalu otomatis fallback ke `storage/app/{public|private}` internal bila file lama belum dimigrasi.
   - Tersedia alat migrasi eksplisit di panel Pengaturan Storage untuk memindai sisa file lama di internal, menyalin ke Folder Eksternal, memverifikasi ukuran berkas & hash `sha256_file`, dan opsional menghapus sumber internal hanya bila verifikasi cocok (idempoten).

6. **Backup & Restore Murni "Database Saja"**
   - Seluruh sistem backup (manual & otomatis) diubah sepenuhnya menjadi **Database Saja** (`database.sql` + `manifest.json` dengan `format: 'database-only'`, `has_database: true`, `has_storage: false`).
   - Opsi mode `Ringan` dan `Penuh` dihapus dari UI dan backend pembuatan backup.
   - Restore tetap backward-compatible: mendukung arsip `.zip` `database-only`, `.zip` lama (`all-in-one` / `light-essential` — memulihkan database), dan `.sql` mentah tanpa menimpa `external_storage.json`.

---

## 2. Rencana Implementasi 4 Fase

### Fase 1 — Pondasi `ExternalStorageService`, Endpoint Pengaturan & Migrasi, serta UI Panel
- `App\Exceptions\ExternalStorageNotReadyException` — exception khusus dengan rendering otomatis JSON (`422`) dan redirect/flash error untuk Inertia.
- `App\Services\ExternalStorageService` (`storage/app/external_storage.json`, validasi keamanan path, write guard, fallback baca, migrasi copy + verifikasi SHA-256 + opsional hapus sumber).
- Endpoint baru di `DatabaseController` & `routes/variant.php` (`GET /backup/external-storage`, `POST /backup/external-storage`, `POST /backup/external-storage/migrate`).
- Panel UI `ExternalStoragePanel.tsx` di tab `Storage` pada `Backup/Index.tsx` + banner peringatan global di `AuthenticatedLayout.tsx`.
- Pengujian PHPUnit `tests/Feature/ExternalStorageFoundationTest.php`.

### Fase 2 — Integrasi Seluruh Titik Upload, Media Serving, Template & DomPDF
- Integrasikan `ImageOptimizationService` + controller upload/media (`BapController`, `RekeningKoranController`, `CetakSpjController`, `SekolahProfileController`, `KwitansiTemplateController`, `SpjTemplateController`, `SkSuratController`, `KodeKegiatanController`, `RekeningBelanjaController`) + service DOCX/SPJ/Poster (`SpjDocxTemplateEngine`, `SpjPrintManifestService`, `SkSuratService`, `SkSuratTagService`, `TransparansiPosterService`).
- Tambahkan helper resolusi aset publik PDF dan perbarui opsi `chroot` DomPDF serta template Blade PDF (`doc_kop_surat.blade.php` dan template varian).

### Fase 3 — Sederhanakan Sistem Backup & Auto-Backup Menjadi "Database Saja"
- Ubah `DatabaseController`, `AutoBackupService`, dan `StorageHealthService` ke mode tunggal `database-only`.
- Sederhanakan UI `Backup/Index.tsx`, `AutoBackupPanel.tsx`, dan `StorageMonitorPanel.tsx`.

### Fase 4 — Pengujian End-to-End, Audit & Build Verification
- Perbarui seluruh test terkait (`BackupStorageArchiveTest`, `AutoBackupTest`, `BackupLargeRestoreTest`, `StorageHealthMonitorTest`, `ImageOptimizationServiceTest`, `KwitansiPdfKopSanitizationTest`, dll.).
- Jalankan Pint, PHPUnit penuh terkait, dan `npm run build` (`tsc && vite build`).
