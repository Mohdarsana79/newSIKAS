import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import Pagination from '@/Components/ui/Pagination';
import { cn } from '@/lib/utils';
import { AlertCircle, AlertTriangle, Loader2, X } from 'lucide-react';
import { FormEventHandler, PropsWithChildren, ReactNode } from 'react';

export function notifySarpras(message: string, type: 'success' | 'error' = 'success'): void {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
}

export function extractApiError(err: unknown, fallback: string): string {
    const data = (err as { response?: { data?: { message?: string; errors?: Record<string, string[] | string> } } })
        ?.response?.data;
    if (data?.errors && typeof data.errors === 'object') {
        const first = Object.values(data.errors).flat()[0];
        if (first) return String(first);
    }
    if (data?.message) return String(data.message);
    return fallback;
}

export function SarprasInlineAlert({
    message,
    tone = 'error',
    onDismiss,
    className,
}: {
    message: string | null;
    tone?: 'error' | 'warning' | 'info';
    onDismiss?: () => void;
    className?: string;
}) {
    if (!message) return null;

    const styles = {
        error: 'border-rose-300/70 bg-pastel-rose/80 text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-200',
        warning: 'border-amber-300/70 bg-pastel-amber/80 text-amber-900 dark:border-amber-400/30 dark:bg-amber-400/15 dark:text-amber-200',
        info: 'border-sky/30 bg-pastel-sky/75 text-sky-950 dark:border-sky/30 dark:bg-sky/15 dark:text-sky-200',
    }[tone];

    return (
        <div
            role="alert"
            className={cn(
                'flex items-start justify-between gap-2.5 rounded-2xl border px-3.5 py-2.5 text-[11.5px] font-bold leading-snug',
                styles,
                className,
            )}
        >
            <div className="flex min-w-0 items-start gap-2">
                {tone === 'error' ? (
                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                ) : (
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                )}
                <span className="break-words">{message}</span>
            </div>
            {onDismiss && (
                <button
                    type="button"
                    onClick={onDismiss}
                    aria-label="Tutup pesan"
                    className="shrink-0 rounded-lg p-0.5 opacity-75 transition hover:bg-black/5 hover:opacity-100 dark:hover:bg-white/10"
                >
                    <X className="h-3.5 w-3.5" />
                </button>
            )}
        </div>
    );
}

export const SARPRAS_INPUT_CLASS =
    'h-[40px] w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-semibold text-slate-800 shadow-sm placeholder:text-slate-400 transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const SARPRAS_SELECT_CLASS =
    'h-[40px] w-full truncate rounded-xl border border-slate-200/90 bg-white py-1.5 pl-3.5 pr-9 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const SARPRAS_TEXTAREA_CLASS =
    'sikas-scroll w-full resize-y rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-medium leading-relaxed text-slate-800 shadow-sm placeholder:text-slate-400 transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const SARPRAS_LABEL_CLASS =
    'block text-[11px] font-bold text-slate-600 dark:text-slate-300';

export const SARPRAS_ACTION_LINK_CLASS =
    'inline-flex items-center justify-center gap-1.5 rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2 text-[11.5px] font-bold text-slate-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10';

export interface SarprasRupiahInputProps {
    id?: string;
    value: string | number;
    onValueChange: (numericString: string) => void;
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    compact?: boolean;
    className?: string;
}

function normalizeRupiahDigits(value: string | number): string {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? String(Math.max(0, Math.round(value))) : '';
    }
    const trimmed = value.trim();
    if (trimmed === '') return '';
    if (/^\d+(\.\d+)?$/.test(trimmed)) {
        return String(Math.max(0, Math.round(Number(trimmed))));
    }
    const digits = trimmed.replace(/\D/g, '');
    return digits.replace(/^0+(?=\d)/, '');
}

export function SarprasRupiahInput({
    id,
    value,
    onValueChange,
    placeholder = '0',
    disabled = false,
    required = false,
    compact = false,
    className,
}: SarprasRupiahInputProps) {
    const cleanDigits = normalizeRupiahDigits(value);
    const displayValue =
        cleanDigits === ''
            ? ''
            : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(cleanDigits));

    const handleChange = (raw: string) => {
        const digitsOnly = raw.replace(/\D/g, '');
        if (digitsOnly === '') {
            onValueChange('');
            return;
        }
        onValueChange(digitsOnly.replace(/^0+(?=\d)/, ''));
    };

    return (
        <div className={cn('relative flex items-center', className)}>
            <span
                aria-hidden
                className={cn(
                    'pointer-events-none absolute select-none font-extrabold text-slate-400 dark:text-slate-500',
                    compact ? 'left-2.5 text-[10.5px]' : 'left-3.5 text-[11.5px]',
                )}
            >
                Rp
            </span>
            <input
                id={id}
                type="text"
                inputMode="numeric"
                value={displayValue}
                onChange={(e) => handleChange(e.target.value)}
                placeholder={placeholder}
                disabled={disabled}
                required={required}
                className={cn(
                    'sikas-num w-full rounded-xl border border-slate-200/90 bg-white text-right font-mono font-bold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70',
                    compact
                        ? 'h-[36px] pl-8 pr-2.5 text-[11.5px] focus:ring-2 focus:ring-lime-200/60 dark:focus:ring-lime-400/10'
                        : 'h-[40px] pl-10 pr-3.5 text-[12px] focus:ring-4 focus:ring-lime-200/60 dark:focus:ring-lime-400/10',
                )}
            />
        </div>
    );
}

export function SarprasSectionCard({
    title,
    subtitle,
    icon,
    tone = 'slate',
    actions,
    className,
    children,
}: PropsWithChildren<{
    title?: ReactNode;
    subtitle?: ReactNode;
    icon?: ReactNode;
    tone?: IconTileTone;
    actions?: ReactNode;
    className?: string;
}>) {
    const hasHeader = Boolean(title || icon || actions);

    return (
        <div
            className={cn(
                'rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-white/[0.03]',
                className,
            )}
        >
            {hasHeader && (
                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-2.5">
                        {icon && (
                            <IconTile tone={tone} size="sm">
                                {icon}
                            </IconTile>
                        )}
                        <div className="min-w-0">
                            {title && (
                                <h4 className="truncate text-[12.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {title}
                                </h4>
                            )}
                            {subtitle && (
                                <p className="truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                    {subtitle}
                                </p>
                            )}
                        </div>
                    </div>
                    {actions && <div className="shrink-0">{actions}</div>}
                </div>
            )}
            {children}
        </div>
    );
}

export interface SarprasModalStatItem {
    label: string;
    value: ReactNode;
    accent?: 'white' | 'lime' | 'amber' | 'rose' | 'sky';
}

const HERO_THEMES: Record<
    'violet' | 'sky' | 'mint' | 'rose' | 'amber',
    { card: string; orbPrimary: string; orbSecondary: string; subtext: string }
> = {
    violet: {
        card: 'border-brand-900/70 bg-gradient-to-br from-[#1B1046] via-[#261763] to-[#13112B] dark:border-brand-400/20',
        orbPrimary: 'bg-brand-400/25',
        orbSecondary: 'bg-lime-400/15',
        subtext: 'text-brand-100/80',
    },
    sky: {
        card: 'border-sky-950/70 bg-gradient-to-br from-[#0B2347] via-[#10356B] to-[#0E1E3F] dark:border-sky-400/20',
        orbPrimary: 'bg-sky-400/25',
        orbSecondary: 'bg-lime-400/15',
        subtext: 'text-sky-100/80',
    },
    mint: {
        card: 'border-emerald-950/70 bg-gradient-to-br from-[#06241B] via-[#072B21] to-[#0B3B2D] dark:border-emerald-400/20',
        orbPrimary: 'bg-lime-400/15',
        orbSecondary: 'bg-emerald-400/15',
        subtext: 'text-emerald-100/80',
    },
    amber: {
        card: 'border-amber-950/70 bg-gradient-to-br from-[#2B1D08] via-[#3F280B] to-[#23190F] dark:border-amber-400/20',
        orbPrimary: 'bg-amber-400/20',
        orbSecondary: 'bg-lime-400/15',
        subtext: 'text-amber-100/80',
    },
    rose: {
        card: 'border-rose-950/70 bg-gradient-to-br from-[#2E0F1A] via-[#431525] to-[#210D16] dark:border-rose-400/20',
        orbPrimary: 'bg-rose-400/25',
        orbSecondary: 'bg-amber-400/15',
        subtext: 'text-rose-100/80',
    },
};

const STAT_ACCENTS: Record<NonNullable<SarprasModalStatItem['accent']>, string> = {
    white: 'text-white',
    lime: 'text-lime-300',
    amber: 'text-amber-300',
    rose: 'text-rose-300',
    sky: 'text-sky-300',
};

export interface SarprasModalShellProps extends PropsWithChildren {
    show: boolean;
    onClose: () => void;
    size?: 'workspace' | 'compact';
    maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl';
    tone?: 'violet' | 'sky' | 'mint' | 'rose' | 'amber';
    icon: ReactNode;
    title: ReactNode;
    subtitle?: ReactNode;
    badge?: ReactNode;
    headerStats?: SarprasModalStatItem[];
    disabledClose?: boolean;
    footer?: ReactNode;
    asForm?: boolean;
    onSubmit?: FormEventHandler;
    bodyClassName?: string;
}

export function SarprasModalShell({
    show,
    onClose,
    size = 'compact',
    maxWidth,
    tone = 'violet',
    icon,
    title,
    subtitle,
    badge,
    headerStats,
    disabledClose = false,
    footer,
    asForm = false,
    onSubmit,
    bodyClassName,
    children,
}: SarprasModalShellProps) {
    const isWorkspace = size === 'workspace';
    const resolvedMaxWidth = maxWidth ?? (isWorkspace ? '4xl' : '2xl');
    const hero = HERO_THEMES[tone];
    const iconTone: IconTileTone = isWorkspace && tone !== 'rose' ? 'lime' : tone;

    const innerContent = (
        <>
            <div className={cn('flex-none', isWorkspace ? 'px-4 pt-2.5 md:px-5 md:pt-4' : 'px-4 pt-2.5 md:px-5 md:pt-4')}>
                <div
                    className={cn(
                        'relative overflow-hidden rounded-[20px] border text-white shadow-lg',
                        isWorkspace ? 'p-3.5 md:px-4 md:py-3.5' : 'p-3.5 md:p-4',
                        hero.card,
                    )}
                >
                    <div
                        aria-hidden
                        className={cn(
                            'pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full blur-3xl',
                            hero.orbPrimary,
                        )}
                    />
                    <div
                        aria-hidden
                        className={cn(
                            'pointer-events-none absolute -bottom-10 -left-10 h-28 w-28 rounded-full blur-3xl',
                            hero.orbSecondary,
                        )}
                    />

                    <div className="relative flex items-start justify-between gap-3 lg:items-center">
                        <div className="flex min-w-0 flex-1 flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                            <div className="flex min-w-0 items-center gap-3">
                                <IconTile tone={iconTone} size="md">
                                    {icon}
                                </IconTile>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2
                                            className={cn(
                                                'font-black tracking-tight text-white',
                                                isWorkspace ? 'text-[15px] md:text-[16.5px]' : 'text-[15px]',
                                            )}
                                        >
                                            {title}
                                        </h2>
                                        {badge}
                                    </div>
                                    {subtitle && (
                                        <p className={cn('mt-0.5 line-clamp-2 text-[11.5px] leading-snug', hero.subtext)}>
                                            {subtitle}
                                        </p>
                                    )}
                                </div>
                            </div>

                            {headerStats && headerStats.length > 0 && (
                                <div
                                    className={cn(
                                        'grid gap-2 lg:shrink-0',
                                        headerStats.length === 1
                                            ? 'grid-cols-1'
                                            : headerStats.length === 2
                                              ? 'grid-cols-2'
                                              : 'grid-cols-2 sm:grid-cols-3',
                                    )}
                                >
                                    {headerStats.map((stat, idx) => (
                                        <div
                                            key={idx}
                                            className="rounded-xl border border-white/10 bg-white/[0.08] px-2.5 py-1.5 backdrop-blur-sm lg:px-3"
                                        >
                                            <div className="text-[9px] font-bold uppercase tracking-wider text-white/70">
                                                {stat.label}
                                            </div>
                                            <div
                                                className={cn(
                                                    'sikas-num mt-0.5 truncate text-[12px] font-black',
                                                    STAT_ACCENTS[stat.accent ?? 'white'],
                                                )}
                                            >
                                                {stat.value}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <button
                            type="button"
                            onClick={onClose}
                            disabled={disabledClose}
                            aria-label="Tutup modal"
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white/85 transition hover:bg-white/20 hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>

            <div
                className={cn(
                    'sikas-scroll relative min-h-0 flex-1 overflow-y-auto bg-slate-50/45 px-4 py-3.5 md:px-5 md:py-4 dark:bg-transparent',
                    bodyClassName,
                )}
            >
                {children}
            </div>

            {footer && (
                <div className="relative flex flex-none flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-white/95 px-4 py-3 md:px-5 dark:border-white/10 dark:bg-[#15131F]">
                    {footer}
                </div>
            )}
        </>
    );

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth={resolvedMaxWidth}
            closeable={!disabledClose}
            mobileSheet
            panelClassName={isWorkspace ? 'md:overflow-hidden' : 'md:overflow-hidden'}
        >
            <div
                className={cn(
                    'relative flex flex-col overflow-hidden bg-white dark:bg-[#15131F]',
                    isWorkspace
                        ? 'max-h-[92dvh] md:max-h-[90vh] md:rounded-[26px]'
                        : 'max-h-[92dvh] md:max-h-[88vh] md:rounded-[26px]',
                )}
            >
                {asForm ? (
                    <form onSubmit={onSubmit} className="relative flex min-h-0 flex-1 flex-col">
                        {innerContent}
                    </form>
                ) : (
                    <div className="relative flex min-h-0 flex-1 flex-col">{innerContent}</div>
                )}
            </div>
        </Modal>
    );
}

export function SarprasConfirmModal({
    show,
    onClose,
    onConfirm,
    title,
    description,
    confirmLabel = 'Ya, Hapus',
    loading = false,
    error = null,
    onDismissError,
}: {
    show: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title: ReactNode;
    description?: ReactNode;
    confirmLabel?: string;
    loading?: boolean;
    error?: string | null;
    onDismissError?: () => void;
}) {
    return (
        <SarprasModalShell
            show={show}
            onClose={() => !loading && onClose()}
            disabledClose={loading}
            size="compact"
            maxWidth="md"
            tone="rose"
            icon={<AlertTriangle />}
            title={title}
            subtitle="Tindakan ini memerlukan konfirmasi Anda."
            footer={
                <>
                    <span />
                    <div className="flex items-center gap-2">
                        <SecondaryButton type="button" onClick={onClose} disabled={loading}>
                            Batal
                        </SecondaryButton>
                        <button
                            type="button"
                            onClick={onConfirm}
                            disabled={loading}
                            className="inline-flex items-center justify-center gap-2 rounded-2xl bg-rose-600 px-4 py-2.5 text-[11.5px] font-extrabold text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-rose-500 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0"
                        >
                            {loading && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                            {loading ? 'Memproses...' : confirmLabel}
                        </button>
                    </div>
                </>
            }
        >
            <div className="space-y-3">
                <SarprasInlineAlert message={error} onDismiss={onDismissError} />
                {description && (
                    <p className="text-[12.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        {description}
                    </p>
                )}
            </div>
        </SarprasModalShell>
    );
}

export function SarprasTablePagination({
    currentPage,
    perPage,
    total,
    onPageChange,
    onPerPageChange,
    perPageOptions = [10, 20, 50, 100],
    unitLabel = 'baris',
    className,
}: {
    currentPage: number;
    perPage: number;
    total: number;
    onPageChange: (page: number) => void;
    onPerPageChange: (perPage: number) => void;
    perPageOptions?: number[];
    unitLabel?: string;
    className?: string;
}) {
    if (total === 0) return null;

    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const safePage = Math.min(Math.max(1, currentPage), lastPage);
    const from = (safePage - 1) * perPage + 1;
    const to = Math.min(total, safePage * perPage);

    return (
        <div
            className={cn(
                'flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/50 px-4 py-3 dark:border-white/10 dark:bg-white/[0.02]',
                className,
            )}
        >
            <div className="flex flex-wrap items-center gap-2 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                <span>Tampilkan</span>
                <select
                    value={perPage}
                    onChange={(e) => onPerPageChange(Number(e.target.value))}
                    aria-label={`Jumlah ${unitLabel} per halaman`}
                    className="h-8 min-w-[64px] rounded-xl border border-slate-200/90 bg-white py-0 pl-3 pr-8 text-[11.5px] font-extrabold leading-none text-slate-700 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-2 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                >
                    {perPageOptions.map((opt) => (
                        <option key={opt} value={opt}>
                            {opt}
                        </option>
                    ))}
                </select>
                <span>{unitLabel}</span>
                <span className="hidden text-slate-300 sm:inline dark:text-slate-600">&bull;</span>
                <span className="sikas-num">
                    Menampilkan{' '}
                    <span className="font-extrabold text-slate-700 dark:text-slate-200">
                        {from}–{to}
                    </span>{' '}
                    dari{' '}
                    <span className="font-extrabold text-slate-700 dark:text-slate-200">
                        {total.toLocaleString('id-ID')}
                    </span>
                </span>
            </div>

            <Pagination currentPage={safePage} lastPage={lastPage} onPageChange={onPageChange} />
        </div>
    );
}
