export type PergeseranCategoryKey = 'operasional' | 'alat_mesin' | 'aset' | 'jalan_jaringan';

export type PergeseranStatus = 'aktif' | 'menunggu_pengesahan' | 'disetujui' | 'diajukan' | 'dibatalkan';

export type PergeseranTotals = Record<PergeseranCategoryKey, number>;

export interface ActivePergeseranSession {
    id: number;
    urutan: number;
    started_at: string | null;
    started_by_name: string;
    baseline_totals: PergeseranTotals;
    approval_note?: string | null;
    revision_count?: number;
}

export interface PergeseranDiffItem {
    id: number;
    kode_rekening: string;
    rekening_nama: string;
    kegiatan_label: string;
    uraian: string;
    bulan: string;
    jumlah: number;
    satuan: string;
    harga_satuan: number;
    total: number;
    kategori_key: PergeseranCategoryKey;
}

export interface PergeseranUpdatedItem {
    id: number;
    kategori_key: PergeseranCategoryKey;
    before: PergeseranDiffItem;
    after: PergeseranDiffItem;
    delta_total: number;
}

export interface PergeseranHistoryRecord {
    id: number;
    urutan: number;
    status: PergeseranStatus;
    requires_approval?: boolean;
    catatan: string | null;
    approval_note?: string | null;
    revision_count?: number;
    started_at: string | null;
    submitted_at: string | null;
    approved_at?: string | null;
    started_by_name: string;
    submitted_by_name: string;
    approved_by_name?: string | null;
    baseline_totals: PergeseranTotals;
    final_totals: PergeseranTotals;
    changes_summary: {
        added: PergeseranDiffItem[];
        updated: PergeseranUpdatedItem[];
        deleted: PergeseranDiffItem[];
        stats: {
            added: number;
            updated: number;
            deleted: number;
        };
    };
}

export type PendingPergeseranSession = PergeseranHistoryRecord;

export interface PergeseranCategoryMeta {
    key: PergeseranCategoryKey;
    title: string;
    shortLabel: string;
    rekeningCode: string;
    alwaysVisible: boolean;
}

export const PERGESERAN_CATEGORY_LIST: PergeseranCategoryMeta[] = [
    {
        key: 'operasional',
        title: 'Total Anggaran Dana Operasional',
        shortLabel: 'Operasional',
        rekeningCode: '5.1.02',
        alwaysVisible: true,
    },
    {
        key: 'alat_mesin',
        title: 'Total Anggaran Dana Alat dan Mesin',
        shortLabel: 'Alat & Mesin',
        rekeningCode: '5.2.02',
        alwaysVisible: true,
    },
    {
        key: 'aset',
        title: 'Total Anggaran Dana Aset',
        shortLabel: 'Aset',
        rekeningCode: '5.2.05',
        alwaysVisible: true,
    },
    {
        key: 'jalan_jaringan',
        title: 'Total Anggaran Jalan, Jaringan & Irigasi',
        shortLabel: 'Jalan & Jaringan',
        rekeningCode: '5.2.04',
        alwaysVisible: false,
    },
];

export function formatRupiahId(amount: number): string {
    return `Rp ${Math.round(amount || 0).toLocaleString('id-ID')}`;
}

export function parseFormattedRupiah(raw: string | number | null | undefined): number {
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const cleaned = String(raw ?? '')
        .replace(/[^0-9,-]+/g, '')
        .replace(',', '.');
    const parsed = Number(cleaned);
    return Number.isFinite(parsed) ? parsed : 0;
}

export function sumRkasItemsTotal(
    items: Array<{ total: string; total_raw?: number }>,
): number {
    return items.reduce((acc, item) => {
        const amount =
            typeof item.total_raw === 'number' && Number.isFinite(item.total_raw)
                ? item.total_raw
                : parseFormattedRupiah(item.total);
        return acc + amount;
    }, 0);
}

export function classifyRekeningClient(
    kodeRekening?: string | null,
    rekeningLabel?: string | null,
): PergeseranCategoryKey {
    const raw = (kodeRekening || rekeningLabel || '').trim();
    if (raw.startsWith('5.1')) return 'operasional';
    if (raw.startsWith('5.2.02')) return 'alat_mesin';
    if (raw.startsWith('5.2.04')) return 'jalan_jaringan';
    if (raw.startsWith('5.2')) return 'aset';
    return 'operasional';
}

export function computeCurrentCategoryTotals(
    items: Array<{
        total: string;
        total_raw?: number;
        kode_rekening?: string;
        rekening?: string;
        pergeseran_category?: PergeseranCategoryKey;
    }>,
): PergeseranTotals {
    const totals: PergeseranTotals = {
        operasional: 0,
        alat_mesin: 0,
        aset: 0,
        jalan_jaringan: 0,
    };

    for (const item of items) {
        const key: PergeseranCategoryKey =
            item.pergeseran_category ??
            classifyRekeningClient(item.kode_rekening, item.rekening);
        const amount =
            typeof item.total_raw === 'number' && Number.isFinite(item.total_raw)
                ? item.total_raw
                : parseFormattedRupiah(item.total);
        totals[key] += amount;
    }

    return {
        operasional: Math.round(totals.operasional * 100) / 100,
        alat_mesin: Math.round(totals.alat_mesin * 100) / 100,
        aset: Math.round(totals.aset * 100) / 100,
        jalan_jaringan: Math.round(totals.jalan_jaringan * 100) / 100,
    };
}
