# Desain Fitur BAP (Berita Acara Pembayaran) + Upload Foto Dokumentasi + Template Word

Tanggal: 2026-12-03

## 1. Tujuan & Cakupan
Menambahkan menu **BAP (Berita Acara Pembayaran)** pada grup sidebar **Fitur Pelengkap** (tepat setelah **Surat Pesanan**) yang berfungsi untuk membuat, mengelola, mencetak PDF, mengunggah **Foto Dokumentasi Pembayaran**, dan mengkustomisasi format dokumen menggunakan **Template Word (.docx)** — terintegrasi penuh di 5 varian anggaran (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).

## 2. Arsitektur Database & Model (5 Varian)
Satu migrasi `2026_12_03_000001_create_baps_tables.php` membuat 5 tabel paralel (`baps`, `kinerja_baps`, `silpa_baps`, `kinerja_silpa_baps`, `bosda_baps`) dengan model:
- `App\Models\Bap`
- `App\Models\KinerjaBap`
- `App\Models\SilpaBap`
- `App\Models\KinerjaSilpaBap`
- `App\Models\BosdaBap`

Kolom pada tiap tabel:
- Relasi: `sekolah_id`, `{penganggaran_fk}`, `{bku_fk}`.
- Identitas BAP: `nomor_bap`, `tanggal_bap`.
- Pihak Pertama: `pihak_pertama_nama`, `pihak_pertama_nip`, `pihak_pertama_jabatan`, `pihak_pertama_alamat`.
- Pihak Kedua: `pihak_kedua_nama`, `pihak_kedua_jabatan`, `pihak_kedua_instansi`, `pihak_kedua_alamat`.
- Dasar Pembayaran 1 (Surat Pesanan): `nomor_sp`, `tanggal_sp`, `uraian_pekerjaan`.
- Dasar Pembayaran 2 (Pemeriksaan / BAST): `nomor_pemeriksaan`, `tanggal_pemeriksaan`, `persentase_pekerjaan` (default `'100%'`), `nama_kegiatan`.
- Pembayaran: `nominal` (`decimal(15,2)`).
- Dokumentasi & Word: `foto_dokumentasi` (`json` — maks. 4 item `{path, caption, original_name}`), `tampilkan_foto_pdf` (`boolean`, default `true`), `custom_variables` (`json`).

Didaftarkan pada `VariantConfig::modelMap()` (`'bap'`) dan `HasBukuKasUmumBehavior::bap()`.

## 3. Alur Pembuatan & Auto-Prefill dari BKU
- Pembuatan BAP terhubung ke transaksi BKU (yang belum memiliki BAP), mengadopsi pola `BastController` & `SuratPesananController`.
- Pemilihan transaksi BKU otomatis mengisi nilai awal (tetap dapat diedit):
  - **Pihak Pertama:** Kepala Sekolah & NIP/NIY/NUPTK dari Penganggaran (dengan label dinamis via `OfficialIdLabel`), jabatan, alamat sekolah.
  - **Pihak Kedua & Dasar 1 & 2:** otomatis diprefill dari data `SuratPesanan` dan `Bast` milik BKU terkait (jika tersedia), serta fallback nama toko/penerima dari BKU.
  - **Nominal & Uraian Pekerjaan:** otomatis dari total & uraian BKU.

## 4. PDF Bawaan & Upload Foto Dokumentasi Pembayaran
- View PDF bawaan: `resources/views/pelengkap/bap_pdf.blade.php`.
  - **Halaman 1:** Tata letak sesuai PDF contoh (Kop Surat `pelengkap_bap`, Judul *BERITA ACARA PEMBAYARAN* & Nomor, pembuka hari/tanggal/bulan/tahun terbilang, blok *PIHAK PERTAMA* dengan label dinamis NIP/NIY/NUPTK, blok *PIHAK KEDUA*, poin *Berdasarkan* 1 & 2, blok *Nominal* + *Terbilang*, kalimat penutup, tanda tangan 2 kolom).
  - **Halaman 2 (Kondisional):** Ditampilkan jika `tampilkan_foto_pdf = true` dan ada foto terunggah; memuat grid 2×2 foto dokumentasi (base64 data URI) beserta keterangan masing-masing foto.
- Upload Foto Dokumentasi: maks. 4 foto per BAP (`jpeg/png/jpg/webp`, maks. 4 MB/foto) di disk `public` (`bap_dokumentasi/`), dilayani via route aman `GET /bap-media/{filename}` (`bap-media.show`).

## 5. Template Word (.docx) Kustom & Integrasi Sistem
- `SpjTemplate::TYPE_BAP = 'bap'` termasuk `CUSTOM_FORM_TYPES` dan `TYPES`.
- `SpjDocxTemplateEngine::IMAGE_VARIABLES` mendukung `${foto_dokumentasi_1}` s/d `${foto_dokumentasi_4}` beserta tag teks keterangan `${foto_dokumentasi_1_keterangan}` s/d `${foto_dokumentasi_4_keterangan}`.
- Dilengkapi generator starter `.docx` (`Unduh Contoh Template`) yang meniru format halaman 1 + tabel lampiran 4 foto di halaman 2.
- Terintegrasi ke `PermissionCatalog` (`bap`), `Sidebar.tsx`, `MobileAppLauncherSheet.tsx`, `MobileTopBar.tsx`, `MobileBastSpView.tsx`, Checklist Kop Surat (`pelengkap_bap`), dan `SpjPrintManifestService` (BAB IV Cetak SPJ Gabungan).
