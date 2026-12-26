import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import { CheckCircle2, FileCheck2, Users } from 'lucide-react';
import { formatRupiah } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    KelengkapanSpjData,
    LaporanLphData,
    LaporanSp2bData,
    LaporanSpmthData,
    LaporanSptjData,
    RingkasanPtkData,
    StatusStsData,
} from '../../types';
import { RekapControlProps, SlideReportToolbar } from './RekapitulasiBlocks';

export function LaporanSp2bBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: LaporanSp2bData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Pendapatan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_pendapatan)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Belanja</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_belanja)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Belanja Modal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_modal)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Saldo Akhir ({data.summary.count} dok)</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.saldo_akhir_terakhir)}</div>
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 text-left">Nomor SP2B</th>
                            <th className="top-0 text-center">Tanggal</th>
                            <th className="top-0 text-center">Periode</th>
                            <th className="top-0 text-right">Saldo Awal</th>
                            <th className="top-0 text-right">Pendapatan</th>
                            <th className="top-0 text-right">Belanja</th>
                            <th className="top-0 text-right">Saldo Akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className={`font-bold ${theme.heading}`}>
                                    <div>{r.nomor_sp2b}</div>
                                    <div className={`text-[9.5px] font-normal ${theme.muted}`}>{r.variant_label}</div>
                                </td>
                                <td className="sikas-num text-center">{r.tanggal_sp2b}</td>
                                <td className="text-center">{r.periode_label}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.saldo_awal)}</td>
                                <td className="sikas-num text-right text-emerald-600">{formatRupiah(r.pendapatan)}</td>
                                <td className="sikas-num text-right text-rose-600">{formatRupiah(r.belanja)}</td>
                                <td className="sikas-num text-right font-extrabold">{formatRupiah(r.saldo_akhir)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function LaporanSptjBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: LaporanSptjData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Penerimaan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_penerimaan)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Belanja</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_belanja)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sisa Kas Tunai</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.sisa_tunai)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sisa Dana Bank</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.sisa_bank)}</div>
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 text-left">Nomor SPTJ</th>
                            <th className="top-0 text-center">Tanggal</th>
                            <th className="top-0 text-center">Tahap</th>
                            <th className="top-0 text-right">Pegawai</th>
                            <th className="top-0 text-right">Barang &amp; Jasa</th>
                            <th className="top-0 text-right">Modal</th>
                            <th className="top-0 text-right">Sisa Bank</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className={`font-bold ${theme.heading}`}>
                                    <div>{r.nomor_sptj}</div>
                                    <div className={`text-[9.5px] font-normal ${theme.muted}`}>{r.variant_label}</div>
                                </td>
                                <td className="sikas-num text-center">{r.tanggal_sptj}</td>
                                <td className="text-center font-bold">Tahap {r.tahap}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.jenis_belanja_pegawai)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.jenis_belanja_barang_jasa)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.jenis_belanja_modal)}</td>
                                <td className="sikas-num text-right font-extrabold">{formatRupiah(r.sisa_dana_di_bank)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function LaporanSpmthBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: LaporanSpmthData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-3 gap-2.5">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi Lalu</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_realisasi_lalu)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi Ini</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_realisasi_ini)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sisa ({data.summary.count} dok)</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.sisa_terakhir)}</div>
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 text-left">Nomor Surat SPMTH</th>
                            <th className="top-0 text-center">Tanggal</th>
                            <th className="top-0 text-center">Tahap</th>
                            <th className="top-0 text-right">Realisasi Lalu</th>
                            <th className="top-0 text-right">Realisasi Ini</th>
                            <th className="top-0 text-right">Sisa</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className={`font-bold ${theme.heading}`}>
                                    <div>{r.nomor_surat}</div>
                                    <div className={`text-[9.5px] font-normal ${theme.muted}`}>{r.variant_label}</div>
                                </td>
                                <td className="sikas-num text-center">{r.tanggal_spmth}</td>
                                <td className="text-center font-bold">Tahap {r.tahap}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.realisasi_lalu)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.realisasi_ini)}</td>
                                <td className="sikas-num text-right font-extrabold">{formatRupiah(r.sisa)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function LaporanLphBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: LaporanLphData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-3 gap-2.5">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi Penerimaan</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.penerimaan_realisasi)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi Operasi</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_operasi_realisasi)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Realisasi Modal</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.belanja_modal_realisasi)}</div>
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 text-left">Nomor LPH</th>
                            <th className="top-0 text-center">Semester</th>
                            <th className="top-0 text-right">Penerimaan</th>
                            <th className="top-0 text-right">Belanja Operasi</th>
                            <th className="top-0 text-right">Modal Peralatan</th>
                            <th className="top-0 text-right">Modal Aset</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className={`font-bold ${theme.heading}`}>
                                    <div>{r.nomor_lph}</div>
                                    <div className={`text-[9.5px] font-normal ${theme.muted}`}>{r.variant_label} • {r.tanggal_lph}</div>
                                </td>
                                <td className="text-center font-bold">{r.semester}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.penerimaan_realisasi)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.belanja_operasi_realisasi)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.belanja_modal_peralatan_realisasi)}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.belanja_modal_aset_realisasi)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function StatusStsBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: StatusStsData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-2.5">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total STS ({data.summary.count})</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_sts)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sudah Dibayar</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.total_bayar)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.rose}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Sisa Belum Bayar</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{formatRupiah(data.summary.sisa_belum_bayar)}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Masuk BKP</div>
                    <div className="sikas-num mt-0.5 text-base font-extrabold">{data.summary.masuk_bkp_count} / {data.summary.count}</div>
                </div>
            </div>
            <div className={`sikas-scroll min-h-0 flex-1 overflow-auto rounded-2xl ${theme.cardBg}`}>
                <table className="sikas-report-table text-[11px]">
                    <thead className={theme.tableHead}>
                        <tr>
                            <th className="top-0 text-left">Nomor STS</th>
                            <th className="top-0 text-center">Tanggal Bayar</th>
                            <th className="top-0 text-right">Jumlah STS</th>
                            <th className="top-0 text-right">Dibayar</th>
                            <th className="top-0 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.rows.map((r, i) => (
                            <tr key={i} className={theme.tableRowHover}>
                                <td className={`font-bold ${theme.heading}`}>
                                    <div>{r.nomor_sts}</div>
                                    <div className={`text-[9.5px] font-normal ${theme.muted}`}>{r.variant_label}</div>
                                </td>
                                <td className="sikas-num text-center">{r.tanggal_bayar}</td>
                                <td className="sikas-num text-right">{formatRupiah(r.jumlah_sts)}</td>
                                <td className="sikas-num text-right font-bold">{formatRupiah(r.jumlah_bayar)}</td>
                                <td className="text-center">
                                    <span
                                        className={`inline-flex rounded-full px-2 py-0.5 text-[9.5px] font-bold uppercase ${
                                            r.status === 'lunas'
                                                ? 'bg-emerald-500/15 text-emerald-600'
                                                : r.status === 'sebagian'
                                                  ? 'bg-amber-500/15 text-amber-600'
                                                  : 'bg-rose-500/15 text-rose-600'
                                        }`}
                                    >
                                        {r.status}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function KelengkapanSpjBlock({
    data,
    theme,
    reportConfig,
    onUpdateReportConfig,
    readOnly,
}: {
    data: KelengkapanSpjData;
} & RekapControlProps) {
    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <SlideReportToolbar theme={theme} reportConfig={reportConfig} onUpdateReportConfig={onUpdateReportConfig} readOnly={readOnly} />
            <div className="grid grid-cols-3 gap-2.5">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total Dokumen SPJ</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.total_dokumen} dok</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Jenis Dokumen Aktif</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.jenis_aktif} / {data.summary.total_jenis}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Transaksi BKU Belanja</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.total_bku_belanja} tx</div>
                </div>
            </div>

            <div className="sikas-scroll grid min-h-0 flex-1 grid-cols-2 gap-2.5 overflow-auto sm:grid-cols-3 lg:grid-cols-4">
                {data.categories.map((cat) => (
                    <div key={cat.key} className={`flex flex-col justify-between rounded-2xl p-3.5 ${theme.cardBg}`}>
                        <div className="flex items-start justify-between gap-2">
                            <span className={`text-xs font-extrabold ${theme.heading}`}>{cat.label}</span>
                            {cat.count > 0 ? (
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-500" />
                            ) : (
                                <FileCheck2 className={`h-4 w-4 shrink-0 opacity-35 ${theme.muted}`} />
                            )}
                        </div>
                        <div className={`mt-1 text-[10px] ${theme.muted}`}>{cat.keterangan}</div>
                        <div className={`sikas-num mt-3 text-2xl font-extrabold ${cat.count > 0 ? theme.heading : 'opacity-40'}`}>
                            {cat.count}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

export function RingkasanPtkBlock({
    data,
    theme,
    privacyMode,
}: {
    data: RingkasanPtkData;
    theme: CanvasThemeConfig;
    privacyMode: boolean;
}) {
    const blurCls = privacyMode ? 'blur-[5px] transition hover:blur-0' : '';
    const options: ApexOptions = {
        chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit' },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[0], theme.palette[2], theme.palette[3]],
        labels: ['Guru', 'Tendik', 'ASN / Kepsek'],
        legend: { position: 'bottom', labels: { colors: theme.chartTextColor } },
    };

    return (
        <div className="flex h-full min-h-0 flex-col gap-3">
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Total PTK ({data.tahun_used})</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.total} orang</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Guru / Pendidik</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.guru}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Tenaga Kependidikan</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.tendik}</div>
                </div>
                <div className={`rounded-2xl border p-3 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase opacity-75">Bersertifikasi</div>
                    <div className="sikas-num mt-0.5 text-lg font-extrabold">{data.summary.bersertifikasi}</div>
                </div>
            </div>

            <div className="grid min-h-0 flex-1 grid-cols-1 gap-3 lg:grid-cols-12">
                <div className={`flex min-h-[200px] flex-col rounded-2xl p-4 lg:col-span-4 ${theme.cardBg}`}>
                    <div className="flex items-center gap-2 text-xs font-extrabold">
                        <Users className="h-4 w-4 text-indigo-500" />
                        <span className={theme.heading}>Proporsi PTK</span>
                    </div>
                    <div className="min-h-[160px] flex-1">
                        <Chart
                            options={options}
                            series={[data.summary.guru, data.summary.tendik, data.summary.asn]}
                            type="donut"
                            height="100%"
                        />
                    </div>
                </div>
                <div className={`sikas-scroll min-h-0 overflow-auto rounded-2xl lg:col-span-8 ${theme.cardBg}`}>
                    <table className="sikas-report-table text-[11px]">
                        <thead className={theme.tableHead}>
                            <tr>
                                <th className="top-0 text-left">Nama PTK</th>
                                <th className="top-0 text-center">NUPTK</th>
                                <th className="top-0 text-left">Kategori</th>
                                <th className="top-0 text-center">Masa Kerja</th>
                                <th className="top-0 text-center">Sertifikasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.rows.map((p, i) => (
                                <tr key={i} className={theme.tableRowHover}>
                                    <td className={`font-bold ${theme.heading} ${blurCls}`}>{p.nama}</td>
                                    <td className={`sikas-num text-center font-mono text-[10px] ${blurCls}`}>{p.nuptk}</td>
                                    <td>{p.jenis_label}</td>
                                    <td className="sikas-num text-center">{p.masa_kerja}</td>
                                    <td className="text-center">
                                        {p.pernah_sertifikasi ? (
                                            <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[9.5px] font-bold text-emerald-600">Ya</span>
                                        ) : (
                                            <span className={`text-[10px] ${theme.muted}`}>-</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
