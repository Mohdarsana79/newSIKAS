import { AnimatePresence, motion } from 'framer-motion';
import { Banknote, Building2, FileSpreadsheet, X } from 'lucide-react';
import { formatRupiah } from '../catalog';
import { CanvasDrilldownPayload } from '../types';

interface CanvasDrilldownModalProps {
    payload: CanvasDrilldownPayload | null;
    privacyMode: boolean;
    onClose: () => void;
}

export default function CanvasDrilldownModal({
    payload,
    privacyMode,
    onClose,
}: CanvasDrilldownModalProps) {
    return (
        <AnimatePresence>
            {payload && (
                <motion.div
                    initial={{ opacity: 0 }}
                    animate={{ opacity: 1 }}
                    exit={{ opacity: 0 }}
                    transition={{ duration: 0.16 }}
                    className="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm dark:bg-black/75"
                    onClick={onClose}
                >
                    <motion.div
                        initial={{ opacity: 0, scale: 0.96, y: 12 }}
                        animate={{ opacity: 1, scale: 1, y: 0 }}
                        exit={{ opacity: 0, scale: 0.96, y: 10 }}
                        transition={{ duration: 0.2, ease: 'easeOut' }}
                        className="sikas-canvas-font flex max-h-[85vh] w-full max-w-4xl flex-col overflow-hidden rounded-[28px] border border-slate-200 bg-white shadow-2xl dark:border-white/10 dark:bg-[#15131f]"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {/* Header Neo-Bento */}
                        <div className="sikas-canvas-hero flex items-start justify-between gap-4 rounded-none px-6 py-5 text-white">
                            <div className="flex items-start gap-3">
                                <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-lime-400 text-slate-950 shadow">
                                    {payload.type === 'rka_activity' ? (
                                        <FileSpreadsheet className="h-5 w-5" />
                                    ) : (
                                        <Banknote className="h-5 w-5" />
                                    )}
                                </div>
                                <div>
                                    <span className="inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-lime-300">
                                        {payload.type === 'rka_activity'
                                            ? `Rincian Kegiatan • ${payload.kode}`
                                            : 'Rincian Pencairan Penerima'}
                                    </span>
                                    <h3
                                        className={`mt-1 text-lg font-extrabold leading-snug ${
                                            payload.type === 'payment_recipient' && privacyMode
                                                ? 'blur-[5px] transition hover:blur-0'
                                                : ''
                                        }`}
                                    >
                                        {payload.title}
                                    </h3>
                                    {payload.type === 'payment_recipient' && (
                                        <p className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-white/75">
                                            <span className="inline-flex items-center gap-1">
                                                <Building2 className="h-3.5 w-3.5" />
                                                {payload.recipient.bank}
                                            </span>
                                            <span>•</span>
                                            <span
                                                className={`sikas-num font-semibold ${
                                                    privacyMode ? 'blur-[5px] transition hover:blur-0' : ''
                                                }`}
                                            >
                                                Rek: {payload.recipient.nomor_rekening}
                                            </span>
                                            {payload.recipient.jabatan !== '-' && (
                                                <>
                                                    <span>•</span>
                                                    <span>{payload.recipient.jabatan}</span>
                                                </>
                                            )}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white/80 transition hover:bg-white/20 hover:text-white"
                                aria-label="Tutup rincian"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        {/* Body */}
                        <div className="sikas-scroll flex-1 overflow-auto p-6">
                            {payload.type === 'rka_activity' ? (
                                <div className="space-y-4">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 dark:border-white/10 dark:bg-[#1d1b2d]">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                Tahap 1
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-slate-900 dark:text-white">
                                                {formatRupiah(payload.kegiatan.tahap1)}
                                            </div>
                                        </div>
                                        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 dark:border-white/10 dark:bg-[#1d1b2d]">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                Tahap 2
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-slate-900 dark:text-white">
                                                {formatRupiah(payload.kegiatan.tahap2)}
                                            </div>
                                        </div>
                                        <div className="rounded-2xl border border-lime-300 bg-lime-100/70 p-3.5 dark:border-lime-400/30 dark:bg-lime-400/15">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-lime-900/70 dark:text-lime-200/80">
                                                Total Anggaran
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-slate-950 dark:text-lime-200">
                                                {formatRupiah(payload.kegiatan.total)}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10">
                                        <table className="w-full text-left text-xs">
                                            <thead className="sticky top-0 z-20 bg-slate-100 text-[10px] font-bold uppercase tracking-wider text-slate-600 dark:bg-[#1d1b2d] dark:text-slate-300">
                                                <tr>
                                                    <th className="px-3.5 py-2.5">Uraian Belanja</th>
                                                    <th className="px-3 py-2.5">Rekening</th>
                                                    <th className="px-3 py-2.5">Bulan</th>
                                                    <th className="px-3 py-2.5 text-right">Volume</th>
                                                    <th className="px-3 py-2.5 text-right">Harga Satuan</th>
                                                    <th className="px-3.5 py-2.5 text-right">Jumlah</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/[0.06] dark:bg-[#15131f]">
                                                {payload.kegiatan.items.map((it, idx) => (
                                                    <tr key={idx} className="hover:bg-slate-50 dark:hover:bg-white/[0.04]">
                                                        <td className="px-3.5 py-2.5 font-medium text-slate-800 dark:text-slate-100">
                                                            {it.uraian}
                                                        </td>
                                                        <td className="px-3 py-2.5 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                                            {it.kode_rekening}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-slate-600 dark:text-slate-300">{it.bulan}</td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-700 dark:text-slate-300">
                                                            {it.jumlah} {it.satuan}
                                                        </td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-700 dark:text-slate-300">
                                                            {formatRupiah(it.harga_satuan)}
                                                        </td>
                                                        <td className="sikas-num px-3.5 py-2.5 text-right font-bold text-slate-900 dark:text-white">
                                                            {formatRupiah(it.total)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        <div className="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 dark:border-white/10 dark:bg-[#1d1b2d]">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                Bruto
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-slate-900 dark:text-white">
                                                {formatRupiah(payload.recipient.penghasilan)}
                                            </div>
                                        </div>
                                        <div className="rounded-2xl border border-rose-200 bg-rose-50 p-3.5 dark:border-rose-400/30 dark:bg-rose-500/15">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-200/80">
                                                Total Potongan Pajak
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-rose-800 dark:text-rose-200">
                                                {formatRupiah(payload.recipient.pajak)}
                                            </div>
                                        </div>
                                        <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-3.5 dark:border-emerald-400/30 dark:bg-emerald-500/15">
                                            <div className="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-200/80">
                                                Diterima (Netto)
                                            </div>
                                            <div className="sikas-num mt-1 text-lg font-extrabold text-emerald-900 dark:text-emerald-200">
                                                {formatRupiah(payload.recipient.diterima)}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10">
                                        <table className="w-full text-left text-xs">
                                            <thead className="sticky top-0 z-20 bg-slate-100 text-[10px] font-bold uppercase tracking-wider text-slate-600 dark:bg-[#1d1b2d] dark:text-slate-300">
                                                <tr>
                                                    <th className="px-3.5 py-2.5">Bulan</th>
                                                    <th className="px-3 py-2.5">Uraian</th>
                                                    <th className="px-3 py-2.5 text-right">Bruto</th>
                                                    <th className="px-3 py-2.5 text-right">PPN</th>
                                                    <th className="px-3 py-2.5 text-right">PPh 21</th>
                                                    <th className="px-3 py-2.5 text-right">PPh 23</th>
                                                    <th className="px-3.5 py-2.5 text-right">Netto</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/[0.06] dark:bg-[#15131f]">
                                                {payload.recipient.items.map((it, idx) => (
                                                    <tr key={idx} className="hover:bg-slate-50 dark:hover:bg-white/[0.04]">
                                                        <td className="px-3.5 py-2.5 font-semibold text-slate-700 dark:text-slate-300">
                                                            {it.bulan}
                                                        </td>
                                                        <td className="px-3 py-2.5 text-slate-800 dark:text-slate-100">
                                                            <div>{it.uraian}</div>
                                                            <div className="font-mono text-[10px] text-slate-400 dark:text-slate-500">
                                                                {it.kode_kegiatan} • {it.kode_rekening}
                                                            </div>
                                                        </td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-700 dark:text-slate-300">
                                                            {formatRupiah(it.penghasilan)}
                                                        </td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-500 dark:text-slate-400">
                                                            {formatRupiah(it.pot_ppn)}
                                                        </td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-500 dark:text-slate-400">
                                                            {formatRupiah(it.pot_pph21)}
                                                        </td>
                                                        <td className="sikas-num px-3 py-2.5 text-right text-slate-500 dark:text-slate-400">
                                                            {formatRupiah(it.pot_pph23)}
                                                        </td>
                                                        <td className="sikas-num px-3.5 py-2.5 text-right font-bold text-emerald-700 dark:text-emerald-400">
                                                            {formatRupiah(it.diterima)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}
                        </div>
                    </motion.div>
                </motion.div>
            )}
        </AnimatePresence>
    );
}
