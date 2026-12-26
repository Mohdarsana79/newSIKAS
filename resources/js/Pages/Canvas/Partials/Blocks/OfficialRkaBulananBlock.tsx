import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import {
    BarChart3,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Eye,
    FileSpreadsheet,
    Filter,
    Search,
    Table2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    CanvasDrilldownPayload,
    CanvasSlideReportConfig,
    CanvasVariantKey,
    OfficialTahapanItem,
    OfficialTahapanUraian,
    RkaBulananData,
    RkaKegiatanRow,
} from '../../types';

interface OfficialRkaBulananBlockProps {
    data: RkaBulananData;
    theme: CanvasThemeConfig;
    reportConfig?: CanvasSlideReportConfig;
    onUpdateReportConfig?: (patch: Partial<CanvasSlideReportConfig>) => void;
    onDrilldown?: (payload: CanvasDrilldownPayload) => void;
    readOnly?: boolean;
}

const fmtNum = (n: number) => Math.round(n).toLocaleString('id-ID');
const fmtVol = (n: number) => (Number.isInteger(n) ? n.toLocaleString('id-ID') : n.toFixed(2).replace('.', ','));

function toDrilldownKegiatan(
    ur: OfficialTahapanUraian,
    progName: string,
    subName: string,
    selectedMonth: string,
): RkaKegiatanRow {
    return {
        key: `${ur.kode}-${selectedMonth}`,
        kode: ur.kode,
        program: progName,
        sub_program: subName,
        uraian: ur.uraian,
        variant: 'summary',
        variant_label: ur.items[0]?.variant_label ?? 'BOSP',
        tahap1: ur.tahap1,
        tahap2: ur.tahap2,
        total: ur.jumlah,
        item_count: ur.items.length,
        items: ur.items.map((it: OfficialTahapanItem) => ({
            uraian: it.uraian,
            kode_rekening: it.kode_rekening,
            bulan: selectedMonth,
            jumlah: it.volume,
            satuan: it.satuan,
            harga_satuan: it.tarif,
            total: it.jumlah,
            variant_label: it.variant_label,
        })),
    };
}

export default function OfficialRkaBulananBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    onDrilldown,
    readOnly = false,
}: OfficialRkaBulananBlockProps) {
    const [viewMode, setViewMode] = useState<'table' | 'chart'>('table');
    const [search, setSearch] = useState('');
    const [showDetailItems, setShowDetailItems] = useState(true);
    const [collapsedProgs, setCollapsedProgs] = useState<Record<string, boolean>>({});

    const sourceVal = reportConfig?.source ?? 'inherit';
    const programVal = reportConfig?.programCode ?? data.program_code;
    const uraianVal = reportConfig?.uraianMode ?? data.uraian_mode;

    const currentMonthIdx = useMemo(
        () => Math.max(0, data.months.findIndex((m) => m.bulan === data.selected_month)),
        [data.months, data.selected_month],
    );

    const nonZeroMonths = useMemo(
        () => data.months.filter((m) => m.total > 0),
        [data.months],
    );

    const filteredPrograms = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.programs;
        return data.programs
            .map((prog) => {
                const subPrograms = prog.sub_programs
                    .map((sub) => {
                        const uraianPrograms = sub.uraian_programs
                            .map((ur) => {
                                const matchingItems = ur.items.filter(
                                    (it) =>
                                        it.uraian.toLowerCase().includes(q) ||
                                        it.kode_rekening.toLowerCase().includes(q) ||
                                        ur.uraian.toLowerCase().includes(q) ||
                                        ur.kode.toLowerCase().includes(q),
                                );
                                if (
                                    matchingItems.length === 0 &&
                                    !ur.uraian.toLowerCase().includes(q) &&
                                    !ur.kode.toLowerCase().includes(q)
                                ) {
                                    return null;
                                }
                                return { ...ur, items: matchingItems.length > 0 ? matchingItems : ur.items };
                            })
                            .filter(Boolean) as OfficialTahapanUraian[];

                        if (uraianPrograms.length === 0) return null;
                        return { ...sub, uraian_programs: uraianPrograms };
                    })
                    .filter(Boolean) as typeof prog.sub_programs;

                if (subPrograms.length === 0) return null;
                return { ...prog, sub_programs: subPrograms };
            })
            .filter(Boolean) as typeof data.programs;
    }, [data.programs, search]);

    const toggleProgram = (kode: string) => {
        setCollapsedProgs((prev) => ({ ...prev, [kode]: !prev[kode] }));
    };

    const handleSelectMonth = (bulan: string) => {
        if (readOnly || !onUpdateReportConfig) return;
        onUpdateReportConfig({ bulan, programCode: 'all' });
    };

    const handleStepMonth = (delta: number) => {
        if (data.months.length === 0) return;
        const nextIdx = (currentMonthIdx + delta + data.months.length) % data.months.length;
        handleSelectMonth(data.months[nextIdx].bulan);
    };

    const chartOptions: ApexOptions = useMemo(
        () => ({
            chart: {
                type: 'bar',
                toolbar: { show: false },
                background: 'transparent',
                fontFamily: 'inherit',
                events: {
                    dataPointSelection: (_event, _ctx, config) => {
                        const idx = config?.dataPointIndex;
                        if (typeof idx === 'number' && idx >= 0 && idx < data.months.length) {
                            const picked = data.months[idx].bulan;
                            if (!readOnly && onUpdateReportConfig) {
                                onUpdateReportConfig({ bulan: picked, programCode: 'all' });
                            }
                            setViewMode('table');
                        }
                    },
                },
            },
            theme: { mode: theme.chartMode },
            colors: data.months.map((m) =>
                m.bulan === data.selected_month
                    ? '#84cc16'
                    : m.tahap === 1
                      ? theme.palette[0]
                      : theme.palette[2],
            ),
            plotOptions: {
                bar: {
                    borderRadius: 6,
                    columnWidth: '60%',
                    distributed: true,
                },
            },
            legend: { show: false },
            dataLabels: { enabled: false },
            grid: { borderColor: theme.chartGridColor, strokeDashArray: 4 },
            xaxis: {
                categories: data.months.map((m) => m.short),
                labels: { style: { colors: theme.chartTextColor, fontSize: '11px', fontWeight: 600 } },
            },
            yaxis: {
                labels: {
                    style: { colors: theme.chartTextColor, fontSize: '10px' },
                    formatter: (v) => formatRupiah(v, true).replace('Rp ', ''),
                },
            },
            tooltip: {
                theme: theme.chartMode,
                y: { formatter: (v) => formatRupiah(v) },
            },
        }),
        [data.months, data.selected_month, onUpdateReportConfig, readOnly, theme],
    );

    const sourceLabel =
        data.rkas_source_used === 'perubahan' ? 'RKAS Perubahan' : 'RKAS Awal';

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            {/* Bar Kontrol Per-Slide (Varian, Sumber, Bulan, Program, Detail, Uraian, View Switcher) */}
            <div className={`flex flex-wrap items-center gap-2 rounded-2xl border px-3 py-2 print:hidden ${theme.cardBg}`}>
                {!readOnly && onUpdateReportConfig && (
                    <>
                        <div className="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-indigo-500">
                            <Filter className="h-3.5 w-3.5" />
                            <span>Bulanan:</span>
                        </div>

                        {/* Varian */}
                        <select
                            value={reportConfig?.variant ?? 'inherit'}
                            onChange={(e) =>
                                onUpdateReportConfig({
                                    variant: e.target.value as 'inherit' | CanvasVariantKey,
                                    programCode: 'all',
                                })
                            }
                            className={`h-7 rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                        >
                            <option value="inherit">Varian: Global</option>
                            <option value="reguler">BOSP Reguler</option>
                            <option value="kinerja">BOSP Kinerja</option>
                            <option value="silpa">SiLPA Reguler</option>
                            <option value="kinerja_silpa">SiLPA Kinerja</option>
                            <option value="bosda">BOS Daerah</option>
                            <option value="all">Gabungan 5 Varian</option>
                        </select>

                        {/* Sumber: Global / RKAS Awal / Perubahan */}
                        <div className={`inline-flex rounded-xl border p-0.5 text-[10.5px] font-bold ${theme.cardSubtleBg}`}>
                            {[
                                { key: 'inherit' as const, label: 'Global' },
                                { key: 'awal' as const, label: 'RKAS Awal' },
                                { key: 'perubahan' as const, label: 'Perubahan' },
                            ].map((opt) => (
                                <button
                                    key={opt.key}
                                    type="button"
                                    onClick={() => onUpdateReportConfig({ source: opt.key })}
                                    className={`rounded-lg px-2 py-1 transition ${
                                        sourceVal === opt.key ? theme.accentPill : theme.muted
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            ))}
                        </div>

                        {/* Pemilih Bulan Cepat (< Januari >) */}
                        <div className={`inline-flex items-center rounded-xl border p-0.5 ${theme.cardSubtleBg}`}>
                            <button
                                type="button"
                                onClick={() => handleStepMonth(-1)}
                                title="Bulan sebelumnya"
                                className={`flex h-6 w-6 items-center justify-center rounded-lg transition hover:bg-slate-500/10 ${theme.heading}`}
                            >
                                <ChevronLeft className="h-3.5 w-3.5" />
                            </button>
                            <select
                                value={data.selected_month}
                                onChange={(e) => handleSelectMonth(e.target.value)}
                                className={`h-6 border-0 bg-transparent py-0 pl-1.5 pr-6 text-[10.5px] font-extrabold leading-none focus:ring-0 ${theme.heading}`}
                            >
                                {data.months.map((m) => (
                                    <option key={m.bulan} value={m.bulan}>
                                        {m.bulan} ({m.total > 0 ? formatRupiah(m.total, true) : 'Rp 0'})
                                    </option>
                                ))}
                            </select>
                            <button
                                type="button"
                                onClick={() => handleStepMonth(1)}
                                title="Bulan berikutnya"
                                className={`flex h-6 w-6 items-center justify-center rounded-lg transition hover:bg-slate-500/10 ${theme.heading}`}
                            >
                                <ChevronRight className="h-3.5 w-3.5" />
                            </button>
                        </div>

                        {/* Filter Program */}
                        {data.program_options.length > 0 && (
                            <select
                                value={programVal}
                                onChange={(e) => onUpdateReportConfig({ programCode: e.target.value })}
                                className={`h-7 max-w-[210px] rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                            >
                                <option value="all">Semua Program ({data.program_options.length})</option>
                                {data.program_options.map((p) => (
                                    <option key={p.kode} value={p.kode}>
                                        {p.kode} — {p.uraian.slice(0, 38)}
                                    </option>
                                ))}
                            </select>
                        )}

                        {/* Toggle Detail Item / Ringkas */}
                        {viewMode === 'table' && (
                            <button
                                type="button"
                                onClick={() => setShowDetailItems((prev) => !prev)}
                                className={`h-7 rounded-xl border px-2.5 text-[10.5px] font-bold transition ${
                                    showDetailItems ? theme.badgeBg : `${theme.cardSubtleBg} ${theme.muted}`
                                }`}
                            >
                                {showDetailItems ? 'Detail Item' : 'Ringkas'}
                            </button>
                        )}

                        {/* Toggle Uraian SIKAS / ARKAS */}
                        {viewMode === 'table' && (
                            <button
                                type="button"
                                onClick={() =>
                                    onUpdateReportConfig({
                                        uraianMode: uraianVal === 'arkas' ? 'sikas' : 'arkas',
                                    })
                                }
                                className={`h-7 rounded-xl border px-2.5 text-[10.5px] font-bold transition ${
                                    uraianVal === 'arkas' ? theme.accentPill : `${theme.cardSubtleBg} ${theme.muted}`
                                }`}
                            >
                                {uraianVal === 'arkas' ? 'Uraian ARKAS' : 'Uraian SIKAS'}
                            </button>
                        )}
                    </>
                )}

                {viewMode === 'table' && (
                    <div className="relative w-full sm:w-40">
                        <Search className={`pointer-events-none absolute left-2.5 top-1/2 h-3 w-3 -translate-y-1/2 ${theme.muted}`} />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari kode / uraian..."
                            className={`h-7 w-full rounded-xl border pl-7 pr-2.5 text-[10.5px] font-medium focus:border-indigo-400 focus:ring-indigo-400 ${theme.cardSubtleBg} ${theme.heading}`}
                        />
                    </div>
                )}

                {/* View Switcher: Kertas Kerja (Default) | Grafik 12 Bulan */}
                <div className={`ml-auto inline-flex rounded-xl border p-0.5 text-[10.5px] font-bold ${theme.cardSubtleBg}`}>
                    <button
                        type="button"
                        onClick={() => setViewMode('table')}
                        className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 transition ${
                            viewMode === 'table' ? theme.accentPill : theme.muted
                        }`}
                    >
                        <Table2 className="h-3 w-3" />
                        Kertas Kerja
                    </button>
                    <button
                        type="button"
                        onClick={() => setViewMode('chart')}
                        className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 transition ${
                            viewMode === 'chart' ? theme.accentPill : theme.muted
                        }`}
                    >
                        <BarChart3 className="h-3 w-3" />
                        Grafik 12 Bulan
                    </button>
                </div>
            </div>

            {/* Strip KPI Eksekutif */}
            <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
                <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.primary}`}>
                    <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                        A. Penerimaan ({data.penerimaan.kode})
                    </div>
                    <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">
                        {formatRupiah(data.penerimaan.pagu_anggaran)}
                    </div>
                </div>
                <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.lime}`}>
                    <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                        B. Belanja {data.selected_month} ({data.month_kegiatan_count} Keg / {data.month_item_count} Item)
                    </div>
                    <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">
                        {formatRupiah(data.month_total)}
                    </div>
                </div>
                <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.mint}`}>
                    <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                        Total Tahunan (T1 + T2)
                    </div>
                    <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">
                        {formatRupiah(data.summary.total_tahunan)}
                    </div>
                </div>
                <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.amber}`}>
                    <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                        Bulan Puncak ({data.summary.bulan_tertinggi})
                    </div>
                    <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">
                        {formatRupiah(data.summary.nilai_tertinggi)}
                    </div>
                </div>
            </div>

            {viewMode === 'table' ? (
                <div className={`flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl ${theme.cardBg}`}>
                    {/* Header Resmi Kertas Kerja Per Bulan */}
                    <div className={`flex flex-wrap items-center justify-between gap-2 border-b px-3.5 py-2 ${theme.tableHead} ${theme.divider}`}>
                        <div className="flex flex-wrap items-center gap-2 text-[11px] font-extrabold">
                            <FileSpreadsheet className="h-3.5 w-3.5 text-indigo-500" />
                            <span>RENCANA KERTAS KERJA PER BULAN {data.selected_month.toUpperCase()}</span>
                            <span className={`rounded-full px-2 py-0.5 text-[9.5px] font-bold ${theme.badgeBg}`}>
                                {sourceLabel} • {data.penerimaan.sumber_dana}
                            </span>
                        </div>
                        <div className="flex items-center gap-2 text-[10px] font-bold opacity-80">
                            <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-orange-400/70" /> Program</span>
                            <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-emerald-400/70" /> Sub</span>
                            <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-teal-400/70" /> Kegiatan</span>
                        </div>
                    </div>

                    {/* Baris A. Penerimaan (Selaras TabRkaBulanan.tsx) */}
                    <div className={`flex flex-wrap items-center justify-between gap-2 border-b px-3.5 py-1.5 text-[11px] ${theme.cardSubtleBg} ${theme.divider}`}>
                        <div className="flex items-center gap-2">
                            <span className={`font-extrabold ${theme.heading}`}>A. PENERIMAAN</span>
                            <span className={`rounded px-1.5 py-0.5 font-mono text-[10px] font-bold ${theme.badgeBg}`}>
                                {data.penerimaan.kode}
                            </span>
                            <span className={`font-semibold ${theme.text}`}>{data.penerimaan.sumber_dana}</span>
                        </div>
                        <div className={`sikas-num font-extrabold ${theme.heading}`}>
                            {formatRupiah(data.penerimaan.pagu_anggaran)}
                        </div>
                    </div>

                    {/* Tabel B. Belanja (8 Kolom Persis TabRkaBulanan.tsx) */}
                    <div className="sikas-scroll min-h-0 flex-1 overflow-auto">
                        <table className="sikas-report-table text-[11px]">
                            <thead className={theme.tableHead}>
                                <tr>
                                    <th rowSpan={2} className="w-10 text-center">No</th>
                                    <th rowSpan={2} className="w-28 text-center">Kode Rekening</th>
                                    <th rowSpan={2} className="w-20 text-center">Kode Program</th>
                                    <th rowSpan={2} className="min-w-[240px] text-left">Uraian</th>
                                    <th colSpan={3} className="text-center">Rincian Perhitungan</th>
                                    <th rowSpan={2} className="w-28 text-right">Jumlah</th>
                                </tr>
                                <tr>
                                    <th className="w-16 text-center">Volume</th>
                                    <th className="w-20 text-center">Satuan</th>
                                    <th className="w-24 text-right">Tarif Harga</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr className={`font-extrabold ${theme.cardSubtleBg} ${theme.heading}`}>
                                    <td className="text-center">B</td>
                                    <td colSpan={6} className="px-2 py-1.5 uppercase tracking-wider">
                                        Belanja — Bulan {data.selected_month}
                                    </td>
                                    <td className="sikas-num text-right">{fmtNum(data.month_total)}</td>
                                </tr>

                                {filteredPrograms.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="px-4 py-10 text-center">
                                            <div className={`text-xs font-extrabold ${theme.heading}`}>
                                                {search.trim()
                                                    ? `Tidak ada uraian yang cocok dengan "${search.trim()}" pada bulan ${data.selected_month}.`
                                                    : `Tidak ada rencana belanja pada bulan ${data.selected_month}.`}
                                            </div>
                                            {!search.trim() && nonZeroMonths.length > 0 && !readOnly && onUpdateReportConfig && (
                                                <div className="mt-3 flex flex-wrap items-center justify-center gap-1.5 print:hidden">
                                                    <span className={`text-[10.5px] font-semibold ${theme.muted}`}>
                                                        Pilih bulan berisi data:
                                                    </span>
                                                    {nonZeroMonths.map((m) => (
                                                        <button
                                                            key={m.bulan}
                                                            type="button"
                                                            onClick={() => handleSelectMonth(m.bulan)}
                                                            className={`rounded-full px-2.5 py-1 text-[10px] font-bold transition hover:brightness-95 ${theme.badgeBg}`}
                                                        >
                                                            {m.bulan} ({formatRupiah(m.total, true)})
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ) : (
                                    filteredPrograms.map((prog, pIdx) => {
                                        const isCollapsed = Boolean(collapsedProgs[prog.kode]) && !search.trim();
                                        return (
                                            <Fragment key={`prog-${prog.kode}`}>
                                                {/* Level 1: Program */}
                                                <tr
                                                    onClick={() => toggleProgram(prog.kode)}
                                                    className={`sikas-report-row-program cursor-pointer font-extrabold ${theme.heading}`}
                                                >
                                                    <td className="text-center">{pIdx + 1}</td>
                                                    <td />
                                                    <td className="text-center font-mono text-[10.5px]">{prog.kode}</td>
                                                    <td>
                                                        <div className="flex items-center gap-1.5">
                                                            {isCollapsed ? (
                                                                <ChevronRight className="h-3.5 w-3.5 shrink-0" />
                                                            ) : (
                                                                <ChevronDown className="h-3.5 w-3.5 shrink-0" />
                                                            )}
                                                            <span>{prog.uraian}</span>
                                                        </div>
                                                    </td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="sikas-num text-right">{fmtNum(prog.jumlah)}</td>
                                                </tr>

                                                {!isCollapsed &&
                                                    prog.sub_programs.map((sub, sIdx) => (
                                                        <Fragment key={`sub-${sub.kode}`}>
                                                            {/* Level 2: Sub-Program */}
                                                            <tr className={`sikas-report-row-sub font-bold ${theme.heading}`}>
                                                                <td className="text-center text-[10.5px]">
                                                                    {pIdx + 1}.{sIdx + 1}
                                                                </td>
                                                                <td />
                                                                <td className="text-center font-mono text-[10px]">{sub.kode}</td>
                                                                <td className="pl-3">{sub.uraian}</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="sikas-num text-right">{fmtNum(sub.jumlah)}</td>
                                                            </tr>

                                                            {sub.uraian_programs.map((ur, uIdx) => (
                                                                <Fragment key={`ur-${ur.kode}`}>
                                                                    {/* Level 3: Kegiatan / Uraian Program */}
                                                                    <tr
                                                                        onClick={() =>
                                                                            onDrilldown?.({
                                                                                type: 'rka_activity',
                                                                                title: ur.uraian,
                                                                                kode: ur.kode,
                                                                                kegiatan: toDrilldownKegiatan(
                                                                                    ur,
                                                                                    prog.uraian,
                                                                                    sub.uraian,
                                                                                    data.selected_month,
                                                                                ),
                                                                            })
                                                                        }
                                                                        className={`sikas-report-row-uraian cursor-pointer font-semibold transition hover:brightness-95 ${theme.text}`}
                                                                    >
                                                                        <td className="text-center text-[10px]">
                                                                            {pIdx + 1}.{sIdx + 1}.{uIdx + 1}
                                                                        </td>
                                                                        <td />
                                                                        <td className="text-center font-mono text-[10px]">{ur.kode}</td>
                                                                        <td className="pl-5">
                                                                            <div className="flex items-center justify-between gap-2">
                                                                                <span>{ur.uraian}</span>
                                                                                {!readOnly && onDrilldown && (
                                                                                    <span className={`hidden shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[9.5px] font-bold sm:inline-flex print:hidden ${theme.badgeBg}`}>
                                                                                        <Eye className="h-2.5 w-2.5" /> {ur.items.length}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="sikas-num text-right">{fmtNum(ur.jumlah)}</td>
                                                                    </tr>

                                                                    {/* Level 4: Item Belanja */}
                                                                    {showDetailItems &&
                                                                        ur.items.map((it, iIdx) => (
                                                                            <tr key={`it-${ur.kode}-${iIdx}`} className={theme.tableRowHover}>
                                                                                <td className={`text-center text-[10px] ${theme.muted}`}>{iIdx + 1}</td>
                                                                                <td className={`text-center font-mono text-[10px] ${theme.muted}`}>{it.kode_rekening}</td>
                                                                                <td className={`text-center font-mono text-[9.5px] ${theme.muted}`}>{it.kode_kegiatan}</td>
                                                                                <td className={`pl-7 ${theme.text}`}>{it.uraian}</td>
                                                                                <td className={`sikas-num text-center ${theme.text}`}>{fmtVol(it.volume)}</td>
                                                                                <td className={`text-center text-[10px] ${theme.muted}`}>{it.satuan}</td>
                                                                                <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.tarif)}</td>
                                                                                <td className={`sikas-num text-right font-semibold ${theme.heading}`}>{fmtNum(it.jumlah)}</td>
                                                                            </tr>
                                                                        ))}
                                                                </Fragment>
                                                            ))}
                                                        </Fragment>
                                                    ))}
                                            </Fragment>
                                        );
                                    })
                                )}
                            </tbody>
                            <tfoot>
                                <tr className={`font-extrabold ${theme.tableHead}`}>
                                    <td colSpan={7} className="px-3.5 py-2.5 text-right uppercase tracking-wider">
                                        Jumlah Belanja Bulan {data.selected_month.toUpperCase()}
                                    </td>
                                    <td className="sikas-num text-right">{fmtNum(data.month_total)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            ) : (
                <div className={`flex min-h-[240px] flex-1 flex-col rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div className={`text-xs font-extrabold ${theme.heading}`}>
                                Distribusi Rencana Belanja Jan–Des ({sourceLabel})
                            </div>
                            <div className={`text-[10.5px] ${theme.muted}`}>
                                Klik batang bulan untuk langsung membuka Kertas Kerja bulan tersebut.
                            </div>
                        </div>
                        <div className={`flex items-center gap-3 text-[10.5px] font-bold ${theme.muted}`}>
                            <span className="inline-flex items-center gap-1">
                                <span className="h-2.5 w-2.5 rounded-sm bg-lime-500" /> Aktif ({data.selected_month})
                            </span>
                            <span>T1: {formatRupiah(data.summary.total_tahap1, true)}</span>
                            <span>T2: {formatRupiah(data.summary.total_tahap2, true)}</span>
                            <span>Rata-rata: {formatRupiah(data.summary.rata_rata_bulanan, true)}</span>
                        </div>
                    </div>
                    <div className="min-h-[200px] flex-1">
                        <Chart
                            options={chartOptions}
                            series={[{ name: 'Rencana Belanja', data: data.months.map((m) => m.total) }]}
                            type="bar"
                            height="100%"
                        />
                    </div>
                </div>
            )}
        </div>
    );
}
