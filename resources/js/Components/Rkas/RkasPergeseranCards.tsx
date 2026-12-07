import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    CheckCircle2,
    Download,
    Loader2,
    RotateCcw,
    Send,
    X,
} from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';
import {
    ActivePergeseranSession,
    PERGESERAN_CATEGORY_LIST,
    PergeseranCategoryKey,
    computeCurrentCategoryTotals,
    formatRupiahId,
} from './pergeseranTypes';

interface RkasPergeseranCardsProps {
    activePergeseran: ActivePergeseranSession | null;
    items: Array<{
        total: string;
        total_raw?: number;
        kode_rekening?: string;
        rekening?: string;
        pergeseran_category?: PergeseranCategoryKey;
    }>;
    submitUrl: string;
    cancelUrl: string;
    isReadOnly: boolean;
    hasKepalaSekolahApprover?: boolean;
    showArkasPull?: boolean;
    isCheckingArkas?: boolean;
    onPullArkasPergeseran?: () => void;
    onErrorMessage?: (message: string) => void;
}

export default function RkasPergeseranCards({
    activePergeseran,
    items,
    submitUrl,
    cancelUrl,
    isReadOnly,
    hasKepalaSekolahApprover = false,
    showArkasPull = false,
    isCheckingArkas = false,
    onPullArkasPergeseran,
    onErrorMessage,
}: RkasPergeseranCardsProps) {
    const [showSubmitModal, setShowSubmitModal] = useState(false);
    const [showCancelModal, setShowCancelModal] = useState(false);
    const [catatan, setCatatan] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isCancelling, setIsCancelling] = useState(false);

    const currentTotals = useMemo(() => computeCurrentCategoryTotals(items), [items]);

    const cardMetrics = useMemo(() => {
        if (!activePergeseran) return [];
        return PERGESERAN_CATEGORY_LIST.map((meta) => {
            const baseline = Math.round((activePergeseran.baseline_totals[meta.key] ?? 0) * 100) / 100;
            const current = Math.round((currentTotals[meta.key] ?? 0) * 100) / 100;
            const diff = Math.round((current - baseline) * 100) / 100;
            const visible = meta.alwaysVisible || baseline > 0 || current > 0;
            return {
                ...meta,
                baseline,
                current,
                diff,
                isBalanced: Math.abs(diff) <= 0.01,
                visible,
            };
        }).filter((c) => c.visible);
    }, [activePergeseran, currentTotals]);

    if (!activePergeseran) {
        return null;
    }

    const allBalanced = cardMetrics.every((c) => c.isBalanced);
    const imbalancedCards = cardMetrics.filter((c) => !c.isBalanced);

    const handleConfirmSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!allBalanced || isSubmitting) return;

        setIsSubmitting(true);
        router.post(
            submitUrl,
            { catatan },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowSubmitModal(false);
                    setCatatan('');
                },
                onError: (errors) => {
                    const msg =
                        errors.pergeseran ||
                        Object.values(errors)[0] ||
                        'Gagal mengajukan pergeseran anggaran.';
                    setShowSubmitModal(false);
                    onErrorMessage?.(String(msg));
                },
                onFinish: () => setIsSubmitting(false),
            },
        );
    };

    const handleConfirmCancel = () => {
        if (isCancelling) return;

        setIsCancelling(true);
        router.post(
            cancelUrl,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowCancelModal(false);
                },
                onError: (errors) => {
                    const msg =
                        errors.pergeseran ||
                        Object.values(errors)[0] ||
                        'Gagal membatalkan sesi pergeseran.';
                    setShowCancelModal(false);
                    onErrorMessage?.(String(msg));
                },
                onFinish: () => setIsCancelling(false),
            },
        );
    };

    return (
        <>
            <Surface
                padding="md"
                className={`animate-rise relative overflow-hidden border-2 transition-colors ${
                    allBalanced
                        ? 'border-emerald-300/80 bg-gradient-to-br from-emerald-50/70 via-white to-white dark:border-emerald-400/30 dark:from-emerald-500/10 dark:via-[#15131F] dark:to-[#15131F]'
                        : 'border-rose-300/90 bg-gradient-to-br from-rose-50/80 via-white to-white dark:border-rose-400/35 dark:from-rose-500/10 dark:via-[#15131F] dark:to-[#15131F]'
                }`}
            >
                {/* Header Sesi Pergeseran */}
                <div className="flex flex-col gap-3 border-b border-slate-200/70 pb-3.5 dark:border-white/10 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-start gap-3">
                        <IconTile tone={allBalanced ? 'mint' : 'rose'} size="md">
                            <ArrowLeftRight />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-[13.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Pergeseran Kertas Kerja · Sesi ke-{activePergeseran.urutan}
                                </h2>
                                {allBalanced ? (
                                    <StatusBadge tone="success" dot>
                                        Sesuai Penempatan (Siap Diajukan)
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge tone="danger" dot>
                                        Pergeseran Tidak Seimbang ({imbalancedCards.length} Kategori)
                                    </StatusBadge>
                                )}
                            </div>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Dimulai oleh <strong className="font-bold text-slate-700 dark:text-slate-200">{activePergeseran.started_by_name}</strong>
                                {activePergeseran.started_at ? ` · ${activePergeseran.started_at}` : ''}.
                                {' '}Edit, tambah, atau kurangi rincian di bawah — pergeseran hanya boleh di dalam kategori rekening yang sama.
                            </p>
                        </div>
                    </div>

                    {!isReadOnly && (
                        <div className="flex flex-wrap items-center gap-2">
                            {showArkasPull && onPullArkasPergeseran && (
                                <button
                                    type="button"
                                    onClick={onPullArkasPergeseran}
                                    disabled={isCheckingArkas}
                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200/90 bg-pastel-mint/85 px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 shadow-sm transition hover:bg-emerald-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-emerald-400/25 dark:bg-mint/15 dark:text-emerald-300 dark:hover:bg-mint/25"
                                >
                                    {isCheckingArkas ? (
                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        <Download className="h-3.5 w-3.5" />
                                    )}
                                    Tarik Pergeseran ARKAS
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => setShowCancelModal(true)}
                                className="inline-flex items-center gap-1.5 rounded-2xl border border-rose-200 bg-white px-3.5 py-2 text-[11px] font-extrabold text-rose-600 shadow-sm transition hover:bg-rose-50 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20"
                            >
                                <RotateCcw className="h-3.5 w-3.5" />
                                Batalkan Pergeseran
                            </button>
                            <button
                                type="button"
                                disabled={!allBalanced}
                                onClick={() => setShowSubmitModal(true)}
                                title={
                                    allBalanced
                                        ? hasKepalaSekolahApprover
                                            ? 'Ajukan pergeseran anggaran ke Kepala Sekolah untuk disahkan'
                                            : 'Ajukan dan selesaikan sesi pergeseran anggaran'
                                        : 'Semua card kategori harus berwarna hijau (selisih 0) sebelum diajukan'
                                }
                                className={`inline-flex items-center gap-1.5 rounded-2xl px-4 py-2 text-[11px] font-extrabold shadow-sm transition ${
                                    allBalanced
                                        ? 'bg-emerald-600 text-white hover:-translate-y-0.5 hover:bg-emerald-700 dark:bg-emerald-500 dark:text-slate-950 dark:hover:bg-emerald-400'
                                        : 'cursor-not-allowed bg-slate-200 text-slate-400 dark:bg-white/10 dark:text-slate-500'
                                }`}
                            >
                                <Send className="h-3.5 w-3.5" />
                                {hasKepalaSekolahApprover
                                    ? 'Ajukan ke Kepala Sekolah'
                                    : 'Ajukan / Tutup Pergeseran'}
                            </button>
                        </div>
                    )}
                </div>

                {/* Catatan Revisi dari Kepala Sekolah (jika sesi dikembalikan untuk revisi) */}
                {activePergeseran.approval_note && (
                    <div className="mt-3 flex items-start gap-2.5 rounded-xl border border-amber-300/90 bg-amber-50/90 px-3.5 py-2.5 text-[11.5px] font-medium text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/10 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                        <div>
                            <span className="font-extrabold">Catatan Revisi Kepala Sekolah: </span>
                            <span>&ldquo;{activePergeseran.approval_note}&rdquo;</span>
                        </div>
                    </div>
                )}

                {/* Grid 3 Card Utama (+ Card ke-4 Kondisional untuk 5.2.04) bergaya ARKAS */}
                <div
                    className={`mt-4 grid grid-cols-1 gap-3 md:grid-cols-3 ${
                        cardMetrics.length >= 4 ? 'xl:grid-cols-4' : ''
                    }`}
                >
                    {cardMetrics.map((card) => {
                        const diffLabel =
                            card.diff === 0
                                ? '(0)'
                                : `(${card.diff > 0 ? '+' : '-'}${formatRupiahId(Math.abs(card.diff))})`;

                        return (
                            <div
                                key={card.key}
                                className={`flex flex-col justify-between overflow-hidden rounded-2xl border bg-white shadow-sm transition-all dark:bg-[#1A1826] ${
                                    card.isBalanced
                                        ? 'border-emerald-200/90 ring-1 ring-emerald-500/10 dark:border-emerald-400/25'
                                        : 'border-rose-300 ring-2 ring-rose-500/20 dark:border-rose-400/40'
                                }`}
                            >
                                {/* Bagian Utama Card (Judul, Nominal Saat Ini, Selisih) */}
                                <div className="p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <p className="text-[11px] font-extrabold leading-snug text-slate-700 dark:text-slate-200">
                                            {card.title}
                                        </p>
                                        <span className="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-slate-500 dark:bg-white/10 dark:text-slate-300">
                                            {card.rekeningCode}
                                        </span>
                                    </div>

                                    <p
                                        className={`mt-3 text-right text-sikas-num text-[20px] font-extrabold tracking-tight ${
                                            card.isBalanced
                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                : 'text-rose-600 dark:text-rose-400'
                                        }`}
                                    >
                                        {formatRupiahId(card.current)}
                                    </p>

                                    <div className="mt-1 flex items-center justify-between gap-2">
                                        <span
                                            className={`inline-flex items-center gap-1 text-[10px] font-bold ${
                                                card.isBalanced
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : 'text-rose-600 dark:text-rose-400'
                                            }`}
                                        >
                                            {card.isBalanced ? (
                                                <>
                                                    <CheckCircle2 className="h-3 w-3" />
                                                    Sesuai kategori
                                                </>
                                            ) : (
                                                <>
                                                    <AlertTriangle className="h-3 w-3" />
                                                    {card.diff > 0
                                                        ? 'Kelebihan lintas kategori'
                                                        : 'Berkurang / belum kembali'}
                                                </>
                                            )}
                                        </span>
                                        <span
                                            className={`text-right text-sikas-num text-[12px] font-extrabold ${
                                                card.isBalanced
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : 'text-rose-600 dark:text-rose-400'
                                            }`}
                                        >
                                            {diffLabel}
                                        </span>
                                    </div>
                                </div>

                                {/* Footer Abu-abu Bawah (Baseline Awal Sebelum Pergeseran seperti ARKAS) */}
                                <div className="flex items-center justify-between gap-2 border-t border-slate-100 bg-slate-100/90 px-4 py-2.5 dark:border-white/5 dark:bg-white/[0.04]">
                                    <span className="text-[10px] font-bold text-slate-500 dark:text-slate-400">
                                        Anggaran Awal
                                    </span>
                                    <span className="text-sikas-num text-[12px] font-extrabold text-slate-800 dark:text-slate-100">
                                        {formatRupiahId(card.baseline)}
                                    </span>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {/* Banner Peringatan Penempatan bila masih ada Card Merah */}
                {!allBalanced && (
                    <div className="mt-3 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/90 px-3.5 py-2.5 text-[11px] font-semibold text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>
                            <strong>Pergeseran lintas jenis belanja tidak diperbolehkan.</strong>{' '}
                            Anggaran Operasional (5.1.02), Alat dan Mesin (5.2.02), Aset (5.2.05)
                            {cardMetrics.length >= 4 ? ', dan Jalan/Jaringan/Irigasi (5.2.04)' : ''} harus bergeser di dalam kategori masing-masing hingga seluruh selisih kembali menjadi <strong>(0) berwarna hijau</strong>.
                        </span>
                    </div>
                )}
            </Surface>

            {/* Modal Konfirmasi Ajukan / Tutup Pergeseran */}
            <Modal
                show={showSubmitModal}
                onClose={() => !isSubmitting && setShowSubmitModal(false)}
                maxWidth="md"
            >
                <form
                    onSubmit={handleConfirmSubmit}
                    className="relative flex flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]"
                >
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex items-start gap-3">
                            <IconTile tone="mint" size="lg">
                                <Send />
                            </IconTile>
                            <div>
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {hasKepalaSekolahApprover
                                        ? `Ajukan Pergeseran ke-${activePergeseran.urutan} ke Kepala Sekolah`
                                        : `Ajukan & Tutup Pergeseran ke-${activePergeseran.urutan}`}
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    {hasKepalaSekolahApprover
                                        ? 'Seluruh kategori sudah seimbang (0). Pengajuan akan tampil di akun Kepala Sekolah untuk disahkan.'
                                        : 'Seluruh kategori sudah seimbang (0). Karena tidak ada akun Kepala Sekolah, pergeseran akan langsung disahkan dan dicatat ke Riwayat Pergeseran.'}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => !isSubmitting && setShowSubmitModal(false)}
                            className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10"
                            aria-label="Tutup"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="space-y-4 px-6 py-5">
                        <div
                            className={`grid grid-cols-1 gap-2 ${
                                cardMetrics.length >= 4 ? 'sm:grid-cols-2' : 'sm:grid-cols-3'
                            }`}
                        >
                            {cardMetrics.map((c) => (
                                <div
                                    key={c.key}
                                    className="rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-2.5 dark:border-emerald-400/20 dark:bg-emerald-500/10"
                                >
                                    <div className="text-[9.5px] font-extrabold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                        {c.shortLabel}
                                    </div>
                                    <div className="mt-1 text-sikas-num text-[12px] font-extrabold text-slate-900 dark:text-white">
                                        {formatRupiahId(c.current)}
                                    </div>
                                    <div className="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                        Selisih: (0)
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div>
                            <label className="mb-1.5 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Catatan / Alasan Pergeseran (Opsional)
                            </label>
                            <textarea
                                value={catatan}
                                onChange={(e) => setCatatan(e.target.value)}
                                rows={3}
                                placeholder="Contoh: Pergeseran belanja ATK bulan Maret ke pengadaan kertas ujian bulan Mei..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-emerald-400 focus:outline-none focus:ring-4 focus:ring-emerald-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton
                            onClick={() => setShowSubmitModal(false)}
                            disabled={isSubmitting}
                        >
                            Kembali
                        </SecondaryButton>
                        <PrimaryButton disabled={isSubmitting}>
                            {isSubmitting
                                ? 'Menyimpan...'
                                : hasKepalaSekolahApprover
                                  ? 'Ajukan ke Kepala Sekolah'
                                  : 'Ajukan & Selesaikan Pergeseran'}
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            {/* Modal Konfirmasi Batalkan Pergeseran (Rollback) */}
            <Modal
                show={showCancelModal}
                onClose={() => !isCancelling && setShowCancelModal(false)}
                maxWidth="sm"
            >
                <div className="relative flex flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                    <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                        <div className="flex items-start gap-3">
                            <IconTile tone="rose" size="lg">
                                <RotateCcw />
                            </IconTile>
                            <div>
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Batalkan Pergeseran?
                                </h2>
                                <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Seluruh perubahan selama sesi ini akan dikembalikan ke kondisi awal.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => !isCancelling && setShowCancelModal(false)}
                            className="flex h-7 w-7 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10"
                            aria-label="Tutup"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="px-6 py-5 text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        Apakah Anda yakin ingin membatalkan <strong>Pergeseran ke-{activePergeseran.urutan}</strong>?
                        Seluruh rincian belanja yang ditambah, diubah, atau dihapus selama sesi ini akan dipulihkan seperti sebelum tombol Pergeseran diklik, dan card pergeseran akan disembunyikan.
                    </div>

                    <div className="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                        <SecondaryButton
                            onClick={() => setShowCancelModal(false)}
                            disabled={isCancelling}
                        >
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={handleConfirmCancel} disabled={isCancelling}>
                            {isCancelling ? 'Memulihkan...' : 'Ya, Batalkan & Pulihkan'}
                        </DangerButton>
                    </div>
                </div>
            </Modal>
        </>
    );
}
