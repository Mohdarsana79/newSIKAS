import DatePicker from '@/Components/DatePicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import LargePdfWarning from '@/Components/ui/LargePdfWarning';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { router, usePage } from '@inertiajs/react';
import { format } from 'date-fns';
import { AlertCircle, UploadCloud, X } from 'lucide-react';
import React, { useEffect, useRef, useState } from 'react';
import { SK_LABEL_CLASS, SK_TEXTAREA_CLASS, SkModalShell } from './SkModalShell';
import { getSkVariantBadge } from './types';

interface Props {
    show: boolean;
    onClose: () => void;
    folderId: number;
    activeVariant?: string;
}

export default function UploadArsipModal({
    show,
    onClose,
    folderId,
    activeVariant,
}: Props) {
    const { variant: pageVariant } = usePage<any>().props;
    const vRoute = useVariantRoute();
    const resolvedVariant: string = activeVariant || pageVariant || 'reguler';
    const variantBadge = getSkVariantBadge(resolvedVariant);

    const [perihal, setPerihal] = useState('');
    const [nomorSurat, setNomorSurat] = useState('');
    const [tanggalSurat, setTanggalSurat] = useState('');
    const [keterangan, setKeterangan] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const resetForm = () => {
        setPerihal('');
        setNomorSurat('');
        setTanggalSurat('');
        setKeterangan('');
        setFile(null);
        setErrorMsg(null);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    useEffect(() => {
        if (show) {
            setErrorMsg(null);
        } else {
            resetForm();
        }
    }, [show]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrorMsg(null);

        if (!perihal.trim() || !file) {
            setErrorMsg('Perihal dan berkas dokumen wajib diisi.');
            return;
        }

        const formData = new FormData();
        formData.append('perihal', perihal);
        if (nomorSurat) formData.append('nomor_surat', nomorSurat);
        if (tanggalSurat) formData.append('tanggal_surat', tanggalSurat);
        if (keterangan) formData.append('keterangan', keterangan);
        formData.append('file', file);

        setLoading(true);
        router.post(vRoute('sk-surat.dokumen.upload-arsip', folderId), formData, {
            forceFormData: true,
            onSuccess: () => {
                resetForm();
                onClose();
            },
            onError: (err) => {
                setErrorMsg(Object.values(err).join(', '));
            },
            onFinish: () => setLoading(false),
        });
    };

    return (
        <SkModalShell
            show={show}
            onClose={onClose}
            size="workspace"
            maxWidth="2xl"
            tone="mint"
            icon={<UploadCloud />}
            title="Upload Arsip / Scan Surat Fisik"
            subtitle="Unggah berkas resmi bertanda tangan dan stempel basah (PDF, Word, atau Scan Gambar)."
            headerStats={[{ label: 'Sumber Dana', value: variantBadge.label, accent: 'lime' }]}
            disabledClose={loading}
            asForm
            onSubmit={handleSubmit}
            footer={
                <div className="flex w-full flex-wrap justify-end gap-2">
                    <SecondaryButton type="button" onClick={onClose} disabled={loading} className="min-h-[42px] flex-1 justify-center sm:flex-none">
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="submit" disabled={loading} className="min-h-[42px] flex-1 justify-center sm:flex-none">
                        {loading ? 'Mengunggah...' : 'Unggah Berkas Arsip'}
                    </PrimaryButton>
                </div>
            }
        >
            <div className="space-y-4">
                {errorMsg && (
                    <div className="flex items-center gap-2 rounded-2xl border border-rose-200 bg-pastel-rose p-3 text-[11px] font-semibold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                        <AlertCircle className="h-4 w-4 shrink-0" />
                        <span>{errorMsg}</span>
                    </div>
                )}

                <div className="space-y-3.5 rounded-[22px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                    <div>
                        <label className={SK_LABEL_CLASS}>
                            Perihal / Judul Dokumen <span className="text-rose-500">*</span>
                        </label>
                        <TextInput
                            type="text"
                            placeholder="Contoh: Scan SK Tim BOS 2026 Bertanda Tangan"
                            value={perihal}
                            onChange={(e) => setPerihal(e.target.value)}
                            required
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div>
                            <label className={SK_LABEL_CLASS}>Nomor Surat</label>
                            <TextInput
                                type="text"
                                className="sikas-num font-mono"
                                placeholder="Contoh: 421.3/001/2026"
                                value={nomorSurat}
                                onChange={(e) => setNomorSurat(e.target.value)}
                            />
                        </div>
                        <div>
                            <label className={SK_LABEL_CLASS}>Tanggal Surat</label>
                            <div className="relative flex items-center gap-1.5">
                                <DatePicker
                                    value={tanggalSurat || undefined}
                                    onChange={(date) =>
                                        setTanggalSurat(date ? format(date, 'yyyy-MM-dd') : '')
                                    }
                                    placeholder="Pilih tanggal surat"
                                />
                                {tanggalSurat && (
                                    <button
                                        type="button"
                                        onClick={() => setTanggalSurat('')}
                                        title="Kosongkan tanggal"
                                        className="inline-flex h-[42px] w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200/90 bg-white text-slate-400 transition hover:bg-slate-50 hover:text-slate-700 dark:border-white/10 dark:bg-white/5 dark:hover:bg-white/10"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 dark:border-white/10 dark:bg-white/[0.03]">
                        <div>
                            <div className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Varian Sumber Dana
                            </div>
                            <div className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Arsip otomatis disimpan di varian folder aktif.
                            </div>
                        </div>
                        <StatusBadge tone={variantBadge.tone}>{variantBadge.label}</StatusBadge>
                    </div>
                </div>

                <div className="space-y-3.5 rounded-[22px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                    <div>
                        <label className={SK_LABEL_CLASS}>
                            Pilih Berkas Dokumen <span className="text-rose-500">*</span>
                        </label>
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".pdf,.docx,.jpg,.jpeg,.png"
                            onChange={(e) => setFile(e.target.files?.[0] || null)}
                            className="block w-full cursor-pointer rounded-xl border border-slate-200/90 bg-white text-[11px] font-semibold text-slate-500 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-pastel-mint file:px-3 file:py-2.5 file:text-[11px] file:font-extrabold file:text-emerald-700 hover:file:bg-mint/20 dark:border-white/10 dark:bg-white/5 dark:text-slate-400 dark:file:bg-mint/10 dark:file:text-emerald-300"
                            required
                        />
                        <p className="mt-1.5 text-[10px] font-medium italic text-slate-400 dark:text-slate-500">
                            Format didukung: PDF, DOCX, JPG, PNG (Maksimal 15 MB)
                        </p>
                        <LargePdfWarning file={file} className="mt-2" />
                    </div>

                    <div>
                        <label className={SK_LABEL_CLASS}>Keterangan (Opsional)</label>
                        <textarea
                            className={SK_TEXTAREA_CLASS}
                            rows={2}
                            placeholder="Catatan mengenai berkas fisik..."
                            value={keterangan}
                            onChange={(e) => setKeterangan(e.target.value)}
                        />
                    </div>
                </div>
            </div>
        </SkModalShell>
    );
}
