# Desain Pilihan Garis Pembatas pada Upload Gambar Kop Surat (Garis 2, Garis 1, Tanpa Garis)

**Tanggal:** 2026-12-04  
**Status:** Disetujui  
**Ruang Lingkup:** Database & Model `SekolahProfile`, Controller & Route seluruh varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), partial PDF `partials/doc_kop_surat.blade.php` (50 template PDF aktif), pratinjau layar (`DocKopSuratHeader.tsx`), Profil Sekolah Desktop & Mobile (`KopUploadPanel.tsx`, `SekolahModals.tsx`, `Index.tsx`, `MobileSekolahProfileView.tsx`), serta ekstraksi komponen garis bersama yang juga digunakan oleh `KopSuratBuilder.tsx`.

---

## 1. Tujuan & Latar Belakang

Saat ini pengaturan garis bawah kop surat (`double` / Garis 2, `single` / Garis 1, `none` / Tanpa Garis) hanya tersedia pada **Kop Surat Builder**. Pada mode **Upload Gambar Kop**, `partials/doc_kop_surat.blade.php` dan `DocKopSuratHeader.tsx` secara eksplisit melewati garis (`!$isUploadMode`), sehingga pengguna yang mengunggah gambar kop polos (tanpa garis bawaan) tidak dapat menambahkan garis kop resmi selebar margin kertas PDF.

Perbaikan ini bertujuan untuk:
1. Menyediakan pilihan **Garis 2 (Ganda)**, **Garis 1 (Tunggal)**, dan **Tanpa Garis (Polos)** pada mode **Upload Gambar Kop Surat**.
2. Menyimpan pengaturan garis mode Upload secara **terpisah** (`kop_border_upload`) dari garis milik Kop Builder (`kop_border`) agar pergantian mode `upload` ↔ `builder` bersifat *lossless* (tidak saling menimpa).
3. Menetapkan nilai default `kop_border_upload = 'none'` agar kompatibel ke belakang (sekolah yang sudah mengunggah gambar kop dengan garis bawaan tidak tiba-tiba mendapat garis ganda tambahan).
4. Memungkinkan pengguna mengubah gaya garis kop upload **tanpa harus mengunggah ulang gambar**, sekaligus tetap bisa memilih gaya garis saat mengunggah file gambar baru.
5. Memastikan hasil render gambar kop upload + garis pembatas konsisten pada **seluruh 50 template PDF aktif di semua varian** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) dan seluruh pratinjau antarmuka (Desktop, Mobile, Modal Upload Cepat, Modal Pratinjau, dan `DocKopSuratHeader`).

---

## 2. Arsitektur Data & Backend

### 2.1 Migrasi Database
- **File:** `database/migrations/2026_12_04_000001_add_kop_border_upload_to_sekolahs_table.php`
- Menambah kolom `kop_border_upload` (`string(20)`, default `'none'`, nullable-safe) pada tabel `sekolahs` setelah kolom `kop_border`.
- Rollback (`down()`) menghapus kolom `kop_border_upload` jika ada.

### 2.2 Model `App\Models\SekolahProfile`
- Menambah `'kop_border_upload'` pada `$fillable`.
- Menambah method kanonik `resolveActiveKopBorder(): string`:
  - Jika `resolveActiveKopJenis() === 'upload'`: membaca `kop_border_upload`; jika nilainya bukan salah satu dari `['double', 'single', 'none']`, fallback ke `'none'`.
  - Jika `resolveActiveKopJenis() === 'builder'`: membaca `kop_border`; jika nilainya bukan salah satu dari `['double', 'single', 'none']`, fallback ke `'double'`.

### 2.3 Routing (`routes/variant.php`) & Middleware
- Menambah route di `routes/variant.php` tepat di grup `sekolah-profile`:
  ```php
  Route::post('sekolah-profile/{id}/kop-border-upload', [SekolahProfileController::class, 'updateKopBorderUpload'])
      ->name('sekolah-profile.update-kop-border-upload');
  ```
- Karena terdaftar di `routes/variant.php`, route otomatis aktif untuk semua varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
- Karena `App\Http\Middleware\PreventKepalaSekolahMutations` menggunakan whitelist default-deny untuk method mutasi (`POST/PUT/PATCH/DELETE`), akun `kepala_sekolah` otomatis ditolak dengan HTTP 403.

### 2.4 Controller (`App\Http\Controllers\SekolahProfileController`)
- **`uploadKop(Request $request, string $id)`**:
  - Tambahkan validasi opsional: `'kop_border_upload' => 'nullable|in:double,single,none'`.
  - Saat menyimpan upload baru, sertakan `'kop_border_upload'` jika dikirim pada request; jika tidak dikirim, pertahankan nilai eksisting `$sekolah->kop_border_upload ?? 'none'`.
  - Tidak mengubah `kop_border` (milik Builder).
- **`updateKopBorderUpload(Request $request, string $id)`**:
  - Validasi: `'kop_border_upload' => 'required|in:double,single,none'`.
  - Update `$sekolah->update(['kop_border_upload' => $validated['kop_border_upload']])`.
  - Tidak mengubah `kop_border` maupun `kop_jenis`.
  - Jika `$request->wantsJson() && ! $request->header('X-Inertia')`, kembalikan JSON `{ success: true, message, kop_border_upload }`; selain itu `redirect()->back()->with('success', ...)`.

### 2.5 Inertia Shared Props (`App\Http\Middleware\HandleInertiaRequests`)
- Menambah `'kop_border_upload' => $s->kop_border_upload ?? 'none'` pada shared prop `sekolah`.

---

## 3. Rendering PDF (Semua 50 Template Aktif di Seluruh Varian)

### 3.1 Audit Konsistensi Template PDF
Hasil audit seluruh controller yang memanggil `Pdf::loadView()` / `loadSanitizedPdf()`:
- Seluruh varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) menggunakan controller dan template Blade terpadu.
- Seluruh **50 template PDF aktif** yang menampilkan kop sekolah (RKAS Awal, RKAS Perubahan, BKU & Rekapitulasi, Audit BKU, Kwitansi 1–4 & Download All, Tanda Terima & Download All, BAST, Surat Pesanan, BAP, SPK, SPTJ, SPMTH, SP2B, LPH) semuanya memanggil `@include('partials.doc_kop_surat', ...)`.
- Dua template PDF bank (`pelengkap/rekening_koran_pdf.blade.php` dan `pelengkap/rekening_koran_arsip_image_pdf.blade.php`) adalah dokumen rekening bank sehingga memang tidak memakai kop sekolah.
- 27 file Blade legacy berawalan `kinerja_*` / `silpa_*` / `kinerja_silpa_*` sudah tidak dipanggil controller mana pun sehingga tidak masuk ruang lingkup perubahan (YAGNI).

### 3.2 Perubahan pada `resources/views/partials/doc_kop_surat.blade.php`
- Membaca `$kopBorderUpload` dari `$s` (mendukung Eloquent model dan array) dengan fallback ke `$getProfile()->kop_border_upload ?? 'none'`.
- Menghitung `$effectiveBorder`:
  ```php
  $validBorders = ['double', 'single', 'none'];
  $effectiveBorder = $isUploadMode
      ? (in_array($kopBorderUpload, $validBorders, true) ? $kopBorderUpload : 'none')
      : (in_array($kopBorder, $validBorders, true) ? $kopBorder : 'double');
  ```
- Menghapus guard `@if (!$isUploadMode)` di sekitar `@include('partials.kop_border', ...)` dan menggantinya menjadi:
  ```blade
  @include('partials.kop_border', ['border' => $effectiveBorder])
  ```
- Hasil render di `resources/views/partials/kop_border.blade.php` tetap konsisten untuk kedua mode:
  - `'double'`: garis ganda 100% (`border-top: 3px solid #000; border-bottom: 1px solid #000; height: 2px`).
  - `'single'`: garis tunggal 100% (`border-top: 2px solid #000`).
  - `'none'`: tidak merender elemen garis apa pun.

---

## 4. Arsitektur Frontend & Antarmuka Pengguna

### 4.1 Utilitas & Komponen Bersama
Untuk mencegah duplikasi kode antara Upload Panel, Modal Upload Cepat, Pratinjau, `DocKopSuratHeader`, dan `KopSuratBuilder`:

1. **`resources/js/lib/kopBorder.ts`**
   - Export tipe `KopBorderStyle = 'double' | 'single' | 'none'`.
   - Export helper `normalizeKopBorder(value: unknown, fallback: KopBorderStyle): KopBorderStyle`.
   - Export `KOP_BORDER_LABELS` dan `KOP_BORDER_OPTIONS` (*Garis 2 (Ganda)* / `Resmi Dinas`, *Garis 1 (Tunggal)* / `Standar`, *Tanpa Garis* / `Polos`).

2. **`resources/js/Components/KopBorderLine.tsx`**
   - Prop: `border: KopBorderStyle`, `surface?: 'paper' | 'adaptive'` (default `'paper'`), `className?: string`.
   - `'paper'` menggunakan garis hitam pekat (`border-black`) untuk pratinjau di atas kanvas putih kertas (tetap akurat saat dark mode).
   - `'adaptive'` menggunakan `border-slate-900 dark:border-white` untuk pratinjau dokumen di layar (`DocKopSuratHeader`).
   - Merender `null` saat `border === 'none'`.

3. **`resources/js/Pages/DataMaster/SekolahProfile/Partials/KopBorderSelector.tsx`**
   - Prop: `value: KopBorderStyle`, `onChange: (value: KopBorderStyle) => void`, `name?: string`, `variant?: 'full' | 'compact'` (default `'full'`), `disabled?: boolean`.
   - `variant="full"`: daftar 3 kartu radio dengan judul, badge, deskripsi, dan miniatur garis (dipakai oleh `KopUploadPanel` dan `KopSuratBuilder`).
   - `variant="compact"`: grid 3 kolom ringkas dengan judul & miniatur garis (dipakai oleh Modal Upload Cepat di `SekolahModals` agar ringkas di layar mobile).

### 4.2 Integrasi per Komponen

- **`resources/js/types/index.d.ts`:** Tambah `kop_border_upload?: 'double' | 'single' | 'none'` pada `SharedSekolah`.
- **`resources/js/Pages/DataMaster/SekolahProfile/Partials/KopUploadPanel.tsx`:**
  - Menerima `kop_border_upload?: 'double' | 'single' | 'none'` pada prop `sekolah`.
  - Memperbarui subtitle dan tips panduan agar tidak lagi menyebut "tanpa garis tambahan", melainkan menjelaskan penggunaan pilihan *Tanpa Garis* vs *Garis 2 / Garis 1*.
  - Menampilkan `<KopBorderLine border={selectedBorder} surface="paper" />` secara *live* di bawah gambar pada area **Pratinjau Gambar Kop** (untuk gambar baru maupun gambar tersimpan).
  - Menampilkan panel/blok **Pilihan Garis Pembatas Kop Upload** menggunakan `KopBorderSelector` (`variant="full"`), lengkap dengan indikator saat pilihan belum disimpan (`selectedBorder !== savedBorder`).
  - **Alur tombol simpan:**
    - Jika file gambar baru dipilih (`data.kop_surat !== null`): tombol utama **Unggah & Aktifkan Kop** mengirimkan `kop_surat` + `kop_border_upload` ke `sekolah-profile.upload-kop`.
    - Jika gambar sudah tersimpan (`savedUploadPath` ada) dan tidak ada file baru dipilih: tombol **Simpan Garis Kop** aktif ketika `selectedBorder !== savedBorder`, mengirimkan `{ kop_border_upload: selectedBorder }` ke `sekolah-profile.update-kop-border-upload` tanpa perlu upload ulang.
  - Menampilkan pesan error validasi `kop_border_upload` via `InputError` jika ada.
- **`resources/js/Pages/DataMaster/SekolahProfile/Partials/SekolahModals.tsx` & `Index.tsx`:**
  - **Modal Upload Cepat:** menambah `KopBorderSelector` (`variant="compact"`), live preview `<KopBorderLine surface="paper" />` di bawah gambar terpilih, serta mengirimkan `kop_border_upload` pada `submitKop`.
  - **Modal Pratinjau Kop Resmi:** menerima `previewKopBorder?: KopBorderStyle` dan menampilkan `<KopBorderLine surface="paper" />` di bawah gambar kop.
  - **Kartu Kop Sekolah di Tab Profil (`Index.tsx` Desktop & `MobileSekolahProfileView.tsx` Mobile):** menampilkan `<KopBorderLine surface="paper" />` di bawah thumbnail kop aktif sesuai border aktifnya.
- **`resources/js/Components/DocKopSuratHeader.tsx`:**
  - Membaca `kop_border_upload` dari prop `sekolah` atau `sharedSekolah`.
  - Menghitung `effectiveBorder = isUploadMode ? normalizeKopBorder(kopBorderUpload, 'none') : normalizeKopBorder(kopBorder, 'double')`.
  - Merender `<KopBorderLine border={effectiveBorder} surface="adaptive" />` untuk kedua mode (menghapus syarat `!isUploadMode`).
- **`resources/js/Pages/DataMaster/SekolahProfile/Partials/KopSuratBuilder.tsx`:**
  - Mengimpor `KOP_BORDER_LABELS` dan `KopBorderSelector` untuk menggantikan konstanta & daftar radio lokal tanpa mengubah perilaku maupun tampilan Kop Builder.

---

## 5. Error Handling & Edge Cases

1. **Validasi Backend:** Nilai `kop_border_upload` selain `double`, `single`, atau `none` ditolak dengan status 422.
2. **Isolasi Mode (`upload` vs `builder`):** Mengubah `kop_border_upload` atau mengunggah gambar baru tidak pernah memodifikasi `kop_border` milik Builder; sebaliknya, menyimpan Kop Builder tidak pernah memodifikasi `kop_border_upload`.
3. **Sinkronisasi State Setelah Save:** Ketika prop `sekolah.kop_border_upload` berubah dari server (misalnya setelah menyimpan dari panel atau modal), state lokal `selectedBorder` ikut tersinkronisasi.
4. **Kontras Dark Mode:** Pada kotak pratinjau kertas berlatar putih (`bg-white`), `KopBorderLine` selalu memakai `surface="paper"` (garis hitam) agar akurat terhadap hasil cetak PDF.
5. **Hak Akses Read-Only:** Akun `kepala_sekolah` ditolak 403 saat mengakses `POST sekolah-profile/{id}/kop-border-upload`.

---

## 6. Rencana Pengujian & Verifikasi

1. **PHPUnit (`tests/Feature/SekolahKopModeTest.php`):**
   - Upload gambar kop dengan `kop_border_upload` (`double`, `single`, `none`) tersimpan benar dan tidak mengubah `kop_border` Builder.
   - Update garis kop upload tanpa upload ulang melalui `sekolah-profile.update-kop-border-upload` (baik Inertia redirect maupun JSON), validasi 422 untuk nilai ilegal, dan proteksi 403 untuk `kepala_sekolah`.
   - Verifikasi `SekolahProfile::resolveActiveKopBorder()` untuk semua kombinasi mode & fallback.
   - Render `partials.doc_kop_surat` pada mode Upload untuk `'double'` (mengandung `border-top: 3px solid` & `border-bottom: 1px solid`), `'single'` (mengandung `border-top: 2px solid` tanpa `border-bottom: 1px solid`), dan `'none'` (tanpa garis), serta mode Builder tetap memakai `kop_border`.
   - Uji audit otomatis yang memverifikasi seluruh view PDF aktif yang dipanggil controller menggunakan `partials.doc_kop_surat` (kecuali template non-kop bank: `pelengkap.rekening_koran_pdf` & `pelengkap.rekening_koran_arsip_image_pdf`).
2. **Kualitas Kode & Build:**
   - `vendor/bin/pint --test` (format PHP).
   - `composer test` (seluruh suite PHPUnit).
   - `npm run build` (`tsc && vite build`).
   - Review dua sumbu (`/code-review`: Standards & Spec) setelah implementasi selesai.
