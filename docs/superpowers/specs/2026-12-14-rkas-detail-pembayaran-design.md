# Spesifikasi Desain: Halaman Detail Pembayaran Rincian Pencairan

**Tanggal:** 14 Desember 2026  
**Status:** Disetujui untuk implementasi

---

## 1. Latar Belakang & Tujuan

Pada tab **Rincian Pencairan (RP)** di RKAS Awal, RKAS Perubahan, dan SiLPA RKAS, pengguna mengisikan data penerima pembayaran (nama penerima, jabatan, nomor rekening, bank) dan potongan pajak (PPN, PPh 23, PPh 21) pada masing-masing item kegiatan/belanja.

Saat ini belum ada tampilan khusus yang merekapitulasi **total penerimaan pembayaran per rekening & nama penerima** beserta visualisasi infografis interaktif dan ekspor laporan terpisah. Halaman **Detail Pembayaran** hadir untuk:
1. Menampilkan daftar rekapitulasi total penghasilan bruto, total pajak, dan jumlah diterima bersih untuk setiap kombinasi `(Nomor Rekening, Nama Penerima)`.
2. Menyediakan infografis interaktif (KPI ringkasan + grafik Top 10 Penerima, Tren Bulanan, Komposisi Pajak & Sebaran Bank) serta drill-down rincian item per penerima.
3. Mendukung filter **Tahap** dan **Bulan** yang konsisten dengan Rincian Pencairan di seluruh varian BOSP (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
4. Menyediakan ekspor **PDF** dan **Excel** yang sinkron dengan filter aktif.

---

## 2. Navigasi & Penempatan Tombol

1. **Tombol "Detail Pembayaran"**:
   - Ditempatkan pada toolbar kontrol di [`TabRincianPencairan.tsx`](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Partials/TabRincianPencairan.tsx), berdampingan dengan tombol `Cetak PDF` dan `Excel`.
   - Tidak ditempatkan pada `TabRincianPerubahan.tsx`.
   - Dapat diakses oleh seluruh pengguna yang memiliki izin baca modul `penganggaran` (tidak dibatasi `canWrite`).
   - Saat diklik, menavigasi ke halaman Detail Pembayaran sesuai sumber (`rkas` atau `rkas-perubahan`) dan varian aktif melalui prefix route varian, dengan membawa query `tahap` dan `bulan` yang sedang dipilih di Rincian Pencairan.
2. **Navigasi Kembali ke Tab Rincian Pencairan**:
   - Halaman Detail Pembayaran menyediakan tombol **Kembali ke Rincian Pencairan** yang menuju halaman summary (`rkas.summary` atau `rkas-perubahan.summary`) dengan query `?tab=Rincian Pencairan`.
   - `Rkas/Summary.tsx`, `RkasPerubahan/Summary.tsx`, dan `SilpaRkas/Summary.tsx` membaca query parameter `tab` saat inisialisasi `activeTab`; jika nilainya valid pada daftar tab halaman tersebut, tab tersebut langsung dibuka.

---

## 3. Aturan Filter Tahap, Bulan & Varian

Mengikuti aturan penguncian Tahap di Rincian Pencairan:
- **RKAS Awal** (`reguler`, `kinerja`, `bosda`): hanya **Tahap 1** (`Januari`–`Juni`). Permintaan `?tahap=2` otomatis diarahkan ke Tahap 1.
- **RKAS Perubahan** (`reguler`, `kinerja`): hanya **Tahap 2** (`Juli`–`Desember`). Permintaan `?tahap=1` otomatis diarahkan ke Tahap 2. (Varian `silpa`, `kinerja_silpa`, dan `bosda` tidak menggunakan RKAS Perubahan dan tetap dilindungi middleware `RkasPerubahanController`).
- **SiLPA RKAS** (`silpa`, `kinerja_silpa` pada `rkas`): mendukung **Tahap 1** maupun **Tahap 2**.
- **Filter Bulan**: `Semua` (seluruh bulan dalam tahap aktif) atau salah satu dari 6 bulan pada tahap aktif. Pergantian Tahap mereset Bulan ke `Semua`.

---

## 4. Logika Agregasi & Kolom Data

Dikelola terpusat pada `App\Services\RkasPaymentDetailService`:
1. **Item yang dihitung**: baris RKAS / RKAS Perubahan milik penganggaran dan tahap aktif dengan nilai bruto `jumlah * harga_satuan > 0`.
2. **Perhitungan per baris**:
   - `penghasilan` (Bruto) = `jumlah * harga_satuan`
   - `pot_ppn` = `pot_ppn ?? 0`
   - `pot_pph23` = `pot_pph23 ?? 0`
   - `pot_pph21` = `(pot_pph21 ?? 0) + (pot_pph21_narasumber ?? 0)`
   - `pajak` = `pot_ppn + pot_pph23 + pot_pph21`
   - `diterima` (Neto) = `penghasilan - pajak`
   - `uraian` item mengikuti mode tampilan (`uraian_gabungan` bila ada, lalu `uraian_arkas` saat mode ARKAS aktif, atau `uraian`).
3. **Pengelompokan & Resolusi Penerima / Rekening**:
   - Nilai `nomor_rekening`, `nama_penerima`, `bank`, `jabatan` di-trim dan nilai `'-'` dianggap kosong.
   - Bila baris RKAS Perubahan belum memiliki nama dan nomor rekening secara langsung (misalnya hasil `salinDariRkas` atau perubahan hanya pada sebagian bulan), identitas penerima diwariskan mengikuti urutan prioritas paritas `TabRincianPencairan`: (1) grup `uraian_gabungan` pada tabel & tahap aktif, (2) baris `rkas` Murni yang cocok pada bulan sama, tahap sama, atau lintas bulan (pencocokan eksak harga satuan lebih dulu, lalu longgar pada `kode_rekening_id + uraian`), (3) bulan lain dari item yang sama di tabel aktif. Nilai bruto (`penghasilan`) dan pajak tetap dibaca strictly dari baris tabel aktif.
   - Jika setelah fallback `nomor_rekening` dan `nama_penerima` keduanya tetap kosong, baris dimasukkan ke grup khusus `Belum Diisi / Tanpa Rekening` (`key = '__unassigned__'`, `is_unassigned = true`).
   - Selain itu, baris digabungkan menurut kunci ternormalisasi `(nomor_rekening tanpa spasi/strip lowercase, nama_penerima spasi tunggal lowercase)`.
   - Urutan default: penerima yang sudah terisi diurutkan berdasarkan `penghasilan` terbesar (tie-breaker nama penerima A–Z), dan grup `Belum Diisi / Tanpa Rekening` selalu ditempatkan di urutan paling bawah.
   - Pengguna juga dapat mengurutkan kolom `Rekening`, `Nama`, `Penghasilan`, `Pajak`, dan `Diterima Bersih` (dengan grup `Belum Diisi / Tanpa Rekening` tetap berada di baris paling bawah).
4. **Kolom Tabel Utama**:
   - `Nomor`
   - `Rekening` (menampilkan nomor rekening + badge `Bank`)
   - `Nama` (nama penerima + sub-info jabatan & jumlah item, serta penanda khusus jika belum diisi)
   - `Penghasilan` (total bruto)
   - `Pajak` (total potongan pajak + ringkasan PPN/PPh 23/PPh 21)
   - `Diterima Bersih` (`Penghasilan - Pajak`)
   - `Aksi` (`Rincian` untuk membuka modal daftar item pembentuk angka penerima tersebut)
5. **Toggle Grup Belum Diisi**:
   - Secara default grup `Belum Diisi / Tanpa Rekening` ditampilkan dan dapat di-toggle tampil/sembunyi oleh pengguna pada halaman web; status toggle juga diteruskan ke query export PDF & Excel (`include_unassigned=1|0`).

---

## 5. Infografis Interaktif (`DetailPembayaran.tsx`)

1. **4 Kartu KPI Ringkasan** (reaktif terhadap filter Bank, Pencarian, dan Toggle Belum Diisi):
   - Total Penghasilan (Bruto)
   - Total Pajak (disertai persentase efektif terhadap bruto dan rincian PPN, PPh 23, PPh 21)
   - Total Diterima Bersih (Neto & persentase rasio diterima)
   - Jumlah Penerima / Rekening Aktif (disertai badge peringatan bila masih terdapat item tanpa rekening)
2. **Grafik Interaktif (`react-apexcharts`, mendukung Light & Dark Mode)**:
   - **Top 10 Penerima Pembayaran**: Horizontal Bar Chart (Bruto vs Diterima Bersih); klik bar membuka modal rincian penerima terkait.
   - **Tren Pembayaran Bulanan**: Grouped Column Chart 6 bulan pada tahap aktif (`Penghasilan`, `Pajak`, `Diterima Bersih`); klik kolom bulan memilih bulan tersebut sebagai filter.
   - **Komposisi Pajak / Sebaran Bank**: Donut Chart dengan switcher antara `Komposisi Pajak` (PPN, PPh 23, PPh 21) dan `Sebaran per Bank`.

---

## 6. Routing & Keamanan (RBAC)

Route didaftarkan dalam `routes/variant.php` untuk seluruh varian:
- `GET /rkas/{id}/detail-pembayaran` → `rkas.detail-pembayaran`
- `GET /rkas/{id}/detail-pembayaran/export-pdf` → `rkas.detail-pembayaran.export-pdf`
- `GET /rkas/{id}/detail-pembayaran/export-excel` → `rkas.detail-pembayaran.export-excel`
- `GET /rkas-perubahan/{id}/detail-pembayaran` → `rkas-perubahan.detail-pembayaran`
- `GET /rkas-perubahan/{id}/detail-pembayaran/export-pdf` → `rkas-perubahan.detail-pembayaran.export-pdf`
- `GET /rkas-perubahan/{id}/detail-pembayaran/export-excel` → `rkas-perubahan.detail-pembayaran.export-excel`

Prefix `rkas` dan `rkas-perubahan` sudah dipetakan di `App\Config\PermissionCatalog` ke modul `penganggaran` level `read` untuk method `GET`.

---

## 7. Rencana Verifikasi

1. Feature test PHPUnit (`tests/Feature/RkasDetailPembayaranTest.php`) mencakup:
   - Agregasi `(nomor_rekening, nama_penerima)` termasuk penggabungan `pot_pph21 + pot_pph21_narasumber`.
   - Aturan kunci Tahap (RKAS Awal -> Tahap 1, RKAS Perubahan -> Tahap 2, SiLPA -> Tahap 1 & 2) dan filter Bulan.
   - Grup `Belum Diisi / Tanpa Rekening` dan parameter `include_unassigned=0`.
   - Isolasi antar varian (`reguler` vs `silpa`).
   - Export PDF (`200`, `application/pdf`) dan Export Excel (`200`, `application/vnd.ms-excel`).
   - Otorisasi RBAC modul `penganggaran` (read diizinkan, none ditolak 403).
2. Formatting PHP (`vendor/bin/pint`), PHPUnit, dan TypeScript + Vite build (`npm run build`).
