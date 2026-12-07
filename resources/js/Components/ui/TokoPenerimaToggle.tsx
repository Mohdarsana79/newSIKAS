import { cn } from '@/lib/utils';

interface TokoPenerimaToggleProps {
    checked: boolean;
    onChange: (next: boolean) => void;
    disabled?: boolean;
    loading?: boolean;
    className?: string;
}

/**
 * Kontrol radio / sakelar modern untuk mengaktifkan tampilan Nama Toko & Nama Penerima
 * pada PDF Kwitansi maupun Tanda Terima.
 */
export default function TokoPenerimaToggle({
    checked,
    onChange,
    disabled = false,
    loading = false,
    className,
}: TokoPenerimaToggleProps) {
    const isInteractiveDisabled = disabled || loading;

    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            disabled={isInteractiveDisabled}
            onClick={() => {
                if (!isInteractiveDisabled) {
                    onChange(!checked);
                }
            }}
            title={
                disabled
                    ? 'Hanya bendahara/operator yang dapat mengubah pengaturan cetak'
                    : checked
                      ? 'Nonaktifkan nama toko dan penerima di PDF'
                      : 'Aktifkan nama toko dan penerima di PDF'
            }
            className={cn(
                'group inline-flex items-center gap-2.5 rounded-2xl border px-3 py-1.5 text-left transition-all duration-200 select-none focus:outline-none focus:ring-2 focus:ring-lime-400/50',
                checked
                    ? 'border-emerald-300/90 bg-emerald-50/90 text-emerald-950 shadow-sm dark:border-emerald-400/35 dark:bg-emerald-500/15 dark:text-emerald-100'
                    : 'border-slate-200/90 bg-white/90 text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200 dark:hover:bg-white/[0.08]',
                isInteractiveDisabled && 'cursor-not-allowed opacity-60',
                className,
            )}
        >
            {/* Lingkaran radio / indikator visual */}
            <span
                className={cn(
                    'relative inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors duration-200',
                    checked
                        ? 'bg-emerald-500 dark:bg-lime-400'
                        : 'bg-slate-300 dark:bg-slate-600',
                )}
            >
                <span
                    className={cn(
                        'flex h-4 w-4 items-center justify-center rounded-full bg-white shadow-sm transition-transform duration-200',
                        checked ? 'translate-x-4' : 'translate-x-0',
                    )}
                >
                    <span
                        className={cn(
                            'h-1.5 w-1.5 rounded-full transition-colors duration-200',
                            checked
                                ? 'bg-emerald-500 dark:bg-emerald-700'
                                : 'bg-slate-300 dark:bg-slate-500',
                        )}
                    />
                </span>
            </span>

            <span className="text-[11px] font-bold tracking-tight whitespace-nowrap">
                Aktifkan Nama Toko dan Penerima
            </span>

            <span
                className={cn(
                    'rounded-full px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider transition-colors',
                    checked
                        ? 'bg-emerald-600 text-white dark:bg-lime-400 dark:text-slate-950'
                        : 'bg-slate-200/80 text-slate-500 dark:bg-white/10 dark:text-slate-400',
                )}
            >
                {loading ? '...' : checked ? 'Aktif' : 'Nonaktif'}
            </span>
        </button>
    );
}
