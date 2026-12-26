import {
    ArrowDown,
    ArrowUp,
    Columns2,
    Copy,
    Layers,
    LayoutGrid,
    Plus,
    Search,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { CANVAS_BLOCK_MAP, CANVAS_BLOCKS, CANVAS_PRESETS } from '../catalog';
import { CanvasBlockKey, CanvasCategory, CanvasSlide } from '../types';

export type StudioDockTab = 'slides' | 'blocks' | 'presets';

interface CanvasStudioSidebarProps {
    tab: StudioDockTab;
    onChangeTab: (tab: StudioDockTab) => void;
    slides: CanvasSlide[];
    activeIndex: number;
    canSplitActiveSlide: boolean;
    onSelectSlide: (index: number) => void;
    onMoveSlide: (index: number, direction: 'up' | 'down') => void;
    onDuplicateSlide: (index: number) => void;
    onDeleteSlide: (index: number) => void;
    onRemoveSplitBlock: (slideIndex: number) => void;
    onAddBlankNoteSlide: () => void;
    onAddSlide: (blockKey: CanvasBlockKey) => void;
    onSplitActiveSlide: (blockKey: CanvasBlockKey) => void;
    onApplyPreset: (presetId: string) => void;
}

const ACCENT_DOT: Record<string, string> = {
    violet: 'bg-indigo-500',
    lime: 'bg-lime-500',
    mint: 'bg-emerald-500',
    amber: 'bg-amber-500',
    sky: 'bg-sky-500',
    rose: 'bg-rose-500',
    emerald: 'bg-teal-600',
};

export default function CanvasStudioSidebar({
    tab,
    onChangeTab,
    slides,
    activeIndex,
    canSplitActiveSlide,
    onSelectSlide,
    onMoveSlide,
    onDuplicateSlide,
    onDeleteSlide,
    onRemoveSplitBlock,
    onAddBlankNoteSlide,
    onAddSlide,
    onSplitActiveSlide,
    onApplyPreset,
}: CanvasStudioSidebarProps) {
    const [search, setSearch] = useState('');

    const groupedBlocks = useMemo(() => {
        const q = search.trim().toLowerCase();
        const filtered = CANVAS_BLOCKS.filter(
            (b) =>
                !q ||
                b.label.toLowerCase().includes(q) ||
                b.shortDesc.toLowerCase().includes(q) ||
                b.category.toLowerCase().includes(q),
        );

        const groups = new Map<CanvasCategory, typeof CANVAS_BLOCKS>();
        for (const item of filtered) {
            const list = groups.get(item.category) ?? [];
            list.push(item);
            groups.set(item.category, list);
        }
        return Array.from(groups.entries());
    }, [search]);

    const tabs: Array<{ key: StudioDockTab; label: string; count: number; icon: typeof Layers }> = [
        { key: 'slides', label: 'Slide', count: slides.length, icon: Layers },
        { key: 'blocks', label: 'Blok', count: CANVAS_BLOCKS.length, icon: LayoutGrid },
        { key: 'presets', label: 'Preset', count: CANVAS_PRESETS.length, icon: Sparkles },
    ];

    return (
        <div className="sikas-card flex h-full min-h-[520px] flex-col overflow-hidden rounded-[26px] border border-slate-200/80 bg-white/95 p-3.5 shadow-sm dark:border-white/[0.08] dark:bg-[#15131f] lg:h-[calc(100vh-225px)] lg:min-h-[560px]">
            {/* 3-Tab Switcher */}
            <div className="grid grid-cols-3 gap-1 rounded-2xl bg-slate-100 p-1 dark:bg-[#0f0d18] dark:ring-1 dark:ring-white/[0.06]">
                {tabs.map((item) => {
                    const Icon = item.icon;
                    const active = tab === item.key;
                    return (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => onChangeTab(item.key)}
                            className={`flex min-w-0 items-center justify-center gap-1 rounded-xl px-1.5 py-2 text-[11px] font-bold transition ${
                                active
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-[#232036] dark:text-white dark:ring-1 dark:ring-white/10'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'
                            }`}
                        >
                            <Icon className="h-3.5 w-3.5 shrink-0" />
                            <span className="truncate">{item.label}</span>
                            <span
                                className={`sikas-num shrink-0 rounded-full px-1.5 py-0.5 text-[9.5px] font-extrabold leading-none ${
                                    active
                                        ? 'bg-lime-300 text-slate-950 dark:bg-lime-400 dark:text-slate-950'
                                        : 'bg-slate-200/90 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                }`}
                            >
                                {item.count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Tab 1: Daftar Urutan Slide */}
            {tab === 'slides' && (
                <>
                    <div className="sikas-scroll mt-3 flex-1 space-y-2 overflow-y-auto pr-1">
                        {slides.map((slide, idx) => {
                            const active = idx === activeIndex;
                            const primaryMeta = CANVAS_BLOCK_MAP[slide.blocks[0]];
                            const secondaryMeta = slide.blocks[1] ? CANVAS_BLOCK_MAP[slide.blocks[1]] : null;

                            return (
                                <div
                                    key={slide.id}
                                    onClick={() => onSelectSlide(idx)}
                                    className={`cursor-pointer rounded-2xl border p-2.5 transition ${
                                        active
                                            ? 'border-indigo-500 bg-indigo-50/75 ring-2 ring-indigo-500/15 dark:border-lime-400/60 dark:bg-indigo-500/[0.14] dark:ring-lime-400/15'
                                            : 'border-slate-200/80 bg-slate-50/70 hover:border-slate-300 hover:bg-white dark:border-white/[0.07] dark:bg-[#1c1a2b]/90 dark:hover:border-white/15 dark:hover:bg-[#232036]'
                                    }`}
                                >
                                    <div className="flex items-start gap-2">
                                        <span
                                            className={`sikas-num flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-[10.5px] font-extrabold ${
                                                active
                                                    ? 'bg-indigo-600 text-white dark:bg-lime-400 dark:text-slate-950'
                                                    : 'bg-slate-200 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                            }`}
                                        >
                                            {idx + 1}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                                {slide.title}
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-1">
                                                <span className="max-w-full truncate rounded-md bg-white px-1.5 py-0.5 text-[9.5px] font-bold text-slate-600 ring-1 ring-slate-200 dark:bg-white/[0.07] dark:text-slate-300 dark:ring-white/10">
                                                    {primaryMeta?.label ?? slide.blocks[0]}
                                                </span>
                                                {secondaryMeta && (
                                                    <span className="inline-flex max-w-full items-center gap-1 rounded-md bg-lime-100 px-1.5 py-0.5 text-[9.5px] font-extrabold text-slate-900 ring-1 ring-lime-300 dark:bg-lime-400/20 dark:text-lime-200 dark:ring-lime-400/35">
                                                        <Columns2 className="h-2.5 w-2.5 shrink-0" />
                                                        <span className="truncate">{secondaryMeta.label}</span>
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                onRemoveSplitBlock(idx);
                                                            }}
                                                            className="shrink-0 rounded hover:bg-lime-300 dark:hover:bg-lime-400/40"
                                                            aria-label="Hapus blok split"
                                                        >
                                                            <X className="h-2.5 w-2.5" />
                                                        </button>
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="mt-2 flex items-center justify-between border-t border-slate-200/70 pt-1.5 dark:border-white/[0.07]">
                                        <span className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                            {slide.blocks.length === 2 ? 'Split 2' : 'Penuh'}
                                        </span>
                                        <div className="flex items-center gap-1">
                                            <button
                                                type="button"
                                                disabled={idx === 0}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    onMoveSlide(idx, 'up');
                                                }}
                                                className="rounded-lg p-1 text-slate-500 transition hover:bg-slate-200 disabled:opacity-30 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                                aria-label="Geser naik"
                                            >
                                                <ArrowUp className="h-3 w-3" />
                                            </button>
                                            <button
                                                type="button"
                                                disabled={idx === slides.length - 1}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    onMoveSlide(idx, 'down');
                                                }}
                                                className="rounded-lg p-1 text-slate-500 transition hover:bg-slate-200 disabled:opacity-30 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                                aria-label="Geser turun"
                                            >
                                                <ArrowDown className="h-3 w-3" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    onDuplicateSlide(idx);
                                                }}
                                                className="rounded-lg p-1 text-slate-500 transition hover:bg-slate-200 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                                aria-label="Duplikat slide"
                                            >
                                                <Copy className="h-3 w-3" />
                                            </button>
                                            <button
                                                type="button"
                                                disabled={slides.length <= 1}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    onDeleteSlide(idx);
                                                }}
                                                className="rounded-lg p-1 text-rose-500 transition hover:bg-rose-100 disabled:opacity-30 dark:text-rose-400 dark:hover:bg-rose-500/15"
                                                aria-label="Hapus slide"
                                            >
                                                <Trash2 className="h-3 w-3" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-3 grid grid-cols-2 gap-2 border-t border-slate-200/80 pt-3 dark:border-white/[0.08]">
                        <button
                            type="button"
                            onClick={() => onChangeTab('blocks')}
                            className="sikas-canvas-cta inline-flex items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-[11px]"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Tambah Blok
                        </button>
                        <button
                            type="button"
                            onClick={onAddBlankNoteSlide}
                            className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-2.5 py-2 text-[11px] font-bold text-white transition hover:bg-indigo-600 dark:bg-white/10 dark:text-slate-100 dark:ring-1 dark:ring-white/10 dark:hover:bg-indigo-500/30"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Catatan
                        </button>
                    </div>
                </>
            )}

            {/* Tab 2: Katalog Blok */}
            {tab === 'blocks' && (
                <>
                    <div className="relative mt-3">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400 dark:text-slate-500" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari blok data..."
                            className="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-8 pr-3 text-xs font-medium text-slate-800 placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-indigo-400 dark:border-white/10 dark:bg-[#1c1a2b] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-lime-400/50 dark:focus:bg-[#221f35]"
                        />
                    </div>

                    <div className="sikas-scroll mt-3 flex-1 space-y-4 overflow-y-auto pr-1">
                        {groupedBlocks.map(([category, items]) => (
                            <div key={category}>
                                <div className="mb-1.5 px-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    {category}
                                </div>
                                <div className="space-y-1.5">
                                    {items.map((item) => (
                                        <div
                                            key={item.key}
                                            className="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-2.5 transition hover:border-indigo-300 hover:bg-indigo-50/40 dark:border-white/[0.07] dark:bg-[#1c1a2b]/90 dark:hover:border-lime-400/40 dark:hover:bg-[#232036]"
                                        >
                                            <div className="flex items-start gap-2">
                                                <span
                                                    className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${ACCENT_DOT[item.accent] ?? 'bg-indigo-500'}`}
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <div className="truncate text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                                        {item.label}
                                                    </div>
                                                    <p className="mt-0.5 line-clamp-2 text-[10.5px] leading-snug text-slate-500 dark:text-slate-400">
                                                        {item.shortDesc}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-2 flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => onAddSlide(item.key)}
                                                    className="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-slate-900 px-2.5 py-1.5 text-[10.5px] font-bold text-white transition hover:bg-indigo-600 dark:bg-indigo-500/25 dark:text-indigo-200 dark:ring-1 dark:ring-indigo-400/30 dark:hover:bg-indigo-500/40"
                                                >
                                                    <Plus className="h-3 w-3" />
                                                    Slide Baru
                                                </button>
                                                {item.supportsSplit && canSplitActiveSlide && (
                                                    <button
                                                        type="button"
                                                        onClick={() => onSplitActiveSlide(item.key)}
                                                        className="inline-flex items-center justify-center gap-1 rounded-xl border border-lime-400 bg-lime-100 px-2.5 py-1.5 text-[10.5px] font-extrabold text-slate-900 transition hover:bg-lime-200 dark:border-lime-400/40 dark:bg-lime-400/15 dark:text-lime-200 dark:hover:bg-lime-400/25"
                                                        title="Gabungkan berdampingan dengan slide aktif"
                                                    >
                                                        <Columns2 className="h-3 w-3" />
                                                        Split
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                </>
            )}

            {/* Tab 3: Preset Rapat 1-Klik */}
            {tab === 'presets' && (
                <div className="sikas-scroll mt-3 flex-1 space-y-2.5 overflow-y-auto pr-1">
                    {CANVAS_PRESETS.map((preset) => (
                        <div
                            key={preset.id}
                            className="rounded-2xl border border-slate-200/80 bg-gradient-to-br from-slate-50 to-white p-3.5 transition hover:border-indigo-300 dark:border-white/[0.08] dark:from-[#1d1b2d] dark:to-[#161423] dark:hover:border-lime-400/40"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="rounded-full bg-indigo-100 px-2 py-0.5 text-[10px] font-extrabold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 dark:ring-1 dark:ring-indigo-400/30">
                                    {preset.badge}
                                </span>
                            </div>
                            <h4 className="mt-2 text-xs font-extrabold text-slate-900 dark:text-slate-100">{preset.title}</h4>
                            <p className="mt-1 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{preset.description}</p>
                            <button
                                type="button"
                                onClick={() => onApplyPreset(preset.id)}
                                className="sikas-canvas-cta mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-[11px]"
                            >
                                <Sparkles className="h-3.5 w-3.5" />
                                Terapkan Preset
                            </button>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
