# Spesifikasi Desain — Unggah Foto Dokumentasi BAP Tanpa Batas Jumlah (> 4 Foto)

**Tanggal:** 2026-12-14  
**Status:** Disetujui pengguna untuk implementasi

## 1. Latar Belakang & Tujuan
Pada modul Berita Acara Pembayaran (BAP) lintas 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), jumlah foto dokumentasi pembayaran sebelumnya dibatasi maksimal 4 foto. Pengguna kini bebas mengunggah **lebih dari 4 foto** dokumentasi per BAP dengan tetap menjaga keamanan tipe berkas dan batas ukuran per berkas (4 MB/foto, format PNG/JPG/JPEG/WEBP) serta tampilan PDF bawaan maupun Template Word yang rapi.

## 2. Perubahan Backend (`BapController`)
- Menghapus batas `MAX_FOTOS = 4` pada validasi `'foto_files'` di `store()` dan `update()`, serta menghapus pengecekan batas total jumlah foto (`retainedPhotos + newUploadCount`).
- Tetap mempertahankan validasi per-file: `'foto_files.*' => 'image|mimes:jpeg,png,jpg,webp|max:4096'`.
- Kolom `foto_dokumentasi` pada 5 tabel BAP bertipe JSON/`array`, sehingga tidak membutuhkan perubahan skema database.

## 3. Paginasi Lampiran PDF Bawaan (`bap_pdf.blade.php`)
- Saat `tampilkan_foto_pdf` aktif dan `fotoDataUris` tidak kosong, foto dibagi per **4 foto per halaman** (grid `2×2`).
- Setiap halaman lampiran dimulai dengan `<div class="page-break"></div>`, kop surat dokumen `pelengkap_bap`, judul `LAMPIRAN DOKUMENTASI PEMBAYARAN`, dan subjudul nomor BAP.
- Apabila jumlah halaman lampiran lebih dari 1 (`totalFotoPages > 1`), subjudul menampilkan penomoran `Halaman Lampiran X dari Y`.

## 4. Tag Dinamis Template Word (`.docx`)
- **`SpjTemplateService::buildBapVariables()`:** Menghasilkan pasangan variabel `${foto_dokumentasi_1}` .. `${foto_dokumentasi_N}` dan `${foto_dokumentasi_1_keterangan}` .. `${foto_dokumentasi_N_keterangan}` untuk `N = max(4, count($fotos))`.
- **`SpjDocxTemplateEngine`:** Mengenali dan menyisipkan gambar untuk tag dinamis pola `^foto_dokumentasi_[1-9]\d*$` (beserta parameter ukuran opsional mis. `${foto_dokumentasi_5:8cm}`) serta mengenali tag keterangan `^foto_dokumentasi_[1-9]\d*_keterangan$` sebagai tag resmi pada analisis template.

## 5. Perubahan Frontend (`ModalFormBap.tsx`)
- Menghapus batas `MAX_FOTOS = 4`, pemotongan pilihan file, toast penolakan jumlah foto, serta status `disabled` pada tombol/input file.
- Memperbarui badge hitung ke `{totalFotoCount} Foto`, label tombol menjadi `Tambah Foto Dokumentasi` saat sudah ada foto, serta teks panduan untuk mencantumkan paginasi 4 foto/halaman PDF dan dukungan tag `${foto_dokumentasi_1}`, `${foto_dokumentasi_2}`, dst.

## 6. Rencana Verifikasi
- Menulis pengujian fitur/unit pada `tests/Feature/BapUnlimitedPhotoTest.php` (create 6 foto, update menjadi 8 foto, tolak file non-gambar 422, paginasi `bap_pdf.blade.php` untuk 4 vs 6 foto, serta variabel/tag dinamis Word).
- Menjalankan `vendor/bin/pint`, `php artisan test`, dan `npm run build` (`tsc && vite build`).
