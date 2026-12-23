import React, { useEffect, useMemo, useState } from 'react';
import Modal from '@/Components/Modal';
import axios from 'axios';
import useVariantRoute from '@/Hooks/useVariantRoute';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';

const FIELD_CLASS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export default function ModalDetailBast({
    show,
    onClose,
    bastData,
    canWrite = true,
}: {
    show: boolean;
    onClose: () => void;
    bastData: any;
    canWrite?: boolean;
}) {
    const vroute = useVariantRoute();
    const [updatingId, setUpdatingId] = useState<number | null>(null);
    const [kondisiValues, setKondisiValues] = useState<Record<number, string>>({});

    useEffect(() => {
        if (show) {
            setKondisiValues({});
        }
    }, [show, bastData?.id]);

    const detailItems = useMemo(() => {
        if (Array.isArray(bastData?.combined_items) && bastData.combined_items.length > 0) {
            return bastData.combined_items;
        }
        if (Array.isArray(bastData?.uraian_details) && bastData.uraian_details.length > 0) {
            return bastData.uraian_details.map((detail: any) => ({
                detail_id: detail.id,
                bku_id: detail.bku_id ?? null,
                bku_nomor_nota: detail.bku_nomor_nota ?? bastData?.nomor_nota_display ?? '-',
                bku_uraian: detail.bku_uraian ?? bastData?.uraian ?? '-',
                uraian: detail.uraian,
                volume: detail.volume,
                satuan: detail.satuan,
                kondisi: detail.kondisi || 'Baik',
                is_fallback: false,
            }));
        }
        return [];
    }, [bastData]);

    const handleKondisiChange = (id: number, value: string) => {
        if (!canWrite) return;
        setKondisiValues((prev) => ({ ...prev, [id]: value }));
    };

    const handleSaveKondisi = async (id: number) => {
        if (!canWrite) return;
        const kondisi = kondisiValues[id] ?? 'Baik';
        setUpdatingId(id);
        try {
            const { data } = await axios.post(vroute('bast.kondisi.update', { id }), { kondisi });
            if (data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: data.message, type: 'success' },
                    }),
                );
            }
        } catch (e) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'Gagal menyimpan kondisi', type: 'error' },
                }),
            );
        } finally {
            setUpdatingId(null);
        }
    };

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
                                    Detail Barang (BAST {bastData?.nomor_bast || 'Tanpa Nomor'})
                                </h2>
                                {bastData?.bku_count > 1 && (
                                    <StatusBadge tone="violet" dot={false}>
                                        {bastData.bku_count} BKU Gabungan
                                    </StatusBadge>
                                )}
                            </div>
                            <p className="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                Catat kondisi barang per rincian transaksi. No. Nota: {bastData?.nomor_nota_display || '-'}
                            </p>
                        </div>
                    </div>
                    <button onClick={onClose} className="sikas-icon-btn h-8 w-8" aria-label="Tutup detail">
                        <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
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
                                    <th className="text-left">Kondisi</th>
                                    {canWrite && <th className="text-left">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {detailItems.length > 0 ? (
                                    detailItems.map((item: any, idx: number) => {
                                        const hasDetailId = item.detail_id !== null && item.detail_id !== undefined;
                                        return (
                                            <tr key={hasDetailId ? `detail-${item.detail_id}` : `fallback-${item.bku_id}-${idx}`}>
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
                                                    {item.bku_uraian && (
                                                        <div className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                                            {item.bku_uraian}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="text-sikas-num whitespace-nowrap">
                                                    {item.volume} {item.satuan}
                                                </td>
                                                <td className="w-48">
                                                    {canWrite && hasDetailId ? (
                                                        <input
                                                            type="text"
                                                            className={FIELD_CLASS}
                                                            value={kondisiValues[item.detail_id] ?? item.kondisi ?? 'Baik'}
                                                            onChange={(e) => handleKondisiChange(item.detail_id, e.target.value)}
                                                        />
                                                    ) : (
                                                        <span className="text-[12px] font-semibold text-slate-700 dark:text-slate-200">
                                                            {item.kondisi || 'Baik'}
                                                        </span>
                                                    )}
                                                </td>
                                                {canWrite && (
                                                    <td>
                                                        {hasDetailId ? (
                                                            <PrimaryButton
                                                                onClick={() => handleSaveKondisi(item.detail_id)}
                                                                disabled={updatingId === item.detail_id}
                                                                className="!px-3 !py-1.5 !text-[10.5px]"
                                                            >
                                                                {updatingId === item.detail_id ? 'Menyimpan...' : 'Simpan'}
                                                            </PrimaryButton>
                                                        ) : (
                                                            <span className="text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                                                                Transaksi tunggal
                                                            </span>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={canWrite ? 6 : 5}
                                            className="px-6 py-8 text-center !text-[11.5px] font-medium text-slate-400 dark:text-slate-500"
                                        >
                                            Data BAST ini tidak memiliki rincian barang.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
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
