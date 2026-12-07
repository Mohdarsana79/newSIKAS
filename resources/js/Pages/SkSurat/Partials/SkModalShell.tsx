import Modal from '@/Components/Modal';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import { cn } from '@/lib/utils';
import { X } from 'lucide-react';
import { FormEventHandler, PropsWithChildren, ReactNode } from 'react';

export const SK_LABEL_CLASS =
    'mb-1.5 block text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500';

export const SK_TEXTAREA_CLASS =
    'sikas-scroll w-full resize-y rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-semibold leading-relaxed text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export interface SkModalStatItem {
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

const STAT_ACCENTS: Record<NonNullable<SkModalStatItem['accent']>, string> = {
    white: 'text-white',
    lime: 'text-lime-300',
    amber: 'text-amber-300',
    rose: 'text-rose-300',
    sky: 'text-sky-300',
};

export interface SkModalShellProps extends PropsWithChildren {
    show: boolean;
    onClose: () => void;
    size?: 'workspace' | 'fullscreen' | 'compact';
    maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl' | 'full';
    tone?: 'violet' | 'sky' | 'mint' | 'rose' | 'amber';
    icon: ReactNode;
    title: ReactNode;
    subtitle?: ReactNode;
    badge?: ReactNode;
    headerStats?: SkModalStatItem[];
    headerActions?: ReactNode;
    disabledClose?: boolean;
    footer?: ReactNode;
    asForm?: boolean;
    onSubmit?: FormEventHandler;
    bodyClassName?: string;
}

/**
 * Shared Neo-Bento shell for SK & Surat modals.
 * Uses `h-screen max-h-none` in fullscreen mode so `zoom: 0.8` (app.css) never caps modal height at 80%.
 */
export function SkModalShell({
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
    headerActions,
    disabledClose = false,
    footer,
    asForm = false,
    onSubmit,
    bodyClassName,
    children,
}: SkModalShellProps) {
    const isFullscreen = size === 'fullscreen' || maxWidth === 'full';
    const isWorkspace = size === 'workspace' || isFullscreen;
    const resolvedMaxWidth = isFullscreen ? 'full' : (maxWidth ?? (size === 'compact' ? 'md' : '2xl'));
    const hero = HERO_THEMES[tone];
    const iconTone: IconTileTone = isWorkspace && tone !== 'rose' ? 'lime' : tone;

    const innerContent = (
        <>
            {/* Inset Dark Neo-Bento Hero Header Card */}
            <div className={cn('flex-none', isWorkspace ? 'px-4 pt-2.5 md:px-5 md:pt-3.5' : 'px-4 pt-2.5 md:px-5 md:pt-4')}>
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
                                        <h3
                                            className={cn(
                                                'font-black tracking-tight text-white',
                                                isWorkspace ? 'text-[15px] md:text-[16.5px]' : 'text-[15px]',
                                            )}
                                        >
                                            {title}
                                        </h3>
                                        {badge}
                                    </div>
                                    {subtitle && (
                                        <p className={cn('mt-0.5 line-clamp-1 text-[11.5px] leading-snug', hero.subtext)}>
                                            {subtitle}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2 lg:shrink-0">
                                {headerStats && headerStats.length > 0 && (
                                    <div
                                        className={cn(
                                            'grid gap-2',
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
                                {headerActions}
                            </div>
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
                <div className="relative flex flex-none flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-white/95 px-4 py-3 pb-safe md:px-5 md:py-3 dark:border-white/10 dark:bg-[#15131F]">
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
            panelClassName={isFullscreen ? 'overflow-hidden' : isWorkspace ? 'md:overflow-hidden' : undefined}
        >
            <div
                className={cn(
                    'relative flex flex-col overflow-hidden bg-white dark:bg-[#15131F]',
                    isFullscreen
                        ? 'h-screen max-h-none w-full rounded-none'
                        : size === 'workspace'
                          ? 'max-h-[92dvh] md:rounded-[26px]'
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
