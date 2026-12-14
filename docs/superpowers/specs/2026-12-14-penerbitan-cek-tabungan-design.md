# Desain Fitur Penerbitan Cek Tabungan pada Rekapitulasi

**Tanggal:** 2026-12-14
**Status:** Disetujui pengguna untuk implementasi

## 1. Latar Belakang & Tujuan
Pada beberapa daerah, bendahara sekolah BOSP diwajibkan melakukan pencatatan **Penerbitan Cek Tabungan** (mutasi bank pada buku tabungan/rekening koran) ke dalam **Buku Kas Pembantu Bank (BKP Bank)** dan **Buku Kas Umum (BKP Umum)**. Fitur ini menyediakan tombol dan modal **Penerbitan Cek** di halaman Rekapitulasi agar pengguna dapat mengaktifkan pencatatan secara opsional per tahun anggaran, menambah satu atau beberapa card transaksi cek, dan otomatis mencatatkannya mengikuti konvensi Rekening Koran Bank: **Mutasi Debet** sebagai **Pengeluaran (Debet)** dan **Mutasi Kredit** sebagai **Penerimaan (Kredit)**.

## 2. Arsitektur Data (Multi-Varian — 5 Varian)
1. **Flag Penganggaran (`is_penerbitan_cek`)**:
   - Menambahkan kolom boolean `is_penerbitan_cek` (default `false`) pada ke-5 tabel penganggaran: `penganggarans`, `kinerja_penganggarans`, `silpa_penganggarans`, `kinerja_silpa_penganggarans`, dan `bosda_penganggarans`, diekspos via trait `HasPenganggaranBehavior`.
2. **Tabel Terpadu `penerbitan_ceks`**:
   - Kolom: `id`, `variant` (`string(32)`, default `'reguler'`), `penganggaran_id` (`unsignedBigInteger`), `tanggal` (`date`), `keterangan` (`string`), `mutasi_debit` (`decimal(15,2)`, default `0`), `mutasi_kredit` (`decimal(15,2)`, default `0`), `timestamps`.
   - Index komposit pada `['variant', 'penganggaran_id', 'tanggal']`.
   - Model `App\Models\PenerbitanCek` dengan scope & helper query per `(variant, penganggaran_id)` yang hanya mengembalikan data aktif bila `$penganggaran->is_penerbitan_cek === true`.
3. **Perilaku saat Uncheck (Dimatikan)**:
   - Jika pengguna mematikan checkbox lalu menyimpan, `is_penerbitan_cek` diubah ke `false` sedangkan baris di `penerbitan_ceks` **tetap disimpan aman** (tidak dihapus). Seluruh baris otomatis tersembunyi dari BKP Bank, BKP Umum, ekspor, dan perhitungan saldo; bila dicentang kembali, seluruh card yang tersimpan muncul kembali.

## 3. Aturan Pencatatan & Sinkronisasi Saldo
- **1 Card = 1 Baris**:
  - Setiap card yang tanggalnya masuk pada bulan/periode laporan tampil sebagai **1 baris** di **BKP Bank** dan **BKP Umum** (web, cetak PDF, ekspor Excel, dan Template Word):
    - `tanggal`: tanggal card
    - `kode_rekening`: `'-'`
    - `no_bukti`: `'-'`
    - `uraian`: `keterangan` dari card
    - `penerimaan`: `mutasi_kredit`
    - `pengeluaran`: `mutasi_debit`
- **Selisih Bersih & Carry-Over Saldo**:
  - Selisih bersih `(+ mutasi_kredit - mutasi_debit)` dari entri aktif ikut memengaruhi saldo akhir bulan berjalan dan terbawa ke `saldo_awal` bulan berikutnya di `BukuKasService` (`hitungSaldoBankSebelumBulan`, `hitungSaldoAkhirBkpBank`, `hitungSaldoBankSampaiTanggal`, `getDataFromBkpUmumCalculation`, `hitungTotalDanaTersedia`, dan saldo non-tunai BKU) serta `RekapitulasiRealisasiController`.
  - Apabila dalam satu card `mutasi_debit === mutasi_kredit`, selisih bersih otomatis `Rp 0` sehingga saldo akhir tetap sama sementara total Penerimaan & Pengeluaran tetap mencerminkan mutasi cek tersebut.

## 4. Antarmuka Modal & Tombol Rekapitulasi
- Tombol **Penerbitan Cek** ditempatkan pada header aksi halaman [Rekapitulasi.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penatausahaan/Rekapitulasi.tsx) di samping tombol **Setting Pajak** (hanya untuk user dengan izin tulis penatausahaan), dilengkapi badge jumlah catatan aktif.
- Modal Neo-Bento `PenerbitanCekModal.tsx` menampilkan:
  - Checkbox wajib dengan keterangan: *"Centang jika daerah anda mewajibkan pencatatan penerbitan cek tabungan"*.
  - Daftar **Card Penerbitan Cek** (Tanggal via `DatePicker`, Keterangan, Mutasi Debit, Mutasi Kredit dengan format Rupiah `100.000` dan placeholder `0`).
  - Tombol **Tambah Form Penerbitan Cek** untuk menambah card baru secara dinamis dan tombol hapus card bila jumlah card > 1.
  - Ringkasan total Mutasi Debit, Mutasi Kredit, dan selisih bersih sebelum simpan.
