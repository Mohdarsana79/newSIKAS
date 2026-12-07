import { Brain, Clock, Copy, Download, History, Loader2, PencilLine } from 'lucide-react';

interface RkasSecondaryActionBarProps {
    isPergeseranActive: boolean;
    isArkasLocked?: boolean;
    lockReason?: string;
    arkasLockReason?: string;
    pergeseranHistoryCount: number;
    onOpenPergeseranHistory: () => void;
    onOpenAiReview: () => void;
    showAiReview?: boolean;
    // ARKAS sync (Bendahara/Admin saat belum terkunci)
    showArkasSync: boolean;
    isCheckingArkas: boolean;
    onCheckArkas: () => void;
    // Salin tahun lalu (RKAS Awal saat masih kosong)
    showCopyPreviousYear?: boolean;
    onCopyPreviousYear?: () => void;
    // Buat / Lihat Perubahan (RKAS Awal)
    showPerubahanAction?: boolean;
    hasPerubahan?: boolean;
    onPerubahanClick?: () => void;
    // Rekaman Perubahan (RKAS Perubahan)
    onShowLogs?: () => void;
}

/**
 * Baris ke-2 tombol utilitas ramping di bawah PageHeader untuk halaman RKAS & RKAS Perubahan,
 * agar baris tombol header tetap rapi tanpa dropdown dan seluruh aksi tetap 1-klik.
 */
export default function RkasSecondaryActionBar({
    isPergeseranActive,
    isArkasLocked = false,
    lockReason = 'Selesaikan atau batalkan sesi Pergeseran terlebih dahulu',
    arkasLockReason = 'Sedang menunggu pengesahan Kepala Sekolah',
    pergeseranHistoryCount,
    onOpenPergeseranHistory,
    onOpenAiReview,
    showAiReview = true,
    showArkasSync,
    isCheckingArkas,
    onCheckArkas,
    showCopyPreviousYear = false,
    onCopyPreviousYear,
    showPerubahanAction = false,
    hasPerubahan = false,
    onPerubahanClick,
    onShowLogs,
}: RkasSecondaryActionBarProps) {
    const baseBtn =
        'inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-[11px] font-extrabold transition disabled:cursor-not-allowed disabled:opacity-50';

    return (
        <div className="animate-rise flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white/90 px-3 py-2 shadow-sm dark:border-white/10 dark:bg-[#15131F]/80">
            <div className="flex flex-wrap items-center gap-1.5">
                <span className="mr-1 hidden text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 sm:inline">
                    Alat &amp; Riwayat
                </span>

                {/* Riwayat Pergeseran */}
                <button
                    type="button"
                    onClick={onOpenPergeseranHistory}
                    className={`${baseBtn} border-slate-200/90 bg-slate-50/80 text-slate-700 hover:border-sky-300 hover:bg-sky-50/70 hover:text-sky-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:border-sky-400/30 dark:hover:bg-sky-500/10 dark:hover:text-sky-300`}
                >
                    <History className="h-3.5 w-3.5 text-sky-600 dark:text-sky-400" />
                    Riwayat Pergeseran
                    {pergeseranHistoryCount > 0 && (
                        <span className="rounded-full bg-sky-100 px-1.5 py-0.5 text-[9.5px] font-black leading-none text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">
                            {pergeseranHistoryCount}
                        </span>
                    )}
                </button>

                {/* Tarik dari ARKAS */}
                {showArkasSync && (
                    <button
                        type="button"
                        onClick={onCheckArkas}
                        disabled={isCheckingArkas || isArkasLocked}
                        title={isArkasLocked ? arkasLockReason : undefined}
                        className={`${baseBtn} border-emerald-200/90 bg-pastel-mint/75 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/20`}
                    >
                        {isCheckingArkas ? (
                            <Loader2 className="h-3.5 w-3.5 animate-spin" />
                        ) : (
                            <Download className="h-3.5 w-3.5" />
                        )}
                        {isPergeseranActive && !isArkasLocked
                            ? 'Tarik Pergeseran ARKAS'
                            : 'Tarik dari ARKAS'}
                    </button>
                )}

                {/* Salin Tahun Sebelumnya */}
                {showCopyPreviousYear && onCopyPreviousYear && (
                    <button
                        type="button"
                        onClick={onCopyPreviousYear}
                        disabled={isPergeseranActive}
                        title={
                            isPergeseranActive
                                ? lockReason
                                : undefined
                        }
                        className={`${baseBtn} border-brand-500/20 bg-pastel-lavender/75 text-brand-700 hover:bg-brand-500/15 dark:border-brand-400/25 dark:bg-brand-500/10 dark:text-brand-300`}
                    >
                        <Copy className="h-3.5 w-3.5" />
                        Salin Tahun Lalu
                    </button>
                )}

                {/* Buat / Lihat Perubahan (RKAS Awal) */}
                {showPerubahanAction && onPerubahanClick && (
                    <button
                        type="button"
                        onClick={onPerubahanClick}
                        disabled={!hasPerubahan && isPergeseranActive}
                        title={
                            !hasPerubahan && isPergeseranActive
                                ? lockReason
                                : undefined
                        }
                        className={`${baseBtn} ${
                            hasPerubahan
                                ? 'border-orange-200 bg-pastel-amber text-orange-700 hover:bg-amber-100 dark:border-orange-400/25 dark:bg-amber-400/10 dark:text-orange-300'
                                : 'border-slate-200/90 bg-slate-50/80 text-slate-600 hover:border-orange-300 hover:bg-amber-50 hover:text-orange-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white'
                        }`}
                    >
                        <PencilLine className="h-3.5 w-3.5" />
                        {hasPerubahan ? 'Lihat Perubahan' : 'Buat Perubahan'}
                    </button>
                )}

                {/* Rekaman Perubahan (RKAS Perubahan) */}
                {onShowLogs && (
                    <button
                        type="button"
                        onClick={onShowLogs}
                        className={`${baseBtn} border-slate-200/90 bg-slate-50/80 text-slate-700 hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10 dark:hover:text-white`}
                    >
                        <Clock className="h-3.5 w-3.5 text-slate-500 dark:text-slate-400" />
                        Rekaman Perubahan
                    </button>
                )}
            </div>

            {/* Telaah AI */}
            {showAiReview && (
                <button
                    type="button"
                    onClick={onOpenAiReview}
                    className={`${baseBtn} border-brand-500/25 bg-pastel-lavender text-brand-700 hover:bg-brand-500/15 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-300 dark:hover:bg-brand-500/25`}
                >
                    <Brain className="h-3.5 w-3.5" />
                    Telaah AI
                </button>
            )}
        </div>
    );
}
