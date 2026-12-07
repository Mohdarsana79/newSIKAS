# Rencana Implementasi: Varian Anggaran BOS Daerah (`bosda`)

- **Spesifikasi:** [2026-11-30-varian-bosda-design.md](file:///c:/laragon/www/newSIKAS2/newSIKAS_upgrade/docs/superpowers/specs/2026-11-30-varian-bosda-design.md)
- **Tanggal:** 2026-11-30

## Fase 1 — Database, 19 Model `Bosda*`, `VariantConfig`, RBAC & Core Services
1. Buat migrasi `database/migrations/2026_11_30_000001_create_bosda_variant_tables.php` (19 tabel `bosda_*` + trigger PostgreSQL `bosda_auto_hitung_jumlah_bku`, kompatibel PostgreSQL & SQLite).
2. Buat 19 model `app/Models/Bosda*.php` dengan relasi FK eksplisit `bosda_*`.
3. Perbarui `HasPenganggaranBehavior.php`, `VariantConfig.php`, `PermissionCatalog.php`, `SmartNotificationService.php`, `ActivityLogger.php`, `WelcomeSummaryService.php`, `KodeKegiatan.php`, `KodeKegiatanController.php`.

## Fase 2 — Backend Controllers & Services (ARKAS Guard, Skema 2 Tahap/Triwulan, Carryover & Bugfix)
1. `PenganggaranController`, `RkasController`, `RkasPerubahanController` (skema pencairan, summary/kelolaDataRkas triwulan, blokir ARKAS).
2. `PenatausahaanController`, `PenerimaanDanaController`, `BukuKasUmumController`, `BukuKasService`, `BukuBankController`, `RekapitulasiRealisasiController`, `BukuPajakController`, `BukuKasPembantuTunaiController`, `BeritaAcaraPenutupanController`, `BhpController`, `BhmController`.
3. `KwitansiController` (fix `store`), `TandaTerimaController`, `BastController`, `SuratPesananController`.
4. `SpmthController`, `SptjController`, `Sp2bController`, `LphController`, `BuildsLaporanTemplatePayloads`, `SpjPrintManifestService`, `TransparansiPosterService`.
5. `ArkasAiDiagnosticController`, `ArkasDiagnosticService`, `CopilotService`.

## Fase 3 — Cetakan PDF & Excel
1. Perbarui `app/Exports/{BkpBankExport,BkpPajakExport,BkpPembantuTunaiExport,BkpUmumExport}.php`.
2. Perbarui seluruh Blade PDF & Excel aktif agar dinamis memakai `$sumberDana` / `BOS Daerah` dan mendukung periode Triwulan (`tw1`–`tw4`).

## Fase 4 — Frontend Navigasi, Types, Penganggaran, RKAS & Master Kode Kegiatan
1. Perbarui seluruh union TypeScript, `Sidebar`, `featureSearchCatalog`, `MobileAppLauncherSheet`, `MobileTopBar`, `Dashboard`, `MobileDashboardView`, `CopilotDrawer`, `NotificationDropdown`, `ActivityLogs/utils`, `TransparansiHero`, `Landing/types`, `SkSurat`.
2. Perbarui `Penganggaran/Index`, `Rkas/Index`, `RkasPerubahan/Index`, `Summary` & `TabRkaTahapan` / `TabRincianPencairan`, `DataMaster/KodeKegiatan`.

## Fase 5 — Frontend Penatausahaan, BKU, Rekapitulasi, Fitur Pelengkap & Laporan
1. Perbarui `Penatausahaan/Index`, `MobilePenatausahaanIndexView`, `Penatausahaan/Bku`, `MobileBkuView`, `Penatausahaan/Rekapitulasi`, `MobileRekapitulasiView`.
2. Perbarui `Kwitansi`, `TandaTerima`, `Bast`, `SuratPesanan`, `Dokumen` (`TabBosda`), `Laporan` (`SpmthTab`, `SptjTab`, `Sp2bTab`), `PosterTransparansi`, `CetakSpj`, dan komponen Mobile terkait.

## Fase 6 — Pengujian & Verifikasi Akhir
1. Buat `tests/Feature/BosdaVariantTest.php` dan perbarui `tests/Feature/WelcomeRealDataTest.php`.
2. Jalankan `composer test`, `vendor/bin/pint`, `npm run build`, serta `php artisan migrate`.
