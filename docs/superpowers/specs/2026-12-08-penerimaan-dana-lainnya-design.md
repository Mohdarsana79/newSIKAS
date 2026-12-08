# Desain Fitur Penerimaan Dana Lainnya pada Modal Penerimaan Dana

**Tanggal:** 2026-12-08
**Status:** Disetujui pengguna untuk implementasi

## 1. Latar Belakang & Tujuan
Bendahara sekolah terkadang menemukan dana masuk/pengembalian saldo kas di rekening bank yang tidak diketahui asal-usulnya (contoh: *"Saldo Kas Tak Di Ketahui"* tanggal `01 Januari 2024` sebesar `Rp 1.400.000`). Fitur ini memungkinkan pengguna mencatat penerimaan dana lainnya tersebut langsung di **Modal Daftar Penerimaan Dana** agar saldo kas bank pada halaman **BKU**, **BKP Bank**, dan **BKP Umum** konsisten dengan kondisi riil rekening bank, tanpa dianggap memenuhi Pagu BOSP Tahap 1/2.

## 2. Arsitektur Data
Menambahkan 1 kolom boolean `is_dana_lainnya` (default `false`) pada ke-5 tabel `*_penerimaan_danas` (`penerimaan_danas`, `kinerja_penerimaan_danas`, `silpa_penerimaan_danas`, `kinerja_silpa_penerimaan_danas`, `bosda_penerimaan_danas`) melalui migrasi terpadu dan mengeksposnya via trait `App\Models\Traits\HasPenerimaanDanaBehavior`.

- `sumber_dana`: untuk entri standar berisi opsi varian (mis. `Bosp Reguler Tahap 1`); untuk `is_dana_lainnya = true` berisi teks bebas yang diketik pengguna (maks 255 karakter).
- `tanggal_terima`: tanggal penerimaan dalam tahun anggaran penganggaran terkait.
- `jumlah_dana`: nominal penerimaan (`numeric|min:1` saat `is_dana_lainnya = true`).
- `saldo_awal` & `tanggal_saldo_awal`: selalu `null` untuk `is_dana_lainnya = true`.

## 3. Aturan Backend & Konsistensi Laporan
1. **Validasi Simpan (`PenerimaanDanaController::store`) & Cek ARKAS:**
   - Mendukung `is_dana_lainnya` (boolean).
   - Saat `is_dana_lainnya = true`: `sumber_dana` teks bebas wajib diisi, `tanggal_terima` wajib berada pada `tahun_anggaran` penganggaran terkait, `jumlah_dana >= 1`, dan **tidak** dibatasi 1 entri per tahun (multi-entri diperbolehkan).
   - Duplikasi sumber dana standar & pengecekan ARKAS hanya mempertimbangkan baris dengan `is_dana_lainnya = false`.
2. **Isolasi Pagu Tahap 2 (`PenatausahaanController::index`):**
   - Baris `is_dana_lainnya = true` dikecualikan dari hitungan `$totalDanaTercatat` / `$isPaguTerpenuhi` agar dana lainnya tidak otomatis membuka atau dianggap memenuhi pagu BOSP Tahap 2.
3. **Proteksi Foreign Key (`KwitansiController`, `TandaTerimaController`):**
   - Query `PenerimaanDana::where(...)` diurutkan `orderBy('is_dana_lainnya', 'asc')->orderBy('id', 'asc')` agar `penerimaan_dana_id` (`onDelete('cascade')`) memprioritaskan penerimaan BOSP reguler.
4. **Pencatatan di BKU, BKP Bank, dan BKP Umum:**
   - **BKU & `BukuKasService`:** Menambah `Saldo Non-Tunai / Bank` dan `Total Dana Tersedia`, serta tampil pada daftar transaksi BKU dengan penanda **Dana Lainnya**.
   - **BKP Bank (`BukuBankController` & partial `bkp-bank-table`):** Jika `is_dana_lainnya = true`, kolom `uraian` menampilkan kalimat pengguna persis (tanpa awalan `"Terima Dana "` atau format `"Tahap"`), menambah penerimaan dan saldo bank.
   - **BKP Umum (`BukuKasUmumController::siapkanDataRowsBkpUmum`):** Jika `is_dana_lainnya = true`, kolom `kode_rekening = '-'` dan `uraian` menampilkan kalimat pengguna persis (tanpa awalan `"Terima Dana "` maupun akhiran `"T.A YYYY"`), menambah penerimaan dan saldo akhir.

## 4. Antarmuka Modal Penerimaan Dana & BKU
- Pada `Penatausahaan/Index.tsx`, di tampilan utama modal *Daftar Penerimaan Dana* (tetap tersedia meskipun Tahap 1 & 2 sudah tercatat), ditambahkan checkbox Neo-Bento:
  *"Centang apabila anda memiliki dana lainnya yang tidak diketahui asalnya dan sudah dikembalikan ke kas bank"*
- Ketika dicentang, muncul form inline berisi: Keterangan (`TextInput`), Tanggal Dana (`DatePicker` dibatasi ke tahun anggaran aktif), Jumlah Penerimaan (`TextInput` berformat Rupiah), dan tombol **Simpan Dana Lainnya**.
- Kartu riwayat membedakan entri `is_dana_lainnya` dengan badge **Dana Lainnya** dan menyediakan aksi hapus 2 langkah untuk user dengan izin tulis.
- Pada `Bku.tsx` dan `MobileBkuView.tsx`, baris `penerimaan` dengan `is_dana_lainnya` menampilkan kalimat kustom pengguna beserta badge **Dana Lainnya**.

## 5. Rencana Verifikasi
- `vendor/bin/pint --test` pada seluruh file PHP yang dibuat/diubah.
- `php artisan test --filter=PenerimaanDanaLainnyaTest` serta test regresi BKU/BOSDA/BukuBank.
- `npm run build` (`tsc && vite build`).
