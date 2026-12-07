import React, { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { format } from 'date-fns';
import { Lock } from 'lucide-react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import DatePicker from '@/Components/DatePicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { cn } from '@/lib/utils';

export interface LaporPajakInitialData {
    tanggal_lapor?: string | null;
    kode_masa_pajak?: string | null;
    ntpn?: string | null;
}

export interface LaporPajakModalProps {
    show: boolean;
    onClose: () => void;
    bkuId: number | null;
    initialData: LaporPajakInitialData | null;
    startOfActiveMonth: Date;
}

export default function LaporPajakModal({
    show,
    onClose,
    bkuId,
    initialData,
    startOfActiveMonth,
}: LaporPajakModalProps) {
    const vroute = useVariantRoute();
    const [previousKodeMasaPajak, setPreviousKodeMasaPajak] = useState('');

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        tanggal_lapor: '',
        kode_masa_pajak: '',
        ntpn: '',
        disable_kode_masa_pajak: false,
    });

    useEffect(() => {
        if (!show) return;

        const rawKode = (initialData?.kode_masa_pajak ?? '').trim();
        const isDisabled = rawKode === '-';
        const editableKode = isDisabled ? '' : (initialData?.kode_masa_pajak ?? '');

        setData({
            tanggal_lapor: initialData?.tanggal_lapor || '',
            kode_masa_pajak: isDisabled ? '-' : editableKode,
            ntpn: initialData?.ntpn || '',
            disable_kode_masa_pajak: isDisabled,
        });
        setPreviousKodeMasaPajak(editableKode);
        clearErrors();
    }, [show, bkuId]);

    const handleToggleDisableKodeMasa = (checked: boolean) => {
        if (checked) {
            const currentTrimmed = data.kode_masa_pajak.trim();
            if (currentTrimmed !== '' && currentTrimmed !== '-') {
                setPreviousKodeMasaPajak(data.kode_masa_pajak);
            }
            setData((prev) => ({
                ...prev,
                disable_kode_masa_pajak: true,
                kode_masa_pajak: '-',
            }));
            clearErrors('kode_masa_pajak');
        } else {
            setData((prev) => ({
                ...prev,
                disable_kode_masa_pajak: false,
                kode_masa_pajak: previousKodeMasaPajak,
            }));
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!bkuId || processing) return;

        post(vroute('bku.lapor-pajak', bkuId), {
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

    return (
        <Modal show={show} onClose={handleClose} maxWidth="md">
            <div className="p-6">
                <h2 className="mb-4 text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                    Lapor Pajak
                </h2>
                <form onSubmit={handleSubmit}>
                    <div className="space-y-4">
                        <div>
                            <InputLabel value="Tanggal Lapor" className="!text-[10pt]" />
                            <div className="relative">
                                <DatePicker
                                    value={data.tanggal_lapor}
                                    onChange={(date) =>
                                        setData('tanggal_lapor', date ? format(date, 'yyyy-MM-dd') : '')
                                    }
                                    className="mt-1 block w-full text-slate-900 !text-[10pt] dark:!bg-white/5 dark:text-white"
                                    placeholder="Pilih tanggal"
                                    startMonth={startOfActiveMonth}
                                    disabled={[{ before: startOfActiveMonth }]}
                                />
                            </div>
                            <InputError message={errors.tanggal_lapor} className="mt-1" />
                        </div>

                        <div className="space-y-2.5">
                            {/* Toggle Non-aktifkan Kode Masa Pajak */}
                            <div
                                className={cn(
                                    'rounded-2xl border p-3 transition-colors',
                                    data.disable_kode_masa_pajak
                                        ? 'border-amber-300/80 bg-amber-50/70 dark:border-amber-400/25 dark:bg-amber-500/[0.08]'
                                        : 'border-slate-200/80 bg-slate-50/70 dark:border-white/10 dark:bg-white/[0.02]',
                                )}
                            >
                                <label className="flex cursor-pointer items-start gap-2.5">
                                    <input
                                        type="checkbox"
                                        checked={data.disable_kode_masa_pajak}
                                        disabled={processing}
                                        onChange={(e) => handleToggleDisableKodeMasa(e.target.checked)}
                                        className="mt-0.5 h-4 w-4 rounded border-slate-300 text-amber-600 shadow-sm focus:ring-amber-200/60 dark:border-white/20 dark:bg-white/5"
                                    />
                                    <span className="min-w-0">
                                        <span className="block text-[11.5px] font-extrabold text-slate-800 dark:text-white">
                                            Non-aktifkan Kode Masa Pajak
                                        </span>
                                        <span className="mt-0.5 block text-[10px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                            Centang bila tidak menggunakan kode masa pajak. Kolom akan otomatis terisi tanda strip (&quot;-&quot;) dan terkunci.
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div>
                                <div className="flex items-center justify-between gap-2">
                                    <InputLabel value="Kode Masa Pajak" className="!text-[10pt]" />
                                    {data.disable_kode_masa_pajak && (
                                        <StatusBadge tone="warning" dot={false}>
                                            <Lock className="mr-1 h-2.5 w-2.5" />
                                            Terkunci
                                        </StatusBadge>
                                    )}
                                </div>
                                <div className="relative mt-1">
                                    <TextInput
                                        className={cn(
                                            'block w-full !text-[10pt]',
                                            data.disable_kode_masa_pajak
                                                ? 'cursor-not-allowed border-slate-200 bg-slate-100 pr-9 font-mono font-bold text-slate-500 dark:border-white/10 dark:!bg-white/10 dark:text-slate-400'
                                                : 'text-slate-900 dark:!bg-white/5 dark:text-white',
                                        )}
                                        value={data.kode_masa_pajak}
                                        onChange={(e) => {
                                            if (data.disable_kode_masa_pajak) return;
                                            setData('kode_masa_pajak', e.target.value);
                                        }}
                                        disabled={data.disable_kode_masa_pajak}
                                        readOnly={data.disable_kode_masa_pajak}
                                        required={!data.disable_kode_masa_pajak}
                                        placeholder="Contoh: 122023"
                                    />
                                    {data.disable_kode_masa_pajak && (
                                        <Lock
                                            className="pointer-events-none absolute right-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                                            aria-hidden="true"
                                        />
                                    )}
                                </div>
                                <InputError message={errors.kode_masa_pajak} className="mt-1" />
                            </div>
                        </div>

                        <div>
                            <InputLabel value="NTPN" className="!text-[10pt]" />
                            <TextInput
                                className="mt-1 block w-full text-slate-900 !text-[10pt] dark:!bg-white/5 dark:text-white"
                                value={data.ntpn}
                                onChange={(e) => setData('ntpn', e.target.value.toUpperCase().slice(0, 16))}
                                required
                                maxLength={16}
                                placeholder="Nomor Transaksi Penerimaan Negara"
                            />
                            <InputError message={errors.ntpn} className="mt-1" />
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
