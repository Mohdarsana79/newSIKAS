import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { ClipboardCheck, X } from 'lucide-react';
import type { ShpEditData, ShpRincianItem } from './ModalFormShp';

export default function ModalDetailShp({
    show,
    onClose,
    shpData,
}: {
    show: boolean;
    onClose: () => void;
    shpData: ShpEditData | null;
}) {
    const items: ShpRincianItem[] = Array.isArray(shpData?.rincian_items) ? shpData.rincian_items : [];
    const isMultiBku = Number(shpData?.bku_count || 0) > 1;

    return (
        <Modal show={show} onClose={onClose} maxWidth="5xl">
            <div className="relative overflow-hidden">
                <div className="pointer-events-none absolute -right-10 -top-20 h-44 w-44 rounded-full bg-mint/10 blur-3xl" />
                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="mint" size="md">
                            <ClipboardCheck />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="truncate text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Rincian Pemeriksaan (SHP {shpData?.nomor_shp || 'Tanpa Nomor'})
                                </h2>
                                {isMultiBku && (
                                    <StatusBadge tone="violet" dot={false}>
                                        {shpData?.bku_count} BKU Gabungan
                                    </StatusBadge>
                                )}
                            </div>
                            <p className="truncate text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                No. SP: {shpData?.nomor_sp || '-'} • Alokasi: {shpData?.alokasi_anggaran || '-'} • No. Nota:{' '}
                                {shpData?.nomor_nota_display || '-'}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="sikas-icon-btn h-8 w-8"
                        aria-label="Tutup detail SHP"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <div className="sikas-scroll max-h-[65vh] overflow-y-auto px-6 py-5">
                    <div className="bento-table-wrapper overflow-x-auto">
                        <table className="min-w-full">
                            <thead>
                                <tr>
                                    <th className="text-center">No</th>
                                    <th className="text-left">No. Nota</th>
                                    <th className="text-left">Nama Barang / Jasa</th>
                                    <th className="text-center">Jumlah</th>
                                    <th className="text-center">Spesifikasi</th>
                                    <th className="text-center">Kondisi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.length > 0 ? (
                                    items.map((item, idx) => (
                                        <tr key={`shp-detail-row-${idx}`}>
                                            <td className="text-sikas-num text-center">{idx + 1}</td>
                                            <td className="whitespace-nowrap">
                                                <span className="inline-flex rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[10.5px] font-bold text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                    {item.bku_nomor_nota || '-'}
                                                </span>
                                            </td>
                                            <td className="font-semibold text-slate-800 dark:text-slate-100">
                                                {item.nama}
                                            </td>
                                            <td className="text-sikas-num whitespace-nowrap text-center">
                                                {item.jumlah} {item.satuan}
                                            </td>
                                            <td className="text-center">
                                                <StatusBadge
                                                    tone={
                                                        String(item.spesifikasi || '').toLowerCase().includes('tidak')
                                                            ? 'danger'
                                                            : 'info'
                                                    }
                                                    dot={false}
                                                >
                                                    {item.spesifikasi || 'Sesuai'}
                                                </StatusBadge>
                                            </td>
                                            <td className="text-center">
                                                <StatusBadge
                                                    tone={
                                                        String(item.kondisi || '').toLowerCase().includes('rusak')
                                                            ? 'warning'
                                                            : 'success'
                                                    }
                                                    dot={false}
                                                >
                                                    {item.kondisi || 'Baik'}
                                                </StatusBadge>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-8 text-center !text-[11.5px] font-medium text-slate-400"
                                        >
                                            Belum ada rincian barang/jasa yang diperiksa.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="flex justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                    <SecondaryButton type="button" onClick={onClose}>
                        Tutup
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
