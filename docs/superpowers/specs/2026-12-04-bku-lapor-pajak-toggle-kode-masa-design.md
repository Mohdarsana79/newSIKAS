# Desain Toggle Non-Aktifkan Kode Masa Pajak pada Modal Lapor Pajak BKU

**Tanggal:** 2026-12-04  
**Status:** Disetujui  
**Ruang Lingkup:** Modal Lapor Pajak pada Penatausahaan BKU (`resources/js/Pages/Penatausahaan/Bku.tsx` → diekstrak ke `resources/js/Pages/Penatausahaan/Partials/LaporPajakModal.tsx`), endpoint pelaporan pajak (`BukuKasUmumController::laporPajak` & `BukuPajakController::laporPajak`) yang aktif di seluruh varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`), dan pengujian fitur (`tests/Feature/BkuLaporPajakTest.php`).

---

## 1. Tujuan & Latar Belakang

Pada sebagian transaksi pajak sekolah, bendahara tidak menggunakan **Kode Masa Pajak** saat melaporkan pajak di BKU. Saat ini input **Kode Masa Pajak** pada Modal Lapor Pajak bersifat wajib diisi manual tanpa opsi penonaktifan.

Fitur ini menambahkan toggle **Non-aktifkan Kode Masa Pajak** pada Modal Lapor Pajak agar:
1. Ketika toggle dicentang, input **Kode Masa Pajak** otomatis terisi tanda strip (`-`) dan **terkunci** (tidak dapat diedit).
2. Ketika transaksi lama yang sudah tersimpan dengan `kode_masa_pajak === '-'` dibuka kembali di Modal Lapor Pajak, toggle otomatis dalam keadaan **tercentang** dan input terkunci pada `'-'`.
3. Untuk transaksi baru (belum ada `kode_masa_pajak` atau nilainya bukan `'-'`), toggle selalu mulai dalam keadaan **tidak tercentang (OFF)**.
4. Ketika centang toggle dihapus kembali oleh pengguna dalam sesi modal yang sama, input dibuka kuncinya dan memulihkan nilai yang sempat diketik sebelumnya (atau kosong `''` jika sebelumnya memang `'-'` / kosong).
5. Nilai `'-'` tampil apa adanya pada kolom **No. Bukti / No. Buku** baris *Terima Pajak* di laporan BKU, BKP Bank, BKP Tunai, dan BKP Pajak.

---

## 2. Arsitektur Frontend

### 2.1 Ekstraksi Komponen `resources/js/Pages/Penatausahaan/Partials/LaporPajakModal.tsx`
Memisahkan Modal Lapor Pajak dari `Bku.tsx` (4.184 baris) menjadi komponen terfokus yang dapat dipahami dan dirawat mandiri:

- **Props:**
  ```ts
  export interface LaporPajakInitialData {
      tanggal_lapor?: string | null;
      kode_masa_pajak?: string | null;
      ntpn?: string | null;
  }

  export interface LaporPajakModalProps {
      show: boolean;
      onClose: () => void;
      bkuId: number | null;
      initialData: LaporPajakInitialData | null;
      startOfActiveMonth: Date;
  }
  ```
- **State Internal (`useForm` Inertia + state lokal):**
  - `data`: `{ tanggal_lapor: string; kode_masa_pajak: string; ntpn: string; disable_kode_masa_pajak: boolean }`
  - `previousKodeMasaPajak`: menyimpan nilai non-`'-'` terakhir dalam sesi modal agar bisa dipulihkan bila pengguna menonaktifkan lalu mengaktifkan kembali kode masa pajak.
- **Inisialisasi saat Modal Dibuka (`useEffect` pada `[show, bkuId]`):**
  - Hitung `rawKode = (initialData?.kode_masa_pajak ?? '').trim()`.
  - `isDisabled = rawKode === '-'`.
  - Set `data`:
    - `tanggal_lapor`: `initialData?.tanggal_lapor || ''`
    - `kode_masa_pajak`: `isDisabled ? '-' : (initialData?.kode_masa_pajak || '')`
    - `ntpn`: `initialData?.ntpn || ''`
    - `disable_kode_masa_pajak`: `isDisabled`
  - Set `previousKodeMasaPajak = isDisabled ? '' : (initialData?.kode_masa_pajak || '')`.
  - Panggil `clearErrors()` agar pesan error sesi sebelumnya tidak tersisa.
- **Handler Toggle (`handleToggleDisableKodeMasa(checked: boolean)`):**
  - Jika `checked === true`:
    - Jika `data.kode_masa_pajak.trim() !== '' && data.kode_masa_pajak.trim() !== '-'`, simpan ke `previousKodeMasaPajak`.
    - Set `disable_kode_masa_pajak = true` dan `kode_masa_pajak = '-'`.
    - Hapus error `kode_masa_pajak` jika ada.
  - Jika `checked === false`:
    - Set `disable_kode_masa_pajak = false` dan `kode_masa_pajak = previousKodeMasaPajak`.
- **UI/UX di dalam Modal:**
  - **Tanggal Lapor:** tetap menggunakan `DatePicker` dengan `startMonth={startOfActiveMonth}` dan batas `{ before: startOfActiveMonth }`, disertai `<InputError message={errors.tanggal_lapor} />`.
  - **Kode Masa Pajak + Toggle:**
    - Kartu checkbox bergaya Neo-Bento (konsisten dengan toggle SIPLah di `Bku.tsx`): label *"Non-aktifkan Kode Masa Pajak"* + deskripsi singkat *"Isi otomatis tanda strip (-) dan kunci kolom jika tidak menggunakan kode masa pajak."*
    - Header label **Kode Masa Pajak** menampilkan badge status *Terkunci* (dengan ikon `Lock`) saat toggle aktif.
    - Input `TextInput` diberi `disabled={data.disable_kode_masa_pajak}` + styling visual terkunci (`cursor-not-allowed bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-400`) serta `required={!data.disable_kode_masa_pajak}`, disertai `<InputError message={errors.kode_masa_pajak} />`.
  - **NTPN:** tetap wajib diisi normal (uppercase maks. 16 karakter), disertai `<InputError message={errors.ntpn} />`.
  - **Submit:** `post(vroute('bku.lapor-pajak', bkuId), { preserveScroll: true, onSuccess: () => onClose() })`.

### 2.2 Pembersihan Integrasi pada `resources/js/Pages/Penatausahaan/Bku.tsx`
- Mengganti 3 state terpisah (`isLaporPajakOpen`, `selectedBkuIdForPajak`, `isReportingTax`), 3 field pada `useForm` utama (`tanggal_lapor`, `kode_masa_pajak`, `ntpn`), handler `submitLaporPajak`, dan blok JSX modal (baris 3876–3928) menjadi 1 state target terpadu:
  ```ts
  const [laporPajakTarget, setLaporPajakTarget] = useState<{
      id: number;
      tanggal_lapor?: string | null;
      kode_masa_pajak?: string | null;
      ntpn?: string | null;
  } | null>(null);
  ```
- Fungsi `openLaporPajakModal(id, currentData)` (dipakai oleh tombol Desktop maupun `MobileBkuView`) cukup memanggil `setLaporPajakTarget({ id, tanggal_lapor: currentData.tanggal_lapor, kode_masa_pajak: currentData.kode_masa_pajak, ntpn: currentData.ntpn })`.
- Render `<LaporPajakModal show={laporPajakTarget !== null} onClose={() => setLaporPajakTarget(null)} bkuId={laporPajakTarget?.id ?? null} initialData={laporPajakTarget} startOfActiveMonth={startOfActiveMonth} />`.

---

## 3. Arsitektur Backend & Laporan

### 3.1 `App\Http\Controllers\BukuKasUmumController::laporPajak`
- Validasi diperbarui:
  ```php
  $validated = $request->validate([
      'tanggal_lapor' => 'required|date',
      'disable_kode_masa_pajak' => 'nullable|boolean',
      'kode_masa_pajak' => 'required_unless:disable_kode_masa_pajak,true,1|nullable|string|max:50',
      'ntpn' => 'required|string',
  ]);
  ```
- Resolusi nilai:
  ```php
  $kodeMasaPajak = $request->boolean('disable_kode_masa_pajak')
      ? '-'
      : trim((string) ($validated['kode_masa_pajak'] ?? ''));
  ```
- Validasi tambahan: jika `! $request->boolean('disable_kode_masa_pajak') && $kodeMasaPajak === ''`, tolak dengan validation error 422 pada `kode_masa_pajak` (mencegah string spasi kosong lolos).
- Simpan `tanggal_lapor`, `kode_masa_pajak`, dan `ntpn` ke model BKU varian aktif (`$this->BukuKasUmum`).

### 3.2 `App\Http\Controllers\BukuPajakController::laporPajak`
- Menambahkan dukungan `disable_kode_masa_pajak` (`nullable|boolean`) dengan aturan validasi dan resolusi nilai `'-'` yang konsisten dengan `BukuKasUmumController::laporPajak`.

### 3.3 Laporan (BKU, BKP Bank, BKP Tunai, BKP Pajak)
- Tidak ada perubahan kode laporan karena keempat controller sudah meneruskan `$transaksi->kode_masa_pajak` secara langsung sehingga nilai `'-'` tampil apa adanya pada kolom No. Bukti / No. Buku baris *Terima Pajak*.

---

## 4. Pengujian & Verifikasi

1. **PHPUnit (`tests/Feature/BkuLaporPajakTest.php`):**
   - Menyimpan lapor pajak dengan `disable_kode_masa_pajak: true` (baik dengan `kode_masa_pajak: '-'`, `null`, maupun nilai sembarang) selalu menyimpan `kode_masa_pajak = '-'` di database.
   - Menyimpan lapor pajak normal (`disable_kode_masa_pajak: false`) menyimpan nilai kode masa pajak yang diinput (mis. `042026`); bila kosong atau hanya spasi ditolak validasi 422.
   - Kompatibilitas mundur: mengirim `kode_masa_pajak: '-'` tanpa flag `disable_kode_masa_pajak` tetap tersimpan `'-'`.
   - Verifikasi bekerja pada varian selain `reguler` (mis. `kinerja`).
   - Verifikasi `BukuPajakController::laporPajak` mendukung `disable_kode_masa_pajak: true` secara konsisten.
2. **Format & Build:**
   - `vendor/bin/pint --test` pada file PHP yang diubah/ditambah.
   - `php artisan test --filter=BkuLaporPajakTest`.
   - `npm run build` (`tsc && vite build`).
