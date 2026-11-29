import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet, { MobileActionDetailRow, MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList } from '@/Components/Mobile/MobileCardList';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import {
    Calendar,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Copy,
    Edit2,
    FileSpreadsheet,
    Layers,
    Plus,
    Search,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import React, { ReactNode, useState } from 'react';

export interface MobileDataMasterCardItem {
    id: number;
    code: string;
    title: string;
    subtitle: string;
    badgeLabel: string;
    badgeTone?: 'violet' | 'mint' | 'sky' | 'amber' | 'rose' | 'neutral';
    extraBadges?: Array<{ label: string; tone?: 'violet' | 'mint' | 'sky' | 'amber' | 'rose' | 'neutral' }>;
    sheetSubtitle: string;
    details: MobileActionDetailRow[];
    onEdit?: () => void;
    onDelete?: () => void;
}

export interface MobileDataMasterFilterTab {
    key: string;
    label: string;
}

export interface MobileDataMasterQuickAction {
    label: string;
    icon: ReactNode;
    onClick: () => void;
    disabled?: boolean;
}

interface MobileDataMasterViewProps {
    moduleLabel: string;
    heroSubtitle: string;
    tone: IconTileTone;
    selectedYear: number;
    resolvedYears: string[];
    countPerYear: Record<string, number>;
    onYearChange: (year: string) => void;
    totalCount: number;
    totalLabel: string;
    heroMetrics: [
        { label: string; value: string | number; sublabel?: string },
        { label: string; value: string | number; sublabel?: string },
    ];
    search: string;
    searchPlaceholder: string;
    onSearchChange: (val: string) => void;
    filterTabs?: MobileDataMasterFilterTab[];
    activeFilterTab?: string;
    onFilterTabChange?: (key: string) => void;
    infoBanner?: ReactNode;
    items: MobileDataMasterCardItem[];
    filteredCount: number;
    currentPage: number;
    totalPages: number;
    onPageChange: (nextPage: number) => void;
    canWrite?: boolean;
    addLabel?: string;
    secondaryAction?: MobileDataMasterQuickAction;
    onOpenCopyYear: () => void;
    onOpenImport?: () => void;
    onOpenAdd: () => void;
    emptyTitle: string;
}

const BADGE_CLASSES: Record<NonNullable<MobileDataMasterCardItem['badgeTone']>, string> = {
    violet: 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300',
    mint: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    sky: 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    amber: 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    rose: 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
    neutral: 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300',
};

/**
 * Tampilan Mobile (< md) bersama untuk modul Data Master (Kode Kegiatan & Rekening Belanja)
 * bergaya Neo-Bento Dark Emerald:
 * - Hero Dark Emerald + chip pemilih Tahun Anggaran (BottomSheet) + 2 micro-tiles
 * - 3 Quick Action Tiles inline (Tambah, Import Excel, Salin Tahun) tanpa floating overlay
 * - Pencarian + Segmented filter pill + kartu data tap-untuk-BottomSheet
 */
export default function MobileDataMasterView({
    moduleLabel,
    heroSubtitle,
    tone,
    selectedYear,
    resolvedYears,
    countPerYear,
    onYearChange,
    totalCount,
    totalLabel,
    heroMetrics,
    search,
    searchPlaceholder,
    onSearchChange,
    filterTabs,
    activeFilterTab,
    onFilterTabChange,
    infoBanner,
    items,
    filteredCount,
    currentPage,
    totalPages,
    onPageChange,
    canWrite = true,
    addLabel = 'Tambah Data',
    secondaryAction,
    onOpenCopyYear,
    onOpenImport,
    onOpenAdd,
    emptyTitle,
}: MobileDataMasterViewProps) {
    const [selectedItem, setSelectedItem] = useState<MobileDataMasterCardItem | null>(null);
    const [showYearSheet, setShowYearSheet] = useState(false);

    const sheetActions: MobileSheetAction[] = selectedItem
        ? [
              ...(selectedItem.onEdit && canWrite
                  ? [
                        {
                            id: 'edit',
                            label: 'Ubah Data',
                            icon: <Edit2 className="h-4 w-4" />,
                            tone: 'primary' as const,
                            onClick: () => {
                                const target = selectedItem;
                                setSelectedItem(null);
                                target.onEdit?.();
                            },
                        },
                    ]
                  : []),
              ...(selectedItem.onDelete && canWrite
                  ? [
                        {
                            id: 'delete',
                            label: 'Hapus Data',
                            icon: <Trash2 className="h-4 w-4" />,
                            tone: 'danger' as const,
                            onClick: () => {
                                const target = selectedItem;
                                setSelectedItem(null);
                                target.onDelete?.();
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

                <div className="relative flex items-start justify-between gap-2.5">
                    <div className="min-w-0">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm">
                            <Sparkles className="h-3 w-3" />
                            <span>{moduleLabel}</span>
                        </div>
                        <div className="mt-2.5 flex items-baseline gap-2">
                            <span className="font-mono text-3xl font-extrabold tracking-tight text-sikas-num">
                                {totalCount}
                            </span>
                            <span className="text-[12px] font-bold text-emerald-100/90">
                                {totalLabel}
                            </span>
                        </div>
                        <p className="mt-0.5 line-clamp-1 text-[11px] font-medium text-emerald-100/80">
                            {heroSubtitle}
                        </p>
                    </div>

                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={() => setShowYearSheet(true)}
                        className="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[11px] font-extrabold text-white backdrop-blur-md transition hover:bg-white/25"
                    >
                        <Calendar className="h-3.5 w-3.5 text-lime-300" />
                        <span>TA {selectedYear}</span>
                        <ChevronDown className="h-3.5 w-3.5 opacity-80" />
                    </motion.button>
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
                            <p className="mt-1 truncate font-mono text-lg font-extrabold text-white text-sikas-num">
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

            {/* 3 Neo-Bento Quick Action Tiles Inline */}
            {canWrite && (
                <div className="grid grid-cols-3 gap-2">
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenAdd}
                        className="flex flex-col items-center justify-center gap-1.5 rounded-2xl border border-emerald-500/20 bg-gradient-to-br from-emerald-50 to-lime-50/80 px-2 py-3 text-center shadow-sm dark:border-emerald-400/25 dark:from-emerald-500/15 dark:to-lime-500/10"
                    >
                        <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#064e3b] text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950">
                            <Plus className="h-4 w-4" />
                        </div>
                        <span className="truncate text-[11px] font-extrabold text-emerald-950 dark:text-white">
                            {addLabel}
                        </span>
                    </motion.button>

                    {secondaryAction ? (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            disabled={secondaryAction.disabled}
                            onClick={secondaryAction.onClick}
                            className="flex flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200/85 bg-white px-2 py-3 text-center shadow-sm disabled:opacity-60 dark:border-white/10 dark:bg-[#191627]"
                        >
                            <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-pastel-sky text-sky-700 dark:bg-sky/15 dark:text-sky-300">
                                {secondaryAction.icon}
                            </div>
                            <span className="truncate text-[11px] font-extrabold text-slate-800 dark:text-slate-100">
                                {secondaryAction.label}
                            </span>
                        </motion.button>
                    ) : onOpenImport ? (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onOpenImport}
                            className="flex flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200/85 bg-white px-2 py-3 text-center shadow-sm dark:border-white/10 dark:bg-[#191627]"
                        >
                            <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-pastel-sky text-sky-700 dark:bg-sky/15 dark:text-sky-300">
                                <FileSpreadsheet className="h-4 w-4" />
                            </div>
                            <span className="truncate text-[11px] font-extrabold text-slate-800 dark:text-slate-100">
                                Import Excel
                            </span>
                        </motion.button>
                    ) : null}

                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenCopyYear}
                        className="flex flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200/85 bg-white px-2 py-3 text-center shadow-sm dark:border-white/10 dark:bg-[#191627]"
                    >
                        <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-pastel-lavender text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                            <Copy className="h-4 w-4" />
                        </div>
                        <span className="truncate text-[11px] font-extrabold text-slate-800 dark:text-slate-100">
                            Salin Tahun
                        </span>
                    </motion.button>
                </div>
            )}

            {infoBanner}

            {/* Search & Optional Segmented Filter */}
            <div className="space-y-2.5">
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

                {filterTabs && filterTabs.length > 0 && activeFilterTab !== undefined && onFilterTabChange && (
                    filterTabs.length <= 3 ? (
                        <PillTabs
                            ariaLabel={`Filter ${moduleLabel}`}
                            variant="segmented"
                            fullWidth
                            value={activeFilterTab}
                            onChange={onFilterTabChange}
                            items={filterTabs.map((t) => ({ key: t.key, label: t.label }))}
                        />
                    ) : (
                        <div className="no-scrollbar flex items-center gap-1.5 overflow-x-auto pb-0.5">
                            {filterTabs.map((tab) => {
                                const active = activeFilterTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => onFilterTabChange(tab.key)}
                                        className={cn(
                                            'min-h-[38px] shrink-0 rounded-xl px-3.5 py-1.5 text-[11px] font-extrabold transition',
                                            active
                                                ? 'bg-[#064e3b] text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'border border-slate-200/85 bg-white text-slate-600 dark:border-white/10 dark:bg-[#191627] dark:text-slate-300'
                                        )}
                                    >
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>
                    )
                )}
            </div>

            {/* Section Header */}
            <div className="flex items-center justify-between px-1">
                <div>
                    <h2 className="text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Daftar {moduleLabel}
                    </h2>
                    <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                        Ketuk item untuk melihat detail, ubah, atau hapus
                    </p>
                </div>
                <span className="rounded-full bg-emerald-50 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                    {filteredCount} Data
                </span>
            </div>

            {/* Data Cards */}
            {items.length === 0 ? (
                <div className="rounded-[24px] border border-slate-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <EmptyState
                        icon={<Layers className="h-7 w-7" />}
                        title={emptyTitle}
                        description="Ubah kata kunci pencarian, pilih tahun lain, atau tambah data baru."
                        action={
                            canWrite ? (
                                <button
                                    type="button"
                                    onClick={onOpenAdd}
                                    className="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm"
                                >
                                    <Plus className="h-4 w-4" />
                                    <span>{addLabel}</span>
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
                                <Layers className="h-4 w-4" />
                            </IconTile>

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-extrabold text-slate-700 text-sikas-num dark:bg-white/10 dark:text-slate-200">
                                        {item.code}
                                    </span>
                                    <span
                                        className={cn(
                                            'inline-flex items-center rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider',
                                            BADGE_CLASSES[item.badgeTone ?? 'violet']
                                        )}
                                    >
                                        {item.badgeLabel}
                                    </span>
                                </div>

                                <h3 className="mt-1 line-clamp-2 text-[12.5px] font-extrabold leading-snug text-slate-900 dark:text-white">
                                    {item.title}
                                </h3>
                                <p className="mt-0.5 truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                    {item.subtitle}
                                </p>

                                {item.extraBadges && item.extraBadges.length > 0 && (
                                    <div className="mt-2 flex flex-wrap items-center gap-1">
                                        {item.extraBadges.map((b, bIdx) => (
                                            <span
                                                key={bIdx}
                                                className={cn(
                                                    'rounded-md px-1.5 py-0.5 text-[9px] font-extrabold',
                                                    BADGE_CLASSES[b.tone ?? 'neutral']
                                                )}
                                            >
                                                {b.label}
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <ChevronRight className="h-4 w-4 shrink-0 text-slate-400" />
                        </motion.button>
                    ))}
                </MobileCardList>
            )}

            {/* Touch Pagination */}
            {totalPages > 1 && (
                <div className="flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white px-3.5 py-2.5 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <span className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                        Hal <span className="font-mono font-extrabold text-slate-900 dark:text-white">{currentPage}</span> /{' '}
                        <span className="font-mono font-extrabold text-slate-900 dark:text-white">{totalPages}</span>
                    </span>
                    <div className="flex items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => onPageChange(Math.max(currentPage - 1, 1))}
                            disabled={currentPage <= 1}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 text-[11px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <ChevronLeft className="h-3.5 w-3.5" />
                            <span>Prev</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => onPageChange(Math.min(currentPage + 1, totalPages))}
                            disabled={currentPage >= totalPages}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 text-[11px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <span>Next</span>
                            <ChevronRight className="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            )}

            {/* Item Detail & Action Sheet */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                title={selectedItem?.title || moduleLabel}
                subtitle={selectedItem?.sheetSubtitle}
                heroBadge={selectedItem?.code}
                details={selectedItem?.details}
                actions={sheetActions}
            />

            {/* Year Picker Bottom Sheet */}
            <BottomSheet
                open={showYearSheet}
                onClose={() => setShowYearSheet(false)}
                title="Pilih Tahun Anggaran"
                subtitle={`Data ${moduleLabel} terisolasi per tahun anggaran`}
                icon={
                    <IconTile tone="mint" size="sm">
                        <Calendar className="h-4 w-4" />
                    </IconTile>
                }
            >
                <div className="space-y-2 pb-2">
                    {resolvedYears.map((yr) => {
                        const isActive = String(yr) === String(selectedYear);
                        const count = countPerYear[yr] ?? 0;
                        return (
                            <button
                                key={yr}
                                type="button"
                                onClick={() => {
                                    setShowYearSheet(false);
                                    if (!isActive) onYearChange(yr);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    isActive
                                        ? 'border-emerald-500 bg-emerald-50/75 dark:border-emerald-400/50 dark:bg-emerald-500/15'
                                        : 'border-slate-200 bg-white dark:border-white/10 dark:bg-white/[0.03]'
                                )}
                            >
                                <div>
                                    <p className="font-mono text-[14px] font-extrabold text-slate-900 text-sikas-num dark:text-white">
                                        Tahun {yr}
                                    </p>
                                    <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {count} baris data tersimpan
                                    </p>
                                </div>
                                {isActive && (
                                    <Check className="h-5 w-5 shrink-0 text-emerald-600 dark:text-lime-400" />
                                )}
                            </button>
                        );
                    })}
                </div>
            </BottomSheet>
        </div>
    );
}
