import AnimatedNumber, { AnimatedNumberMode } from '@/Components/Mobile/AnimatedNumber';
import { EASE_SMOOTH, TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { Eye, EyeOff, TrendingDown, TrendingUp } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

const HIDE_BALANCE_KEY = 'sikas:mobile:hide-balance';

export interface MobileHeroMetric {
    label: string;
    value: string;
    tone?: 'light' | 'lime' | 'mint' | 'amber';
}

interface MobileHeroCardProps {
    label: string;
    amount: number;
    amountMode?: AnimatedNumberMode;
    badgeText?: string;
    badgePositive?: boolean;
    badgeSubtext?: string;
    topRightAction?: ReactNode;
    privacyToggle?: boolean;
    progress?: number;
    progressLeftLabel?: string;
    progressRightLabel?: string;
    metrics?: MobileHeroMetric[];
    footer?: ReactNode;
    variant?: 'finora' | 'emerald' | 'violet';
    className?: string;
}

const VARIANT_BG: Record<NonNullable<MobileHeroCardProps['variant']>, string> = {
    finora: 'sikas-mobile-hero',
    emerald: 'sikas-mobile-hero-emerald',
    violet: 'bg-gradient-to-br from-[#2E1B84] via-[#4527C9] to-[#0E7A5B] shadow-[0_20px_44px_-22px_rgba(69,39,201,0.65)]',
};

/**
 * Kartu Saldo / Anggaran Hero gaya Finora Fintech × SIKAS Full-Color:
 * gradien emerald-indigo gelap, kilau shimmer halus, animasi count-up,
 * tombol privasi mata (tersimpan di localStorage), dan progress bar serapan.
 */
export default function MobileHeroCard({
    label,
    amount,
    amountMode = 'currency',
    badgeText,
    badgePositive = true,
    badgeSubtext,
    topRightAction,
    privacyToggle = true,
    progress,
    progressLeftLabel,
    progressRightLabel,
    metrics,
    footer,
    variant = 'finora',
    className,
}: MobileHeroCardProps) {
    const [hidden, setHidden] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        try {
            return window.localStorage.getItem(HIDE_BALANCE_KEY) === '1';
        } catch {
            return false;
        }
    });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            window.localStorage.setItem(HIDE_BALANCE_KEY, hidden ? '1' : '0');
        } catch {
            // abaikan jika storage tidak tersedia
        }
    }, [hidden]);

    const clampedProgress = typeof progress === 'number' ? Math.min(100, Math.max(0, progress)) : null;

    return (
        <motion.section
            initial={{ opacity: 0, y: 14, scale: 0.985 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            transition={EASE_SMOOTH}
            className={cn(
                'sikas-shimmer-line relative overflow-hidden rounded-[26px] p-5 text-white',
                VARIANT_BG[variant],
                className,
            )}
        >
            {/* Dekorasi fintech mesh & kartu */}
            <div aria-hidden="true" className="pointer-events-none absolute -right-10 -top-12 h-40 w-40 rounded-full bg-emerald-400/25 blur-2xl" />
            <div aria-hidden="true" className="pointer-events-none absolute -bottom-14 -left-10 h-36 w-36 rounded-full bg-lime-300/20 blur-2xl" />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute right-4 top-4 h-16 w-24 rounded-2xl border border-white/10 bg-white/[0.04]"
            />

            {/* Header baris atas */}
            <div className="relative z-10 flex items-center justify-between gap-3">
                <span className="text-[12px] font-semibold tracking-wide text-emerald-100/90">
                    {label}
                </span>
                {topRightAction}
            </div>

            {/* Nilai utama + tombol privasi mata */}
            <div className="relative z-10 mt-1.5 flex items-center gap-2.5">
                <p className="min-w-0 truncate text-[26px] font-extrabold leading-tight tracking-tight text-white sm:text-[30px]">
                    <AnimatedNumber value={amount} mode={amountMode} hidden={hidden} />
                </p>
                {privacyToggle && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={() => setHidden((prev) => !prev)}
                        aria-label={hidden ? 'Tampilkan nominal' : 'Sembunyikan nominal'}
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/12 text-white/90 backdrop-blur-md transition hover:bg-white/20"
                    >
                        {hidden ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                    </motion.button>
                )}
            </div>

            {/* Badge tren / catatan */}
            {(badgeText || badgeSubtext) && (
                <div className="relative z-10 mt-2.5 flex flex-wrap items-center gap-2">
                    {badgeText && (
                        <span
                            className={cn(
                                'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-extrabold leading-none',
                                badgePositive
                                    ? 'bg-lime-300/95 text-slate-950 shadow-sm'
                                    : 'bg-rose-400/25 text-rose-100 ring-1 ring-rose-300/30',
                            )}
                        >
                            {badgePositive ? (
                                <TrendingUp className="h-3 w-3" />
                            ) : (
                                <TrendingDown className="h-3 w-3" />
                            )}
                            {badgeText}
                        </span>
                    )}
                    {badgeSubtext && (
                        <span className="text-[11.5px] font-medium text-emerald-100/85">
                            {badgeSubtext}
                        </span>
                    )}
                </div>
            )}

            {/* Progress bar ala layar Budget Finora */}
            {clampedProgress !== null && (
                <div className="relative z-10 mt-4 space-y-1.5">
                    <div className="h-2 w-full overflow-hidden rounded-full bg-white/18">
                        <motion.div
                            initial={{ scaleX: 0 }}
                            animate={{ scaleX: clampedProgress / 100 }}
                            transition={{ duration: 0.75, ease: [0.22, 1, 0.36, 1] }}
                            style={{ transformOrigin: 'left center' }}
                            className="h-full w-full rounded-full bg-gradient-to-r from-lime-300 via-emerald-300 to-white"
                        />
                    </div>
                    {(progressLeftLabel || progressRightLabel) && (
                        <div className="flex items-center justify-between gap-2 text-[11px] font-semibold text-emerald-100/90">
                            <span className="sikas-num truncate">{progressLeftLabel}</span>
                            <span className="sikas-num shrink-0 font-bold text-white">{progressRightLabel}</span>
                        </div>
                    )}
                </div>
            )}

            {/* Strip mini-metrik opsional */}
            {metrics && metrics.length > 0 && (
                <div className="relative z-10 mt-4 grid grid-cols-2 gap-2.5 border-t border-white/12 pt-3.5">
                    {metrics.map((m, idx) => (
                        <div key={idx} className="rounded-2xl bg-white/[0.08] px-3 py-2 backdrop-blur-sm">
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-emerald-100/80">
                                {m.label}
                            </p>
                            <p
                                className={cn(
                                    'sikas-num mt-0.5 truncate text-[13.5px] font-extrabold',
                                    m.tone === 'lime'
                                        ? 'text-lime-300'
                                        : m.tone === 'amber'
                                            ? 'text-amber-200'
                                            : 'text-white',
                                )}
                            >
                                {hidden ? 'Rp ••••••' : m.value}
                            </p>
                        </div>
                    ))}
                </div>
            )}

            {footer && <div className="relative z-10 mt-3.5">{footer}</div>}
        </motion.section>
    );
}
