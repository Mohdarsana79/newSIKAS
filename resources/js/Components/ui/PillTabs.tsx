import { SPRING_SNAPPY } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { ReactNode, useId } from 'react';

export type PillTabItem = {
    key: string;
    label: ReactNode;
    badge?: ReactNode;
};

/**
 * Baris tab berbentuk pil dengan indikator aktif meluncur (Framer Motion layoutId).
 * Mendukung 3 gaya:
 * - `solid`: kapsul gelap/putih standar desktop
 * - `soft`: kapsul lime lembut
 * - `segmented`: kapsul penuh bergaya Finora (`Week | Month | Year`) ideal untuk Android
 */
export function PillTabs({
    items,
    value,
    onChange,
    variant = 'solid',
    className,
    ariaLabel = 'Tab navigasi',
    fullWidth = false,
}: {
    items: PillTabItem[];
    value: string;
    onChange?: (key: string) => void;
    variant?: 'solid' | 'soft' | 'segmented';
    className?: string;
    ariaLabel?: string;
    fullWidth?: boolean;
}) {
    const groupId = useId();
    const isSegmented = variant === 'segmented';

    return (
        <div
            role="tablist"
            aria-label={ariaLabel}
            className={cn(
                'flex items-center gap-1 overflow-x-auto no-scrollbar',
                isSegmented
                    ? 'rounded-full bg-slate-100/90 p-1 dark:bg-white/[0.06]'
                    : 'p-0.5',
                fullWidth && 'w-full',
                className,
            )}
        >
            {items.map((item) => {
                const active = item.key === value;

                return (
                    <button
                        key={item.key}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => onChange?.(item.key)}
                        className={cn(
                            'relative flex shrink-0 items-center justify-center gap-1.5 text-[11.5px] font-bold transition-colors duration-200 active:scale-[0.97]',
                            isSegmented ? 'min-h-[38px] rounded-full px-4 py-1.5' : 'rounded-xl px-3.5 py-2 text-[11px]',
                            fullWidth && 'flex-1',
                            active
                                ? isSegmented
                                    ? 'text-white dark:text-slate-950'
                                    : variant === 'solid'
                                        ? 'text-white dark:text-slate-900'
                                        : 'text-slate-900 dark:text-lime-300'
                                : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white',
                        )}
                    >
                        {active && (
                            <motion.span
                                layoutId={`pill-tab-${groupId}`}
                                transition={SPRING_SNAPPY}
                                className={cn(
                                    'absolute inset-0',
                                    isSegmented
                                        ? 'rounded-full bg-gradient-to-r from-emerald-800 to-emerald-600 shadow-sm dark:from-lime-300 dark:to-emerald-300'
                                        : variant === 'solid'
                                            ? 'rounded-xl bg-slate-900 shadow-pill dark:bg-white'
                                            : 'rounded-xl bg-lime-200 ring-1 ring-lime-300/70 dark:bg-lime-400/15 dark:ring-lime-400/25',
                                )}
                            />
                        )}
                        <span className="relative z-10 flex items-center gap-1.5">
                            {active && variant === 'solid' && (
                                <span className="h-1.5 w-1.5 rounded-full bg-lime-300" />
                            )}
                            {item.label}
                            {item.badge}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

export default PillTabs;
