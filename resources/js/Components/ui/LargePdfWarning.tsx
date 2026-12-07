import { AlertTriangle } from 'lucide-react';

interface LargePdfWarningProps {
    file: File | null;
    thresholdMb?: number;
    className?: string;
}

/**
 * Peringatan non-blocking saat pengguna memilih berkas PDF scan berukuran besar (> 10 MB).
 */
export default function LargePdfWarning({
    file,
    thresholdMb = 10,
    className = '',
}: LargePdfWarningProps) {
    if (!file) {
        return null;
    }

    const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
    const thresholdBytes = thresholdMb * 1024 * 1024;
    if (!isPdf || file.size <= thresholdBytes) {
        return null;
    }

    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);

    return (
        <div
            role="status"
            className={`flex items-start gap-2.5 rounded-xl border border-amber-300/80 bg-amber-50/90 px-3 py-2.5 text-[10.5px] font-medium leading-relaxed text-amber-900 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200 ${className}`}
        >
            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" />
            <div className="min-w-0">
                <p className="font-extrabold">
                    File PDF berukuran besar ({sizeMb} MB)
                </p>
                <p className="mt-0.5 opacity-90">
                    Scan PDF di atas {thresholdMb} MB dapat memperbesar ukuran arsip penuh dan memperlambat proses{' '}
                    <strong>Cetak SPJ Gabungan</strong>. Disarankan mengompres PDF atau memindai di 150–200 DPI (Anda tetap dapat melanjutkan upload jika diperlukan).
                </p>
            </div>
        </div>
    );
}
