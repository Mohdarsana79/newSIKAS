import AnimatedNumber, { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    FileSpreadsheet,
    Pencil,
    Plus,
    Receipt,
    Search,
    Sparkles,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useMemo, useState } from 'react';

export interface MobileStsViewProps {
    stsList: any[];
    onOpenCreate: () => void;
    onOpenPayment: (item: any, isEdit?: boolean) => void;
    onOpenEdit: (item: any) => void;
    onDelete: (id: number) => void;
    canWrite?: boolean;
}

type StsFilterTab = 'all' | 'unpaid' | 'parsial' | 'lunas';

function formatRp(val: any): string {
    return `Rp ${new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0))}`;
}

/**
 * Tampilan Daftar STS (Surat Tanda Setoran) khusus Android (< md) bergaya Neo-Bento Dark Emerald:
 * - Neo-Bento Dark Emerald Hero Card (Total Sisa STS, Ring Pelunasan animasi, 2 micro-tiles Sudah Dibayar & Belum Lunas)
 * - Pencarian cepat + Filter Pill Status (Semua | Belum Lunas | Parsial | Lunas)
 * - Daftar kartu STS interaktif -> Ketuk membuka Detail & Aksi Bottom Sheet
 * - Sticky Action Bar "+ Tambah STS Baru"
 */
export default function MobileStsView({
    stsList = [],
    onOpenCreate,
    onOpenPayment,
    onOpenEdit,
    onDelete,
    canWrite = true,
}: MobileStsViewProps) {
    const [filterTab, setFilterTab] = useState<StsFilterTab>('all');
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedItem, setSelectedItem] = useState<any | null>(null);

    const stats = useMemo(() => {
        let totalSts = 0;
        let totalBayar = 0;
        let totalSisa = 0;
        let lunasCount = 0;
        let parsialCount = 0;
        let belumBayarCount = 0;

        stsList.forEach((item: any) => {
            totalSts += Number(item.jumlah_sts || 0);
            totalBayar += Number(item.jumlah_bayar || 0);
            totalSisa += Number(item.sisa || 0);

            if (item.status === 'Lunas') lunasCount += 1;
            else if (item.status === 'Parsial') parsialCount += 1;
            else belumBayarCount += 1;
        });

        const unpaidCount = parsialCount + belumBayarCount;
        const pct = totalSts > 0 ? Math.min(100, Math.round((totalBayar / totalSts) * 100)) : 0;

        return {
            totalSts,
            totalBayar,
            totalSisa,
            lunasCount,
            parsialCount,
            belumBayarCount,
            unpaidCount,
            pct,
        };
    }, [stsList]);

    const visibleItems = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return stsList.filter((item: any) => {
            if (filterTab === 'lunas' && item.status !== 'Lunas') return false;
            if (filterTab === 'parsial' && item.status !== 'Parsial') return false;
            if (filterTab === 'unpaid' && item.status === 'Lunas') return false;

            if (!q) return true;
            return (
                String(item.nomor_sts || '').toLowerCase().includes(q) ||
                String(item.tahun || '').toLowerCase().includes(q) ||
                String(item.status || '').toLowerCase().includes(q)
            );
        });
    }, [filterTab, searchQuery, stsList]);

    const selectedActions = useMemo<MobileSheetAction[]>(() => {
        if (!selectedItem || !canWrite) return [];
        const actions: MobileSheetAction[] = [];

        if (Number(selectedItem.sisa || 0) > 0) {
            actions.push({
                id: 'pay',
                label: 'Bayar STS',
                icon: <Wallet className="h-4 w-4" />,
                tone: 'primary',
                onClick: () => onOpenPayment(selectedItem, false),
            });
        }

        if (Number(selectedItem.jumlah_bayar || 0) > 0) {
            actions.push({
                id: 'edit-pay',
                label: 'Edit Pembayaran STS',
                icon: <Receipt className="h-4 w-4" />,
                tone: 'sky',
                onClick: () => onOpenPayment(selectedItem, true),
            });
        }

        actions.push({
            id: 'edit-sts',
            label: 'Edit Detail STS',
            icon: <Pencil className="h-4 w-4" />,
            tone: 'amber',
            onClick: () => onOpenEdit(selectedItem),
        });

        actions.push({
            id: 'delete-sts',
            label: 'Hapus Data STS',
            icon: <Trash2 className="h-4 w-4" />,
            tone: 'danger',
            onClick: () => onDelete(selectedItem.id),
        });

        return actions;
    }, [canWrite, onDelete, onOpenEdit, onOpenPayment, selectedItem]);

    return (
        <div className="space-y-4 pb-20 md:hidden">
            {/* 1. Neo-Bento Dark Emerald Hero Card */}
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
                    {/* Baris Atas */}
                    <div className="flex items-center justify-between gap-2">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-md">
                            <span className="h-1.5 w-1.5 rounded-full bg-lime-300 shadow-[0_0_8px_rgba(190,242,100,0.9)]" />
                            <Sparkles className="h-3 w-3" />
                            <span>Sisa Titipan Sekolah</span>
                        </div>

                        <span className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1 text-[11px] font-extrabold text-white backdrop-blur-md">
                            <span>
                                {stats.lunasCount}/{stsList.length} Lunas
                            </span>
                        </span>
                    </div>

                    {/* Panel Inti: Total Sisa Tagihan + Ring Pelunasan */}
                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                Total Sisa STS
                            </p>
                            <div className="mt-1 truncate text-[25px] font-black leading-tight tracking-tight text-white">
                                <AnimatedNumber value={stats.totalSisa} mode="currency" />
                            </div>
                            <p className="mt-1.5 truncate text-[11px] font-semibold text-emerald-100/80">
                                Total Tagihan {formatShortRupiah(stats.totalSts)}
                            </p>
                        </div>

                        {/* Circular Donut Gauge Pelunasan */}
                        {(() => {
                            const size = 72;
                            const stroke = 6.5;
                            const radius = (size - stroke) / 2;
                            const circumference = 2 * Math.PI * radius;
                            const dashOffset = circumference - (stats.pct / 100) * circumference;

                            return (
                                <div className="relative flex h-[72px] w-[72px] shrink-0 items-center justify-center rounded-full bg-emerald-950/35 ring-1 ring-white/10">
                                    <svg
                                        width={size}
                                        height={size}
                                        viewBox={`0 0 ${size} ${size}`}
                                        className="-rotate-90"
                                        aria-hidden="true"
                                    >
                                        <defs>
                                            <linearGradient id="stsHeroRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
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
                                            stroke="url(#stsHeroRingGrad)"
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
                                            {stats.pct}%
                                        </span>
                                        <span className="mt-0.5 text-[8px] font-extrabold uppercase tracking-wider text-emerald-100/70">
                                            Lunas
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
                            onClick={() => setFilterTab((p) => (p === 'lunas' ? 'all' : 'lunas'))}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <CheckCircle2 className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-lime-200">
                                    {stats.lunasCount} Lunas
                                </span>
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Sudah Dibayar
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[15px] font-black text-white">
                                    {formatShortRupiah(stats.totalBayar)}
                                </p>
                            </div>
                        </motion.button>

                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setFilterTab((p) => (p === 'unpaid' ? 'all' : 'unpaid'))}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span
                                    className={cn(
                                        'flex h-8 w-8 items-center justify-center rounded-xl ring-1',
                                        stats.unpaidCount > 0
                                            ? 'bg-rose-400/25 text-rose-200 ring-rose-300/35'
                                            : 'bg-sky-400/20 text-sky-200 ring-sky-300/30',
                                    )}
                                >
                                    {stats.unpaidCount > 0 ? (
                                        <AlertCircle className="h-4 w-4" />
                                    ) : (
                                        <Clock className="h-4 w-4" />
                                    )}
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                    {stats.parsialCount} Parsial
                                </span>
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Belum Lunas
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[15px] font-black text-white">
                                    {stats.unpaidCount} Dokumen
                                </p>
                            </div>
                        </motion.button>
                    </div>
                </div>
            </motion.section>

            {/* 2. Pencarian Cepat */}
            <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="search"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder="Cari nomor STS atau tahun anggaran..."
                    className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                />
            </div>

            {/* 3. Segmented Filter Status */}
            <PillTabs
                ariaLabel="Filter status STS"
                variant="segmented"
                fullWidth
                value={filterTab}
                onChange={(k) => setFilterTab(k as StsFilterTab)}
                items={[
                    { key: 'all', label: `Semua (${stsList.length})` },
                    { key: 'unpaid', label: 'Belum Lunas' },
                    { key: 'parsial', label: 'Parsial' },
                    { key: 'lunas', label: 'Lunas' },
                ]}
            />

            {/* 4. Daftar Kartu STS */}
            <AnimatePresence mode="wait">
                <motion.div
                    key={`${filterTab}-${searchQuery}`}
                    variants={mobileFadeSlideVariants}
                    initial="hidden"
                    animate="visible"
                    exit="exit"
                >
                    {visibleItems.length > 0 ? (
                        <MobileCardList>
                            {visibleItems.map((item: any, idx: number) => {
                                const isLunas = item.status === 'Lunas';
                                const isParsial = item.status === 'Parsial';
                                const tone: IconTileTone = isLunas ? 'mint' : isParsial ? 'amber' : 'rose';
                                const totalVal = Number(item.jumlah_sts || 0) || 1;
                                const bayarPct = Math.min(100, Math.round((Number(item.jumlah_bayar || 0) / totalVal) * 100));

                                return (
                                    <MobileListItem
                                        key={item.id}
                                        index={idx}
                                        tone={tone}
                                        icon={<FileSpreadsheet className="h-5 w-5" />}
                                        title={`STS ${item.nomor_sts}`}
                                        subtitle={`TA ${item.tahun} • Terbayar Rp ${item.jumlah_bayar_formatted}`}
                                        amount={`Rp ${item.jumlah_sts_formatted}`}
                                        amountTone={isLunas ? 'positive' : 'default'}
                                        meta={`Sisa Rp ${item.sisa_formatted}`}
                                        progress={bayarPct}
                                        progressTone={tone}
                                        badge={
                                            <StatusBadge tone={isLunas ? 'success' : isParsial ? 'warning' : 'danger'}>
                                                {item.status}
                                            </StatusBadge>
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
                                <FileSpreadsheet />
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                {searchQuery.trim() || filterTab !== 'all'
                                    ? 'Data STS tidak ditemukan'
                                    : 'Belum ada data STS'}
                            </p>
                            <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                                {searchQuery.trim() || filterTab !== 'all'
                                    ? 'Coba ubah filter status atau kata kunci pencarian.'
                                    : 'Ketuk tombol Tambah STS Baru di bawah untuk mencatat sisa titipan sekolah.'}
                            </p>
                        </div>
                    )}
                </motion.div>
            </AnimatePresence>

            {/* 5. Sticky Action Bar */}
            {canWrite && (
                <StickyMobileActionBar>
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenCreate}
                        className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2.5 text-[13px] font-extrabold text-white shadow-md"
                    >
                        <Plus className="h-4 w-4" />
                        <span>Tambah STS Baru</span>
                    </motion.button>
                </StickyMobileActionBar>
            )}

            {/* 6. Detail & Aksi CRUD Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile
                        tone={
                            selectedItem?.status === 'Lunas'
                                ? 'mint'
                                : selectedItem?.status === 'Parsial'
                                  ? 'amber'
                                  : 'rose'
                        }
                        size="md"
                    >
                        <FileSpreadsheet />
                    </IconTile>
                }
                title={selectedItem ? `STS ${selectedItem.nomor_sts}` : ''}
                subtitle={selectedItem ? `Tahun Anggaran ${selectedItem.tahun}` : ''}
                heroAmount={selectedItem ? formatRp(selectedItem.jumlah_sts) : ''}
                heroBadge={
                    selectedItem ? (
                        <StatusBadge
                            tone={
                                selectedItem.status === 'Lunas'
                                    ? 'success'
                                    : selectedItem.status === 'Parsial'
                                      ? 'warning'
                                      : 'danger'
                            }
                        >
                            {selectedItem.status}
                        </StatusBadge>
                    ) : undefined
                }
                details={
                    selectedItem
                        ? [
                              { label: 'Sudah Dibayar', value: formatRp(selectedItem.jumlah_bayar) },
                              { label: 'Sisa Tagihan', value: formatRp(selectedItem.sisa) },
                              {
                                  label: 'Tanggal Bayar Terakhir',
                                  value: selectedItem.tanggal_bayar_formatted || '-',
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
