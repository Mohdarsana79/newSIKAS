import DatePicker from '@/Components/DatePicker';
import Modal from '@/Components/Modal';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { format } from 'date-fns';
import { id as idLocale } from 'date-fns/locale';
import { CalendarDays, Check, Sparkles, X } from 'lucide-react';
import { FormEvent } from 'react';

interface RkasDateModalProps {
    show: boolean;
    onClose: () => void;
    onSubmit: (e: FormEvent) => void;
    value: string;
    onChange: (ymdDate: string) => void;
    error?: string;
    processing?: boolean;
    mode: 'cetak' | 'perubahan';
    tahunAnggaran?: string;
}

function formatReadableDate(ymd?: string): string {
    if (!ymd) return 'Belum dipilih';
    try {
        const part = ymd.split(/[ T]/)[0];
        const [y, m, d] = part.split('-').map(Number);
        if (!y || !m || !d) return 'Belum dipilih';
        return format(new Date(y, m - 1, d), 'EEEE, d MMMM yyyy', { locale: idLocale });
    } catch {
        return 'Belum dipilih';
    }
}

/**
 * Modal Tanggal Cetak / Tanggal Perubahan RKAS terpadu:
 * - Desktop (>= md): Neo-Bento Full-Color dengan aurora lembut, IconTile, StatusBadge, dan tombol lime.
 * - Android (< md): Otomatis menjadi slide-up Bottom Sheet (via Modal.tsx) dengan aksi penuh & ramah sentuhan.
 */
export default function RkasDateModal({
    show,
    onClose,
    onSubmit,
    value,
    onChange,
    error,
    processing = false,
    mode,
    tahunAnggaran,
}: RkasDateModalProps) {
    const isPerubahan = mode === 'perubahan';
    const title = isPerubahan ? 'Atur Tanggal Perubahan' : 'Atur Tanggal Cetak';
    const fieldLabel = isPerubahan ? 'Tanggal Perubahan RKAS' : 'Tanggal Cetak Dokumen';
    const subtitle = isPerubahan
        ? 'Tanggal pengesahan yang tercetak pada dokumen RKAS Perubahan.'
        : 'Tanggal penandatanganan yang tercetak pada seluruh dokumen Rekapan RKAS.';

    const todayYmd = format(new Date(), 'yyyy-MM-dd');
    const isToday = value?.slice(0, 10) === todayYmd;

    return (
        <Modal
            show={show}
            onClose={() => !processing && onClose()}
            maxWidth="md"
            panelClassName="!overflow-visible"
            ariaLabelledBy="rkas-date-modal-title"
        >
            <form onSubmit={onSubmit} className="relative overflow-visible rounded-t-[28px] md:rounded-[26px]">
                {/* Dekorasi aurora Neo-Bento (ter-clip terpisah agar popup DatePicker tidak terpotong) */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 overflow-hidden rounded-t-[28px] md:rounded-[26px]"
                >
                    <div
                        className={`absolute -right-10 -top-14 h-36 w-36 rounded-full blur-3xl ${
                            isPerubahan
                                ? 'bg-brand-500/20 dark:bg-brand-500/15'
                                : 'bg-lime-400/25 dark:bg-emerald-500/15'
                        }`}
                    />
                </div>

                {/* Header */}
                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-5 pb-4 pt-3 md:px-6 md:pt-5 dark:border-white/8">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone={isPerubahan ? 'violet' : 'mint'} size="lg">
                            <CalendarDays />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3
                                    id="rkas-date-modal-title"
                                    className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {title}
                                </h3>
                                <StatusBadge tone={isPerubahan ? 'violet' : 'success'} dot={false}>
                                    {isPerubahan ? 'Perubahan' : 'RKAS'}
                                    {tahunAnggaran ? ` ${tahunAnggaran}` : ''}
                                </StatusBadge>
                            </div>
                            <p className="mt-0.5 text-[11px] font-medium leading-snug text-slate-500 dark:text-slate-400">
                                {subtitle}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        aria-label="Tutup modal tanggal"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition active:scale-90 hover:bg-slate-200 hover:text-slate-800 dark:bg-white/10 dark:text-slate-300 dark:hover:bg-white/15 dark:hover:text-white"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="relative space-y-4 px-5 py-5 md:px-6">
                    {/* Pratinjau tanggal terpilih */}
                    <div className="flex items-center justify-between gap-3 rounded-2xl border border-emerald-200/70 bg-emerald-50/70 px-4 py-3 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                        <div className="min-w-0">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-700/80 dark:text-emerald-300/80">
                                Pratinjau pada Dokumen
                            </p>
                            <p className="mt-0.5 truncate text-[13.5px] font-extrabold text-emerald-950 dark:text-white">
                                {formatReadableDate(value)}
                            </p>
                        </div>

                        <button
                            type="button"
                            onClick={() => onChange(todayYmd)}
                            className={`inline-flex shrink-0 items-center gap-1 rounded-full px-3 py-1.5 text-[11px] font-extrabold transition active:scale-95 ${
                                isToday
                                    ? 'bg-emerald-700 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'bg-white text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100/60 dark:bg-white/10 dark:text-lime-300 dark:ring-white/15'
                            }`}
                        >
                            {isToday ? <Check className="h-3 w-3" /> : <Sparkles className="h-3 w-3" />}
                            <span>Hari Ini</span>
                        </button>
                    </div>

                    {/* Input DatePicker */}
                    <div>
                        <label
                            htmlFor="rkas_modal_date_input"
                            className="mb-1.5 block text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500"
                        >
                            {fieldLabel}
                        </label>
                        <DatePicker
                            id="rkas_modal_date_input"
                            value={value}
                            onChange={(date) => onChange(date ? format(date, 'yyyy-MM-dd') : '')}
                            placeholder={`Pilih ${fieldLabel}`}
                        />
                        {error && (
                            <p className="mt-2 text-[11px] font-bold text-rose-500">{error}</p>
                        )}
                    </div>
                </div>

                {/* Footer Aksi */}
                <div className="relative flex flex-col-reverse gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 sm:flex-row sm:justify-end md:rounded-b-[26px] md:px-6 dark:border-white/8 dark:bg-white/[0.02]">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="inline-flex min-h-[44px] w-full items-center justify-center rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-[12px] font-bold text-slate-700 shadow-sm transition active:scale-[0.98] hover:bg-slate-50 disabled:opacity-50 sm:min-h-[40px] sm:w-auto dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-5 py-2.5 text-[12.5px] font-extrabold text-white shadow-md transition active:scale-[0.98] hover:brightness-105 disabled:opacity-50 md:from-lime-400 md:to-lime-400 md:text-slate-950 md:shadow-lime md:hover:from-lime-300 md:hover:to-lime-300 sm:min-h-[40px] sm:w-auto"
                    >
                        <Check className="h-4 w-4" />
                        <span>{processing ? 'Menyimpan...' : 'Simpan Tanggal'}</span>
                    </button>
                </div>
            </form>
        </Modal>
    );
}
