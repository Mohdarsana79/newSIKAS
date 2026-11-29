import BottomSheet from '@/Components/Mobile/BottomSheet';
import IconTile from '@/Components/ui/IconTile';
import { useIsMobile } from '@/Hooks/useMobileViewport';
import { SPRING_SNAPPY, TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { AnimatePresence, motion } from 'framer-motion';
import { CalendarDays, Check, ChevronDown, ChevronLeft, ChevronRight, Loader2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

const DEFAULT_MONTHS = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const TAHAP_1_SET = new Set(['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni']);

interface ModernMonthSelectorProps {
    value: string;
    onChange: (month: string) => void;
    months?: string[];
    allowAll?: boolean;
    allLabel?: string;
    label?: string;
    sheetTitle?: string;
    loading?: boolean;
    disabled?: boolean;
    showStepButtons?: boolean;
    className?: string;
}

/**
 * Pemilih Bulan modern (Android & Desktop) pengganti native `<select>`:
 * - Desktop (>= md): Trigger pill elegan + tombol prev/next cepat + Popover Calendar Grid 3x4 (Tahap 1 & Tahap 2).
 * - Android (< md): Trigger touch-friendly + Draggable Bottom Sheet 3-kolom penuh warna.
 */
export default function ModernMonthSelector({
    value,
    onChange,
    months = DEFAULT_MONTHS,
    allowAll = false,
    allLabel = 'Semua Bulan',
    label,
    sheetTitle = 'Pilih Bulan',
    loading = false,
    disabled = false,
    showStepButtons = true,
    className,
}: ModernMonthSelectorProps) {
    const isMobile = useIsMobile();
    const [open, setOpen] = useState(false);
    const containerRef = useRef<HTMLDivElement>(null);

    const orderedOptions = useMemo(() => {
        const list = allowAll ? ['Semua', ...months] : months;
        return list;
    }, [allowAll, months]);

    const currentIdx = orderedOptions.indexOf(value);
    const isAll = value === 'Semua';
    const isTahap1 = !isAll && TAHAP_1_SET.has(value);

    const tahap1Months = useMemo(() => months.filter((m) => TAHAP_1_SET.has(m)), [months]);
    const tahap2Months = useMemo(() => months.filter((m) => !TAHAP_1_SET.has(m)), [months]);

    useEffect(() => {
        if (!open || isMobile) return;

        const handleOutside = (e: MouseEvent) => {
            if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
                setOpen(false);
            }
        };
        const handleEsc = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setOpen(false);
        };

        document.addEventListener('mousedown', handleOutside);
        document.addEventListener('keydown', handleEsc);
        return () => {
            document.removeEventListener('mousedown', handleOutside);
            document.removeEventListener('keydown', handleEsc);
        };
    }, [open, isMobile]);

    const handleSelect = (month: string) => {
        if (disabled || loading) return;
        onChange(month);
        setOpen(false);
    };

    const handleStep = (delta: -1 | 1) => {
        if (disabled || loading || orderedOptions.length === 0) return;
        const nextIdx =
            currentIdx < 0
                ? 0
                : (currentIdx + delta + orderedOptions.length) % orderedOptions.length;
        onChange(orderedOptions[nextIdx]);
    };

    const renderMonthGrid = () => (
        <div className="space-y-4">
            {allowAll && (
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => handleSelect('Semua')}
                    className={cn(
                        'flex min-h-[42px] w-full items-center justify-between rounded-2xl px-4 py-2.5 text-[12.5px] font-extrabold transition',
                        isAll
                            ? 'bg-gradient-to-r from-emerald-800 to-emerald-600 text-white shadow-md dark:from-lime-400 dark:to-emerald-400 dark:text-slate-950'
                            : 'border border-slate-200/80 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200',
                    )}
                >
                    <span>{allLabel}</span>
                    {isAll && <Check className="h-4 w-4" />}
                </motion.button>
            )}

            {tahap1Months.length > 0 && (
                <div className="space-y-2">
                    <div className="flex items-center justify-between px-0.5">
                        <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">
                            Tahap 1 • Jan – Jun
                        </span>
                        <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                    </div>
                    <div className="grid grid-cols-3 gap-2">
                        {tahap1Months.map((m) => {
                            const active = value === m;
                            return (
                                <motion.button
                                    key={m}
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={() => handleSelect(m)}
                                    className={cn(
                                        'flex min-h-[42px] items-center justify-center gap-1 rounded-2xl px-2.5 py-2 text-[12px] font-extrabold transition',
                                        active
                                            ? 'bg-gradient-to-r from-emerald-800 to-emerald-600 text-white shadow-md dark:from-lime-400 dark:to-emerald-400 dark:text-slate-950'
                                            : 'border border-slate-200/80 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50/70 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200 dark:hover:border-lime-400/40 dark:hover:bg-white/10',
                                    )}
                                >
                                    <span className="truncate">{m}</span>
                                </motion.button>
                            );
                        })}
                    </div>
                </div>
            )}

            {tahap2Months.length > 0 && (
                <div className="space-y-2">
                    <div className="flex items-center justify-between px-0.5">
                        <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-brand-600 dark:text-brand-300">
                            Tahap 2 • Jul – Des
                        </span>
                        <span className="h-1.5 w-1.5 rounded-full bg-brand-500" />
                    </div>
                    <div className="grid grid-cols-3 gap-2">
                        {tahap2Months.map((m) => {
                            const active = value === m;
                            return (
                                <motion.button
                                    key={m}
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={() => handleSelect(m)}
                                    className={cn(
                                        'flex min-h-[42px] items-center justify-center gap-1 rounded-2xl px-2.5 py-2 text-[12px] font-extrabold transition',
                                        active
                                            ? 'bg-gradient-to-r from-brand-600 to-sky-600 text-white shadow-md dark:from-lime-400 dark:to-sky-400 dark:text-slate-950'
                                            : 'border border-slate-200/80 bg-white text-slate-700 hover:border-brand-300 hover:bg-pastel-lavender/60 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200 dark:hover:border-brand-400/40 dark:hover:bg-white/10',
                                    )}
                                >
                                    <span className="truncate">{m}</span>
                                </motion.button>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );

    return (
        <div ref={containerRef} className={cn('relative inline-flex flex-wrap items-center gap-2', className)}>
            {label && (
                <span className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                    {label}
                </span>
            )}

            <div className="inline-flex items-center gap-1 rounded-2xl border border-slate-200/90 bg-white p-1 shadow-sm dark:border-white/10 dark:bg-[#15131F]">
                {showStepButtons && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={disabled || loading}
                        onClick={() => handleStep(-1)}
                        aria-label="Bulan sebelumnya"
                        className="flex h-9 w-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </motion.button>
                )}

                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    disabled={disabled}
                    onClick={() => setOpen((prev) => !prev)}
                    aria-haspopup="dialog"
                    aria-expanded={open}
                    className="flex min-h-[38px] min-w-[155px] items-center justify-between gap-2.5 rounded-xl px-2.5 py-1.5 text-left transition hover:bg-slate-50 disabled:opacity-50 dark:hover:bg-white/[0.05]"
                >
                    <div className="flex min-w-0 items-center gap-2">
                        <span
                            className={cn(
                                'flex h-7 w-7 shrink-0 items-center justify-center rounded-lg',
                                isAll
                                    ? 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                    : isTahap1
                                        ? 'bg-pastel-mint text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                        : 'bg-pastel-lavender text-brand-600 dark:bg-brand-500/15 dark:text-brand-300',
                            )}
                        >
                            {loading ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                                <CalendarDays className="h-3.5 w-3.5" />
                            )}
                        </span>
                        <div className="min-w-0">
                            <p className="truncate text-[12.5px] font-extrabold leading-tight text-slate-900 dark:text-white">
                                {isAll ? allLabel : value}
                            </p>
                            {!isAll && (
                                <p className="text-[9.5px] font-bold leading-none text-slate-400 dark:text-slate-500">
                                    {isTahap1 ? 'Tahap 1' : 'Tahap 2'}
                                </p>
                            )}
                        </div>
                    </div>

                    <ChevronDown
                        className={cn(
                            'h-4 w-4 shrink-0 text-slate-400 transition-transform duration-200',
                            open && 'rotate-180 text-emerald-600 dark:text-lime-300',
                        )}
                    />
                </motion.button>

                {showStepButtons && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={disabled || loading}
                        onClick={() => handleStep(1)}
                        aria-label="Bulan berikutnya"
                        className="flex h-9 w-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </motion.button>
                )}
            </div>

            {/* Desktop Popover Calendar Grid (>= md) */}
            {!isMobile && (
                <AnimatePresence>
                    {open && (
                        <motion.div
                            initial={{ opacity: 0, y: 8, scale: 0.97 }}
                            animate={{ opacity: 1, y: 0, scale: 1 }}
                            exit={{ opacity: 0, y: 6, scale: 0.97 }}
                            transition={SPRING_SNAPPY}
                            className="absolute left-0 top-full z-50 mt-2 w-[330px] rounded-[24px] border border-slate-200/80 bg-white/95 p-4 shadow-float backdrop-blur-xl dark:border-white/10 dark:bg-[#15131F]/95"
                        >
                            {renderMonthGrid()}
                        </motion.div>
                    )}
                </AnimatePresence>
            )}

            {/* Android Bottom Sheet Month Picker (< md) */}
            {isMobile && (
                <BottomSheet
                    open={open}
                    onClose={() => setOpen(false)}
                    title={sheetTitle}
                    subtitle="Ketuk bulan yang ingin ditampilkan"
                    icon={
                        <IconTile tone="mint" size="md">
                            <CalendarDays />
                        </IconTile>
                    }
                >
                    {renderMonthGrid()}
                </BottomSheet>
            )}
        </div>
    );
}
