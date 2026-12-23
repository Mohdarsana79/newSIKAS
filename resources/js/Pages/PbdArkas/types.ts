export type CapaianLevel = 'belum_memadai' | 'kurang' | 'sedang' | 'baik' | 'tidak_tersedia';

export type ActionableCapaianLevel = Exclude<CapaianLevel, 'tidak_tersedia'>;

export interface PbdAiAnalysis {
    ringkasan_eksekutif: string;
    kekuatan_utama: string[];
    masalah_prioritas: {
        kode: string;
        nama: string;
        capaian: ActionableCapaianLevel;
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
    dapodik_file_original_name?: string | null;
    dapodik_downloaded_at?: string | null;
    dapodik_uploaded_at?: string | null;
    report?: PbdReport | null;
    indicators?: PbdRaporIndicator[];
    recommendations?: PbdRaporRecommendation[];
    rkjp_items?: PbdRkjpItem[];
    arkas_items?: PbdArkasItem[];
}

export type PbdReportSectionKey = 'intro_analysis' | 'rkjm' | 'rkt_programs' | 'monev_closing';

export interface PbdLampiranConfig {
    lampiran_1: boolean;
    lampiran_2: boolean;
    lampiran_3: boolean;
    lampiran_4: boolean;
    lampiran_5: boolean;
    lampiran_6: boolean;
}

export interface PbdReportSections {
    intro_analysis?: {
        kata_pengantar?: string[];
        latar_belakang?: string[];
        dasar_hukum?: string[];
        tujuan_pbd?: string[];
        manfaat_pbd?: string[];
        catatan_validasi_dapodik?: string[];
        indicator_analyses?: {
            kode: string;
            nama: string;
            identifikasi: string;
            refleksi: string;
            arah_benahi: string[];
            posisi_relatif?: string;
        }[];
        priority_table?: {
            urutan: string;
            prioritas: string;
            alasan_utama: string;
        }[];
    };
    rkjm?: {
        visi?: string;
        misi?: string[];
        tujuan_empat_tahun?: string[];
        swot?: {
            kekuatan?: string[];
            kelemahan?: string[];
            peluang?: string[];
            ancaman?: string[];
        };
        strategi_swot?: { label: string; arah: string }[];
        sasaran_empat_tahun?: {
            kode: string;
            indikator: string;
            baseline: string;
            y1: string;
            y2: string;
            y3: string;
            y4: string;
        }[];
        peta_jalan?: {
            bidang: string;
            y1: string;
            y2: string;
            y3: string;
            y4: string;
        }[];
        arah_anggaran?: string;
    };
    rkt_programs?: {
        prinsip_penyusunan?: string;
        programs?: {
            kode: string;
            rkjp_item_id?: number | null;
            nama_program: string;
            dasar_masalah: string;
            tujuan: string;
            sasaran: string;
            waktu: string;
            penanggung_jawab: string;
            indikator_keberhasilan: string;
            sumber_dana: string;
            tahapan?: { langkah: string; bukti: string }[];
            risiko_antisipasi?: string;
        }[];
    };
    monev_closing?: {
        monev_tujuan?: string;
        monev_mekanisme?: string[];
        tim_monev?: { peran: string; nama: string; tugas: string }[];
        jadwal_monev?: { waktu: string; agenda: string; keluaran: string }[];
        manajemen_risiko?: { risiko: string; dampak: string; mitigasi: string; pemilik: string }[];
        kesimpulan?: string[];
        rekomendasi?: string[];
        penutup?: string;
    };
}

export interface PbdCoverAssets {
    logo_daerah_data_uri: string | null;
    logo_sekolah_data_uri: string | null;
    foto_sekolah_data_uri: string | null;
    cover_images_ready: {
        pbd: boolean;
        rkjm: boolean;
        rkts: boolean;
    };
}

export interface PbdCoverConfig {
    layout?: string;
    palette?: string;
    custom_primary?: string;
    custom_accent?: string;
    ink_saver?: boolean;
    instansi_atas?: string;
    badge_dokumen?: string;
    subjudul_override?: string;
    label_jilid?: string;
    nama_sekolah_override?: string;
    alamat_override?: string;
    kontak_sekolah_override?: string;
    show_logo_daerah?: boolean;
    show_logo_sekolah?: boolean;
    show_logo_bosp?: boolean;
    show_foto_sekolah?: boolean;
    photo_focus?: 'top' | 'center' | 'bottom';
    photo_blend?: 'vivid' | 'balanced' | 'soft';
    show_ringkasan_keuangan?: boolean;
    show_qr_code?: boolean;
    show_penanggung_jawab?: boolean;
    show_geometric_pattern?: boolean;
    photo_path?: string | null;
    use_kop_surat_pengesahan?: boolean;
    judul_pbd?: string;
    judul_rkjm?: string;
    judul_rkts?: string;
}

export interface PbdReport {
    id: number;
    pbd_plan_id: number;
    generation_mode: 'template' | 'ai' | 'hybrid';
    cover_mode?: 'interactive' | 'classic';
    tahun_rkjm_mulai: number;
    tahun_rkjm_selesai: number;
    tahun_ajaran_label: string | null;
    nama_dinas_kabupaten: string | null;
    pengawas_nama: string | null;
    pengawas_nip: string | null;
    kadis_nama: string | null;
    kadis_nip: string | null;
    sections_json: PbdReportSections | null;
    lampiran_config_json: PbdLampiranConfig | null;
    cover_config_json?: PbdCoverConfig | null;
    cover_images_json?: Record<string, string | null> | null;
    ai_generated_sections: PbdReportSectionKey[] | null;
    generated_at: string | null;
}

export interface PbdReportPairingSummary {
    readiness: {
        has_rapor: boolean;
        has_rkjp: boolean;
        has_arkas: boolean;
        has_dapodik: boolean;
        rapor_count: number;
        rkjp_count: number;
        arkas_count: number;
        can_generate: boolean;
        missing_requirements: string[];
    };
    source: 'dapodik' | 'sikas_fallback';
    downloaded_at: string | null;
    school_name: string;
    npsn: string;
    status: string;
    counts: {
        ptk: number;
        murid: number;
        rombel: number;
        prasarana: number;
        sarana_tidak_laik: number;
        programs: number;
        main_indicators: number;
    };
    validation_notes: string[];
    grand_total: number;
    uji_batas_komponen: {
        komponen: string;
        ketentuan: string;
        anggaran: number;
        persentase: number;
        memenuhi: boolean;
        hasil: string;
    }[];
    monthly_cash: Record<string, number>;
    cover_assets?: PbdCoverAssets;
}

export interface KodeKegiatanOption {
    kode: string;
    uraian: string;
}

export interface AiRkjpSuggestionItem {
    recommendation_id: number | null;
    kode_indikator: string | null;
    capaian_level: ActionableCapaianLevel;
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

export const CAPAIAN_LEVEL_ORDER: readonly CapaianLevel[] = [
    'belum_memadai',
    'kurang',
    'sedang',
    'baik',
    'tidak_tersedia',
];

export const CAPAIAN_META: Record<
    CapaianLevel,
    {
        label: string;
        shortLabel: string;
        filterLabel: string;
        dotClass: string;
        heroAccent: 'white' | 'lime' | 'amber' | 'rose' | 'sky';
        tone: 'danger' | 'warning' | 'success' | 'neutral';
        bgClass: string;
    }
> = {
    belum_memadai: {
        label: 'Belum Memadai',
        shortLabel: 'Belum Memadai',
        filterLabel: 'Belum Memadai',
        dotClass: 'bg-orange-500',
        heroAccent: 'amber',
        tone: 'warning',
        bgClass: 'bg-orange-100 text-orange-800 border-orange-200 dark:bg-orange-500/20 dark:text-orange-300 dark:border-orange-500/30',
    },
    kurang: {
        label: 'Merah / Kurang',
        shortLabel: 'Kurang',
        filterLabel: 'Merah (Kurang)',
        dotClass: 'bg-rose-500',
        heroAccent: 'rose',
        tone: 'danger',
        bgClass: 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-500/20 dark:text-rose-300 dark:border-rose-500/30',
    },
    sedang: {
        label: 'Kuning / Sedang',
        shortLabel: 'Sedang',
        filterLabel: 'Kuning (Sedang)',
        dotClass: 'bg-amber-500',
        heroAccent: 'amber',
        tone: 'warning',
        bgClass: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-500/20 dark:text-amber-300 dark:border-amber-500/30',
    },
    baik: {
        label: 'Hijau / Baik',
        shortLabel: 'Baik',
        filterLabel: 'Hijau (Baik)',
        dotClass: 'bg-emerald-500',
        heroAccent: 'lime',
        tone: 'success',
        bgClass: 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-500/20 dark:text-emerald-300 dark:border-emerald-500/30',
    },
    tidak_tersedia: {
        label: 'Tidak Tersedia',
        shortLabel: '-',
        filterLabel: 'Tidak Tersedia',
        dotClass: 'bg-slate-300 dark:bg-slate-500',
        heroAccent: 'white',
        tone: 'neutral',
        bgClass: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-white/10 dark:text-slate-300 dark:border-white/10',
    },
};

export const normalizeCapaianLevel = (level: string | null | undefined): CapaianLevel =>
    level && level in CAPAIAN_META ? (level as CapaianLevel) : 'tidak_tersedia';

export const getExcelCapaianCellClass = (level: CapaianLevel, hasLabel: boolean): string => {
    if (!hasLabel) {
        return 'bg-white text-slate-700 dark:bg-transparent dark:text-slate-300';
    }
    switch (level) {
        case 'belum_memadai':
            return 'bg-[#FDE8D7] text-orange-950 dark:bg-orange-500/25 dark:text-orange-100';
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
