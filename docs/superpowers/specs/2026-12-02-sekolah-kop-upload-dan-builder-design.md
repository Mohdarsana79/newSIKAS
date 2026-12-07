# Desain Pengaktifan Kembali Upload Gambar Kop Sekolah & Pemilih Mode (Upload vs Kop Builder)

**Tanggal:** 2026-12-02  
**Status:** Disetujui  
**Ruang Lingkup:** Profil Sekolah (`DataMaster/SekolahProfile/Index.tsx` & `MobileSekolahProfileView.tsx`), seluruh dokumen PDF (`partials/doc_kop_surat.blade.php` + BAST, Surat Pesanan, Laporan Audit BKU), preview layar (`DocKopSuratHeader.tsx`), dan penyimpanan file terpisah untuk kedua mode kop.

---

## 1. Tujuan

1. Mengaktifkan kembali fitur **Upload Gambar Kop Sekolah** pada Profil Sekolah (Desktop & Mobile).
2. Memberikan pemilih mode eksplisit antara **Gambar Kop Sekolah (Upload)** dan **Kop Surat Builder (Tiptap)** yang dapat diganti kapan saja tanpa kehilangan file mode lainnya.
3. Memastikan mode kop yang dipilih (Upload maupun Builder) berlaku konsisten pada seluruh dokumen PDF yang dicentang pada checklist **Penggunaan Kop pada Dokumen (`kop_dokumen`)**, termasuk menambahkan BAST, Surat Pesanan, dan Laporan Audit BKU.

---

## 2. Skema Database & Backend (`SekolahProfile`)

- **Migrasi:** `2026_12_02_000005_add_kop_source_columns_to_sekolahs_table.php`
  - Menambah `kop_surat_upload` (`string`, nullable) dan `kop_surat_builder` (`string`, nullable) pada tabel `sekolahs`.
  - Backfill otomatis data eksisting agar sekolah yang sudah punya `kop_surat` langsung tersalin ke kolom sumber sesuai `kop_jenis`.
- **Model (`App\Models\SekolahProfile`):**
  - Menambah `kop_surat_upload` & `kop_surat_builder` pada `$fillable`.
  - Helper `resolveActiveKopJenis(): string` (`'upload'` atau `'builder'`) dan `resolveActiveKopPath(): ?string`.
- **Controller (`App\Http\Controllers\SekolahProfileController`) & Routes (`routes/web.php`):**
  - `POST /sekolah-profile/{id}/upload-kop` (`sekolah-profile.upload-kop`): menyimpan gambar (maks 4 MB, `jpeg/png/jpg/webp`) ke `kop_surat_upload`, menyinkronkan `kop_surat`, dan mengaktifkan `kop_jenis = 'upload'` tanpa menghapus `kop_surat_builder`.
  - `POST /sekolah-profile/{id}/save-builder-kop` (`sekolah-profile.save-builder-kop`): menyimpan PNG hasil Builder ke `kop_surat_builder`, menyinkronkan `kop_surat`, dan mengaktifkan `kop_jenis = 'builder'` tanpa menghapus `kop_surat_upload`.
  - `POST /sekolah-profile/{id}/kop-jenis` (`sekolah-profile.update-kop-jenis`): beralih antara `'upload'` dan `'builder'` (memvalidasi ketersediaan kop target) serta menyinkronkan `kop_surat`.
  - `DELETE /sekolah-profile/{id}/delete-kop` (`sekolah-profile.delete-kop`): mendukung parameter opsional `scope` (`upload` | `builder` | `all`), menghapus file mode terkait dan otomatis fallback ke mode lain jika tersedia.
- **Inertia Shared Props (`HandleInertiaRequests`):** ikut membagikan `kop_jenis`, `kop_surat_upload`, dan `kop_surat_builder` pada shared prop `sekolah`.

---

## 3. Rendering PDF & Preview Layar

- **`resources/views/partials/doc_kop_surat.blade.php`:**
  - Tetap menghormati checklist `$kopDokumen[$docKey]`.
  - Saat `kop_jenis === 'upload'`: menampilkan gambar dari `kop_surat_upload` (fallback `kop_surat`) tanpa menambahkan garis border ganda tambahan (karena gambar kop upload umumnya sudah memiliki garis kop sendiri).
  - Saat `kop_jenis === 'builder'`: menampilkan kop HTML + Logo Daerah/Sekolah + `kop_border` (fallback ke `kop_surat_builder`).
- **3 PDF Aktif Tambahan:**
  - `resources/views/pelengkap/bast_pdf.blade.php` → `@include('partials.doc_kop_surat', ['docKey' => 'pelengkap_bast', ...])`
  - `resources/views/pelengkap/surat_pesanan_pdf.blade.php` → mengganti render `<img>` langsung menjadi `@include('partials.doc_kop_surat', ['docKey' => 'pelengkap_surat_pesanan', ...])`
  - `resources/views/pdf/bku-audit-report.blade.php` → `@include('partials.doc_kop_surat', ['docKey' => 'bku_audit', ...])`
- **`resources/js/Components/DocKopSuratHeader.tsx`:**
  - Menghormati `kop_jenis === 'upload'` (menampilkan gambar upload tanpa ekstra border) vs `builder` (HTML + logo + border).

---

## 4. Antarmuka Profil Sekolah (Desktop & Mobile)

- **Komponen Reusable `KopDokumenChecklist.tsx`:** panel checklist **Penggunaan Kop pada Dokumen PDF** (RKAS Awal, RKAS Perubahan, BKU & Rekapitulasi + Audit BKU, Pelengkap & Laporan + BAST & Surat Pesanan) yang muncul baik di mode **Upload Gambar Kop** maupun **Kop Surat Builder**.
- **Tab "Pengaturan Kop Surat" (`SekolahProfile/Index.tsx`):**
  - Kartu **Pilihan Mode Kop Aktif**: pilih `Gambar Kop Sekolah (Upload)` atau `Kop Surat Builder (Tiptap)`, lengkap dengan status ketersediaan masing-masing.
  - Saat mode **Upload** dipilih: tampilkan area pratinjau + unggah/ganti/hapus gambar kop + `KopDokumenChecklist`.
  - Saat mode **Builder** dipilih: tampilkan `KopSuratBuilder` + `KopDokumenChecklist`.
- **Tab "Profil & Data Sekolah" (Desktop & `MobileSekolahProfileView.tsx`):**
  - Menampilkan badge mode kop aktif (`Gambar Upload` vs `Kop Builder`), pratinjau kop aktif, tombol **Upload Gambar Kop**, tombol **Pengaturan / Builder**, dan tombol **Hapus**.

---

## 5. Pengujian

- `tests/Feature/SekolahKopModeTest.php`:
  - Upload gambar kop, simpan Kop Builder, ganti mode `upload` ↔ `builder` secara lossless, hapus parsial + fallback.
  - Verifikasi render `partials.doc_kop_surat` untuk mode `upload` & `builder` serta kepatuhan checklist `kop_dokumen` (termasuk `pelengkap_bast`, `pelengkap_surat_pesanan`, `bku_audit`).
- Format PHP (`pint`), PHPUnit suite, dan `npm run build`.
