# Desain Fitur: Laporan PBD, Laporan RKTS, dan Laporan RKJM Berbasis Profil Dapodik (AI & Template Sistem)

Tanggal: 2026-12-22
Modul: `PBD ARKAS` (`resources/js/Pages/PbdArkas`)

## 1. Tujuan & Ruang Lingkup
Menambahkan kemampuan penyusunan **3 dokumen mandiri** dari **1 sumber data terpadu (*single source of truth*)** per siklus PBD ARKAS:
1. **Laporan PBD Lengkap** (BAB I–VI + opsi centang Lampiran 1–6)
2. **Laporan RKJM Mandiri** (4 Tahun)
3. **Laporan RKTS / RKT Mandiri** (1 Tahun)

Fitur ini mendukung:
- **Upload Excel Profil Sekolah dari Dapodik** (7 sheet: `Profil`, `PTK`, `Peserta Didik`, `Rombongan Belajar`, `Prasarana`, `Sarana`, `Blockgrant`) yang dibaca dan dipairing secara deterministik ke Rapor Pendidikan, RKJP, dan Rancangan ARKAS, termasuk **deteksi anomali validasi otomatis**.
- **Fallback Profil Sekolah SIKAS** apabila Excel Dapodik belum diunggah.
- **Prasyarat wajib**: Rapor Pendidikan, Lembar Kerja RKJP, dan Lembar Kerja ARKAS harus terisi sebelum laporan dapat digenerate atau diekspor.
- **2 Mode Penyusunan Narasi**:
  - **Template Sistem (Instan, offline, 0 token)**
  - **Generate AI Bertahap (4 Seksi)** menggunakan `AiLlmService` yang sudah terkonfigurasi di SIKAS.
- **Editor Terstruktur di Web** per bagian + tombol simpan & regenerate per seksi (AI / Template).
- **Ekspor Ganda Native**: **Word (`.docx`)** via `PhpOffice\PhpWord` dan **PDF (`.pdf`)** via `barryvdh/laravel-dompdf`, lengkap dengan grafik batang horizontal indikator utama.

## 2. Skema Database
Migrasi: `database/migrations/2026_12_22_000004_create_pbd_reports_and_dapodik_columns.php`

### Tambahan kolom pada `pbd_plans`:
- `dapodik_file_path` (nullable string)
- `dapodik_file_original_name` (nullable string)
- `dapodik_downloaded_at` (nullable string 64)
- `dapodik_profile_json` (nullable json)
- `dapodik_uploaded_at` (nullable timestamp)

### Tabel baru `pbd_reports` (1-to-1 dengan `pbd_plans`):
- `pbd_plan_id` (unique FK → `pbd_plans.id`, cascadeOnDelete)
- `generation_mode` (`template` | `ai` | `hybrid`)
- `tahun_rkjm_mulai`, `tahun_rkjm_selesai` (unsignedSmallInteger)
- `tahun_ajaran_label` (nullable string 80)
- `nama_dinas_kabupaten` (nullable string 255)
- `pengawas_nama`, `pengawas_nip` (nullable string)
- `kadis_nama`, `kadis_nip` (nullable string)
- `sections_json` (nullable json) — 4 kunci utama: `intro_analysis`, `rkjm`, `rkt_programs`, `monev_closing`
- `lampiran_config_json` (nullable json) — `lampiran_1`..`lampiran_6` (boolean)
- `ai_generated_sections` (nullable json) — audit seksi yang terakhir digenerate AI
- `generated_at` (nullable timestamp)
- `updated_by` (nullable FK → `users.id`, nullOnDelete)

## 3. Arsitektur Backend
1. `App\Services\Pbd\DapodikProfilExcelParser`: parser fleksibel 7 sheet Excel Dapodik + ringkasan PTK/siswa/rombel/prasarana/sarana/blockgrant + deteksi anomali validasi.
2. `App\Services\Pbd\PbdReportDataPairingService`: penggabung deterministik Dapodik (atau fallback `SekolahProfile`, `Penganggaran`, `RefPtk`) + Rapor Pendidikan + RKJP + ARKAS. Menghitung otomatis:
   - Kesiapan prasyarat (`readiness`)
   - Urutan prioritas indikator & pasangan IRB
   - Kelompok program RKT (`P01..Pn`)
   - Uji Batas Komponen BOS (Buku ≥10%, Sarpras ≤20%, Honor ≤20% negeri / ≤40% swasta)
   - Perkiraan kebutuhan kas bulanan (Jan–Des) & kalender kegiatan 12 bulan
   - Usulan tim monev dari tugas tambahan PTK Dapodik
3. `App\Services\Pbd\PbdReportTemplateBuilder`: pembangun narasi kontekstual deterministik untuk seluruh seksi maupun per seksi.
4. `App\Services\Pbd\PbdReportAiGeneratorService`: generator AI bertahap 4 seksi berbasis `AiLlmService` (JSON valid, terikat fakta hasil pairing, *deep merge* ke struktur template agar selalu lengkap).
5. `App\Services\Pbd\PbdChartImageGenerator`: pembangkit grafik batang horizontal indikator utama (PNG via GD untuk DOCX & PDF, fallback SVG untuk PDF bila GD tidak aktif).
6. `App\Services\Pbd\PbdReportDocxBuilder`: exporter Word (`.docx`) dengan dukungan orientasi campuran Portrait/Landscape, `tblHeader`, `cantSplit`, dan sanitasi karakter kontrol XML.
7. `App\Services\Pbd\PbdReportPdfRenderer`: exporter PDF (`.pdf`) berbasis Blade di `resources/views/pbd/reports/`.
8. `App\Http\Controllers\PbdReportController`: endpoint upload/hapus Dapodik, generate template, generate AI per seksi, simpan laporan, dan ekspor `{docType}/{format}`.

## 4. Antarmuka Pengguna (Tab 4 di `PbdArkas/Index.tsx`)
Navigasi menjadi 5 tab:
1. `1. Analisis Rapor`
2. `2. Lembar Kerja RKJP`
3. `3. Lembar Kerja ARKAS`
4. `4. Laporan PBD, RKTS & RKJM` *(baru)*
5. `5. Pengesahan & Export` *(eksisting)*

Tab 4 memuat:
- Checklist prasyarat 4 item + upload/ganti/hapus Excel Dapodik + ringkasan hasil pairing & peringatan anomali validasi.
- Panel penyusunan: tombol **Susun dengan Template Sistem** & **Generate dengan AI (4 Tahap)** (dengan *progress bar* live), serta form periode RKJM dan pengesahan Pengawas/Kepala Dinas/Dinas Kabupaten.
- 3 kartu unduhan mandiri (**Laporan PBD Lengkap**, **Laporan RKJM 4 Tahun**, **Laporan RKTS / RKT**) untuk `.docx` & `.pdf`, lengkap dengan centang Lampiran 1–6 untuk Laporan PBD.
- Ringkasan Uji Batas Komponen BOS & Kas Bulanan + Editor Terstruktur 4 seksi (`LaporanSectionEditor.tsx`).

## 5. Keamanan, RBAC & Pengujian
- Mengikuti izin modul `pbd_arkas` di `PermissionCatalog` (user `LEVEL_READ` mendapat `403` pada aksi tulis dan tetap bisa mengunduh ekspor).
- Rencana berstatus `final` mengunci upload/generate/edit (`422`), namun ekspor DOCX/PDF tetap diizinkan (inisialisasi template in-memory bila `sections_json` kosong).
- Validasi file upload `.xlsx`/`.xls` maks 15 MB, sanitasi teks XML/HTML, pembersihan file sementara setelah kirim.
- Pengujian fitur di `tests/Feature/PbdReportFeatureTest.php`.
