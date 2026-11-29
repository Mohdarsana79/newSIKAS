import { cn } from '@/lib/utils';
import { CSSObjectWithLabel, ClassNamesConfig, GroupBase, StylesConfig } from 'react-select';
import { RefObject, useEffect, useState } from 'react';

export const MODAL_SELECT_MAX_MENU_HEIGHT = 220;
const MIN_VALID_ZOOM = 0.1;
const PORTAL_EDGE_PADDING = 8;
const MODAL_WIDTH_MARGIN = 16;
const VIEWPORT_WIDTH_MARGIN = 24;
const DEFAULT_MENU_MIN_WIDTH = 190;
const DEFAULT_MENU_MAX_WIDTH = 340;
const PORTAL_Z_INDEX = 9999;

export function getEffectiveZoom(el: HTMLElement | null): number {
    if (!el) return 1;
    if (el.offsetWidth > 0) {
        const rect = el.getBoundingClientRect();
        const ratio = rect.width / el.offsetWidth;
        if (Number.isFinite(ratio) && ratio > MIN_VALID_ZOOM) {
            return ratio;
        }
    }
    if (typeof window !== 'undefined') {
        const htmlZoom = Number.parseFloat(
            window.getComputedStyle(document.documentElement).zoom || '1',
        );
        if (Number.isFinite(htmlZoom) && htmlZoom > MIN_VALID_ZOOM) {
            return htmlZoom;
        }
    }
    return 1;
}

/**
 * Mengembalikan elemen target portal (`[data-modal-panel="true"]` jika berada di dalam Modal,
 * atau `document.body` jika di luar Modal) agar dropdown `react-select` bebas clipping dan
 * aman di dalam Headless UI Dialog.
 */
export function useModalPortalHost(wrapperRef: RefObject<HTMLElement | null>): HTMLElement | null {
    const [portalHost, setPortalHost] = useState<HTMLElement | null>(null);

    useEffect(() => {
        const modalPanel = wrapperRef.current?.closest('[data-modal-panel="true"]');
        if (modalPanel instanceof HTMLElement) {
            setPortalHost(modalPanel);
        } else if (typeof document !== 'undefined') {
            setPortalHost(document.body);
        }
    }, [wrapperRef]);

    return portalHost;
}

export interface ModalPortalStyleOptions {
    /** Maksimal lebar menu saat `autoWidth` aktif (CSS px sebelum zoom). */
    maxWidth?: number;
    /** Biarkan menu melebar mengikuti konten (`max-content`) hingga batas `maxWidth`. */
    autoWidth?: boolean;
}

interface PortalGeometry {
    zoom: number;
    originLeft: number;
    originTop: number;
    containerWidth: number;
    containerMargin: number;
}

function resolvePortalCoordinates(
    base: CSSObjectWithLabel,
    geometry: PortalGeometry,
    minWidth: number,
    autoWidth: boolean,
    maxWidthCap: number,
): CSSObjectWithLabel {
    const { zoom, originLeft, originTop, containerWidth, containerMargin } = geometry;
    const scaledWidth = typeof base.width === 'number' ? base.width / zoom : undefined;
    const minMenuWidth = scaledWidth !== undefined ? Math.max(minWidth, scaledWidth) : minWidth;
    const availableLimit =
        containerWidth > 0 ? Math.max(minMenuWidth, containerWidth - containerMargin) : maxWidthCap;
    const resolvedMaxWidth = autoWidth ? Math.min(maxWidthCap, availableLimit) : undefined;
    const clampRefWidth = autoWidth ? resolvedMaxWidth ?? minMenuWidth : minMenuWidth;

    const rawLeft =
        typeof base.left === 'number' ? (base.left - originLeft) / zoom : undefined;
    const maxLeft =
        typeof clampRefWidth === 'number' && containerWidth > 0
            ? Math.max(PORTAL_EDGE_PADDING, containerWidth - clampRefWidth - PORTAL_EDGE_PADDING)
            : undefined;
    const clampedLeft =
        rawLeft !== undefined && maxLeft !== undefined
            ? Math.max(PORTAL_EDGE_PADDING, Math.min(rawLeft, maxLeft))
            : rawLeft ?? base.left;

    return {
        ...base,
        left: clampedLeft,
        top: typeof base.top === 'number' ? (base.top - originTop) / zoom : base.top,
        width: autoWidth ? 'max-content' : scaledWidth !== undefined ? Math.max(minWidth, scaledWidth) : base.width,
        ...(autoWidth ? { minWidth: minMenuWidth, maxWidth: resolvedMaxWidth } : {}),
        zIndex: PORTAL_Z_INDEX,
    };
}

export function createModalPortalStyles<Option>(
    portalHost: HTMLElement | null,
    wrapperRef: RefObject<HTMLElement | null>,
    minWidth = DEFAULT_MENU_MIN_WIDTH,
    options?: ModalPortalStyleOptions,
): StylesConfig<Option, false, GroupBase<Option>> {
    const autoWidth = options?.autoWidth ?? false;
    const maxWidthCap = options?.maxWidth ?? DEFAULT_MENU_MAX_WIDTH;

    return {
        menuPortal: (base) => {
            if (portalHost && portalHost !== document.body) {
                const hostRect = portalHost.getBoundingClientRect();
                return resolvePortalCoordinates(
                    base,
                    {
                        zoom: getEffectiveZoom(portalHost),
                        originLeft: hostRect.left,
                        originTop: hostRect.top,
                        containerWidth: portalHost.offsetWidth,
                        containerMargin: MODAL_WIDTH_MARGIN,
                    },
                    minWidth,
                    autoWidth,
                    maxWidthCap,
                );
            }

            const zoom = getEffectiveZoom(wrapperRef.current);
            const viewportWidth = typeof window !== 'undefined' ? window.innerWidth / zoom : 0;
            return resolvePortalCoordinates(
                base,
                {
                    zoom,
                    originLeft: 0,
                    originTop: 0,
                    containerWidth: viewportWidth,
                    containerMargin: VIEWPORT_WIDTH_MARGIN,
                },
                minWidth,
                autoWidth,
                maxWidthCap,
            );
        },
    };
}

export function createModalSelectClassNames<Option>({
    hasError = false,
    cursorMode = 'pointer',
}: {
    hasError?: boolean;
    cursorMode?: 'pointer' | 'text';
}): ClassNamesConfig<Option, false, GroupBase<Option>> {
    return {
        container: () => 'relative w-full',
        control: ({ isFocused, isDisabled: ctrlDisabled }) =>
            cn(
                'min-h-[36px] w-full rounded-xl border bg-white px-2.5 text-[11.5px] font-semibold shadow-sm transition dark:bg-white/5',
                ctrlDisabled
                    ? 'cursor-not-allowed'
                    : cursorMode === 'text'
                      ? 'cursor-text'
                      : 'cursor-pointer',
                hasError && !ctrlDisabled
                    ? 'border-rose-400 bg-rose-50 ring-4 ring-rose-200/60 dark:border-rose-500/50 dark:bg-rose-500/10 dark:ring-rose-500/15'
                    : ctrlDisabled
                      ? 'border-slate-200 bg-slate-100 text-slate-400 dark:border-white/10 dark:bg-white/5 dark:text-slate-500'
                      : isFocused
                        ? 'border-lime-400 ring-4 ring-lime-200/60 dark:border-lime-400/70 dark:ring-lime-400/10'
                        : 'border-slate-200/90 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20',
            ),
        valueContainer: () => 'gap-1 py-0.5',
        placeholder: () =>
            'truncate text-[11.5px] font-semibold text-slate-400 dark:text-slate-500',
        singleValue: ({ isDisabled: svDisabled }) =>
            cn(
                'truncate text-[11.5px] font-semibold',
                svDisabled
                    ? 'text-slate-400 dark:text-slate-500'
                    : 'text-slate-800 dark:text-white',
            ),
        input: () =>
            'text-[11.5px] font-semibold text-slate-800 dark:text-white [&_input]:!m-0 [&_input]:!border-0 [&_input]:!p-0 [&_input]:!outline-none [&_input]:!ring-0 [&_input]:!shadow-none',
        indicatorsContainer: () => 'gap-0.5 pl-1',
        clearIndicator: () =>
            'cursor-pointer rounded-md p-0.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-slate-200',
        dropdownIndicator: ({ isDisabled: diDisabled }) =>
            cn(
                'rounded-md p-0.5 transition',
                diDisabled
                    ? 'hidden'
                    : 'cursor-pointer text-slate-400 hover:text-slate-700 dark:text-slate-500 dark:hover:text-white',
            ),
        menu: () =>
            'my-1.5 overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-xl shadow-slate-900/15 dark:border-white/15 dark:bg-[#1A1728] dark:shadow-black/60',
        menuList: () => 'sikas-scroll space-y-0.5 overflow-y-auto',
        option: ({ isSelected, isFocused }) =>
            cn(
                'cursor-pointer rounded-xl px-3 py-1.5 text-[11.5px] font-semibold transition',
                isSelected
                    ? 'bg-lime-400/25 font-bold text-slate-950 dark:bg-lime-400/20 dark:text-lime-200'
                    : isFocused
                      ? 'bg-slate-100 text-slate-900 dark:bg-white/10 dark:text-white'
                      : 'text-slate-700 dark:text-slate-200',
            ),
        noOptionsMessage: () =>
            'px-3 py-3 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500',
    };
}
