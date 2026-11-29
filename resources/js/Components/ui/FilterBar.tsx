import BottomSheet from '@/Components/Mobile/BottomSheet';
import { TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { SlidersHorizontal } from 'lucide-react';
import { ReactNode, useState } from 'react';

/**
 * Wadah baris filter adaptif:
 * - Desktop: tampil inline seperti biasa.
 * - Mobile: bila `mobileSheetContent` disediakan, muncul tombol chip Filter yang
 *   membuka opsi filter di Draggable Bottom Sheet.
 */
export function FilterBar({
    children,
    end,
    mobileSheetContent,
    mobileSheetTitle = 'Filter Data',
    activeFilterCount = 0,
    className,
}: {
    children: ReactNode;
    end?: ReactNode;
    mobileSheetContent?: ReactNode;
    mobileSheetTitle?: string;
    activeFilterCount?: number;
    className?: string;
}) {
    const [sheetOpen, setSheetOpen] = useState(false);

    return (
        <>
            <div className={cn('flex flex-wrap items-center gap-2', className)}>
                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2 sm:min-w-[220px]">
                    {children}
                </div>
                <div className="flex items-center gap-2">
                    {mobileSheetContent && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setSheetOpen(true)}
                            className="relative inline-flex min-h-[40px] items-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3.5 py-2 text-[12px] font-bold text-slate-700 shadow-sm md:hidden dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <SlidersHorizontal className="h-3.5 w-3.5 text-emerald-600 dark:text-lime-300" />
                            <span>Filter</span>
                            {activeFilterCount > 0 && (
                                <span className="flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-emerald-600 px-1 text-[10px] font-extrabold text-white dark:bg-lime-400 dark:text-slate-950">
                                    {activeFilterCount}
                                </span>
                            )}
                        </motion.button>
                    )}
                    {end}
                </div>
            </div>

            {mobileSheetContent && (
                <BottomSheet
                    open={sheetOpen}
                    onClose={() => setSheetOpen(false)}
                    title={mobileSheetTitle}
                >
                    <div className="space-y-4">{mobileSheetContent}</div>
                </BottomSheet>
            )}
        </>
    );
}

export default FilterBar;
