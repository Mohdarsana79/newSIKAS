# Spesifikasi Desain Fitur PBD ARKAS (Perencanaan Berbasis Data ARKAS)

Tanggal: 7 Desember 2026  
Status: Disetujui untuk implementasi

## 1. Tujuan & Ruang Lingkup
Menyediakan modul **PBD ARKAS** tingkat sekolah di SIKAS untuk menyusun **Lembar Kerja Rencana Kerja Jangka Pendek (RKJP/RKT)** dan **Lembar Kerja Rancangan ARKAS** berdasarkan file Excel **Rapor Pendidikan & PBD** resmi Kemendikdasmen (6 sheet).

- Setiap sesi PBD memisahkan **Tahun Rapor Pendidikan** (`tahun_rapor`, misal `2026`) dan **Tahun Perencanaan** (`tahun_perencanaan`, default `tahun_rapor + 1`, misal `2027`).
- Lembar Kerja ARKAS di modul ini berfungsi sebagai **dokumen rancangan & rujukan resmi** (untuk dicetak PDF atau diekspor ke Excel sebelum diinput ke aplikasi desktop ARKAS), **tidak** menulis langsung ke tabel RKAS/Penganggaran SIKAS.
- Mendukung input **manual**, pemilihan dari **Rekomendasi Kemendikdasmen (Sheet 2.1 & 2.2)**, serta **bantuan AI (DeepSeek)** secara hybrid bertahap dengan modal pratinjau sebelum disimpan.

## 2. Alur Kerja Sistem
1. **Upload Rapor Pendidikan (`.xlsx`/`.xls`) atau Buat Sesi Baru**:
   - Parser PHP deterministik (`RaporPendidikanExcelParser`) membaca sheet `2. LAPORAN RAPOR`, `2.1 REKOM. KESELURUHAN`, dan `2.2 REKOM. PRIORITAS`, serta opsional mengimpor baris isi non-`[CONTOH]` dari sheet `3. LEMBAR KERJA RKJP` & `4. LEMBAR KERJA ARKAS`.
   - Klasifikasi capaian **Merah (`kurang`)**, **Kuning (`sedang`)**, **Hijau (`baik`)**, dan **Tidak Tersedia (`tidak_tersedia`)** dideteksi dari teks kolom `Capaian` serta verifikasi silang warna fill cell Excel (`#FFEED0D3`, `#FFEED1A0`, `#FFCEE0D6`).
2. **Analisis Rapor Pendidikan**:
   - Menampilkan ringkasan KPI capaian Merah/Kuning/Hijau, filter dimensi (`A`, `C`, `D`, `E`), tren skor tahun lalu, serta daftar rekomendasi prioritas dan keseluruhan lengkap dengan padanan **Kegiatan ARKAS**.
   - Tombol **Analisis dengan AI** menghasilkan ringkasan eksekutif, kekuatan utama, masalah prioritas, strategi benahi, dan catatan penganggaran (`ai_analysis_json`).
3. **Lembar Kerja RKJP / RKT**:
   - Mengelola 6 kolom resmi RKJP (`No`, `Identifikasi`, `Akar Masalah`, `Kegiatan Benahi`, `Penjelasan Implementasi Kegiatan`, `Apakah Kegiatan Membutuhkan Biaya?` -> `Ya`/`Tidak`).
   - Tersedia 3 jalur input: Manual, Ambil dari Rekomendasi 2.1/2.2, dan **Bantu Susun dengan AI** (pratinjau interaktif sebelum simpan).
4. **Lembar Kerja Rancangan ARKAS**:
   - Merinci kegiatan RKJP yang membutuhkan biaya (`butuh_biaya = true`) dalam 10 kolom resmi (`No`, `Kegiatan Benahi`, `Penjelasan Implementasi Kegiatan`, `Kegiatan ARKAS`, `Uraian Kegiatan ARKAS`, `Bulan Dianggarkan`, `Jumlah`, `Satuan`, `Harga Satuan`, `Total`), dilengkapi pemantauan **Target Pagu Anggaran**.
   - Tersedia input manual (autocomplete `Kegiatan ARKAS` dari rekomendasi + referensi master `KodeKegiatan` & `RefSatuan`) dan **Bantu Rincikan dengan AI** (pratinjau interaktif sebelum simpan).
   - Nilai `total` selalu dihitung di server (`round(jumlah * harga_satuan, 2)`).
5. **Pengesahan, Cetak PDF Resmi & Export Excel**:
   - Mendukung status dokumen `draft` / `final` (saat `final`, mutasi ditolak `422` hingga dikembalikan ke `draft`), data penandatangan `Mengetahui` (Komite/Yayasan) dan `Mengesahkan` (Kepala Sekolah).
   - Ekspor **PDF RKJP** & **PDF Lembar Kerja ARKAS** memakai Kop Surat sekolah SIKAS (`partials.doc_kop_surat`), serta **Export Excel `.xlsx`** multi-sheet (`1. RINGKASAN RAPOR`, `2. LEMBAR KERJA RKJP`, `3. LEMBAR KERJA ARKAS` dengan rumus Excel).

## 3. Skema Database (5 Tabel)
- `pbd_plans`: header siklus perencanaan (`tahun_rapor`, `tahun_perencanaan` unique pair, identitas satuan, file path, `sumber_dana_acuan`, `target_pagu_anggaran`, `status`, `ai_analysis_json`, metadata pengesahan).
- `pbd_rapor_indicators`: seluruh baris indikator dari `2. LAPORAN RAPOR`.
- `pbd_rapor_recommendations`: rekomendasi prioritas & keseluruhan (`kegiatan_arkas_list` JSON).
- `pbd_rkjp_items`: baris RKJP/RKT beserta `butuh_biaya` dan `recommendation_id` opsional.
- `pbd_arkas_items`: rincian belanja ARKAS dengan FK opsional ke `pbd_rkjp_items`.

## 4. Hak Akses (RBAC)
- Modul baru `pbd_arkas` pada `PermissionCatalog` (`supports_write = true`).
- Default untuk role `bendahara` = `write`, role `kepala_sekolah` = `write`, role kustom default = `none`.
- Route `GET` (index, PDF, Excel) terbuka untuk akses `read` & `write`; seluruh route mutasi dan panggilan AI (`POST`/`PUT`/`PATCH`/`DELETE`) mewajibkan akses `write`.
