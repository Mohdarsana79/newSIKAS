import Modal from '@/Components/Modal';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { AlertCircle, AlertTriangle, Sparkles, X } from 'lucide-react';
import { FormEventHandler, PropsWithChildren, ReactNode } from 'react';

export const PBD_SELECT_CLASS =
    'h-[40px] w-full truncate rounded-xl border border-slate-200/90 bg-white py-1.5 pl-3.5 pr-9 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const PBD_INPUT_CLASS = 'block h-[40px] w-full py-2';

export const PBD_TEXTAREA_CLASS =
    'sikas-scroll w-full resize-y rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-medium leading-relaxed text-slate-800 shadow-sm placeholder:text-slate-400 transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const PBD_ACTION_LINK_CLASS =
    'inline-flex items-center justify-center gap-1.5 rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2 text-[11.5px] font-bold text-slate-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10';

export interface PbdRupiahInputProps {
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

export function PbdRupiahInput({
    id,
    value,
    onValueChange,
    placeholder = '0',
    disabled = false,
    required = false,
    compact = false,
    className,
}: PbdRupiahInputProps) {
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

export interface PbdModalStatItem {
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

const STAT_ACCENTS: Record<NonNullable<PbdModalStatItem['accent']>, string> = {
    white: 'text-white',
    lime: 'text-lime-300',
    amber: 'text-amber-300',
    rose: 'text-rose-300',
    sky: 'text-sky-300',
};

export interface PbdModalShellProps extends PropsWithChildren {
    show: boolean;
    onClose: () => void;
    size?: 'workspace' | 'fullscreen' | 'compact';
    maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl' | 'full';
    tone?: 'violet' | 'sky' | 'mint' | 'rose' | 'amber';
    icon: ReactNode;
    title: ReactNode;
    subtitle?: ReactNode;
    badge?: ReactNode;
    headerStats?: PbdModalStatItem[];
    disabledClose?: boolean;
    footer?: ReactNode;
    asForm?: boolean;
    onSubmit?: FormEventHandler;
    bodyClassName?: string;
}

export function PbdModalShell({
    show,
    onClose,
    size = 'workspace',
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
}: PbdModalShellProps) {
    const isFullscreen = size === 'fullscreen' || maxWidth === 'full';
    const isWorkspace = size === 'workspace' || isFullscreen;
    const resolvedMaxWidth = isFullscreen ? 'full' : (maxWidth ?? (size === 'compact' ? 'md' : '6xl'));
    const hero = HERO_THEMES[tone];
    const iconTone: IconTileTone = isWorkspace && tone !== 'rose' ? 'lime' : tone;

    const innerContent = (
        <>
            {/* Inset Neo-Bento Hero Header Card */}
            <div className={cn('flex-none', isWorkspace ? 'px-4 pt-2 md:px-5 md:pt-3.5' : 'px-4 pt-2 md:px-5 md:pt-4')}>
                <div
                    className={cn(
                        'relative overflow-hidden rounded-[20px] border text-white shadow-lg',
                        isWorkspace ? 'p-3.5 md:px-4 md:py-3' : 'p-4',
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
                                        <p className={cn('mt-0.5 line-clamp-1 text-[11.5px] leading-snug', hero.subtext)}>
                                            {subtitle}
                                        </p>
                                    )}
                                </div>
                            </div>

                            {headerStats && headerStats.length > 0 && (
                                <div
                                    className={cn(
                                        'grid gap-2 lg:shrink-0',
                                        headerStats.length === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3',
                                    )}
                                >
                                    {headerStats.map((stat, idx) => (
                                        <div
                                            key={idx}
                                            className="rounded-xl border border-white/10 bg-white/[0.07] px-2.5 py-1 lg:px-3 lg:py-1.5"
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
                    'sikas-scroll relative min-h-0 flex-1 overflow-y-auto bg-slate-50/45 px-4 py-3 md:px-5 md:py-3.5 dark:bg-transparent',
                    bodyClassName,
                )}
            >
                {children}
            </div>

            {footer && (
                <div className="relative flex flex-none flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-white/95 px-4 py-2.5 md:px-5 md:py-3 dark:border-white/10 dark:bg-[#15131F]">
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
            mobileSheet={!isFullscreen}
            panelClassName={
                isFullscreen
                    ? 'overflow-hidden'
                    : isWorkspace
                      ? 'md:overflow-hidden md:max-w-[95vw] xl:max-w-[1360px]'
                      : undefined
            }
        >
            <div
                className={cn(
                    'relative flex flex-col overflow-hidden bg-white dark:bg-[#15131F]',
                    isFullscreen
                        ? 'h-screen max-h-none w-full rounded-none'
                        : isWorkspace
                          ? 'max-h-[95dvh] md:h-[95vh] md:max-h-[95vh] md:rounded-[26px]'
                          : 'max-h-[90dvh] rounded-[26px]',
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

export function PbdAiStatusBanners({
    hasApiKey,
    aiError,
    onDismissError,
}: {
    hasApiKey: boolean;
    aiError: string | null;
    onDismissError: () => void;
}) {
    if (hasApiKey && !aiError) return null;

    return (
        <div className="flex-none space-y-2.5">
            {!hasApiKey && (
                <div className="flex items-center gap-2.5 rounded-2xl border border-amber-300/70 bg-pastel-amber/75 px-3.5 py-2.5 text-[12px] font-semibold text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <AlertTriangle className="h-4 w-4 shrink-0" />
                    <span>
                        API Key DeepSeek belum diatur. Silakan atur terlebih dahulu di{' '}
                        <Link href={route('profile.edit')} className="font-extrabold underline">
                            Profil Akun
                        </Link>
                        .
                    </span>
                </div>
            )}

            {aiError && (
                <div className="flex items-start justify-between gap-3 rounded-2xl border border-rose-300/70 bg-pastel-rose/80 px-3.5 py-2.5 text-[12px] font-semibold text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-200">
                    <div className="flex items-start gap-2">
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>{aiError}</span>
                    </div>
                    <button
                        type="button"
                        onClick={onDismissError}
                        className="shrink-0 text-[11px] font-extrabold underline"
                    >
                        Tutup
                    </button>
                </div>
            )}
        </div>
    );
}

export function PbdAiLoadingSkeleton({
    label = 'AI sedang menyusun rekomendasi...',
    rows = 3,
}: {
    label?: string;
    rows?: number;
}) {
    return (
        <div className="space-y-3 rounded-2xl border border-brand-200/60 bg-pastel-lavender/25 p-4 dark:border-brand-400/20 dark:bg-brand-500/10">
            <div className="flex items-center gap-2.5 text-[12px] font-bold text-brand-700 dark:text-lime-300">
                <span className="inline-flex h-6 w-6 animate-spin items-center justify-center rounded-full bg-brand-500/15 dark:bg-lime-400/15">
                    <Sparkles className="h-3.5 w-3.5" />
                </span>
                <span>{label}</span>
            </div>
            <div className="space-y-2.5">
                {Array.from({ length: rows }).map((_, i) => (
                    <div
                        key={i}
                        className="animate-pulse rounded-2xl border border-white/80 bg-white/80 p-3.5 dark:border-white/10 dark:bg-white/[0.04]"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <div className="h-3.5 w-1/3 rounded-full bg-slate-200 dark:bg-white/10" />
                            <div className="h-5 w-16 rounded-full bg-pastel-lavender dark:bg-brand-500/20" />
                        </div>
                        <div className="mt-2.5 h-3 w-4/5 rounded-full bg-slate-100 dark:bg-white/5" />
                        <div className="mt-1.5 h-3 w-2/3 rounded-full bg-slate-100 dark:bg-white/5" />
                    </div>
                ))}
            </div>
        </div>
    );
}
