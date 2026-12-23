import { useMemo, useState } from 'react';
import Chart from 'react-apexcharts';
import type { ApexOptions } from 'apexcharts';
import { Award, BarChart2, ChevronRight, LayoutGrid } from 'lucide-react';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { SIKAS_CHART_FONT, sikasChartBase } from '@/lib/chartTheme';
import {
    RecipientPaymentGroup,
    buildFinancialTooltipHtml,
    formatCompactId,
    formatRupiah,
    formatShortAxis,
    getAvatarToneClass,
    getRecipientInitials,
    hasDisplayValue,
} from './types';

interface TopRecipientsBentoProps {
    topRecipients: RecipientPaymentGroup[];
    totalAssignedPenghasilan: number;
    isDarkMode: boolean;
    onSelectRecipient: (recipient: RecipientPaymentGroup) => void;
}

const PODIUM_BADGE: Record<number, string> = {
    0: 'bg-lime-400 text-slate-950 shadow-lime ring-1 ring-lime-500/40',
    1: 'bg-pastel-lavender text-brand-700 ring-1 ring-brand-500/20 dark:bg-brand-500/20 dark:text-brand-200',
    2: 'bg-pastel-peach text-peach-700 ring-1 ring-peach/20 dark:bg-peach/20 dark:text-peach-200',
};

export default function TopRecipientsBento({
    topRecipients,
    totalAssignedPenghasilan,
    isDarkMode,
    onSelectRecipient,
}: TopRecipientsBentoProps) {
    const [viewMode, setViewMode] = useState<'cards' | 'chart'>('cards');

    const maxValue = useMemo(
        () => Math.max(...topRecipients.map((r) => r.penghasilan), 1),
        [topRecipients],
    );

    const horizontalChartOptions: ApexOptions = useMemo(() => {
        const base = sikasChartBase(isDarkMode);
        const labelColor = isDarkMode ? '#CBD5E1' : '#334155';

        return {
            ...base,
            chart: {
                ...base.chart,
                type: 'bar',
                height: Math.max(260, topRecipients.length * 36),
                events: {
                    dataPointSelection: (_event, _ctx, config) => {
                        const target = topRecipients[config.dataPointIndex];
                        if (target) {
                            onSelectRecipient(target);
                        }
                    },
                },
            },
            colors: topRecipients.map((_, idx) =>
                idx === 0 ? '#7C5CFF' : idx === 1 ? '#9A82FF' : idx === 2 ? '#10B981' : isDarkMode ? '#C5E84E' : '#8B74FF',
            ),
            plotOptions: {
                bar: {
                    horizontal: true,
                    distributed: true,
                    barHeight: '62%',
                    borderRadius: 8,
                    borderRadiusApplication: 'end',
                    dataLabels: { position: 'top' },
                },
            },
            legend: { show: false },
            dataLabels: {
                enabled: true,
                textAnchor: 'start',
                offsetX: 8,
                formatter: (val) => formatCompactId(Number(val)),
                style: {
                    fontSize: '10.5px',
                    fontWeight: 700,
                    fontFamily: SIKAS_CHART_FONT,
                    colors: [labelColor],
                },
            },
            grid: {
                ...base.grid,
                xaxis: { lines: { show: true } },
                yaxis: { lines: { show: false } },
                padding: { top: 0, right: 72, bottom: 0, left: 6 },
            },
            xaxis: {
                categories: topRecipients.map((r) =>
                    r.nama_penerima.length > 26 ? `${r.nama_penerima.slice(0, 26)}...` : r.nama_penerima,
                ),
                labels: {
                    formatter: (val) => formatShortAxis(Number(val)),
                    style: {
                        colors: isDarkMode ? '#94A3B8' : '#64748B',
                        fontSize: '10px',
                        fontWeight: 600,
                        fontFamily: SIKAS_CHART_FONT,
                    },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                labels: {
                    style: {
                        colors: labelColor,
                        fontSize: '11px',
                        fontWeight: 700,
                        fontFamily: SIKAS_CHART_FONT,
                    },
                },
            },
            tooltip: {
                custom: ({ dataPointIndex }) => {
                    const r = topRecipients[dataPointIndex];
                    if (!r) return '';
                    return buildFinancialTooltipHtml({
                        title: `#${dataPointIndex + 1} ${r.nama_penerima}`,
                        subtitle: `${r.nomor_rekening}${hasDisplayValue(r.bank) ? ` • ${r.bank}` : ''} • ${r.item_count} item`,
                        penghasilan: r.penghasilan,
                        pajak: r.pajak,
                        diterima: r.diterima,
                    });
                },
            },
        };
    }, [isDarkMode, topRecipients, onSelectRecipient]);

    return (
        <div className="animate-rise" style={{ animationDelay: '340ms' }}>
            <Surface
                icon={
                    <IconTile tone="lime" size="md">
                        <Award />
                    </IconTile>
                }
                title="Peringkat Top 10 Penerima Pembayaran"
                subtitle="Klik kartu atau batang grafik untuk membuka rincian belanja penerima"
                badge={
                    <StatusBadge tone="violet" dot={false}>
                        {topRecipients.length} Rekening Teratas
                    </StatusBadge>
                }
                actions={
                    <div className="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-white/10">
                        <button
                            type="button"
                            onClick={() => setViewMode('cards')}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-extrabold transition ${
                                viewMode === 'cards'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-lime-300'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                            }`}
                        >
                            <LayoutGrid className="h-3.5 w-3.5" />
                            Kartu
                        </button>
                        <button
                            type="button"
                            onClick={() => setViewMode('chart')}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-extrabold transition ${
                                viewMode === 'chart'
                                    ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-lime-300'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                            }`}
                        >
                            <BarChart2 className="h-3.5 w-3.5" />
                            Grafik
                        </button>
                    </div>
                }
            >
                {topRecipients.length === 0 ? (
                    <div className="flex h-36 items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 text-xs font-semibold text-slate-400 dark:border-white/10 dark:bg-white/[0.02]">
                        Belum ada penerima dengan rekening terisi pada filter ini.
                    </div>
                ) : viewMode === 'cards' ? (
                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2">
                        {topRecipients.map((recipient, idx) => {
                            const barWidth = Math.max(4, Math.round((recipient.penghasilan / maxValue) * 100));
                            const sharePct =
                                totalAssignedPenghasilan > 0
                                    ? (recipient.penghasilan / totalAssignedPenghasilan) * 100
                                    : 0;
                            const badgeStyle =
                                PODIUM_BADGE[idx] ??
                                'bg-white text-slate-600 ring-1 ring-slate-200/80 dark:bg-white/10 dark:text-slate-300 dark:ring-white/10';

                            return (
                                <button
                                    key={recipient.key}
                                    type="button"
                                    onClick={() => onSelectRecipient(recipient)}
                                    className="group flex items-center gap-3 rounded-2xl border border-slate-100/95 bg-slate-50/70 px-3.5 py-3 text-left transition-all duration-200 hover:-translate-y-0.5 hover:border-lime-300 hover:bg-lime-100/40 hover:shadow-sm dark:border-white/5 dark:bg-white/[0.025] dark:hover:border-lime-400/35 dark:hover:bg-lime-400/5"
                                >
                                    <span
                                        className={`text-sikas-num flex h-7 w-7 shrink-0 items-center justify-center rounded-xl text-[11px] font-black ${badgeStyle}`}
                                    >
                                        #{idx + 1}
                                    </span>

                                    <span
                                        className={`hidden h-9 w-9 shrink-0 items-center justify-center rounded-2xl text-[11px] font-black ring-1 sm:flex ${getAvatarToneClass(
                                            recipient.nama_penerima,
                                        )}`}
                                    >
                                        {getRecipientInitials(recipient.nama_penerima)}
                                    </span>

                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="truncate text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                {recipient.nama_penerima}
                                            </p>
                                            <span className="text-sikas-num shrink-0 text-[12.5px] font-black text-slate-900 dark:text-lime-300">
                                                {formatRupiah(recipient.penghasilan)}
                                            </span>
                                        </div>

                                        <div className="mt-1 flex items-center gap-2">
                                            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200/85 dark:bg-white/10">
                                                <div
                                                    className="h-full rounded-full bg-gradient-to-r from-brand-500 via-brand-400 to-lime-400 transition-all duration-500"
                                                    style={{ width: `${barWidth}%` }}
                                                />
                                            </div>
                                            <span className="text-sikas-num shrink-0 text-[10px] font-extrabold text-slate-500 dark:text-slate-400">
                                                {sharePct.toFixed(1)}%
                                            </span>
                                        </div>

                                        <div className="mt-1 flex flex-wrap items-center justify-between gap-1 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                            <span className="truncate font-mono">
                                                {recipient.nomor_rekening}
                                                {hasDisplayValue(recipient.bank) ? ` • ${recipient.bank}` : ''}
                                            </span>
                                            <span className="shrink-0">
                                                {recipient.item_count} item
                                                {recipient.pajak > 0 ? ` · Pajak ${formatCompactId(recipient.pajak)}` : ''}
                                            </span>
                                        </div>
                                    </div>

                                    <ChevronRight className="h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-brand-500 dark:text-slate-600 dark:group-hover:text-lime-300" />
                                </button>
                            );
                        })}
                    </div>
                ) : (
                    <div className="-mx-1">
                        <Chart
                            options={horizontalChartOptions}
                            series={[{ name: 'Penghasilan (Bruto)', data: topRecipients.map((r) => r.penghasilan) }]}
                            type="bar"
                            height={Math.max(260, topRecipients.length * 36)}
                            width="100%"
                        />
                    </div>
                )}
            </Surface>
        </div>
    );
}
