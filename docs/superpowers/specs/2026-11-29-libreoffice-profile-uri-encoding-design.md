# Desain Perbaikan Konversi PDF LibreOffice pada Direktori Instalasi Berspasi (`C:\Program Files\newSIKAS`)

**Tanggal:** 2026-11-29  
**Status:** Disetujui Pengguna — Implementasi  
**Cakupan:**
- `app/Services/SkSuratService.php`
- `tests/Feature/SkSuratTest.php`

---

## 1. Latar Belakang & Akar Masalah

Seluruh fitur cetak PDF berbasis template kustom Word (`.docx`) — meliputi Kwitansi, Tanda Terima, BAST, Surat Pesanan, SPTJ, SP2B, SPMTH, LPH, SK & Surat, serta Cetak SPJ Terpadu — memanggil `SkSuratService::convertDocxToPdf()` → `runLibreOfficeConvert()`.

Pada instalasi standar Inno Setup di `C:\Program Files\newSIKAS\wwwroot\`, setiap percobaan konversi PDF gagal dengan respons:
```json
{"success": false, "message": "Konversi PDF melalui LibreOffice gagal."}
```

Penyebabnya telah dibuktikan secara langsung pada binary `soffice.com` di instalasi tersebut:
1. `SkSuratService::runLibreOfficeConvert()` menyusun argumen `-env:UserInstallation=file:///...` secara mentah tanpa percent-encoding RFC 3986 (`file:///C:/Program Files/newSIKAS/...`).
2. Spasi mentah di URI membuat bootstrap UNO LibreOffice melempar C++ unhandled exception (`exitCode = -529697949` / `0xE06D7363`) dengan `stdout` dan `stderr` kosong pada percobaan profil warm maupun profil retry terisolasi.
3. Selain itu, `Process::run()` dengan timeout 60 detik belum menangkap `ProcessTimedOutException` untuk memungkinkan retry profil terisolasi, dan kegagalan dengan output kosong tidak menulis log diagnostik (`exit_code`, `soffice_path`, `profile_uri`).

---

## 2. Keputusan Desain

1. **Helper `buildFileUri(string $path): string` (public agar mudah diuji):**
   - Konversi `\` menjadi `/`, hapus slash berlebih di awal/akhir, lalu `rawurlencode()` setiap segmen path **kecuali** drive letter Windows (`^[A-Za-z]:$`).
   - Menghasilkan URI valid RFC 3986 dengan awalan `file:///` (contoh: `file:///C:/Program%20Files/newSIKAS/...`).
2. **Penanganan Timeout & Retry:**
   - Naikkan timeout proses LibreOffice ke `120` detik agar dokumen bulk ratusan halaman aman di PC sekolah.
   - Tangkap `ProcessTimedOutException` di dalam `runLibreOfficeConvert()`, hentikan proses dengan bersih, dan kembalikan `['exitCode' => 124, 'output' => ..., 'timedOut' => true]` agar mekanisme retry profil terisolasi tetap berjalan.
3. **Logging Diagnostik Terstruktur:**
   - Saat kedua percobaan (warm + isolated) gagal, catat `Log::warning('LibreOffice PDF conversion failed.', [...])` berisi `exit_code`, `retry_exit_code`, `timed_out`, `soffice_path`, `profile_uri`, dan `output`.
   - Jika gagal karena timeout, sertakan pesan informatif bahwa proses konversi melebihi batas waktu.

---

## 3. Rencana Pengujian
- Unit test `SkSuratService::buildFileUri()` untuk path Windows berspasi (`C:\Program Files\...`), karakter khusus (`#`, `%`, `&`), dan path POSIX.
- Integration test `SkSuratService::runLibreOfficeConvert()` dengan direktori profil berspasi menggunakan portable LibreOffice untuk memverifikasi `exitCode === 0` dan PDF valid terbentuk.
- Jalankan `vendor/bin/pint --test` serta PHPUnit (`SkSuratTest`, `KwitansiCustomTemplateTest`, `SpjCustomTemplateTest`, `CetakSpjTest`).
