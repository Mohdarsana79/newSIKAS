import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import { ChevronDown, ChevronRight, Search } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { CANVAS_MONTHS, formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    BhpBhmData,
    BkpLedgerData,
    BkpRobData,
    CanvasSlideReportConfig,
    CanvasVariantKey,
    KasOpnameData,
    RekapRealisasiLk2Data,
    RekapRealisasiMatrixData,
} from '../../types';

export interface RekapControlProps {
    theme: CanvasThemeConfig;
    reportConfig?: CanvasSlideReportConfig;
    onUpdateReportConfig?: (patch: Partial<CanvasSlideReportConfig>) => void;
    readOnly?: boolean;
    resolvedVariantTitle?: string;
    showBulan?: boolean;
    showPeriodeType?: boolean;
    extraBadge?: string;
}

const VARIANT_OPTIONS: Array<{ value: 'inherit' | CanvasVariantKey; label: string }> = [
    { value: 'inherit', label: 'Sumber: Global' },
    { value: 'reguler', label: 'BOSP Reguler' },
    { value: 'kinerja', label: 'BOSP Kinerja' },
    { value: 'silpa', label: 'SiLPA Reguler' },
    { value: 'kinerja_silpa', label: 'SiLPA Kinerja' },
    { value: 'bosda', label: 'BOS Daerah' },
];

export function SlideReportToolbar({
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
    resolvedVariantTitle,
    showBulan = false,
    showPeriodeType = false,
    extraBadge,
    search,
    onSearch,
}: RekapControlProps & { search?: string; onSearch?: (val: string) => void }) {
    if (readOnly || !onUpdateReportConfig) return null;

    return (
        <div className={`flex flex-wrap items-center gap-2 rounded-2xl border px-3 py-2 print:hidden ${theme.cardBg}`}>
            <select
                value={reportConfig?.variant ?? 'inherit'}
                onChange={(e) => onUpdateReportConfig({ variant: e.target.value as 'inherit' | CanvasVariantKey })}
                className={`h-7 rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
            >
                {VARIANT_OPTIONS.map((v) => (
                    <option key={v.value} value={v.value}>{v.label}</option>
                ))}
            </select>

            {showPeriodeType && (
                <select
                    value={reportConfig?.periodeType ?? 'tahunan'}
                    onChange={(e) =>
                        onUpdateReportConfig({
                            periodeType: e.target.value as 'bulanan' | 'tahap' | 'tahunan',
                        })
                    }
                    className={`h-7 rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                >
                    <option value="tahunan">Tahunan</option>
                    <option value="tahap">Per Tahap</option>
                    <option value="bulanan">Per Bulan</option>
                </select>
            )}

            {(showBulan || reportConfig?.periodeType === 'bulanan') && (
                <select
                    value={reportConfig?.bulan ?? 'inherit'}
                    onChange={(e) => onUpdateReportConfig({ bulan: e.target.value })}
                    className={`h-7 rounded-xl border py-0 pl-2.5 pr-7 text-[10.5px] font-bold leading-none ${theme.cardSubtleBg} ${theme.heading}`}
                >
                    <option value="inherit">Bulan: Otomatis</option>
                    {CANVAS_MONTHS.map((m) => (
                        <option key={m} value={m}>{m}</option>
                    ))}
                </select>
            )}

            {resolvedVariantTitle && (
                <span className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${theme.badgeBg}`}>
                    {resolvedVariantTitle}
                </span>
            )}

            {extraBadge && (
                <span className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${theme.accentPill}`}>
                    {extraBadge}
                </span>
            )}

            {onSearch && (
                <div className="relative ml-auto w-full sm:w-44">
                    <Search className={`pointer-events-none absolute left-2.5 top-1/2 h-3 w-3 -translate-y-1/2 ${theme.muted}`} />
                    <input
                        type="text"
                        value={search ?? ''}
                        onChange={(e) => onSearch(e.target.value)}
                        placeholder="Cari uraian / bukti..."
                        className={`h-7 w-full rounded-xl border pl-7 pr-2.5 text-[10.5px] font-medium ${theme.cardSubtleBg} ${theme.heading}`}
                    />
                </div>
            )}
        </div>
    );
}

// ─── 1. BKP Bank / Pembantu Tunai / BKU Umum / BKP Pajak ─────────

export function BkpLedgerBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: BkpLedgerData;
} & RekapControlProps) {
    const [search, setSearch] = useState('');
    const isPajak = data.book_type === 'bkp_pajak';

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.items;
        return data.items.filter(
            (it) =>
                it.uraian.toLowerCase().includes(q) ||
                it.no_bukti.toLowerCase().includes(q) ||
                it.kode_rekening.toLowerCase().includes(q),
        );
    }, [data.items, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                showBulan
                extraBadge={data.bulan}
                search={search}
                onSearch={setSearch}
            />

            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Awal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_awal)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">{isPajak ? 'Pajak Dipungut' : 'Penerimaan'}</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_penerimaan)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">{isPajak ? 'Pajak Disetor' : 'Pengeluaran'}</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_pengeluaran)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Akhir</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_akhir)}</div>
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-24 text-center">Tanggal</th>
                            <th className="top-0 w-28 text-center">No. Bukti</th>
                            <th className="top-0 w-28 text-center">{isPajak ? 'Jenis Pajak' : 'Rekening'}</th>
                            <th className="top-0 text-left">Uraian</th>
                            <th className="top-0 w-28 text-right">{isPajak ? 'Pungut' : 'Penerimaan'}</th>
                            <th className="top-0 w-28 text-right">{isPajak ? 'Setor' : 'Pengeluaran'}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filtered.length === 0 ? (
                            <tr>
                                <td colSpan={6} className={`py-8 text-center text-xs ${theme.muted}`}>
                                    Tidak ada baris mutasi pada bulan {data.bulan}.
                                </td>
                            </tr>
                        ) : (
                            filtered.map((it, idx) => (
                                <tr key={idx} className={theme.tableRowHover}>
                                    <td className="sikas-num text-center">{it.tanggal}</td>
                                    <td className="text-center font-mono text-[10px]">{it.no_bukti}</td>
                                    <td className="text-center font-mono text-[10px]">{it.kode_rekening}</td>
                                    <td className={theme.text}>{it.uraian}</td>
                                    <td className="sikas-num text-right font-semibold text-emerald-600">
                                        {it.penerimaan > 0 ? formatRupiah(it.penerimaan) : '-'}
                                    </td>
                                    <td className="sikas-num text-right font-semibold text-rose-600">
                                        {it.pengeluaran > 0 ? formatRupiah(it.pengeluaran) : '-'}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 2. ROB (Rincian Objek Belanja) ──────────────────────────────

export function BkpRobBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: BkpRobData;
} & RekapControlProps) {
    const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
    const [search, setSearch] = useState('');

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.groups;
        return data.groups.filter(
            (g) =>
                g.kode_rekening.toLowerCase().includes(q) ||
                g.nama_rekening.toLowerCase().includes(q) ||
                g.items.some((i) => i.uraian.toLowerCase().includes(q)),
        );
    }, [data.groups, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                showBulan
                extraBadge={data.bulan}
                search={search}
                onSearch={setSearch}
            />

            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Awal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_awal)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Realisasi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_realisasi)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sisa Anggaran</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.sisa_anggaran)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Objek Belanja</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.jumlah_rekening} Rekening</div>
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-36 text-left">Kode Rekening</th>
                            <th className="top-0 text-left">Rincian Objek / Transaksi</th>
                            <th className="top-0 w-24 text-center">Tanggal</th>
                            <th className="top-0 w-32 text-right">Realisasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filtered.map((g) => {
                            const isClosed = Boolean(collapsed[g.kode_rekening]) && !search.trim();
                            return (
                                <Fragment key={g.kode_rekening}>
                                    <tr
                                        onClick={() =>
                                            setCollapsed((prev) => ({
                                                ...prev,
                                                [g.kode_rekening]: !prev[g.kode_rekening],
                                            }))
                                        }
                                        className={`sikas-report-row-sub cursor-pointer font-extrabold ${theme.heading}`}
                                    >
                                        <td className="font-mono text-[10.5px]">
                                            <div className="flex items-center gap-1">
                                                {isClosed ? <ChevronRight className="h-3.5 w-3.5" /> : <ChevronDown className="h-3.5 w-3.5" />}
                                                <span>{g.kode_rekening}</span>
                                            </div>
                                        </td>
                                        <td colSpan={2}>{g.nama_rekening} ({g.items.length})</td>
                                        <td className="sikas-num text-right">{formatRupiah(g.total)}</td>
                                    </tr>
                                    {!isClosed &&
                                        g.items.map((it, idx) => (
                                            <tr key={idx} className={theme.tableRowHover}>
                                                <td className="pl-6 font-mono text-[10px] opacity-70">{it.no_bukti}</td>
                                                <td className={theme.text}>{it.uraian}</td>
                                                <td className="sikas-num text-center">{it.tanggal}</td>
                                                <td className="sikas-num text-right font-semibold">{formatRupiah(it.realisasi)}</td>
                                            </tr>
                                        ))}
                                </Fragment>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

// ─── 3. Register Penutupan Kas / BA Pemeriksaan / LPKB ───────────

export function KasOpnameBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
    compact = false,
}: {
    data: KasOpnameData;
    compact?: boolean;
} & RekapControlProps) {
    const balanced = Math.abs(data.summary.perbedaan) < 1;

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                showBulan
                extraBadge={data.bulan}
            />

            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 lg:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Menurut Buku</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{formatRupiah(data.summary.saldo_buku)}</div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Kas Tunai</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{formatRupiah(data.summary.saldo_kas_tunai)}</div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Bank</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{formatRupiah(data.summary.saldo_bank)}</div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${balanced ? theme.kpiAccent.lime : theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Selisih / Perbedaan</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">
                        {balanced ? 'NIHIL (Rp 0)' : formatRupiah(data.summary.perbedaan)}
                    </div>
                </div>
            </div>

            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-2'}`}>
                <div className={`rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className={`text-xs font-extrabold ${theme.heading}`}>Ringkasan Posisi Kas</div>
                    <div className="mt-3 space-y-2 text-xs">
                        {data.summary.total_penerimaan > 0 && (
                            <div className="flex justify-between">
                                <span className={theme.muted}>Total Penerimaan</span>
                                <span className="sikas-num font-bold">{formatRupiah(data.summary.total_penerimaan)}</span>
                            </div>
                        )}
                        {data.summary.total_pengeluaran > 0 && (
                            <div className="flex justify-between">
                                <span className={theme.muted}>Total Pengeluaran</span>
                                <span className="sikas-num font-bold">{formatRupiah(data.summary.total_pengeluaran)}</span>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <span className={theme.muted}>Uang Kertas</span>
                            <span className="sikas-num font-bold">{formatRupiah(data.summary.total_uang_kertas ?? 0)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className={theme.muted}>Uang Logam</span>
                            <span className="sikas-num font-bold">{formatRupiah(data.summary.total_uang_logam ?? 0)}</span>
                        </div>
                        <div className={`flex justify-between border-t pt-2 font-extrabold ${theme.divider} ${theme.heading}`}>
                            <span>Total Kas (Tunai + Bank)</span>
                            <span className="sikas-num">
                                {formatRupiah(data.summary.total_kas ?? data.summary.saldo_kas_tunai + data.summary.saldo_bank)}
                            </span>
                        </div>
                    </div>
                    {data.summary.penjelasan && (
                        <div className={`mt-3 rounded-xl border p-2.5 text-[11px] ${theme.cardSubtleBg} ${theme.muted}`}>
                            {data.summary.penjelasan}
                        </div>
                    )}
                </div>

                <div className={`sikas-scroll overflow-auto rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className={`mb-2 text-xs font-extrabold ${theme.heading}`}>Rincian Pecahan Uang Fisik</div>
                    {data.uang_kertas.length === 0 && data.uang_logam.length === 0 ? (
                        <div className={`rounded-xl border border-dashed p-5 text-center text-xs ${theme.border} ${theme.muted}`}>
                            Tidak ada catatan pecahan fisik tersimpan untuk bulan {data.bulan}.
                        </div>
                    ) : (
                        <table className="w-full text-left text-xs">
                            <thead className={`text-[10px] font-bold uppercase ${theme.tableHead}`}>
                                <tr>
                                    <th className="px-3 py-1.5">Jenis</th>
                                    <th className="px-3 py-1.5 text-right">Nominal</th>
                                    <th className="px-3 py-1.5 text-right">Lembar/Keping</th>
                                    <th className="px-3 py-1.5 text-right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody className={`divide-y ${theme.divider}`}>
                                {[...data.uang_kertas.map((r) => ({ ...r, jenis: 'Kertas' })), ...data.uang_logam.map((r) => ({ ...r, jenis: 'Logam' }))].map((row, idx) => {
                                    const r = row as Record<string, unknown>;
                                    const denom = Number(r.nominal ?? r.pecahan ?? 0);
                                    const qty = Number(r.jumlah_lembar ?? r.jumlah_keping ?? r.jumlah ?? r.qty ?? 0);
                                    const tot = Number(r.total ?? r.subtotal ?? denom * qty);
                                    if (qty <= 0 && tot <= 0) return null;
                                    return (
                                        <tr key={idx} className={theme.tableRowHover}>
                                            <td className="px-3 py-1.5 font-semibold">{String(r.jenis)}</td>
                                            <td className="sikas-num px-3 py-1.5 text-right">{formatRupiah(denom)}</td>
                                            <td className="sikas-num px-3 py-1.5 text-right">{qty}</td>
                                            <td className="sikas-num px-3 py-1.5 text-right font-bold">{formatRupiah(tot)}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>
        </div>
    );
}

// ─── 4. Rekapitulasi Realisasi BOSP & LK-2 ───────────────────────

export function RekapRealisasiMatrixBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: RekapRealisasiMatrixData;
} & RekapControlProps) {
    const rk = data.ringkasan_keuangan ?? {};

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                showPeriodeType
                extraBadge={data.periode}
            />

            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Sebelumnya</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(rk.saldo_periode_sebelumnya ?? 0)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Penerimaan Periode Ini</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(rk.total_penerimaan_periode_ini ?? 0)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Penggunaan Periode Ini</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(rk.total_penggunaan_periode_ini ?? data.total_realisasi)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Akhir Periode</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(rk.akhir_saldo_periode_ini ?? 0)}</div>
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-12 text-center">No</th>
                            <th className="top-0 text-left">Program / Standar Nasional (SNP)</th>
                            <th className="top-0 w-40 text-right">Total Realisasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className="text-center font-mono font-bold">{r.no_urut}</td>
                                <td className={`font-semibold ${theme.heading}`}>{r.program_kegiatan}</td>
                                <td className="sikas-num text-right font-extrabold">{formatRupiah(r.total_kegiatan)}</td>
                            </tr>
                        ))}
                        <tr className={`font-extrabold ${theme.tableHead}`}>
                            <td colSpan={2} className="text-right uppercase">Total Realisasi</td>
                            <td className="sikas-num text-right">{formatRupiah(data.total_realisasi)}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function RekapRealisasiLk2Block({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
    compact = false,
}: {
    data: RekapRealisasiLk2Data;
    compact?: boolean;
} & RekapControlProps) {
    const r = data.realisasi;
    const options: ApexOptions = {
        chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[0], theme.palette[2], theme.palette[3], theme.palette[4]],
        labels: ['Pakai Habis', 'Barang & Jasa', 'Modal Peralatan', 'Modal Aset Lain'],
        legend: { position: 'bottom', labels: { colors: theme.chartTextColor } },
        tooltip: { theme: theme.chartMode, y: { formatter: (v) => formatRupiah(v) } },
    };

    const items = [
        { label: 'Belanja Pakai Habis (5.1.02.01)', value: r.pakai_habis },
        { label: 'Belanja Barang & Jasa (5.1.02.02-04)', value: r.barang_jasa },
        { label: 'Modal Peralatan & Mesin (5.2.02)', value: r.modal_peralatan },
        { label: 'Modal Aset Tetap Lainnya (5.2.05)', value: r.modal_aset_lain },
    ];

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                extraBadge={data.fase}
            />
            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`flex min-h-[220px] flex-col rounded-2xl p-4 ${theme.cardBg} ${compact ? '' : 'lg:col-span-6'}`}>
                    <div className={`text-xs font-extrabold ${theme.heading}`}>Distribusi Realisasi per Rekening (LK-2)</div>
                    <div className="min-h-[190px] flex-1">
                        <Chart
                            options={options}
                            series={[r.pakai_habis, r.barang_jasa, r.modal_peralatan, r.modal_aset_lain]}
                            type="donut"
                            height="100%"
                        />
                    </div>
                </div>
                <div className={`flex flex-col justify-between gap-2.5 rounded-2xl p-4 ${theme.cardBg} ${compact ? '' : 'lg:col-span-6'}`}>
                    <div className="space-y-2.5">
                        {items.map((it) => (
                            <div key={it.label} className={`flex items-center justify-between rounded-xl border p-3 ${theme.cardSubtleBg}`}>
                                <span className={`text-xs font-semibold ${theme.text}`}>{it.label}</span>
                                <span className={`sikas-num text-sm font-extrabold ${theme.heading}`}>{formatRupiah(it.value)}</span>
                            </div>
                        ))}
                    </div>
                    <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.lime}`}>
                        <div className="text-[10px] font-bold uppercase opacity-75">Total Realisasi ({data.fase})</div>
                        <div className="sikas-num mt-0.5 text-2xl font-extrabold">{formatRupiah(r.total)}</div>
                    </div>
                </div>
            </div>
        </div>
    );
}

// ─── 5. BHP & BHM ────────────────────────────────────────────────

export function BhpBhmBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: BhpBhmData;
} & RekapControlProps) {
    const [search, setSearch] = useState('');
    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.items;
        return data.items.filter(
            (i) =>
                i.uraian.toLowerCase().includes(q) ||
                i.kode_rekening.toLowerCase().includes(q) ||
                i.no_bukti.toLowerCase().includes(q),
        );
    }, [data.items, search]);

    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar
                theme={theme}
                reportConfig={reportConfig}
                onUpdateReportConfig={onUpdateReportConfig}
                readOnly={readOnly}
                resolvedVariantTitle={data.resolved_variant_title}
                showPeriodeType
                extraBadge={data.periode}
                search={search}
                onSearch={setSearch}
            />
            <div className="grid grid-cols-3 gap-2.5">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Jumlah Transaksi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.item_count} item</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Volume</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.total_volume.toLocaleString('id-ID')}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Nilai {data.type.toUpperCase()}</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_jumlah)}</div>
                </div>
            </div>

            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 w-24 text-center">Tanggal</th>
                            <th className="top-0 w-28 text-center">Rekening</th>
                            <th className="top-0 text-left">Uraian Barang</th>
                            <th className="top-0 w-20 text-right">Vol</th>
                            <th className="top-0 w-28 text-right">Harga</th>
                            <th className="top-0 w-32 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filtered.map((it, idx) => (
                            <tr key={idx} className={theme.tableRowHover}>
                                <td className="sikas-num text-center">{it.tanggal}</td>
                                <td className="text-center font-mono text-[10px]">{it.kode_rekening}</td>
                                <td className={theme.text}>{it.uraian}</td>
                                <td className="sikas-num text-right">{it.volume} {it.satuan}</td>
                                <td className="sikas-num text-right">{formatRupiah(it.harga_satuan)}</td>
                                <td className="sikas-num text-right font-bold">{formatRupiah(it.jumlah)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
