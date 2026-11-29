# Rencana Implementasi: UI Mode Android newSIKAS ("Hybrid Finora Fintech × SIKAS Full-Color")

**Tanggal:** 2026-11-27  
**Spec Acuan:** [2026-11-27-android-mobile-ui-design.md](file:///c:/laragon/www/newSIKAS2/newSIKAS/docs/superpowers/specs/2026-11-27-android-mobile-ui-design.md)  
**Status:** Dalam Eksekusi

---

## Ringkasan 4 Gelombang Eksekusi

### Wave 1 — Fondasi, PWA, Motion System, Android Shell & Auth/Onboarding
1. **Dependency & PWA Setup**
   - Install `framer-motion@^11.15.0` (kompatibel React 18.2).
   - Bungkus root aplikasi di `resources/js/app.tsx` dengan `<MotionConfig reducedMotion="user">`.
   - Buat `public/manifest.json` dan perbarui `resources/views/app.blade.php` (`viewport-fit=cover`, `manifest`, `theme-color` light/dark).
2. **Token Visual & Motion**
   - Tambah token warna Finora Emerald Fintech, utilitas `safe-area-inset-*`, `sikas-mobile-hero`, `sikas-shimmer`, dan scrollbar mobile di `resources/css/app.css` & `tailwind.config.js`.
   - Buat `resources/js/lib/mobileMotion.ts` (preset `SPRING_SNAPPY`, `SPRING_SHEET`, `SPRING_BOUNCY`, `EASE_SMOOTH`, `STAGGER_LIST`, helper variants).
   - Buat `resources/js/Hooks/useMobileViewport.ts` (`useIsMobile`, `useIsTabletOrMobile`).
3. **Pustaka Komponen Android (`resources/js/Components/Mobile/`)**
   - `AnimatedNumber.tsx` — count-up smooth untuk nominal Rupiah & persentase.
   - `BottomSheet.tsx` — Draggable Bottom Sheet (`framer-motion` + backdrop blur + drag handle + snap height).
   - `MobileHeroCard.tsx` — Kartu saldo gradien emerald-teal-indigo + shimmer + toggle privasi mata (`localStorage`) + trend pill + progress bar.
   - `MobileQuickActions.tsx` — Grid 4 aksi cepat squircle warna-warni dengan tap spring.
   - `MobileCardList.tsx` — Daftar kartu transaksi/data squircle warna-warni + pengelompokan + staggered reveal + skeleton.
   - `MobileActionSheet.tsx` — Detail item + daftar aksi CRUD ramah ibu jari.
   - `MobileHealthGauge.tsx` — Kartu skor kesehatan anggaran/akun dengan SVG circular gauge teranimasi.
   - `StickyMobileActionBar.tsx` — Bar tombol aksi utama mengambang di atas Bottom Navigation.
   - `MobileBottomNav.tsx` — 5 tab (Beranda, Anggaran, BKU, Analitik, Menu) dengan shared `layoutId` pill & RBAC-aware.
   - `MobileAppLauncherSheet.tsx` — Launcher seluruh modul berbasis `featureSearchCatalog.ts` + Switcher 4 Varian BOSP (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`) + profil cepat & Dark Mode.
   - `MobileTopBar.tsx` — AppBar kontekstual (Mode Home vs Sub-halaman dengan tombol Back).
4. **Upgrade Shell & Primitif Global**
   - `resources/js/Layouts/AuthenticatedLayout.tsx`: integrasi `MobileTopBar`, `MobileBottomNav`, `MobileAppLauncherSheet`, padding aman `pb-24 lg:pb-6`, penyesuaian posisi `UpdateAvailableToast` & `CopilotDrawer`.
   - `resources/js/Components/Modal.tsx`: adaptasi otomatis menjadi slide-up Bottom Sheet di `< 768px` (prop `mobileSheet?: boolean`, default `true`).
   - `resources/js/Components/ui/PillTabs.tsx`: shared `layoutId` spring indicator + `variant="segmented"`.
   - `resources/js/Components/ui/DataTable.tsx`: prop opsional `mobileCards?: ReactNode` + indikator scroll halus untuk fallback tabel lebar.
   - `resources/js/Components/ui/FilterBar.tsx`: slot mobile filter sheet & susunan compact di `< md`.
   - `resources/js/Components/StatCard.tsx`: dukungan sentuhan (`active:scale-[0.98]`) dan kepadatan mobile.
   - `resources/js/Layouts/GuestLayout.tsx` & `Auth/Login.tsx`: header mobile aurora emerald-mint ala Finora Onboarding + slide-up card.
5. **Verifikasi Wave 1**: `npm run build` lulus 0 error.

---

### Wave 2 — Modul Inti Keuangan (Dashboard, Penatausahaan/BKU, Penganggaran/RKAS)
1. **`Pages/Dashboard.tsx`**:
   - Tampilan Android (`< lg`): `MobileHeroCard` (Pagu, Terserap, Sisa, Toggle Mata, Picker Varian & Tahun di Bottom Sheet) + `MobileQuickActions` (RKAS, Catat BKU, Kwitansi, Laporan) + `PillTabs variant="segmented"` (`Ringkasan | Analitik | 5 Tahun`) dengan grafik interaktif & daftar Top Program / 8 SNP squircle penuh warna.
2. **`Pages/Penatausahaan/*`**:
   - `Index.tsx`: Grid kartu status 12 bulan BKU + hero saldo Tunai/Bank + quick actions Penerimaan/STS.
   - `Bku.tsx`: Hero kas ringkas + segmented filter (`Semua | Penerimaan | Belanja | Kas/Bank | Pajak`) + `MobileCardList` dikelompokkan per tanggal + tap buka `BottomSheet` detail/edit/pajak/hapus + `StickyMobileActionBar`.
   - `Rekapitulasi.tsx`, `Sts/Index.tsx`, `Dokumen/Index.tsx`: Mobile Card List, pill selector, & export bar.
3. **`Pages/Penganggaran/*`**:
   - `Index.tsx`: Kartu Tahun Anggaran bergaya Finora Budget Card (progress bar serapan, status pengesahan, quick actions RKAS/Perubahan).
   - `Rkas/Index.tsx`, `RkasPerubahan/Index.tsx`, `SilpaRkas/Index.tsx` + `Summary.tsx`: Hero Budget Card + tab bulan dengan `layoutId` + `MobileCardList` rincian kegiatan + tap buka aksi/edit di Bottom Sheet.
4. **Verifikasi Wave 2**: `npm run build` lulus 0 error.

---

### Wave 3 — Fitur Pelengkap, Persuratan & Cetak SPJ
1. **`Kwitansi/Index.tsx`** & **`TandaTerima/Index.tsx`** (seluruh tab 4 varian): Segmented variant tabs + `MobileCardList` berikon squircle + multi-select bar + Bottom Sheet preview/template.
2. **`Bast/Index.tsx`** & **`SuratPesanan/Index.tsx`**: Daftar kartu dokumen + tap buka detail/aksi/cetak di Bottom Sheet.
3. **`Laporan/Index.tsx`** (`SptjTab`, `SpmthTab`, `Sp2bTab`, `LphTab`): Banner laporan + segmented pill 4 jenis + kartu periode + Bottom Sheet custom variables & PDF action.
4. **`CetakSpj/Index.tsx`** & **`PosterTransparansi/Index.tsx`**: Progress header ala Finora Goals + checklist kartu lebar + CoverStudio control dalam Bottom Sheet + preview responsif.
5. **`SkSurat/Index.tsx`** & **`Show.tsx`**: Grid 2 kolom folder warna-warni + daftar surat berbasis kartu.
6. **Verifikasi Wave 3**: `npm run build` lulus 0 error.

---

### Wave 4 — Profil, Data Master, Integrasi, Transparansi & Sistem + Final QA
1. **`Profile/Edit.tsx`**: Avatar & info sekolah + `MobileHealthGauge` (circular animated gauge skor kesiapan akun & keamanan) + grouped settings menu (tap buka Bottom Sheet form Biodata, Password, AI DeepSeek, Security Code) + Dark Mode & Logout pill ala Finora.
2. **`DataMaster/*`** (`SekolahProfile`, `KodeKegiatan`, `RekeningBelanja`, `DataPtk`): Kartu profil & kop surat responsif + `MobileCardList` + Bottom Sheet CRUD.
3. **`ArkasTools/*`** (`Index`, `ReferensiKode`) & **`Integrasi/*`** (`Sync`, `Api`): Kartu status koneksi ARKAS beranimasi pulse + daftar referensi berbasis kartu.
4. **`Transparansi/Index.tsx`**: Portal publik mobile-first dengan hero emerald & explorer RKA berbasis kartu.
5. **`ManagementRole/Index.tsx`**, **`Backup/Index.tsx`**, **`NetworkSettings/Index.tsx`**, **`ActivityLogs/Index.tsx`**, **`SystemUpdate/Index.tsx`**: Transformasi tabel & log ke `MobileCardList` (timeline dikelompokkan per tanggal untuk Activity Logs) + `BottomSheet`.
6. **`PdfPreviewModal.tsx`**: Optimasi preview layar penuh di Android dengan tombol langsung *Buka / Unduh PDF*.
7. **Verifikasi Akhir**: `npm run build`, `composer test`, dan audit visual/responsif lintas viewport (`360px`, `390px`, `768px`, `1440px`, Light & Dark Mode).
