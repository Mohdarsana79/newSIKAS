import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Clock,
    FileSignature,
    MessageSquareWarning,
    MinusCircle,
    PencilLine,
    PlusCircle,
    RotateCcw,
    X,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';
import RkasPergeseranDiffView from './RkasPergeseranDiffView';
import {
    PERGESERAN_CATEGORY_LIST,
    PendingPergeseranSession,
    formatRupiahId,
} from './pergeseranTypes';

interface RkasPergeseranPendingBannerProps {
    pendingPergeseran: PendingPergeseranSession | null;
    canApprove: boolean;
    canWithdraw: boolean;
    approveUrl: string;
    reviseUrl: string;
    withdrawUrl: string;
    onErrorMessage?: (message: string) => void;
}

export default function RkasPergeseranPendingBanner({
    pendingPergeseran,
    canApprove,
    canWithdraw,
    approveUrl,
    reviseUrl,
    withdrawUrl,
    onErrorMessage,
}: RkasPergeseranPendingBannerProps) {
    const [showDiff, setShowDiff] = useState(canApprove);
    const [showApproveModal, setShowApproveModal] = useState(false);
    const [showReviseModal, setShowReviseModal] = useState(false);
    const [showWithdrawModal, setShowWithdrawModal] = useState(false);
    const [approveNote, setApproveNote] = useState('');
    const [reviseNote, setReviseNote] = useState('');
    const [reviseError, setReviseError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    if (!pendingPergeseran) {
        return null;
    }

    const visibleCats = PERGESERAN_CATEGORY_LIST.filter(
        (c) =>
            c.alwaysVisible ||
            (pendingPergeseran.baseline_totals[c.key] ?? 0) > 0 ||
            (pendingPergeseran.final_totals[c.key] ?? 0) > 0,
    );
    const { added, updated, deleted, stats } = pendingPergeseran.changes_summary;
    const totalChanges = stats.added + stats.updated + stats.deleted;

    const handleApproveSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (processing) return;
        setProcessing(true);
        router.post(
            approveUrl,
            { catatan: approveNote },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowApproveModal(false);
                    setApproveNote('');
                },
                onError: (errors) => {
                    const msg =
                        errors.pergeseran ||
                        Object.values(errors)[0] ||
                        'Gagal mengesahkan pergeseran anggaran.';
                    setShowApproveModal(false);
                    onErrorMessage?.(String(msg));
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleReviseSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (processing) return;
        if (reviseNote.trim().length === 0) {
            setReviseError('Mohon isi catatan revisi agar Bendahara mengetahui hal yang perlu diperbaiki.');
            return;
        }
        setReviseError(null);
        setProcessing(true);
        router.post(
            reviseUrl,
            { catatan: reviseNote.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowReviseModal(false);
                    setReviseNote('');
                },
                onError: (errors) => {
                    const msg =
                        errors.catatan ||
                        errors.pergeseran ||
                        Object.values(errors)[0] ||
                        'Gagal mengembalikan pergeseran untuk revisi.';
                    setReviseError(String(msg));
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleWithdrawConfirm = () => {
        if (processing) return;
        setProcessing(true);
        router.post(
            withdrawUrl,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowWithdrawModal(false);
                },
                onError: (errors) => {
                    const msg =
                        errors.pergeseran ||
                        Object.values(errors)[0] ||
                        'Gagal menarik pengajuan pergeseran.';
                    setShowWithdrawModal(false);
                    onErrorMessage?.(String(msg));
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <>
            <Surface
                padding="md"
                className="animate-rise relative overflow-hidden border-2 border-amber-300/90 bg-gradient-to-br from-amber-50/80 via-white to-white dark:border-amber-400/35 dark:from-amber-500/10 dark:via-[#15131F] dark:to-[#15131F]"
            >
                {/* Header */}
                <div className="flex flex-col gap-3 border-b border-amber-200/70 pb-3.5 dark:border-white/10 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-start gap-3">
                        <IconTile tone="amber" size="md">
                            <Clock />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-[13.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Pengajuan Pergeseran ke-{pendingPergeseran.urutan}
                                </h2>
                                <StatusBadge tone="warning" dot>
                                    Menunggu Pengesahan Kepala Sekolah
                                </StatusBadge>
                            </div>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                Diajukan oleh{' '}
                                <strong className="font-bold text-slate-800 dark:text-white">
                                    {pendingPergeseran.submitted_by_name}
                                </strong>
                                {pendingPergeseran.submitted_at ? ` · ${pendingPergeseran.submitted_at}` : ''}.
                                {' '}
                                {canApprove
                                    ? 'Silakan tinjau rincian pergeseran di bawah lalu sahkan atau kembalikan ke Bendahara untuk revisi.'
                                    : 'Pengeditan RKAS dikunci sementara hingga Kepala Sekolah mengesahkan atau Anda menarik pengajuan ini.'}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {canApprove ? (
                            <>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setReviseError(null);
                                        setShowReviseModal(true);
                                    }}
                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-amber-300 bg-white px-3.5 py-2 text-[11px] font-extrabold text-amber-700 shadow-sm transition hover:bg-amber-50 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                                >
                                    <MessageSquareWarning className="h-3.5 w-3.5" />
                                    Minta Revisi
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setShowApproveModal(true)}
                                    className="inline-flex items-center gap-1.5 rounded-2xl bg-emerald-600 px-4 py-2 text-[11px] font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-emerald-700 dark:bg-emerald-500 dark:text-slate-950 dark:hover:bg-emerald-400"
                                >
                                    <FileSignature className="h-3.5 w-3.5" />
                                    Sahkan Pergeseran
                                </button>
                            </>
                        ) : canWithdraw ? (
                            <button
                                type="button"
                                onClick={() => setShowWithdrawModal(true)}
                                className="inline-flex items-center gap-1.5 rounded-2xl border border-amber-300 bg-white px-3.5 py-2 text-[11px] font-extrabold text-amber-700 shadow-sm transition hover:bg-amber-50 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                            >
                                <RotateCcw className="h-3.5 w-3.5" />
                                Tarik Pengajuan
                            </button>
                        ) : null}
                    </div>
                </div>

                {/* Catatan Bendahara */}
                {pendingPergeseran.catatan && (
                    <div className="mt-3 rounded-xl border border-amber-200/80 bg-white/90 px-3.5 py-2.5 text-[11.5px] font-medium text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200">
                        <span className="mr-1.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                            Catatan Bendahara:
                        </span>
                        <span className="italic">&ldquo;{pendingPergeseran.catatan}&rdquo;</span>
                    </div>
                )}

                {/* Ringkasan 3/4 Kategori */}
                <div
                    className={`mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3 ${
                        visibleCats.length >= 4 ? 'xl:grid-cols-4' : ''
                    }`}
                >
                    {visibleCats.map((cat) => (
                        <div
                            key={cat.key}
                            className="rounded-xl border border-emerald-200/80 bg-white px-3.5 py-2.5 shadow-sm dark:border-emerald-400/20 dark:bg-[#1A1826]"
                        >
                            <div className="flex items-center justify-between gap-1 text-[10px] font-bold text-slate-500 dark:text-slate-400">
                                <span>{cat.shortLabel}</span>
                                <span className="font-mono text-[9.5px]">{cat.rekeningCode}</span>
                            </div>
                            <div className="mt-1 flex items-center justify-between gap-1">
                                <span className="text-sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                    {formatRupiahId(pendingPergeseran.final_totals[cat.key] ?? 0)}
                                </span>
                                <span className="inline-flex items-center gap-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                    <CheckCircle2 className="h-3 w-3" />
                                    (0)
                                </span>
                            </div>
                        </div>
                    ))}
                </div>

                {/* Baris Ringkas Stats & Toggle Rincian */}
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <button
                        type="button"
                        onClick={() => setShowDiff((prev) => !prev)}
                        className="inline-flex items-center gap-1.5 text-[11px] font-extrabold text-brand-700 transition hover:text-brand-900 dark:text-lime-300 dark:hover:text-lime-200"
                    >
                        {showDiff ? (
                            <>
                                <ChevronUp className="h-3.5 w-3.5" />
                                Sembunyikan Rincian Perubahan ({totalChanges} item)
                            </>
                        ) : (
                            <>
                                <ChevronDown className="h-3.5 w-3.5" />
                                Lihat Rincian Perubahan ({totalChanges} item)
                            </>
                        )}
                    </button>

                    <div className="flex flex-wrap items-center gap-1.5 text-[10.5px] font-extrabold">
                        <span className="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                            <PlusCircle className="h-3 w-3" />+{stats.added}
                        </span>
                        <span className="inline-flex items-center gap-1 rounded-lg bg-amber-100 px-2 py-0.5 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                            <PencilLine className="h-3 w-3" />~{stats.updated}
                        </span>
                        <span className="inline-flex items-center gap-1 rounded-lg bg-rose-100 px-2 py-0.5 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                            <MinusCircle className="h-3 w-3" />-{stats.deleted}
                        </span>
                    </div>
                </div>

                {showDiff && (
                    <div className="mt-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-white/10 dark:bg-[#12101B]">
                        <RkasPergeseranDiffView added={added} updated={updated} deleted={deleted} />
                    </div>
                )}
            </Surface>

            {/* Modal Sahkan Pergeseran (Kepala Sekolah) */}
            <Modal
                show={showApproveModal}
                onClose={() => !processing && setShowApproveModal(false)}
                maxWidth="md"
            >
                <form
                    onSubmit={handleApproveSubmit}
                    className="relative flex flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]"
                >
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex items-start gap-3">
                            <IconTile tone="mint" size="lg">
                                <FileSignature />
                            </IconTile>
                            <div>
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Sahkan Pergeseran ke-{pendingPergeseran.urutan}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Berikan persetujuan resmi Kepala Sekolah atas pergeseran anggaran ini.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => !processing && setShowApproveModal(false)}
                            className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10"
                            aria-label="Tutup"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="space-y-4 px-6 py-5">
                        <p className="text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            Dengan menekan tombol sahkan, Anda menyetujui perubahan sebanyak{' '}
                            <strong className="font-bold text-slate-900 dark:text-white">
                                {totalChanges} rincian belanja
                            </strong>{' '}
                            pada Pergeseran ke-{pendingPergeseran.urutan} dan menutup sesi pengajuan ini.
                        </p>
                        <div>
                            <label className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Catatan Pengesahan Kepala Sekolah (Opsional)
                            </label>
                            <textarea
                                value={approveNote}
                                onChange={(e) => setApproveNote(e.target.value)}
                                rows={3}
                                placeholder="Contoh: Disetujui sesuai hasil rapat tim BOS sekolah..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-emerald-400 focus:outline-none focus:ring-4 focus:ring-emerald-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton
                            onClick={() => setShowApproveModal(false)}
                            disabled={processing}
                        >
                            Batal
                        </SecondaryButton>
                        <PrimaryButton disabled={processing}>
                            {processing ? 'Mengesahkan...' : 'Setujui & Sahkan Pergeseran'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Modal Minta Revisi (Kepala Sekolah) */}
            <Modal
                show={showReviseModal}
                onClose={() => !processing && setShowReviseModal(false)}
                maxWidth="md"
            >
                <form
                    onSubmit={handleReviseSubmit}
                    className="relative flex flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]"
                >
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex items-start gap-3">
                            <IconTile tone="amber" size="lg">
                                <MessageSquareWarning />
                            </IconTile>
                            <div>
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Minta Revisi Pergeseran ke-{pendingPergeseran.urutan}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Sesi akan dibuka kembali di halaman Bendahara tanpa menghapus perubahan yang sudah dibuat.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => !processing && setShowReviseModal(false)}
                            className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10"
                            aria-label="Tutup"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="space-y-3 px-6 py-5">
                        <div>
                            <label className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Catatan Revisi untuk Bendahara <span className="text-rose-500">*</span>
                            </label>
                            <textarea
                                value={reviseNote}
                                onChange={(e) => {
                                    setReviseNote(e.target.value);
                                    if (reviseError) setReviseError(null);
                                }}
                                rows={3}
                                required
                                placeholder="Contoh: Mohon sesuaikan kembali volume pengadaan kertas ujian pada bulan Mei..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-amber-400 focus:outline-none focus:ring-4 focus:ring-amber-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                            {reviseError && (
                                <p className="mt-1.5 text-[11px] font-bold text-rose-600 dark:text-rose-400">
                                    {reviseError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton
                            onClick={() => setShowReviseModal(false)}
                            disabled={processing}
                        >
                            Batal
                        </SecondaryButton>
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center gap-1.5 rounded-2xl bg-amber-500 px-4 py-2.5 text-[11.5px] font-extrabold text-slate-950 shadow-sm transition hover:bg-amber-400 disabled:opacity-50"
                        >
                            {processing ? 'Mengirim...' : 'Kembalikan untuk Revisi'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Modal Konfirmasi Tarik Pengajuan (Bendahara) */}
            <Modal
                show={showWithdrawModal}
                onClose={() => !processing && setShowWithdrawModal(false)}
                maxWidth="sm"
            >
                <div className="relative flex flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex items-start gap-3">
                            <IconTile tone="amber" size="lg">
                                <RotateCcw />
                            </IconTile>
                            <div>
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Tarik Pengajuan Pergeseran?
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Sesi akan kembali aktif agar Anda dapat mengedit kembali rincian anggaran.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => !processing && setShowWithdrawModal(false)}
                            className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10"
                            aria-label="Tutup"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="px-6 py-5 text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        Pengajuan <strong>Pergeseran ke-{pendingPergeseran.urutan}</strong> akan ditarik dari antrean pengesahan Kepala Sekolah. Perubahan yang sudah Anda buat tidak akan hilang dan dapat diajukan kembali setelah selesai diedit.
                    </div>

                    <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton
                            onClick={() => setShowWithdrawModal(false)}
                            disabled={processing}
                        >
                            Batal
                        </SecondaryButton>
                        <PrimaryButton onClick={handleWithdrawConfirm} disabled={processing}>
                            {processing ? 'Menarik...' : 'Ya, Tarik Pengajuan'}
                        </PrimaryButton>
                    </div>
                </div>
            </Modal>
        </>
    );
}
