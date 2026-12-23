import { useEffect, useMemo, useState } from 'react';
import { Check, Copy, Receipt, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';

export interface BastNotaBkuItem {
    id: number | string;
    nomor_nota?: string | null;
    tanggal?: string | null;
    uraian?: string | null;
    nominal?: number | string | null;
}

export interface BastNotaModalData {
    id: number | string;
    nomor_bast?: string | null;
    nomor_sp?: string | null;
    nomor_shp?: string | null;
    nomor_bap?: string | null;
    tanggal?: string | null;
    uraian?: string | null;
    nomor_nota_list?: string[] | null;
    nomor_nota_display?: string | null;
    bku_count?: number;
    bku_items?: BastNotaBkuItem[] | null;
    total_nominal?: number | string | null;
}

interface ModalNomorNotaBastProps {
    show: boolean;
    onClose: () => void;
    bast: BastNotaModalData | null;
    docNumberLabel?: string;
}

function formatRupiah(value: number | string | null | undefined): string {
    const numeric = Number(value ?? 0);
    if (!Number.isFinite(numeric)) return 'Rp 0';
    return 'Rp ' + numeric.toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

export default function ModalNomorNotaBast({
    show,
    onClose,
    bast,
    docNumberLabel = 'No. BAST',
}: ModalNomorNotaBastProps) {
    const [copiedNota, setCopiedNota] = useState<string | null>(null);

    useEffect(() => {
        if (!show) {
            setCopiedNota(null);
        }
    }, [show, bast?.id]);

    const bkuItems = useMemo<BastNotaBkuItem[]>(() => {
        return Array.isArray(bast?.bku_items) ? bast.bku_items : [];
    }, [bast]);

    const uniqueNotas = useMemo<string[]>(() => {
        const result: string[] = [];
        const addNota = (raw: string | null | undefined) => {
            const trimmed = raw != null ? String(raw).trim() : '';
            if (trimmed !== '' && trimmed !== '-' && !result.includes(trimmed)) {
                result.push(trimmed);
            }
        };

        if (Array.isArray(bast?.nomor_nota_list)) {
            bast.nomor_nota_list.forEach(addNota);
        }
        bkuItems.forEach((item) => addNota(item.nomor_nota));

        return result;
    }, [bast, bkuItems]);

    const totalNominal = useMemo(() => {
        if (bast?.total_nominal != null) {
            return Number(bast.total_nominal) || 0;
        }
        return bkuItems.reduce((sum, item) => sum + (Number(item.nominal ?? 0) || 0), 0);
    }, [bast?.total_nominal, bkuItems]);

    const handleCopyNota = async (nota: string) => {
        try {
            await navigator.clipboard?.writeText(nota);
            setCopiedNota(nota);
            window.setTimeout(() => {
                setCopiedNota((prev) => (prev === nota ? null : prev));
            }, 1500);
        } catch {
            // Abaikan bila clipboard tidak tersedia di konteks non-HTTPS
        }
    };

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="2xl"
            ariaLabelledBy="bast-nota-modal-title"
            ariaDescribedBy="bast-nota-modal-desc"
        >
            <div className="relative flex max-h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:max-h-[calc(100dvh-3rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <div className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                    <div className="absolute -right-12 -top-16 h-44 w-44 rounded-full bg-pastel-lavender/75 blur-3xl dark:bg-brand-500/15" />
                    <div className="absolute -bottom-16 -left-12 h-40 w-40 rounded-full bg-lime-200/50 blur-3xl dark:bg-lime-400/10" />
                </div>

                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone="violet" size="md">
                            <Receipt />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="bast-nota-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Daftar Nomor Nota
                                </h2>
                                <StatusBadge tone="violet" dot={false}>
                                    {uniqueNotas.length} Nota
                                </StatusBadge>
                                {bkuItems.length > 1 && (
                                    <StatusBadge tone="info" dot={false}>
                                        {bkuItems.length} BKU
                                    </StatusBadge>
                                )}
                            </div>
                            <p
                                id="bast-nota-modal-desc"
                                className="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400"
                            >
                                {docNumberLabel}: {bast?.nomor_bast || bast?.nomor_sp || bast?.nomor_shp || bast?.nomor_bap || '-'} · {bast?.tanggal || '-'}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                    {uniqueNotas.length > 0 && (
                        <div className="rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                            <p className="mb-2.5 text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                Ringkasan Nomor Nota
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {uniqueNotas.map((nota) => {
                                    const isCopied = copiedNota === nota;
                                    return (
                                        <button
                                            key={nota}
                                            type="button"
                                            onClick={() => handleCopyNota(nota)}
                                            title="Klik untuk menyalin nomor nota"
                                            className="inline-flex items-center gap-1.5 rounded-xl border border-brand-200/80 bg-white px-3 py-1.5 font-mono text-[11.5px] font-bold text-slate-800 shadow-sm transition hover:border-brand-300 hover:bg-brand-50/60 dark:border-white/15 dark:bg-white/5 dark:text-slate-100 dark:hover:bg-white/10"
                                        >
                                            <span>{nota}</span>
                                            {isCopied ? (
                                                <Check className="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                                            ) : (
                                                <Copy className="h-3.5 w-3.5 text-slate-400" />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {bkuItems.length > 0 ? (
                        <div className="overflow-hidden rounded-[20px] border border-slate-200/80 bg-white dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="sikas-scroll max-h-72 overflow-auto">
                                <table className="min-w-full divide-y divide-slate-100 text-[12px] dark:divide-white/10">
                                    <thead className="sticky top-0 bg-slate-50/95 text-[10px] font-extrabold uppercase tracking-[0.1em] text-slate-500 backdrop-blur-sm dark:bg-[#1E1A2D]/95 dark:text-slate-400">
                                        <tr>
                                            <th className="px-3.5 py-2.5 text-left">No</th>
                                            <th className="px-3.5 py-2.5 text-left">No. Nota</th>
                                            <th className="px-3.5 py-2.5 text-left">Tanggal</th>
                                            <th className="px-3.5 py-2.5 text-left">Uraian BKU</th>
                                            <th className="px-3.5 py-2.5 text-right">Nominal</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                        {bkuItems.map((item, idx) => (
                                            <tr key={`${item.id}-${idx}`} className="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                                <td className="text-sikas-num px-3.5 py-2.5 font-semibold text-slate-500 dark:text-slate-400">
                                                    {idx + 1}
                                                </td>
                                                <td className="whitespace-nowrap px-3.5 py-2.5">
                                                    <span className="inline-flex rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                        {item.nomor_nota || '-'}
                                                    </span>
                                                </td>
                                                <td className="text-sikas-num whitespace-nowrap px-3.5 py-2.5 text-slate-600 dark:text-slate-300">
                                                    {item.tanggal || '-'}
                                                </td>
                                                <td className="px-3.5 py-2.5 font-medium text-slate-800 dark:text-slate-100">
                                                    {item.uraian || '-'}
                                                </td>
                                                <td className="text-sikas-num whitespace-nowrap px-3.5 py-2.5 text-right font-bold text-slate-900 dark:text-white">
                                                    {formatRupiah(item.nominal)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot className="border-t border-slate-200/80 bg-slate-50/80 dark:border-white/10 dark:bg-white/[0.04]">
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="px-3.5 py-2.5 text-right text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300"
                                            >
                                                Total
                                            </td>
                                            <td className="text-sikas-num whitespace-nowrap px-3.5 py-2.5 text-right text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                {formatRupiah(totalNominal)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    ) : uniqueNotas.length === 0 ? (
                        <div className="rounded-[20px] border border-dashed border-slate-200 px-4 py-8 text-center text-[12px] font-semibold text-slate-400 dark:border-white/10 dark:text-slate-500">
                            Tidak ada nomor nota tercatat pada dokumen ini.
                        </div>
                    ) : null}
                </div>

                {/* Footer */}
                <div className="relative flex shrink-0 items-center justify-end border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                    <SecondaryButton type="button" onClick={onClose}>
                        Tutup
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
