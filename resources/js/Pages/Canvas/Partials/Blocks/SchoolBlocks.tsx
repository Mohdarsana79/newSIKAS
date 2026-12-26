import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import { AlertTriangle, Boxes, ClipboardCheck, Sparkles } from 'lucide-react';
import { formatPercent, formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import { RingkasanPbdData, RingkasanSarprasData } from '../../types';

export function RingkasanPbdBlock({
    data,
    theme,
    compact = false,
}: {
    data: RingkasanPbdData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Rapor Pendidikan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">
                        Thn {data.plan.tahun_rapor} → {data.plan.tahun_perencanaan}
                    </div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Capaian Indikator</div>
                    <div className="sikas-num mt-0.5 text-sm font-extrabold">
                        {data.indicators.baik} Baik • {data.indicators.sedang} Sdg • {data.indicators.kurang} Krg
                    </div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Kegiatan Benahi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">
                        {data.rkjp.jumlah_rkjp} ({data.rkjp.butuh_biaya_count} berbiaya)
                    </div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Rancangan ARKAS</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">
                        {formatRupiah(data.arkas.total_estimasi, compact)}
                    </div>
                </div>
            </div>

            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl p-4 ${theme.cardBg} ${compact ? '' : 'lg:col-span-5'}`}>
                    <div className="mb-2.5 flex items-center gap-2">
                        <ClipboardCheck className="h-4 w-4 text-indigo-500" />
                        <span className={`text-xs font-bold ${theme.heading}`}>Indikator Prioritas Rapor</span>
                    </div>
                    <div className="space-y-2">
                        {data.indicators.priority.map((ind, i) => (
                            <div key={i} className={`rounded-xl border p-2.5 ${theme.cardSubtleBg}`}>
                                <div className="flex items-start justify-between gap-2">
                                    <span className={`text-xs font-bold ${theme.heading}`}>
                                        {ind.kode} • {ind.nama}
                                    </span>
                                    <span className={`sikas-num shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold ${theme.badgeBg}`}>
                                        {ind.skor}
                                    </span>
                                </div>
                                <div className={`mt-1 text-[10px] font-semibold ${theme.muted}`}>
                                    {ind.capaian_label}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl p-4 ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                    <div className="mb-2.5 flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <Sparkles className="h-4 w-4 text-lime-500" />
                            <span className={`text-xs font-bold ${theme.heading}`}>Kegiatan Benahi Prioritas (RKJP/RKT)</span>
                        </div>
                        <span className={`text-[10px] font-bold uppercase ${theme.muted}`}>
                            {data.arkas.jumlah_arkas} item LK ARKAS
                        </span>
                    </div>
                    <div className="space-y-2">
                        {data.rkjp.top_benahi.map((b, i) => (
                            <div key={i} className={`rounded-xl border p-3 ${theme.cardSubtleBg}`}>
                                <div className="flex items-center justify-between gap-2">
                                    <span className={`text-xs font-bold ${theme.heading}`}>{b.kegiatan_benahi}</span>
                                    <span
                                        className={`shrink-0 rounded-full px-2 py-0.5 text-[9.5px] font-bold uppercase ${
                                            b.butuh_biaya
                                                ? 'bg-lime-400/25 text-lime-700'
                                                : 'bg-slate-500/15 text-slate-500'
                                        }`}
                                    >
                                        {b.butuh_biaya ? 'Berbiaya' : 'Non-Biaya'}
                                    </span>
                                </div>
                                <div className={`mt-1 line-clamp-1 text-[11px] ${theme.muted}`}>
                                    Akar masalah: {b.akar_masalah}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}

export function RingkasanSarprasBlock({
    data,
    theme,
    compact = false,
}: {
    data: RingkasanSarprasData;
    theme: CanvasThemeConfig;
    compact?: boolean;
}) {
    const options: ApexOptions = {
        chart: { type: 'bar', stacked: true, toolbar: { show: false }, background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: ['#10B981', '#F59E0B', '#EF4444'],
        plotOptions: { bar: { borderRadius: 4, columnWidth: '58%' } },
        dataLabels: { enabled: false },
        grid: { borderColor: theme.chartGridColor, strokeDashArray: 4 },
        xaxis: {
            categories: data.by_kib.map((k) => k.short),
            labels: { style: { colors: theme.chartTextColor, fontSize: '10px', fontWeight: 700 } },
        },
        yaxis: {
            labels: { style: { colors: theme.chartTextColor, fontSize: '10px' } },
        },
        tooltip: { theme: theme.chartMode },
        legend: { position: 'top', horizontalAlign: 'right', labels: { colors: theme.chartTextColor } },
    };

    const series = [
        { name: 'Baik', data: data.by_kib.map((k) => k.baik) },
        { name: 'Rusak Ringan', data: data.by_kib.map((k) => k.rusak_ringan) },
        { name: 'Rusak Berat', data: data.by_kib.map((k) => k.rusak_berat) },
    ];

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Ruangan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.total_ruangan}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Unit Aset</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.total_unit.toLocaleString('id-ID')}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Kondisi Baik</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatPercent(data.summary.persen_baik)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Nilai Perolehan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_nilai_perolehan, true)}</div>
                </div>
            </div>

            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`flex min-h-[200px] flex-col rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                    <div className="flex items-center gap-2">
                        <Boxes className="h-4 w-4 text-emerald-500" />
                        <span className={`text-xs font-bold ${theme.heading}`}>Sebaran Kondisi Aset per Kategori KIB</span>
                    </div>
                    <div className="min-h-[160px] flex-1">
                        <Chart options={options} series={series} type="bar" height="100%" />
                    </div>
                </div>

                <div className={`sikas-scroll min-h-0 space-y-3 overflow-auto rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-5'}`}>
                    <div>
                        <div className="mb-1.5 flex items-center gap-1.5 text-xs font-bold text-rose-500">
                            <AlertTriangle className="h-3.5 w-3.5" /> Prioritas Rusak Berat
                        </div>
                        {data.rusak_berat_top.length === 0 ? (
                            <div className={`rounded-xl border border-dashed p-2.5 text-[11px] ${theme.border} ${theme.muted}`}>
                                Tidak ada aset tercatat rusak berat.
                            </div>
                        ) : (
                            <div className="space-y-1.5">
                                {data.rusak_berat_top.slice(0, 4).map((rb, i) => (
                                    <div key={i} className={`flex items-center justify-between gap-2 rounded-xl border px-2.5 py-1.5 ${theme.cardSubtleBg}`}>
                                        <div className="min-w-0">
                                            <div className={`truncate text-[11px] font-bold ${theme.heading}`}>{rb.nama_barang}</div>
                                            <div className={`text-[10px] ${theme.muted}`}>{rb.ruangan} • {rb.kategori}</div>
                                        </div>
                                        <span className="sikas-num shrink-0 rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-extrabold text-rose-600">
                                            {rb.jumlah_rb} RB
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className={`border-t pt-2.5 ${theme.divider}`}>
                        <div className="flex items-center justify-between">
                            <span className={`text-xs font-bold ${theme.heading}`}>Usulan Kebutuhan ({data.kebutuhan.jumlah_usulan})</span>
                            <span className={`sikas-num text-[11px] font-extrabold ${theme.text}`}>
                                {formatRupiah(data.kebutuhan.total_estimasi, true)}
                            </span>
                        </div>
                        <div className="mt-1.5 space-y-1">
                            {data.kebutuhan.top_usulan.slice(0, 3).map((u, i) => (
                                <div key={i} className={`flex items-center justify-between text-[11px] ${theme.text}`}>
                                    <span className="truncate font-medium">{u.nama_kebutuhan}</span>
                                    <span className="sikas-num shrink-0 font-bold">{formatRupiah(u.estimasi_total, true)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
