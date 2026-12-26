import { ChevronDown, ChevronRight, Eye, FileSpreadsheet, Filter, Search } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    CanvasDrilldownPayload,
    CanvasSlideReportConfig,
    CanvasVariantKey,
    OfficialTahapanData,
    OfficialTahapanItem,
    OfficialTahapanUraian,
    RkaKegiatanRow,
} from '../../types';

interface OfficialTahapanBlockProps {
    data: OfficialTahapanData;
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
): RkaKegiatanRow {
    return {
        key: ur.kode,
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
            bulan: Object.keys(it.bulanan).join(', ') || '-',
            jumlah: it.volume,
            satuan: it.satuan,
            harga_satuan: it.tarif,
            total: it.jumlah,
            variant_label: it.variant_label,
        })),
    };
}

export default function OfficialTahapanBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    onDrilldown,
    readOnly = false,
}: OfficialTahapanBlockProps) {
    const [search, setSearch] = useState('');
    const [showDetailItems, setShowDetailItems] = useState(true);
    const [collapsedProgs, setCollapsedProgs] = useState<Record<string, boolean>>({});

    const sourceVal = reportConfig?.source ?? 'inherit';
    const formatVal = reportConfig?.tahapanFormat ?? data.tahapan_format;
    const programVal = reportConfig?.programCode ?? data.program_code;
    const uraianVal = reportConfig?.uraianMode ?? data.uraian_mode;

    const isComparison = data.is_comparison;
    const isVolSplit = !isComparison && (data.tahapan_format === 'tahapan_v1' || data.tahapan_format === 'tahapan_v2');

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

    const formatBadgeLabel =
        data.rkas_source_used === 'perubahan'
            ? data.tahapan_format === 'tahapan'
                ? 'RKAS Perubahan • Perbandingan Murni vs Perubahan'
                : data.tahapan_format === 'tahapan_v2'
                  ? 'RKAS Perubahan • Tahapan V.2 (Aktif)'
                  : 'RKAS Perubahan • Tahapan V.1'
            : data.tahapan_format === 'tahapan_v1'
              ? 'RKAS Awal • Tahapan V.1'
              : 'RKAS Awal • Kertas Kerja Per Tahap';

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            {/* Bar Pemilih RKA Tahapan Per-Slide (Persis Summary.tsx) */}
            {!readOnly && onUpdateReportConfig && (
                <div className={`flex flex-wrap items-center gap-2 rounded-2xl border px-3 py-2 print:hidden ${theme.cardBg}`}>
                    <div className="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-indigo-500">
                        <Filter className="h-3.5 w-3.5" />
                        <span>Sumber &amp; Format:</span>
                    </div>

                    {/* Varian Sumber Dana Per-Slide */}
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

                    {/* Sumber: Global / Awal / Perubahan */}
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

                    {/* Format Summary.tsx */}
                    <select
                        value={formatVal}
                        onChange={(e) =>
                            onUpdateReportConfig({
                                tahapanFormat: e.target.value as CanvasSlideReportConfig['tahapanFormat'],
                            })
                        }
                        className={`h-7 rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                    >
                        <option value="tahapan">RKA Tahapan</option>
                        <option value="tahapan_v1">RKA Tahapan V.1</option>
                        <option value="tahapan_v2">RKA Tahapan V.2</option>
                    </select>

                    {/* Pilih Program Spesifik */}
                    <select
                        value={programVal}
                        onChange={(e) => onUpdateReportConfig({ programCode: e.target.value })}
                        className={`h-7 max-w-[230px] rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                    >
                        <option value="all">Semua Program ({data.program_options.length})</option>
                        {data.program_options.map((p) => (
                            <option key={p.kode} value={p.kode}>
                                {p.kode} — {p.uraian.slice(0, 42)}
                            </option>
                        ))}
                    </select>

                    {/* Toggle Mode Ringkas / Detail Item */}
                    <button
                        type="button"
                        onClick={() => setShowDetailItems((prev) => !prev)}
                        className={`h-7 rounded-xl border px-2.5 text-[10.5px] font-bold transition ${
                            showDetailItems ? theme.badgeBg : `${theme.cardSubtleBg} ${theme.muted}`
                        }`}
                    >
                        {showDetailItems ? 'Detail Item' : 'Ringkas'}
                    </button>

                    {/* Toggle Uraian SIKAS / ARKAS */}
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

                    <div className="relative ml-auto w-full sm:w-44">
                        <Search className={`pointer-events-none absolute left-2.5 top-1/2 h-3 w-3 -translate-y-1/2 ${theme.muted}`} />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari kode / uraian..."
                            className={`h-7 w-full rounded-xl border pl-7 pr-2.5 text-[10.5px] font-medium focus:border-indigo-400 focus:ring-indigo-400 ${theme.cardSubtleBg} ${theme.heading}`}
                        />
                    </div>
                </div>
            )}

            {/* Strip KPI Eksekutif + Info Penerimaan Resmi */}
            <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
                {isComparison ? (
                    <>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.primary}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Sebelum Perubahan (Murni)</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.summary.total_murni)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.lime}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Sesudah Perubahan</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.summary.total_all)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.mint}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Bertambah (+)</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">+{formatRupiah(data.summary.bertambah)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.rose}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Berkurang (-)</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">-{formatRupiah(data.summary.berkurang)}</div>
                        </div>
                    </>
                ) : (
                    <>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.primary}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                                A. Penerimaan ({data.penerimaan.kode})
                            </div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.penerimaan.pagu_anggaran)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.lime}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">
                                B. Belanja ({data.summary.kegiatan_count} Keg / {data.summary.item_count} Item)
                            </div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.summary.total_all)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.mint}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Tahap 1 (Jan–Jun)</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.summary.total_tahap1)}</div>
                        </div>
                        <div className={`rounded-2xl border px-3.5 py-2.5 ${theme.kpiAccent.amber}`}>
                            <div className="text-[9.5px] font-bold uppercase tracking-wider opacity-80">Tahap 2 (Jul–Des)</div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold sm:text-base">{formatRupiah(data.summary.total_tahap2)}</div>
                        </div>
                    </>
                )}
            </div>

            {/* Tabel Kertas Kerja Resmi 4 Tingkat */}
            <div className={`flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl ${theme.cardBg}`}>
                <div className={`flex flex-wrap items-center justify-between gap-2 border-b px-3.5 py-2 ${theme.tableHead} ${theme.divider}`}>
                    <div className="flex items-center gap-2 text-[11px] font-extrabold">
                        <FileSpreadsheet className="h-3.5 w-3.5 text-indigo-500" />
                        <span>{formatBadgeLabel}</span>
                    </div>
                    <div className="flex items-center gap-2 text-[10px] font-bold opacity-80">
                        <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-orange-400/70" /> Program</span>
                        <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-emerald-400/70" /> Sub</span>
                        <span className="inline-flex items-center gap-1"><span className="h-2.5 w-2.5 rounded-sm bg-teal-400/70" /> Kegiatan</span>
                    </div>
                </div>

                <div className="sikas-scroll min-h-0 flex-1 overflow-auto">
                    <table className="sikas-report-table text-[11px]">
                        <thead className={theme.tableHead}>
                            {isComparison ? (
                                <>
                                    <tr>
                                        <th rowSpan={2} className="w-10 text-center">No</th>
                                        <th rowSpan={2} className="w-24 text-center">Kode Rek</th>
                                        <th rowSpan={2} className="w-16 text-center">Kode Prog</th>
                                        <th rowSpan={2} className="min-w-[200px] text-left">Uraian</th>
                                        <th colSpan={2} className="text-center">Sebelum</th>
                                        <th colSpan={2} className="text-center">Sesudah</th>
                                        <th colSpan={2} className="text-center">Perubahan</th>
                                        <th colSpan={2} className="text-center">Tahap</th>
                                    </tr>
                                    <tr>
                                        <th className="w-14 text-right">Vol</th>
                                        <th className="w-24 text-right">Jumlah</th>
                                        <th className="w-14 text-right">Vol</th>
                                        <th className="w-24 text-right">Jumlah</th>
                                        <th className="w-24 text-right">Bertambah</th>
                                        <th className="w-24 text-right">Berkurang</th>
                                        <th className="w-24 text-right">T1</th>
                                        <th className="w-24 text-right">T2</th>
                                    </tr>
                                </>
                            ) : isVolSplit ? (
                                <>
                                    <tr>
                                        <th rowSpan={2} className="w-10 text-center">No</th>
                                        <th rowSpan={2} className="w-28 text-center">Kode Rek</th>
                                        <th rowSpan={2} className="w-20 text-center">Kode Prog</th>
                                        <th rowSpan={2} className="min-w-[220px] text-left">Uraian</th>
                                        <th colSpan={5} className="text-center">Rincian Perhitungan</th>
                                        <th rowSpan={2} className="w-28 text-right">Jumlah</th>
                                        <th colSpan={2} className="text-center">Tahap</th>
                                    </tr>
                                    <tr>
                                        <th className="w-12 text-center">Vol</th>
                                        <th className="w-10 text-center">T1</th>
                                        <th className="w-10 text-center">T2</th>
                                        <th className="w-16 text-center">Satuan</th>
                                        <th className="w-24 text-right">Tarif</th>
                                        <th className="w-24 text-right">1</th>
                                        <th className="w-24 text-right">2</th>
                                    </tr>
                                </>
                            ) : (
                                <>
                                    <tr>
                                        <th rowSpan={2} className="w-10 text-center">No</th>
                                        <th rowSpan={2} className="w-28 text-center">Kode Rek</th>
                                        <th rowSpan={2} className="w-20 text-center">Kode Prog</th>
                                        <th rowSpan={2} className="min-w-[240px] text-left">Uraian</th>
                                        <th colSpan={3} className="text-center">Rincian Perhitungan</th>
                                        <th rowSpan={2} className="w-28 text-right">Jumlah</th>
                                        <th colSpan={2} className="text-center">Tahap</th>
                                    </tr>
                                    <tr>
                                        <th className="w-14 text-center">Vol</th>
                                        <th className="w-16 text-center">Satuan</th>
                                        <th className="w-24 text-right">Tarif</th>
                                        <th className="w-24 text-right">1</th>
                                        <th className="w-24 text-right">2</th>
                                    </tr>
                                </>
                            )}
                        </thead>
                        <tbody>
                            {filteredPrograms.map((prog, pIdx) => {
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
                                            {isComparison ? (
                                                <>
                                                    <td className="text-center">-</td>
                                                    <td className="sikas-num text-right">{fmtNum(prog.jumlah_murni)}</td>
                                                    <td className="text-center">-</td>
                                                    <td className="sikas-num text-right">{fmtNum(prog.jumlah)}</td>
                                                    <td className="sikas-num text-right text-emerald-600">{prog.bertambah > 0 ? fmtNum(prog.bertambah) : '-'}</td>
                                                    <td className="sikas-num text-right text-rose-600">{prog.berkurang > 0 ? fmtNum(prog.berkurang) : '-'}</td>
                                                </>
                                            ) : isVolSplit ? (
                                                <>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="sikas-num text-right">{fmtNum(prog.jumlah)}</td>
                                                </>
                                            ) : (
                                                <>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="text-center">-</td>
                                                    <td className="sikas-num text-right">{fmtNum(prog.jumlah)}</td>
                                                </>
                                            )}
                                            <td className="sikas-num text-right">{fmtNum(prog.tahap1)}</td>
                                            <td className="sikas-num text-right">{fmtNum(prog.tahap2)}</td>
                                        </tr>

                                        {!isCollapsed &&
                                            prog.sub_programs.map((sub, sIdx) => (
                                                <Fragment key={`sub-${sub.kode}`}>
                                                    {/* Level 2: Sub-Program */}
                                                    <tr className={`sikas-report-row-sub font-bold ${theme.heading}`}>
                                                        <td className="text-center text-[10.5px]">{pIdx + 1}.{sIdx + 1}</td>
                                                        <td />
                                                        <td className="text-center font-mono text-[10px]">{sub.kode}</td>
                                                        <td className="pl-3">{sub.uraian}</td>
                                                        {isComparison ? (
                                                            <>
                                                                <td className="text-center">-</td>
                                                                <td className="sikas-num text-right">{fmtNum(sub.jumlah_murni)}</td>
                                                                <td className="text-center">-</td>
                                                                <td className="sikas-num text-right">{fmtNum(sub.jumlah)}</td>
                                                                <td className="sikas-num text-right text-emerald-600">{sub.bertambah > 0 ? fmtNum(sub.bertambah) : '-'}</td>
                                                                <td className="sikas-num text-right text-rose-600">{sub.berkurang > 0 ? fmtNum(sub.berkurang) : '-'}</td>
                                                            </>
                                                        ) : isVolSplit ? (
                                                            <>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="sikas-num text-right">{fmtNum(sub.jumlah)}</td>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="text-center">-</td>
                                                                <td className="sikas-num text-right">{fmtNum(sub.jumlah)}</td>
                                                            </>
                                                        )}
                                                        <td className="sikas-num text-right">{fmtNum(sub.tahap1)}</td>
                                                        <td className="sikas-num text-right">{fmtNum(sub.tahap2)}</td>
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
                                                                        kegiatan: toDrilldownKegiatan(ur, prog.uraian, sub.uraian),
                                                                    })
                                                                }
                                                                className={`sikas-report-row-uraian cursor-pointer font-semibold transition hover:brightness-95 ${theme.text}`}
                                                            >
                                                                <td className="text-center text-[10px]">{pIdx + 1}.{sIdx + 1}.{uIdx + 1}</td>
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
                                                                {isComparison ? (
                                                                    <>
                                                                        <td className="text-center">-</td>
                                                                        <td className="sikas-num text-right">{fmtNum(ur.jumlah_murni)}</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="sikas-num text-right">{fmtNum(ur.jumlah)}</td>
                                                                        <td className="sikas-num text-right text-emerald-600">{ur.bertambah > 0 ? fmtNum(ur.bertambah) : '-'}</td>
                                                                        <td className="sikas-num text-right text-rose-600">{ur.berkurang > 0 ? fmtNum(ur.berkurang) : '-'}</td>
                                                                    </>
                                                                ) : isVolSplit ? (
                                                                    <>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="sikas-num text-right">{fmtNum(ur.jumlah)}</td>
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="text-center">-</td>
                                                                        <td className="sikas-num text-right">{fmtNum(ur.jumlah)}</td>
                                                                    </>
                                                                )}
                                                                <td className="sikas-num text-right">{fmtNum(ur.tahap1)}</td>
                                                                <td className="sikas-num text-right">{fmtNum(ur.tahap2)}</td>
                                                            </tr>

                                                            {/* Level 4: Item Belanja */}
                                                            {showDetailItems &&
                                                                ur.items.map((it, iIdx) => (
                                                                    <tr key={`it-${ur.kode}-${iIdx}`} className={theme.tableRowHover}>
                                                                        <td className={`text-center text-[10px] ${theme.muted}`}>{iIdx + 1}</td>
                                                                        <td className={`text-center font-mono text-[10px] ${theme.muted}`}>{it.kode_rekening}</td>
                                                                        <td className={`text-center font-mono text-[9.5px] ${theme.muted}`}>{it.kode_kegiatan}</td>
                                                                        <td className={`pl-7 ${theme.text}`}>{it.uraian}</td>
                                                                        {isComparison ? (
                                                                            <>
                                                                                <td className={`sikas-num text-right ${theme.muted}`}>{fmtVol(it.volume_murni)}</td>
                                                                                <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.jumlah_murni)}</td>
                                                                                <td className={`sikas-num text-right ${theme.text}`}>{fmtVol(it.volume)}</td>
                                                                                <td className={`sikas-num text-right font-semibold ${theme.heading}`}>{fmtNum(it.jumlah)}</td>
                                                                                <td className="sikas-num text-right font-semibold text-emerald-600">{it.bertambah > 0 ? fmtNum(it.bertambah) : '-'}</td>
                                                                                <td className="sikas-num text-right font-semibold text-rose-600">{it.berkurang > 0 ? fmtNum(it.berkurang) : '-'}</td>
                                                                            </>
                                                                        ) : isVolSplit ? (
                                                                            <>
                                                                                <td className={`sikas-num text-center ${theme.text}`}>{fmtVol(it.volume)}</td>
                                                                                <td className={`sikas-num text-center ${theme.muted}`}>{fmtVol(it.vol_t1)}</td>
                                                                                <td className={`sikas-num text-center ${theme.muted}`}>{fmtVol(it.vol_t2)}</td>
                                                                                <td className={`text-center text-[10px] ${theme.muted}`}>{it.satuan}</td>
                                                                                <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.tarif)}</td>
                                                                                <td className={`sikas-num text-right font-semibold ${theme.heading}`}>{fmtNum(it.jumlah)}</td>
                                                                            </>
                                                                        ) : (
                                                                            <>
                                                                                <td className={`sikas-num text-center ${theme.text}`}>{fmtVol(it.volume)}</td>
                                                                                <td className={`text-center text-[10px] ${theme.muted}`}>{it.satuan}</td>
                                                                                <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.tarif)}</td>
                                                                                <td className={`sikas-num text-right font-semibold ${theme.heading}`}>{fmtNum(it.jumlah)}</td>
                                                                            </>
                                                                        )}
                                                                        <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.tahap1)}</td>
                                                                        <td className={`sikas-num text-right ${theme.muted}`}>{fmtNum(it.tahap2)}</td>
                                                                    </tr>
                                                                ))}
                                                        </Fragment>
                                                    ))}
                                                </Fragment>
                                            ))}
                                    </Fragment>
                                );
                            })}

                            {/* Baris Total Belanja */}
                            <tr className={`font-extrabold ${theme.tableHead}`}>
                                <td colSpan={4} className="px-3.5 py-2.5 text-right uppercase tracking-wider">
                                    Jumlah Belanja
                                </td>
                                {isComparison ? (
                                    <>
                                        <td />
                                        <td className="sikas-num text-right">{fmtNum(data.summary.total_murni)}</td>
                                        <td />
                                        <td className="sikas-num text-right">{fmtNum(data.summary.total_all)}</td>
                                        <td className="sikas-num text-right text-emerald-600">{fmtNum(data.summary.bertambah)}</td>
                                        <td className="sikas-num text-right text-rose-600">{fmtNum(data.summary.berkurang)}</td>
                                    </>
                                ) : isVolSplit ? (
                                    <>
                                        <td colSpan={5} />
                                        <td className="sikas-num text-right">{fmtNum(data.summary.total_all)}</td>
                                    </>
                                ) : (
                                    <>
                                        <td colSpan={3} />
                                        <td className="sikas-num text-right">{fmtNum(data.summary.total_all)}</td>
                                    </>
                                )}
                                <td className="sikas-num text-right">{fmtNum(data.summary.total_tahap1)}</td>
                                <td className="sikas-num text-right">{fmtNum(data.summary.total_tahap2)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
