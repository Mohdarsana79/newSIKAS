import {
    CanvasBlockKey,
    CanvasBlockMeta,
    CanvasDeckState,
    CanvasPreset,
    CanvasSlide,
    CanvasVariantKey,
} from './types';

export const CANVAS_STORAGE_KEY = 'sikas_canvas_draft_v1';

export const CANVAS_MONTHS = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

export const CANVAS_BLOCKS: CanvasBlockMeta[] = [
    {
        key: 'cover_sekolah',
        label: 'Cover Presentasi',
        shortDesc: 'Sampul sekolah, NPSN, judul rapat, tahun, dan pagu aktif.',
        category: 'Pembuka & Kustom',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'ringkasan_eksekutif',
        label: 'Ringkasan Eksekutif',
        shortDesc: 'Agregasi KPI & grafik perbandingan 5 varian BOSP/BOSDA.',
        category: 'Pembuka & Kustom',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'lime',
    },
    {
        key: 'catatan_rapat',
        label: 'Catatan Rapat',
        shortDesc: 'Agenda & poin keputusan rapat yang dapat diedit langsung.',
        category: 'Pembuka & Kustom',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'amber',
    },
    {
        key: 'rka_tahapan',
        label: 'RKA Tahapan (Resmi)',
        shortDesc: 'Kertas Kerja RKAS Per Tahap 4 tingkat — pilih Awal/Perubahan & filter Program.',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: true,
        accent: 'violet',
    },
    {
        key: 'rka_tahapan_v1',
        label: 'RKA Tahapan V.1',
        shortDesc: 'Kertas Kerja Per Tahap V.1 lengkap rincian Volume Total, T1 & T2.',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: true,
        accent: 'sky',
    },
    {
        key: 'rka_tahapan_v2',
        label: 'RKA Tahapan V.2 (Perubahan)',
        shortDesc: 'Kertas Kerja aktif pasca RKAS Perubahan lengkap Volume T1 & T2.',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: true,
        accent: 'amber',
    },
    {
        key: 'rka_rekap',
        label: 'RKA Rekap',
        shortDesc: 'Rekap resmi Belanja Operasi, Pegawai, Modal & ringkasan Per Tahap.',
        category: 'Penganggaran & RKAS',
        supportsSplit: true,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'mint',
    },
    {
        key: 'lembar_kerja_221',
        label: 'Lembar Kerja 221',
        shortDesc: 'Indikator kinerja & rincian belanja langsung kode rekening 5.1 / 5.2.',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'rka_rincian',
        label: 'Rincian Belanja',
        shortDesc: 'Rekap rincian uraian belanja dikelompokkan per Sub-Program.',
        category: 'Penganggaran & RKAS',
        supportsSplit: true,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'rka_bulanan',
        label: 'RKA Bulanan (Resmi)',
        shortDesc: 'Kertas Kerja RKA Per Bulan (Summary.tsx) 4 tingkat + toggle Grafik 12 Bulan.',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: true,
        accent: 'sky',
    },
    {
        key: 'grafik_anggaran',
        label: 'Grafik Anggaran',
        shortDesc: 'Toggle visual: Per SNP, Top 10 Kegiatan, atau Jenis Belanja.',
        category: 'Penganggaran & RKAS',
        supportsSplit: true,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'alur_kas',
        label: 'Alur Kas (Cashflow)',
        shortDesc: 'Proyeksi arus kas masuk vs rencana keluar & saldo kumulatif.',
        category: 'Penganggaran & RKAS',
        supportsSplit: true,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'detail_pembayaran',
        label: 'Detail Pembayaran',
        shortDesc: 'Bruto, pajak, netto, bank & penerima (mendukung Mode Privasi).',
        category: 'Penganggaran & RKAS',
        supportsSplit: false,
        supportsRkasMode: true,
        supportsTahapBulan: true,
        supportsDrilldown: true,
        accent: 'rose',
    },
    {
        key: 'realisasi_bku',
        label: 'Realisasi BKU',
        shortDesc: 'Rencana RKAS vs realisasi belanja aktual BKU per bulan.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: true,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'mint',
    },
    {
        key: 'rekap_kas_pajak',
        label: 'Rekap Kas & Pajak',
        shortDesc: 'Saldo kas, komposisi tunai/non-tunai, pajak & top transaksi.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'bkp_bank',
        label: 'BKP Bank',
        shortDesc: 'Buku Pembantu Bank resmi per bulan & sumber dana.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'sky',
    },
    {
        key: 'bkp_pembantu',
        label: 'BKP Pembantu Tunai',
        shortDesc: 'Buku Pembantu Kas Tunai resmi per bulan & sumber dana.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'bkp_umum',
        label: 'BKU (Kas Umum)',
        shortDesc: 'Buku Kas Umum resmi lengkap penerimaan, pengeluaran & saldo.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'bkp_pajak',
        label: 'BKP Pajak',
        shortDesc: 'Buku Pembantu Pajak (pungut, setor, dan saldo pajak).',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'rose',
    },
    {
        key: 'bkp_rob',
        label: 'ROB (Objek Belanja)',
        shortDesc: 'Rincian Objek Belanja per kode rekening & bulan.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'amber',
    },
    {
        key: 'bkp_reg',
        label: 'Register Penutupan Kas',
        shortDesc: 'Register penutupan kas, saldo buku vs bank & rincian fisik.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'sky',
    },
    {
        key: 'ba_penutupan',
        label: 'BA Pemeriksaan Kas',
        shortDesc: 'Berita Acara pemeriksaan kas tunai, bank, dan selisih.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'lpkb',
        label: 'LPKB (Tutup Kas)',
        shortDesc: 'Laporan Penutupan Kas Bulanan resmi.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'mint',
    },
    {
        key: 'rekap_realisasi',
        label: 'Rekap Realisasi BOSP',
        shortDesc: 'Matriks realisasi penggunaan dana (8 SNP × Komponen BOSP).',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'rekap_realisasi_rekening',
        label: 'Rekap Realisasi (LK-2)',
        shortDesc: 'Realisasi per kelompok rekening: Pakai Habis, Jasa & Modal.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'lime',
    },
    {
        key: 'bhp',
        label: 'BHP (Habis Pakai)',
        shortDesc: 'Daftar pembelian Barang Habis Pakai bulanan/tahap/tahunan.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'amber',
    },
    {
        key: 'bhm',
        label: 'BHM (Belanja Modal)',
        shortDesc: 'Daftar pembelian Barang Modal bulanan/tahap/tahunan.',
        category: 'Penatausahaan & Rekapitulasi',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: true,
        supportsDrilldown: false,
        accent: 'sky',
    },
    {
        key: 'laporan_sp2b',
        label: 'SP2B',
        shortDesc: 'Surat Permintaan Pengesahan Belanja lintas sumber dana.',
        category: 'Laporan Resmi & STS',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'laporan_sptj',
        label: 'SPTJ',
        shortDesc: 'Surat Pernyataan Tanggung Jawab Belanja & sisa kas.',
        category: 'Laporan Resmi & STS',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'mint',
    },
    {
        key: 'laporan_spmth',
        label: 'SPMTH',
        shortDesc: 'Surat Pernyataan Menerima Transfer Hibah / Dana BOSP.',
        category: 'Laporan Resmi & STS',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'emerald',
    },
    {
        key: 'laporan_lph',
        label: 'LPH',
        shortDesc: 'Laporan Penggunaan Hibah / Dana per semester.',
        category: 'Laporan Resmi & STS',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'sky',
    },
    {
        key: 'status_sts',
        label: 'Status STS / Giro',
        shortDesc: 'Daftar Surat Tanda Setoran, status bayar & masuk BKP.',
        category: 'Laporan Resmi & STS',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'rose',
    },
    {
        key: 'kelengkapan_spj',
        label: 'Kelengkapan SPJ',
        shortDesc: 'Rekap jumlah Kwitansi, BAST, SP, SHP, BAP, SPK, SPPD & arsip.',
        category: 'Administrasi SPJ & PTK',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'lime',
    },
    {
        key: 'ringkasan_ptk',
        label: 'Data PTK (Guru/Tendik)',
        shortDesc: 'Sebaran Guru, Tendik, ASN & status sertifikasi sekolah.',
        category: 'Administrasi SPJ & PTK',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'sky',
    },
    {
        key: 'ringkasan_pbd',
        label: 'Ringkasan PBD',
        shortDesc: 'Capaian Rapor Pendidikan, RKJP & rancangan Lembar Kerja ARKAS.',
        category: 'PBD & Sarpras',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'violet',
    },
    {
        key: 'ringkasan_sarpras',
        label: 'Ringkasan Sarpras',
        shortDesc: 'Ruangan, unit aset per KIB, rusak berat & usulan kebutuhan.',
        category: 'PBD & Sarpras',
        supportsSplit: true,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'amber',
    },
    {
        key: 'penutup_pengesahan',
        label: 'Penutup & Pengesahan',
        shortDesc: 'Penutup presentasi & panel penandatangan Kepala/Bendahara/Komite.',
        category: 'Penutup',
        supportsSplit: false,
        supportsRkasMode: false,
        supportsTahapBulan: false,
        supportsDrilldown: false,
        accent: 'lime',
    },
];

export const CANVAS_BLOCK_MAP: Record<CanvasBlockKey, CanvasBlockMeta> = CANVAS_BLOCKS.reduce(
    (acc, item) => {
        acc[item.key] = item;
        return acc;
    },
    {} as Record<CanvasBlockKey, CanvasBlockMeta>,
);

export const CANVAS_PRESETS: CanvasPreset[] = [
    {
        id: 'komite_pengesahan',
        title: 'Rapat Komite & Pengesahan RKAS',
        description: 'Alur lengkap dari ringkasan eksekutif hingga detail pembayaran & pengesahan.',
        badge: '8 Slide',
        blocks: [
            'cover_sekolah',
            'ringkasan_eksekutif',
            'rka_tahapan',
            'rka_tahapan_v1',
            'rka_rekap',
            'grafik_anggaran',
            'detail_pembayaran',
            'penutup_pengesahan',
        ],
    },
    {
        id: 'evaluasi_perubahan',
        title: 'Evaluasi RKAS Perubahan',
        description: 'Fokus perbandingan Murni vs Perubahan, distribusi bulanan, cashflow, & catatan.',
        badge: '7 Slide',
        blocks: [
            'cover_sekolah',
            'ringkasan_eksekutif',
            'rka_tahapan_v2',
            'rka_bulanan',
            'alur_kas',
            'catatan_rapat',
            'penutup_pengesahan',
        ],
    },
    {
        id: 'realisasi_bku',
        title: 'Laporan Realisasi & BKU',
        description: 'Pertanggungjawaban serapan BKU bulanan, saldo kas, pajak & pembayaran.',
        badge: '6 Slide',
        blocks: [
            'cover_sekolah',
            'ringkasan_eksekutif',
            'realisasi_bku',
            'rekap_kas_pajak',
            'detail_pembayaran',
            'penutup_pengesahan',
        ],
    },
    {
        id: 'manajemen_lengkap',
        title: 'Paparan Lengkap Manajemen',
        description: 'Lintas RKAS, realisasi BKU, PBD Rapor Pendidikan, dan Sarpras & KIR.',
        badge: '7 Slide',
        blocks: [
            'cover_sekolah',
            'ringkasan_eksekutif',
            'rka_tahapan',
            'realisasi_bku',
            'ringkasan_pbd',
            'ringkasan_sarpras',
            'penutup_pengesahan',
        ],
    },
    {
        id: 'audit_rekapitulasi_bku',
        title: 'Audit & Rekapitulasi BKU (12 Buku)',
        description: 'Seluruh buku pembantu kas, pajak, ROB, register, BA, LPKB, Realisasi, BHP & BHM.',
        badge: '10 Slide',
        blocks: [
            'cover_sekolah',
            'bkp_bank',
            'bkp_pembantu',
            'bkp_umum',
            'bkp_pajak',
            'bkp_rob',
            'ba_penutupan',
            'rekap_realisasi',
            'bhp',
            'penutup_pengesahan',
        ],
    },
    {
        id: 'pertanggungjawaban_spj',
        title: 'Pertanggungjawaban Resmi & SPJ',
        description: 'Paket SP2B, SPTJ, SPMTH, LPH, Status STS, Kelengkapan SPJ & Data PTK.',
        badge: '9 Slide',
        blocks: [
            'cover_sekolah',
            'ringkasan_eksekutif',
            'laporan_sp2b',
            'laporan_sptj',
            'laporan_spmth',
            'laporan_lph',
            'status_sts',
            'kelengkapan_spj',
            'penutup_pengesahan',
        ],
    },
];

export function makeSlideId(prefix = 'slide'): string {
    return `${prefix}_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 7)}`;
}

export function createSlideForBlock(
    blockKey: CanvasBlockKey,
    schoolName?: string,
    year?: number,
): CanvasSlide {
    const meta = CANVAS_BLOCK_MAP[blockKey];
    if (blockKey === 'cover_sekolah') {
        return {
            id: makeSlideId(),
            title: `Presentasi Anggaran & Kinerja ${year ?? new Date().getFullYear()}`,
            subtitle: `Laporan Transparansi & Evaluasi Keuangan ${schoolName || 'Sekolah'}`,
            blocks: [blockKey],
            presenter: 'Tim Pengelola Dana Sekolah',
            meetingDate: new Date().toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }),
        };
    }

    if (blockKey === 'catatan_rapat') {
        return {
            id: makeSlideId(),
            title: 'Agenda & Keputusan Rapat',
            blocks: [blockKey],
            notes: [
                { id: makeSlideId('note'), text: 'Evaluasi prioritas belanja per Standar Nasional Pendidikan', done: false },
                { id: makeSlideId('note'), text: 'Verifikasi alokasi pencairan Tahap 1 dan Tahap 2', done: false },
                { id: makeSlideId('note'), text: 'Kesepakatan tindak lanjut rekomendasi Rapor Pendidikan', done: false },
            ],
        };
    }

    if (blockKey === 'penutup_pengesahan') {
        return {
            id: makeSlideId(),
            title: 'Penutup & Pengesahan Rapat',
            blocks: [blockKey],
            closingMessage:
                'Terima kasih atas perhatian dan dukungan seluruh unsur sekolah serta Komite Sekolah dalam menjaga tata kelola anggaran yang transparan dan akuntabel.',
        };
    }

    if (blockKey === 'rka_tahapan') {
        return {
            id: makeSlideId(),
            title: 'Kertas Kerja RKAS Per Tahap',
            blocks: [blockKey],
            reportConfig: {
                source: 'inherit',
                tahapanFormat: 'tahapan',
                programCode: 'all',
                uraianMode: 'sikas',
            },
        };
    }

    if (blockKey === 'rka_tahapan_v1') {
        return {
            id: makeSlideId(),
            title: 'Kertas Kerja RKAS Per Tahap V.1',
            blocks: [blockKey],
            reportConfig: {
                source: 'inherit',
                tahapanFormat: 'tahapan_v1',
                programCode: 'all',
                uraianMode: 'sikas',
            },
        };
    }

    if (blockKey === 'rka_tahapan_v2') {
        return {
            id: makeSlideId(),
            title: 'Kertas Kerja RKAS Perubahan V.2',
            blocks: [blockKey],
            reportConfig: {
                source: 'perubahan',
                tahapanFormat: 'tahapan_v2',
                programCode: 'all',
                uraianMode: 'sikas',
            },
        };
    }

    if (blockKey === 'rka_bulanan') {
        return {
            id: makeSlideId(),
            title: 'Kertas Kerja RKA Per Bulan',
            blocks: [blockKey],
            reportConfig: {
                variant: 'inherit',
                source: 'inherit',
                bulan: 'inherit',
                programCode: 'all',
                uraianMode: 'sikas',
            },
        };
    }

    if (
        blockKey === 'bkp_bank' ||
        blockKey === 'bkp_pembantu' ||
        blockKey === 'bkp_umum' ||
        blockKey === 'bkp_pajak' ||
        blockKey === 'bkp_rob' ||
        blockKey === 'bkp_reg' ||
        blockKey === 'ba_penutupan' ||
        blockKey === 'lpkb'
    ) {
        return {
            id: makeSlideId(),
            title: meta?.label ?? blockKey,
            blocks: [blockKey],
            reportConfig: { variant: 'inherit', bulan: 'inherit', periodeType: 'bulanan' },
        };
    }

    if (
        blockKey === 'rekap_realisasi' ||
        blockKey === 'rekap_realisasi_rekening' ||
        blockKey === 'bhp' ||
        blockKey === 'bhm'
    ) {
        return {
            id: makeSlideId(),
            title: meta?.label ?? blockKey,
            blocks: [blockKey],
            reportConfig: { variant: 'inherit', bulan: 'inherit', periodeType: 'tahunan' },
        };
    }

    return {
        id: makeSlideId(),
        title: meta?.label ?? blockKey,
        blocks: [blockKey],
        reportConfig: { variant: 'inherit' },
    };
}

export function buildSlidesFromPreset(
    presetId: string,
    schoolName?: string,
    year?: number,
): CanvasSlide[] {
    const preset = CANVAS_PRESETS.find((p) => p.id === presetId) ?? CANVAS_PRESETS[0];
    return preset.blocks.map((key) => createSlideForBlock(key, schoolName, year));
}

export function detectAppDarkMode(): boolean {
    if (typeof document === 'undefined') return false;
    return document.documentElement.classList.contains('dark');
}

export function createDefaultDeck(
    schoolName: string,
    defaultYear: number,
    defaultVariant: CanvasVariantKey,
): CanvasDeckState {
    return {
        version: 1,
        deckTitle: `Paparan Keuangan ${schoolName || 'Sekolah'} ${defaultYear}`,
        theme: detectAppDarkMode() ? 'midnight_obsidian' : 'aurora_light',
        themeManual: false,
        privacyMode: false,
        context: {
            year: defaultYear,
            variant: defaultVariant,
            rkasMode: 'awal',
            tahap: 'all',
            bulan: 'Semua',
        },
        slides: buildSlidesFromPreset('komite_pengesahan', schoolName, defaultYear),
    };
}

export function isValidBlockKey(key: string): key is CanvasBlockKey {
    return key in CANVAS_BLOCK_MAP;
}

export function formatRupiah(value: number | null | undefined, compact = false): string {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) return 'Rp 0';
    if (compact) {
        const abs = Math.abs(n);
        const sign = n < 0 ? '-' : '';
        if (abs >= 1_000_000_000) return `${sign}Rp ${(abs / 1_000_000_000).toFixed(2).replace('.', ',')} M`;
        if (abs >= 1_000_000) return `${sign}Rp ${(abs / 1_000_000).toFixed(1).replace('.', ',')} Jt`;
        if (abs >= 1_000) return `${sign}Rp ${(abs / 1_000).toFixed(0)} Rb`;
    }
    return `Rp ${Math.round(n).toLocaleString('id-ID')}`;
}

export function formatPercent(value: number | null | undefined): string {
    const n = Number(value ?? 0);
    if (!Number.isFinite(n)) return '0%';
    return `${n.toFixed(1).replace('.', ',')}%`;
}

export function loadDraftDeck(
    schoolName: string,
    defaultYear: number,
    defaultVariant: CanvasVariantKey,
): CanvasDeckState {
    const fallback = createDefaultDeck(schoolName, defaultYear, defaultVariant);
    if (typeof window === 'undefined') return fallback;

    try {
        const raw = window.localStorage.getItem(CANVAS_STORAGE_KEY);
        if (!raw) return fallback;
        const parsed = JSON.parse(raw) as Partial<CanvasDeckState>;
        if (!parsed || parsed.version !== 1 || !Array.isArray(parsed.slides) || parsed.slides.length === 0) {
            return fallback;
        }
        const validSlides = parsed.slides
            .filter((s) => s && typeof s.id === 'string' && Array.isArray(s.blocks) && s.blocks.length > 0)
            .map((s) => ({
                ...s,
                blocks: s.blocks.filter((b) => isValidBlockKey(b)).slice(0, 2),
            }))
            .filter((s) => s.blocks.length > 0);

        if (validSlides.length === 0) return fallback;

        const rawTheme =
            parsed.theme === 'aurora_light' ||
            parsed.theme === 'midnight_obsidian' ||
            parsed.theme === 'emerald_formal'
                ? parsed.theme
                : fallback.theme;

        const themeManual = Boolean(parsed.themeManual);
        const appDark = detectAppDarkMode();
        const theme =
            !themeManual && appDark && rawTheme === 'aurora_light'
                ? 'midnight_obsidian'
                : !themeManual && !appDark && rawTheme === 'midnight_obsidian'
                  ? 'aurora_light'
                  : rawTheme;

        const ctx = parsed.context;
        const variant = ctx?.variant ?? defaultVariant;
        const validVariant: CanvasVariantKey = ['reguler', 'kinerja', 'silpa', 'kinerja_silpa', 'bosda', 'all'].includes(variant)
            ? variant
            : defaultVariant;

        return {
            version: 1,
            deckTitle: typeof parsed.deckTitle === 'string' && parsed.deckTitle.trim() ? parsed.deckTitle : fallback.deckTitle,
            theme,
            themeManual,
            privacyMode: Boolean(parsed.privacyMode),
            context: {
                year: typeof ctx?.year === 'number' && ctx.year >= 2000 ? ctx.year : defaultYear,
                variant: validVariant,
                rkasMode: ctx?.rkasMode === 'perubahan' ? 'perubahan' : 'awal',
                tahap: ctx?.tahap === '1' || ctx?.tahap === '2' ? ctx.tahap : 'all',
                bulan: typeof ctx?.bulan === 'string' ? ctx.bulan : 'Semua',
            },
            slides: validSlides,
        };
    } catch {
        return fallback;
    }
}

export function saveDraftDeck(deck: CanvasDeckState): void {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.setItem(CANVAS_STORAGE_KEY, JSON.stringify(deck));
    } catch {
        // Abaikan jika quota localStorage penuh
    }
}
