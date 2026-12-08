# Rencana Implementasi Fitur SPPD & Perjis (SPPD dan Kwitansi Perjalanan Dinas)

- **Tanggal:** 2026-12-08
- **Basis Spesifikasi:** [2026-12-08-sppd-dan-perjis-design.md](file:///c:/laragon/www/newSIKAS2/newSIKAS/docs/superpowers/specs/2026-12-08-sppd-dan-perjis-design.md)
- **Status:** Siap dieksekusi bertahap (6 Fase)

---

## Ringkasan Cakupan & Pola Referensi

Fitur **SPPD & Perjis** dibangun mengikuti arsitektur SIKAS untuk 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) dengan 2 tabel terpadu berkolom `variant` (`sppds` dan `kwitansi_perjis`, pola `RekeningKoran`), kalkulasi biaya otomatis di client & server (`PerjisCalculatorService`), PDF bawaan 2 halaman per dokumen (DomPDF + `PdfPaperHelper`), serta kustomisasi Word `.docx` (`SpjTemplate` + `SpjTemplateService` + `SpjDocxTemplateEngine`).

---

## Fase 1 — Migrasi Database, Models & Calculator Service

### 1.1 File Baru
1. `database/migrations/2026_12_08_000001_create_sppd_and_kwitansi_perjis_tables.php`
   - Membuat tabel `sppds` sesuai Bagian 3.1 spesifikasi (termasuk indeks `(variant, tahun_anggaran)`, `(variant, buku_kas_umum_id)`, `(variant, tanggal_berangkat)`).
   - Membuat tabel `kwitansi_perjis` sesuai Bagian 3.2 spesifikasi (termasuk FK nullable `sppd_id` ke `sppds.id` dengan `nullOnDelete`, indeks `(variant, tahun_anggaran)`, `(variant, buku_kas_umum_id)`, `(sppd_id)`, `(variant, tanggal_kwitansi)`).
2. `app/Models/Sppd.php`
   - `$guarded = ['id']`.
   - Casts: `'tahun_anggaran' => 'integer'`, `'pengikut' => 'array'`, `'custom_variables' => 'array'`, `'lama_perjalanan' => 'integer'`, `'tanggal_berangkat' => 'date'`, `'tanggal_kembali' => 'date'`, `'tanggal_dikeluarkan' => 'date'`.
   - Scope `scopeForVariant(Builder $query, string $variant)`.
   - Relasi: `kwitansiPerjis()` (`hasMany`), `sekolah()` (`belongsTo` `SekolahProfile`), `creator()` (`belongsTo` `User`, `created_by`).
   - Helper: `resolvePenganggaran()` dan `resolveBukuKasUmum()` via `VariantConfig::getModelClass(..., $this->variant)`.
3. `app/Models/KwitansiPerjis.php`
   - `$guarded = ['id']`.
   - Casts: `'tahun_anggaran' => 'integer'`, `'rincian_biaya' => 'array'`, `'custom_variables' => 'array'`, `'lama_dinas' => 'integer'`, `'total_uang_harian' => 'float'`, `'total_transportasi' => 'float'`, `'total_penginapan' => 'float'`, `'total_lainnya' => 'float'`, `'jumlah_biaya' => 'float'`, `'tanggal_berangkat' => 'date'`, `'tanggal_kembali' => 'date'`, `'tanggal_kwitansi' => 'date'`.
   - Scope `scopeForVariant(Builder $query, string $variant)`.
   - Relasi: `sppd()` (`belongsTo` `Sppd`), `sekolah()` (`belongsTo` `SekolahProfile`), `creator()` (`belongsTo` `User`, `created_by`).
   - Helper: `resolvePenganggaran()` dan `resolveBukuKasUmum()` via `VariantConfig::getModelClass(..., $this->variant)`.
4. `app/Services/PerjisCalculatorService.php`
   - `ALLOWED_KATEGORI = ['uang_harian', 'transportasi', 'penginapan', 'lainnya']`.
   - `calculateLamaDinas(string $tanggalBerangkat, string $tanggalKembali): int` — menghitung selisih hari inklusif `(kembali - berangkat) + 1`, minimal 1.
   - `normalizeAndCalculateRincian(array $rawItems): array` — menormalisasi setiap baris (`kategori`, `uraian`, `qty`, `satuan`, `tarif`), menghitung `subtotal = round($qty * $tarif, 2)`, menjumlahkan `total_uang_harian`, `total_transportasi`, `total_penginapan`, `total_lainnya`, `jumlah_biaya`, dan membentuk `terbilang` Bahasa Indonesia (memanfaatkan konvensi terbilang yang sama dengan `SpjDocxTemplateEngine`).
   - `composeUntukKeperluan(array $data): string` — menyusun teks `Untuk keperluan` otomatis bila `uraian_keperluan_override` kosong.
   - `evaluateBkuComparison(string $variant, ?int $bkuId, ?int $excludeId = null, float $pendingAmount = 0): ?array` — menjumlahkan akumulasi `jumlah_biaya` Kwitansi Perjis pada BKU terkait dan mengembalikan informasi perbandingan/selisih non-blocking terhadap `total_transaksi_kotor` BKU.

### 1.2 Verifikasi Fase 1
- Jalankan `php artisan migrate --env=testing` atau uji migrasi pada SQLite `:memory:` via PHPUnit serta uji unit/service `PerjisCalculatorService`.

---

## Fase 2 — Controllers, Format PDF Standar (Blade/DomPDF) & Routing

### 2.1 File Baru
1. `app/Http/Controllers/SppdPerjisController.php`
   - Middleware varian (`$this->variant`, `$this->Penganggaran`, `$this->BukuKasUmum`).
   - `index()` → `renderVariant('FiturPelengkap/SppdPerjis/Index')`.
   - `getTahunAnggaran()` → daftar tahun anggaran milik varian aktif.
   - `getBkuOptions(Request $request)` → daftar transaksi BKU terfilter tahun & kata kunci pencarian (untuk autofill kode kegiatan, kode rekening, no bukti, dan nilai BKU).
   - `getPtkOptions(Request $request)` → daftar `RefPtk` terfilter tahun & pencarian (autofill pegawai/peserta).
   - `getDefaults(Request $request)` → default PPK/KPA, Bendahara, kota berangkat/kedudukan, sumber dana (`VariantConfig::title($this->variant)`), dan `perhatian_visum`.
2. `app/Http/Controllers/SppdController.php` (`use HandlesSpjCustomTemplates`)
   - `search(Request $request)` — filter `variant`, `tahun`, `start_date`, `end_date`, `search` (gunakan operator `ILIKE` untuk `pgsql` dan `LIKE` untuk `sqlite`/`mysql`, pola `RekeningKoranController`). Mengembalikan pula `kwitansi_count` per SPPD.
   - `store(Request $request)` & `update(Request $request, int $id)` — validasi input, hitung ulang `lama_perjalanan`, sanitasi `pengikut` & `custom_variables`, ikat ke `variant`.
   - `destroy(int $id)` — hapus SPPD terisolasi per `variant`.
   - `previewPdf(Request $request, int $id)`, `generatePdf(Request $request, int $id)`, `downloadAll(Request $request)` — render PDF standar 2 halaman dengan `PdfPaperHelper`.
   - `previewCustomPdf`, `generateCustomPdf`, `generateCustomDocx`, `downloadAllCustom` — menggunakan `HandlesSpjCustomTemplates` (`SpjTemplate::TYPE_SPPD`).
3. `app/Http/Controllers/KwitansiPerjisController.php` (`use HandlesSpjCustomTemplates`)
   - `search(Request $request)` — filter `variant`, `tahun`, `start_date`, `end_date`, `sppd_id`, `search` (kompatibel `pgsql` & `sqlite`), plus metadata status BKU & ringkasan total biaya.
   - `getSppdOptions(Request $request)` — daftar SPPD pada varian & tahun aktif beserta rincian pegawai utama + array `pengikut` agar frontend bisa langsung memilih peserta saat menarik SPPD.
   - `store(Request $request)` & `update(Request $request, int $id)` — validasi, tarik `penganggaran_id` / BKU opsional / `sppd_id` (pastikan `sppd->variant === $this->variant`), jalankan `PerjisCalculatorService`, simpan hasil hitung server + `custom_variables`, dan kembalikan warning BKU jika ada.
   - `destroy(int $id)` — hapus Kwitansi Perjis terisolasi per `variant`.
   - `previewPdf`, `generatePdf`, `downloadAll`, `previewCustomPdf`, `generateCustomPdf`, `generateCustomDocx`, `downloadAllCustom` — mendukung format PDF standar & template Word (`SpjTemplate::TYPE_KWITANSI_PERJIS`).
4. `resources/views/pelengkap/sppd_pdf.blade.php`
   - Layout 2 halaman per SPPD sesuai Bagian 5.1 spec (`docKey: 'pelengkap_sppd'`, Hal. 1 Formulir Poin 1–10 + TTD PPK, Hal. 2 Lembar Visum I–VII). Mendukung loop banyak SPPD untuk Download All.
5. `resources/views/pelengkap/kwitansi_perjis_pdf.blade.php`
   - Layout 2 halaman per Kwitansi Perjis sesuai Bagian 5.2 spec (Hal. 1 Rincian Biaya a–d + JUMLAH BIAYA + Terbilang + TTD 3 kolom; Hal. 2 Kwitansi dengan `docKey: 'pelengkap_kwitansi_perjis'` + metadata anggaran + TTD 3 kolom). Mendukung loop banyak dokumen untuk Download All.

### 2.2 File yang Dimodifikasi
1. `routes/variant.php` — Daftarkan seluruh route halaman, lookup, CRUD, PDF, dan custom template untuk `SppdPerjisController`, `SppdController`, dan `KwitansiPerjisController` sesuai Bagian 7.2 spec.
2. `routes/web.php` — Perluas constraint `whereIn('type', ...)` pada grup `api/spj-templates/{type}` agar mencakup `'sppd'` dan `'kwitansi_perjis'` (atau menggunakan `SpjTemplate::TYPES`).

### 2.3 Verifikasi Fase 2
- Cek daftar route dengan `php artisan route:list --path=sppd` dan `php artisan route:list --path=kwitansi-perjis`.

---

## Fase 3 — Ekstensi Custom Template Word (`.docx`)

### 3.1 File yang Dimodifikasi
1. `app/Models/SpjTemplate.php`
   - Tambah konstanta `TYPE_SPPD = 'sppd'` dan `TYPE_KWITANSI_PERJIS = 'kwitansi_perjis'`.
   - Tambah konstanta `SPPD_PERJIS_TYPES = [self::TYPE_SPPD, self::TYPE_KWITANSI_PERJIS]`.
   - Masukkan kedua konstanta ke `TYPES`, `CUSTOM_FORM_TYPES`, dan `labelForType()`.
2. `app/Services/SpjDocxTemplateEngine.php`
   - Pada `compileDocxFromPayload()`, tambahkan dukungan opsional `$payload['extra_tables']` (array of `['keys' => string[], 'rows' => array[]]`) yang memanggil `applyItemTableRows()` untuk tiap grup tabel tambahan sebelum substitusi teks & gambar. Pastikan perilaku existing untuk seluruh tipe dokumen lain tetap 100% identik jika `extra_tables` tidak diisi.
3. `app/Services/SpjTemplateService.php`
   - Daftarkan `TYPE_SPPD` dan `TYPE_KWITANSI_PERJIS` pada konfigurasi `item_table_vars`, `catalog()`, `buildVariables()`, `compileSingleDocx()`, `compileBulkDocx()`, dan `generateSampleDocx()`.
   - Tambah method `sppdCatalog()`, `kwitansiPerjisCatalog()`, `buildSppdVariables()`, `buildKwitansiPerjisVariables()`, `generateSppdSampleDocx()`, `generateKwitansiPerjisSampleDocx()`.
   - Pastikan `buildKwitansiPerjisVariables()` menyiapkan baik `items` (tabel gabungan `item_*`) maupun `extra_tables` untuk grup kategori terpisah (`uh_*`, `tr_*`, `pg_*`, `ln_*`), serta mengisi `custom_variables` dan placeholder gambar (`kop_surat`, `logo_sekolah`, `logo_daerah`).
4. `resources/js/Components/SpjCustomTemplate/types.ts`
   - Tambah `'sppd' | 'kwitansi_perjis'` ke `SpjDocumentType`, `SPJ_CUSTOM_FORM_DOC_TYPES`, dan `SPJ_DOCUMENT_LABELS`.

### 3.2 Verifikasi Fase 3
- Uji `SpjTemplateService::getVariableCatalog('sppd')` & `getVariableCatalog('kwitansi_perjis')`, generate starter `.docx`, serta kompilasi template kustom dengan `cloneRow` pengikut & kategori biaya.

---

## Fase 4 — RBAC, Kop Surat & Integrasi Cetak SPJ Gabungan

### 4.1 File yang Dimodifikasi
1. `app/Config/PermissionCatalog.php`
   - Tambah entri modul `'sppd_perjis'` pada grup `'Fitur Pelengkap'` (`supports_write: true`; otomatis memberi akses `write` untuk `bendahara` dan `read` untuk `kepala_sekolah`).
   - **Pitfall Kritis #1 (`api.spj-templates.*`):** Pada blok resolusi `api.spj-templates.*`, tambahkan cabang:
     ```php
     elseif (in_array($spjTemplateType, SpjTemplate::SPPD_PERJIS_TYPES, true)) {
         $module = 'sppd_perjis';
     }
     ```
     sebelum fallback `in_array($spjTemplateType, SpjTemplate::TYPES, true)`.
   - **Pitfall Kritis #2 (`$prefixMap` ordering):** Karena `resolveRouteRequirement()` mencocokkan `$prefixMap` memakai `str_starts_with($normalizedName, $prefix)`, **WAJIB** menempatkan `'kwitansi-perjis' => 'sppd_perjis'` dan `'api.kwitansi-perjis' => 'sppd_perjis'` **SEBELUM** `'kwitansi' => 'kwitansi'` dan `'api.kwitansi' => 'kwitansi'` (dan demikian pula untuk `'sppd-perjis'`, `'api.sppd-perjis'`, `'sppd'`, `'api.sppd'`).
2. `resources/js/Pages/DataMaster/SekolahProfile/Partials/KopDokumenChecklist.tsx`
   - Tambahkan `{ key: 'pelengkap_sppd', label: 'SPPD (Surat Perintah Perjalanan Dinas)', ... }` dan `{ key: 'pelengkap_kwitansi_perjis', label: 'Kwitansi Perjis (Perjalanan Dinas)', ... }` ke `KOP_PELENGKAP_DOCS`.
3. `app/Services/SpjPrintManifestService.php`
   - Tambahkan dukungan `sppd` dan `kwitansi_perjis` ke `loadCustomTemplates()` serta ke **BAB IV (`bukti_transaksi`)** di `buildManifest()`, terfilter menurut `variant`, `tahun_anggaran`, dan rentang tanggal periode aktif (`tanggal_berangkat` untuk SPPD, `tanggal_kwitansi` untuk Kwitansi Perjis), beserta opsi cetak standar maupun template Word kustom.

### 4.2 Verifikasi Fase 4
- Uji permission matrix untuk `bendahara` (`write`) dan `kepala_sekolah` (`read`) termasuk route `kwitansi-perjis.*` agar tidak salah terpetakan ke modul `kwitansi`.

---

## Fase 5 — Antarmuka Pengguna (Frontend 5 Tab Varian + 2 Sub-Tab + Navigasi)

### 5.1 File Baru (`resources/js/Pages/FiturPelengkap/SppdPerjis/`)
1. `types.ts` — Definisi tipe TypeScript strict (`SppdItem`, `KwitansiPerjisItem`, `PengikutItem`, `RincianBiayaItem`, `BkuOption`, `PtkOption`, `SppdOption`, `SppdPerjisDefaults`).
2. `Index.tsx` — Shell halaman Neo-Bento: 5 tab varian (`useVariantRoute()`), switcher 2 sub-tab (`?tab=sppd|kwitansi`), pengelola state bersama (tahun anggaran, defaults, PTK, BKU, modal preview/print/template).
3. `TabSppd.tsx` — Filter tahun/rentang tanggal/cari, `SpjTemplateSelector('sppd')` + `SpjTemplateModal`, tombol **Download All** (PDF standar atau DOCX/PDF kustom), tabel desktop + kartu mobile, aksi baris (Preview, Cetak/Unduh, **Buat Kwitansi**, Edit, Hapus).
4. `TabKwitansiPerjis.tsx` — Kartu KPI ringkasan (jumlah kwitansi, total biaya perjalanan dinas, total kategori), filter tahun/tanggal/SPPD/cari, `SpjTemplateSelector('kwitansi_perjis')` + `SpjTemplateModal`, tombol **Download All**, tabel desktop + kartu mobile dengan badge status BKU (sinkron/selisih).
5. `ModalFormSppd.tsx` — Form 4 seksi: (1) Header & PPK + BKU opsional, (2) Pegawai Pelaksana + autocomplete Master PTK, (3) Maksud, Angkutan, Tujuan, Tanggal & auto-hitung Lama Perjalanan, (4) Pengikut dinamis, Pembebanan Anggaran, Penutup/Visum, serta isian `custom_variables` dari template Word terpilih.
6. `ModalFormKwitansiPerjis.tsx` — Tarik dari SPPD + pemilih peserta (Pegawai Utama atau salah satu Pengikut), link BKU opsional, kalkulator biaya otomatis 4 kategori (`uang_harian`, `transportasi`, `penginapan`, `lainnya`) dengan auto-qty dari lama dinas (`lama` & `max(0, lama - 1)`), live subtotal/grand total/terbilang, warning selisih BKU non-blocking, penandatangan 3 kolom, serta isian `custom_variables`.
7. `ModalPreview.tsx`, `ModalPrintSettings.tsx`, `ModalConfirmDelete.tsx` — Mengikuti komponen standar modul `FiturPelengkap` (`Bap` / `Spk` / `RekeningKoran`).

### 5.2 File yang Dimodifikasi
1. `resources/js/Components/Sidebar.tsx` — Tambahkan `canModule('sppd_perjis')` pada `showFiturPelengkap` dan `NavLink` **SPPD & Perjis** tepat setelah **SPK** (di grup Fitur Pelengkap).
2. `resources/js/Utils/featureSearchCatalog.ts` — Tambahkan ikon & entri pencarian untuk 5 varian `sppd_perjis` + entri umum `sppd-perjis`.
3. `resources/js/Components/Mobile/MobileAppLauncherSheet.tsx` & `resources/js/Components/Mobile/MobileTopBar.tsx` — Tambahkan entri dan pengenalan route aktif untuk **SPPD & Perjis** pada grup Fitur Pelengkap mobile.

### 5.3 Verifikasi Fase 5
- Jalankan `npm run build` (`tsc && vite build`) untuk memastikan bebas error TypeScript maupun bundling.

---

## Fase 6 — Pengujian Otomatis & Verifikasi Akhir

### 6.1 File Baru
1. `tests/Feature/SppdPerjisCrudAndCalculatorTest.php`
   - CRUD SPPD & Kwitansi Perjis + isolasi lintas 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
   - Relasi opsional BKU (tanpa BKU, 1 BKU multi-peserta, warning selisih nominal BKU).
   - Relasi 1-to-many `Sppd` → `KwitansiPerjis` (tarik pegawai utama & pengikut).
   - Kalkulasi server-side `PerjisCalculatorService` (lama dinas, subtotal baris, total per kategori, `jumlah_biaya`, `terbilang`, `untuk_keperluan`).
   - RBAC `kepala_sekolah` (read-only) & verifikasi mapping route `kwitansi-perjis.*` ke modul `sppd_perjis`.
2. `tests/Feature/SppdPerjisExportAndCustomTemplateTest.php`
   - Cetak PDF standar 2 halaman untuk SPPD & Kwitansi Perjis (termasuk sinkronisasi nominal Hal. 1 vs Hal. 2).
   - CRUD `SpjTemplate` tipe `sppd` & `kwitansi_perjis`, validasi keamanan `.docx`/tolak `.docm`, isolasi `document_type`, starter `.docx`, kompilasi `cloneRow` (pengikut `pengikut_*`/`item_*`, rincian gabungan `item_*`, dan rincian per kategori `uh_*`/`tr_*`/`pg_*`/`ln_*`), `custom_variables`, Download All, dan integrasi manifest `CetakSpj` BAB IV.

### 6.2 Perintah Verifikasi Akhir
1. `composer test` (seluruh suite PHPUnit pada SQLite `:memory:`).
2. `vendor/bin/pint --test` (kepatuhan format PHP).
3. `npm run build` (`tsc && vite build`).
