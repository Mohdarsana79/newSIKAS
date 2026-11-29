import BottomSheet from '@/Components/Mobile/BottomSheet';
import { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { EASE_SMOOTH, mobileFadeSlideVariants, SPRING_SNAPPY, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertCircle,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Clock,
    Download,
    FileEdit,
    Info,
    Lock,
    PlusCircle,
    Printer,
    Sparkles,
    Wallet,
} from 'lucide-react';
import { useMemo, useState } from 'react';

interface PenerimaanRecord {
    id: number;
    sumber_dana: string;
    tanggal_terima: string;
    jumlah_dana: number | string;
    saldo_awal?: number | string | null;
    tanggal_saldo_awal?: string | null;
}

export interface MobilePenatausahaanIndexViewProps {
    activeTab: string;
    tahun: string | number;
    penganggaranList: any[];
    statusPerTahun: Record<string, Record<string, string>>;
    months: string[];
    penerimaanData: PenerimaanRecord[];
    selectedPenganggaranId: number | null;
    onSelectPenganggaran: (id: number) => void;
    onOpenPenerimaanModal: (id: number) => void;
    onOpenArkasBkuModal: (id: number, tahunAnggaran: string | number) => void;
    onValidation: () => void;
}

const VARIANT_ITEMS = [
    { key: 'BOSP Reguler', shortLabel: 'Reguler', routeName: 'penatausahaan.index' },
    { key: 'BOSP Kinerja', shortLabel: 'Kinerja', routeName: 'kinerja-penatausahaan.index' },
    { key: 'SiLPA BOSP Reguler', shortLabel: 'SiLPA Reg', routeName: 'silpa-penatausahaan.index' },
    { key: 'SiLPA BOSP Kinerja', shortLabel: 'SiLPA Kin', routeName: 'kinerja-silpa-penatausahaan.index' },
];

const TAHAP_1_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'];
const TAHAP_2_MONTHS = ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function getStatusMeta(status: string): {
    label: string;
    badgeTone: 'success' | 'danger' | 'warning' | 'info' | 'neutral';
    tileTone: IconTileTone;
    cardClass: string;
    icon: JSX.Element;
} {
    switch (status) {
        case 'closed':
            return {
                label: 'Selesai',
                badgeTone: 'success',
                tileTone: 'mint',
                cardClass:
                    'border-emerald-200/80 bg-white dark:border-emerald-500/20 dark:bg-[#15131F]',
                icon: <CheckCircle2 className="h-4 w-4" />,
            };
        case 'lapor_pajak':
            return {
                label: 'Lapor Pajak',
                badgeTone: 'danger',
                tileTone: 'rose',
                cardClass:
                    'border-rose-200/90 bg-rose-50/40 dark:border-rose-500/25 dark:bg-rose-500/[0.06]',
                icon: <AlertCircle className="h-4 w-4" />,
            };
        case 'draft':
            return {
                label: 'Draft',
                badgeTone: 'warning',
                tileTone: 'amber',
                cardClass:
                    'border-amber-200/90 bg-amber-50/35 dark:border-amber-500/25 dark:bg-amber-500/[0.06]',
                icon: <FileEdit className="h-4 w-4" />,
            };
        case 'empty':
            return {
                label: 'Belum Diisi',
                badgeTone: 'info',
                tileTone: 'sky',
                cardClass:
                    'border-sky-200/80 bg-white dark:border-sky-400/20 dark:bg-[#15131F]',
                icon: <Clock className="h-4 w-4" />,
            };
        default:
            return {
                label: 'Terkunci',
                badgeTone: 'neutral',
                tileTone: 'slate',
                cardClass:
                    'border-slate-100 bg-slate-50/70 opacity-65 dark:border-white/5 dark:bg-white/[0.02]',
                icon: <Lock className="h-4 w-4" />,
            };
    }
}

/**
 * Tampilan Penatausahaan (Hub BKU) khusus Android (< md) bergaya Finora Fintech:
 * - Strip switcher 4 varian BOSP 1 baris
 * - Hero Card Progres BKU Tahunan + Year Picker Bottom Sheet + Ringkasan Penerimaan Dana
 * - 3 Quick Action Tiles (Penerimaan Dana, Tarik BKU ARKAS, Rekap & Cetak)
 * - Grid Kalender 12 Bulan 2-kolom interaktif dengan filter Tahap 1 / Tahap 2
 */
export default function MobilePenatausahaanIndexView({
    activeTab,
    tahun,
    penganggaranList = [],
    statusPerTahun,
    months,
    penerimaanData,
    selectedPenganggaranId,
    onSelectPenganggaran,
    onOpenPenerimaanModal,
    onOpenArkasBkuModal,
    onValidation,
}: MobilePenatausahaanIndexViewProps) {
    const vroute = useVariantRoute();
    const [stageFilter, setStageFilter] = useState<'all' | 'tahap1' | 'tahap2'>('all');
    const [yearPickerOpen, setYearPickerOpen] = useState(false);

    // Pilih item penganggaran aktif (prioritas: selectedPenganggaranId -> tahun aktif -> item pertama)
    const activeItem = useMemo(() => {
        if (!penganggaranList || penganggaranList.length === 0) return null;
        if (selectedPenganggaranId) {
            const byId = penganggaranList.find((p: any) => Number(p.id) === Number(selectedPenganggaranId));
            if (byId) return byId;
        }
        const byYear = penganggaranList.find((p: any) => String(p.tahun_anggaran) === String(tahun));
        return byYear ?? penganggaranList[0];
    }, [penganggaranList, selectedPenganggaranId, tahun]);

    const activeYear = activeItem?.tahun_anggaran ?? tahun;
    const yearStatuses = statusPerTahun?.[activeYear] || {};

    const progressStats = useMemo(() => {
        let closed = 0;
        let activeOpen = 0;
        let needTax = 0;
        months.forEach((m) => {
            const st = yearStatuses[m] || 'disabled';
            if (st === 'closed') closed += 1;
            else if (st === 'lapor_pajak') needTax += 1;
            else if (st === 'draft' || st === 'empty') activeOpen += 1;
        });
        const pct = months.length > 0 ? Math.round((closed / months.length) * 100) : 0;
        return { closed, activeOpen, needTax, pct };
    }, [months, yearStatuses]);

    const totalPenerimaanNominal = useMemo(
        () => penerimaanData.reduce((sum, item) => sum + (Number(item.jumlah_dana) || 0), 0),
        [penerimaanData],
    );

    const visibleMonths = useMemo(() => {
        if (stageFilter === 'tahap1') return months.filter((m) => TAHAP_1_MONTHS.includes(m));
        if (stageFilter === 'tahap2') return months.filter((m) => TAHAP_2_MONTHS.includes(m));
        return months;
    }, [months, stageFilter]);

    const handleVariantSwitch = (routeName: string) => {
        try {
            router.visit(route(routeName));
        } catch {
            // noop
        }
    };

    const renderMonthCard = (month: string, idx: number) => {
        const status = yearStatuses[month] || 'disabled';
        const isDisabled = status === 'disabled';
        const isTahap2 = TAHAP_2_MONTHS.includes(month);
        const meta = getStatusMeta(status);

        const handleClick = (e: any) => {
            if (isDisabled || !activeItem) {
                e.preventDefault();
                return;
            }
            if (isTahap2 && !activeItem.has_tahap_2) {
                e.preventDefault();
                onValidation();
            }
        };

        return (
            <motion.div
                key={month}
                initial={{ opacity: 0, y: 10 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ ...EASE_SMOOTH, delay: Math.min(idx * 0.025, 0.25) }}
                whileTap={isDisabled ? undefined : TAP_CARD}
            >
                <Link
                    href={
                        isDisabled || !activeItem
                            ? '#'
                            : vroute('penatausahaan.bku', { tahun: activeYear, bulan: month })
                    }
                    onClick={handleClick}
                    className={cn(
                        'flex flex-col justify-between rounded-[22px] border p-3.5 shadow-sm transition-all',
                        meta.cardClass,
                        isDisabled ? 'cursor-not-allowed' : 'active:scale-[0.98]',
                    )}
                >
                    <div className="flex items-start justify-between gap-2">
                        <IconTile tone={meta.tileTone} size="md" className="h-9 w-9 rounded-xl">
                            {meta.icon}
                        </IconTile>
                        {!isDisabled ? (
                            <span className="flex h-6 w-6 items-center justify-center rounded-full bg-slate-100/90 text-slate-400 dark:bg-white/[0.06] dark:text-slate-500">
                                <ChevronRight className="h-3.5 w-3.5" />
                            </span>
                        ) : (
                            <span className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-600">
                                {isTahap2 ? 'T2' : 'T1'}
                            </span>
                        )}
                    </div>

                    <div className="mt-3">
                        <p
                            className={cn(
                                'text-[14px] font-extrabold tracking-tight',
                                isDisabled
                                    ? 'text-slate-400 dark:text-slate-500'
                                    : 'text-slate-900 dark:text-white',
                            )}
                        >
                            {month}
                        </p>
                        <div className="mt-1.5 flex items-center justify-between gap-1">
                            <StatusBadge tone={meta.badgeTone} dot={status === 'lapor_pajak' || status === 'draft'}>
                                {meta.label}
                            </StatusBadge>
                        </div>
                    </div>
                </Link>
            </motion.div>
        );
    };

    return (
        <div className="space-y-4 pb-8 md:hidden">
            {/* 1. Variant Switcher 1-baris */}
            <div className="no-scrollbar -mx-3.5 flex items-center gap-1.5 overflow-x-auto px-3.5 py-0.5">
                {VARIANT_ITEMS.map((v) => {
                    const active = activeTab === v.key;
                    return (
                        <motion.button
                            key={v.key}
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => !active && handleVariantSwitch(v.routeName)}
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
                {/* Ambient Neo-Bento mesh & geometric accent */}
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
                    {/* Baris Atas: Pill Varian + Year Picker Chip */}
                    <div className="flex items-center justify-between gap-2">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.13em] text-lime-200 backdrop-blur-md">
                            <span className="h-1.5 w-1.5 rounded-full bg-lime-300 shadow-[0_0_8px_rgba(190,242,100,0.9)]" />
                            <Sparkles className="h-3 w-3" />
                            <span>{activeTab}</span>
                        </div>

                        {penganggaranList.length > 0 && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={() => setYearPickerOpen(true)}
                                className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11.5px] font-extrabold text-white shadow-sm backdrop-blur-md transition active:bg-white/25"
                            >
                                <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                                <span>TA {activeYear}</span>
                                <ChevronDown className="h-3.5 w-3.5 opacity-85" />
                            </motion.button>
                        )}
                    </div>

                    {/* Panel Neo-Bento Utama: Progres Kiri + Donut Ring Gauge Kanan */}
                    <div className="flex items-center justify-between gap-4 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                Progres Tutup Buku
                            </p>
                            <div className="mt-1 flex items-baseline gap-1.5">
                                <span className="sikas-num text-[30px] font-black leading-none tracking-tight text-white">
                                    {progressStats.closed}
                                </span>
                                <span className="text-[12.5px] font-bold text-emerald-100/80">
                                    / {months.length} Bulan
                                </span>
                            </div>

                            {/* 12-Segmen Mini-Bento Indikator Bulan (Jan–Des) */}
                            <div className="mt-3 flex items-center gap-1" aria-label="Ringkasan status 12 bulan">
                                {months.map((m) => {
                                    const st = yearStatuses[m] || 'disabled';
                                    const segClass =
                                        st === 'closed'
                                            ? 'bg-lime-300'
                                            : st === 'lapor_pajak'
                                              ? 'bg-rose-400'
                                              : st === 'draft'
                                                ? 'bg-amber-300'
                                                : st === 'empty'
                                                  ? 'bg-sky-300'
                                                  : 'bg-white/15';
                                    return (
                                        <span
                                            key={m}
                                            title={`${m}: ${getStatusMeta(st).label}`}
                                            className={cn('h-1.5 flex-1 rounded-full transition-colors', segClass)}
                                        />
                                    );
                                })}
                            </div>
                            <p className="mt-1.5 text-[10px] font-semibold text-emerald-100/70">
                                Jan – Des {activeYear}
                            </p>
                        </div>

                        {/* Circular Donut Gauge */}
                        {(() => {
                            const size = 74;
                            const stroke = 7;
                            const radius = (size - stroke) / 2;
                            const circumference = 2 * Math.PI * radius;
                            const dashOffset = circumference - (progressStats.pct / 100) * circumference;

                            return (
                                <div className="relative flex h-[74px] w-[74px] shrink-0 items-center justify-center rounded-full bg-emerald-950/35 ring-1 ring-white/10">
                                    <svg
                                        width={size}
                                        height={size}
                                        viewBox={`0 0 ${size} ${size}`}
                                        className="-rotate-90"
                                        aria-hidden="true"
                                    >
                                        <defs>
                                            <linearGradient id="bkuBentoRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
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
                                            stroke="url(#bkuBentoRingGrad)"
                                            strokeWidth={stroke}
                                            strokeLinecap="round"
                                            strokeDasharray={circumference}
                                            initial={{ strokeDashoffset: circumference }}
                                            animate={{ strokeDashoffset: dashOffset }}
                                            transition={{ duration: 0.8, ease: [0.22, 1, 0.36, 1] }}
                                        />
                                    </svg>
                                    <div className="absolute inset-0 flex flex-col items-center justify-center">
                                        <span className="sikas-num text-[15px] font-black leading-none text-lime-200">
                                            {progressStats.pct}%
                                        </span>
                                        <span className="mt-0.5 text-[8px] font-extrabold uppercase tracking-wider text-emerald-100/70">
                                            Tutup
                                        </span>
                                    </div>
                                </div>
                            );
                        })()}
                    </div>

                    {/* 2 Bento Micro-Tiles Interaktif berikon Squircle */}
                    <div className="grid grid-cols-2 gap-2.5">
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => activeItem && onOpenPenerimaanModal(activeItem.id)}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                    <Wallet className="h-4 w-4" />
                                </span>
                                <ChevronRight className="h-3.5 w-3.5 text-emerald-100/60" />
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Penerimaan Dana
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[15px] font-black text-white">
                                    {totalPenerimaanNominal > 0
                                        ? formatShortRupiah(totalPenerimaanNominal)
                                        : `${penerimaanData.length} Tercatat`}
                                </p>
                                <p className="mt-0.5 text-[10px] font-semibold text-lime-200/90">
                                    {penerimaanData.length} tahap masuk
                                </p>
                            </div>
                        </motion.button>

                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setStageFilter((prev) => (prev === 'tahap2' ? 'all' : 'tahap2'))}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span
                                    className={cn(
                                        'flex h-8 w-8 items-center justify-center rounded-xl ring-1',
                                        progressStats.needTax > 0
                                            ? 'bg-rose-400/25 text-rose-200 ring-rose-300/35'
                                            : 'bg-sky-400/20 text-sky-200 ring-sky-300/30',
                                    )}
                                >
                                    {progressStats.needTax > 0 ? (
                                        <AlertCircle className="h-4 w-4" />
                                    ) : (
                                        <Clock className="h-4 w-4" />
                                    )}
                                </span>
                                <span
                                    className={cn(
                                        'rounded-full px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider',
                                        activeItem?.has_tahap_2
                                            ? 'bg-lime-400/20 text-lime-200'
                                            : 'bg-white/10 text-emerald-100/75',
                                    )}
                                >
                                    {activeItem?.has_tahap_2 ? 'T2 Aktif' : 'Tahap 1'}
                                </span>
                            </div>
                            <div className="mt-2.5">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-emerald-100/75">
                                    Perlu Tindakan
                                </p>
                                <p className="sikas-num mt-0.5 truncate text-[15px] font-black text-white">
                                    {progressStats.needTax > 0
                                        ? `${progressStats.needTax} Lapor Pajak`
                                        : `${progressStats.activeOpen} Bulan Aktif`}
                                </p>
                                <p className="mt-0.5 text-[10px] font-semibold text-emerald-100/80">
                                    {activeItem?.has_tahap_2 ? 'Tahap 2 terbuka' : 'Menunggu Tahap 2'}
                                </p>
                            </div>
                        </motion.button>
                    </div>
                </div>
            </motion.section>

            {/* 3. Quick Action Tiles (3-kolom) */}
            {activeItem && (
                <div className="grid grid-cols-3 gap-2.5">
                    <motion.button
                        type="button"
                        whileTap={TAP_CARD}
                        onClick={() => onOpenPenerimaanModal(activeItem.id)}
                        className="sikas-mobile-card flex flex-col items-center gap-2 p-3 text-center"
                    >
                        <IconTile tone="lime" size="lg" className="h-11 w-11 rounded-2xl">
                            <PlusCircle className="h-5 w-5" />
                        </IconTile>
                        <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                            Penerimaan Dana
                        </span>
                    </motion.button>

                    <motion.button
                        type="button"
                        whileTap={TAP_CARD}
                        onClick={() => onOpenArkasBkuModal(activeItem.id, activeItem.tahun_anggaran)}
                        className="sikas-mobile-card flex flex-col items-center gap-2 p-3 text-center"
                    >
                        <IconTile tone="mint" size="lg" className="h-11 w-11 rounded-2xl">
                            <Download className="h-5 w-5" />
                        </IconTile>
                        <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                            Tarik ARKAS
                        </span>
                    </motion.button>

                    <motion.div whileTap={TAP_CARD}>
                        <Link
                            href={vroute('penatausahaan.rekapitulasi', {
                                tahun: activeItem.tahun_anggaran,
                                bulan: 'januari',
                            })}
                            className="sikas-mobile-card flex h-full flex-col items-center gap-2 p-3 text-center"
                        >
                            <IconTile tone="violet" size="lg" className="h-11 w-11 rounded-2xl">
                                <Printer className="h-5 w-5" />
                            </IconTile>
                            <span className="text-[11px] font-extrabold leading-tight text-slate-800 dark:text-white">
                                Rekap &amp; Cetak
                            </span>
                        </Link>
                    </motion.div>
                </div>
            )}

            {/* 4. Reminder Ringkas */}
            <div className="flex items-center gap-2.5 rounded-2xl border border-sky-200/70 bg-pastel-sky/75 px-3.5 py-2.5 dark:border-sky-400/20 dark:bg-sky/10">
                <Info className="h-4 w-4 shrink-0 text-sky-600 dark:text-sky-300" />
                <p className="text-[11px] font-bold leading-snug text-slate-700 dark:text-slate-200">
                    Laporkan minimal 50% belanja Tahap 1 paling lambat 31 Agustus.
                </p>
            </div>

            {/* 5. Kalender BKU 12 Bulan (2-kolom) */}
            {activeItem ? (
                <div className="space-y-3">
                    <div className="flex items-center justify-between gap-2 px-0.5">
                        <div>
                            <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Buku Kas Umum {activeYear}
                            </h2>
                            <p className="text-[11px] font-medium text-slate-400 dark:text-slate-500">
                                Ketuk bulan untuk membuka transaksi BKU
                            </p>
                        </div>
                        <StatusBadge tone="info" dot={false}>
                            {visibleMonths.length} Bulan
                        </StatusBadge>
                    </div>

                    <PillTabs
                        ariaLabel="Filter tahap BKU"
                        variant="segmented"
                        fullWidth
                        value={stageFilter}
                        onChange={(k) => setStageFilter(k as 'all' | 'tahap1' | 'tahap2')}
                        items={[
                            { key: 'all', label: 'Semua (12)' },
                            { key: 'tahap1', label: 'Tahap 1' },
                            { key: 'tahap2', label: 'Tahap 2' },
                        ]}
                    />

                    <AnimatePresence mode="wait">
                        <motion.div
                            key={`${activeYear}-${stageFilter}`}
                            variants={mobileFadeSlideVariants}
                            initial="hidden"
                            animate="visible"
                            exit="exit"
                            className="grid grid-cols-2 gap-2.5"
                        >
                            {visibleMonths.map((month, idx) => renderMonthCard(month, idx))}
                        </motion.div>
                    </AnimatePresence>
                </div>
            ) : (
                <div className="sikas-mobile-card flex flex-col items-center p-8 text-center">
                    <IconTile tone="slate" size="lg">
                        <Wallet />
                    </IconTile>
                    <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                        Belum ada data penganggaran
                    </p>
                    <p className="mt-1 text-[11.5px] font-medium text-slate-400">
                        Tambahkan data penganggaran terlebih dahulu untuk mulai mencatat BKU.
                    </p>
                </div>
            )}

            {/* 6. Year Picker Bottom Sheet */}
            <BottomSheet
                open={yearPickerOpen}
                onClose={() => setYearPickerOpen(false)}
                title="Pilih Tahun Anggaran"
                subtitle={`Daftar BKU ${activeTab} yang tersedia`}
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {penganggaranList.map((item: any) => {
                        const isSelected = Number(item.id) === Number(activeItem?.id);
                        const itemStatuses = statusPerTahun?.[item.tahun_anggaran] || {};
                        const doneCount = months.filter((m) => itemStatuses[m] === 'closed').length;

                        return (
                            <motion.button
                                key={item.id}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => {
                                    onSelectPenganggaran(item.id);
                                    setYearPickerOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    isSelected
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <div className="flex items-center gap-3">
                                    <IconTile tone={isSelected ? 'mint' : 'sky'} size="md">
                                        <CalendarDays />
                                    </IconTile>
                                    <div>
                                        <p className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                            Tahun Anggaran {item.tahun_anggaran}
                                        </p>
                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            {doneCount} dari {months.length} bulan selesai
                                        </p>
                                    </div>
                                </div>
                                {isSelected ? (
                                    <StatusBadge tone="success" dot>
                                        Aktif
                                    </StatusBadge>
                                ) : (
                                    <ChevronRight className="h-4 w-4 text-slate-400" />
                                )}
                            </motion.button>
                        );
                    })}
                </div>
            </BottomSheet>
        </div>
    );
}
