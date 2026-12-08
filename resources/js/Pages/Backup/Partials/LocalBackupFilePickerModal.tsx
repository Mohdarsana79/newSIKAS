import { useEffect, useRef, useState } from 'react';
import Modal from '@/Components/Modal';
import IconTile from '@/Components/ui/IconTile';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { extractAxiosErrorData, extractAxiosErrorMessage } from '@/lib/axiosError';
import { FileArchive, Folder, FolderUp, HardDrive } from 'lucide-react';

interface QuickShortcut {
    label: string;
    path: string;
    kind: string;
}

interface FolderEntry {
    name: string;
    path: string;
}

interface BackupFileEntry {
    name: string;
    path: string;
    size_bytes: number;
    size_formatted: string;
    modified_at: string;
}

interface BrowseFilesResponse {
    success: boolean;
    current_path: string | null;
    parent_path: string | null;
    shortcuts: QuickShortcut[];
    folders: FolderEntry[];
    files: BackupFileEntry[];
    message?: string;
}

export interface LocalBackupFileSelection {
    path: string;
    name: string;
    sizeFormatted: string;
}

interface LocalBackupFilePickerModalProps {
    show: boolean;
    onClose: () => void;
    onSelect: (selection: LocalBackupFileSelection) => void;
}

export default function LocalBackupFilePickerModal({
    show,
    onClose,
    onSelect,
}: LocalBackupFilePickerModalProps) {
    const vRoute = useVariantRoute();
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const [currentPath, setCurrentPath] = useState<string | null>(null);
    const [parentPath, setParentPath] = useState<string | null>(null);
    const [shortcuts, setShortcuts] = useState<QuickShortcut[]>([]);
    const [folders, setFolders] = useState<FolderEntry[]>([]);
    const [files, setFiles] = useState<BackupFileEntry[]>([]);
    const [selectedFile, setSelectedFile] = useState<BackupFileEntry | null>(null);

    const requestIdRef = useRef(0);
    const abortRef = useRef<AbortController | null>(null);

    const loadDirectory = async (targetPath?: string) => {
        if (abortRef.current) {
            abortRef.current.abort();
        }
        const controller = new AbortController();
        abortRef.current = controller;
        const reqId = ++requestIdRef.current;

        setLoading(true);
        setErrorMsg(null);
        setSelectedFile(null);

        try {
            const res = await window.axios.get<BrowseFilesResponse>(vRoute('backup.browse-restore-files'), {
                params: targetPath ? { path: targetPath } : {},
                signal: controller.signal,
            });
            if (reqId !== requestIdRef.current) return;

            const payload = res.data;
            setCurrentPath(payload.current_path);
            setParentPath(payload.parent_path);
            setShortcuts(payload.shortcuts || []);
            setFolders(payload.folders || []);
            setFiles(payload.files || []);
        } catch (err: unknown) {
            if (controller.signal.aborted || reqId !== requestIdRef.current) return;

            const errPayload = extractAxiosErrorData<Partial<BrowseFilesResponse>>(err);
            if (errPayload && Array.isArray(errPayload.shortcuts) && errPayload.shortcuts.length > 0) {
                setShortcuts(errPayload.shortcuts);
            }
            setFolders([]);
            setFiles([]);
            setErrorMsg(extractAxiosErrorMessage(err, 'Gagal membaca berkas backup di komputer ini.'));
        } finally {
            if (reqId === requestIdRef.current) {
                setLoading(false);
            }
        }
    };

    useEffect(() => {
        if (show) {
            setSelectedFile(null);
            loadDirectory();
        } else if (abortRef.current) {
            abortRef.current.abort();
            abortRef.current = null;
        }
        return () => {
            if (abortRef.current) {
                abortRef.current.abort();
                abortRef.current = null;
            }
        };
    }, [show]);

    const handleConfirm = () => {
        if (!selectedFile) return;
        onSelect({
            path: selectedFile.path,
            name: selectedFile.name,
            sizeFormatted: selectedFile.size_formatted,
        });
        onClose();
    };

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="2xl"
            ariaLabelledBy="local-backup-file-picker-title"
        >
            <div className="relative flex max-h-[92dvh] flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                {/* Header */}
                <div className="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <IconTile tone="mint" size="md">
                            <HardDrive className="h-5 w-5" />
                        </IconTile>
                        <div>
                            <h2
                                id="local-backup-file-picker-title"
                                className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                            >
                                Pilih File Backup Lokal (Tanpa Upload)
                            </h2>
                            <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                Pulihkan arsip <code className="font-mono font-bold">.rsv / .btb / .sql / .zip</code> berukuran berapa pun (&gt; 2 GB) langsung dari disk lokal tanpa menunggu proses upload browser.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Tutup dialog"
                        className="rounded-xl p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {/* Body */}
                <div className="sikas-scroll grid min-h-0 flex-1 grid-cols-1 divide-y divide-slate-100 overflow-y-auto sm:grid-cols-12 sm:divide-x sm:divide-y-0 dark:divide-white/5">
                    {/* Left: Quick Shortcuts */}
                    <div className="bg-slate-50/60 p-3.5 sm:col-span-4 sm:p-4 dark:bg-white/[0.02]">
                        <p className="mb-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">
                            Lokasi Cepat
                        </p>
                        <div className="no-scrollbar flex gap-1.5 overflow-x-auto pb-1 sm:block sm:space-y-1 sm:overflow-visible sm:pb-0">
                            {shortcuts.length > 0 ? (
                                shortcuts.map((item) => {
                                    const isCurrent =
                                        currentPath !== null &&
                                        currentPath.toLowerCase() === item.path.toLowerCase();
                                    return (
                                        <button
                                            key={item.path}
                                            type="button"
                                            onClick={() => loadDirectory(item.path)}
                                            className={`flex min-h-[38px] shrink-0 items-center gap-2 rounded-xl px-3 py-2 text-left text-[11px] font-bold transition sm:w-full sm:min-h-0 sm:px-2.5 ${
                                                isCurrent
                                                    ? 'bg-brand-600 text-white shadow-sm'
                                                    : 'border border-slate-200/80 bg-white text-slate-700 hover:bg-white sm:border-transparent sm:bg-transparent dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10 sm:dark:border-transparent sm:dark:bg-transparent'
                                            }`}
                                        >
                                            <span className="shrink-0 text-[12px]" aria-hidden="true">
                                                {item.kind === 'backup'
                                                    ? '🛡️'
                                                    : item.kind === 'cloud'
                                                      ? '☁️'
                                                      : item.kind === 'drive'
                                                        ? '💾'
                                                        : '📁'}
                                            </span>
                                            <span className="truncate">{item.label}</span>
                                        </button>
                                    );
                                })
                            ) : (
                                <p className="text-[11px] text-slate-400">Memuat daftar drive...</p>
                            )}
                        </div>
                    </div>

                    {/* Right: Explorer */}
                    <div className="flex flex-col p-4 sm:col-span-8">
                        <div className="mb-3 flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => parentPath && loadDirectory(parentPath)}
                                disabled={!parentPath || loading}
                                className="inline-flex shrink-0 items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                            >
                                <FolderUp className="h-3.5 w-3.5" />
                                Naik
                            </button>
                            <div
                                className="min-w-0 flex-1 truncate rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-1.5 font-mono text-[11px] font-semibold text-slate-700 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200"
                                title={currentPath || ''}
                            >
                                {currentPath || 'Pilih lokasi'}
                            </div>
                        </div>

                        {errorMsg && (
                            <div className="mb-3 rounded-xl border border-rose-200 bg-pastel-rose/70 px-3 py-2 text-[11px] font-semibold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                                {errorMsg}
                            </div>
                        )}

                        <div className="sikas-scroll max-h-64 min-h-[200px] flex-1 overflow-y-auto rounded-2xl border border-slate-100 bg-slate-50/40 p-2 dark:border-white/5 dark:bg-white/[0.02]">
                            {loading ? (
                                <div className="flex h-40 items-center justify-center text-[11px] font-semibold text-slate-400">
                                    Memindai folder &amp; berkas backup...
                                </div>
                            ) : folders.length === 0 && files.length === 0 ? (
                                <div className="flex h-40 items-center justify-center px-4 text-center text-[11px] font-medium text-slate-400">
                                    Tidak ditemukan sub-folder ataupun file <code className="mx-1 font-mono">.rsv / .btb / .sql / .zip</code> di folder ini.
                                </div>
                            ) : (
                                <div className="space-y-1">
                                    {folders.map((folder) => (
                                        <button
                                            key={folder.path}
                                            type="button"
                                            onClick={() => loadDirectory(folder.path)}
                                            className="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-[11.5px] font-semibold text-slate-700 transition hover:bg-white hover:shadow-sm dark:text-slate-200 dark:hover:bg-white/10"
                                        >
                                            <Folder className="h-4 w-4 shrink-0 text-amber-500" />
                                            <span className="truncate">{folder.name}</span>
                                        </button>
                                    ))}

                                    {files.map((file) => {
                                        const isSelected = selectedFile?.path === file.path;
                                        return (
                                            <button
                                                key={file.path}
                                                type="button"
                                                onClick={() => setSelectedFile(file)}
                                                onDoubleClick={() => {
                                                    onSelect({
                                                        path: file.path,
                                                        name: file.name,
                                                        sizeFormatted: file.size_formatted,
                                                    });
                                                    onClose();
                                                }}
                                                className={`flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2 text-left transition ${
                                                    isSelected
                                                        ? 'border-brand-500 bg-brand-50/80 text-brand-800 shadow-sm dark:border-brand-400 dark:bg-brand-500/20 dark:text-brand-100'
                                                        : 'border-transparent bg-white/70 text-slate-800 hover:border-slate-200 hover:bg-white dark:bg-white/[0.04] dark:text-slate-100 dark:hover:bg-white/10'
                                                }`}
                                            >
                                                <div className="flex min-w-0 items-center gap-2.5">
                                                    <FileArchive className="h-4 w-4 shrink-0 text-emerald-600 dark:text-lime-300" />
                                                    <div className="min-w-0">
                                                        <p className="truncate font-mono text-[11.5px] font-bold">
                                                            {file.name}
                                                        </p>
                                                        <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-400">
                                                            {file.modified_at}
                                                        </p>
                                                    </div>
                                                </div>
                                                <span className="shrink-0 rounded-lg bg-emerald-50 px-2 py-0.5 font-mono text-[10px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-lime-300">
                                                    {file.size_formatted}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Footer */}
                <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                    <p className="min-w-0 truncate text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                        {selectedFile
                            ? `Terpilih: ${selectedFile.name} (${selectedFile.size_formatted})`
                            : 'Klik salah satu file .rsv / .btb / .sql / .zip di atas'}
                    </p>
                    <div className="flex items-center gap-2">
                        <SecondaryButton type="button" onClick={onClose}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="button" onClick={handleConfirm} disabled={!selectedFile}>
                            Pilih Berkas Ini
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
