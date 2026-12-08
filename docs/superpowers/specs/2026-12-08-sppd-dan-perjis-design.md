# Spesifikasi Desain Fitur SPPD & Perjis (SPPD dan Kwitansi Perjalanan Dinas)

- **Tanggal:** 2026-12-08
- **Status:** Disetujui (siap implementasi)
- **Ruang Lingkup:** Modul **SPPD & Perjis** pada grup sidebar **Fitur Pelengkap** (setelah SPK), mencakup **5 varian anggaran** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), **2 sub-tab** (`SPPD` & `Kwitansi Perjis`), perhitungan biaya otomatis, cetak PDF bawaan 2 halaman per paket (DomPDF), serta **Custom Template Word (`.docx`)** berbasis `SpjDocxTemplateEngine`.

---

## 1. Latar Belakang & Tujuan

Sekolah membutuhkan pengelolaan dokumen perjalanan dinas yang terstruktur dari penerbitan surat perintah hingga pertanggungjawaban biayanya:
1. **SPPD (Surat Perintah Perjalanan Dinas)** — mencakup formulir utama Poin 1–10 (Halaman 1) beserta daftar pengikut dan Lembar Visum Berangkat/Tiba Poin I–VII (Halaman 2).
2. **Kwitansi Perjis (Perjalanan Dinas)** — mencakup Rincian Biaya Perjalanan Dinas yang dikelompokkan per kategori (Halaman 1) dan Kwitansi pembayaran dengan kode anggaran dan 3 kolom tanda tangan (Halaman 2), di mana seluruh perhitungan lama dinas, subtotal baris, total per kategori, grand total, dan terbilang dihitung **otomatis oleh sistem** sehingga Halaman 1 dan Halaman 2 selalu sinkron.
3. **Kustomisasi Format Word (`.docx`)** — setiap sekolah/daerah sering memakai tata letak atau kop surat dinas yang berbeda, sehingga pengguna dapat mengunggah template `.docx` kustom untuk **SPPD** maupun **Kwitansi Perjis**, lengkap dengan placeholder `${variabel}`, baris tabel dinamis (`cloneRow`), placeholder gambar (`${kop_surat}`, `${logo_sekolah}`, `${logo_daerah}`), serta isian form manual untuk tag kustom.

---

## 2. Keputusan Arsitektur & Relasi Inti

1. **Pola Database 2 Tabel Terpadu Berkolom `variant` (Mengikuti Pola `RekeningKoran`):**
   - Menggunakan 2 tabel utama (`sppds` dan `kwitansi_perjis`) dengan kolom `variant`, `tahun_anggaran`, dan `sekolah_id`, bukan memecah menjadi 10 tabel paralel.
   - Alasan: relasi BKU bersifat opsional & non-1:1 (1 transaksi BKU dapat digunakan oleh beberapa peserta/kwitansi), relasi `kwitansi_perjis.sppd_id -> sppds.id` memakai foreign key SQL langsung (`nullOnDelete`), serta meminimalkan duplikasi migrasi/model.
2. **Keterkaitan Opsional ke Transaksi BKU:**
   - Baik `sppds` maupun `kwitansi_perjis` memiliki `buku_kas_umum_id` (`unsignedBigInteger`, nullable, **tidak unique**).
   - Pengguna dapat memilih transaksi BKU (pada varian & tahun anggaran aktif) untuk autofill kode sub kegiatan, kode rekening, nomor bukti, tanggal transaksi, dan uraian, atau mengisinya secara manual tanpa terhubung ke BKU.
   - Resolusi model `penganggaran` dan `bku` tetap dilakukan lewat `VariantConfig::getModelClass(..., $variant)` dan dijaga dengan scope `variant`.
3. **Keterkaitan Fleksibel SPPD ↔ Kwitansi Perjis:**
   - Relasi `kwitansi_perjis.sppd_id` bersifat nullable (`1 SPPD -> banyak Kwitansi Perjis`).
   - Pengguna dapat membuat Kwitansi Perjis langsung dari baris SPPD (otomatis mengisi data SPPD & memilih peserta dari Pegawai Utama atau Pengikut), memilih SPPD dari dropdown di form Kwitansi Perjis, maupun membuat Kwitansi Perjis secara mandiri tanpa SPPD.
4. **Reuse Infrastruktur Custom Word (`.docx`) & PDF Existing:**
   - Menambahkan `SpjTemplate::TYPE_SPPD` (`'sppd'`) dan `SpjTemplate::TYPE_KWITANSI_PERJIS` (`'kwitansi_perjis'`) ke sistem `SpjTemplate` + `SpjTemplateService` + `SpjDocxTemplateEngine` + `HandlesSpjCustomTemplates` (template disimpan global lintas 5 varian, terisolasi per `document_type`).

---

## 3. Skema Database

### 3.1 Tabel `sppds` (`App\Models\Sppd`)

| Kelompok | Kolom | Tipe | Keterangan |
| :--- | :--- | :--- | :--- |
| **Varian & Relasi** | `id` | `bigIncrements` | Primary key |
| | `variant` | `string(32)` | `reguler \| kinerja \| silpa \| kinerja_silpa \| bosda` |
| | `tahun_anggaran` | `unsignedSmallInteger` | Tahun anggaran aktif |
| | `sekolah_id` | `foreignId` nullable | FK → `sekolahs.id` (`nullOnDelete`) |
| | `penganggaran_id` | `unsignedBigInteger` nullable | Referensi logis ke `*_penganggarans.id` sesuai `variant` |
| | `buku_kas_umum_id` | `unsignedBigInteger` nullable | Referensi **opsional** ke `*_buku_kas_umums.id` sesuai `variant` |
| **Header Surat** | `lembar_ke` | `string(60)` nullable | Field `Lembar ke` |
| | `kode_no` | `string(100)` nullable | Field `Kode No.` |
| | `nomor_sppd` | `string(120)` | Nomor SPPD (mis. `800.1.11.1/749/Disdikbud`) |
| **Poin 1 (PPK)** | `ppk_jabatan` | `string(160)` | Default `'Pejabat Pembuat Komitmen (PPK)'` (dapat diubah ke KPA / Kepala Sekolah) |
| | `ppk_nama` | `string(160)` | Autofill dari `penganggaran->kepala_sekolah` |
| | `ppk_nip` | `string(60)` nullable | Autofill dari `penganggaran->nip_kepala_sekolah` |
| **Poin 2–3 (Pegawai)** | `pegawai_nama` | `string(160)` | Nama lengkap & gelar pegawai (autofill dari `RefPtk` atau manual) |
| | `pegawai_nip` | `string(60)` nullable | NIP / NUPTK / NIY pegawai |
| | `pegawai_pangkat_golongan` | `string(120)` nullable | Mis. `Pembina / IV.a` atau `-` |
| | `pegawai_jabatan` | `string(160)` nullable | Jabatan / Instansi pegawai |
| | `tingkat_biaya` | `string(60)` nullable | Mis. `Tingkat A / B / C` atau `B` |
| **Poin 4–7 (Tugas)** | `maksud_perjalanan` | `text` | Uraian maksud/tujuan perjalanan dinas |
| | `alat_angkutan` | `string(160)` nullable | Mis. `Angkutan Udara / Darat / Laut / Kendaraan Dinas` |
| | `tempat_berangkat` | `string(160)` | Autofill `sekolah->kabupaten_kota` |
| | `tempat_tujuan` | `string(255)` | Kota / instansi tujuan perjalanan dinas |
| | `tanggal_berangkat` | `date` | Tanggal keberangkatan |
| | `tanggal_kembali` | `date` | Tanggal harus kembali / selesai tugas |
| | `lama_perjalanan` | `unsignedSmallInteger` | Dihitung otomatis `(tanggal_kembali - tanggal_berangkat) + 1` hari (dapat disesuaikan manual) |
| **Poin 8 (Pengikut)** | `pengikut` | `json` nullable | Array objek: `[{"nama": string, "tanggal_lahir": string\|null, "keterangan": string\|null}]` |
| **Poin 9–10** | `instansi_pembebanan` | `string(200)` nullable | Instansi pembebanan anggaran (autofill `sekolah->nama_sekolah`) |
| | `akun_mak` | `string(160)` nullable | Akun / MAK (autofill kode kegiatan & rekening jika pilih BKU) |
| | `keterangan_lain` | `text` nullable | Nomor & tanggal Surat Tugas / DPA / catatan lain |
| **Penutup & Visum (Hal. 2)** | `dikeluarkan_di` | `string(120)` nullable | Kota tempat surat dikeluarkan |
| | `tanggal_dikeluarkan` | `date` nullable | Tanggal SPPD diterbitkan |
| | `visum_berangkat_jabatan` | `string(160)` nullable | Jabatan penandatangan Blok I Hal. 2 (default `Kepala / Atasan Langsung`) |
| | `visum_berangkat_nama` | `string(160)` nullable | Nama penandatangan Blok I Hal. 2 |
| | `visum_berangkat_nip` | `string(60)` nullable | NIP penandatangan Blok I Hal. 2 |
| | `catatan_lain_visum` | `text` nullable | Isian Blok VI (`Catatan Lain-Lain`) |
| | `perhatian_visum` | `text` nullable | Isian Blok VII (`PERHATIAN`, default teks regulasi standar) |
| **Ekstensi & Audit** | `custom_variables` | `json` nullable | Nilai isian form manual untuk tag kustom template Word |
| | `created_by` | `foreignId` nullable | FK → `users.id` (`nullOnDelete`) |
| | `timestamps` | `timestamps` | `created_at`, `updated_at` |

**Indeks tabel `sppds`:**
- `(variant, tahun_anggaran)`
- `(variant, buku_kas_umum_id)`
- `(variant, tanggal_berangkat)`

---

### 3.2 Tabel `kwitansi_perjis` (`App\Models\KwitansiPerjis`)

| Kelompok | Kolom | Tipe | Keterangan |
| :--- | :--- | :--- | :--- |
| **Varian & Relasi** | `id` | `bigIncrements` | Primary key |
| | `variant` | `string(32)` | `reguler \| kinerja \| silpa \| kinerja_silpa \| bosda` |
| | `tahun_anggaran` | `unsignedSmallInteger` | Tahun anggaran aktif |
| | `sekolah_id` | `foreignId` nullable | FK → `sekolahs.id` (`nullOnDelete`) |
| | `penganggaran_id` | `unsignedBigInteger` nullable | Referensi logis ke `*_penganggarans.id` sesuai `variant` |
| | `buku_kas_umum_id` | `unsignedBigInteger` nullable | Referensi **opsional** ke `*_buku_kas_umums.id` sesuai `variant` |
| | `sppd_id` | `foreignId` nullable | FK → `sppds.id` (`nullOnDelete`), mendukung banyak Kwitansi Perjis per 1 SPPD |
| **Header & Anggaran** | `nomor_rincian` | `string(120)` | Nomor perincian / SPPD (autofill dari `sppd->nomor_sppd` bila terhubung) |
| | `kode_sub_kegiatan` | `string(100)` nullable | Kode sub kegiatan (autofill dari BKU bila terhubung) |
| | `kode_rekening` | `string(100)` nullable | Kode rekening belanja (autofill dari BKU bila terhubung) |
| | `no_bukti` | `string(100)` nullable | Nomor bukti BKU (autofill `bku->id_transaksi` bila terhubung) |
| | `terima_dari` | `string(255)` | Sumber pembayar pada Kwitansi Hal. 2 (mis. `Pengguna Anggaran Dinas Pendidikan...` atau `Bendahara BOSP ...`) |
| **Peserta & Tugas** | `peserta_nama` | `string(160)` | Nama penerima/peserta (pegawai utama, pengikut dari SPPD, `RefPtk`, atau manual) |
| | `peserta_nip` | `string(60)` nullable | NIP / NUPTK / NIY peserta |
| | `peserta_jabatan` | `string(160)` nullable | Jabatan peserta |
| | `peserta_pangkat_golongan` | `string(120)` nullable | Pangkat / Golongan (default `-` untuk non-PNS) |
| | `tempat_tujuan` | `string(255)` | Tempat tujuan tugas lengkap (Hal. 1 Rincian Biaya) |
| | `tujuan_singkat` | `string(160)` nullable | Nama kota tujuan singkat untuk Hal. 2 Kwitansi (mis. `Batam`) |
| | `maksud_perjalanan` | `text` nullable | Uraian kegiatan untuk bagian `Dalam rangka ...` di Hal. 2 |
| | `tanggal_berangkat` | `date` | Tanggal mulai tugas |
| | `tanggal_kembali` | `date` | Tanggal selesai tugas |
| | `lama_dinas` | `unsignedSmallInteger` | Dihitung otomatis oleh server `(tanggal_kembali - tanggal_berangkat) + 1` |
| | `tingkat_perjalanan` | `string(60)` nullable | Mis. `B` |
| | `uraian_keperluan_override` | `text` nullable | Teks custom opsional untuk menimpa susunan otomatis blok `Untuk keperluan` |
| **Rincian Biaya Otomatis** | `rincian_biaya` | `json` | Array item: `[{"kategori": "uang_harian\|transportasi\|penginapan\|lainnya", "uraian": string, "qty": number, "satuan": string\|null, "tarif": number, "subtotal": number}]` |
| | `total_uang_harian` | `decimal(15,2)` | Hasil hitung otomatis kategori `uang_harian` |
| | `total_transportasi` | `decimal(15,2)` | Hasil hitung otomatis kategori `transportasi` |
| | `total_penginapan` | `decimal(15,2)` | Hasil hitung otomatis kategori `penginapan` |
| | `total_lainnya` | `decimal(15,2)` | Hasil hitung otomatis kategori `lainnya` |
| | `jumlah_biaya` | `decimal(15,2)` | Grand total hasil hitung otomatis (**single source of truth** Hal. 1 & Hal. 2) |
| | `terbilang` | `string(500)` | Teks terbilang Bahasa Indonesia otomatis dari `jumlah_biaya` |
| **Penandatangan (3 Kolom)** | `tanggal_kwitansi` | `date` nullable | Tanggal pembayaran/penerimaan |
| | `kpa_jabatan` | `string(160)` nullable | Kolom kiri (default `Kuasa Pengguna Anggaran`) |
| | `kpa_nama` | `string(160)` nullable | Nama KPA / Kepala Sekolah |
| | `kpa_nip` | `string(60)` nullable | NIP KPA / Kepala Sekolah |
| | `bendahara_jabatan` | `string(160)` nullable | Kolom tengah (default `Bendahara Pengeluaran Pembantu` / `Bendahara`) |
| | `bendahara_nama` | `string(160)` nullable | Nama Bendahara |
| | `bendahara_nip` | `string(60)` nullable | NIP Bendahara |
| | `penerima_jabatan` | `string(160)` nullable | Kolom kanan (default `Peserta Perjalanan Dinas`) |
| **Ekstensi & Audit** | `custom_variables` | `json` nullable | Nilai isian form manual untuk tag kustom template Word |
| | `created_by` | `foreignId` nullable | FK → `users.id` (`nullOnDelete`) |
| | `timestamps` | `timestamps` | `created_at`, `updated_at` |

**Indeks tabel `kwitansi_perjis`:**
- `(variant, tahun_anggaran)`
- `(variant, buku_kas_umum_id)`
- `(sppd_id)`
- `(variant, tanggal_kwitansi)`

---

## 4. Arsitektur Backend & Engine Perhitungan Otomatis

### 4.1 Model & Controller
- **Models (`app/Models/Sppd.php`, `app/Models/KwitansiPerjis.php`):**
  - Casts array untuk `pengikut`, `rincian_biaya`, `custom_variables`; casts float untuk `total_*` dan `jumlah_biaya`; casts date untuk tanggal-tanggal tugas/surat.
  - Scope `scopeForVariant(Builder $query, string $variant)` untuk isolasi 5 varian.
  - Relasi Eloquent `Sppd::kwitansiPerjis()`, `KwitansiPerjis::sppd()`, serta `sekolah()` & `creator()`.
  - Helper `resolvePenganggaran()` dan `resolveBukuKasUmum()` menggunakan `VariantConfig::getModelClass('penganggaran'|'bku', $this->variant)`.
- **Controllers:**
  - `App\Http\Controllers\SppdPerjisController`: merender halaman Inertia `FiturPelengkap/SppdPerjis/Index` via `renderVariant()` serta menyediakan endpoint lookup bersama (`tahun`, `bku-options`, `ptk-options`, `defaults`).
  - `App\Http\Controllers\SppdController`: CRUD SPPD (`search`, `store`, `update`, `destroy`), cetak & preview PDF standar, Download All PDF/custom, dan ekspor Custom Template Word via trait `HandlesSpjCustomTemplates`.
  - `App\Http\Controllers\KwitansiPerjisController`: CRUD Kwitansi Perjis (`search`, `sppd-options`, `store`, `update`, `destroy`), cetak & preview PDF standar, Download All PDF/custom, dan ekspor Custom Template Word via trait `HandlesSpjCustomTemplates`.

### 4.2 `App\Services\PerjisCalculatorService`
Perhitungan berjalan real-time di React untuk pratinjau cepat, dan **wajib dihitung ulang di server** setiap `store()` / `update()` untuk menjamin integritas angka:
1. **Perhitungan Lama Dinas & Qty Default:**
   - `lama_dinas = Carbon::parse($tanggalBerangkat)->diffInDays(Carbon::parse($tanggalKembali)) + 1` (minimal `1` hari; validasi `tanggal_kembali >= tanggal_berangkat`).
   - Pada form baru (frontend):
     - Baris default `uang_harian` otomatis memakai `qty = lama_dinas`.
     - Baris default `penginapan` otomatis memakai `qty = max(0, lama_dinas - 1)` malam (0 malam bila perjalanan pulang-pergi 1 hari).
     - Pengguna bebas mengubah qty, menambah banyak baris transportasi (misal tiket berangkat & pulang), atau menambah baris kategori `lainnya`.
2. **Kalkulasi Item, Kategori, Grand Total & Terbilang:**
   - Setiap item dinormalisasi: `qty >= 0`, `tarif >= 0`, `subtotal = round($qty * $tarif, 2)`.
   - Total per kategori dijumlahkan dari item yang cocok: `total_uang_harian`, `total_transportasi`, `total_penginapan`, `total_lainnya`.
   - `jumlah_biaya = round($totalUangHarian + $totalTransportasi + $totalPenginapan + $totalLainnya, 2)`.
   - `terbilang` di-generate otomatis dalam Bahasa Indonesia (contoh: `Tujuh Juta Delapan Ratus Ribu Rupiah`) dan dipakai oleh Halaman 1 (Rincian Biaya) maupun Halaman 2 (Kwitansi) dari sumber tunggal.
3. **Auto-Compose `untuk_keperluan` (Hal. 2 Kwitansi):**
   - Jika `uraian_keperluan_override` kosong, sistem menyusun teks otomatis:
     `Biaya Perjalanan Dinas ke {tujuan_singkat ?: tempat_tujuan} an. {peserta_nama} ({peserta_jabatan}) Dalam rangka {maksud_perjalanan} Sesuai dengan perincian Nomor: {nomor_rincian}`.
4. **Deteksi Selisih terhadap BKU (Non-Blocking Warning):**
   - Jika `buku_kas_umum_id` terisi, service menghitung total akumulasi `jumlah_biaya` seluruh `KwitansiPerjis` yang terhubung ke BKU tersebut pada varian aktif dan membandingkannya dengan `bku->total_transaksi_kotor`.
   - Jika total akumulasi berbeda atau melebihi nilai BKU, API & tabel mengembalikan metadata status/warning non-blocking (tidak memblokir simpan karena input beberapa peserta sering bertahap).

---

## 5. Format PDF Bawaan (Blade + DomPDF)

Mengikuti pengaturan ukuran kertas, margin, dan ukuran font melalui `App\Support\PdfPaperHelper` dan `ModalPrintSettings.tsx` (mendukung F4, A4, Legal, Letter):

### 5.1 SPPD (`resources/views/pelengkap/sppd_pdf.blade.php` — 2 Halaman per Dokumen)
- **Halaman 1 (Formulir SPPD):**
  - Kop surat standar SIKAS (`docKey: 'pelengkap_sppd'`).
  - Blok kanan atas: `Lembar ke`, `Kode No.`, `Nomor`.
  - Judul terpusat: `SURAT PERINTAH PERJALANAN DINAS (SPPD)`.
  - Tabel bernomor `1` s.d. `10`:
    1. Pejabat Pembuat Komitmen (PPK) + NIP.
    2. Nama / NIP Pegawai yang melaksanakan perjalanan dinas.
    3. a. Pangkat dan Golongan, b. Jabatan / Instansi, c. Tingkat Biaya Perjalanan Dinas.
    4. Maksud Perjalanan Dinas.
    5. Alat angkutan yang dipergunakan.
    6. a. Tempat berangkat, b. Tempat tujuan.
    7. a. Lamanya Perjalanan Dinas (`X (terbilang) hari`), b. Tanggal berangkat, c. Tanggal harus kembali / tiba di tempat baru.
    8. Pengikut (sub-tabel 3 kolom: Nama, Tanggal Lahir, Keterangan; menampilkan `-` jika kosong).
    9. Pembebanan Anggaran (a. Instansi, b. Akun / Mata Anggaran Kegiatan).
    10. Keterangan lain-lain.
  - Catatan `*) Coret yang tidak perlu`, blok `Dikeluarkan di` & `Tanggal`, dan tanda tangan Pejabat Pembuat Komitmen.
- **Halaman 2 (Lembar Visum Perjalanan Dinas):**
  - Tabel visum 2 kolom simetris:
    - **Blok I** (kolom kanan atas): Berangkat dari, Ke, Pada Tanggal, Kepala / Atasan Langsung + Nama + NIP (terisi otomatis dari data SPPD).
    - **Blok II, III, IV**: Tiba di / Berangkat dari kosong bertitik-titik siap tanda tangan & stempel basah instansi tujuan.
    - **Blok V**: Kiri (`Tiba di [Tempat Kedudukan]`, `Pada Tanggal`, `Pejabat Pembuat Komitmen`) & Kanan (`Telah diperiksa...`, `Pejabat Pembuat Komitmen`).
    - **Blok VI**: `Catatan Lain-Lain`.
    - **Blok VII**: `PERHATIAN` (tanggung jawab PPK, pegawai, pejabat pengesah, dan bendahara sesuai peraturan keuangan negara).

### 5.2 Kwitansi Perjis (`resources/views/pelengkap/kwitansi_perjis_pdf.blade.php` — 2 Halaman per Dokumen)
- **Halaman 1 (Rincian Biaya Perjalanan Dinas):**
  - Bingkai judul `RINCIAN BIAYA PERJALANAN DINAS` + `Nomor : {nomor_rincian}`.
  - Tabel informasi peserta & tugas: Nama Pejabat yang Ditugaskan, Jabatan, Pangkat / Gol., Tempat Tujuan Tugas, Tanggal Tugas (`DD s.d DD Bulan YYYY`), Lama Dinas (`X hari`), Tingkat Perjalanan Dinas.
  - Daftar rincian berkelompok otomatis:
    - `a. Uang Harian Perjalanan Dinas` (baris qty × Rp tarif = Rp subtotal)
    - `b. Biaya Transportasi` (baris rute/tiket: qty × Rp tarif = Rp subtotal)
    - `c. Biaya Penginapan` (baris qty × Rp tarif = Rp subtotal)
    - `d. Biaya Lainnya` (ditampilkan bila terdapat item kategori `lainnya`)
  - Baris `JUMLAH BIAYA = Rp {jumlah_biaya}` dan `Terbilang : {terbilang}`.
  - Tabel tanda tangan 3 kolom: Kiri (Mengetahui/Menyetujui KPA), Tengah (Bendahara Pengeluaran Pembantu), Kanan (Penerima / Peserta Perjalanan Dinas).
- **Halaman 2 (Kwitansi):**
  - Kop surat standar SIKAS (`docKey: 'pelengkap_kwitansi_perjis'`).
  - Judul `KWITANSI`.
  - Blok metadata anggaran: `Tahun Anggaran`, `Kode Sub Kegiatan`, `Kode Rekening`, `No. Bukti`.
  - Blok pembayaran: `Terima dari`, `Uang sejumlah` (`Rp {jumlah_biaya},- {terbilang}`), `Untuk keperluan`.
  - Tabel tanda tangan 3 kolom identik dengan Halaman 1 (tanggal, jabatan, nama, NIP).

---

## 6. Custom Template Word (`.docx`)

Memperluas `App\Models\SpjTemplate` dan `App\Services\SpjTemplateService` (mewarisi `SpjDocxTemplateEngine`) dengan 2 tipe baru:
- `SpjTemplate::TYPE_SPPD = 'sppd'`
- `SpjTemplate::TYPE_KWITANSI_PERJIS = 'kwitansi_perjis'`

Kedua tipe dimasukkan ke `SpjTemplate::TYPES` dan `SpjTemplate::CUSTOM_FORM_TYPES` sehingga mendukung:
- Validasi keamanan arsip `.docx` (tolak `.docm` & `vbaProject.bin`, batas entri ZIP, anti-XXE `LIBXML_NONET`).
- Placeholder gambar `${kop_surat}` (auto-fit margin + `kop_border`), `${logo_sekolah}`, `${logo_daerah}`.
- Variabel form manual (`detected_variables.unrecognized` disimpan ke kolom JSON `custom_variables`).
- Preview PDF di modal & ekspor PDF via LibreOffice, unduh `.docx` terisi, starter `.docx` 2 halaman siap edit, serta **Download All** multipage `.docx`/`.pdf`.

### 6.1 Katalog Variabel `sppd`
- **Sekolah & Anggaran:** `${nama_sekolah}`, `${npsn}`, `${alamat_sekolah}`, `${kabupaten_kota}`, `${provinsi}`, `${tahun_anggaran}`, `${sumber_dana}`, `${lembar_ke}`, `${kode_no}`, `${nomor_sppd}`, `${no_bukti}`.
- **PPK (Poin 1):** `${ppk_jabatan}`, `${ppk_nama}`, `${ppk_nip}`.
- **Pegawai (Poin 2–3):** `${pegawai_nama}`, `${pegawai_nip}`, `${pegawai_pangkat_golongan}`, `${pegawai_jabatan}`, `${tingkat_biaya}`.
- **Perjalanan (Poin 4–7):** `${maksud_perjalanan}`, `${alat_angkutan}`, `${tempat_berangkat}`, `${tempat_tujuan}`, `${lama_perjalanan}`, `${lama_perjalanan_terbilang}`, `${lama_perjalanan_lengkap}`, `${tanggal_berangkat}`, `${tanggal_kembali}`, `${rentang_tanggal}`.
- **Pembebanan & Penutup (Poin 9–10 & Visum):** `${instansi_pembebanan}`, `${akun_mak}`, `${keterangan_lain}`, `${dikeluarkan_di}`, `${tanggal_dikeluarkan}`, `${visum_berangkat_jabatan}`, `${visum_berangkat_nama}`, `${visum_berangkat_nip}`, `${catatan_lain_visum}`, `${perhatian_visum}`.
- **Tabel Pengikut Dinamis (`cloneRow`):**
  - Tag utama: `${pengikut_no}`, `${pengikut_nama}`, `${pengikut_tanggal_lahir}`, `${pengikut_keterangan}`.
  - Alias standar `item_*`: `${item_no}`, `${item_nama}`, `${item_tanggal_lahir}`, `${item_keterangan}` (agar kompatibel dengan konvensi `SpjDocxTemplateEngine`; bila `pengikut` kosong, disisipkan 1 baris `'-'`).

### 6.2 Katalog Variabel `kwitansi_perjis`
- **Sekolah & Anggaran:** `${nama_sekolah}`, `${npsn}`, `${alamat_sekolah}`, `${kabupaten_kota}`, `${tahun_anggaran}`, `${sumber_dana}`, `${kode_sub_kegiatan}`, `${kode_rekening}`, `${no_bukti}`, `${nomor_rincian}`, `${terima_dari}`.
- **Peserta & Tugas:** `${peserta_nama}`, `${peserta_nip}`, `${peserta_jabatan}`, `${peserta_pangkat_golongan}`, `${tempat_tujuan}`, `${tujuan_singkat}`, `${maksud_perjalanan}`, `${tanggal_tugas}`, `${tanggal_berangkat}`, `${tanggal_kembali}`, `${lama_dinas}`, `${lama_dinas_lengkap}`, `${tingkat_perjalanan}`, `${untuk_keperluan}`.
- **Total & Terbilang:** `${total_uang_harian}`, `${total_uang_harian_rupiah}`, `${total_transportasi}`, `${total_transportasi_rupiah}`, `${total_penginapan}`, `${total_penginapan_rupiah}`, `${total_lainnya}`, `${total_lainnya_rupiah}`, `${jumlah_biaya}`, `${jumlah_biaya_rupiah}`, `${terbilang}`, `${terbilang_title}`.
- **Penandatangan:** `${tanggal_kwitansi}`, `${kpa_jabatan}`, `${kpa_nama}`, `${kpa_nip}`, `${bendahara_jabatan}`, `${bendahara_nama}`, `${bendahara_nip}`, `${penerima_jabatan}`.
- **Tabel Biaya Dinamis (`cloneRow`) — Mendukung 2 Gaya Template:**
  1. **Tabel Gabungan (`item_*`):** `${item_no}`, `${item_kategori}`, `${item_uraian}`, `${item_qty}`, `${item_satuan}`, `${item_tarif}`, `${item_tarif_rupiah}`, `${item_subtotal}`, `${item_subtotal_rupiah}`.
  2. **Tabel/Daftar Per Kategori (`uh_*`, `tr_*`, `pg_*`, `ln_*`):**
     - Uang Harian: `${uh_uraian}`, `${uh_qty}`, `${uh_satuan}`, `${uh_tarif}`, `${uh_tarif_rupiah}`, `${uh_subtotal}`, `${uh_subtotal_rupiah}`
     - Transportasi: `${tr_uraian}`, `${tr_qty}`, `${tr_satuan}`, `${tr_tarif}`, `${tr_tarif_rupiah}`, `${tr_subtotal}`, `${tr_subtotal_rupiah}`
     - Penginapan: `${pg_uraian}`, `${pg_qty}`, `${pg_satuan}`, `${pg_tarif}`, `${pg_tarif_rupiah}`, `${pg_subtotal}`, `${pg_subtotal_rupiah}`
     - Lainnya: `${ln_uraian}`, `${ln_qty}`, `${ln_satuan}`, `${ln_tarif}`, `${ln_tarif_rupiah}`, `${ln_subtotal}`, `${ln_subtotal_rupiah}`
     - Implementasi cloning terpisah per grup memakai helper aman di `SpjTemplateService` sehingga pengguna bisa menyusun template Word persis seperti contoh PDF 2.

---

## 7. Struktur UI/UX, Routing, RBAC & Integrasi Ekosistem

### 7.1 Halaman & Komponen Frontend
Lokasi: `resources/js/Pages/FiturPelengkap/SppdPerjis/`

```text
resources/js/Pages/FiturPelengkap/SppdPerjis/
├── Index.tsx                   # Shell halaman: 5 Tab Varian + Switcher 2 Sub-Tab (?tab=sppd|kwitansi)
├── TabSppd.tsx                 # Daftar SPPD, filter tahun/tanggal/cari, SpjTemplateSelector('sppd'), Download All, shortcut "+ Buat Kwitansi"
├── TabKwitansiPerjis.tsx       # Daftar Kwitansi Perjis, ringkasan total biaya, SpjTemplateSelector('kwitansi_perjis'), badge status BKU
├── ModalFormSppd.tsx           # Form SPPD (Header & PPK, Pegawai + lookup Master PTK, Tugas & Tanggal auto-lama, Pengikut dinamis, Pembebanan/Visum, custom_variables)
├── ModalFormKwitansiPerjis.tsx # Form Perjis (Tarik dari SPPD + pilih peserta, link BKU opsional, kalkulator biaya dinamis per kategori, custom_variables)
├── ModalPreview.tsx            # Pratinjau PDF (standar & custom Word via LibreOffice) + tombol Unduh PDF/DOCX
├── ModalPrintSettings.tsx      # Pengaturan kertas (F4/A4/Legal/Letter), margin, & ukuran font PDF standar
├── ModalConfirmDelete.tsx      # Konfirmasi hapus dokumen
└── types.ts                    # Interface TypeScript strict untuk SPPD, Perjis, BKU option, PTK option
```

**Alur Interaksi Utama:**
1. **5 Tab Varian** di bagian atas halaman (`BOSP Reguler`, `BOSP Kinerja`, `SiLPA BOSP Reguler`, `SiLPA BOSP Kinerja`, `BOS Daerah`) menggunakan `useVariantRoute()` untuk berpindah antar rute varian.
2. **2 Sub-Tab** di bawah tab varian (`SPPD` dan `Kwitansi Perjis`) disinkronkan dengan query string `?tab=sppd|kwitansi`.
3. **Alur Cepat SPPD → Kwitansi Perjis:**
   - Setiap baris di `TabSppd` memiliki tombol **"Buat Kwitansi"** yang membuka `ModalFormKwitansiPerjis` terisi otomatis dari SPPD tersebut (jika SPPD memiliki pengikut, tampil pemilih peserta: Pegawai Utama atau salah satu Pengikut).
   - Di `TabKwitansiPerjis`, pengguna dapat menekan **"+ Tambah Kwitansi Perjis"** lalu memilih sumber data: tarik dari SPPD, hubungkan ke BKU, atau isi manual.
4. **Autofill Master PTK:** Pencarian pegawai/peserta pada kedua modal menarik daftar dari `RefPtk` sesuai tahun anggaran (nama, NIP/NUPTK, jenis/jabatan) dan tetap mengizinkan ketik manual untuk peserta eksternal.

### 7.2 Routing
- **Dalam `routes/variant.php`** (terpasang otomatis untuk 5 varian dengan prefix `''`, `'kinerja-'`, `'silpa-'`, `'kinerja-silpa-'`, `'bosda-'`):
  - `GET /sppd-perjis` → `SppdPerjisController@index` (`sppd-perjis.index`)
  - Lookup bersama:
    - `GET /api/sppd-perjis/tahun` (`api.sppd-perjis.tahun`)
    - `GET /api/sppd-perjis/bku-options` (`api.sppd-perjis.bku-options`)
    - `GET /api/sppd-perjis/ptk-options` (`api.sppd-perjis.ptk-options`)
    - `GET /api/sppd-perjis/defaults` (`api.sppd-perjis.defaults`)
  - Endpoint **SPPD**:
    - `GET /api/sppd/search` (`api.sppd.search`)
    - `POST /sppd` (`sppd.store`), `PUT /sppd/{id}` (`sppd.update`), `DELETE /sppd/{id}` (`sppd.destroy`)
    - `GET /sppd/download-all` (`sppd.download-all`)
    - `GET /sppd/download-all-custom/{template}` (`sppd.custom.download-all`)
    - `GET /sppd/{id}/preview` (`sppd.preview`), `GET /sppd/{id}/pdf` (`sppd.pdf`)
    - `GET /sppd/{id}/custom/{template}/preview` (`sppd.custom.preview`)
    - `GET /sppd/{id}/custom/{template}/pdf` (`sppd.custom.pdf`)
    - `GET /sppd/{id}/custom/{template}/docx` (`sppd.custom.docx`)
  - Endpoint **Kwitansi Perjis**:
    - `GET /api/kwitansi-perjis/search` (`api.kwitansi-perjis.search`)
    - `GET /api/kwitansi-perjis/sppd-options` (`api.kwitansi-perjis.sppd-options`)
    - `POST /kwitansi-perjis` (`kwitansi-perjis.store`), `PUT /kwitansi-perjis/{id}` (`kwitansi-perjis.update`), `DELETE /kwitansi-perjis/{id}` (`kwitansi-perjis.destroy`)
    - `GET /kwitansi-perjis/download-all` (`kwitansi-perjis.download-all`)
    - `GET /kwitansi-perjis/download-all-custom/{template}` (`kwitansi-perjis.custom.download-all`)
    - `GET /kwitansi-perjis/{id}/preview` (`kwitansi-perjis.preview`), `GET /kwitansi-perjis/{id}/pdf` (`kwitansi-perjis.pdf`)
    - `GET /kwitansi-perjis/{id}/custom/{template}/preview` (`kwitansi-perjis.custom.preview`)
    - `GET /kwitansi-perjis/{id}/custom/{template}/pdf` (`kwitansi-perjis.custom.pdf`)
    - `GET /kwitansi-perjis/{id}/custom/{template}/docx` (`kwitansi-perjis.custom.docx`)
- **Dalam `routes/web.php`:** Memperluas constraint `{type}` pada grup `api/spj-templates/{type}` agar mengizinkan `sppd` dan `kwitansi_perjis`.

### 7.3 Integrasi Ekosistem SIKAS
1. **Navigasi & Pencarian Fitur:** Menambahkan item **"SPPD & Perjis"** pada grup **Fitur Pelengkap** (tepat setelah SPK) di `Sidebar.tsx`, `resources/js/Utils/featureSearchCatalog.ts`, `MobileAppLauncherSheet.tsx`, dan `MobileTopBar.tsx`.
2. **RBAC (`App\Config\PermissionCatalog`):**
   - Menambahkan modul `'sppd_perjis'` pada grup `Fitur Pelengkap` (`supports_write: true`; default `bendahara = write`, `kepala_sekolah = read`).
   - Memetakan prefix route `sppd-perjis`, `api.sppd-perjis`, `sppd`, `api.sppd`, `kwitansi-perjis`, `api.kwitansi-perjis`, serta `api.spj-templates.*` untuk tipe `sppd` dan `kwitansi_perjis` ke modul `'sppd_perjis'`.
3. **Kop Surat (`App\Models\SekolahProfile` & halaman Pengaturan Kop):** Menambahkan `docKey` `'pelengkap_sppd'` dan `'pelengkap_kwitansi_perjis'` (dipakai oleh PDF standar SPPD & Kwitansi Perjis serta preview Kop Surat).
4. **Cetak SPJ Gabungan (`App\Services\SpjPrintManifestService`):**
   - Memasukkan `sppd` dan `kwitansi_perjis` ke **BAB IV (`bukti_transaksi`)** sesuai `variant`, `tahun`, dan filter bulan/tahap berdasarkan `tanggal_berangkat` (SPPD) / `tanggal_kwitansi` (Perjis).
   - Mendukung pemilihan format standar maupun template Word kustom dari `spj_templates`.

---

## 8. Rencana Pengujian & Verifikasi

1. **`tests/Feature/SppdPerjisCrudAndCalculatorTest.php`:**
   - CRUD SPPD & Kwitansi Perjis serta isolasi data lintas 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
   - Relasi opsional BKU (tanpa BKU, 1 BKU ke banyak Kwitansi Perjis, warning non-blocking selisih nominal BKU).
   - Relasi 1-to-many `Sppd` → `KwitansiPerjis` (tarik data pegawai utama maupun pengikut).
   - Validasi & kalkulasi server-side `PerjisCalculatorService`: auto-hitung `lama_dinas`, `subtotal = qty * tarif`, `total_*`, `jumlah_biaya`, `terbilang`, dan `untuk_keperluan`.
   - RBAC `kepala_sekolah` (read-only: ditolak pada POST/PUT/DELETE dan upload template).
2. **`tests/Feature/SppdPerjisExportAndCustomTemplateTest.php`:**
   - Render PDF standar 2 halaman untuk SPPD dan Kwitansi Perjis (sinkronisasi angka & terbilang antara Hal. 1 dan Hal. 2).
   - CRUD `SpjTemplate` untuk tipe `sppd` dan `kwitansi_perjis` (validasi keamanan `.docx`, tolak `.docm`, isolasi antar `document_type`), starter `.docx`, `cloneRow` pengikut & rincian biaya (gaya gabungan `item_*` dan per-kategori `uh_*`/`tr_*`/`pg_*`/`ln_*`), penyimpanan & rendering `custom_variables`, Download All, serta kemunculan di manifest `CetakSpj`.
3. **Pemeriksaan Build & Gaya Kode:**
   - `composer test`
   - `vendor/bin/pint --test`
   - `npm run build` (`tsc && vite build`)
