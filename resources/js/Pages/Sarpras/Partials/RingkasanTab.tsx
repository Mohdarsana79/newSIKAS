import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatCard from '@/Components/StatCard';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import type { ApexOptions } from 'apexcharts';
import {
    AlertTriangle,
    ArrowUpRight,
    BarChart3,
    Building2,
    CheckCircle2,
    ClipboardList,
    History,
    Package,
    Sparkles,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import Chart from 'react-apexcharts';
import { SarprasSummary, formatRupiah } from '../types';

interface Props {
    summary: SarprasSummary;
    onJumpToKebutuhan: () => void;
    onJumpToInventaris: (filters?: { ruangan?: string; kib?: string; kondisi?: string }) => void;
    onJumpToRuangan?: () => void;
    onJumpToMutasi?: () => void;
}

const KIB_TONES: Record<string, IconTileTone> = {
    kib_a: 'mint',
    kib_b: 'violet',
    kib_c: 'sky',
    kib_d: 'amber',
    kib_e: 'peach',
    ekstrakomptabel: 'slate',
};

export default function RingkasanTab({
    summary,
    onJumpToKebutuhan,
    onJumpToInventaris,
    onJumpToRuangan,
    onJumpToMutasi,
}: Props) {
    const [chartMode, setChartMode] = useState<'unit' | 'nilai'>('unit');

    const total = Math.max(1, summary.total_unit);
    const pctBaik = summary.total_unit > 0 ? Math.round((summary.total_baik / total) * 100) : 0;
    const pctRr = summary.total_unit > 0 ? Math.round((summary.total_rusak_ringan / total) * 100) : 0;
    const pctRb = summary.total_unit > 0 ? Math.round((summary.total_rusak_berat / total) * 100) : 0;

    const categories = summary.kib_chart.map((c) => c.short_label);

    const series =
        chartMode === 'unit'
            ? [
                  { name: 'Baik', data: summary.kib_chart.map((c) => c.baik) },
                  { name: 'Rusak Ringan', data: summary.kib_chart.map((c) => c.rusak_ringan) },
                  { name: 'Rusak Berat', data: summary.kib_chart.map((c) => c.rusak_berat) },
              ]
            : [{ name: 'Nilai Perolehan', data: summary.kib_chart.map((c) => c.nilai) }];

    const options: ApexOptions = {
        chart: {
            type: 'bar',
            stacked: chartMode === 'unit',
            toolbar: { show: false },
            fontFamily: 'inherit',
        },
        plotOptions: {
            bar: {
                borderRadius: 6,
                columnWidth: chartMode === 'unit' ? '48%' : '44%',
                distributed: chartMode === 'nilai',
            },
        },
        colors:
            chartMode === 'unit'
                ? ['#10b981', '#f59e0b', '#f43f5e']
                : ['#10b981', '#7c5cff', '#0ea5e9', '#f59e0b', '#fb923c', '#64748b'],
        xaxis: {
            categories,
            labels: {
                style: { colors: '#64748b', fontSize: '11px', fontWeight: 700 },
            },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            title: {
                text: chartMode === 'unit' ? 'Unit' : undefined,
                style: { color: '#94a3b8', fontSize: '10px', fontWeight: 700 },
            },
            labels: {
                style: { colors: '#64748b', fontSize: '10.5px', fontWeight: 600 },
                formatter: (val) =>
                    chartMode === 'nilai'
                        ? val >= 1_000_000_000
                            ? `${(val / 1_000_000_000).toFixed(1)}M`
                            : val >= 1_000_000
                              ? `${(val / 1_000_000).toFixed(0)}jt`
                              : String(Math.round(val))
                        : String(Math.round(val)),
            },
        },
        tooltip: {
            y: {
                formatter: (val) =>
                    chartMode === 'nilai'
                        ? formatRupiah(val)
                        : `${Number(val).toLocaleString('id-ID')} unit`,
            },
        },
        legend: {
            show: chartMode === 'unit',
            position: 'top',
            horizontalAlign: 'left',
            fontSize: '11px',
            fontWeight: 700,
            markers: { size: 5, shape: 'circle' },
            labels: { colors: '#64748b' },
        },
        dataLabels: { enabled: false },
        grid: { borderColor: 'rgba(148, 163, 184, 0.22)', strokeDashArray: 4 },
    };

    return (
        <div className="space-y-4 sm:space-y-5">
            {/* Top 4 KPI Bento Cards */}
            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4 sm:gap-4">
                <StatCard
                    title="Ruangan Aktif"
                    value={summary.total_ruangan}
                    tone="sky"
                    icon={<Building2 />}
                    description={`${summary.total_item} kelompok / baris inventaris`}
                />
                <StatCard
                    title="Total Unit Aset"
                    value={summary.total_unit.toLocaleString('id-ID')}
                    tone="violet"
                    icon={<Package />}
                    trend={
                        summary.total_unit > 0
                            ? { value: `${pctBaik}% Baik`, isPositive: pctBaik >= 75 }
                            : undefined
                    }
                    description={`${summary.total_baik.toLocaleString('id-ID')} unit kondisi baik`}
                    progress={pctBaik}
                    progressLabel="Laik Pakai"
                />
                <StatCard
                    title="Nilai Perolehan"
                    value={formatRupiah(summary.total_nilai)}
                    tone="mint"
                    icon={<Wallet />}
                    description="Kumulatif aset aktif tercatat"
                />
                <StatCard
                    title="Usulan Kebutuhan"
                    value={`${summary.total_usulan} item`}
                    tone="amber"
                    icon={<ClipboardList />}
                    description={`Estimasi ${formatRupiah(summary.total_estimasi_usulan)}`}
                />
            </div>

            {/* Bottom Bento Grid */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-12 sm:gap-5">
                {/* Chart & KIB Quick Tiles */}
                <Surface
                    className="lg:col-span-8"
                    icon={
                        <IconTile tone="violet" size="sm">
                            <BarChart3 />
                        </IconTile>
                    }
                    title="Sebaran Aset per Kategori KIB"
                    subtitle="Klik salah satu kartu kategori di bawah untuk melihat rincian di tab Inventaris"
                    actions={
                        <div className="inline-flex items-center rounded-full bg-slate-100 p-1 dark:bg-white/[0.06]">
                            <button
                                type="button"
                                onClick={() => setChartMode('unit')}
                                className={`rounded-full px-3 py-1 text-[10.5px] font-extrabold transition ${
                                    chartMode === 'unit'
                                        ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                Unit
                            </button>
                            <button
                                type="button"
                                onClick={() => setChartMode('nilai')}
                                className={`rounded-full px-3 py-1 text-[10.5px] font-extrabold transition ${
                                    chartMode === 'nilai'
                                        ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                Nilai Rp
                            </button>
                        </div>
                    }
                >
                    <Chart options={options} series={series} type="bar" height={270} />

                    <div className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        {summary.kib_chart.map((kib) => {
                            const kibTotal = kib.baik + kib.rusak_ringan + kib.rusak_berat;
                            return (
                                <button
                                    key={kib.key}
                                    type="button"
                                    onClick={() => onJumpToInventaris({ kib: kib.key })}
                                    className="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3 text-left transition-all duration-200 hover:-translate-y-0.5 hover:border-lime-400 hover:bg-white hover:shadow-md dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-lime-400/50 dark:hover:bg-white/[0.06]"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1.5">
                                            <IconTile tone={KIB_TONES[kib.key] ?? 'slate'} size="sm" className="h-6 w-6 rounded-lg [&>svg]:h-3 [&>svg]:w-3">
                                                <Package />
                                            </IconTile>
                                            <span className="text-[11px] font-extrabold text-slate-900 dark:text-white">
                                                {kib.short_label}
                                            </span>
                                        </span>
                                        <ArrowUpRight className="h-3.5 w-3.5 text-slate-400 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-slate-900 dark:group-hover:text-lime-300" />
                                    </div>
                                    <div className="mt-2.5">
                                        <div className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                            {kibTotal.toLocaleString('id-ID')}{' '}
                                            <span className="text-[10px] font-semibold text-slate-500 dark:text-slate-400">unit</span>
                                        </div>
                                        <div className="sikas-num truncate text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                            {formatRupiah(kib.nilai)}
                                        </div>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </Surface>

                {/* Right Column: Health & Damaged Alerts */}
                <Surface
                    className="lg:col-span-4"
                    icon={
                        <IconTile tone="rose" size="sm">
                            <AlertTriangle />
                        </IconTile>
                    }
                    title="Kesehatan & Perhatian"
                    subtitle={`${summary.total_rusak_berat} rusak berat • ${summary.total_rusak_ringan} rusak ringan`}
                    badge={
                        summary.total_rusak_berat > 0 ? (
                            <StatusBadge tone="danger" dot>
                                {summary.total_rusak_berat} RB
                            </StatusBadge>
                        ) : (
                            <StatusBadge tone="success" dot>
                                Prima
                            </StatusBadge>
                        )
                    }
                >
                    <div className="flex h-full flex-col justify-between gap-4">
                        <div className="space-y-3">
                            {/* Segmented condition bar */}
                            <div className="rounded-2xl border border-slate-200/70 bg-slate-50/80 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-200/70 dark:bg-white/10">
                                    {summary.total_unit > 0 && (
                                        <>
                                            <div
                                                className="h-full bg-emerald-500 transition-all duration-500"
                                                style={{ width: `${(summary.total_baik / total) * 100}%` }}
                                            />
                                            <div
                                                className="h-full bg-amber-400 transition-all duration-500"
                                                style={{ width: `${(summary.total_rusak_ringan / total) * 100}%` }}
                                            />
                                            <div
                                                className="h-full bg-rose-500 transition-all duration-500"
                                                style={{ width: `${(summary.total_rusak_berat / total) * 100}%` }}
                                            />
                                        </>
                                    )}
                                </div>
                                <div className="mt-2.5 grid grid-cols-3 gap-1.5 text-center text-[10px] font-bold">
                                    <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                        <div className="text-emerald-600 dark:text-emerald-400">Baik</div>
                                        <div className="sikas-num text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                            {pctBaik}%
                                        </div>
                                    </div>
                                    <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                        <div className="text-amber-600 dark:text-amber-400">RR</div>
                                        <div className="sikas-num text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                            {pctRr}%
                                        </div>
                                    </div>
                                    <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                        <div className="text-rose-600 dark:text-rose-400">RB</div>
                                        <div className="sikas-num text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                            {pctRb}%
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* Damaged Alerts List */}
                            <div className="sikas-scroll max-h-[270px] space-y-2 overflow-y-auto pr-0.5">
                                {summary.damaged_alerts.length === 0 ? (
                                    <EmptyState
                                        className="py-7"
                                        icon={<CheckCircle2 className="h-6 w-6 text-emerald-600 dark:text-emerald-400" />}
                                        title="Semua Aset Aman"
                                        description="Tidak ada barang dalam kondisi rusak berat saat ini."
                                    />
                                ) : (
                                    summary.damaged_alerts.map((a) => (
                                        <button
                                            key={a.id}
                                            type="button"
                                            onClick={() => onJumpToInventaris({ kondisi: 'rusak_berat' })}
                                            className="flex w-full items-start justify-between gap-2.5 rounded-2xl border border-rose-200/70 bg-pastel-rose/35 p-3 text-left transition hover:-translate-y-0.5 hover:border-rose-300 hover:bg-pastel-rose/60 dark:border-rose-500/20 dark:bg-rose-500/10 dark:hover:bg-rose-500/15"
                                        >
                                            <div className="min-w-0">
                                                <div className="truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                    {a.nama_barang}
                                                </div>
                                                <div className="mt-0.5 truncate text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                                    {a.kode_barang} &bull; {a.ruangan_nama}
                                                </div>
                                            </div>
                                            <span className="sikas-num shrink-0 rounded-full bg-rose-500 px-2 py-0.5 text-[10px] font-extrabold text-white">
                                                {a.jumlah_rusak_berat} RB
                                            </span>
                                        </button>
                                    ))
                                )}
                            </div>
                        </div>

                        <div className="space-y-2 pt-2">
                            <PrimaryButton type="button" onClick={onJumpToKebutuhan} className="w-full">
                                <Sparkles className="h-3.5 w-3.5" />
                                Buka Usulan &amp; Auto-Saran
                            </PrimaryButton>
                            <div className="grid grid-cols-2 gap-2">
                                {onJumpToRuangan && (
                                    <SecondaryButton type="button" onClick={onJumpToRuangan} className="w-full px-3 py-2 text-[11px]">
                                        <Building2 className="h-3.5 w-3.5 text-sky" />
                                        Ruangan
                                    </SecondaryButton>
                                )}
                                {onJumpToMutasi && (
                                    <SecondaryButton type="button" onClick={onJumpToMutasi} className="w-full px-3 py-2 text-[11px]">
                                        <History className="h-3.5 w-3.5 text-peach" />
                                        Mutasi
                                    </SecondaryButton>
                                )}
                            </div>
                        </div>
                    </div>
                </Surface>
            </div>
        </div>
    );
}
