export type KopBorderStyle = 'double' | 'single' | 'none';

export interface KopBorderOption {
    value: KopBorderStyle;
    title: string;
    shortTitle: string;
    description: string;
    badgeLabel: string;
    badgeTone: 'violet' | 'neutral' | 'warning';
}

export const KOP_BORDER_LABELS: Record<KopBorderStyle, string> = {
    double: 'Garis Ganda (Resmi Dinas)',
    single: 'Garis Tunggal (Standar)',
    none: 'Tanpa Garis (Polos)',
};

export const KOP_BORDER_OPTIONS: KopBorderOption[] = [
    {
        value: 'double',
        title: 'Garis 2 (Ganda)',
        shortTitle: 'Garis 2',
        description: 'Garis tebal-tipis standar resmi tata naskah dinas pemerintah.',
        badgeLabel: 'Resmi Dinas',
        badgeTone: 'violet',
    },
    {
        value: 'single',
        title: 'Garis 1 (Tunggal)',
        shortTitle: 'Garis 1',
        description: 'Satu garis solid tegas (2px) yang bersih dan modern.',
        badgeLabel: 'Standar',
        badgeTone: 'neutral',
    },
    {
        value: 'none',
        title: 'Tanpa Garis',
        shortTitle: 'Tanpa Garis',
        description: 'Tampilan bersih polos tanpa garis pembatas di bawah kop.',
        badgeLabel: 'Polos',
        badgeTone: 'warning',
    },
];

export function normalizeKopBorder(value: unknown, fallback: KopBorderStyle): KopBorderStyle {
    if (typeof value === 'string') {
        const normalized = value.trim().toLowerCase();
        if (normalized === 'double' || normalized === 'single' || normalized === 'none') {
            return normalized;
        }
    }
    return fallback;
}

export interface KopBorderSource {
    kop_jenis?: string | null;
    kop_border?: string | null;
    kop_border_upload?: string | null;
}

export function resolveActiveKopBorder(source?: KopBorderSource | null): KopBorderStyle {
    const isUpload = (source?.kop_jenis ?? '').trim().toLowerCase() === 'upload';
    return isUpload
        ? normalizeKopBorder(source?.kop_border_upload, 'none')
        : normalizeKopBorder(source?.kop_border, 'double');
}
