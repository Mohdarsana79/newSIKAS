import { formatRupiahId } from '@/Components/Rkas/pergeseranTypes';

interface TahapSummary {
    periode?: string;
    persen: string;
    sisa: string;
}

interface RkasCompactBudgetStripProps {
    tahun: string;
    paguTotal: string;
    tahap1: TahapSummary;
    tahap2: TahapSummary;
    sumberDanaLabel?: string;
    dianggarkanTotal: number;
}

/**
 * Mengonversi persentase tahap (format PHP `number_format(..., 2) . '%'`, mis. "50.00%" terhadap pagu tahunan)
 * menjadi lebar progress bar 0..100% terhadap setengah pagu (target 50% per tahap).
 */
function parseTahapProgress(raw: string): { width: number; isOver: boolean } {
    const cleaned = String(raw || '0')
        .replace(/,/g, '')
        .replace(/[^0-9.-]/g, '');
    const num = Number.parseFloat(cleaned);
    if (!Number.isFinite(num)) return { width: 0, isOver: false };
    const scaled = num * 2;
    return {
        width: Math.min(100, Math.max(0, scaled)),
        isOver: scaled > 100.01,
    };
}

/**
 * Strip ringkas permanen Pagu BOSP/BOSDA, Tahap 1, Tahap 2, dan Dianggarkan tanpa card
 * pada header tabs bulan halaman RKAS & RKAS Perubahan agar tidak memakan ruang vertikal.
 */
export default function RkasCompactBudgetStrip({
    tahun,
    paguTotal,
    tahap1,
    tahap2,
    sumberDanaLabel = 'BOSP',
    dianggarkanTotal,
}: RkasCompactBudgetStripProps) {
    const tahapMetrics = [
        {
            key: 'tahap1',
            label: 'Tahap 1',
            shortPeriode: 'Jan–Jun',
            dotClass: 'bg-sky',
            badgeClass: 'bg-pastel-sky text-sky-700 dark:bg-sky/15 dark:text-sky-300',
            barClass: 'bg-gradient-to-r from-sky to-brand-500',
            data: tahap1,
        },
        {
            key: 'tahap2',
            label: 'Tahap 2',
            shortPeriode: 'Jul–Des',
            dotClass: 'bg-mint',
            badgeClass: 'bg-pastel-mint text-emerald-700 dark:bg-mint/15 dark:text-emerald-300',
            barClass: 'bg-gradient-to-r from-mint to-emerald-400',
            data: tahap2,
        },
    ];

    return (
        <div className="mt-3 grid grid-cols-1 divide-y divide-slate-200/80 border-y border-slate-200/80 py-2.5 dark:divide-white/10 dark:border-white/10 sm:grid-cols-2 sm:gap-x-4 sm:gap-y-2.5 sm:divide-y-0 lg:grid-cols-4 lg:gap-0 lg:divide-x">
            {/* 1. Pagu Dana */}
            <div className="flex items-center justify-between gap-2 py-1.5 sm:py-0 lg:px-3 lg:first:pl-0">
                <div className="min-w-0">
                    <div className="flex items-center gap-1.5">
                        <span className="h-2 w-2 shrink-0 rounded-full bg-brand-500" />
                        <span className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                            Pagu {sumberDanaLabel} {tahun}
                        </span>
                    </div>
                    <p className="mt-0.5 truncate text-sikas-num text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                        Rp {paguTotal}
                    </p>
                </div>
            </div>

            {/* 2 & 3. Anggaran Tahap 1 & Tahap 2 */}
            {tahapMetrics.map((metric) => {
                const { width, isOver } = parseTahapProgress(metric.data.persen);
                return (
                    <div key={metric.key} className="py-1.5 sm:py-0 lg:px-3">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex min-w-0 items-center gap-1.5">
                                <span className={`h-2 w-2 shrink-0 rounded-full ${metric.dotClass}`} />
                                <span className="truncate text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    {metric.label}
                                </span>
                                <span className="shrink-0 text-[9.5px] font-semibold text-slate-400/80 dark:text-slate-500">
                                    ({metric.shortPeriode})
                                </span>
                            </div>
                            <span
                                className={`shrink-0 rounded-full px-1.5 py-0.5 text-[9.5px] font-extrabold ${
                                    isOver
                                        ? 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'
                                        : metric.badgeClass
                                }`}
                            >
                                {metric.data.persen}
                            </span>
                        </div>
                        <div className="mt-0.5 flex items-baseline justify-between gap-2">
                            <span className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                Sisa
                            </span>
                            <span
                                className={`truncate text-sikas-num text-[12.5px] font-extrabold ${
                                    isOver
                                        ? 'text-rose-600 dark:text-rose-400'
                                        : 'text-slate-900 dark:text-white'
                                }`}
                            >
                                Rp {metric.data.sisa}
                            </span>
                        </div>
                        <div className="mt-1 h-0.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                            <div
                                className={`h-0.5 rounded-full ${
                                    isOver ? 'bg-rose-500' : metric.barClass
                                }`}
                                style={{ width: `${width}%` }}
                            />
                        </div>
                    </div>
                );
            })}

            {/* 4. Total Dianggarkan */}
            <div className="flex items-center justify-between gap-2 py-1.5 sm:py-0 lg:px-3 lg:last:pr-0">
                <div className="min-w-0">
                    <div className="flex items-center gap-1.5">
                        <span className="h-2 w-2 shrink-0 rounded-full bg-slate-400 dark:bg-slate-500" />
                        <span className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                            Dianggarkan
                        </span>
                    </div>
                    <p className="mt-0.5 truncate text-sikas-num text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                        {formatRupiahId(dianggarkanTotal)}
                    </p>
                </div>
            </div>
        </div>
    );
}
