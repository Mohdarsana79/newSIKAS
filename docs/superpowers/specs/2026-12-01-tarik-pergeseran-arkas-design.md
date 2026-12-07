# Spesifikasi Desain: Pemilih Versi ARKAS, Tarik Pergeseran dari ARKAS, dan Penyempurnaan Mesin Rekonsiliasi

- **Tanggal:** 2026-12-01
- **Status:** Disetujui Pengguna
- **Ruang Lingkup:** Menambahkan dukungan penuh **Tarik Pergeseran dari ARKAS** serta pemilihan versi anggaran (`is_revisi`) pada halaman **RKAS Awal** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`) dan **RKAS Perubahan** (`reguler`, `kinerja`), sekaligus mengatasi akar masalah ketidaksesuaian data saat penarikan ARKAS.

---

## 1. Masalah yang Diselesaikan

1. Di database `arkas.db`, setiap pergeseran membentuk versi baris baru pada tabel `anggaran` menggunakan kolom `is_revisi`:
   - `is_revisi = 0`: **RKAS Murni**
   - `is_revisi = 1..99`: **Pergeseran RKAS Awal** (ke-1, ke-2, dst.)
   - `is_revisi = 100`: **RKAS Perubahan**
   - `is_revisi >= 101`: **Pergeseran RKAS Perubahan** (ke-1, ke-2, dst.)
2. Sebelumnya `dump_rkas.py` dan `dump_rkas_perubahan.py` hanya mengambil versi tertinggi tanpa memberi pemilih versi `is_revisi`, dan tombol **Tarik dari ARKAS** dikunci saat Mode Pergeseran aktif.
3. Terdapat tiga celah rekonsiliasi di `ArkasRkasSyncService` saat terjadi pergeseran:
   - Singkatan satuan SIKAS vs ARKAS belum dinormalisasi secara luas (`ok` ↔ `orang / kegiatan`, `jp` ↔ `orang / jam / pelajaran`, `ob` ↔ `orang / bulan`, `oj`, `oh`, dll.).
   - Baris ber-BKU yang harga & volumenya 100% cocok tetapi berbeda bulan ditolak sebagai konflik (`protected_bku` + `unmatched_arkas`).
   - Pada RKAS Perubahan, baris Tahap 1 tanpa BKU tidak bisa disesuaikan jika di ARKAS terjadi pergeseran Tahap 1 sebelum Perubahan.

---

## 2. Engine Python ARKAS (`dump_rkas.py` & `dump_rkas_perubahan.py`)

- Mendukung flag opsional `--id-anggaran=<id>` dan `--prefer-pergeseran` di antara argumen setelah `sumber_dana_id` (tetap menempatkan `manual_db_path` sebagai argumen non-flag agar kompatibel dengan `ArkasEngineService::runScriptRaw()`).
- Mengembalikan daftar **`available_versions`** untuk tahun & sumber dana aktif (`soft_delete = 0`), mencakup versi **`is_approve = 1` (Disetujui)** maupun **`is_approve = 0` (Draf ARKAS)**:
  - Setiap entri memuat `id_anggaran`, `is_revisi`, `label`, `is_pergeseran`, `is_approve`, `pagu`, `create_date`, `last_update`, `total_alokasi`, `total_alokasi_rp`.
- Prioritas pemilihan otomatis bila `--id-anggaran` tidak diberikan:
  1. Jika `--prefer-pergeseran` aktif: pilih versi pergeseran terbaru (`is_approve = 1` diprioritaskan, fallback ke draf), jika tidak ada fallback ke default.
  2. Default: versi `is_approve = 1` dengan `is_revisi` tertinggi, fallback ke draf (`is_approve = 0`) dengan `is_revisi` tertinggi.
- Response `check` dan `dump` selalu menyertakan `available_versions`, `selected_id_anggaran`, `is_pergeseran`, dan `is_approve`.

---

## 3. Mesin Rekonsiliasi (`ArkasRkasSyncService`)

1. **Normalisasi & Sinonim Satuan Diperluas:**
   - Membersihkan spasi ganda dan spasi di sekitar tanda `/` (mis. `"orang / kegiatan"` → `"orang/kegiatan"`), lalu memetakan sinonim standar `ok`, `ob`, `oj`, `oh`, `jp`, `pak`/`pack`, `pcs`/`buah`/`bh`, `set`/`stel`, `rim`/`ream`, `ls`/`lumpsum`, `kl`/`kali`, `thn`/`tahun`, `exp`/`eks`/`eksemplar`.
2. **Pass 4b — Sandingan Aman Lintas Bulan Baris Ber-BKU:**
   - Saat `$isReconcile` aktif dan baris ber-BKU memiliki kecocokan 1-ke-1 dengan item ARKAS pada kegiatan, rekening, harga satuan, satuan, dan volume yang sama (hanya berbeda bulan), `uraian_arkas` dan `id_barang_arkas` tetap disandingkan tanpa mengubah `bulan`, `jumlah`, `harga_satuan`, maupun `satuan` di SIKAS.
   - Baris ini dicatat pada daftar informasional **`cross_month_bku_preserved`** (bukan error `protected_bku` / `unmatched_arkas`).
   - Jika volume ARKAS turun di bawah volume terpakai BKU, harga berbeda, atau item ber-BKU dihapus di ARKAS, proteksi keras BKU tetap aktif dan melaporkan konflik.
3. **Opsi Penyesuaian Tahap 1 Tanpa BKU pada RKAS Perubahan (`$includeTahap1`):**
   - Secara bawaan (`$includeTahap1 = false`), Tahap 1 (Jan–Jun) pada RKAS Perubahan dikunci.
   - Saat `$includeTahap1 = true`, `loadSpentVolumeByRkasId()` memuat volume BKU seluruh bulan 1–12 sehingga baris Tahap 1 yang sudah ber-BKU tetap terkunci ketat, sedangkan baris Tahap 1 tanpa BKU disesuaikan mengikuti ARKAS.

---

## 4. Integrasi Adaptif ke `RkasPergeseranService` & Controller

Saat `pullArkasRkas` atau `pullArkasRkasPerubahan` dijalankan pada mode `reconcile` dengan data SIKAS yang sudah terisi:

1. **Dipicu dari dalam Mode Pergeseran Aktif:** perubahan langsung masuk ke draft sesi aktif, tetap berstatus `aktif`, sehingga Bendahara dapat meninjau 3/4 card keseimbangan lalu klik **Ajukan** atau **Batalkan Pergeseran**.
2. **Dipicu dari luar Mode Pergeseran pada versi Pergeseran (`is_revisi` 1..99 untuk RKAS Awal atau `101+` untuk RKAS Perubahan):**
   - Jika terdapat perubahan nyata (`updated > 0 || inserted > 0 || deleted > 0`), `RkasPergeseranService::recordFromArkasReconcile()` membandingkan snapshot baseline pra-tarik dengan snapshot pasca-tarik:
     - **Semua kategori seimbang (`selisih === 0`) DAN `is_approve === 1`:** dicatat langsung ke `rkas_pergeserans` dengan status `disetujui` dan catatan otomatis `"Tarik Pergeseran ... dari ARKAS"`, lengkap dengan `changes_summary`.
     - **Ada kategori tidak seimbang ATAU status versi ARKAS masih Draf (`is_approve = 0`):** otomatis membuat/membuka sesi **`aktif`** beserta `baseline_items` agar Bendahara bisa memeriksa card merah atau membatalkan (*rollback* penuh ke baseline).

---

## 5. Antarmuka Pengguna (Frontend)

1. **`RkasPergeseranCards.tsx`:** Tombol **Tarik Pergeseran ARKAS** pada panel Mode Pergeseran aktif (untuk varian pendukung ARKAS & non-read-only).
2. **`RkasSecondaryActionBar.tsx`:** Tombol **Tarik dari ARKAS** tetap aktif selama Mode Pergeseran aktif (hanya dinonaktifkan saat terkunci pengesahan Kepala Sekolah / RKAS terkunci).
3. **`ArkasAwalPreviewModal.tsx`:**
   - Pemilih versi ARKAS (`available_versions`) dengan badge **Disetujui** / **Draf ARKAS** dan jumlah baris, me-refresh *dry-run preview* otomatis saat versi diganti.
   - Checkbox **"Sertakan penyesuaian Tahap 1 (khusus baris tanpa BKU)"** khusus `scope === 'perubahan'`.
   - Info kontekstual integrasi Mode / Riwayat Pergeseran dan tab/badge informasional **BKU Lintas Bulan (`cross_month_bku_preserved`)**.
4. **`ArkasSyncReportModal.tsx`:** Menampilkan ringkasan status integrasi pergeseran (`pergeseran_sync_status`, `pergeseran_urutan`) serta jumlah baris `cross_month_bku_preserved`.
