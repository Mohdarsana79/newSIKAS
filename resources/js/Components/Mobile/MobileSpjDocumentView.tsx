import DatePicker from '@/Components/DatePicker';
import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import { AnimatePresence, motion } from 'framer-motion';
import {
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    Download,
    FileCheck2,
    FileText,
    Filter,
    Receipt,
    RotateCcw,
    Search,
    Sparkles,
    Trash2,
    Wand2,
} from 'lucide-react';
import { ReactNode, useMemo, useState } from 'react';

export interface SpjMobileItem {
    id: number;
    number?: number;
    kode_rekening: string;
    uraian: string;
    tanggal: string;
    jumlah: string;
    [key: string]: any;
}

export interface MobileSpjDocumentViewProps {
    docType: 'kwitansi' | 'tanda_terima';
    items: SpjMobileItem[];
    loading: boolean;
    stats: {
        total: number;
        available: number;
    };
    pagination: {
        current_page?: number;
        last_page?: number;
        total?: number;
        per_page?: number;
    };
    filters: {
        search: string;
        start_date: string;
        end_date: string;
    };
    onFilterChange: (key: 'search' | 'start_date' | 'end_date', value: string) => void;
    onResetFilters: () => void;
    onPageChange: (page: number) => void;
    customTemplatesCount?: number;
    headerExtraSlot?: ReactNode;
    templateSelectorSlot?: ReactNode;
    onOpenGenerate: () => void;
    onOpenTemplates?: () => void;
    onOpenDownloadAll: () => void;
    onOpenDeleteAll: () => void;
    buildItemActions: (item: SpjMobileItem) => MobileSheetAction[];
    canWrite?: boolean;
}

const KWITANSI_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'kwitansi.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-kwitansi.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-kwitansi.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-kwitansi.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-kwitansi.index' },
];

const TANDA_TERIMA_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'tanda-terima.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-tanda-terima.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-tanda-terima.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-tanda-terima.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-tanda-terima.index' },
];

/**
 * Tampilan bersama Kwitansi & Tanda Terima khusus Android (< md) bergaya Neo-Bento Dark Emerald:
 * - Strip switcher 4 varian BOSP 1-baris
 * - Neo-Bento Dark Emerald Hero Card (Total Tersedia & Siap Generate + Aksi Template/Hapus Semua)
 * - Quick Search + Trigger Bottom Sheet Filter Rentang Tanggal (hemat ruang vertikal)
 * - Kartu dokumen berwarna -> ketuk membuka Detail & Format Cetak/Preview Action Bottom Sheet
 * - Sticky Action Bar (Download All + Generate Otomatis)
 */
export default function MobileSpjDocumentView({
    docType,
    items,
    loading,
    stats,
    pagination,
    filters,
    onFilterChange,
    onResetFilters,
    onPageChange,
    customTemplatesCount = 0,
    headerExtraSlot,
    templateSelectorSlot,
    onOpenGenerate,
    onOpenTemplates,
    onOpenDownloadAll,
    onOpenDeleteAll,
    buildItemActions,
    canWrite = true,
}: MobileSpjDocumentViewProps) {
    const routePrefix = usePage<any>().props.routePrefix || '';
    const [filterSheetOpen, setFilterSheetOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<SpjMobileItem | null>(null);

    const isKwitansi = docType === 'kwitansi';
    const docLabel = isKwitansi ? 'Kwitansi' : 'Tanda Terima';
    const variants = isKwitansi ? KWITANSI_VARIANTS : TANDA_TERIMA_VARIANTS;
    const activeVariant = variants.find((v) => v.prefix === routePrefix) ?? variants[0];

    const totalDocs = Number(pagination.total ?? stats.total ?? 0);
    const availableCount = Number(stats.available ?? 0);
    const currentPage = pagination.current_page || 1;
    const lastPage = pagination.last_page || 1;
    const hasDateFilter = Boolean(filters.start_date || filters.end_date);

    const selectedActions = useMemo<MobileSheetAction[]>(() => {
        if (!selectedItem) return [];
        return buildItemActions(selectedItem);
    }, [buildItemActions, selectedItem]);

    const switchVariant = (routeName: string) => {
        try {
            router.visit(route(routeName));
        } catch {
            // noop
        }
    };

    return (
        <div className="space-y-4 pb-20 md:hidden">
            {/* 1. Strip Varian BOSP 1-Baris */}
            <div className="no-scrollbar -mx-3.5 flex items-center gap-1.5 overflow-x-auto px-3.5 py-0.5">
                {variants.map((v) => {
                    const active = v.key === activeVariant.key;
                    return (
                        <motion.button
                            key={v.key}
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => !active && switchVariant(v.routeName)}
                            className={cn(
                                'shrink-0 rounded-full px-3.5 py-2 text-[11.5px] font-extrabold transition',
                                active
                                    ? 'bg-emerald-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                            )}
                        >
                            {v.shortLabel}
                        </motion.button>
                    );
                })}
            </div>

            {/* 2. Neo-Bento Dark Emerald Hero Card */}
            <motion.section
                initial={{ opacity: 0, y: 12, scale: 0.985 }}
                animate={{ opacity: 1, y: 0, scale: 1 }}
                transition={EASE_SMOOTH}
                className="sikas-mobile-hero-emerald sikas-shimmer-line relative overflow-hidden rounded-[28px] border border-emerald-300/20 p-5 text-white"
            >
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-lime-300/20 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -bottom-16 -left-12 h-44 w-44 rounded-full bg-emerald-300/20 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 opacity-[0.07]"
                    style={{
                        backgroundImage:
                            'radial-gradient(circle at 1px 1px, rgba(255,255,255,0.9) 1px, transparent 0)',
                        backgroundSize: '18px 18px',
                    }}
                />

                <div className="relative space-y-4">
                    <div className="flex items-center justify-between gap-2">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-md">
                            <Sparkles className="h-3 w-3" />
                            <span>SPJ · {activeVariant.fullLabel}</span>
                        </div>

                        {canWrite && totalDocs > 0 && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenDeleteAll}
                                aria-label={`Hapus semua ${docLabel}`}
                                className="inline-flex items-center gap-1 rounded-full border border-rose-300/30 bg-rose-500/20 px-2.5 py-1 text-[10.5px] font-extrabold text-rose-100 backdrop-blur-md"
                            >
                                <Trash2 className="h-3 w-3" />
                                <span>Hapus</span>
                            </motion.button>
                        )}
                    </div>

                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                Total {docLabel} Tercatat
                            </p>
                            <p className="sikas-num mt-1 truncate text-[28px] font-black leading-tight tracking-tight text-white">
                                {totalDocs.toLocaleString('id-ID')}{' '}
                                <span className="text-[13px] font-bold text-emerald-100/80">Dokumen</span>
                            </p>
                            <p className="mt-1 text-[11px] font-semibold text-emerald-100/80">
                                {lastPage > 1 ? `Halaman ${currentPage} dari ${lastPage}` : 'Hasil generate transaksi BKU'}
                            </p>
                        </div>

                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                            {isKwitansi ? <Receipt className="h-6 w-6" /> : <FileCheck2 className="h-6 w-6" />}
                        </div>
                    </div>

                    {/* 2 Bento Micro-Tiles */}
                    {canWrite && (
                    <div className="grid grid-cols-2 gap-2.5">
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            disabled={availableCount === 0}
                            onClick={onOpenGenerate}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16] disabled:opacity-65"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <Wand2 className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-lime-400/20 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-lime-200">
                                    {availableCount > 0 ? 'Siap' : 'Lengkap'}
                                </span>
                            </div>
                            <div className="mt-2">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                    Belum Dibuat
                                </p>
                                <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                    {availableCount.toLocaleString('id-ID')} BKU
                                </p>
                            </div>
                        </motion.button>

                        {onOpenTemplates ? (
                            <motion.button
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={onOpenTemplates}
                                className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-400/20 text-sky-200 ring-1 ring-sky-300/30">
                                        <FileText className="h-4 w-4" />
                                    </span>
                                    <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                        Word
                                    </span>
                                </div>
                                <div className="mt-2">
                                    <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                        Template Kustom
                                    </p>
                                    <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                        {customTemplatesCount} Desain
                                    </p>
                                </div>
                            </motion.button>
                        ) : (
                            <div className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 backdrop-blur-md">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-400/20 text-sky-200 ring-1 ring-sky-300/30">
                                        <FileText className="h-4 w-4" />
                                    </span>
                                    <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                        PDF
                                    </span>
                                </div>
                                <div className="mt-2">
                                    <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                        Ditampilkan
                                    </p>
                                    <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                        {items.length} Data
                                    </p>
                                </div>
                            </div>
                        )}
                    </div>
                    )}
                </div>
            </motion.section>

            {/* Slot Pengaturan Tambahan (mis. Aktifkan Nama Toko & Penerima) */}
            {headerExtraSlot && <div className="sikas-mobile-card p-3">{headerExtraSlot}</div>}

            {/* Slot Selector Template Opsional (untuk Tanda Terima) */}
            {templateSelectorSlot && <div className="sikas-mobile-card p-3">{templateSelectorSlot}</div>}

            {/* 3. Pencarian Cepat + Tombol Filter Tanggal Bottom Sheet */}
            <div className="flex items-center gap-2">
                <div className="relative flex-1">
                    <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        type="search"
                        value={filters.search}
                        onChange={(e) => onFilterChange('search', e.target.value)}
                        placeholder={`Cari uraian atau kode rekening...`}
                        className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                    />
                </div>

                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => setFilterSheetOpen(true)}
                    aria-label="Filter tanggal"
                    className={cn(
                        'relative flex h-[42px] w-[42px] shrink-0 items-center justify-center rounded-full border shadow-sm transition',
                        hasDateFilter
                            ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:border-lime-400/50 dark:bg-lime-400/15 dark:text-lime-300'
                            : 'border-slate-200/90 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                    )}
                >
                    <Filter className="h-4 w-4" />
                    {hasDateFilter && (
                        <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-emerald-600 dark:bg-lime-400" />
                    )}
                </motion.button>
            </div>

            {/* Active Date Chip */}
            {hasDateFilter && (
                <div className="flex items-center justify-between gap-2 rounded-2xl border border-emerald-200/70 bg-emerald-50/75 px-3.5 py-2 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                    <span className="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-800 dark:text-emerald-200">
                        <CalendarRange className="h-3.5 w-3.5" />
                        <span>
                            {filters.start_date || '...'} s/d {filters.end_date || '...'}
                        </span>
                    </span>
                    <button
                        type="button"
                        onClick={onResetFilters}
                        className="inline-flex items-center gap-1 text-[11px] font-extrabold text-rose-600 dark:text-rose-300"
                    >
                        <RotateCcw className="h-3 w-3" />
                        Reset
                    </button>
                </div>
            )}

            {/* 4. Daftar Kartu Dokumen */}
            <AnimatePresence mode="wait">
                <motion.div
                    key={`${currentPage}-${filters.search}-${filters.start_date}-${filters.end_date}`}
                    variants={mobileFadeSlideVariants}
                    initial="hidden"
                    animate="visible"
                    exit="exit"
                >
                    {loading ? (
                        <MobileCardSkeleton count={4} />
                    ) : items.length > 0 ? (
                        <MobileCardList>
                            {items.map((item, idx) => (
                                <MobileListItem
                                    key={item.id}
                                    index={idx}
                                    tone={isKwitansi ? 'lime' : 'mint'}
                                    icon={isKwitansi ? <Receipt className="h-5 w-5" /> : <FileCheck2 className="h-5 w-5" />}
                                    title={item.uraian || '-'}
                                    subtitle={`Rek. ${item.kode_rekening}`}
                                    amount={item.jumlah}
                                    meta={item.tanggal}
                                    onClick={() => setSelectedItem(item)}
                                    showChevron
                                />
                            ))}
                        </MobileCardList>
                    ) : (
                        <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                            <IconTile tone="slate" size="lg">
                                {isKwitansi ? <Receipt /> : <FileCheck2 />}
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                Tidak ada {docLabel.toLowerCase()} ditemukan
                            </p>
                            <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                                {filters.search || hasDateFilter
                                    ? 'Coba ubah filter pencarian atau rentang tanggal.'
                                    : `Ketuk Generate Otomatis di bawah untuk membuat ${docLabel.toLowerCase()} dari transaksi BKU.`}
                            </p>
                            {(filters.search || hasDateFilter) && (
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onResetFilters}
                                    className="mt-4 inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-4 py-2 text-[11.5px] font-extrabold text-white dark:bg-lime-400 dark:text-slate-950"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" />
                                    Hapus Filter
                                </motion.button>
                            )}
                        </div>
                    )}
                </motion.div>
            </AnimatePresence>

            {/* 5. Pagination Android */}
            {lastPage > 1 && (
                <div className="flex items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white p-2.5 shadow-sm dark:border-white/10 dark:bg-[#15131F]">
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={currentPage <= 1 || loading}
                        onClick={() => onPageChange(currentPage - 1)}
                        className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-[11.5px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:text-slate-200"
                    >
                        <ChevronLeft className="h-4 w-4" />
                        <span>Prev</span>
                    </motion.button>

                    <span className="sikas-num text-[11.5px] font-extrabold text-slate-600 dark:text-slate-300">
                        Hal {currentPage} / {lastPage.toLocaleString('id-ID')}
                    </span>

                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={currentPage >= lastPage || loading}
                        onClick={() => onPageChange(currentPage + 1)}
                        className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-[11.5px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:text-slate-200"
                    >
                        <span>Next</span>
                        <ChevronRight className="h-4 w-4" />
                    </motion.button>
                </div>
            )}

            {/* 6. Sticky Action Bar */}
            <StickyMobileActionBar>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={onOpenDownloadAll}
                    className={cn(
                        'flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-slate-100 px-3.5 py-2 text-[12px] font-extrabold text-slate-800 dark:bg-white/10 dark:text-white',
                        !canWrite && 'flex-1',
                    )}
                >
                    <Download className="h-4 w-4 text-emerald-600 dark:text-lime-300" />
                    <span>Unduh Semua</span>
                </motion.button>

                {canWrite && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={availableCount === 0}
                        onClick={onOpenGenerate}
                        className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2 text-[13px] font-extrabold text-white shadow-md disabled:opacity-45"
                    >
                        <Wand2 className="h-4 w-4" />
                        <span>Generate ({availableCount})</span>
                    </motion.button>
                )}
            </StickyMobileActionBar>

            {/* 7. Bottom Sheet Filter Rentang Tanggal */}
            <BottomSheet
                open={filterSheetOpen}
                onClose={() => setFilterSheetOpen(false)}
                title={`Filter ${docLabel}`}
                subtitle="Saring dokumen berdasarkan rentang tanggal transaksi"
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarRange />
                    </IconTile>
                }
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3">
                        <div>
                            <label className="mb-1.5 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-300">
                                Tanggal Mulai
                            </label>
                            <DatePicker
                                value={filters.start_date}
                                onChange={(date) => onFilterChange('start_date', date ? format(date, 'yyyy-MM-dd') : '')}
                                placeholder="Pilih Tanggal Mulai"
                            />
                        </div>
                        <div>
                            <label className="mb-1.5 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-300">
                                Tanggal Akhir
                            </label>
                            <DatePicker
                                value={filters.end_date}
                                onChange={(date) => onFilterChange('end_date', date ? format(date, 'yyyy-MM-dd') : '')}
                                placeholder="Pilih Tanggal Akhir"
                            />
                        </div>
                    </div>

                    <div className="flex items-center gap-2.5 pt-2">
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => {
                                onResetFilters();
                                setFilterSheetOpen(false);
                            }}
                            className="flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-4 py-2 text-[12.5px] font-extrabold text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                        >
                            <RotateCcw className="h-3.5 w-3.5" />
                            <span>Reset</span>
                        </motion.button>
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setFilterSheetOpen(false)}
                            className="flex min-h-[44px] flex-[1.5] items-center justify-center rounded-2xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2 text-[12.5px] font-extrabold text-white shadow-md"
                        >
                            Terapkan Filter
                        </motion.button>
                    </div>
                </div>
            </BottomSheet>

            {/* 8. Action Bottom Sheet per Item */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone={isKwitansi ? 'lime' : 'mint'} size="md">
                        {isKwitansi ? <Receipt /> : <FileCheck2 />}
                    </IconTile>
                }
                title={selectedItem?.uraian || `Detail ${docLabel}`}
                subtitle={selectedItem ? `Tanggal ${selectedItem.tanggal}` : ''}
                heroAmount={selectedItem?.jumlah || ''}
                heroBadge={
                    selectedItem ? (
                        <StatusBadge tone="violet" dot={false}>
                            {selectedItem.kode_rekening}
                        </StatusBadge>
                    ) : undefined
                }
                actions={selectedActions}
            />
        </div>
    );
}
