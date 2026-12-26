import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Columns2,
    Eye,
    EyeOff,
    Loader2,
    Play,
    Plus,
    Presentation,
    Printer,
    RotateCcw,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
    buildSlidesFromPreset,
    CANVAS_BLOCK_MAP,
    CANVAS_MONTHS,
    createDefaultDeck,
    createSlideForBlock,
    loadDraftDeck,
    makeSlideId,
    saveDraftDeck,
} from './catalog';
import CanvasBlockRenderer, { BlockCacheEntry } from './Partials/CanvasBlockRenderer';
import CanvasDrilldownModal from './Partials/CanvasDrilldownModal';
import CanvasPresentationStage from './Partials/CanvasPresentationStage';
import CanvasStudioSidebar, { StudioDockTab } from './Partials/CanvasStudioSidebar';
import { CANVAS_THEME_LIST, CANVAS_THEMES } from './themes';
import {
    CanvasBlockKey,
    CanvasBlockResponse,
    CanvasContextParams,
    CanvasDeckState,
    CanvasDrilldownPayload,
    CanvasInitialProps,
    CanvasNoteItem,
    CanvasSlide,
    CanvasSlideReportConfig,
    CanvasTahap,
    CanvasThemeKey,
    CanvasVariantKey,
} from './types';

const FLOW_PRINT_BLOCKS: ReadonlySet<CanvasBlockKey> = new Set([
    'rka_tahapan',
    'rka_tahapan_v1',
    'rka_tahapan_v2',
    'rka_bulanan',
    'rka_rincian',
    'lembar_kerja_221',
    'detail_pembayaran',
    'bkp_bank',
    'bkp_pembantu',
    'bkp_umum',
    'bkp_pajak',
    'bkp_rob',
    'rekap_realisasi',
    'rekap_realisasi_rekening',
    'bhp',
    'bhm',
    'laporan_sp2b',
    'laporan_sptj',
    'laporan_spmth',
    'laporan_lph',
    'status_sts',
    'kelengkapan_spj',
    'ringkasan_ptk',
]);

const CANVAS_PRINT_STYLE_ID = 'sikas-canvas-page-style';

function notifyToast(message: string, type: 'success' | 'info' | 'warning' | 'error' = 'info') {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
}

function resolveSlideQueryParams(
    blockKey: CanvasBlockKey,
    slide: CanvasSlide | undefined,
    ctx: CanvasContextParams,
) {
    const cfg = slide?.reportConfig;
    const supportsPerSlideSource =
        blockKey === 'rka_tahapan' ||
        blockKey === 'rka_tahapan_v1' ||
        blockKey === 'rka_tahapan_v2' ||
        blockKey === 'rka_bulanan';

    const effectiveRkasMode: 'awal' | 'perubahan' =
        supportsPerSlideSource && cfg?.source && cfg.source !== 'inherit'
            ? cfg.source
            : blockKey === 'rka_tahapan_v2' && (!cfg?.source || cfg.source === 'inherit')
              ? 'perubahan'
              : ctx.rkasMode;

    const tahapanFormat =
        cfg?.tahapanFormat ??
        (blockKey === 'rka_tahapan_v1'
            ? 'tahapan_v1'
            : blockKey === 'rka_tahapan_v2'
              ? 'tahapan_v2'
              : 'tahapan');

    const effectiveVariant: CanvasVariantKey =
        cfg?.variant && cfg.variant !== 'inherit' ? cfg.variant : ctx.variant;

    const effectiveBulan =
        cfg?.bulan && cfg.bulan !== 'inherit' ? cfg.bulan : ctx.bulan;

    const effectivePeriodeType = cfg?.periodeType ?? 'tahunan';

    const programCode = cfg?.programCode || 'all';
    const uraianMode = cfg?.uraianMode || 'sikas';

    return {
        year: ctx.year,
        variant: effectiveVariant,
        rkas_mode: effectiveRkasMode,
        tahap: ctx.tahap,
        bulan: effectiveBulan,
        periode_type: effectivePeriodeType,
        tahapan_format: tahapanFormat,
        program_code: programCode,
        uraian_mode: uraianMode,
    };
}

function cacheKeyOf(
    blockKey: CanvasBlockKey,
    slide: CanvasSlide | undefined,
    ctx: CanvasContextParams,
): string {
    const q = resolveSlideQueryParams(blockKey, slide, ctx);
    return `${blockKey}|${q.year}|${q.variant}|${q.rkas_mode}|${q.tahap}|${q.bulan}|${q.periode_type}|${q.tahapan_format}|${q.program_code}|${q.uraian_mode}`;
}

export default function CanvasIndex({
    sekolah,
    years,
    availability,
    variants,
    defaultYear,
    defaultVariant,
}: CanvasInitialProps) {
    const [deck, setDeck] = useState<CanvasDeckState>(() =>
        loadDraftDeck(sekolah.nama_sekolah, defaultYear, defaultVariant),
    );
    const [activeIndex, setActiveIndex] = useState(0);
    const [dockTab, setDockTab] = useState<StudioDockTab>('slides');
    const [isPresenting, setIsPresenting] = useState(false);
    const [drilldown, setDrilldown] = useState<CanvasDrilldownPayload | null>(null);
    const [blockCache, setBlockCache] = useState<Record<string, BlockCacheEntry>>({});
    const inFlightRef = useRef<Map<string, Promise<void>>>(new Map());
    const [printScope, setPrintScope] = useState<'all' | 'current' | null>(null);
    const [isPreparingPrint, setIsPreparingPrint] = useState(false);
    const [printMenuOpen, setPrintMenuOpen] = useState(false);
    const printMenuRef = useRef<HTMLDivElement | null>(null);
    const afterPrintCleanupRef = useRef<(() => void) | null>(null);

    const theme = CANVAS_THEMES[deck.theme];
    const activeSlide = deck.slides[activeIndex] ?? deck.slides[0];
    const variantTitle = useMemo(
        () => variants.find((v) => v.key === deck.context.variant)?.title ?? 'BOSP Reguler',
        [variants, deck.context.variant],
    );

    const activeVariantInfo =
        deck.context.variant === 'all'
            ? null
            : availability[deck.context.year]?.[deck.context.variant] ?? null;

    // Auto-save draf ke localStorage (Mode Instan)
    useEffect(() => {
        saveDraftDeck(deck);
    }, [deck]);

    // Jaga agar activeIndex selalu dalam rentang valid
    useEffect(() => {
        if (activeIndex >= deck.slides.length) {
            setActiveIndex(Math.max(0, deck.slides.length - 1));
        }
    }, [activeIndex, deck.slides.length]);

    const fetchBlock = useCallback(
        (
            blockKey: CanvasBlockKey,
            slide: CanvasSlide | undefined,
            ctx: CanvasContextParams,
            force = false,
        ): Promise<void> => {
            if (blockKey === 'catatan_rapat') return Promise.resolve();
            const key = cacheKeyOf(blockKey, slide, ctx);
            const existingPromise = inFlightRef.current.get(key);
            if (!force && existingPromise) return existingPromise;
            if (!force && blockCache[key]?.response && !blockCache[key]?.error) {
                return Promise.resolve();
            }

            const params = resolveSlideQueryParams(blockKey, slide, ctx);

            setBlockCache((prev) => ({
                ...prev,
                [key]: { loading: true, error: null, response: prev[key]?.response ?? null },
            }));

            const requestPromise = axios
                .get<CanvasBlockResponse>(route('canvas.block', { blockKey }), { params })
                .then((res) => {
                    setBlockCache((prev) => ({
                        ...prev,
                        [key]: { loading: false, error: null, response: res.data },
                    }));
                })
                .catch((err: unknown) => {
                    const msg =
                        axios.isAxiosError(err) && err.response?.data?.message
                            ? String(err.response.data.message)
                            : 'Gagal terhubung ke server. Periksa koneksi lalu coba lagi.';
                    setBlockCache((prev) => ({
                        ...prev,
                        [key]: { loading: false, error: msg, response: null },
                    }));
                })
                .finally(() => {
                    inFlightRef.current.delete(key);
                });

            inFlightRef.current.set(key, requestPromise);
            return requestPromise;
        },
        [blockCache],
    );

    // Muat slide aktif + prefetch slide sebelum & sesudahnya agar pindah slide terasa instan
    useEffect(() => {
        const targets = [
            deck.slides[activeIndex],
            deck.slides[activeIndex + 1],
            deck.slides[activeIndex - 1],
        ].filter(Boolean);

        targets.forEach((s) => {
            s.blocks.forEach((b) => {
                void fetchBlock(b, s, deck.context);
            });
        });
    }, [activeIndex, deck.slides, deck.context, fetchBlock]);

    // Tutup dropdown menu cetak saat klik di luar
    useEffect(() => {
        if (!printMenuOpen) return;
        const onDocClick = (e: MouseEvent) => {
            if (printMenuRef.current && !printMenuRef.current.contains(e.target as Node)) {
                setPrintMenuOpen(false);
            }
        };
        document.addEventListener('mousedown', onDocClick);
        return () => document.removeEventListener('mousedown', onDocClick);
    }, [printMenuOpen]);

    // Bersihkan kelas cetak dan tag @page jika komponen unmount
    useEffect(() => {
        return () => {
            afterPrintCleanupRef.current?.();
            document.body.classList.remove('sikas-canvas-printing');
            document.getElementById(CANVAS_PRINT_STYLE_ID)?.remove();
        };
    }, []);

    // Saat cetak PDF 16:9, tunggu seluruh data slide dimuat dan portal off-screen ter-render
    const handlePrint = useCallback(
        async (scope: 'all' | 'current' = 'all') => {
            if (isPreparingPrint) return;
            setPrintMenuOpen(false);

            const targetSlides =
                scope === 'current' && activeSlide ? [activeSlide] : deck.slides;
            if (targetSlides.length === 0) return;

            setIsPreparingPrint(true);
            notifyToast(
                scope === 'current'
                    ? 'Menyiapkan cetak PDF 16:9 untuk slide aktif...'
                    : `Menyiapkan cetak PDF 16:9 (${targetSlides.length} slide)...`,
                'info',
            );

            if (document.fullscreenElement) {
                await document.exitFullscreen().catch(() => undefined);
            }

            const tasks: Promise<void>[] = [];
            targetSlides.forEach((s) => {
                s.blocks.forEach((b) => {
                    tasks.push(fetchBlock(b, s, deck.context));
                });
            });
            await Promise.all(tasks);

            // Pasang aturan @page khusus 16:9 hanya selama cetak berlangsung
            document.getElementById(CANVAS_PRINT_STYLE_ID)?.remove();
            const pageStyle = document.createElement('style');
            pageStyle.id = CANVAS_PRINT_STYLE_ID;
            pageStyle.textContent = '@media print { @page { size: 13.333in 7.5in; margin: 0; } }';
            document.head.appendChild(pageStyle);
            document.body.classList.add('sikas-canvas-printing');
            setPrintScope(scope);

            const cleanup = () => {
                window.removeEventListener('afterprint', cleanup);
                document.body.classList.remove('sikas-canvas-printing');
                document.getElementById(CANVAS_PRINT_STYLE_ID)?.remove();
                setPrintScope(null);
                setIsPreparingPrint(false);
                afterPrintCleanupRef.current = null;
            };
            afterPrintCleanupRef.current = cleanup;
            window.addEventListener('afterprint', cleanup, { once: true });

            await new Promise<void>((resolve) => {
                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => resolve());
                });
            });
            await new Promise<void>((resolve) => window.setTimeout(resolve, 550));

            try {
                window.print();
            } catch {
                cleanup();
                notifyToast('Gagal membuka dialog cetak PDF.', 'error');
            }
        },
        [isPreparingPrint, activeSlide, deck.slides, deck.context, fetchBlock],
    );

    const getBlockEntry = useCallback(
        (blockKey: CanvasBlockKey, slide?: CanvasSlide) =>
            blockCache[cacheKeyOf(blockKey, slide ?? activeSlide, deck.context)],
        [blockCache, deck.context, activeSlide],
    );

    const updateContext = useCallback((patch: Partial<CanvasContextParams>) => {
        setDeck((prev) => ({ ...prev, context: { ...prev.context, ...patch } }));
    }, []);

    const updateTheme = useCallback((nextTheme: CanvasThemeKey) => {
        setDeck((prev) => ({ ...prev, theme: nextTheme, themeManual: true }));
    }, []);

    // Smart sync: ikuti perubahan Dark/Light Mode di navbar SIKAS
    useEffect(() => {
        if (typeof document === 'undefined' || typeof MutationObserver === 'undefined') return;
        const root = document.documentElement;
        const syncTheme = () => {
            const isDark = root.classList.contains('dark');
            setDeck((prev) => {
                if (isDark && prev.theme === 'aurora_light') {
                    return { ...prev, theme: 'midnight_obsidian', themeManual: false };
                }
                if (!isDark && prev.theme === 'midnight_obsidian') {
                    return { ...prev, theme: 'aurora_light', themeManual: false };
                }
                return prev;
            });
        };
        const observer = new MutationObserver(syncTheme);
        observer.observe(root, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    const togglePrivacy = useCallback(() => {
        setDeck((prev) => ({ ...prev, privacyMode: !prev.privacyMode }));
    }, []);

    const handleAddSlide = useCallback(
        (blockKey: CanvasBlockKey) => {
            const slide = createSlideForBlock(blockKey, sekolah.nama_sekolah, deck.context.year);
            setDeck((prev) => {
                const next = [...prev.slides];
                next.splice(activeIndex + 1, 0, slide);
                return { ...prev, slides: next };
            });
            setActiveIndex(activeIndex + 1);
            setDockTab('slides');
            notifyToast(`Slide "${slide.title}" ditambahkan.`, 'success');
        },
        [activeIndex, sekolah.nama_sekolah, deck.context.year],
    );

    const handleSplitActiveSlide = useCallback(
        (blockKey: CanvasBlockKey) => {
            if (!activeSlide || activeSlide.blocks.length >= 2) return;
            const firstMeta = CANVAS_BLOCK_MAP[activeSlide.blocks[0]];
            if (!firstMeta?.supportsSplit) return;

            setDeck((prev) => ({
                ...prev,
                slides: prev.slides.map((s, idx) =>
                    idx === activeIndex ? { ...s, blocks: [s.blocks[0], blockKey] } : s,
                ),
            }));
            setDockTab('slides');
            notifyToast(`Blok "${CANVAS_BLOCK_MAP[blockKey]?.label}" ditambahkan berdampingan.`, 'success');
        },
        [activeIndex, activeSlide],
    );

    const handleRemoveSplitBlock = useCallback((slideIndex: number) => {
        setDeck((prev) => ({
            ...prev,
            slides: prev.slides.map((s, idx) =>
                idx === slideIndex ? { ...s, blocks: [s.blocks[0]] } : s,
            ),
        }));
    }, []);

    const handleMoveSlide = useCallback((index: number, direction: 'up' | 'down') => {
        const target = direction === 'up' ? index - 1 : index + 1;
        setDeck((prev) => {
            if (target < 0 || target >= prev.slides.length) return prev;
            const next = [...prev.slides];
            const [moved] = next.splice(index, 1);
            next.splice(target, 0, moved);
            return { ...prev, slides: next };
        });
        setActiveIndex(target);
    }, []);

    const handleDuplicateSlide = useCallback((index: number) => {
        setDeck((prev) => {
            const orig = prev.slides[index];
            if (!orig) return prev;
            const copy = {
                ...orig,
                id: makeSlideId(),
                title: `${orig.title} (Salinan)`,
                blocks: [...orig.blocks],
                notes: orig.notes ? orig.notes.map((n) => ({ ...n, id: makeSlideId('note') })) : undefined,
            };
            const next = [...prev.slides];
            next.splice(index + 1, 0, copy);
            return { ...prev, slides: next };
        });
        setActiveIndex(index + 1);
    }, []);

    const handleDeleteSlide = useCallback((index: number) => {
        setDeck((prev) => {
            if (prev.slides.length <= 1) return prev;
            const next = prev.slides.filter((_, idx) => idx !== index);
            return { ...prev, slides: next };
        });
        setActiveIndex((prev) => Math.max(0, prev >= index ? prev - 1 : prev));
    }, []);

    const handleApplyPreset = useCallback(
        (presetId: string) => {
            const slides = buildSlidesFromPreset(presetId, sekolah.nama_sekolah, deck.context.year);
            setDeck((prev) => ({ ...prev, slides }));
            setActiveIndex(0);
            setDockTab('slides');
            notifyToast('Preset rapat berhasil diterapkan.', 'success');
        },
        [sekolah.nama_sekolah, deck.context.year],
    );

    const handleResetDraft = useCallback(() => {
        const fresh = createDefaultDeck(sekolah.nama_sekolah, defaultYear, defaultVariant);
        setDeck(fresh);
        setActiveIndex(0);
        setDockTab('slides');
        notifyToast('Draf Canvas dikembalikan ke preset bawaan.', 'info');
    }, [sekolah.nama_sekolah, defaultYear, defaultVariant]);

    const handleUpdateNotes = useCallback((slideId: string, notes: CanvasNoteItem[]) => {
        setDeck((prev) => ({
            ...prev,
            slides: prev.slides.map((s) => (s.id === slideId ? { ...s, notes } : s)),
        }));
    }, []);

    const handleUpdateSlideReportConfig = useCallback(
        (slideId: string, patch: Partial<CanvasSlideReportConfig>) => {
            setDeck((prev) => ({
                ...prev,
                slides: prev.slides.map((s) =>
                    s.id === slideId
                        ? { ...s, reportConfig: { ...(s.reportConfig ?? {}), ...patch } }
                        : s,
                ),
            }));
        },
        [],
    );

    const handleUpdateSlideField = useCallback(
        (patch: Partial<{ title: string; subtitle: string; presenter: string; meetingDate: string; closingMessage: string }>) => {
            setDeck((prev) => ({
                ...prev,
                slides: prev.slides.map((s, idx) => (idx === activeIndex ? { ...s, ...patch } : s)),
            }));
        },
        [activeIndex],
    );

    // Tutup modal drilldown dengan Escape
    useEffect(() => {
        if (!drilldown) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setDrilldown(null);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [drilldown]);

    const canSplitActiveSlide = Boolean(
        activeSlide &&
            activeSlide.blocks.length === 1 &&
            CANVAS_BLOCK_MAP[activeSlide.blocks[0]]?.supportsSplit,
    );

    const supportsTahapBulan = Boolean(
        activeSlide?.blocks.some((k) => CANVAS_BLOCK_MAP[k]?.supportsTahapBulan),
    );

    const isFullBleed =
        activeSlide?.blocks.length === 1 &&
        (activeSlide.blocks[0] === 'cover_sekolah' || activeSlide.blocks[0] === 'penutup_pengesahan');

    return (
        <AuthenticatedLayout>
            <Head title="SIKAS Canvas — Presentasi Interaktif" />

            {/* Studio UI (disembunyikan saat print) */}
            <div className="space-y-4 pb-6 print:hidden">
                {/* Hero Header Neo-Bento */}
                <div className="sikas-canvas-hero relative z-30 overflow-visible p-5 ring-1 ring-white/10">
                    <div className="pointer-events-none absolute inset-0 overflow-hidden rounded-[inherit]">
                        <div className="absolute -right-16 -top-16 h-56 w-56 rounded-full bg-violet-500/25 blur-3xl" />
                        <div className="absolute -bottom-20 left-24 h-48 w-48 rounded-full bg-lime-400/20 blur-3xl" />
                    </div>

                    <div className="relative z-30 flex flex-wrap items-center justify-between gap-4">
                        <div className="flex min-w-0 items-center gap-3.5">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-lime-400 text-slate-950 shadow">
                                <Presentation className="h-6 w-6" />
                            </div>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-xl font-extrabold tracking-tight text-white">SIKAS Canvas</h1>
                                    <span className="rounded-full bg-lime-400/20 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-lime-300 ring-1 ring-lime-400/30">
                                        Live Neo-Bento
                                    </span>
                                </div>
                                <p className="mt-0.5 text-xs text-white/75">
                                    Studio &amp; panggung presentasi interaktif lintas 5 varian BOSP/BOSDA, PBD &amp; Sarpras.
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={handleResetDraft}
                                className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-white/20 bg-white/10 px-3 text-xs font-bold text-white transition hover:bg-white/20"
                            >
                                <RotateCcw className="h-3.5 w-3.5" />
                                Reset
                            </button>
                            <div ref={printMenuRef} className="relative">
                                <button
                                    type="button"
                                    disabled={isPreparingPrint}
                                    onClick={() => setPrintMenuOpen((prev) => !prev)}
                                    className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-white/20 bg-white/10 px-3 text-xs font-bold text-white transition hover:bg-white/20 disabled:opacity-60"
                                >
                                    {isPreparingPrint ? (
                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        <Printer className="h-3.5 w-3.5" />
                                    )}
                                    <span>{isPreparingPrint ? 'Menyiapkan...' : 'Cetak PDF 16:9'}</span>
                                    <ChevronDown className="h-3.5 w-3.5 opacity-80" />
                                </button>

                                {printMenuOpen && (
                                    <div className="absolute right-0 top-11 z-50 w-56 overflow-hidden rounded-2xl bg-white p-1.5 text-slate-800 shadow-2xl ring-1 ring-slate-200/90 dark:bg-[#1e1b33] dark:text-slate-100 dark:ring-white/15">
                                        <button
                                            type="button"
                                            onClick={() => void handlePrint('all')}
                                            className="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-xs font-bold transition hover:bg-indigo-50 dark:hover:bg-white/10"
                                        >
                                            <span>Cetak Semua Slide</span>
                                            <span className="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-extrabold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-200">
                                                {deck.slides.length} slide
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => void handlePrint('current')}
                                            className="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-xs font-bold transition hover:bg-indigo-50 dark:hover:bg-white/10"
                                        >
                                            <span>Cetak Slide Ini Saja</span>
                                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                Slide {activeIndex + 1}
                                            </span>
                                        </button>
                                    </div>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsPresenting(true)}
                                className="sikas-canvas-cta inline-flex h-9 items-center gap-1.5 rounded-xl px-4 text-xs shadow"
                            >
                                <Play className="h-3.5 w-3.5 fill-slate-950" />
                                Mulai Presentasi
                            </button>
                        </div>
                    </div>

                    {/* Bar Kontrol Konteks Live */}
                    <div className="relative z-10 mt-4 flex flex-wrap items-center gap-2 border-t border-white/15 pt-3.5">
                        <select
                            value={deck.context.year}
                            onChange={(e) => updateContext({ year: Number(e.target.value) })}
                            className="h-8 rounded-xl border border-white/20 bg-white/10 py-0 pl-3 pr-8 text-xs font-bold leading-none text-white focus:border-lime-300 focus:ring-lime-300"
                        >
                            {years.map((y) => (
                                <option key={y} value={y} className="bg-white text-slate-900 dark:bg-[#18162a] dark:text-slate-100">
                                    TA {y}
                                </option>
                            ))}
                        </select>

                        <select
                            value={deck.context.variant}
                            onChange={(e) => updateContext({ variant: e.target.value as CanvasVariantKey })}
                            className="h-8 rounded-xl border border-white/20 bg-white/10 py-0 pl-3 pr-8 text-xs font-bold leading-none text-white focus:border-lime-300 focus:ring-lime-300"
                        >
                            {variants.map((v) => (
                                <option key={v.key} value={v.key} className="bg-white text-slate-900 dark:bg-[#18162a] dark:text-slate-100">
                                    {v.title}
                                </option>
                            ))}
                        </select>

                        <div className="inline-flex rounded-xl border border-white/15 bg-white/10 p-0.5 text-[11px] font-bold">
                            <button
                                type="button"
                                onClick={() => updateContext({ rkasMode: 'awal' })}
                                className={`rounded-lg px-2.5 py-1 transition ${
                                    deck.context.rkasMode === 'awal'
                                        ? 'bg-lime-400 text-slate-950'
                                        : 'text-white/80 hover:text-white'
                                }`}
                            >
                                RKAS Awal
                            </button>
                            <button
                                type="button"
                                onClick={() => updateContext({ rkasMode: 'perubahan' })}
                                className={`rounded-lg px-2.5 py-1 transition ${
                                    deck.context.rkasMode === 'perubahan'
                                        ? 'bg-lime-400 text-slate-950'
                                        : 'text-white/80 hover:text-white'
                                }`}
                            >
                                Perubahan
                                {activeVariantInfo && !activeVariantInfo.has_perubahan ? ' (—)' : ''}
                            </button>
                        </div>

                        <div className="mx-0.5 hidden h-5 w-px bg-white/20 sm:block" />

                        {/* 3 Tema Instan */}
                        <div className="flex flex-wrap items-center gap-1.5">
                            {CANVAS_THEME_LIST.map((t) => (
                                <button
                                    key={t.key}
                                    type="button"
                                    onClick={() => updateTheme(t.key)}
                                    className={`inline-flex h-8 items-center gap-1.5 rounded-xl border px-2.5 text-[11px] font-bold transition ${
                                        deck.theme === t.key
                                            ? 'border-lime-400 bg-white/20 text-white'
                                            : 'border-white/15 bg-white/5 text-white/75 hover:bg-white/15'
                                    }`}
                                >
                                    <span
                                        className="h-3.5 w-3.5 rounded-full border border-white/50"
                                        style={{ background: t.swatch }}
                                    />
                                    {t.shortLabel}
                                </button>
                            ))}
                        </div>

                        <button
                            type="button"
                            onClick={togglePrivacy}
                            className={`ml-auto inline-flex h-8 items-center gap-1.5 rounded-xl px-3 text-[11px] font-bold transition ${
                                deck.privacyMode
                                    ? 'bg-amber-400 text-slate-950'
                                    : 'border border-white/20 bg-white/10 text-white hover:bg-white/20'
                            }`}
                        >
                            {deck.privacyMode ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                            {deck.privacyMode ? 'Mode Privasi ON' : 'Privasi'}
                        </button>
                    </div>
                </div>

                {/* Workspace 2 Panel Lega: Dock 310px | Kanvas Slide 16:9 (~76% lebar) */}
                <div className="sikas-canvas-workspace">
                    {/* Panel Kiri: Studio Dock 3-Tab (Slide | Blok | Preset) */}
                    <CanvasStudioSidebar
                        tab={dockTab}
                        onChangeTab={setDockTab}
                        slides={deck.slides}
                        activeIndex={activeIndex}
                        canSplitActiveSlide={canSplitActiveSlide}
                        onSelectSlide={setActiveIndex}
                        onMoveSlide={handleMoveSlide}
                        onDuplicateSlide={handleDuplicateSlide}
                        onDeleteSlide={handleDeleteSlide}
                        onRemoveSplitBlock={handleRemoveSplitBlock}
                        onAddBlankNoteSlide={() => handleAddSlide('catatan_rapat')}
                        onAddSlide={handleAddSlide}
                        onSplitActiveSlide={handleSplitActiveSlide}
                        onApplyPreset={handleApplyPreset}
                    />

                    {/* Panel Kanan: Inspector + Pratinjau Slide 16:9 Lega */}
                    <div className="flex min-w-0 flex-col gap-3">
                        {activeSlide && (
                            <div className="sikas-card flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-white/95 px-3.5 py-2.5 shadow-sm dark:border-white/[0.08] dark:bg-[#15131f]">
                                <div className="flex shrink-0 items-center gap-1">
                                    <button
                                        type="button"
                                        disabled={activeIndex === 0}
                                        onClick={() => setActiveIndex(Math.max(0, activeIndex - 1))}
                                        className="flex h-8 w-8 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-600 transition hover:bg-slate-100 disabled:opacity-35 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-300 dark:hover:bg-[#26233a] dark:hover:text-white"
                                        aria-label="Slide sebelumnya"
                                    >
                                        <ChevronLeft className="h-4 w-4" />
                                    </button>
                                    <span className="sikas-num rounded-xl bg-indigo-100 px-2.5 py-1.5 text-[11px] font-extrabold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-200 dark:ring-1 dark:ring-indigo-400/30">
                                        Slide {activeIndex + 1} / {deck.slides.length}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={activeIndex === deck.slides.length - 1}
                                        onClick={() => setActiveIndex(Math.min(deck.slides.length - 1, activeIndex + 1))}
                                        className="flex h-8 w-8 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-600 transition hover:bg-slate-100 disabled:opacity-35 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-300 dark:hover:bg-[#26233a] dark:hover:text-white"
                                        aria-label="Slide berikutnya"
                                    >
                                        <ChevronRight className="h-4 w-4" />
                                    </button>
                                </div>

                                <input
                                    type="text"
                                    value={activeSlide.title}
                                    onChange={(e) => handleUpdateSlideField({ title: e.target.value })}
                                    className="min-w-[180px] flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-800 placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-lime-400/50 dark:focus:bg-[#232036]"
                                    placeholder="Judul slide..."
                                />

                                {supportsTahapBulan && (
                                    <div className="flex shrink-0 items-center gap-1.5">
                                        <select
                                            value={deck.context.tahap}
                                            onChange={(e) =>
                                                updateContext({ tahap: e.target.value as CanvasTahap, bulan: 'Semua' })
                                            }
                                            className="h-8 rounded-xl border border-slate-200 bg-slate-50 py-0 pl-2.5 pr-7 text-[11px] font-bold leading-none text-slate-700 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-200"
                                        >
                                            <option value="all">Semua Tahap</option>
                                            <option value="1">Tahap 1</option>
                                            <option value="2">Tahap 2</option>
                                        </select>
                                        <select
                                            value={deck.context.bulan}
                                            onChange={(e) => updateContext({ bulan: e.target.value })}
                                            className="h-8 rounded-xl border border-slate-200 bg-slate-50 py-0 pl-2.5 pr-7 text-[11px] font-bold leading-none text-slate-700 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-200"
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

                                {activeSlide.blocks.length === 2 ? (
                                    <span className="inline-flex shrink-0 items-center gap-1 rounded-xl bg-lime-100 px-2.5 py-1.5 text-[10.5px] font-extrabold text-slate-900 ring-1 ring-lime-300 dark:bg-lime-400/20 dark:text-lime-200 dark:ring-lime-400/35">
                                        <Columns2 className="h-3 w-3" />
                                        Split 2 Blok
                                    </span>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => setDockTab('blocks')}
                                        className="inline-flex shrink-0 items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 transition hover:border-indigo-300 hover:bg-indigo-50 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-200 dark:hover:border-lime-400/40 dark:hover:bg-[#26233a]"
                                    >
                                        <Plus className="h-3.5 w-3.5" />
                                        Blok
                                    </button>
                                )}
                            </div>
                        )}

                        {/* Extra fields khusus Cover / Penutup */}
                        {activeSlide?.blocks[0] === 'cover_sekolah' && (
                            <div className="sikas-card grid grid-cols-1 gap-2.5 rounded-2xl border border-slate-200/80 bg-white/95 p-3 shadow-sm dark:border-white/[0.08] dark:bg-[#15131f] sm:grid-cols-3">
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">
                                        Subjudul Sampul
                                    </label>
                                    <input
                                        type="text"
                                        value={activeSlide.subtitle ?? ''}
                                        onChange={(e) => handleUpdateSlideField({ subtitle: e.target.value })}
                                        className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-800 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-100 dark:focus:border-lime-400/50 dark:focus:bg-[#232036]"
                                        placeholder="Subjudul sampul..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">
                                        Pemateri
                                    </label>
                                    <input
                                        type="text"
                                        value={activeSlide.presenter ?? ''}
                                        onChange={(e) => handleUpdateSlideField({ presenter: e.target.value })}
                                        className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-800 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-100 dark:focus:border-lime-400/50 dark:focus:bg-[#232036]"
                                        placeholder="Nama pemateri..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">
                                        Tanggal Rapat
                                    </label>
                                    <input
                                        type="text"
                                        value={activeSlide.meetingDate ?? ''}
                                        onChange={(e) => handleUpdateSlideField({ meetingDate: e.target.value })}
                                        className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-800 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-100 dark:focus:border-lime-400/50 dark:focus:bg-[#232036]"
                                        placeholder="Tanggal rapat..."
                                    />
                                </div>
                            </div>
                        )}

                        {activeSlide?.blocks[0] === 'penutup_pengesahan' && (
                            <div className="sikas-card rounded-2xl border border-slate-200/80 bg-white/95 p-3 shadow-sm dark:border-white/[0.08] dark:bg-[#15131f]">
                                <label className="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">
                                    Pesan Penutup Rapat
                                </label>
                                <input
                                    type="text"
                                    value={activeSlide.closingMessage ?? ''}
                                    onChange={(e) => handleUpdateSlideField({ closingMessage: e.target.value })}
                                    className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-800 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1d1b2d] dark:text-slate-100 dark:focus:border-lime-400/50 dark:focus:bg-[#232036]"
                                    placeholder="Pesan penutup rapat..."
                                />
                            </div>
                        )}

                        {/* Kanvas Slide 16:9 Live Preview Lega */}
                        {activeSlide && (
                            <div
                                className={`flex min-h-[540px] flex-col overflow-hidden rounded-[26px] border border-slate-200/80 p-5 shadow-lg dark:border-white/[0.1] dark:shadow-[0_24px_60px_-24px_rgba(0,0,0,0.85)] ${theme.slideBg}`}
                            >
                                {!isFullBleed && (
                                    <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2 px-1">
                                        <div>
                                            <div className={`text-[10.5px] font-bold uppercase tracking-wider ${theme.muted}`}>
                                                TA {deck.context.year} • {variantTitle} •{' '}
                                                {deck.context.rkasMode === 'perubahan' ? 'RKAS Perubahan' : 'RKAS Awal'}
                                            </div>
                                            <h2 className={`text-xl font-extrabold tracking-tight ${theme.heading}`}>
                                                {activeSlide.title}
                                            </h2>
                                        </div>
                                        <span className={`rounded-full px-3 py-1 text-[10px] uppercase tracking-wider ${theme.accentPill}`}>
                                            {activeSlide.blocks.length === 2 ? 'Split Bento' : '16:9 Live'}
                                        </span>
                                    </div>
                                )}

                                <div
                                    className={`grid min-h-0 flex-1 gap-3.5 ${
                                        activeSlide.blocks.length === 2 ? 'grid-cols-1 xl:grid-cols-2' : 'grid-cols-1'
                                    }`}
                                >
                                    {activeSlide.blocks.map((blockKey) => (
                                        <div key={blockKey} className="h-full min-h-0">
                                            <CanvasBlockRenderer
                                                blockKey={blockKey}
                                                slide={activeSlide}
                                                entry={getBlockEntry(blockKey, activeSlide)}
                                                theme={theme}
                                                year={deck.context.year}
                                                variant={deck.context.variant}
                                                variantTitle={variantTitle}
                                                rkasMode={deck.context.rkasMode}
                                                privacyMode={deck.privacyMode}
                                                compact={activeSlide.blocks.length === 2}
                                                onRetry={() => void fetchBlock(blockKey, activeSlide, deck.context, true)}
                                                onSelectVariant={(v) => updateContext({ variant: v })}
                                                onDrilldown={setDrilldown}
                                                onUpdateNotes={(notes) => handleUpdateNotes(activeSlide.id, notes)}
                                                onUpdateReportConfig={(patch) =>
                                                    handleUpdateSlideReportConfig(activeSlide.id, patch)
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>

                                {!isFullBleed && (
                                    <div className={`mt-2.5 flex items-center justify-between border-t px-1 pt-2 text-[10px] font-semibold ${theme.divider} ${theme.muted}`}>
                                        <span>{sekolah.nama_sekolah} • NPSN {sekolah.npsn}</span>
                                        <span>SIKAS Executive Report Deck • Slide {activeIndex + 1} dari {deck.slides.length}</span>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Panggung Presentasi Fullscreen */}
            <CanvasPresentationStage
                open={isPresenting}
                sekolah={sekolah}
                slides={deck.slides}
                activeIndex={activeIndex}
                themeKey={deck.theme}
                context={deck.context}
                variantTitle={variantTitle}
                privacyMode={deck.privacyMode}
                getBlockEntry={getBlockEntry}
                onRetryBlock={(blockKey, slide) => void fetchBlock(blockKey, slide, deck.context, true)}
                onSetActiveIndex={setActiveIndex}
                onChangeTheme={updateTheme}
                onChangeContext={updateContext}
                onTogglePrivacy={togglePrivacy}
                onUpdateNotes={handleUpdateNotes}
                onUpdateSlideReportConfig={handleUpdateSlideReportConfig}
                onDrilldown={setDrilldown}
                onPrint={(scope) => void handlePrint(scope)}
                isPreparingPrint={isPreparingPrint}
                onClose={() => setIsPresenting(false)}
                hasOpenModal={Boolean(drilldown)}
            />

            {/* Modal Drill-down Interaktif */}
            <CanvasDrilldownModal
                payload={drilldown}
                privacyMode={deck.privacyMode}
                onClose={() => setDrilldown(null)}
            />

            {/* Portal Cetak PDF 16:9 (di-mount ke document.body hanya saat mencetak agar dimensi ApexCharts akurat) */}
            {printScope !== null &&
                typeof document !== 'undefined' &&
                createPortal(
                    <div className="sikas-canvas-print-deck">
                        {(printScope === 'current' && activeSlide ? [activeSlide] : deck.slides).map((s, idx, list) => {
                            const printFullBleed =
                                s.blocks.length === 1 &&
                                (s.blocks[0] === 'cover_sekolah' || s.blocks[0] === 'penutup_pengesahan');
                            const isFlowTable =
                                s.blocks.length === 1 && FLOW_PRINT_BLOCKS.has(s.blocks[0]);
                            const pageLabel =
                                printScope === 'current'
                                    ? `${activeIndex + 1} / ${deck.slides.length}`
                                    : `${idx + 1} / ${list.length}`;

                            return (
                                <div
                                    key={`print_${s.id}`}
                                    className={`canvas-print-slide flex flex-col p-7 ${
                                        isFlowTable ? 'canvas-print-slide-flow' : ''
                                    } ${theme.slideBg}`}
                                >
                                    {!printFullBleed && (
                                        <div className="mb-3.5 flex items-center justify-between">
                                            <div>
                                                <div className={`text-xs font-bold uppercase tracking-wider ${theme.muted}`}>
                                                    {sekolah.nama_sekolah} • TA {deck.context.year} • {variantTitle}
                                                </div>
                                                <h2 className={`text-2xl font-extrabold ${theme.heading}`}>{s.title}</h2>
                                            </div>
                                            <span className={`rounded-full px-3 py-1 text-xs ${theme.accentPill}`}>
                                                {pageLabel}
                                            </span>
                                        </div>
                                    )}
                                    <div
                                        className={`grid min-h-0 flex-1 gap-4 ${
                                            s.blocks.length === 2 ? 'grid-cols-2' : 'grid-cols-1'
                                        }`}
                                    >
                                        {s.blocks.map((blockKey) => (
                                            <CanvasBlockRenderer
                                                key={`print_${s.id}_${blockKey}`}
                                                blockKey={blockKey}
                                                slide={s}
                                                entry={getBlockEntry(blockKey, s)}
                                                theme={theme}
                                                year={deck.context.year}
                                                variant={deck.context.variant}
                                                variantTitle={variantTitle}
                                                rkasMode={deck.context.rkasMode}
                                                privacyMode={deck.privacyMode}
                                                compact={s.blocks.length === 2}
                                                readOnly
                                            />
                                        ))}
                                    </div>
                                    {!printFullBleed && (
                                        <div className={`mt-3 flex items-center justify-between border-t pt-2 text-[10px] font-semibold ${theme.divider} ${theme.muted}`}>
                                            <span>{sekolah.nama_sekolah} • NPSN {sekolah.npsn}</span>
                                            <span>SIKAS Executive Report Deck • Halaman {pageLabel}</span>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>,
                    document.body,
                )}
        </AuthenticatedLayout>
    );
}
