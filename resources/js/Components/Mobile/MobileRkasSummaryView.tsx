import { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import MobileHeroCard from '@/Components/Mobile/MobileHeroCard';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { SIKAS_CHART_COLORS, SIKAS_CHART_FONT } from '@/lib/chartTheme';
import { EASE_SMOOTH, mobileFadeSlideVariants, SPRING_SNAPPY, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { getDisplayUraian } from '@/Utils/rkasUraian';
import { ApexOptions } from 'apexcharts';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    ArrowDownRight,
    ArrowLeftRight,
    ArrowUpRight,
    BarChart3,
    BookOpen,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    FileSpreadsheet,
    FileText,
    Layers,
    LayoutGrid,
    ListChecks,
    PieChart,
    Printer,
    Receipt,
    Search,
    Sparkles,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { ReactNode, useMemo, useState } from 'react';
import Chart from 'react-apexcharts';

export interface MobileRkasTabDef {
    name: string;
    label: string;
}

interface NormalizedItem {
    id: string;
    kodeRekening: string;
    programCode: string;
    kegiatanNama: string;
    uraian: string;
    volume: number;
    satuan: string;
    tarif: number;
    total: number;
    tahap1: number;
    tahap2: number;
    jumlahMurni?: number;
    volumeMurni?: number;
}

interface NormalizedProgram {
    key: string;
    kode: string;
    nama: string;
    total: number;
    tahap1: number;
    tahap2: number;
    jumlahMurni?: number;
    items: NormalizedItem[];
}

export interface MobileRkasSummaryViewProps {
    mode: 'awal' | 'perubahan' | 'silpa';
    anggaran: any;
    tabs: MobileRkasTabDef[];
    activeTab: string;
    onTabChange: (tabName: string) => void;
    totalBelanja: number;
    tahapanData: any;
    rkaBulananData: any;
    rekapData: any[];
    perTahapData: any[];
    lembarData: any[];
    rincianData: any[];
    grafikData: any;
    groupedData: any;
    selectedMonth: string;
    months: string[];
    isLoadingMonth: boolean;
    onMonthChange: (month: string) => void;
    showArkasUraian?: boolean;
    onToggleArkasUraian?: () => void;
    dateLabel: string;
    dateFormatted: string;
    canEditDate?: boolean;
    onOpenDateModal: () => void;
    onOpenPrintModal: (target: string) => void;
    onExportExcel?: (target: string) => void;
    totalBertambah?: number;
    totalBerkurang?: number;
    showPaperPreview: boolean;
    onTogglePaperPreview: () => void;
    isDarkMode: boolean;
}

const PROGRAM_TONES: IconTileTone[] = ['mint', 'violet', 'sky', 'amber', 'peach', 'rose', 'lime'];

const TAB_DESCRIPTIONS: Record<string, { desc: string; tone: IconTileTone; icon: ReactNode }> = {
    'Rka Tahapan': { desc: 'Rincian per Program, Kegiatan & Tahap 1/2', tone: 'mint', icon: <Layers /> },
    'Rka Tahapan V.1': { desc: 'Format Kertas Kerja Tahapan V.1', tone: 'sky', icon: <Layers /> },
    'Rka Tahapan V.2': { desc: 'Format Perbandingan Tahapan V.2', tone: 'violet', icon: <Sparkles /> },
    'Rka Rekap': { desc: 'Rekapitulasi Rekening & Per Tahap', tone: 'amber', icon: <BarChart3 /> },
    'Lembar Kerja 221': { desc: 'Daftar Belanja per Kode Rekening 221', tone: 'peach', icon: <FileText /> },
    'Rka Bulanan': { desc: 'Rincian Anggaran per Bulan (Jan–Des)', tone: 'sky', icon: <CalendarDays /> },
    Rincian: { desc: 'Rincian Item per Sub-Program', tone: 'violet', icon: <ListChecks /> },
    'Rincian Perubahan': { desc: 'Rincian Item RKAS Perubahan', tone: 'rose', icon: <ListChecks /> },
    Grafik: { desc: 'Proporsi Buku, Honor, Pemeliharaan & Belanja', tone: 'lime', icon: <PieChart /> },
    'Rincian Pencairan': { desc: 'Alokasi Pencairan Dana per Tahap & Bulan', tone: 'mint', icon: <Receipt /> },
    'Alur Kas': { desc: 'Proyeksi Arus Kas Belanja Bulanan', tone: 'amber', icon: <TrendingUp /> },
};

const EXCEL_SUPPORTED_TARGETS = new Set(['tahapan', 'tahapan_v1', 'tahapan_v2', 'rincian', 'rp', 'alur_kas']);

function mapTabToPrintTarget(tabName: string): string {
    switch (tabName) {
        case 'Rka Tahapan V.1':
            return 'tahapan_v1';
        case 'Rka Tahapan V.2':
            return 'tahapan_v2';
        case 'Rka Rekap':
            return 'rekap';
        case 'Lembar Kerja 221':
            return 'lembar';
        case 'Rka Bulanan':
            return 'bulanan';
        case 'Rincian':
        case 'Rincian Perubahan':
            return 'rincian';
        case 'Rincian Pencairan':
            return 'rp';
        case 'Alur Kas':
            return 'alur_kas';
        default:
            return 'tahapan';
    }
}

function formatRupiah(amount: number): string {
    return `Rp ${Math.round(Number(amount) || 0).toLocaleString('id-ID')}`;
}

function normalizePrograms(raw: any, isPerubahan: boolean, showArkas: boolean): NormalizedProgram[] {
    if (!raw) return [];

    // Format array (RKAS Awal / SiLPA / RKA Bulanan)
    if (Array.isArray(raw)) {
        return raw.map((prog: any, pIdx: number) => {
            const items: NormalizedItem[] = [];
            let t1 = 0;
            let t2 = 0;

            (prog.kegiatans || []).forEach((keg: any, kIdx: number) => {
                (keg.items || []).forEach((item: any, iIdx: number) => {
                    const itemT1 = Number(item.tahap1 || 0);
                    const itemT2 = Number(item.tahap2 || 0);
                    t1 += itemT1;
                    t2 += itemT2;
                    items.push({
                        id: `${pIdx}-${kIdx}-${iIdx}`,
                        kodeRekening: item.kode_rekening || '-',
                        programCode: item.program_code || keg.full_kode || prog.kode || '-',
                        kegiatanNama: keg.sub_kegiatan_nama || keg.nama || '-',
                        uraian: showArkas ? getDisplayUraian(item, true) : item.uraian || '-',
                        volume: Number(item.volume || 0),
                        satuan: item.satuan || '',
                        tarif: Number(item.tarif || 0),
                        total: Number(item.total ?? item.jumlah ?? 0),
                        tahap1: itemT1,
                        tahap2: itemT2,
                    });
                });
            });

            return {
                key: String(prog.kode || pIdx),
                kode: String(prog.kode || `${pIdx + 1}`),
                nama: String(prog.nama || 'Program Sekolah'),
                total: Number(prog.total || 0),
                tahap1: t1,
                tahap2: t2,
                items,
            };
        });
    }

    // Format nested object (RKAS Perubahan)
    if (isPerubahan && typeof raw === 'object') {
        return Object.entries(raw).map(([progKey, prog]: [string, any], pIdx: number) => {
            const items: NormalizedItem[] = [];
            Object.values(prog.sub_programs || {}).forEach((sub: any, sIdx: number) => {
                Object.values(sub.uraian_programs || {}).forEach((up: any, uIdx: number) => {
                    (up.items || []).forEach((item: any, iIdx: number) => {
                        items.push({
                            id: `${pIdx}-${sIdx}-${uIdx}-${iIdx}`,
                            kodeRekening: item.kode_rekening || '-',
                            programCode: item.program_code || progKey,
                            kegiatanNama: up.uraian || sub.uraian || '-',
                            uraian: showArkas ? getDisplayUraian(item, true) : item.uraian || '-',
                            volume: Number(item.volume || 0),
                            satuan: item.satuan || '',
                            tarif: Number(item.tarif || 0),
                            total: Number(item.jumlah ?? item.total ?? 0),
                            tahap1: Number(item.tahap1 || 0),
                            tahap2: Number(item.tahap2 || 0),
                            jumlahMurni: Number(item.jumlah_murni || 0),
                            volumeMurni: Number(item.volume_murni || 0),
                        });
                    });
                });
            });

            return {
                key: progKey,
                kode: progKey,
                nama: String(prog.uraian || 'Program Sekolah'),
                total: Number(prog.jumlah || 0),
                tahap1: Number(prog.tahap1 || 0),
                tahap2: Number(prog.tahap2 || 0),
                jumlahMurni: Number(prog.jumlah_murni || 0),
                items,
            };
        });
    }

    return [];
}

/**
 * Tampilan Rekapan RKAS (Awal, Perubahan, SiLPA) khusus Android (< md)
 * bergaya Finora Fintech × SIKAS Full-Color:
 * - Hero Budget Card + Tahap 1/2 (atau +/- Perubahan) + Quick Toggles
 * - Single-row horizontal scrollable tabs + All-Tabs Picker Bottom Sheet
 * - Accordion Program->Kegiatan->Item penuh warna + Detail Bottom Sheet
 * - Grafik Kepatuhan BOSP + Donut Chart Jenis Belanja
 * - Sticky Action Bar (Cetak PDF, Excel, Toggle Kertas Resmi)
 */
export default function MobileRkasSummaryView({
    mode,
    anggaran,
    tabs,
    activeTab,
    onTabChange,
    totalBelanja,
    tahapanData,
    rkaBulananData,
    rekapData,
    perTahapData,
    lembarData,
    rincianData,
    grafikData,
    groupedData,
    selectedMonth,
    months,
    isLoadingMonth,
    onMonthChange,
    showArkasUraian = false,
    onToggleArkasUraian,
    dateLabel,
    dateFormatted,
    canEditDate = true,
    onOpenDateModal,
    onOpenPrintModal,
    onExportExcel,
    totalBertambah = 0,
    totalBerkurang = 0,
    showPaperPreview,
    onTogglePaperPreview,
    isDarkMode,
}: MobileRkasSummaryViewProps) {
    const [tabPickerOpen, setTabPickerOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [expandedKeys, setExpandedKeys] = useState<Record<string, boolean>>({});
    const [selectedItem, setSelectedItem] = useState<NormalizedItem | null>(null);

    const isPerubahan = mode === 'perubahan';
    const pagu = Number(anggaran?.pagu_anggaran || 0);
    const pctDianggarkan = pagu > 0 ? Math.min(100, Math.round((totalBelanja / pagu) * 100)) : 0;
    const sisaPagu = Math.max(0, pagu - totalBelanja);

    const normalizedTahapan = useMemo(
        () => normalizePrograms(tahapanData, isPerubahan, showArkasUraian),
        [tahapanData, isPerubahan, showArkasUraian],
    );

    const normalizedBulanan = useMemo(
        () => normalizePrograms(rkaBulananData, false, showArkasUraian),
        [rkaBulananData, showArkasUraian],
    );

    // Hitung total Tahap 1 & Tahap 2
    const { totalTahap1, totalTahap2 } = useMemo(() => {
        if (Array.isArray(perTahapData) && perTahapData.length > 0) {
            const totalRow = perTahapData.find((r: any) =>
                String(r.uraian || '').toLowerCase().includes('jumlah'),
            );
            if (totalRow) {
                return {
                    totalTahap1: Number(totalRow.tahap1 || 0),
                    totalTahap2: Number(totalRow.tahap2 || 0),
                };
            }
        }
        return {
            totalTahap1: normalizedTahapan.reduce((s, p) => s + p.tahap1, 0),
            totalTahap2: normalizedTahapan.reduce((s, p) => s + p.tahap2, 0),
        };
    }, [normalizedTahapan, perTahapData]);

    // Hitung proyeksi arus kas per bulan (Jan–Des) dari groupedData
    const monthlyCashflow = useMemo(() => {
        const totals: Record<string, number> = {};
        months.forEach((m) => {
            totals[m] = 0;
        });

        Object.values(groupedData || {}).forEach((kegMap: any) => {
            Object.values(kegMap || {}).forEach((rekList: any) => {
                (Array.isArray(rekList) ? rekList : []).forEach((rek: any) => {
                    Object.entries(rek.months || {}).forEach(([mKey, val]) => {
                        const match = months.find((m) => m.toLowerCase() === mKey.toLowerCase());
                        if (match) {
                            totals[match] += Number(val || 0);
                        }
                    });
                });
            });
        });

        const entries = months.map((m) => ({ month: m, total: totals[m] || 0 }));
        const maxVal = Math.max(...entries.map((e) => e.total), 1);
        return { entries, maxVal };
    }, [groupedData, months]);

    // Filter pencarian untuk program/item
    const filterPrograms = (programs: NormalizedProgram[]) => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return programs;
        return programs
            .map((prog) => {
                const progMatch =
                    prog.nama.toLowerCase().includes(q) || prog.kode.toLowerCase().includes(q);
                const matchedItems = prog.items.filter(
                    (it) =>
                        it.uraian.toLowerCase().includes(q) ||
                        it.kodeRekening.toLowerCase().includes(q) ||
                        it.kegiatanNama.toLowerCase().includes(q),
                );
                if (progMatch) return prog;
                if (matchedItems.length > 0) return { ...prog, items: matchedItems };
                return null;
            })
            .filter(Boolean) as NormalizedProgram[];
    };

    const filteredTahapan = useMemo(
        () => filterPrograms(normalizedTahapan),
        [normalizedTahapan, searchQuery],
    );
    const filteredBulanan = useMemo(
        () => filterPrograms(normalizedBulanan),
        [normalizedBulanan, searchQuery],
    );

    const toggleExpand = (key: string) => {
        setExpandedKeys((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const currentPrintTarget = mapTabToPrintTarget(activeTab);
    const canExportExcel = Boolean(onExportExcel) && EXCEL_SUPPORTED_TARGETS.has(currentPrintTarget);

    const donutOptions: ApexOptions = useMemo(() => {
        const labels = (grafikData?.jenis_belanja || []).map((j: any) => j.label);
        return {
            chart: {
                type: 'donut',
                background: 'transparent',
                fontFamily: SIKAS_CHART_FONT,
                toolbar: { show: false },
            },
            labels,
            colors: SIKAS_CHART_COLORS,
            stroke: { show: false },
            dataLabels: { enabled: false },
            legend: { show: false },
            plotOptions: {
                pie: {
                    donut: {
                        size: '72%',
                        labels: {
                            show: true,
                            total: {
                                show: true,
                                label: 'Total RKAS',
                                color: isDarkMode ? '#94A3B8' : '#64748B',
                                formatter: () => formatShortRupiah(Number(grafikData?.total || totalBelanja)),
                            },
                            value: {
                                fontSize: '15px',
                                fontWeight: 800,
                                color: isDarkMode ? '#F8FAFC' : '#0F172A',
                            },
                        },
                    },
                },
            },
            tooltip: {
                theme: isDarkMode ? 'dark' : 'light',
                y: { formatter: (val: number) => formatRupiah(val) },
            },
        };
    }, [grafikData, isDarkMode, totalBelanja]);

    const donutSeries = useMemo(
        () => (grafikData?.jenis_belanja || []).map((j: any) => Number(j.value || 0)),
        [grafikData],
    );

    const renderProgramAccordions = (programs: NormalizedProgram[], emptyMsg: string) => {
        if (programs.length === 0) {
            return (
                <div className="sikas-mobile-card p-7 text-center">
                    <div className="mx-auto mb-2.5 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-white/10">
                        <Layers className="h-6 w-6" />
                    </div>
                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-white">
                        {emptyMsg}
                    </p>
                    {searchQuery && (
                        <button
                            type="button"
                            onClick={() => setSearchQuery('')}
                            className="mt-3 rounded-full bg-emerald-50 px-4 py-1.5 text-[11.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                        >
                            Reset Pencarian
                        </button>
                    )}
                </div>
            );
        }

        return (
            <div className="space-y-2.5">
                {programs.map((prog, idx) => {
                    const isOpen = Boolean(expandedKeys[prog.key] || (searchQuery.trim().length > 0 && idx < 3));
                    const tone = PROGRAM_TONES[idx % PROGRAM_TONES.length];
                    const sharePct = totalBelanja > 0 ? Math.min(100, Math.round((prog.total / totalBelanja) * 100)) : 0;
                    const progDelta =
                        isPerubahan && typeof prog.jumlahMurni === 'number'
                            ? prog.total - prog.jumlahMurni
                            : 0;

                    return (
                        <div key={prog.key} className="sikas-mobile-card overflow-hidden">
                            <motion.button
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => toggleExpand(prog.key)}
                                className="flex w-full items-center gap-3 p-3.5 text-left"
                            >
                                <IconTile tone={tone} size="lg" className="h-11 w-11 shrink-0 rounded-2xl">
                                    <span className="sikas-num text-[12px] font-extrabold">{prog.kode}</span>
                                </IconTile>
                                <div className="min-w-0 flex-1">
                                    <p className="line-clamp-2 text-[13px] font-extrabold leading-snug text-slate-900 dark:text-white">
                                        {prog.nama}
                                    </p>
                                    <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span className="text-[10.5px] font-bold text-slate-400">
                                            {prog.items.length} rincian • {sharePct}%
                                        </span>
                                        {isPerubahan && progDelta !== 0 && (
                                            <StatusBadge tone={progDelta > 0 ? 'success' : 'danger'} dot={false}>
                                                {progDelta > 0 ? '+' : ''}
                                                {formatShortRupiah(progDelta)}
                                            </StatusBadge>
                                        )}
                                    </div>
                                    <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                        <div
                                            className="h-full rounded-full bg-gradient-to-r from-emerald-600 to-lime-400 transition-all duration-500"
                                            style={{ width: `${Math.max(4, sharePct)}%` }}
                                        />
                                    </div>
                                </div>
                                <div className="flex shrink-0 flex-col items-end gap-1">
                                    <span className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        {formatShortRupiah(prog.total)}
                                    </span>
                                    <span
                                        className={cn(
                                            'flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition-transform duration-200 dark:bg-white/10 dark:text-slate-300',
                                            isOpen && 'rotate-180 bg-emerald-100 text-emerald-700 dark:bg-lime-400/20 dark:text-lime-300',
                                        )}
                                    >
                                        <ChevronDown className="h-3.5 w-3.5" />
                                    </span>
                                </div>
                            </motion.button>

                            <AnimatePresence initial={false}>
                                {isOpen && (
                                    <motion.div
                                        initial={{ opacity: 0, height: 0 }}
                                        animate={{ opacity: 1, height: 'auto' }}
                                        exit={{ opacity: 0, height: 0 }}
                                        transition={EASE_SMOOTH}
                                        className="overflow-hidden border-t border-slate-100 bg-slate-50/70 dark:border-white/8 dark:bg-white/[0.02]"
                                    >
                                        <div className="divide-y divide-slate-100 px-3.5 py-1.5 dark:divide-white/6">
                                            {prog.items.map((item) => {
                                                const delta =
                                                    isPerubahan && typeof item.jumlahMurni === 'number'
                                                        ? item.total - item.jumlahMurni
                                                        : 0;
                                                const isNewItem = isPerubahan && item.jumlahMurni === 0 && item.total > 0;

                                                return (
                                                    <motion.button
                                                        key={item.id}
                                                        type="button"
                                                        whileTap={TAP_CARD}
                                                        onClick={() => setSelectedItem(item)}
                                                        className="flex w-full items-start justify-between gap-3 py-3 text-left"
                                                    >
                                                        <div className="min-w-0 flex-1">
                                                            <p className="text-[12.5px] font-bold leading-snug text-slate-900 dark:text-white">
                                                                {item.uraian}
                                                            </p>
                                                            <p className="mt-0.5 truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                                {item.kodeRekening} • {item.volume} {item.satuan} × {formatRupiah(item.tarif)}
                                                            </p>
                                                            <div className="mt-1.5 flex flex-wrap items-center gap-1">
                                                                {item.tahap1 > 0 && (
                                                                    <span className="rounded-md bg-emerald-50 px-1.5 py-0.5 text-[9.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                                                        T1: {formatShortRupiah(item.tahap1)}
                                                                    </span>
                                                                )}
                                                                {item.tahap2 > 0 && (
                                                                    <span className="rounded-md bg-sky-50 px-1.5 py-0.5 text-[9.5px] font-extrabold text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                                                                        T2: {formatShortRupiah(item.tahap2)}
                                                                    </span>
                                                                )}
                                                                {isNewItem && (
                                                                    <span className="rounded-md bg-brand-100 px-1.5 py-0.5 text-[9.5px] font-extrabold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">
                                                                        BARU
                                                                    </span>
                                                                )}
                                                                {!isNewItem && isPerubahan && delta !== 0 && (
                                                                    <span
                                                                        className={cn(
                                                                            'rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold',
                                                                            delta > 0
                                                                                ? 'bg-lime-200/80 text-emerald-900 dark:bg-lime-400/20 dark:text-lime-300'
                                                                                : 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300',
                                                                        )}
                                                                    >
                                                                        {delta > 0 ? '+' : ''}
                                                                        {formatShortRupiah(delta)}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div className="shrink-0 text-right">
                                                            <p className="sikas-num text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                                {formatShortRupiah(item.total)}
                                                            </p>
                                                            <p className="mt-0.5 text-[10px] font-semibold text-emerald-600 dark:text-lime-300">
                                                                Detail →
                                                            </p>
                                                        </div>
                                                    </motion.button>
                                                );
                                            })}
                                        </div>
                                    </motion.div>
                                )}
                            </AnimatePresence>
                        </div>
                    );
                })}
            </div>
        );
    };

    return (
        <div className="space-y-4 pb-16 md:hidden">
            {/* Hero Budget Card ala Layar Budget Finora */}
            <MobileHeroCard
                label={`Rekapan ${isPerubahan ? 'RKAS Perubahan' : mode === 'silpa' ? 'RKAS SiLPA' : 'RKAS Awal'} • TA ${anggaran?.tahun_anggaran || '-'}`}
                amount={totalBelanja}
                amountMode="currency"
                variant={isPerubahan ? 'violet' : 'finora'}
                badgeText={`${pctDianggarkan}% Teranggarkan`}
                badgePositive={pctDianggarkan >= 90}
                badgeSubtext={sisaPagu > 0 ? `Sisa ${formatShortRupiah(sisaPagu)}` : 'Pagu Terpenuhi'}
                progress={pctDianggarkan}
                progressLeftLabel={`Pagu ${formatShortRupiah(pagu)}`}
                progressRightLabel={anggaran?.sekolah?.nama_sekolah || ''}
                topRightAction={
                    onToggleArkasUraian ? (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onToggleArkasUraian}
                            className={cn(
                                'inline-flex min-h-[34px] items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-extrabold backdrop-blur-md transition',
                                showArkasUraian
                                    ? 'bg-lime-300 text-slate-950 shadow-sm'
                                    : 'border border-white/20 bg-white/15 text-white',
                            )}
                        >
                            <ArrowLeftRight className="h-3 w-3" />
                            <span>{showArkasUraian ? 'ARKAS' : 'SIKAS'}</span>
                        </motion.button>
                    ) : undefined
                }
                metrics={
                    isPerubahan
                        ? [
                              { label: 'Total Bertambah', value: `+${formatShortRupiah(totalBertambah)}`, tone: 'lime' },
                              { label: 'Total Berkurang', value: `-${formatShortRupiah(totalBerkurang)}`, tone: 'amber' },
                          ]
                        : [
                              { label: 'Alokasi Tahap 1', value: formatShortRupiah(totalTahap1), tone: 'lime' },
                              { label: 'Alokasi Tahap 2', value: formatShortRupiah(totalTahap2), tone: 'light' },
                          ]
                }
                footer={
                    <div className="grid grid-cols-2 gap-2">
                        {canEditDate ? (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenDateModal}
                                className="flex min-h-[40px] items-center justify-center gap-1.5 rounded-2xl bg-white/14 px-3 py-2 text-[11.5px] font-extrabold text-white backdrop-blur-md"
                            >
                                <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                                <span className="truncate">{dateFormatted !== '-' ? dateFormatted : dateLabel}</span>
                            </motion.button>
                        ) : (
                            <div className="flex min-h-[40px] items-center justify-center gap-1.5 rounded-2xl bg-white/10 px-3 py-2 text-[11.5px] font-extrabold text-white/90 backdrop-blur-md">
                                <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                                <span className="truncate">{dateFormatted !== '-' ? dateFormatted : dateLabel}</span>
                            </div>
                        )}
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onTogglePaperPreview}
                            className={cn(
                                'flex min-h-[40px] items-center justify-center gap-1.5 rounded-2xl px-3 py-2 text-[11.5px] font-extrabold backdrop-blur-md',
                                showPaperPreview
                                    ? 'bg-lime-300 text-slate-950 shadow-sm'
                                    : 'bg-white/14 text-white',
                            )}
                        >
                            <FileText className="h-3.5 w-3.5" />
                            <span>{showPaperPreview ? 'Mode Kartu' : 'Kertas Resmi'}</span>
                        </motion.button>
                    </div>
                }
            />

            {/* Single-Row Horizontal Scrollable Pill Tabs + All-Tabs Picker */}
            <div className="flex items-center gap-2">
                <div className="min-w-0 flex-1">
                    <PillTabs
                        ariaLabel="Jenis rekapan RKAS"
                        variant="segmented"
                        value={activeTab}
                        onChange={onTabChange}
                        items={tabs.map((t) => ({ key: t.name, label: t.label }))}
                    />
                </div>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => setTabPickerOpen(true)}
                    aria-label="Pilih semua jenis rekapan"
                    className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-slate-200/90 bg-white text-emerald-700 shadow-sm dark:border-white/10 dark:bg-[#15131F] dark:text-lime-300"
                >
                    <LayoutGrid className="h-[18px] w-[18px]" />
                </motion.button>
            </div>

            {/* Banner saat Mode Kertas Resmi aktif */}
            {showPaperPreview ? (
                <div className="flex items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-3.5 py-2.5 dark:border-emerald-500/25 dark:bg-emerald-500/10">
                    <p className="text-[11.5px] font-bold text-emerald-900 dark:text-emerald-200">
                        Pratinjau Kertas Resmi aktif — geser tabel ke samping bila perlu.
                    </p>
                    <button
                        type="button"
                        onClick={onTogglePaperPreview}
                        className="shrink-0 rounded-full bg-emerald-700 px-3 py-1 text-[11px] font-extrabold text-white"
                    >
                        Mode Kartu
                    </button>
                </div>
            ) : (
                <AnimatePresence mode="wait">
                    <motion.div
                        key={activeTab}
                        variants={mobileFadeSlideVariants}
                        initial="hidden"
                        animate="visible"
                        exit="exit"
                        className="space-y-3.5"
                    >
                        {/* Pencarian Cepat untuk tab rincian */}
                        {['Rka Tahapan', 'Rka Tahapan V.1', 'Rka Tahapan V.2', 'Rka Bulanan', 'Lembar Kerja 221', 'Rincian', 'Rincian Perubahan'].includes(activeTab) && (
                            <div className="relative">
                                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder={`Cari uraian, program, kode di ${activeTab}...`}
                                    className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                                />
                            </div>
                        )}

                        {/* TAB: RKA TAHAPAN / V.1 / V.2 */}
                        {['Rka Tahapan', 'Rka Tahapan V.1', 'Rka Tahapan V.2'].includes(activeTab) && (
                            <div className="space-y-3">
                                <div className="flex items-center justify-between px-1">
                                    <h2 className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        {activeTab} ({filteredTahapan.length} Program)
                                    </h2>
                                    <span className="text-[11px] font-bold text-slate-400">Ketuk program untuk buka</span>
                                </div>
                                {renderProgramAccordions(filteredTahapan, 'Tidak ada rincian RKAS ditemukan')}
                            </div>
                        )}

                        {/* TAB: RKA REKAP */}
                        {activeTab === 'Rka Rekap' && (
                            <div className="space-y-4">
                                {/* Per Tahap Visual Cards */}
                                <div className="sikas-mobile-card space-y-3 p-4">
                                    <h3 className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        Rencana Pelaksanaan Per Tahap
                                    </h3>
                                    {(perTahapData || []).map((row: any, idx: number) => {
                                        const t1 = Number(row.tahap1 || 0);
                                        const t2 = Number(row.tahap2 || 0);
                                        const tot = Number(row.total || 0) || 1;
                                        const pct1 = Math.round((t1 / tot) * 100);
                                        const isTotal = String(row.uraian || '').toLowerCase().includes('jumlah');
                                        return (
                                            <div
                                                key={idx}
                                                className={cn(
                                                    'rounded-2xl p-3',
                                                    isTotal
                                                        ? 'bg-emerald-50 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:ring-emerald-500/25'
                                                        : 'bg-slate-50/80 dark:bg-white/[0.03]',
                                                )}
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="truncate text-[12px] font-extrabold text-slate-800 dark:text-white">
                                                        {row.uraian}
                                                    </p>
                                                    <span className="sikas-num shrink-0 text-[12.5px] font-extrabold text-emerald-700 dark:text-lime-300">
                                                        {formatShortRupiah(Number(row.total || 0))}
                                                    </span>
                                                </div>
                                                <div className="mt-2 flex h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-white/10">
                                                    <div className="bg-emerald-600" style={{ width: `${pct1}%` }} />
                                                    <div className="bg-sky-500" style={{ width: `${100 - pct1}%` }} />
                                                </div>
                                                <div className="mt-1.5 flex justify-between text-[10.5px] font-bold text-slate-500 dark:text-slate-400">
                                                    <span>Tahap 1: {formatShortRupiah(t1)}</span>
                                                    <span>Tahap 2: {formatShortRupiah(t2)}</span>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Daftar Rekapitulasi Rekening */}
                                <div className="space-y-2">
                                    <h3 className="px-1 text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        Rekapitulasi Rekening Belanja
                                    </h3>
                                    <MobileCardList>
                                        {(rekapData || []).map((row: any, idx: number) => {
                                            const isHighlight =
                                                String(row.kode_rekening || '').length <= 3 ||
                                                String(row.uraian || '').toUpperCase().includes('JUMLAH') ||
                                                String(row.uraian || '').toUpperCase().includes('DEFISIT');
                                            return (
                                                <MobileListItem
                                                    key={idx}
                                                    index={idx}
                                                    tone={isHighlight ? 'mint' : 'slate'}
                                                    icon={<Wallet className="h-5 w-5" />}
                                                    title={row.uraian}
                                                    subtitle={row.kode_rekening ? `Kode ${row.kode_rekening}` : 'Ringkasan'}
                                                    amount={formatShortRupiah(Number(row.jumlah || 0))}
                                                    amountTone={isHighlight ? 'positive' : 'default'}
                                                    meta={formatRupiah(Number(row.jumlah || 0))}
                                                />
                                            );
                                        })}
                                    </MobileCardList>
                                </div>
                            </div>
                        )}

                        {/* TAB: LEMBAR KERJA 221 */}
                        {activeTab === 'Lembar Kerja 221' && (
                            <MobileCardList>
                                {(lembarData || [])
                                    .filter((row: any) => {
                                        const q = searchQuery.trim().toLowerCase();
                                        if (!q) return true;
                                        return (
                                            String(row.uraian || '').toLowerCase().includes(q) ||
                                            String(row.kode_rekening || '').toLowerCase().includes(q)
                                        );
                                    })
                                    .map((row: any, idx: number) => {
                                        const isHeader = row.type === 'header';
                                        const label = showArkasUraian ? getDisplayUraian(row, true) : row.uraian;
                                        return (
                                            <MobileListItem
                                                key={idx}
                                                index={idx}
                                                tone={isHeader ? 'violet' : 'sky'}
                                                icon={isHeader ? <Layers className="h-5 w-5" /> : <FileText className="h-5 w-5" />}
                                                title={label}
                                                subtitle={
                                                    isHeader
                                                        ? `Rekening ${row.kode_rekening}`
                                                        : `${row.volume || 0} ${row.satuan || ''} × ${formatRupiah(Number(row.harga_satuan || 0))}`
                                                }
                                                amount={formatShortRupiah(Number(row.jumlah || 0))}
                                                amountTone={isHeader ? 'positive' : 'default'}
                                                meta={isHeader ? 'Kelompok' : row.kode_rekening}
                                            />
                                        );
                                    })}
                            </MobileCardList>
                        )}

                        {/* TAB: RKA BULANAN */}
                        {activeTab === 'Rka Bulanan' && (
                            <div className="space-y-3.5">
                                <div className="flex items-center justify-between gap-2">
                                    <ModernMonthSelector
                                        value={selectedMonth}
                                        months={months}
                                        onChange={onMonthChange}
                                        loading={isLoadingMonth}
                                        disabled={isLoadingMonth}
                                        className="w-full justify-between"
                                    />
                                </div>

                                {/* Selector 12 Bulan Horizontal Cepat */}
                                <div className="flex gap-1.5 overflow-x-auto no-scrollbar pb-1">
                                    {months.map((m) => {
                                        const active = selectedMonth === m;
                                        return (
                                            <motion.button
                                                key={m}
                                                type="button"
                                                whileTap={TAP_BUTTON}
                                                onClick={() => onMonthChange(m)}
                                                className={cn(
                                                    'relative shrink-0 rounded-full px-3.5 py-2 text-[12px] font-extrabold transition',
                                                    active
                                                        ? 'bg-gradient-to-r from-emerald-800 to-emerald-600 text-white shadow-sm dark:from-lime-400 dark:to-emerald-400 dark:text-slate-950'
                                                        : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                                                )}
                                            >
                                                {m.slice(0, 3)}
                                            </motion.button>
                                        );
                                    })}
                                </div>

                                {isLoadingMonth ? (
                                    <MobileCardSkeleton count={4} />
                                ) : (
                                    renderProgramAccordions(
                                        filteredBulanan,
                                        `Belum ada alokasi belanja pada bulan ${selectedMonth}`,
                                    )
                                )}
                            </div>
                        )}

                        {/* TAB: RINCIAN / RINCIAN PERUBAHAN */}
                        {['Rincian', 'Rincian Perubahan'].includes(activeTab) && (
                            <div className="space-y-2.5">
                                {(rincianData || [])
                                    .filter((grp: any) => {
                                        const q = searchQuery.trim().toLowerCase();
                                        if (!q) return true;
                                        return (
                                            String(grp.sub_program || '').toLowerCase().includes(q) ||
                                            (grp.items || []).some((it: any) =>
                                                String(it.uraian || '').toLowerCase().includes(q),
                                            )
                                        );
                                    })
                                    .map((grp: any, idx: number) => {
                                        const key = `rincian-${idx}`;
                                        const isOpen = Boolean(expandedKeys[key] || searchQuery.trim().length > 0);
                                        const tone = PROGRAM_TONES[idx % PROGRAM_TONES.length];
                                        return (
                                            <div key={key} className="sikas-mobile-card overflow-hidden">
                                                <motion.button
                                                    type="button"
                                                    whileTap={TAP_CARD}
                                                    onClick={() => toggleExpand(key)}
                                                    className="flex w-full items-center gap-3 p-3.5 text-left"
                                                >
                                                    <IconTile tone={tone} size="lg" className="h-11 w-11 shrink-0 rounded-2xl">
                                                        <ListChecks className="h-5 w-5" />
                                                    </IconTile>
                                                    <div className="min-w-0 flex-1">
                                                        <p className="line-clamp-2 text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            {grp.sub_program}
                                                        </p>
                                                        <p className="mt-0.5 text-[11px] font-semibold text-slate-400">
                                                            {(grp.items || []).length} uraian belanja
                                                        </p>
                                                    </div>
                                                    <div className="flex shrink-0 items-center gap-1.5">
                                                        <span className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            {formatShortRupiah(Number(grp.total || 0))}
                                                        </span>
                                                        <ChevronDown
                                                            className={cn(
                                                                'h-4 w-4 text-slate-400 transition-transform',
                                                                isOpen && 'rotate-180 text-emerald-600',
                                                            )}
                                                        />
                                                    </div>
                                                </motion.button>
                                                <AnimatePresence initial={false}>
                                                    {isOpen && (
                                                        <motion.div
                                                            initial={{ opacity: 0, height: 0 }}
                                                            animate={{ opacity: 1, height: 'auto' }}
                                                            exit={{ opacity: 0, height: 0 }}
                                                            transition={EASE_SMOOTH}
                                                            className="divide-y divide-slate-100 border-t border-slate-100 bg-slate-50/70 px-4 py-1 dark:divide-white/6 dark:border-white/8 dark:bg-white/[0.02]"
                                                        >
                                                            {(grp.items || []).map((it: any, iIdx: number) => (
                                                                <div key={iIdx} className="flex items-center justify-between gap-3 py-2.5">
                                                                    <p className="min-w-0 flex-1 text-[12px] font-semibold text-slate-700 dark:text-slate-200">
                                                                        {showArkasUraian ? getDisplayUraian(it, true) : it.uraian}
                                                                    </p>
                                                                    <span className="sikas-num shrink-0 text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                        {formatRupiah(Number(it.jumlah || 0))}
                                                                    </span>
                                                                </div>
                                                            ))}
                                                        </motion.div>
                                                    )}
                                                </AnimatePresence>
                                            </div>
                                        );
                                    })}
                            </div>
                        )}

                        {/* TAB: GRAFIK & KEPATUHAN BOSP */}
                        {activeTab === 'Grafik' && grafikData && (
                            <div className="space-y-4">
                                {/* 3 Kartu Kepatuhan Juknis BOSP */}
                                <MobileCardList>
                                    {[
                                        { key: 'buku', title: 'Pengembangan Perpustakaan / Buku', data: grafikData.buku, tone: 'sky' as IconTileTone, icon: <BookOpen className="h-5 w-5" /> },
                                        { key: 'honor', title: 'Pembayaran Honorarium', data: grafikData.honor, tone: 'amber' as IconTileTone, icon: <Wallet className="h-5 w-5" /> },
                                        { key: 'pemeliharaan', title: 'Pemeliharaan Sarana Prasarana', data: grafikData.pemeliharaan, tone: 'mint' as IconTileTone, icon: <Sparkles className="h-5 w-5" /> },
                                    ]
                                        .filter((x) => Boolean(x.data))
                                        .map((rule, idx) => (
                                            <MobileListItem
                                                key={rule.key}
                                                index={idx}
                                                tone={rule.data.valid ? rule.tone : 'rose'}
                                                icon={rule.icon}
                                                title={rule.title}
                                                subtitle={rule.data.message}
                                                amount={`${Number(rule.data.percentage || 0).toFixed(1)}%`}
                                                meta={formatShortRupiah(Number(rule.data.value || 0))}
                                                progress={Number(rule.data.percentage || 0)}
                                                progressTone={rule.data.valid ? 'mint' : 'rose'}
                                                badge={
                                                    <StatusBadge tone={rule.data.valid ? 'success' : 'danger'} dot={false}>
                                                        {rule.data.valid ? (
                                                            <CheckCircle2 className="h-3 w-3" />
                                                        ) : (
                                                            <AlertTriangle className="h-3 w-3" />
                                                        )}
                                                        {rule.data.valid ? 'Sesuai Juknis' : 'Perlu Cek'}
                                                    </StatusBadge>
                                                }
                                            />
                                        ))}
                                </MobileCardList>

                                {/* Donut Chart Jenis Belanja */}
                                {donutSeries.length > 0 && (
                                    <div className="sikas-mobile-card space-y-3 p-4">
                                        <h3 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                            Komposisi Jenis Belanja
                                        </h3>
                                        <Chart options={donutOptions} series={donutSeries} type="donut" height={210} width="100%" />
                                        <div className="space-y-2 border-t border-slate-100 pt-3 dark:border-white/8">
                                            {(grafikData.jenis_belanja || []).map((item: any, idx: number) => (
                                                <div key={idx} className="flex items-center justify-between gap-2 text-[12px]">
                                                    <div className="flex min-w-0 items-center gap-2">
                                                        <span
                                                            className="h-2.5 w-2.5 shrink-0 rounded-full"
                                                            style={{ backgroundColor: SIKAS_CHART_COLORS[idx % SIKAS_CHART_COLORS.length] }}
                                                        />
                                                        <span className="truncate font-semibold text-slate-700 dark:text-slate-300">
                                                            {item.label}
                                                        </span>
                                                    </div>
                                                    <span className="sikas-num shrink-0 font-extrabold text-slate-900 dark:text-white">
                                                        {formatShortRupiah(Number(item.value || 0))} ({Number(item.percentage || 0).toFixed(1)}%)
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {/* TAB: RINCIAN PENCAIRAN (RP) & ALUR KAS */}
                        {['Rincian Pencairan', 'Alur Kas'].includes(activeTab) && (
                            <div className="space-y-3">
                                <div className="sikas-mobile-card space-y-3 p-4">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <h3 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                                {activeTab === 'Alur Kas' ? 'Proyeksi Alur Kas 12 Bulan' : 'Rencana Pencairan Bulanan'}
                                            </h3>
                                            <p className="text-[11px] font-medium text-slate-400">
                                                Total alokasi {formatShortRupiah(totalBelanja)}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={onTogglePaperPreview}
                                            className="rounded-full bg-emerald-50 px-3 py-1.5 text-[11px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                                        >
                                            Buka Tabel Lengkap
                                        </button>
                                    </div>

                                    <div className="space-y-2.5">
                                        {monthlyCashflow.entries.map((entry, idx) => {
                                            const pct = Math.round((entry.total / monthlyCashflow.maxVal) * 100);
                                            const isTahap1 = idx < 6;
                                            return (
                                                <div key={entry.month} className="space-y-1">
                                                    <div className="flex items-center justify-between text-[12px]">
                                                        <span className="font-bold text-slate-700 dark:text-slate-200">
                                                            {entry.month}{' '}
                                                            <span className="text-[10px] font-semibold text-slate-400">
                                                                ({isTahap1 ? 'T1' : 'T2'})
                                                            </span>
                                                        </span>
                                                        <span className="sikas-num font-extrabold text-slate-900 dark:text-white">
                                                            {formatShortRupiah(entry.total)}
                                                        </span>
                                                    </div>
                                                    <div className="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                                        <div
                                                            className={cn(
                                                                'h-full rounded-full transition-all duration-500',
                                                                isTahap1
                                                                    ? 'bg-gradient-to-r from-emerald-600 to-teal-400'
                                                                    : 'bg-gradient-to-r from-brand-500 to-sky-400',
                                                            )}
                                                            style={{ width: `${entry.total > 0 ? Math.max(4, pct) : 0}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            </div>
                        )}
                    </motion.div>
                </AnimatePresence>
            )}

            {/* Sticky Export Bar di atas Bottom Nav */}
            <StickyMobileActionBar>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={onTogglePaperPreview}
                    className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-slate-100 px-3 py-2 text-[12px] font-extrabold text-slate-700 dark:bg-white/10 dark:text-slate-200"
                >
                    <FileText className="h-4 w-4 text-emerald-600 dark:text-lime-300" />
                    <span>{showPaperPreview ? 'Kartu' : 'Kertas'}</span>
                </motion.button>

                {canExportExcel && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={() => onExportExcel?.(currentPrintTarget)}
                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-[12px] font-extrabold text-emerald-700 ring-1 ring-emerald-200/80 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/25"
                    >
                        <FileSpreadsheet className="h-4 w-4" />
                        <span>Excel</span>
                    </motion.button>
                )}

                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => onOpenPrintModal(currentPrintTarget)}
                    className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2 text-[13px] font-extrabold text-white shadow-md"
                >
                    <Printer className="h-4 w-4" />
                    <span>Cetak PDF</span>
                </motion.button>
            </StickyMobileActionBar>

            {/* Bottom Sheet Picker Semua Jenis Rekapan */}
            <BottomSheet
                open={tabPickerOpen}
                onClose={() => setTabPickerOpen(false)}
                title="Pilih Jenis Rekapan RKAS"
                subtitle={`${tabs.length} format laporan tersedia`}
                height="tall"
                icon={
                    <IconTile tone="mint" size="md">
                        <LayoutGrid />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {tabs.map((tab, idx) => {
                        const meta = TAB_DESCRIPTIONS[tab.name] ?? {
                            desc: 'Rekapan dokumen RKAS',
                            tone: 'slate' as IconTileTone,
                            icon: <FileText />,
                        };
                        const active = tab.name === activeTab;
                        return (
                            <motion.button
                                key={tab.name}
                                type="button"
                                whileTap={TAP_CARD}
                                transition={SPRING_SNAPPY}
                                onClick={() => {
                                    onTabChange(tab.name);
                                    setTabPickerOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center gap-3 rounded-2xl border p-3 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <IconTile tone={meta.tone} size="md">
                                    {meta.icon}
                                </IconTile>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        {tab.label}
                                    </p>
                                    <p className="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {meta.desc}
                                    </p>
                                </div>
                                {active && <StatusBadge tone="success" dot>Aktif</StatusBadge>}
                            </motion.button>
                        );
                    })}
                </div>
            </BottomSheet>

            {/* Detail Item Rincian Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone="mint" size="md">
                        <Receipt />
                    </IconTile>
                }
                title={selectedItem?.uraian || ''}
                subtitle={selectedItem?.kegiatanNama || ''}
                heroAmount={selectedItem ? formatRupiah(selectedItem.total) : ''}
                heroBadge={
                    selectedItem && isPerubahan && typeof selectedItem.jumlahMurni === 'number' ? (
                        <StatusBadge
                            tone={
                                selectedItem.total > selectedItem.jumlahMurni
                                    ? 'success'
                                    : selectedItem.total < selectedItem.jumlahMurni
                                        ? 'danger'
                                        : 'neutral'
                            }
                            dot={false}
                        >
                            {selectedItem.total > selectedItem.jumlahMurni ? (
                                <ArrowUpRight className="h-3 w-3" />
                            ) : selectedItem.total < selectedItem.jumlahMurni ? (
                                <ArrowDownRight className="h-3 w-3" />
                            ) : null}
                            {selectedItem.total === selectedItem.jumlahMurni
                                ? 'Tetap'
                                : `${selectedItem.total > selectedItem.jumlahMurni ? '+' : ''}${formatShortRupiah(
                                      selectedItem.total - selectedItem.jumlahMurni,
                                  )}`}
                        </StatusBadge>
                    ) : undefined
                }
                details={
                    selectedItem
                        ? [
                              { label: 'Kode Rekening', value: selectedItem.kodeRekening },
                              { label: 'Kode Program', value: selectedItem.programCode },
                              { label: 'Volume × Satuan', value: `${selectedItem.volume} ${selectedItem.satuan}` },
                              { label: 'Harga Satuan', value: formatRupiah(selectedItem.tarif) },
                              { label: 'Tahap 1 (Jan–Jun)', value: formatRupiah(selectedItem.tahap1) },
                              { label: 'Tahap 2 (Jul–Des)', value: formatRupiah(selectedItem.tahap2) },
                              ...(isPerubahan && typeof selectedItem.jumlahMurni === 'number'
                                  ? [
                                        {
                                            label: 'RKAS Murni (Sebelum)',
                                            value: `${formatRupiah(selectedItem.jumlahMurni)} (${selectedItem.volumeMurni ?? 0} ${selectedItem.satuan})`,
                                            fullWidth: true,
                                        },
                                    ]
                                  : []),
                          ]
                        : undefined
                }
                actions={[
                    {
                        id: 'print',
                        label: `Cetak PDF ${activeTab}`,
                        icon: <Printer className="h-4 w-4" />,
                        tone: 'primary',
                        onClick: () => onOpenPrintModal(currentPrintTarget),
                    },
                ]}
            />
        </div>
    );
}
