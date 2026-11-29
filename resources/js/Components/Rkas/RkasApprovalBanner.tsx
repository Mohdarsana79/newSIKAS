import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    ChevronRight,
    Clock,
    FileSignature,
    MessageSquareWarning,
    RotateCcw,
    Send,
    ShieldCheck,
    X,
} from 'lucide-react';
import { FormEventHandler, useId, useState } from 'react';
import { formatRupiahId } from '@/Components/Rkas/pergeseranTypes';

export type RkasApprovalStatus = 'draft' | 'menunggu_pengesahan' | 'disetujui';
export type RkasApprovalScope = 'rkas' | 'rkas_perubahan';

type ApprovalModalView =
    | null
    | 'info'
    | 'submit'
    | 'withdraw'
    | 'reopen'
    | 'approve'
    | 'revise'
    | 'unapprove';

type ApprovalVisualState =
    | 'approved_auto'
    | 'approved_kepsek'
    | 'pending'
    | 'needs_revision'
    | 'draft';

interface RkasApprovalBannerProps {
    scope: RkasApprovalScope;
    anggaran: {
        id: number;
        pagu_total?: string;
        pagu_total_raw?: number;
        status_persetujuan?: string;
        disahkan_otomatis?: boolean;
        diajukan_user?: { id: number; name: string } | null;
        tanggal_pengajuan?: string | null;
        catatan_pengajuan?: string | null;
        persetujuan_user?: { id: number; name: string } | null;
        tanggal_persetujuan?: string | null;
        catatan_persetujuan?: string | null;
    };
    currentUserId?: number | null;
    isKepalaSekolah: boolean;
    canApprove: boolean;
    canSubmit: boolean;
    hasKepalaSekolahApprover: boolean;
    itemsCount: number;
    dianggarkanTotal: number;
    isLockedByPerubahan?: boolean;
    isPergeseranBusy?: boolean;
    reviewStats?: {
        disetujui: number;
        perluRevisi: number;
        sudahDiperbaiki: number;
    };
    onErrorMessage?: (message: string) => void;
}

export default function RkasApprovalBanner({
    scope,
    anggaran,
    currentUserId = null,
    isKepalaSekolah,
    canApprove,
    canSubmit,
    hasKepalaSekolahApprover,
    itemsCount,
    dianggarkanTotal,
    isLockedByPerubahan = false,
    isPergeseranBusy = false,
    reviewStats,
    onErrorMessage,
}: RkasApprovalBannerProps) {
    const vRoute = useVariantRoute();
    const idPrefix = useId();
    const modalTitleId = `${idPrefix}-approval-modal-title`;
    const submitNoteId = `${idPrefix}-submit-note`;
    const approveNoteId = `${idPrefix}-approve-note`;
    const reviseNoteId = `${idPrefix}-revise-note`;
    const reviseErrorId = `${idPrefix}-revise-error`;

    const docLabel = scope === 'rkas_perubahan' ? 'RKAS Perubahan' : 'RKAS Awal';
    const isSelfSubmitted =
        currentUserId !== null &&
        anggaran.diajukan_user?.id !== undefined &&
        anggaran.diajukan_user.id === currentUserId;
    const canApproveThisSubmission = canApprove && !isSelfSubmitted;
    const status: RkasApprovalStatus =
        anggaran.status_persetujuan === 'disetujui'
            ? 'disetujui'
            : anggaran.status_persetujuan === 'menunggu_pengesahan'
              ? 'menunggu_pengesahan'
              : 'draft';
    const isAutoApproved = status === 'disetujui' && Boolean(anggaran.disahkan_otomatis);
    const hasRevisionNote = status === 'draft' && Boolean(anggaran.catatan_persetujuan);

    const visualState: ApprovalVisualState =
        status === 'disetujui'
            ? isAutoApproved
                ? 'approved_auto'
                : 'approved_kepsek'
            : status === 'menunggu_pengesahan'
              ? 'pending'
              : hasRevisionNote
                ? 'needs_revision'
                : 'draft';

    const [activeModal, setActiveModal] = useState<ApprovalModalView>(null);
    const [submitNote, setSubmitNote] = useState('');
    const [approveNote, setApproveNote] = useState('');
    const [reviseNote, setReviseNote] = useState('');
    const [reviseError, setReviseError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const paguRaw = typeof anggaran.pagu_total_raw === 'number' ? anggaran.pagu_total_raw : 0;
    const paguDiff = Math.round((paguRaw - dianggarkanTotal) * 100) / 100;
    const hasPaguMismatch = paguRaw > 0 && Math.abs(paguDiff) > 0.01;
    const submitDisabled = itemsCount === 0 || isPergeseranBusy || isLockedByPerubahan;
    const submitDisabledReason = isLockedByPerubahan
        ? 'RKAS Awal terkunci karena RKAS Perubahan sudah dibuat'
        : isPergeseranBusy
          ? 'Selesaikan atau batalkan sesi Pergeseran terlebih dahulu'
          : itemsCount === 0
            ? `Tambahkan minimal 1 rincian belanja sebelum mengajukan ${docLabel}`
            : undefined;

    const closeModal = () => {
        if (!processing) {
            setActiveModal(null);
        }
    };

    const handlePost = (
        routeName: string,
        payload: Record<string, unknown>,
        onSuccessCallback: () => void,
        fallbackError: string,
    ) => {
        if (processing) return;
        setProcessing(true);
        router.post(
            vRoute(routeName, anggaran.id),
            { scope, ...payload },
            {
                preserveScroll: true,
                onSuccess: () => onSuccessCallback(),
                onError: (errors) => {
                    const msg =
                        errors.pengajuan ||
                        errors.catatan ||
                        Object.values(errors)[0] ||
                        fallbackError;
                    setActiveModal(null);
                    onErrorMessage?.(String(msg));
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleSubmitConfirm: FormEventHandler = (e) => {
        e.preventDefault();
        handlePost(
            'penganggaran.submit',
            { catatan: submitNote },
            () => {
                setActiveModal(null);
                setSubmitNote('');
            },
            `Gagal mengajukan ${docLabel}.`,
        );
    };

    const handleWithdrawConfirm = () => {
        handlePost(
            'penganggaran.withdraw',
            {},
            () => setActiveModal(null),
            `Gagal menarik pengajuan ${docLabel}.`,
        );
    };

    const handleReopenConfirm = () => {
        handlePost(
            'penganggaran.reopen',
            {},
            () => setActiveModal(null),
            `Gagal membuka kembali draft ${docLabel}.`,
        );
    };

    const handleApproveSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        handlePost(
            'penganggaran.approve',
            { catatan_persetujuan: approveNote },
            () => {
                setActiveModal(null);
                setApproveNote('');
            },
            `Gagal mengesahkan ${docLabel}.`,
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
            vRoute('penganggaran.revise', anggaran.id),
            { scope, catatan: reviseNote.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveModal(null);
                    setReviseNote('');
                },
                onError: (errors) => {
                    const msg =
                        errors.catatan ||
                        errors.pengajuan ||
                        Object.values(errors)[0] ||
                        `Gagal mengembalikan ${docLabel} untuk revisi.`;
                    setReviseError(String(msg));
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleUnapproveConfirm = () => {
        handlePost(
            'penganggaran.unapprove',
            {},
            () => setActiveModal(null),
            `Gagal membatalkan pengesahan ${docLabel}.`,
        );
    };

    const renderStatsBadges = () => {
        if (!reviewStats) return null;
        const { disetujui, perluRevisi, sudahDiperbaiki } = reviewStats;
        if (disetujui === 0 && perluRevisi === 0 && sudahDiperbaiki === 0) return null;

        return (
            <div className="flex flex-wrap items-center gap-1.5">
                {sudahDiperbaiki > 0 && (
                    <StatusBadge tone="info" dot>
                        {isKepalaSekolah
                            ? `${sudahDiperbaiki} Menunggu Verifikasi Revisi`
                            : `${sudahDiperbaiki} Sedang Diajukan`}
                    </StatusBadge>
                )}
                {perluRevisi > 0 && (
                    <StatusBadge tone="warning" dot>
                        {perluRevisi} Perlu Revisi
                    </StatusBadge>
                )}
                {disetujui > 0 && (
                    <StatusBadge tone="success" dot>
                        {disetujui} Belanja Disetujui
                    </StatusBadge>
                )}
            </div>
        );
    };

    const renderPaguSummary = (showMismatchWarning: boolean, withSubmitHint = false) => (
        <>
            <div className="grid grid-cols-2 gap-2.5">
                <div className="rounded-xl border border-slate-200/80 bg-slate-50/80 p-3 dark:border-white/10 dark:bg-white/5">
                    <div className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">
                        Pagu BOSP
                    </div>
                    <div className="mt-1 text-sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                        {anggaran.pagu_total ? `Rp ${anggaran.pagu_total}` : formatRupiahId(paguRaw)}
                    </div>
                </div>
                <div className="rounded-xl border border-slate-200/80 bg-slate-50/80 p-3 dark:border-white/10 dark:bg-white/5">
                    <div className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">
                        Dianggarkan ({itemsCount} item)
                    </div>
                    <div className="mt-1 text-sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                        {formatRupiahId(dianggarkanTotal)}
                    </div>
                </div>
            </div>

            {showMismatchWarning && hasPaguMismatch && (
                <div className="flex items-start gap-2.5 rounded-xl border border-amber-300/80 bg-amber-50/90 px-3.5 py-2.5 text-[11px] font-semibold text-amber-800 dark:border-amber-400/25 dark:bg-amber-500/10 dark:text-amber-200">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>
                        Total dianggarkan berbeda sebesar{' '}
                        <strong className="font-extrabold">
                            {formatRupiahId(Math.abs(paguDiff))}
                        </strong>{' '}
                        ({paguDiff > 0 ? 'sisa belum dianggarkan' : 'melebihi pagu'}) dari Pagu BOSP.
                        {withSubmitHint &&
                            ' Anda tetap dapat mengajukan bila memang direncanakan demikian.'}
                    </span>
                </div>
            )}
        </>
    );

    const visualConfigMap: Record<
        ApprovalVisualState,
        {
            badgeLabel: string;
            ariaLabel: string;
            title: string;
            badgeClass: string;
            pulseDot: boolean;
            iconTileTone: 'sky' | 'mint' | 'amber';
            statusTone: 'info' | 'success' | 'warning';
            statusLabel: string;
            badgeIcon: JSX.Element;
            tileIcon: JSX.Element;
        }
    > = {
        approved_auto: {
            badgeLabel: 'Sudah Disahkan',
            ariaLabel: `Status ${docLabel}: Sudah Disahkan. Klik untuk melihat informasi pengesahan`,
            title: `Sudah Disahkan Otomatis · Klik untuk detail pengesahan ${docLabel}`,
            badgeClass:
                'border-sky-200/90 bg-pastel-sky/90 text-sky-700 hover:border-sky-300 hover:bg-sky-100/90 focus-visible:ring-sky-300 dark:border-sky-400/25 dark:bg-sky/15 dark:text-sky-300 dark:hover:bg-sky/25',
            pulseDot: false,
            iconTileTone: 'sky',
            statusTone: 'info',
            statusLabel: 'Disahkan Otomatis (Tanpa Akun Kepsek)',
            badgeIcon: <ShieldCheck className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />,
            tileIcon: <ShieldCheck />,
        },
        approved_kepsek: {
            badgeLabel: 'Sudah Disahkan',
            ariaLabel: `Status ${docLabel}: Sudah Disahkan. Klik untuk melihat informasi pengesahan`,
            title: `Sudah Disahkan Kepala Sekolah · Klik untuk detail pengesahan ${docLabel}`,
            badgeClass:
                'border-emerald-200/90 bg-pastel-mint/90 text-emerald-700 hover:border-emerald-300 hover:bg-emerald-100/90 focus-visible:ring-emerald-300 dark:border-emerald-400/25 dark:bg-mint/15 dark:text-emerald-300 dark:hover:bg-mint/25',
            pulseDot: false,
            iconTileTone: 'mint',
            statusTone: 'success',
            statusLabel: 'Disahkan Kepala Sekolah',
            badgeIcon: <ShieldCheck className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />,
            tileIcon: <ShieldCheck />,
        },
        pending: {
            badgeLabel: 'Menunggu Pengesahan',
            ariaLabel: `Status ${docLabel}: Menunggu Pengesahan. Klik untuk melihat detail dan aksi pengesahan`,
            title: `Menunggu Pengesahan Kepala Sekolah · Klik untuk detail & aksi`,
            badgeClass:
                'border-amber-300/90 bg-pastel-amber/90 text-amber-800 hover:border-amber-400 hover:bg-amber-100/90 focus-visible:ring-amber-300 dark:border-amber-400/30 dark:bg-amber-400/15 dark:text-amber-200 dark:hover:bg-amber-400/25',
            pulseDot: true,
            iconTileTone: 'amber',
            statusTone: 'warning',
            statusLabel: 'Menunggu Pengesahan Kepala Sekolah',
            badgeIcon: <Clock className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />,
            tileIcon: <Clock />,
        },
        needs_revision: {
            badgeLabel: 'Perlu Revisi',
            ariaLabel: `Status ${docLabel}: Perlu Revisi Kepala Sekolah. Klik untuk melihat catatan revisi dan mengajukan ulang`,
            title: `Ada catatan revisi Kepala Sekolah · Klik untuk detail & ajukan ulang`,
            badgeClass:
                'border-amber-300/90 bg-amber-50 text-amber-800 hover:border-amber-400 hover:bg-amber-100/90 focus-visible:ring-amber-300 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25',
            pulseDot: true,
            iconTileTone: 'amber',
            statusTone: 'warning',
            statusLabel: 'Perlu Revisi Kepala Sekolah',
            badgeIcon: <AlertTriangle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />,
            tileIcon: <AlertTriangle />,
        },
        draft: {
            badgeLabel: 'Draft · Belum Diajukan',
            ariaLabel: `Status ${docLabel}: Draft belum diajukan. Klik untuk melihat detail dan mengajukan pengesahan`,
            title: `Draft ${docLabel} belum diajukan · Klik untuk detail & ajukan`,
            badgeClass:
                'border-slate-200/90 bg-slate-100/90 text-slate-700 hover:border-slate-300 hover:bg-slate-200/70 focus-visible:ring-slate-300 dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/15',
            pulseDot: false,
            iconTileTone: 'amber',
            statusTone: 'warning',
            statusLabel: 'Draft · Belum Diajukan',
            badgeIcon: (
                <Clock
                    className="h-3.5 w-3.5 shrink-0 text-amber-500 dark:text-amber-400"
                    aria-hidden="true"
                />
            ),
            tileIcon: <Clock />,
        },
    };

    const currentVisual = visualConfigMap[visualState];
    const modalMaxWidth: 'sm' | 'md' =
        activeModal === 'withdraw' || activeModal === 'reopen' || activeModal === 'unapprove'
            ? 'sm'
            : 'md';

    const renderCloseButton = () => (
        <button
            type="button"
            onClick={closeModal}
            disabled={processing}
            className="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 disabled:opacity-50 dark:bg-white/5 dark:hover:bg-white/10 dark:hover:text-white"
            aria-label="Tutup"
        >
            <X className="h-3.5 w-3.5" aria-hidden="true" />
        </button>
    );

    const renderActiveModalContent = () => {
        if (activeModal === 'info') {
            return (
                <div className="relative flex max-h-[90vh] flex-col overflow-hidden">
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone={currentVisual.iconTileTone} size="lg">
                                {currentVisual.tileIcon}
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Informasi Pengesahan {docLabel}
                                </h2>
                                <div className="mt-1">
                                    <StatusBadge tone={currentVisual.statusTone} dot>
                                        {currentVisual.statusLabel}
                                    </StatusBadge>
                                </div>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>

                    <div className="sikas-scroll flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        {status === 'disetujui' ? (
                            <>
                                <div
                                    className={`rounded-2xl border p-4 ${
                                        isAutoApproved
                                            ? 'border-sky-200/80 bg-sky-50/70 dark:border-sky-400/20 dark:bg-sky-500/10'
                                            : 'border-emerald-200/80 bg-emerald-50/70 dark:border-emerald-400/20 dark:bg-emerald-500/10'
                                    }`}
                                >
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <div className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                                {isAutoApproved ? 'Diajukan Oleh' : 'Disetujui Oleh'}
                                            </div>
                                            <div className="mt-0.5 text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                {isAutoApproved
                                                    ? anggaran.diajukan_user?.name || 'Bendahara'
                                                    : anggaran.persetujuan_user?.name || 'Kepala Sekolah'}
                                            </div>
                                        </div>
                                        <div>
                                            <div className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                                Tanggal Pengesahan
                                            </div>
                                            <div className="mt-0.5 text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                {anggaran.tanggal_persetujuan || '-'}
                                            </div>
                                        </div>
                                        {!isAutoApproved && anggaran.diajukan_user?.name && (
                                            <div className="sm:col-span-2">
                                                <div className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                                    Diajukan Oleh
                                                </div>
                                                <div className="mt-0.5 text-[11.5px] font-bold text-slate-700 dark:text-slate-200">
                                                    {anggaran.diajukan_user.name}
                                                    {anggaran.tanggal_pengajuan
                                                        ? ` · ${anggaran.tanggal_pengajuan}`
                                                        : ''}
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {!isAutoApproved && anggaran.catatan_persetujuan && (
                                    <div className="rounded-xl border border-emerald-200/70 bg-white/80 px-3.5 py-2.5 text-[11.5px] font-medium text-slate-700 dark:border-emerald-400/20 dark:bg-white/5 dark:text-slate-200">
                                        <div className="mb-1 text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                            Catatan Kepala Sekolah
                                        </div>
                                        <p className="italic">&ldquo;{anggaran.catatan_persetujuan}&rdquo;</p>
                                    </div>
                                )}

                                {isAutoApproved && anggaran.catatan_pengajuan && (
                                    <div className="rounded-xl border border-sky-200/70 bg-white/80 px-3.5 py-2.5 text-[11.5px] font-medium text-slate-700 dark:border-sky-400/20 dark:bg-white/5 dark:text-slate-200">
                                        <div className="mb-1 text-[10px] font-extrabold uppercase tracking-wider text-sky-700 dark:text-sky-300">
                                            Catatan Pengajuan
                                        </div>
                                        <p className="italic">&ldquo;{anggaran.catatan_pengajuan}&rdquo;</p>
                                    </div>
                                )}

                                {isAutoApproved && canSubmit && !isLockedByPerubahan && isPergeseranBusy && (
                                    <div className="flex items-start gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
                                        <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                        <span>
                                            Selesaikan atau batalkan sesi Pergeseran terlebih dahulu untuk membuka kembali draft.
                                        </span>
                                    </div>
                                )}
                            </>
                        ) : status === 'menunggu_pengesahan' ? (
                            <>
                                <div className="rounded-2xl border border-amber-200/90 bg-amber-50/70 p-4 dark:border-amber-400/25 dark:bg-amber-500/10">
                                    <p className="text-[12px] font-medium leading-relaxed text-slate-700 dark:text-slate-200">
                                        Diajukan oleh{' '}
                                        <strong className="font-extrabold text-slate-900 dark:text-white">
                                            {anggaran.diajukan_user?.name || 'Bendahara'}
                                        </strong>
                                        {anggaran.tanggal_pengajuan && ` · ${anggaran.tanggal_pengajuan}`}.{' '}
                                        {canApproveThisSubmission
                                            ? `Silakan telaah rincian belanja lalu sahkan ${docLabel} atau kembalikan untuk revisi.`
                                            : 'Pengeditan dikunci sementara hingga Kepala Sekolah mengesahkan atau Anda menarik pengajuan ini.'}
                                    </p>
                                </div>

                                {anggaran.catatan_pengajuan && (
                                    <div className="rounded-xl border border-amber-200/80 bg-white/90 px-3.5 py-2.5 text-[11.5px] font-medium text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200">
                                        <div className="mb-1 text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                                            Catatan Bendahara
                                        </div>
                                        <p className="italic">&ldquo;{anggaran.catatan_pengajuan}&rdquo;</p>
                                    </div>
                                )}
                            </>
                        ) : (
                            <>
                                <div className="rounded-2xl border border-slate-200/80 bg-slate-50/80 p-4 dark:border-white/10 dark:bg-white/5">
                                    <p className="text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                        {canApprove
                                            ? `Menunggu Bendahara mengajukan dokumen ${docLabel} untuk ditelaah dan disahkan.`
                                            : hasKepalaSekolahApprover
                                              ? `Lengkapi rincian belanja lalu ajukan ${docLabel} agar tampil di akun Kepala Sekolah untuk disahkan.`
                                              : `Tidak terdeteksi akun Kepala Sekolah — pengajuan ${docLabel} akan langsung disahkan secara otomatis.`}
                                    </p>
                                </div>

                                {anggaran.catatan_persetujuan && (
                                    <div className="flex items-start gap-2.5 rounded-xl border border-amber-300/80 bg-amber-50/80 px-3.5 py-2.5 text-[11.5px] font-medium text-amber-900 dark:border-amber-400/25 dark:bg-amber-500/10 dark:text-amber-200">
                                        <AlertTriangle
                                            className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400"
                                            aria-hidden="true"
                                        />
                                        <div>
                                            <div className="mb-0.5 text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                                                Catatan Revisi Kepala Sekolah
                                            </div>
                                            <span className="italic">&ldquo;{anggaran.catatan_persetujuan}&rdquo;</span>
                                        </div>
                                    </div>
                                )}

                                {canSubmit && !isLockedByPerubahan && submitDisabled && submitDisabledReason && (
                                    <div className="flex items-start gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
                                        <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                                        <span>{submitDisabledReason}</span>
                                    </div>
                                )}
                            </>
                        )}

                        {renderPaguSummary(status !== 'disetujui')}
                        {renderStatsBadges()}
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal}>Tutup</SecondaryButton>

                        {status === 'disetujui' && canApprove && !isAutoApproved && (
                            <button
                                type="button"
                                onClick={() => setActiveModal('unapprove')}
                                className="inline-flex shrink-0 items-center gap-1.5 rounded-2xl border border-rose-200 bg-pastel-rose px-3.5 py-2 text-[11px] font-extrabold text-rose-600 transition hover:bg-rose-100 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/15"
                                title="Batalkan pengesahan untuk review ulang"
                            >
                                <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                Batalkan Persetujuan
                            </button>
                        )}

                        {status === 'disetujui' &&
                            isAutoApproved &&
                            canSubmit &&
                            !isLockedByPerubahan &&
                            !isPergeseranBusy && (
                                <button
                                    type="button"
                                    onClick={() => setActiveModal('reopen')}
                                    className="inline-flex shrink-0 items-center gap-1.5 rounded-2xl border border-sky-200 bg-white px-3.5 py-2 text-[11px] font-extrabold text-sky-700 shadow-sm transition hover:bg-sky-50 dark:border-sky-400/25 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20"
                                    title={`Buka kembali ${docLabel} ke status draft`}
                                >
                                    <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                    Buka Kembali Draft
                                </button>
                            )}

                        {status === 'menunggu_pengesahan' && canApproveThisSubmission && (
                            <>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setReviseError(null);
                                        setActiveModal('revise');
                                    }}
                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-amber-300 bg-white px-3.5 py-2 text-[11px] font-extrabold text-amber-700 shadow-sm transition hover:bg-amber-50 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                                >
                                    <MessageSquareWarning className="h-3.5 w-3.5" aria-hidden="true" />
                                    Minta Revisi
                                </button>
                                <PrimaryButton onClick={() => setActiveModal('approve')}>
                                    <FileSignature className="h-4 w-4" aria-hidden="true" />
                                    Sahkan {docLabel}
                                </PrimaryButton>
                            </>
                        )}

                        {status === 'menunggu_pengesahan' && !canApproveThisSubmission && canSubmit && (
                            <button
                                type="button"
                                onClick={() => setActiveModal('withdraw')}
                                className="inline-flex items-center gap-1.5 rounded-2xl border border-amber-300 bg-white px-3.5 py-2 text-[11px] font-extrabold text-amber-700 shadow-sm transition hover:bg-amber-50 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                            >
                                <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                Tarik Pengajuan
                            </button>
                        )}

                        {status === 'draft' && canSubmit && !isLockedByPerubahan && (
                            <PrimaryButton
                                onClick={() => setActiveModal('submit')}
                                disabled={submitDisabled}
                                title={submitDisabledReason}
                                className="shrink-0"
                            >
                                <Send className="h-3.5 w-3.5" aria-hidden="true" />
                                {hasKepalaSekolahApprover
                                    ? `Ajukan ${docLabel}`
                                    : `Ajukan & Sahkan ${docLabel}`}
                            </PrimaryButton>
                        )}
                    </div>
                </div>
            );
        }

        if (activeModal === 'submit') {
            return (
                <form
                    onSubmit={handleSubmitConfirm}
                    className="relative flex max-h-[90vh] flex-col overflow-hidden"
                >
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="lime" size="lg">
                                <Send />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {hasKepalaSekolahApprover
                                        ? `Ajukan ${docLabel} ke Kepala Sekolah`
                                        : `Ajukan & Sahkan ${docLabel}`}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    {hasKepalaSekolahApprover
                                        ? `Pengajuan akan tampil di halaman & notifikasi Kepala Sekolah untuk ditelaah dan disahkan.`
                                        : `Tidak ada akun Kepala Sekolah yang terdeteksi — dokumen akan langsung disahkan otomatis.`}
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>

                    <div className="sikas-scroll flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        {renderPaguSummary(true, true)}

                        <div>
                            <label
                                htmlFor={submitNoteId}
                                className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Catatan Pengajuan (Opsional)
                            </label>
                            <textarea
                                id={submitNoteId}
                                value={submitNote}
                                onChange={(e) => setSubmitNote(e.target.value)}
                                rows={3}
                                placeholder={`Contoh: Rincian ${docLabel} sudah disesuaikan dengan usulan guru dan rapat tim BOS...`}
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton disabled={processing}>
                            {processing
                                ? 'Mengajukan...'
                                : hasKepalaSekolahApprover
                                  ? `Ajukan ${docLabel}`
                                  : `Ajukan & Sahkan`}
                        </PrimaryButton>
                    </div>
                </form>
            );
        }

        if (activeModal === 'withdraw') {
            return (
                <div className="relative flex max-h-[90vh] flex-col overflow-hidden">
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="amber" size="lg">
                                <RotateCcw />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Tarik Pengajuan {docLabel}?
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Dokumen akan kembali berstatus draft dan dapat diedit ulang.
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>
                    <div className="px-6 py-5 text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        Pengajuan <strong>{docLabel}</strong> akan ditarik dari antrean pengesahan Kepala Sekolah. Anda dapat mengedit kembali rincian lalu mengajukannya ulang.
                    </div>
                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton onClick={handleWithdrawConfirm} disabled={processing}>
                            {processing ? 'Menarik...' : 'Ya, Tarik Pengajuan'}
                        </PrimaryButton>
                    </div>
                </div>
            );
        }

        if (activeModal === 'reopen') {
            return (
                <div className="relative flex max-h-[90vh] flex-col overflow-hidden">
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="sky" size="lg">
                                <RotateCcw />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Buka Kembali Draft {docLabel}?
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Kembalikan status pengesahan otomatis menjadi draft.
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>
                    <div className="px-6 py-5 text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        Status <strong>{docLabel}</strong> akan dikembalikan ke <strong>Draft</strong> agar dapat diajukan ulang setelah penyesuaian selesai.
                    </div>
                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton onClick={handleReopenConfirm} disabled={processing}>
                            {processing ? 'Memproses...' : 'Ya, Buka Kembali Draft'}
                        </PrimaryButton>
                    </div>
                </div>
            );
        }

        if (activeModal === 'approve') {
            return (
                <form
                    onSubmit={handleApproveSubmit}
                    className="relative flex max-h-[90vh] flex-col overflow-hidden"
                >
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="lime" size="lg">
                                <FileSignature />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Persetujuan &amp; Pengesahan {docLabel}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Berikan stempel pengesahan resmi Kepala Sekolah untuk dokumen {docLabel} ini.
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>

                    <div className="sikas-scroll flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        <p className="text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            Dengan menekan tombol setujui, Anda selaku{' '}
                            <strong className="font-bold text-slate-900 dark:text-white">Kepala Sekolah</strong>{' '}
                            menyatakan telah menelaah dan menyetujui rencana belanja pada dokumen {docLabel} ini.
                        </p>

                        <div>
                            <label
                                htmlFor={approveNoteId}
                                className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Catatan Pengesahan (Opsional)
                            </label>
                            <textarea
                                id={approveNoteId}
                                value={approveNote}
                                onChange={(e) => setApproveNote(e.target.value)}
                                rows={3}
                                placeholder="Contoh: Disetujui dengan catatan alokasi sarpras diprioritaskan pada Semester 1..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton disabled={processing}>
                            {processing ? 'Menyimpan...' : `Setujui & Sahkan ${docLabel}`}
                        </PrimaryButton>
                    </div>
                </form>
            );
        }

        if (activeModal === 'revise') {
            return (
                <form
                    onSubmit={handleReviseSubmit}
                    className="relative flex max-h-[90vh] flex-col overflow-hidden"
                >
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="amber" size="lg">
                                <MessageSquareWarning />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Minta Revisi {docLabel}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Dokumen akan dikembalikan ke Bendahara (status Draft) beserta catatan revisi Anda.
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>

                    <div className="sikas-scroll flex-1 space-y-3 overflow-y-auto px-6 py-5">
                        <div>
                            <label
                                htmlFor={reviseNoteId}
                                className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400"
                            >
                                Catatan Revisi untuk Bendahara <span className="text-rose-500">*</span>
                            </label>
                            <textarea
                                id={reviseNoteId}
                                value={reviseNote}
                                onChange={(e) => {
                                    setReviseNote(e.target.value);
                                    if (reviseError) setReviseError(null);
                                }}
                                rows={3}
                                required
                                aria-invalid={reviseError ? true : undefined}
                                aria-describedby={reviseError ? reviseErrorId : undefined}
                                placeholder="Contoh: Mohon sesuaikan rincian pengadaan buku perpustakaan pada semester 1..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-amber-400 focus:outline-none focus:ring-4 focus:ring-amber-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                            {reviseError && (
                                <p
                                    id={reviseErrorId}
                                    role="alert"
                                    className="mt-1.5 text-[11px] font-bold text-rose-600 dark:text-rose-400"
                                >
                                    {reviseError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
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
            );
        }

        if (activeModal === 'unapprove') {
            return (
                <div className="relative flex max-h-[90vh] flex-col overflow-hidden">
                    <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex min-w-0 items-start gap-3">
                            <IconTile tone="rose" size="lg">
                                <AlertTriangle />
                            </IconTile>
                            <div className="min-w-0">
                                <h2
                                    id={modalTitleId}
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Batalkan Pengesahan {docLabel}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Kembalikan dokumen {docLabel} ke status draft untuk penelaahan ulang.
                                </p>
                            </div>
                        </div>
                        {renderCloseButton()}
                    </div>

                    <div className="px-6 py-5 text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        Apakah Anda yakin ingin membatalkan persetujuan / pengesahan dokumen {docLabel} ini?
                    </div>

                    <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeModal} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={handleUnapproveConfirm} disabled={processing}>
                            {processing ? 'Membatalkan...' : 'Ya, Batalkan'}
                        </DangerButton>
                    </div>
                </div>
            );
        }

        return null;
    };

    return (
        <>
            <button
                type="button"
                onClick={() => setActiveModal('info')}
                aria-label={currentVisual.ariaLabel}
                aria-haspopup="dialog"
                aria-expanded={activeModal !== null}
                title={currentVisual.title}
                className={`group inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10.5px] font-extrabold tracking-tight shadow-sm transition-all duration-150 hover:-translate-y-px focus:outline-none focus-visible:ring-2 ${currentVisual.badgeClass}`}
            >
                {currentVisual.pulseDot && (
                    <span className="relative flex h-1.5 w-1.5 shrink-0" aria-hidden="true">
                        <span className="absolute inline-flex h-full w-full rounded-full bg-amber-500 opacity-75 motion-safe:animate-ping" />
                        <span className="relative inline-flex h-1.5 w-1.5 rounded-full bg-amber-500" />
                    </span>
                )}
                {currentVisual.badgeIcon}
                <span>{currentVisual.badgeLabel}</span>
                <ChevronRight
                    className="h-3 w-3 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5"
                    aria-hidden="true"
                />
            </button>

            <Modal
                show={activeModal !== null}
                onClose={closeModal}
                closeable={!processing}
                maxWidth={modalMaxWidth}
                ariaLabelledBy={modalTitleId}
            >
                {renderActiveModalContent()}
            </Modal>
        </>
    );
}
