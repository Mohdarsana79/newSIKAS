# Desain Pilihan Jenis Identitas Pejabat (NIP / NIY / NUPTK) pada Penganggaran & Seluruh Dokumen

**Tanggal:** 2026-12-02  
**Status:** Disetujui  
**Ruang Lingkup:** Modal Buat & Edit Anggaran (`Penganggaran/Index.tsx`), 5 tabel Penganggaran lintas varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), seluruh dokumen PDF & Excel (141 template Blade), preview layar (`Rekapitulasi.tsx` & Cover LPJ), dan Template Word Kustom.

---

## 1. Tujuan

Memungkinkan pengguna memilih jenis nomor identitas pejabat secara terpisah untuk **Kepala Sekolah** dan **Bendahara** pada form Buat & Edit Anggaran:
- **`NIP`** → tercetak **`NIP. <nomor>`**
- **`NIY`** → tercetak **`NIY. <nomor>`**
- **`NUPTK`** → tercetak **`NUPTK. <nomor>`**

Pilihan berlaku konsisten pada seluruh dokumen PDF, Excel, preview layar, dan Template Word Kustom tanpa mengubah format angka murni di kolom `nip_kepala_sekolah` dan `nip_bendahara`.

---

## 2. Skema Database & Model

- **Migrasi:** `2026_12_02_000004_add_jenis_nip_to_penganggarans_tables.php`
  - Menambahkan kolom `jenis_nip_kepala_sekolah` (`string(10)`, default `'NIP'`) dan `jenis_nip_bendahara` (`string(10)`, default `'NIP'`) pada:
    - `penganggarans`
    - `kinerja_penganggarans`
    - `silpa_penganggarans`
    - `kinerja_silpa_penganggarans`
    - `bosda_penganggarans`
- **Model Trait (`App\Models\Traits\HasPenganggaranBehavior`):**
  - Menambahkan kedua kolom ke `$fillable`.
  - Konstanta `ALLOWED_JENIS_NIP = ['NIP', 'NIY', 'NUPTK']`.
  - Helper `resolveJenisNipKepalaSekolah(): string`, `resolveJenisNipBendahara(): string`, `formatNipKepalaSekolah(?string $fallback = '-'): string`, dan `formatNipBendahara(?string $fallback = '-'): string`.
  - Helper statis `normalizeJenisNip(?string $value): string` yang selalu mengembalikan salah satu dari `NIP`, `NIY`, `NUPTK` (default `'NIP'`).

---

## 3. Antarmuka Modal Buat & Edit Anggaran (`Penganggaran/Index.tsx`)

- Pada blok input **Kepala Sekolah**, menambahkan pemilih `NIP` | `NIY` | `NUPTK` (`jenis_nip_kepala_sekolah`) tepat di sebelah input `nip_kepala_sekolah`, dengan label & placeholder dinamis mengikuti pilihan aktif.
- Pada blok input **Bendahara**, menambahkan pemilih `NIP` | `NIY` | `NUPTK` (`jenis_nip_bendahara`) tepat di sebelah input `nip_bendahara`, dengan label & placeholder dinamis mengikuti pilihan aktif.
- Riwayat penanggung jawab (`buildOfficialHistory` & tombol **Salin dari Tahun Sebelumnya**) ikut menyalin `jenis_nip_kepala_sekolah` dan `jenis_nip_bendahara`.

---

## 4. Penyaluran ke Seluruh Dokumen (PDF, Excel, Preview Layar & Template Word)

- **Controller Data Payloads:** menyertakan `jenis_nip_kepala_sekolah`, `jenis_nip_bendahara` (dan `jenis_nip` pada objek `kepala_sekolah`/`bendahara`) di seluruh controller RKAS, RKAS Perubahan, Alur Kas, BKP Bank, BKP Pembantu Tunai, BKP Umum, BKP Pajak, ROB, Registrasi Penutupan Kas, Berita Acara Penutupan Kas, Realisasi, Rek. Realisasi, BHP, BHM, SPMTH, SPTJ, SP2B, LPH, Kwitansi, Tanda Terima, Surat Pesanan, BKU Audit, dan `SpjPrintManifestService`.
- **141 File Blade PDF & Excel:** mengganti seluruh literal `NIP.` pada blok tanda tangan/identitas Kepala Sekolah dan Bendahara menjadi label dinamis `{{ ... ?? 'NIP' }}.` (termasuk `<td>{{ ... ?? 'NIP' }}</td>` di `surat_pesanan_pdf.blade.php`).
- **Preview Layar React:** `Rekapitulasi.tsx` dan Cover LPJ (`CetakSpj`) menampilkan label dinamis.
- **Template Word Kustom:** menambahkan tag `${label_nip_kepala_sekolah}`, `${label_nip_bendahara}`, `${nip_kepala_sekolah_lengkap}`, `${nip_bendahara_lengkap}` ke katalog & payload (`SpjTemplateService`, `BuildsLaporanTemplatePayloads`, `RekapitulasiTemplateCatalog`, `RekapitulasiTemplatePayloadBuilder`, `KwitansiTemplateService`, `SkSuratTagService`) serta memperbarui seluruh generator Starter `.docx`.

---

## 5. Pengujian

- `tests/Feature/PenganggaranJenisNipTest.php` memverifikasi:
  - CRUD `jenis_nip_kepala_sekolah` (`NIY`) & `jenis_nip_bendahara` (`NUPTK`) dan validasi nilai ilegal.
  - Render PDF & Excel Blade menghasilkan `NIY.` dan `NUPTK.` secara tepat.
  - Kompilasi Word Kustom mengganti `${label_nip_kepala_sekolah}` & `${label_nip_bendahara}` sesuai pilihan.
- Audit grep seluruh `resources/views/` memastikan tidak ada literal `NIP.` tersisa untuk pejabat sekolah.
