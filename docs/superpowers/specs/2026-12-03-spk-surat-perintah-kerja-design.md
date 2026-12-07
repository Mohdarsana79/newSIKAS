# Spesifikasi Fitur SPK (Surat Perintah Kerja)

- **Tanggal:** 2026-12-03
- **Status:** Disetujui & diimplementasikan

## 1. Tujuan
Menambahkan fitur **SPK (Surat Perintah Kerja)** di grup sidebar **Fitur Pelengkap** (tepat setelah BAP) across 5 varian anggaran (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) agar sekolah dapat membuat SPK terhubung transaksi BKU, mengelola tabel **Rincian Pekerjaan** (beserta kolom **Spesifikasi**) dan perhitungan pajak **PMK 131/2024**, mencetak PDF sesuai format resmi sekolah, serta menyesuaikan format melalui **Custom Template Word (.docx)**.

## 2. Arsitektur Data (5 Varian Paralel + JSON `rincian_items`)
- 5 tabel paralel: `spks`, `kinerja_spks`, `silpa_spks`, `kinerja_silpa_spks`, `bosda_spks`.
- Setiap tabel terhubung 1-to-1 (`unique`) dengan BKU varian terkait (`*_buku_kas_umum_id`) serta `*_penganggaran_id` dan `sekolah_id`.
- Baris **Rincian Pekerjaan** disimpan dalam kolom JSON `rincian_items` (`[{uraian, spesifikasi, qty, satuan, harga_satuan, subtotal}]`), di-prefill otomatis dari detail BKU (`uraianDetails`, fallback ke uraian & nominal BKU) dan bebas ditambah/ubah/hapus termasuk mengisi kolom **Spesifikasi**.
- Kolom nominal & pajak: `sub_total`, `dpp_nilai_lain`, `ppn_12`, `dpp_pph`, `total_harga`, plus flag `tampilkan_pajak` (default `true`) dan `auto_hitung_pajak` (default `true`).

## 3. Rumus Pajak PMK 131/2024 (PPN Inklusif)
Saat `auto_hitung_pajak = true` dan `sub_total > 0`:
- `dpp_pph = round(sub_total / 1.11)` (untuk `Rp800.000` -> `Rp720.721`)
- `dpp_nilai_lain = round((11 / 12) * (sub_total / 1.11))` (untuk `Rp800.000` -> `Rp660.661`)
- `ppn_12 = round(0.12 * ((11 / 12) * (sub_total / 1.11)))` (untuk `Rp800.000` -> `Rp79.279`)
- `total_harga = round(sub_total)` (untuk `Rp800.000` -> `Rp800.000`)

Pengguna juga dapat menonaktifkan perhitungan otomatis untuk mengisi nilai pajak manual, atau mematikan toggle `tampilkan_pajak` untuk menyembunyikan 3 baris pajak di PDF (mis. belanja non-PPN).

## 4. Format PDF Standar (`resources/views/pelengkap/spk_pdf.blade.php`)
- Kop surat standar SIKAS (`docKey: 'pelengkap_spk'`).
- Tabel header berbingkai: `SURAT PERINTAH KERJA ( SPK )`, `Nama Satuan Pendidikan`, `Nomor SPK`, `Tanggal`, `NAMA PAKET` (+ program & uraian pekerjaan), `keterangan_berlaku`, `SUMBER DANA`, serta `Waktu Pelaksana Kegiatan` dan `Waktu Penyelesaian Kegiatan` dalam format tanggal Bahasa Indonesia (contoh: `Senin, 12 Oktober 2026`).
- Tabel **RINCIAN PEKERJAAN** 7 kolom (`No`, `Uraian Barang / Jasa`, `Spesifikasi`, `QTY`, `Satuan`, `Harga Satuan`, `Sub Total`), blok ringkasan kanan bawah (`SUB TOTAL`, kondisional `DPP Nilai Lain` / `PPN12%` / `DPP PPH`, `Total Harga`), serta baris penuh `Terbilang : ( ... Rupiah )`.
- Blok `INSTRUKSI KEPADA PENYEDIA :`.
- Tanda tangan 2 kolom dengan proporsi lebar `38% / 28% / 34%`: kiri (`Untuk dan atas nama`, nama sekolah, `Selaku Kuasa Pengguna Anggaran`, nama, `Kepala Sekolah` tanpa baris NIP/NIY) dan kanan (`Untuk dan atas nama`, perusahaan penyedia, `Selaku Penyedia,`, nama, jabatan).

## 5. Integrasi Ekosistem
- **Custom Word (.docx):** `SpjTemplate::TYPE_SPK = 'spk'`, starter `.docx`, variabel header/paket/waktu/pajak/terbilang, dan tabel berulang rincian pekerjaan termasuk `${item_spesifikasi}` dan `${item_qty}`.
- **Kop Surat:** key `pelengkap_spk`.
- **Cetak SPJ Gabungan:** masuk BAB IV (`bukti_transaksi`) dengan key `'spk'`.
- **RBAC:** modul `'spk'` (`bendahara` write, `kepala_sekolah` read-only).
- **Navigasi & UI:** Sidebar desktop, Feature Search (`Ctrl+K`), `MobileAppLauncherSheet`, `MobileTopBar`, `MobileBastSpView`, dan halaman `FiturPelengkap/Spk/*`.
