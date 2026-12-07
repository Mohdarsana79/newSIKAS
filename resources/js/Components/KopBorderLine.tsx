import React from 'react';
import { cn } from '@/lib/utils';
import { KopBorderStyle } from '@/lib/kopBorder';

export interface KopBorderLineProps {
    border: KopBorderStyle;
    /**
     * 'paper' always renders crisp black lines on a white paper/PDF preview surface (even in dark mode).
     * 'adaptive' adapts stroke color to light/dark app themes (e.g. DocKopSuratHeader).
     */
    surface?: 'paper' | 'adaptive';
    className?: string;
}

export default function KopBorderLine({
    border,
    surface = 'paper',
    className,
}: KopBorderLineProps) {
    if (border === 'none') {
        return null;
    }

    const colorClass = surface === 'adaptive' ? 'border-slate-900 dark:border-white' : 'border-black';

    if (border === 'double') {
        return (
            <div className={cn('w-full', className)} aria-hidden="true">
                <div className={cn('w-full border-t-[3px]', colorClass)} />
                <div className={cn('mt-[2px] w-full border-t', colorClass)} />
            </div>
        );
    }

    return (
        <div className={cn('w-full', className)} aria-hidden="true">
            <div className={cn('w-full border-t-2', colorClass)} />
        </div>
    );
}
