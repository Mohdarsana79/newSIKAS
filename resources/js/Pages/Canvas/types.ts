export type CanvasBlockKey =
    | 'cover_sekolah'
    | 'ringkasan_eksekutif'
    | 'catatan_rapat'
    | 'rka_tahapan'
    | 'rka_tahapan_v1'
    | 'rka_tahapan_v2'
    | 'rka_rekap'
    | 'lembar_kerja_221'
    | 'rka_bulanan'
    | 'rka_rincian'
    | 'grafik_anggaran'
    | 'alur_kas'
    | 'detail_pembayaran'
    | 'realisasi_bku'
    | 'rekap_kas_pajak'
    // 12 Buku Rekapitulasi BKU
    | 'bkp_bank'
    | 'bkp_pembantu'
    | 'bkp_umum'
    | 'bkp_pajak'
    | 'bkp_rob'
    | 'bkp_reg'
    | 'ba_penutupan'
    | 'lpkb'
    | 'rekap_realisasi'
    | 'rekap_realisasi_rekening'
    | 'bhp'
    | 'bhm'
    // 5 Laporan Resmi & STS
    | 'laporan_sp2b'
    | 'laporan_sptj'
    | 'laporan_spmth'
    | 'laporan_lph'
    | 'status_sts'
    // Administrasi SPJ & PTK
    | 'kelengkapan_spj'
    | 'ringkasan_ptk'
    // PBD, Sarpras, Penutup
    | 'ringkasan_pbd'
    | 'ringkasan_sarpras'
    | 'penutup_pengesahan';

export interface CanvasSlideReportConfig {
    variant?: 'inherit' | CanvasVariantKey;
    source?: 'inherit' | 'awal' | 'perubahan';
    tahapanFormat?: 'tahapan' | 'tahapan_v1' | 'tahapan_v2';
    programCode?: string; // 'all' atau kode program e.g. '03'
    uraianMode?: 'sikas' | 'arkas';
    bulan?: string; // 'inherit' | 'Semua' | 'Januari'..'Desember'
    periodeType?: 'bulanan' | 'tahap' | 'tahunan';
}

export type CanvasThemeKey = 'aurora_light' | 'midnight_obsidian' | 'emerald_formal';

export type CanvasVariantKey =
    | 'reguler'
    | 'kinerja'
    | 'silpa'
    | 'kinerja_silpa'
    | 'bosda'
    | 'all';

export type CanvasRkasMode = 'awal' | 'perubahan';

export type CanvasTahap = 'all' | '1' | '2';

export type CanvasCategory =
    | 'Pembuka & Kustom'
    | 'Penganggaran & RKAS'
    | 'Penatausahaan & Rekapitulasi'
    | 'Laporan Resmi & STS'
    | 'Administrasi SPJ & PTK'
    | 'PBD & Sarpras'
    | 'Penutup';

export interface CanvasSekolahMeta {
    nama_sekolah: string;
    npsn: string;
    alamat: string;
    kecamatan: string;
    kabupaten_kota: string;
    provinsi: string;
}

export interface CanvasVariantAvailability {
    penganggaran_id: number | null;
    has_awal: boolean;
    has_perubahan: boolean;
    has_bku: boolean;
    pagu: number;
}

export interface CanvasInitialProps {
    sekolah: CanvasSekolahMeta;
    years: number[];
    availability: Record<number, Record<string, CanvasVariantAvailability>>;
    variants: Array<{ key: CanvasVariantKey; title: string }>;
    defaultYear: number;
    defaultVariant: CanvasVariantKey;
    defaultRkasMode: CanvasRkasMode;
}

export interface CanvasContextParams {
    year: number;
    variant: CanvasVariantKey;
    rkasMode: CanvasRkasMode;
    tahap: CanvasTahap;
    bulan: string;
}

export interface CanvasNoteItem {
    id: string;
    text: string;
    done: boolean;
}

export interface CanvasSlide {
    id: string;
    title: string;
    subtitle?: string;
    blocks: CanvasBlockKey[]; // 1 item = full, 2 items = split bento
    reportConfig?: CanvasSlideReportConfig;
    presenter?: string;
    meetingDate?: string;
    closingMessage?: string;
    notes?: CanvasNoteItem[];
}

export interface CanvasDeckState {
    version: 1;
    deckTitle: string;
    theme: CanvasThemeKey;
    themeManual?: boolean;
    privacyMode: boolean;
    context: CanvasContextParams;
    slides: CanvasSlide[];
}

export interface CanvasBlockMeta {
    key: CanvasBlockKey;
    label: string;
    shortDesc: string;
    category: CanvasCategory;
    supportsSplit: boolean;
    supportsRkasMode: boolean;
    supportsTahapBulan: boolean;
    supportsDrilldown: boolean;
    accent: 'violet' | 'lime' | 'mint' | 'amber' | 'sky' | 'rose' | 'emerald';
}

export interface CanvasPreset {
    id: string;
    title: string;
    description: string;
    badge: string;
    blocks: CanvasBlockKey[];
}

export interface CanvasBlockResponse<T = Record<string, unknown>> {
    success: boolean;
    block_key: CanvasBlockKey;
    meta: {
        year: number;
        variant: string;
        variant_title: string;
        rkas_mode: CanvasRkasMode;
        tahap: CanvasTahap;
        bulan: string;
        updated_at: string;
    };
    empty: boolean;
    message: string | null;
    data: T;
}

// ─── Specific Block Data Shapes ──────────────────────────────────

export interface CoverData {
    sekolah: CanvasSekolahMeta;
    total_pagu: number;
    active_variants_count: number;
    kepala_sekolah: string | null;
    bendahara: string | null;
    rkas_mode: CanvasRkasMode;
}

export interface RingkasanVariantItem {
    variant: CanvasVariantKey;
    title: string;
    has_data: boolean;
    rkas_mode_used: CanvasRkasMode;
    pagu_anggaran: number;
    total_rencana: number;
    dana_diterima: number;
    realisasi_bku: number;
    sisa_kas: number;
    persentase_serapan: number;
}

export interface RingkasanEksekutifData {
    variants: RingkasanVariantItem[];
    summary: {
        total_pagu: number;
        total_rencana: number;
        total_diterima: number;
        total_realisasi: number;
        sisa_kas: number;
        persentase_serapan: number;
        active_variants: number;
    };
}

export interface RkaActivityItem {
    uraian: string;
    kode_rekening: string;
    bulan: string;
    jumlah: number;
    satuan: string;
    harga_satuan: number;
    total: number;
    variant_label: string;
}

export interface RkaKegiatanRow {
    key: string;
    kode: string;
    program: string;
    sub_program: string;
    uraian: string;
    variant: string;
    variant_label: string;
    tahap1: number;
    tahap2: number;
    total: number;
    item_count: number;
    items: RkaActivityItem[];
}

export interface RkaProgramGroup {
    kode_program: string;
    nama_program: string;
    tahap1: number;
    tahap2: number;
    total: number;
    kegiatan_count: number;
    kegiatans: RkaKegiatanRow[];
}

export interface RkaTahapanData {
    summary: {
        total_tahap1: number;
        total_tahap2: number;
        total_all: number;
        program_count: number;
        kegiatan_count: number;
        item_count: number;
    };
    programs: RkaProgramGroup[];
}

export interface RkaSnpRow {
    kode_snp: string;
    nama_snp: string;
    tahap1: number;
    tahap2: number;
    total: number;
    persentase: number;
    jumlah_kegiatan: number;
}

export interface RkaTahapanV1Data {
    summary: {
        total_tahap1: number;
        total_tahap2: number;
        total_all: number;
        snp_count: number;
    };
    rows: RkaSnpRow[];
}

export interface RkaPerbandinganRow {
    key: string;
    kode: string;
    uraian: string;
    variant_label: string;
    murni: number;
    perubahan: number;
    selisih: number;
    persen_selisih: number;
    status: 'naik' | 'turun' | 'tetap' | 'baru' | 'dihapus';
}

export interface RkaTahapanV2Data {
    summary: {
        total_murni: number;
        total_perubahan: number;
        selisih: number;
        persen_selisih: number;
        naik_count: number;
        turun_count: number;
        baru_count: number;
        hapus_count: number;
    };
    rows: RkaPerbandinganRow[];
}

export interface RkaRekapData {
    rows: Array<{ kode_rekening: string; uraian: string; jumlah: number }>;
    per_tahap?: Array<{ no: string; uraian: string; tahap1: number; tahap2: number; total: number }>;
    summary: {
        total_pendapatan: number;
        total_belanja: number;
        belanja_operasi: number;
        belanja_pegawai: number;
        belanja_barang_jasa: number;
        belanja_modal: number;
        defisit: number;
    };
}

export interface OfficialTahapanItem {
    kode_rekening: string;
    kode_kegiatan: string;
    uraian: string;
    uraian_sikas: string;
    uraian_arkas?: string | null;
    satuan: string;
    tarif: number;
    volume: number;
    vol_t1: number;
    vol_t2: number;
    jumlah: number;
    tahap1: number;
    tahap2: number;
    volume_murni: number;
    jumlah_murni: number;
    bertambah: number;
    berkurang: number;
    variant_label: string;
    bulanan: Record<string, { volume: number; total: number }>;
}

export interface OfficialTahapanUraian {
    kode: string;
    uraian: string;
    jumlah: number;
    jumlah_murni: number;
    tahap1: number;
    tahap2: number;
    bertambah: number;
    berkurang: number;
    items: OfficialTahapanItem[];
}

export interface OfficialTahapanSubProgram {
    kode: string;
    uraian: string;
    jumlah: number;
    jumlah_murni: number;
    tahap1: number;
    tahap2: number;
    bertambah: number;
    berkurang: number;
    uraian_programs: OfficialTahapanUraian[];
}

export interface OfficialTahapanProgram {
    kode: string;
    uraian: string;
    jumlah: number;
    jumlah_murni: number;
    tahap1: number;
    tahap2: number;
    bertambah: number;
    berkurang: number;
    sub_programs: OfficialTahapanSubProgram[];
}

export interface OfficialTahapanData {
    sekolah: CanvasSekolahMeta;
    penerimaan: { kode: string; sumber_dana: string; pagu_anggaran: number };
    rkas_source_used: 'awal' | 'perubahan';
    tahapan_format: 'tahapan' | 'tahapan_v1' | 'tahapan_v2';
    is_comparison: boolean;
    has_perubahan: boolean;
    program_code: string;
    uraian_mode: 'sikas' | 'arkas';
    program_options: Array<{ kode: string; uraian: string; jumlah: number }>;
    summary: {
        total_pagu: number;
        total_murni: number;
        total_all: number;
        total_tahap1: number;
        total_tahap2: number;
        bertambah: number;
        berkurang: number;
        program_count: number;
        kegiatan_count: number;
        item_count: number;
    };
    programs: OfficialTahapanProgram[];
}

export interface LembarKerja221Data {
    sekolah: CanvasSekolahMeta;
    pagu_anggaran: number;
    total_belanja: number;
    operasi_total: number;
    modal_total: number;
    indikator: Array<{ indikator: string; tolok_ukur: string; target: string }>;
    rows: Array<{
        type: 'header' | 'item';
        kode_rekening: string;
        uraian: string;
        volume: number | null;
        satuan: string | null;
        harga_satuan: number | null;
        jumlah: number;
    }>;
}

export interface RkaRincianData {
    uraian_mode: 'sikas' | 'arkas';
    grand_total: number;
    group_count: number;
    groups: Array<{
        sub_program: string;
        total: number;
        persentase: number;
        items: Array<{ uraian: string; jumlah: number }>;
    }>;
}

export interface RkaBulananData {
    sekolah: CanvasSekolahMeta;
    selected_month: string;
    rkas_source_used: 'awal' | 'perubahan';
    uraian_mode: 'sikas' | 'arkas';
    program_code: string;
    penerimaan: { kode: string; sumber_dana: string; pagu_anggaran: number };
    month_total: number;
    month_kegiatan_count: number;
    month_item_count: number;
    program_options: Array<{ kode: string; uraian: string; jumlah: number }>;
    programs: OfficialTahapanProgram[];
    months: Array<{ bulan: string; short: string; tahap: number; total: number }>;
    summary: {
        total_tahap1: number;
        total_tahap2: number;
        total_tahunan: number;
        bulan_tertinggi: string;
        nilai_tertinggi: number;
        rata_rata_bulanan: number;
    };
}

export interface ComplianceMetric {
    value: number;
    percentage: number;
    valid: boolean;
    target_label: string;
}

export interface GrafikAnggaranData {
    total_all: number;
    by_snp: Array<{ label: string; full_label: string; total: number; persentase: number }>;
    top_kegiatan: Array<{ kode: string; label: string; total: number; persentase: number }>;
    by_jenis_belanja: Array<{ label: string; total: number; persentase: number }>;
    compliance?: {
        basis_pagu: number;
        buku: ComplianceMetric;
        honor: ComplianceMetric;
        pemeliharaan: ComplianceMetric;
    };
}

export interface AlurKasData {
    summary: {
        saldo_awal: number;
        total_masuk: number;
        total_keluar: number;
        saldo_akhir_proyeksi: number;
        bulan_defisit_count: number;
    };
    points: Array<{
        bulan: string;
        short: string;
        masuk: number;
        keluar: number;
        saldo_kumulatif: number;
    }>;
}

export interface PaymentRecipientItem {
    bulan: string;
    kode_rekening: string;
    kode_kegiatan: string;
    uraian: string;
    penghasilan: number;
    pot_ppn: number;
    pot_pph23: number;
    pot_pph21: number;
    pajak: number;
    diterima: number;
    variant_label: string;
}

export interface PaymentRecipientRow {
    key: string;
    nama_penerima: string;
    nomor_rekening: string;
    bank: string;
    jabatan: string;
    is_unassigned: boolean;
    penghasilan: number;
    pot_ppn: number;
    pot_pph23: number;
    pot_pph21: number;
    pajak: number;
    diterima: number;
    item_count: number;
    months: string[];
    items: PaymentRecipientItem[];
}

export interface DetailPembayaranData {
    summary: {
        total_penghasilan: number;
        total_ppn: number;
        total_pph23: number;
        total_pph21: number;
        total_pajak: number;
        total_diterima: number;
        recipient_count: number;
        assigned_recipient_count: number;
        unassigned_item_count: number;
        total_items: number;
    };
    banks: Array<{ bank: string; count: number; total: number }>;
    recipients: PaymentRecipientRow[];
    monthly_trend: Array<{ bulan: string; penghasilan: number; pajak: number; diterima: number }>;
    filters: { tahap: string; bulan: string };
}

export interface RealisasiBkuData {
    summary: {
        pagu: number;
        total_rencana: number;
        total_realisasi: number;
        sisa_anggaran: number;
        persen_serapan: number;
    };
    months: Array<{
        bulan: string;
        short: string;
        rencana: number;
        realisasi: number;
        serapan_kumulatif: number;
    }>;
}

export interface RekapKasPajakData {
    kas: {
        saldo_awal: number;
        total_penerimaan: number;
        belanja_tunai: number;
        belanja_nontunai: number;
        total_belanja: number;
        saldo_kas_indikatif: number;
    };
    pajak: {
        total_pajak_pusat: number;
        total_pajak_daerah: number;
        total_pajak: number;
        sudah_lapor: number;
        belum_lapor: number;
        jumlah_transaksi_belum_lapor: number;
        rincian: Array<{ label: string; total: number }>;
    };
    top_transaksi: Array<{
        tanggal: string;
        uraian: string;
        toko: string;
        jenis_transaksi: string;
        nominal: number;
        status_pajak: 'tanpa_pajak' | 'terlapor' | 'belum_lapor';
        total_pajak: number;
        variant_label: string;
    }>;
}

export interface RingkasanPbdData {
    plan: {
        tahun_rapor: number;
        tahun_perencanaan: number;
        nama_satuan: string;
        status: string;
        target_pagu: number;
    };
    indicators: {
        total: number;
        baik: number;
        sedang: number;
        kurang: number;
        priority: Array<{
            kode: string;
            nama: string;
            capaian_label: string;
            capaian_level: string;
            skor: string;
        }>;
    };
    rkjp: {
        jumlah_rkjp: number;
        butuh_biaya_count: number;
        top_benahi: Array<{
            kode_indikator: string;
            kegiatan_benahi: string;
            akar_masalah: string;
            butuh_biaya: boolean;
        }>;
    };
    arkas: {
        jumlah_arkas: number;
        total_estimasi: number;
        target_pagu: number;
    };
}

export interface RingkasanSarprasData {
    summary: {
        total_ruangan: number;
        total_unit: number;
        persen_baik: number;
        total_nilai_perolehan: number;
    };
    by_kib: Array<{
        key: string;
        label: string;
        short: string;
        baik: number;
        rusak_ringan: number;
        rusak_berat: number;
        nilai: number;
    }>;
    rusak_berat_top: Array<{
        nama_barang: string;
        ruangan: string;
        kategori: string;
        jumlah_rb: number;
        nilai: number;
    }>;
    kebutuhan: {
        jumlah_usulan: number;
        total_estimasi: number;
        prioritas_tinggi_count: number;
        top_usulan: Array<{
            nama_kebutuhan: string;
            prioritas: string;
            volume: number;
            satuan: string;
            estimasi_total: number;
            status: string;
        }>;
    };
}

export interface PenutupData {
    sekolah: CanvasSekolahMeta;
    signers: {
        kepala_sekolah: string;
        nip_kepala_sekolah: string;
        bendahara: string;
        nip_bendahara: string;
        komite: string;
    };
}

export type CanvasDrilldownPayload =
    | { type: 'rka_activity'; title: string; kode: string; kegiatan: RkaKegiatanRow }
    | { type: 'payment_recipient'; title: string; recipient: PaymentRecipientRow };

// ─── 12 Rekapitulasi BKU Payload Types ───────────────────────────

export interface BkpLedgerData {
    book_type: 'bkp_bank' | 'bkp_pembantu' | 'bkp_umum' | 'bkp_pajak';
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    bulan: string;
    summary: {
        saldo_awal: number;
        total_penerimaan: number;
        total_pengeluaran: number;
        saldo_akhir: number;
    };
    items: Array<{
        tanggal: string;
        no_bukti: string;
        kode_rekening: string;
        uraian: string;
        penerimaan: number;
        pengeluaran: number;
        saldo?: number | null;
    }>;
}

export interface BkpRobData {
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    bulan: string;
    summary: {
        saldo_awal: number;
        total_realisasi: number;
        sisa_anggaran: number;
        jumlah_rekening: number;
    };
    groups: Array<{
        kode_rekening: string;
        nama_rekening: string;
        total: number;
        items: Array<{ tanggal: string; no_bukti: string; uraian: string; realisasi: number }>;
    }>;
}

export interface KasOpnameData {
    mode: 'bkp_reg' | 'ba_penutupan' | 'lpkb';
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    bulan: string;
    summary: {
        total_penerimaan: number;
        total_pengeluaran: number;
        saldo_buku: number;
        saldo_kas_tunai: number;
        saldo_bank: number;
        total_kas?: number;
        total_uang_kertas?: number;
        total_uang_logam?: number;
        perbedaan: number;
        penjelasan: string | null;
    };
    uang_kertas: Array<Record<string, unknown>>;
    uang_logam: Array<Record<string, unknown>>;
}

export interface RekapRealisasiMatrixData {
    mode: 'matrix';
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    periode: string;
    periode_type: 'bulanan' | 'tahap' | 'tahunan';
    ringkasan_keuangan: {
        saldo_periode_sebelumnya?: number;
        total_penerimaan_periode_ini?: number;
        total_penggunaan_periode_ini?: number;
        akhir_saldo_periode_ini?: number;
    };
    komponen_bos: Array<{ id?: number | string; nama?: string; kode?: string }> | Record<string, string>;
    rows: Array<{
        no_urut: string;
        program_kegiatan: string;
        realisasi_komponen?: Record<string, number>;
        total_kegiatan: number;
    }>;
    total_realisasi: number;
}

export interface RekapRealisasiLk2Data {
    mode: 'lk2';
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    fase: string;
    realisasi: {
        pakai_habis: number;
        barang_jasa: number;
        modal_peralatan: number;
        modal_aset_lain: number;
        total: number;
    };
}

export interface BhpBhmData {
    type: 'bhp' | 'bhm';
    resolved_variant: CanvasVariantKey;
    resolved_variant_title: string;
    periode: string;
    periode_type: 'bulanan' | 'tahap' | 'tahunan';
    summary: {
        item_count: number;
        total_volume: number;
        total_jumlah: number;
    };
    items: Array<{
        tanggal: string;
        kode_kegiatan: string;
        kode_rekening: string;
        no_bukti: string;
        uraian: string;
        volume: number;
        satuan: string;
        harga_satuan: number;
        jumlah: number;
    }>;
}

// ─── 5 Laporan Resmi & STS Payload Types ─────────────────────────

export interface LaporanSp2bData {
    summary: {
        count: number;
        total_pendapatan: number;
        total_belanja: number;
        belanja_pegawai: number;
        belanja_barang_jasa: number;
        belanja_modal: number;
        saldo_akhir_terakhir: number;
    };
    rows: Array<{
        nomor_sp2b: string;
        tanggal_sp2b: string;
        periode_label: string;
        variant_label: string;
        saldo_awal: number;
        pendapatan: number;
        belanja: number;
        belanja_pegawai: number;
        belanja_barang_jasa: number;
        belanja_modal: number;
        saldo_akhir: number;
    }>;
}

export interface LaporanSptjData {
    summary: {
        count: number;
        total_penerimaan: number;
        total_belanja: number;
        sisa_tunai: number;
        sisa_bank: number;
    };
    rows: Array<{
        nomor_sptj: string;
        tanggal_sptj: string;
        tahap: string;
        variant_label: string;
        tahap_satu: number;
        tahap_dua: number;
        jenis_belanja_pegawai: number;
        jenis_belanja_barang_jasa: number;
        jenis_belanja_modal: number;
        sisa_kas_tunai: number;
        sisa_dana_di_bank: number;
    }>;
}

export interface LaporanSpmthData {
    summary: {
        count: number;
        total_realisasi_lalu: number;
        total_realisasi_ini: number;
        sisa_terakhir: number;
    };
    rows: Array<{
        nomor_surat: string;
        tanggal_spmth: string;
        tahap: string;
        variant_label: string;
        realisasi_lalu: number;
        realisasi_ini: number;
        sisa: number;
    }>;
}

export interface LaporanLphData {
    summary: {
        count: number;
        penerimaan_realisasi: number;
        belanja_operasi_realisasi: number;
        belanja_modal_realisasi: number;
    };
    rows: Array<{
        nomor_lph: string;
        tanggal_lph: string;
        semester: string;
        variant_label: string;
        penerimaan_anggaran: number;
        penerimaan_realisasi: number;
        belanja_operasi_anggaran: number;
        belanja_operasi_realisasi: number;
        belanja_modal_peralatan_realisasi: number;
        belanja_modal_aset_realisasi: number;
    }>;
}

export interface StatusStsData {
    summary: {
        count: number;
        total_sts: number;
        total_bayar: number;
        sisa_belum_bayar: number;
        sudah_bayar_count: number;
        masuk_bkp_count: number;
    };
    rows: Array<{
        nomor_sts: string;
        variant_label: string;
        jumlah_sts: number;
        jumlah_bayar: number;
        tanggal_bayar: string;
        is_bkp: boolean;
        status: 'lunas' | 'sebagian' | 'belum';
    }>;
}

export interface KelengkapanSpjData {
    summary: {
        total_dokumen: number;
        jenis_aktif: number;
        total_jenis: number;
        total_bku_belanja: number;
    };
    categories: Array<{
        key: string;
        label: string;
        count: number;
        keterangan: string;
    }>;
}

export interface RingkasanPtkData {
    tahun_used: number;
    summary: {
        total: number;
        guru: number;
        tendik: number;
        asn: number;
        bersertifikasi: number;
    };
    rows: Array<{
        nama: string;
        nuptk: string;
        jenis_label: string;
        jenis_kelamin: string;
        masa_kerja: string;
        pernah_sertifikasi: boolean;
        sumber: string;
    }>;
}
