import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, FileSpreadsheet, Layers, Trash2, UploadCloud } from 'lucide-react';
import { DragEventHandler, FormEventHandler, useState } from 'react';
import { formatRupiah, type PbdPlan } from '../types';
import { PBD_INPUT_CLASS, PbdModalShell, PbdRupiahInput } from './PbdModalShell';

interface UploadRaporModalProps {
    show: boolean;
    mode: 'create' | 'reupload';
    plan?: PbdPlan | null;
    defaultPagu?: number;
    onClose: () => void;
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function UploadRaporModal({
    show,
    mode,
    plan,
    defaultPagu = 0,
    onClose,
}: UploadRaporModalProps) {
    const currentYear = new Date().getFullYear();
    const [isDragging, setIsDragging] = useState(false);

    const form = useForm<{
        file: File | null;
        tahun_rapor: string;
        tahun_perencanaan: string;
        sumber_dana_acuan: string;
        target_pagu_anggaran: string;
        import_existing_worksheets: boolean;
    }>({
        file: null,
        tahun_rapor: String(plan?.tahun_rapor ?? currentYear),
        tahun_perencanaan: String(plan?.tahun_perencanaan ?? currentYear + 1),
        sumber_dana_acuan: plan?.sumber_dana_acuan ?? 'BOSP Reguler',
        target_pagu_anggaran: String(plan?.target_pagu_anggaran ?? defaultPagu ?? 0),
        import_existing_worksheets: false,
    });

    const handleClose = () => {
        if (form.processing) return;
        form.clearErrors();
        setIsDragging(false);
        onClose();
    };

    const handleDrop: DragEventHandler<HTMLLabelElement> = (e) => {
        e.preventDefault();
        setIsDragging(false);
        const dropped = e.dataTransfer.files?.[0];
        if (dropped && /\.(xlsx|xls)$/i.test(dropped.name)) {
            form.setData('file', dropped);
        }
    };

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();

        const targetRoute =
            mode === 'reupload' && plan
                ? route('pbd-arkas.plans.upload-rapor', plan.id)
                : route('pbd-arkas.plans.store');

        form.post(targetRoute, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('file');
                onClose();
            },
        });
    };

    return (
        <PbdModalShell
            show={show}
            onClose={handleClose}
            size="workspace"
            maxWidth="6xl"
            tone="violet"
            icon={<FileSpreadsheet />}
            title={
                mode === 'reupload'
                    ? 'Unggah Ulang Excel Rapor Pendidikan'
                    : 'Buat Sesi PBD & Unggah Rapor Pendidikan'
            }
            subtitle="Sistem otomatis membaca sheet Laporan Rapor, Rekomendasi Prioritas, dan Rekomendasi Keseluruhan sesuai format resmi Kemendikdasmen."
            badge={
                mode === 'reupload' && plan ? (
                    <span className="rounded-full bg-lime-400/15 px-2.5 py-0.5 text-[11px] font-extrabold text-lime-300 ring-1 ring-lime-400/30">
                        Perencanaan {plan.tahun_perencanaan}
                    </span>
                ) : (
                    <span className="rounded-full bg-lime-400/15 px-2.5 py-0.5 text-[11px] font-extrabold text-lime-300 ring-1 ring-lime-400/30">
                        Sesi Baru
                    </span>
                )
            }
            headerStats={[
                { label: 'Tahun Rapor', value: form.data.tahun_rapor || '-', accent: 'white' },
                { label: 'Tahun Rencana', value: form.data.tahun_perencanaan || '-', accent: 'lime' },
                {
                    label: 'Status File',
                    value: form.data.file ? formatBytes(form.data.file.size) : 'Belum dipilih',
                    accent: form.data.file ? 'sky' : 'amber',
                },
            ]}
            disabledClose={form.processing}
            asForm
            onSubmit={handleSubmit}
            footer={
                <>
                    <span className="text-[11px] font-medium text-slate-400 dark:text-slate-500">
                        {mode === 'reupload'
                            ? 'Indikator & rekomendasi rapor pada sesi ini akan diperbarui.'
                            : 'File Excel bersifat opsional jika ingin langsung menyusun RKJP/ARKAS secara manual.'}
                    </span>
                    <div className="flex items-center gap-2">
                        <SecondaryButton type="button" onClick={handleClose} disabled={form.processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Memproses Excel...'
                                : mode === 'reupload'
                                  ? 'Perbarui Data Rapor'
                                  : 'Simpan & Proses Rapor'}
                        </PrimaryButton>
                    </div>
                </>
            }
        >
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
                {/* Kolom Kiri: Dropzone Excel & Opsi Impor Lembar Kerja */}
                <div className="space-y-3.5 lg:col-span-6">
                    <div className="rounded-[20px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                        <InputLabel
                            htmlFor="pbd_rapor_file"
                            required={mode === 'reupload'}
                            value={
                                mode === 'reupload'
                                    ? 'File Excel Rapor Pendidikan (.xlsx / .xls)'
                                    : 'File Excel Rapor Pendidikan (.xlsx / .xls) — Opsional'
                            }
                        />

                        <label
                            htmlFor="pbd_rapor_file"
                            onDragOver={(e) => {
                                e.preventDefault();
                                setIsDragging(true);
                            }}
                            onDragLeave={() => setIsDragging(false)}
                            onDrop={handleDrop}
                            className={`mt-2 flex min-h-[190px] cursor-pointer flex-col items-center justify-center gap-2.5 rounded-2xl border-2 border-dashed px-5 py-6 text-center transition-all ${
                                isDragging
                                    ? 'border-lime-400 bg-lime-50/70 ring-4 ring-lime-200/50 dark:border-lime-400/70 dark:bg-lime-400/10'
                                    : form.data.file
                                      ? 'border-mint/45 bg-pastel-mint/40 dark:border-mint/30 dark:bg-mint/10'
                                      : 'border-slate-200 bg-slate-50/75 hover:border-brand-400 hover:bg-pastel-lavender/35 dark:border-white/15 dark:bg-white/[0.02] dark:hover:border-lime-400/50'
                            }`}
                        >
                            <IconTile tone={form.data.file ? 'mint' : 'violet'} size="lg">
                                {form.data.file ? <CheckCircle2 /> : <UploadCloud />}
                            </IconTile>

                            {form.data.file ? (
                                <div className="space-y-1.5">
                                    <p className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        {form.data.file.name}
                                    </p>
                                    <div className="flex items-center justify-center gap-2">
                                        <StatusBadge tone="success" dot={false}>
                                            {formatBytes(form.data.file.size)}
                                        </StatusBadge>
                                        <span className="text-[11.5px] font-bold text-brand-600 underline dark:text-lime-300">
                                            Klik untuk mengganti file
                                        </span>
                                    </div>
                                </div>
                            ) : (
                                <div className="max-w-sm space-y-1.5">
                                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                        Seret & lepas atau klik untuk memilih file Excel Rapor Pendidikan
                                    </p>
                                    <p className="text-[11.5px] font-medium text-slate-400 dark:text-slate-500">
                                        Gunakan file unduhan asli platform Rapor Pendidikan Kemendikdasmen (.xlsx / .xls, maks. 15 MB)
                                    </p>
                                </div>
                            )}

                            <input
                                id="pbd_rapor_file"
                                type="file"
                                accept=".xlsx,.xls"
                                required={mode === 'reupload'}
                                className="sr-only"
                                onChange={(e) => {
                                    const file = e.target.files?.[0] ?? null;
                                    form.setData('file', file);
                                }}
                            />
                        </label>

                        {form.data.file && (
                            <div className="mt-2.5 flex justify-end">
                                <button
                                    type="button"
                                    onClick={() => form.setData('file', null)}
                                    className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                >
                                    <Trash2 className="h-3 w-3" />
                                    Hapus pilihan file
                                </button>
                            </div>
                        )}

                        <InputError message={form.errors.file} className="mt-1.5" />
                    </div>

                    <label
                        className={`flex cursor-pointer items-start gap-3 rounded-[22px] border p-4 text-[12px] font-medium shadow-sm transition ${
                            form.data.import_existing_worksheets
                                ? 'border-brand-300 bg-pastel-lavender/45 text-slate-900 dark:border-lime-400/40 dark:bg-lime-400/10 dark:text-slate-100'
                                : 'border-white bg-white text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300'
                        }`}
                    >
                        <input
                            type="checkbox"
                            checked={form.data.import_existing_worksheets}
                            onChange={(e) => form.setData('import_existing_worksheets', e.target.checked)}
                            className="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                        />
                        <span>
                            Impor juga baris isi (non-contoh) dari sheet <strong>3. LEMBAR KERJA RKJP</strong> dan{' '}
                            <strong>4. LEMBAR KERJA ARKAS</strong> apabila file Excel sudah pernah diisi sebelumnya.
                        </span>
                    </label>
                </div>

                {/* Kolom Kanan: Parameter Siklus & Info Sheet Terbaca */}
                <div className="space-y-3.5 lg:col-span-6">
                    {mode === 'create' ? (
                        <div className="rounded-[20px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                            <p className="mb-3 text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Parameter Siklus & Pagu Acuan
                            </p>
                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="pbd_tahun_rapor" value="Tahun Rapor Pendidikan" required />
                                    <TextInput
                                        id="pbd_tahun_rapor"
                                        type="number"
                                        min={2020}
                                        max={2099}
                                        value={form.data.tahun_rapor}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            const parsed = parseInt(val, 10);
                                            form.setData((prev) => ({
                                                ...prev,
                                                tahun_rapor: val,
                                                tahun_perencanaan: !Number.isNaN(parsed)
                                                    ? String(parsed + 1)
                                                    : prev.tahun_perencanaan,
                                            }));
                                        }}
                                        className={`${PBD_INPUT_CLASS} sikas-num font-mono`}
                                        required
                                    />
                                    <InputError message={form.errors.tahun_rapor} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pbd_tahun_perencanaan" value="Tahun Perencanaan (RKAS/RKT)" required />
                                    <TextInput
                                        id="pbd_tahun_perencanaan"
                                        type="number"
                                        min={2020}
                                        max={2099}
                                        value={form.data.tahun_perencanaan}
                                        onChange={(e) => form.setData('tahun_perencanaan', e.target.value)}
                                        className={`${PBD_INPUT_CLASS} sikas-num font-mono`}
                                        required
                                    />
                                    <InputError message={form.errors.tahun_perencanaan} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pbd_sumber_dana" value="Sumber Dana Acuan" />
                                    <TextInput
                                        id="pbd_sumber_dana"
                                        value={form.data.sumber_dana_acuan}
                                        onChange={(e) => form.setData('sumber_dana_acuan', e.target.value)}
                                        className={PBD_INPUT_CLASS}
                                        placeholder="BOSP Reguler"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pbd_target_pagu" value="Estimasi Target Pagu (Rp)" />
                                    <PbdRupiahInput
                                        id="pbd_target_pagu"
                                        value={form.data.target_pagu_anggaran}
                                        onValueChange={(val) => form.setData('target_pagu_anggaran', val)}
                                        placeholder="50.000.000"
                                    />
                                </div>
                            </div>
                        </div>
                    ) : (
                        plan && (
                            <div className="rounded-[20px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <p className="mb-2.5 text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                    Informasi Siklus yang Akan Diperbarui
                                </p>
                                <div className="grid grid-cols-2 gap-3 text-[12px]">
                                    <div className="rounded-xl bg-slate-50/80 p-3 dark:bg-white/[0.03]">
                                        <p className="text-[10px] font-bold uppercase text-slate-400">Satuan Pendidikan</p>
                                        <p className="mt-0.5 font-extrabold text-slate-900 dark:text-white">
                                            {plan.nama_satuan || '-'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl bg-slate-50/80 p-3 dark:bg-white/[0.03]">
                                        <p className="text-[10px] font-bold uppercase text-slate-400">Target Pagu</p>
                                        <p className="sikas-num mt-0.5 font-mono font-extrabold text-brand-700 dark:text-lime-300">
                                            {formatRupiah(plan.target_pagu_anggaran)}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )
                    )}

                    <div className="rounded-[20px] border border-brand-200/60 bg-pastel-lavender/30 p-4 dark:border-brand-400/20 dark:bg-brand-500/10">
                        <div className="mb-3 flex items-center gap-2.5">
                            <IconTile tone="violet" size="sm">
                                <Layers />
                            </IconTile>
                            <div>
                                <p className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                    Sheet yang Diparsing Otomatis
                                </p>
                                <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                    Klasifikasi capaian Merah (Kurang), Kuning (Sedang), dan Hijau (Baik) dibaca otomatis.
                                </p>
                            </div>
                        </div>
                        <ul className="space-y-2 text-[11.5px] font-semibold text-slate-700 dark:text-slate-200">
                            <li className="flex items-center gap-2 rounded-xl bg-white/80 px-3 py-2 dark:bg-white/[0.05]">
                                <StatusBadge tone="violet" dot={false}>2. LAPORAN RAPOR</StatusBadge>
                                <span className="text-slate-600 dark:text-slate-300">10 kolom indikator, skor & peringkat</span>
                            </li>
                            <li className="flex items-center gap-2 rounded-xl bg-white/80 px-3 py-2 dark:bg-white/[0.05]">
                                <StatusBadge tone="danger" dot={false}>2.2 PRIORITAS</StatusBadge>
                                <span className="text-slate-600 dark:text-slate-300">Akar masalah utama & padanan kegiatan ARKAS</span>
                            </li>
                            <li className="flex items-center gap-2 rounded-xl bg-white/80 px-3 py-2 dark:bg-white/[0.05]">
                                <StatusBadge tone="info" dot={false}>2.1 KESELURUHAN</StatusBadge>
                                <span className="text-slate-600 dark:text-slate-300">Daftar lengkap rekomendasi pembenahan</span>
                            </li>
                            <li className="flex items-center gap-2 rounded-xl bg-white/80 px-3 py-2 dark:bg-white/[0.05]">
                                <StatusBadge tone="success" dot={false}>3. RKJP & 4. ARKAS</StatusBadge>
                                <span className="text-slate-600 dark:text-slate-300">Opsional diimpor jika checkbox dicentang</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </PbdModalShell>
    );
}
