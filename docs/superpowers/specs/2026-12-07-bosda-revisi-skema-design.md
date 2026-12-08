# Spesifikasi Desain: Revisi Skema Varian BOS Daerah (`bosda`)

- **Tanggal:** 2026-12-07
- **Status:** Draft untuk Review Pengguna
- **Dokumen Pendahulu:** [2026-11-30-varian-bosda-design.md](file:///c:/laragon/www/newSIKAS2/newSIKAS/docs/superpowers/specs/2026-11-30-varian-bosda-design.md)
- **Ruang Lingkup:** Penyesuaian aturan domain varian **BOS Daerah (`bosda`)** agar sesuai praktik penyaluran dan pertanggungjawaban daerah (tanpa RKAS Perubahan, tanpa SiLPA / `saldo_awal` carryover, serta pencairan Tahap 1 yang dapat terjadi pada bulan Juli atau Agustus tanpa memblokir BKU semester II), **tanpa mengubah struktur 19 tabel `bosda_*`** dan **tanpa mengubah perilaku 4 varian BOSP lainnya** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`).

---

## 1. Latar Belakang & Keputusan Desain Final

Pada spesifikasi awal (`2026-11-30`), `bosda` disamakan dengan **BOSP Reguler** pada 3 asumsi yang ternyata tidak sesuai kondisi lapangan:
1. BOSDA diasumsikan memakai **RKAS Perubahan** setelah tutup BKU Juni. Kenyataannya, BOSDA hanya memakai **1 dokumen RKAS per tahun**.
2. BOSDA diasumsikan membawa **SiLPA / `saldo_awal` carryover** pada Tahap 1. Kenyataannya, BOSDA **tidak menggunakan SiLPA / `saldo_awal`**.
3. BOSDA diasumsikan memiliki jadwal kalender kaku (**Tahap 1 = Jan–Jun**, **Tahap 2 = Jul–Des**) dengan kuncian wajib Tahap 2 untuk membuka BKU Juli–Desember dan target pagu 50%/50%. Kenyataannya, pencairan **BOS Daerah Tahap 1** bisa baru masuk di bulan **Juli atau Agustus**.

Hasil keputusan desain final:

| # | Aspek | Keputusan Final untuk `bosda` |
|---|---|---|
| 1 | **Skema Pencairan & Kuncian BKU** | Tetap **2 tahap** (`BOS Daerah Tahap 1` & `BOS Daerah Tahap 2`), tetapi **tidak terikat kalender Jan–Jun / Jul–Des**. Selama Tahap 1 sudah tercatat, BKU Juli–Desember **tidak diblokir** meski Tahap 2 belum cair. |
| 2 | **Urutan Tutup Buku BKU** | Tetap berurutan mulai **Januari → Desember** (`HasPenganggaranBehavior::getBulanStatus()` tidak diubah; bulan sebelum dana masuk ditutup nihil agar cetakan BKU 12 bulan tetap terjaga). |
| 3 | **Tanpa SiLPA / Saldo Awal** | BOSDA tidak mengenal carryover `saldo_awal` / SiLPA (`sumberDanaTahap1('bosda')` → `null`, `isInitialCarryoverStage('bosda', ...)` → `false`, identik pola `kinerja`). |
| 4 | **Tanpa RKAS Perubahan** | BOSDA hanya memiliki **1 dokumen RKAS** per tahun. Penyesuaian anggaran tengah tahun menggunakan fitur **Mode Pergeseran (`RkasPergeseran`, `SCOPE_RKAS`)** yang sudah ada. |
| 5 | **Perencanaan RKAS & Strip Pagu** | Perencanaan bebas di **12 bulan** tanpa target/kuncian 50%/50% per semester. Strip ringkas fokus pada **Total Pagu, Dianggarkan, & Sisa Pagu**; rincian Semester 1 (Jan–Jun) dan Semester 2 (Jul–Des) ditampilkan secara informatif tanpa peringatan merah >50%. |
| 6 | **Periode Laporan (`SPMTH`, `SPTJ`, `SP2B`, `LPH`)** | Batas realisasi **Tahap 1 vs Tahap 2** dihitung **dinamis berdasarkan `tanggal_terima` paling awal record `BOS Daerah Tahap 2`**: Tahap 1 = `YYYY-01-01` s.d. H-1 sebelum tanggal terima Tahap 2; Tahap 2 = tanggal terima Tahap 2 s.d. `YYYY-12-31`. Bila Tahap 2 belum tercatat, Tahap 1 mencakup `YYYY-01-01` s.d. `YYYY-12-31` dan Tahap 2 bernilai `0`. |
| 7 | **Tabel DB & Salin Tahun Lalu** | Tabel `bosda_rkas_perubahans` dan `bosda_rekaman_perubahans` beserta model Eloquent-nya **tidak dihapus** (dinonaktifkan di level aplikasi agar aman terhadap migrasi & data eksisting). Fitur **Salin dari Tahun Lalu** untuk BOSDA dialihkan menyalin dari **RKAS Awal tahun sebelumnya (`bosda_rkas`)**. |

---

## 2. Komponen Eksisting yang Dipertahankan Utuh

Seluruh komponen berikut **tidak diubah** perilakunya (atau hanya ditambah helper baru tanpa memodifikasi alur yang sudah stabil):

- **Skema 19 tabel `bosda_*`** pada migrasi `2026_11_30_000001_create_bosda_variant_tables.php` dan 19 model `App\Models\Bosda*`.
- **[HasPenganggaranBehavior.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Models/Traits/HasPenganggaranBehavior.php#L216-L291) (`getBulanStatus()`):** Logika urutan pembukaan/penutupan BKU 12 bulan (Januari → Desember + kewajiban pelaporan pajak sebelum bulan berikutnya terbuka) tetap utuh.
- **Pemblokiran 9 endpoint ARKAS** (`VariantConfig::supportsArkas('bosda') === false`).
- **Mode Pergeseran ([RkasPergeseranController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/RkasPergeseranController.php), [RkasPergeseranService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Services/RkasPergeseranService.php)):** Berjalan penuh pada `RkasPergeseran::SCOPE_RKAS` lengkap dengan proteksi volume BKU dan pengesahan Kepala Sekolah.
- **Pengesahan Kepala Sekolah & Telaah RKAS ([PenganggaranApprovalService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Services/PenganggaranApprovalService.php), [RkasReviewController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/RkasReviewController.php)):** Tetap aktif untuk RKAS Awal (`SCOPE_RKAS`).
- **Fitur Pelengkap SPJ, Master Data, Dashboard, Transparansi Publik, & AI Pra-Audit:** Kwitansi, Tanda Terima, BAST, Surat Pesanan, Dokumen, STS, Cetak SPJ, Kode Kegiatan (`scopeForVariant('bosda')`), SSH/PTK, serta seluruh scanner AI.
- **4 varian BOSP lainnya (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`):** Tetap mempertahankan seluruh perilaku sebelumnya (zero behavior change).

---

## 3. Arsitektur Capability-Driven di `VariantConfig.php`

### 3.1 Masalah Desain yang Diperbaiki
Sebelumnya, [VariantConfig::sumberDanaTahap2()](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Config/VariantConfig.php#L308-L318) menanggung dua tanggung jawab sekaligus:
1. Menamai opsi tahap kedua di modal Penerimaan Dana (`BOS Daerah Tahap 2`).
2. Menjadi penanda apakah BKU bulan Juli–Desember wajib menunggu dana Tahap 2 masuk di [PenatausahaanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/PenatausahaanController.php#L64-L83).

Untuk menghilangkan percabangan `if ($variant === 'bosda')` berulang (*Repeated Switches*) di controller dan frontend, tanggung jawab tersebut dipisah ke **capability helpers** di [VariantConfig.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Config/VariantConfig.php).

### 3.2 Perubahan Pemetaan Eksisting di `VariantConfig.php`
1. **`modelMap()`:**
   - Hapus entri `self::BOSDA => BosdaRkasPerubahan::class` dari key `'rkas_perubahan'`.
   - Hapus entri `self::BOSDA => BosdaRekamanPerubahan::class` dari key `'rekaman_perubahan'`.
   - Dengan demikian, `VariantConfig::getModelClass('rkas_perubahan', 'bosda')` mengembalikan `null` (identik dengan `silpa` dan `kinerja_silpa`).
   - Kelas model `App\Models\BosdaRkasPerubahan` dan `App\Models\BosdaRekamanPerubahan` serta tabel DB-nya tetap dipertahankan agar aman bagi data/migrasi eksisting.
2. **`uraianDetailRkasFk(string $variant, bool $isTahap2 = false): string`:**
   - Untuk `self::BOSDA`, selalu kembalikan `'bosda_rkas_id'` (baik `$isTahap2 === false` maupun `$isTahap2 === true`).
3. **`sumberDanaTahap1(string $variant): ?string` & `isInitialCarryoverStage(string $variant, ?string $sumberDana): bool`:**
   - Ubah `self::BOSDA` pada `sumberDanaTahap1()` dari `'BOS Daerah Tahap 1'` menjadi `null`.
   - Ubah `self::BOSDA` pada `isInitialCarryoverStage()` dari `$sumberDana === 'BOS Daerah Tahap 1'` menjadi `false`.
   - `sumberDanaOptions('bosda')` tetap `['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2']` dan `sumberDanaTahap2('bosda')` tetap `'BOS Daerah Tahap 2'`.

### 3.3 Penambahan 4 Capability Helper di `VariantConfig.php`

| Method | `reguler` | `kinerja` | `silpa` | `kinerja_silpa` | `bosda` | Kegunaan Utama |
|---|---|---|---|---|---|---|
| `supportsRkasPerubahan(string $variant): bool` | `true` | `true` | `false` | `false` | `false` | Menampilkan/memblokir modul RKAS Perubahan dan memilih label salin tahun lalu |
| `requiresTahap2ForSemester2(string $variant): bool` | `true` | `true` | `false` | `false` | `false` | Mengatur apakah BKU Juli–Desember dikunci sebelum Tahap 2 / pagu penuh masuk |
| `enforcesHalfYearSplit(string $variant): bool` | `true` | `true` | `true` | `true` | `false` | Mengatur apakah strip pagu RKAS memakai target sisa 50%/50% per semester atau fokus Total Pagu & Sisa Pagu tahunan |
| `usesDynamicTahapDateCutoff(string $variant): bool` | `false` | `false` | `false` | `false` | `true` | Mengatur apakah laporan Tahap 1 vs Tahap 2 memakai cutoff `tanggal_terima` Tahap 2 |

> [!NOTE]
> `enforcesHalfYearSplit('silpa' / 'kinerja_silpa')` dibiarkan `true` pada tahap ini agar tampilan strip RKAS varian SiLPA yang sudah ada tidak berubah tanpa diminta; fokus revisi hanya pada `bosda`.

---

## 4. Spesifikasi Perubahan Backend

### 4.1 Guard Modul RKAS Perubahan (`RkasPerubahanController.php`)
Pada [RkasPerubahanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/RkasPerubahanController.php):
- Karena `$this->RkasPerubahan` kini bernilai `null` untuk `bosda` (sama seperti `silpa` dan `kinerja_silpa`), tambahkan guard pada middleware constructor controller ketika `! VariantConfig::supportsRkasPerubahan($this->variant)` atau `$this->RkasPerubahan === null`:
  - Jika request adalah endpoint ARKAS `checkArkasRkasPerubahan` / `pullArkasRkasPerubahan` (atau `$request->expectsJson()`): kembalikan response JSON `422` (`['status' => 'error', 'unsupported_variant' => true, 'message' => 'Varian ' . VariantConfig::title($this->variant) . ' tidak menggunakan RKAS Perubahan.']`) agar kontrak test endpoint ARKAS (`422`) tetap konsisten.
  - Jika request non-JSON (akses halaman GET `/bosda/rkas-perubahan/*` atau form POST/PUT/DELETE): kembalikan `abort(404)`.

### 4.2 Halaman Daftar Penganggaran (`PenganggaranController.php`)
Pada [PenganggaranController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/PenganggaranController.php):
- Karena `$this->RkasPerubahan` adalah `null` untuk `bosda`, `$hasPerubahan` otomatis selalu `false` dan kartu `RKAS Perubahan BOS Daerah` tidak pernah dibuat.
- Tambahkan prop `'supports_rkas_perubahan' => VariantConfig::supportsRkasPerubahan($this->variant)` pada `renderVariant('Penganggaran/Index', [...])`.

### 4.3 Perencanaan RKAS & Salin Tahun Lalu (`RkasController.php`)
Pada [RkasController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/RkasController.php):
1. **Props tambahan pada `index()`:**
   - Di dalam array `'anggaran'`, tambahkan:
     - `'supports_rkas_perubahan' => VariantConfig::supportsRkasPerubahan($this->variant)`
     - `'enforces_half_year_split' => VariantConfig::enforcesHalfYearSplit($this->variant)`
     - `'sisa_pagu_total' => number_format($paguAnggaran - ($totalTahap1 + $totalTahap2), 0, ',', '.')`
   - Pada `'tahap_1'` dan `'tahap_2'`, tambahkan field `'total' => number_format($totalTahapX, 0, ',', '.')` dan `'total_raw' => (float) $totalTahapX` (mempertahankan field lama `'periode'`, `'persen'`, dan `'sisa'` agar backward-compatible).
2. **Pembaruan `checkPreviousYearPerubahan()` & `copyPreviousYearPerubahan()`:**
   - Saat `$this->RkasPerubahan` tidak tersedia (`null`), bedakan:
     - Jika `VariantConfig::supportsRkasPerubahan($this->variant) === false` **dan** `$this->variant === VariantConfig::BOSDA`: gunakan model `$this->Rkas` (`BosdaRkas`) dari `$previousPenganggaran` tahun sebelumnya (`$previousYear = $currentYear - 1`) sebagai sumber salin.
     - Varian `silpa` dan `kinerja_silpa` tetap mengembalikan `has_previous_perubahan: false` dengan pesan `'Fitur salin RKAS Perubahan tidak tersedia untuk varian ini'`.
   - Untuk kompatibilitas payload frontend tanpa memutus kontrak lama:
     - `checkPreviousYearPerubahan()` tetap mengembalikan key `'has_previous_perubahan' => $hasPreviousData`, `'previous_year' => $previousYear`, `'current_year' => $currentYear`, ditambah `'source_type' => 'rkas_awal' | 'rkas_perubahan'` dan pesan `'Data RKAS tahun ' . $previousYear . ' tersedia'` (bila sumbernya RKAS Awal).
     - `copyPreviousYearPerubahan()` menyalin baris dari `($this->Rkas)` tahun lalu ke `($this->Rkas)` tahun berjalan menggunakan deduplikasi yang sama (`kode_id`, `kode_rekening_id`, `uraian`, `bulan`) dan mengembalikan `'copied_count'`.

### 4.4 Penerimaan Dana & Kuncian Penatausahaan (`PenerimaanDanaController.php`, `PenatausahaanController.php`, `BukuKasUmumController.php`)
1. **[PenerimaanDanaController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/PenerimaanDanaController.php):**
   - Tidak perlu percabangan khusus. Karena `VariantConfig::sumberDanaTahap1('bosda')` kini bernilai `null`, `store()` otomatis tidak memvalidasi `saldo_awal` dan memaksa `saldo_awal = null` serta `tanggal_saldo_awal = null` untuk semua record `bosda_penerimaan_danas`.
   - Validasi `sumber_dana` tetap menerima `['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2']`.
2. **[PenatausahaanController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/PenatausahaanController.php#L58-L84):**
   - Ganti pemeriksaan:
     - Sebelumnya: `if (! $tahap2) { $penganggaran->has_tahap_2 = true; continue; }`
     - Menjadi: hitung `$hasTahap2Record = $tahap2 ? $penganggaran->penerimaanDanas->contains('sumber_dana', $tahap2) : false;`, simpan `$penganggaran->has_tahap_2_record = $hasTahap2Record;`. Lalu jika `! VariantConfig::requiresTahap2ForSemester2($this->variant)` (termasuk `bosda`, `silpa`, `kinerja_silpa`), set `$penganggaran->has_tahap_2 = true;`.
   - Tambahkan `'requiresTahap2ForSemester2' => VariantConfig::requiresTahap2ForSemester2($var)` di `renderVariant()`.
   - Efek: BKU bulan Januari–Desember untuk `bosda` tetap mengikuti urutan tutup buku per bulan mulai Januari (`getBulanStatus()`), namun tidak pernah memunculkan modal blokir *"Isi Penerimaan Dana Tahap 2 Terlebih Dahulu Untuk Masuk Pada Bku Bulan Juli"* saat Tahap 1 sudah tercatat.
3. **[BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/BukuKasUmumController.php):**
   - Verifikasi dan pastikan pada `resolveRkasPool()`, `index()`, `store()`, `update()`, `edit()`, serta helper perhitungan anggaran bulanan bahwa saat `$this->RkasPerubahan === null`, seluruh bulan Januari–Desember selalu menggunakan `$this->Rkas` dan `VariantConfig::uraianDetailRkasFk($this->variant, false)` (`bosda_rkas_id`).
   - Pastikan fungsi dropdown kumulatif RKAS pada `index()`/`getRkasItems()` mengambil item Jan–bulan berjalan dari `$this->Rkas`, sehingga item `bosda_rkas` yang dianggarkan di Jan–Jun tetap tersedia untuk dibelanjakan saat dana Tahap 1 baru cair di Juli atau Agustus.

### 4.5 Helper Cutoff Tanggal Dinamis & 4 Controller Laporan
Buat satu service terpusat **`App\Services\LaporanTahapDateResolver`** (menghindari duplikasi logika di 4 controller laporan) yang bekerja bersama **`BukuKasService`**:

#### A. Kontrak `LaporanTahapDateResolver`
Method utama `resolve(string $variant, int $penganggaranId, int $tahun, int|string $tahap): array` mengembalikan:
- `'start' => ?string` (`'Y-m-d'` atau `null` jika rentang kosong)
- `'end' => ?string` (`'Y-m-d'` atau `null` jika rentang kosong)
- `'is_empty' => bool`
- `'cutoff_date' => ?string` (`tanggal_terima` paling awal record `sumberDanaTahap2`, bila ada)
- `'has_tahap_2' => bool`

Aturan penentuan rentang:
1. Jika `! VariantConfig::usesDynamicTahapDateCutoff($variant)` (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`):
   - `tahap == '1'`: `start = "{$tahun}-01-01"`, `end = "{$tahun}-06-30"`, `is_empty = false`.
   - `tahap == '2'`: `start = "{$tahun}-07-01"`, `end = "{$tahun}-12-31"`, `is_empty = false`.
2. Jika `VariantConfig::usesDynamicTahapDateCutoff($variant)` (`bosda`):
   - Cari record paling awal pada `PenerimaanDana` untuk varian & `$penganggaranId` dengan `sumber_dana === VariantConfig::sumberDanaTahap2($variant)` (`'BOS Daerah Tahap 2'`), diurutkan `orderBy('tanggal_terima', 'asc')`.
   - **Kasus 1 — Tahap 2 sudah tercatat (`$t2Date = Carbon::parse($pd->tanggal_terima)`):**
     - `tahap == '1'`:
       - Jika `$t2Date->format('Y-m-d') <= "{$tahun}-01-01"`: `is_empty = true`, `start = null`, `end = null`.
       - Selainnya: `start = "{$tahun}-01-01"`, `end = $t2Date->copy()->subDay()->format('Y-m-d')`, `is_empty = false`.
     - `tahap == '2'`:
       - `start = $t2Date->format('Y-m-d')`, `end = "{$tahun}-12-31"`, `is_empty = false`.
   - **Kasus 2 — Tahap 2 belum tercatat (`$t2Date === null`):**
     - `tahap == '1'`: `start = "{$tahun}-01-01"`, `end = "{$tahun}-12-31"`, `is_empty = false`.
     - `tahap == '2'`: `is_empty = true`, `start = null`, `end = null`.

#### B. Helper Saldo Berbasis Tanggal Eksak di `BukuKasService.php`
Saat Tahap 2 cair di tengah bulan (misal 15 November), `hitungSaldoTunaiSebelumBulan()` / `hitungSaldoBankSebelumBulan()` yang memakai batas bulan (`<= $bulan`) akan mencampur transaksi sebelum dan sesudah 15 November. Tambahkan dua method non-breaking di [BukuKasService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Services/BukuKasService.php) (tanpa mengubah method bulanan eksisting):
- `hitungSaldoBankSampaiTanggal(string $variant, int $penganggaranId, string $tanggalBatas, bool $inclusive = true): float`
- `hitungSaldoTunaiSampaiTanggal(string $variant, int $penganggaranId, string $tanggalBatas, bool $inclusive = true): float`

Keduanya menggunakan operator tanggal eksak (`<=` bila `$inclusive === true` untuk saldo akhir per `endDate` pada SPTJ, atau `<` bila `$inclusive === false` untuk saldo awal sebelum `startDate` pada SP2B), mengikuti seluruh komponen resmi `BukuKasService` (penerimaan dana, penarikan/setor tunai, belanja bank/tunai, pajak diterima/disetor sesuai `RekapPajakSettingService`, STS `is_bkp = true`, bunga bank & pajak bunga, dan `trk_saldo_awal`).

#### C. Penerapan pada 4 Controller Laporan
1. **[SpmthController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/SpmthController.php#L98-L127):**
   - `calculate()`: gunakan `LaporanTahapDateResolver` untuk menentukan rentang `realisasiIni` (periode tahap aktif) dan `realisasiLalu` (pada `tahap == '2'`, realisasi rentang Tahap 1 yaitu `1 Jan` s.d. H-1 sebelum Tahap 2). Jika rentang kosong (`is_empty`), nilainya `0`.
2. **[SptjController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/SptjController.php#L186-L267):**
   - `calculate()`: filter `$bkuEntries` memakai rentang tanggal dari `LaporanTahapDateResolver` (bila `is_empty`, koleksi kosong).
   - Untuk `sisa_kas_tunai` & `sisa_dana_di_bank`: bila `usesDynamicTahapDateCutoff($this->variant)` aktif, hitung memakai `hitungSaldoTunaiSampaiTanggal(..., $endDate, inclusive: true)` dan `hitungSaldoBankSampaiTanggal(..., $endDate, inclusive: true)` (atau `0` jika Tahap 2 `is_empty`). Untuk varian lain, pertahankan `hitungSaldo*SebelumBulan($penganggaran->id, $endMonth + 1)`.
3. **[Sp2bController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/Sp2bController.php#L217-L295):**
   - Mode `jenis_periode === 'tahap'`: gunakan `LaporanTahapDateResolver` untuk `$startDate`, `$endDate`, dan `$bkuExpenses`.
   - Untuk `$saldoAwal`: bila `usesDynamicTahapDateCutoff($this->variant)` aktif:
     - `tahap == '1'`: `$saldoAwal = 0` (karena BOSDA mulai 1 Jan tanpa `saldo_awal` carryover).
     - `tahap == '2'`: bila `is_empty`, `$saldoAwal = 0`; bila Tahap 2 ada, hitung saldo sebelum `$startDate` memakai `hitungSaldoTunaiSampaiTanggal(..., $startDate, inclusive: false) + hitungSaldoBankSampaiTanggal(..., $startDate, inclusive: false)`.
   - Untuk `LphController` dan `Sp2bController` cetakan (`generatePdf` / `semester_text`): teks deskripsi periode pada model/PDF tetap memakai label yang ada (`'1'`/`'2'`, atau bila `usesDynamicTahapDateCutoff` bisa meneruskan teks periode aktual bila dibutuhkan tanpa mengubah struktur kolom DB).
4. **[LphController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/LphController.php#L94-L231):**
   - **Realisasi BKU (`$bkuEntries`) & Sisa Dana Tahap 1 (`$sisaDanaSem1`):** gunakan rentang tanggal dari `LaporanTahapDateResolver` untuk `$semester == '1'` dan `$semester == '2'` sehingga jika Tahap 1 cair Agustus dan dibelanjakan sebelum Tahap 2 masuk, belanja tersebut masuk ke realisasi LPH Tahap 1 dan mengurangi sisa dana yang dibawa ke Tahap 2.
   - **Anggaran RKAS (`$rkasItems`):** saat `usesDynamicTahapDateCutoff($this->variant)` aktif:
     - Selalu query `$this->Rkas` (`bosda_rkas`).
     - Untuk penetapan bulan anggaran pembanding:
       - Bila Tahap 2 belum tercatat (`$cutoffDate === null`): Tahap 1 memuat **seluruh 12 bulan (`Januari`–`Desember`)**; Tahap 2 memuat daftar bulan kosong (anggaran = `0`).
       - Bila Tahap 2 sudah tercatat pada bulan `$m` (`1..12`): Tahap 1 memuat bulan `1 .. ($m - 1)` (jika `$m === 1`, kosong) dan Tahap 2 memuat bulan `$m .. 12`.

---

## 5. Spesifikasi Perubahan Frontend (Desktop & Mobile)

### 5.1 [Penganggaran/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Index.tsx)
- Tambahkan prop `supports_rkas_perubahan?: boolean` (default `true` bila tidak dikirim).
- Pada baris `FilterBar` ([baris 911–920](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Index.tsx#L911-L920)), hanya render badge `<StatusBadge tone="warning">Perubahan {jumlahPerubahan}</StatusBadge>` jika `supports_rkas_perubahan` bernilai `true`.
- Seluruh tombol/tab `BOS Daerah`, modal buat/edit penganggaran, dan blok salin penanggung jawab tetap dipertahankan.

### 5.2 [Penganggaran/Rkas/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Index.tsx)
- Perbarui tipe `Props['anggaran']` untuk menerima:
  - `supports_rkas_perubahan?: boolean`
  - `enforces_half_year_split?: boolean`
  - `sisa_pagu_total?: string`
  - `tahap_1` & `tahap_2` dengan tambahan optional `total?: string; total_raw?: number`.
- **`showPerubahanAction` ([baris 878–881](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Index.tsx#L878-L881)):**
  - Ubah menjadi `Boolean(anggaran.supports_rkas_perubahan ?? (variant === 'reguler' || variant === 'kinerja')) && (hasPenganggaranWrite || anggaran.has_perubahan)`.
  - Hasil: tombol "RKAS Perubahan" tidak muncul pada `bosda` (dan tetap tersembunyi untuk `silpa` / `kinerja_silpa`).
- **`showCopyPreviousYear` & Modal Konfirmasi Salin ([baris 871–876](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Index.tsx#L871-L876) & [baris 2054–2092](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Index.tsx#L2054-L2092)):**
  - Tetap aktif untuk `bosda` ketika `items.length === 0`.
  - Sesuaikan judul & kalimat modal konfirmasi: jika `anggaran.supports_rkas_perubahan === false` (`bosda`), tampilkan *"Salin RKAS Tahun Lalu"* dan *"Apakah Anda yakin ingin menyalin SEMUA data RKAS Tahun {previous_year} ke Tahun Anggaran {current_year}?"* (alih-alih menyebut "RKAS Perubahan").
- Teruskan `enforcesHalfYearSplit={anggaran.enforces_half_year_split ?? variant !== 'bosda'}` dan `sisaPaguTotal={anggaran.sisa_pagu_total}` ke `<RkasCompactBudgetStrip />`.

### 5.3 [RkasCompactBudgetStrip.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Components/Rkas/RkasCompactBudgetStrip.tsx)
- Tambahkan prop opsional:
  - `enforcesHalfYearSplit?: boolean` (default `true`)
  - `sisaPaguTotal?: string`
  - `paguTotalRaw?: number`
- Saat `enforcesHalfYearSplit === true` (4 varian BOSP): perilaku dan tampilan **identik 100%** seperti sekarang (`Tahap 1 (Jan–Jun)`, `Tahap 2 (Jul–Des)`, `Sisa` terhadap 50% dengan bar `persen * 2`).
- Saat `enforcesHalfYearSplit === false` (`bosda`):
  - **Kolom 1:** `Pagu BOSDA {tahun}` + nominal `Rp {paguTotal}`.
  - **Kolom 2 & 3:** `Semester 1 (Jan–Jun)` dan `Semester 2 (Jul–Des)` menampilkan nominal teranggarkan (`Rp {tahap.total}`) dan badge `%` terhadap total pagu tahunan secara informatif (progress bar berskala 0–100% terhadap pagu total, **tanpa** label `Sisa` 50% dan **tanpa** peringatan merah >50%).
  - **Kolom 4:** `Dianggarkan` (`formatRupiahId(dianggarkanTotal)`) + baris kecil `Sisa Pagu: Rp {sisaPaguTotal}` (tampil merah hanya jika `dianggarkanTotal > paguTotalRaw`).

### 5.4 [Penganggaran/RkasPerubahan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/RkasPerubahan/Index.tsx)
- **Tidak ada perubahan struktural** — halaman ini khusus untuk varian yang mendukung RKAS Perubahan (`reguler` & `kinerja`).

### 5.5 [Penatausahaan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penatausahaan/Index.tsx) & [MobilePenatausahaanIndexView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Components/Mobile/MobilePenatausahaanIndexView.tsx)
- **Kuncian Juli–Desember:** Karena backend menyetel `has_tahap_2 = true` untuk varian dengan `!requiresTahap2ForSemester2` (`bosda`), baik desktop maupun mobile tidak lagi menginterupsi klik bulan Juli–Desember dengan modal *"Isi Penerimaan Dana Tahap 2 Terlebih Dahulu"*.
- **Akurasi Badge Status Tahap 2 di Mobile ([MobilePenatausahaanIndexView.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Components/Mobile/MobilePenatausahaanIndexView.tsx#L488-L511)):**
  - Gunakan `const isTahap2ActuallyRecorded = activeItem?.has_tahap_2_record ?? activeItem?.has_tahap_2;` untuk badge status cair (`T2 Aktif` / `Tahap 2 terbuka` vs `Menunggu Tahap 2`) agar tetap mencerminkan status riil pencairan dana Tahap 2 di card ringkasan mobile tanpa memblokir akses bulan Juli–Desember.
- **Modal Penerimaan Dana:** Karena `sumberDanaTahap1` bernilai `null` untuk `bosda`, blok *Panel 2: Saldo Awal / SiLPA (Khusus Tahap 1)* di [Penatausahaan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penatausahaan/Index.tsx#L991) otomatis tidak dirender.

---

## 6. Rencana Pengujian & Quality Gates

Perbarui [BosdaVariantTest.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/tests/Feature/BosdaVariantTest.php) dan tambahkan unit/feature test untuk `LaporanTahapDateResolver` dengan cakupan skenario berikut:

1. **Verifikasi `VariantConfig` & Kapabilitas BOSDA:**
   - `supportsRkasPerubahan('bosda') === false`
   - `requiresTahap2ForSemester2('bosda') === false`
   - `enforcesHalfYearSplit('bosda') === false`
   - `usesDynamicTahapDateCutoff('bosda') === true`
   - `sumberDanaTahap1('bosda') === null` dan `isInitialCarryoverStage('bosda', 'BOS Daerah Tahap 1') === false`
   - `uraianDetailRkasFk('bosda', true) === 'bosda_rkas_id'`
   - `getModelClass('rkas_perubahan', 'bosda') === null`
2. **Tanpa SiLPA / `saldo_awal` Carryover:**
   - Kirim `saldo_awal` dan `tanggal_saldo_awal` saat `POST /bosda/penerimaan-dana` untuk `BOS Daerah Tahap 1` → tersimpan dengan `saldo_awal = null` dan `tanggal_saldo_awal = null`.
   - Kalkulasi `BukuKasService::hitungTotalDanaTersedia()` tidak menambahkan `saldo_awal`.
3. **Tanpa RKAS Perubahan:**
   - Akses `GET /bosda/rkas-perubahan/{id}` mengembalikan `404`; akses endpoint JSON `check-arkas` / `pull-arkas` pada `rkas-perubahan` mengembalikan `422`.
   - `GET /bosda/penganggaran` mengirim `supports_rkas_perubahan = false` dan tidak memunculkan item `perubahan`.
   - `POST /bosda/rkas/check-previous-perubahan` & `copy-previous-perubahan` pada BOSDA menyalin data dari `bosda_rkas` tahun sebelumnya.
4. **Tahap 1 Cair Agustus (Tanpa Tahap 2) → BKU Berurutan & Juli–Desember Tidak Diblokir:**
   - Catat `BOS Daerah Tahap 1` dengan `tanggal_terima = '2026-08-10'` (tanpa Tahap 2).
   - Verifikasi `PenatausahaanController::index()` mengirim `has_tahap_2 = true` dan `has_tahap_2_record = false`, sementara status bulan `getBulanStatus()` tetap berurutan dari `Januari`.
   - Tutup BKU nihil Januari–Juli, lalu lakukan belanja BKU di Agustus (`2026-08-20`) memakai item `bosda_rkas` yang dianggarkan di bulan Februari maupun Agustus → berhasil tersimpan dan `bosda_buku_kas_umum_uraian_details.bosda_rkas_id` terisi (bukan `bosda_rkas_perubahan_id`).
5. **Laporan Dinamis (`SPMTH`, `SPTJ`, `SP2B`, `LPH`) Berbasis Cutoff `tanggal_terima` Tahap 2:**
   - Skenario A (hanya Tahap 1 cair `2026-08-10`, belanja di `2026-08-20` Rp 1.000.000): `calculate` Tahap 1 pada `SPMTH`, `SPTJ`, `SP2B`, `LPH` menghitung realisasi Rp 1.000.000 (tidak nol meskipun transaksi berada di bulan Agustus); Tahap 2 bernilai `0`.
   - Skenario B (Tahap 2 cair `2026-11-10`, belanja kedua di `2026-11-20` Rp 500.000): `calculate` Tahap 1 menghitung realisasi s.d. `2026-11-09` (Rp 1.000.000) beserta sisa kas per `2026-11-09` pada `SPTJ` tanpa tercampur penerimaan Tahap 2 `2026-11-10`; `calculate` Tahap 2 menghitung realisasi `2026-11-10` s.d. `2026-12-31` (Rp 500.000) dan saldo awal sebelum `2026-11-10` pada `SP2B`.
6. **Quality Gates Wajib Saat Implementasi:**
   - `composer test` (seluruh PHPUnit suite lulus 100%, memastikan 4 varian BOSP lain tidak regresi).
   - `vendor/bin/pint --test` (format PHP bersih).
   - `npm run build` (`tsc && vite build` nol error TypeScript).
