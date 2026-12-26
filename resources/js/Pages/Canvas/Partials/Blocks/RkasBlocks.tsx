import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import {
    AlertCircle,
    ArrowDownRight,
    ArrowUpRight,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Eye,
    Minus,
    Search,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { formatPercent, formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    AlurKasData,
    CanvasDrilldownPayload,
    DetailPembayaranData,
    GrafikAnggaranData,
    LembarKerja221Data,
    RkaRekapData,
    RkaRincianData,
    RkaTahapanData,
    RkaTahapanV1Data,
    RkaTahapanV2Data,
} from '../../types';

// ─── 1. RKA Tahapan ─────────────────────────────────────────────

export function RkaTahapanBlock({
    data,
    theme,
    onDrilldown,
}: {
    data: RkaTahapanData;
    theme: CanvasThemeConfig;
    onDrilldown?: (payload: CanvasDrilldownPayload) => void;
}) {
    const [search, setSearch] = useState('');
    const [expanded, setExpanded] = useState<Record<string, boolean>>(() => {
        const initial: Record<string, boolean> = {};
        data.programs.slice(0, 3).forEach((p) => {
            initial[p.kode_program] = true;
        });
        return initial;
    });

    const filteredPrograms = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.programs;
        return data.programs
            .map((p) => ({
                ...p,
                kegiatans: p.kegiatans.filter(
                    (k) =>
                        k.kode.toLowerCase().includes(q) ||
                        k.uraian.toLowerCase().includes(q) ||
                        p.nama_program.toLowerCase().includes(q),
                ),
            }))
            .filter((p) => p.kegiatans.length > 0);
    }, [data.programs, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div className="grid flex-1 grid-cols-3 gap-2">
                    <div className={`rounded-xl border px-3 py-2 ${theme.kpiAccent.primary}`}>
                        <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">Tahap 1</div>
                        <div className="sikas-num text-sm font-extrabold sm:text-base">
                            {formatRupiah(data.summary.total_tahap1, true)}
                        </div>
                    </div>
                    <div className={`rounded-xl border px-3 py-2 ${theme.kpiAccent.mint}`}>
                        <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">Tahap 2</div>
                        <div className="sikas-num text-sm font-extrabold sm:text-base">
                            {formatRupiah(data.summary.total_tahap2, true)}
                        </div>
                    </div>
                    <div className={`rounded-xl border px-3 py-2 ${theme.kpiAccent.lime}`}>
                        <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">
                            Total ({data.summary.kegiatan_count} Keg)
                        </div>
                        <div className="sikas-num text-sm font-extrabold sm:text-base">
                            {formatRupiah(data.summary.total_all)}
                        </div>
                    </div>
                </div>
                <div className="relative w-full sm:w-56 print:hidden">
                    <Search className={`pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 ${theme.muted}`} />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari kegiatan / kode..."
                        className={`w-full rounded-xl border py-2 pl-8 pr-3 text-xs font-medium focus:border-indigo-400 focus:ring-indigo-400 ${theme.cardBg} ${theme.heading}`}
                    />
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="w-full text-left text-xs">
                    <thead className={`sticky top-0 z-20 text-[10px] font-bold uppercase tracking-wider ${theme.tableHead}`}>
                        <tr>
                            <th className="px-3.5 py-2.5">Program / Kegiatan</th>
                            <th className="px-3 py-2.5 text-right">Tahap 1</th>
                            <th className="px-3 py-2.5 text-right">Tahap 2</th>
                            <th className="px-3.5 py-2.5 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody className={`divide-y ${theme.divider}`}>
                        {filteredPrograms.map((prog) => {
                            const isOpen = search.trim() !== '' || Boolean(expanded[prog.kode_program]);
                            return (
                                <ProgramGroupRows
                                    key={prog.kode_program}
                                    prog={prog}
                                    isOpen={isOpen}
                                    theme={theme}
                                    onToggle={() =>
                                        setExpanded((prev) => ({
                                            ...prev,
                                            [prog.kode_program]: !prev[prog.kode_program],
                                        }))
                                    }
                                    onDrilldown={onDrilldown}
                                />
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function ProgramGroupRows({
    prog,
    isOpen,
    theme,
    onToggle,
    onDrilldown,
}: {
    prog: RkaTahapanData['programs'][number];
    isOpen: boolean;
    theme: CanvasThemeConfig;
    onToggle: () => void;
    onDrilldown?: (payload: CanvasDrilldownPayload) => void;
}) {
    return (
        <>
            <tr
                onClick={onToggle}
                className={`cursor-pointer font-bold transition ${theme.cardSubtleBg} ${theme.tableRowHover}`}
            >
                <td className={`px-3.5 py-2.5 ${theme.heading}`}>
                    <div className="flex items-center gap-2">
                        {isOpen ? <ChevronDown className="h-3.5 w-3.5 shrink-0" /> : <ChevronRight className="h-3.5 w-3.5 shrink-0" />}
                        <span className={`rounded-md px-1.5 py-0.5 font-mono text-[10px] ${theme.badgeBg}`}>
                            {prog.kode_program}
                        </span>
                        <span className="truncate">{prog.nama_program}</span>
                        <span className={`text-[10px] font-semibold ${theme.muted}`}>({prog.kegiatan_count})</span>
                    </div>
                </td>
                <td className={`sikas-num px-3 py-2.5 text-right ${theme.text}`}>{formatRupiah(prog.tahap1)}</td>
                <td className={`sikas-num px-3 py-2.5 text-right ${theme.text}`}>{formatRupiah(prog.tahap2)}</td>
                <td className={`sikas-num px-3.5 py-2.5 text-right ${theme.heading}`}>{formatRupiah(prog.total)}</td>
            </tr>
            {isOpen &&
                prog.kegiatans.map((k) => (
                    <tr
                        key={k.key}
                        onClick={() =>
                            onDrilldown?.({
                                type: 'rka_activity',
                                title: k.uraian,
                                kode: k.kode,
                                kegiatan: k,
                            })
                        }
                        className={`cursor-pointer transition ${theme.tableRowHover}`}
                    >
                        <td className={`py-2 pl-9 pr-3 ${theme.text}`}>
                            <div className="flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <span className={`mr-1.5 font-mono text-[10px] font-bold ${theme.muted}`}>{k.kode}</span>
                                    <span className="font-medium">{k.uraian}</span>
                                </div>
                                {onDrilldown && (
                                    <span className={`hidden shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold sm:inline-flex ${theme.badgeBg} print:hidden`}>
                                        <Eye className="h-3 w-3" /> {k.item_count} item
                                    </span>
                                )}
                            </div>
                        </td>
                        <td className={`sikas-num px-3 py-2 text-right ${theme.muted}`}>{formatRupiah(k.tahap1)}</td>
                        <td className={`sikas-num px-3 py-2 text-right ${theme.muted}`}>{formatRupiah(k.tahap2)}</td>
                        <td className={`sikas-num px-3.5 py-2 text-right font-bold ${theme.heading}`}>{formatRupiah(k.total)}</td>
                    </tr>
                ))}
        </>
    );
}

// ─── 2. RKA Tahapan v.1 (SNP) ───────────────────────────────────

export function RkaTahapanV1Block({
    data,
    theme,
    compact = false,
}: {
    data: RkaTahapanV1Data;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const options: ApexOptions = {
        chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: theme.palette,
        labels: data.rows.map((r) => `SNP ${r.kode_snp}`),
        legend: {
            position: 'bottom',
            fontSize: '10px',
            labels: { colors: theme.chartTextColor },
        },
        dataLabels: { enabled: true, style: { fontSize: '10px' } },
        plotOptions: {
            pie: {
                donut: {
                    size: '62%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'Total',
                            color: theme.chartTextColor,
                            formatter: () => formatRupiah(data.summary.total_all, true),
                        },
                    },
                },
            },
        },
        tooltip: {
            theme: theme.chartMode,
            y: { formatter: (val) => formatRupiah(val) },
        },
    };

    return (
        <div className={`grid h-full min-h-0 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
            <div className={`flex flex-col rounded-2xl p-3.5 ${theme.cardBg} ${compact ? 'min-h-[180px]' : 'lg:col-span-5'}`}>
                <div className={`text-xs font-bold ${theme.heading}`}>Proporsi per Standar (SNP)</div>
                <div className="min-h-[200px] flex-1">
                    <Chart options={options} series={data.rows.map((r) => r.total)} type="donut" height="100%" />
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                <table className="w-full text-left text-xs">
                    <thead className={`sticky top-0 z-20 text-[10px] font-bold uppercase tracking-wider ${theme.tableHead}`}>
                        <tr>
                            <th className="px-3.5 py-2.5">Standar Nasional</th>
                            <th className="px-2.5 py-2.5 text-right">Tahap 1</th>
                            <th className="px-2.5 py-2.5 text-right">Tahap 2</th>
                            <th className="px-2.5 py-2.5 text-right">Total</th>
                            <th className="px-3.5 py-2.5 text-right">%</th>
                        </tr>
                    </thead>
                    <tbody className={`divide-y ${theme.divider}`}>
                        {data.rows.map((r) => (
                            <tr key={r.kode_snp} className={theme.tableRowHover}>
                                <td className={`px-3.5 py-2.5 font-medium ${theme.heading}`}>
                                    <span className={`mr-1.5 rounded px-1.5 py-0.5 font-mono text-[10px] font-bold ${theme.badgeBg}`}>
                                        {r.kode_snp}
                                    </span>
                                    {r.nama_snp}
                                </td>
                                <td className={`sikas-num px-2.5 py-2.5 text-right ${theme.muted}`}>{formatRupiah(r.tahap1, true)}</td>
                                <td className={`sikas-num px-2.5 py-2.5 text-right ${theme.muted}`}>{formatRupiah(r.tahap2, true)}</td>
                                <td className={`sikas-num px-2.5 py-2.5 text-right font-bold ${theme.heading}`}>{formatRupiah(r.total)}</td>
                                <td className={`sikas-num px-3.5 py-2.5 text-right font-bold ${theme.text}`}>{formatPercent(r.persentase)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 3. RKA Tahapan v.2 (Perubahan) ─────────────────────────────

export function RkaTahapanV2Block({
    data,
    theme,
}: {
    data: RkaTahapanV2Data;
    theme: CanvasThemeConfig;
}) {
    const selisihPositif = data.summary.selisih >= 0;

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">Total RKAS Murni</div>
                    <div className="sikas-num mt-1 text-lg font-extrabold">{formatRupiah(data.summary.total_murni)}</div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">Total RKAS Perubahan</div>
                    <div className="sikas-num mt-1 text-lg font-extrabold">{formatRupiah(data.summary.total_perubahan)}</div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${selisihPositif ? theme.kpiAccent.mint : theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-75">
                        Selisih ({data.summary.naik_count}↑ {data.summary.turun_count}↓ {data.summary.baru_count}+)
                    </div>
                    <div className="sikas-num mt-1 flex items-center gap-1.5 text-lg font-extrabold">
                        {selisihPositif ? <ArrowUpRight className="h-4 w-4" /> : <ArrowDownRight className="h-4 w-4" />}
                        {formatRupiah(data.summary.selisih)} ({formatPercent(data.summary.persen_selisih)})
                    </div>
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="w-full text-left text-xs">
                    <thead className={`sticky top-0 z-20 text-[10px] font-bold uppercase tracking-wider ${theme.tableHead}`}>
                        <tr>
                            <th className="px-3.5 py-2.5">Kegiatan</th>
                            <th className="px-3 py-2.5 text-right">Murni</th>
                            <th className="px-3 py-2.5 text-right">Perubahan</th>
                            <th className="px-3 py-2.5 text-right">Selisih</th>
                            <th className="px-3.5 py-2.5 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody className={`divide-y ${theme.divider}`}>
                        {data.rows.map((r) => {
                            const badgeStyle =
                                r.status === 'naik' || r.status === 'baru'
                                    ? 'bg-emerald-500/15 text-emerald-600'
                                    : r.status === 'turun' || r.status === 'dihapus'
                                      ? 'bg-rose-500/15 text-rose-600'
                                      : 'bg-slate-500/15 text-slate-500';
                            return (
                                <tr key={r.key} className={theme.tableRowHover}>
                                    <td className={`px-3.5 py-2 font-medium ${theme.heading}`}>
                                        <span className={`mr-1.5 font-mono text-[10px] ${theme.muted}`}>{r.kode}</span>
                                        {r.uraian}
                                    </td>
                                    <td className={`sikas-num px-3 py-2 text-right ${theme.muted}`}>{formatRupiah(r.murni)}</td>
                                    <td className={`sikas-num px-3 py-2 text-right font-semibold ${theme.text}`}>{formatRupiah(r.perubahan)}</td>
                                    <td className={`sikas-num px-3 py-2 text-right font-bold ${r.selisih > 0 ? 'text-emerald-600' : r.selisih < 0 ? 'text-rose-600' : theme.muted}`}>
                                        {r.selisih > 0 ? '+' : ''}
                                        {formatRupiah(r.selisih)}
                                    </td>
                                    <td className="px-3.5 py-2 text-center">
                                        <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${badgeStyle}`}>
                                            {r.status === 'tetap' && <Minus className="h-2.5 w-2.5" />}
                                            {r.status}
                                        </span>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 4. RKA Rekap ───────────────────────────────────────────────

export function RkaRekapBlock({
    data,
    theme,
    compact = false,
}: {
    data: RkaRekapData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const donutOptions: ApexOptions = {
        chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[0], theme.palette[2], theme.palette[3]],
        labels: ['Belanja Pegawai', 'Barang & Jasa', 'Belanja Modal'],
        legend: { position: 'bottom', labels: { colors: theme.chartTextColor }, fontSize: '11px' },
        tooltip: { theme: theme.chartMode, y: { formatter: (val) => formatRupiah(val) } },
        plotOptions: {
            pie: {
                donut: {
                    size: '62%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'Belanja',
                            color: theme.chartTextColor,
                            formatter: () => formatRupiah(data.summary.total_belanja, true),
                        },
                    },
                },
            },
        },
    };

    const series = [
        data.summary.belanja_pegawai,
        data.summary.belanja_barang_jasa,
        data.summary.belanja_modal,
    ];

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Operasi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_operasi, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Pegawai</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_pegawai, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Modal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_modal, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${data.summary.defisit >= 0 ? theme.kpiAccent.lime : theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Surplus / Defisit</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.defisit, compact)}</div>
                </div>
            </div>

            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`flex flex-col gap-3 ${compact ? 'min-h-[180px]' : 'lg:col-span-5'}`}>
                    <div className={`flex flex-1 flex-col rounded-2xl p-3.5 ${theme.cardBg}`}>
                        <div className={`text-xs font-bold ${theme.heading}`}>Komposisi Belanja</div>
                        <div className="min-h-[175px] flex-1">
                            <Chart options={donutOptions} series={series} type="donut" height="100%" />
                        </div>
                    </div>
                    {data.per_tahap && data.per_tahap.length > 0 && (
                        <div className={`overflow-hidden rounded-2xl ${theme.cardBg}`}>
                            <div className={`border-b px-3.5 py-2 text-[10.5px] font-extrabold uppercase tracking-wider ${theme.tableHead} ${theme.divider}`}>
                                Ringkasan Per Tahap
                            </div>
                            <table className="w-full text-left text-[11px]">
                                <thead className={`text-[9.5px] font-bold uppercase ${theme.muted}`}>
                                    <tr className={`border-b ${theme.divider}`}>
                                        <th className="px-3 py-1.5">Uraian</th>
                                        <th className="px-2 py-1.5 text-right">T1</th>
                                        <th className="px-2 py-1.5 text-right">T2</th>
                                        <th className="px-3 py-1.5 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody className={`divide-y ${theme.divider}`}>
                                    {data.per_tahap.map((pt) => (
                                        <tr key={pt.no} className={theme.tableRowHover}>
                                            <td className={`px-3 py-1.5 font-bold ${theme.heading}`}>{pt.uraian}</td>
                                            <td className={`sikas-num px-2 py-1.5 text-right ${theme.muted}`}>{formatRupiah(pt.tahap1, true)}</td>
                                            <td className={`sikas-num px-2 py-1.5 text-right ${theme.muted}`}>{formatRupiah(pt.tahap2, true)}</td>
                                            <td className={`sikas-num px-3 py-1.5 text-right font-extrabold ${theme.heading}`}>{formatRupiah(pt.total, true)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
                <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                    <table className="w-full text-left text-xs">
                        <thead className={`sticky top-0 z-20 text-[10px] font-bold uppercase tracking-wider ${theme.tableHead}`}>
                            <tr>
                                <th className="px-3.5 py-2.5">Kode</th>
                                <th className="px-3 py-2.5">Uraian Rekap</th>
                                <th className="px-3.5 py-2.5 text-right">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody className={`divide-y ${theme.divider}`}>
                            {data.rows.map((r, idx) => {
                                const isBold =
                                    r.kode_rekening === '' ||
                                    r.kode_rekening === '5' ||
                                    r.kode_rekening === '5.1' ||
                                    r.kode_rekening === '5.2';
                                return (
                                    <tr key={idx} className={`${isBold ? theme.cardSubtleBg + ' font-extrabold' : ''} ${theme.tableRowHover}`}>
                                        <td className={`px-3.5 py-2 font-mono text-[11px] ${theme.muted}`}>{r.kode_rekening || '-'}</td>
                                        <td className={`px-3 py-2 ${isBold ? theme.heading : theme.text}`}>{r.uraian}</td>
                                        <td className={`sikas-num px-3.5 py-2 text-right ${isBold ? theme.heading : theme.text}`}>
                                            {formatRupiah(r.jumlah)}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

// ─── 5. Grafik Analisis Anggaran ────────────────────────────────

export function GrafikAnggaranBlock({
    data,
    theme,
    compact = false,
}: {
    data: GrafikAnggaranData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const [mode, setMode] = useState<'snp' | 'top' | 'jenis'>('snp');

    const rows =
        mode === 'snp'
            ? data.by_snp.map((x) => ({ label: x.label, sub: x.full_label, total: x.total, pct: x.persentase }))
            : mode === 'top'
              ? data.top_kegiatan.map((x) => ({ label: x.label.slice(0, 26), sub: `${x.kode} • ${x.label}`, total: x.total, pct: x.persentase }))
              : data.by_jenis_belanja.map((x) => ({ label: x.label, sub: x.label, total: x.total, pct: x.persentase }));

    const options: ApexOptions = {
        chart: { type: 'bar', toolbar: { show: false }, background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: theme.palette,
        plotOptions: {
            bar: {
                horizontal: mode === 'top',
                borderRadius: 6,
                distributed: true,
                columnWidth: '58%',
            },
        },
        legend: { show: false },
        dataLabels: { enabled: false },
        grid: { borderColor: theme.chartGridColor, strokeDashArray: 4 },
        xaxis: {
            categories: rows.map((r) => r.label),
            labels: { style: { colors: theme.chartTextColor, fontSize: '10px', fontWeight: 600 } },
        },
        yaxis: {
            labels: {
                style: { colors: theme.chartTextColor, fontSize: '10px' },
                formatter: (v) => (mode === 'top' ? String(v) : formatRupiah(Number(v), true).replace('Rp ', '')),
            },
        },
        tooltip: { theme: theme.chartMode, y: { formatter: (v) => formatRupiah(v) } },
    };

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className={`inline-flex rounded-xl border p-1 ${theme.cardSubtleBg}`}>
                    {[
                        { key: 'snp' as const, label: 'Per SNP' },
                        { key: 'top' as const, label: 'Top 10 Kegiatan' },
                        { key: 'jenis' as const, label: 'Jenis Belanja' },
                    ].map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => setMode(tab.key)}
                            className={`rounded-lg px-3 py-1 text-[11px] font-bold transition ${
                                mode === tab.key ? theme.accentPill : theme.muted
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>
                <span className={`sikas-num text-xs font-bold ${theme.muted}`}>
                    Total: {formatRupiah(data.total_all)}
                </span>
            </div>

            {data.compliance && (
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    {[
                        { label: 'Penyediaan Buku', item: data.compliance.buku },
                        { label: 'Pembayaran Honor', item: data.compliance.honor },
                        { label: 'Pemeliharaan Sarpras', item: data.compliance.pemeliharaan },
                    ].map((c) => (
                        <div
                            key={c.label}
                            className={`flex items-center justify-between gap-2 rounded-2xl border px-3.5 py-2.5 ${
                                c.item.valid ? theme.kpiAccent.mint : theme.kpiAccent.rose
                            }`}
                        >
                            <div className="min-w-0">
                                <div className="text-[10px] font-bold uppercase tracking-wider opacity-80">{c.label}</div>
                                <div className="sikas-num mt-0.5 text-sm font-extrabold">
                                    {formatPercent(c.item.percentage)}{' '}
                                    <span className="text-[10.5px] font-semibold opacity-80">
                                        ({formatRupiah(c.item.value, true)})
                                    </span>
                                </div>
                                <div className="text-[10px] opacity-75">Target Juknis: {c.item.target_label}</div>
                            </div>
                            {c.item.valid ? (
                                <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-500" />
                            ) : (
                                <AlertCircle className="h-5 w-5 shrink-0 text-rose-500" />
                            )}
                        </div>
                    ))}
                </div>
            )}

            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`min-h-[210px] rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-8'}`}>
                    <Chart options={options} series={[{ name: 'Anggaran', data: rows.map((r) => r.total) }]} type="bar" height="100%" />
                </div>
                <div className={`sikas-scroll min-h-0 space-y-2 overflow-auto rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-4'}`}>
                    <div className={`text-xs font-bold ${theme.heading}`}>Kontributor Terbesar</div>
                    {rows.slice(0, 6).map((r, i) => (
                        <div key={i} className={`rounded-xl border p-2.5 ${theme.cardSubtleBg}`}>
                            <div className="flex items-start justify-between gap-2">
                                <span className={`line-clamp-1 text-[11px] font-bold ${theme.heading}`}>{r.sub}</span>
                                <span className={`sikas-num shrink-0 text-[10px] font-extrabold ${theme.muted}`}>{formatPercent(r.pct)}</span>
                            </div>
                            <div className={`sikas-num mt-0.5 text-xs font-extrabold ${theme.text}`}>{formatRupiah(r.total)}</div>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

// ─── 7. Alur Kas (Cashflow) ─────────────────────────────────────

export function AlurKasBlock({
    data,
    theme,
    compact = false,
}: {
    data: AlurKasData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const options: ApexOptions = {
        chart: { type: 'line', toolbar: { show: false }, background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[2], theme.palette[4], theme.palette[0]],
        stroke: { width: [0, 0, 3], curve: 'smooth' },
        plotOptions: { bar: { columnWidth: '52%', borderRadius: 4 } },
        grid: { borderColor: theme.chartGridColor, strokeDashArray: 4 },
        xaxis: {
            categories: data.points.map((p) => p.short),
            labels: { style: { colors: theme.chartTextColor, fontSize: '11px', fontWeight: 600 } },
        },
        yaxis: {
            labels: {
                style: { colors: theme.chartTextColor, fontSize: '10px' },
                formatter: (v) => formatRupiah(v, true).replace('Rp ', ''),
            },
        },
        tooltip: { theme: theme.chartMode, y: { formatter: (v) => formatRupiah(v) } },
        legend: { position: 'top', horizontalAlign: 'right', labels: { colors: theme.chartTextColor } },
    };

    const series = [
        { name: 'Kas Masuk', type: 'column', data: data.points.map((p) => p.masuk) },
        { name: 'Rencana Keluar', type: 'column', data: data.points.map((p) => p.keluar) },
        { name: 'Saldo Kumulatif', type: 'line', data: data.points.map((p) => p.saldo_kumulatif) },
    ];

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Awal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_awal, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Masuk</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_masuk, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Rencana Keluar</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_keluar, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${data.summary.saldo_akhir_proyeksi >= 0 ? theme.kpiAccent.lime : theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Akhir Proyeksi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_akhir_proyeksi, compact)}</div>
                </div>
            </div>
            <div className={`min-h-[220px] flex-1 rounded-2xl p-4 ${theme.cardBg}`}>
                <Chart options={options} series={series} type="line" height="100%" />
            </div>
        </div>
    );
}

// ─── 8. Detail Pembayaran ───────────────────────────────────────

export function DetailPembayaranBlock({
    data,
    theme,
    privacyMode,
    onDrilldown,
}: {
    data: DetailPembayaranData;
    theme: CanvasThemeConfig;
    privacyMode: boolean;
    onDrilldown?: (payload: CanvasDrilldownPayload) => void;
}) {
    const blurCls = privacyMode ? 'blur-[5px] transition hover:blur-0' : '';

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Bruto</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_penghasilan)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Potongan Pajak</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_pajak)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Netto</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_diterima)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Jumlah Penerima</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">
                        {data.summary.assigned_recipient_count} / {data.summary.recipient_count}
                    </div>
                </div>
            </div>

            {data.banks.length > 0 && (
                <div className="flex flex-wrap items-center gap-2">
                    {data.banks.slice(0, 6).map((b) => (
                        <span key={b.bank} className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold ${theme.badgeBg}`}>
                            <span>{b.bank}</span>
                            <span className="sikas-num opacity-80">• {b.count} org • {formatRupiah(b.total, true)}</span>
                        </span>
                    ))}
                </div>
            )}

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="w-full text-left text-xs">
                    <thead className={`sticky top-0 z-20 text-[10px] font-bold uppercase tracking-wider ${theme.tableHead}`}>
                        <tr>
                            <th className="px-3.5 py-2.5">Penerima</th>
                            <th className="px-3 py-2.5">Bank / Rekening</th>
                            <th className="px-3 py-2.5 text-right">Bruto</th>
                            <th className="px-3 py-2.5 text-right">Pajak</th>
                            <th className="px-3.5 py-2.5 text-right">Netto</th>
                        </tr>
                    </thead>
                    <tbody className={`divide-y ${theme.divider}`}>
                        {data.recipients.slice(0, 40).map((r) => (
                            <tr
                                key={r.key}
                                onClick={() =>
                                    onDrilldown?.({
                                        type: 'payment_recipient',
                                        title: r.nama_penerima,
                                        recipient: r,
                                    })
                                }
                                className={`cursor-pointer transition ${theme.tableRowHover}`}
                            >
                                <td className={`px-3.5 py-2 font-semibold ${theme.heading}`}>
                                    <div className={r.is_unassigned ? '' : blurCls}>{r.nama_penerima}</div>
                                    <div className={`text-[10px] font-normal ${theme.muted}`}>
                                        {r.jabatan !== '-' ? r.jabatan : `${r.item_count} item`} • {r.months.join(', ')}
                                    </div>
                                </td>
                                <td className={`px-3 py-2 ${theme.text}`}>
                                    <div className="font-semibold">{r.bank}</div>
                                    <div className={`sikas-num font-mono text-[10px] ${theme.muted} ${r.is_unassigned ? '' : blurCls}`}>
                                        {r.nomor_rekening}
                                    </div>
                                </td>
                                <td className={`sikas-num px-3 py-2 text-right ${theme.muted}`}>{formatRupiah(r.penghasilan)}</td>
                                <td className={`sikas-num px-3 py-2 text-right text-rose-500`}>{formatRupiah(r.pajak)}</td>
                                <td className={`sikas-num px-3.5 py-2 text-right font-bold ${theme.heading}`}>{formatRupiah(r.diterima)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 9. Lembar Kerja 221 (Resmi Summary.tsx) ────────────────────

export function LembarKerja221Block({
    data,
    theme,
}: {
    data: LembarKerja221Data;
    theme: CanvasThemeConfig;
}) {
    const [filter, setFilter] = useState<'all' | '5.1' | '5.2'>('all');
    const [search, setSearch] = useState('');

    const filteredRows = useMemo(() => {
        const q = search.trim().toLowerCase();
        return data.rows.filter((r) => {
            if (filter !== 'all' && !r.kode_rekening.startsWith(filter)) return false;
            if (!q) return true;
            return r.uraian.toLowerCase().includes(q) || r.kode_rekening.toLowerCase().includes(q);
        });
    }, [data.rows, filter, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Dana / Pagu</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.pagu_anggaran)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Belanja</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.total_belanja)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Operasi (5.1)</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.operasi_total)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Modal (5.2)</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.modal_total)}</div>
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
                <div className={`inline-flex rounded-xl border p-0.5 text-[11px] font-bold ${theme.cardSubtleBg}`}>
                    {[
                        { key: 'all' as const, label: 'Semua' },
                        { key: '5.1' as const, label: 'Operasi (5.1)' },
                        { key: '5.2' as const, label: 'Modal (5.2)' },
                    ].map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => setFilter(t.key)}
                            className={`rounded-lg px-2.5 py-1 transition ${filter === t.key ? theme.accentPill : theme.muted}`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>
                <div className="relative w-full sm:w-56">
                    <Search className={`pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 ${theme.muted}`} />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari rekening / uraian..."
                        className={`h-8 w-full rounded-xl border pl-8 pr-3 text-xs font-medium ${theme.cardBg} ${theme.heading}`}
                    />
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-36 text-left">Kode Rekening</th>
                            <th className="top-0 text-left">Uraian</th>
                            <th className="top-0 w-16 text-center">Vol</th>
                            <th className="top-0 w-20 text-center">Satuan</th>
                            <th className="top-0 w-28 text-right">Harga Satuan</th>
                            <th className="top-0 w-32 text-right">Jumlah (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filteredRows.map((r, i) => {
                            const isHdr = r.type === 'header';
                            return (
                                <tr
                                    key={i}
                                    className={isHdr ? `${theme.cardSubtleBg} font-extrabold ${theme.heading}` : theme.tableRowHover}
                                >
                                    <td className="font-mono text-[10.5px]">{r.kode_rekening}</td>
                                    <td className={isHdr ? '' : 'pl-5'}>{r.uraian}</td>
                                    <td className="sikas-num text-center">{r.volume ?? '-'}</td>
                                    <td className="text-center text-[10px]">{r.satuan ?? '-'}</td>
                                    <td className="sikas-num text-right">{r.harga_satuan !== null ? formatRupiah(r.harga_satuan) : '-'}</td>
                                    <td className={`sikas-num text-right ${isHdr ? 'font-extrabold' : 'font-semibold'}`}>
                                        {formatRupiah(r.jumlah)}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 10. Rincian Belanja per Sub-Program (Resmi Summary.tsx) ─────

export function RkaRincianBlock({
    data,
    theme,
    compact = false,
}: {
    data: RkaRincianData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const [search, setSearch] = useState('');

    const filteredGroups = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.groups;
        return data.groups
            .map((g) => ({
                ...g,
                items: g.items.filter(
                    (it) =>
                        it.uraian.toLowerCase().includes(q) ||
                        g.sub_program.toLowerCase().includes(q),
                ),
            }))
            .filter((g) => g.items.length > 0);
    }, [data.groups, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="grid flex-1 grid-cols-2 gap-2.5">
                    <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.primary}`}>
                        <div className="text-[10px] font-bold uppercase opacity-75">Sub-Program Aktif</div>
                        <div className="sikas-num mt-0.5 text-base font-extrabold">{data.group_count} Sub-Program</div>
                    </div>
                    <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.lime}`}>
                        <div className="text-[10px] font-bold uppercase opacity-75">Total Keseluruhan</div>
                        <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.grand_total, compact)}</div>
                    </div>
                </div>
                <div className="relative w-full sm:w-56 print:hidden">
                    <Search className={`pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 ${theme.muted}`} />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari sub-program / uraian..."
                        className={`h-8 w-full rounded-xl border pl-8 pr-3 text-xs font-medium ${theme.cardBg} ${theme.heading}`}
                    />
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-xs">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-12 text-center">No</th>
                            <th className="top-0 text-left">Sub-Program / Uraian Belanja</th>
                            <th className="top-0 w-20 text-right">%</th>
                            <th className="top-0 w-36 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filteredGroups.map((g, gIdx) => (
                            <Fragment key={`rincian-${gIdx}`}>
                                <tr className={`sikas-report-row-sub font-extrabold ${theme.heading}`}>
                                    <td className="text-center">{gIdx + 1}</td>
                                    <td>{g.sub_program}</td>
                                    <td className="sikas-num text-right">{formatPercent(g.persentase)}</td>
                                    <td className="sikas-num text-right">{formatRupiah(g.total)}</td>
                                </tr>
                                {g.items.map((it, iIdx) => (
                                    <tr key={`rincian-it-${gIdx}-${iIdx}`} className={theme.tableRowHover}>
                                        <td />
                                        <td className={`pl-6 ${theme.text}`}>{it.uraian}</td>
                                        <td />
                                        <td className={`sikas-num text-right font-semibold ${theme.heading}`}>{formatRupiah(it.jumlah)}</td>
                                    </tr>
                                ))}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
