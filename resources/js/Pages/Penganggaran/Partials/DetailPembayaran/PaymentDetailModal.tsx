import { useEffect, useState } from 'react';
import { Check, Copy, Receipt, ShieldCheck, Wallet, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import StatusBadge from '@/Components/ui/StatusBadge';
import {
    RecipientPaymentGroup,
    copyTextToClipboard,
    formatNumberId,
    formatRupiah,
    getAvatarToneClass,
    getRecipientInitials,
    hasDisplayValue,
} from './types';

interface PaymentDetailModalProps {
    recipient: RecipientPaymentGroup | null;
    onClose: () => void;
}

export default function PaymentDetailModal({ recipient, onClose }: PaymentDetailModalProps) {
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        setCopied(false);
    }, [recipient?.key]);

    const handleCopy = async () => {
        if (!recipient) return;
        const ok = await copyTextToClipboard(recipient.nomor_rekening);
        if (!ok) return;
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1600);
    };

    return (
        <Modal show={Boolean(recipient)} onClose={onClose} maxWidth="4xl">
            {recipient && (
                <div className="p-5 sm:p-6">
                    {/* Header Neo-Bento */}
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4 dark:border-white/10">
                        <div className="flex min-w-0 items-center gap-3.5">
                            <span
                                className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-sm font-black ring-1 ${getAvatarToneClass(
                                    recipient.nama_penerima,
                                    recipient.is_unassigned,
                                )}`}
                            >
                                {getRecipientInitials(recipient.nama_penerima)}
                            </span>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="truncate text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">
                                        {recipient.nama_penerima}
                                    </h3>
                                    {hasDisplayValue(recipient.bank) && (
                                        <StatusBadge tone="info" dot={false}>
                                            {recipient.bank}
                                        </StatusBadge>
                                    )}
                                    {recipient.is_unassigned && (
                                        <StatusBadge tone="warning" dot={false}>
                                            Tanpa Rekening
                                        </StatusBadge>
                                    )}
                                </div>
                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    <span className="font-mono font-bold text-slate-700 dark:text-slate-200">
                                        {recipient.nomor_rekening}
                                    </span>
                                    {hasDisplayValue(recipient.nomor_rekening) && (
                                        <button
                                            type="button"
                                            onClick={handleCopy}
                                            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10.5px] font-bold text-slate-600 transition hover:border-brand-300 hover:text-brand-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300"
                                        >
                                            {copied ? (
                                                <>
                                                    <Check className="h-3 w-3 text-mint" />
                                                    Tersalin
                                                </>
                                            ) : (
                                                <>
                                                    <Copy className="h-3 w-3" />
                                                    Salin
                                                </>
                                            )}
                                        </button>
                                    )}
                                    {hasDisplayValue(recipient.jabatan) && <span>• {recipient.jabatan}</span>}
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={onClose}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10"
                            aria-label="Tutup modal"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    </div>

                    {/* 3 Kartu Ringkasan Mini */}
                    <div className="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <div className="rounded-2xl border border-brand-200/60 bg-pastel-lavender/45 px-4 py-3 dark:border-brand-400/20 dark:bg-brand-500/10">
                            <div className="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-brand-700 dark:text-brand-300">
                                <Wallet className="h-3.5 w-3.5" />
                                Penghasilan (Bruto)
                            </div>
                            <p className="text-sikas-num mt-1 text-lg font-black text-slate-900 dark:text-white">
                                {formatRupiah(recipient.penghasilan)}
                            </p>
                            <p className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                {recipient.item_count} item · {recipient.months.join(', ')}
                            </p>
                        </div>

                        <div className="rounded-2xl border border-amber-200/70 bg-pastel-amber/50 px-4 py-3 dark:border-amber-400/20 dark:bg-amber-400/10">
                            <div className="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                                <Receipt className="h-3.5 w-3.5" />
                                Total Pajak
                            </div>
                            <p className="text-sikas-num mt-1 text-lg font-black text-amber-700 dark:text-amber-300">
                                {formatRupiah(recipient.pajak)}
                            </p>
                            <p className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                PPN {formatNumberId(recipient.pot_ppn)} · PPh23 {formatNumberId(recipient.pot_pph23)} · PPh21{' '}
                                {formatNumberId(recipient.pot_pph21)}
                            </p>
                        </div>

                        <div className="rounded-2xl border border-emerald-200/70 bg-pastel-mint/60 px-4 py-3 dark:border-mint/20 dark:bg-mint/10">
                            <div className="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 dark:text-mint">
                                <ShieldCheck className="h-3.5 w-3.5" />
                                Diterima Bersih
                            </div>
                            <p className="text-sikas-num mt-1 text-lg font-black text-emerald-700 dark:text-mint">
                                {formatRupiah(recipient.diterima)}
                            </p>
                            <p className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                Net transfer ke rekening penerima
                            </p>
                        </div>
                    </div>

                    {/* Tabel Rincian Item Kegiatan */}
                    <div className="mt-4 max-h-[52vh] overflow-auto rounded-2xl border border-slate-200/90 dark:border-white/10">
                        <table className="min-w-full divide-y divide-slate-200/80 text-xs dark:divide-white/10">
                            <thead className="sticky top-0 bg-slate-50/95 backdrop-blur dark:bg-[#1B1829]">
                                <tr>
                                    <th className="px-3.5 py-3 text-left font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Bulan
                                    </th>
                                    <th className="px-3.5 py-3 text-left font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Kode Rekening
                                    </th>
                                    <th className="px-3.5 py-3 text-left font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Uraian Belanja
                                    </th>
                                    <th className="px-3.5 py-3 text-right font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Penghasilan
                                    </th>
                                    <th className="px-3.5 py-3 text-right font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        PPN
                                    </th>
                                    <th className="px-3.5 py-3 text-right font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        PPh 23
                                    </th>
                                    <th className="px-3.5 py-3 text-right font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        PPh 21
                                    </th>
                                    <th className="px-3.5 py-3 text-right font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Diterima
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-[#15131F]">
                                {recipient.items.map((item) => (
                                    <tr key={item.id} className="hover:bg-slate-50/80 dark:hover:bg-white/[0.03]">
                                        <td className="px-3.5 py-2.5 font-bold text-slate-700 dark:text-slate-200">
                                            {item.bulan}
                                        </td>
                                        <td className="px-3.5 py-2.5 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                            {item.kode_rekening}
                                        </td>
                                        <td className="px-3.5 py-2.5 font-semibold text-slate-900 dark:text-white">
                                            {item.uraian}
                                        </td>
                                        <td className="text-sikas-num px-3.5 py-2.5 text-right font-bold text-slate-900 dark:text-white">
                                            {formatNumberId(item.penghasilan)}
                                        </td>
                                        <td className="text-sikas-num px-3.5 py-2.5 text-right text-amber-600 dark:text-amber-400">
                                            {item.pot_ppn > 0 ? formatNumberId(item.pot_ppn) : '-'}
                                        </td>
                                        <td className="text-sikas-num px-3.5 py-2.5 text-right text-amber-600 dark:text-amber-400">
                                            {item.pot_pph23 > 0 ? formatNumberId(item.pot_pph23) : '-'}
                                        </td>
                                        <td className="text-sikas-num px-3.5 py-2.5 text-right text-amber-600 dark:text-amber-400">
                                            {item.pot_pph21 > 0 ? formatNumberId(item.pot_pph21) : '-'}
                                        </td>
                                        <td className="text-sikas-num px-3.5 py-2.5 text-right font-extrabold text-emerald-600 dark:text-emerald-400">
                                            {formatNumberId(item.diterima)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="bg-slate-50 font-extrabold dark:bg-white/[0.06]">
                                <tr>
                                    <td colSpan={3} className="px-3.5 py-3 text-right uppercase tracking-wider">
                                        Subtotal ({recipient.item_count} Item)
                                    </td>
                                    <td className="text-sikas-num px-3.5 py-3 text-right">
                                        {formatNumberId(recipient.penghasilan)}
                                    </td>
                                    <td className="text-sikas-num px-3.5 py-3 text-right text-amber-600 dark:text-amber-400">
                                        {formatNumberId(recipient.pot_ppn)}
                                    </td>
                                    <td className="text-sikas-num px-3.5 py-3 text-right text-amber-600 dark:text-amber-400">
                                        {formatNumberId(recipient.pot_pph23)}
                                    </td>
                                    <td className="text-sikas-num px-3.5 py-3 text-right text-amber-600 dark:text-amber-400">
                                        {formatNumberId(recipient.pot_pph21)}
                                    </td>
                                    <td className="text-sikas-num px-3.5 py-3 text-right text-emerald-600 dark:text-emerald-400">
                                        {formatNumberId(recipient.diterima)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            )}
        </Modal>
    );
}
