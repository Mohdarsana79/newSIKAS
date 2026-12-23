import React, { useMemo } from 'react';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';

export default function ModalDetailSuratPesanan({
    show,
    onClose,
    suratPesananData,
}: {
    show: boolean;
    onClose: () => void;
    suratPesananData: any;
}) {
    const detailItems = useMemo(() => {
        if (
            Array.isArray(suratPesananData?.combined_items) &&
            suratPesananData.combined_items.length > 0
        ) {
            return suratPesananData.combined_items;
        }
        if (
            Array.isArray(suratPesananData?.uraian_details) &&
            suratPesananData.uraian_details.length > 0
        ) {
            return suratPesananData.uraian_details.map((detail: any) => ({
                detail_id: detail.id,
                bku_id: detail.bku_id ?? null,
                bku_nomor_nota:
                    detail.bku_nomor_nota ?? suratPesananData?.nomor_nota_display ?? '-',
                bku_uraian: detail.bku_uraian ?? suratPesananData?.uraian ?? '-',
                uraian: detail.uraian,
                volume: detail.volume,
                satuan: detail.satuan,
                harga_satuan: detail.harga_satuan,
                subtotal: Number(detail.volume || 0) * Number(detail.harga_satuan || 0),
                is_fallback: false,
            }));
        }
        return [];
    }, [suratPesananData]);

    const totalKeseluruhan = useMemo(() => {
        if (detailItems.length > 0) {
            return detailItems.reduce((acc: number, item: any) => {
                const sub =
                    item.subtotal != null
                        ? Number(item.subtotal)
                        : Number(item.volume || 0) * Number(item.harga_satuan || 0);
                return acc + (Number.isFinite(sub) ? sub : 0);
            }, 0);
        }
        return Number(suratPesananData?.total_nominal || 0);
    }, [detailItems, suratPesananData?.total_nominal]);

    const isMultiBku = Number(suratPesananData?.bku_count || 0) > 1;

    return (
        <Modal show={show} onClose={onClose} maxWidth="5xl">
            <div className="relative overflow-hidden">
                <div className="pointer-events-none absolute -right-10 -top-20 h-44 w-44 rounded-full bg-sky/10 blur-3xl" />
                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="sky" size="md">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    strokeWidth={2}
                                    d="M4 6h16M4 12h16M4 18h10"
                                />
                            </svg>
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="truncate text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Detail Barang (Surat Pesanan{' '}
                                    {suratPesananData?.nomor_sp || 'Tanpa Nomor'})
                                </h2>
                                {isMultiBku && (
                                    <StatusBadge tone="violet" dot={false}>
                                        {suratPesananData.bku_count} BKU Gabungan
                                    </StatusBadge>
                                )}
                            </div>
                            <p className="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                Rincian barang beserta harga satuan dan total harga. No. Nota:{' '}
                                {suratPesananData?.nomor_nota_display || '-'}
                            </p>
                        </div>
                    </div>
                    <button
                        onClick={onClose}
                        className="sikas-icon-btn h-8 w-8"
                        aria-label="Tutup detail"
                    >
                        <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth={2}
                                d="M6 18L18 6M6 6l12 12"
                            />
                        </svg>
                    </button>
                </div>

                <div className="sikas-scroll max-h-[65vh] overflow-y-auto px-6 py-5">
                    <div className="bento-table-wrapper overflow-x-auto">
                        <table className="min-w-full">
                            <thead>
                                <tr>
                                    <th className="text-left">No</th>
                                    <th className="text-left">No. Nota</th>
                                    <th className="text-left">Nama Barang</th>
                                    <th className="text-left">Jumlah</th>
                                    <th className="text-right">Harga Satuan (Rp)</th>
                                    <th className="text-right">Total Harga (Rp)</th>
                                </tr>
                            </thead>
                            <tbody>
                                {detailItems.length > 0 ? (
                                    detailItems.map((item: any, idx: number) => {
                                        const hasDetailId =
                                            item.detail_id !== null && item.detail_id !== undefined;
                                        const harga = Number(item.harga_satuan || 0);
                                        const subtotal =
                                            item.subtotal != null
                                                ? Number(item.subtotal)
                                                : Number(item.volume || 0) * harga;

                                        return (
                                            <tr
                                                key={
                                                    hasDetailId
                                                        ? `sp-detail-${item.detail_id}`
                                                        : `sp-fallback-${item.bku_id}-${idx}`
                                                }
                                            >
                                                <td className="text-sikas-num">{idx + 1}</td>
                                                <td className="whitespace-nowrap">
                                                    <span
                                                        className="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[10.5px] font-bold text-slate-700 dark:bg-white/10 dark:text-slate-200"
                                                        title={item.bku_uraian || ''}
                                                    >
                                                        {item.bku_nomor_nota || '-'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <div className="font-semibold text-slate-800 dark:text-slate-100">
                                                        {item.uraian}
                                                    </div>
                                                    {(isMultiBku || item.is_fallback) &&
                                                        item.bku_uraian && (
                                                            <div className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                                                {item.bku_uraian}
                                                            </div>
                                                        )}
                                                </td>
                                                <td className="text-sikas-num whitespace-nowrap">
                                                    {item.volume} {item.satuan}
                                                </td>
                                                <td className="text-sikas-num text-right">
                                                    {new Intl.NumberFormat('id-ID').format(harga)}
                                                </td>
                                                <td className="text-sikas-num text-right">
                                                    {new Intl.NumberFormat('id-ID').format(subtotal)}
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-8 text-center !text-[11.5px] font-medium text-slate-400 dark:text-slate-500"
                                        >
                                            Data Surat Pesanan ini tidak memiliki rincian barang.
                                            BKU mungkin merupakan transaksi tunggal.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            {detailItems.length > 0 && (
                                <tfoot>
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="!text-[11.5px] text-right !font-extrabold !text-slate-900 dark:!text-white"
                                        >
                                            Total Keseluruhan
                                        </td>
                                        <td className="!text-[12px] text-right !font-extrabold !text-slate-900 text-sikas-num dark:!text-white">
                                            {new Intl.NumberFormat('id-ID').format(totalKeseluruhan)}
                                        </td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </div>

                <div className="flex justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                    <SecondaryButton onClick={onClose}>Tutup</SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
