# Spesifikasi Desain: Modul Sarpras & KIR Sekolah (SIKAS)

- **Tanggal:** 2026-12-23
- **Status:** Draft untuk review pengguna
- **Cakupan:** Fase 1 — Inti Sarpras Terpadu (Master Ruangan, Inventaris Barang Hybrid, KIR per Ruangan, Riwayat Mutasi & Kondisi, Usulan Kebutuhan Sarpras, Integrasi Dapodik / BKU Lintas Varian / SSH ARKAS / PBD ARKAS, Cetak PDF/Excel, dan Stiker Label QR Code)

---

## 1. Ringkasan & Tujuan Bisnis

Modul **Sarpras & KIR** mengelola siklus hidup sarana dan prasarana sekolah secara terpadu di dalam SIKAS, menghubungkan hulu pencatatan aset (Profil Dapodik & transaksi belanja BKU lintas sumber dana) dengan hilir perencanaan anggaran (Usulan Kebutuhan → PBD ARKAS).

Tujuan utama:
1. Menyediakan satu sumber kebenaran (**Master Ruangan** dan **Inventaris Barang**) yang bersifat kumulatif lintas tahun anggaran.
2. Menghilangkan input berulang dengan **Impor Excel Profil Dapodik** dan **Tarik Transaksi BKU lintas varian** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).
3. Menjaga akurasi fisik & riwayat aset melalui **pola pencatatan hybrid** (`batch` untuk barang massal, `unit` untuk elektronik/aset khusus) dan log mutasi atomik (`DB::transaction`).
4. Menghasilkan dokumen resmi siap cetak: **KIR per Ruangan (PDF/Excel)**, **Buku Inventaris Sekolah (PDF/Excel)**, **Daftar Usulan Kebutuhan Sarpras (PDF/Excel)**, serta **Stiker Label Inventaris & QR Code (PDF Grid A4 offline)**.
5. Mengubah temuan kerusakan aset/ruangan menjadi **Usulan Kebutuhan Sarpras** yang terhubung ke referensi harga **SSH ARKAS** dan dapat langsung dikirim ke **PBD ARKAS** (`PbdPlan` draft).

---

## 2. Keputusan Arsitektur Utama

### 2.1 Cakupan Data Global (Lintas-Tahun & Lintas-Varian)
- Ruangan dan aset sekolah bersifat kumulatif dan tidak hilang saat berganti tahun anggaran maupun berpindah varian dana BOSP.
- Seluruh route modul didaftarkan di `routes/web.php` (bukan di `routes/variant.php`).
- Setiap baris inventaris tetap menyimpan jejak asal sumber dana (`asal_perolehan`), tahun perolehan (`tahun_perolehan`), serta tautan sumber BKU (`source_variant`, `source_bku_id`, `source_bku_detail_id`).

### 2.2 Hak Akses (RBAC) & Navigasi
- Menambahkan modul baru `sarpras` pada `App\Config\PermissionCatalog::modules()`:
  - `key`: `'sarpras'`
  - `label`: `'Sarpras & KIR'`
  - `group`: `'Menu Utama'` (ditempatkan tepat setelah `'pbd_arkas'` agar alur Perencanaan–Keuangan–Aset berurutan)
  - `supports_write`: `true` (mendukung level `none`, `read`, `write`)
- Pengguna level `read`: dapat melihat ringkasan, ruangan, inventaris, riwayat mutasi, usulan kebutuhan, serta mengunduh PDF/Excel/stiker QR.
- Pengguna level `write`: dapat menambah/mengubah ruangan & barang, impor Dapodik, tarik BKU, melakukan mutasi/perbaikan/penghapusan, mengelola usulan kebutuhan, serta mengirim usulan ke PBD ARKAS (tetap mematuhi izin `pbd_arkas` write saat mendorong ke `PbdPlan`).
- Satu item sidebar baru **`Sarpras & KIR`** yang mengarah ke halaman 5-tab `resources/js/Pages/Sarpras/Index.tsx`.

### 2.3 Pola Granularitas Hybrid (`tracking_mode`)
- **`batch` (barang massal):** Satu baris mewakili kelompok barang sejenis di ruangan tertentu (contoh: 30 kursi siswa, 15 meja, 200 buku).
  - Menyimpan pecahan kondisi: `jumlah_baik`, `jumlah_rusak_ringan`, `jumlah_rusak_berat`.
  - Menyimpan rentang register: `register_awal` s.d. `register_akhir` (ditampilkan 4 digit, mis. `0001–0030`).
- **`unit` (aset bernilai / elektronik):** Satu baris mewakili 1 fisik barang (contoh: laptop, proyektor, printer, AC, scanner).
  - `jumlah_total` wajib `1`, dengan salah satu dari `jumlah_baik`, `jumlah_rusak_ringan`, atau `jumlah_rusak_berat` bernilai `1`.
  - `register_awal = register_akhir`, mendukung `no_seri_pabrik`, spesifikasi detail, foto fisik, dan QR Code individual.
- **Opsi "Pecah per Unit" saat tarik BKU:** Jika satu baris nota BKU berisi `qty = 5` laptop, pengguna dapat memilih:
  - Simpan sebagai **1 baris `batch`** (`jumlah_total = 5`, register `0001–0005`), atau
  - **Pecah menjadi 5 baris `unit`** (`jumlah_total = 1` per baris, register berurutan `0001`, `0002`, `0003`, `0004`, `0005`).

### 2.4 Klasifikasi KIB Siap-Ekspansi
Seluruh baris `sarpras_barangs` wajib memiliki `kategori_kib`:
- `kib_a` — Tanah
- `kib_b` — Peralatan & Mesin (default untuk elektronik, meubelair, alat lab, kendaraan)
- `kib_c` — Gedung & Bangunan
- `kib_d` — Jalan, Irigasi & Jaringan
- `kib_e` — Aset Tetap Lainnya (buku perpustakaan, alat seni/olahraga)
- `ekstrakomptabel` — Barang di luar batas kapitalisasi modal yang tetap dicatat pada KIR (mis. jam dinding, tempat sampah, kipas angin kecil, alat peraga ringan)

Struktur ini memungkinkan penambahan laporan KIB A–E penuh di Fase 2 tanpa migrasi ulang tabel inti.

---

## 3. Skema Database (4 Tabel Inti)

Seluruh migrasi ditulis kompatibel dengan **PostgreSQL** (produksi/lokal) dan **SQLite `:memory:`** (PHPUnit).

### 3.1 `sarpras_ruangans` (Master Ruangan / Prasarana)

| Kolom | Tipe | Null | Default / Indeks | Keterangan |
|---|---|---|---|---|
| `id` | `bigIncrements` | No | PK | ID internal |
| `kode_ruangan` | `string(40)` | No | `unique` | Kode unik ruangan (mis. `R-01`, `KLS-7A`, `LAB-IPA`) |
| `nama_ruangan` | `string(160)` | No | `index` | Nama resmi ruangan |
| `jenis_ruangan` | `string(40)` | No | `'lainnya'` | Enum aplikasi: `kelas`, `guru`, `kepsek`, `tu`, `perpustakaan`, `lab`, `uks`, `ibadah`, `sanitasi`, `gudang`, `lainnya` |
| `gedung` | `string(80)` | Yes | `null` | Nama/kode gedung |
| `lantai` | `string(20)` | Yes | `null` | Nomor/label lantai |
| `panjang_m` | `decimal(8,2)` | Yes | `null` | Panjang ruangan (meter) |
| `lebar_m` | `decimal(8,2)` | Yes | `null` | Lebar ruangan (meter) |
| `luas_m2` | `decimal(10,2)` | Yes | `null` | Luas ruangan (m²), dihitung otomatis jika panjang & lebar tersedia |
| `kondisi_ruangan` | `string(25)` | No | `'baik'` | `baik`, `rusak_ringan`, `rusak_sedang`, `rusak_berat` |
| `penanggung_jawab_ptk_id` | `foreignId` | Yes | `null`, FK → `ref_ptks.id` (`nullOnDelete`) | Wali kelas / PJ ruangan |
| `penanggung_jawab_nama` | `string(160)` | Yes | `null` | Snapshot/fallback nama PJ jika bukan dari `ref_ptks` |
| `penanggung_jawab_nip` | `string(50)` | Yes | `null` | Snapshot/fallback NIP PJ |
| `dapodik_signature` | `string(64)` | Yes | `null`, `index` | Hash SHA-256 kunci ruangan Dapodik agar impor ulang idempoten |
| `is_active` | `boolean` | No | `true`, `index` | Status aktif ruangan |
| `keterangan` | `text` | Yes | `null` | Catatan tambahan |
| `created_by`, `updated_by` | `foreignId` | Yes | `null`, FK → `users.id` (`nullOnDelete`) | Jejak pengguna |
| `timestamps` | `timestamps` | No | — | `created_at`, `updated_at` |

### 3.2 `sarpras_barangs` (Inventaris Barang — Pola Hybrid)

| Kolom | Tipe | Null | Default / Indeks | Keterangan |
|---|---|---|---|---|
| `id` | `bigIncrements` | No | PK | ID internal |
| `ruangan_id` | `foreignId` | Yes | `null`, FK → `sarpras_ruangans.id` (`nullOnDelete`), `index` | Ruangan saat ini (`null` = belum ditempatkan / gudang umum) |
| `kode_barang` | `string(60)` | No | `index` | Kode klasifikasi BMD/aset (atau kode otomatis `INV-{KIB}-{NNN}`) |
| `kategori_kib` | `string(25)` | No | `'kib_b'`, `index` | `kib_a`, `kib_b`, `kib_c`, `kib_d`, `kib_e`, `ekstrakomptabel` |
| `tracking_mode` | `string(15)` | No | `'batch'` | `batch` atau `unit` |
| `register_awal` | `unsignedInteger` | No | `1` | Nomor register awal dalam kelompok `(kode_barang, tahun_perolehan)` |
| `register_akhir` | `unsignedInteger` | No | `1` | Nomor register akhir (`= register_awal` untuk mode `unit`) |
| `nama_barang` | `string(255)` | No | `index` | Jenis / nama barang |
| `merk_model` | `string(160)` | Yes | `null` | Merk / tipe / model |
| `no_seri_pabrik` | `string(120)` | Yes | `null` | Nomor seri (khusus elektronik/unit) |
| `ukuran` | `string(100)` | Yes | `null` | Ukuran (kolom resmi KIR Permendagri) |
| `bahan` | `string(100)` | Yes | `null` | Bahan (kolom resmi KIR Permendagri) |
| `tahun_perolehan` | `unsignedSmallInteger` | No | `index` | Tahun pembelian / pembuatan |
| `asal_perolehan` | `string(40)` | No | `'bosp_reguler'`, `index` | `bosp_reguler`, `bosp_kinerja`, `silpa`, `kinerja_silpa`, `bosda`, `dak`, `blockgrant`, `hibah`, `komite`, `lainnya` |
| `harga_satuan` | `decimal(15,2)` | No | `0` | Nilai perolehan per satuan |
| `total_harga` | `decimal(15,2)` | No | `0` | Dihitung otomatis di server: `round(jumlah_total * harga_satuan, 2)` |
| `jumlah_total` | `unsignedInteger` | No | `1` | Total fisik pada baris ini |
| `jumlah_baik` | `unsignedInteger` | No | `1` | Kondisi Baik (B) |
| `jumlah_rusak_ringan` | `unsignedInteger` | No | `0` | Kondisi Kurang Baik / Rusak Ringan (KB/RR) |
| `jumlah_rusak_berat` | `unsignedInteger` | No | `0` | Kondisi Rusak Berat (RB) |
| `status_aset` | `string(25)` | No | `'aktif'`, `index` | `aktif`, `diusulkan_hapus`, `dihapuskan` |
| `qr_token` | `string(32)` | No | `unique` | Token acak pendek (URL-safe) untuk stiker QR Code |
| `foto_path` | `string(255)` | Yes | `null` | Path foto barang pada disk `public` |
| `source_type` | `string(20)` | No | `'manual'`, `index` | `manual`, `bku`, `dapodik` |
| `source_variant` | `string(25)` | Yes | `null`, `index` | `reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda` |
| `source_bku_id` | `unsignedBigInteger` | Yes | `null`, `index` | ID header transaksi BKU asal |
| `source_bku_detail_id` | `unsignedBigInteger` | Yes | `null`, `index` | ID baris rincian BKU (`*buku_kas_umum_uraian_details.id`) |
| `no_bukti_perolehan` | `string(120)` | Yes | `null` | No. nota / BAST / SK Bantuan |
| `dapodik_signature` | `string(64)` | Yes | `null`, `index` | Hash SHA-256 item Sarana Dapodik agar impor ulang idempoten |
| `keterangan` | `text` | Yes | `null` | Keterangan tambahan |
| `created_by`, `updated_by` | `foreignId` | Yes | `null`, FK → `users.id` (`nullOnDelete`) | Jejak pengguna |
| `timestamps` | `timestamps` | No | — | `created_at`, `updated_at` |

**Indeks gabungan wajib:**
- `sarpras_barangs_source_bku_idx` pada `(source_variant, source_bku_detail_id)`
- `sarpras_barangs_register_idx` pada `(kode_barang, tahun_perolehan, register_akhir)`

**Invarian wajib (divalidasi di Model `saving` & Service):**
1. `jumlah_total === jumlah_baik + jumlah_rusak_ringan + jumlah_rusak_berat`.
2. Jika `tracking_mode === 'unit'`, maka `jumlah_total === 1` dan `register_akhir === register_awal`.
3. Jika `tracking_mode === 'batch'`, maka `jumlah_total >= 1` dan `register_akhir >= register_awal`.
4. `total_harga = round(jumlah_total * harga_satuan, 2)`.
5. `qr_token` terisi otomatis saat `creating` jika kosong.
6. Barang dengan `status_aset === 'dihapuskan'` tidak ditampilkan di KIR aktif dan Buku Inventaris aktif (tetap tampil pada filter Arsip/Audit).

### 3.3 `sarpras_mutasis` (Riwayat Mutasi, Kondisi, Perbaikan & Penghapusan)

| Kolom | Tipe | Null | Default / Indeks | Keterangan |
|---|---|---|---|---|
| `id` | `bigIncrements` | No | PK | ID log |
| `barang_id` | `foreignId` | No | FK → `sarpras_barangs.id` (`cascadeOnDelete`), `index` | Barang sumber |
| `barang_tujuan_id` | `foreignId` | Yes | `null`, FK → `sarpras_barangs.id` (`nullOnDelete`) | Baris hasil split jika pindah ruangan parsial |
| `jenis_mutasi` | `string(30)` | No | `index` | `perolehan`, `pindah_ruangan`, `ubah_kondisi`, `perbaikan`, `penghapusan`, `pemulihan` |
| `tanggal_mutasi` | `date` | No | `index` | Tanggal kejadian |
| `dari_ruangan_id` | `foreignId` | Yes | `null`, FK → `sarpras_ruangans.id` (`nullOnDelete`) | Ruangan asal |
| `ke_ruangan_id` | `foreignId` | Yes | `null`, FK → `sarpras_ruangans.id` (`nullOnDelete`) | Ruangan tujuan |
| `jumlah_diproses` | `unsignedInteger` | No | `1` | Jumlah unit yang terkena mutasi |
| `kondisi_sebelum` | `string(120)` | Yes | `null` | Ringkasan kondisi sebelum mutasi (mis. `B:10, RR:0, RB:0`) |
| `kondisi_sesudah` | `string(120)` | Yes | `null` | Ringkasan kondisi sesudah mutasi (mis. `B:8, RR:1, RB:1`) |
| `biaya_perbaikan` | `decimal(15,2)` | Yes | `null` | Biaya servis/pemeliharaan (jika `jenis_mutasi = 'perbaikan'`) |
| `no_dokumen` | `string(120)` | Yes | `null` | No. BA Mutasi / BA Penghapusan / Nota Servis |
| `catatan` | `text` | Yes | `null` | Alasan / kronologi |
| `created_by` | `foreignId` | Yes | `null`, FK → `users.id` (`nullOnDelete`) | Pelaku aksi |
| `timestamps` | `timestamps` | No | — | `created_at`, `updated_at` |

### 3.4 `sarpras_kebutuhans` (Daftar Usulan Kebutuhan Sarpras)

| Kolom | Tipe | Null | Default / Indeks | Keterangan |
|---|---|---|---|---|
| `id` | `bigIncrements` | No | PK | ID usulan |
| `tahun_rencana` | `unsignedSmallInteger` | No | `index` | Tahun anggaran target (mis. `2027`) |
| `ruangan_id` | `foreignId` | Yes | `null`, FK → `sarpras_ruangans.id` (`nullOnDelete`) | Ruangan yang membutuhkan |
| `barang_referensi_id` | `foreignId` | Yes | `null`, FK → `sarpras_barangs.id` (`nullOnDelete`) | Barang rusak berat asal (untuk auto-saran & anti-duplikat) |
| `jenis_kebutuhan` | `string(30)` | No | `index` | `pengadaan_baru`, `penggantian_rusak`, `rehabilitasi_ruang`, `pemeliharaan` |
| `kategori_kib` | `string(25)` | No | `'kib_b'` | Klasifikasi aset target |
| `nama_kebutuhan` | `string(255)` | No | — | Nama barang / pekerjaan yang diusulkan |
| `spesifikasi` | `text` | Yes | `null` | Spesifikasi teknis |
| `volume` | `decimal(10,2)` | No | `1` | Volume usulan |
| `satuan` | `string(50)` | No | `'unit'` | Satuan |
| `estimasi_harga_satuan` | `decimal(15,2)` | No | `0` | Estimasi harga satuan (dapat diambil dari SSH ARKAS) |
| `estimasi_total` | `decimal(15,2)` | No | `0` | Dihitung otomatis di server: `round(volume * estimasi_harga_satuan, 2)` |
| `id_barang_ssh` | `string(80)` | Yes | `null` | Referensi ID barang SSH ARKAS |
| `kode_rekening_ref` | `string(60)` | Yes | `null` | Kode rekening belanja acuan (mis. `5.2.02.10.01.0002`) |
| `sumber_dana_rencana` | `string(50)` | No | `'BOSP Reguler'` | `BOSP Reguler`, `BOSP Kinerja`, `DAK Fisik`, `BOSDA`, `Komite/Lainnya` |
| `prioritas` | `string(15)` | No | `'sedang'`, `index` | `tinggi`, `sedang`, `rendah` |
| `alasan_kebutuhan` | `text` | Yes | `null` | Justifikasi kebutuhan |
| `foto_kondisi_path` | `string(255)` | Yes | `null` | Foto bukti kondisi rusak pada disk `public` |
| `status` | `string(25)` | No | `'usulan'`, `index` | `usulan`, `disetujui`, `masuk_pbd`, `terealisasi`, `ditolak` |
| `pbd_plan_id` | `foreignId` | Yes | `null`, FK → `pbd_plans.id` (`nullOnDelete`) | Rencana PBD tujuan |
| `pbd_arkas_item_id` | `foreignId` | Yes | `null`, FK → `pbd_arkas_items.id` (`nullOnDelete`) | Baris Rancangan ARKAS hasil push |
| `created_by`, `updated_by` | `foreignId` | Yes | `null`, FK → `users.id` (`nullOnDelete`) | Jejak pengguna |
| `timestamps` | `timestamps` | No | — | `created_at`, `updated_at` |

---

## 4. Alur Integrasi Antar Modul SIKAS

### 4.1 Impor Excel Profil Dapodik (`SarprasDapodikImportService`)
- Menggunakan ulang `App\Services\Pbd\DapodikProfilExcelParser` yang sudah tersedia di repo (tidak membuat parser Excel Dapodik kedua).
- **2 langkah aman (Preview → Commit):**
  1. `POST /sarpras/import/dapodik/preview`: membaca file `.xlsx`, memetakan sheet **Prasarana** → kandidat `sarpras_ruangans`, sheet **Sarana** → kandidat `sarpras_barangs` (dicocokkan ke ruangan berdasarkan kolom `letak` secara *case-insensitive trim*), dan sheet **Blockgrant** → daftar informasi bantuan sebagai referensi asal perolehan. Mengembalikan jumlah baris baru, diperbarui, dan dilewati (sudah ada).
  2. `POST /sarpras/import/dapodik/commit`: menyimpan hasil pilihan user dalam `DB::transaction`.
- **Idempotensi:**
  - Ruangan menggunakan `dapodik_signature = hash('sha256', normalize(nama_prasarana))`.
  - Sarana menggunakan `dapodik_signature = hash('sha256', normalize(jenis_sarana . '|' . letak . '|' . spesifikasi . '|' . kepemilikan))`.
  - Impor ulang file Dapodik yang sama memperbarui ukuran/jumlah tanpa menggandakan baris yang sudah ada.
- Barang baru dari Dapodik otomatis mendapat `source_type = 'dapodik'`, nomor register berurutan, dan 1 catatan log `sarpras_mutasis` bertipe `perolehan`.

### 4.2 Tarik Data BKU Lintas Varian (`SarprasBkuImportService`)
- Membaca transaksi belanja dari **seluruh varian aktif** di `VariantConfig::VARIANTS` (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, plus `bosda` sesuai konfigurasi `VariantConfig`):
  - Resolve model secara dinamis melalui `VariantConfig::getModelClass('buku_kas_umum', $variant)` dan `VariantConfig::getModelClass('buku_kas_umum_uraian_detail', $variant)` — termasuk fallback tabel rincian jika sebuah transaksi BKU hanya memiliki header.
- **Filter default & opsi ekstrakomptabel:**
  - Default: menampilkan rincian belanja dengan kode rekening diawali **`5.2.`** (Belanja Modal).
  - Toggle opsional `include_ekstrakomptabel=true`: ikut menampilkan kode rekening **`5.1.02.01.`** dan **`5.1.02.02.`** (belanja bahan/jasa/peralatan ringan yang sering dicatat di KIR) agar pengguna dapat memilih sendiri barang yang masuk KIR.
- **Anti-duplikasi & anti-over-import:**
  - Menghitung `qty_sudah_diimpor = SUM(sarpras_barangs.jumlah_total)` untuk pasangan `(source_variant, source_bku_detail_id)`.
  - Setiap baris BKU menampilkan `qty_nota`, `qty_sudah_diimpor`, dan `sisa_qty = max(0, qty_nota - qty_sudah_diimpor)`.
  - Validasi server menolak impor apabila jumlah yang diimpor melebihi `sisa_qty`.
- **Mode simpan saat commit:**
  - `tracking_mode = 'batch'`: membuat 1 baris `sarpras_barangs` dengan `jumlah_total = qty_impor`.
  - `tracking_mode = 'unit'` (*Pecah per Unit*): membuat `qty_impor` baris `sarpras_barangs` (masing-masing `jumlah_total = 1`, register berurutan, `qr_token` unik).
  - Mendukung pemilihan `ruangan_id`, `kategori_kib` (auto-tebak dari prefix kode rekening `5.2.01` → `kib_a`, `5.2.02` → `kib_b`, `5.2.03` → `kib_c`, `5.2.04` → `kib_d`, `5.2.05` → `kib_e`, `5.1.*` → `ekstrakomptabel`), `merk_model`, `bahan`, `ukuran`, dan kondisi awal.
  - Setiap barang hasil tarik BKU otomatis membuat log `sarpras_mutasis` bertipe `perolehan` dengan `no_dokumen = no_bukti`.

### 4.3 Siklus Mutasi, Kondisi, Perbaikan & Penghapusan (`SarprasMutasiService`)
Seluruh operasi berjalan di dalam `DB::transaction` dengan `lockForUpdate()` pada baris sumber:
1. **`pindah_ruangan` (penuh atau parsial):**
   - Jika `jumlah_diproses === barang.jumlah_total` (atau mode `unit`): update `ruangan_id` barang ke ruangan tujuan, tulis log `pindah_ruangan`.
   - Jika `jumlah_diproses < barang.jumlah_total` (parsial pada mode `batch`): kurangi `jumlah_total` dan pecahan kondisi yang dipilih pada baris sumber, perbarui `register_akhir` sumber & `total_harga`, buat baris baru `sarpras_barangs` di ruangan tujuan dengan rentang register yang dipindahkan (dan `qr_token` baru), lalu tulis log `pindah_ruangan` yang menyimpan `barang_tujuan_id`.
2. **`ubah_kondisi`:**
   - Memindahkan kuantitas antar ember `jumlah_baik`, `jumlah_rusak_ringan`, `jumlah_rusak_berat` sambil menjaga invarian total tetap sama.
   - Mencatat `kondisi_sebelum` dan `kondisi_sesudah`.
3. **`perbaikan`:**
   - Memindahkan kuantitas dari `rusak_ringan`/`rusak_berat` kembali ke `baik`, menyimpan `biaya_perbaikan` dan `no_dokumen` (nota servis).
4. **`penghapusan` & `pemulihan`:**
   - `penghapusan`: mengubah `status_aset = 'dihapuskan'` (tidak dihapus permanen dari DB agar jejak audit & nilai historis tetap terjaga) dan mencatat `no_dokumen` (BA Penghapusan).
   - `pemulihan`: mengembalikan `status_aset = 'aktif'` jika terjadi kesalahan pencatatan.

### 4.4 Usulan Kebutuhan Sarpras & Push ke PBD ARKAS (`SarprasKebutuhanService`)
- **Auto-Saran (`GET /sarpras/kebutuhan/suggestions?tahun_rencana=YYYY`):**
  - Mendeteksi `sarpras_barangs` aktif dengan `jumlah_rusak_berat > 0` yang belum dirujuk oleh `sarpras_kebutuhans` aktif (`status != 'ditolak'`) pada `tahun_rencana` yang sama → saran `penggantian_rusak` (`prioritas = 'tinggi'`, `volume = jumlah_rusak_berat`).
  - Mendeteksi `sarpras_ruangans` aktif dengan `kondisi_ruangan IN ('rusak_sedang', 'rusak_berat')` yang belum memiliki usulan `rehabilitasi_ruang` pada `tahun_rencana` yang sama → saran `rehabilitasi_ruang` (`prioritas = 'tinggi'`).
- **Pencarian Referensi Harga SSH ARKAS:**
  - Menggunakan kembali pencarian referensi barang ARKAS yang sudah ada di aplikasi (`ArkasToolsController` / `ArkasEngineService`) untuk mengisi `id_barang_ssh`, `nama_kebutuhan`, `satuan`, `estimasi_harga_satuan`, dan `kode_rekening_ref`.
- **Kirim ke PBD ARKAS (`POST /sarpras/kebutuhan/{kebutuhan}/push-pbd`):**
  - Hanya tersedia untuk `PbdPlan` berstatus `draft` (menolak rencana `final` dengan HTTP `422`).
  - Membutuhkan izin tulis `sarpras` **dan** `pbd_arkas`.
  - Di dalam `DB::transaction`:
    1. Menolak dengan HTTP `422` jika usulan sudah berstatus `masuk_pbd` atau `terealisasi` (mencegah push ganda).
    2. Membuat/menggunakan `PbdRkjpItem` terkait (menerima `rkjp_item_id` opsional dari pengguna atau membuat baris RKJP baru untuk pemenuhan sarpras).
    3. Membuat baris `PbdArkasItem` menggunakan kolom aktual (`pbd_plan_id`, `rkjp_item_id`, `kegiatan_benahi`, `penjelasan_implementasi`, `kegiatan_arkas`, `uraian_kegiatan_arkas`, `kode_rekening_ref`, `id_barang_ssh`, `jumlah`, `satuan`, `harga_satuan`, `sumber_input`).
    4. Memperbarui `sarpras_kebutuhans`: `status = 'masuk_pbd'`, `pbd_plan_id`, `pbd_arkas_item_id`.

---

## 5. Output Dokumen Resmi & Label Stiker QR Code

### 5.1 KIR Resmi per Ruangan (PDF Landscape & Excel)
- Mengikuti format standar **Kartu Inventaris Ruangan (KIR)** sesuai regulasi pengelolaan BMD sekolah (Permendagri 19/2016 & 47/2021).
- Kop Surat resmi menggunakan partial eksisting `resources/views/partials/doc_kop_surat.blade.php`.
- Identitas header: Nama Sekolah, NPSN, Alamat, Nama & Kode Ruangan, Penanggung Jawab Ruangan, dan Tahun Cetak.
- Tabel 12 kolom standar KIR:
  1. `No`
  2. `Jenis / Nama Barang`
  3. `Merk / Model`
  4. `No. Seri Pabrik`
  5. `Ukuran`
  6. `Bahan`
  7. `Tahun Pembuatan / Pembelian`
  8. `No. Kode Barang`
  9. `Jumlah Barang / Register` (contoh: `30 (0001–0030)` atau `1 (0001)`)
  10. `Harga Beli / Perolehan (Rp)`
  11. `Keadaan Barang` (sub-kolom: `B` | `KB` | `RB`)
  12. `Keterangan`
- Baris rekap jumlah unit, total nilai perolehan, dan total per kondisi (`B`, `KB`, `RB`).
- Blok tanda tangan 2 kolom: Mengetahui **Kepala Sekolah** dan **Penanggung Jawab Ruangan / Pengurus Barang** (diambil dari `Penganggaran` terbaru & PJ ruangan).

### 5.2 Buku Inventaris Sekolah (PDF Landscape & Excel)
- Menampilkan seluruh `sarpras_barangs` berstatus `aktif` (atau termasuk arsip bila filter dipilih).
- Mendukung filter: `ruangan_id`, `kategori_kib`, `kondisi` (`baik`/`rusak_ringan`/`rusak_berat`), `asal_perolehan`, `tahun_perolehan`, `tracking_mode`, dan kata kunci pencarian.
- Menyertakan baris total nilai aset dan rekap per kategori KIB.

### 5.3 Daftar Usulan Kebutuhan Sarpras (PDF Portrait & Excel)
- Filter berdasarkan `tahun_rencana`, `jenis_kebutuhan`, `prioritas`, `status`, dan `sumber_dana_rencana`.
- Menampilkan ringkasan total estimasi anggaran per sumber dana & prioritas serta blok tanda tangan Kepala Sekolah.

### 5.4 Stiker Label Inventaris & QR Code (PDF Grid A4 — 100% Offline)
- Generator QR Code SVG lokal murni di PHP menggunakan paket `chillerlan/php-qrcode` (tanpa API eksternal agar tetap bekerja 100% offline di laptop sekolah).
- Format grid A4 siap cetak & tempel (3 kolom × 8 baris = 24 stiker per lembar A4) dengan pilihan cetak:
  - per ruangan,
  - per barang terpilih (centang banyak baris), atau
  - seluruh barang aktif.
- Isi setiap stiker: logo sekolah kecil (opsional), **Nama Sekolah**, **Kode Barang + Register**, **Nama Barang**, **Ruangan**, **Tahun Perolehan**, dan **QR Code** yang mengarah ke `url('/sarpras/label/' . $barang->qr_token)`.
- **Halaman `/sarpras/label/{qr_token}`:**
  - Read-only, menampilkan kartu informasi publik-aman: Nama Sekolah, Kode Barang & Register, Nama Barang, Merk/Model, Ruangan, Tahun Perolehan, Status Kondisi (`Baik` / `Rusak Ringan` / `Rusak Berat`), dan foto barang.
  - **Tidak** mengekspos harga perolehan, nomor bukti, nama pegawai pribadi, atau data keuangan internal kepada pengunjung belum login.
  - Bagi pengguna yang sudah login dengan izin `sarpras` write, menampilkan tombol pintas ke halaman edit/mutasi barang terkait.

---

## 6. Struktur File Backend, Routes, dan Frontend UI

### 6.1 Backend
- **Migration:** `database/migrations/2026_12_23_000001_create_sarpras_tables.php`
- **Models (`app/Models/`):**
  - `SarprasRuangan.php`
  - `SarprasBarang.php`
  - `SarprasMutasi.php`
  - `SarprasKebutuhan.php`
- **Services (`app/Services/Sarpras/`):**
  - `SarprasRegisterService.php` — generator kode barang otomatis, nomor register berurutan per `(kode_barang, tahun_perolehan)`, dan token QR unik.
  - `SarprasDapodikImportService.php` — adapter di atas `DapodikProfilExcelParser` (preview + commit idempoten).
  - `SarprasBkuImportService.php` — query & validasi tarik BKU lintas varian (`VariantConfig`) + pecah per unit.
  - `SarprasMutasiService.php` — mutasi atomik (`pindah_ruangan` penuh/parsial, `ubah_kondisi`, `perbaikan`, `penghapusan`, `pemulihan`).
  - `SarprasKebutuhanService.php` — auto-saran dari barang/ruangan rusak + push ke `PbdPlan` / `PbdArkasItem`.
  - `SarprasQrCodeService.php` — generator SVG/Data-URI QR Code lokal (offline).
- **Exports (`app/Exports/Sarpras/`):**
  - `SarprasKirExport.php`
  - `SarprasInventarisExport.php`
  - `SarprasKebutuhanExport.php`
- **Controllers (`app/Http/Controllers/`):**
  - `SarprasController.php` — index/dashboard + CRUD ruangan, barang, mutasi, impor Dapodik, tarik BKU, kebutuhan, push PBD, dan halaman scan QR `/sarpras/label/{qr_token}`.
  - `SarprasExportController.php` — ekspor PDF/Excel untuk KIR, Buku Inventaris, Daftar Usulan Kebutuhan, dan PDF Stiker Label QR Code.
- **Blade PDF Views (`resources/views/sarpras/`):**
  - `kir_pdf.blade.php`
  - `inventaris_pdf.blade.php`
  - `kebutuhan_pdf.blade.php`
  - `qr_labels_pdf.blade.php`
- **Halaman Scan QR Inertia:** `resources/js/Pages/Sarpras/LabelView.tsx` (responsif di HP saat stiker QR discan)

### 6.2 Routes (`routes/web.php`)
- Route publik-aman (hanya menampilkan info non-sensitif):
  - `GET /sarpras/label/{token}` → `sarpras.label.show`
- Route terautentikasi (`auth` + middleware `module.access:sarpras,read` / `write`):
  - **Halaman utama:** `GET /sarpras` → `sarpras.index`
  - **Ruangan:** `POST /sarpras/ruangan`, `PUT /sarpras/ruangan/{ruangan}`, `DELETE /sarpras/ruangan/{ruangan}`
  - **Barang:** `POST /sarpras/barang`, `PUT /sarpras/barang/{barang}`, `DELETE /sarpras/barang/{barang}`
  - **Mutasi:** `POST /sarpras/barang/{barang}/mutasi`, `GET /sarpras/mutasi`
  - **Impor Dapodik:** `POST /sarpras/import/dapodik/preview`, `POST /sarpras/import/dapodik/commit`
  - **Tarik BKU:** `GET /sarpras/import/bku/candidates`, `POST /sarpras/import/bku/commit`
  - **Kebutuhan:** `POST /sarpras/kebutuhan`, `PUT /sarpras/kebutuhan/{kebutuhan}`, `DELETE /sarpras/kebutuhan/{kebutuhan}`, `GET /sarpras/kebutuhan/suggestions`, `POST /sarpras/kebutuhan/{kebutuhan}/push-pbd`
  - **Ekspor (read):**
    - `GET /sarpras/export/kir/{ruangan}` (`?format=pdf|xlsx`)
    - `GET /sarpras/export/inventaris` (`?format=pdf|xlsx&...filters`)
    - `GET /sarpras/export/kebutuhan` (`?format=pdf|xlsx&...filters`)
    - `POST /sarpras/export/qr-labels` (daftar ID barang atau `ruangan_id`)

### 6.3 Frontend UI (`resources/js/Pages/Sarpras/`)
Mengikuti pola tab modern SIKAS (selaras dengan `PbdArkas/Index.tsx`):
- `Index.tsx` — Shell halaman + header KPI ringkas + 5 tab navigasi.
- `types.ts` — Definisi TypeScript strict untuk seluruh entitas & payload filter.
- `Partials/RingkasanTab.tsx` — Kartu KPI (Total Ruangan, Total Unit, Nilai Aset, Rasio B/RR/RB, Total Usulan), grafik kondisi per kategori KIB (`react-apexcharts`), dan daftar cepat barang Rusak Berat yang belum diusulkan.
- `Partials/RuanganKirTab.tsx` — Daftar ruangan (grid/tabel), modal tambah/edit ruangan (pilih PJ dari Data PTK), preview isi barang per ruangan, tombol **Cetak KIR (PDF/Excel)**, dan modal **Impor Excel Dapodik** (preview 2 tahap).
- `Partials/InventarisTab.tsx` — Tabel filterable (Ruangan, KIB, Kondisi, Sumber Dana, Tahun, Mode, Status Arsip), pemilihan checkbox massal untuk **Cetak Stiker QR**, tombol **+ Tambah Manual**, modal **Tarik dari BKU** (filter varian/tahun + toggle ekstrakomptabel + opsi *Pecah per Unit*), modal **Mutasi** (Pindah Ruang penuh/parsial, Ubah Kondisi, Perbaikan, Penghapusan), dan tombol **Cetak Buku Inventaris**.
- `Partials/MutasiTab.tsx` — Timeline/tabel riwayat mutasi dengan filter tanggal, jenis mutasi, dan ruangan.
- `Partials/KebutuhanTab.tsx` — Tabel usulan per tahun rencana, panel **Auto-Saran**, pencarian harga **SSH ARKAS**, upload foto kondisi rusak, tombol ubah status persetujuan, **Cetak Usulan (PDF/Excel)**, dan modal **Kirim ke PBD ARKAS** (pilih `PbdPlan` draft + opsional `PbdRkjpItem`).
- `LabelView.tsx` — Halaman responsif saat QR Code stiker discan menggunakan kamera HP.

---

## 7. Strategi Pengujian (`tests/Feature/SarprasFeatureTest.php`)

1. **CRUD & Invarian:** Tambah/ubah/hapus ruangan; validasi invarian `jumlah_total = baik + rusak_ringan + rusak_berat`; mode `unit` memaksa `jumlah_total = 1`; perhitungan server-side `total_harga` & `estimasi_total`; auto-generate `qr_token` unik.
2. **Impor Excel Dapodik Idempoten:** Menggunakan file `.xlsx` sintetis (sheet Prasarana, Sarana, Blockgrant), memastikan preview & commit membuat ruangan dan barang terpasang otomatis, serta impor ulang tidak menggandakan baris.
3. **Tarik BKU Lintas Varian & Anti-Over-Import:** Seed transaksi BKU `5.2.*` (modal) dan `5.1.02.01.*` (ekstrakomptabel) pada `reguler` & `kinerja`; verifikasi filter default vs toggle ekstrakomptabel; verifikasi **Pecah per Unit** membuat baris individual dengan register berurutan; verifikasi penolakan jika mencoba mengimpor melebihi `sisa_qty`.
4. **Mutasi Parsial Atomik:** Pindah 5 dari 20 kursi `batch` ke ruangan baru membagi jumlah, register, dan nilai secara presisi serta mencatat `barang_tujuan_id` di `sarpras_mutasis`; ubah kondisi & perbaikan menjaga total; penghapusan mengeluarkan barang dari KIR aktif tanpa menghapus log audit.
5. **Usulan Kebutuhan & Push PBD ARKAS:** Auto-saran mendeteksi barang Rusak Berat & ruangan Rusak Berat tanpa duplikasi; push ke `PbdPlan` draft membuat `PbdArkasItem` & mengunci status `masuk_pbd`; push ulang ditolak (`422`); push ke `PbdPlan` final ditolak (`422`).
6. **Ekspor & QR Label:** KIR PDF/Excel, Buku Inventaris PDF/Excel, Daftar Usulan PDF/Excel, dan Stiker QR PDF menghasilkan respons valid (`%PDF-` / `.xlsx`); halaman publik `/sarpras/label/{qr_token}` menampilkan info barang tanpa membocorkan harga perolehan/nomor bukti.
7. **RBAC:** User dengan level `read` mendapat `200` pada halaman & ekspor, dan `403` pada seluruh aksi mutasi/impor/push; user `none` mendapat `403`.
