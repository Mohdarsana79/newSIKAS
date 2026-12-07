export type CapaianLevel = 'kurang' | 'sedang' | 'baik' | 'tidak_tersedia';

export interface PbdAiAnalysis {
    ringkasan_eksekutif: string;
    kekuatan_utama: string[];
    masalah_prioritas: {
        kode: string;
        nama: string;
        capaian: 'kurang' | 'sedang' | 'baik';
        skor: string;
        alasan_prioritas: string;
    }[];
    strategi_benahi: string[];
    catatan_penganggaran: string;
}

export interface PbdRaporIndicator {
    id: number;
    pbd_plan_id: number;
    kode_indikator: string | null;
    parent_kode: string | null;
    dimensi: string | null;
    is_parent: boolean;
    nama_indikator: string;
    deskripsi_indikator: string | null;
    capaian_label: string | null;
    capaian_level: CapaianLevel;
    skor_sekarang: string | null;
    skor_sekarang_numeric: number | null;
    definisi_capaian: string | null;
    perubahan_skor_label: string | null;
    perubahan_arah: 'naik' | 'turun' | 'tetap' | 'tidak_tersedia';
    skor_tahun_lalu: string | null;
    peringkat_kab_kota: string | null;
    peringkat_nasional: string | null;
    sumber_data: string | null;
    urutan: number;
}

export interface PbdRaporRecommendation {
    id: number;
    pbd_plan_id: number;
    sumber_sheet: 'prioritas' | 'keseluruhan';
    no_urut: number;
    identifikasi_kode: string | null;
    identifikasi_nama: string;
    capaian_label: string | null;
    capaian_level: CapaianLevel;
    skor: string | null;
    akar_masalah_l1: string | null;
    akar_masalah_l2: string | null;
    kegiatan_benahi: string;
    inspirasi_kegiatan_benahi: string | null;
    tautan_referensi: string | null;
    kegiatan_arkas_raw: string | null;
    kegiatan_arkas_list: string[] | null;
}

export interface PbdRkjpItem {
    id: number;
    pbd_plan_id: number;
    recommendation_id: number | null;
    kode_indikator: string | null;
    capaian_level: CapaianLevel | null;
    identifikasi: string;
    akar_masalah: string;
    kegiatan_benahi: string;
    penjelasan_implementasi: string;
    butuh_biaya: boolean;
    sumber_input: 'manual' | 'rekomendasi' | 'ai' | 'import_excel';
    urutan: number;
    arkas_items_count?: number;
}

export interface PbdArkasItem {
    id: number;
    pbd_plan_id: number;
    rkjp_item_id: number | null;
    kegiatan_benahi: string;
    penjelasan_implementasi: string;
    kegiatan_arkas: string;
    kode_kegiatan_ref: string | null;
    uraian_kegiatan_arkas: string;
    kode_rekening_ref: string | null;
    id_barang_ssh: string | null;
    uraian_sikas: string | null;
    bulan_dianggarkan: string;
    jumlah: number;
    satuan: string;
    harga_satuan: number;
    total: number;
    sumber_input: 'manual' | 'ai' | 'import_excel';
    urutan: number;
}

export interface PbdPlan {
    id: number;
    tahun_rapor: number;
    tahun_perencanaan: number;
    nama_satuan: string | null;
    npsn: string | null;
    tanggal_update_rapor: string | null;
    file_rapor_path: string | null;
    file_rapor_original_name: string | null;
    sumber_dana_acuan: string;
    target_pagu_anggaran: number;
    status: 'draft' | 'final';
    ai_analysis_json: PbdAiAnalysis | null;
    ai_analyzed_at: string | null;
    tanggal_pengesahan: string | null;
    tempat_pengesahan: string | null;
    mengetahui_jabatan: string;
    mengetahui_nama: string | null;
    mengesahkan_nama: string | null;
    mengesahkan_nip: string | null;
    mengesahkan_jenis_nip: string;
    indicators_count?: number;
    recommendations_count?: number;
    rkjp_items_count?: number;
    arkas_items_count?: number;
    arkas_items_sum_total?: number | null;
    indicators?: PbdRaporIndicator[];
    recommendations?: PbdRaporRecommendation[];
    rkjp_items?: PbdRkjpItem[];
    arkas_items?: PbdArkasItem[];
}

export interface KodeKegiatanOption {
    kode: string;
    uraian: string;
}

export interface AiRkjpSuggestionItem {
    recommendation_id: number | null;
    kode_indikator: string | null;
    capaian_level: 'kurang' | 'sedang' | 'baik';
    identifikasi: string;
    akar_masalah: string;
    kegiatan_benahi: string;
    penjelasan_implementasi: string;
    butuh_biaya: boolean;
    alasan?: string;
}

export interface AiArkasSuggestionItem {
    rkjp_item_id: number | null;
    kegiatan_benahi: string;
    penjelasan_implementasi: string;
    kegiatan_arkas: string;
    kode_kegiatan_ref: string | null;
    id_barang_ssh: string | null;
    uraian_kegiatan_arkas: string;
    kode_rekening_ref: string | null;
    uraian_sikas: string | null;
    batas_atas_ssh?: number | null;
    bulan_dianggarkan: string;
    jumlah: number;
    satuan: string;
    harga_satuan: number;
    total: number;
}

export interface SshCatalogItem {
    id_barang: string;
    nama_barang: string;
    kode_rekening: string | null;
    rekening: string | null;
    satuan: string | null;
    batas_atas: number;
}

export const formatUraianArkas = (uraian: string, kodeRekening?: string | null): string => {
    const cleanUraian = (uraian || '').trim();
    const cleanRek = (kodeRekening || '').trim();
    if (!cleanRek) return cleanUraian;
    if (cleanUraian.includes(`(${cleanRek})`)) return cleanUraian;
    return `${cleanUraian} (${cleanRek})`;
};

export const formatRupiah = (amount: number): string =>
    `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(amount || 0))}`;

export const CAPAIAN_META: Record<
    CapaianLevel,
    { label: string; shortLabel: string; tone: 'danger' | 'warning' | 'success' | 'neutral'; bgClass: string }
> = {
    kurang: {
        label: 'Merah / Kurang',
        shortLabel: 'Kurang',
        tone: 'danger',
        bgClass: 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-500/20 dark:text-rose-300 dark:border-rose-500/30',
    },
    sedang: {
        label: 'Kuning / Sedang',
        shortLabel: 'Sedang',
        tone: 'warning',
        bgClass: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-500/20 dark:text-amber-300 dark:border-amber-500/30',
    },
    baik: {
        label: 'Hijau / Baik',
        shortLabel: 'Baik',
        tone: 'success',
        bgClass: 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-500/20 dark:text-emerald-300 dark:border-emerald-500/30',
    },
    tidak_tersedia: {
        label: 'Tidak Tersedia',
        shortLabel: '-',
        tone: 'neutral',
        bgClass: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-white/10 dark:text-slate-300 dark:border-white/10',
    },
};

export const getExcelCapaianCellClass = (level: CapaianLevel, hasLabel: boolean): string => {
    if (!hasLabel) {
        return 'bg-white text-slate-700 dark:bg-transparent dark:text-slate-300';
    }
    switch (level) {
        case 'kurang':
            return 'bg-[#EED0D3] text-rose-950 dark:bg-rose-500/25 dark:text-rose-100';
        case 'sedang':
            return 'bg-[#EED1A0] text-amber-950 dark:bg-amber-500/25 dark:text-amber-100';
        case 'baik':
            return 'bg-[#CEE0D6] text-emerald-950 dark:bg-emerald-500/25 dark:text-emerald-100';
        default:
            return 'bg-white text-slate-700 dark:bg-transparent dark:text-slate-300';
    }
};
