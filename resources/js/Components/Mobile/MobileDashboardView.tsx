import BottomSheet from '@/Components/Mobile/BottomSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import MobileHeroCard from '@/Components/Mobile/MobileHeroCard';
import MobileQuickActions, { QuickActionItem } from '@/Components/Mobile/MobileQuickActions';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { mobileFadeSlideVariants, TAP_BUTTON } from '@/lib/mobileMotion';
import { SIKAS_CHART_COLORS } from '@/lib/chartTheme';
import { PageProps } from '@/types';
import { canAccessFeatureModule } from '@/Utils/featureSearchCatalog';
import { Link, usePage } from '@inertiajs/react';
import { ApexOptions } from 'apexcharts';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowRight,
    BarChart3,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    Clock,
    FileSpreadsheet,
    Layers,
    Lightbulb,
    PieChart,
    Receipt,
    RefreshCw,
    Sparkles,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import Chart from 'react-apexcharts';

interface MobileDashboardViewProps {
    year: string;
    variant: string;
    variantLabel: string;
    availableYearsList: any[];
    loading: boolean;
    onSelectVariant: (nextVariant: string) => void;
    onSelectYear: (nextYear: string) => void;
    statistik: any;
    monthlyMetrics: {
        total: number;
        avg: number;
        maxVal: number;
        peakMonth: string;
        activeCount: number;
    };
    fiveYearMetrics: {
        avg: number;
        peakYear: string;
        peakValue: number;
    };
    topPrograms: any[];
    topSnps: any[];
    pemanfaatan: any[];
    persentaseRealisasi: number;
    monthlyRealizationOptions: ApexOptions;
    monthlyRealizationSeries: any[];
    budgetPieOptions: ApexOptions;
    budgetPieSeries: number[];
    yearlyRealizationOptions: ApexOptions;
    yearlyRealizationSeries: any[];
    formatShortCurrency: (value: any) => string;
    formatFullCurrency: (value: any) => string;
}

const VARIANT_CHOICES = [
    { key: 'reguler', label: 'BOSP Reguler', prefix: '', tone: 'mint' as IconTileTone },
    { key: 'kinerja', label: 'BOSP Kinerja', prefix: 'kinerja-', tone: 'violet' as IconTileTone },
    { key: 'silpa', label: 'SiLPA Reguler', prefix: 'silpa-', tone: 'sky' as IconTileTone },
    { key: 'kinerja_silpa', label: 'SiLPA Kinerja', prefix: 'kinerja-silpa-', tone: 'amber' as IconTileTone },
    { key: 'bosda', label: 'BOS Daerah', prefix: 'bosda-', tone: 'emerald' as IconTileTone },
];

const PROGRAM_TONES: IconTileTone[] = ['mint', 'violet', 'sky', 'amber', 'peach', 'rose'];

function resolveVariantHref(routeName: string, variantKey: string): string {
    const prefix = VARIANT_CHOICES.find((v) => v.key === variantKey)?.prefix ?? '';
    const full = `${prefix}${routeName}`;
    try {
        if (typeof route().has === 'function' && route().has(full)) {
            return route(full);
        }
        return route(routeName);
    } catch {
        return '#';
    }
}

/**
 * Tampilan Dashboard Android bergaya Finora Fintech × SIKAS Full-Color:
 * - Hero Balance Card (Pagu, Realisasi, Sisa Dana, privasi mata, picker Varian & Tahun)
 * - 4 Quick Actions squircle penuh warna
 * - Segmented Pill (Ringkasan | Analitik | 5 Tahun) dengan transisi halus
 */
export default function MobileDashboardView({
    year,
    variant,
    variantLabel,
    availableYearsList,
    loading,
    onSelectVariant,
    onSelectYear,
    statistik,
    monthlyMetrics,
    fiveYearMetrics,
    topPrograms,
    topSnps,
    pemanfaatan,
    persentaseRealisasi,
    monthlyRealizationOptions,
    monthlyRealizationSeries,
    budgetPieOptions,
    budgetPieSeries,
    yearlyRealizationOptions,
    yearlyRealizationSeries,
    formatShortCurrency,
    formatFullCurrency,
}: MobileDashboardViewProps) {
    const { auth } = usePage<PageProps>().props;
    const [activeSection, setActiveSection] = useState<'ringkasan' | 'analitik' | 'tren'>('ringkasan');
    const [pickerOpen, setPickerOpen] = useState(false);

    const can = (mod: string) => canAccessFeatureModule(auth?.user, auth?.permissions, mod, 'read');

    const quickActions = useMemo<QuickActionItem[]>(() => {
        const list: QuickActionItem[] = [];
        if (can('penganggaran')) {
            list.push({
                id: 'rkas',
                label: 'RKAS',
                tone: 'violet',
                icon: <PieChart />,
                href: resolveVariantHref('penganggaran.index', variant),
            });
        }
        if (can('penatausahaan')) {
            list.push({
                id: 'bku',
                label: 'Catat BKU',
                tone: 'mint',
                icon: <Wallet />,
                href: resolveVariantHref('penatausahaan.index', variant),
            });
        }
        if (can('kwitansi')) {
            list.push({
                id: 'kwitansi',
                label: 'Kwitansi',
                tone: 'amber',
                icon: <Receipt />,
                href: resolveVariantHref('kwitansi.index', variant),
            });
        }
        if (can('laporan')) {
            list.push({
                id: 'laporan',
                label: 'Laporan',
                tone: 'sky',
                icon: <FileSpreadsheet />,
                href: resolveVariantHref('laporan.index', variant),
            });
        }
        return list.slice(0, 4);
    }, [auth?.permissions, auth?.user, variant]);

    const paguAnggaran = Number(statistik?.pagu_anggaran) || 0;
    const totalRealisasi = Number(statistik?.total_realisasi) || 0;
    const sisaAnggaran = Number(statistik?.sisa_anggaran) || 0;
    const totalPenerimaan = Number(statistik?.total_penerimaan) || 0;

    const tipMessage =
        persentaseRealisasi >= 85
            ? 'Serapan anggaran sangat optimal! Pastikan seluruh BKU dan bukti SPJ sudah ditutup rapi.'
            : persentaseRealisasi >= 45
                ? `Serapan berjalan ${persentaseRealisasi.toFixed(1)}% dari pagu. Terus pantau kesesuaian jadwal RKAS.`
                : 'Masih banyak ruang realisasi anggaran. Cek agenda belanja bulanan pada menu RKAS.';

    return (
        <div className="space-y-4 lg:hidden">
            {/* Hero Balance Card ala layar Home & Budget Finora */}
            <MobileHeroCard
                label={`Sisa Saldo ${variantLabel} • TA ${year}`}
                amount={sisaAnggaran}
                amountMode="currency"
                badgeText={`${persentaseRealisasi.toFixed(1)}% Terserap`}
                badgePositive={persentaseRealisasi >= 40}
                badgeSubtext={`dari Pagu ${formatShortCurrency(paguAnggaran)}`}
                progress={persentaseRealisasi}
                progressLeftLabel={`Realisasi ${formatShortCurrency(totalRealisasi)}`}
                progressRightLabel={`Pagu ${formatShortCurrency(paguAnggaran)}`}
                topRightAction={
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={() => setPickerOpen(true)}
                        className="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border border-white/20 bg-white/12 px-3 py-1 text-[11px] font-extrabold text-white backdrop-blur-md"
                    >
                        {loading ? (
                            <RefreshCw className="h-3 w-3 animate-spin text-lime-300" />
                        ) : (
                            <Layers className="h-3 w-3 text-lime-300" />
                        )}
                        <span>TA {year}</span>
                        <ChevronDown className="h-3 w-3 opacity-80" />
                    </motion.button>
                }
                metrics={[
                    { label: 'Total Realisasi', value: formatShortCurrency(totalRealisasi), tone: 'lime' },
                    { label: 'Dana Diterima', value: formatShortCurrency(totalPenerimaan), tone: 'light' },
                ]}
            />

            {/* 4 Tombol Aksi Cepat Squircle */}
            {quickActions.length > 0 && <MobileQuickActions items={quickActions} />}

            {/* Segmented Tab ala Finora Analytics */}
            <PillTabs
                ariaLabel="Mode tampilan dashboard mobile"
                variant="segmented"
                fullWidth
                value={activeSection}
                onChange={(key) => setActiveSection(key as 'ringkasan' | 'analitik' | 'tren')}
                items={[
                    { key: 'ringkasan', label: 'Ringkasan' },
                    { key: 'analitik', label: 'Analitik' },
                    { key: 'tren', label: '5 Tahun' },
                ]}
            />

            {/* Konten Dinamis per Segmen */}
            {loading ? (
                <MobileCardSkeleton count={4} />
            ) : (
                <AnimatePresence mode="wait">
                    {activeSection === 'ringkasan' && (
                        <motion.div
                            key="ringkasan"
                            variants={mobileFadeSlideVariants}
                            initial="hidden"
                            animate="visible"
                            exit="exit"
                            className="space-y-4"
                        >
                            {/* Top Program Belanja (Gaya Recent Transactions Finora) */}
                            <div className="space-y-2.5">
                                <div className="flex items-center justify-between px-1">
                                    <h2 className="text-[14.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                        Program Belanja Terbesar
                                    </h2>
                                    <button
                                        type="button"
                                        onClick={() => setActiveSection('analitik')}
                                        className="inline-flex items-center gap-1 text-[11.5px] font-extrabold text-emerald-700 dark:text-lime-300"
                                    >
                                        <span>Lihat Analitik</span>
                                        <ArrowRight className="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                {topPrograms.length > 0 ? (
                                    <MobileCardList>
                                        {topPrograms.map((program: any, idx: number) => {
                                            const totalReal = totalRealisasi || 1;
                                            const pct = Math.min(Math.round((Number(program.total) / totalReal) * 100), 100);
                                            const tone = PROGRAM_TONES[idx % PROGRAM_TONES.length];
                                            return (
                                                <MobileListItem
                                                    key={idx}
                                                    index={idx}
                                                    tone={tone}
                                                    icon={<Layers className="h-5 w-5" />}
                                                    title={program.nama_program}
                                                    subtitle={`Peringkat #${idx + 1} • ${variantLabel}`}
                                                    amount={formatShortCurrency(program.total)}
                                                    meta={`${pct}% realisasi`}
                                                    progress={pct}
                                                    progressTone={tone}
                                                />
                                            );
                                        })}
                                    </MobileCardList>
                                ) : (
                                    <div className="sikas-mobile-card p-6 text-center">
                                        <p className="text-[13px] font-bold text-slate-600 dark:text-slate-300">
                                            Belum ada realisasi program pada TA {year}
                                        </p>
                                        <p className="mt-1 text-[11.5px] text-slate-400">
                                            Catat pembelanjaan BKU agar grafik & ringkasan muncul otomatis.
                                        </p>
                                    </div>
                                )}
                            </div>

                            {/* Agenda Tahapan BOSP */}
                            <div className="space-y-2.5">
                                <div className="flex items-center justify-between px-1">
                                    <h2 className="text-[14.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                        Agenda Tahapan BOSP
                                    </h2>
                                    <StatusBadge tone="info" dot={false}>TA {year}</StatusBadge>
                                </div>

                                <MobileCardList>
                                    <MobileListItem
                                        index={0}
                                        tone="mint"
                                        icon={<CheckCircle2 className="h-5 w-5" />}
                                        title="Tahap 1 BOSP"
                                        subtitle="Periode Januari – Juni"
                                        badge={<StatusBadge tone="success">Tersalur</StatusBadge>}
                                    />
                                    <MobileListItem
                                        index={1}
                                        tone="violet"
                                        icon={<Clock className="h-5 w-5" />}
                                        title="Tahap 2 BOSP"
                                        subtitle="Periode Juli – Desember"
                                        badge={<StatusBadge tone="violet">Aktif</StatusBadge>}
                                    />
                                    <MobileListItem
                                        index={2}
                                        tone="amber"
                                        icon={<Sparkles className="h-5 w-5" />}
                                        title="Laporan SPTJ & SP2B"
                                        subtitle="Penutupan BKU Bulanan"
                                        badge={<StatusBadge tone="warning">Terjadwal</StatusBadge>}
                                    />
                                </MobileCardList>
                            </div>

                            {/* Smart Financial Tip Card (ala Money Tip Finora) */}
                            <div className="flex items-start gap-3 rounded-[22px] border border-emerald-200/80 bg-emerald-50/80 p-3.5 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                                <IconTile tone="mint" size="md" className="shrink-0">
                                    <Lightbulb />
                                </IconTile>
                                <div className="min-w-0 flex-1">
                                    <p className="text-[12px] font-extrabold text-emerald-900 dark:text-emerald-200">
                                        Tips Keuangan Sekolah
                                    </p>
                                    <p className="mt-0.5 text-[11.5px] font-medium leading-relaxed text-emerald-800/85 dark:text-emerald-200/80">
                                        {tipMessage}
                                    </p>
                                </div>
                            </div>
                        </motion.div>
                    )}

                    {activeSection === 'analitik' && (
                        <motion.div
                            key="analitik"
                            variants={mobileFadeSlideVariants}
                            initial="hidden"
                            animate="visible"
                            exit="exit"
                            className="space-y-4"
                        >
                            {/* Kartu Grafik Realisasi Bulanan (Layar 3 Finora) */}
                            <div className="sikas-mobile-card p-4 space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <div>
                                        <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                            Total Terserap TA {year}
                                        </p>
                                        <p
                                            className="sikas-num text-[22px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                            title={formatFullCurrency(monthlyMetrics.total)}
                                        >
                                            {formatShortCurrency(monthlyMetrics.total)}
                                        </p>
                                    </div>
                                    <StatusBadge tone="lime" dot={false}>
                                        <BarChart3 className="h-3 w-3" />
                                        {monthlyMetrics.activeCount} Bln Aktif
                                    </StatusBadge>
                                </div>

                                <div className="grid grid-cols-2 gap-2">
                                    <div className="rounded-2xl bg-slate-50 px-3 py-2 dark:bg-white/[0.04]">
                                        <p className="text-[10px] font-bold uppercase text-slate-400">Rata-rata / Bln</p>
                                        <p className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                            {formatShortCurrency(monthlyMetrics.avg)}
                                        </p>
                                    </div>
                                    <div className="rounded-2xl bg-emerald-50/90 px-3 py-2 dark:bg-emerald-500/10">
                                        <p className="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-300">
                                            Puncak ({monthlyMetrics.peakMonth})
                                        </p>
                                        <p className="sikas-num text-[13px] font-extrabold text-emerald-800 dark:text-lime-300">
                                            {formatShortCurrency(monthlyMetrics.maxVal)}
                                        </p>
                                    </div>
                                </div>

                                <div className="-mx-2">
                                    <Chart
                                        options={monthlyRealizationOptions}
                                        series={monthlyRealizationSeries}
                                        type="bar"
                                        height={220}
                                    />
                                </div>
                            </div>

                            {/* Breakdown 8 SNP Donut Chart (Layar 5 Finora) */}
                            <div className="sikas-mobile-card p-4 space-y-3">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                        Distribusi 8 Standar (SNP)
                                    </h3>
                                    <StatusBadge tone="info" dot={false}>
                                        {Array.isArray(pemanfaatan) ? pemanfaatan.length : 0} Standar
                                    </StatusBadge>
                                </div>

                                <div className="flex justify-center">
                                    <Chart
                                        options={budgetPieOptions}
                                        series={budgetPieSeries}
                                        type="donut"
                                        height={200}
                                        width="100%"
                                    />
                                </div>

                                <div className="space-y-2 border-t border-slate-100 pt-3 dark:border-white/8">
                                    {(Array.isArray(pemanfaatan) ? pemanfaatan : topSnps).slice(0, 6).map((snp: any, idx: number) => (
                                        <div key={idx} className="flex items-center justify-between gap-2 text-[12px]">
                                            <div className="flex min-w-0 items-center gap-2">
                                                <span
                                                    className="h-2.5 w-2.5 shrink-0 rounded-full"
                                                    style={{ backgroundColor: SIKAS_CHART_COLORS[idx % SIKAS_CHART_COLORS.length] }}
                                                />
                                                <span className="truncate font-semibold text-slate-700 dark:text-slate-300">
                                                    {String(snp.program || '').replace(/^Pengembangan\s+/i, '')}
                                                </span>
                                            </div>
                                            <span className="sikas-num shrink-0 font-extrabold text-slate-900 dark:text-white">
                                                {Number(snp.persentase || 0).toFixed(1)}%
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </motion.div>
                    )}

                    {activeSection === 'tren' && (
                        <motion.div
                            key="tren"
                            variants={mobileFadeSlideVariants}
                            initial="hidden"
                            animate="visible"
                            exit="exit"
                            className="space-y-4"
                        >
                            {/* Kartu Tren 5 Tahun (Layar 7 Finora Investments) */}
                            <div className="sikas-mobile-card p-4 space-y-3.5">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                            Rata-rata Realisasi 5 Tahun
                                        </p>
                                        <p className="sikas-num text-[22px] font-extrabold text-slate-900 dark:text-white">
                                            {formatShortCurrency(fiveYearMetrics.avg)}
                                        </p>
                                    </div>
                                    <IconTile tone="violet" size="md">
                                        <TrendingUp />
                                    </IconTile>
                                </div>

                                <div className="grid grid-cols-2 gap-2">
                                    <div className="rounded-2xl bg-slate-50 px-3 py-2 dark:bg-white/[0.04]">
                                        <p className="text-[10px] font-bold uppercase text-slate-400">
                                            Puncak ({fiveYearMetrics.peakYear})
                                        </p>
                                        <p className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                            {formatShortCurrency(fiveYearMetrics.peakValue)}
                                        </p>
                                    </div>
                                    <div className="rounded-2xl bg-pastel-lavender/70 px-3 py-2 dark:bg-brand-500/15">
                                        <p className="text-[10px] font-bold uppercase text-brand-700 dark:text-brand-300">
                                            Serapan TA {year}
                                        </p>
                                        <p className="sikas-num text-[13px] font-extrabold text-brand-700 dark:text-brand-200">
                                            {persentaseRealisasi.toFixed(1)}%
                                        </p>
                                    </div>
                                </div>

                                <div className="-mx-2">
                                    <Chart
                                        options={yearlyRealizationOptions}
                                        series={yearlyRealizationSeries}
                                        type="area"
                                        height={220}
                                    />
                                </div>

                                {can('penatausahaan') && (
                                    <Link
                                        href={resolveVariantHref('penatausahaan.rekapitulasi', variant)}
                                        className="flex min-h-[46px] w-full items-center justify-center gap-2 rounded-full bg-gradient-to-r from-emerald-800 to-emerald-600 px-5 py-3 text-[13px] font-extrabold text-white shadow-md transition active:scale-[0.97]"
                                    >
                                        <span>Jelajahi Rekapitulasi Lengkap</span>
                                        <ArrowRight className="h-4 w-4" />
                                    </Link>
                                )}
                            </div>
                        </motion.div>
                    )}
                </AnimatePresence>
            )}

            {/* Bottom Sheet Switcher Varian & Tahun Anggaran */}
            <BottomSheet
                open={pickerOpen}
                onClose={() => setPickerOpen(false)}
                title="Filter Dashboard"
                subtitle="Pilih Sumber Dana BOSP & Tahun Anggaran"
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-5">
                    <div className="space-y-2">
                        <p className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                            Sumber Dana / Varian
                        </p>
                        <div className="grid grid-cols-2 gap-2">
                            {VARIANT_CHOICES.map((v) => {
                                const active = variant === v.key;
                                return (
                                    <motion.button
                                        key={v.key}
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={() => {
                                            onSelectVariant(v.key);
                                            setPickerOpen(false);
                                        }}
                                        className={`flex min-h-[44px] items-center justify-between rounded-2xl px-3.5 py-2.5 text-[12.5px] font-extrabold transition ${
                                            active
                                                ? 'bg-gradient-to-r from-emerald-800 to-emerald-600 text-white shadow-md'
                                                : 'border border-slate-200 bg-white text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200'
                                        }`}
                                    >
                                        <span>{v.label}</span>
                                        {active && <span className="h-2 w-2 rounded-full bg-lime-300" />}
                                    </motion.button>
                                );
                            })}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <p className="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">
                            Tahun Anggaran
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {(availableYearsList && availableYearsList.length > 0 ? availableYearsList : [year]).map((y: any) => {
                                const yStr = String(y);
                                const active = String(year) === yStr;
                                return (
                                    <motion.button
                                        key={yStr}
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={() => {
                                            onSelectYear(yStr);
                                            setPickerOpen(false);
                                        }}
                                        className={`min-h-[42px] rounded-full px-4 py-2 text-[12.5px] font-extrabold transition ${
                                            active
                                                ? 'bg-lime-400 text-slate-950 shadow-sm'
                                                : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                        }`}
                                    >
                                        Tahun {yStr}
                                    </motion.button>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </BottomSheet>
        </div>
    );
}
