import { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const BREAKPOINT_CLASSES = {
    sm: { mobile: 'sm:hidden', desktop: 'hidden sm:block' },
    md: { mobile: 'md:hidden', desktop: 'hidden md:block' },
    lg: { mobile: 'lg:hidden', desktop: 'hidden lg:block' },
} as const;

/**
 * Chrome tabel bento adaptif:
 * - Di desktop: menampilkan `<table>` di dalam `.bento-table-wrapper`.
 * - Di Android/mobile: apabila `mobileCards` disediakan, otomatis mengganti tabel
 *   menjadi daftar kartu mobile yang ramah sentuhan.
 */
export function DataTable({
    title,
    subtitle,
    icon,
    actions,
    children,
    mobileCards,
    mobileBreakpoint = 'md',
    footer,
    className,
    contentClassName,
}: {
    title?: ReactNode;
    subtitle?: ReactNode;
    icon?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    /** Tampilan kartu mobile pengganti tabel di layar kecil. */
    mobileCards?: ReactNode;
    mobileBreakpoint?: keyof typeof BREAKPOINT_CLASSES;
    footer?: ReactNode;
    className?: string;
    contentClassName?: string;
}) {
    const bp = BREAKPOINT_CLASSES[mobileBreakpoint];

    return (
        <section className={cn('sikas-card overflow-hidden', className)}>
            {(title || subtitle || icon || actions) && (
                <div className="flex flex-wrap items-center justify-between gap-2 px-4 pt-4 sm:px-5">
                    <div className="flex min-w-0 items-center gap-3">
                        {icon}
                        <div className="min-w-0">
                            {title && (
                                <h2 className="truncate text-[13.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {title}
                                </h2>
                            )}
                            {subtitle && (
                                <p className="truncate text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    {subtitle}
                                </p>
                            )}
                        </div>
                    </div>
                    {actions && (
                        <div className="flex flex-wrap items-center gap-2">{actions}</div>
                    )}
                </div>
            )}

            {mobileCards ? (
                <>
                    <div className={cn('mt-3 px-3 pb-3', bp.mobile)}>
                        {mobileCards}
                    </div>
                    <div className={cn('bento-table-wrapper mt-3 overflow-x-auto', bp.desktop, contentClassName)}>
                        {children}
                    </div>
                </>
            ) : (
                <div className={cn('bento-table-wrapper mt-3 overflow-x-auto', contentClassName)}>
                    {children}
                </div>
            )}

            {footer && (
                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3 sm:px-5 dark:border-white/5">
                    {footer}
                </div>
            )}
        </section>
    );
}

export default DataTable;
