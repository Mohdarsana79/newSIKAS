import BottomSheet from '@/Components/Mobile/BottomSheet';
import { TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { ReactNode } from 'react';

export interface MobileActionDetailRow {
    label: string;
    value: ReactNode;
    fullWidth?: boolean;
}

export interface MobileSheetAction {
    id: string;
    label: string;
    icon?: ReactNode;
    onClick: () => void;
    tone?: 'primary' | 'secondary' | 'danger' | 'amber' | 'sky';
    disabled?: boolean;
}

interface MobileActionSheetProps {
    open: boolean;
    onClose: () => void;
    title: ReactNode;
    subtitle?: ReactNode;
    icon?: ReactNode;
    heroAmount?: ReactNode;
    heroBadge?: ReactNode;
    details?: MobileActionDetailRow[];
    actions: MobileSheetAction[];
    extraContent?: ReactNode;
}

const ACTION_TONE: Record<NonNullable<MobileSheetAction['tone']>, string> = {
    primary: 'bg-gradient-to-r from-emerald-700 to-emerald-500 text-white shadow-sm',
    secondary: 'bg-slate-100 text-slate-800 dark:bg-white/10 dark:text-slate-100',
    danger: 'bg-rose-50 text-rose-600 ring-1 ring-rose-200/80 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/25',
    amber: 'bg-amber-50 text-amber-700 ring-1 ring-amber-200/80 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/25',
    sky: 'bg-sky-50 text-sky-700 ring-1 ring-sky-200/80 dark:bg-sky-500/15 dark:text-sky-300 dark:ring-sky-500/25',
};

/**
 * Sheet standar untuk menampilkan detail kartu mobile + tombol aksi CRUD ramah ibu jari.
 */
export default function MobileActionSheet({
    open,
    onClose,
    title,
    subtitle,
    icon,
    heroAmount,
    heroBadge,
    details,
    actions,
    extraContent,
}: MobileActionSheetProps) {
    return (
        <BottomSheet open={open} onClose={onClose} title={title} subtitle={subtitle} icon={icon}>
            <div className="space-y-4">
                {(heroAmount || heroBadge) && (
                    <div className="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3.5 dark:bg-white/[0.04]">
                        <div>
                            <p className="text-[10.5px] font-bold uppercase tracking-wider text-slate-400">
                                Nominal / Nilai
                            </p>
                            <p className="sikas-num mt-0.5 text-[20px] font-extrabold text-slate-900 dark:text-white">
                                {heroAmount}
                            </p>
                        </div>
                        {heroBadge}
                    </div>
                )}

                {details && details.length > 0 && (
                    <div className="grid grid-cols-2 gap-2.5">
                        {details.map((row, idx) => (
                            <div
                                key={idx}
                                className={cn(
                                    'rounded-2xl border border-slate-100 bg-white px-3.5 py-2.5 dark:border-white/8 dark:bg-white/[0.02]',
                                    row.fullWidth && 'col-span-2',
                                )}
                            >
                                <p className="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    {row.label}
                                </p>
                                <div className="mt-0.5 text-[12.5px] font-bold text-slate-800 dark:text-slate-100">
                                    {row.value}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {extraContent}

                {actions.length > 0 && (
                    <div className="grid grid-cols-1 gap-2 pt-1">
                        {actions.map((action) => (
                            <motion.button
                                key={action.id}
                                type="button"
                                disabled={action.disabled}
                                whileTap={action.disabled ? undefined : TAP_BUTTON}
                                onClick={() => {
                                    onClose();
                                    action.onClick();
                                }}
                                className={cn(
                                    'flex min-h-[46px] w-full items-center justify-center gap-2 rounded-2xl px-4 py-3 text-[13.5px] font-extrabold transition disabled:opacity-50',
                                    ACTION_TONE[action.tone ?? 'secondary'],
                                )}
                            >
                                {action.icon}
                                <span>{action.label}</span>
                            </motion.button>
                        ))}
                    </div>
                )}
            </div>
        </BottomSheet>
    );
}
