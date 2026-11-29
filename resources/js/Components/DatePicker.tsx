import { format } from 'date-fns';
import { Calendar as CalendarIcon, X } from 'lucide-react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import type { Matcher } from 'react-day-picker';
import { Calendar } from '@/Components/ui/calendar';
import { getEffectiveZoom, useModalPortalHost } from '@/Components/Rkas/modalSelectPortal';
import { cn } from '@/lib/utils';
import { id } from 'date-fns/locale';

const POPOVER_GAP = 6;
const VIEWPORT_PADDING = 12;
const DEFAULT_START_MONTH = new Date(1900, 0);
const DEFAULT_END_MONTH = new Date(new Date().getFullYear() + 10, 11);
const FOCUSABLE_SELECTOR =
    'button:not([disabled]), select:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])';

interface PopoverCoords {
    left: number;
    top: number;
    ready: boolean;
}

/** Parse a YYYY-MM-DD (or ISO prefix) string strictly into a local Date without calendar rollover. */
export function parseYmdDate(value?: string): Date | undefined {
    if (!value) return undefined;
    const datePart = value.split(/[ T]/)[0];
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(datePart);
    if (!match) return undefined;
    const [, yearStr, monthStr, dayStr] = match;
    const y = Number(yearStr);
    const m = Number(monthStr);
    const d = Number(dayStr);
    const parsed = new Date(y, m - 1, d);
    if (
        Number.isNaN(parsed.getTime()) ||
        parsed.getFullYear() !== y ||
        parsed.getMonth() !== m - 1 ||
        parsed.getDate() !== d
    ) {
        return undefined;
    }
    return parsed;
}

interface DatePickerProps {
    value?: Date | string;
    onChange: (date: Date | undefined) => void;
    placeholder?: string;
    className?: string;
    disabled?: Matcher | Matcher[];
    startMonth?: Date;
    endMonth?: Date;
    inputDisabled?: boolean;
    id?: string;
    minDate?: Date;
    maxDate?: Date;
    displayFormat?: string;
    clearable?: boolean;
}

export default function DatePicker({
    value,
    onChange,
    placeholder = 'Pilih tanggal',
    className,
    disabled,
    startMonth,
    endMonth,
    inputDisabled,
    id: elementId,
    minDate,
    maxDate,
    displayFormat = 'PPP',
    clearable = false,
}: DatePickerProps) {
    const dateValueRaw = !value
        ? undefined
        : typeof value === 'string'
          ? parseYmdDate(value) ?? (value.includes('-') ? undefined : new Date(value))
          : new Date(value);

    const dateValue =
        dateValueRaw instanceof Date && !isNaN(dateValueRaw.getTime()) ? dateValueRaw : undefined;

    // Combine explicit disabled matchers with minDate/maxDate cleanly without creating partial DateIntervals
    const disabledMatchers: Matcher[] = [];
    if (disabled !== undefined) {
        if (Array.isArray(disabled)) {
            disabledMatchers.push(...disabled);
        } else {
            disabledMatchers.push(disabled);
        }
    }
    if (minDate) {
        disabledMatchers.push({ before: minDate });
    }
    if (maxDate) {
        disabledMatchers.push({ after: maxDate });
    }
    const disabledDays = disabledMatchers.length > 0 ? disabledMatchers : undefined;

    const showClear = clearable && Boolean(dateValue) && !inputDisabled;

    const [isOpen, setIsOpen] = useState(false);
    const [coords, setCoords] = useState<PopoverCoords>({ left: 0, top: 0, ready: false });
    const wrapperRef = useRef<HTMLDivElement>(null);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const portalHost = useModalPortalHost(wrapperRef);

    const closePopover = useCallback(() => {
        setIsOpen(false);
        setCoords((prev) => (prev.ready ? { left: 0, top: 0, ready: false } : prev));
    }, []);

    const updatePosition = useCallback(() => {
        const buttonEl = buttonRef.current;
        const panelEl = panelRef.current;
        if (!buttonEl || !panelEl || typeof window === 'undefined') return;

        const buttonRect = buttonEl.getBoundingClientRect();
        const panelRect = panelEl.getBoundingClientRect();
        const zoom = getEffectiveZoom(panelEl) || getEffectiveZoom(buttonEl) || 1;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const vpPad = VIEWPORT_PADDING * zoom;
        const gapPx = POPOVER_GAP * zoom;

        let desiredLeft = buttonRect.left;
        if (desiredLeft + panelRect.width > vw - vpPad) {
            desiredLeft = buttonRect.right - panelRect.width;
        }
        desiredLeft = Math.max(vpPad, Math.min(desiredLeft, Math.max(vpPad, vw - panelRect.width - vpPad)));

        const spaceBelow = vh - buttonRect.bottom - vpPad;
        const spaceAbove = buttonRect.top - vpPad;
        const desiredTop =
            spaceBelow >= panelRect.height + gapPx || spaceBelow >= spaceAbove
                ? Math.min(buttonRect.bottom + gapPx, Math.max(vpPad, vh - panelRect.height - vpPad))
                : Math.max(vpPad, buttonRect.top - panelRect.height - gapPx);

        const currentCssLeft = Number.parseFloat(panelEl.style.left || '0') || 0;
        const currentCssTop = Number.parseFloat(panelEl.style.top || '0') || 0;
        const originLeft = panelRect.left - currentCssLeft * zoom;
        const originTop = panelRect.top - currentCssTop * zoom;

        const nextLeft = Math.round(((desiredLeft - originLeft) / zoom) * 100) / 100;
        const nextTop = Math.round(((desiredTop - originTop) / zoom) * 100) / 100;

        setCoords((prev) =>
            prev.ready && Math.abs(prev.left - nextLeft) <= 0.25 && Math.abs(prev.top - nextTop) <= 0.25
                ? prev
                : { left: nextLeft, top: nextTop, ready: true },
        );
    }, []);

    useEffect(() => {
        if (inputDisabled && isOpen) {
            closePopover();
        }
    }, [inputDisabled, isOpen, closePopover]);

    useLayoutEffect(() => {
        if (!isOpen || !portalHost) return;
        updatePosition();
        const resizeObserver =
            typeof ResizeObserver !== 'undefined' && panelRef.current
                ? new ResizeObserver(() => updatePosition())
                : null;
        if (resizeObserver && panelRef.current) {
            resizeObserver.observe(panelRef.current);
        }
        window.addEventListener('resize', updatePosition);
        window.addEventListener('scroll', updatePosition, true);
        return () => {
            resizeObserver?.disconnect();
            window.removeEventListener('resize', updatePosition);
            window.removeEventListener('scroll', updatePosition, true);
        };
    }, [isOpen, portalHost, updatePosition]);

    useEffect(() => {
        if (!isOpen) return;
        const handlePointerDown = (e: PointerEvent) => {
            const target = e.target;
            if (!(target instanceof Node)) return;
            if (wrapperRef.current?.contains(target) || panelRef.current?.contains(target)) {
                return;
            }
            closePopover();
        };
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                // Jangan tutup kalender bila Escape hanya menutup dropdown native <select> bulan/tahun.
                if (e.target instanceof HTMLSelectElement) {
                    return;
                }
                e.stopPropagation();
                closePopover();
                buttonRef.current?.focus();
                return;
            }

            if (e.key === 'Tab' && panelRef.current) {
                const focusables = Array.from(
                    panelRef.current.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR),
                ).filter((el) => el.offsetParent !== null);
                if (focusables.length === 0) return;

                const first = focusables[0];
                const last = focusables[focusables.length - 1];
                const active = document.activeElement;

                if (!panelRef.current.contains(active)) {
                    e.preventDefault();
                    (e.shiftKey ? last : first).focus();
                } else if (e.shiftKey && active === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && active === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        };
        document.addEventListener('pointerdown', handlePointerDown, true);
        document.addEventListener('keydown', handleKeyDown, true);
        return () => {
            document.removeEventListener('pointerdown', handlePointerDown, true);
            document.removeEventListener('keydown', handleKeyDown, true);
        };
    }, [isOpen, closePopover]);

    return (
        <div ref={wrapperRef} className="relative w-full">
            <button
                ref={buttonRef}
                type="button"
                id={elementId}
                disabled={inputDisabled}
                aria-haspopup="dialog"
                aria-expanded={isOpen}
                onClick={() => {
                    if (isOpen) {
                        closePopover();
                    } else {
                        setIsOpen(true);
                    }
                }}
                className={cn(
                    'flex min-h-[41px] w-full items-center justify-start rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-left text-[12px] font-semibold text-slate-800 shadow-sm transition focus:outline-none focus-visible:border-lime-400 focus-visible:ring-4 focus-visible:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus-visible:border-lime-400/70 dark:focus-visible:ring-lime-400/10',
                    isOpen && 'border-lime-400 ring-4 ring-lime-200/60 dark:border-lime-400/70 dark:ring-lime-400/10',
                    !dateValue && 'text-slate-400 dark:text-slate-500',
                    inputDisabled && 'cursor-not-allowed bg-slate-100 opacity-60 dark:bg-white/5',
                    className,
                    showClear && 'pr-8',
                )}
            >
                <CalendarIcon className="mr-2 h-4 w-4 shrink-0 text-slate-400 dark:text-slate-500" />
                <span className="min-w-0 truncate">
                    {dateValue ? (
                        format(dateValue, displayFormat, { locale: id })
                    ) : (
                        <span className="text-slate-400 dark:text-slate-500">{placeholder}</span>
                    )}
                </span>
            </button>

            {showClear && (
                <button
                    type="button"
                    onClick={() => {
                        onChange(undefined);
                        closePopover();
                    }}
                    aria-label="Hapus tanggal"
                    title="Hapus tanggal"
                    className="absolute right-2 top-1/2 inline-flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-lime-400/70 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-slate-200"
                >
                    <X className="h-3.5 w-3.5" />
                </button>
            )}

            {isOpen &&
                portalHost &&
                createPortal(
                    <div
                        ref={panelRef}
                        role="dialog"
                        aria-label={placeholder}
                        style={{ left: coords.left, top: coords.top }}
                        className={cn(
                            'fixed z-[9999] w-auto rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-float dark:border-white/10 dark:bg-[#15131F]',
                            !coords.ready && 'pointer-events-none opacity-0',
                        )}
                    >
                        <Calendar
                            mode="single"
                            className="bg-transparent"
                            selected={dateValue}
                            onSelect={(date) => {
                                if (!date && !clearable) {
                                    closePopover();
                                    buttonRef.current?.focus();
                                    return;
                                }
                                onChange(date);
                                closePopover();
                                buttonRef.current?.focus();
                            }}
                            initialFocus
                            captionLayout="dropdown"
                            startMonth={startMonth || DEFAULT_START_MONTH}
                            endMonth={endMonth || DEFAULT_END_MONTH}
                            locale={id}
                            disabled={disabledDays}
                        />
                    </div>,
                    portalHost,
                )}
        </div>
    );
}
