import IconTile from '@/Components/ui/IconTile';
import {
    AlertTriangle,
    Check,
    ExternalLink,
    Eye,
    FileText,
    Info,
    RotateCcw,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { applyItemPrintSettingsToUrl } from '../services/spjPdfAssembler';
import type {
    SpjChapterManifest,
    SpjDocumentItemManifest,
    SpjFontSize,
    SpjItemPrintSettings,
    SpjOrientation,
    SpjPaperSize,
    SpjSp2bMode,
} from '../types';

interface ItemPrintSettingsModalProps {
    isOpen: boolean;
    item: SpjDocumentItemManifest | null;
    chapter: SpjChapterManifest | null;
    selectedTemplateId: string;
    isFetchingManifest?: boolean;
    libreOfficeAvailable?: boolean;
    currentSettings: SpjItemPrintSettings;
    defaultSettings: SpjItemPrintSettings;
    onClose: () => void;
    onApply: (itemKey: string, settings: SpjItemPrintSettings) => void;
    onResetItem: (itemKey: string) => void;
    onSelectTemplate: (itemKey: string, templateId: string) => void;
    onChangeSp2bMode: (mode: SpjSp2bMode) => void;
}

const PAPER_OPTIONS: Array<{ value: SpjPaperSize; label: string; dims: string }> = [
    { value: 'A4', label: 'A4', dims: '210 × 297 mm' },
    { value: 'F4', label: 'F4 / Folio', dims: '210 × 330 mm' },
    { value: 'Legal', label: 'Legal', dims: '216 × 356 mm' },
    { value: 'Letter', label: 'Letter', dims: '216 × 279 mm' },
];

const ORIENTATION_OPTIONS: Array<{ value: SpjOrientation; label: string; desc: string }> = [
    { value: 'portrait', label: 'Portrait', desc: 'Tegak (Vertikal)' },
    { value: 'landscape', label: 'Landscape', desc: 'Mendatar (Horizontal)' },
];

const FONT_SIZE_OPTIONS: SpjFontSize[] = ['8pt', '9pt', '10pt', '11pt', '12pt'];

export default function ItemPrintSettingsModal({
    isOpen,
    item,
    chapter,
    selectedTemplateId,
    isFetchingManifest = false,
    libreOfficeAvailable = true,
    currentSettings,
    defaultSettings,
    onClose,
    onApply,
    onResetItem,
    onSelectTemplate,
    onChangeSp2bMode,
}: ItemPrintSettingsModalProps) {
    const [draft, setDraft] = useState<SpjItemPrintSettings>(currentSettings);
    const [draftTemplateId, setDraftTemplateId] = useState<string>(selectedTemplateId || 'default');
    const [draftSp2bMode, setDraftSp2bMode] = useState<SpjSp2bMode>(
        item?.sp2b_active_mode ?? 'tahap',
    );

    useEffect(() => {
        if (isOpen) {
            setDraft({
                paper_size: currentSettings.paper_size,
                orientation: currentSettings.orientation,
                font_size: currentSettings.font_size,
            });
            setDraftTemplateId(selectedTemplateId || item?.default_template || 'default');
            setDraftSp2bMode(item?.sp2b_active_mode ?? 'tahap');
        }
    }, [
        isOpen,
        item?.key,
        item?.default_template,
        item?.sp2b_active_mode,
        selectedTemplateId,
        currentSettings.paper_size,
        currentSettings.orientation,
        currentSettings.font_size,
    ]);

    useEffect(() => {
        if (!isOpen) return;
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [isOpen, onClose]);

    if (!isOpen || !item || !chapter) return null;

    const hasChunks = item.chunks.length > 0;
    const standardTemplates = item.available_templates.filter((t) => !t.is_custom);
    const customTemplates = item.available_templates.filter((t) => t.is_custom);
    const showTemplatePicker =
        !item.is_external &&
        item.key !== 'rekening_koran_arsip' &&
        item.available_templates.length > 0;
    const supportsCustomDocxFeature = item.chapter_key !== 'penganggaran';
    const hasSp2bModes = Boolean(item.sp2b_mode_options && item.sp2b_mode_options.length > 0);

    const activeDraftTpl = draftTemplateId || item.default_template;
    const selectedTplMeta = item.available_templates.find((t) => t.id === activeDraftTpl);
    const isCustomDocx = Boolean(selectedTplMeta?.is_custom);
    const isLockedLayout =
        Boolean(item.is_external) || item.print_param_schema === 'none' || isCustomDocx;

    const firstChunk = item.chunks[0];
    const rawPreviewUrl = firstChunk
        ? firstChunk.urls_by_template[activeDraftTpl] || firstChunk.url
        : null;
    const previewUrl = rawPreviewUrl
        ? applyItemPrintSettingsToUrl(rawPreviewUrl, item.print_param_schema, draft, isCustomDocx)
        : null;

    const hasLayoutDiffFromDefault =
        draft.paper_size !== defaultSettings.paper_size ||
        draft.orientation !== defaultSettings.orientation ||
        draft.font_size !== defaultSettings.font_size;
    const hasTemplateChange = activeDraftTpl !== selectedTemplateId;
    const hasSp2bModeChange =
        hasSp2bModes && draftSp2bMode !== (item.sp2b_active_mode ?? 'tahap');
    const isDifferentFromDefault =
        hasLayoutDiffFromDefault || (showTemplatePicker && activeDraftTpl !== item.default_template);

    const handleReset = () => {
        setDraft({ ...defaultSettings });
        if (showTemplatePicker) {
            setDraftTemplateId(item.default_template);
        }
    };

    const handleApply = () => {
        if (hasTemplateChange) {
            onSelectTemplate(item.key, activeDraftTpl);
        }
        if (hasSp2bModeChange) {
            onChangeSp2bMode(draftSp2bMode);
        }
        if (!isLockedLayout) {
            if (!hasLayoutDiffFromDefault) {
                onResetItem(item.key);
            } else {
                onApply(item.key, draft);
            }
        }
        onClose();
    };

    return (
        <div
            className="fixed inset-0 z-[85] flex items-center justify-center bg-slate-950/70 p-2 backdrop-blur-sm sm:p-4"
            onClick={onClose}
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="item-print-settings-title"
                className="flex max-h-[92dvh] w-full max-w-xl flex-col overflow-hidden rounded-[24px] border border-slate-200 bg-white shadow-2xl sm:max-h-[90vh] sm:rounded-[26px] dark:border-white/10 dark:bg-[#15131f]"
                onClick={(e) => e.stopPropagation()}
            >
                {/* Header */}
                <div className="flex items-start justify-between gap-3 border-b border-slate-100 bg-slate-50/90 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/[0.08] dark:bg-white/[0.025]">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="ink" size="md">
                            <SlidersHorizontal />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="text-[10.5px] font-extrabold uppercase tracking-wider text-brand-600 dark:text-lime-300">
                                BAB {chapter.roman} · Pengaturan Cetak Item
                            </div>
                            <h3
                                id="item-print-settings-title"
                                className="truncate text-sm font-extrabold text-slate-900 dark:text-white"
                            >
                                {item.label}
                            </h3>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 sm:h-8 sm:w-8 dark:border-white/10 dark:bg-white/[0.05] dark:text-slate-300 dark:hover:bg-white/[0.1] dark:hover:text-white"
                        aria-label="Tutup pengaturan cetak"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="sikas-scroll flex-1 space-y-5 overflow-y-auto p-4 sm:p-6">
                    {(hasSp2bModes || showTemplatePicker) && (
                        <div className="grid grid-cols-1 gap-3.5 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 sm:grid-cols-2 dark:border-white/10 dark:bg-white/[0.025]">
                            {hasSp2bModes && (
                                <div className={showTemplatePicker ? '' : 'sm:col-span-2'}>
                                    <label
                                        htmlFor="item-sp2b-mode-select"
                                        className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-brand-700 dark:text-lime-300"
                                    >
                                        Mode Periode SP2B
                                    </label>
                                    <select
                                        id="item-sp2b-mode-select"
                                        value={draftSp2bMode}
                                        disabled={isFetchingManifest}
                                        onChange={(e) =>
                                            setDraftSp2bMode(e.target.value as SpjSp2bMode)
                                        }
                                        className="min-h-[42px] w-full rounded-xl border border-brand-200/90 bg-white px-3 py-2 text-xs font-bold text-brand-700 focus:border-brand-500 focus:ring-brand-500/30 disabled:opacity-50 sm:min-h-0 dark:border-lime-400/30 dark:bg-[#191727] dark:text-lime-300 dark:focus:border-lime-400/60 dark:focus:ring-lime-400/20"
                                    >
                                        {item.sp2b_mode_options?.map((opt) => (
                                            <option key={opt.id} value={opt.id}>
                                                {opt.label} ({opt.count} dok)
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            {showTemplatePicker && (
                                <div className={hasSp2bModes ? '' : 'sm:col-span-2'}>
                                    <div className="mb-1.5 flex items-center justify-between gap-2">
                                        <label
                                            htmlFor="item-template-version-select"
                                            className="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300"
                                        >
                                            Format / Template Dokumen
                                        </label>
                                        {customTemplates.length > 0 && (
                                            <span className="rounded-full bg-brand-100 px-2 py-0.5 text-[10px] font-extrabold text-brand-700 dark:bg-lime-400/15 dark:text-lime-300">
                                                +{customTemplates.length} Format Kustom
                                            </span>
                                        )}
                                    </div>
                                    <select
                                        id="item-template-version-select"
                                        value={activeDraftTpl}
                                        disabled={!hasChunks}
                                        onChange={(e) => setDraftTemplateId(e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-xs font-semibold text-slate-800 focus:border-brand-500 focus:ring-brand-500/30 disabled:opacity-45 sm:min-h-0 dark:border-white/10 dark:bg-[#191727] dark:text-slate-100 dark:focus:border-lime-400/60 dark:focus:ring-lime-400/20"
                                    >
                                        {standardTemplates.length > 0 && (
                                            <optgroup label="Format Standar / Versi SIKAS">
                                                {standardTemplates.map((tpl) => (
                                                    <option key={tpl.id} value={tpl.id}>
                                                        {tpl.label}
                                                    </option>
                                                ))}
                                            </optgroup>
                                        )}
                                        {customTemplates.length > 0 && (
                                            <optgroup label="Template Word Kustom (.docx)">
                                                {customTemplates.map((tpl) => (
                                                    <option key={tpl.id} value={tpl.id}>
                                                        {tpl.label}
                                                    </option>
                                                ))}
                                            </optgroup>
                                        )}
                                    </select>
                                    {customTemplates.length === 0 && supportsCustomDocxFeature && (
                                        <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                                            <span>
                                                Belum ada format kustom (.docx) yang diunggah untuk dokumen ini.
                                            </span>
                                            {item.shortcut_url && (
                                                <a
                                                    href={item.shortcut_url}
                                                    className="inline-flex items-center gap-1 font-bold text-brand-600 hover:underline dark:text-lime-300"
                                                >
                                                    <span>Kelola di Modul</span>
                                                    <ExternalLink className="h-3 w-3" />
                                                </a>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    {isCustomDocx && !libreOfficeAvailable && (
                        <div className="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-400/30 dark:bg-amber-400/10 dark:text-amber-200">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" />
                            <div>
                                <div className="font-extrabold">LibreOffice belum terdeteksi di server</div>
                                <p className="mt-0.5 text-amber-800 dark:text-amber-200/80">
                                    Konversi PDF template Word (.docx) membutuhkan LibreOffice. Jika gagal saat perakitan bendel, sistem otomatis menggunakan format standar SIKAS.
                                </p>
                            </div>
                        </div>
                    )}

                    {isLockedLayout && (
                        <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-400/25 dark:bg-amber-400/10 dark:text-amber-200">
                            <Info className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" />
                            <div>
                                <div className="font-extrabold">
                                    {item.is_external
                                        ? 'Tata letak mengikuti berkas PDF eksternal asli'
                                        : 'Tata letak mengikuti Template Word (.docx) kustom'}
                                </div>
                                <p className="mt-0.5 text-amber-800 dark:text-amber-200/80">
                                    {item.is_external
                                        ? 'Ukuran kertas, orientasi, dan font diambil langsung dari file PDF yang diunggah.'
                                        : 'Ubah format ke Format Standar SIKAS jika ingin mengatur ukuran kertas, orientasi, dan ukuran font dari sini.'}
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Ukuran Kertas */}
                    <div>
                        <label className="mb-2 block text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                            Ukuran Kertas
                        </label>
                        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                            {PAPER_OPTIONS.map((opt) => {
                                const active = draft.paper_size === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        disabled={isLockedLayout}
                                        onClick={() => setDraft((prev) => ({ ...prev, paper_size: opt.value }))}
                                        className={`rounded-2xl border px-3 py-2.5 text-left transition disabled:cursor-not-allowed disabled:opacity-45 ${
                                            active
                                                ? 'border-brand-500 bg-brand-50/80 ring-2 ring-brand-500/20 dark:border-lime-400/70 dark:bg-lime-400/10 dark:ring-lime-400/20'
                                                : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-white/20 dark:hover:bg-white/[0.06]'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-extrabold text-slate-900 dark:text-white">
                                                {opt.label}
                                            </span>
                                            {active && (
                                                <Check className="h-3.5 w-3.5 text-brand-600 dark:text-lime-300" />
                                            )}
                                        </div>
                                        <div className="mt-0.5 text-[10.5px] text-slate-500 dark:text-slate-400">
                                            {opt.dims}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Orientasi */}
                    <div>
                        <label className="mb-2 block text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                            Orientasi Kertas
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            {ORIENTATION_OPTIONS.map((opt) => {
                                const active = draft.orientation === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        disabled={isLockedLayout}
                                        onClick={() => setDraft((prev) => ({ ...prev, orientation: opt.value }))}
                                        className={`flex items-center gap-3 rounded-2xl border px-3.5 py-3 text-left transition disabled:cursor-not-allowed disabled:opacity-45 ${
                                            active
                                                ? 'border-brand-500 bg-brand-50/80 ring-2 ring-brand-500/20 dark:border-lime-400/70 dark:bg-lime-400/10 dark:ring-lime-400/20'
                                                : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-white/20 dark:hover:bg-white/[0.06]'
                                        }`}
                                    >
                                        <span
                                            className={`inline-flex items-center justify-center rounded-lg border-2 ${
                                                opt.value === 'portrait' ? 'h-8 w-6' : 'h-6 w-8'
                                            } ${
                                                active
                                                    ? 'border-brand-600 bg-brand-100/70 dark:border-lime-400 dark:bg-lime-400/20'
                                                    : 'border-slate-300 bg-slate-50 dark:border-white/20 dark:bg-white/[0.04]'
                                            }`}
                                        />
                                        <div className="flex-1">
                                            <div className="text-xs font-extrabold text-slate-900 dark:text-white">
                                                {opt.label}
                                            </div>
                                            <div className="text-[11px] text-slate-500 dark:text-slate-400">
                                                {opt.desc}
                                            </div>
                                        </div>
                                        {active && (
                                            <Check className="h-4 w-4 text-brand-600 dark:text-lime-300" />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Ukuran Font */}
                    <div>
                        <div className="mb-2 flex items-center justify-between">
                            <label className="text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                Ukuran Font
                            </label>
                            <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                <FileText className="h-3 w-3" />
                                Default item: {defaultSettings.font_size}
                            </span>
                        </div>
                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                            {FONT_SIZE_OPTIONS.map((size) => {
                                const active = draft.font_size === size;
                                return (
                                    <button
                                        key={size}
                                        type="button"
                                        disabled={isLockedLayout}
                                        onClick={() => setDraft((prev) => ({ ...prev, font_size: size }))}
                                        className={`flex min-h-[52px] flex-col items-center justify-center rounded-2xl border py-2.5 transition disabled:cursor-not-allowed disabled:opacity-45 sm:min-h-0 ${
                                            active
                                                ? 'border-slate-900 bg-slate-900 text-lime-300 shadow-sm dark:border-lime-400 dark:bg-lime-400 dark:text-slate-950'
                                                : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-200 dark:hover:border-white/20 dark:hover:bg-white/[0.07]'
                                        }`}
                                    >
                                        <span className="text-xs font-black">{size}</span>
                                        <span
                                            className={`mt-0.5 leading-none ${
                                                active
                                                    ? 'text-white/80 dark:text-slate-900/75'
                                                    : 'text-slate-400 dark:text-slate-500'
                                            }`}
                                            style={{ fontSize: size }}
                                        >
                                            Aa
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </div>

                {/* Footer */}
                <div className="flex flex-col-reverse gap-2.5 border-t border-slate-100 bg-slate-50/80 px-4 py-3.5 pb-safe sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-2 sm:px-6 sm:py-4 dark:border-white/[0.08] dark:bg-white/[0.025]">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {(!isLockedLayout || (showTemplatePicker && activeDraftTpl !== item.default_template)) && (
                            <button
                                type="button"
                                disabled={!isDifferentFromDefault}
                                onClick={handleReset}
                                className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-100 disabled:opacity-40 sm:min-h-0 sm:flex-initial dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-300 dark:hover:bg-white/[0.09]"
                                title="Kembalikan ke default item ini"
                            >
                                <RotateCcw className="h-3.5 w-3.5" />
                                <span>Reset</span>
                            </button>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {previewUrl && (
                            <a
                                href={previewUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-extrabold text-slate-700 transition hover:border-brand-300 hover:text-brand-700 sm:min-h-0 sm:flex-initial dark:border-white/10 dark:bg-white/[0.05] dark:text-slate-200 dark:hover:border-lime-400/40 dark:hover:text-lime-300"
                            >
                                <Eye className="h-3.5 w-3.5" />
                                <span>Preview PDF</span>
                            </a>
                        )}
                        {!isLockedLayout || hasTemplateChange || hasSp2bModeChange ? (
                            <button
                                type="button"
                                onClick={handleApply}
                                className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-xs font-extrabold text-lime-300 shadow-sm transition hover:bg-slate-800 sm:min-h-0 sm:flex-initial dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300"
                            >
                                <Check className="h-3.5 w-3.5" />
                                <span>Terapkan</span>
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={onClose}
                                className="inline-flex min-h-[44px] w-full items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-xs font-extrabold text-white transition hover:bg-slate-800 sm:min-h-0 sm:w-auto dark:bg-white/15 dark:hover:bg-white/25"
                            >
                                <span>Tutup</span>
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
