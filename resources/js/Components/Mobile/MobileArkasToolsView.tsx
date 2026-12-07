import { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    ArrowRight,
    Brain,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Database,
    FileSearch,
    FileSpreadsheet,
    Package,
    RefreshCw,
    RotateCw,
    Search,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import { useMemo, useState } from 'react';

export interface MobileArkasToolsViewProps {
    activeMainTab: 'katalog' | 'diagnosa';
    onChangeMainTab: (tab: 'katalog' | 'diagnosa') => void;
    keyword: string;
    setKeyword: (val: string) => void;
    year: string;
    activeYears: string[];
    localStats?: {
        total: number;
        perYear: Record<string, number>;
    };
    onYearChange: (yr: string) => void;
    onSearchSubmit: (e: React.FormEvent) => void;
    loading: boolean;
    error: string;
    results: any[];
    totalItems: number;
    fromItem: number;
    toItem: number;
    currentPage: number;
    lastPage: number;
    perPage: number;
    onPageChange: (page: number) => void;
    onPerPageChange: (pp: number) => void;
    isEmptyDb: boolean;
    lastSyncResult: { synced: number; updated: number; targetYear: string } | null;
    onOpenSyncModal: () => void;
    onExportCsv: () => void;
    isExporting: boolean;
    onOpenAiModal: () => void;
    canWrite?: boolean;
}

function formatRp(val: any): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(val) || 0);
}

/**
 * Tampilan Arkas Tools (Katalog Barang & Pusat Diagnosa AI) khusus Android (< md) bergaya Neo-Bento Dark Emerald.
 */
export default function MobileArkasToolsView({
    activeMainTab,
    onChangeMainTab,
    keyword,
    setKeyword,
    year,
    activeYears,
    localStats,
    onYearChange,
    onSearchSubmit,
    loading,
    error,
    results,
    totalItems,
    fromItem,
    toItem,
    currentPage,
    lastPage,
    perPage,
    onPageChange,
    onPerPageChange,
    isEmptyDb,
    lastSyncResult,
    onOpenSyncModal,
    onExportCsv,
    isExporting,
    onOpenAiModal,
    canWrite = true,
}: MobileArkasToolsViewProps) {
    const [yearSheetOpen, setYearSheetOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<any | null>(null);

    const yearOptions = useMemo(() => {
        const list = activeYears.map((y) => ({
            value: String(y),
            label: `Tahun ${y}`,
            count: localStats?.perYear ? Number(localStats.perYear[String(y)] ?? 0) : undefined,
        }));
        list.push({
            value: 'ALL',
            label: 'Semua Tahun',
            count: localStats?.total,
        });
        return list;
    }, [activeYears, localStats]);

    return (
        <div className={cn('space-y-4 md:hidden', activeMainTab === 'katalog' ? 'pb-20' : 'pb-8')}>
            {/* 1. Segmented Tab Switcher */}
            <PillTabs
                ariaLabel="Tab Arkas Tools"
                variant="segmented"
                fullWidth
                value={activeMainTab}
                onChange={(k) => onChangeMainTab(k as 'katalog' | 'diagnosa')}
                items={[
                    { key: 'katalog', label: 'Katalog & Sync' },
                    { key: 'diagnosa', label: 'Diagnosa AI' },
                ]}
            />

            {activeMainTab === 'katalog' ? (
                <div className="space-y-4">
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
                                    <Database className="h-3 w-3" />
                                    <span>Katalog SSH Lokal</span>
                                </div>

                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={() => setYearSheetOpen(true)}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11.5px] font-extrabold text-white shadow-sm backdrop-blur-md"
                                >
                                    <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                                    <span>{year === 'ALL' ? 'Semua Tahun' : `TA ${year}`}</span>
                                    <ChevronDown className="h-3.5 w-3.5 opacity-85" />
                                </motion.button>
                            </div>

                            <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                                <div className="min-w-0 flex-1">
                                    <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                        Referensi Barang Terindeks
                                    </p>
                                    <p className="sikas-num mt-1 truncate text-[26px] font-black leading-tight tracking-tight text-white">
                                        {totalItems.toLocaleString('id-ID')}{' '}
                                        <span className="text-[13px] font-bold text-emerald-100/80">Item</span>
                                    </p>
                                    <p className="mt-1 text-[11px] font-semibold text-emerald-100/80">
                                        {totalItems > 0
                                            ? `Menampilkan ${fromItem}–${toItem} (Hal ${currentPage}/${lastPage})`
                                            : 'Belum ada data di filter ini'}
                                    </p>
                                </div>

                                <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <Package className="h-6 w-6" />
                                </div>
                            </div>

                            {/* 2 Micro-Tiles */}
                            <div className="grid grid-cols-2 gap-2.5">
                                <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3 backdrop-blur-md">
                                    <div className="flex items-center gap-2">
                                        <span className="flex h-7 w-7 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200">
                                            <Sparkles className="h-3.5 w-3.5" />
                                        </span>
                                        <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                            Data Baru
                                        </p>
                                    </div>
                                    <p className="sikas-num mt-2 text-[15px] font-black text-white">
                                        {(lastSyncResult ? lastSyncResult.synced : 0).toLocaleString('id-ID')}
                                    </p>
                                </div>

                                <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3 backdrop-blur-md">
                                    <div className="flex items-center gap-2">
                                        <span className="flex h-7 w-7 items-center justify-center rounded-xl bg-amber-400/20 text-amber-200">
                                            <RotateCw className="h-3.5 w-3.5" />
                                        </span>
                                        <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                            Diperbarui
                                        </p>
                                    </div>
                                    <p className="sikas-num mt-2 text-[15px] font-black text-white">
                                        {(lastSyncResult ? lastSyncResult.updated : 0).toLocaleString('id-ID')}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </motion.section>

                    {/* Banner DB Lokal Kosong */}
                    {isEmptyDb && (
                        <div className="flex items-start gap-2.5 rounded-[20px] border border-amber-300/60 bg-pastel-amber/75 p-3.5 dark:border-amber-400/20 dark:bg-amber-400/10">
                            <IconTile tone="amber" size="sm" className="shrink-0">
                                <AlertTriangle className="h-4 w-4" />
                            </IconTile>
                            <div className="min-w-0">
                                <p className="text-[11.5px] font-extrabold text-amber-900 dark:text-amber-200">
                                    Database lokal SIKAS masih kosong
                                </p>
                                <p className="mt-0.5 text-[10.5px] font-medium leading-snug text-amber-800/90 dark:text-amber-300">
                                    Ketuk <strong>Sync Database</strong> di bawah untuk menyinkronkan referensi barang dari ARKAS.
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Search Form tanpa autoFocus agar keyboard tidak popup otomatis */}
                    <form onSubmit={onSearchSubmit} className="flex items-center gap-2">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="search"
                                value={keyword}
                                onChange={(e) => setKeyword(e.target.value)}
                                placeholder="Cari nama barang atau kode..."
                                className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                            />
                        </div>
                        <motion.button
                            type="submit"
                            whileTap={TAP_BUTTON}
                            disabled={loading}
                            className="flex min-h-[42px] shrink-0 items-center justify-center rounded-full bg-slate-900 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm disabled:opacity-50 dark:bg-lime-400 dark:text-slate-950"
                        >
                            {loading ? '...' : 'Cari'}
                        </motion.button>
                    </form>

                    {/* Error Message */}
                    {error && (
                        <div className="rounded-2xl border border-rose-200 bg-pastel-rose/70 p-3 text-[11.5px] font-semibold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                            {error}
                        </div>
                    )}

                    {/* Per Page Pills */}
                    <div className="flex items-center justify-between gap-2 px-0.5">
                        <span className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                            Baris per halaman:
                        </span>
                        <div className="flex items-center gap-1 rounded-full border border-slate-200/80 bg-white p-0.5 dark:border-white/10 dark:bg-[#15131F]">
                            {[50, 100, 200].map((pp) => (
                                <button
                                    key={pp}
                                    type="button"
                                    onClick={() => onPerPageChange(pp)}
                                    className={cn(
                                        'rounded-full px-2.5 py-1 text-[10.5px] font-extrabold transition sikas-num',
                                        perPage === pp
                                            ? 'bg-emerald-800 text-white dark:bg-lime-400 dark:text-slate-950'
                                            : 'text-slate-500 dark:text-slate-400',
                                    )}
                                >
                                    {pp}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Daftar Kartu Barang */}
                    {loading ? (
                        <MobileCardSkeleton count={4} />
                    ) : results.length > 0 ? (
                        <MobileCardList>
                            {results.map((item: any, idx: number) => {
                                const tone: IconTileTone =
                                    item.status === 'Data Baru'
                                        ? 'mint'
                                        : item.status === 'Perlu Update'
                                          ? 'amber'
                                          : 'sky';

                                return (
                                    <MobileListItem
                                        key={`${item.id_barang}-${idx}`}
                                        index={idx}
                                        tone={tone}
                                        icon={<Package className="h-5 w-5" />}
                                        title={item.nama_barang || '-'}
                                        subtitle={`${item.id_barang} • ${item.kode_rekening || (item.kode_belanja === 'RBM' ? 'Katalog Buku (RBM)' : '-')}`}
                                        amount={formatShortRupiah(Number(item.batas_atas) || 0)}
                                        meta={`${item.satuan || '-'} • TA ${item.tahun}`}
                                        badge={
                                            <div className="flex flex-wrap items-center gap-1">
                                                <StatusBadge
                                                    tone={
                                                        item.status === 'Data Baru'
                                                            ? 'success'
                                                            : item.status === 'Perlu Update'
                                                              ? 'warning'
                                                              : 'neutral'
                                                    }
                                                    dot={false}
                                                >
                                                    {item.status || 'Sudah Ada'}
                                                </StatusBadge>
                                                {item.is_expired && (
                                                    <StatusBadge tone="danger" dot={false}>
                                                        Kedaluwarsa
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        }
                                        onClick={() => setSelectedItem(item)}
                                        showChevron
                                    />
                                );
                            })}
                        </MobileCardList>
                    ) : (
                        <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                            <IconTile tone="slate" size="lg">
                                <Package />
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                Tidak ada data barang ditemukan
                            </p>
                            <p className="mt-1 text-[11.5px] font-medium text-slate-400">
                                Ubah kata kunci, pilih tahun lain, atau ketuk Sync Database.
                            </p>
                        </div>
                    )}

                    {/* Pagination Android */}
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

                    {/* Sticky Action Bar */}
                    <StickyMobileActionBar>
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            disabled={results.length === 0 || loading || isExporting}
                            onClick={onExportCsv}
                            className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-[12px] font-extrabold text-emerald-700 ring-1 ring-emerald-200/80 disabled:opacity-40 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/25"
                        >
                            <FileSpreadsheet className="h-4 w-4" />
                            <span>{isExporting ? '...' : 'CSV'}</span>
                        </motion.button>

                        {canWrite && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                disabled={loading}
                                onClick={onOpenSyncModal}
                                className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2 text-[13px] font-extrabold text-white shadow-md disabled:opacity-50"
                            >
                                <RefreshCw className="h-4 w-4" />
                                <span>Sync Database ARKAS</span>
                            </motion.button>
                        )}
                    </StickyMobileActionBar>
                </div>
            ) : (
                /* Tab 2: Pusat Diagnosa & Rekonsiliasi AI */
                <AnimatePresence mode="wait">
                    <motion.div
                        key="diagnosa"
                        variants={mobileFadeSlideVariants}
                        initial="hidden"
                        animate="visible"
                        exit="exit"
                        className="space-y-3.5"
                    >
                        <div className="sikas-mobile-hero-emerald sikas-shimmer-line relative overflow-hidden rounded-[28px] border border-emerald-300/20 p-5 text-white">
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-lime-300/20 blur-3xl"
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
                            <div className="relative space-y-3.5">
                                <div className="inline-flex items-center gap-1.5 rounded-full border border-lime-300/30 bg-lime-400/15 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200">
                                    <Sparkles className="h-3 w-3" />
                                    <span>SIKAS AI DeepSeek Suite</span>
                                </div>

                                <h3 className="text-[20px] font-black leading-snug tracking-tight text-white">
                                    Pusat Diagnosa &amp; Rekonsiliasi ARKAS
                                </h3>
                                <p className="text-[11.5px] font-medium leading-relaxed text-emerald-100/85">
                                    Inspeksi otomatis antara database desktop <code className="rounded bg-black/25 px-1.5 py-0.5 font-mono text-[10.5px] text-lime-200">arkas.db</code> dan pembukuan PostgreSQL SIKAS untuk mencegah overwrite dan mendeteksi selisih.
                                </p>

                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onOpenAiModal}
                                    className="flex min-h-[46px] w-full items-center justify-center gap-2 rounded-2xl bg-lime-400 px-4 py-2.5 text-[12.5px] font-extrabold text-emerald-950 shadow-md"
                                >
                                    <Brain className="h-4 w-4" />
                                    <span>Jalankan Audit &amp; Diagnosa AI</span>
                                    <ArrowRight className="h-4 w-4" />
                                </motion.button>
                            </div>
                        </div>

                        {/* 3 Pilar Diagnosa */}
                        <div className="space-y-2.5">
                            {[
                                {
                                    tone: 'violet' as IconTileTone,
                                    icon: <FileSearch />,
                                    title: 'Integritas Pagu & RKAS',
                                    desc: 'Membandingkan pagu murni/perubahan dan rincian belanja agar penarikan RKAS bebas error.',
                                    foot: 'Deteksi Selisih Alokasi',
                                },
                                {
                                    tone: 'rose' as IconTileTone,
                                    icon: <ShieldAlert />,
                                    title: 'Proteksi Overwrite BKU',
                                    desc: 'Menghitung transaksi lokal SIKAS yang berisiko tertimpa sebelum melakukan tarik data BKU.',
                                    foot: 'Perlindungan Data SPJ',
                                },
                                {
                                    tone: 'mint' as IconTileTone,
                                    icon: <Database />,
                                    title: 'Standar Satuan Harga (SSH)',
                                    desc: 'Memastikan referensi barang, rekening belanja, dan batas atas harga selalu sinkron.',
                                    foot: '23.000+ Acuan Barang',
                                },
                            ].map((pilar) => (
                                <div key={pilar.title} className="sikas-mobile-card flex items-start gap-3 p-4">
                                    <IconTile tone={pilar.tone} size="md" className="shrink-0">
                                        {pilar.icon}
                                    </IconTile>
                                    <div className="min-w-0 flex-1">
                                        <h4 className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                            {pilar.title}
                                        </h4>
                                        <p className="mt-1 text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                            {pilar.desc}
                                        </p>
                                        <div className="mt-2 inline-flex items-center gap-1 text-[10.5px] font-extrabold text-emerald-700 dark:text-lime-300">
                                            <CheckCircle2 className="h-3.5 w-3.5" />
                                            <span>{pilar.foot}</span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </motion.div>
                </AnimatePresence>
            )}

            {/* Year Picker Bottom Sheet */}
            <BottomSheet
                open={yearSheetOpen}
                onClose={() => setYearSheetOpen(false)}
                title="Pilih Tahun Katalog"
                subtitle="Filter data barang lokal berdasarkan tahun anggaran"
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {yearOptions.map((opt) => {
                        const active = String(year) === opt.value;
                        return (
                            <motion.button
                                key={opt.value}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => {
                                    onYearChange(opt.value);
                                    setYearSheetOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <div>
                                    <p className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        {opt.label}
                                    </p>
                                    {typeof opt.count === 'number' && (
                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            {opt.count.toLocaleString('id-ID')} item tersimpan
                                        </p>
                                    )}
                                </div>
                                {active && (
                                    <StatusBadge tone="success" dot>
                                        Aktif
                                    </StatusBadge>
                                )}
                            </motion.button>
                        );
                    })}
                </div>
            </BottomSheet>

            {/* Detail Item Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone="mint" size="md">
                        <Package />
                    </IconTile>
                }
                title={selectedItem?.nama_barang || 'Detail Barang'}
                subtitle={`ID: ${selectedItem?.id_barang || '-'}`}
                heroAmount={selectedItem ? formatRp(selectedItem.batas_atas) : ''}
                heroBadge={
                    selectedItem ? (
                        <StatusBadge
                            tone={
                                selectedItem.status === 'Data Baru'
                                    ? 'success'
                                    : selectedItem.status === 'Perlu Update'
                                      ? 'warning'
                                      : 'neutral'
                            }
                            dot={false}
                        >
                            {selectedItem.status || 'Sudah Ada'}
                        </StatusBadge>
                    ) : undefined
                }
                details={
                    selectedItem
                        ? [
                              { label: 'Satuan', value: selectedItem.satuan || '-' },
                              { label: 'Tahun Anggaran', value: selectedItem.tahun || '-' },
                              {
                                  label: 'Kode Rekening',
                                  value:
                                      selectedItem.kode_rekening ||
                                      (selectedItem.kode_belanja === 'RBM' ? 'Katalog Buku (RBM)' : '-'),
                                  fullWidth: true,
                              },
                              {
                                  label: 'Rekening Belanja',
                                  value:
                                      selectedItem.rekening ||
                                      (selectedItem.kode_belanja === 'RBM'
                                          ? 'Belanja Modal Buku (5.2.05.01.01.*)'
                                          : '-'),
                                  fullWidth: true,
                              },
                          ]
                        : undefined
                }
                actions={[]}
            />
        </div>
    );
}
