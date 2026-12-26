# Spesifikasi Desain: SIKAS Canvas (Presentasi Interaktif Neo-Bento)

- **Tanggal:** 2026-12-24
- **Status:** Menunggu review akhir sebelum implementasi
- **Ruang Lingkup:** Modul presentasi interaktif lintas 5 varian sumber dana (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`) dan mode gabungan (`all`)

---

## 1. Ringkasan & Tujuan

**SIKAS Canvas** adalah studio dan panggung presentasi interaktif bergaya **Neo-Bento** yang terintegrasi langsung dengan data live SIKAS. Pengguna bebas memilih data apa saja yang ingin dipresentasikan (RKA Tahapan, RKA Tahapan v.1, RKA Tahapan v.2/Perubahan, RKA Rekap, RKA Bulanan, Grafik Anggaran, Alur Kas, Detail Pembayaran, Realisasi BKU, Rekap Kas & Pajak, PBD ARKAS, Sarpras & KIR, hingga Cover, Catatan Rapat, dan Penutup) tanpa harus melakukan screenshot atau menyalin data ke PowerPoint.

Tujuan utama:
1. **Instan & tanpa setup database baru** — buka menu **Canvas**, pilih preset atau blok data, langsung presentasi.
2. **Data selalu live & akurat** — seluruh angka diambil langsung dari model dan service resmi SIKAS (tanpa duplikasi rumus keuangan).
3. **Interaktif di panggung** — mendukung switch **RKAS Awal ↔ Perubahan**, filter **Tahap / Bulan**, **drill-down** baris ke modal rincian, **Mode Privasi** (blur data sensitif), **Overview Grid**, **3 tema instan**, serta **Cetak PDF 16:9**.
4. **Modular, rapi, & ringan** — arsitektur Lazy Modular Block API memastikan muat awal cepat dan perpindahan slide instan (`0ms` dari cache memori).

---

## 2. Keputusan Arsitektur Utama

| Dimensi | Keputusan |
|---|---|
| **Format Presentasi** | Hybrid: Slide Deck **16:9** fokus + overlay **Overview Grid** semua slide |
| **Penyimpanan Susunan** | **Mode Instan** — tanpa tabel/migrasi database baru; draf terakhir (slide, judul, catatan, tema, tahun, varian) tersimpan otomatis di `localStorage` (`sikas_canvas_draft_v1`) dengan tombol Reset/Preset |
| **Pengambilan Data** | **Lazy Modular Block API** (`CanvasDataService` + `CanvasController`), di-cache di memori React per kunci `(blockKey, year, variant, rkas_mode, tahap, bulan)` |
| **Cakupan Data** | Lengkap lintas 5 varian BOSP/BOSDA + mode `all` (Gabungan 5 Varian) + PBD ARKAS + Sarpras & KIR + Slide Kustom |
| **Penyusunan Slide** | Katalog 1-Klik + 4 Preset Rapat + Susun Urutan + Layout **1 blok penuh** atau **2 blok berdampingan (split Bento)** per slide + Slide Catatan Kustom |
| **Tema Presentasi** | 3 tema instan: **Aurora Light**, **Midnight Obsidian**, **Emerald Formal** |
| **Lokasi Menu & RBAC** | Menu Utama **Canvas** di Sidebar (`Presentation` icon). Modul `canvas` di `PermissionCatalog` (`group: 'Menu Utama'`, `supports_write: false`), aktif default untuk `bendahara` dan `kepala_sekolah` |
| **Output Cetak** | `@media print` khusus slide deck landscape 16:9 (1 slide = 1 halaman PDF lewat dialog cetak browser) |

---

## 3. Katalog 16 Blok Presentasi Modular

Setiap blok memiliki `key`, `label`, `category`, `icon`, `supportsSplit` (dapat dipasangkan 2 blok dalam 1 slide), `supportsRkasMode`, `supportsTahapBulan`, dan `supportsDrilldown`.

### A. Pembuka & Kustom (3 blok)
1. **`cover_sekolah`** — *Cover Presentasi Sekolah*
   - Data: `SekolahProfile` (`nama_sekolah`, `npsn`, `alamat`, `kecamatan`, `kabupaten_kota`) + metadata konteks (tahun, varian, mode RKAS).
   - Kustomisasi: judul rapat, subjudul, pemateri, tanggal rapat.
2. **`ringkasan_eksekutif`** — *Ringkasan Eksekutif Lintas 5 Varian*
   - Data: agregasi per varian (`pagu_anggaran`, `total_rencana`, `realisasi_bku`, `sisa_kas`, `% serapan`) untuk tahun terpilih.
   - Visual: 4 kartu KPI Bento + grafik batang perbandingan pagu vs realisasi per varian + kartu ringkas 5 varian (klik untuk filter varian).
3. **`catatan_rapat`** — *Agenda & Catatan Keputusan Rapat*
   - Data: lokal (tersimpan di `localStorage` draf), bebas diedit judul & daftar poin bullet langsung dari Studio maupun saat rapat.

### B. Penganggaran & RKAS (8 blok)
4. **`rka_tahapan`** — *RKA Tahapan (Hierarki Kegiatan)*
   - Sumber: model `rkas` / `rkas_perubahan` (dan `bosda_rkas` sesuai varian), dikelompokkan berdasarkan Program (`kode_keg` 2 digit) → Kegiatan → rincian Tahap 1, Tahap 2, dan Total.
   - Interaksi: cari cepat, collapse/expand program, **drill-down** klik kegiatan untuk melihat rincian uraian, volume, satuan, harga satuan, dan alokasi bulan di `CanvasDrilldownModal`.
5. **`rka_tahapan_v1`** — *RKA Tahapan v.1 (Per SNP / Standar)*
   - Sumber: agregasi komponen SNP (`kode_keg` 1–8 / label standar pendidikan) per Tahap 1, Tahap 2, Total, dan persentase terhadap total belanja.
   - Visual: donut/bar distribusi SNP + tabel ringkas terurut.
6. **`rka_tahapan_v2`** — *RKA Tahapan v.2 (Perbandingan Perubahan)*
   - Sumber: membandingkan `rkas` (Murni) vs `rkas_perubahan` (Perubahan) per kegiatan/rekening beserta nominal dan persen selisih (`+` hijau, `-` rose, `0` netral).
   - Catatan: menampilkan pesan informatif yang rapi bila varian/tahun belum memiliki data RKAS Perubahan (mis. BOSDA atau SiLPA).
7. **`rka_rekap`** — *RKA Rekap (Belanja Operasi & Modal)*
   - Sumber: **`RkaRekapService::buildRekapData()`** secara langsung (tanpa rumus duplikat).
   - Visual: KPI Belanja Operasi vs Belanja Modal vs Lainnya + donut proporsi + tabel kode rekening hierarkis.
8. **`rka_bulanan`** — *RKA Bulanan (Jan–Des)*
   - Sumber: agregasi nominal rencana per bulan (Januari–Desember) dari `rkas` / `rkas_perubahan`.
   - Visual: grafik kolom ApexCharts 12 bulan + tabel ringkas Tahap 1 vs Tahap 2.
9. **`grafik_anggaran`** — *Grafik Analisis Anggaran*
   - Sumber: agregasi Top 10 kegiatan terbesar, distribusi per jenis belanja (Operasi/Modal/Buku/Honor), dan per SNP.
   - Interaksi: toggle tampilan grafik langsung di slide (*Per SNP* / *Top 10 Kegiatan* / *Jenis Belanja*).
10. **`alur_kas`** — *Alur Kas (Rencana Cashflow)*
    - Sumber: `penerimaan_danas` (Tahap 1, Tahap 2, Saldo Awal jika ada) disandingkan dengan rencana keluar bulanan dari RKAS untuk menghitung proyeksi saldo kumulatif per bulan.
    - Visual: grafik kombinasi Area/Line (Saldo Kumulatif) + Bar (Masuk vs Keluar).
11. **`detail_pembayaran`** — *Rincian Pencairan & Detail Pembayaran*
    - Sumber: **`RkasPaymentDetailService::build()`** secara langsung.
    - Visual: 4 KPI (Total Bruto, Total Pajak, Total Netto, Jumlah Penerima), sebaran bank, Top 10 penerima, & tabel penerima (mendukung **Mode Privasi** blur nama/rekening).
    - Interaksi: filter `tahap` & `bulan` live di layar + **drill-down** klik penerima untuk melihat rincian rekening & daftar item.

### C. Penatausahaan & Realisasi BKU (2 blok)
12. **`realisasi_bku`** — *Realisasi & Serapan BKU Bulanan*
    - Sumber: perbandingan rencana bulanan (`rkas`/`rkas_perubahan`) vs transaksi belanja aktual `buku_kas_umums` (menghindari setoran/penerimaan/penarikan internal), lengkap persentase serapan kumulatif.
    - Visual: KPI Pagu/Rencana/Realisasi/Sisa + grafik batang ganda Rencana vs Realisasi Jan–Des.
13. **`rekap_kas_pajak`** — *Rekapitulasi Kas & Kepatuhan Pajak*
    - Sumber: ringkasan `penerimaan_danas`, total belanja tunai/non-tunai, saldo kas bank & tunai indikatif, rekap pajak (PPN, PPh 21/22/23, Pajak Daerah — Terpungut vs Terlapor vs Belum Lapor), serta 8 transaksi belanja terbesar.

### D. PBD ARKAS & Sarpras (2 blok)
14. **`ringkasan_pbd`** — *Ringkasan PBD & Rapor Pendidikan*
    - Sumber: `PbdPlan` terbaru (sesuai tahun perencanaan atau tahun terbaru tersedia) beserta `indicators`, `rkjpItems`, dan `arkasItems`.
    - Visual: capaian indikator (Baik/Sedang/Kurang), jumlah & estimasi total rancangan ARKAS, serta daftar kegiatan benahi prioritas.
15. **`ringkasan_sarpras`** — *Ringkasan Sarpras, KIR & Usulan Kebutuhan*
    - Sumber: `SarprasRuangan`, `SarprasBarang` (aktif), dan `SarprasKebutuhan`.
    - Visual: 4 KPI aset (Ruangan, Total Unit, % Baik, Nilai Perolehan), grafik kondisi per kategori KIB (`Baik / RR / RB`), daftar aset rusak berat prioritas, dan ringkasan estimasi usulan kebutuhan.

### E. Penutup (1 blok)
16. **`penutup_pengesahan`** — *Penutup & Pengesahan Rapat*
    - Data: ringkasan pesan penutup + identitas penandatangan (`kepala_sekolah`, `nip_kepala_sekolah`, `bendahara`, `nip_bendahara`, `komite`) dari `Penganggaran` aktif sesuai varian & tahun terpilih.

---

## 4. 4 Preset Paket Rapat 1-Klik

1. **Rapat Komite & Pengesahan RKAS**
   - `cover_sekolah` → `ringkasan_eksekutif` → `rka_tahapan` → `rka_tahapan_v1` → `rka_rekap` → `grafik_anggaran` → `detail_pembayaran` → `penutup_pengesahan`
2. **Evaluasi RKAS Perubahan**
   - `cover_sekolah` → `ringkasan_eksekutif` → `rka_tahapan_v2` → `rka_bulanan` → `alur_kas` → `catatan_rapat` → `penutup_pengesahan`
3. **Laporan Realisasi & Pertanggungjawaban BKU**
   - `cover_sekolah` → `ringkasan_eksekutif` → `realisasi_bku` → `rekap_kas_pajak` → `detail_pembayaran` → `penutup_pengesahan`
4. **Paparan Lengkap Manajemen Sekolah**
   - `cover_sekolah` → `ringkasan_eksekutif` → `rka_tahapan` → `realisasi_bku` → `ringkasan_pbd` → `ringkasan_sarpras` → `penutup_pengesahan`

---

## 5. Kontrak API Backend & Hak Akses

### Route (`routes/web.php`)
Ditempatkan di dalam grup `auth` (bukan di `routes/variant.php` karena Canvas mencakup lintas 5 varian dan mode gabungan):
- `GET /canvas` → `CanvasController@index` (`name: canvas.index`)
- `GET /canvas/block/{blockKey}` → `CanvasController@block` (`name: canvas.block`)

### RBAC (`app/Config/PermissionCatalog.php`)
- Tambah modul baru di grup `'Menu Utama'`:
  - `key`: `'canvas'`
  - `label`: `'Canvas Presentasi'`
  - `description`: `'Studio & panggung presentasi interaktif berbasis data live SIKAS lintas 5 varian.'`
  - `supports_write`: `false`
- Mapping prefix di `PermissionCatalog`: `'canvas' => 'canvas'` (`LEVEL_READ`).
- Default aktif (`LEVEL_READ`) untuk role `bendahara` dan `kepala_sekolah` (serta `admin`/`superadmin` mengikuti mekanisme default). Role dengan level `none` mendapat `403`.
- Isolasi data di `CanvasDataService`: saat memanggil blok tertentu, data dihitung sesuai varian & tahun yang diminta; bila data untuk blok/tahun tersebut belum tersedia (mis. tidak ada PBD atau tidak ada Perubahan), API tetap mengembalikan `200` dengan `empty: true` dan `message` berbahasa Indonesia yang ramah (bukan `500`/`404`).

### Payload `GET /canvas` (`Canvas/Index` props)
- `sekolah`: `{ nama_sekolah, npsn, alamat, kecamatan, kabupaten_kota, provinsi }`
- `years`: daftar tahun anggaran terurut menurun (unik lintas 5 varian + `pbd_plans`).
- `availability`: peta `year -> variant -> { penganggaran_id, has_awal, has_perubahan, has_bku, pagu }`.
- `variants`: metadata 5 varian dari `VariantConfig::VARIANTS` (`key`, `title`) + `all` (`Gabungan 5 Varian`).
- `defaultYear`, `defaultVariant`, `defaultRkasMode`.

### Payload `GET /canvas/block/{blockKey}`
- **Query Params:**
  - `year` (int, wajib; fallback ke tahun terbaru)
  - `variant` (`reguler|kinerja|silpa|kinerja_silpa|bosda|all`, default `reguler`)
  - `rkas_mode` (`awal|perubahan`, default `awal`)
  - `tahap` (`all|1|2`, default `all`)
  - `bulan` (`Semua` atau `Januari..Desember`, default `Semua`)
- **Response JSON:**
  ```json
  {
    "success": true,
    "block_key": "rka_tahapan",
    "meta": {
      "year": 2026,
      "variant": "reguler",
      "variant_title": "BOSP Reguler",
      "rkas_mode": "awal",
      "tahap": "all",
      "bulan": "Semua",
      "updated_at": "2026-12-24T10:20:00+08:00"
    },
    "empty": false,
    "message": null,
    "data": {}
  }
  ```

---

## 6. Struktur File & Komponen Modular

### Backend
- `app/Http/Controllers/CanvasController.php` — validasi query, render Inertia `Canvas/Index`, endpoint JSON `block()`.
- `app/Services/Canvas/CanvasDataService.php` — orkestrasi pengambilan data blok modular dengan memanfaatkan `VariantConfig`, `RkaRekapService`, `RkasPaymentDetailService`, model `PbdPlan`, dan model `Sarpras*`.
- `app/Config/PermissionCatalog.php` — pendaftaran modul `canvas` & default akses.
- `routes/web.php` — route `canvas.index` dan `canvas.block`.

### Frontend (`resources/js/Pages/Canvas/`)
- `Index.tsx` — shell utama Canvas (Konteks Tahun/Varian/RKAS Mode, switcher Studio ↔ Presentasi Fullscreen, `localStorage` auto-save, cache data blok di memori, tombol Cetak PDF 16:9).
- `types.ts` — tipe TypeScript ketat untuk `CanvasSlide`, `CanvasBlockKey`, `CanvasContextParams`, `CanvasThemeKey`, `CanvasDeckState`, dan payload blok.
- `catalog.ts` — definisi 16 blok + 4 preset rapat siap pakai.
- `themes.ts` — konfigurasi kelas Tailwind & warna grafik ApexCharts untuk 3 tema:
  - `aurora_light`: kanvas aurora terang Neo-Bento khas SIKAS.
  - `midnight_obsidian`: gelap slate/obsidian dengan aksen lime & violet (nyaman di proyektor ruang gelap).
  - `emerald_formal`: hijau zamrud gelap-putih dengan aksen emas lembut (formal untuk Komite & Dinas).
- `Partials/CanvasStudioSidebar.tsx` — katalog blok berkategori + pencarian + daftar Preset 1-Klik.
- `Partials/CanvasSlideFilmstrip.tsx` — daftar slide aktif (klik untuk pilih, geser naik/turun, duplikat, hapus, tambah blok ke-2 untuk mode split 2 kolom, tambah slide baru).
- `Partials/CanvasPresentationStage.tsx` — mode layar penuh 16:9, transisi Framer Motion (`prefers-reduced-motion` aware), keyboard navigation (`←/→/Space`, `O`, `F`, `P`, `Esc`), toolbar melayang auto-hide, kontrol live (`RKAS Awal ↔ Perubahan`, filter `Tahap`/`Bulan`, ganti tema, `Mode Privasi` blur), dan overlay **Overview Grid**.
- `Partials/CanvasBlockRenderer.tsx` — pemeta `block_key` → komponen blok beserta loading skeleton, empty state ramah, dan error retry.
- `Partials/Blocks/ExecutiveBlocks.tsx` — `cover_sekolah`, `ringkasan_eksekutif`, `catatan_rapat`, `penutup_pengesahan`.
- `Partials/Blocks/RkasBlocks.tsx` — `rka_tahapan`, `rka_tahapan_v1`, `rka_tahapan_v2`, `rka_rekap`, `rka_bulanan`, `grafik_anggaran`, `alur_kas`, `detail_pembayaran`.
- `Partials/Blocks/BkuBlocks.tsx` — `realisasi_bku`, `rekap_kas_pajak`.
- `Partials/Blocks/SchoolBlocks.tsx` — `ringkasan_pbd`, `ringkasan_sarpras`.
- `Partials/CanvasDrilldownModal.tsx` — modal detail interaktif di atas slide untuk rincian kegiatan RKA Tahapan dan rincian penerima Detail Pembayaran.
- `resources/js/Components/Sidebar.tsx` — tautan menu utama **Canvas** (ikon `Presentation`).

---

## 7. Desain Visual Neo-Bento, Privasi & Cetak PDF 16:9

- **Rasio Slide 16:9 responsif:** di Mode Studio menyesuaikan lebar panel tengah; di Mode Presentasi memanfaatkan layar penuh secara proporsional tanpa overflow vertikal/horizontal yang memotong konten.
- **Angka tabular (`sikas-num`)** di seluruh nominal Rupiah, persentase, dan tabel.
- **Mode Privasi (`P`):** menambahkan kelas blur selektif pada nama penerima, nomor rekening, dan identitas sensitif (tetap bisa dibuka per item dengan hover saat dibutuhkan).
- **Cetak / Simpan PDF 16:9:** menyiapkan container khusus `print:block` yang merender seluruh slide berurutan dengan `@page { size: 16in 9in; margin: 0; }` dan `break-after: page` per slide serta warna tema terjaga (`print-color-adjust: exact`).
- **Auto-Draft `localStorage`:** menyimpan struktur slide, catatan rapat, tema, dan konteks terakhir secara aman dengan `try/catch` serta validasi versi skema (`v1`). Jika korup atau tidak valid, otomatis fallback ke preset default tanpa crash.

---

## 8. Penanganan Error & Edge Cases

- **Data tidak tersedia** (mis. varian belum diinput pada tahun tersebut, BOSDA tidak punya RKAS Perubahan, PBD belum dibuat, Sarpras masih kosong) → blok menampilkan `EmptyState` ramah khas SIKAS di dalam slide tanpa merusak presentasi.
- **`blockKey` tidak dikenal** → `CanvasController::block()` mengembalikan `404` JSON.
- **Kegagalan jaringan saat memuat blok** → kartu blok menampilkan pesan error ringkas + tombol **Coba Lagi**, sementara slide lain tetap berjalan normal dari cache.
- **Keyboard shortcuts** tidak aktif ketika fokus sedang berada di `<input>`, `<textarea>`, atau `<select>` (agar saat mengedit judul/catatan rapat tidak memicu pindah slide).

---

## 9. Rencana Pengujian & Verifikasi

1. **`tests/Feature/CanvasFeatureTest.php`:**
   - RBAC: `bendahara` & `kepala_sekolah` mendapat `200` pada `canvas.index` dan `canvas.block`; role dengan izin `canvas: none` mendapat `403`.
   - Validasi `blockKey` tidak valid → `404`.
   - Verifikasi struktur JSON seluruh blok utama (`ringkasan_eksekutif`, `rka_tahapan`, `rka_tahapan_v1`, `rka_tahapan_v2`, `rka_rekap`, `rka_bulanan`, `grafik_anggaran`, `alur_kas`, `detail_pembayaran`, `realisasi_bku`, `rekap_kas_pajak`, `ringkasan_pbd`, `ringkasan_sarpras`, `penutup_pengesahan`).
   - Uji mode `reguler`, `kinerja`, `bosda`, `all`, serta `rkas_mode=perubahan` dan fallback ramah saat data Perubahan/PBD/Sarpras kosong.
2. **Code Style & Build:**
   - `php vendor/bin/pint --test` pada seluruh file PHP baru/diubah.
   - `npm run build` (`tsc && vite build`) harus lulus `exit 0` tanpa error TypeScript.
3. **Smoke Test Live PostgreSQL:**
   - Memastikan `GET /canvas` dan blok-blok utama mengembalikan `200` pada data riil lokal PostgreSQL tanpa error SQL.
