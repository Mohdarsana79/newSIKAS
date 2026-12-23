import { SIKAS_CHART_FONT } from '@/lib/chartTheme';

export const ALL_FILTER = 'Semua' as const;

export interface PaymentItem {
    id: number;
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
}

export interface RecipientPaymentGroup {
    key: string;
    is_unassigned: boolean;
    nomor_rekening: string;
    nama_penerima: string;
    bank: string;
    jabatan: string;
    status_penerima: string | null;
    golongan: string | null;
    ada_npwp: boolean;
    penghasilan: number;
    pot_ppn: number;
    pot_pph23: number;
    pot_pph21: number;
    pajak: number;
    diterima: number;
    item_count: number;
    months: string[];
    items: PaymentItem[];
}

export interface MonthlyTrendPoint {
    bulan: string;
    penghasilan: number;
    pajak: number;
    diterima: number;
    item_count: number;
}

export interface TrendEntryPoint {
    bulan: string;
    is_unassigned: boolean;
    bank: string;
    search_blob: string;
    penghasilan: number;
    pajak: number;
    diterima: number;
    item_count: number;
}

export interface DetailPembayaranFilters {
    tahap: number;
    bulan: string;
    allowed_tahaps: number[];
    tahap_months: string[];
    is_perubahan: boolean;
}

export interface DetailPembayaranSummary {
    total_penghasilan: number;
    total_ppn: number;
    total_pph23: number;
    total_pph21: number;
    total_pajak: number;
    total_diterima: number;
    recipient_count: number;
    assigned_recipient_count: number;
    unassigned_item_count: number;
    unassigned_penghasilan: number;
    total_items: number;
}

export interface ActiveSummaryMetrics {
    totalPenghasilan: number;
    totalPpn: number;
    totalPph23: number;
    totalPph21: number;
    totalPajak: number;
    totalDiterima: number;
    totalItems: number;
    assignedCount: number;
    unassignedItems: number;
    taxRatio: number;
    netRatio: number;
    assignedItemCoverage: number;
}

export interface BankDistributionPoint {
    label: string;
    value: number;
    count: number;
}

export type SortField = 'nomor_rekening' | 'nama_penerima' | 'penghasilan' | 'pajak' | 'diterima';
export type SortDirection = 'asc' | 'desc';

export const formatRupiah = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount || 0);

export const formatNumberId = (amount: number): string =>
    new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount || 0);

const formatScaledMagnitude = (amount: number, compactSpace: boolean): string => {
    const abs = Math.abs(amount || 0);
    const sep = compactSpace ? ' ' : '';
    if (abs >= 1_000_000_000) {
        return `${(amount / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}${sep}M`;
    }
    if (abs >= 1_000_000) {
        return `${(amount / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}${sep}Jt`;
    }
    if (abs >= 1_000) {
        return `${(amount / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 0 })}${sep}Rb`;
    }
    return `${Math.round(amount || 0)}`;
};

export const formatCompactId = (amount: number): string => `Rp ${formatScaledMagnitude(amount, true)}`;

export const formatShortAxis = (amount: number): string => formatScaledMagnitude(amount, false);

export const hasDisplayValue = (value: string | null | undefined): boolean =>
    Boolean(value && value.trim() !== '' && value.trim() !== '-');

export const getRecipientInitials = (name: string): string => {
    const words = name
        .replace(/[^a-zA-Z0-9\s]/g, ' ')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (words.length === 0) return '?';
    if (words.length === 1) return words[0].slice(0, 2).toUpperCase();
    return `${words[0][0]}${words[1][0]}`.toUpperCase();
};

const AVATAR_TONES = [
    'bg-pastel-lavender text-brand-700 ring-brand-500/15 dark:bg-brand-500/20 dark:text-brand-200 dark:ring-brand-400/25',
    'bg-pastel-mint text-emerald-700 ring-emerald-500/15 dark:bg-mint/15 dark:text-mint dark:ring-mint/25',
    'bg-pastel-sky text-sky-700 ring-sky-500/15 dark:bg-sky/15 dark:text-sky-300 dark:ring-sky/25',
    'bg-pastel-peach text-peach-700 ring-peach/15 dark:bg-peach/15 dark:text-peach-300 dark:ring-peach/25',
    'bg-lime-200 text-slate-900 ring-lime-400/40 dark:bg-lime-400/20 dark:text-lime-200 dark:ring-lime-400/25',
    'bg-pastel-rose text-rose-700 ring-rose-500/15 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-400/25',
] as const;

export const getAvatarToneClass = (seed: string, isUnassigned = false): string => {
    if (isUnassigned) {
        return 'bg-pastel-amber text-amber-700 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-200 dark:ring-amber-400/25';
    }
    let hash = 0;
    for (let i = 0; i < seed.length; i += 1) {
        hash = (hash * 31 + seed.charCodeAt(i)) >>> 0;
    }
    return AVATAR_TONES[hash % AVATAR_TONES.length];
};

export const escapeHtml = (value: string): string =>
    value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

export const copyTextToClipboard = async (text: string): Promise<boolean> => {
    if (!hasDisplayValue(text)) return false;

    try {
        if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
        if (typeof document !== 'undefined') {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            const copied = document.execCommand('copy');
            document.body.removeChild(ta);
            return copied;
        }
    } catch {
        return false;
    }

    return false;
};

export const buildFinancialTooltipHtml = ({
    title,
    subtitle,
    rightMeta,
    penghasilan,
    pajak,
    diterima,
}: {
    title: string;
    subtitle?: string;
    rightMeta?: string;
    penghasilan: number;
    pajak: number;
    diterima: number;
}): string => `
    <div style="background:#14131F;color:#F8FAFC;padding:11px 13px;border-radius:14px;font-family:${SIKAS_CHART_FONT};min-width:205px;box-shadow:0 18px 40px -20px rgba(9,9,20,0.85);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:${subtitle ? '2px' : '7px'};">
            <span style="font-size:12px;font-weight:800;color:#D8F275;">${escapeHtml(title)}</span>
            ${rightMeta ? `<span style="font-size:10px;font-weight:700;color:#94A3B8;">${escapeHtml(rightMeta)}</span>` : ''}
        </div>
        ${subtitle ? `<div style="font-size:10px;color:#94A3B8;margin-bottom:7px;">${escapeHtml(subtitle)}</div>` : ''}
        <div style="display:flex;justify-content:space-between;gap:14px;font-size:11px;margin-bottom:3px;">
            <span style="color:#CBD5E1;">Penghasilan</span>
            <span style="font-weight:800;">${escapeHtml(formatRupiah(penghasilan))}</span>
        </div>
        <div style="display:flex;justify-content:space-between;gap:14px;font-size:11px;margin-bottom:3px;">
            <span style="color:#CBD5E1;">Pajak</span>
            <span style="font-weight:800;color:#FBBF24;">${escapeHtml(formatRupiah(pajak))}</span>
        </div>
        <div style="display:flex;justify-content:space-between;gap:14px;font-size:11px;border-top:1px solid rgba(255,255,255,0.1);padding-top:5px;margin-top:5px;">
            <span style="color:#CBD5E1;">Diterima Bersih</span>
            <span style="font-weight:800;color:#34D399;">${escapeHtml(formatRupiah(diterima))}</span>
        </div>
    </div>
`;
