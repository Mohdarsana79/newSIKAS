import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import { mobileListContainerVariants, mobileListItemVariants, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { ChevronRight } from 'lucide-react';
import { ReactNode } from 'react';

interface MobileCardListProps {
    children: ReactNode;
    className?: string;
}

/** Wadah daftar kartu mobile dengan animasi staggered masuk. */
export function MobileCardList({ children, className }: MobileCardListProps) {
    return (
        <motion.div
            variants={mobileListContainerVariants}
            initial="hidden"
            animate="visible"
            className={cn('space-y-2.5', className)}
        >
            {children}
        </motion.div>
    );
}

interface MobileListGroupProps {
    title: string;
    rightLabel?: ReactNode;
    children: ReactNode;
    className?: string;
}

/** Kelompok daftar ala layar Transactions Finora (mis. "Hari Ini", "Kemarin", "12 Okt 2026"). */
export function MobileListGroup({ title, rightLabel, children, className }: MobileListGroupProps) {
    return (
        <div className={cn('space-y-2', className)}>
            <div className="flex items-center justify-between px-1">
                <h3 className="text-[11.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                    {title}
                </h3>
                {rightLabel && (
                    <span className="text-[11px] font-bold text-emerald-700 dark:text-lime-300">
                        {rightLabel}
                    </span>
                )}
            </div>
            <MobileCardList>{children}</MobileCardList>
        </div>
    );
}

export interface MobileListItemProps {
    icon?: ReactNode;
    tone?: IconTileTone;
    title: ReactNode;
    subtitle?: ReactNode;
    badge?: ReactNode;
    amount?: ReactNode;
    amountTone?: 'default' | 'positive' | 'negative' | 'muted';
    meta?: ReactNode;
    progress?: number;
    progressTone?: IconTileTone;
    onClick?: () => void;
    showChevron?: boolean;
    /** Indeks untuk membatasi animasi stagger agar daftar panjang tetap 60fps. */
    index?: number;
    className?: string;
    footer?: ReactNode;
    leadingSlot?: ReactNode;
}

const AMOUNT_TONE_CLASS: Record<NonNullable<MobileListItemProps['amountTone']>, string> = {
    default: 'text-slate-900 dark:text-white',
    positive: 'text-emerald-600 dark:text-emerald-400',
    negative: 'text-rose-600 dark:text-rose-400',
    muted: 'text-slate-500 dark:text-slate-400',
};

const PROGRESS_TONE_CLASS: Record<string, string> = {
    mint: 'from-emerald-500 to-teal-400',
    lime: 'from-lime-500 to-emerald-400',
    violet: 'from-brand-500 to-indigo-400',
    sky: 'from-sky-500 to-cyan-400',
    amber: 'from-amber-500 to-orange-400',
    peach: 'from-peach to-amber-400',
    rose: 'from-rose-500 to-pink-400',
    slate: 'from-slate-500 to-slate-400',
    ink: 'from-slate-800 to-slate-600',
};

/**
 * Item kartu transaksi/data bergaya Finora:
 * ikon squircle berwarna, judul & subjudul jelas, nominal tabular rata kanan,
 * tap feedback spring, dan opsional progress bar.
 */
export function MobileListItem({
    icon,
    tone = 'mint',
    title,
    subtitle,
    badge,
    amount,
    amountTone = 'default',
    meta,
    progress,
    progressTone = 'mint',
    onClick,
    showChevron = false,
    index = 0,
    className,
    footer,
    leadingSlot,
}: MobileListItemProps) {
    const animateItem = index < 12;
    const Wrapper = onClick ? motion.button : motion.div;

    return (
        <Wrapper
            {...(onClick ? { type: 'button' as const, onClick } : {})}
            variants={animateItem ? mobileListItemVariants : undefined}
            whileTap={onClick ? TAP_CARD : undefined}
            className={cn(
                'sikas-mobile-card flex w-full flex-col gap-2.5 p-3.5 text-left transition-colors',
                onClick && 'cursor-pointer active:bg-slate-50/90 dark:active:bg-white/[0.04]',
                className,
            )}
        >
            <div className="flex w-full items-center gap-3">
                {leadingSlot}

                {icon && (
                    <IconTile tone={tone} size="lg" className="h-11 w-11 shrink-0 rounded-2xl">
                        {icon}
                    </IconTile>
                )}

                <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5">
                        <p className="truncate text-[13.5px] font-bold leading-snug text-slate-900 dark:text-white">
                            {title}
                        </p>
                    </div>
                    {subtitle && (
                        <p className="mt-0.5 truncate text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                            {subtitle}
                        </p>
                    )}
                    {badge && <div className="mt-1.5 flex flex-wrap items-center gap-1.5">{badge}</div>}
                </div>

                {(amount || meta || showChevron) && (
                    <div className="flex shrink-0 items-center gap-1.5">
                        <div className="text-right">
                            {amount && (
                                <p className={cn('sikas-num text-[13.5px] font-extrabold leading-snug', AMOUNT_TONE_CLASS[amountTone])}>
                                    {amount}
                                </p>
                            )}
                            {meta && (
                                <p className="sikas-num mt-0.5 text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                                    {meta}
                                </p>
                            )}
                        </div>
                        {showChevron && (
                            <ChevronRight className="h-4 w-4 text-slate-300 dark:text-slate-600" />
                        )}
                    </div>
                )}
            </div>

            {typeof progress === 'number' && (
                <div className="flex items-center gap-2.5 pl-1">
                    <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                        <div
                            className={cn(
                                'h-full rounded-full bg-gradient-to-r transition-all duration-500',
                                PROGRESS_TONE_CLASS[progressTone] ?? PROGRESS_TONE_CLASS.mint,
                            )}
                            style={{ width: `${Math.min(100, Math.max(0, progress))}%` }}
                        />
                    </div>
                    <span className="sikas-num text-[10.5px] font-extrabold text-slate-500 dark:text-slate-400">
                        {Math.round(progress)}%
                    </span>
                </div>
            )}

            {footer && (
                <div className="border-t border-slate-100 pt-2.5 dark:border-white/6">
                    {footer}
                </div>
            )}
        </Wrapper>
    );
}

/** Skeleton loading lembut untuk daftar kartu mobile. */
export function MobileCardSkeleton({ count = 4 }: { count?: number }) {
    return (
        <div className="space-y-2.5">
            {Array.from({ length: count }).map((_, i) => (
                <div
                    key={i}
                    className="sikas-mobile-card flex items-center gap-3 p-3.5 animate-pulse"
                >
                    <div className="h-11 w-11 shrink-0 rounded-2xl bg-slate-200/80 dark:bg-white/10" />
                    <div className="min-w-0 flex-1 space-y-2">
                        <div className="h-3.5 w-3/5 rounded-full bg-slate-200/80 dark:bg-white/10" />
                        <div className="h-2.5 w-2/5 rounded-full bg-slate-100 dark:bg-white/5" />
                    </div>
                    <div className="space-y-2 text-right">
                        <div className="ml-auto h-3.5 w-16 rounded-full bg-slate-200/80 dark:bg-white/10" />
                        <div className="ml-auto h-2.5 w-10 rounded-full bg-slate-100 dark:bg-white/5" />
                    </div>
                </div>
            ))}
        </div>
    );
}

export default MobileCardList;
