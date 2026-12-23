# Spesifikasi Desain: Penggabungan Multi-Transaksi BKU pada BAST & Kolom Nomor Nota

- **Tanggal:** 2026-12-17
- **Status:** Disetujui
- **Ruang Lingkup:** Modul Fitur Pelengkap BAST (`BastController`, model BAST & BKU pada seluruh **5 varian anggaran** `reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`, `SpjTemplateService`, `SpjPrintManifestService`, audit scanner, `BapController`, `SpkController`, `CopilotService`, serta UI di `resources/js/Pages/FiturPelengkap/Bast/*`, `SearchableSelect.tsx`, dan `MobileBastSpView.tsx`).

---

## 1. Latar Belakang & Tujuan

Dalam praktik pembukuan BOSP di sekolah, satu nomor nota belanja dapat tercatat dalam beberapa transaksi BKU (misalnya berbeda kegiatan atau rekening belanja, atau beberapa belanja yang perlu diserahterimakan dalam satu Berita Acara Serah Terima Barang). Sebelumnya, satu dokumen BAST hanya terikat 1-ke-1 ke satu transaksi BKU (`*_basts.<bku_fk>`), dan dropdown pemilihan transaksi BKU di modal BAST belum menampilkan **Nomor Nota (`id_transaksi`)** sehingga pengguna sulit mencocokkan belanja bernomor nota sama.

Tujuan perubahan:
1. Menyediakan tombol **`+ Tambah Transaksi BKU`** pada form BAST (baik **Mode Tambah** maupun **Mode Edit**) agar beberapa transaksi BKU dapat digabungkan dalam satu dokumen BAST.
2. Menerapkan aturan **fleksibel dengan filter pintar**: transaksi BKU bernomor nota (`id_transaksi`) sama dengan transaksi pertama otomatis diprioritaskan di bagian atas dropdown dengan badge penanda **`Nota Sama`**, namun pengguna tetap dapat memilih transaksi BKU lain dalam tahun anggaran yang sama (1 transaksi BKU tetap hanya dapat masuk ke maksimal 1 BAST).
3. Menampilkan kolom **No. Nota** pada tabel pilihan Transaksi BKU di `ModalFormBast.tsx` sekaligus pada tabel utama Daftar BAST di `Bast/Index.tsx` (beserta badge jumlah transaksi seperti `3 BKU`, tampilan mobile, dan pencarian berdasarkan No. Nota).
4. Menggabungkan seluruh rincian barang dari transaksi BKU terkait menjadi satu tabel berurutan (`No. 1..N`) dengan satu Total Keseluruhan pada output PDF standar, Preview, Template Kustom (DOCX/PDF), serta menampilkan asal No. Nota tiap barang di `ModalDetailBast.tsx`.

---

## 2. Skema Database (5 Tabel Pivot Paralel + Backfill)

Migrasi `database/migrations/2026_12_17_000001_create_bast_buku_kas_umums_tables.php` menambahkan 5 tabel pivot paralel sesuai konvensi `VariantConfig`:

| Varian | Tabel Pivot | FK BAST | FK BKU |
| :--- | :--- | :--- | :--- |
| `reguler` | `bast_buku_kas_umums` | `bast_id` | `buku_kas_umum_id` |
| `kinerja` | `kinerja_bast_buku_kas_umums` | `kinerja_bast_id` | `kinerja_buku_kas_umum_id` |
| `silpa` | `silpa_bast_buku_kas_umums` | `silpa_bast_id` | `silpa_buku_kas_umum_id` |
| `kinerja_silpa` | `kinerja_silpa_bast_buku_kas_umums` | `kinerja_silpa_bast_id` | `kinerja_silpa_buku_kas_umum_id` |
| `bosda` | `bosda_bast_buku_kas_umums` | `bosda_bast_id` | `bosda_buku_kas_umum_id` |

Ketentuan skema:
- Setiap tabel pivot memiliki `id`, FK ke tabel BAST (`cascadeOnDelete`), FK ke tabel BKU (`cascadeOnDelete`), `urutan` (`unsignedSmallInteger`, default `0`), `timestamps()`, `UNIQUE` pada kolom FK BKU (nama indeks pendek `< 63` karakter untuk kompatibilitas PostgreSQL), serta indeks komposit `(bast_fk, urutan)`.
- Kolom `<bku_fk>` pada tabel `*_basts` tetap dipertahankan sebagai penunjuk BKU utama (urutan pertama) demi kompatibilitas penuh dengan relasi dan query lama.
- Saat `up()`, seluruh record `*_basts` eksisting di-backfill ke tabel pivot terkait dengan `urutan = 0` secara idempoten.

---

## 3. Arsitektur Backend

1. **`VariantConfig` (`app/Config/VariantConfig.php`)**
   - Menambah `bastFk(string $variant)` dan `bastPivotTable(string $variant)` sebagai sumber kebenaran FK BAST dan tabel pivot BAST–BKU untuk 5 varian.

2. **Model Traits (`HasBastBehavior` & `HasBukuKasUmumBehavior`)**
   - `App\Models\Traits\HasBastBehavior` menyatukan relasi `sekolah()`, `penganggaran()`, `bukuKasUmum()`, `bukuKasUmums()` (pivot terurut `urutan`, `id`), `resolvedBukuKasUmums()` (pivot dengan fallback ke `bukuKasUmum`), dan `syncBukuKasUmums(array $bkuIds)` pada `Bast`, `KinerjaBast`, `SilpaBast`, `KinerjaSilpaBast`, dan `BosdaBast`.
   - `App\Models\Traits\HasBukuKasUmumBehavior` menambah `bastLinks()`, `resolvedBast()`, dan scope `scopeWithoutBast($query, ?int $excludeBastId = null)` yang memeriksa relasi langsung maupun tabel pivot.

3. **`BastBkuService` (`app/Services/BastBkuService.php`)**
   - Sumber tunggal untuk resolusi `nomor_nota` (`id_transaksi` / fallback `nomor_nota_arkas` / `'-'`), `uraian`, nominal BKU, `collectCombinedData(Model $bast)` (daftar item gabungan berurutan termasuk baris fallback `1 Paket` untuk BKU tanpa rincian detail, `uraian_details` nyata, total keseluruhan, `nomor_nota_list`, `nomor_nota_display`, `uraian_summary`), serta `existingBastBkuIds(...)`.

4. **`BastController` & Integrasi Lain**
   - `store()` & `update()` menerima `bku_ids[]` (sekaligus tetap kompatibel dengan `<bku_fk>` tunggal), memvalidasi bahwa seluruh BKU berasal dari `penganggaran_id` yang sama dan belum terikat BAST lain, lalu menyimpan + menyinkronkan pivot dalam `DB::transaction()`.
   - `getAvailableBku()` menerima `bast_id` opsional (untuk Mode Edit) dan mengembalikan `nomor_nota`, `penganggaran_id`, serta `tahun_anggaran`.
   - `search()` melakukan pencarian hingga ke seluruh BKU gabungan (termasuk `id_transaksi` & `nomor_nota_arkas`) dan mengembalikan `nomor_nota_display`, `bku_count`, `bku_ids`, `bku_items`, `total_nominal`, `combined_items`, dan `uraian_details`.
   - `renderPdf()` (`bast_pdf.blade.php`), `SpjTemplateService::buildBastVariables()`, `SpjPrintManifestService`, `BkuAuditScanner`, `BhmAuditScanner`, `BkpRegAuditScanner`, `BapController`, `SpkController`, dan `CopilotService` disinkronkan agar membaca gabungan/pivot BAST secara konsisten.

---

## 4. Arsitektur Frontend

- **`SearchableSelect.tsx`**: mendukung custom renderer kolom (`ColumnDef.render`), `rowClassName`, lebar dropdown responsif (`sm:min-w-[540px]`), dan perbandingan nilai terpilih yang aman antar tipe string/number.
- **`ModalFormBast.tsx`**: bagian **Transaksi BKU** aktif di Mode Tambah dan Mode Edit; baris BKU dinamis (`selectedBkuIds[]`), tombol **`+ Tambah Transaksi BKU`**, tombol hapus baris (minimal 1 transaksi tersisa), filter otomatis pada tahun anggaran yang sama, prioritas pengurutan **Nota Sama** dengan badge penanda, kolom **`No. Nota | Tanggal | Anggaran | Uraian BKU`**, dan ringkasan gabungan transaksi terpilih.
- **`Bast/Index.tsx` & `MobileBastSpView.tsx`**: menambah kolom **No. Nota**, badge jumlah transaksi (`N BKU`) pada uraian gabungan, dan pencarian No. Nota.
- **`ModalDetailBast.tsx`**: menampilkan gabungan seluruh rincian barang (termasuk fallback `1 Paket` read-only) beserta asal **No. Nota** tiap barang dan sinkronisasi state kondisi yang bersih.

---

## 5. Rencana Verifikasi

- Feature test `tests/Feature/BastMultiBkuTest.php` mencakup create/edit multi-BKU, validasi konflik BKU & lintas tahun anggaran, `bku-available` dengan `bast_id`, pencarian No. Nota, PDF rendering, `SpjTemplateService`, dan multi-varian.
- Menjalankan `composer test`, `vendor\bin\pint --test`, `npm run build`, dan `php artisan migrate` pada database lokal.
