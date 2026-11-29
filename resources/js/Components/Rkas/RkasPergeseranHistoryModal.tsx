import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import axios from 'axios';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Clock,
    History,
    Loader2,
    MinusCircle,
    PencilLine,
    PlusCircle,
    ShieldCheck,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import RkasPergeseranDiffView from './RkasPergeseranDiffView';
import {
    PERGESERAN_CATEGORY_LIST,
    PergeseranHistoryRecord,
    formatRupiahId,
} from './pergeseranTypes';

interface RkasPergeseranHistoryModalProps {
    show: boolean;
    historyUrl: string;
    scopeTitle: string;
    tahun: string;
    onClose: () => void;
}

function renderStatusBadge(rec: PergeseranHistoryRecord) {
    if (rec.status === 'menunggu_pengesahan') {
        return (
            <StatusBadge tone="warning" dot>
                Menunggu Pengesahan Kepsek
            </StatusBadge>
        );
    }
    if (rec.status === 'disetujui') {
        if (rec.requires_approval) {
            return (
                <StatusBadge tone="success" dot>
                    Disahkan Kepsek
                </StatusBadge>
            );
        }
        return (
            <StatusBadge tone="info" dot>
                Disahkan Otomatis (Tanpa Akun Kepsek)
            </StatusBadge>
        );
    }
    return (
        <StatusBadge tone="success" dot>
            Seimbang · Diajukan
        </StatusBadge>
    );
}

export default function RkasPergeseranHistoryModal({
    show,
    historyUrl,
    scopeTitle,
    tahun,
    onClose,
}: RkasPergeseranHistoryModalProps) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [records, setRecords] = useState<PergeseranHistoryRecord[]>([]);
    const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>({});

    useEffect(() => {
        if (!show) return;
        let cancelled = false;
        setLoading(true);
        setError(null);

        axios
            .get<{ success: boolean; data: PergeseranHistoryRecord[] }>(historyUrl)
            .then((res) => {
                if (cancelled) return;
                const list = Array.isArray(res.data?.data) ? res.data.data : [];
                setRecords(list);
                if (list.length > 0) {
                    setExpandedIds({ [list[0].id]: true });
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setError('Gagal memuat data riwayat pergeseran.');
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [show, historyUrl]);

    const toggleExpand = (id: number) => {
        setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="4xl">
            <div className="relative flex max-h-[88vh] flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                {/* Header */}
                <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-5 dark:border-white/5">
                    <div className="flex items-start gap-3">
                        <IconTile tone="violet" size="lg">
                            <History />
                        </IconTile>
                        <div>
                            <h2 className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Riwayat Pergeseran Anggaran
                            </h2>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                {scopeTitle} · Tahun Anggaran {tahun}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="flex h-8 w-8 items-center justify-center rounded-xl bg-slate-50 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 dark:bg-white/5 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="sikas-scroll flex-1 space-y-4 overflow-y-auto px-6 py-5">
                    {loading ? (
                        <div className="flex flex-col items-center justify-center py-12 text-slate-400">
                            <Loader2 className="h-7 w-7 animate-spin text-brand-500" />
                            <p className="mt-2 text-xs font-semibold">Memuat rekaman riwayat pergeseran...</p>
                        </div>
                    ) : error ? (
                        <div className="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-center text-xs font-bold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                            {error}
                        </div>
                    ) : records.length === 0 ? (
                        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 py-12 text-center dark:border-white/10">
                            <Clock className="h-9 w-9 text-slate-300 dark:text-slate-600" />
                            <p className="mt-2.5 text-[13px] font-extrabold text-slate-700 dark:text-slate-200">
                                Belum Ada Riwayat Pergeseran
                            </p>
                            <p className="mt-1 max-w-md text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Klik tombol <strong>Pergeseran</strong> pada halaman RKAS untuk mulai menggeser rincian belanja. Setiap sesi yang diajukan akan terekam otomatis di sini.
                            </p>
                        </div>
                    ) : (
                        records.map((rec) => {
                            const isOpen = Boolean(expandedIds[rec.id]);
                            const visibleCats = PERGESERAN_CATEGORY_LIST.filter(
                                (c) =>
                                    c.alwaysVisible ||
                                    (rec.baseline_totals[c.key] ?? 0) > 0 ||
                                    (rec.final_totals[c.key] ?? 0) > 0,
                            );
                            const { added, updated, deleted, stats } = rec.changes_summary;
                            const totalChanges = stats.added + stats.updated + stats.deleted;

                            return (
                                <div
                                    key={rec.id}
                                    className="overflow-hidden rounded-2xl border border-slate-200/90 bg-slate-50/60 dark:border-white/10 dark:bg-white/[0.03]"
                                >
                                    {/* Ringkasan Sesi */}
                                    <div className="p-4">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                                        Pergeseran ke-{rec.urutan}
                                                    </span>
                                                    {renderStatusBadge(rec)}
                                                </div>
                                                <p className="mt-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                    Diajukan oleh{' '}
                                                    <strong className="font-bold text-slate-700 dark:text-slate-200">
                                                        {rec.submitted_by_name}
                                                    </strong>
                                                    {rec.submitted_at ? ` pada ${rec.submitted_at}` : ''}
                                                    {rec.started_at ? ` (mulai ${rec.started_at})` : ''}
                                                </p>
                                                {rec.status === 'disetujui' && rec.requires_approval && rec.approved_by_name && (
                                                    <p className="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                                                        <ShieldCheck className="h-3.5 w-3.5" />
                                                        Disahkan oleh <strong>{rec.approved_by_name}</strong>
                                                        {rec.approved_at ? ` pada ${rec.approved_at}` : ''}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-1.5 text-[10.5px] font-extrabold">
                                                <span className="inline-flex items-center gap-1 rounded-lg bg-emerald-100 px-2 py-1 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                                    <PlusCircle className="h-3 w-3" />+{stats.added}
                                                </span>
                                                <span className="inline-flex items-center gap-1 rounded-lg bg-amber-100 px-2 py-1 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                                    <PencilLine className="h-3 w-3" />~{stats.updated}
                                                </span>
                                                <span className="inline-flex items-center gap-1 rounded-lg bg-rose-100 px-2 py-1 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                                                    <MinusCircle className="h-3 w-3" />-{stats.deleted}
                                                </span>
                                            </div>
                                        </div>

                                        {rec.catatan && (
                                            <div className="mt-2.5 rounded-xl border border-slate-200/80 bg-white px-3 py-2 text-[11.5px] font-medium italic text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
                                                &ldquo;{rec.catatan}&rdquo;
                                            </div>
                                        )}

                                        {rec.status === 'disetujui' && rec.approval_note && (
                                            <div className="mt-2 rounded-xl border border-emerald-200/80 bg-emerald-50/60 px-3 py-2 text-[11.5px] font-medium text-emerald-800 dark:border-emerald-400/20 dark:bg-emerald-500/10 dark:text-emerald-200">
                                                <span className="font-extrabold">Catatan Kepala Sekolah: </span>
                                                <span className="italic">&ldquo;{rec.approval_note}&rdquo;</span>
                                            </div>
                                        )}

                                        {/* Grid Ringkasan Kategori */}
                                        <div
                                            className={`mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3 ${
                                                visibleCats.length >= 4 ? 'lg:grid-cols-4' : ''
                                            }`}
                                        >
                                            {visibleCats.map((cat) => (
                                                <div
                                                    key={cat.key}
                                                    className="rounded-xl border border-slate-200/80 bg-white px-3 py-2 dark:border-white/10 dark:bg-[#15131F]"
                                                >
                                                    <div className="flex items-center justify-between gap-1 text-[10px] font-bold text-slate-500 dark:text-slate-400">
                                                        <span>{cat.shortLabel}</span>
                                                        <span className="font-mono text-[9px]">{cat.rekeningCode}</span>
                                                    </div>
                                                    <div className="mt-1 flex items-center justify-between gap-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                                        <span>Awal:</span>
                                                        <span className="text-sikas-num">
                                                            {formatRupiahId(rec.baseline_totals[cat.key] ?? 0)}
                                                        </span>
                                                    </div>
                                                    <div className="mt-0.5 flex items-center justify-between gap-1">
                                                        <span className="text-sikas-num text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                            {formatRupiahId(rec.final_totals[cat.key] ?? 0)}
                                                        </span>
                                                        <span className="inline-flex items-center gap-0.5 text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                                            <CheckCircle2 className="h-3 w-3" />
                                                            (0)
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>

                                        {/* Tombol Accordion Detail Item */}
                                        <button
                                            type="button"
                                            onClick={() => toggleExpand(rec.id)}
                                            className="mt-3 inline-flex items-center gap-1.5 text-[11px] font-extrabold text-brand-600 transition hover:text-brand-800 dark:text-lime-300 dark:hover:text-lime-200"
                                        >
                                            {isOpen ? (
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
                                    </div>

                                    {/* Detail Rincian Item Berubah */}
                                    {isOpen && (
                                        <div className="border-t border-slate-200/80 bg-white p-4 dark:border-white/10 dark:bg-[#12101B]">
                                            <RkasPergeseranDiffView
                                                added={added}
                                                updated={updated}
                                                deleted={deleted}
                                            />
                                        </div>
                                    )}
                                </div>
                            );
                        })
                    )}
                </div>

                {/* Footer */}
                <div className="flex shrink-0 items-center justify-end border-t border-slate-100 px-6 py-4 dark:border-white/5">
                    <SecondaryButton onClick={onClose}>Tutup</SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
