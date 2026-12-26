import { ArrowDown, ArrowUp, Columns2, Copy, Plus, Trash2, X } from 'lucide-react';
import { CANVAS_BLOCK_MAP } from '../catalog';
import { CanvasSlide } from '../types';

interface CanvasSlideFilmstripProps {
    slides: CanvasSlide[];
    activeIndex: number;
    onSelect: (index: number) => void;
    onMove: (index: number, direction: 'up' | 'down') => void;
    onDuplicate: (index: number) => void;
    onDelete: (index: number) => void;
    onRemoveSplitBlock: (slideIndex: number) => void;
    onAddBlankNoteSlide: () => void;
}

export default function CanvasSlideFilmstrip({
    slides,
    activeIndex,
    onSelect,
    onMove,
    onDuplicate,
    onDelete,
    onRemoveSplitBlock,
    onAddBlankNoteSlide,
}: CanvasSlideFilmstripProps) {
    return (
        <div className="flex h-full min-h-0 flex-col rounded-[26px] border border-slate-200/80 bg-white/90 p-3.5 shadow-[0_12px_30px_-18px_rgba(30,29,46,0.18)] backdrop-blur-sm dark:border-white/[0.08] dark:bg-[#15131f]">
            <div className="flex items-center justify-between gap-2 pb-2.5">
                <div>
                    <div className="text-xs font-extrabold text-slate-900 dark:text-slate-100">Urutan Slide</div>
                    <div className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">{slides.length} slide aktif</div>
                </div>
                <button
                    type="button"
                    onClick={onAddBlankNoteSlide}
                    className="inline-flex items-center gap-1 rounded-xl bg-slate-900 px-2.5 py-1.5 text-[10.5px] font-bold text-white transition hover:bg-indigo-600 dark:bg-white/10 dark:text-slate-100 dark:ring-1 dark:ring-white/10 dark:hover:bg-indigo-500/30"
                    title="Tambah slide Catatan Rapat"
                >
                    <Plus className="h-3 w-3" />
                    Catatan
                </button>
            </div>

            <div className="sikas-scroll flex-1 space-y-2 overflow-auto pr-1">
                {slides.map((slide, idx) => {
                    const active = idx === activeIndex;
                    const primaryMeta = CANVAS_BLOCK_MAP[slide.blocks[0]];
                    const secondaryMeta = slide.blocks[1] ? CANVAS_BLOCK_MAP[slide.blocks[1]] : null;

                    return (
                        <div
                            key={slide.id}
                            onClick={() => onSelect(idx)}
                            className={`group cursor-pointer rounded-2xl border p-2.5 transition ${
                                active
                                    ? 'border-indigo-500 bg-indigo-50/70 ring-2 ring-indigo-500/20 dark:border-lime-400/60 dark:bg-indigo-500/[0.14] dark:ring-lime-400/15'
                                    : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 hover:bg-white dark:border-white/[0.07] dark:bg-[#1c1a2b]/90 dark:hover:border-white/15 dark:hover:bg-[#232036]'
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
                                        <span className="rounded-md bg-white px-1.5 py-0.5 text-[9.5px] font-bold text-slate-600 ring-1 ring-slate-200 dark:bg-white/[0.07] dark:text-slate-300 dark:ring-white/10">
                                            {primaryMeta?.label ?? slide.blocks[0]}
                                        </span>
                                        {secondaryMeta && (
                                            <span className="inline-flex items-center gap-1 rounded-md bg-lime-100 px-1.5 py-0.5 text-[9.5px] font-extrabold text-slate-900 ring-1 ring-lime-300 dark:bg-lime-400/20 dark:text-lime-200 dark:ring-lime-400/35">
                                                <Columns2 className="h-2.5 w-2.5" />
                                                {secondaryMeta.label}
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        onRemoveSplitBlock(idx);
                                                    }}
                                                    className="ml-0.5 rounded hover:bg-lime-300 dark:hover:bg-lime-400/40"
                                                    aria-label="Hapus blok split"
                                                >
                                                    <X className="h-2.5 w-2.5" />
                                                </button>
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="mt-2 flex items-center justify-end gap-1 border-t border-slate-200/70 pt-1.5 dark:border-white/[0.07]">
                                <button
                                    type="button"
                                    disabled={idx === 0}
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onMove(idx, 'up');
                                    }}
                                    className="rounded-lg p-1 text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                    aria-label="Geser naik"
                                >
                                    <ArrowUp className="h-3 w-3" />
                                </button>
                                <button
                                    type="button"
                                    disabled={idx === slides.length - 1}
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onMove(idx, 'down');
                                    }}
                                    className="rounded-lg p-1 text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                    aria-label="Geser turun"
                                >
                                    <ArrowDown className="h-3 w-3" />
                                </button>
                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onDuplicate(idx);
                                    }}
                                    className="rounded-lg p-1 text-slate-500 hover:bg-slate-200 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                    aria-label="Duplikat slide"
                                >
                                    <Copy className="h-3 w-3" />
                                </button>
                                <button
                                    type="button"
                                    disabled={slides.length <= 1}
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onDelete(idx);
                                    }}
                                    className="rounded-lg p-1 text-rose-500 hover:bg-rose-100 disabled:opacity-30 dark:text-rose-400 dark:hover:bg-rose-500/15"
                                    aria-label="Hapus slide"
                                >
                                    <Trash2 className="h-3 w-3" />
                                </button>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
