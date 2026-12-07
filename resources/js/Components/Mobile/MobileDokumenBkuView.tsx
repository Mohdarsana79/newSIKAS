import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import IconTile from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    FileCheck2,
    FilePlus2,
    FolderOpen,
    Link2,
    Plus,
    Search,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';

export interface DokumenItem {
    id: number;
    buku_kas_umum_id?: number;
    nama_dokumen: string;
    link_drive: string;
}

export interface BkuDokumenRow {
    id: number;
    uraian: string;
    uraian_opsional?: string | null;
    tanggal_transaksi: string;
    dokumen: DokumenItem | null;
}

export interface MobileDokumenBkuViewProps {
    variantKey: 'reguler' | 'silpa' | 'kinerja' | 'kinerja_silpa' | 'bosda';
    penganggarans: { id: number; tahun_anggaran: string }[];
    selectedTahun: string;
    onChangeTahun: (tahunId: string) => void;
    selectedBulan: string;
    onChangeBulan: (bulanVal: string) => void;
    search: string;
    onChangeSearch: (q: string) => void;
    bkuList: BkuDokumenRow[];
    pagination: any;
    loading: boolean;
    onPageChange: (url: string) => void;
    onOpenAddModal: (item: BkuDokumenRow) => void;
    onOpenDeleteModal: (dokumenId: number) => void;
    canWrite?: boolean;
}

const VARIANT_ITEMS = [
    { key: 'reguler', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'dokumen.index' },
    { key: 'silpa', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP', routeName: 'silpa-dokumen.index' },
    { key: 'kinerja', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-dokumen.index' },
    { key: 'kinerja_silpa', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-dokumen.index' },
    { key: 'bosda', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-dokumen.index' },
];

const MONTHS_MAP = [
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

type DokumenStatusFilter = 'all' | 'attached' | 'missing';

/**
 * Tampilan Dokumen BKU (Lampiran Google Drive SPJ) khusus Android (< md) bergaya Neo-Bento Dark Emerald:
 * - Strip switcher 4 varian BOSP 1-baris
 * - Neo-Bento Dark Emerald Hero Card + Ring Progress Lampiran + Year Picker Bottom Sheet + ModernMonthSelector
 * - Filter Status Pill (Semua | Terlampir | Belum Ada) + Pencarian Cepat
 * - Kartu Transaksi BKU -> ketuk membuka Detail & Aksi Bottom Sheet (Buka Drive / Tambah / Hapus)
 */
export default function MobileDokumenBkuView({
    variantKey,
    penganggarans,
    selectedTahun,
    onChangeTahun,
    selectedBulan,
    onChangeBulan,
    search,
    onChangeSearch,
    bkuList,
    pagination,
    loading,
    onPageChange,
    onOpenAddModal,
    onOpenDeleteModal,
    canWrite = true,
}: MobileDokumenBkuViewProps) {
    const [yearSheetOpen, setYearSheetOpen] = useState(false);
    const [statusFilter, setStatusFilter] = useState<DokumenStatusFilter>('all');
    const [selectedItem, setSelectedItem] = useState<BkuDokumenRow | null>(null);

    const activeVariant = VARIANT_ITEMS.find((v) => v.key === variantKey) ?? VARIANT_ITEMS[0];
    const selectedYearObj = penganggarans.find((p) => String(p.id) === String(selectedTahun));
    const selectedMonthLabel = MONTHS_MAP.find((m) => m.value === String(selectedBulan))?.label ?? '';
    const isReady = Boolean(selectedTahun && selectedBulan);

    const docStats = useMemo(() => {
        const total = bkuList.length;
        const attached = bkuList.filter((it) => Boolean(it.dokumen)).length;
        const missing = total - attached;
        const pct = total > 0 ? Math.round((attached / total) * 100) : 0;
        return { total, attached, missing, pct };
    }, [bkuList]);

    const visibleItems = useMemo(() => {
        if (statusFilter === 'attached') return bkuList.filter((it) => Boolean(it.dokumen));
        if (statusFilter === 'missing') return bkuList.filter((it) => !it.dokumen);
        return bkuList;
    }, [bkuList, statusFilter]);

    const selectedActions = useMemo<MobileSheetAction[]>(() => {
        if (!selectedItem) return [];
        if (selectedItem.dokumen) {
            const actions: MobileSheetAction[] = [
                {
                    id: 'open-drive',
                    label: `Buka Dokumen (${selectedItem.dokumen.nama_dokumen})`,
                    icon: <ExternalLink className="h-4 w-4" />,
                    tone: 'primary',
                    onClick: () => {
                        window.open(selectedItem.dokumen!.link_drive, '_blank', 'noopener,noreferrer');
                    },
                },
            ];
            if (canWrite) {
                actions.push({
                    id: 'delete-doc',
                    label: 'Hapus Tautan Dokumen',
                    icon: <Trash2 className="h-4 w-4" />,
                    tone: 'danger',
                    onClick: () => onOpenDeleteModal(selectedItem.dokumen!.id),
                });
            }
            return actions;
        }
        if (!canWrite) return [];
        return [
            {
                id: 'add-doc',
                label: 'Tambahkan Link Drive Dokumen',
                icon: <Plus className="h-4 w-4" />,
                tone: 'primary',
                onClick: () => onOpenAddModal(selectedItem),
            },
        ];
    }, [canWrite, onOpenAddModal, onOpenDeleteModal, selectedItem]);

    const switchVariant = (routeName: string) => {
        try {
            router.visit(route(routeName));
        } catch {
            // noop
        }
    };

    return (
        <div className="space-y-4 pb-8 md:hidden">
            {/* 1. Strip Varian BOSP 1-Baris */}
            <div className="no-scrollbar -mx-3.5 flex items-center gap-1.5 overflow-x-auto px-3.5 py-0.5">
                {VARIANT_ITEMS.map((v) => {
                    const active = v.key === variantKey;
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
                            <span>Dokumen BKU · {activeVariant.fullLabel}</span>
                        </div>

                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setYearSheetOpen(true)}
                            className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11.5px] font-extrabold text-white shadow-sm backdrop-blur-md"
                        >
                            <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                            <span>{selectedYearObj ? `TA ${selectedYearObj.tahun_anggaran}` : 'Pilih Tahun'}</span>
                            <ChevronDown className="h-3.5 w-3.5 opacity-85" />
                        </motion.button>
                    </div>

                    {/* Panel Inti: Progres Lampiran + Donut Ring Gauge */}
                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                {isReady
                                    ? `Lampiran ${selectedMonthLabel} ${selectedYearObj?.tahun_anggaran || ''}`
                                    : 'Arsip Bukti Transaksi'}
                            </p>
                            <p className="sikas-num mt-1 truncate text-[26px] font-black leading-tight tracking-tight text-white">
                                {isReady ? (
                                    <>
                                        {docStats.attached}{' '}
                                        <span className="text-[13px] font-bold text-emerald-100/80">
                                            / {docStats.total} Terlampir
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-[18px]">Pilih Periode</span>
                                )}
                            </p>
                            <p className="mt-1 text-[11px] font-semibold text-emerald-100/80">
                                {isReady
                                    ? `${pagination?.total ?? docStats.total} transaksi ditemukan pada bulan ini`
                                    : 'Tentukan Tahun Anggaran & Bulan di bawah'}
                            </p>
                        </div>

                        {(() => {
                            const size = 70;
                            const stroke = 6.5;
                            const radius = (size - stroke) / 2;
                            const circumference = 2 * Math.PI * radius;
                            const dashOffset = circumference - (docStats.pct / 100) * circumference;

                            return (
                                <div className="relative flex h-[70px] w-[70px] shrink-0 items-center justify-center rounded-full bg-emerald-950/35 ring-1 ring-white/10">
                                    <svg
                                        width={size}
                                        height={size}
                                        viewBox={`0 0 ${size} ${size}`}
                                        className="-rotate-90"
                                        aria-hidden="true"
                                    >
                                        <defs>
                                            <linearGradient id="dokBkuRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                                <stop offset="0%" stopColor="#d9f99d" />
                                                <stop offset="55%" stopColor="#bef264" />
                                                <stop offset="100%" stopColor="#34d399" />
                                            </linearGradient>
                                        </defs>
                                        <circle
                                            cx={size / 2}
                                            cy={size / 2}
                                            r={radius}
                                            fill="none"
                                            stroke="rgba(255,255,255,0.14)"
                                            strokeWidth={stroke}
                                        />
                                        <motion.circle
                                            cx={size / 2}
                                            cy={size / 2}
                                            r={radius}
                                            fill="none"
                                            stroke="url(#dokBkuRingGrad)"
                                            strokeWidth={stroke}
                                            strokeLinecap="round"
                                            strokeDasharray={circumference}
                                            initial={{ strokeDashoffset: circumference }}
                                            animate={{ strokeDashoffset: dashOffset }}
                                            transition={{ duration: 0.75, ease: [0.22, 1, 0.36, 1] }}
                                        />
                                    </svg>
                                    <div className="absolute inset-0 flex flex-col items-center justify-center">
                                        <span className="sikas-num text-[14px] font-black leading-none text-lime-200">
                                            {docStats.pct}%
                                        </span>
                                        <span className="mt-0.5 text-[8px] font-extrabold uppercase tracking-wider text-emerald-100/70">
                                            Arsip
                                        </span>
                                    </div>
                                </div>
                            );
                        })()}
                    </div>

                    {/* 2 Bento Micro-Tiles Interaktif */}
                    <div className="grid grid-cols-2 gap-2.5">
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setStatusFilter((p) => (p === 'attached' ? 'all' : 'attached'))}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <FileCheck2 className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-lime-200">
                                    Drive
                                </span>
                            </div>
                            <div className="mt-2">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                    Sudah Terlampir
                                </p>
                                <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                    {docStats.attached} Dokumen
                                </p>
                            </div>
                        </motion.button>

                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setStatusFilter((p) => (p === 'missing' ? 'all' : 'missing'))}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-400/20 text-amber-200 ring-1 ring-amber-300/30">
                                    <FilePlus2 className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                    Tindakan
                                </span>
                            </div>
                            <div className="mt-2">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                    Belum Ada Link
                                </p>
                                <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                    {docStats.missing} Transaksi
                                </p>
                            </div>
                        </motion.button>
                    </div>
                </div>
            </motion.section>

            {/* 3. Pemilih Periode Modern (Tahun & Bulan) */}
            <div className="sikas-mobile-card space-y-3 p-3.5">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400">
                        Periode Transaksi
                    </span>
                    <button
                        type="button"
                        onClick={() => setYearSheetOpen(true)}
                        className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-[11px] font-extrabold text-slate-700 dark:bg-white/10 dark:text-slate-200"
                    >
                        <CalendarDays className="h-3 w-3 text-emerald-600 dark:text-lime-300" />
                        <span>{selectedYearObj ? `TA ${selectedYearObj.tahun_anggaran}` : 'Pilih Tahun'}</span>
                    </button>
                </div>

                <ModernMonthSelector
                    label="Bulan"
                    sheetTitle="Pilih Bulan Dokumen BKU"
                    value={selectedMonthLabel || 'Pilih Bulan'}
                    disabled={!selectedTahun}
                    loading={loading}
                    onChange={(titleMonth) => {
                        const found = MONTHS_MAP.find((m) => m.label.toLowerCase() === titleMonth.toLowerCase());
                        if (found) onChangeBulan(found.value);
                    }}
                    className="w-full justify-between"
                />
            </div>

            {/* 4. Filter Status + Pencarian (saat periode siap) */}
            {isReady && (
                <>
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => onChangeSearch(e.target.value)}
                            placeholder="Cari uraian transaksi BKU..."
                            className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                        />
                    </div>

                    <PillTabs
                        ariaLabel="Filter status lampiran dokumen"
                        variant="segmented"
                        fullWidth
                        value={statusFilter}
                        onChange={(k) => setStatusFilter(k as DokumenStatusFilter)}
                        items={[
                            { key: 'all', label: `Semua (${docStats.total})` },
                            { key: 'attached', label: `Terlampir (${docStats.attached})` },
                            { key: 'missing', label: `Belum (${docStats.missing})` },
                        ]}
                    />
                </>
            )}

            {/* 5. Daftar Transaksi BKU */}
            {!isReady ? (
                <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                    <IconTile tone="mint" size="lg">
                        <FolderOpen />
                    </IconTile>
                    <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                        {!selectedTahun ? 'Pilih Tahun Anggaran Terlebih Dahulu' : 'Pilih Bulan Transaksi'}
                    </p>
                    <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                        {!selectedTahun
                            ? 'Ketuk tombol di bawah untuk memilih tahun anggaran agar daftar transaksi BKU dapat dimuat.'
                            : 'Ketuk pemilih Bulan di atas untuk menampilkan daftar transaksi BKU.'}
                    </p>
                    {!selectedTahun && penganggarans.length > 0 && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setYearSheetOpen(true)}
                            className="mt-4 inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-emerald-800 to-emerald-600 px-5 py-2.5 text-[12px] font-extrabold text-white shadow-md"
                        >
                            <CalendarDays className="h-4 w-4" />
                            <span>Pilih Tahun Anggaran</span>
                        </motion.button>
                    )}
                </div>
            ) : loading ? (
                <MobileCardSkeleton count={4} />
            ) : visibleItems.length > 0 ? (
                <AnimatePresence mode="wait">
                    <motion.div
                        key={`${selectedTahun}-${selectedBulan}-${statusFilter}-${search}`}
                        variants={mobileFadeSlideVariants}
                        initial="hidden"
                        animate="visible"
                        exit="exit"
                    >
                        <MobileCardList>
                            {visibleItems.map((item, idx) => {
                                const hasDoc = Boolean(item.dokumen);
                                const titleText = item.uraian_opsional || item.uraian || '-';
                                return (
                                    <MobileListItem
                                        key={item.id}
                                        index={idx}
                                        tone={hasDoc ? 'mint' : 'amber'}
                                        icon={hasDoc ? <Link2 className="h-5 w-5" /> : <FilePlus2 className="h-5 w-5" />}
                                        title={titleText}
                                        subtitle={
                                            hasDoc
                                                ? `Dokumen: ${item.dokumen!.nama_dokumen}`
                                                : 'Belum ada tautan dokumen Drive'
                                        }
                                        meta={item.tanggal_transaksi}
                                        badge={
                                            hasDoc ? (
                                                <StatusBadge tone="success" dot={false}>
                                                    Terlampir
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge tone="warning" dot>
                                                    Belum Ada Link
                                                </StatusBadge>
                                            )
                                        }
                                        onClick={() => setSelectedItem(item)}
                                        showChevron
                                    />
                                );
                            })}
                        </MobileCardList>
                    </motion.div>
                </AnimatePresence>
            ) : (
                <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                    <IconTile tone="slate" size="lg">
                        <FolderOpen />
                    </IconTile>
                    <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                        Tidak ada transaksi ditemukan
                    </p>
                    <p className="mt-1 text-[11.5px] font-medium text-slate-400">
                        Coba ubah filter status atau kata kunci pencarian.
                    </p>
                </div>
            )}

            {/* 6. Pagination Android */}
            {isReady && pagination && pagination.links && pagination.links.length > 3 && (
                <div className="flex items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white p-2.5 shadow-sm dark:border-white/10 dark:bg-[#15131F]">
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={!pagination.prev_page_url}
                        onClick={() => onPageChange(pagination.prev_page_url)}
                        className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-[11.5px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:text-slate-200"
                    >
                        <ChevronLeft className="h-4 w-4" />
                        <span>Prev</span>
                    </motion.button>

                    <span className="sikas-num text-[11.5px] font-extrabold text-slate-600 dark:text-slate-300">
                        Hal {pagination.current_page || 1} / {pagination.last_page || 1}
                    </span>

                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={!pagination.next_page_url}
                        onClick={() => onPageChange(pagination.next_page_url)}
                        className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-[11.5px] font-extrabold text-slate-700 disabled:opacity-40 dark:border-white/10 dark:text-slate-200"
                    >
                        <span>Next</span>
                        <ChevronRight className="h-4 w-4" />
                    </motion.button>
                </div>
            )}

            {/* 7. Year Picker Bottom Sheet */}
            <BottomSheet
                open={yearSheetOpen}
                onClose={() => setYearSheetOpen(false)}
                title="Pilih Tahun Anggaran"
                subtitle={`Daftar tahun untuk ${activeVariant.fullLabel}`}
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {penganggarans.map((p) => {
                        const active = String(p.id) === String(selectedTahun);
                        return (
                            <motion.button
                                key={p.id}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => {
                                    onChangeTahun(String(p.id));
                                    setYearSheetOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <span className="sikas-num text-[14px] font-extrabold text-slate-900 dark:text-white">
                                    Tahun Anggaran {p.tahun_anggaran}
                                </span>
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

            {/* 8. Action Bottom Sheet per Transaksi */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone={selectedItem?.dokumen ? 'mint' : 'amber'} size="md">
                        {selectedItem?.dokumen ? <Link2 /> : <FilePlus2 />}
                    </IconTile>
                }
                title={selectedItem ? selectedItem.uraian_opsional || selectedItem.uraian : ''}
                subtitle={selectedItem ? `Tanggal ${selectedItem.tanggal_transaksi}` : ''}
                details={
                    selectedItem?.dokumen
                        ? [
                              {
                                  label: 'Nama Dokumen',
                                  value: selectedItem.dokumen.nama_dokumen,
                                  fullWidth: true,
                              },
                              {
                                  label: 'Link Drive',
                                  value: (
                                      <span className="block truncate text-emerald-700 dark:text-lime-300">
                                          {selectedItem.dokumen.link_drive}
                                      </span>
                                  ),
                                  fullWidth: true,
                              },
                          ]
                        : undefined
                }
                actions={selectedActions}
            />
        </div>
    );
}
