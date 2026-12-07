import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import FolderPickerModal from './FolderPickerModal';
import IconTile from '@/Components/ui/IconTile';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import TextInput from '@/Components/TextInput';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { extractAxiosErrorMessage } from '@/lib/axiosError';
import {
    AlertTriangle,
    ArrowRightLeft,
    CheckCircle2,
    FolderCheck,
    FolderInput,
    FolderOpen,
    FolderSearch,
    HardDrive,
    ShieldCheck,
} from 'lucide-react';

interface LegacyCategoryItem {
    key: string;
    label: string;
    visibility: 'public' | 'private';
    files: number;
    bytes: number;
}

interface LegacyScanSummary {
    files_count: number;
    total_bytes: number;
    by_category: LegacyCategoryItem[];
}

interface ExternalStorageStatusResponse {
    success?: boolean;
    configured: boolean;
    available: boolean;
    writable: boolean;
    root_path: string | null;
    public_root: string | null;
    private_root: string | null;
    message: string | null;
    updated_at: string | null;
    disk_free_bytes: number | null;
    disk_total_bytes: number | null;
    legacy_internal: LegacyScanSummary | null;
}

interface MigrateResponse {
    success: boolean;
    message: string;
    scanned_files: number;
    copied_files: number;
    copied_bytes: number;
    skipped_identical: number;
    deleted_sources: number;
    failed_count: number;
    failed_files: { path: string; reason: string }[];
    remaining_legacy: LegacyScanSummary;
}

interface ExternalStoragePanelProps {
    canWriteBackup?: boolean;
}

function formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || Number.isNaN(bytes)) return '-';
    if (bytes >= 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
    if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(2)} KB`;
    return `${bytes} B`;
}

export default function ExternalStoragePanel({ canWriteBackup = true }: ExternalStoragePanelProps) {
    const vRoute = useVariantRoute();
    const [loadingStatus, setLoadingStatus] = useState(true);
    const [status, setStatus] = useState<ExternalStorageStatusResponse | null>(null);
    const [rootPathInput, setRootPathInput] = useState('');
    const [folderPickerOpen, setFolderPickerOpen] = useState(false);

    const [savingPath, setSavingPath] = useState(false);
    const [scanningLegacy, setScanningLegacy] = useState(false);
    const [legacySummary, setLegacySummary] = useState<LegacyScanSummary | null>(null);
    const [deleteSourceChecked, setDeleteSourceChecked] = useState(false);
    const [migrating, setMigrating] = useState(false);
    const [migrateResult, setMigrateResult] = useState<MigrateResponse | null>(null);
    const [feedback, setFeedback] = useState<{ ok: boolean; text: string } | null>(null);

    const fetchStatus = useCallback(
        async (scanLegacy = false) => {
            if (scanLegacy) {
                setScanningLegacy(true);
            } else {
                setLoadingStatus(true);
            }
            try {
                const res = await window.axios.get<ExternalStorageStatusResponse>(
                    vRoute('backup.external-storage.status'),
                    { params: scanLegacy ? { scan_legacy: 1 } : {} },
                );
                setStatus(res.data);
                setRootPathInput(res.data.root_path || '');
                if (scanLegacy) {
                    setLegacySummary(res.data.legacy_internal);
                }
            } catch (err: unknown) {
                setFeedback({
                    ok: false,
                    text: extractAxiosErrorMessage(err, 'Gagal memuat status folder penyimpanan eksternal.'),
                });
            } finally {
                setLoadingStatus(false);
                setScanningLegacy(false);
            }
        },
        [vRoute],
    );

    useEffect(() => {
        void fetchStatus(false);
    }, [fetchStatus]);

    const handleSaveRootPath = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!canWriteBackup || savingPath || !rootPathInput.trim()) return;

        setSavingPath(true);
        setFeedback(null);
        try {
            const res = await window.axios.post<{
                success: boolean;
                message: string;
                status?: ExternalStorageStatusResponse;
            }>(vRoute('backup.external-storage.update'), {
                root_path: rootPathInput.trim(),
            });

            if (res.data.status) {
                setStatus(res.data.status);
                setRootPathInput(res.data.status.root_path || rootPathInput.trim());
            } else {
                await fetchStatus(false);
            }

            setFeedback({ ok: true, text: res.data.message });
            router.reload({ only: ['externalStorage'] });
        } catch (err: unknown) {
            setFeedback({
                ok: false,
                text: extractAxiosErrorMessage(err, 'Gagal menyimpan folder penyimpanan eksternal.'),
            });
        } finally {
            setSavingPath(false);
        }
    };

    const handleMigrateLegacy = async () => {
        if (!canWriteBackup || migrating) return;
        setMigrating(true);
        setFeedback(null);
        setMigrateResult(null);

        try {
            const res = await window.axios.post<MigrateResponse>(vRoute('backup.external-storage.migrate'), {
                delete_source: deleteSourceChecked,
            });
            setMigrateResult(res.data);
            setLegacySummary(res.data.remaining_legacy);
            setFeedback({ ok: res.data.success, text: res.data.message });
        } catch (err: unknown) {
            setFeedback({
                ok: false,
                text: extractAxiosErrorMessage(err, 'Gagal memigrasi berkas internal ke folder eksternal.'),
            });
        } finally {
            setMigrating(false);
        }
    };

    const isReady = Boolean(status?.configured && status?.available && status?.writable);
    const badgeTone = isReady ? 'success' : status?.configured ? 'danger' : 'warning';
    const badgeLabel = isReady
        ? 'Aktif & Siap Tulis'
        : status?.configured
          ? 'Folder Tidak Tersedia / Offline'
          : 'Belum Diatur (Upload Diblokir)';

    return (
        <Surface padding="lg" className="space-y-5">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-3.5">
                    <IconTile tone="violet" size="md">
                        <FolderCheck className="h-5 w-5" />
                    </IconTile>
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-display text-base font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Folder Penyimpanan File Eksternal
                            </h3>
                            {!loadingStatus && <StatusBadge tone={badgeTone}>{badgeLabel}</StatusBadge>}
                        </div>
                        <p className="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                            Simpan seluruh upload pengguna (Foto BAP, Scan Rekening Koran, PDF SPJ, Arsip SK, Template Word/Excel,
                            serta Kop &amp; Logo) langsung ke folder pilihan Anda di luar aplikasi, sehingga arsip backup tetap ringan
                            hanya berisi database.
                        </p>
                    </div>
                </div>

                {status?.disk_free_bytes !== null && status?.disk_free_bytes !== undefined && (
                    <div className="rounded-xl border border-slate-200/80 bg-slate-50 px-3.5 py-2 text-right dark:border-white/10 dark:bg-white/[0.04]">
                        <p className="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            Ruang Kosong Drive Tujuan
                        </p>
                        <p className="font-mono text-sm font-extrabold text-slate-900 dark:text-white">
                            {formatBytes(status.disk_free_bytes)} / {formatBytes(status.disk_total_bytes)}
                        </p>
                    </div>
                )}
            </div>

            {feedback && (
                <div
                    className={`flex items-start gap-2.5 rounded-xl border px-4 py-3 text-xs font-medium ${
                        feedback.ok
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200'
                            : 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200'
                    }`}
                >
                    {feedback.ok ? (
                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                    ) : (
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    )}
                    <span>{feedback.text}</span>
                </div>
            )}

            {status && !isReady && (
                <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    <div>
                        <p className="font-bold">Upload berkas baru saat ini diblokir sampai Folder Eksternal siap dipakai.</p>
                        <p className="mt-0.5 text-[11px] opacity-90">{status.message}</p>
                    </div>
                </div>
            )}

            <form onSubmit={handleSaveRootPath} className="space-y-3">
                <div>
                    <label className="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">
                        Jalur Folder Penyimpanan Eksternal (lokal komputer server / Google Drive Desktop / OneDrive)
                    </label>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <TextInput
                            value={rootPathInput}
                            onChange={(e) => setRootPathInput(e.target.value)}
                            placeholder="Contoh: D:\Arsip_SIKAS atau G:\My Drive\Arsip_SIKAS"
                            className="w-full font-mono text-xs"
                            disabled={!canWriteBackup || savingPath}
                        />
                        <SecondaryButton
                            type="button"
                            onClick={() => setFolderPickerOpen(true)}
                            disabled={!canWriteBackup || savingPath}
                            className="shrink-0 justify-center gap-1.5"
                        >
                            <FolderOpen className="h-4 w-4" />
                            <span>Pilih Folder...</span>
                        </SecondaryButton>
                        <PrimaryButton
                            type="submit"
                            disabled={!canWriteBackup || savingPath || !rootPathInput.trim()}
                            className="shrink-0 justify-center gap-1.5"
                        >
                            <HardDrive className="h-4 w-4" />
                            <span>{savingPath ? 'Memvalidasi...' : 'Simpan & Aktifkan'}</span>
                        </PrimaryButton>
                    </div>
                    <p className="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                        Pengaturan ini disimpan di file konfigurasi lokal mesin (tidak tertimpa saat restore database di komputer lain).
                    </p>
                </div>

                {isReady && status?.public_root && status?.private_root && (
                    <div className="grid grid-cols-1 gap-2.5 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3 text-[11px] dark:border-white/10 dark:bg-white/[0.03] sm:grid-cols-2">
                        <div>
                            <span className="font-bold text-slate-600 dark:text-slate-300">Subfolder Media &amp; Kop/Foto:</span>
                            <p className="mt-0.5 truncate font-mono text-slate-800 dark:text-slate-100" title={status.public_root}>
                                {status.public_root}
                            </p>
                        </div>
                        <div>
                            <span className="font-bold text-slate-600 dark:text-slate-300">Subfolder Arsip PDF &amp; Template:</span>
                            <p className="mt-0.5 truncate font-mono text-slate-800 dark:text-slate-100" title={status.private_root}>
                                {status.private_root}
                            </p>
                        </div>
                    </div>
                )}
            </form>

            {/* Alat Pindai & Migrasi File Internal Lama */}
            <div className="border-t border-slate-200/80 pt-4 dark:border-white/10">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h4 className="text-xs font-extrabold text-slate-900 dark:text-white">
                            Migrasi File Lama dari Storage Internal Aplikasi
                        </h4>
                        <p className="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                            File lama di internal tetap terbaca lewat fallback otomatis. Pindai &amp; salin ke Folder Eksternal secara manual bila ingin mengosongkan drive aplikasi.
                        </p>
                    </div>
                    <SecondaryButton
                        type="button"
                        onClick={() => void fetchStatus(true)}
                        disabled={scanningLegacy || migrating}
                        className="gap-1.5"
                    >
                        <FolderSearch className="h-4 w-4" />
                        <span>{scanningLegacy ? 'Memindai...' : 'Pindai File Internal Lama'}</span>
                    </SecondaryButton>
                </div>

                {legacySummary && (
                    <div className="mt-3 space-y-3 rounded-xl border border-slate-200/80 bg-slate-50/80 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-100">
                                <FolderInput className="h-4 w-4 text-brand-500" />
                                <span>
                                    Ditemukan {legacySummary.files_count} berkas lama ({formatBytes(legacySummary.total_bytes)}) di storage internal
                                </span>
                            </div>
                            {legacySummary.files_count === 0 && (
                                <StatusBadge tone="success">Storage Internal Sudah Bersih</StatusBadge>
                            )}
                        </div>

                        {legacySummary.by_category.length > 0 && (
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {legacySummary.by_category.map((cat) => (
                                    <div
                                        key={`${cat.visibility}-${cat.key}`}
                                        className="flex items-center justify-between rounded-lg border border-slate-200/80 bg-white px-3 py-2 text-[11px] dark:border-white/10 dark:bg-white/[0.04]"
                                    >
                                        <span className="truncate font-semibold text-slate-700 dark:text-slate-200" title={cat.label}>
                                            {cat.label}
                                        </span>
                                        <span className="ml-2 shrink-0 font-mono text-slate-500 dark:text-slate-300">
                                            {cat.files} • {formatBytes(cat.bytes)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}

                        {legacySummary.files_count > 0 && (
                            <div className="flex flex-col gap-3 border-t border-slate-200/70 pt-3 dark:border-white/10 sm:flex-row sm:items-center sm:justify-between">
                                <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-slate-700 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        checked={deleteSourceChecked}
                                        onChange={(e) => setDeleteSourceChecked(e.target.checked)}
                                        disabled={!canWriteBackup || migrating}
                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                    />
                                    <span>
                                        Hapus file asli di internal setelah verifikasi ukuran &amp; SHA-256 cocok
                                    </span>
                                </label>

                                <PrimaryButton
                                    type="button"
                                    onClick={handleMigrateLegacy}
                                    disabled={!canWriteBackup || !isReady || migrating}
                                    className="shrink-0 justify-center gap-1.5"
                                >
                                    <ArrowRightLeft className="h-4 w-4" />
                                    <span>{migrating ? 'Menyalin & Memverifikasi...' : 'Salin ke Folder Eksternal'}</span>
                                </PrimaryButton>
                            </div>
                        )}

                        {migrateResult && (
                            <div className="flex flex-wrap items-center gap-3 rounded-lg bg-white/80 px-3 py-2 text-[11px] text-slate-700 dark:bg-white/[0.05] dark:text-slate-200">
                                <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-500" />
                                <span>Disalin: <strong>{migrateResult.copied_files}</strong> ({formatBytes(migrateResult.copied_bytes)})</span>
                                <span>Sudah Identik: <strong>{migrateResult.skipped_identical}</strong></span>
                                <span>Sumber Dihapus: <strong>{migrateResult.deleted_sources}</strong></span>
                                {migrateResult.failed_count > 0 && (
                                    <span className="font-bold text-rose-600 dark:text-rose-400">
                                        Gagal: {migrateResult.failed_count}
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                )}
            </div>

            <FolderPickerModal
                show={folderPickerOpen}
                initialPath={rootPathInput}
                onClose={() => setFolderPickerOpen(false)}
                onSelect={(selectedPath) => {
                    setRootPathInput(selectedPath);
                    setFolderPickerOpen(false);
                }}
            />
        </Surface>
    );
}
