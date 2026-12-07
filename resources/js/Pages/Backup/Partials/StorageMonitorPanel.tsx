import { useCallback, useEffect, useRef, useState } from 'react';
import DangerButton from '@/Components/DangerButton';
import IconTile from '@/Components/ui/IconTile';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { extractAxiosErrorMessage } from '@/lib/axiosError';
import {
    AlertTriangle,
    Archive,
    CheckCircle2,
    Database,
    Download,
    FolderSearch,
    HardDrive,
    RefreshCw,
    Sparkles,
    Trash2,
} from 'lucide-react';

interface StorageCategoryItem {
    key: string;
    label: string;
    group: 'heavy_media' | 'essential' | 'backup' | 'temp' | 'system';
    files: number;
    bytes: number;
    formatted: string;
    percent: number;
    description: string;
}

interface YearlyMediaItem {
    tahun: number;
    is_current_year: boolean;
    bap_photos: number;
    rekening_koran: number;
    spj_attachments: number;
    sk_archives: number;
    total_files: number;
    total_bytes: number;
    total_formatted: string;
}

interface StorageOverviewResponse {
    disk: {
        total_bytes: number;
        total_formatted: string;
        free_bytes: number;
        free_formatted: string;
        used_bytes: number;
        used_formatted: string;
        used_percent: number;
        status: 'healthy' | 'warning' | 'critical';
    };
    total_managed_bytes: number;
    total_managed_formatted: string;
    categories: StorageCategoryItem[];
    cleanup_summary: {
        temp_cleanable_count: number;
        temp_cleanable_bytes: number;
        temp_cleanable_formatted: string;
        orphan_count: number;
        orphan_bytes: number;
        orphan_formatted: string;
        orphan_samples: string[];
    };
    yearly_media: YearlyMediaItem[];
}

interface StorageMonitorPanelProps {
    canWriteBackup?: boolean;
}

const GROUP_BADGE: Record<
    StorageCategoryItem['group'],
    { label: string; tone: 'warning' | 'success' | 'info' | 'neutral' | 'violet'; bar: string }
> = {
    heavy_media: { label: 'Media Berat', tone: 'warning', bar: 'bg-amber-500' },
    essential: { label: 'Esensial', tone: 'success', bar: 'bg-emerald-500' },
    backup: { label: 'Cadangan', tone: 'violet', bar: 'bg-brand-500' },
    temp: { label: 'Temporer', tone: 'info', bar: 'bg-sky-500' },
    system: { label: 'Sistem', tone: 'neutral', bar: 'bg-slate-400' },
};

export default function StorageMonitorPanel({ canWriteBackup = true }: StorageMonitorPanelProps) {
    const vRoute = useVariantRoute();
    const [loading, setLoading] = useState(false);
    const [overview, setOverview] = useState<StorageOverviewResponse | null>(null);
    const [lastScannedAt, setLastScannedAt] = useState<string | null>(null);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const [feedback, setFeedback] = useState<{ ok: boolean; text: string } | null>(null);

    const abortRef = useRef<AbortController | null>(null);
    const inFlightRef = useRef(false);

    const [cleaningTemp, setCleaningTemp] = useState(false);
    const [cleaningOrphans, setCleaningOrphans] = useState(false);

    // Prune modal state
    const [pruneTarget, setPruneTarget] = useState<YearlyMediaItem | null>(null);
    const [pruneAckChecked, setPruneAckChecked] = useState(false);
    const [prunePassword, setPrunePassword] = useState('');
    const [pruneError, setPruneError] = useState<string | null>(null);
    const [pruningYear, setPruningYear] = useState(false);

    useEffect(() => {
        return () => {
            if (abortRef.current) {
                abortRef.current.abort();
                abortRef.current = null;
            }
        };
    }, []);

    const runScan = useCallback(async () => {
        if (inFlightRef.current) return;
        inFlightRef.current = true;
        setLoading(true);
        setErrorMsg(null);

        const controller = new AbortController();
        abortRef.current = controller;

        try {
            const res = await window.axios.get<StorageOverviewResponse>(vRoute('backup.storage-health'), {
                signal: controller.signal,
            });
            if (controller.signal.aborted) return;

            setOverview(res.data);
            setLastScannedAt(
                new Date().toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                }),
            );
        } catch (err: unknown) {
            if (controller.signal.aborted) return;
            setErrorMsg(extractAxiosErrorMessage(err, 'Gagal memuat analisis penyimpanan storage.'));
        } finally {
            inFlightRef.current = false;
            setLoading(false);
            if (abortRef.current === controller) {
                abortRef.current = null;
            }
        }
    }, [vRoute]);

    const handleCleanTemp = async () => {
        if (!canWriteBackup || cleaningTemp) return;
        setCleaningTemp(true);
        setFeedback(null);
        try {
            const res = await window.axios.post<{ success: boolean; message: string }>(
                vRoute('backup.storage.clean-temp'),
            );
            setFeedback({ ok: true, text: res.data.message });
            await runScan();
        } catch (err: unknown) {
            setFeedback({
                ok: false,
                text: extractAxiosErrorMessage(err, 'Gagal membersihkan berkas temporer.'),
            });
        } finally {
            setCleaningTemp(false);
        }
    };

    const handleCleanOrphans = async () => {
        if (!canWriteBackup || cleaningOrphans) return;
        setCleaningOrphans(true);
        setFeedback(null);
        try {
            const res = await window.axios.post<{ success: boolean; message: string }>(
                vRoute('backup.storage.clean-orphans'),
            );
            setFeedback({ ok: true, text: res.data.message });
            await runScan();
        } catch (err: unknown) {
            setFeedback({
                ok: false,
                text: extractAxiosErrorMessage(err, 'Gagal membersihkan berkas orphan.'),
            });
        } finally {
            setCleaningOrphans(false);
        }
    };

    const openPruneModal = (item: YearlyMediaItem) => {
        if (!canWriteBackup || item.total_files === 0) return;
        setPruneTarget(item);
        setPruneAckChecked(false);
        setPrunePassword('');
        setPruneError(null);
    };

    const closePruneModal = () => {
        if (pruningYear) return;
        setPruneTarget(null);
        setPruneAckChecked(false);
        setPrunePassword('');
        setPruneError(null);
    };

    const handleConfirmPruneYear = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!pruneTarget || !pruneAckChecked || !prunePassword.trim() || pruningYear) return;
        setPruningYear(true);
        setPruneError(null);
        try {
            const res = await window.axios.post<{ success: boolean; message: string }>(
                vRoute('backup.storage.prune-year-media'),
                {
                    tahun: pruneTarget.tahun,
                    password: prunePassword,
                },
            );
            setFeedback({ ok: true, text: res.data.message });
            setPruneTarget(null);
            setPruneAckChecked(false);
            setPrunePassword('');
            await runScan();
        } catch (err: unknown) {
            setPruneError(extractAxiosErrorMessage(err, 'Gagal memangkas arsip media tahun anggaran.'));
        } finally {
            setPruningYear(false);
        }
    };

    const handleExportYearZip = (tahun: number) => {
        window.location.href = vRoute('backup.storage.export-year-media', { tahun });
    };

    if (!overview) {
        return (
            <div className="space-y-4">
                <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-5 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)] sm:p-6">
                    <div className="pointer-events-none absolute -right-12 -top-16 h-48 w-48 rounded-full bg-lime-300/20 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-16 left-1/3 h-40 w-40 rounded-full bg-emerald-300/15 blur-3xl" />

                    <div className="relative flex flex-col items-start justify-between gap-4 lg:flex-row lg:items-center">
                        <div className="max-w-2xl space-y-2">
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200">
                                <HardDrive className="h-3 w-3" />
                                Monitor Kesehatan Storage (Pindai Manual)
                            </span>
                            <h2 className="text-[16px] font-extrabold tracking-tight text-white">
                                Pemindaian Penyimpanan &amp; Pembersih Arsip Berjalan Hanya Saat Diminta
                            </h2>
                            <p className="text-[11.5px] leading-relaxed text-emerald-50/90">
                                Agar aplikasi tetap ringan dan responsif, SIKAS tidak melakukan pemindaian disk secara otomatis di latar belakang. Klik tombol di samping untuk menghitung rincian 9 kategori storage, memeriksa file temp/orphan, serta melihat rincian arsip media per Tahun Anggaran.
                            </p>
                        </div>

                        <div className="shrink-0">
                            <button
                                type="button"
                                onClick={runScan}
                                disabled={loading}
                                className="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-2xl bg-lime-300 px-5 py-2.5 text-[12px] font-extrabold text-slate-950 shadow-sm transition hover:-translate-y-0.5 hover:bg-lime-200 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
                                {loading ? 'Memindai Storage...' : 'Pindai Storage Sekarang'}
                            </button>
                        </div>
                    </div>
                </div>

                {errorMsg && (
                    <div
                        role="alert"
                        className="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-pastel-rose/70 px-4 py-3 text-[11.5px] font-semibold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                    >
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-rose-500" />
                        <span>{errorMsg}</span>
                    </div>
                )}
            </div>
        );
    }

    const diskTone =
        overview.disk.status === 'critical'
            ? 'danger'
            : overview.disk.status === 'warning'
              ? 'warning'
              : 'success';
    const diskLabel =
        overview.disk.status === 'critical'
            ? 'Kritis (>= 90%)'
            : overview.disk.status === 'warning'
              ? 'Perhatian (>= 75%)'
              : 'Sehat';

    return (
        <div className="space-y-4">
            {/* Hero Disk Health Strip */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)] sm:p-5">
                <div className="pointer-events-none absolute -right-12 -top-16 h-48 w-48 rounded-full bg-lime-300/20 blur-3xl" />
                <div className="pointer-events-none absolute -bottom-16 left-1/3 h-40 w-40 rounded-full bg-emerald-300/15 blur-3xl" />

                <div className="relative flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="min-w-0 flex-1 space-y-2.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200">
                                <HardDrive className="h-3 w-3" />
                                Monitor Kesehatan Storage
                            </span>
                            <StatusBadge tone={diskTone}>{`Disk ${diskLabel}`}</StatusBadge>
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 font-mono text-[10px] font-extrabold text-emerald-50">
                                Total Dikelola SIKAS: {overview.total_managed_formatted}
                            </span>
                            {lastScannedAt && (
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-black/20 px-2.5 py-1 font-mono text-[10px] font-bold text-emerald-100/90">
                                    Terakhir dipindai: {lastScannedAt}
                                </span>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <p className="text-[10px] font-bold uppercase tracking-wider text-emerald-100/75">
                                    Ruang Kosong Disk
                                </p>
                                <p className="font-mono text-xl font-extrabold text-lime-200 text-sikas-num">
                                    {overview.disk.free_formatted}
                                </p>
                            </div>
                            <div>
                                <p className="text-[10px] font-bold uppercase tracking-wider text-emerald-100/75">
                                    Kapasitas Total Disk
                                </p>
                                <p className="font-mono text-xl font-extrabold text-white text-sikas-num">
                                    {overview.disk.total_formatted}
                                </p>
                            </div>
                            <div>
                                <p className="text-[10px] font-bold uppercase tracking-wider text-emerald-100/75">
                                    Terpakai di Drive
                                </p>
                                <p className="font-mono text-xl font-extrabold text-white text-sikas-num">
                                    {overview.disk.used_percent}% ({overview.disk.used_formatted})
                                </p>
                            </div>
                        </div>

                        <div className="h-2.5 w-full max-w-2xl overflow-hidden rounded-full bg-black/25">
                            <div
                                className={`h-full rounded-full transition-all duration-300 ${
                                    overview.disk.status === 'critical'
                                        ? 'bg-rose-400'
                                        : overview.disk.status === 'warning'
                                          ? 'bg-amber-300'
                                          : 'bg-lime-300'
                                }`}
                                style={{ width: `${Math.min(100, overview.disk.used_percent)}%` }}
                            />
                        </div>
                    </div>

                    <div className="shrink-0">
                        <button
                            type="button"
                            onClick={runScan}
                            disabled={loading}
                            className="inline-flex min-h-[42px] items-center justify-center gap-2 rounded-2xl bg-lime-300 px-4 py-2 text-[11.5px] font-extrabold text-slate-950 shadow-sm transition hover:-translate-y-0.5 hover:bg-lime-200 disabled:opacity-60"
                        >
                            <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
                            {loading ? 'Memindai...' : 'Pindai Ulang'}
                        </button>
                    </div>
                </div>
            </div>

            {feedback && (
                <div
                    role="status"
                    className={`flex items-start gap-2.5 rounded-2xl border px-4 py-3 text-[11.5px] font-semibold ${
                        feedback.ok
                            ? 'border-mint/30 bg-pastel-mint/60 text-emerald-800 dark:border-mint/20 dark:bg-mint/10 dark:text-emerald-200'
                            : 'border-rose-200 bg-pastel-rose/70 text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300'
                    }`}
                >
                    {feedback.ok ? (
                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-mint" />
                    ) : (
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-rose-500" />
                    )}
                    <span>{feedback.text}</span>
                </div>
            )}

            {/* Cleanup Cards Grid */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {/* Temp Cleaner */}
                <Surface
                    title="Pembersih File Temporer"
                    subtitle="Hapus berkas sementara (> 24 jam) sisa pembuatan PDF/ZIP/chunked upload."
                    icon={
                        <IconTile tone="sky" size="md">
                            <Sparkles className="h-5 w-5" />
                        </IconTile>
                    }
                    actions={
                        <StatusBadge tone={overview.cleanup_summary.temp_cleanable_count > 0 ? 'info' : 'neutral'} dot={false}>
                            {overview.cleanup_summary.temp_cleanable_count} file ({overview.cleanup_summary.temp_cleanable_formatted})
                        </StatusBadge>
                    }
                >
                    <div className="space-y-3">
                        <p className="text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            Membersihkan <code className="font-mono">storage/app/temp</code> dan potongan upload lama.{' '}
                            <strong className="text-slate-700 dark:text-slate-200">Database arkas.db dan data transaksi 100% aman.</strong>
                        </p>
                        <div className="flex items-center justify-end">
                            <SecondaryButton
                                type="button"
                                onClick={handleCleanTemp}
                                disabled={!canWriteBackup || cleaningTemp || overview.cleanup_summary.temp_cleanable_count === 0}
                            >
                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                {cleaningTemp ? 'Membersihkan...' : 'Bersihkan File Temp (> 24 Jam)'}
                            </SecondaryButton>
                        </div>
                    </div>
                </Surface>

                {/* Orphan Cleaner */}
                <Surface
                    title="Pembersih File Orphan (Tak Terpakai)"
                    subtitle="Deteksi berkas media berat yang sudah tidak dirujuk oleh database mana pun."
                    icon={
                        <IconTile tone="amber" size="md">
                            <FolderSearch className="h-5 w-5" />
                        </IconTile>
                    }
                    actions={
                        <StatusBadge tone={overview.cleanup_summary.orphan_count > 0 ? 'warning' : 'success'} dot={false}>
                            {overview.cleanup_summary.orphan_count} file ({overview.cleanup_summary.orphan_formatted})
                        </StatusBadge>
                    }
                >
                    <div className="space-y-3">
                        <p className="text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            Hanya memeriksa 4 folder media berat dengan masa aman 1 jam untuk mencegah menghapus file yang sedang diunggah.
                        </p>

                        {overview.cleanup_summary.orphan_samples.length > 0 && (
                            <details className="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 text-[10.5px] dark:border-white/10 dark:bg-white/[0.03]">
                                <summary className="cursor-pointer font-bold text-slate-700 dark:text-slate-200">
                                    Lihat daftar contoh file orphan ({overview.cleanup_summary.orphan_samples.length} ditampilkan)
                                </summary>
                                <ul className="mt-2 max-h-32 space-y-1 overflow-y-auto font-mono text-[10px] text-slate-600 dark:text-slate-300">
                                    {overview.cleanup_summary.orphan_samples.map((sample, i) => (
                                        <li key={i} className="truncate">
                                            {sample}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}

                        <div className="flex items-center justify-end">
                            <SecondaryButton
                                type="button"
                                onClick={handleCleanOrphans}
                                disabled={!canWriteBackup || cleaningOrphans || overview.cleanup_summary.orphan_count === 0}
                            >
                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                {cleaningOrphans ? 'Membersihkan...' : 'Bersihkan File Orphan'}
                            </SecondaryButton>
                        </div>
                    </div>
                </Surface>
            </div>

            {/* 9-Category Breakdown */}
            <Surface
                title="Rincian Penyimpanan per Kategori"
                subtitle="Peta pemakaian ruang disk seluruh komponen aplikasi SIKAS."
                icon={
                    <IconTile tone="violet" size="md">
                        <Database className="h-5 w-5" />
                    </IconTile>
                }
            >
                <div className="space-y-3">
                    {overview.categories.map((cat) => {
                        const badge = GROUP_BADGE[cat.group];
                        return (
                            <div
                                key={cat.key}
                                className="rounded-2xl border border-slate-100 bg-slate-50/50 p-3 dark:border-white/5 dark:bg-white/[0.02]"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex min-w-0 items-center gap-2">
                                        <span className="text-[12px] font-extrabold text-slate-900 dark:text-white">
                                            {cat.label}
                                        </span>
                                        <StatusBadge tone={badge.tone} dot={false}>
                                            {badge.label}
                                        </StatusBadge>
                                    </div>
                                    <div className="flex items-center gap-2 font-mono text-[11px] font-extrabold text-slate-700 text-sikas-num dark:text-slate-200">
                                        <span className="text-[10px] font-semibold text-slate-400">
                                            {cat.files.toLocaleString()} file
                                        </span>
                                        <span>•</span>
                                        <span>{cat.formatted}</span>
                                        <span className="text-[10px] text-slate-400">({cat.percent}%)</span>
                                    </div>
                                </div>
                                <div className="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-200/80 dark:bg-white/10">
                                    <div
                                        className={`h-full rounded-full ${badge.bar}`}
                                        style={{ width: `${Math.min(100, Math.max(cat.bytes > 0 ? 1.5 : 0, cat.percent))}%` }}
                                    />
                                </div>
                                <p className="mt-1.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                    {cat.description}
                                </p>
                            </div>
                        );
                    })}
                </div>
            </Surface>

            {/* Yearly Media Archive & Pruning */}
            <Surface
                title="Arsip & Pemangkasan Media per Tahun Anggaran"
                subtitle="Unduh paket ZIP media tahun anggaran lama untuk disimpan ke flashdisk/Drive, lalu pangkas berkas fisiknya agar server tetap ringan."
                icon={
                    <IconTile tone="mint" size="md">
                        <Archive className="h-5 w-5" />
                    </IconTile>
                }
            >
                {overview.yearly_media.length === 0 ? (
                    <p className="py-6 text-center text-[11.5px] font-semibold text-slate-400">
                        Belum ada data Tahun Anggaran maupun arsip media tercatat.
                    </p>
                ) : (
                    <div className="bento-table-wrapper overflow-x-auto">
                        <table className="min-w-full">
                            <thead>
                                <tr>
                                    <th className="text-left">Tahun Anggaran</th>
                                    <th className="text-left">Foto BAP</th>
                                    <th className="text-left">Rek. Koran</th>
                                    <th className="text-left">Lampiran SPJ</th>
                                    <th className="text-left">Arsip SK</th>
                                    <th className="text-left">Total Ukuran</th>
                                    <th className="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {overview.yearly_media.map((row) => (
                                    <tr key={row.tahun}>
                                        <td className="whitespace-nowrap">
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                    {row.tahun}
                                                </span>
                                                {row.is_current_year && (
                                                    <StatusBadge tone="success" dot={false}>
                                                        Tahun Berjalan
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                            {row.bap_photos}
                                        </td>
                                        <td className="whitespace-nowrap font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                            {row.rekening_koran}
                                        </td>
                                        <td className="whitespace-nowrap font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                            {row.spj_attachments}
                                        </td>
                                        <td className="whitespace-nowrap font-mono text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                            {row.sk_archives}
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <span className="font-mono text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                                {row.total_formatted}
                                            </span>
                                            <span className="ml-1.5 text-[10px] text-slate-400">
                                                ({row.total_files} file)
                                            </span>
                                        </td>
                                        <td className="whitespace-nowrap text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleExportYearZip(row.tahun)}
                                                    disabled={row.total_files === 0}
                                                    className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[10px] font-extrabold text-brand-600 shadow-sm transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-brand-300"
                                                >
                                                    <Download className="h-3.5 w-3.5" />
                                                    Unduh Arsip ZIP
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openPruneModal(row)}
                                                    disabled={!canWriteBackup || row.total_files === 0}
                                                    className="inline-flex items-center gap-1 rounded-xl border border-rose-200/80 bg-rose-50/70 px-2.5 py-1.5 text-[10px] font-extrabold text-rose-700 shadow-sm transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-rose-400/20 dark:bg-rose-500/15 dark:text-rose-300"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                    Hapus Media
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Surface>

            {/* Password-Protected Year Media Prune Confirmation Modal */}
            <Modal show={Boolean(pruneTarget)} onClose={closePruneModal} closeable={!pruningYear}>
                <form
                    onSubmit={handleConfirmPruneYear}
                    className="relative flex max-h-[90dvh] flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]"
                >
                    <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-white/5">
                        <div className="flex items-center gap-3">
                            <IconTile tone="rose" size="lg">
                                <AlertTriangle className="h-5 w-5" />
                            </IconTile>
                            <div>
                                <h3 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                    Hapus Arsip Media Tahun Anggaran {pruneTarget?.tahun}
                                </h3>
                                <p className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                    {pruneTarget?.total_files} berkas fisik ({pruneTarget?.total_formatted}) akan dihapus permanen.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-4 overflow-y-auto px-5 py-4">
                        <div className="rounded-2xl border border-amber-200 bg-pastel-amber/70 p-3.5 text-[11px] font-semibold leading-relaxed text-amber-900 dark:border-amber-400/20 dark:bg-amber-500/10 dark:text-amber-200">
                            <p>
                                <strong>Penting:</strong> Tindakan ini hanya menghapus berkas fisik (foto BAP, scan Rekening Koran, lampiran PDF SPJ, dan scan SK) untuk membebaskan{' '}
                                <strong>{pruneTarget?.total_formatted}</strong> ruang disk. Data transaksi RKAS, BKU, Pajak, dan Kwitansi di database <strong>tetap aman dan utuh</strong>.
                            </p>
                            <p className="mt-1.5">
                                Pastikan Anda sudah mengklik <strong>Unduh Arsip ZIP</strong> terlebih dahulu sebelum melanjutkan.
                            </p>
                        </div>

                        <label className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3 text-[11px] font-semibold text-slate-700 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-200">
                            <input
                                type="checkbox"
                                checked={pruneAckChecked}
                                onChange={(e) => setPruneAckChecked(e.target.checked)}
                                className="mt-0.5 h-4 w-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                            />
                            <span>
                                Saya sudah mengunduh arsip ZIP atau yakin ingin menghapus berkas media Tahun Anggaran{' '}
                                <strong>{pruneTarget?.tahun}</strong> secara permanen.
                            </span>
                        </label>

                        <div>
                            <InputLabel htmlFor="prune_year_password" value="Password Akun Anda (Konfirmasi)" />
                            <TextInput
                                id="prune_year_password"
                                type="password"
                                className="mt-1 block w-full"
                                placeholder="Masukkan password Anda"
                                value={prunePassword}
                                onChange={(e) => setPrunePassword(e.target.value)}
                                required
                            />
                            {pruneError && (
                                <p className="mt-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-300">
                                    {pruneError}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="flex flex-wrap justify-end gap-2 border-t border-slate-100 px-5 py-3.5 pb-safe dark:border-white/5">
                        <SecondaryButton type="button" onClick={closePruneModal} disabled={pruningYear}>
                            Batal
                        </SecondaryButton>
                        <DangerButton
                            type="submit"
                            disabled={pruningYear || !pruneAckChecked || !prunePassword.trim()}
                        >
                            {pruningYear ? 'Menghapus...' : 'Hapus Media Permanen'}
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </div>
    );
}
