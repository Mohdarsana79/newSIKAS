# Spesifikasi Desain: Multi-Kegiatan dalam Satu Nomor Nota BKU (Tambah & Edit Pembelanjaan)

- **Tanggal:** 2026-12-09
- **Status:** Disetujui
- **Ruang Lingkup:** Modul Penatausahaan BKU ([Bku.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/Penatausahaan/Bku.tsx), subfolder `resources/js/Pages/Penatausahaan/Partials/`, dan [BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/BukuKasUmumController.php)) di seluruh **5 varian anggaran** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).

---

## 1. Latar Belakang & Tujuan

Dalam praktik pembelanjaan sekolah (misalnya pengadaan di satu toko / satu faktur), **satu Nomor Nota** dapat mencakup lebih dari satu **Kegiatan** (maupun satu Kegiatan dengan beberapa Rekening Belanja berbeda). Saat ini di modal **Tambah/Edit Pembelanjaan BKU**, Step 2 hanya menyediakan satu kartu tetap (`Kegiatan 1`) sehingga pengguna harus menginput transaksi terpisah satu per satu, dan validasi Nomor Nota duplikat memblokir pemakaian ulang nomor nota yang sama. Selain itu, bila `store()` menerima lebih dari satu pasangan kegiatan/rekening, pajak masih disalin penuh ke setiap baris sehingga terjadi penggandaan pajak.

Tujuan perubahan:
1. Menyediakan tombol **`+ Tambah Kegiatan`** pada modal Tambah dan Edit Pembelanjaan (Step 2) agar **Kegiatan 1, Kegiatan 2, Kegiatan 3, ...** dapat dibuka dan diisi dalam satu nota dengan **Nomor Nota (`id_transaksi`) yang sama**.
2. Membolehkan **Nomor Nota yang sama/duplikat** baik antar kartu dalam satu kali input maupun diketik ulang saat Tambah Pembelanjaan tanpa diblokir peringatan duplikat.
3. Menghitung **Pajak Pusat & Pajak Daerah per Kegiatan** secara terpisah pada Step 3 agar tidak terjadi pajak dobel di BKU maupun laporan pajak/bank/umum, dengan ambang PPN `>= Rp 2.000.000` tetap mempertimbangkan total transaksi gabungan satu nota.
4. Menyediakan **Mode Edit terpadu** yang otomatis memuat seluruh baris BKU bernomor nota sama sebagai kartu Kegiatan 1, Kegiatan 2, dst., serta mendukung ubah, tambah, dan hapus kartu kegiatan dalam satu simpan transaksi.

---

## 2. Model Data (Tanpa Migrasi DB Baru)

- Kolom `id_transaksi` pada 5 tabel `*_buku_kas_umums` bersifat non-unique. Setiap kartu **Kegiatan + Rekening Belanja** disimpan sebagai 1 baris `BukuKasUmum` dengan:
  - **Header Nota Bersama:** `id_transaksi` (Nomor Nota), `tanggal_transaksi`, `jenis_transaksi`, `nama_toko`, `nama_penerima_pembayaran`, `alamat_toko`, `npwp`, `is_siplah`, `id_transaksi_arkas`, `nomor_nota_arkas`.
  - **Data Khusus per Kartu Kegiatan:** `kode_kegiatan_id`, `rekening_belanja_id`, `uraian_opsional`, `anggaran`, `dibelanjakan`, `total_transaksi_kotor`, `pajak`, `persen_pajak`, `total_pajak`, `pajak_daerah`, `persen_pajak_daerah`, `total_pajak_daerah`, serta rincian `uraian_details` FIFO lintas bulan.

---

## 3. Arsitektur Backend ([BukuKasUmumController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/BukuKasUmumController.php))

1. **Helper `parseExcludeBkuIds(Request $request): array`**
   - Mem-parsing `exclude_bku_id` (tunggal maupun koma-separated seperti `"12,13"`) dan `exclude_bku_ids[]`.
   - Dipakai di `getKegiatanRekening()` dan `getUraianItems()` melalui `whereNotIn` / `whereIn` agar sisa volume RKAS di Mode Edit mengecualikan seluruh baris sibling bernomor nota sama.

2. **`store(Request $request)`**
   - Menerima payload terstruktur baru `kegiatan_entries[]` (berisi `kegiatan_id`, `rekening_id`, `uraian_opsional`, pajak pusat & daerah per kegiatan, dan `uraian_items[]`) serta mempertahankan kompatibilitas payload lama (`kode_kegiatan_id[]` / `kode_rekening_id[]` / `uraian_items[]`).
   - Memperbaiki payload lama multi-pasangan agar pajak flat hanya diterapkan ke entri pertama (tidak dobel).
   - Menentukan `$nomorNota` **satu kali** (manual atau auto-generate `BPU-XXX`), lalu menyimpan tiap entri dalam 1 `DB::transaction()` dengan `id_transaksi` yang sama.

3. **`update(Request $request, $id)`**
   - Menerima `kegiatan_entries[]` (dengan `bku_id` nullable) dan `sibling_bku_ids[]`, tetap mempertahankan kompatibilitas payload lama ketika `kegiatan_entries` tidak dikirim.
   - Memverifikasi seluruh `sibling_bku_ids` + `$bku->id` milik `penganggaran_id` yang sama.
   - Menghapus `uraian_details` lama untuk semua sibling di awal transaksi agar alokasi ulang FIFO membaca kuota bersih.
   - Kartu dengan `bku_id` lama diperbarui *in-place* (menjaga ID baris, `ntpn`/`tanggal_lapor` manual, serta fallback `uraian_arkas`); kartu dengan `bku_id = null` dibuat sebagai baris BKU baru ber-`id_transaksi` sama; kartu sibling yang tidak dipertahankan dihapus beserta baris BKU-nya.

---

## 4. Arsitektur Frontend & Dekomposisi Komponen

- **`resources/js/Pages/Penatausahaan/Partials/BkuMultiKegiatanTypes.ts`**
  - Definisi `BkuSelectedRkasItem`, `BkuKegiatanCard`, hidrasi kartu Mode Edit (`buildKegiatanCardsFromBkuRows`), aturan tarif PPh 21 Non-ASN (`getTarifPPh21NonASN`), dan kalkulasi/auto-deteksi pajak per kartu (`recalculateCardTaxes`).
- **`resources/js/Pages/Penatausahaan/Partials/BkuKegiatanCardEditor.tsx`**
  - Kartu dinamis **Kegiatan 1, Kegiatan 2, ...** pada Step 2 dengan:
    - Dropdown Kegiatan dan dropdown Rekening Belanja yang menyaring pasangan `(kegiatan_id, rekening_id)` yang sudah dipakai kartu lain (membolehkan kegiatan berbeda atau kegiatan sama dengan rekening berbeda).
    - Input `Uraian Belanja (Opsional)` + tombol Asisten AI / Variasi per kegiatan.
    - Checklist Uraian RKAS dengan validasi volume & peringatan non-blocking Mode Edit.
    - Tombol hapus kartu bila jumlah kartu > 1.
- **`resources/js/Pages/Penatausahaan/Partials/BkuStep3TaxSummary.tsx`**
  - Tampilan Step 3 per kartu kegiatan (ringkasan item, subtotal, kontrol Pajak Pusat + SIPLah notice + PPh 21 ASN/Non-ASN, kontrol Pajak Daerah) + kartu **Ringkasan Total Nota** di bagian bawah.
- **`resources/js/Pages/Penatausahaan/Bku.tsx`**
  - Mengganti state tunggal Step 2 menjadi `kegiatanCards[]`, `editingBkuIds[]`, dan fetch item RKAS per kartu (`rkasItemsByCard`).
  - Menonaktifkan blokir nomor nota duplikat di `nextStep()` (Step 2) agar nomor nota yang sudah ada dapat digunakan ulang.
  - Tombol **`+ Tambah Kegiatan`** di Step 2 di bawah daftar kartu kegiatan.
  - Mode Edit memuat semua baris `bkuData` bernomor nota (`id_transaksi`) sama ke dalam `kegiatanCards`.

---

## 5. Verifikasi
- Feature tests: `tests/Feature/BkuMultiKegiatanTest.php` + test regresi (`BkuUraianEditQuotaTest`, `BkuJenisTransaksiBalanceTest`, `BukuBankSetorTunaiTest`, `BosdaVariantTest`).
- Format PHP: `vendor\bin\pint --test`.
- Build frontend & TypeScript: `npm run build`.

---

## 6. Addendum: Validasi Duplikat Kombinasi (Nomor Nota + Kode Kegiatan + Rekening Belanja)

- **Aturan Bisnis:** Kombinasi `(penganggaran_id, nomor_nota/id_transaksi, kode_kegiatan_id, rekening_belanja_id)` wajib unik di seluruh bulan dalam 1 tahun anggaran aktif (perbandingan case-insensitive dan trimmed).
- **Yang Tetap Diizinkan:** Nomor Nota yang sama pada **Kegiatan berbeda**, atau **Kegiatan sama dengan Rekening Belanja berbeda**.
- **Yang Diblokir:** Nomor Nota yang sama dengan **Kegiatan dan Rekening Belanja yang sama**.
- **Frontend (`Bku.tsx` & `BkuKegiatanCardEditor.tsx`):**
  - `allUsedNotes` membawa `id, id_transaksi, nomor_nota, kode_kegiatan_id, rekening_belanja_id` (non-bunga).
  - Kartu yang bentrok ditandai border merah muda (`rose`) + banner peringatan inline `"Nomor nota, kegiatan, dan rekening belanja ini sudah ada."`.
  - Klik tombol **Lanjut** pada Step 2 (maupun konfirmasi auto-generate BPU jika menghasilkan kombinasi bentrok) memblokir lanjut ke Step 3 dan menampilkan modal peringatan **"Kombinasi Nomor Nota Sudah Ada"** beserta daftar kartu yang bentrok.
- **Backend (`BukuKasUmumController::store` & `update`):**
  - Helper `findDuplicateNotaKegiatanRekeningConflict()` memvalidasi baik bentrokan antar kartu dalam 1 payload maupun dengan baris BKU eksisting (mengecualikan `$existingSiblingIds` saat Edit), dan mengembalikan error validasi pada field `nomor_nota`: `"Nomor nota, kegiatan, dan rekening belanja ini sudah ada."`.
