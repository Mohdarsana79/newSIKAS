import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import { AlertCircle, CheckCircle2, Wallet } from 'lucide-react';
import { formatPercent, formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import { RealisasiBkuData, RekapKasPajakData } from '../../types';

export function RealisasiBkuBlock({
    data,
    theme,
    compact = false,
}: {
    data: RealisasiBkuData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const options: ApexOptions = {
        chart: { type: 'bar', toolbar: { show: false }, background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[0], theme.palette[2]],
        plotOptions: { bar: { borderRadius: 5, columnWidth: '62%' } },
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
        tooltip: { theme: theme.chartMode, y: { formatter: (v) => formatRupiah(v) } },
        legend: { position: 'top', horizontalAlign: 'right', labels: { colors: theme.chartTextColor } },
    };

    const series = [
        { name: 'Rencana RKAS', data: data.months.map((m) => m.rencana) },
        { name: 'Realisasi BKU', data: data.months.map((m) => m.realisasi) },
    ];

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Pagu Anggaran</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.pagu, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Rencana RKAS</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_rencana, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi BKU</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_realisasi, compact)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Serapan Kumulatif</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatPercent(data.summary.persen_serapan)}</div>
                </div>
            </div>

            <div className={`flex min-h-[220px] flex-1 flex-col rounded-2xl p-4 ${theme.cardBg}`}>
                <div className={`mb-1 text-xs font-bold ${theme.heading}`}>
                    Rencana RKAS vs Realisasi Belanja Aktual BKU
                </div>
                <div className="min-h-[180px] flex-1">
                    <Chart options={options} series={series} type="bar" height="100%" />
                </div>
            </div>
        </div>
    );
}

export function RekapKasPajakBlock({
    data,
    theme,
    privacyMode,
    compact = false,
}: {
    data: RekapKasPajakData;
    theme: CanvasThemeConfig;
    privacyMode: boolean;
    compact?: boolean;
}) {
    const blurCls = privacyMode ? 'blur-[5px] transition hover:blur-0' : '';

    return (
        <div className={`grid h-full min-h-0 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
            {/* Kiri: Kas & Pajak */}
            <div className={`flex flex-col gap-3 ${compact ? '' : 'lg:col-span-5'}`}>
                <div className={`rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className="flex items-center gap-2">
                        <Wallet className="h-4 w-4 text-emerald-500" />
                        <span className={`text-xs font-bold ${theme.heading}`}>Posisi Kas Indikatif</span>
                    </div>
                    <div className={`sikas-num mt-2 text-2xl font-extrabold ${theme.heading}`}>
                        {formatRupiah(data.kas.saldo_kas_indikatif)}
                    </div>
                    <div className={`mt-3 grid grid-cols-2 gap-2 text-xs ${theme.muted}`}>
                        <div className={`rounded-xl border p-2.5 ${theme.cardSubtleBg}`}>
                            <div className="text-[10px] font-bold uppercase">Tunai</div>
                            <div className={`sikas-num mt-0.5 font-extrabold ${theme.heading}`}>{formatRupiah(data.kas.belanja_tunai, true)}</div>
                        </div>
                        <div className={`rounded-xl border p-2.5 ${theme.cardSubtleBg}`}>
                            <div className="text-[10px] font-bold uppercase">Non-Tunai</div>
                            <div className={`sikas-num mt-0.5 font-extrabold ${theme.heading}`}>{formatRupiah(data.kas.belanja_nontunai, true)}</div>
                        </div>
                    </div>
                </div>

                <div className={`flex-1 rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className="flex items-center justify-between">
                        <span className={`text-xs font-bold ${theme.heading}`}>Kepatuhan Pajak</span>
                        <span className={`sikas-num text-xs font-extrabold ${theme.text}`}>
                            {formatRupiah(data.pajak.total_pajak)}
                        </span>
                    </div>
                    <div className="mt-3 grid grid-cols-2 gap-2">
                        <div className={`rounded-xl border p-2.5 ${theme.kpiAccent.mint}`}>
                            <div className="flex items-center gap-1 text-[10px] font-bold uppercase">
                                <CheckCircle2 className="h-3 w-3" /> Terlapor
                            </div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold">{formatRupiah(data.pajak.sudah_lapor, true)}</div>
                        </div>
                        <div className={`rounded-xl border p-2.5 ${data.pajak.belum_lapor > 0 ? theme.kpiAccent.rose : theme.kpiAccent.primary}`}>
                            <div className="flex items-center gap-1 text-[10px] font-bold uppercase">
                                <AlertCircle className="h-3 w-3" /> Belum ({data.pajak.jumlah_transaksi_belum_lapor})
                            </div>
                            <div className="sikas-num mt-0.5 text-sm font-extrabold">{formatRupiah(data.pajak.belum_lapor, true)}</div>
                        </div>
                    </div>
                    {data.pajak.rincian.length > 0 && (
                        <div className="mt-3 space-y-1.5">
                            {data.pajak.rincian.slice(0, 4).map((rp) => (
                                <div key={rp.label} className={`flex items-center justify-between text-[11px] ${theme.text}`}>
                                    <span className="truncate font-medium">{rp.label}</span>
                                    <span className="sikas-num font-bold">{formatRupiah(rp.total)}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* Kanan: Top 8 Transaksi */}
            <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                <div className={`sticky top-0 z-10 border-b px-4 py-2.5 text-xs font-bold ${theme.tableHead} ${theme.divider}`}>
                    Transaksi Belanja Terbesar
                </div>
                <table className="w-full text-left text-xs">
                    <tbody className={`divide-y ${theme.divider}`}>
                        {data.top_transaksi.map((tx, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className="px-4 py-2.5">
                                    <div className={`font-semibold ${theme.heading}`}>{tx.uraian}</div>
                                    <div className={`mt-0.5 text-[10px] ${theme.muted}`}>
                                        {tx.tanggal} • <span className={blurCls}>{tx.toko}</span> • {tx.jenis_transaksi}
                                    </div>
                                </td>
                                <td className="px-2 py-2.5 text-right">
                                    {tx.status_pajak === 'terlapor' && (
                                        <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-600">
                                            Terlapor
                                        </span>
                                    )}
                                    {tx.status_pajak === 'belum_lapor' && (
                                        <span className="rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-bold text-rose-600">
                                            Belum Lapor
                                        </span>
                                    )}
                                </td>
                                <td className={`sikas-num px-4 py-2.5 text-right font-extrabold ${theme.heading}`}>
                                    {formatRupiah(tx.nominal)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
