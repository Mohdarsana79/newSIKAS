import { useMemo, useState } from 'react';
import Chart from 'react-apexcharts';
import type { ApexOptions } from 'apexcharts';
import { BarChart3, PieChart, RotateCcw } from 'lucide-react';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { SIKAS_CHART_COLORS, SIKAS_CHART_FONT, sikasChartBase } from '@/lib/chartTheme';
import {
    ALL_FILTER,
    ActiveSummaryMetrics,
    BankDistributionPoint,
    MonthlyTrendPoint,
    buildFinancialTooltipHtml,
    escapeHtml,
    formatCompactId,
    formatRupiah,
    formatShortAxis,
} from './types';

interface PaymentAnalyticsGridProps {
    tahap: number;
    selectedBulan: string;
    monthlyTrend: MonthlyTrendPoint[];
    activeSummary: ActiveSummaryMetrics;
    bankDistribution: BankDistributionPoint[];
    isDarkMode: boolean;
    onSelectBulan: (bulan: string) => void;
}

const TAX_COLORS = ['#F59E0B', '#F472B6', '#7C5CFF'];

export default function PaymentAnalyticsGrid({
    tahap,
    selectedBulan,
    monthlyTrend,
    activeSummary,
    bankDistribution,
    isDarkMode,
    onSelectBulan,
}: PaymentAnalyticsGridProps) {
    const [donutMode, setDonutMode] = useState<'tax' | 'bank'>('tax');

    const trendMetrics = useMemo(() => {
        const total = monthlyTrend.reduce((sum, item) => sum + item.penghasilan, 0);
        const activeMonths = monthlyTrend.filter((item) => item.penghasilan > 0);
        const avg = activeMonths.length > 0 ? total / activeMonths.length : 0;
        let peakBulan = '-';
        let peakValue = 0;
        for (const item of monthlyTrend) {
            if (item.penghasilan > peakValue) {
                peakBulan = item.bulan;
                peakValue = item.penghasilan;
            }
        }
        return {
            total,
            avg,
            activeCount: activeMonths.length,
            peakBulan,
            peakValue,
        };
    }, [monthlyTrend]);

    const barColors = useMemo(() => {
        const peakBulan = trendMetrics.peakBulan;
        return monthlyTrend.map((m) => {
            if (selectedBulan !== ALL_FILTER) {
                return m.bulan === selectedBulan
                    ? '#7C5CFF'
                    : isDarkMode
                        ? 'rgba(148, 163, 184, 0.22)'
                        : '#E2E8F0';
            }
            if (m.bulan === peakBulan && m.penghasilan > 0) {
                return '#7C5CFF';
            }
            return isDarkMode ? '#C5E84E' : '#D8F275';
        });
    }, [monthlyTrend, selectedBulan, trendMetrics.peakBulan, isDarkMode]);

    const trendOptions: ApexOptions = useMemo(() => {
        const base = sikasChartBase(isDarkMode);
        const labelColor = isDarkMode ? '#94A3B8' : '#64748B';

        return {
            ...base,
            chart: {
                ...base.chart,
                type: 'bar',
                height: 245,
                events: {
                    dataPointSelection: (_event, _ctx, config) => {
                        const clicked = monthlyTrend[config.dataPointIndex];
                        if (clicked) {
                            onSelectBulan(selectedBulan === clicked.bulan ? ALL_FILTER : clicked.bulan);
                        }
                    },
                },
            },
            colors: barColors,
            plotOptions: {
                bar: {
                    distributed: true,
                    borderRadius: 10,
                    borderRadiusApplication: 'end',
                    columnWidth: '46%',
                },
            },
            legend: { show: false },
            dataLabels: { enabled: false },
            grid: {
                ...base.grid,
                padding: { top: 4, right: 6, bottom: 0, left: 6 },
            },
            xaxis: {
                categories: monthlyTrend.map((m) => m.bulan.slice(0, 3)),
                labels: {
                    style: {
                        colors: monthlyTrend.map((m) =>
                            selectedBulan === m.bulan
                                ? isDarkMode
                                    ? '#D8F275'
                                    : '#5B3DF5'
                                : labelColor,
                        ),
                        fontSize: '11px',
                        fontWeight: 700,
                        fontFamily: SIKAS_CHART_FONT,
                    },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                labels: {
                    formatter: (val: number) => formatShortAxis(val),
                    style: {
                        colors: labelColor,
                        fontSize: '10.5px',
                        fontWeight: 600,
                        fontFamily: SIKAS_CHART_FONT,
                    },
                },
            },
            tooltip: {
                custom: ({ dataPointIndex }) => {
                    const m = monthlyTrend[dataPointIndex];
                    if (!m) return '';
                    return buildFinancialTooltipHtml({
                        title: m.bulan,
                        rightMeta: `${m.item_count} item`,
                        penghasilan: m.penghasilan,
                        pajak: m.pajak,
                        diterima: m.diterima,
                    });
                },
            },
        };
    }, [isDarkMode, monthlyTrend, selectedBulan, barColors, onSelectBulan]);

    const breakdownItems = useMemo(() => {
        if (donutMode === 'tax') {
            const total = activeSummary.totalPajak;
            return [
                { label: 'PPN', value: activeSummary.totalPpn, meta: 'Pajak Pertambahan Nilai', color: TAX_COLORS[0] },
                { label: 'PPh 23', value: activeSummary.totalPph23, meta: 'Jasa & Sewa', color: TAX_COLORS[1] },
                { label: 'PPh 21', value: activeSummary.totalPph21, meta: 'Honorarium & Narasumber', color: TAX_COLORS[2] },
            ].map((item) => ({
                ...item,
                percent: total > 0 ? (item.value / total) * 100 : 0,
            }));
        }

        const total = bankDistribution.reduce((sum, item) => sum + item.value, 0);
        return bankDistribution.map((item, idx) => ({
            label: item.label,
            value: item.value,
            meta: `${item.count} penerima`,
            color: SIKAS_CHART_COLORS[idx % SIKAS_CHART_COLORS.length],
            percent: total > 0 ? (item.value / total) * 100 : 0,
        }));
    }, [donutMode, activeSummary, bankDistribution]);

    const donutTotal = donutMode === 'tax' ? activeSummary.totalPajak : activeSummary.totalPenghasilan;
    const hasDonutData = breakdownItems.some((item) => item.value > 0);

    const donutOptions: ApexOptions = useMemo(() => {
        const base = sikasChartBase(isDarkMode);
        const titleColor = isDarkMode ? '#F8FAFC' : '#0F172A';
        const subColor = isDarkMode ? '#94A3B8' : '#64748B';

        return {
            ...base,
            chart: {
                ...base.chart,
                type: 'donut',
                height: 195,
            },
            labels: breakdownItems.map((i) => i.label),
            colors: breakdownItems.map((i) => i.color),
            legend: { show: false },
            dataLabels: { enabled: false },
            stroke: {
                show: true,
                width: 3,
                colors: [isDarkMode ? '#15131F' : '#FFFFFF'],
            },
            plotOptions: {
                pie: {
                    donut: {
                        size: '74%',
                        labels: {
                            show: true,
                            name: {
                                show: true,
                                fontSize: '10px',
                                fontWeight: 700,
                                color: subColor,
                                offsetY: -4,
                            },
                            value: {
                                show: true,
                                fontSize: '15px',
                                fontWeight: 800,
                                color: titleColor,
                                offsetY: 4,
                                formatter: (val) => formatCompactId(Number(val)),
                            },
                            total: {
                                show: true,
                                showAlways: true,
                                label: donutMode === 'tax' ? 'Total Pajak' : 'Total Bruto',
                                fontSize: '10px',
                                fontWeight: 700,
                                color: subColor,
                                formatter: () => formatCompactId(donutTotal),
                            },
                        },
                    },
                },
            },
            tooltip: {
                custom: ({ seriesIndex }) => {
                    const item = breakdownItems[seriesIndex];
                    if (!item) return '';
                    return `
                        <div style="background:#14131F;color:#F8FAFC;padding:9px 12px;border-radius:12px;font-family:${SIKAS_CHART_FONT};box-shadow:0 16px 36px -18px rgba(9,9,20,0.85);">
                            <div style="display:flex;align-items:center;gap:7px;margin-bottom:4px;">
                                <span style="width:8px;height:8px;border-radius:9999px;background:${item.color};display:inline-block;"></span>
                                <span style="font-size:11.5px;font-weight:800;">${escapeHtml(item.label)}</span>
                            </div>
                            <div style="font-size:12px;font-weight:800;color:#D8F275;">${escapeHtml(formatRupiah(item.value))}</div>
                            <div style="font-size:10px;color:#94A3B8;margin-top:2px;">${item.percent.toFixed(1)}% • ${escapeHtml(item.meta)}</div>
                        </div>
                    `;
                },
            },
        };
    }, [isDarkMode, breakdownItems, donutMode, donutTotal]);

    return (
        <div className="grid grid-cols-1 items-stretch gap-4 lg:grid-cols-12">
            {/* Kiri (7 Kolom): Tren Pembayaran Bulanan */}
            <div className="animate-rise flex min-w-0 flex-col lg:col-span-7" style={{ animationDelay: '220ms' }}>
                <Surface
                    className="h-full"
                    bodyClassName="flex flex-col justify-between gap-3.5"
                    icon={
                        <IconTile tone="ink" size="md">
                            <BarChart3 />
                        </IconTile>
                    }
                    title={`Tren Pembayaran Bulanan • Tahap ${tahap}`}
                    subtitle="Klik batang atau pil bulan untuk memfilter rincian pada bulan tertentu"
                    badge={
                        <StatusBadge tone="lime" dot={false}>
                            {trendMetrics.activeCount} Bulan Aktif
                        </StatusBadge>
                    }
                    actions={
                        selectedBulan !== ALL_FILTER ? (
                            <button
                                type="button"
                                onClick={() => onSelectBulan(ALL_FILTER)}
                                className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-[10.5px] font-bold text-slate-600 transition hover:border-brand-300 hover:text-brand-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:text-lime-300"
                            >
                                <RotateCcw className="h-3 w-3" />
                                Semua Bulan
                            </button>
                        ) : undefined
                    }
                >
                    {/* Strip 3 Mini-Metrik ala Dashboard SIKAS */}
                    <div className="grid grid-cols-3 gap-2.5">
                        <div className="rounded-2xl border border-slate-100/90 bg-slate-50/75 px-3 py-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                            <p className="text-[9px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Total Tahap {tahap}
                            </p>
                            <p
                                className="text-sikas-num mt-0.5 truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white"
                                title={formatRupiah(trendMetrics.total)}
                            >
                                {formatCompactId(trendMetrics.total)}
                            </p>
                        </div>
                        <div className="rounded-2xl border border-slate-100/90 bg-slate-50/75 px-3 py-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                            <p className="text-[9px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                Rata-rata / Bulan
                            </p>
                            <p
                                className="text-sikas-num mt-0.5 truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white"
                                title={formatRupiah(trendMetrics.avg)}
                            >
                                {formatCompactId(trendMetrics.avg)}
                            </p>
                        </div>
                        <div className="rounded-2xl border border-lime-200/90 bg-lime-100/55 px-3 py-2.5 dark:border-lime-400/20 dark:bg-lime-400/10">
                            <p className="truncate text-[9px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-lime-300/80">
                                Puncak ({trendMetrics.peakBulan})
                            </p>
                            <p
                                className="text-sikas-num mt-0.5 truncate text-[13.5px] font-extrabold text-slate-900 dark:text-lime-300"
                                title={formatRupiah(trendMetrics.peakValue)}
                            >
                                {formatCompactId(trendMetrics.peakValue)}
                            </p>
                        </div>
                    </div>

                    <div className="-mx-1">
                        {trendMetrics.total > 0 ? (
                            <Chart
                                options={trendOptions}
                                series={[{ name: 'Penghasilan', data: monthlyTrend.map((m) => m.penghasilan) }]}
                                type="bar"
                                height={245}
                                width="100%"
                            />
                        ) : (
                            <div className="mx-1 flex h-[245px] items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 text-xs font-semibold text-slate-400 dark:border-white/10 dark:bg-white/[0.02]">
                                Belum ada pembayaran bulanan pada filter yang dipilih.
                            </div>
                        )}
                    </div>

                    {/* Pil Bulan Cepat */}
                    <div className="flex flex-wrap items-center gap-1.5 border-t border-slate-100 pt-3 dark:border-white/5">
                        <button
                            type="button"
                            onClick={() => onSelectBulan(ALL_FILTER)}
                            className={`rounded-full px-2.5 py-1 text-[10.5px] font-extrabold transition ${
                                selectedBulan === ALL_FILTER
                                    ? 'bg-slate-900 text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'bg-slate-100 text-slate-500 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-400 dark:hover:bg-white/10'
                            }`}
                        >
                            Semua
                        </button>
                        {monthlyTrend.map((m) => {
                            const isActive = selectedBulan === m.bulan;
                            const isPeak = m.bulan === trendMetrics.peakBulan && m.penghasilan > 0;
                            return (
                                <button
                                    key={m.bulan}
                                    type="button"
                                    onClick={() => onSelectBulan(isActive ? ALL_FILTER : m.bulan)}
                                    className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10.5px] font-bold transition ${
                                        isActive
                                            ? 'bg-brand-600 text-white shadow-sm dark:bg-brand-500'
                                            : isPeak
                                                ? 'bg-pastel-lavender text-brand-700 hover:bg-brand-100 dark:bg-brand-500/15 dark:text-brand-300'
                                                : 'bg-slate-100/90 text-slate-600 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <span>{m.bulan.slice(0, 3)}</span>
                                    <span className="text-[9.5px] opacity-75">{formatShortAxis(m.penghasilan)}</span>
                                </button>
                            );
                        })}
                    </div>
                </Surface>
            </div>

            {/* Kanan (5 Kolom): Komposisi Pajak & Sebaran Bank */}
            <div className="animate-rise flex min-w-0 flex-col lg:col-span-5" style={{ animationDelay: '280ms' }}>
                <Surface
                    className="h-full"
                    bodyClassName="flex flex-col justify-between gap-3.5"
                    icon={
                        <IconTile tone="violet" size="md">
                            <PieChart />
                        </IconTile>
                    }
                    title={donutMode === 'tax' ? 'Komposisi Pajak' : 'Sebaran per Bank'}
                    subtitle={
                        donutMode === 'tax'
                            ? 'Proporsi potongan PPN, PPh 23 & PPh 21'
                            : 'Distribusi penghasilan bruto per bank penyalur'
                    }
                    actions={
                        <div className="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-white/10">
                            <button
                                type="button"
                                onClick={() => setDonutMode('tax')}
                                className={`rounded-lg px-3 py-1 text-[11px] font-extrabold transition ${
                                    donutMode === 'tax'
                                        ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-lime-300'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                Pajak
                            </button>
                            <button
                                type="button"
                                onClick={() => setDonutMode('bank')}
                                className={`rounded-lg px-3 py-1 text-[11px] font-extrabold transition ${
                                    donutMode === 'bank'
                                        ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-lime-300'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                Bank
                            </button>
                        </div>
                    }
                >
                    <div className="flex items-center justify-center rounded-2xl border border-slate-100/90 bg-slate-50/60 py-2.5 dark:border-white/5 dark:bg-white/[0.02]">
                        {hasDonutData ? (
                            <Chart
                                key={`donut-${donutMode}-${isDarkMode ? 'dark' : 'light'}`}
                                options={donutOptions}
                                series={breakdownItems.map((i) => i.value)}
                                type="donut"
                                height={195}
                                width="100%"
                            />
                        ) : (
                            <div className="flex h-[185px] flex-col items-center justify-center px-4 text-center">
                                <span className="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                    {donutMode === 'tax'
                                        ? 'Belum ada potongan pajak pada filter ini'
                                        : 'Belum ada data bank pada filter ini'}
                                </span>
                            </div>
                        )}
                    </div>

                    {/* Daftar Rincian Berprogres (menampilkan seluruh item agar sinkron dengan donut) */}
                    <div className="max-h-60 space-y-2 overflow-y-auto pr-0.5">
                        {breakdownItems.map((item) => (
                            <div
                                key={item.label}
                                className="rounded-2xl border border-slate-100 bg-slate-50/65 px-3 py-2 transition hover:border-brand-200 hover:bg-pastel-lavender/35 dark:border-white/5 dark:bg-white/[0.02] dark:hover:border-brand-400/30"
                            >
                                <div className="flex items-center justify-between gap-2 text-[11.5px]">
                                    <div className="flex min-w-0 items-center gap-2">
                                        <span
                                            className="h-2.5 w-2.5 shrink-0 rounded-full"
                                            style={{ backgroundColor: item.color }}
                                        />
                                        <span className="truncate font-extrabold text-slate-800 dark:text-slate-100">
                                            {item.label}
                                        </span>
                                        <span className="hidden truncate text-[10px] font-medium text-slate-400 sm:inline dark:text-slate-500">
                                            · {item.meta}
                                        </span>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <span className="text-sikas-num font-extrabold text-slate-900 dark:text-white">
                                            {formatRupiah(item.value)}
                                        </span>
                                        <span className="text-sikas-num w-11 text-right text-[10px] font-bold text-slate-500 dark:text-slate-400">
                                            {item.percent.toFixed(1)}%
                                        </span>
                                    </div>
                                </div>
                                <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-200/80 dark:bg-white/10">
                                    <div
                                        className="h-full rounded-full transition-all duration-500"
                                        style={{
                                            width: `${Math.min(100, Math.max(item.value > 0 ? 3 : 0, item.percent))}%`,
                                            backgroundColor: item.color,
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                </Surface>
            </div>
        </div>
    );
}
