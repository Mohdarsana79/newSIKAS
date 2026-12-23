import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { format } from 'date-fns';
import { Building2, ReceiptText } from 'lucide-react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import DatePicker from '@/Components/DatePicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';

export interface LaporPajakDaerahInitialData {
    tanggal_lapor_pajak_daerah?: string | null;
    nomor_bukti_lapor_pajak_daerah?: string | null;
    pajak_daerah?: string | null;
    persen_pajak_daerah?: number | string | null;
    total_pajak_daerah?: number | string | null;
    uraian?: string | null;
}

export interface LaporPajakDaerahModalProps {
    show: boolean;
    onClose: () => void;
    bkuId: number | null;
    initialData: LaporPajakDaerahInitialData | null;
    startOfActiveMonth: Date;
}

const formatRupiah = (val: number | string | null | undefined): string => {
    const num = Number(val) || 0;
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(num);
};

const normalizeDateInput = (val?: string | null): string => {
    if (!val) return '';
    return String(val).slice(0, 10);
};

export default function LaporPajakDaerahModal({
    show,
    onClose,
    bkuId,
    initialData,
    startOfActiveMonth,
}: LaporPajakDaerahModalProps) {
    const vroute = useVariantRoute();

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        tanggal_lapor_pajak_daerah: '',
        nomor_bukti_lapor_pajak_daerah: '',
    });

    useEffect(() => {
        if (!show) return;

        setData({
            tanggal_lapor_pajak_daerah: normalizeDateInput(initialData?.tanggal_lapor_pajak_daerah),
            nomor_bukti_lapor_pajak_daerah: initialData?.nomor_bukti_lapor_pajak_daerah || '',
        });
        clearErrors();
    }, [show, bkuId]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!bkuId || processing) return;

        post(vroute('bku.lapor-pajak-daerah', bkuId), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
        });
    };

    const handleClose = () => {
        if (processing) return;
        onClose();
    };

    const taxLabel = initialData?.pajak_daerah?.trim() || 'PB1';
    const persen = Number(initialData?.persen_pajak_daerah) || 0;
    const isAlreadyReported = Boolean(initialData?.nomor_bukti_lapor_pajak_daerah?.trim());

    return (
        <Modal show={show} onClose={handleClose} maxWidth="md">
            <div className="p-6">
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div className="flex items-center gap-2.5">
                        <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                            <Building2 className="h-5 w-5" />
                        </span>
                        <div>
                            <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Lapor Pajak Daerah (PB1 / SSPD)
                            </h2>
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Input tanggal setor dan nomor bukti SSPD / pajak daerah
                            </p>
                        </div>
                    </div>
                    <StatusBadge tone={isAlreadyReported ? 'success' : 'warning'} dot>
                        {isAlreadyReported ? 'Sudah Lapor' : 'Belum Lapor'}
                    </StatusBadge>
                </div>

                {/* Ringkasan Pajak Daerah Transaksi */}
                <div className="mb-4 rounded-2xl border border-amber-200/80 bg-amber-50/70 p-3.5 dark:border-amber-400/20 dark:bg-amber-500/[0.08]">
                    <div className="flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <div className="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                <ReceiptText className="h-3.5 w-3.5" />
                                <span>
                                    {taxLabel}
                                    {persen > 0 ? ` (${persen}%)` : ''}
                                </span>
                            </div>
                            {initialData?.uraian && (
                                <p className="mt-1 truncate text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                    {initialData.uraian}
                                </p>
                            )}
                        </div>
                        <div className="shrink-0 text-right">
                            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Nominal
                            </span>
                            <span className="text-[14px] font-extrabold text-slate-900 text-sikas-num dark:text-white">
                                {formatRupiah(initialData?.total_pajak_daerah)}
                            </span>
                        </div>
                    </div>
                </div>

                <form onSubmit={handleSubmit}>
                    <div className="space-y-4">
                        <div>
                            <InputLabel value="Tanggal Lapor Pajak Daerah" className="!text-[10pt]" />
                            <div className="relative">
                                <DatePicker
                                    value={data.tanggal_lapor_pajak_daerah}
                                    onChange={(date) =>
                                        setData(
                                            'tanggal_lapor_pajak_daerah',
                                            date ? format(date, 'yyyy-MM-dd') : '',
                                        )
                                    }
                                    className="mt-1 block w-full text-slate-900 !text-[10pt] dark:!bg-white/5 dark:text-white"
                                    placeholder="Pilih tanggal lapor"
                                    startMonth={startOfActiveMonth}
                                    disabled={[{ before: startOfActiveMonth }]}
                                />
                            </div>
                            <InputError message={errors.tanggal_lapor_pajak_daerah} className="mt-1" />
                        </div>

                        <div>
                            <InputLabel value="Nomor Bukti Lapor (PB1 / SSPD)" className="!text-[10pt]" />
                            <TextInput
                                className="mt-1 block w-full text-slate-900 !text-[10pt] dark:!bg-white/5 dark:text-white"
                                value={data.nomor_bukti_lapor_pajak_daerah}
                                onChange={(e) =>
                                    setData('nomor_bukti_lapor_pajak_daerah', e.target.value.slice(0, 100))
                                }
                                required
                                maxLength={100}
                                placeholder="Contoh: SSPD-2026-00123 / ID Billing Daerah"
                            />
                            <InputError message={errors.nomor_bukti_lapor_pajak_daerah} className="mt-1" />
                        </div>
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton type="button" onClick={handleClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Simpan'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
