import { ArrowRight } from 'lucide-react';
import {
    PergeseranDiffItem,
    PergeseranUpdatedItem,
    formatRupiahId,
} from './pergeseranTypes';

interface RkasPergeseranDiffViewProps {
    added: PergeseranDiffItem[];
    updated: PergeseranUpdatedItem[];
    deleted: PergeseranDiffItem[];
}

export default function RkasPergeseranDiffView({
    added,
    updated,
    deleted,
}: RkasPergeseranDiffViewProps) {
    const totalChanges = added.length + updated.length + deleted.length;

    if (totalChanges === 0) {
        return (
            <p className="text-center text-[11px] font-medium text-slate-400">
                Tidak ada perubahan rincian item pada sesi ini.
            </p>
        );
    }

    return (
        <div className="space-y-3">
            {added.length > 0 && (
                <div>
                    <h4 className="mb-1.5 text-[10.5px] font-extrabold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                        Rincian Ditambahkan ({added.length})
                    </h4>
                    <div className="space-y-1.5">
                        {added.map((it) => (
                            <div
                                key={`add-${it.id}`}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200/70 bg-emerald-50/40 px-3 py-2 text-[11px] dark:border-emerald-400/20 dark:bg-emerald-500/10"
                            >
                                <div className="min-w-0">
                                    <div className="font-bold text-slate-800 dark:text-slate-100">
                                        {it.uraian}
                                    </div>
                                    <div className="text-[10px] text-slate-500 dark:text-slate-400">
                                        {it.bulan} · {it.rekening_nama} · {it.jumlah} {it.satuan} ×{' '}
                                        {formatRupiahId(it.harga_satuan)}
                                    </div>
                                </div>
                                <span className="shrink-0 text-sikas-num font-extrabold text-emerald-700 dark:text-emerald-300">
                                    +{formatRupiahId(it.total)}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {updated.length > 0 && (
                <div>
                    <h4 className="mb-1.5 text-[10.5px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                        Rincian Diubah ({updated.length})
                    </h4>
                    <div className="space-y-1.5">
                        {updated.map((upd) => (
                            <div
                                key={`upd-${upd.id}`}
                                className="rounded-xl border border-amber-200/70 bg-amber-50/40 px-3 py-2 text-[11px] dark:border-amber-400/20 dark:bg-amber-500/10"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-1.5 font-bold text-slate-800 dark:text-slate-100">
                                        {upd.before.uraian !== upd.after.uraian ? (
                                            <>
                                                <span className="line-through opacity-65">
                                                    {upd.before.uraian}
                                                </span>
                                                <ArrowRight className="h-3 w-3 text-amber-600" />
                                                <span>{upd.after.uraian}</span>
                                            </>
                                        ) : (
                                            <span>{upd.after.uraian}</span>
                                        )}
                                    </div>
                                    <span
                                        className={`text-sikas-num font-extrabold ${
                                            upd.delta_total >= 0
                                                ? 'text-emerald-700 dark:text-emerald-300'
                                                : 'text-rose-600 dark:text-rose-300'
                                        }`}
                                    >
                                        {upd.delta_total >= 0 ? '+' : '-'}
                                        {formatRupiahId(Math.abs(upd.delta_total))}
                                    </span>
                                </div>
                                <div className="mt-1 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-600 dark:text-slate-300">
                                    <span className="rounded bg-white/80 px-1.5 py-0.5 line-through opacity-75 dark:bg-white/5">
                                        {upd.before.bulan} · {upd.before.jumlah} {upd.before.satuan} ×{' '}
                                        {formatRupiahId(upd.before.harga_satuan)} ={' '}
                                        {formatRupiahId(upd.before.total)}
                                    </span>
                                    <ArrowRight className="h-3 w-3 shrink-0 text-amber-600" />
                                    <span className="rounded bg-white px-1.5 py-0.5 font-bold dark:bg-white/10">
                                        {upd.after.bulan} · {upd.after.jumlah} {upd.after.satuan} ×{' '}
                                        {formatRupiahId(upd.after.harga_satuan)} ={' '}
                                        {formatRupiahId(upd.after.total)}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {deleted.length > 0 && (
                <div>
                    <h4 className="mb-1.5 text-[10.5px] font-extrabold uppercase tracking-wider text-rose-700 dark:text-rose-300">
                        Rincian Dihapus ({deleted.length})
                    </h4>
                    <div className="space-y-1.5">
                        {deleted.map((it) => (
                            <div
                                key={`del-${it.id}`}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200/70 bg-rose-50/40 px-3 py-2 text-[11px] dark:border-rose-400/20 dark:bg-rose-500/10"
                            >
                                <div className="min-w-0">
                                    <div className="font-bold text-slate-800 line-through dark:text-slate-200">
                                        {it.uraian}
                                    </div>
                                    <div className="text-[10px] text-slate-500 dark:text-slate-400">
                                        {it.bulan} · {it.rekening_nama} · {it.jumlah} {it.satuan} ×{' '}
                                        {formatRupiahId(it.harga_satuan)}
                                    </div>
                                </div>
                                <span className="shrink-0 text-sikas-num font-extrabold text-rose-700 dark:text-rose-300">
                                    -{formatRupiahId(it.total)}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}
