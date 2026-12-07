import { useEffect, useRef, useState } from 'react';
import { format } from 'date-fns';
import axios from 'axios';
import { FileText, Image as ImageIcon, UploadCloud, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import DatePicker from '@/Components/DatePicker';
import useVariantRoute from '@/Hooks/useVariantRoute';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import IconTile from '@/Components/ui/IconTile';
import LargePdfWarning from '@/Components/ui/LargePdfWarning';
import StatusBadge from '@/Components/ui/StatusBadge';
import { cn } from '@/lib/utils';

interface ModalUploadArsipProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    years: { tahun_anggaran: string; id: number }[];
    defaultTahun?: string;
}

const MAX_ARSIP_BYTES = 15 * 1024 * 1024;

const TEXTAREA_CLASS =
    'mt-1.5 block w-full rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export default function ModalUploadArsip({
    show,
    onClose,
    onSuccess,
    years,
    defaultTahun,
}: ModalUploadArsipProps) {
    const vroute = useVariantRoute();
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const modalShellRef = useRef<HTMLDivElement | null>(null);

    const [processing, setProcessing] = useState(false);
    const [tahunAnggaran, setTahunAnggaran] = useState(defaultTahun || String(new Date().getFullYear()));
    const [judul, setJudul] = useState('');
    const [namaBank, setNamaBank] = useState('');
    const [nomorRekening, setNomorRekening] = useState('');
    const [periodeAwal, setPeriodeAwal] = useState('');
    const [periodeAkhir, setPeriodeAkhir] = useState('');
    const [keterangan, setKeterangan] = useState('');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [imagePreviewUrl, setImagePreviewUrl] = useState<string | null>(null);

    useEffect(() => {
        return () => {
            if (imagePreviewUrl) {
                URL.revokeObjectURL(imagePreviewUrl);
            }
        };
    }, [imagePreviewUrl]);

    useEffect(() => {
        if (!show) return;
        setTahunAnggaran(defaultTahun || (years[0]?.tahun_anggaran ?? String(new Date().getFullYear())));
        setJudul('');
        setNamaBank('');
        setNomorRekening('');
        setPeriodeAwal('');
        setPeriodeAkhir('');
        setKeterangan('');
        setSelectedFile(null);
        setImagePreviewUrl((prev) => {
            if (prev) URL.revokeObjectURL(prev);
            return null;
        });
    }, [show, defaultTahun, years]);

    const handlePickFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
        if (!file) return;

        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
        const isImg =
            ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'].includes(file.type.toLowerCase()) ||
            /\.(png|jpe?g|webp)$/i.test(file.name);

        if (!isPdf && !isImg) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'File harus berupa PDF, PNG, JPG, JPEG, atau WEBP.', type: 'error' },
                }),
            );
            return;
        }
        if (file.size > MAX_ARSIP_BYTES) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'Ukuran maksimal file arsip adalah 15 MB.', type: 'error' },
                }),
            );
            return;
        }

        setSelectedFile(file);
        if (!judul.trim()) {
            setJudul(file.name.replace(/\.[^.]+$/, ''));
        }
        setImagePreviewUrl((prev) => {
            if (prev) URL.revokeObjectURL(prev);
            return isImg ? URL.createObjectURL(file) : null;
        });

        if (modalShellRef.current) {
            modalShellRef.current.scrollTop = 0;
        }
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedFile) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'Pilih file PDF atau gambar arsip terlebih dahulu.', type: 'error' },
                }),
            );
            return;
        }

        setProcessing(true);
        try {
            const formData = new FormData();
            formData.append('tahun_anggaran', tahunAnggaran);
            formData.append('judul', judul);
            formData.append('nama_bank', namaBank);
            formData.append('nomor_rekening', nomorRekening);
            if (periodeAwal) formData.append('periode_awal', periodeAwal);
            if (periodeAkhir) formData.append('periode_akhir', periodeAkhir);
            formData.append('keterangan', keterangan);
            formData.append('file', selectedFile);

            const res = await axios.post<{ success: boolean; message?: string }>(
                vroute('api.rekening-koran.arsip.store'),
                formData,
                { headers: { 'Content-Type': 'multipart/form-data' } },
            );

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Arsip berhasil diunggah!', type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            } else {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Gagal mengunggah arsip.', type: 'error' },
                    }),
                );
            }
        } catch (error: unknown) {
            const msg = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Gagal mengunggah arsip Rekening Koran.'
                : 'Gagal mengunggah arsip Rekening Koran.';
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: msg, type: 'error' },
                }),
            );
        } finally {
            setProcessing(false);
        }
    };

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="2xl"
            ariaLabelledBy="rk-arsip-modal-title"
            ariaDescribedBy="rk-arsip-modal-desc"
        >
            <div
                ref={modalShellRef}
                className="relative flex max-h-[90dvh] flex-col overflow-clip rounded-[26px] bg-white shadow-card-light dark:bg-[#15131F] dark:shadow-card-dark"
            >
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="mint" size="md">
                            <UploadCloud />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex items-center gap-2">
                                <h2
                                    id="rk-arsip-modal-title"
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Unggah Arsip Rekening Koran
                                </h2>
                                <StatusBadge tone="success" dot={false}>
                                    PDF / Gambar
                                </StatusBadge>
                            </div>
                            <p
                                id="rk-arsip-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Simpan scan atau unduhan asli Rekening Koran Bank (PDF, PNG, JPG, WEBP maks 15 MB).
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal arsip"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".pdf,image/png,image/jpeg,image/jpg,image/webp"
                            onChange={handlePickFile}
                            className="hidden"
                            tabIndex={-1}
                        />

                        <div>
                            <InputLabel value="Berkas Arsip (PDF atau Gambar)" required />
                            <button
                                type="button"
                                onClick={() => fileInputRef.current?.click()}
                                className="mt-1 flex w-full cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-brand-200 bg-slate-50/70 p-4 text-center transition hover:border-brand-400 hover:bg-white dark:border-brand-400/25 dark:bg-white/[0.02] dark:hover:border-brand-400/50"
                            >
                                {selectedFile ? (
                                    imagePreviewUrl ? (
                                        <div className="space-y-2">
                                            <img
                                                src={imagePreviewUrl}
                                                alt="Preview arsip"
                                                className="mx-auto max-h-40 rounded-xl object-contain shadow-sm"
                                            />
                                            <div className="flex items-center justify-center gap-2 text-[11.5px] font-bold text-emerald-700 dark:text-emerald-300">
                                                <ImageIcon className="h-4 w-4" />
                                                <span>{selectedFile.name}</span>
                                                <span className="font-mono text-[10px] text-slate-400">
                                                    ({(selectedFile.size / 1024).toFixed(0)} KB)
                                                </span>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="flex items-center gap-2.5 text-[12px] font-bold text-rose-700 dark:text-rose-300">
                                            <FileText className="h-5 w-5" />
                                            <span>{selectedFile.name}</span>
                                            <span className="font-mono text-[10.5px] text-slate-400">
                                                ({(selectedFile.size / (1024 * 1024)).toFixed(2)} MB)
                                            </span>
                                        </div>
                                    )
                                ) : (
                                    <>
                                        <UploadCloud className="mb-1.5 h-6 w-6 text-brand-500" />
                                        <span className="text-[12px] font-bold text-slate-700 dark:text-slate-200">
                                            Klik untuk memilih file PDF atau Gambar Scan Rekening Koran
                                        </span>
                                        <span className="mt-0.5 text-[10.5px] text-slate-400">
                                            Format didukung: PDF, PNG, JPG, JPEG, WEBP (Maks. 15 MB)
                                        </span>
                                    </>
                                )}
                            </button>
                            <LargePdfWarning file={selectedFile} className="mt-2" />
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <InputLabel value="Tahun Anggaran" required />
                                <select
                                    value={tahunAnggaran}
                                    onChange={(e) => setTahunAnggaran(e.target.value)}
                                    className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white"
                                >
                                    {years.map((y) => (
                                        <option key={y.id} value={y.tahun_anggaran}>
                                            {y.tahun_anggaran}
                                        </option>
                                    ))}
                                    {!years.some((y) => String(y.tahun_anggaran) === String(tahunAnggaran)) && (
                                        <option value={tahunAnggaran}>{tahunAnggaran}</option>
                                    )}
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <InputLabel value="Judul / Nama Arsip" required />
                                <TextInput
                                    type="text"
                                    required
                                    placeholder="Contoh: Rekening Koran Januari - November 2026"
                                    value={judul}
                                    onChange={(e) => setJudul(e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel value="Nama Bank" />
                                <TextInput
                                    type="text"
                                    placeholder="Contoh: Bank Daerah / BRI / BNI"
                                    value={namaBank}
                                    onChange={(e) => setNamaBank(e.target.value)}
                                />
                            </div>
                            <div>
                                <InputLabel value="Nomor Rekening" />
                                <TextInput
                                    type="text"
                                    placeholder="Contoh: 0000123456789"
                                    value={nomorRekening}
                                    onChange={(e) => setNomorRekening(e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel value="Periode Awal (Opsional)" />
                                <DatePicker
                                    value={periodeAwal}
                                    onChange={(d) => setPeriodeAwal(d ? format(d, 'yyyy-MM-dd') : '')}
                                />
                            </div>
                            <div>
                                <InputLabel value="Periode Akhir (Opsional)" />
                                <DatePicker
                                    value={periodeAkhir}
                                    onChange={(d) => setPeriodeAkhir(d ? format(d, 'yyyy-MM-dd') : '')}
                                />
                            </div>
                        </div>

                        <div>
                            <InputLabel value="Catatan / Keterangan Arsip (Opsional)" />
                            <textarea
                                rows={2}
                                className={TEXTAREA_CLASS}
                                placeholder="Catatan tambahan terkait dokumen arsip..."
                                value={keterangan}
                                onChange={(e) => setKeterangan(e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing || !selectedFile || !judul.trim()}>
                            {processing ? 'Mengunggah...' : 'Simpan Arsip'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
