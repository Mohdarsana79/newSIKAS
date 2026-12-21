# Desain Teknis v2 — SIKAS → ARKAS 4 Auto-Fill BKU / Penatausahaan

- **Tanggal:** 2026-12-21
- **Target Aplikasi:** ARKAS 4.3.3 Desktop (Electron, Windows 10/11)
- **Status:** Implementasi Fase 1 & 2 (menunggu kalibrasi selector live ARKAS 4.3.3)

## 1. Tujuan & Prinsip Keamanan (Non-Negotiable)
- Memperluas **SIKAS-ARKAS-Helper.exe** (`v2.0.0`) agar mendukung input transaksi **BKU / Penatausahaan** ke antarmuka frontend ARKAS 4.3.3 **tanpa menyentuh `arkas.db`** dan **tanpa memodifikasi binary/ASAR ARKAS**.
- **Human-in-the-loop ketat:**
  - Helper **tidak pernah** menekan tombol `button-submit`, `Simpan`, `Simpan Pembelanjaan`, `Hapus`, `Ya, Hapus`, atau `Tutup BKU`.
  - Tombol `Lanjut` / `Selanjutnya` hanya diizinkan pada navigasi langkah di dalam form `Tambah Pembelanjaan` setelah lolos `assert_not_forbidden()`.
  - `ESC` dan perpindahan fokus keluar dari jendela ARKAS menghentikan proses seketika.
  - **PIN Sinkronisasi** tidak pernah disimpan di disk, `sikas-helper.json`, maupun log lokal.

## 2. Kemasan Tunggal `[ RKAS | BKU ]`
- Satu binary `SIKAS-ARKAS-Helper.exe` (`v2.0.0`) dan 1 paket unduh `.zip` yang sama.
- Tab switcher **`[ RKAS | BKU ]`** di bawah topbar floating panel (`440px`).
- Menggunakan autentikasi `X-Arkas-Sync-Token` + `X-Arkas-Sync-Pin` yang sama dengan RKAS (tidak perlu reset token saat upgrade dari v1.5 ke v2).
- `footer` (`Inspeksi UI` + log status) dipakai bersama oleh kedua tab.

## 3. Ruang Lingkup Transaksi & Urutan Kronologis
Mencakup **4 varian BOSP** (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`; `bosda` dikecualikan).
Antrean disusun per **Tahun → Varian → Bulan (1–12)**, diurutkan kronologis per tanggal dengan prioritas saldo kas:
1. `penerimaan` (`PenerimaanDana`) — checklist + salin cepat
2. `penarikan` (`PenarikanTunai`) — checklist + salin cepat
3. `setor` (`SetorTunai`) — checklist + salin cepat
4. `belanja` (`BukuKasUmum` dengan `is_bunga_record = false` + `uraianDetails` + pajak) — **Auto-Fill penuh**
5. `lapor_pajak` (`BukuKasUmum` dengan `tanggal_lapor` & pajak > 0) — checklist + salin cepat `NTPN`
6. `bunga` (`BukuKasUmum` dengan `is_bunga_record = true`) — checklist + salin cepat

## 4. Kontrak API Backend (`/arkas-agent/bku/*`)
Dilindungi middleware `VerifyArkasAgentCredentials`:
- `GET /arkas-agent/bku/options` — daftar varian BOSP, tahun, dan ringkasan bulan yang berisi transaksi.
- `GET /arkas-agent/bku/queue?variant=&penganggaran_id=&bulan=` — antrean kronologis bulanan + `summary` (`total`, `pending`, `done`, `skipped`, `stale`, `belanja_total`, `kas_total`).
- `POST /arkas-agent/bku/progress` — validasi konteks (`resolveBkuContext`) sebelum menulis ke tabel `arkas_bku_autofill_progress` (`variant`, `penganggaran_id`, `bulan`, `item_key`, `item_fingerprint`, `status`, `device_name`, `marked_at`).
- Deteksi **`stale` (`CEK ULANG`)** otomatis bila tanggal, toko, rincian barang, nominal, atau pajak berubah di SIKAS setelah item ditandai `done`/`skipped`.

## 5. Alur Auto-Fill `Tambah Pembelanjaan` (`bku_uia.py`) & `Lapor Pajak`
Mewarisi `ArkasUiaBase` dari `uia_base.py`:
- **1 klik `Isi Form BKU`** pada item `belanja`:
  1. **Langkah 1 (`nota`)**: SIPLah, Tanggal Transaksi, Jenis (`Tunai` / `Non Tunai` dengan prefix matching saldo live), checkbox *tidak memiliki toko/badan usaha* (mode perorangan), Nama Toko/Penerima (dismiss autocomplete tanpa `{Esc}`), Alamat, `nomor_telepon` (kolom baru di 5 tabel BKU), dan NPWP / checkbox *tidak memiliki NPWP* (dengan pembacaan rect wrapper `Checkbox-module_checkbox`) → klik **`Lanjut`**.
  2. **Langkah 2 (`barang`)**: Nomor Nota, Tanggal Nota, dukungan **multi-item & multi-kegiatan/rekening** (`kegiatanList.0`, `kegiatanList.1`, ... via tombol `Tambah Kegiatan`), checkbox uraian barang RKAS / PTK, Volume, Harga Satuan → klik **`Lanjut`**.
  3. **Langkah 3 (`pajak`)**: Checkbox SIPLah *bebas lapor pajak otomatis* + **verifikasi otomatis** nominal pajak yang dihitung ARKAS 4.3.3 terhadap data SIKAS (peringatan jelas bila perlu penyesuaian manual) → **BERHENTI aman sebelum `Simpan`**.
- **Auto-Fill `Lapor Pajak` (BKU tertutup)**:
  - Kartu `[PAJAK]` ditampilkan di bulan `tanggal_transaksi` (tempat tombol *Lapor Pajak* berada di ARKAS) dengan filter khusus **`Lapor Pajak`**.
  - Mengisi `ntpns.{i}.tanggalLapor` (navigasi kalender *custom header* lintas bulan `react-datepicker__month`) & `ntpns.{i}.ntpn` + tombol `Tambah NTPN` untuk multi-NTPN, lalu **berhenti sebelum `Simpan`**.
- **Tampilan Tabel 8 Kolom (`table_widget.py`)**:
  - Tab RKAS & Tab BKU memakai `ttk.Treeview` modern 8 kolom dengan warna status, scrollbar vertikal/horizontal, dan navigasi keyboard.
- **Fallback `Per Bagian`** (`1. Nota` | `2. Barang` | `3. Pajak`) untuk pengisian bertahap bila operator perlu memilih opsi manual di salah satu langkah.

## 6. Profil Selector (`arkas-4.3.3.json` `v2.3.0`)
- Blok `bku` ditambahkan di level atas profil JSON (100% *backward-compatible* dengan seluruh key RKAS v1.3.0).
- Seluruh selector Langkah 1, 2 (termasuk `tambah_kegiatan_btn` & template `kegiatanList.{keg_index}.uraianList.{index}.*`), 3, dan form `Lapor Pajak` sudah **dikalibrasi live** pada ARKAS 4.3.3.
