import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import {
    ChevronLeft,
    ChevronRight,
    Eye,
    EyeOff,
    Grid3X3,
    Loader2,
    Maximize2,
    Minimize2,
    Printer,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { CANVAS_BLOCK_MAP, CANVAS_MONTHS } from '../catalog';
import { CANVAS_THEME_LIST, CANVAS_THEMES } from '../themes';
import {
    CanvasBlockKey,
    CanvasContextParams,
    CanvasDrilldownPayload,
    CanvasNoteItem,
    CanvasSekolahMeta,
    CanvasSlide,
    CanvasSlideReportConfig,
    CanvasTahap,
    CanvasThemeKey,
    CanvasVariantKey,
} from '../types';
import CanvasBlockRenderer, { BlockCacheEntry } from './CanvasBlockRenderer';

interface CanvasPresentationStageProps {
    open: boolean;
    sekolah: CanvasSekolahMeta;
    slides: CanvasSlide[];
    activeIndex: number;
    themeKey: CanvasThemeKey;
    context: CanvasContextParams;
    variantTitle: string;
    privacyMode: boolean;
    getBlockEntry: (blockKey: CanvasBlockKey, slide: CanvasSlide) => BlockCacheEntry | undefined;
    onRetryBlock: (blockKey: CanvasBlockKey, slide: CanvasSlide) => void;
    onSetActiveIndex: (index: number) => void;
    onChangeTheme: (theme: CanvasThemeKey) => void;
    onChangeContext: (patch: Partial<CanvasContextParams>) => void;
    onTogglePrivacy: () => void;
    onUpdateNotes: (slideId: string, notes: CanvasNoteItem[]) => void;
    onUpdateSlideReportConfig: (slideId: string, patch: Partial<CanvasSlideReportConfig>) => void;
    onDrilldown: (payload: CanvasDrilldownPayload) => void;
    onPrint: (scope: 'all' | 'current') => void;
    isPreparingPrint?: boolean;
    onClose: () => void;
    hasOpenModal: boolean;
}

export default function CanvasPresentationStage({
    open,
    sekolah,
    slides,
    activeIndex,
    themeKey,
    context,
    variantTitle,
    privacyMode,
    getBlockEntry,
    onRetryBlock,
    onSetActiveIndex,
    onChangeTheme,
    onChangeContext,
    onTogglePrivacy,
    onUpdateNotes,
    onUpdateSlideReportConfig,
    onDrilldown,
    onPrint,
    isPreparingPrint = false,
    onClose,
    hasOpenModal,
}: CanvasPresentationStageProps) {
    const [showOverview, setShowOverview] = useState(false);
    const [showPrintMenu, setShowPrintMenu] = useState(false);
    const [hudVisible, setHudVisible] = useState(true);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const hideTimerRef = useRef<number | null>(null);
    const stageRef = useRef<HTMLDivElement | null>(null);
    const printMenuRef = useRef<HTMLDivElement | null>(null);
    const prefersReduced = useReducedMotion();

    const theme = CANVAS_THEMES[themeKey];
    const currentSlide = slides[activeIndex] ?? slides[0];
    const isFullBleed =
        currentSlide?.blocks.length === 1 &&
        (currentSlide.blocks[0] === 'cover_sekolah' || currentSlide.blocks[0] === 'penutup_pengesahan');

    const bumpHud = useCallback(() => {
        setHudVisible(true);
        if (hideTimerRef.current) window.clearTimeout(hideTimerRef.current);
        hideTimerRef.current = window.setTimeout(() => {
            if (!showOverview) setHudVisible(false);
        }, 3800);
    }, [showOverview]);

    const toggleFullscreen = useCallback(() => {
        if (typeof document === 'undefined') return;
        if (!document.fullscreenElement) {
            stageRef.current?.requestFullscreen?.().catch(() => undefined);
        } else {
            document.exitFullscreen?.().catch(() => undefined);
        }
    }, []);

    useEffect(() => {
        const handler = () => setIsFullscreen(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', handler);
        return () => document.removeEventListener('fullscreenchange', handler);
    }, []);

    useEffect(() => {
        if (!open) return;
        bumpHud();
        return () => {
            if (hideTimerRef.current) window.clearTimeout(hideTimerRef.current);
        };
    }, [open, bumpHud]);

    useEffect(() => {
        if (!open) return;

        const onKeyDown = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement | null;
            const tag = target?.tagName?.toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable) {
                return;
            }

            if (e.key === 'Escape') {
                if (hasOpenModal) return; // biarkan modal menangani Escape lebih dulu
                if (showOverview) {
                    setShowOverview(false);
                } else {
                    if (document.fullscreenElement) {
                        document.exitFullscreen?.().catch(() => undefined);
                    }
                    onClose();
                }
                return;
            }

            if (hasOpenModal) return;

            bumpHud();
            if (e.key === 'ArrowRight' || e.key === ' ' || e.key === 'PageDown') {
                e.preventDefault();
                if (!showOverview) onSetActiveIndex(Math.min(slides.length - 1, activeIndex + 1));
            } else if (e.key === 'ArrowLeft' || e.key === 'PageUp') {
                e.preventDefault();
                if (!showOverview) onSetActiveIndex(Math.max(0, activeIndex - 1));
            } else if (e.key.toLowerCase() === 'o') {
                setShowOverview((prev) => !prev);
            } else if (e.key.toLowerCase() === 'f') {
                toggleFullscreen();
            } else if (e.key.toLowerCase() === 'p') {
                onTogglePrivacy();
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [
        open,
        activeIndex,
        slides.length,
        showOverview,
        hasOpenModal,
        bumpHud,
        onSetActiveIndex,
        onTogglePrivacy,
        onClose,
        toggleFullscreen,
    ]);

    useEffect(() => {
        if (!showPrintMenu) return;
        const onDocClick = (e: MouseEvent) => {
            if (printMenuRef.current && !printMenuRef.current.contains(e.target as Node)) {
                setShowPrintMenu(false);
            }
        };
        document.addEventListener('mousedown', onDocClick);
        return () => document.removeEventListener('mousedown', onDocClick);
    }, [showPrintMenu]);

    if (!open || !currentSlide) return null;

    const supportsTahapBulan = currentSlide.blocks.some((k) => CANVAS_BLOCK_MAP[k]?.supportsTahapBulan);

    return (
        <div
            ref={stageRef}
            onMouseMove={bumpHud}
            className={`fixed inset-0 z-[70] flex flex-col overflow-hidden print:hidden ${theme.slideBg}`}
        >
            {/* Area Slide Utama */}
            <div className="relative flex min-h-0 flex-1 items-center justify-center p-3 sm:p-5">
                <AnimatePresence mode="wait">
                    <motion.div
                        key={currentSlide.id}
                        initial={prefersReduced ? { opacity: 1 } : { opacity: 0, y: 12, scale: 0.99 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={prefersReduced ? { opacity: 1 } : { opacity: 0, y: -10, scale: 0.99 }}
                        transition={{ duration: 0.22, ease: 'easeOut' }}
                        className="flex h-full w-full max-w-[1600px] flex-col"
                    >
                        {!isFullBleed && (
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2 px-1">
                                <div>
                                    <div className={`flex items-center gap-2 text-[10.5px] font-bold uppercase tracking-wider ${theme.muted}`}>
                                        <span className={`rounded-full px-2.5 py-0.5 ${theme.accentPill}`}>
                                            {activeIndex + 1} / {slides.length}
                                        </span>
                                        <span>TA {context.year}</span>
                                        <span>•</span>
                                        <span>{variantTitle}</span>
                                        <span>•</span>
                                        <span>{context.rkasMode === 'perubahan' ? 'RKAS Perubahan' : 'RKAS Awal'}</span>
                                    </div>
                                    <h2 className={`mt-1 text-xl font-extrabold tracking-tight sm:text-2xl ${theme.heading}`}>
                                        {currentSlide.title}
                                    </h2>
                                </div>

                                {supportsTahapBulan && (
                                    <div className="flex items-center gap-2">
                                        <select
                                            value={context.tahap}
                                            onChange={(e) => onChangeContext({ tahap: e.target.value as CanvasTahap, bulan: 'Semua' })}
                                            className={`h-8 rounded-xl border py-0 pl-3 pr-8 text-[11px] font-bold leading-none focus:ring-indigo-400 ${theme.cardBg} ${theme.heading}`}
                                        >
                                            <option value="all">Semua Tahap</option>
                                            <option value="1">Tahap 1 (Jan–Jun)</option>
                                            <option value="2">Tahap 2 (Jul–Des)</option>
                                        </select>
                                        <select
                                            value={context.bulan}
                                            onChange={(e) => onChangeContext({ bulan: e.target.value })}
                                            className={`h-8 rounded-xl border py-0 pl-3 pr-8 text-[11px] font-bold leading-none focus:ring-indigo-400 ${theme.cardBg} ${theme.heading}`}
                                        >
                                            <option value="Semua">Semua Bulan</option>
                                            {CANVAS_MONTHS.map((m) => (
                                                <option key={m} value={m}>
                                                    {m}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}
                            </div>
                        )}

                        <div
                            className={`grid min-h-0 flex-1 gap-3 ${
                                currentSlide.blocks.length === 2 ? 'grid-cols-1 lg:grid-cols-2' : 'grid-cols-1'
                            }`}
                        >
                            {currentSlide.blocks.map((blockKey) => (
                                <div key={blockKey} className="min-h-0 h-full">
                                    <CanvasBlockRenderer
                                        blockKey={blockKey}
                                        slide={currentSlide}
                                        entry={getBlockEntry(blockKey, currentSlide)}
                                        theme={theme}
                                        year={context.year}
                                        variant={context.variant}
                                        variantTitle={variantTitle}
                                        rkasMode={context.rkasMode}
                                        privacyMode={privacyMode}
                                        compact={currentSlide.blocks.length === 2}
                                        onRetry={() => onRetryBlock(blockKey, currentSlide)}
                                        onSelectVariant={(v: CanvasVariantKey) => onChangeContext({ variant: v })}
                                        onDrilldown={onDrilldown}
                                        onUpdateNotes={(notes) => onUpdateNotes(currentSlide.id, notes)}
                                        onUpdateReportConfig={(patch) => onUpdateSlideReportConfig(currentSlide.id, patch)}
                                    />
                                </div>
                            ))}
                        </div>

                        {!isFullBleed && (
                            <div className={`mt-2.5 flex items-center justify-between border-t px-1 pt-2 text-[10px] font-semibold ${theme.divider} ${theme.muted}`}>
                                <span>{sekolah.nama_sekolah} • NPSN {sekolah.npsn}</span>
                                <span>SIKAS Executive Report Deck • Slide {activeIndex + 1} dari {slides.length}</span>
                            </div>
                        )}
                    </motion.div>
                </AnimatePresence>
            </div>

            {/* HUD Kontrol Melayang (auto-hide) */}
            <div
                onMouseEnter={() => {
                    setHudVisible(true);
                    if (hideTimerRef.current) window.clearTimeout(hideTimerRef.current);
                }}
                className={`pointer-events-none fixed inset-x-0 bottom-4 z-[75] flex justify-center px-3 transition-all duration-300 ${
                    hudVisible || showOverview ? 'translate-y-0 opacity-100' : 'translate-y-6 opacity-0'
                }`}
            >
                <div className="sikas-canvas-hud pointer-events-auto flex flex-wrap items-center justify-center gap-1.5 rounded-2xl border border-white/15 px-3 py-2 text-white shadow-2xl">
                    <button
                        type="button"
                        disabled={activeIndex === 0}
                        onClick={() => onSetActiveIndex(Math.max(0, activeIndex - 1))}
                        className="flex h-8 w-8 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 disabled:opacity-35"
                        aria-label="Slide sebelumnya"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>
                    <span className="sikas-num min-w-[52px] text-center text-xs font-extrabold">
                        {activeIndex + 1} / {slides.length}
                    </span>
                    <button
                        type="button"
                        disabled={activeIndex === slides.length - 1}
                        onClick={() => onSetActiveIndex(Math.min(slides.length - 1, activeIndex + 1))}
                        className="flex h-8 w-8 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 disabled:opacity-35"
                        aria-label="Slide berikutnya"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>

                    <div className="mx-1 h-5 w-px bg-white/15" />

                    {/* Switch live RKAS Awal ↔ Perubahan */}
                    <div className="inline-flex rounded-xl bg-white/10 p-0.5 text-[10.5px] font-bold">
                        <button
                            type="button"
                            onClick={() => onChangeContext({ rkasMode: 'awal' })}
                            className={`rounded-lg px-2.5 py-1 transition ${
                                context.rkasMode === 'awal' ? 'bg-lime-400 text-slate-950' : 'text-white/75 hover:text-white'
                            }`}
                        >
                            Awal
                        </button>
                        <button
                            type="button"
                            onClick={() => onChangeContext({ rkasMode: 'perubahan' })}
                            className={`rounded-lg px-2.5 py-1 transition ${
                                context.rkasMode === 'perubahan' ? 'bg-lime-400 text-slate-950' : 'text-white/75 hover:text-white'
                            }`}
                        >
                            Perubahan
                        </button>
                    </div>

                    {/* 3 Tema */}
                    <div className="hidden items-center gap-1 sm:flex">
                        {CANVAS_THEME_LIST.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => onChangeTheme(t.key)}
                                className={`h-6 w-6 rounded-full border-2 transition ${
                                    themeKey === t.key ? 'scale-110 border-lime-400' : 'border-white/30 opacity-75 hover:opacity-100'
                                }`}
                                style={{ background: t.swatch }}
                                title={t.label}
                                aria-label={t.label}
                            />
                        ))}
                    </div>

                    <div className="mx-1 h-5 w-px bg-white/15" />

                    <button
                        type="button"
                        onClick={onTogglePrivacy}
                        className={`inline-flex h-8 items-center gap-1 rounded-xl px-2.5 text-[11px] font-bold transition ${
                            privacyMode ? 'bg-amber-400 text-slate-950' : 'bg-white/10 text-white hover:bg-white/20'
                        }`}
                        title="Mode Privasi (P)"
                    >
                        {privacyMode ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                        <span className="hidden md:inline">{privacyMode ? 'Privasi Aktif' : 'Privasi'}</span>
                    </button>

                    <button
                        type="button"
                        onClick={() => setShowOverview((prev) => !prev)}
                        className={`inline-flex h-8 items-center gap-1 rounded-xl px-2.5 text-[11px] font-bold transition ${
                            showOverview ? 'bg-indigo-500 text-white' : 'bg-white/10 text-white hover:bg-white/20'
                        }`}
                        title="Overview Grid (O)"
                    >
                        <Grid3X3 className="h-3.5 w-3.5" />
                        <span className="hidden md:inline">Grid</span>
                    </button>

                    <div ref={printMenuRef} className="relative">
                        <button
                            type="button"
                            disabled={isPreparingPrint}
                            onClick={() => setShowPrintMenu((prev) => !prev)}
                            className="inline-flex h-8 items-center gap-1 rounded-xl bg-white/10 px-2.5 text-[11px] font-bold text-white transition hover:bg-white/20 disabled:opacity-60"
                            title="Cetak PDF 16:9"
                        >
                            {isPreparingPrint ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                                <Printer className="h-3.5 w-3.5" />
                            )}
                        </button>

                        {showPrintMenu && (
                            <div className="absolute bottom-11 right-0 z-[80] w-52 overflow-hidden rounded-2xl border border-white/15 bg-[#191826]/95 p-1.5 text-white shadow-2xl backdrop-blur-md">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setShowPrintMenu(false);
                                        onPrint('all');
                                    }}
                                    className="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-[11px] font-bold transition hover:bg-white/15"
                                >
                                    <span>Cetak Semua Slide</span>
                                    <span className="rounded-full bg-lime-400/20 px-1.5 py-0.5 text-[9.5px] font-extrabold text-lime-300">
                                        {slides.length}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setShowPrintMenu(false);
                                        onPrint('current');
                                    }}
                                    className="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-[11px] font-bold transition hover:bg-white/15"
                                >
                                    <span>Cetak Slide Ini Saja</span>
                                    <span className="rounded-full bg-white/15 px-1.5 py-0.5 text-[9.5px] font-extrabold text-white/90">
                                        #{activeIndex + 1}
                                    </span>
                                </button>
                            </div>
                        )}
                    </div>

                    <button
                        type="button"
                        onClick={toggleFullscreen}
                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-white/20"
                        title="Layar Penuh (F)"
                    >
                        {isFullscreen ? <Minimize2 className="h-3.5 w-3.5" /> : <Maximize2 className="h-3.5 w-3.5" />}
                    </button>

                    <button
                        type="button"
                        onClick={() => {
                            if (document.fullscreenElement) document.exitFullscreen?.().catch(() => undefined);
                            onClose();
                        }}
                        className="inline-flex h-8 items-center gap-1 rounded-xl bg-rose-500/85 px-2.5 text-[11px] font-bold text-white transition hover:bg-rose-500"
                        title="Keluar Presentasi (Esc)"
                    >
                        <X className="h-3.5 w-3.5" />
                        <span>Keluar</span>
                    </button>
                </div>
            </div>

            {/* Overlay Overview Grid */}
            <AnimatePresence>
                {showOverview && (
                    <motion.div
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        className="fixed inset-0 z-[80] flex flex-col bg-slate-950/85 p-6 backdrop-blur-md"
                    >
                        <div className="mb-4 flex items-center justify-between text-white">
                            <div>
                                <h3 className="text-lg font-extrabold">Overview Semua Slide ({slides.length})</h3>
                                <p className="text-xs text-white/60">Klik kartu slide untuk melompat langsung. Tekan O atau Esc untuk menutup.</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowOverview(false)}
                                className="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-white hover:bg-white/20"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <div className="sikas-scroll grid flex-1 grid-cols-1 gap-4 overflow-auto pb-16 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            {slides.map((s, idx) => (
                                <button
                                    key={s.id}
                                    type="button"
                                    onClick={() => {
                                        onSetActiveIndex(idx);
                                        setShowOverview(false);
                                    }}
                                    className={`flex aspect-video flex-col justify-between rounded-2xl border p-4 text-left transition ${
                                        idx === activeIndex
                                            ? 'border-lime-400 bg-white/15 ring-2 ring-lime-400/40'
                                            : 'border-white/15 bg-white/5 hover:border-white/35 hover:bg-white/10'
                                    }`}
                                >
                                    <div className="flex items-center justify-between">
                                        <span className="sikas-num rounded-lg bg-lime-400 px-2 py-0.5 text-[11px] font-extrabold text-slate-950">
                                            Slide {idx + 1}
                                        </span>
                                        <span className="text-[10px] font-bold uppercase text-white/60">
                                            {s.blocks.length === 2 ? 'Split 2 Blok' : 'Penuh'}
                                        </span>
                                    </div>
                                    <div>
                                        <div className="line-clamp-2 text-sm font-extrabold text-white">{s.title}</div>
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            {s.blocks.map((b) => (
                                                <span key={b} className="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold text-white/75">
                                                    {CANVAS_BLOCK_MAP[b]?.label ?? b}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}
