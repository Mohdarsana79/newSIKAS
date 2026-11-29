# Desain Perbaikan Crash Upload Update (`ActivityLogger`), Sinkronisasi Progres & Hardening Auto-Backup

**Tanggal:** 2026-11-29  
**Status:** Disetujui Pengguna — Implementasi  
**Cakupan:**
- `app/Http/Middleware/RecordUserActivity.php`
- `app/Services/ActivityLogger.php`
- `app/Http/Controllers/SystemUpdateController.php`
- `app/Http/Controllers/DatabaseController.php`
- `config/database.php`
- `resources/js/Pages/SystemUpdate/Index.tsx`
- `tests/Feature/ActivityLogTest.php`
- `tests/Feature/SystemUpdateTest.php`

---

## 1. Latar Belakang & Akar Masalah

Pada instalasi produksi Inno Setup (`C:\Program Files\newSIKAS`), saat pengguna menjalankan **Pembaharuan Manual (`.exe`)**, UI menampilkan seolah **Tahap 1: Auto-Backup gagal** dengan pesan error HTTP 500 dan proses update dianggap gagal.

Penelusuran log produksi (`laravel.log` dan log Inno Setup) membuktikan:
1. **Auto-Backup berhasil** (`Backup successful: pre_update_v2026_30_*.rsv`), berkas installer dipindahkan, dan Silent Installer diluncurkan hingga selesai.
2. **Crash di middleware audit (`RecordUserActivity` → `ActivityLogger`):**
   - `SystemUpdateController::uploadManual()` memindahkan file unggahan dengan `$file->move(...)` sehingga berkas sementara PHP (`C:\Windows\Temp\phpXXXX.tmp`) sudah hilang saat controller selesai.
   - Setelah controller mengembalikan respons `200 OK`, middleware `RecordUserActivity` memanggil `ActivityLogger::logHttpMutation()` → `sanitizePayload()` → `describeUploadedFile()`.
   - `$file->getSize()` pada `UploadedFile` yang telah dipindahkan melempar `RuntimeException: SplFileInfo::getSize(): stat failed`.
   - Karena `logHttpMutation()` tidak dibungkus `try/catch`, respons sukses berubah menjadi **HTTP 500 `Server Error`** (bug serupa juga berisiko pada `ArkasSettingController::uploadDb()` yang memakai `$uploadedFile->move()`).
3. **Salah atribusi tahap error di frontend (`SystemUpdate/Index.tsx`):**
   - Saat HTTP 500 tanpa `failed_step` kembali, `catch` langsung memutus polling (`stopPolling()`) dan membiarkan `failedStep = 1`, sehingga UI menyalahkan Tahap 1 (Auto-Backup) padahal server sudah masuk Tahap 3 (`installing`).
4. **Celah preventif tambahan pada jalur backup & update:**
   - Respons gagal backup di `SystemUpdateController` belum menyertakan `phase: 'error'` & `failed_step: 1`, dan `catch (Exception)` belum menangkap `Throwable`.
   - `DatabaseController::createBackupArchive()` belum memeriksa return value `$zip->close()` dan hanya menangkap `Exception`.
   - `DatabaseController::getPostgresBinaryPath()` memeriksa default fallback `C:\newSIKAS\pgsql\bin\` sebelum `dirname(base_path())/pgsql/bin` milik instalasi aktif.

---

## 2. Keputusan Desain

### 2.1 Audit Log Upload-Safe & Fail-Safe (`RecordUserActivity` + `ActivityLogger`)
1. **Pre-request file snapshot:** Di `RecordUserActivity::handle()`, sebelum memanggil `$next($request)` pada request mutasi user terautentikasi, ambil snapshot ringan metadata file unggahan melalui `ActivityLogger::snapshotUploadedFiles($request->allFiles())`.
2. **Safe `describeUploadedFile()`:** Periksa keberadaan file (`$path !== '' && is_file($path)`) dan bungkus `$file->getSize()` dalam `try/catch (Throwable)`; bila file sudah dipindahkan/tidak terbaca, `size_kb` bernilai `null` tanpa melempar exception.
3. **Prioritaskan snapshot pada `sanitizePayload()`:** Teruskan `$preCapturedFiles` ke `logHttpMutation()` → `sanitizePayload()` agar ukuran file tetap tercatat akurat meskipun controller memanggil `$file->move()`.
4. **Fail-safe penuh pada `logHttpMutation()`:** Bungkus seluruh tubuh `logHttpMutation()` dengan `try/catch (Throwable)` yang mencatat `Log::warning(...)` dan mengembalikan `null`, sehingga pencatatan aktivitas tidak akan pernah menggagalkan request utama.

### 2.2 Hardening Backend Update & Auto-Backup (`SystemUpdateController`, `DatabaseController`, `config/database.php`)
1. **Konsistensi respons gagal backup:** `startOnline()` dan `uploadManual()` mengembalikan JSON terstruktur `{ success: false, phase: 'error', failed_step: 1, message }` saat `performPreUpdateBackup()` gagal.
2. **Penangkapan `Throwable`:** `startOnline()`, `uploadManual()`, `handleUpdateException()`, dan `DatabaseController::createBackupArchive()` menangkap `Throwable` agar PHP `Error` tetap tercatat di progress file & dikembalikan secara terstruktur.
3. **Validasi `$zip->close()`:** Di `createBackupArchive()`, periksa `$zip->close() === true`; jika gagal, bersihkan arsip parsial dan kembalikan status gagal eksplisit.
4. **Prioritas binary PostgreSQL:**
   - Di `config/database.php`, ubah `dump_binary_path` menjadi `env('PG_DUMP_PATH')` (tanpa hardcode fallback di key utama).
   - Di `DatabaseController::getPostgresBinaryPath()`, urutkan kandidat: (1) `PG_DUMP_PATH` eksplisit jika diisi, (2) `dirname(base_path())/pgsql/bin` milik instalasi aktif, (3) fallback `C:\newSIKAS\pgsql\bin\`, Laragon, dan Program Files PostgreSQL.

### 2.3 Sinkronisasi Progres & Error Recovery (`SystemUpdate/Index.tsx`)
1. **Verifikasi progres server sebelum menyimpulkan gagal:** Pada blok `catch` di `executeUpdate()`, jika respons error tidak menyertakan `failed_step` terstruktur (mis. HTTP 500 tak terduga atau koneksi terputus), lakukan 1x pengecekan cepat ke `system-update.progress`:
   - Jika server melaporkan `phase === 'installing'` atau `'completed'`, sinkronkan state (`phase`, `progress`, `backup_file`, `statusMessage`) dan biarkan polling berjalan (atau selesaikan bila `'completed'`).
   - Jika server melaporkan `phase === 'error'` dengan `failed_step`/`message` aktual, tampilkan detail tersebut alih-alih default `failedStep = 1`.
2. **Dukungan putus koneksi mode manual:** Perluas guard `!errData` agar `updateMode === 'manual'` yang sedang berada di fase `verifying` atau `installing` tidak langsung diputus polling-nya.

---

## 3. Rencana Pengujian
1. `ActivityLogTest`: verifikasi endpoint yang memanggil `$file->move()` tetap mengembalikan `200 OK` dan mencatat metadata `size_kb` akurat di `activity_logs`, serta `describeUploadedFile()` aman saat file sudah dihapus.
2. `SystemUpdateTest`: verifikasi `uploadManual` penuh melewati `RecordUserActivity` tanpa `RuntimeException`, serta verifikasi respons terstruktur `failed_step: 1` saat auto-backup gagal dan urutan prioritas `getPostgresBinaryPath()`.
3. Jalankan `vendor/bin/pint`, `composer test`, dan `npm run build`.
