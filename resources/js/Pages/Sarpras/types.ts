export interface SarprasPtkOption {
    id: number;
    nama: string;
    nuptk: string | null;
    jenis_ptk_arkas: number | null;
}

export interface SarprasRuangan {
    id: number;
    kode_ruangan: string;
    nama_ruangan: string;
    jenis_ruangan: string;
    gedung: string | null;
    lantai: string | null;
    panjang_m: number | null;
    lebar_m: number | null;
    luas_m2: number | null;
    kondisi_ruangan: string;
    penanggung_jawab_ptk_id: number | null;
    penanggung_jawab_nama: string | null;
    penanggung_jawab_nip: string | null;
    is_active: boolean;
    keterangan: string | null;
    jumlah_item?: number;
    total_unit?: number | null;
    total_nilai?: number | null;
    penanggung_jawab_ptk?: SarprasPtkOption | null;
}

export interface SarprasBarang {
    id: number;
    ruangan_id: number | null;
    kode_barang: string;
    kategori_kib: string;
    tracking_mode: 'batch' | 'unit';
    register_awal: number;
    register_akhir: number;
    register_label: string;
    nama_barang: string;
    merk_model: string | null;
    no_seri_pabrik: string | null;
    ukuran: string | null;
    bahan: string | null;
    tahun_perolehan: number;
    asal_perolehan: string;
    harga_satuan: number;
    total_harga: number;
    jumlah_total: number;
    jumlah_baik: number;
    jumlah_rusak_ringan: number;
    jumlah_rusak_berat: number;
    status_aset: 'aktif' | 'diusulkan_hapus' | 'dihapuskan';
    qr_token: string;
    foto_path: string | null;
    foto_url: string | null;
    source_type: 'manual' | 'bku' | 'dapodik';
    source_variant: string | null;
    source_bku_id: number | null;
    source_bku_detail_id: number | null;
    no_bukti_perolehan: string | null;
    keterangan: string | null;
    ruangan?: { id: number; kode_ruangan: string; nama_ruangan: string } | null;
}

export interface SarprasMutasi {
    id: number;
    barang_id: number;
    barang_tujuan_id: number | null;
    jenis_mutasi: string;
    tanggal_mutasi: string;
    dari_ruangan_id: number | null;
    ke_ruangan_id: number | null;
    jumlah_diproses: number;
    kondisi_sebelum: string | null;
    kondisi_sesudah: string | null;
    biaya_perbaikan: number | null;
    no_dokumen: string | null;
    catatan: string | null;
    barang?: { id: number; kode_barang: string; nama_barang: string; register_awal: number; register_akhir: number } | null;
    dari_ruangan?: { id: number; kode_ruangan: string; nama_ruangan: string } | null;
    ke_ruangan?: { id: number; kode_ruangan: string; nama_ruangan: string } | null;
    creator?: { id: number; name: string } | null;
}

export interface SarprasKebutuhan {
    id: number;
    tahun_rencana: number;
    ruangan_id: number | null;
    barang_referensi_id: number | null;
    jenis_kebutuhan: string;
    kategori_kib: string;
    nama_kebutuhan: string;
    spesifikasi: string | null;
    volume: number;
    satuan: string;
    estimasi_harga_satuan: number;
    estimasi_total: number;
    id_barang_ssh: string | null;
    kode_rekening_ref: string | null;
    sumber_dana_rencana: string;
    prioritas: 'tinggi' | 'sedang' | 'rendah';
    alasan_kebutuhan: string | null;
    foto_kondisi_url: string | null;
    status: 'usulan' | 'disetujui' | 'masuk_pbd' | 'terealisasi' | 'ditolak';
    pbd_plan_id: number | null;
    pbd_arkas_item_id: number | null;
    ruangan?: { id: number; kode_ruangan: string; nama_ruangan: string } | null;
    barang_referensi?: { id: number; kode_barang: string; nama_barang: string; jumlah_rusak_berat: number } | null;
    pbd_plan?: { id: number; tahun_perencanaan: number; status: string } | null;
}

export interface SarprasSummary {
    total_ruangan: number;
    total_item: number;
    total_unit: number;
    total_baik: number;
    total_rusak_ringan: number;
    total_rusak_berat: number;
    total_nilai: number;
    total_usulan: number;
    total_estimasi_usulan: number;
    kib_chart: Array<{
        key: string;
        label: string;
        short_label: string;
        baik: number;
        rusak_ringan: number;
        rusak_berat: number;
        nilai: number;
    }>;
    damaged_alerts: Array<{
        id: number;
        kode_barang: string;
        nama_barang: string;
        ruangan_nama: string;
        jumlah_rusak_berat: number;
        kategori_kib: string;
        harga_satuan: number;
    }>;
}

export interface PbdPlanOption {
    id: number;
    tahun_perencanaan: number;
    nama_satuan: string | null;
    status: string;
    rkjp_items?: Array<{ id: number; pbd_plan_id: number; kegiatan_benahi: string }>;
}

export interface SarprasMeta {
    jenis_ruangan: Record<string, string>;
    kondisi_ruangan: Record<string, string>;
    kategori_kib: Record<string, string>;
    asal_perolehan: Record<string, string>;
    jenis_mutasi: Record<string, string>;
    jenis_kebutuhan: Record<string, string>;
    prioritas_kebutuhan: Record<string, string>;
    status_kebutuhan: Record<string, string>;
    default_tahun_rencana: number;
}

export interface BkuCandidate {
    source_variant: string;
    variant_title: string;
    source_bku_id: number;
    source_bku_detail_id: number;
    tahun_anggaran: number;
    tanggal_transaksi: string;
    no_bukti: string;
    nama_toko: string;
    uraian: string;
    kode_rekening: string;
    nama_rekening: string;
    is_belanja_modal: boolean;
    satuan: string;
    harga_satuan: number;
    jumlah_rupiah: number;
    qty_nota: number;
    qty_sudah_diimpor: number;
    sisa_qty: number;
    suggested_kategori_kib: string;
}

export interface DapodikPreviewData {
    downloaded_at: string | null;
    sekolah_nama: string | null;
    summary: {
        ruangan_create: number;
        ruangan_update: number;
        barang_create: number;
        barang_update: number;
        blockgrants: number;
    };
    ruangans: Array<{
        signature: string;
        action: 'create' | 'update';
        nama_ruangan: string;
        jenis_ruangan: string;
        panjang_m: number | null;
        lebar_m: number | null;
        luas_m2: number | null;
        keterangan: string | null;
    }>;
    barangs: Array<{
        signature: string;
        action: 'create' | 'update';
        nama_barang: string;
        letak: string;
        ruangan_signature: string | null;
        merk_model: string | null;
        kepemilikan: string;
        kategori_kib: string;
        tahun_perolehan: number;
        jumlah_total: number;
        jumlah_baik: number;
        jumlah_rusak_berat: number;
    }>;
    blockgrants: Array<{
        tahun: string;
        jenis_bantuan: string;
        sumber_bantuan: string;
        peruntukan: string;
    }>;
}

export const formatRupiah = (val: number | null | undefined): string => {
    const num = Number(val ?? 0);
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(Number.isFinite(num) ? num : 0);
};
