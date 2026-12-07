import React from 'react';
import { Check } from 'lucide-react';
import StatusBadge from '@/Components/ui/StatusBadge';
import { cn } from '@/lib/utils';
import { KOP_BORDER_OPTIONS, KopBorderStyle } from '@/lib/kopBorder';

export interface KopBorderSelectorProps {
    value: KopBorderStyle;
    onChange: (value: KopBorderStyle) => void;
    name?: string;
    variant?: 'full' | 'compact';
    disabled?: boolean;
}

function BorderMiniPreview({ style, compact = false }: { style: KopBorderStyle; compact?: boolean }) {
    if (style === 'double') {
        return (
            <div
                className={cn(
                    'rounded-xl border border-slate-200/70 bg-slate-50 px-3 py-2 dark:border-white/10 dark:bg-white/[0.03]',
                    compact ? 'mt-2' : 'mt-2.5',
                )}
            >
                <div className="w-full border-t-[2.5px] border-black dark:border-white/80" />
                <div className="mt-[2px] w-full border-t-[1px] border-black dark:border-white/80" />
            </div>
        );
    }

    if (style === 'single') {
        return (
            <div
                className={cn(
                    'rounded-xl border border-slate-200/70 bg-slate-50 px-3 dark:border-white/10 dark:bg-white/[0.03]',
                    compact ? 'mt-2 py-2.5' : 'mt-2.5 py-2',
                )}
            >
                <div className="w-full border-t-[2px] border-black dark:border-white/80" />
            </div>
        );
    }

    return (
        <div
            className={cn(
                'rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center dark:border-white/10 dark:bg-white/[0.03]',
                compact ? 'mt-2 px-2 py-1' : 'mt-2.5 px-3 py-1.5',
            )}
        >
            <span className={cn('font-medium italic text-slate-400 dark:text-slate-500', compact ? 'text-[9.5px]' : 'text-[10.5px]')}>
                {compact ? 'Polos' : 'Tidak ada garis pembatas'}
            </span>
        </div>
    );
}

export default function KopBorderSelector({
    value,
    onChange,
    name = 'kop_border',
    variant = 'full',
    disabled = false,
}: KopBorderSelectorProps) {
    const isCompact = variant === 'compact';

    return (
        <div className={isCompact ? 'grid grid-cols-3 gap-2' : 'space-y-2.5'}>
            {KOP_BORDER_OPTIONS.map((option) => {
                const isSelected = value === option.value;
                return (
                    <label
                        key={option.value}
                        className={cn(
                            'rounded-2xl border-2 transition-all',
                            isCompact ? 'flex flex-col justify-between p-2.5' : 'flex items-start gap-3 p-3.5',
                            disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer',
                            isSelected
                                ? 'border-lime-400 bg-lime-200/35 shadow-sm dark:border-lime-400/70 dark:bg-lime-400/10'
                                : 'border-slate-200/90 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20',
                        )}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={isSelected}
                            disabled={disabled}
                            onChange={() => onChange(option.value)}
                            className="sr-only"
                        />

                        {isCompact ? (
                            <>
                                <div className="flex items-center justify-between gap-1.5">
                                    <span className="truncate text-[11px] font-extrabold text-slate-900 dark:text-white">
                                        {option.shortTitle}
                                    </span>
                                    <span
                                        className={cn(
                                            'flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition',
                                            isSelected
                                                ? 'border-lime-500 bg-lime-400 text-slate-950'
                                                : 'border-slate-300 bg-white dark:border-white/20 dark:bg-white/5',
                                        )}
                                    >
                                        {isSelected && <Check className="h-2.5 w-2.5 stroke-[3]" />}
                                    </span>
                                </div>
                                <BorderMiniPreview style={option.value} compact />
                            </>
                        ) : (
                            <>
                                <span
                                    className={cn(
                                        'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border transition',
                                        isSelected
                                            ? 'border-lime-500 bg-lime-400 text-slate-950'
                                            : 'border-slate-300 bg-white dark:border-white/20 dark:bg-white/5',
                                    )}
                                >
                                    {isSelected && <Check className="h-3 w-3 stroke-[3]" />}
                                </span>

                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                            {option.title}
                                        </span>
                                        <StatusBadge tone={option.badgeTone} dot={false} className="text-[8.5px]">
                                            {option.badgeLabel}
                                        </StatusBadge>
                                    </div>
                                    <p className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {option.description}
                                    </p>
                                    <BorderMiniPreview style={option.value} />
                                </div>
                            </>
                        )}
                    </label>
                );
            })}
        </div>
    );
}
