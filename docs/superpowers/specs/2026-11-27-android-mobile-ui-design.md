# Desain UI Mode Android newSIKAS — "Hybrid Finora Fintech × SIKAS Full-Color"

- **Tanggal:** 2026-11-27
- **Status:** Draft Menunggu Review Pengguna
- **Referensi Visual:** Finora Mobile Finance App (8 layar: Onboarding, Home, Spending Analytics, Transactions, Budget, Goals, Investments, Profile)
- **Target Viewport Mode Android:** Mobile & Tablet Portrait (`< 1024px`, dengan layout Android penuh pada `< 768px` dan adaptasi tablet pada `768px–1023px`)
- **Prinsip Utama:** Satu codebase Laravel + Inertia + React 18 + TypeScript; tampilan desktop (`>= 1024px`, Neo-Bento Full-Color skala 80%) tetap 100% utuh tanpa regresi.

---

## 1. Ringkasan Eksekutif & Keputusan Desain Terkunci

Aplikasi newSIKAS saat ini menggunakan gaya **SIKAS Neo-Bento Full-Color** yang dirancang optimal untuk layar laptop/desktop. Di perangkat Android (`< 768px`), beberapa kendala UX ditemukan pada kode saat ini:
1. `Sidebar.tsx` hanya bersembunyi menjadi off-canvas drawer tanpa **Bottom Navigation Bar** persisten.
2. `DataTable.tsx` mengandalkan `overflow-x-auto` untuk tabel lebar (BKU, RKAS, Laporan, Data Master) alih-alih kartu transaksi mobile yang ramah sentuhan.
3. `Modal.tsx` menampilkan dialog mengambang di tengah layar dengan lebar terbatas alih-alih **Draggable Bottom Sheet** khas Android modern.
4. `Dashboard.tsx` menumpuk 4 `StatCard` dan 3 grafik secara vertikal tanpa *Hero Balance Card*, *Quick Actions*, maupun *Segmented Filter* ala aplikasi fintech mobile.
5. Interaktivitas dan animasi masih sebatas CSS `animate-rise` dasar meskipun `animejs` (`^4.5.0`) sudah terpasang.

Berdasarkan sesi brainstorming & wawancara desain, 5 keputusan arsitektur berikut telah dikunci:

| Dimensi | Keputusan Terkunci |
| :--- | :--- |
| **1. Arsitektur Mode** | Mode Responsif Otomatis di layar HP/Android (`< 768px` / `< 1024px`) + **PWA Installable** (`manifest.json`), tetap 1 codebase dengan desktop. |
| **2. Palet & Gaya Visual** | **Hybrid Finora Fintech + SIKAS Full-Color**: hero card gradien emerald-teal-indigo, ikon squircle pastel warna-warni, kanvas bersih ala Finora, mendukung **Light Mode & Dark Mode**. |
| **3. Cakupan Halaman** | **Full Redesign seluruh 30+ halaman** (termasuk Dashboard, Penganggaran/RKAS, Penatausahaan/BKU, Fitur Pelengkap, Data Master, SK/Surat, Transparansi, Integrasi, Profil, Sistem), dijalankan dalam **4 gelombang (Waves)** terstruktur di atas fondasi primitif bersama. |
| **4. Engine Animasi** | **Framer Motion (`framer-motion`) + Anime.js v4** (sudah terpasang): spring physics ala Android native, shared `layoutId` tab indicator, drag-to-dismiss Bottom Sheet, swipe gesture, staggered reveal, dan animated count-up. |
| **5. Pola Data Padat** | **Mobile Card List + Draggable Bottom Sheet Detail/Form + Sticky Action Bar**: di Android tabel bertransformasi menjadi daftar kartu squircle penuh warna; tap kartu membuka Bottom Sheet detail/aksi; modal form menjadi Bottom Sheet yang nyaman diisi satu tangan. |

---

## 2. Sistem Visual & Token Desain

### 2.1 Palet Warna ("Hybrid Finora Fintech × SIKAS Full-Color")

Menjaga harmoni dengan token `tailwind.config.js` (`brand`, `lime`, `mint`, `peach`, `sky`, `pastel.*`) sambil menambahkan token khusus **Finora Emerald Fintech** di `resources/css/app.css` dan `tailwind.config.js`:

| Token / Peran | Light Mode (Default Android) | Dark Mode | Penggunaan |
| :--- | :--- | :--- | :--- |
| `--m-canvas` | `#F6F8FA` dengan aurora ultra-halus (`mint 12%`, `brand 8%`, `lime 12%`) | `#0B0A12` dengan aurora gelap | Latar belakang utama layar mobile |
| `--m-surface` | `#FFFFFF` (border `#EEF2F6`) | `#15131F` (border `rgba(255,255,255,0.08)`) | Kartu transaksi, ringkasan, daftar menu |
| `--m-surface-muted` | `#F1F5F9` | `#1D1B2A` | Track segmented pill, input pencarian, progress track |
| **Hero Gradient Primary** | `linear-gradient(135deg, #064E3B 0%, #0D6E52 52%, #1E1B4B 100%)` | `linear-gradient(135deg, #04382A 0%, #0A5440 52%, #1A173B 100%)` | Hero Balance Card (Saldo BOSP / Pagu / Health Score) |
| **Hero Accent Pill** | `#D8F275` teks `#0F172A` atau `rgba(255,255,255,0.16)` blur | `#D8F275` teks `#0F172A` | Badge tren `+12.4%`, tombol Edit/Aksi di atas hero |
| **Primary CTA** | `linear-gradient(135deg, #0E7A5B 0%, #10B981 100%)` | `linear-gradient(135deg, #10B981 0%, #34D399 100%)` | Tombol aksi utama (Simpan, Masuk, Tambah, Cetak) |
| **Active Tab / Pill** | `#0E6F52` teks `#FFFFFF` (dengan aksen dot `#D8F275`) | `#D8F275` teks `#0F172A` | Bottom Nav aktif, Segmented Pill aktif |
| **Full-Color Squircle Tiles** | Mint `#E4F8EE/#059669`, Sky `#E7F0FF/#2563EB`, Amber `#FFF4D6/#D97706`, Rose `#FFE7E9/#E11D48`, Lavender `#EFEAFF/#6D28D9`, Peach `#FFE9DC/#EA580C` | Versi translusen `15%` di atas `#15131F` dengan teks pastel cerah | Ikon kategori belanja, transaksi BKU, menu launcher |

### 2.2 Tipografi, Spasial & Aksesibilitas Mobile
- **Font**: `Plus Jakarta Sans` (sudah self-hosted di `public/fonts`), wajib memakai `.sikas-num` (`font-variant-numeric: tabular-nums`) untuk seluruh nominal Rupiah, persentase, dan nomor bukti.
- **Skala Teks Android** (tanpa `zoom: 0.8` karena zoom hanya berlaku pada `min-width: 1024px`):
  - Nominal Hero: `28px–32px`, `font-extrabold`, `tracking-tight`.
  - Judul Halaman / AppBar: `17px–19px`, `font-extrabold`.
  - Judul Kartu / Item Transaksi: `13.5px–14px`, `font-bold`.
  - Subtitle / Timestamp: `11.5px–12px`, `font-medium`, kontras minimal `4.5:1` (`slate-500` di light, `slate-400` di dark).
- **Radius & Elevasi**:
  - Kartu utama & Hero: `rounded-[26px]`.
  - Kartu daftar item & input: `rounded-[20px]`.
  - Tombol CTA utama & segmented pill: `rounded-full`.
  - Squircle Icon Tile: `rounded-2xl` ukuran `44×44px` (`h-11 w-11`).
- **Ergonomi Sentuhan & Viewport**:
  - Semua elemen interaktif (ikon AppBar, tab Bottom Nav, tombol aksi kartu, chip filter) memiliki hit target minimal **`44×44px`**.
  - Menggunakan tinggi viewport dinamis `min-h-[100dvh]` dan padding aman `env(safe-area-inset-top)` & `env(safe-area-inset-bottom)` agar tidak bertabrakan dengan status bar atau gesture bar Android.
  - Konten utama di mobile otomatis mendapat `pb-24` (96px + safe-area) agar item terakhir tidak tertutup Bottom Navigation Bar.

---

## 3. Sistem Animasi & Interaktivitas (`Framer Motion` + `Anime.js`)

### 3.1 Dependency & Konfigurasi Global
- Tambahkan `framer-motion` (`^11.x` / kompatibel React 18) di `package.json`.
- Bungkus root aplikasi di `resources/js/app.tsx` dengan `<MotionConfig reducedMotion="user">` agar semua animasi otomatis menghormati preferensi sistem `prefers-reduced-motion: reduce`.
- Pertahankan `animejs` (`^4.5.0`) untuk animasi angka presisi tinggi, jalur SVG (circular gauge / sparkline), dan micro-burst saat aksi berhasil (mis. simpan BKU, approve RKAS).

### 3.2 Preset Motion Standar (`resources/js/lib/mobileMotion.ts`)
Semua animasi hanya menganimasikan properti GPU-composited (`transform`, `opacity`, `clip-path`) — dilarang menganimasikan `width`/`height`/`top`/`left` secara langsung:

| Preset | Parameter | Penggunaan |
| :--- | :--- | :--- |
| `SPRING_SNAPPY` | `{ type: 'spring', stiffness: 460, damping: 32, mass: 0.8 }` | Tap feedback (`whileTap`), perpindahan `layoutId` tab pill |
| `SPRING_SHEET` | `{ type: 'spring', stiffness: 360, damping: 34, mass: 0.9 }` | Buka/tutup `BottomSheet` & `MobileAppLauncherSheet` |
| `SPRING_BOUNCY` | `{ type: 'spring', stiffness: 420, damping: 22 }` | Ikon Bottom Nav aktif, badge notifikasi baru, checkmark sukses |
| `EASE_SMOOTH` | `[0.22, 1, 0.36, 1]`, durasi `0.32s` | Transisi konten halaman, fade backdrop, progress bar fill |
| `STAGGER_LIST` | `staggerChildren: 0.035`, max 12 item ter-stagger (sisanya instan agar scroll panjang tidak lag) | Daftar kartu transaksi, daftar RKAS, menu launcher |

### 3.3 Katalog Interaksi Mobile
1. **Tactile Press**: Kartu dan tombol memiliki `whileTap={{ scale: 0.97 }}` (kartu) dan `whileTap={{ scale: 0.92 }}` (tombol ikon / quick action).
2. **Shared-Element Pill (`layoutId`)**: Indikator aktif pada `MobileBottomNav` dan `PillTabs` meluncur mulus antar tab.
3. **Draggable Bottom Sheet**: Panel sheet mendukung `drag="y"`, `dragConstraints={{ top: 0 }}`, `dragElastic={0.18}`; ditarik > `110px` atau kecepatan `velocity.y > 500` otomatis menutup dengan animasi spring.
4. **Animated Number Morphing (`AnimatedNumber`)**: Setiap kali halaman dimuat atau filter Tahun/Varian BOSP berubah, nominal saldo di Hero Card & ringkasan melakukan count-up mulus (600ms, `easeOutExpo`).
5. **Privacy Blur Toggle**: Ikon mata (`Eye`/`EyeOff`) pada Hero Balance Card mengubah nominal menjadi `Rp ••••••••` dengan transisi blur-fade dan tersimpan di `localStorage` (`sikas:mobile:hide-balance`).
6. **Animated Progress & Circular Gauge**: Bar serapan anggaran (Budget/RKAS) dan lingkaran skor kesehatan anggaran (Profile, seperti `92%` pada referensi Finora) tergambar halus menggunakan SVG `strokeDashoffset` saat masuk viewport.
7. **Horizontal Swipe Tabs**: Pada halaman bertab (Analitik, RKAS, Laporan), pengguna dapat mengetuk pill atau menggeser (swipe horizontal) dengan arah animasi masuk kiri/kanan kontekstual.

---

## 4. Arsitektur Android Shell & PWA

### 4.1 PWA Installable Setup
- Tambah `public/manifest.json` (`name: "newSIKAS — Keuangan Sekolah"`, `short_name: "newSIKAS"`, `display: "standalone"`, `theme_color: "#064E3B"`, `background_color: "#F6F8FA"`, ikon dari `public/images/landing/` / aset PNG 192×192 & 512×512).
- Perbarui `resources/views/app.blade.php`:
  - `viewport` meta dengan `width=device-width, initial-scale=1, viewport-fit=cover` (tetap mengizinkan zoom aksesibilitas, tidak mematikan `user-scalable`).
  - Link `<link rel="manifest" href="/manifest.json">`, `<meta name="theme-color" content="#064E3B" media="(prefers-color-scheme: light)">`, dan `<meta name="theme-color" content="#0B0A12" media="(prefers-color-scheme: dark)">`.

### 4.2 Hook Viewport & Deteksi Mode (`resources/js/Hooks/useMobileViewport.ts`)
- `useIsMobile()` (`matchMedia('(max-width: 767px)')`) dan `useIsTabletOrMobile()` (`matchMedia('(max-width: 1023px)')`), SSR-safe, hanya re-render saat melewati breakpoint (bukan setiap pixel resize).
- Desktop (`>= 1024px`): `AuthenticatedLayout` tetap menampilkan floating `Sidebar` + `Navbar` persis seperti sekarang.
- Android/Mobile (`< 1024px`):
  - `Sidebar` desktop tidak lagi menjadi navigasi utama yang merepotkan; digantikan oleh **Mobile Top AppBar + Persistent Bottom Navigation Bar + Full App Launcher Bottom Sheet**.
  - `CopilotDrawer`, `Toast`, `UpdateAvailableToast`, dan `ChangelogModal` otomatis menyesuaikan posisi bottom offset di atas Bottom Navigation Bar (`bottom-[84px]`).

### 4.3 Struktur `MobileTopBar` (Pengganti Navbar Desktop di `< lg`)
Dua mode otomatis berdasarkan route aktif:
1. **Mode Beranda (`Dashboard`)** — mirip layar 2 referensi Finora:
   - Kiri: Sapaan dinamis (`Selamat Pagi/Siang/Sore,`) + nama user (`font-extrabold`) + pill kecil penunjuk Varian BOSP aktif (`BOSP Reguler • 2026`, bisa di-tap untuk buka **Variant & Tahun Switcher Sheet**).
   - Kanan: Tombol Search cepat, AI Copilot (dengan indikator pulse), Notifikasi (dengan badge jumlah), dan Avatar bulat (tap → halaman Profil).
2. **Mode Sub-Halaman (semua modul lain)** — mirip layar 3–8 referensi Finora:
   - Kiri: Tombol *Back* bundar (`ArrowLeft`, memanggil `window.history.back()` atau fallback ke `dashboard`).
   - Tengah: Judul halaman singkat + badge varian aktif (bila route berada di dalam `routes/variant.php`).
   - Kanan: Slot aksi halaman (mis. Search, Filter, Tambah, atau Settings) + tombol cepat Copilot/Notifikasi.

### 4.4 Struktur `MobileBottomNav` (5 Tab Utama)
Dipasang fixed di bawah (`lg:hidden`), desain floating-dock kaca blur (`rounded-t-[26px]` atau pill mengambang dengan shadow lembut + `safe-area-inset-bottom`):

| Posisi | Label | Ikon (`lucide-react`) | Route / Aksi | Akses RBAC (`canAccessFeatureModule`) |
| :---: | :--- | :--- | :--- | :--- |
| 1 | **Beranda** | `Home` | `dashboard` | `dashboard` |
| 2 | **Anggaran** | `PieChart` | `vRoute('penganggaran.index')` | `penganggaran` |
| 3 (Tengah) | **BKU** | `ArrowLeftRight` / `Wallet` | `vRoute('penatausahaan.index')` | `penatausahaan` (highlight kapsul emerald-lime menonjol) |
| 4 | **Analitik** | `BarChart3` | `vRoute('penatausahaan.rekapitulasi')` | `penatausahaan` |
| 5 | **Menu** | `LayoutGrid` / Avatar | Membuka **`MobileAppLauncherSheet`** (semua modul + switcher 4 Varian BOSP + akses Profil) | Selalu tampil |

*Catatan RBAC*: Jika suatu role (mis. akun terbatas) tidak memiliki izin `penganggaran` atau `penatausahaan`, tab yang tidak diizinkan otomatis disembunyikan atau diganti secara deterministik oleh modul pertama yang diizinkan, menjaga jumlah tab tetap `3–5` (sesuai aturan UX `<= 5` tab).

### 4.5 `MobileAppLauncherSheet` (Pengganti Sidebar Penuh di Android)
Saat tab **Menu** ditekan, muncul Draggable Bottom Sheet setinggi `85dvh` berisi:
1. **Header Profil & Quick Switcher**: Avatar, nama, role badge, tombol Dark Mode toggle, dan tombol langsung ke `profile.edit`.
2. **Variant BOSP Switcher (4 Pill Berwarna)**:
   - `BOSP Reguler` (Emerald)
   - `BOSP Kinerja` (Violet)
   - `SiLPA Reguler` (Sky)
   - `SiLPA Kinerja` (Amber)
   Memilih varian langsung memperbarui navigasi modul varian menggunakan prefix yang tepat (`VariantConfig`).
3. **Kotak Pencarian Modul Instan**: Memanfaatkan data katalog yang sudah ada di [featureSearchCatalog.ts](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Utils/featureSearchCatalog.ts) agar 100% sinkron dengan RBAC `canAccessFeatureModule`.
4. **Grid Ikon Squircle Berkelompok** (4 kolom ikon warna-warni per kategori):
   - *Utama & Pembukuan*: Dashboard, Penganggaran, Penatausahaan, Rekapitulasi, STS, ARKAS Tools, Referensi Kode.
   - *Fitur Pelengkap & SPJ*: Kwitansi, Tanda Terima, BAST, Surat Pesanan, Dokumen, SK & Surat, Laporan (SPTJ/SPMTH/SP2B/LPH), Poster Transparansi, Cetak SPJ.
   - *Data Master*: Profil Sekolah, Kode Kegiatan, Rekening Belanja, Data PTK.
   - *Sistem & Integrasi*: Path ARKAS (memicu `OPEN_ARKAS_PATH_MODAL_EVENT`), Sync ARKAS, API, Backup, Pengaturan Jaringan, Manajemen Role, Log Aktivitas, Update Sistem, Portal Transparansi Publik.

---

## 5. Pustaka Komponen Primitif Android (`resources/js/Components/Mobile/`)

Seluruh komponen dirancang **adaptif** — hanya aktif atau merubah presentasi di layar `< 768px` / `< 1024px`, dan menjaga kontrak props komponen existing tetap kompatibel.

| Komponen | Lokasi | Fungsi & Perilaku |
| :--- | :--- | :--- |
| **`BottomSheet`** | `Components/Mobile/BottomSheet.tsx` | Sheet berbasis Framer Motion + Headless UI Dialog dengan drag handle, snap height (`auto` / `half` / `tall` / `full`), backdrop blur, scroll lock body, dan footer sticky. |
| **`Modal` (Upgrade)** | `Components/Modal.tsx` | Menambah prop opsional `mobileSheet?: boolean` (default `true` untuk modal non-fullscreen). Di `< 768px` (`< md`, selaras dengan `useIsMobile()`), otomatis tampil menempel di bawah (`items-end`) dengan sudut `rounded-t-[28px]`, drag handle visual, dan slide-up spring tanpa mengubah satu baris pun di 50+ pemanggil `Modal` yang sudah ada! |
| **`MobileCardList` & `MobileListItem`** | `Components/Mobile/MobileCardList.tsx` | Daftar kartu ala Finora Transactions: squircle `IconTile` di kiri, judul + metadata/badge di tengah, nominal tabular + status/waktu di kanan, chevron halus, animasi staggered, serta empty/skeleton state bawaan. |
| **`DataTable` (Upgrade)** | `Components/ui/DataTable.tsx` | Menambah prop opsional `mobileCards?: ReactNode` dan `mobileBreakpoint?: 'sm' \| 'md' \| 'lg'` (default `'md'`). Di mobile: tampilkan `mobileCards` bila disediakan (hidden di desktop), sementara `<table>` tetap tampil di desktop. Jika halaman belum punya `mobileCards`, tetap fallback aman dengan petunjuk scroll halus. |
| **`MobileHeroCard`** | `Components/Mobile/MobileHeroCard.tsx` | Kartu saldo gelap gradien emerald-indigo beranimasi shimmer lembut, dekorasi lingkaran aurora, angka `AnimatedNumber`, toggle privasi mata, badge persentase tren, dan slot progress bar / sub-metrik. |
| **`MobileQuickActions`** | `Components/Mobile/MobileQuickActions.tsx` | Baris 4 tombol cepat (grid 4 kolom) dengan ikon squircle berwarna lembut, animasi tap spring, dan label ringkas di bawah. |
| **`MobileActionSheet`** | `Components/Mobile/MobileActionSheet.tsx` | Bottom Sheet standar untuk menampilkan detail item + daftar tombol aksi CRUD (Lihat Detail, Edit, Cetak PDF, Hapus) dengan target sentuh lebar. |
| **`MobileHealthGauge`** | `Components/Mobile/MobileHealthGauge.tsx` | Kartu skor kesehatan anggaran/kepatuhan dengan SVG circular ring teranimasi (mengadopsi kartu *"Your Financial Health — 92%"* pada layar 8 Finora). |
| **`StickyMobileActionBar`** | `Components/Mobile/StickyMobileActionBar.tsx` | Bar aksi mengambang di atas Bottom Nav untuk halaman input/aksi utama (mis. tombol "+ Tambah Belanja BKU", "+ Buat Kwitansi", "Cetak Bundle SPJ"). |
| **`AnimatedNumber`** | `Components/Mobile/AnimatedNumber.tsx` | Pembungkus `useCountUp` / `animejs` untuk format Rupiah singkat (`Rp 120,5 JT`), penuh (`Rp 120.500.000`), atau persentase (`92,4%`). |
| **`PillTabs` (Upgrade)** | `Components/ui/PillTabs.tsx` | Menambahkan shared indicator `motion.span` dengan `layoutId` unik per instance (`useId()`), mode *segmented control* (`variant="segmented"`, latar abu lembut + kapsul putih/emerald meluncur ala Finora `Week / Month / Year`). |
| **`FilterBar` (Upgrade)** | `Components/ui/FilterBar.tsx` | Di mobile (`< md`), mendukung slot `mobileFilterSummary` + tombol ikon Filter yang membuka seluruh filter kompleks di dalam `BottomSheet` agar header halaman tidak penuh sesak. |

---

## 6. Pemetaan 8 Layar Referensi Finora & Cakupan 30+ Halaman (4 Gelombang)

### Wave 1 — Fondasi, PWA, Android Shell, & Halaman Auth/Publik
- **Infrastruktur**:
  - Install `framer-motion`.
  - Buat `public/manifest.json` & update `resources/views/app.blade.php`.
  - Tambah token CSS & utilitas mobile (`safe-area`, hero gradient, shimmer) di `resources/css/app.css` & `tailwind.config.js`.
  - Bangun seluruh komponen di `resources/js/Components/Mobile/*` + `resources/js/lib/mobileMotion.ts` + `useMobileViewport.ts`.
  - Upgrade `AuthenticatedLayout.tsx`, `Navbar.tsx`, `Modal.tsx`, `PillTabs.tsx`, `DataTable.tsx`, `FilterBar.tsx`, `StatCard.tsx`.
- **Halaman Auth & Onboarding (Layar 1 Finora)**:
  - `Pages/Auth/Login.tsx`, `Register.tsx`, `ForgotPassword.tsx`, `ResetPassword.tsx`, `ConfirmPassword.tsx`, `VerifyEmail.tsx`, `Layouts/GuestLayout.tsx`:
    - Di mobile (`< md`): Layout vertikal bergaya layar Onboarding Finora — header aurora emerald-mint dengan logo SIKAS mengambang + headline singkat, diikuti kartu form *rounded-t-[32px]* yang meluncur naik (*slide-up*), tombol CTA kapsul penuh gradien emerald, dan modal kode keamanan 2FA otomatis menjadi Bottom Sheet.
  - `Pages/Welcome.tsx`: Penyesuaian responsif mobile agar tombol *Masuk* & statistik real-time tampil bersih seperti onboarding fintech.

### Wave 2 — Inti Keuangan: Dashboard, Penatausahaan/BKU, & Penganggaran/RKAS
- **Dashboard (`Pages/Dashboard.tsx`) — Layar 2 & 3 Finora**:
  - **Mode Mobile (`< lg`)** menggantikan grid bento desktop dengan alur native fintech:
    1. **Hero Balance Card**: Menampilkan *Sisa / Total Pagu BOSP* (Varian & Tahun aktif), persentase realisasi, tombol *hide/show* saldo, dan strip 2 metrik mini (*Terserap* vs *Sisa Dana*).
    2. **4 Quick Actions**: `RKAS`, `Catat BKU`, `Kwitansi`, `Laporan` (disaring sesuai RBAC).
    3. **Segmented View Switcher** (`Ringkasan` | `Analitik` | `5 Tahun` — menggunakan `PillTabs variant="segmented"`):
       - *Ringkasan*: Daftar **Top Program Belanja** (gaya *Recent Transactions* Finora dengan squircle warna-warni & progress bar) + **Agenda Tahapan BOSP** (Tahap 1, Tahap 2, Penutupan BKU).
       - *Analitik* (Layar 3 Finora): Bar Chart Realisasi Bulanan dengan *floating pill highlight* pada bulan puncak + daftar **Pemanfaatan 8 SNP** dengan Donut Chart & legenda interaktif.
       - *5 Tahun* (Layar 7 Finora): Area Chart tren realisasi 5 tahun + 3 KPI komparasi (Rata-rata, Puncak, Serapan TA Aktif).
  - Desktop (`>= lg`) tetap mempertahankan 3 baris Neo-Bento yang sudah ada.
- **Penatausahaan & BKU (`Pages/Penatausahaan/*`) — Layar 4 Finora**:
  - `Penatausahaan/Index.tsx`: Kartu status 12 bulan BKU (grid 2 kolom warna-warni status: *Selesai / Aktif / Belum Dibuka*) + kartu ringkasan saldo Tunai & Bank + aksi cepat Penerimaan Dana.
  - `Penatausahaan/Bku.tsx`:
    - Hero Saldo Kas & Bank ringkas (collapsible saat scroll) + segmented pill (`Semua | Penerimaan | Belanja | Kas/Bank | Pajak`).
    - Daftar transaksi dikelompokkan per tanggal (*Hari Ini, Kemarin, Tanggal*) dengan `MobileCardList` (ikon squircle kategori, uraian, nomor bukti, nominal warna hijau `+` untuk masuk & gelap/merah `-` untuk keluar).
    - Tap item → `BottomSheet` detail pembelanjaan + aksi (Edit, Lapor Pajak, Hapus).
    - Modal (`KasBankTransferModal`, `DetailPembelanjaanModal`, `TutupBkuModal`, `TrkSaldoAwalModal`, `CheckStsModal`) otomatis menjadi draggable Bottom Sheet di mobile.
  - `Penatausahaan/Rekapitulasi.tsx`: Segmented pill jenis buku (BKU, Bank, Tunai, Pajak, ROB, BHP, BHM, Reg Penutupan, Berita Acara) + card summary + tombol export PDF/Excel sticky.
  - `Penatausahaan/Sts/Index.tsx` & `Dokumen/Index.tsx` (4 tab varian): Mobile Card List + Bottom Sheet form & preview.
- **Penganggaran & RKAS (`Pages/Penganggaran/*`) — Layar 5 Finora**:
  - `Penganggaran/Index.tsx`: Kartu Tahun Anggaran ala Finora *Budget Card* (Pagu + Status Persetujuan + Progress Bar serapan + tombol aksi cepat Buka RKAS / RKAS Perubahan / Ajukan Pengesahan).
  - `Rkas/Index.tsx`, `RkasPerubahan/Index.tsx`, `SilpaRkas/Index.tsx`:
    - Kartu *Ringkasan Pagu vs Dianggarkan vs Sisa* gelap-emerald (Layar 5 Finora) + badge status persetujuan/pergeseran.
    - Pill tabs horizontal untuk 12 bulan (`Jan–Des`) dengan indikator aktif *layoutId*.
    - Daftar item RKAS tampil sebagai `MobileCardList` (Nama Kegiatan, Rekening, Volume × Satuan, Total Rupiah); tap membuka Bottom Sheet Edit/Gabung/Hapus/Review Kepsek.
    - Halaman `Summary.tsx` (dan 9 tab parsial: `TabRkaTahapan`, `TabRkaTahapanV1/V2`, `TabRkaRekap`, `TabRkaBulanan`, `TabRincian`, `TabLembarKerja221`, `TabAlurKas`, `TabGrafik`, `TabRincianPencairan`): Segmented pill switcher + tampilan ringkasan kartu mobile untuk setiap tab & tombol Preview/Export PDF/Excel.

### Wave 3 — Fitur Pelengkap, Persuratan & Cetak SPJ (Layar 6 Finora)
- **`Kwitansi/Index.tsx`** (`TabReguler`, `TabKinerja`, `TabSilpa`, `TabKinerjaSilpa`): Segmented pill 4 varian, daftar kwitansi sebagai kartu berikon squircle + status nomor bukti, multi-select checklist untuk cetak massal, Sticky Action Bar ("Cetak Terpilih" / "Buat Kwitansi"), dan `KwitansiTemplateModal` di Bottom Sheet.
- **`TandaTerima/Index.tsx`** (4 tab varian): Pola identik dengan Kwitansi — Mobile Card List + preview & cetak cepat.
- **`Bast/Index.tsx`** & **`SuratPesanan/Index.tsx`**: Daftar dokumen dengan badge status & penyedia, tap kartu → Bottom Sheet detail/aksi (`ModalDetail*`, `ModalForm*`, `ModalPreview`, `ModalPrintSettings`).
- **`Laporan/Index.tsx`** (`SptjTab`, `SpmthTab`, `Sp2bTab`, `LphTab`, `LaporanModalPrimitives`): Banner header laporan + segmented pill 4 jenis laporan + kartu periode/tahapan + Bottom Sheet pengaturan variabel custom & preview PDF.
- **`CetakSpj/Index.tsx`**:
  - Banner progres kelengkapan berkas SPJ (gaya *Financial Goals* Layar 6 Finora dengan progress bar per komponen).
  - Checklist bundle (`BundleChecklist`) berbasis kartu sentuh lebar, `ExternalAttachmentManager` dengan tombol upload ramah mobile, dan `CoverStudio` (preview sampul responsif + tombol "Ubah Desain Cover" yang membuka `CoverControlPanel` di Bottom Sheet).
- **`PosterTransparansi/Index.tsx`**: Preview poster responsif (*fit-to-width*) dengan tombol *Download PNG* & Bottom Sheet pengatur tema/ukuran kertas.
- **`SkSurat/Index.tsx` & `Show.tsx`**: Grid 2 kolom folder warna-warni (`FolderIconTile`) ala app manager modern + daftar surat berbasis kartu + Bottom Sheet generate dokumen & upload arsip.

### Wave 4 — Profil, Data Master, Integrasi, Transparansi & Sistem (Layar 7 & 8 Finora)
- **`Profile/Edit.tsx` — Layar 8 Finora**:
  - Avatar profil besar + Nama + Email + NPSN Sekolah.
  - **`MobileHealthGauge` ("Skor Kesiapan Akun & Keuangan")**: Kartu gradien emerald gelap dengan circular ring animasi menghitung persentase kesiapan (Profil Sekolah lengkap, 2FA/Security Code aktif, DeepSeek AI terkonfigurasi, Email terverifikasi).
  - Grouped Settings List dengan ikon squircle & chevron: Biodata, Kata Sandi, AI DeepSeek, Kode Keamanan 2FA, Mode Gelap, serta tombol *Keluar Sistem* (pill lembut di bawah, identik referensi Finora). Tap tiap item membuka Bottom Sheet form terkait (`UpdateProfileInformationForm`, `UpdatePasswordForm`, `DeepSeekApiForm`, `SecurityCodeForm`) agar halaman tidak terlalu panjang di mobile.
- **`DataMaster/*`** (`SekolahProfile`, `KodeKegiatan`, `RekeningBelanja`, `DataPtk`):
  - Kartu identitas sekolah & Kop Surat preview responsif.
  - Daftar Kode Kegiatan, Rekening Belanja, dan PTK menggunakan `MobileCardList` + filter tahun/pencarian instan + Bottom Sheet tambah/edit.
- **`ArkasTools/Index.tsx` & `ReferensiKode.tsx`**, **`Integrasi/Sync.tsx` & `Api.tsx`**:
  - Kartu status koneksi ARKAS dengan animasi pulse hidup, progress sinkronisasi real-time, dan pencarian Referensi Kode berbasis kartu.
- **`Transparansi/Index.tsx`** (Portal Publik):
  - Tampilan publik mobile-first dengan Hero Transparansi gradien emerald, kartu realisasi interaktif, explorer RKA Tahapan berbasis kartu accordion, dan poster publik.
- **`ManagementRole/Index.tsx`**, **`Backup/Index.tsx`**, **`NetworkSettings/Index.tsx`**, **`ActivityLogs/Index.tsx`**, **`SystemUpdate/Index.tsx`**:
  - Daftar Role/User, riwayat Backup (dengan status Auto-Backup & Google Drive), konfigurasi jaringan, timeline Log Aktivitas (dikelompokkan per tanggal seperti layar Transactions Finora), dan kartu Update Sistem — seluruhnya memakai `MobileCardList` + `BottomSheet`.

---

## 7. Alur Data, Varian BOSP, Performa & Penanganan Error

1. **Kompatibilitas 4 Varian BOSP (`VariantConfig`)**:
   - Semua link pada `MobileBottomNav`, `MobileAppLauncherSheet`, dan `MobileQuickActions` wajib memakai `useVariantRoute()` atau definisi prefix dari `VariantConfig` / `featureSearchCatalog.ts`.
   - Tidak ada perubahan skema database atau endpoint backend yang merusak; seluruh fitur memakai Inertia props dan endpoint JSON yang sudah tersedia.
2. **Kompatibilitas Preview PDF di Android**:
   - Pada `PdfPreviewModal.tsx` dan modal preview dokumen, di layar `< md` gunakan tinggi layar penuh (`100dvh`) dengan tombol utama **"Unduh / Buka PDF di Browser"** yang selalu terlihat jelas (karena WebView / browser Android sering kali tidak merender `<iframe>` PDF secara inline).
3. **Performa di Perangkat Android Kelas Menengah**:
   - ApexCharts di tab mobile yang tidak aktif tidak di-render sekaligus (conditional mount per tab aktif) untuk menghemat memori dan menjaga 60fps.
   - Stagger animasi dibatasi maksimal 12 kartu pertama dalam viewport; item berikutnya tampil tanpa delay agar *fast scrolling* tetap responsif.
   - Menggunakan `backdrop-blur-md` secukupnya (hanya pada TopBar, BottomNav, dan Sheet backdrop) untuk menghindari overdraw GPU.
4. **Error, Loading & Empty States**:
   - Menyediakan `MobileCardSkeleton` (shimmer lembut) saat pergantian tahun/varian AJAX di Dashboard & pencarian data.
   - Menggunakan `EmptyState` bergaya ilustratif warna lembut dengan CTA langsung saat data bulan/varian kosong.
   - Pesan validasi form tetap tampil tepat di bawah field terkait di dalam Bottom Sheet, dengan auto-scroll ke field error pertama.

---

## 8. Rencana Verifikasi & Kualitas

Setiap gelombang implementasi wajib melewati gerbang verifikasi berikut sebelum berlanjut ke gelombang berikutnya:
1. **TypeScript & Build Check**: `npm run build` (`tsc && vite build`) harus lulus 0 error dan 0 warning TypeScript.
2. **Backend & Regression Suite**: `composer test` harus lulus 100% (memastikan tidak ada perubahan yang merusak route/Inertia test).
3. **Audit Viewport & Responsivitas**:
   - `360×800` (Android kecil — tanpa horizontal overflow, touch target `>= 44px`).
   - `390×844` & `412×915` (Android standar — Bottom Nav, Hero Card, Bottom Sheet drag, Charts).
   - `768×1024` (Tablet portrait — transisi mulus tanpa ruang kosong janggal).
   - `1440×900` (Desktop — verifikasi **0 regresi** pada layout Neo-Bento 80% zoom & floating Sidebar).
4. **Audit Tema & Aksesibilitas**:
   - Uji **Light Mode** dan **Dark Mode** di seluruh komponen mobile baru (kontras teks minimal `4.5:1`).
   - Uji `prefers-reduced-motion: reduce` (semua animasi spring/shimmer berhenti tanpa merusak layout).
   - Uji seluruh 4 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`) dan role berbeda (Bendahara/Admin vs Kepala Sekolah).
