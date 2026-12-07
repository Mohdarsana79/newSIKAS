# Desain Laporan Penutupan Kas Bulanan (LPKB) pada Rekapitulasi — 5 Varian & Template Word Kustom

**Tanggal:** 2026-12-05  
**Status:** Disetujui  
**Ruang Lingkup:** Migrasi & model `LaporanPenutupanKasSetting`, perhitungan terpusat di `BukuKasService`, `LaporanPenutupanKasController` + routes lintas 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), PDF bawaan `laporan_penutupan_kas_pdf.blade.php` (single & multi-bulan + Kop Surat opsional `bku_lpkb`), sistem Template Word (`.docx`) kustom (`SpjTemplate::TYPE_LPKB = 'lpkb'`, Catalog, DataResolver, PayloadBuilder, Starter `.docx`), integrasi `SpjPrintManifestService`, UI Rekapitulasi Desktop (`Rekapitulasi.tsx` + `LaporanPenutupanKasTab.tsx`), Mobile (`MobileRekapitulasiView.tsx`), Checklist Kop Surat (`KopDokumenChecklist.tsx` & `KopSuratBuilder.tsx`), dan pengujian PHPUnit.

---

## 1. Tujuan & Latar Belakang

Menambahkan dokumen **Laporan Penutupan Kas Bulanan (LPKB)** pada halaman **Rekapitulasi** di seluruh **5 varian** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) dengan format standar sesuai contoh PDF (Judul, Bulan, Nomor Surat, Paragraf Pembuka, Kotak Bagian A: Kas di Bendahara `A.1`–`A.4`, Kotak Bagian B: Rekapitulasi Posisi Kas `B.1`–`B.4`, dan Blok Tanda Tangan Kepala Sekolah & Bendahara), sekaligus mendukung penuh **kustomisasi Template Microsoft Word (`.docx`)** untuk ekspor PDF maupun DOCX.

---

## 2. Arsitektur Data & Perhitungan Akuntansi

### 2.1 Tabel & Model Setting Nomor Surat
- **Migrasi:** `database/migrations/2026_12_05_000001_create_laporan_penutupan_kas_settings_table.php`
  - Tabel `laporan_penutupan_kas_settings`:
    - `id` (`bigIncrements`)
    - `variant` (`string(32)`) — `'reguler' | 'kinerja' | 'silpa' | 'kinerja_silpa' | 'bosda'`
    - `penganggaran_id` (`unsignedBigInteger`)
    - `bulan` (`string(20)`) — nama bulan lowercase (`'januari'`..`'desember'`)
    - `nomor_surat` (`string(120)`, nullable)
    - `timestamps`
  - Indeks unik: `unique(['variant', 'penganggaran_id', 'bulan'], 'lpkb_settings_variant_penganggaran_bulan_unique')`.
- **Model:** `App\Models\LaporanPenutupanKasSetting`
  - Helper `defaultNomorSurat(int $bulanAngka, int $tahun): string`: menghasilkan format default `421.2/009/LPKB/IX/2026` (bulan 3 digit + bulan romawi + tahun).
  - Helper `resolveNomorSurat(string $variant, int $penganggaranId, string $bulan, int $bulanAngka, int $tahun): string`: mengembalikan `nomor_surat` tersimpan (jika tidak kosong), atau `defaultNomorSurat()`.

### 2.2 Rumus Perhitungan Terpusat (`BukuKasService::getLaporanPenutupanKasData`)
Menggunakan `BukuKasService` yang sudah *variant-aware* (otomatis memilih model BKU, Penerimaan Dana, Penarikan Tunai, Setor Tunai, STS, Penganggaran sesuai 5 varian) serta menghormati `RekapPajakSettingService`:

- **Bagian A — Kas di Bendahara (`A.1` s.d. `A.4`):**
  - `A.1` **`saldo_awal`:** Saldo awal BKU bulan berjalan (`hitungSaldoAwalBkpUmum + hitungSaldoTunaiSebelumBulan` + saldo carryover awal tahun dari `PenerimaanDana` bila bulan cocok).
  - `A.2` **`jumlah_penerimaan`:** Total penerimaan bulan berjalan **di luar `A.1` Saldo Awal** (`totalPenerimaanBkpUmum - saldo_awal`).
  - `A.3` **`jumlah_pengeluaran`:** Total pengeluaran bulan berjalan (`totalPengeluaranBkpUmum`).
  - `A.4` **`saldo_akhir`:** `max(0, saldo_awal + jumlah_penerimaan - jumlah_pengeluaran)`.
- **Bagian B — Rekapitulasi Posisi Kas (`B.1` s.d. `B.4` — selalu seimbang `B.4 === A.4`):**
  - Ambil saldo mentah akhir bulan:
    - `$saldoTunaiRaw = max(0, getSaldoKasFromPembantu(...))`
    - `$saldoBankRaw = max(0, hitungSaldoAkhirBkpBank(...))`
  - Hitung pajak yang belum disetorkan s.d. akhir bulan (`endOfMonth`), dipisah menurut `jenis_transaksi` (`tunai` vs `non-tunai`) dan memakai kolom tanggal setor dari `RekapPajakSettingService::setorPajakDateColumn()`:
    - `$pajakDiterimaTunai / NonTunai`: jumlah `COALESCE(total_pajak, 0) + COALESCE(total_pajak_daerah, 0)` untuk transaksi BKU non-bunga dengan `tanggal_transaksi <= endOfMonth`.
    - `$pajakDisetorTunai / NonTunai`: jumlah yang sama untuk transaksi dengan `ntpn IS NOT NULL` dan `$setorDateCol <= endOfMonth`.
    - `$unpaidTaxTunai = max(0, $pajakDiterimaTunai - $pajakDisetorTunai)`
    - `$unpaidTaxNonTunai = max(0, $pajakDiterimaNonTunai - $pajakDisetorNonTunai)`
    - `$pajakBelumDisetor = $unpaidTaxTunai + $unpaidTaxNonTunai` (**`B.3`**)
  - Pisahkan porsi pajak belum disetor dari `B.1` dan `B.2` (hanya dikurangkan jika pajak memang masuk ke buku terkait berdasarkan `RekapPajakSettingService`):
    - `$saldoKasTunai = $pajakSetting->isHidePajakBkpTunai() ? $saldoTunaiRaw : max(0, $saldoTunaiRaw - $unpaidTaxTunai)` (**`B.1`**)
    - `$saldoBank = $pajakSetting->isHidePajakBkpBank() ? $saldoBankRaw : max(0, $saldoBankRaw - $unpaidTaxNonTunai)` (**`B.2`**)
    - `$saldoTotal = $saldoKasTunai + $saldoBank + $pajakBelumDisetor` (**`B.4`**)

### 2.3 Label 5 Varian & Periode
- Nama dana per varian:
  - `reguler` → `Dana BOSP Reguler`
  - `kinerja` → `Dana BOSP Kinerja`
  - `silpa` → `Dana SiLPA BOSP Reguler`
  - `kinerja_silpa` → `Dana SiLPA BOSP Kinerja`
  - `bosda` → `Dana BOS Daerah`
- Tahap: `bulanAngka <= 6` → `Tahap Satu` (`I`), `bulanAngka >= 7` → `Tahap Dua` (`II`).
- Tanggal awal & akhir bulan: `1 [Bulan] [Tahun]` dan `[Tanggal Akhir Bulan] [Bulan] [Tahun]` (bahasa Indonesia, mis. `1 September 2026` & `30 September 2026`).
- Tanggal penandatanganan: mengikuti `tanggal_tutup` pada record bunga bulan berjalan jika ada, atau fallback ke tanggal akhir bulan (`[Kabupaten/Kota], [Tanggal Penutupan]`).

---

## 3. Routes, Controller, & PDF Bawaan

### 3.1 Routes (`routes/variant.php`)
Terdaftar di `routes/variant.php` sehingga otomatis aktif untuk seluruh 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`):
- `GET /api/lpkb/data` → `LaporanPenutupanKasController@getData` (`api.lpkb.data`)
- `POST /api/lpkb/nomor` → `LaporanPenutupanKasController@saveNomorSurat` (`api.lpkb.save-nomor`) — otomatis diblokir HTTP 403 untuk `kepala_sekolah` oleh `PreventKepalaSekolahMutations`.
- `GET /lpkb/cetak` → `LaporanPenutupanKasController@generatePdf` (`lpkb.cetak`)

### 3.2 `App\Http\Controllers\LaporanPenutupanKasController`
- **`getData(Request $request)`:** mengembalikan JSON `{ success: true, data: { ... } }` untuk 1 bulan (dipakai pratinjau UI & `RekapitulasiTemplateDataResolver`).
- **`saveNomorSurat(Request $request)`:** memvalidasi `tahun` (`required|integer`), `bulan` (`required|string`), `nomor_surat` (`nullable|string|max:120`), lalu `updateOrCreate` pada `LaporanPenutupanKasSetting` untuk `(variant, penganggaran_id, bulan_lowercase)`. Mengembalikan JSON `{ success: true, nomor_surat, is_custom }`.
- **`generatePdf(Request $request)`:** mendukung bulan tunggal (`Januari`–`Desember`) maupun multi-bulan (`Tahap 1`, `Tahap 2`, `Tahunan`) + `paperSize`, `orientation` (default `portrait`), `fontSize` (default `10pt`). Merender `laporan.laporan_penutupan_kas_pdf`.

### 3.3 Template PDF Bawaan (`resources/views/laporan/laporan_penutupan_kas_pdf.blade.php`)
- Setiap laporan per bulan (mendukung page-break rapi untuk multi-bulan) memuat:
  1. `@include('partials.doc_kop_surat', ['docKey' => 'bku_lpkb', 'sekolah' => $report['sekolah']])` (default tidak aktif sehingga tampil polos persis contoh PDF, dan muncul otomatis bila dicentang di Pengaturan Kop Surat).
  2. Header tengah tebal: `LAPORAN PENUTUPAN KAS BULANAN`, `BULAN : [BULAN KAPITAL] [TAHUN]`, `NOMOR : [nomor_surat]`.
  3. Paragraf pembuka rata kiri-kanan sesuai contoh PDF dengan nama sumber dana varian, tahap, nama sekolah, kabupaten/kota, dan nominal `saldo_akhir`.
  4. Kotak berbingkai luar tebal (`border: 2px solid #000`) berisi:
     - **A. Kas di Bendahara [Nama Dana Varian]** (`A.1`–`A.4`, garis total tepat di atas nominal `A.4`, baris `A.4` bold).
     - **B. Rekapitulasi Posisi Kas di Bendahara [Nama Dana Varian]** (`B.1`–`B.4`, angka `0` tampil `-`, garis total tepat di atas nominal `B.4`, baris `B.4` bold).
  5. Blok tanda tangan 2 kolom:
     - Kiri: `Mengetahui`, `Kepala [Nama Sekolah]`, ruang tanda tangan, **`[Nama Kepala Sekolah]`** (bold + underline), dan baris `[NIP/NIY]. [nomor]` bila terisi.
     - Kanan: `[Kabupaten/Kota], [Tanggal Penutupan]`, `Bendahara [Nama Dana Varian]`, ruang tanda tangan, **`[Nama Bendahara]`** (bold + underline), dan baris `[NIP/NIY]. [nomor]` bila terisi.

---

## 4. Integrasi Template Word (`.docx`) Kustom & Cetak SPJ Gabungan

- **`App\Models\SpjTemplate`:**
  - Tambah `public const TYPE_LPKB = 'lpkb';`
  - Daftarkan pada `REKAPITULASI_TYPES`, `TYPES`, dan `labelForType()` (`'Laporan Penutupan Kas Bulanan'`).
  - Route `rekapitulasi.custom.pdf` dan `rekapitulasi.custom.docx` di `routes/variant.php` otomatis mencakup `'lpkb'` untuk seluruh 5 varian.
- **`RekapitulasiTemplateCatalog`:**
  - Tambahkan `TYPE_LPKB` pada `catalogForType()` dengan grup: Identitas Sekolah, Periode & Penanggung Jawab, Ringkasan Laporan Penutupan Kas Bulanan (`nomor_surat`, `tahap_teks`, `tahap_romawi`, `bulan_romawi`, `tanggal_awal_bulan`, `tanggal_akhir_bulan`, `nama_dana_bendahara`, `teks_pembuka`, `saldo_awal`, `saldo_awal_rupiah`, `jumlah_penerimaan`, `jumlah_penerimaan_rupiah`, `jumlah_pengeluaran`, `jumlah_pengeluaran_rupiah`, `saldo_akhir`, `saldo_akhir_rupiah`, `terbilang_saldo_akhir`, `saldo_kas_tunai`, `saldo_kas_tunai_rupiah`, `saldo_bank`, `saldo_bank_rupiah`, `pajak_belum_disetor`, `pajak_belum_disetor_rupiah`, `saldo_total`, `saldo_total_rupiah`, `terbilang_saldo_total`), serta grup gambar (`${kop_surat}`).
- **`RekapitulasiTemplateDataResolver`:**
  - Tambahkan `SpjTemplate::TYPE_LPKB` pada `isMonthlyBookType()` dan `resolve()` (memanggil `LaporanPenutupanKasController::getData()`).
- **`RekapitulasiTemplatePayloadBuilder`:**
  - Tambahkan `buildLpkb()` memetakan seluruh variabel teks & nominal (termasuk dukungan angka `0` → `-` pada format tampilan maupun angka penuh).
- **`RekapitulasiStarterDocxFactory`:**
  - Tambahkan layout khusus portrait untuk `TYPE_LPKB` yang langsung menyerupai contoh PDF (judul, bulan, nomor, paragraf pembuka `${teks_pembuka}`, kotak tabel A & B berbingkai tebal, dan tanda tangan 2 kolom + `${kop_surat}`).
- **`SpjPrintManifestService`:**
  - Daftarkan `SpjTemplate::TYPE_LPKB => []` pada custom template map dan tambahkan item `['key' => 'bku_lpkb', 'template_type' => SpjTemplate::TYPE_LPKB, 'label' => 'Laporan Penutupan Kas Bulanan', 'route' => 'lpkb.cetak', 'path_params' => false, 'orientation' => 'portrait', 'default_enabled' => false]` pada `monthlyBookSpecs`.

---

## 5. Antarmuka Frontend (Desktop, Mobile, & Pengaturan Kop)

- **`resources/js/Components/SpjCustomTemplate/types.ts`:**
  - Tambah `'lpkb'` pada `SpjDocumentType`, `SPJ_REKAPITULASI_DOC_TYPES`, dan `SPJ_DOCUMENT_LABELS` (`'Laporan Penutupan Kas Bulanan'`).
- **`resources/js/Pages/Penatausahaan/Partials/LaporanPenutupanKasTab.tsx` (Baru):**
  - Toolbar berisi `ModernMonthSelector`, input **Nomor Surat** + tombol **Simpan Nomor** (disabled untuk `kepala_sekolah` read-only, dengan feedback tersimpan/error), tombol pra-audit opsional, dan tombol **CETAK LAPORAN PENUTUPAN KAS** + `PrintSettingsModal` (`includePeriodFilters={true}`).
  - Area pratinjau dokumen bergaya kertas resmi persis contoh PDF (`DocKopSuratHeader docKey="bku_lpkb"`, judul, bulan, nomor, paragraf pembuka, kotak Bagian A & B, tanda tangan 2 kolom).
- **`resources/js/Pages/Penatausahaan/Rekapitulasi.tsx`:**
  - Tambah tab `'lpkb'` (*Laporan Penutupan Kas*) tepat setelah `'ba'`, state `bulanLpkb`, `lpkbData`, `fetchLpkbData()`, `handlePrintLpkb()` (terhubung ke template Word kustom & PDF bawaan), serta `getAuditParamsForTab('lpkb')`.
- **`resources/js/Components/Mobile/MobileRekapitulasiView.tsx`:**
  - Tambah `'lpkb'` ke `TAB_META`, `MONTHLY_TABS`, pratinjau kartu ringkasan A.1–A.4 & B.1–B.4, edit Nomor Surat, dan tombol ekspor PDF/DOCX.
- **`KopDokumenChecklist.tsx` & `KopSuratBuilder.tsx`:**
  - Tambah `{ key: 'bku_lpkb', label: 'Laporan Penutupan Kas Bulanan', desc: 'Laporan penutupan kas bulanan (LPKB) per bulan & tahap' }` pada daftar dokumen BKU.

---

## 6. Pengujian & Verifikasi

1. **PHPUnit (`tests/Feature/LaporanPenutupanKasTest.php`):**
   - Uji akurasi perhitungan Bagian A (`A.1 + A.2 - A.3 = A.4`) dan Bagian B (`B.1 + B.2 + B.3 = B.4 === A.4`), baik ketika seluruh pajak sudah disetor (`B.3 = 0`) maupun ketika ada pajak belum disetorkan (`B.3 > 0`, tunai & non-tunai).
   - Uji simpan & ubah `nomor_surat` via `api.lpkb.save-nomor`, fallback nomor default romawi, serta penolakan 403 bagi `kepala_sekolah`.
   - Uji berjalan konsisten di **seluruh 5 varian** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) termasuk penyesuaian nama sumber dana & tahap.
   - Uji cetak PDF bawaan (`lpkb.cetak`) single bulan & multi-bulan (`Tahap 1`).
   - Uji kustomisasi Word (`.docx`) untuk `type = lpkb`: katalog variabel, unduh Starter `.docx`, unggah template kustom, kompilasi `.docx` (`rekapitulasi.custom.docx`), dan pastikan seluruh placeholder `${...}` terisi bersih.
2. **Regresi & Kualitas:**
   - Jalankan `SekolahKopModeTest` (audit otomatis memastikan `laporan_penutupan_kas_pdf.blade.php` memakai `partials.doc_kop_surat`).
   - Jalankan `RekapitulasiCustomTemplateTest` (memastikan tidak ada regresi pada sistem template Word kustom Rekapitulasi).
   - Jalankan `vendor/bin/pint --test`, `npm run build` (`tsc && vite build`), serta `/code-review` dua-sumbu (**Standards** & **Spec**).
