import Modal from '@/Components/Modal';
import IconTile from '@/Components/ui/IconTile';
import type { PageProps } from '@/types';
import { usePage } from '@inertiajs/react';
import {
    Activity,
    AlertCircle,
    ArrowLeftRight,
    Bell,
    Building2,
    CheckCircle2,
    Database,
    FileCheck2,
    FileSpreadsheet,
    FileText,
    FolderKanban,
    Globe,
    HardDrive,
    Image,
    Landmark,
    Layers,
    LayoutGrid,
    Lock,
    Megaphone,
    MessageSquarePlus,
    Moon,
    Printer,
    Receipt,
    Search,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Upload,
    UserCheck,
    Wallet,
    Wrench,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type ChangelogKind = 'update' | 'fix';
type ChangelogTab = 'all' | ChangelogKind;

interface ChangelogEntry {
    id: string;
    kind: ChangelogKind;
    tag: string;
    title: string;
    description: string;
    icon: LucideIcon;
    isNew?: boolean;
}

const CHANGELOG_ENTRIES: ChangelogEntry[] = [
    // Pembaruan Fitur (Terbaru di paling atas)
    {
        id: 'sarpras-kir-inventaris',
        kind: 'update',
        tag: 'Sarpras & KIR',
        title: 'Modul Sarpras, KIR & Usulan Kebutuhan Sekolah',
        description:
            'Modul baru dengan 5 tab Neo-Bento (Ringkasan, Ruangan & KIR, Inventaris Barang, Riwayat Mutasi, Usulan Kebutuhan), pencatatan hybrid Batch/Per-Unit, impor Excel Profil Dapodik idempoten, tarik barang BKU lintas varian, cetak KIR resmi format Permendagri (PDF/Excel), stiker QR Code offline & kartu pindai publik aman, pengaturan Pengurus Barang sekolah, kolom Foto khusus dengan modal preview, paginasi tabel, serta kirim usulan kebutuhan langsung ke PBD ARKAS.',
        icon: Building2,
        isNew: true,
    },
    {
        id: 'arkas-autofill-helper-rkas-bku',
        kind: 'update',
        tag: 'ARKAS Helper',
        title: 'SIKAS → ARKAS 4 Auto-Fill Helper (RKAS, BKU & Lapor Pajak)',
        description:
            'Aplikasi desktop portable (.exe) untuk pengisian otomatis form frontend ARKAS 4 (RKAS Awal/Perubahan/Pergeseran, BKU 3 langkah perorangan/toko/telepon/auto-NPWP, serta Lapor Pajak lintas bulan & multi-NTPN) tanpa menyentuh arkas.db dan tanpa menekan Simpan otomatis. Mendukung Kode Pairing 6 Digit + Windows DPAPI, Buat & Salin Token Helper (hash SHA-256 & terenkripsi), serta tampilan tabel yang rapi.',
        icon: ArrowLeftRight,
        isNew: true,
    },
    {
        id: 'laporan-pbd-rkts-rkjm',
        kind: 'update',
        tag: 'PBD & ARKAS',
        title: 'Laporan Resmi PBD, RKTS/RKT & RKJM (AI & Template Sistem)',
        description:
            'Penyusunan otomatis Laporan PBD, RKTS/RKT, dan RKJM menggunakan AI maupun template sistem bawaan dengan pairing otomatis dari file Excel Profil Sekolah Dapodik, pilihan cover interaktif berfont Arial Narrow, Daftar Isi formal 2 level (Romawi & Arab), tanggal pengesahan/TTD otomatis, serta ekspor PDF dan Word (.docx).',
        icon: FileText,
        isNew: true,
    },
    {
        id: 'fitur-shp-hasil-pemeriksaan',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Modul Surat Hasil Pemeriksaan (SHP)',
        description:
            'Penambahan menu baru Surat Hasil Pemeriksaan (SHP) di sidebar untuk menyusun dan mencetak PDF SHP resmi dengan format yang lebih rapi dan presisi.',
        icon: FileCheck2,
        isNew: true,
    },
    {
        id: 'surat-pesanan-bap-multi-transaksi',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Tambah Multi-Transaksi Belanja pada Surat Pesanan & BAP',
        description:
            'Pengguna kini dapat menggabungkan beberapa transaksi belanja yang memiliki nomor nota atau toko/penerima pembayaran yang sama ke dalam satu dokumen Surat Pesanan maupun Berita Acara Pembayaran (BAP), selaras dengan fitur pada BAST.',
        icon: Layers,
        isNew: true,
    },
    {
        id: 'detail-pembayaran-rincian-pencairan',
        kind: 'update',
        tag: 'Penganggaran',
        title: 'Halaman Detail Pembayaran Rincian Pencairan',
        description:
            'Penambahan tombol Detail Pembayaran pada Tab Rincian Pencairan (RKAS Awal, RKAS Perubahan, & SiLPA lintas varian) dilengkapi 4 kartu KPI, grafik Tren Bulanan, Donut Komposisi Pajak & Sebaran Bank, Peringkat Top 10 Penerima, tabel penerima ber-avatar dengan tombol salin nomor rekening 1-klik, modal rincian per rekening, filter Tahap & Bulan, serta ekspor PDF dan Excel (.xlsx).',
        icon: Landmark,
    },
    {
        id: 'bap-foto-dokumentasi-tanpa-batas',
        kind: 'update',
        tag: 'BAP',
        title: 'Unggah Foto Dokumentasi BAP Tanpa Batas (> 4 Foto)',
        description:
            'Penghapusan batas maksimal 4 foto pada Berita Acara Pembayaran (BAP). Pengguna kini bebas mengunggah lebih dari 4 foto dokumentasi dengan paginasi otomatis 4 foto (2×2) per halaman pada cetak PDF serta dukungan tag dinamis foto dokumentasi pada template Word (.docx).',
        icon: Image,
    },
    {
        id: 'multi-provider-ai',
        kind: 'update',
        tag: 'AI & Profil',
        title: 'Multi-Provider AI (DeepSeek, Google Gemini & 9router / AI Lokal)',
        description:
            'Kini Anda dapat memilih penyedia AI antara DeepSeek, Google Gemini (menggunakan Gemini API Key yang sama dengan Suara TTS), atau 9router / AI Lokal (Ollama, LM Studio, dan endpoint OpenAI-compatible) pada Pengaturan Profil—lengkap dengan provider cadangan (fallback), pewarisan otomatis konfigurasi Bendahara, serta tombol Uji Model langsung.',
        icon: Sparkles,
    },
    {
        id: 'keamanan-sistem',
        kind: 'update',
        tag: 'Keamanan',
        title: 'Peningkatan Keamanan Sistem & Perlindungan Anti AI Robot',
        description:
            'Peningkatan sistem keamanan dari serangan dan pencegahan AI robot.',
        icon: ShieldCheck,
    },
    {
        id: 'penerbitan-cek-tabungan',
        kind: 'update',
        tag: 'Rekapitulasi',
        title: 'Pencatatan Penerbitan Cek Tabungan (5 Varian)',
        description:
            'Penambahan tombol & modal Penerbitan Cek opsional per tahun anggaran di halaman Rekapitulasi lintas 5 varian dengan input multi-card (Mutasi Debit & Mutasi Kredit) yang otomatis tercatat ke BKP Bank, BKP Umum, perhitungan saldo berjalan, serta ekspor PDF, Excel, dan Word.',
        icon: Wallet,
    },
    {
        id: 'tambah-kegiatan-2-bku',
        kind: 'update',
        tag: 'BKU',
        title: 'Tambah Kegiatan Belanja pada Nomor Nota yang Sama',
        description:
            'Penambahan tombol "+ Tambah Kegiatan" pada BKU untuk mencatat lebih dari satu kegiatan belanja dalam Nomor Nota yang sama, lengkap dengan mode edit terpadu, perhitungan pajak terintegrasi per kegiatan, serta pencegahan duplikasi kombinasi Nota + Kegiatan + Rekening.',
        icon: Wallet,
    },
    {
        id: 'sppd-dan-kwitansi-perjis',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Modul SPPD & Kwitansi Perjalanan Dinas (Perjis)',
        description:
            'Modul baru SPPD (Poin 1–10 & Lembar Visum) dan Kwitansi Perjis lintas 5 varian bergaya Neo-Bento dengan perhitungan biaya & terbilang otomatis, pilihan transaksi BKU berbentuk tabel, format Rupiah, Custom Template Word (.docx), serta pengaturan ukuran kertas & font saat unduh PDF satuan maupun unduh semua.',
        icon: Receipt,
    },
    {
        id: 'penerimaan-dana-lainnya',
        kind: 'update',
        tag: 'Penatausahaan',
        title: 'Pencatatan Penerimaan Dana Lainnya (Kas Bank)',
        description:
            'Opsi baru pada modal Daftar Penerimaan Dana lintas 5 varian untuk mencatat dana lainnya yang tidak diketahui asalnya dan telah dikembalikan ke kas bank (uraian bebas, tanggal dana, nominal Rupiah). Otomatis tercatat di BKU, BKP Bank, dan BKP Umum tanpa mengganggu pemenuhan pagu Tahap 1/Tahap 2.',
        icon: Wallet,
    },
    {
        id: 'bosda-revisi-skema',
        kind: 'update',
        tag: 'BOSDA',
        title: 'Penyesuaian Skema Varian BOS Daerah (BOSDA)',
        description:
            'BOSDA kini memakai 1 dokumen RKAS per tahun (tanpa RKAS Perubahan & tanpa SiLPA/Saldo Awal), perencanaan fleksibel 12 bulan tanpa kuncian 50%/50%, tidak memblokir BKU Juli–Desember meski Tahap 1 cair di semester II, serta batas periode laporan SPMTH/SPTJ/SP2B/LPH dinamis mengikuti tanggal terima Tahap 2.',
        icon: Layers,
    },
    {
        id: 'pbd-arkas-module',
        kind: 'update',
        tag: 'PBD & ARKAS',
        title: 'Modul PBD Rapor Pendidikan & ARKAS (AI)',
        description:
            'Impor Excel Rapor Pendidikan lengkap persis format asli (Laporan Rapor, 2.2 Prioritas, 2.1 Keseluruhan), analisis AI, penyusunan RKJP, dan Lembar Kerja ARKAS terintegrasi beserta ekspor PDF dan Workbook Excel.',
        icon: Sparkles,
    },
    {
        id: 'pbd-ssh-dual-uraian',
        kind: 'update',
        tag: 'PBD & SSH',
        title: 'Katalog SSH & Dual Uraian (ARKAS + SIKAS)',
        description:
            'Pemetaan item SSH ARKAS Tools (nomor rekening belanja, satuan, dan batas atas harga), pengisian otomatis Kegiatan ARKAS dari kode kegiatan, serta dua tampilan uraian (SSH & SIKAS) berkode rekening dengan opsi cetak PDF.',
        icon: Database,
    },
    {
        id: 'ui-modal-neo-bento',
        kind: 'update',
        tag: 'Antarmuka',
        title: 'UI Modal Neo-Bento (PBD ARKAS & SK Surat)',
        description:
            'Pembaruan seluruh modal SK & Surat (termasuk Buat/Edit Surat 2-kolom fullscreen) serta form fullscreen RKJP/ARKAS bergaya Neo-Bento, lengkap dengan input format Rupiah Indonesia (344.000) dan textarea yang dapat di-resize.',
        icon: LayoutGrid,
    },
    {
        id: 'external-storage-db-backup',
        kind: 'update',
        tag: 'Penyimpanan',
        title: 'Penyimpanan File Eksternal & Backup Database-Only',
        description:
            'Atur folder penyimpanan file (PDF, Gambar, Word) di direktori eksternal pilihan sendiri sehingga backup manual dan auto-backup hanya mencadangkan database agar tetap ringan dan tidak membengkak.',
        icon: HardDrive,
    },
    {
        id: 'sk-surat-5-varian',
        kind: 'update',
        tag: 'Dokumen',
        title: 'SK & Surat 5 Varian Terisolasi',
        description:
            'Folder, master template Word (.docx), dokumen surat, dan arsip scan kini terpisah penuh pada 5 varian sumber dana (Reguler, Kinerja, SiLPA Reguler, SiLPA Kinerja, BOS Daerah) dengan sumber data tag dinamis terkunci otomatis.',
        icon: FolderKanban,
    },
    {
        id: 'varian-bosda',
        kind: 'update',
        tag: 'Sumber Dana',
        title: 'Dukungan Varian BOS Daerah (BOSDA)',
        description:
            'Penambahan varian sumber dana ke-5 (BOS Daerah) secara penuh mulai dari Penganggaran, Penatausahaan/BKU, Fitur Pelengkap, Laporan, Cetak SPJ, hingga Portal Transparansi.',
        icon: Layers,
    },
    {
        id: 'bap-dokumentasi',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Berita Acara Pembayaran (BAP) & Foto Dokumentasi',
        description:
            'Modul baru penyusunan dan cetak PDF Berita Acara Pembayaran (BAP) lengkap dengan unggah lampiran foto dokumentasi pada seluruh 5 varian.',
        icon: FileCheck2,
    },
    {
        id: 'spk-pekerjaan',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Surat Perintah Kerja (SPK)',
        description:
            'Modul baru pembuatan dan cetak PDF Surat Perintah Kerja (SPK) lengkap dengan rincian pekerjaan serta perhitungan PPN otomatis pada seluruh 5 varian.',
        icon: FileText,
    },
    {
        id: 'rekening-koran',
        kind: 'update',
        tag: 'Pelengkap',
        title: 'Arsip Rekening Koran (5 Varian)',
        description:
            'Menu khusus untuk mengunggah, mengelola, dan meninjau arsip mutasi rekening koran (PDF maupun gambar) secara terpisah per varian sumber dana.',
        icon: Building2,
    },
    {
        id: 'storage-health-optimizer',
        kind: 'update',
        tag: 'Sistem',
        title: 'Monitor Kesehatan Storage & Optimasi Gambar',
        description:
            'Panel pemantauan ukuran dan kapasitas penyimpanan, peringatan berkas PDF berukuran besar, serta kompresi gambar otomatis saat unggah.',
        icon: Activity,
    },
    {
        id: 'rekapitulasi-custom-word',
        kind: 'update',
        tag: 'Pelaporan',
        title: 'Template Word Kustom di Rekapitulasi',
        description:
            'Dukungan ekspor dan cetak laporan Rekapitulasi menggunakan template Word (.docx) kustom sesuai kebutuhan format sekolah.',
        icon: FileSpreadsheet,
    },
    {
        id: 'tarik-pergeseran-arkas',
        kind: 'update',
        tag: 'ARKAS',
        title: 'Tarik Pergeseran Anggaran dari ARKAS',
        description:
            'Penarikan otomatis data pergeseran anggaran RKAS langsung dari database ARKAS ke newSIKAS agar pencatatan tetap selaras.',
        icon: ArrowLeftRight,
    },
    {
        id: 'kop-hybrid-dan-identitas',
        kind: 'update',
        tag: 'Profil & Anggaran',
        title: 'Kop Surat Hybrid & Pilihan Jenis Identitas',
        description:
            'Upload gambar kop surat kembali tersedia berdampingan dengan Kop Surat Builder, ditambah pilihan jenis nomor identitas pejabat (NIP, NUPTK, NI PPPK, dll.) pada Penganggaran.',
        icon: Image,
    },
    {
        id: 'ui-ux',
        kind: 'update',
        tag: 'Antarmuka',
        title: 'Pembaruan Tampilan UI/UX',
        description:
            'Desain antarmuka aplikasi diperbarui dengan gaya Neo-Bento yang lebih modern, bersih, dan nyaman di berbagai ukuran layar.',
        icon: LayoutGrid,
    },
    {
        id: 'kop-builder',
        kind: 'update',
        tag: 'Profil',
        title: 'Kop Surat Builder',
        description:
            'Penyusun kop surat pada menu Profil Sekolah untuk memudahkan pembuatan kop surat resmi secara mandiri.',
        icon: FileText,
    },
    {
        id: 'sk-surat',
        kind: 'update',
        tag: 'Dokumen',
        title: 'Generator Dokumen SK & Surat Word',
        description:
            'Unggah templat dokumen Word (.docx) sendiri untuk SK, surat, atau lampiran LPJ; sistem membaca tag otomatis dari data sekolah, BKU, penganggaran, dan PTK sesuai varian aktif.',
        icon: FileText,
    },
    {
        id: 'role-kepsek',
        kind: 'update',
        tag: 'Hak Akses',
        title: 'Role Akun Kepala Sekolah',
        description:
            'Akun khusus Kepala Sekolah untuk memudahkan peninjauan perencanaan RKAS Awal dan RKAS Perubahan.',
        icon: UserCheck,
    },
    {
        id: 'konfirmasi-tarik-arkas',
        kind: 'update',
        tag: 'ARKAS',
        title: 'Modal Konfirmasi Tarik ARKAS',
        description:
            'Menampilkan peringatan selisih data apabila terdapat perubahan atau pergeseran pada ARKAS yang belum tersinkronisasi dengan newSIKAS.',
        icon: AlertCircle,
    },
    {
        id: 'akses-jaringan',
        kind: 'update',
        tag: 'Jaringan',
        title: 'Fitur Akses Jaringan (Mode Online)',
        description:
            'newSIKAS kini dapat diakses dari luar jaringan sekolah melalui IP Publik, hosting, VPS, layanan tunnel (Cloudflare Tunnel/ngrok), maupun server lokal.',
        icon: Globe,
    },
    {
        id: 'cek-anggaran',
        kind: 'update',
        tag: 'Penganggaran',
        title: 'Cek Anggaran',
        description:
            'Pengecekan kesesuaian anggaran langsung dari data ARKAS saat melakukan input penganggaran baru.',
        icon: CheckCircle2,
    },
    {
        id: 'cek-penerimaan',
        kind: 'update',
        tag: 'Penerimaan',
        title: 'Cek Penerimaan Dana',
        description:
            'Pemeriksaan data penerimaan dana langsung dari ARKAS agar pencatatan dana masuk lebih akurat.',
        icon: CheckCircle2,
    },
    {
        id: 'auto-backup',
        kind: 'update',
        tag: 'Keamanan',
        title: 'Auto Backup Sistem',
        description:
            'Pencadangan database-only otomatis secara berkala yang cepat dan hemat ruang untuk menjaga keamanan data sekolah.',
        icon: Database,
    },
    {
        id: 'poster-transparansi',
        kind: 'update',
        tag: 'Publikasi',
        title: 'Poster Transparansi',
        description:
            'Fitur pembuatan dan pencetakan poster transparansi penggunaan dana BOSP siap cetak.',
        icon: Image,
    },
    {
        id: 'portal-transparansi',
        kind: 'update',
        tag: 'Publik',
        title: 'Halaman Portal Transparansi',
        description:
            'Halaman publik agar masyarakat dapat melihat langsung laporan dan realisasi penggunaan dana BOSP.',
        icon: Globe,
    },
    {
        id: 'notif-update',
        kind: 'update',
        tag: 'Sistem',
        title: 'Notifikasi Update Aplikasi',
        description:
            'Pemberitahuan otomatis apabila tersedia pembaruan versi terbaru aplikasi.',
        icon: Bell,
    },
    {
        id: 'form-pengaduan',
        kind: 'update',
        tag: 'Dukungan',
        title: 'Form Pengaduan',
        description:
            'Formulir pengaduan langsung pada halaman Beranda untuk menghubungi tim pengembang.',
        icon: MessageSquarePlus,
    },
    {
        id: 'cetak-spj',
        kind: 'update',
        tag: 'Pelaporan',
        title: 'Halaman Cetak SPJ Terpadu',
        description:
            'Halaman khusus untuk menyusun bendel, mendesain cover LPJ modern, dan mencetak laporan SPJ dalam satu alur.',
        icon: Printer,
    },
    {
        id: 'pergeseran-anggaran',
        kind: 'update',
        tag: 'Anggaran',
        title: 'Fitur Pergeseran Anggaran',
        description:
            'Mendukung proses pergeseran anggaran sesuai kode rekening belanja yang ditentukan.',
        icon: ArrowLeftRight,
    },
    // Perbaikan & Optimasi (Terbaru di paling atas)
    {
        id: 'fix-pbd-cover-toc-docx-pengesahan',
        kind: 'fix',
        tag: 'PBD & ARKAS',
        title: 'Perbaikan Cover, Daftar Isi, Tanggal Pengesahan & Word (.docx) Laporan PBD',
        description:
            'Memperbaiki cover PDF full-bleed & klasik agar simetris dalam margin A4 tanpa tertimpa header, merapikan Daftar Isi formal 2 level lengkap dengan dot leader dan nomor halaman, memperbaiki validitas XML ekspor Word (.docx), mengisi otomatis tanggal pengesahan/TTD/Berita Acara, serta memperbaiki error 422 saat AI membuat draf Lembar Kerja ARKAS.',
        icon: FileText,
        isNew: true,
    },
    {
        id: 'fix-login-throttle-429',
        kind: 'fix',
        tag: 'Keamanan',
        title: 'Pesan Batas Kesalahan Login 429 yang Lebih Jelas',
        description:
            'Ketika pengguna salah memasukkan username/password sebanyak 3 kali atau terkena HTTP 429, sistem kini menampilkan pesan berbahasa Indonesia yang jelas untuk menunggu selama 1 menit sebelum mencoba kembali.',
        icon: Lock,
        isNew: true,
    },
    {
        id: 'fix-sarpras-pg-bku-foto-pagination',
        kind: 'fix',
        tag: 'Sarpras & KIR',
        title: 'Perbaikan PostgreSQL, Foto Barang, Pengurus Barang & Paginasi Sarpras',
        description:
            'Memperbaiki error 500 kolom ref_ptks saat membuka halaman Sarpras, memperbaiki error PostgreSQL FOR UPDATE pada tarik barang BKU, menyajikan foto langsung melalui route Laravel (tanpa bergantung symlink public/storage) dengan kolom Foto & modal preview, menghapus SweetAlert2 menjadi toast/modal Neo-Bento native, serta menambahkan paginasi dengan dropdown baris per halaman yang rapi.',
        icon: Wrench,
        isNew: true,
    },
    {
        id: 'fix-arkas-helper-token-copy',
        kind: 'fix',
        tag: 'ARKAS Helper',
        title: 'Penggantian Unduh ZIP ke Buat & Salin Token Helper Terenkripsi',
        description:
            'Menghapus tombol unduh paket .zip pada tab Auto-Fill RKAS & BKU dan menggantinya dengan fitur Buat Token Helper. Token disimpan sebagai hash SHA-256 (untuk verifikasi aman) dan salinan terenkripsi APP_KEY agar pengguna berwenang dapat menampilkan dan menyalin token kapan saja.',
        icon: ShieldCheck,
        isNew: true,
    },
    {
        id: 'fix-detail-pembayaran-tahap-2',
        kind: 'fix',
        tag: 'Penganggaran',
        title: 'Perbaikan Tampilan Nama & Rekening Tahap 2 pada Detail Pembayaran',
        description:
            'Menyempurnakan resolusi penerima pada RKAS Perubahan Tahap 2 agar item yang identitas penerimanya tersimpan di RKAS Murni atau bulan lain dalam grup yang sama otomatis tampil akurat tanpa mencampur penerima berbeda maupun menggandakan potongan pajak.',
        icon: CheckCircle2,
    },
    {
        id: 'fix-sp2b-saldo-akhir-pajak',
        kind: 'fix',
        tag: 'Pelaporan',
        title: 'Perbaikan Perhitungan Saldo Akhir Dana Murni SP2B (Pajak)',
        description:
            'Memisahkan perhitungan saldo dana murni SP2B dari saldo kas fisik BKP sehingga pajak yang belum atau sudah dibayar tidak lagi terbaca sebagai sisa saldo pajak pada saldo akhir laporan SP2B.',
        icon: Receipt,
    },
    {
        id: 'fix-modal-preview-pdf-csp',
        kind: 'fix',
        tag: 'Cetak & Keamanan',
        title: 'Perbaikan Modal Preview PDF Terblokir (CSP Same-Origin)',
        description:
            'Menyesuaikan kebijakan Content Security Policy (frame-ancestors & object-src khusus PDF same-origin) sehingga seluruh modal preview dokumen PDF di aplikasi kembali tampil normal tanpa error pemblokiran browser.',
        icon: Printer,
    },
    {
        id: 'fix-blank-putih-login-ziggy',
        kind: 'fix',
        tag: 'Sistem',
        title: 'Perbaikan Layar Blank Putih Setelah Login / Logout',
        description:
            'Menyinkronkan sesi tamu dan sesi terautentikasi agar daftar route otomatis diperbarui saat login maupun logout tanpa memicu layar blank putih, sekaligus menjaga modal Informasi Rilis tetap tampil normal.',
        icon: ShieldCheck,
    },
    {
        id: 'fix-keamanan-2fa-otp-sanitasi',
        kind: 'fix',
        tag: 'Keamanan',
        title: 'Penguatan Keamanan 2FA, Reset Sandi OTP & Sanitasi Dokumen',
        description:
            'Kode keamanan login 2FA kini disimpan aman dalam bentuk hash satu arah dengan pembatasan percobaan gagal (anti brute-force), penguatan OTP reset kata sandi (hash token, batas salah 5x, dan kebijakan kata sandi kuat), sanitasi XSS laporan AI RKAS & unggahan logo SVG Kop Surat, proteksi Zip Slip & allowlist biner restore backup, penjagaan injeksi konfigurasi .env, serta isolasi varian pada ekspor PDF Audit BKU.',
        icon: Lock,
    },
    {
        id: 'fix-ai-model-tidak-tersedia',
        kind: 'fix',
        tag: 'AI',
        title: 'Penanganan Error Model AI Tidak Tersedia (9router & Provider AI)',
        description:
            'Mengganti pesan error teknis HTTP 503/404 menjadi panduan berbahasa Indonesia yang jelas ketika model AI sudah tidak tersedia atau tidak ditemukan, lengkap dengan pintasan menuju Pengaturan AI dari Copilot Drawer.',
        icon: AlertCircle,
    },
    {
        id: 'fix-bast',
        kind: 'fix',
        tag: 'BAST',
        title: 'Opsi Tulis Tangan Tanggal & Kolom TTD serta NIP Pihak Kedua BAST',
        description:
            'Menambahkan opsi "Kosongkan hari, tanggal, bulan, & tahun (tulis tangan)" dan "Kosongkan kolom tanda tangan / TTD (tulis tangan)" pada cetak BAST lintas 5 varian (selaras ke Template Word kustom), serta kolom NIP/Identitas Pihak Kedua otomatis dari Kepala Sekolah.',
        icon: FileCheck2,
    },
    {
        id: 'fix-backup-database-rsv',
        kind: 'fix',
        tag: 'Backup',
        title: 'Perbaikan Format Backup Database Ekstensi .rsv',
        description:
            'Mengubah kontainer arsip backup database manual dan auto-backup menjadi format biner khusus .rsv agar ekstensi berkas tidak berubah menjadi .zip saat dikirim lewat WhatsApp, sambil tetap kompatibel untuk restore berkas backup lama.',
        icon: HardDrive,
    },
    {
        id: 'fix-bku-edit-validasi-volume',
        kind: 'fix',
        tag: 'Penatausahaan',
        title: 'Perbaikan Validasi Volume Saat Edit Pembelanjaan BKU',
        description:
            'Memperbaiki perhitungan kuota volume FIFO pada modal Edit Pembelanjaan BKU agar pengubahan Nomor Nota atau rincian belanja tidak lagi keliru memblokir simpan dengan peringatan "Jumlah melebihi volume yang tersedia!".',
        icon: CheckCircle2,
    },
    {
        id: 'fix-fullscreen-modal-zoom-height',
        kind: 'fix',
        tag: 'Antarmuka',
        title: 'Perbaikan Tinggi Modal Fullscreen & Posisi Tombol Simpan',
        description:
            'Mengatasi pemotongan tinggi modal fullscreen (max-h-screen/100dvh) pada mode skala 80% desktop di modul PBD ARKAS dan SK & Surat agar tombol simpan menempel rapi di tepi bawah layar dan form bebas terpotong.',
        icon: LayoutGrid,
    },
    {
        id: 'fix-pbd-ai-rkjp-dan-validasi',
        kind: 'fix',
        tag: 'PBD & ARKAS',
        title: 'Perbaikan AI Draft RKJP 422 & Validasi Form SSH',
        description:
            'Memperbaiki kegagalan 422 saat AI menyusun draf RKJP dengan pemulihan JSON terpotong, mengunci Uraian ARKAS dan No. Rekening sebagai read-only sesuai pilihan SSH, serta menambahkan validasi eksplisit sebelum simpan.',
        icon: CheckCircle2,
    },
    {
        id: 'fix-uraian-bku-arkas',
        kind: 'fix',
        tag: 'Penatausahaan',
        title: 'Perbaikan Uraian BKU & Tarik ARKAS Mode 2',
        description:
            'Menghapus penambahan awalan otomatis "Lunas Bayar" pada input/edit BKU serta merapikan uraian opsional saat tarik data dari ARKAS.',
        icon: ArrowLeftRight,
    },
    {
        id: 'fix-pdf-kwitansi-tanda-terima',
        kind: 'fix',
        tag: 'Cetak',
        title: 'Perbaikan Nama File PDF Kwitansi & Tanda Terima',
        description:
            'Menyeragamkan penamaan berkas ekspor PDF Kwitansi serta memperbaiki fallback data pada 8 templat cetak Tanda Terima.',
        icon: Receipt,
    },
    {
        id: 'fix-kop-dokumen',
        kind: 'fix',
        tag: 'Cetak',
        title: 'Kop Surat di Penganggaran & Penatausahaan',
        description:
            'Dokumen penganggaran dan penatausahaan kini otomatis menggunakan pengaturan kop surat aktif (baik hasil upload gambar maupun Kop Surat Builder).',
        icon: FileText,
    },
    {
        id: 'fix-dark-mode',
        kind: 'fix',
        tag: 'Tema',
        title: 'Penyempurnaan Mode Gelap (Dark Mode)',
        description:
            'Perbaikan kontras warna dan keterbacaan komponen pada Mode Gelap agar lebih halus dan nyaman dipandang.',
        icon: Moon,
    },
    {
        id: 'fix-tarik-arkas',
        kind: 'fix',
        tag: 'ARKAS',
        title: 'Peningkatan Tarik Data ARKAS',
        description:
            'Menyandingkan uraian ARKAS dengan uraian newSIKAS sehingga penarikan data tidak menimpa data yang sudah ada dan meminimalkan kesalahan input.',
        icon: ArrowLeftRight,
    },
    {
        id: 'fix-upload-arkas-db',
        kind: 'fix',
        tag: 'Database',
        title: 'Perbaikan Upload Arkas.db',
        description:
            'Memperbaiki stabilitas proses unggah berkas Arkas.db baik saat mode online maupun offline.',
        icon: Upload,
    },
    {
        id: 'fix-android-ui',
        kind: 'fix',
        tag: 'Mobile',
        title: 'Optimasi UI pada Mode Android',
        description:
            'Perbaikan tata letak antarmuka agar lebih rapi, responsif, dan nyaman dioperasikan melalui perangkat Android.',
        icon: Smartphone,
    },
    {
        id: 'fix-libre-office',
        kind: 'fix',
        tag: 'Cetak',
        title: 'Perbaikan Kompatibilitas LibreOffice',
        description:
            'Perbaikan pada fungsi LibreOffice pada saat melakukan cetak kustom template.',
        icon: Printer,
    },
    {
        id: 'fix-pembaharuan',
        kind: 'fix',
        tag: 'Update',
        title: 'Perbaikan Fitur Update Pembaharuan',
        description:
            'Perbaiki fitur pembaharuan yang gagal memuat autobackup tapi tetap berjalan sukses',
        icon: Database,
    },
];

function ChangelogBentoCard({ entry }: { entry: ChangelogEntry }) {
    const Icon = entry.icon;
    const isUpdate = entry.kind === 'update';

    return (
        <article
            className={`group flex items-start gap-3 rounded-2xl border p-3.5 transition ${
                isUpdate
                    ? 'border-emerald-200/80 bg-emerald-50/55 hover:border-emerald-300 hover:bg-emerald-50 dark:border-emerald-500/20 dark:bg-emerald-500/[0.06] dark:hover:border-lime-400/35 dark:hover:bg-emerald-500/[0.1]'
                    : 'border-amber-200/80 bg-amber-50/55 hover:border-amber-300 hover:bg-amber-50 dark:border-amber-500/20 dark:bg-amber-500/[0.06] dark:hover:border-amber-400/35 dark:hover:bg-amber-500/[0.1]'
            }`}
        >
            <div
                className={`mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border shadow-sm ${
                    isUpdate
                        ? 'border-emerald-200 bg-white text-emerald-700 dark:border-lime-400/25 dark:bg-lime-400/15 dark:text-lime-300'
                        : 'border-amber-200 bg-white text-amber-700 dark:border-amber-400/25 dark:bg-amber-400/15 dark:text-amber-300'
                }`}
            >
                <Icon className="h-4 w-4" />
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={`rounded-md px-1.5 py-0.5 text-[9.5px] font-black uppercase tracking-wider ${
                            isUpdate
                                ? 'bg-emerald-600/10 text-emerald-800 dark:bg-lime-400/20 dark:text-lime-300'
                                : 'bg-amber-600/10 text-amber-800 dark:bg-amber-400/20 dark:text-amber-300'
                        }`}
                    >
                        {isUpdate ? 'Baru' : 'Fix'}
                    </span>
                    <span className="rounded-md bg-white/80 px-1.5 py-0.5 text-[9.5px] font-bold text-slate-600 ring-1 ring-slate-200/70 dark:bg-white/[0.06] dark:text-slate-300 dark:ring-white/10">
                        {entry.tag}
                    </span>
                    {entry.isNew && (
                        <span className="rounded-md bg-lime-400 px-1.5 py-0.5 text-[9.5px] font-black uppercase tracking-wider text-slate-950 shadow-sm">
                            Terbaru
                        </span>
                    )}
                </div>

                <h4 className="mt-1.5 text-[13px] font-extrabold leading-snug text-slate-900 dark:text-white">
                    {entry.title}
                </h4>
                <p className="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                    {entry.description}
                </p>
            </div>
        </article>
    );
}

export default function ChangelogModal() {
    const { flash, systemUpdate } = usePage<PageProps<{ flash?: { show_changelog?: boolean } }>>().props;
    const currentVersion = systemUpdate?.currentVersion || '2026.38';
    const [isOpen, setIsOpen] = useState(false);
    const [activeTab, setActiveTab] = useState<ChangelogTab>('all');
    const [searchQuery, setSearchQuery] = useState('');

    useEffect(() => {
        // Tampilkan modal secara otomatis ketika flash.show_changelog bernilai true
        if (flash?.show_changelog) {
            setIsOpen(true);
        }
    }, [flash]);

    const closeModal = () => {
        setIsOpen(false);
        window.dispatchEvent(new Event('changelog_closed'));
    };

    const totalUpdates = useMemo(
        () => CHANGELOG_ENTRIES.filter((e) => e.kind === 'update').length,
        [],
    );
    const totalFixes = useMemo(
        () => CHANGELOG_ENTRIES.filter((e) => e.kind === 'fix').length,
        [],
    );

    const normalizedQuery = searchQuery.trim().toLowerCase();

    const filteredEntries = useMemo(
        () =>
            CHANGELOG_ENTRIES.filter((entry) => {
                if (activeTab !== 'all' && entry.kind !== activeTab) {
                    return false;
                }
                if (!normalizedQuery) return true;
                return (
                    entry.title.toLowerCase().includes(normalizedQuery) ||
                    entry.description.toLowerCase().includes(normalizedQuery) ||
                    entry.tag.toLowerCase().includes(normalizedQuery)
                );
            }),
        [activeTab, normalizedQuery],
    );

    const visibleUpdates = useMemo(
        () => filteredEntries.filter((e) => e.kind === 'update'),
        [filteredEntries],
    );
    const visibleFixes = useMemo(
        () => filteredEntries.filter((e) => e.kind === 'fix'),
        [filteredEntries],
    );

    const filterTabs: Array<{ key: ChangelogTab; label: string; count: number }> = [
        { key: 'all', label: 'Semua', count: CHANGELOG_ENTRIES.length },
        { key: 'update', label: 'Pembaruan', count: totalUpdates },
        { key: 'fix', label: 'Perbaikan', count: totalFixes },
    ];

    return (
        <Modal
            show={isOpen}
            onClose={closeModal}
            maxWidth="6xl"
            ariaLabelledBy="changelog-modal-title"
        >
            <div className="flex flex-col bg-white md:h-[92dvh] md:max-h-[92dvh] md:overflow-hidden md:rounded-[26px] dark:bg-[#15131F]">
                {/* Inset Dark Emerald Hero Card (aman di bawah drag-handle Android, ringkas 1-baris di Desktop) */}
                <div className="px-4 pt-1.5 md:px-6 md:pt-5">
                    <div className="relative overflow-hidden rounded-[22px] border border-emerald-950/70 bg-gradient-to-br from-[#06241B] via-[#072B21] to-[#0B3B2D] p-4 text-white shadow-lg md:px-5 md:py-4 dark:border-emerald-400/20">
                        <div className="pointer-events-none -right-10 -top-10 absolute h-36 w-36 rounded-full bg-lime-400/15 blur-3xl" />
                        <div className="pointer-events-none -bottom-10 -left-10 absolute h-28 w-28 rounded-full bg-emerald-400/10 blur-3xl" />

                        <div className="relative flex items-start justify-between gap-3 lg:items-center">
                            <div className="flex min-w-0 flex-1 flex-col gap-3.5 lg:flex-row lg:items-center lg:justify-between">
                                <div className="flex min-w-0 items-start gap-3">
                                    <IconTile tone="lime" size="md">
                                        <Megaphone />
                                    </IconTile>
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2
                                                id="changelog-modal-title"
                                                className="text-base font-black tracking-tight text-white md:text-lg"
                                            >
                                                Informasi Rilis
                                            </h2>
                                            <span className="rounded-full bg-lime-400/15 px-2.5 py-0.5 text-[11px] font-extrabold text-lime-300 ring-1 ring-lime-400/30">
                                                SIKAS V.{currentVersion}
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-xs leading-relaxed text-emerald-100/80">
                                            Ringkasan fitur baru, penyempurnaan sistem, dan perbaikan performa terbaru.
                                        </p>
                                    </div>
                                </div>

                                {/* Compact Hero KPI Strip */}
                                <div className="grid grid-cols-3 gap-2 lg:shrink-0">
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Total Rilis
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-white">
                                            {CHANGELOG_ENTRIES.length} item
                                        </div>
                                    </div>
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Pembaruan
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-lime-300">
                                            {totalUpdates} fitur
                                        </div>
                                    </div>
                                    <div className="rounded-xl border border-white/10 bg-white/[0.06] px-3 py-1.5 lg:px-3.5 lg:py-2">
                                        <div className="text-[9.5px] font-bold uppercase tracking-wider text-emerald-200/75">
                                            Perbaikan
                                        </div>
                                        <div className="sikas-num mt-0.5 text-sm font-black text-amber-300">
                                            {totalFixes} fix
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                onClick={closeModal}
                                aria-label="Tutup informasi rilis"
                                className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white/85 transition hover:bg-white/20 hover:text-white md:h-9 md:w-9"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    {/* Interactive Segmented Tabs + Quick Search */}
                    <div className="mt-3 flex flex-col gap-2.5 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/[0.08]">
                        <div className="flex items-center gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-slate-100/80 p-1 dark:border-white/10 dark:bg-white/[0.04]">
                            {filterTabs.map((tab) => {
                                const active = activeTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setActiveTab(tab.key)}
                                        className={`inline-flex min-h-[38px] shrink-0 items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-extrabold transition sm:min-h-0 ${
                                            active
                                                ? 'bg-slate-900 text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'text-slate-600 hover:bg-white/80 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/[0.08] dark:hover:text-white'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        <span
                                            className={`rounded-full px-1.5 py-0.5 text-[10px] font-black leading-none ${
                                                active
                                                    ? 'bg-white/15 text-lime-200 dark:bg-slate-950/15 dark:text-slate-950'
                                                    : 'bg-slate-200/80 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                            }`}
                                        >
                                            {tab.count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="relative w-full sm:w-64">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400 dark:text-slate-500" />
                            <input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari fitur (mis. Sarpras, KIR, ARKAS Helper, SHP, PBD, Token)..."
                                className="min-h-[42px] w-full rounded-xl border border-slate-200/90 bg-slate-50/90 py-1.5 pl-9 pr-9 text-xs font-semibold text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500/30 sm:min-h-[38px] dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-lime-400/60 dark:focus:ring-lime-400/20"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    aria-label="Bersihkan pencarian rilis"
                                    className="absolute right-1.5 top-1/2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700 sm:h-6 sm:w-6 dark:hover:bg-white/10 dark:hover:text-white"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                {/* Scrollable Neo-Bento Cards Body */}
                <div className="space-y-5 p-4 md:sikas-scroll md:flex-1 md:overflow-y-auto md:px-6 md:py-4">
                    {filteredEntries.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-8 text-center dark:border-white/10 dark:bg-white/[0.02]">
                            <IconTile tone="slate" size="md">
                                <Search />
                            </IconTile>
                            <div className="mt-2.5 text-sm font-extrabold text-slate-800 dark:text-white">
                                Catatan rilis tidak ditemukan
                            </div>
                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Coba gunakan kata kunci lain atau ubah filter kategori.
                            </p>
                            <button
                                type="button"
                                onClick={() => {
                                    setActiveTab('all');
                                    setSearchQuery('');
                                }}
                                className="mt-3 inline-flex min-h-[40px] items-center rounded-xl bg-slate-900 px-3.5 py-1.5 text-xs font-extrabold text-lime-300 transition hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950"
                            >
                                Reset Filter
                            </button>
                        </div>
                    ) : (
                        <>
                            {visibleUpdates.length > 0 && (
                                <section className="space-y-2.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-emerald-800 dark:text-lime-300">
                                            <Sparkles className="h-4 w-4 shrink-0" />
                                            <span>Pembaruan Fitur</span>
                                        </h3>
                                        <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10.5px] font-extrabold text-emerald-800 dark:bg-lime-400/15 dark:text-lime-300">
                                            {visibleUpdates.length} item
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3 md:gap-3">
                                        {visibleUpdates.map((entry) => (
                                            <ChangelogBentoCard key={entry.id} entry={entry} />
                                        ))}
                                    </div>
                                </section>
                            )}

                            {visibleFixes.length > 0 && (
                                <section className="space-y-2.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                            <Wrench className="h-4 w-4 shrink-0" />
                                            <span>Perbaikan &amp; Optimasi</span>
                                        </h3>
                                        <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10.5px] font-extrabold text-amber-800 dark:bg-amber-400/15 dark:text-amber-300">
                                            {visibleFixes.length} item
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3 md:gap-3">
                                        {visibleFixes.map((entry) => (
                                            <ChangelogBentoCard key={entry.id} entry={entry} />
                                        ))}
                                    </div>
                                </section>
                            )}
                        </>
                    )}
                </div>

                {/* Sticky Mobile / Standard Desktop Footer */}
                <div className="sticky bottom-0 z-10 flex flex-col gap-2 border-t border-slate-100 bg-white/95 px-4 py-3 backdrop-blur-md sm:flex-row sm:items-center sm:justify-between sm:px-6 md:static dark:border-white/[0.08] dark:bg-[#15131F]/95">
                    <span className="text-center text-[11px] font-semibold text-slate-500 sm:text-left dark:text-slate-400">
                        Menampilkan {filteredEntries.length} dari {CHANGELOG_ENTRIES.length} catatan rilis
                    </span>
                    <button
                        type="button"
                        onClick={closeModal}
                        className="inline-flex min-h-[44px] w-full items-center justify-center rounded-2xl bg-slate-900 px-5 py-2.5 text-xs font-black text-lime-300 shadow-sm transition hover:bg-slate-800 sm:min-h-[40px] sm:w-auto dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </Modal>
    );
}
