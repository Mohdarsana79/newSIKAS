# Spesifikasi Desain: Pengisian Otomatis & Mode Tulis Tangan Tanggal Pembuka BAST

- **Tanggal:** 2026-12-10
- **Status:** Disetujui
- **Ruang Lingkup:** [bast_pdf.blade.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/views/pelengkap/bast_pdf.blade.php), [BastController.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Http/Controllers/BastController.php), [IndonesianDateTextHelper.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Support/IndonesianDateTextHelper.php), [SpjTemplateService.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/app/Services/SpjTemplateService.php), [ModalFormBast.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/FiturPelengkap/Bast/ModalFormBast.tsx), [ModalPrintSettings.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/FiturPelengkap/Bast/ModalPrintSettings.tsx), dan [Index.tsx](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/js/Pages/FiturPelengkap/Bast/Index.tsx) di seluruh 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`).

---

## 1. Tujuan & Aturan Domain

Pada paragraf pembuka Berita Acara Serah Terima Barang (BAST):
- **Mode Otomatis (Default, `kosongkan_tanggal_pdf = false`):**
  - Mengisi hari, tanggal, bulan, dan tahun secara otomatis dalam format **terbilang lengkap** Bahasa Indonesia mengikuti gaya BAP di newSIKAS, diambil dari `tanggal_bast` (atau fallback `bukuKasUmum->tanggal_transaksi` jika `tanggal_bast` kosong).
  - Contoh untuk `2026-12-10`:
    `Pada hari ini, Kamis tanggal Sepuluh bulan Desember tahun Dua Ribu Dua Puluh Enam, yang bertanda tangan di bawah ini:`
- **Mode Tulis Tangan (`kosongkan_tanggal_pdf = true`):**
  - Menampilkan garis kosong (`________________`) pada keempat slot agar pengguna dapat menuliskannya dengan tangan setelah mencetak:
    `Pada hari ini, ________________ tanggal ________________ bulan ________________ tahun ________________, yang bertanda tangan di bawah ini:`

---

## 2. Perubahan Database & Backend

1. **Migrasi:** Menambahkan kolom `boolean('kosongkan_tanggal_pdf')->default(false)->after('tanggal_bast')` ke tabel `basts`, `kinerja_basts`, `silpa_basts`, `kinerja_silpa_basts`, dan `bosda_basts`.
2. **Model (5 varian):** Menambahkan `'kosongkan_tanggal_pdf' => 'boolean'` ke `$casts` pada `Bast`, `KinerjaBast`, `SilpaBast`, `KinerjaSilpaBast`, dan `BosdaBast`.
3. **Helper `App\Support\IndonesianDateTextHelper`:** Menyediakan konversi deterministik `hari(Carbon)`, `bulan(Carbon)`, `terbilang(int)`, dan `openingDateParts(Carbon)` lintas platform tanpa bergantung locale OS.
4. **`BastController`:**
   - Memvalidasi & menyimpan `kosongkan_tanggal_pdf` pada `store()` dan `update()`, serta mengirimkannya di `search()`.
   - Pada `renderPdf()`, menyelesaikan `$kosongkanTanggal` dari query `?kosongkanTanggal=1|0` (jika ada) atau fallback `$bast->kosongkan_tanggal_pdf`, lalu meneruskan `$hariBast`, `$tanggalTerbilang`, `$bulanBast`, `$tahunTerbilang`, dan `$kosongkanTanggal` ke `pelengkap.bast_pdf`.
5. **`SpjTemplateService::buildBastVariables()`:** Menghasilkan `'________________'` untuk variabel hari/tanggal/bulan/tahun pembuka saat `$bast->kosongkan_tanggal_pdf` aktif agar custom `.docx` / PDF kustom konsisten.

---

## 3. Perubahan Frontend

- **`ModalFormBast.tsx`:** Checkbox **"Kosongkan hari, tanggal, bulan, dan tahun untuk ditulis tangan"** pada kartu *Identitas BAST* dengan pratinjau penjelas.
- **`ModalPrintSettings.tsx` + `Bast/Index.tsx`:** Toggle **"Kosongkan hari, tanggal, bulan, & tahun (tulis tangan)"** yang mengikuti nilai BAST terpilih dan dapat diubah langsung sebelum mencetak PDF (`?kosongkanTanggal=1|0`).

---

## 4. Addendum: Pengaturan Kolom TTD (Isi Otomatis vs Kosongkan Tulis Tangan)

- **Migrasi & Model:** Menambahkan `string('pihak_kedua_nip')->nullable()` dan `boolean('kosongkan_ttd_pdf')->default(false)` pada 5 tabel `*_basts` dan cast `'kosongkan_ttd_pdf' => 'boolean'` pada 5 model `*Bast`.
- **Aturan TTD di PDF ([bast_pdf.blade.php](file:///c:/laragon/www/newSIKAS2/newSIKAS/resources/views/pelengkap/bast_pdf.blade.php)):**
  - `.signature-table td` memakai `vertical-align: top;` agar judul **PIHAK PERTAMA** & **PIHAK KEDUA** sejajar lurus di atas meski hanya PIHAK KEDUA yang memiliki baris NIP di bawah nama.
  - **Mode Otomatis (`kosongkanTtd = false`):**
    - **PIHAK PERTAMA:** menampilkan nama saja (`$ttdPihakPertamaNama`, tebal & garis bawah).
    - **PIHAK KEDUA:** menampilkan nama (`$ttdPihakKeduaNama`, tebal & garis bawah) dan di bawahnya label identitas + nomor (`NIP. ...` / `NUPTK. ...` / `NIY. ...` via `OfficialIdLabel::format(...)`) bila NIP tersedia.
  - **Mode Tulis Tangan (`kosongkanTtd = true`):**
    - Kedua kolom hanya menampilkan ruang tanda tangan dan garis kosong `_________________________`.
- **UI & Query Override:** Checkbox terpisah **"Kosongkan kolom tanda tangan (TTD) untuk ditulis tangan"** di `ModalFormBast.tsx` (disertai input opsional `NIP / Identitas` pada kartu Pihak Kedua yang otomatis terisi dari `penganggaran->nip_kepala_sekolah`) + toggle cepat di `ModalPrintSettings.tsx` (`?kosongkanTtd=1|0`).
