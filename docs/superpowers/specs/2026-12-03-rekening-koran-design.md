# Spesifikasi Fitur Rekening Koran (Catatan & Arsip PDF/Gambar)

- **Tanggal:** 2026-12-03
- **Status:** Disetujui & diimplementasikan

## 1. Tujuan
Menambahkan fitur **Rekening Koran** pada grup sidebar **Fitur Pelengkap** (tepat setelah SPK) yang terisolasi per 5 varian anggaran (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) dengan **2 tab utama**:
1. **Tab 1 — Catatan Rekening Koran:** pencatatan mutasi baris-per-baris secara manual beserta perhitungan saldo berjalan otomatis (`saldo = sebelumnya + kredit - debet`, D/K otomatis), cetak PDF format standar bank (tanpa Kop Surat Sekolah, mendukung logo bank opsional), dan dukungan penuh **Custom Template Word (.docx)**.
2. **Tab 2 — Arsip Rekening Koran:** gudang unggah dan penyimpanan arsip scan asli Rekening Koran dalam bentuk **PDF maupun Gambar** (PNG/JPG/JPEG/WEBP) dengan pratinjau langsung, unduhan file asli, konversi gambar ke PDF, serta integrasi ke Cetak SPJ Gabungan.

## 2. Arsitektur Basis Data & Model
Menggunakan 2 tabel berkolom `variant` + `tahun_anggaran` + `sekolah_id` (`rekening_korans` dan `rekening_koran_arsips`) karena dokumen Rekening Koran bersifat per periode rekening bank (tidak 1-to-1 per transaksi BKU):
- `RekeningKoran` (`rekening_korans`): menyimpan identitas bank (`nama_bank`, `kantor_cabang`, `alamat_bank`, `logo_bank_path`), nasabah (`nama_nasabah`, `alamat_nasabah`), info rekening (`nomor_rekening`, `mata_uang`, `npwp`, `periode_awal`, `periode_akhir`), ringkasan (`saldo_awal`, `total_mutasi_debet`, `total_mutasi_kredit`, `saldo_akhir`, `saldo_akhir_dk`), array JSON `mutasi_items`, metadata tanda tangan (`kota_cetak`, `tanggal_cetak`, `nama_penandatangan`, `jabatan_penandatangan`), dan `custom_variables`.
- `RekeningKoranArsip` (`rekening_koran_arsips`): menyimpan metadata dokumen arsip (`judul`, `nama_bank`, `nomor_rekening`, `periode_awal`, `periode_akhir`, `keterangan`), lokasi file (`file_path`, `original_filename`, `mime_type`, `file_kind` `'pdf'|'image'`, `file_size`), dan `uploaded_by`.

## 3. Format PDF & Custom Template Word (.docx)
- **PDF Standar Tab 1 (`resources/views/pelengkap/rekening_koran_pdf.blade.php`):**
  - Header bank di kiri (logo bank opsional + nama bank, cabang, alamat) dan identitas nasabah/sekolah di kanan, tanpa Kop Sekolah.
  - Blok info (`NO. REKENING`, `MATA UANG`, `NPWP`, `PERIODE`) dan judul terpusat `REKENING KORAN`.
  - Tabel mutasi 11 kolom (`No`, `Tgl Transaksi`, `No. Arsip`, `Kode`, `Keterangan`, `Mutasi Debet`, `Mutasi Kredit`, `Saldo`, `D/K`, `UserId`, `Cab Lok`), baris awal `SALDO AWAL`, blok ringkasan kanan bawah (`SALDO AWAL`, `MUTASI DB`, `MUTASI KR`, `SALDO AKHIR`), serta tanggal/tanda tangan penutup.
- **Custom Word (.docx):** `SpjTemplate::TYPE_REKENING_KORAN = 'rekening_koran'` dengan image tag `${logo_bank}` dan item rows (`${item_no}`, `${item_tanggal}`, `${item_no_arsip}`, `${item_kode}`, `${item_keterangan}`, `${item_debet}`, `${item_kredit}`, `${item_saldo}`, `${item_dk}`, `${item_user_id}`, `${item_cab_lok}`).
- **Cetak SPJ Gabungan (BAB V):** Catatan Rekening Koran (`rekening_koran`) dan Arsip Rekening Koran (`rekening_koran_arsip`) muncul pada BAB V sesuai varian & tahun anggaran, dengan arsip gambar otomatis dikonversi menjadi halaman PDF lewat `rekening-koran.arsip.pdf`.

## 4. Keamanan & RBAC
- Modul `rekening_koran` pada `PermissionCatalog` (`bendahara`: `write`, `kepala_sekolah`: `read`).
- Validasi magic bytes (`%PDF-` atau `image/*`) saat unggah arsip PDF/Gambar serta `X-Content-Type-Options: nosniff` saat penyajian file.
