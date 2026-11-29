# Spesifikasi Desain: Fitur Pergeseran Anggaran RKAS & Riwayat Pergeseran

- **Tanggal:** 2026-11-25
- **Status:** Disetujui Pengguna
- **Ruang Lingkup:** Fitur **Pergeseran Kertas Kerja** bergaya ARKAS pada halaman **RKAS Awal** (lintas 4 varian BOSP: `reguler`, `kinerja`, `silpa`, `kinerja_silpa`) dan **RKAS Perubahan** (`reguler`, `kinerja`), mencakup:
  1. Tombol **Pergeseran** untuk memulai sesi pergeseran berbasis *snapshot* di database.
  2. Panel **3 Card Utama + 1 Card Kondisional** untuk mendeteksi keseimbangan pergeseran per kategori belanja secara *real-time* (Hijau saat seimbang = `0`, Merah saat tidak sesuai / selisih ≠ `0`).
  3. Validasi ketat penutupan/pengajuan (**blokir HTTP 422** jika masih ada card merah) serta opsi **Batalkan Pergeseran** (*rollback* aman yang mempertahankan `id` baris RKAS).
  4. Tombol **Riwayat Pergeseran** yang menampilkan daftar sesi pergeseran beserta ringkasan kategori dan *accordion* rincian item berubah (*ditambah*, *diubah*, *dihapus*).

---

## 1. Aturan Domain & Klasifikasi Kategori Rekening

Pergeseran anggaran hanya diperbolehkan **di dalam kategori belanja yang sama** — anggaran Operasional tidak boleh bergeser ke Alat dan Mesin, Aset, maupun Jalan/Jaringan/Irigasi, demikian pula sebaliknya.

Pemetaan rekening (`rekening_belanjas.kode_rekening` dan fallback `kategori`):

| Kunci Kategori | Nama Card | Kriteria `kode_rekening` / `kategori` | Visibilitas Card |
|---|---|---|---|
| `operasional` | **Total Anggaran Dana Operasional** | Awalan `5.1` (mis. `5.1.02.*`) atau kategori mengandung `Operasi` | **Selalu tampil** saat sesi aktif |
| `alat_mesin` | **Total Anggaran Dana Alat dan Mesin** | Awalan `5.2.02` atau kategori mengandung `Peralatan` / `Mesin` | **Selalu tampil** saat sesi aktif |
| `aset` | **Total Anggaran Dana Aset** | Awalan `5.2.05` (atau `5.2.*` selain `5.2.02` dan `5.2.04`) atau kategori mengandung `Aset Tetap` | **Selalu tampil** saat sesi aktif |
| `jalan_jaringan` | **Total Anggaran Jalan, Jaringan & Irigasi** | Awalan `5.2.04` atau kategori mengandung `Jalan` / `Jaringan` / `Irigasi` | **Kondisional** — tampil hanya jika `baseline > 0` atau `current > 0` |

### Logika Warna & Status Tiap Card
Untuk setiap kategori:
- `baseline` = total anggaran kategori saat tombol **Pergeseran** diklik (disimpan di `rkas_pergeserans.baseline_totals`).
- `current` = total anggaran kategori saat ini dari seluruh baris RKAS / RKAS Perubahan penganggaran aktif (dihitung *real-time* di frontend & diverifikasi ulang di backend).
- `selisih = current - baseline`.
- **Jika `selisih === 0`:**
  - Card menampilkan angka selisih `(0)` berwarna **Hijau** (status *Seimbang* — pergeseran sesuai penempatan kategori).
  - Angka baseline tampil pada bilah footer bawah card.
- **Jika `selisih !== 0`:**
  - Angka nominal saat ini & angka selisih `(+Rp ...)` / `(-Rp ...)` berwarna **Merah**, disertai indikator tegas bahwa terdapat pergeseran lintas kategori atau anggaran belum ditempatkan kembali ke kategori asalnya.

---

## 2. Skema Database & Model

### 2.1 Migrasi `2026_11_25_000004_create_rkas_pergeserans_table.php`
Tabel tunggal lintas-varian `rkas_pergeserans`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigIncrements | Primary key |
| `variant` | string(32) | `reguler` \| `kinerja` \| `silpa` \| `kinerja_silpa` |
| `scope` | string(24) | `rkas` \| `rkas_perubahan` |
| `penganggaran_id` | unsignedBigInteger | ID penganggaran pada varian terkait |
| `urutan` | unsignedInteger | Nomor urut sesi pergeseran (`1, 2, 3, ...`) untuk `(variant, scope, penganggaran_id)` |
| `status` | string(20) | `aktif` \| `diajukan` \| `dibatalkan` |
| `baseline_totals` | json | `{ operasional, alat_mesin, aset, jalan_jaringan }` saat mulai |
| `final_totals` | json, nullable | `{ operasional, alat_mesin, aset, jalan_jaringan }` saat diajukan/ditutup |
| `baseline_items` | json | Snapshot lengkap baris RKAS/RKAS Perubahan saat mulai (untuk *diff* & *rollback*) |
| `changes_summary` | json, nullable | `{ added: [...], updated: [...], deleted: [...], stats: { added, updated, deleted } }` |
| `catatan` | text, nullable | Catatan/alasan pergeseran opsional |
| `started_by` | foreignId nullable → `users.id` | `nullOnDelete` |
| `submitted_by` | foreignId nullable → `users.id` | `nullOnDelete` |
| `started_at` | timestamp nullable | Waktu sesi dimulai |
| `submitted_at` | timestamp nullable | Waktu sesi diajukan / dibatalkan |
| `timestamps` | created_at, updated_at | Timestamp standar |

Indeks:
- Index komposit `['variant', 'scope', 'penganggaran_id', 'status']` untuk pencarian cepat sesi aktif & riwayat.

### 2.2 Model `App\Models\RkasPergeseran`
- Konstanta `SCOPE_RKAS = 'rkas'`, `SCOPE_RKAS_PERUBAHAN = 'rkas_perubahan'`.
- Konstanta `STATUS_AKTIF = 'aktif'`, `STATUS_DIAJUKAN = 'diajukan'`, `STATUS_DIBATALKAN = 'dibatalkan'`.
- Casts array untuk `baseline_totals`, `final_totals`, `baseline_items`, `changes_summary`, dan datetime untuk `started_at`, `submitted_at`.
- Relasi `startedBy()` dan `submittedBy()` ke `User::class`.

---

## 3. Arsitektur Backend (`RkasPergeseranService` & `RkasPergeseranController`)

### 3.1 `App\Services\RkasPergeseranService`
Satu sumber kebenaran untuk:
1. **`classifyRekening(?string $kodeRekening, ?string $kategori = null): string`** — mengembalikan `'operasional' | 'alat_mesin' | 'aset' | 'jalan_jaringan'`.
2. **`calculateCategoryTotals(string $variant, string $scope, int $penganggaranId): array`** — menghitung total keempat kategori langsung dari tabel RKAS / RKAS Perubahan varian aktif.
3. **`captureItemsSnapshot(string $variant, string $scope, int $penganggaranId): array`** — mengambil snapshot baris lengkap (termasuk `id`, `kode_id`, `kode_rekening_id`, `kode_rekening`, `rekening_nama`, `kegiatan_label`, `uraian`, `uraian_arkas`, `id_barang_arkas`, `harga_satuan`, `bulan`, `jumlah`, `satuan`, `total`, `kategori_key`).
4. **`start(string $variant, string $scope, int $penganggaranId, ?int $userId): RkasPergeseran`** —
   - Menolak jika di `scope = rkas` sudah terdapat RKAS Perubahan (`has_perubahan`).
   - Jika sudah ada sesi `aktif`, mengembalikan sesi aktif yang ada secara idempoten (tidak menggandakan sesi).
   - Membuat sesi baru dengan `urutan = max(urutan) + 1` (hanya menghitung sesi yang sudah diajukan atau max urutan+1), menyimpan `baseline_totals` & `baseline_items`.
5. **`submit(string $variant, string $scope, int $penganggaranId, ?string $catatan, ?int $userId): RkasPergeseran`** —
   - Mencari sesi `aktif` (lempar 404/422 bila tidak ada).
   - Menghitung ulang `current_totals` langsung dari database dan membandingkan selisih keempat kategori terhadap `baseline_totals`.
   - **Validasi Keras:** Jika ada satu pun kategori yang `abs(current - baseline) > 0.01`, lempar `ValidationException` (HTTP 422) dengan daftar kategori yang tidak seimbang & nominal selisihnya!
   - Menghitung `changes_summary` (*diff* antara `baseline_items` dan snapshot item saat ini: `added`, `updated` dengan `before` → `after`, `deleted`).
   - Memperbarui sesi menjadi `status = 'diajukan'`, menyimpan `final_totals`, `changes_summary`, `catatan`, `submitted_by`, `submitted_at`.
6. **`cancel(string $variant, string $scope, int $penganggaranId, ?int $userId): RkasPergeseran`** —
   - Dalam transaksi DB: mengembalikan tabel RKAS / RKAS Perubahan ke `baseline_items` dengan **mempertahankan `id` asli baris yang masih ada** (`update()` in-place untuk ID yang masih ada, `delete()` untuk baris baru yang ditambahkan selama sesi, dan re-insert dengan `id` asli + sinkronisasi sequence PostgreSQL bila ada baris baseline yang terhapus) agar tautan BKU & review tetap utuh.
   - Menandai sesi `status = 'dibatalkan'` dan `submitted_by` / `submitted_at`.
7. **`getActivePayload(...)` & `getHistory(...)`** — mengembalikan payload ringan sesi aktif (untuk dirender di halaman Inertia) dan daftar riwayat sesi berstatus `diajukan` (terbaru di atas).

### 3.2 Routing Varian (`routes/variant.php`) & RBAC
Dipasang di `routes/variant.php` agar otomatis tersedia untuk semua varian:
- **RKAS Awal:**
  - `POST /rkas/{id}/pergeseran/start` → `rkas.pergeseran.start` (`write`)
  - `POST /rkas/{id}/pergeseran/submit` → `rkas.pergeseran.submit` (`write`)
  - `POST /rkas/{id}/pergeseran/cancel` → `rkas.pergeseran.cancel` (`write`)
  - `GET /rkas/{id}/pergeseran/history` → `rkas.pergeseran.history` (`read`)
- **RKAS Perubahan:**
  - `POST /rkas-perubahan/{id}/pergeseran/start` → `rkas-perubahan.pergeseran.start` (`write`)
  - `POST /rkas-perubahan/{id}/pergeseran/submit` → `rkas-perubahan.pergeseran.submit` (`write`)
  - `POST /rkas-perubahan/{id}/pergeseran/cancel` → `rkas-perubahan.pergeseran.cancel` (`write`)
  - `GET /rkas-perubahan/{id}/pergeseran/history` → `rkas-perubahan.pergeseran.history` (`read`)

Karena prefix nama route adalah `rkas.*` dan `rkas-perubahan.*`, `PermissionCatalog::resolveRouteRequirement()` secara otomatis menerapkan izin modul `penganggaran`: `GET` memerlukan `read` (diizinkan untuk Bendahara, Admin, & Kepala Sekolah), sedangkan `POST` memerlukan `write` (hanya Bendahara & Admin; Kepala Sekolah otomatis ditolak `403`).

### 3.3 Pengayaan Props Inertia (`RkasController@index` & `RkasPerubahanController@index`)
- Menambahkan field `kode_rekening` dan `pergeseran_category` (`'operasional' | 'alat_mesin' | 'aset' | 'jalan_jaringan'`) pada setiap item `items[]` agar frontend dapat menghitung 3/4 card secara *real-time* dari `localItems`.
- Menambahkan prop `activePergeseran` (`null` atau `{ id, urutan, started_at, started_by_name, baseline_totals }`) serta `pergeseranHistoryCount` (jumlah riwayat `diajukan` untuk badge tombol **Riwayat Pergeseran**).

---

## 4. Antarmuka Pengguna Frontend (`resources/js/Components/Rkas/`)

1. **`RkasPergeseranCards.tsx`** — Panel deteksi pergeseran yang tampil tepat di bawah `PageHeader` ketika `activePergeseran !== null`:
   - Header bar sesi aktif: badge **"Mode Pergeseran Aktif — Pergeseran ke-N"**, info waktu mulai, status keseimbangan global (*Semua Kategori Seimbang — Siap Diajukan* berwarna hijau vs *Pergeseran Belum Seimbang — Periksa Card Merah* berwarna merah), serta 2 tombol aksi untuk Bendahara/Admin:
     - **Ajukan / Tutup Pergeseran** (dinonaktifkan + tooltip peringatan selama ada kategori dengan selisih ≠ 0; saat semua hijau membuka modal konfirmasi + textarea catatan/alasan opsional).
     - **Batalkan Pergeseran** (membuka modal konfirmasi pembatalan & *rollback* data RKAS ke kondisi sebelum pergeseran).
   - Grid **3 Card Utama** (`grid-cols-1 md:grid-cols-3`, otomatis `xl:grid-cols-4` bila card ke-4 `5.2.04` aktif):
     - Desain bersih bergaya ARKAS yang selaras dengan Neo-Bento SIKAS (mendukung light & dark mode):
       - Judul kategori di atas.
       - Nominal Total Saat Ini besar (**hijau** saat seimbang sesuai penempatan, **merah** saat tidak seimbang).
       - Angka selisih di kanan: `(0)` berwarna **Hijau** saat seimbang; `(+Rp ...)` atau `(-Rp ...)` berwarna **Merah** saat bergeser ke/dari kategori lain.
       - Bar footer bawah berwarna abu-abu lembut menampilkan nominal **Baseline Awal** sebelum pergeseran.
2. **`RkasPergeseranHistoryModal.tsx`** — Modal Neo-Bento **Riwayat Pergeseran**:
   - Memuat data dari `GET .../pergeseran/history`.
   - Menampilkan daftar sesi **Pergeseran ke-N** dengan waktu pengajuan, nama petugas, catatan pergeseran, ringkasan perbandingan 3/4 kategori (Awal vs Akhir), dan tombol ekspansi (*accordion*) untuk melihat tabel rincian item yang **Ditambah**, **Diubah** (jumlah/harga/bulan/uraian sebelum → sesudah), atau **Dihapus**.
3. **Integrasi di [Rkas/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/Rkas/Index.tsx) & [RkasPerubahan/Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penganggaran/RkasPerubahan/Index.tsx):**
   - **Tata Letak Tombol 2 Baris Rapi (Mode Normal & Pergeseran):**
     - **Baris 1 (kanan `PageHeader` — Aksi Utama, maks 3 tombol):** `+ Tambah`, `Pergeseran` / `Pergeseran Aktif`, dan `Cetak`. Tombol teks `Kembali` ganda dan tombol nonaktif `Perubahan (Aktif)` dihapus karena sudah diwakili ikon panah `←` dan badge `Perubahan` di samping judul.
     - **Baris 2 (`RkasSecondaryActionBar` — Strip utilitas ramping di bawah `PageHeader`):** `Riwayat Pergeseran` (dengan badge jumlah bila > 0, dapat diakses Kepala Sekolah), `Tarik dari ARKAS`, `Salin` *(bila RKAS Awal kosong)*, `Buat / Lihat Perubahan` *(RKAS Awal)* atau `Rekaman Perubahan` *(RKAS Perubahan)*, dan `Telaah AI`. Tombol `Tarik dari ARKAS` dan `Buat Perubahan` dinonaktifkan sementara selama sesi pergeseran aktif.
   - **Ringkasan Pagu & Tahap 1/2 Permanen di Header Tabs Bulan (`RkasCompactBudgetStrip`):**
     - 3 Card Besar (`Pagu Dana BOSP`, `Anggaran Tahap 1`, `Anggaran Tahap 2`) dan kotak kecil `Dianggarkan` ganda di samping kolom pencarian dihapus secara permanen agar tidak memakan ruang vertikal.
     - **`RkasCompactBudgetStrip`** (1 strip horizontal datar tanpa card dengan garis pemisah vertikal tipis `divide-x`, memuat Pagu BOSP, Tahap 1 *(Jan–Jun)* + persen + sisa + garis progres tipis 2px, Tahap 2 *(Jul–Des)* + persen + sisa + garis progres tipis 2px, dan total Dianggarkan) ditampilkan **selalu** di header atas tabs bulan (`Periode Anggaran`), baik dalam mode normal maupun mode Pergeseran.
     - **Banner Status Pengesahan** (`RkasApprovalBanner`) tetap tampil pada mode normal dan disembunyikan saat sesi pergeseran sedang aktif (`activePergeseran !== null`).

---

## 6. Pengesahan Pergeseran oleh Kepala Sekolah (Deteksi Otomatis Akun)

- **Tanggal Pembaruan:** 2026-11-26
- **Aturan Deteksi:** Saat Bendahara mengajukan pergeseran (setelah semua kategori seimbang), `RkasPergeseranService::hasKepalaSekolahApprover(?int $excludeUserId)` mengecek apakah ada akun lain di tabel `users` dengan `role === 'kepala_sekolah'` **atau** memiliki kewenangan `rkas_approve` (melalui `PermissionService`).
  - **Jika terdeteksi ADA akun Kepala Sekolah:** status pergeseran menjadi `menunggu_pengesahan` (`requires_approval = true`), tidak langsung selesai, dan dikirim notifikasi DB + antrean live pada `SmartNotificationService` ke akun Kepala Sekolah.
  - **Jika TIDAK ada akun Kepala Sekolah:** status langsung menjadi `disetujui` (`requires_approval = false`, `approved_by = null`, `approved_at = now()`) tanpa memerlukan pengesahan Kepala Sekolah. Tidak berlaku retroaktif bila akun Kepala Sekolah baru dibuat setelahnya.
- **Kolom Tambahan `rkas_pergeserans`** (migrasi `2026_11_26_000001_add_approval_columns_to_rkas_pergeserans_table.php`):
  - `requires_approval` (`boolean`, default `false`)
  - `approved_by` (`foreignId` nullable → `users.id`, `nullOnDelete`)
  - `approved_at` (`timestamp` nullable)
  - `approval_note` (`text` nullable — catatan pengesahan atau permintaan revisi Kepsek)
  - `revision_count` (`unsignedInteger`, default `0`)
- **Aksi pada Status `menunggu_pengesahan`:**
  - **Kepala Sekolah (`rkas_approve`):**
    1. **Sahkan Pergeseran** (`POST .../pergeseran/approve`, catatan opsional) → status menjadi `disetujui`, `approved_by` & `approved_at` tercatat, notifikasi terkirim ke Bendahara, antrean live hilang.
    2. **Minta Revisi** (`POST .../pergeseran/revise`, `catatan` wajib diisi) → status kembali menjadi `aktif`, `approval_note` tersimpan, `revision_count++`, perubahan Bendahara tetap utuh, notifikasi revisi terkirim ke Bendahara.
  - **Bendahara (`penganggaran:write`):**
    - Selama `menunggu_pengesahan`, 3 card edit disembunyikan, edit/tambah/hapus/tarik-ARKAS/mulai pergeseran baru dikunci sementara, dan tersedia tombol **Tarik Pengajuan** (`POST .../pergeseran/withdraw`) untuk mengembalikan sesi ke `aktif`.
- **Antarmuka Frontend:**
  - `RkasPergeseranPendingBanner.tsx` menampilkan panel pengajuan pergeseran pada halaman RKAS & RKAS Perubahan (mode Kepala Sekolah: ringkasan 3 kategori, accordion diff item, catatan Bendahara, tombol **Sahkan Pergeseran** & **Minta Revisi**; mode Bendahara: info menunggu pengesahan, lihat rincian, tombol **Tarik Pengajuan**).
  - `RkasPergeseranCards.tsx` menampilkan catatan revisi Kepala Sekolah jika sesi `aktif` berasal dari permintaan revisi (`approval_note`), serta teks modal pengajuan kontekstual sesuai `hasKepalaSekolahApprover`.
  - `RkasPergeseranHistoryModal.tsx` menampilkan badge status **Menunggu Pengesahan Kepsek**, **Disahkan Kepsek** (+ nama & catatan Kepsek), atau **Disahkan Otomatis (Tanpa Akun Kepsek)**.
  - `SmartNotificationService` mengirim notifikasi DB (`pergeseran_submitted`, `pergeseran_approved`, `pergeseran_revision_requested`) dan antrean live (`live_pergeseran_pending_approval`).

---

## 5. Pengujian & Quality Gates

1. **PHPUnit Feature Tests (`tests/Feature/RkasPergeseranTest.php`):**
   - Memulai, mendeteksi selisih lintas kategori (menolak pengajuan dengan `422`), menyeimbangkan di dalam kategori yang sama (pengajuan sukses `200` + rekaman *diff* `added`/`updated`/`deleted`), dan menyembunyikan sesi aktif setelah diajukan.
   - Uji keempat kategori (`5.1.02`, `5.2.02`, `5.2.05`, `5.2.04`).
   - Uji **Batalkan Pergeseran** memulihkan baris RKAS secara akurat beserta `id` asli baris yang diedit/dihapus.
   - Uji pada **RKAS Perubahan** serta lintas varian (`kinerja`, `silpa`).
   - Uji RBAC (Kepala Sekolah boleh `GET history`, ditolak `403` pada `POST start/submit/cancel`; menolak start RKAS Awal bila sudah ada RKAS Perubahan).
2. **Quality Gates:** `php artisan migrate`, `vendor/bin/pint`, `php artisan test --filter=RkasPergeseranTest`, `npm run build` (`tsc && vite build`), dan `/code-review` paralel dua sumbu (**Standards** & **Spec**).
