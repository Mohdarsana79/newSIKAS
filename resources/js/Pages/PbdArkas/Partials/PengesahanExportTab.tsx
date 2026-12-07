import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    ExternalLink,
    FileSpreadsheet,
    Lock,
    Printer,
    Save,
    Trash2,
    Unlock,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import { formatRupiah, type PbdPlan } from '../types';
import { PBD_SELECT_CLASS, PbdModalShell, PbdRupiahInput } from './PbdModalShell';

interface PengesahanExportTabProps {
    plan: PbdPlan;
    canWrite: boolean;
    onNotify: (type: 'success' | 'error', text: string) => void;
}

export default function PengesahanExportTab({
    plan,
    canWrite,
    onNotify,
}: PengesahanExportTabProps) {
    const isFinal = plan.status === 'final';
    const canEditFields = canWrite && !isFinal;
    const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);

    const form = useForm({
        tahun_perencanaan: String(plan.tahun_perencanaan),
        sumber_dana_acuan: plan.sumber_dana_acuan || 'BOSP Reguler',
        target_pagu_anggaran: String(plan.target_pagu_anggaran || 0),
        status: plan.status,
        tempat_pengesahan: plan.tempat_pengesahan || '',
        tanggal_pengesahan: plan.tanggal_pengesahan || '',
        mengetahui_jabatan: plan.mengetahui_jabatan || 'Ketua Komite Sekolah',
        mengetahui_nama: plan.mengetahui_nama || '',
        mengesahkan_nama: plan.mengesahkan_nama || '',
        mengesahkan_nip: plan.mengesahkan_nip || '',
        mengesahkan_jenis_nip: plan.mengesahkan_jenis_nip || 'NIP',
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!canEditFields) return;
        form.patch(route('pbd-arkas.plans.update', plan.id), {
            preserveScroll: true,
            onSuccess: () => onNotify('success', 'Pengaturan pengesahan PBD ARKAS berhasil disimpan.'),
        });
    };

    const handleToggleFinal = () => {
        if (!canWrite) return;
        const nextStatus = isFinal ? 'draft' : 'final';
        router.patch(
            route('pbd-arkas.plans.update', plan.id),
            { status: nextStatus },
            {
                preserveScroll: true,
                onSuccess: () =>
                    onNotify(
                        'success',
                        nextStatus === 'final'
                            ? 'Dokumen PBD ARKAS ditandai Final (terkunci untuk pengeditan).'
                            : 'Dokumen PBD ARKAS dikembalikan ke status Draft.',
                    ),
            },
        );
    };

    const handleDeletePlan = () => {
        if (!canWrite) return;
        router.delete(route('pbd-arkas.plans.destroy', plan.id), {
            onFinish: () => setShowDeleteConfirm(false),
        });
    };

    const rkjpCount = (plan.rkjp_items ?? []).length;
    const arkasCount = (plan.arkas_items ?? []).length;
    const indicatorsCount = (plan.indicators ?? []).length;
    const totalArkas = (plan.arkas_items ?? []).reduce((sum, item) => sum + Number(item.total || 0), 0);

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
            {/* Kartu Pengesahan & Kunci Dokumen */}
            <div className="lg:col-span-7">
                <Surface
                    title="Pengesahan & Parameter Anggaran"
                    subtitle="Kelola status dokumen (Draft/Final), target pagu, dan pejabat penandatangan cetak PDF/Excel."
                    icon={
                        <IconTile tone={isFinal ? 'mint' : 'amber'} size="md">
                            {isFinal ? <Lock /> : <CheckCircle2 />}
                        </IconTile>
                    }
                    actions={
                        canWrite ? (
                            <SecondaryButton type="button" onClick={handleToggleFinal}>
                                {isFinal ? (
                                    <>
                                        <Unlock className="h-3.5 w-3.5" />
                                        Buka Kembali (Draft)
                                    </>
                                ) : (
                                    <>
                                        <Lock className="h-3.5 w-3.5" />
                                        Tandai Final
                                    </>
                                )}
                            </SecondaryButton>
                        ) : (
                            <StatusBadge tone={isFinal ? 'success' : 'warning'} dot>
                                {isFinal ? 'Final' : 'Draft'}
                            </StatusBadge>
                        )
                    }
                >
                    <form onSubmit={handleSubmit} className="space-y-4">
                        {/* Sub-panel 1: Tahun & Pagu */}
                        <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <p className="mb-3 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Parameter Tahun & Pagu Anggaran
                            </p>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="pg_tahun" value="Tahun Perencanaan" />
                                    <TextInput
                                        id="pg_tahun"
                                        type="number"
                                        disabled={!canEditFields}
                                        value={form.data.tahun_perencanaan}
                                        onChange={(e) => form.setData('tahun_perencanaan', e.target.value)}
                                        className="sikas-num block w-full"
                                    />
                                    <InputError message={form.errors.tahun_perencanaan} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_sumber" value="Sumber Dana Acuan" />
                                    <TextInput
                                        id="pg_sumber"
                                        disabled={!canEditFields}
                                        value={form.data.sumber_dana_acuan}
                                        onChange={(e) => form.setData('sumber_dana_acuan', e.target.value)}
                                        className="block w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_pagu" value="Target Estimasi Pagu (Rp)" />
                                    <PbdRupiahInput
                                        id="pg_pagu"
                                        disabled={!canEditFields}
                                        value={form.data.target_pagu_anggaran}
                                        onValueChange={(val) => form.setData('target_pagu_anggaran', val)}
                                        placeholder="50.000.000"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Sub-panel 2: Tempat & Tanggal */}
                        <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <p className="mb-3 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Tempat & Tanggal Penetapan Dokumen
                            </p>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="pg_tempat" value="Tempat Penetapan" />
                                    <TextInput
                                        id="pg_tempat"
                                        disabled={!canEditFields}
                                        value={form.data.tempat_pengesahan}
                                        onChange={(e) => form.setData('tempat_pengesahan', e.target.value)}
                                        className="block w-full"
                                        placeholder="Kecamatan / Kota"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_tanggal" value="Tanggal Pengesahan" />
                                    <TextInput
                                        id="pg_tanggal"
                                        type="date"
                                        disabled={!canEditFields}
                                        value={form.data.tanggal_pengesahan}
                                        onChange={(e) => form.setData('tanggal_pengesahan', e.target.value)}
                                        className="block w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Sub-panel 3: Pejabat Penandatangan */}
                        <div className="space-y-3 rounded-2xl border border-slate-100 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Pejabat Penandatangan (Mengetahui & Mengesahkan)
                            </p>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="pg_mengetahui_jabatan" value="Jabatan Pihak Mengetahui" />
                                    <TextInput
                                        id="pg_mengetahui_jabatan"
                                        disabled={!canEditFields}
                                        value={form.data.mengetahui_jabatan}
                                        onChange={(e) => form.setData('mengetahui_jabatan', e.target.value)}
                                        className="block w-full"
                                        placeholder="Ketua Komite Sekolah / Yayasan"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_mengetahui_nama" value="Nama Lengkap Pihak Mengetahui" />
                                    <TextInput
                                        id="pg_mengetahui_nama"
                                        disabled={!canEditFields}
                                        value={form.data.mengetahui_nama}
                                        onChange={(e) => form.setData('mengetahui_nama', e.target.value)}
                                        className="block w-full"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="pg_kepsek" value="Nama Kepala Sekolah" />
                                    <TextInput
                                        id="pg_kepsek"
                                        disabled={!canEditFields}
                                        value={form.data.mengesahkan_nama}
                                        onChange={(e) => form.setData('mengesahkan_nama', e.target.value)}
                                        className="block w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_jenis_nip" value="Jenis ID" />
                                    <select
                                        id="pg_jenis_nip"
                                        disabled={!canEditFields}
                                        value={form.data.mengesahkan_jenis_nip}
                                        onChange={(e) => form.setData('mengesahkan_jenis_nip', e.target.value)}
                                        className={PBD_SELECT_CLASS}
                                    >
                                        <option value="NIP">NIP</option>
                                        <option value="NIY">NIY</option>
                                        <option value="NUPTK">NUPTK</option>
                                    </select>
                                </div>
                                <div>
                                    <InputLabel htmlFor="pg_nip" value="Nomor Identitas" />
                                    <TextInput
                                        id="pg_nip"
                                        disabled={!canEditFields}
                                        value={form.data.mengesahkan_nip}
                                        onChange={(e) => form.setData('mengesahkan_nip', e.target.value)}
                                        className="sikas-num block w-full font-mono"
                                    />
                                </div>
                            </div>
                        </div>

                        {canEditFields && (
                            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <DangerButton type="button" onClick={() => setShowDeleteConfirm(true)}>
                                    <Trash2 className="h-4 w-4" />
                                    Hapus Sesi PBD Ini
                                </DangerButton>
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    <Save className="h-4 w-4" />
                                    {form.processing ? 'Menyimpan...' : 'Simpan Pengaturan'}
                                </PrimaryButton>
                            </div>
                        )}
                    </form>
                </Surface>
            </div>

            {/* Kartu Export PDF & Excel */}
            <div className="space-y-4 lg:col-span-5">
                <Surface
                    title="Cetak PDF Resmi & Export Excel"
                    subtitle="Gunakan hasil cetak sebagai dokumen rujukan resmi penyusunan RKAS pada aplikasi desktop ARKAS."
                    icon={
                        <IconTile tone="sky" size="md">
                            <Printer />
                        </IconTile>
                    }
                >
                    <div className="space-y-3.5">
                        {/* Mini Bento Summary Grid */}
                        <div className="grid grid-cols-3 gap-2.5">
                            <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-3 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400">
                                    Kegiatan RKJP
                                </p>
                                <p className="sikas-num mt-1 text-[16px] font-extrabold text-slate-900 dark:text-white">
                                    {rkjpCount}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-3 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400">
                                    Baris ARKAS
                                </p>
                                <p className="sikas-num mt-1 text-[16px] font-extrabold text-slate-900 dark:text-white">
                                    {arkasCount}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-lime-300/60 bg-lime-100/70 p-3 text-center dark:border-lime-400/25 dark:bg-lime-400/10">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                    Total Anggaran
                                </p>
                                <p className="sikas-num mt-1 truncate text-[13px] font-extrabold text-brand-700 dark:text-lime-300" title={formatRupiah(totalArkas)}>
                                    {formatRupiah(totalArkas)}
                                </p>
                            </div>
                        </div>

                        <a
                            href={route('pbd-arkas.export.rkjp-pdf', plan.id)}
                            target="_blank"
                            rel="noreferrer"
                            className="group flex w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:bg-pastel-lavender/25 hover:shadow-card dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-brand-400/40"
                        >
                            <div className="flex items-center gap-3">
                                <IconTile tone="violet" size="sm">
                                    <Printer />
                                </IconTile>
                                <div>
                                    <p className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Cetak PDF Lembar Kerja RKJP
                                    </p>
                                    <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        Format F4 Landscape dengan Kop Surat & tanda tangan
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition group-hover:bg-pastel-lavender group-hover:text-brand-600 dark:bg-white/5 dark:group-hover:text-brand-300">
                                <ExternalLink className="h-3.5 w-3.5" />
                            </span>
                        </a>

                        <a
                            href={`${route('pbd-arkas.export.arkas-pdf', plan.id)}?uraian_mode=arkas`}
                            target="_blank"
                            rel="noreferrer"
                            className="group flex w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-sky/40 hover:bg-pastel-sky/25 hover:shadow-card dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-sky/40"
                        >
                            <div className="flex items-center gap-3">
                                <IconTile tone="sky" size="sm">
                                    <Printer />
                                </IconTile>
                                <div>
                                    <p className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Cetak PDF Lembar Kerja ARKAS (Uraian SSH)
                                    </p>
                                    <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        Menampilkan uraian katalog SSH & No. Rekening Belanja resmi ARKAS
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition group-hover:bg-pastel-sky group-hover:text-sky dark:bg-white/5 dark:group-hover:text-sky-300">
                                <ExternalLink className="h-3.5 w-3.5" />
                            </span>
                        </a>

                        <a
                            href={`${route('pbd-arkas.export.arkas-pdf', plan.id)}?uraian_mode=sikas`}
                            target="_blank"
                            rel="noreferrer"
                            className="group flex w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-lime-400/60 hover:bg-lime-50/40 hover:shadow-card dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-lime-400/40"
                        >
                            <div className="flex items-center gap-3">
                                <IconTile tone="lime" size="sm">
                                    <Printer />
                                </IconTile>
                                <div>
                                    <p className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Cetak PDF Lembar Kerja ARKAS (Uraian SIKAS)
                                    </p>
                                    <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        Menampilkan uraian jelas & spesifik yang digunakan pada SIKAS
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition group-hover:bg-lime-200 group-hover:text-slate-900 dark:bg-white/5 dark:group-hover:text-lime-300">
                                <ExternalLink className="h-3.5 w-3.5" />
                            </span>
                        </a>

                        <a
                            href={route('pbd-arkas.export.excel', plan.id)}
                            className="group flex w-full items-center justify-between gap-3 rounded-2xl border border-mint/30 bg-pastel-mint/55 px-4 py-3.5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-mint/60 hover:bg-pastel-mint hover:shadow-card dark:border-mint/25 dark:bg-mint/10 dark:hover:bg-mint/15"
                        >
                            <div className="flex items-center gap-3">
                                <IconTile tone="mint" size="sm">
                                    <FileSpreadsheet />
                                </IconTile>
                                <div>
                                    <p className="text-[13px] font-extrabold text-emerald-950 dark:text-emerald-200">
                                        Export Workbook Excel (.xlsx) Lengkap
                                    </p>
                                    <p className="text-[11px] font-medium text-emerald-700 dark:text-emerald-300/80">
                                        3 Sheet: Ringkasan Rapor, Lembar Kerja RKJP & Lembar Kerja ARKAS (dengan rumus)
                                    </p>
                                </div>
                            </div>
                            <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white/80 text-emerald-700 transition group-hover:bg-white dark:bg-white/10 dark:text-mint">
                                <Download className="h-3.5 w-3.5" />
                            </span>
                        </a>
                    </div>
                </Surface>
            </div>

            {canWrite && (
                <PbdModalShell
                    show={showDeleteConfirm}
                    onClose={() => setShowDeleteConfirm(false)}
                    size="compact"
                    maxWidth="md"
                    tone="rose"
                    icon={<AlertTriangle />}
                    title={`Hapus Sesi PBD ${plan.tahun_perencanaan}?`}
                    subtitle="Seluruh data dalam siklus ini akan terhapus permanen."
                    footer={
                        <div className="flex w-full justify-end gap-2">
                            <SecondaryButton type="button" onClick={() => setShowDeleteConfirm(false)}>
                                Batal
                            </SecondaryButton>
                            <DangerButton type="button" onClick={handleDeletePlan}>
                                Ya, Hapus Sesi
                            </DangerButton>
                        </div>
                    }
                >
                    <div className="space-y-3 text-[12px] text-slate-600 dark:text-slate-300">
                        <p>
                            Seluruh data Rapor Pendidikan, RKJP, dan Lembar Kerja ARKAS pada siklus{' '}
                            <strong className="text-slate-900 dark:text-white">
                                Rapor {plan.tahun_rapor} → Perencanaan {plan.tahun_perencanaan}
                            </strong>{' '}
                            akan dihapus permanen.
                        </p>
                        <div className="grid grid-cols-3 gap-2 rounded-2xl border border-rose-200/70 bg-pastel-rose/50 p-3 text-center dark:border-rose-500/20 dark:bg-rose-500/10">
                            <div>
                                <p className="text-[9.5px] font-bold uppercase text-rose-700 dark:text-rose-300">Indikator</p>
                                <p className="sikas-num font-extrabold text-slate-900 dark:text-white">{indicatorsCount}</p>
                            </div>
                            <div>
                                <p className="text-[9.5px] font-bold uppercase text-rose-700 dark:text-rose-300">RKJP</p>
                                <p className="sikas-num font-extrabold text-slate-900 dark:text-white">{rkjpCount}</p>
                            </div>
                            <div>
                                <p className="text-[9.5px] font-bold uppercase text-rose-700 dark:text-rose-300">ARKAS</p>
                                <p className="sikas-num font-extrabold text-slate-900 dark:text-white">{arkasCount}</p>
                            </div>
                        </div>
                    </div>
                </PbdModalShell>
            )}
        </div>
    );
}
