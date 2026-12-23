import AnimatedNumber, { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileListGroup, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { format } from 'date-fns';
import { id as idLocale } from 'date-fns/locale';
import { motion } from 'framer-motion';
import {
    ArrowDownLeft,
    ArrowLeft,
    ArrowLeftRight,
    ArrowUpRight,
    Banknote,
    CheckCircle2,
    Download,
    Eye,
    EyeOff,
    FileText,
    Landmark,
    Lock,
    Pencil,
    Plus,
    Printer,
    Receipt,
    Search,
    ShoppingBag,
    Sparkles,
    Trash2,
    Unlock,
    Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

const HIDE_BALANCE_KEY = 'sikas:mobile:hide-balance';

interface MobileBkuViewProps {
    bulan: string;
    tahun: string;
    variantLabel?: string;
    supportsArkas?: boolean;
    canWrite?: boolean;
    isClosed: boolean;
    closingDate?: string;
    totalDanaTersedia: number;
    saldoTunai: number;
    saldoNonTunai: number;
    totalDibelanjakanBulanIni: number;
    totalBelanjaTunai?: number;
    totalBelanjaNonTunai?: number;
    totalPajakWajibLapor?: number;
    anggaranBulanIni: number;
    realSpendingThisMonth: number;
    filteredTransactions: any[];
    searchQuery: string;
    setSearchQuery: (q: string) => void;
    showArkasUraian: boolean;
    onToggleArkasUraian: () => void;
    backHref: string;
    cetakHref: string;
    formatCurrency: (val: any) => string;
    getDisplayBkuIdTransaksi: (item: any) => string;
    getDisplayBkuUraian: (item: any) => string;
    onOpenTarikTunai: () => void;
    onOpenSetorTunai: () => void;
    onOpenTambahBelanja: () => void;
    onOpenArkasPull: () => void;
    onOpenDeleteAllBku: () => void;
    onToggleCloseBku: () => void;
    onDetail: (item: any) => void;
    onEdit: (item: any) => void;
    onLaporPajak: (id: number, item: any) => void;
    onLaporPajakDaerah: (id: number, item: any) => void;
    onDelete: (id: number, type: 'penerimaan' | 'penarikan' | 'setor' | 'bku') => void;
}

type BkuFilterTab = 'all' | 'belanja' | 'kas' | 'pajak';

function resolveItemDate(item: any): Date {
    const raw =
        item.type === 'saldo_awal'
            ? item.tanggal_saldo_awal
            : item.type === 'penerimaan'
              ? item.tanggal_terima
              : item.type === 'penarikan'
                ? item.tanggal_penarikan
                : item.type === 'setor'
                  ? item.tanggal_setor
                  : item.tanggal_transaksi;
    if (!raw) return new Date();
    const part = String(raw).split(/[T ]/)[0];
    const [y, m, d] = part.split('-').map(Number);
    if (y && m && d) return new Date(y, m - 1, d);
    return new Date(raw);
}

/**
 * Tampilan Buku Kas Umum (BKU) khusus Android (< md) bergaya Neo-Bento Dark Emerald:
 * - Bar konteks 1-baris (Kembali + BKU Bulan Tahun + status pill) — tanpa duplikasi header desktop
 * - Hero Card Neo-Bento Dark Emerald (rounded-[28px], Donut Ring Gauge serapan/tutup, 2 micro-tile Bank & Tunai)
 * - Grid Quick Action Tiles Neo-Bento 3/4-kolom sejajar (Tarik/Setor Tunai, Uraian ARKAS, Cetak, Buka BKU)
 * - Pencarian + Filter Pill Segmented + Daftar Transaksi per Tanggal + Detail Action Sheet
 */
export default function MobileBkuView({
    bulan,
    tahun,
    variantLabel = 'BOSP Reguler',
    supportsArkas = true,
    canWrite = true,
    isClosed,
    closingDate,
    totalDanaTersedia,
    saldoTunai,
    saldoNonTunai,
    totalDibelanjakanBulanIni,
    totalBelanjaTunai = 0,
    totalBelanjaNonTunai = 0,
    totalPajakWajibLapor = 0,
    anggaranBulanIni,
    realSpendingThisMonth,
    filteredTransactions,
    searchQuery,
    setSearchQuery,
    showArkasUraian,
    onToggleArkasUraian,
    backHref,
    cetakHref,
    formatCurrency,
    getDisplayBkuIdTransaksi,
    getDisplayBkuUraian,
    onOpenTarikTunai,
    onOpenSetorTunai,
    onOpenTambahBelanja,
    onOpenArkasPull,
    onOpenDeleteAllBku,
    onToggleCloseBku,
    onDetail,
    onEdit,
    onLaporPajak,
    onLaporPajakDaerah,
    onDelete,
}: MobileBkuViewProps) {
    const [filterTab, setFilterTab] = useState<BkuFilterTab>('all');
    const [selectedItem, setSelectedItem] = useState<any | null>(null);
    const [hideBalance, setHideBalance] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        try {
            return window.localStorage.getItem(HIDE_BALANCE_KEY) === '1';
        } catch {
            return false;
        }
    });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            window.localStorage.setItem(HIDE_BALANCE_KEY, hideBalance ? '1' : '0');
        } catch {
            // noop
        }
    }, [hideBalance]);

    const sisaDana = Math.max(0, totalDanaTersedia - totalDibelanjakanBulanIni);
    const bisaDibelanjakan = Math.max(0, anggaranBulanIni - realSpendingThisMonth);
    const serapanBulanPct =
        anggaranBulanIni > 0 ? Math.min(100, Math.round((realSpendingThisMonth / anggaranBulanIni) * 100)) : 0;
    const ringPct = isClosed ? 100 : serapanBulanPct;

    const allList = useMemo(
        () => (Array.isArray(filteredTransactions) ? filteredTransactions : []),
        [filteredTransactions],
    );

    const visibleItems = useMemo(() => {
        return allList.filter((item) => {
            if (filterTab === 'belanja') return !['saldo_awal', 'penerimaan', 'penarikan', 'setor'].includes(item.type);
            if (filterTab === 'kas') return ['saldo_awal', 'penerimaan', 'penarikan', 'setor'].includes(item.type);
            if (filterTab === 'pajak') {
                return Number(item.total_pajak || 0) > 0 || Number(item.total_pajak_daerah || 0) > 0;
            }
            return true;
        });
    }, [allList, filterTab]);

    const groupedByDate = useMemo(() => {
        const groups = new Map<string, { label: string; items: any[] }>();
        visibleItems.forEach((item) => {
            const d = resolveItemDate(item);
            const key = format(d, 'yyyy-MM-dd');
            const label = format(d, 'EEEE, d MMM yyyy', { locale: idLocale });
            if (!groups.has(key)) {
                groups.set(key, { label, items: [] });
            }
            groups.get(key)!.items.push(item);
        });
        return Array.from(groups.entries()).map(([key, val]) => ({ key, ...val }));
    }, [visibleItems]);

    const selectedActions = useMemo<MobileSheetAction[]>(() => {
        if (!selectedItem) return [];
        const list: MobileSheetAction[] = [];

        if (selectedItem.type === 'saldo_awal') {
            return list;
        }
        if (['penerimaan', 'penarikan', 'setor'].includes(selectedItem.type)) {
            if (canWrite && !isClosed) {
                list.push({
                    id: 'delete',
                    label: 'Hapus Transaksi',
                    icon: <Trash2 className="h-4 w-4" />,
                    tone: 'danger',
                    onClick: () => onDelete(selectedItem.id, selectedItem.type),
                });
            }
            return list;
        }

        list.push({
            id: 'detail',
            label: 'Lihat Detail Pembelanjaan',
            icon: <Eye className="h-4 w-4" />,
            tone: 'primary',
            onClick: () => onDetail(selectedItem),
        });

        if (canWrite && Number(selectedItem.total_pajak || 0) > 0) {
            list.push({
                id: 'pajak',
                label: selectedItem.ntpn ? 'Lihat / Ubah Lapor Pajak' : 'Lapor Pajak (NTPN)',
                icon: <Receipt className="h-4 w-4" />,
                tone: 'sky',
                onClick: () => onLaporPajak(selectedItem.id, selectedItem),
            });
        }

        if (canWrite && Number(selectedItem.total_pajak_daerah || 0) > 0) {
            list.push({
                id: 'pajak-daerah',
                label: selectedItem.nomor_bukti_lapor_pajak_daerah
                    ? 'Lihat / Ubah Lapor Pajak Daerah'
                    : 'Lapor Pajak Daerah (PB1 / SSPD)',
                icon: <Receipt className="h-4 w-4" />,
                tone: 'amber',
                onClick: () => onLaporPajakDaerah(selectedItem.id, selectedItem),
            });
        }

        if (canWrite && !isClosed) {
            list.push({
                id: 'edit',
                label: 'Edit Transaksi BKU',
                icon: <Pencil className="h-4 w-4" />,
                tone: 'amber',
                onClick: () => onEdit(selectedItem),
            });
            list.push({
                id: 'delete',
                label: 'Hapus Transaksi BKU',
                icon: <Trash2 className="h-4 w-4" />,
                tone: 'danger',
                onClick: () => onDelete(selectedItem.id, 'bku'),
            });
        }

        return list;
    }, [canWrite, isClosed, onDelete, onDetail, onEdit, onLaporPajak, onLaporPajakDaerah, selectedItem]);

    const formattedClosingDate = useMemo(() => {
        if (!closingDate) return null;
        try {
            return format(new Date(closingDate), 'd MMM yyyy', { locale: idLocale });
        } catch {
            return null;
        }
    }, [closingDate]);

    const maskAmount = (val: string) => (hideBalance ? 'Rp ••••••' : val);

    return (
        <div className={cn('space-y-4 md:hidden', isClosed ? 'pb-8' : 'pb-20')}>
            {/* 1. Bar Konteks Ringkas 1-Baris (Pengganti Header Desktop yang duplikat) */}
            <div className="flex items-center justify-between gap-2 px-0.5">
                <div className="flex min-w-0 items-center gap-2.5">
                    <Link
                        href={backHref}
                        aria-label="Kembali ke daftar bulan BKU"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl border border-slate-200/80 bg-white text-slate-700 shadow-sm transition active:scale-95 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-200"
                    >
                        <ArrowLeft className="h-4 w-4" />
                    </Link>
                    <div className="min-w-0">
                        <div className="flex items-center gap-1.5">
                            <h1 className="truncate text-[16px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                BKU {bulan} {tahun}
                            </h1>
                            {showArkasUraian && (
                                <span className="shrink-0 rounded-full bg-lime-300/90 px-2 py-0.5 text-[9px] font-black uppercase tracking-wider text-slate-950">
                                    ARKAS
                                </span>
                            )}
                        </div>
                        <p className="truncate text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                            {allList.length} transaksi tercatat · {variantLabel}
                        </p>
                    </div>
                </div>

                {canWrite && !isClosed && allList.length > 0 && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenDeleteAllBku}
                        aria-label="Hapus semua transaksi BKU bulan ini"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl border border-rose-200/70 bg-rose-50/70 text-rose-600 transition active:scale-95 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-300"
                    >
                        <Trash2 className="h-4 w-4" />
                    </motion.button>
                )}
            </div>

            {/* 2. Neo-Bento Dark Emerald Hero Card */}
            <motion.section
                initial={{ opacity: 0, y: 12, scale: 0.985 }}
                animate={{ opacity: 1, y: 0, scale: 1 }}
                transition={EASE_SMOOTH}
                className="sikas-mobile-hero-emerald sikas-shimmer-line relative overflow-hidden rounded-[28px] border border-emerald-300/20 p-5 text-white"
            >
                {/* Ambient Neo-Bento mesh & dot-grid */}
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
                    {/* Baris Atas: Status Pill + Privacy Toggle + Buka/Tutup BKU */}
                    <div className="flex items-center justify-between gap-2">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-md">
                            <span
                                className={cn(
                                    'h-1.5 w-1.5 rounded-full',
                                    isClosed
                                        ? 'bg-lime-300 shadow-[0_0_8px_rgba(190,242,100,0.9)]'
                                        : 'bg-sky-300 shadow-[0_0_8px_rgba(125,211,252,0.9)]',
                                )}
                            />
                            <Sparkles className="h-3 w-3" />
                            <span>{isClosed ? 'BKU Ditutup' : 'BKU Aktif'}</span>
                        </div>

                        <div className="flex items-center gap-1.5">
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={() => setHideBalance((prev) => !prev)}
                                aria-label={hideBalance ? 'Tampilkan nominal' : 'Sembunyikan nominal'}
                                className="flex h-8 w-8 items-center justify-center rounded-full border border-white/15 bg-white/10 text-emerald-100 backdrop-blur-md"
                            >
                                {hideBalance ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                            </motion.button>

                            {canWrite && (
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onToggleCloseBku}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11px] font-extrabold text-white shadow-sm backdrop-blur-md transition active:bg-white/25"
                                >
                                    {isClosed ? (
                                        <Unlock className="h-3.5 w-3.5 text-lime-300" />
                                    ) : (
                                        <Lock className="h-3.5 w-3.5 text-lime-300" />
                                    )}
                                    <span>{isClosed ? 'Buka BKU' : 'Tutup BKU'}</span>
                                </motion.button>
                            )}
                        </div>
                    </div>

                    {/* Panel Neo-Bento Utama: Sisa Dana + Donut Ring Gauge */}
                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                Sisa Dana BKU • {bulan}
                            </p>
                            <div className="mt-1 truncate text-[25px] font-black leading-tight tracking-tight text-white">
                                {hideBalance ? (
                                    <span className="tracking-widest">Rp •••••••</span>
                                ) : (
                                    <AnimatedNumber value={sisaDana} mode="currency" />
                                )}
                            </div>
                            <p className="mt-1.5 text-[11px] font-semibold text-emerald-100/80">
                                {isClosed && formattedClosingDate
                                    ? `Ditutup ${formattedClosingDate}`
                                    : `Bisa dibelanjakan ${maskAmount(formatShortRupiah(bisaDibelanjakan))}`}
                            </p>
                        </div>

                        {/* Circular Donut Gauge */}
                        {(() => {
                            const size = 72;
                            const stroke = 6.5;
                            const radius = (size - stroke) / 2;
                            const circumference = 2 * Math.PI * radius;
                            const dashOffset = circumference - (ringPct / 100) * circumference;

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
                                            <linearGradient id="bkuHeroRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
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
                                            stroke="url(#bkuHeroRingGrad)"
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
                                            {ringPct}%
                                        </span>
                                        <span className="mt-0.5 text-[8px] font-extrabold uppercase tracking-wider text-emerald-100/70">
                                            {isClosed ? 'Selesai' : 'Serapan'}
                                        </span>
                                    </div>
                                </div>
                            );
                        })()}
                    </div>

                    {/* 2 Bento Micro-Tiles: Saldo Bank & Kas Tunai */}
                    <div className="grid grid-cols-2 gap-2.5">
                        <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 backdrop-blur-md">
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-400/20 text-sky-200 ring-1 ring-sky-300/30">
                                    <Landmark className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                    Nontunai
                                </span>
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Saldo Bank
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[14.5px] font-black text-white">
                                    {maskAmount(formatShortRupiah(saldoNonTunai))}
                                </p>
                                <p className="mt-0.5 truncate text-[10px] font-semibold text-emerald-100/75">
                                    Belanja {maskAmount(formatShortRupiah(totalBelanjaNonTunai))}
                                </p>
                            </div>
                        </div>

                        <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 backdrop-blur-md">
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <Banknote className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                    Tunai
                                </span>
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Kas Tunai
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[14.5px] font-black text-white">
                                    {maskAmount(formatShortRupiah(saldoTunai))}
                                </p>
                                <p className="mt-0.5 truncate text-[10px] font-semibold text-lime-200/90">
                                    Belanja {maskAmount(formatShortRupiah(totalBelanjaTunai))}
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Micro-Strip Pajak Wajib Lapor jika > 0 */}
                    {totalPajakWajibLapor > 0 && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setFilterTab((prev) => (prev === 'pajak' ? 'all' : 'pajak'))}
                            className="flex w-full items-center justify-between gap-2 rounded-2xl border border-amber-300/25 bg-amber-400/15 px-3.5 py-2 text-left backdrop-blur-md"
                        >
                            <div className="flex items-center gap-2">
                                <Receipt className="h-3.5 w-3.5 text-amber-200" />
                                <span className="text-[11px] font-extrabold text-amber-100">
                                    Pajak Wajib Lapor
                                </span>
                            </div>
                            <span className="sikas-num text-[12px] font-black text-amber-200">
                                {maskAmount(formatCurrency(totalPajakWajibLapor))}
                            </span>
                        </motion.button>
                    )}
                </div>
            </motion.section>

            {/* 3. Neo-Bento Quick Action Tiles */}
            {isClosed ? (
                <div className={cn('grid gap-2.5', canWrite ? 'grid-cols-3' : supportsArkas ? 'grid-cols-2' : 'grid-cols-1')}>
                    {canWrite && (
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={onToggleCloseBku}
                            className="sikas-mobile-card flex flex-col items-center gap-2 p-3 text-center"
                        >
                            <IconTile tone="mint" size="lg" className="h-11 w-11 rounded-2xl">
                                <Unlock className="h-5 w-5" />
                            </IconTile>
                            <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                Buka BKU
                            </span>
                        </motion.button>
                    )}

                    {supportsArkas && (
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={onToggleArkasUraian}
                            className={cn(
                                'sikas-mobile-card flex flex-col items-center gap-2 p-3 text-center',
                                showArkasUraian && 'ring-2 ring-lime-400/70',
                            )}
                        >
                            <IconTile tone={showArkasUraian ? 'lime' : 'amber'} size="lg" className="h-11 w-11 rounded-2xl">
                                <ArrowLeftRight className="h-5 w-5" />
                            </IconTile>
                            <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                {showArkasUraian ? 'Mode SIKAS' : 'Mode ARKAS'}
                            </span>
                        </motion.button>
                    )}

                    <motion.div whileTap={TAP_CARD}>
                        <Link
                            href={cetakHref}
                            className="sikas-mobile-card flex h-full flex-col items-center gap-2 p-3 text-center"
                        >
                            <IconTile tone="violet" size="lg" className="h-11 w-11 rounded-2xl">
                                <Printer className="h-5 w-5" />
                            </IconTile>
                            <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                Cetak Rekap
                            </span>
                        </Link>
                    </motion.div>
                </div>
            ) : (
                <div className={cn('grid gap-2', canWrite ? (supportsArkas ? 'grid-cols-4' : 'grid-cols-3') : (supportsArkas ? 'grid-cols-2' : 'grid-cols-1'))}>
                    {canWrite && (
                        <>
                            <motion.button
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={onOpenTarikTunai}
                                className="sikas-mobile-card flex flex-col items-center gap-1.5 px-1.5 py-3 text-center"
                            >
                                <IconTile tone="sky" size="md" className="h-10 w-10 rounded-2xl">
                                    <ArrowDownLeft className="h-4 w-4" />
                                </IconTile>
                                <span className="text-[10.5px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                    Tarik Tunai
                                </span>
                            </motion.button>

                            <motion.button
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={onOpenSetorTunai}
                                className="sikas-mobile-card flex flex-col items-center gap-1.5 px-1.5 py-3 text-center"
                            >
                                <IconTile tone="mint" size="md" className="h-10 w-10 rounded-2xl">
                                    <ArrowUpRight className="h-4 w-4" />
                                </IconTile>
                                <span className="text-[10.5px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                    Setor Tunai
                                </span>
                            </motion.button>
                        </>
                    )}

                    {supportsArkas && (
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={onToggleArkasUraian}
                            className={cn(
                                'sikas-mobile-card flex flex-col items-center gap-1.5 px-1.5 py-3 text-center',
                                showArkasUraian && 'ring-2 ring-lime-400/70',
                            )}
                        >
                            <IconTile tone={showArkasUraian ? 'lime' : 'amber'} size="md" className="h-10 w-10 rounded-2xl">
                                <ArrowLeftRight className="h-4 w-4" />
                            </IconTile>
                            <span className="text-[10.5px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                {showArkasUraian ? 'SIKAS' : 'ARKAS'}
                            </span>
                        </motion.button>
                    )}

                    <motion.div whileTap={TAP_CARD}>
                        <Link
                            href={cetakHref}
                            className="sikas-mobile-card flex h-full flex-col items-center gap-1.5 px-1.5 py-3 text-center"
                        >
                            <IconTile tone="violet" size="md" className="h-10 w-10 rounded-2xl">
                                <Printer className="h-4 w-4" />
                            </IconTile>
                            <span className="text-[10.5px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                Cetak
                            </span>
                        </Link>
                    </motion.div>
                </div>
            )}

            {/* 4. Pencarian Cepat */}
            <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="search"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    placeholder="Cari uraian, ID bukti, kegiatan..."
                    className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                />
            </div>

            {/* 5. Segmented Filter Pill */}
            <PillTabs
                ariaLabel="Filter jenis transaksi BKU"
                variant="segmented"
                fullWidth
                value={filterTab}
                onChange={(key) => setFilterTab(key as BkuFilterTab)}
                items={[
                    { key: 'all', label: 'Semua' },
                    { key: 'belanja', label: 'Belanja' },
                    { key: 'kas', label: 'Kas/Bank' },
                    { key: 'pajak', label: 'Pajak' },
                ]}
            />

            {/* 6. Daftar Transaksi Dikelompokkan per Tanggal */}
            {groupedByDate.length > 0 ? (
                <div className="space-y-4">
                    {groupedByDate.map((group) => (
                        <MobileListGroup
                            key={group.key}
                            title={group.label}
                            rightLabel={`${group.items.length} item`}
                        >
                            {group.items.map((item: any, idx: number) => {
                                if (item.type === 'saldo_awal') {
                                    return (
                                        <MobileListItem
                                            key={`saldo-awal-${item.id}`}
                                            index={idx}
                                            tone="sky"
                                            icon={<ArrowDownLeft className="h-5 w-5" />}
                                            title={`Dana SiLPA ${item.silpa_tahun}`}
                                            subtitle="Saldo Awal Tahun Sebelumnya"
                                            amount={`+${formatCurrency(item.saldo_awal)}`}
                                            amountTone="positive"
                                            meta="SiLPA"
                                            onClick={() => setSelectedItem(item)}
                                            showChevron
                                        />
                                    );
                                }
                                if (item.type === 'penerimaan') {
                                    return (
                                        <MobileListItem
                                            key={`penerimaan-${item.id}`}
                                            index={idx}
                                            tone="mint"
                                            icon={<ArrowDownLeft className="h-5 w-5" />}
                                            title={item.is_dana_lainnya ? (item.sumber_dana || 'Dana Lainnya') : 'Penerimaan Dana BOSP'}
                                            subtitle={item.is_dana_lainnya ? 'Dana Lainnya (Kas Bank)' : (item.sumber_dana || 'Masuk ke Rekening Bank')}
                                            amount={`+${formatCurrency(item.jumlah_dana)}`}
                                            amountTone="positive"
                                            meta={item.is_dana_lainnya ? 'Dana Lainnya' : 'Penerimaan'}
                                            onClick={() => setSelectedItem(item)}
                                            showChevron
                                        />
                                    );
                                }
                                if (item.type === 'penarikan') {
                                    return (
                                        <MobileListItem
                                            key={`penarikan-${item.id}`}
                                            index={idx}
                                            tone="sky"
                                            icon={<Banknote className="h-5 w-5" />}
                                            title="Tarik Tunai dari Bank"
                                            subtitle="Pemindahan saldo Nontunai → Tunai"
                                            amount={formatCurrency(item.jumlah_penarikan)}
                                            amountTone="default"
                                            meta="Tarik Tunai"
                                            onClick={() => setSelectedItem(item)}
                                            showChevron
                                        />
                                    );
                                }
                                if (item.type === 'setor') {
                                    return (
                                        <MobileListItem
                                            key={`setor-${item.id}`}
                                            index={idx}
                                            tone="lime"
                                            icon={<ArrowUpRight className="h-5 w-5" />}
                                            title="Setor Tunai ke Bank"
                                            subtitle="Pemindahan saldo Tunai → Nontunai"
                                            amount={formatCurrency(item.jumlah_setor)}
                                            amountTone="default"
                                            meta="Setor Tunai"
                                            onClick={() => setSelectedItem(item)}
                                            showChevron
                                        />
                                    );
                                }

                                const hasTax = Number(item.total_pajak || 0) > 0;
                                const hasLocalTax = Number(item.total_pajak_daerah || 0) > 0;
                                const isCentralReported = Boolean(item.ntpn && String(item.ntpn).trim() !== '');
                                const isLocalReported = Boolean(
                                    item.nomor_bukti_lapor_pajak_daerah &&
                                        String(item.nomor_bukti_lapor_pajak_daerah).trim() !== '',
                                );
                                const isAllReported =
                                    (!hasTax || isCentralReported) && (!hasLocalTax || isLocalReported);
                                const isSiplahTx = Boolean(item.is_siplah || item.ntpn === '-');
                                const isTunai = String(item.jenis_transaksi || '').toLowerCase() === 'tunai';
                                const tone: IconTileTone =
                                    hasTax || hasLocalTax
                                        ? isAllReported
                                            ? 'mint'
                                            : 'rose'
                                        : isTunai
                                          ? 'amber'
                                          : 'violet';

                                return (
                                    <MobileListItem
                                        key={`bku-${item.id}`}
                                        index={idx}
                                        tone={tone}
                                        icon={<ShoppingBag className="h-5 w-5" />}
                                        title={getDisplayBkuUraian(item)}
                                        subtitle={item.kode_kegiatan?.sub_program || 'Belanja BOSP'}
                                        amount={`-${formatCurrency(item.total_transaksi_kotor)}`}
                                        amountTone="negative"
                                        meta={`${getDisplayBkuIdTransaksi(item)} • ${isTunai ? 'Tunai' : 'Bank'}`}
                                        badge={
                                            hasTax || hasLocalTax || isSiplahTx ? (
                                                <div className="flex flex-wrap items-center gap-1">
                                                    {hasTax && (
                                                        <StatusBadge tone={isCentralReported ? 'success' : 'danger'} dot={false}>
                                                            {isCentralReported ? (
                                                                <CheckCircle2 className="h-3 w-3" />
                                                            ) : (
                                                                <Receipt className="h-3 w-3" />
                                                            )}
                                                            Pajak {formatCurrency(item.total_pajak)}
                                                        </StatusBadge>
                                                    )}
                                                    {hasLocalTax && (
                                                        <StatusBadge tone={isLocalReported ? 'success' : 'danger'} dot={false}>
                                                            {isLocalReported ? (
                                                                <CheckCircle2 className="h-3 w-3" />
                                                            ) : (
                                                                <Receipt className="h-3 w-3" />
                                                            )}
                                                            {item.pajak_daerah || 'PB1'} {formatCurrency(item.total_pajak_daerah)}
                                                        </StatusBadge>
                                                    )}
                                                    {isSiplahTx && (
                                                        <StatusBadge tone="info" dot={false}>
                                                            SIPLah
                                                        </StatusBadge>
                                                    )}
                                                </div>
                                            ) : undefined
                                        }
                                        onClick={() => setSelectedItem(item)}
                                        showChevron
                                    />
                                );
                            })}
                        </MobileListGroup>
                    ))}
                </div>
            ) : (
                <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                    <IconTile tone={isClosed ? 'mint' : 'slate'} size="lg">
                        {isClosed ? <CheckCircle2 /> : <FileText />}
                    </IconTile>
                    <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                        {searchQuery.trim()
                            ? 'Transaksi tidak ditemukan'
                            : isClosed
                              ? `Tidak ada transaksi di ${bulan} ${tahun}`
                              : 'Belum ada transaksi di filter ini'}
                    </p>
                    <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                        {searchQuery.trim()
                            ? 'Coba ubah kata kunci pencarian atau pilih filter tab Semua.'
                            : isClosed
                              ? 'BKU periode ini sudah ditutup. Ketuk Buka BKU jika ingin mencatat atau mengubah transaksi.'
                              : 'Gunakan tombol tambah di bawah untuk mencatat pembelanjaan atau tarik data dari ARKAS.'}
                    </p>
                    {canWrite && isClosed && !searchQuery.trim() && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onToggleCloseBku}
                            className="mt-4 inline-flex items-center gap-1.5 rounded-full bg-emerald-800 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm dark:bg-lime-400 dark:text-slate-950"
                        >
                            <Unlock className="h-3.5 w-3.5" />
                            <span>Buka Kembali BKU</span>
                        </motion.button>
                    )}
                </div>
            )}

            {/* 7. Sticky Action Bar di atas Bottom Nav (Saat BKU Aktif) */}
            {canWrite && !isClosed && (
                <StickyMobileActionBar>
                    {supportsArkas && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onOpenArkasPull}
                            className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-slate-100 px-3.5 py-2.5 text-[12px] font-extrabold text-slate-800 dark:bg-white/10 dark:text-white"
                        >
                            <Download className="h-4 w-4 text-emerald-600 dark:text-lime-300" />
                            <span>ARKAS</span>
                        </motion.button>
                    )}
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenTambahBelanja}
                        className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2.5 text-[13px] font-extrabold text-white shadow-md"
                    >
                        <Plus className="h-4 w-4" />
                        <span>Tambah Belanja BKU</span>
                    </motion.button>
                </StickyMobileActionBar>
            )}

            {/* 8. Action Sheet Detail Item */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone="mint" size="md">
                        <Wallet />
                    </IconTile>
                }
                title={
                    selectedItem
                        ? selectedItem.type === 'saldo_awal'
                            ? `Dana SiLPA ${selectedItem.silpa_tahun}`
                            : selectedItem.type === 'penerimaan'
                              ? (selectedItem.is_dana_lainnya ? (selectedItem.sumber_dana || 'Dana Lainnya') : 'Penerimaan Dana')
                              : selectedItem.type === 'penarikan'
                                ? 'Tarik Tunai'
                                : selectedItem.type === 'setor'
                                  ? 'Setor Tunai'
                                  : getDisplayBkuUraian(selectedItem)
                        : ''
                }
                subtitle={
                    selectedItem
                        ? format(resolveItemDate(selectedItem), 'EEEE, d MMMM yyyy', { locale: idLocale })
                        : ''
                }
                heroAmount={
                    selectedItem
                        ? formatCurrency(
                              selectedItem.type === 'saldo_awal'
                                  ? selectedItem.saldo_awal
                                  : selectedItem.type === 'penerimaan'
                                    ? selectedItem.jumlah_dana
                                    : selectedItem.type === 'penarikan'
                                      ? selectedItem.jumlah_penarikan
                                      : selectedItem.type === 'setor'
                                        ? selectedItem.jumlah_setor
                                        : selectedItem.total_transaksi_kotor,
                          )
                        : ''
                }
                heroBadge={
                    selectedItem && !['saldo_awal', 'penerimaan', 'penarikan', 'setor'].includes(selectedItem.type) ? (
                        <StatusBadge tone="violet" dot={false}>
                            {selectedItem.jenis_transaksi || 'Belanja'}
                        </StatusBadge>
                    ) : undefined
                }
                details={
                    selectedItem && !['saldo_awal', 'penerimaan', 'penarikan', 'setor'].includes(selectedItem.type)
                        ? [
                              { label: 'ID Bukti', value: getDisplayBkuIdTransaksi(selectedItem) },
                              {
                                  label: 'Pajak Wajib Lapor',
                                  value: (() => {
                                      const pusat = Number(selectedItem.total_pajak || 0);
                                      const daerah = Number(selectedItem.total_pajak_daerah || 0);
                                      const total = pusat + daerah;
                                      if (total <= 0) {
                                          return 'Tidak ada pajak';
                                      }
                                      const pusatOk = pusat <= 0 || Boolean(selectedItem.ntpn && String(selectedItem.ntpn).trim() !== '');
                                      const daerahOk =
                                          daerah <= 0 ||
                                          Boolean(
                                              selectedItem.nomor_bukti_lapor_pajak_daerah &&
                                                  String(selectedItem.nomor_bukti_lapor_pajak_daerah).trim() !== '',
                                          );
                                      const statusLabel =
                                          pusatOk && daerahOk
                                              ? 'Sudah Lapor'
                                              : pusat > 0 && daerah > 0 && (pusatOk || daerahOk)
                                                ? 'Lapor Sebagian'
                                                : 'Belum Lapor';
                                      return `${formatCurrency(total)} (${statusLabel})`;
                                  })(),
                              },
                              {
                                  label: 'Kegiatan',
                                  value: selectedItem.kode_kegiatan?.sub_program || '-',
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
