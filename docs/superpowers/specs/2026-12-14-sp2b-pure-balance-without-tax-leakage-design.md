# Spesifikasi Desain — Perhitungan Saldo Dana Murni SP2B (Bebas Kebocoran Titipan Pajak)

**Tanggal:** 2026-12-14  
**Status:** Disetujui pengguna untuk implementasi

## 1. Latar Belakang & Akar Masalah
Pada laporan **SP2B (Surat Permintaan Pengesahan Belanja)** lintas 5 varian (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`, `bosda`):
1. `Sp2bController::calculate()` sebelumnya menghitung `$saldoAwal` menggunakan `BukuKasService::hitungSaldoTunaiSebelumBulan() + hitungSaldoBankSebelumBulan()` (atau versi `SampaiTanggal` untuk varian berbatas tanggal dinamis seperti BOSDA).
2. Kedua fungsi saldo BKP tersebut dirancang untuk mencerminkan kas fisik (Tunai & Bank) sehingga ikut menambahkan selisih pajak yang belum disetor ke negara (`+ $saldoPajakTunai` / `+ $saldoPajakNonTunai`).
3. Sebaliknya, SP2B mencatat belanja menggunakan nilai **bruto** (`total_transaksi_kotor`, yang sudah termasuk pajak) dan memakai rumus `Saldo Akhir = Saldo Awal + Pendapatan - Belanja` tanpa pos penyetoran pajak tersendiri. Akibatnya, pajak yang dipungut pada periode sebelumnya namun baru disetor pada periode berjalan ikut terbawa ke `Saldo Awal` dan menempel permanen di `Saldo Akhir` (contoh: pajak Tahap 1 Rp 661.531 yang disetor Agustus, atau pajak Oktober Rp 12.000 yang disetor Desember).

## 2. Solusi Arsitektur (Standar SP2B Murni)
1. **Menjaga BKP & SPTJ Tetap Utuh:** `hitungSaldoBankSebelumBulan()`, `hitungSaldoTunaiSebelumBulan()`, `hitungSaldoBankSampaiTanggal()`, dan `hitungSaldoTunaiSampaiTanggal()` **tidak diubah** agar saldo kas fisik BKP Tunai, BKP Bank, dan SPTJ tetap menampilkan posisi kas aktual termasuk titipan pajak sebelum disetor.
2. **Method Saldo Dana Murni Baru di `BukuKasService`:**
   - `hitungSaldoDanaMurniSebelumBulan(int $penganggaran_id, int $bulanTarget): float`
   - `hitungSaldoDanaMurniSampaiTanggal(int $penganggaran_id, string $tanggalBatas, bool $inclusive = true): float`
   - Menghitung saldo dana murni gabungan (`Penerimaan + Bunga Bank - Pajak Bunga - Belanja Bruto - STS Buku Bank - TRK Saldo Awal + Net Penerbitan Cek`), tanpa menambahi titipan pajak dan tanpa pembatasan `max(0, ...)` per kantong Tunai/Bank yang dapat mendistorsi penarikan/setor tunai internal.
3. **Pembaruan `Sp2bController::calculate()`:**
   - Mode `bulan`: menggunakan `hitungSaldoDanaMurniSebelumBulan($penganggaran->id, (int) $bulan)` (tetap menambahkan `saldo_awal` luncuran bulan 1 bila ada).
   - Mode `tahap` dinamis (`usesDynamicTahapDateCutoff`, mis. BOSDA): menggunakan `hitungSaldoDanaMurniSampaiTanggal($penganggaran->id, $startDate, false)` untuk Tahap > 1 (`0` untuk Tahap 1).
   - Mode `tahap` standar: menggunakan `hitungSaldoDanaMurniSebelumBulan($penganggaran->id, $startMonth)` (tetap menambahkan `saldo_awal` luncuran Tahap 1 bila ada).
4. **Klarifikasi Antarmuka (`Sp2bTab.tsx`):**
   - Mengubah sublabel kartu Saldo Akhir menjadi `"Saldo akhir dana murni periode terpilih (di luar titipan pajak)"`.

## 3. Rencana Verifikasi
- Menguji pada `tests/Feature/Sp2bTaxBalanceTest.php` (skenario Agustus Rp 661.531, Desember Rp 12.000, ketahanan tanpa bias `max(0)` Tunai/Bank, varian BOSDA lintas tahap, serta memastikan BKP Tunai/Bank tetap menghitung kas fisik).
- Menjalankan tes regresi `BosdaVariantTest.php` dan `CetakSpjTest.php`, formatting `vendor/bin/pint`, dan `npm run build`.
