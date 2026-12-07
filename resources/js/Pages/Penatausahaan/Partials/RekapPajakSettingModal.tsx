import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import useVariantRoute from '@/Hooks/useVariantRoute';
import axios from 'axios';
import { SlidersHorizontal } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface RekapPajakSettings {
    nonaktifkan_pajak_bkp_tunai: boolean;
    nonaktifkan_pajak_bkp_bank: boolean;
    sesuaikan_setor_pajak_tanggal_belanja: boolean;
}

interface RekapPajakSettingModalProps {
    show: boolean;
    initialSettings: RekapPajakSettings;
    onClose: () => void;
    onSaved: (settings: RekapPajakSettings) => void;
}

export default function RekapPajakSettingModal({
    show,
    initialSettings,
    onClose,
    onSaved,
}: RekapPajakSettingModalProps) {
    const vroute = useVariantRoute();
    const [draft, setDraft] = useState<RekapPajakSettings>(initialSettings);
    const [saving, setSaving] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useEffect(() => {
        if (show) {
            setDraft(initialSettings);
            setErrorMessage(null);
        }
    }, [show, initialSettings]);

    const handleSave = async () => {
        setSaving(true);
        setErrorMessage(null);
        try {
            const response = await axios.post(vroute('api.rekapitulasi.pajak-settings.save'), draft);
            if (response.data?.success && response.data?.data) {
                onSaved(response.data.data);
                onClose();
            } else {
                setErrorMessage(response.data?.message || 'Gagal menyimpan pengaturan pajak.');
            }
        } catch (err: any) {
            setErrorMessage(err?.response?.data?.message || err?.message || 'Terjadi kesalahan saat menyimpan pengaturan pajak.');
        } finally {
            setSaving(false);
        }
    };

    const toggleField = (field: keyof RekapPajakSettings) => {
        setDraft((prev) => ({
            ...prev,
            [field]: !prev[field],
        }));
    };

    return (
        <Modal show={show} onClose={() => !saving && onClose()} maxWidth="lg">
            <div className="relative overflow-hidden bg-white dark:bg-[#15131F]">
                <div className="pointer-events-none absolute -right-12 -top-16 h-40 w-40 rounded-full bg-brand-500/10 blur-3xl" />

                {/* Header */}
                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <IconTile tone="violet" size="lg">
                            <SlidersHorizontal className="h-5 w-5" />
                        </IconTile>
                        <div className="min-w-0">
                            <h2 className="text-[14.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Setting Pajak Laporan BKU
                            </h2>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500">
                                Berlaku global untuk tampilan Web, Cetak PDF, Ekspor Excel, dan SPJ.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => !saving && onClose()}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {/* Body */}
                <div className="space-y-3 px-6 py-5">
                    {errorMessage && (
                        <div className="rounded-xl border border-rose-200 bg-pastel-rose/70 px-3.5 py-2.5 text-[11.5px] font-semibold text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300">
                            {errorMessage}
                        </div>
                    )}

                    {/* Option 1 */}
                    <label
                        className={`flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all ${
                            draft.nonaktifkan_pajak_bkp_tunai
                                ? 'border-brand-400/80 bg-pastel-lavender/45 dark:border-brand-400/35 dark:bg-brand-500/10'
                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20'
                        }`}
                    >
                        <input
                            type="checkbox"
                            checked={draft.nonaktifkan_pajak_bkp_tunai}
                            onChange={() => toggleField('nonaktifkan_pajak_bkp_tunai')}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-200 dark:border-white/20 dark:bg-white/5"
                        />
                        <div className="min-w-0 flex-1">
                            <span className="block text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                Nonaktifkan pajak pada Buku Kas Pembantu Tunai
                            </span>
                            <span className="mt-1 block text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Jika dicentang, baris Terima Pajak &amp; Setor Pajak tidak ditampilkan dan tidak memengaruhi saldo pada BKP Pembantu Tunai.
                            </span>
                        </div>
                    </label>

                    {/* Option 2 */}
                    <label
                        className={`flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all ${
                            draft.nonaktifkan_pajak_bkp_bank
                                ? 'border-brand-400/80 bg-pastel-lavender/45 dark:border-brand-400/35 dark:bg-brand-500/10'
                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20'
                        }`}
                    >
                        <input
                            type="checkbox"
                            checked={draft.nonaktifkan_pajak_bkp_bank}
                            onChange={() => toggleField('nonaktifkan_pajak_bkp_bank')}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-brand-200 dark:border-white/20 dark:bg-white/5"
                        />
                        <div className="min-w-0 flex-1">
                            <span className="block text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                Nonaktifkan pajak pada Buku Kas Bank
                            </span>
                            <span className="mt-1 block text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Jika dicentang, baris Terima Pajak &amp; Setor Pajak belanja non-tunai tidak ditampilkan pada BKP Bank (Bunga Bank &amp; Pajak Bunga Bank tetap ditampilkan).
                            </span>
                        </div>
                    </label>

                    {/* Option 3 */}
                    <label
                        className={`flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all ${
                            draft.sesuaikan_setor_pajak_tanggal_belanja
                                ? 'border-emerald-400/80 bg-pastel-mint/45 dark:border-emerald-400/35 dark:bg-emerald-500/10'
                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20'
                        }`}
                    >
                        <input
                            type="checkbox"
                            checked={draft.sesuaikan_setor_pajak_tanggal_belanja}
                            onChange={() => toggleField('sesuaikan_setor_pajak_tanggal_belanja')}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-emerald-600 shadow-sm focus:ring-emerald-200 dark:border-white/20 dark:bg-white/5"
                        />
                        <div className="min-w-0 flex-1">
                            <span className="block text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                Sesuaikan setor pajak dengan tanggal transaksi belanja
                            </span>
                            <span className="mt-1 block text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Jika dicentang, tanggal Setor Pajak pada seluruh laporan (BKP Umum, BKP Tunai, BKP Bank, BKP Pajak) mengikuti tanggal transaksi belanja seperti di ARKAS, tanpa mengubah tanggal lapor asli di database.
                            </span>
                        </div>
                    </label>
                </div>

                {/* Footer */}
                <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                    <SecondaryButton type="button" onClick={onClose} disabled={saving}>
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="button" onClick={handleSave} disabled={saving}>
                        {saving ? 'Menyimpan...' : 'Simpan Pengaturan'}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    );
}
