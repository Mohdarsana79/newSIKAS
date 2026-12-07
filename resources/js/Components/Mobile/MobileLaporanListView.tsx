import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet, { MobileActionDetailRow, MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton } from '@/Components/Mobile/MobileCardList';
import { SpjCustomTemplate, SpjSelectedFormat } from '@/Components/SpjCustomTemplate/types';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Download,
    Edit2,
    Eye,
    FileCode2,
    FileText,
    Plus,
    Search,
    Settings2,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import React, { useState } from 'react';

export interface MobileLaporanHeroMetric {
    label: string;
    value: string;
    sublabel?: string;
}

export interface MobileLaporanCardItem {
    id: number;
    title: string;
    subtitle: string;
    badgeLabel: string;
    badgeTone?: 'violet' | 'mint' | 'sky' | 'amber' | 'neutral';
    primaryAmount?: string;
    primaryAmountLabel?: string;
    metaLeft?: string;
    metaRight?: string;
    sheetSubtitle: string;
    sheetHeroAmount?: string;
    sheetHeroBadge?: string;
    details: MobileActionDetailRow[];
    onPreviewPdf: () => void;
    onDownloadDocx?: () => void;
    onEdit: () => void;
    onDelete: () => void;
}

interface MobileLaporanListViewProps {
    docCode: 'SPMTH' | 'SPTJ' | 'SP2B' | 'LPH';
    docTitle: string;
    docSubtitle: string;
    tone: IconTileTone;
    heroPrimaryValue: string;
    heroPrimaryLabel: string;
    heroMetrics: [MobileLaporanHeroMetric, MobileLaporanHeroMetric];
    search: string;
    searchPlaceholder: string;
    onSearchChange: (value: string) => void;
    loading: boolean;
    items: MobileLaporanCardItem[];
    totalCount: number;
    page: number;
    lastPage: number;
    onPageChange: (nextPage: number) => void;
    onOpenCreate: () => void;
    createButtonLabel: string;
    customTemplates: SpjCustomTemplate[];
    selectedFormat: SpjSelectedFormat;
    onChangeFormat: (nextFormat: SpjSelectedFormat) => void;
    onOpenTemplateModal: () => void;
    canManageTemplates: boolean;
    libreOfficeAvailable: boolean;
    canWrite?: boolean;
}

const BADGE_CLASSES: Record<NonNullable<MobileLaporanCardItem['badgeTone']>, string> = {
    violet: 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300',
    mint: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    sky: 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    amber: 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    neutral: 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300',
};

/**
 * Tampilan Mobile (< md) bersama untuk seluruh tab Laporan (SPMTH, SPTJ, SP2B, LPH)
 * bergaya Neo-Bento Dark Emerald:
 * - Hero Dark Emerald dengan ringkasan tab, status template aktif, dan 2 micro-tiles
 * - 2 Neo-Bento Quick Action Tiles inline (Format Cetak & Tambah Data) — tidak menutupi daftar kartu
 * - Pencarian cepat + daftar kartu interaktif -> ketuk membuka MobileActionSheet
 * - Bottom Sheet pemilih Format Cetak (Bawaan SIKAS vs Template Word Kustom)
 */
export default function MobileLaporanListView({
    docCode,
    docTitle,
    docSubtitle,
    tone,
    heroPrimaryValue,
    heroPrimaryLabel,
    heroMetrics,
    search,
    searchPlaceholder,
    onSearchChange,
    loading,
    items,
    totalCount,
    page,
    lastPage,
    onPageChange,
    onOpenCreate,
    createButtonLabel,
    customTemplates,
    selectedFormat,
    onChangeFormat,
    onOpenTemplateModal,
    canManageTemplates,
    libreOfficeAvailable,
    canWrite = true,
}: MobileLaporanListViewProps) {
    const [selectedItem, setSelectedItem] = useState<MobileLaporanCardItem | null>(null);
    const [showFormatSheet, setShowFormatSheet] = useState(false);

    const activeCustomTemplate = selectedFormat.startsWith('custom:')
        ? customTemplates.find((t) => `custom:${t.id}` === selectedFormat) ?? null
        : null;

    const sheetActions: MobileSheetAction[] = selectedItem
        ? [
              {
                  id: 'preview-pdf',
                  label: activeCustomTemplate
                      ? `Pratinjau PDF (${activeCustomTemplate.nama})`
                      : `Pratinjau & Cetak PDF ${docCode}`,
                  icon: <Eye className="h-4 w-4" />,
                  tone: 'primary',
                  onClick: () => {
                      const target = selectedItem;
                      setSelectedItem(null);
                      target.onPreviewPdf();
                  },
              },
              ...(selectedItem.onDownloadDocx
                  ? [
                        {
                            id: 'download-docx',
                            label: 'Unduh Word (.docx)',
                            icon: <Download className="h-4 w-4" />,
                            tone: 'sky' as const,
                            onClick: () => {
                                const target = selectedItem;
                                setSelectedItem(null);
                                target.onDownloadDocx?.();
                            },
                        },
                    ]
                  : []),
              ...(canWrite
                  ? [
                        {
                            id: 'edit',
                            label: `Ubah Data ${docCode}`,
                            icon: <Edit2 className="h-4 w-4" />,
                            tone: 'secondary' as const,
                            onClick: () => {
                                const target = selectedItem;
                                setSelectedItem(null);
                                target.onEdit();
                            },
                        },
                        {
                            id: 'delete',
                            label: `Hapus Data ${docCode}`,
                            icon: <Trash2 className="h-4 w-4" />,
                            tone: 'danger' as const,
                            onClick: () => {
                                const target = selectedItem;
                                setSelectedItem(null);
                                target.onDelete();
                            },
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <div className="space-y-3.5 pb-2 md:hidden">
            {/* Neo-Bento Dark Emerald Hero Card */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)] sm:p-5">
                <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                <div className="relative flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm">
                            <Sparkles className="h-3 w-3" />
                            <span>Laporan {docCode}</span>
                        </div>
                        <h2 className="mt-2 truncate text-[15.5px] font-extrabold tracking-tight text-white">
                            {docTitle}
                        </h2>
                        <p className="mt-0.5 line-clamp-1 text-[11px] font-medium text-emerald-100/80">
                            {docSubtitle}
                        </p>
                    </div>

                    <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-white/15 bg-black/20 px-2.5 py-1 text-[10px] font-extrabold text-lime-200">
                        {customTemplates.length} Kustom
                    </span>
                </div>

                {/* Primary Hero Value + Active Format Chip */}
                <div className="relative mt-3.5 flex items-end justify-between gap-2">
                    <div>
                        <p className="text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-100/75">
                            {heroPrimaryLabel}
                        </p>
                        <p className="mt-0.5 font-mono text-2xl font-extrabold tracking-tight text-white text-sikas-num">
                            {heroPrimaryValue}
                        </p>
                    </div>
                    <span className="max-w-[140px] truncate rounded-full border border-white/15 bg-black/20 px-2.5 py-1 text-[10px] font-bold text-lime-200">
                        {activeCustomTemplate ? activeCustomTemplate.nama : 'Bawaan SIKAS'}
                    </span>
                </div>

                {/* 2 Glass Micro-Tiles */}
                <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                    {heroMetrics.map((metric, idx) => (
                        <div
                            key={idx}
                            className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm"
                        >
                            <p className="truncate text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                                {metric.label}
                            </p>
                            <p className="mt-1 truncate font-mono text-[13px] font-extrabold text-white text-sikas-num">
                                {metric.value}
                            </p>
                            {metric.sublabel && (
                                <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                                    {metric.sublabel}
                                </p>
                            )}
                        </div>
                    ))}
                </div>
            </div>

            {/* 2 Neo-Bento Quick Action Tiles Inline (bebas tumpang tindih dengan kartu daftar) */}
            <div className={canWrite ? 'grid grid-cols-2 gap-2.5' : 'grid grid-cols-1 gap-2.5'}>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => setShowFormatSheet(true)}
                    className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-slate-200/85 bg-white p-3 text-left shadow-[0_6px_18px_-10px_rgba(15,23,42,0.14)] transition dark:border-white/10 dark:bg-[#191627]"
                >
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pastel-lavender text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                        <Settings2 className="h-4 w-4" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                            Format Cetak
                        </p>
                        <p className="truncate text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                            {activeCustomTemplate ? activeCustomTemplate.nama : 'Bawaan SIKAS'}
                        </p>
                    </div>
                </motion.button>

                {canWrite && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenCreate}
                        className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-emerald-500/20 bg-gradient-to-br from-emerald-50 to-lime-50/80 p-3 text-left shadow-[0_6px_18px_-10px_rgba(6,78,59,0.18)] transition dark:border-emerald-400/25 dark:from-emerald-500/15 dark:to-lime-500/10"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#064e3b] text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950">
                            <Plus className="h-4 w-4" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-[12px] font-extrabold text-emerald-950 dark:text-white">
                                {createButtonLabel}
                            </p>
                            <p className="truncate text-[10px] font-semibold text-emerald-700/85 dark:text-emerald-300/80">
                                Buat dokumen baru
                            </p>
                        </div>
                    </motion.button>
                )}
            </div>

            {/* Search Bento Bar */}
            <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="text"
                    value={search}
                    onChange={(e) => onSearchChange(e.target.value)}
                    placeholder={searchPlaceholder}
                    className="min-h-[44px] w-full rounded-2xl border border-slate-200/90 bg-white py-2.5 pl-10 pr-10 text-[12.5px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-4 focus:ring-emerald-200/50 dark:border-white/10 dark:bg-[#191627] dark:text-white dark:placeholder:text-slate-500"
                />
                {search && (
                    <button
                        type="button"
                        onClick={() => onSearchChange('')}
                        aria-label="Hapus pencarian"
                        className="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10"
                    >
                        <X className="h-3.5 w-3.5" />
                    </button>
                )}
            </div>

            {/* List Header */}
            <div className="flex items-center justify-between px-1">
                <div>
                    <h3 className="text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Riwayat Dokumen {docCode}
                    </h3>
                    <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                        Ketuk kartu untuk pratinjau PDF, ubah, atau hapus
                    </p>
                </div>
                <span className="rounded-full bg-emerald-50 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                    {totalCount} Data
                </span>
            </div>

            {/* Card List */}
            {loading ? (
                <MobileCardSkeleton count={4} />
            ) : items.length === 0 ? (
                <div className="rounded-[24px] border border-slate-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <EmptyState
                        icon={<FileText className="h-7 w-7" />}
                        title={`Belum ada data ${docCode}`}
                        description="Ubah kata kunci pencarian atau buat dokumen laporan baru."
                        action={
                            canWrite ? (
                                <button
                                    type="button"
                                    onClick={onOpenCreate}
                                    className="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm"
                                >
                                    <Plus className="h-4 w-4" />
                                    <span>{createButtonLabel}</span>
                                </button>
                            ) : undefined
                        }
                    />
                </div>
            ) : (
                <MobileCardList>
                    {items.map((item) => (
                        <motion.button
                            key={item.id}
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setSelectedItem(item)}
                            className="flex w-full items-center gap-3 rounded-[22px] border border-slate-200/85 bg-white p-3.5 text-left shadow-[0_6px_20px_-10px_rgba(15,23,42,0.12)] transition dark:border-white/10 dark:bg-[#191627]"
                        >
                            <IconTile tone={tone} size="lg">
                                <FileText className="h-4 w-4" />
                            </IconTile>

                            <div className="min-w-0 flex-1">
                                <div className="flex items-center justify-between gap-2">
                                    <span
                                        className={cn(
                                            'inline-flex items-center rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider',
                                            BADGE_CLASSES[item.badgeTone ?? 'violet']
                                        )}
                                    >
                                        {item.badgeLabel}
                                    </span>
                                    {item.metaRight && (
                                        <span className="truncate font-mono text-[10.5px] font-bold text-slate-400 dark:text-slate-500">
                                            {item.metaRight}
                                        </span>
                                    )}
                                </div>

                                <h4 className="mt-1 truncate text-[13px] font-extrabold text-slate-900 dark:text-white">
                                    {item.title}
                                </h4>
                                <p className="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                    {item.subtitle}
                                </p>

                                {(item.primaryAmount || item.metaLeft) && (
                                    <div className="mt-2 flex items-center justify-between gap-2 border-t border-slate-100 pt-2 dark:border-white/5">
                                        <span className="truncate text-[10px] font-bold text-slate-400 dark:text-slate-500">
                                            {item.primaryAmountLabel || item.metaLeft}
                                        </span>
                                        {item.primaryAmount && (
                                            <span className="font-mono text-[12px] font-extrabold text-emerald-700 text-sikas-num dark:text-lime-300">
                                                {item.primaryAmount}
                                            </span>
                                        )}
                                    </div>
                                )}
                            </div>

                            <ChevronRight className="h-4 w-4 shrink-0 text-slate-400" />
                        </motion.button>
                    ))}
                </MobileCardList>
            )}

            {/* Pagination */}
            {lastPage > 1 && (
                <div className="flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white px-3.5 py-2.5 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <span className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                        Halaman <span className="font-mono font-extrabold text-slate-900 dark:text-white">{page}</span> /{' '}
                        <span className="font-mono font-extrabold text-slate-900 dark:text-white">{lastPage}</span>
                    </span>
                    <div className="flex items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => onPageChange(Math.max(page - 1, 1))}
                            disabled={page <= 1}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 text-[11px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <ChevronLeft className="h-3.5 w-3.5" />
                            <span>Prev</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => onPageChange(Math.min(page + 1, lastPage))}
                            disabled={page >= lastPage}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 text-[11px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <span>Next</span>
                            <ChevronRight className="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            )}

            {/* Document Action Sheet */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                title={selectedItem?.title || `Detail ${docCode}`}
                subtitle={selectedItem?.sheetSubtitle}
                icon={
                    <IconTile tone={tone} size="sm">
                        <FileText className="h-4 w-4" />
                    </IconTile>
                }
                heroAmount={selectedItem?.sheetHeroAmount}
                heroBadge={selectedItem?.sheetHeroBadge}
                details={selectedItem?.details}
                actions={sheetActions}
            />

            {/* Format & Template Selector BottomSheet */}
            <BottomSheet
                open={showFormatSheet}
                onClose={() => setShowFormatSheet(false)}
                title={`Format Cetak ${docCode}`}
                subtitle="Pilih format PDF bawaan SIKAS atau template Word kustom"
                icon={
                    <IconTile tone="violet" size="sm">
                        <FileCode2 className="h-4 w-4" />
                    </IconTile>
                }
            >
                <div className="space-y-3 pb-2">
                    <button
                        type="button"
                        onClick={() => {
                            onChangeFormat('default');
                            setShowFormatSheet(false);
                        }}
                        className={cn(
                            'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                            selectedFormat === 'default'
                                ? 'border-emerald-500 bg-emerald-50/70 dark:border-emerald-400/50 dark:bg-emerald-500/15'
                                : 'border-slate-200 bg-white dark:border-white/10 dark:bg-white/[0.03]'
                        )}
                    >
                        <div>
                            <p className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                Format Bawaan SIKAS
                            </p>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Cetak PDF standar resmi langsung dari sistem
                            </p>
                        </div>
                        {selectedFormat === 'default' && (
                            <Check className="h-5 w-5 shrink-0 text-emerald-600 dark:text-lime-400" />
                        )}
                    </button>

                    {customTemplates.length > 0 && (
                        <div className="space-y-2">
                            <p className="px-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Template Kustom Word (.docx)
                            </p>
                            {customTemplates.map((tpl) => {
                                const formatKey = `custom:${tpl.id}` as SpjSelectedFormat;
                                const active = selectedFormat === formatKey;
                                return (
                                    <button
                                        key={tpl.id}
                                        type="button"
                                        onClick={() => {
                                            onChangeFormat(formatKey);
                                            setShowFormatSheet(false);
                                        }}
                                        className={cn(
                                            'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                            active
                                                ? 'border-emerald-500 bg-emerald-50/70 dark:border-emerald-400/50 dark:bg-emerald-500/15'
                                                : 'border-slate-200 bg-white dark:border-white/10 dark:bg-white/[0.03]'
                                        )}
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                {tpl.nama}
                                            </p>
                                            <p className="mt-0.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                {libreOfficeAvailable
                                                    ? 'Mendukung Pratinjau PDF & Unduh DOCX'
                                                    : 'Unduh DOCX tersedia (LibreOffice offline)'}
                                            </p>
                                        </div>
                                        {active && (
                                            <Check className="h-5 w-5 shrink-0 text-emerald-600 dark:text-lime-400" />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={() => {
                            setShowFormatSheet(false);
                            onOpenTemplateModal();
                        }}
                        className="mt-2 inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-[12px] font-extrabold text-brand-700 dark:border-brand-400/20 dark:bg-brand-500/15 dark:text-brand-300"
                    >
                        <Settings2 className="h-4 w-4" />
                        <span>{canManageTemplates ? `Kelola Template ${docCode}` : `Lihat Template ${docCode}`}</span>
                    </button>
                </div>
            </BottomSheet>
        </div>
    );
}
