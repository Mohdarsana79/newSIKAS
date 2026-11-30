# Spesifikasi Desain: Varian Anggaran BOS Daerah (`bosda`)

- **Tanggal:** 2026-11-30
- **Status:** Draft untuk Review Pengguna
- **Ruang Lingkup:** Penambahan varian anggaran ke-5 yaitu **BOS Daerah (`bosda`)** pada seluruh ekosistem SIKAS — Penganggaran, RKAS & RKAS Perubahan, Pergeseran, Telaah & Pengesahan Kepala Sekolah, Penatausahaan & BKU, STS, Fitur Pelengkap SPJ (Kwitansi, Tanda Terima, BAST, Surat Pesanan, Dokumen, SK & Surat), Laporan Pertanggungjawaban (SPMTH, SPTJ, SP2B, LPH), Cetak SPJ Terpadu, Dashboard, Portal & Poster Transparansi Publik, serta Halaman Depan (`Welcome`).
- **Prinsip Utama:**
  1. Alur kerja setara penuh dengan **BOSP Reguler**, dengan isolasi tabel/model paralel (`bosda_*` × 19 tabel & 19 model) melalui sumber kebenaran tunggal [VariantConfig.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Config/VariantConfig.php).
  2. **Tanpa penarikan/pengecekan data dari database ARKAS** pada Penganggaran, RKAS, RKAS Perubahan, Penerimaan Dana, dan BKU (diblokir di backend & disembunyikan di frontend).
  3. **Tetap terhubung penuh dengan Data Master & Tools lokal**: Kode Kegiatan (mewarisi `reguler` & `semua` + dukungan tag khusus `bosda`), Rekening Belanja, Arkas Tools (katalog SSH & batas atas harga), dan Data Pegawai / PTK.
  4. **Skema Pencairan Fleksibel per Tahun Anggaran**: mendukung mode **`2 Tahap`** (`Tahap 1` & `Tahap 2`) maupun **`4 Tahap / Triwulan`** (`Triwulan 1` s.d. `Triwulan 4`), lengkap dengan **Saldo Awal** pada periode pertama, kuncian BKU sesuai skema, serta tampilan RKAS dan Laporan (`SPMTH`, `SPTJ`, `SP2B`) yang adaptif.

---

## 1. Tujuan & Aturan Domain

### 1.1 Identitas Varian
- **Kunci Varian (`VariantConfig::BOSDA`):** `'bosda'`
- **Prefix URL & Route Name:** `'bosda-'` → URL `/bosda/...`, route name `bosda-*` (otomatis terpasang oleh loop `VariantConfig::VARIANTS` di [web.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/routes/web.php#L222-L233)).
- **Label Resmi UI & Cetakan PDF/Excel (`VariantConfig::title('bosda')`):** `'BOS Daerah'`
- **Posisi Tab Navigasi:** Menggantikan tab placeholder `'Lainnya'` di [Penganggaran/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penganggaran/Index.tsx#L226) dan [Penatausahaan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penatausahaan/Index.tsx#L419) menjadi tab langsung **`BOS Daerah`**, serta ditambahkan pada seluruh halaman varian desktop & mobile (`Dashboard`, `Kwitansi`, `Tanda Terima`, `BAST`, `Surat Pesanan`, `Dokumen`, `Laporan`, `Poster Transparansi`, `Cetak SPJ`, `Portal Transparansi`, `Ctrl+K`, dan `MobileAppLauncherSheet`).

### 1.2 Skema Pencairan BOS Daerah (`skema_pencairan`)
Setiap record tahun anggaran pada `bosda_penganggarans` menyimpan kolom `skema_pencairan`:
- **`dua_tahap` (default — 2 Tahap):**
  - Opsi `sumber_dana` Penerimaan Dana: `['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2']`.
  - Opsi input **Saldo Awal (carryover)** berlaku pada `'BOS Daerah Tahap 1'`.
  - **Kuncian BKU Bulanan:**
    - Januari–Juni terbuka setelah `'BOS Daerah Tahap 1'` tercatat (dan bulan sebelumnya tutup BKU + pajak terlapor).
    - Juli–Desember terbuka setelah `'BOS Daerah Tahap 2'` tercatat (selain bulan Juni tutup BKU).
- **`triwulan` (4 Tahap / Triwulan):**
  - Opsi `sumber_dana` Penerimaan Dana: `['BOS Daerah Triwulan 1', 'BOS Daerah Triwulan 2', 'BOS Daerah Triwulan 3', 'BOS Daerah Triwulan 4']`.
  - Opsi input **Saldo Awal (carryover)** berlaku pada `'BOS Daerah Triwulan 1'`.
  - **Kuncian BKU Bulanan (per 3 bulan):**
    - Januari–Maret (TW 1): mensyaratkan `'BOS Daerah Triwulan 1'` tercatat.
    - April–Juni (TW 2): mensyaratkan `'BOS Daerah Triwulan 2'` tercatat (dan BKU Maret tutup).
    - Juli–September (TW 3): mensyaratkan `'BOS Daerah Triwulan 3'` tercatat (dan BKU Juni tutup).
    - Oktober–Desember (TW 4): mensyaratkan `'BOS Daerah Triwulan 4'` tercatat (dan BKU September tutup).
- **Kunci Ubah Skema:** `skema_pencairan` dapat dipilih saat membuat Penganggaran BOS Daerah dan masih boleh diubah lewat tombol Edit Anggaran **selama belum ada satu pun data Penerimaan Dana** pada tahun anggaran tersebut. Jika sudah ada Penerimaan Dana, field `skema_pencairan` dikunci (`disabled` di UI & ditolak validasi backend HTTP 422 jika diubah).

### 1.3 Aturan RKAS, RKAS Perubahan & Pergeseran
- **Tampilan Ringkasan & RKA Tahapan:**
  - Jika `skema_pencairan === 'dua_tahap'`, ringkasan RKAS menampilkan 2 periode (`Tahap 1: Jan–Jun`, `Tahap 2: Jul–Des`) dengan acuan porsi 50%/50%.
  - Jika `skema_pencairan === 'triwulan'`, ringkasan RKAS dan tab RKA Tahapan menampilkan 4 periode (`Triwulan 1: Jan–Mar`, `Triwulan 2: Apr–Jun`, `Triwulan 3: Jul–Sep`, `Triwulan 4: Okt–Des`) dengan acuan porsi 25% per triwulan.
- **RKAS Perubahan:** Dapat dibuat setelah BKU bulan **Juni** ditutup (`juni_bku_closed === true`), selaras siklus P-APBD tengah tahun dan BOSP Reguler. Revisi anggaran sebelum Perubahan tetap memakai fitur **Pergeseran** (`rkas_pergeserans`).
- **Telaah & Pengesahan Kepala Sekolah:** Berjalan penuh untuk RKAS Awal maupun RKAS Perubahan melalui [PenganggaranApprovalService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/PenganggaranApprovalService.php) dan [RkasReviewController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RkasReviewController.php).

### 1.4 Aturan Master Data & Audit AI
- **Kode Kegiatan ([KodeKegiatan.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Models/KodeKegiatan.php)):**
  - Validasi `sumber_dana` diperluas menjadi `reguler`, `kinerja`, `bosda`, `semua`.
  - `KodeKegiatan::scopeForVariant('bosda')` memuat `['reguler', 'bosda', 'semua']`. Dengan demikian seluruh kode kegiatan BOSP Reguler langsung tersedia di BOS Daerah, sekaligus memungkinkan sekolah menambahkan kode kegiatan khusus daerah bertag `bosda` tanpa mencampuri pilihan BOSP Reguler.
- **Rekening Belanja, Arkas Tools & Data PTK:** Tetap dibagikan secara global per tahun melalui tabel `rekening_belanjas`, `ref_barangs`, `ref_satuans`, dan `ref_ptks`. Validasi `batas_atas` SSH dan pilihan honor PTK (`07.12.01.*`) di RKAS tetap bekerja.
- **AI Pra-Audit BKU & AI Executive Review RKAS:**
  - Aturan batas persentase Juknis BOSP Pusat (maks 20%/40% honorarium dan maks 20% sarpras pada [RekRealisasiAuditScanner.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/Ai/Audit/Scanners/RekRealisasiAuditScanner.php#L85-L101)) **tetap khusus untuk `reguler` saja** dan dilewati pada `bosda`.
  - Seluruh scanner audit lainnya (kelengkapan SPJ, ketepatan/pelaporan pajak, kewajaran harga SSH, dan konsistensi aritmetika BKU/RKAS) tetap aktif penuh pada `bosda`.

---

## 2. Skema Database & Model Eloquent

### 2.1 Migrasi Baru (Kompatibel PostgreSQL & SQLite `:memory:`)
Dibuat 1 file migrasi terpadu `database/migrations/2026_11_30_000001_create_bosda_variant_tables.php` yang membentuk **19 tabel `bosda_*`** dengan skema identik dengan varian `reguler` terkini:

| # | Nama Tabel | Model Eloquent | Catatan Khusus Skema |
|---|---|---|---|
| 1 | `bosda_penganggarans` | `App\Models\BosdaPenganggaran` | Identik `penganggarans` + kolom `skema_pencairan` (`string(20)->default('dua_tahap')`), lengkap kolom `trk_saldo_awal` dan workflow approval murni & perubahan |
| 2 | `bosda_rkas` | `App\Models\BosdaRkas` | FK `bosda_penganggaran_id`, kolom `uraian_arkas`, `id_barang_arkas`, `uraian_gabungan`, kolom penerima/pajak/kwitansi |
| 3 | `bosda_rkas_perubahans` | `App\Models\BosdaRkasPerubahan` | Skema identik `bosda_rkas` |
| 4 | `bosda_rekaman_perubahans` | `App\Models\BosdaRekamanPerubahan` | Log perubahan RKAS Perubahan (`action`, `description`, `old_data`, `new_data`) |
| 5 | `bosda_penerimaan_danas` | `App\Models\BosdaPenerimaanDana` | `bosda_penganggaran_id`, `saldo_awal`, `tanggal_saldo_awal`, `sumber_dana`, `jumlah_dana`, `tanggal_terima` |
| 6 | `bosda_penarikan_tunais` | `App\Models\BosdaPenarikanTunai` | `bosda_penganggaran_id`, `tanggal_penarikan`, `jumlah_penarikan` |
| 7 | `bosda_setor_tunais` | `App\Models\BosdaSetorTunai` | `bosda_penganggaran_id`, `tanggal_setor`, `jumlah_setor` |
| 8 | `bosda_status_sts_giros` | `App\Models\BosdaSts` | Mengikuti konvensi `*_status_sts_giros` (`nomor_sts`, `jumlah_sts`, `tanggal_bayar`, `is_bkp`, `jumlah_bayar`) |
| 9 | `bosda_buku_kas_umums` | `App\Models\BosdaBukuKasUmum` | Identik `buku_kas_umums` (termasuk pajak pusat/daerah, bunga bank, `tanggal_tutup`, toko/penerima, kolom `*_arkas` nullable) |
| 10 | `bosda_buku_kas_umum_uraian_details` | `App\Models\BosdaBukuKasUmumUraianDetail` | FK `bosda_buku_kas_umum_id`, memiliki **kedua** kolom `bosda_rkas_id` & `bosda_rkas_perubahan_id` (nullable unsignedBigInteger) + **PostgreSQL trigger** `bosda_auto_hitung_jumlah_bku` (`if driver === 'pgsql'`) |
| 11 | `bosda_kwitansis` | `App\Models\BosdaKwitansi` | FK `sekolah_id`, `bosda_penganggaran_id`, `kode_kegiatan_id`, `kode_rekening_id`, `bosda_penerimaan_dana_id`, `bosda_buku_kas_umum_id`, `bosda_bku_uraian_detail_id` |
| 12 | `bosda_tanda_terimas` | `App\Models\BosdaTandaTerima` | FK `sekolah_id`, `bosda_penganggaran_id`, `kode_kegiatan_id`, `kode_rekening_id`, `bosda_penerimaan_dana_id`, `bosda_buku_kas_umum_id` |
| 13 | `bosda_dokumens` | `App\Models\BosdaDokumen` | FK `bosda_penganggaran_id`, `bosda_buku_kas_umum_id`, `nama_dokumen`, `link_drive` |
| 14 | `bosda_basts` | `App\Models\BosdaBast` | Identik `basts` termasuk `custom_variables` (json) |
| 15 | `bosda_surat_pesanans` | `App\Models\BosdaSuratPesanan` | Identik `surat_pesanans` termasuk `custom_variables` (json) |
| 16 | `bosda_spmths` | `App\Models\BosdaSpmth` | Kolom `tahap` bertipe `string(16)` (mendukung `'1'`, `'2'`, `'tw1'`, `'tw2'`, `'tw3'`, `'tw4'`) + `custom_variables` |
| 17 | `bosda_sptjs` | `App\Models\BosdaSptj` | Kolom `tahap` bertipe `string(16)` + `custom_variables` |
| 18 | `bosda_sp2bs` | `App\Models\BosdaSp2b` | Kolom `tahap` bertipe `string(16)` + `jenis_periode` (`'tahap' \| 'triwulan' \| 'bulan'`) + `custom_variables` |
| 19 | `bosda_lphs` | `App\Models\BosdaLph` | `semester` (`'1' \| '2'`) + 12 kolom anggaran/realisasi/selisih + `custom_variables` |

### 2.2 Konvensi Model & Shared Traits
- `BosdaPenganggaran` memakai `HasPenganggaranBehavior` (dengan tambahan `'skema_pencairan'` pada `$fillable`), `BosdaRkas` memakai `HasRkasBehavior`, `BosdaBukuKasUmum` memakai `HasBukuKasUmumBehavior`, dan `BosdaPenerimaanDana` memakai `HasPenerimaanDanaBehavior`.
- **Aturan Wajib Relasi Eloquent:** Seluruh method relasi standar (`penganggaran()`, `bukuKasUmum()`, `penerimaanDana()`, `bkuUraianDetail()`, `uraianDetail()`, `rkas()`, `rkasPerubahan()`) pada 19 model `Bosda*` **wajib meneruskan nama kolom FK `bosda_*` secara eksplisit** sebagai argumen kedua `belongsTo`/`hasMany`/`hasOne` agar seluruh service generik (Kwitansi, SPJ Custom Template, Cetak SPJ, SK & Surat) bekerja tanpa perlu percabangan.

---

## 3. Arsitektur Backend

### 3.1 Pembaruan [VariantConfig.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Config/VariantConfig.php)
1. Tambahkan konstanta `public const BOSDA = 'bosda';` dan masukkan ke `VARIANTS`.
2. Tambahkan konstanta skema pencairan:
   - `public const SKEMA_DUA_TAHAP = 'dua_tahap';`
   - `public const SKEMA_TRIWULAN = 'triwulan';`
3. Perbarui seluruh pemetaan `match ($variant)`:
   - `penganggaranFk('bosda')` → `'bosda_penganggaran_id'`
   - `bkuFk('bosda')` → `'bosda_buku_kas_umum_id'`
   - `penerimaanDanaFk('bosda')` → `'bosda_penerimaan_dana_id'`
   - `bkuUraianDetailFk('bosda')` → `'bosda_bku_uraian_detail_id'`
   - `uraianDetailRkasFk('bosda', $isTahap2)` → `$isTahap2 ? 'bosda_rkas_perubahan_id' : 'bosda_rkas_id'`
   - `routePrefix('bosda')` → `'bosda-'`
   - `title('bosda')` → `'BOS Daerah'`
   - `modelMap()` → daftarkan ke-19 model `Bosda*` (termasuk `rkas_perubahan` dan `rekaman_perubahan`).
4. **Helper ARKAS Guard:**
   - `supportsArkas(string $variant): bool` → mengembalikan `false` untuk `self::BOSDA`, `true` untuk 4 varian BOSP lainnya.
   - `arkasSumberDanaId(string $variant): ?int` → mengembalikan `null` untuk `self::BOSDA` (menghapus risiko `default => 1`).
5. **Helper Skema Pencairan & Periode:**
   - `sumberDanaOptions(string $variant, ?string $skema = null): array`:
     - Untuk `BOSDA`: bila `$skema === self::SKEMA_TRIWULAN` mengembalikan `['BOS Daerah Triwulan 1', 'BOS Daerah Triwulan 2', 'BOS Daerah Triwulan 3', 'BOS Daerah Triwulan 4']`; selain itu `['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2']`.
   - `sumberDanaTahap1(string $variant, ?string $skema = null): ?string`:
     - Untuk `BOSDA`: `'BOS Daerah Triwulan 1'` saat `triwulan`, `'BOS Daerah Tahap 1'` saat `dua_tahap`.
   - `sumberDanaTahap2(string $variant, ?string $skema = null): ?string`:
     - Untuk `BOSDA`: `null` saat `triwulan` (karena memakai kuncian 4-triwulan), `'BOS Daerah Tahap 2'` saat `dua_tahap`.
   - `isInitialCarryoverStage(string $variant, ?string $sumberDana): bool`:
     - Mengecek apakah string `$sumberDana` adalah tahap awal pembawa `saldo_awal` pada varian tersebut (`'Bosp Reguler Tahap 1'`, `'BOS Daerah Tahap 1'`, atau `'BOS Daerah Triwulan 1'`).
   - `stageDateRange(string $tahap, int $tahun): array`:
     - Mengembalikan `['start', 'end', 'start_month', 'end_month', 'prev_start', 'prev_end', 'label']` untuk nilai `'1'`, `'2'`, `'tw1'`, `'tw2'`, `'tw3'`, `'tw4'` agar konsisten lintas `SpmthController`, `SptjController`, `Sp2bController`, dan template PDF/DOCX.
   - `getBulanGateMap(string $variant, ?string $skema = null): array`:
     - Mengembalikan pemetaan bulan → `sumber_dana` yang wajib tercatat agar bulan tersebut terbuka (pada `bosda` mode `triwulan`: Jan–Mar → `Triwulan 1`, Apr–Jun → `Triwulan 2`, Jul–Sep → `Triwulan 3`, Okt–Des → `Triwulan 4`; pada `dua_tahap`: Jan–Jun → `Tahap 1`, Jul–Des → `Tahap 2`).

### 3.2 Pemblokiran 9 Endpoint ARKAS untuk `bosda`
Seluruh endpoint cek/tarik ARKAS berikut mengembalikan respons aman (HTTP `422` untuk aksi `pull`, atau JSON `['exists' => false, 'unsupported_variant' => true]` untuk aksi `check`) ketika `! VariantConfig::supportsArkas($this->variant)`:
1. `PenganggaranController@checkArkas` ([PenganggaranController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/PenganggaranController.php#L137-L199))
2. `RkasController@checkArkasRkas` & `pullArkasRkas` ([RkasController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RkasController.php#L2898-L3144))
3. `RkasPerubahanController@checkArkasRkasPerubahan` & `pullArkasRkasPerubahan` ([RkasPerubahanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RkasPerubahanController.php#L3008-L3280)) — sekaligus menghapus duplikasi `getArkasSumberDanaId()` dan memakai `VariantConfig`.
4. `PenerimaanDanaController@checkArkas` ([PenerimaanDanaController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/PenerimaanDanaController.php#L189-L268))
5. `BukuKasUmumController@checkArkasBkuYearly`, `checkArkasBkuMonthly`, `pullArkasBkuYearly`, `pullArkasBkuMonthly` ([BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/BukuKasUmumController.php#L3343-L3541)) — sekaligus menghapus duplikasi `getArkasSumberDanaId()`.
6. `ArkasAiDiagnosticController` & `ArkasDiagnosticService` ([ArkasDiagnosticService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/Ai/ArkasDiagnosticService.php#L536-L544)) — menolak diagnosa database ARKAS saat `variant === 'bosda'`.

### 3.3 Penyesuaian Kuncian BKU, RKAS & Laporan untuk Mode 2 Tahap vs Triwulan
- **Penatausahaan & Kuncian Bulan BKU ([PenatausahaanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/PenatausahaanController.php#L58-L70), [PenerimaanDanaController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/PenerimaanDanaController.php#L51-L124)):**
  - `Penganggaran` mengirimkan `skema_pencairan`, `sumber_dana_options`, `sumber_dana_tahap_1`, dan peta kuncian `unlocked_quarters` / `bulan_gate_status` per tahun anggaran.
  - `PenerimaanDanaController::store` memvalidasi `sumber_dana` terhadap `VariantConfig::sumberDanaOptions($this->variant, $penganggaran->skema_pencairan)` dan mengizinkan `saldo_awal` pada `VariantConfig::sumberDanaTahap1($this->variant, $penganggaran->skema_pencairan)`.
  - `BukuKasUmumController` juga menegakkan gate periode saat mengakses/menyimpan BKU pada bulan yang tahap/triwulannya belum masuk.
- **RKAS & RKAS Perubahan ([RkasController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RkasController.php), [RkasPerubahanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RkasPerubahanController.php)):**
  - Menyertakan `skema_pencairan` dan array `triwulan_summary` (`tw1` s.d. `tw4`, masing-masing berisi periode, total, persen, dan sisa terhadap `pagu / 4`) pada payload `anggaran` & `summary` ketika `skema_pencairan === 'triwulan'`.
  - `kelolaDataRkas()` menambahkan agregasi `tw1`, `tw2`, `tw3`, `tw4` pada setiap node program, sub-program, kegiatan, dan item belanja sehingga tampilan UI maupun ekspor PDF/Excel RKA Tahapan dapat merender kolom 4 triwulan secara bersih.
- **Laporan (`SpmthController`, `SptjController`, `Sp2bController`, `LphController`):**
  - `getTahunAnggaran()` menyertakan kolom `skema_pencairan` pada setiap objek tahun (default `'dua_tahap'` untuk varian non-bosda).
  - Validasi `tahap` pada `SpmthController`, `SptjController`, `Sp2bController` menerima `['1', '2', 'tw1', 'tw2', 'tw3', 'tw4']` untuk varian `bosda` (dan tetap `['1', '2']` untuk varian lain).
  - Kalkulasi `calculate()` pada `SpmthController` (mengganti `EXTRACT(MONTH ...)` dengan `whereDate` agar lolos SQLite test!), `SptjController`, dan `Sp2bController` memakai `VariantConfig::stageDateRange($tahap, $tahun)` dan membaca penerimaan dana `Triwulan 1–4` dengan akurat: pada `SptjController`, `tahap_satu` menjumlahkan penerimaan Semester 1 (`TW1` + `TW2` hingga akhir periode terpilih) dan `tahap_dua` menjumlahkan penerimaan Semester 2 (`TW3` + `TW4` hingga akhir periode terpilih), sedangkan pengeluaran BKU dihitung sesuai rentang tanggal periode aktif (`1`, `2`, `tw1`–`tw4`).
  - `LphController` tetap semesteran (`1` & `2`), namun query penerimaannya menjumlahkan `Triwulan 1 + Triwulan 2` pada Semester 1 dan `Triwulan 3 + Triwulan 4` pada Semester 2 saat `skema_pencairan === 'triwulan'`.

### 3.4 Perbaikan Hardcode Backend & Cetakan PDF/Excel
1. **RBAC & Keamanan ([PermissionCatalog.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Config/PermissionCatalog.php#L504-L513)):** Refaktor `stripVariantPrefix()` agar membaca prefix secara dinamis dari `VariantConfig::VARIANTS` (diurutkan terpanjang dulu agar `kinerja-silpa-` dicek sebelum `kinerja-`), otomatis mencakup `'bosda-'`.
2. **Carryover `saldo_awal` (15 titik):** Ganti seluruh `$penerimaan->sumber_dana === 'Bosp Reguler Tahap 1'` di [BukuKasService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/BukuKasService.php), [BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/BukuKasUmumController.php), [BukuBankController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/BukuBankController.php), [RekapitulasiRealisasiController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/RekapitulasiRealisasiController.php), dan [CopilotService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/Ai/CopilotService.php) dengan `VariantConfig::isInitialCarryoverStage($variant, $penerimaan->sumber_dana)`.
3. **Label Penarikan/Terima Tunai BKU ([BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Http/Controllers/BukuKasUmumController.php#L1839-L1855)):** Gunakan `VariantConfig::title($this->variant)` dan label Tahap/Triwulan sesuai `skema_pencairan` alih-alih string statis `'BOSP Tahap 1/2'`.
4. **Bug `KwitansiController@store`, `TandaTerimaController@generateBatch`, `BastController@search`, `SuratPesananController@search/store`:** Perbaiki FK dinamis `bkuUraianDetailFk`, fallback `sumber_dana`, tambahan key `'bosda_buku_kas_umum_id'`, dan kalimat default sumber dana di Surat Pesanan.
5. **Notifikasi, Log Aktivitas & Welcome Summary:**
   - [SmartNotificationService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/SmartNotificationService.php#L21): perluas `DISMISS_KEY_REGEX` dengan `|bosda`.
   - [ActivityLogger.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/ActivityLogger.php#L90-L99): tambahkan `VariantConfig::BOSDA` pada `variantLabels()` dan `resolveVariant()`.
   - [WelcomeSummaryService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/WelcomeSummaryService.php#L13-L18): tambahkan `VariantConfig::BOSDA => 'BOS Daerah'` pada `SHORT_LABELS`.
   - [CopilotService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/app/Services/Ai/CopilotService.php#L7708): ganti `'BOSP '.ucfirst(...)` menjadi `VariantConfig::title($variant)`.
6. **Cetakan PDF & Excel:**
   - Teruskan `'sumberDana' => VariantConfig::title($this->variant)` (dan `'anggaran' => ['sumber_dana' => ...]` jika dibutuhkan template) pada `BukuBankController`, `BukuPajakController`, `BukuKasPembantuTunaiController`, `BeritaAcaraPenutupanController`, `RekapitulasiRealisasiController`, `BhpController`, `BhmController`, serta class Export (`BkpBankExport`, `BkpPajakExport`, `BkpPembantuTunaiExport`, `BkpUmumExport`).
   - Ubah teks hardcode pada Blade template aktif (`kwitansi_pdf`, `download_all_pdf`, `kwitansi_tiga/empat_pdf`, `sptj_pdf`, `sp2b_pdf`, `spmth_pdf`, `lph_pdf`, `alur_kas`, `alur-kas-perubahan`, `bkp_*_excel`, `bkp_umum_pdf`, `bkp-umum-table`, `rekapitulasi_realisasi_pdf`, `bhp_pdf`, `bhm_pdf`, `surat_pesanan_pdf`) agar dinamis memakai `$sumberDana` (mencetak `BOS Daerah` untuk `bosda`, dan tetap persis seperti sebelumnya untuk varian BOSP).

---

## 4. Arsitektur Frontend (Desktop Neo-Bento & Mobile Finora)

### 4.1 Navigasi, TypeScript Types & Pencarian Global
- Perluas union type `BudgetVariant` / `BudgetVariantKey` dengan `'bosda'` pada 7 file TypeScript (`Penganggaran/Index.tsx`, `MobileAppLauncherSheet.tsx`, `MobileDokumenBkuView.tsx`, `DokumenBkuTab.tsx`, `featureSearchCatalog.ts`, `Transparansi/types.ts`, `Components/Landing/types.ts`).
- Tambahkan label/badge `'bosda' => 'BOS Daerah'` pada `Dashboard.tsx`, `MobileDashboardView.tsx`, `MobileTopBar.tsx`, `CopilotDrawer.tsx`, `NotificationDropdown.tsx`, `ActivityLogs/utils.ts`, dan `SkSurat/Partials/GenerateDokumenModal.tsx`.
- Tambahkan `'bosda'` ke `NON_REGULER_VARIANTS` di [featureSearchCatalog.ts](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Utils/featureSearchCatalog.ts#L94-L115) (`Ctrl+K`) dan `VARIANT_OPTIONS` di [MobileAppLauncherSheet.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Components/Mobile/MobileAppLauncherSheet.tsx#L59-L88).
- Perbaiki `Sidebar.tsx` agar highlight aktif menu `penganggaran`, `penatausahaan`, `sts`, `kwitansi`, `tanda-terima`, `dokumen`, `laporan` juga mengenali prefix `*-<route>.*` (termasuk `bosda-*`).

### 4.2 Halaman Penganggaran, RKAS & RKAS Perubahan
- **[Penganggaran/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penganggaran/Index.tsx):**
  - Ganti tab `'Lainnya'` → `'BOS Daerah'` yang mengarah ke `route('bosda-penganggaran.index')`.
  - Di modal Buat/Edit Anggaran, tampilkan pemilih **Skema Pencairan** (`2 Tahap (Semester)` vs `4 Tahap (Triwulan)`) khusus saat `variant === 'bosda'` (otomatis `disabled` jika sudah memiliki Penerimaan Dana).
  - Sembunyikan tombol **"Cek Anggaran" (ARKAS)** di modal, tombol **"Tarik ARKAS"** di kartu RKAS Perubahan, serta sesuaikan judul blok salin penanggung jawab menjadi netral (tanpa menyebut ARKAS) saat `variant === 'bosda'`.
- **[Penganggaran/Rkas/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penganggaran/Rkas/Index.tsx) & [RkasPerubahan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penganggaran/RkasPerubahan/Index.tsx):**
  - Badge varian menampilkan `BOS Daerah`.
  - Sembunyikan tombol **"Tarik dari ARKAS"** (`showArkasSync={variant !== 'bosda' && ...}`).
  - Aktifkan `showCopyPreviousYear` dan `showPerubahanAction` untuk `variant === 'bosda'`.
  - Tampilkan kartu ringkasan **Triwulan 1–4** saat `anggaran.skema_pencairan === 'triwulan'` (dan 2 Tahap saat `dua_tahap`), termasuk pada tab `RKA Tahapan` di `Summary.tsx` dan [TabRincianPencairan.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penganggaran/Rkas/Partials/TabRincianPencairan.tsx#L856-L861) (ganti teks hardcode `'BOS REGULER'` menjadi `{anggaran.sumber_dana}`).

### 4.3 Halaman Penatausahaan, BKU & Rekapitulasi
- **[Penatausahaan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penatausahaan/Index.tsx) & [MobilePenatausahaanIndexView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Components/Mobile/MobilePenatausahaanIndexView.tsx):**
  - Ganti tab `'Lainnya'` → `'BOS Daerah'` (`route('bosda-penatausahaan.index')`).
  - Modal Penerimaan Dana memakai daftar opsi per tahun (`penganggaran.sumber_dana_options`) sehingga otomatis menampilkan 2 kartu (Tahap 1–2) atau 4 kartu (Triwulan 1–4) beserta panel **Saldo Awal** pada periode pertama.
  - Kuncian tombol 12 bulan pada kartu tahun mengikuti `penganggaran.bulan_gate_status` (per 3 bulan pada mode Triwulan, per 6 bulan pada mode 2 Tahap).
  - Sembunyikan seluruh tombol **"Cek dari ARKAS"** di modal Penerimaan Dana dan **"Tarik BKU dari ARKAS"** di accordion desktop maupun quick action mobile saat `variant === 'bosda'`.
- **[Penatausahaan/Bku.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penatausahaan/Bku.tsx) & [MobileBkuView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Components/Mobile/MobileBkuView.tsx):**
  - Destruktur `variant` & `routePrefix`, tampilkan badge dinamis `{variantLabel} {tahun}` (bukan hardcode `BOSP REGULER`).
  - Sembunyikan tombol **"Tarik dari ARKAS"**, toggle **"Lihat Uraian Arkas"**, dan tombol **"ARKAS"** mobile saat `variant === 'bosda'`.
  - Tambahkan `d.bosda_rkas_id || d.bosda_rkas_perubahan_id` pada resolusi edit detail BKU (baris `1418`).
- **[Penatausahaan/Rekapitulasi.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Penatausahaan/Rekapitulasi.tsx) & [MobileRekapitulasiView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Components/Mobile/MobileRekapitulasiView.tsx):**
  - Sembunyikan toggle **"Lihat BKU Arkas"** saat `variant === 'bosda'`, dan ganti label hardcode `'BOSP Reguler'` / `'BOS Reguler'` menjadi dinamis dari `sumberDana`.

### 4.4 Master Kode Kegiatan, Fitur Pelengkap, Laporan & Transparansi
- **Master Kode Kegiatan ([KodeKegiatan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/DataMaster/KodeKegiatan/Index.tsx), [KodeKegiatanModals.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/DataMaster/KodeKegiatan/Partials/KodeKegiatanModals.tsx)):** Tambahkan pilihan filter & input `'bosda'` (`BOS Daerah (Khusus Daerah)`).
- **Fitur Pelengkap (`Kwitansi`, `TandaTerima`, `Bast`, `SuratPesanan`, `Dokumen`, `PosterTransparansi`, `CetakSpj`):**
  - Tambahkan tab/switcher **`BOS Daerah`** di desktop dan mobile.
  - Tambahkan `bosda_buku_kas_umum_id` pada `ModalFormBast.tsx` & `ModalFormSuratPesanan.tsx`, serta buat `TabBosda.tsx` pada `Penatausahaan/Dokumen/`.
- **Laporan (`SpmthTab.tsx`, `SptjTab.tsx`, `Sp2bTab.tsx`, `Laporan/Index.tsx`):**
  - Tambahkan tab **`BOS Daerah`**.
  - Saat tahun anggaran terpilih memiliki `skema_pencairan === 'triwulan'`, dropdown pilihan tahap pada form SPMTH, SPTJ, dan SP2B menampilkan opsi **Triwulan 1–4** (`tw1`–`tw4`) di samping **Semester 1–2** (`1`, `2`), serta memformat badge tabel menjadi `Triwulan I`–`IV`.
- **Portal Transparansi & Welcome ([TransparansiHero.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/resources/js/Pages/Transparansi/Partials/TransparansiHero.tsx#L178)):**
  - Ubah teks `{aggregate.active_variants_count} dari 4` menjadi dinamis `dari {variants_summary.length}` dan sesuaikan grid card untuk 5 varian.

---

## 5. Rencana Pengujian & Quality Gates

1. **Feature Test Baru (`tests/Feature/BosdaVariantTest.php`):**
   - Verifikasi seluruh 19 tabel `bosda_*` berjalan bersih pada migrasi SQLite `:memory:`.
   - Verifikasi RBAC (`EnforceModulePermissions`) memblokir `bosda-*` untuk user tanpa izin (`403`) dan mengizinkan sesuai hak akses modul.
   - Verifikasi seluruh 9 endpoint ARKAS (`penganggaran.check-arkas`, `rkas.check/pull-arkas`, `rkas-perubahan.check/pull-arkas`, `penerimaan-dana.check-arkas`, `penatausahaan.check/pull-arkas-bku`, `bku.check/pull-arkas`) ditolak untuk `bosda` (tidak menyentuh ARKAS Reguler).
   - Verifikasi alur penuh **mode `dua_tahap`**: Penganggaran → RKAS → Pergeseran → Approval Kepsek → Penerimaan Dana Tahap 1 + Saldo Awal → BKU Jan–Jun → RKAS Perubahan → Tahap 2 → BKU Jul–Des → Kwitansi (satuan & batch), Tanda Terima, BAST, Surat Pesanan, Dokumen, STS, Laporan SPMTH/SPTJ/SP2B/LPH, dan Cetak SPJ.
   - Verifikasi alur penuh **mode `triwulan`**: Kuncian skema saat Penerimaan Dana masuk, kuncian BKU per 3 bulan (`TW1`–`TW4`), carryover Saldo Awal pada `Triwulan 1`, serta kalkulasi & simpan Laporan SPMTH/SPTJ/SP2B untuk periode `tw1`–`tw4`.
   - Verifikasi **Kode Kegiatan** `scopeForVariant('bosda')` memuat `reguler`, `semua`, dan `bosda` (dan tag `bosda` tidak bocor ke `reguler`), serta Arkas Tools (`byRekening`) & Data PTK berfungsi di `/bosda/...`.
   - Verifikasi dismiss notifikasi pajak `setor_pajak:bosda:YYYY:M`, log aktivitas berlabel `BOS Daerah`, Portal Transparansi, dan AI Pra-Audit melewati batas persentase Juknis BOSP Pusat pada `bosda`.
2. **Pembaruan Test Eksisting:**
   - Perbarui [WelcomeRealDataTest.php](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/tests/Feature/WelcomeRealDataTest.php#L49) dari `4` → `5` varian (`bosda` sebagai varian ke-5).
3. **Verifikasi Akhir Wajib:**
   - `composer test` (seluruh PHPUnit suite lulus 100%).
   - `vendor/bin/pint --test` (standar format PHP bersih).
   - `npm run build` (`tsc && vite build` nol error TypeScript).
