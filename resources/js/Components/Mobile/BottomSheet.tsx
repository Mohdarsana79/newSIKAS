import { SPRING_SHEET } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { AnimatePresence, motion, PanInfo } from 'framer-motion';
import { X } from 'lucide-react';
import { ReactNode, useEffect } from 'react';
import { createPortal } from 'react-dom';

export interface BottomSheetProps {
    open: boolean;
    onClose: () => void;
    title?: ReactNode;
    subtitle?: ReactNode;
    icon?: ReactNode;
    headerExtra?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
    /** Tinggi maksimum sheet: auto, half (58dvh), tall (86dvh), full (94dvh) */
    height?: 'auto' | 'half' | 'tall' | 'full';
    draggable?: boolean;
    showCloseButton?: boolean;
    className?: string;
    bodyClassName?: string;
    zIndexClass?: string;
}

const HEIGHT_CLASSES: Record<NonNullable<BottomSheetProps['height']>, string> = {
    auto: 'max-h-[88dvh]',
    half: 'max-h-[60dvh]',
    tall: 'h-[86dvh] max-h-[90dvh]',
    full: 'h-[94dvh] max-h-[96dvh]',
};

/**
 * Draggable Bottom Sheet khas Android modern (Framer Motion spring).
 * Dapat ditarik ke bawah untuk menutup, mendukung Escape & body scroll lock.
 */
export default function BottomSheet({
    open,
    onClose,
    title,
    subtitle,
    icon,
    headerExtra,
    footer,
    children,
    height = 'auto',
    draggable = true,
    showCloseButton = true,
    className,
    bodyClassName,
    zIndexClass = 'z-[70]',
}: BottomSheetProps) {
    useEffect(() => {
        if (!open) return;

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
        };

        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, onClose]);

    const handleDragEnd = (_: MouseEvent | TouchEvent | PointerEvent, info: PanInfo) => {
        if (info.offset.y > 105 || info.velocity.y > 500) {
            onClose();
        }
    };

    if (typeof document === 'undefined') return null;

    return createPortal(
        <AnimatePresence>
            {open && (
                <div
                    className={cn('fixed inset-0 flex items-end justify-center sm:items-center sm:p-4', zIndexClass)}
                    role="dialog"
                    aria-modal="true"
                >
                    {/* Backdrop */}
                    <motion.div
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.2 }}
                        onClick={onClose}
                        className="fixed inset-0 bg-slate-950/55 backdrop-blur-sm"
                    />

                    {/* Sheet Panel */}
                    <motion.div
                        initial={{ y: '100%', opacity: 0.7 }}
                        animate={{ y: 0, opacity: 1 }}
                        exit={{ y: '100%', opacity: 0.6 }}
                        transition={SPRING_SHEET}
                        drag={draggable ? 'y' : false}
                        dragConstraints={{ top: 0, bottom: 0 }}
                        dragElastic={{ top: 0.04, bottom: 0.45 }}
                        onDragEnd={draggable ? handleDragEnd : undefined}
                        className={cn(
                            'relative z-10 flex w-full flex-col overflow-hidden rounded-t-[30px] border border-white/80 bg-white shadow-[0_-18px_50px_-14px_rgba(15,23,42,0.45)] sm:max-w-lg sm:rounded-[30px] dark:border-white/10 dark:bg-[#15131F]',
                            HEIGHT_CLASSES[height],
                            className,
                        )}
                    >
                        {/* Drag Handle */}
                        {draggable && (
                            <div className="flex shrink-0 cursor-grab justify-center pt-3 pb-1.5 active:cursor-grabbing">
                                <span className="h-1.5 w-11 rounded-full bg-slate-200 dark:bg-white/15" />
                            </div>
                        )}

                        {/* Header */}
                        {(title || subtitle || icon || showCloseButton || headerExtra) && (
                            <div className="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-5 pb-3.5 pt-2 dark:border-white/8">
                                <div className="flex min-w-0 items-center gap-3">
                                    {icon}
                                    <div className="min-w-0">
                                        {title && (
                                            <h3 className="truncate text-[16px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                                {title}
                                            </h3>
                                        )}
                                        {subtitle && (
                                            <p className="truncate text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                                                {subtitle}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    {headerExtra}
                                    {showCloseButton && (
                                        <button
                                            type="button"
                                            onClick={onClose}
                                            aria-label="Tutup panel"
                                            className="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition active:scale-90 hover:bg-slate-200 dark:bg-white/10 dark:text-slate-300"
                                        >
                                            <X className="h-[18px] w-[18px]" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Scrollable Content */}
                        <div
                            className={cn(
                                'sikas-scroll flex-1 overflow-y-auto overscroll-contain px-5 py-4',
                                !footer && 'pb-safe',
                                bodyClassName,
                            )}
                            onPointerDown={(e) => e.stopPropagation()}
                        >
                            {children}
                        </div>

                        {/* Sticky Footer */}
                        {footer && (
                            <div className="shrink-0 border-t border-slate-100 bg-white/95 px-5 pt-3 pb-safe backdrop-blur-md dark:border-white/8 dark:bg-[#15131F]/95">
                                {footer}
                            </div>
                        )}
                    </motion.div>
                </div>
            )}
        </AnimatePresence>,
        document.body,
    );
}
