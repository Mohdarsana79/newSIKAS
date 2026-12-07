# Desain Template Kustom Word (.docx) untuk 11 Dokumen Rekapitulasi Penatausahaan

**Tanggal:** 2026-12-02  
**Status:** Disetujui  
**Ruang Lingkup:** 11 Dokumen Rekapitulasi pada halaman Penatausahaan (`Rekapitulasi.tsx` & `MobileRekapitulasiView.tsx`) + integrasi penuh ke **Cetak SPJ Gabungan** (`SpjPrintManifestService`), berlaku lintas seluruh varian anggaran (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).

---

## 1. Tujuan

Memperluas mesin template kustom Word (`.docx`) `SpjTemplate` (`spj_templates`) agar pengguna sekolah dapat mengunggah, mengelola, dan mencetak dokumen Word kustom dengan referensi tag `${...}` yang disediakan sistem untuk 11 jenis dokumen Rekapitulasi:

1. `bkp_bank` — BKP Bank (Buku Kas Pembantu Bank)
2. `bkp_pembantu` — BKP Pembantu Tunai (Buku Kas Pembantu Tunai)
3. `bkp_umum` — BKP Umum (Buku Kas Umum)
4. `bkp_pajak` — BKP Pajak (Buku Pembantu Pajak)
5. `rob` — ROB (Rincian Objek Belanja)
6. `reg` — Registrasi Penutupan Kas
7. `ba` — Berita Acara Pemeriksaan / Penutupan Kas
8. `realisasi` — Rekapitulasi Realisasi Penggunaan Dana
9. `rek_realisasi` — Rekapitulasi Realisasi per Rekening
10. `bhp` — BHP (Buku Habis Pakai / Persediaan)
11. `bhm` — BHM (Buku Harta Modal / Aset Tetap)

Output mendukung **Cetak PDF (via LibreOffice)** dan **Unduh Word (`.docx`)**, otomatis mengikuti **Mode BKU (SIKAS / ARKAS)**, **Setting Pajak Rekapitulasi**, dan seluruh varian BOSP/BOSDA. Pengguna juga dapat mengisi **Nilai Default Tag Kustom** (untuk tag tambahan di luar katalog sistem seperti `${nama_pengawas}`, `${nip_pengawas}`, `${nama_kadis}`) sekali saja di dalam modal **Kelola Template**.

---

## 2. Arsitektur Data, Model & Hak Akses

### 2.1 Konstanta & Kolom Baru pada `spj_templates`
- Migrasi `2026_12_02_000003_add_default_custom_values_to_spj_templates_table.php` menambahkan kolom `default_custom_values` (`json`, nullable) pada tabel `spj_templates`.
- `App\Models\SpjTemplate` menambahkan:
  - 11 konstanta `TYPE_BKP_BANK` .. `TYPE_BHM`.
  - `REKAPITULASI_TYPES` (daftar 11 tipe di atas), `DEFAULT_CUSTOM_VALUE_TYPES = self::REKAPITULASI_TYPES`.
  - Mendaftarkan seluruh 11 tipe pada `TYPES` dan `labelForType()`.
  - Menambahkan `'default_custom_values'` ke `$fillable` dan cast `'default_custom_values' => 'array'`.

### 2.2 RBAC (`PermissionCatalog`)
- Pada `App\Config\PermissionCatalog::resolveRouteRequirement()`:
  - `api.spj-templates.*` dengan `type` ∈ `SpjTemplate::REKAPITULASI_TYPES` dipetakan ke modul `penatausahaan` (`read` untuk GET/starter, `write` untuk POST/PATCH/DELETE).
  - Route `rekapitulasi.custom.*` dipetakan ke modul `penatausahaan` (`read`).

---

## 3. Arsitektur Layanan Backend

### 3.1 Single Source of Truth (`RekapitulasiTemplateDataResolver`)
`App\Services\RekapitulasiTemplates\RekapitulasiTemplateDataResolver` mengambil data resmi dari service dan controller masing-masing laporan (bukan menghitung ulang rumus akuntansi), sehingga angka Word/PDF kustom dijamin identik dengan tampilan layar & PDF bawaan:
- `bkp_bank` → `BukuBankController::getBkpBankData()`
- `bkp_pembantu` → `BukuKasPembantuTunaiController::getBkpPembantuDataInternal()`
- `bkp_umum` → `BukuKasUmumController::getBkpUmumData()`
- `bkp_pajak` → `BukuPajakController::getBkpPajakData()`
- `rob` → `BukuRobController::getBkpRobData()`
- `reg` → `RegistrasiPenutupanKasController::getBkpRegData()`
- `ba` → `BeritaAcaraPenutupanController::getBeritaAcaraData()`
- `realisasi` → `RekapitulasiRealisasiController::getRealisasiData()`
- `rek_realisasi` → `RekapitulasiRealisasiController::getRekapRealisasiPerRekeningData()`
- `bhp` → `BhpController::getData()`
- `bhm` → `BhmController::getData()`

### 3.2 Builder Payload & Katalog Modular
Di bawah `App\Services\RekapitulasiTemplates\`:
- `RekapitulasiTemplateCatalog.php` — definisi katalog referensi tag (`text`, `table`, `image`) untuk 11 tipe dokumen.
- `BukuKasTemplateBuilder.php` — pemetaan payload untuk `bkp_bank`, `bkp_pembantu`, `bkp_umum`, `bkp_pajak`, `rob`.
- `PenutupanKasTemplateBuilder.php` — pemetaan payload untuk `reg`, `ba` (termasuk tag eksplisit pecahan uang kertas & logam serta tabel opsional `${item_*}`).
- `LaporanRealisasiTemplateBuilder.php` — pemetaan payload untuk `realisasi`, `rek_realisasi`, `bhp`, `bhm`.
- `RekapitulasiStarterDocxFactory.php` — generator file Starter `.docx` siap pakai & siap edit untuk ke-11 jenis laporan.
- `RekapitulasiTemplateCompiler.php` — menggabungkan data resolver + payload builder + `default_custom_values` milik template + fallback tag tak dikenal jadi string kosong, lalu mengompilasi `.docx` dan opsional konversi ke PDF melalui `SpjTemplateService` (`SpjDocxTemplateEngine`).

### 3.3 Routing & Controller
- **`SpjTemplateController`**:
  - Menyertakan `default_custom_values` pada serializer JSON.
  - Menambah endpoint `PATCH /api/spj-templates/{type}/{template}/custom-values` (`api.spj-templates.custom-values`) untuk menyimpan nilai default tag kustom.
- **`RekapitulasiCustomTemplateController`** (`routes/variant.php`, berlaku lintas seluruh varian):
  - `GET /rekapitulasi/custom/{type}/{template}/pdf` (`rekapitulasi.custom.pdf`)
  - `GET /rekapitulasi/custom/{type}/{template}/docx` (`rekapitulasi.custom.docx`)
  - Query params: `tahun`, `bulan`, `bku_mode` (`sikas`|`arkas`), `periode`, `jenis_laporan`, `fase`, `tanggal_cetak`, `download` (`0`|`1`).

---

## 4. Integrasi Cetak SPJ Gabungan (`SpjPrintManifestService`)

- `loadCustomTemplates()` memuat daftar template `spj_templates` untuk seluruh 11 tipe Rekapitulasi.
- `buildPenatausahaanChapter()`:
  - Memasok `available_templates` dan `urls_by_template['custom:{id}']` (menuju `rekapitulasi.custom.pdf`) pada setiap buku bulanan (`bku`→`bkp_umum`, `bkp_tunai`→`bkp_pembantu`, `bkp_bank`, `bkp_pajak`, `bkp_rob`→`rob`, `bkp_reg`→`reg`, `ba_kas`→`ba`) dan laporan periode (`rekap_realisasi`→`realisasi`, `rek_realisasi`, `bhp`, `bhm`).
  - Pada mode susun `per_bulan`, setiap chunk buku bulanan tetap mendukung mapping template kustom per jenis buku.

---

## 5. Integrasi Frontend

- `resources/js/Components/SpjCustomTemplate/types.ts`:
  - Memperluas `SpjDocumentType` mencakup 11 tipe Rekapitulasi, `SPJ_DOCUMENT_LABELS`, `SPJ_REKAPITULASI_DOC_TYPES`, serta pemetaan permission `resolveCanManageSpjTemplates()` ke modul `'penatausahaan'`.
- `resources/js/Components/SpjCustomTemplate/SpjTemplateModal.tsx`:
  - Menambahkan bagian editor **Nilai Default Tag Kustom** pada kartu template yang memiliki tag tambahan (`unrecognized`) untuk tipe Rekapitulasi, lengkap dengan tombol **Simpan Nilai Tag**.
- `resources/js/Pages/Penatausahaan/Rekapitulasi.tsx` & `resources/js/Components/Mobile/MobileRekapitulasiView.tsx`:
  - Memasang `SpjTemplateSelector` dan `SpjTemplateModal` terhubung ke tab aktif (`activeTab`).
  - Menyimpan pilihan format per jenis laporan di state (sehingga berpindah tab tidak mereset pilihan template).
  - Saat format kustom aktif:
    - Tombol **Cetak PDF** mengarah ke `rekapitulasi.custom.pdf` (dengan parameter tab aktif: `tahun`, `bulan`, `bku_mode`, `periode`, `jenis_laporan`, `fase`, `tanggal_cetak`).
    - Menampilkan tombol **Unduh Word (`.docx`)** yang mengarah ke `rekapitulasi.custom.docx`.
    - Apabila LibreOffice tidak terdeteksi, menampilkan keterangan bahwa ekspor `.docx` tetap tersedia.
- `Cetak SPJ Gabungan` (`resources/js/Pages/FiturPelengkap/CetakSpj/Index.tsx`):
  - Otomatis menampilkan dropdown pilihan template kustom yang dikirim dari `available_templates` manifest (verifikasi kompatibilitas UI & preset).

---

## 6. Pengujian & Verifikasi

- Feature/Unit tests (`tests/Feature/RekapitulasiCustomTemplateTest.php`):
  - Upload, analisis tag, download starter `.docx`, dan simpan `default_custom_values` untuk ke-11 tipe.
  - Kompilasi `.docx` untuk seluruh 11 laporan pada data BKU/RKAS/Penutupan Kas nyata (SQLite `:memory:`), memastikan XML tidak menyisakan `${...}` mentah, angka sesuai Setting Pajak, dan tag kustom default ikut terisi.
  - Verifikasi `SpjPrintManifestService` menyajikan `available_templates` & `urls_by_template` untuk 11 dokumen penatausahaan.
  - Verifikasi RBAC `penatausahaan` read/write.
- Formatting PHP (`vendor/bin/pint`), PHPUnit suite, dan `npm run build` (`tsc && vite build`).
