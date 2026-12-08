import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, router } from '@inertiajs/react'; // Import router correctly
import { useState, useRef, useEffect } from 'react';
import Modal from '@/Components/Modal'; // Assuming Modal exists, if not I'll use a simple absolute div or check
import SecondaryButton from '@/Components/SecondaryButton'; // Assuming existing
import PrimaryButton from '@/Components/PrimaryButton'; // Assuming existing
import DangerButton from '@/Components/DangerButton'; // Assuming existing
import InputError from '@/Components/InputError'; // Assuming existing
import InputLabel from '@/Components/InputLabel'; // Assuming existing
import TextInput from '@/Components/TextInput'; // Assuming existing
import { format } from 'date-fns';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import PillTabs from '@/Components/ui/PillTabs';
import MobileBackupView from '@/Components/Mobile/MobileBackupView';
import AutoBackupPanel, {
    AutoBackupSetting,
    BackupRunItem,
    SchedulerCommands,
    StorageEstimates,
    WindowsSchedulerStatus,
} from './Partials/AutoBackupPanel';
import LocalBackupFilePickerModal, { LocalBackupFileSelection } from './Partials/LocalBackupFilePickerModal';
import ExternalStoragePanel from './Partials/ExternalStoragePanel';
import StorageMonitorPanel from './Partials/StorageMonitorPanel';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import { extractAxiosErrorMessage } from '@/lib/axiosError';

type RestoreSource =
    | { kind: 'upload'; file: File }
    | { kind: 'existing'; fileName: string; sizeText: string }
    | { kind: 'local_path'; path: string; name: string; sizeText: string };

function formatClientFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024 * 1024) return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
    if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(2)} KB`;
    return `${bytes} B`;
}

interface BackupFile {
    name: string;
    size: string;
    mode?: 'database_only' | 'light' | 'full' | 'sql';
    created_at: string;
    path: string;
}

interface PageProps {
    auth: any;
    backupFiles: BackupFile[];
    stats: {
        totalRecords: number;
        dbSize: string;
        totalBackupSize: string;
        storagePercentage: number;
        lastBackupDate: string;
    };
    storageEstimates?: StorageEstimates | null;
    flash: {
        success?: string;
        error?: string;
    };
    currentNpsn?: string;
    autoBackupSetting?: AutoBackupSetting;
    backupRuns?: BackupRunItem[];
    schedulerCommands?: SchedulerCommands | null;
    windowsSchedulerStatus?: WindowsSchedulerStatus | null;
    defaultBackupDir?: string | null;
    canWriteBackup?: boolean;
    appTimezone?: string;
}

export default function BackupIndex({
    auth,
    backupFiles,
    stats,
    storageEstimates = null,
    flash,
    currentNpsn,
    autoBackupSetting,
    backupRuns = [],
    schedulerCommands = null,
    windowsSchedulerStatus = null,
    defaultBackupDir = null,
    canWriteBackup = true,
    appTimezone = 'UTC',
}: PageProps) {
    const vRoute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const effectiveCanWriteBackup = Boolean(canWriteBackup) && canWriteModule('backup');
    const [activeTab, setActiveTab] = useState<'manual' | 'auto' | 'storage'>(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            const t = params.get('tab');
            if (t === 'auto') return 'auto';
            if (t === 'storage') return 'storage';
        }
        return 'manual';
    });
    const [confirmingReset, setConfirmingReset] = useState(false);
    const [password, setPassword] = useState('');
    const [passwordError, setPasswordError] = useState('');
    const [processingReset, setProcessingReset] = useState(false);
    const [isDatabaseReset, setIsDatabaseReset] = useState(false);

    // NPSN Edit State (Secret Alt+9)
    const [showNpsnModal, setShowNpsnModal] = useState(false);
    const { data: npsnData, setData: setNpsnData, post: postNpsn, processing: processingNpsn, errors: npsnErrors } = useForm({
        npsn_code: currentNpsn || ''
    });

    const closeNpsnModal = () => {
        if (processingNpsn) return;
        setShowNpsnModal(false);
    };
    const submitNpsn = (e: React.FormEvent) => {
        e.preventDefault();
        if (!effectiveCanWriteBackup || !isDatabaseReset || processingNpsn) return;
        postNpsn(route('backup.update-npsn'), {
            onSuccess: () => {
                setShowNpsnModal(false);
                if (isDatabaseReset) {
                    window.location.reload();
                }
            }
        });
    };

    // Backup Form
    const { data: backupData, setData: setBackupData, post: postBackup, processing: processingBackup, reset: resetBackupForm, errors: backupErrors } = useForm<{
        backup_name: string;
    }>({
        backup_name: '',
    });

    const fileInputRef = useRef<HTMLInputElement>(null);

    const handleCreateBackup = (e: React.FormEvent) => {
        e.preventDefault();
        if (!effectiveCanWriteBackup) return;
        postBackup(vRoute('backup.create'), {
            onSuccess: () => {
                resetBackupForm();
            }
        });
    };

    // Restore State
    const [restoreSource, setRestoreSource] = useState<RestoreSource | null>(null);
    const [showLocalFilePicker, setShowLocalFilePicker] = useState(false);
    const [showRestoreModal, setShowRestoreModal] = useState(false);
    const [restoreProgress, setRestoreProgress] = useState(0);
    const [restoreStatus, setRestoreStatus] = useState<'idle' | 'uploading' | 'processing' | 'completed' | 'error'>('idle');
    const [restoreMessage, setRestoreMessage] = useState('');
    const [restoreError, setRestoreError] = useState('');

    const pollingIntervalRef = useRef<any>(null);
    const animationIntervalRef = useRef<any>(null);
    const displayedProgressRef = useRef<number>(0);
    const targetProgressRef = useRef<number>(0);
    const isCompletedRef = useRef<boolean>(false);

    const clearTimers = () => {
        if (pollingIntervalRef.current) {
            clearInterval(pollingIntervalRef.current);
            pollingIntervalRef.current = null;
        }
        if (animationIntervalRef.current) {
            clearInterval(animationIntervalRef.current);
            animationIntervalRef.current = null;
        }
    };

    useEffect(() => {
        return () => clearTimers();
    }, []);

    const openRestoreWithSource = (source: RestoreSource) => {
        if (!effectiveCanWriteBackup) return;
        setRestoreSource(source);
        setShowRestoreModal(true);
        setRestoreProgress(0);
        displayedProgressRef.current = 0;
        targetProgressRef.current = 0;
        isCompletedRef.current = false;
        setRestoreStatus('idle');
        setRestoreMessage('');
        setRestoreError('');
    };

    const handleFileSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            openRestoreWithSource({ kind: 'upload', file });
            // Reset input value to allow selecting same file again if passed
            e.target.value = '';
        }
    };

    const handleSelectLocalBackupFile = (selection: LocalBackupFileSelection) => {
        openRestoreWithSource({
            kind: 'local_path',
            path: selection.path,
            name: selection.name,
            sizeText: selection.sizeFormatted,
        });
    };

    const handleRestoreExistingFile = (file: BackupFile) => {
        openRestoreWithSource({
            kind: 'existing',
            fileName: file.name,
            sizeText: file.size,
        });
    };

    const closeRestoreModal = () => {
        if (restoreStatus === 'uploading' || restoreStatus === 'processing') return; // Prevent closing while processing
        clearTimers();
        setShowRestoreModal(false);
        setRestoreSource(null);
        setRestoreProgress(0);
        displayedProgressRef.current = 0;
        targetProgressRef.current = 0;
        isCompletedRef.current = false;
        setRestoreStatus('idle');
        setRestoreMessage('');
        setRestoreError('');
    };

    const executeRestore = async () => {
        if (!effectiveCanWriteBackup || !restoreSource) return;

        clearTimers();
        isCompletedRef.current = false;
        setRestoreError('');
        setRestoreStatus(restoreSource.kind === 'upload' ? 'uploading' : 'processing');
        setRestoreMessage(
            restoreSource.kind === 'upload'
                ? 'Menyiapkan unggahan bertahap (chunked) ke server...'
                : 'Memvalidasi berkas cadangan & memulai pemulihan...',
        );

        // Inisialisasi awal animasi smooth: mulai dari 1%
        displayedProgressRef.current = 1;
        targetProgressRef.current = 3;
        setRestoreProgress(1);

        const restoreId = 'rst_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);

        // Mesin animasi smooth progress (1, 2, 3, ... 100%)
        let lastCreepTime = Date.now();
        animationIntervalRef.current = setInterval(() => {
            const current = displayedProgressRef.current;
            const target = targetProgressRef.current;

            if (current < target) {
                const diff = target - current;
                const step = diff > 25 ? 2 : 1;
                const next = Math.min(target, current + step);
                displayedProgressRef.current = next;
                setRestoreProgress(next);

                if (next >= 100 && isCompletedRef.current) {
                    clearTimers();
                    setRestoreStatus('completed');
                    setRestoreProgress(100);
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                }
            } else if (current >= target && target < 95 && !isCompletedRef.current) {
                const now = Date.now();
                if (now - lastCreepTime >= 400) {
                    lastCreepTime = now;
                    const maxCreep = Math.min(94, target + 15);
                    if (current < maxCreep) {
                        const next = current + 1;
                        displayedProgressRef.current = next;
                        setRestoreProgress(next);
                    }
                }
            }
        }, 40);

        // Polling ke server (bebas middleware database/session)
        const startPolling = () => {
            if (pollingIntervalRef.current) return;

            pollingIntervalRef.current = setInterval(async () => {
                try {
                    const res = await window.axios.get(route('backup.restore-progress', { restoreId }));
                    if (res && res.data) {
                        const { percent, message, status } = res.data;

                        if (status === 'error') {
                            clearTimers();
                            setRestoreStatus('error');
                            setRestoreError(message || 'Terjadi kesalahan saat memulihkan database.');
                            setRestoreMessage('Proses pemulihan gagal.');
                            setRestoreProgress(100);
                            return;
                        }

                        if (status === 'completed' || percent === 100) {
                            isCompletedRef.current = true;
                            targetProgressRef.current = 100;
                            if (message) {
                                setRestoreMessage(message);
                            }
                            return;
                        }

                        if (typeof percent === 'number') {
                            targetProgressRef.current = Math.max(targetProgressRef.current, percent);
                        }
                        if (message) {
                            setRestoreMessage(message);
                        }
                        setRestoreStatus('processing');
                    }
                } catch {
                    // Abaikan kesalahan jaringan sesaat saat polling
                }
            }, 500);
        };

        let activeUploadId: string | null = null;
        let finalizedStarted = false;

        try {
            if (restoreSource.kind === 'upload') {
                const file = restoreSource.file;
                const CHUNK_SIZE = 8 * 1024 * 1024; // 8 MB per potongan (mendukung > 2 GB)
                const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));

                const initRes = await window.axios.post<{
                    ok: boolean;
                    upload_id?: string;
                    message?: string;
                }>(vRoute('backup.restore-chunk.init'), {
                    filename: file.name,
                    total_size: file.size,
                    chunk_size: CHUNK_SIZE,
                    total_chunks: totalChunks,
                });

                if (!initRes.data.ok || !initRes.data.upload_id) {
                    throw new Error(initRes.data.message || 'Gagal memulai sesi upload restore.');
                }

                activeUploadId = initRes.data.upload_id;

                for (let chunkIndex = 0; chunkIndex < totalChunks; chunkIndex++) {
                    const start = chunkIndex * CHUNK_SIZE;
                    const end = Math.min(file.size, start + CHUNK_SIZE);
                    const fd = new FormData();
                    fd.append('upload_id', activeUploadId);
                    fd.append('chunk_index', String(chunkIndex));
                    fd.append('chunk', file.slice(start, end), `${file.name}.part${chunkIndex}`);

                    await window.axios.post(vRoute('backup.restore-chunk.upload'), fd);

                    const pctShare = (chunkIndex + 1) / totalChunks;
                    const uploadPct = Math.max(2, Math.min(22, Math.round(pctShare * 22)));
                    targetProgressRef.current = Math.max(targetProgressRef.current, uploadPct);
                    setRestoreMessage(
                        `Mengunggah potongan ${chunkIndex + 1}/${totalChunks} (${Math.round(pctShare * 100)}%)...`,
                    );
                }

                setRestoreStatus('processing');
                setRestoreMessage('Menggabungkan potongan & memulai pemulihan di server...');
                startPolling();
                finalizedStarted = true;

                const finRes = await window.axios.post<{ success: boolean; message?: string }>(
                    vRoute('backup.restore-chunk.finalize'),
                    {
                        upload_id: activeUploadId,
                        restore_id: restoreId,
                    },
                );

                isCompletedRef.current = true;
                targetProgressRef.current = 100;
                setRestoreMessage(finRes.data.message || 'Pemulihan basis data & berkas berhasil! Memuat ulang...');
            } else if (restoreSource.kind === 'existing') {
                startPolling();
                const res = await window.axios.post<{ success: boolean; message?: string }>(
                    vRoute('backup.restore-existing'),
                    {
                        file: restoreSource.fileName,
                        restore_id: restoreId,
                    },
                );
                isCompletedRef.current = true;
                targetProgressRef.current = 100;
                setRestoreMessage(res.data.message || 'Pemulihan basis data & berkas berhasil! Memuat ulang...');
            } else {
                startPolling();
                const res = await window.axios.post<{ success: boolean; message?: string }>(
                    vRoute('backup.restore-local-path'),
                    {
                        local_path: restoreSource.path,
                        restore_id: restoreId,
                    },
                );
                isCompletedRef.current = true;
                targetProgressRef.current = 100;
                setRestoreMessage(res.data.message || 'Pemulihan basis data & berkas berhasil! Memuat ulang...');
            }
        } catch (err: unknown) {
            if (activeUploadId && !finalizedStarted) {
                window.axios.post(vRoute('backup.restore-chunk.abort'), { upload_id: activeUploadId }).catch(() => {});
            }
            clearTimers();
            setRestoreStatus('error');
            setRestoreProgress(100);
            setRestoreError(extractAxiosErrorMessage(err, 'Gagal memulihkan database.'));
            setRestoreMessage('Proses pemulihan gagal.');
        }
    };

    const confirmReset = () => {
        if (!effectiveCanWriteBackup) return;
        setConfirmingReset(true);
    };

    const dismissResetModal = () => {
        setConfirmingReset(false);
        setPassword('');
        setPasswordError('');
    };

    const closeResetModal = () => {
        if (processingReset) return;
        dismissResetModal();
    };

    const handleResetDatabase = async () => {
        if (!effectiveCanWriteBackup || processingReset) return;
        setProcessingReset(true);
        setPasswordError('');

        try {
            // 1. Validate Password first
            const validateRes = await window.axios.post(route('backup.validate-password'), { password });

            if (validateRes.data.success) {
                // 2. Perform Reset
                const resetRes = await window.axios.post(route('backup.reset'));
                if (resetRes.data.success) {
                    setIsDatabaseReset(true);
                    dismissResetModal();
                }
            }
        } catch (error: any) {
            if (error.response && error.response.status === 422) {
                setPasswordError(error.response.data.message);
            } else {
                setPasswordError('Terjadi kesalahan saat mereset database.');
            }
        } finally {
            setProcessingReset(false);
        }
    };

    // Delete Confirmation State
    const [confirmingDeletion, setConfirmingDeletion] = useState(false);
    const [fileToDelete, setFileToDelete] = useState<string | null>(null);
    const [processingDelete, setProcessingDelete] = useState(false);

    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (!effectiveCanWriteBackup) {
                return;
            }
            if (
                e.altKey &&
                !e.ctrlKey &&
                !e.metaKey &&
                !e.shiftKey &&
                (e.key === '9' || e.code === 'Digit9')
            ) {
                if (confirmingReset || showRestoreModal || confirmingDeletion) {
                    return;
                }
                e.preventDefault();
                setShowNpsnModal(true);
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [confirmingDeletion, confirmingReset, effectiveCanWriteBackup, showRestoreModal]);

    const handleDelete = (fileName: string) => {
        if (!effectiveCanWriteBackup) return;
        setFileToDelete(fileName);
        setConfirmingDeletion(true);
    };

    const closeDeleteModal = () => {
        if (processingDelete) return;
        setConfirmingDeletion(false);
        setFileToDelete(null);
    };

    const executeDelete = () => {
        if (!effectiveCanWriteBackup) return;
        if (fileToDelete) {
            setProcessingDelete(true);
            router.delete(route('backup.delete'), {
                data: { file: fileToDelete },
                onFinish: () => {
                    setProcessingDelete(false);
                    closeDeleteModal();
                }
            });
        }
    };

    const handleDownload = (fileName: string) => {
        window.location.href = route('backup.download', { file: fileName });
    };

    const flashAlertNodes = (
        <>
            {flash.success && (
                <div className="flex items-start gap-3 rounded-[22px] border border-mint/20 bg-pastel-mint/60 px-4 py-3 dark:border-mint/20 dark:bg-mint/10" role="alert">
                    <svg className="mt-0.5 h-5 w-5 shrink-0 text-mint" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span className="block text-[11.5px] font-semibold text-mint">{flash.success}</span>
                </div>
            )}
            {isDatabaseReset && !flash.success && (
                <div className="flex items-start gap-3 rounded-[22px] border border-mint/20 bg-pastel-mint/60 px-4 py-3 dark:border-mint/20 dark:bg-mint/10" role="alert">
                    <svg className="mt-0.5 h-5 w-5 shrink-0 text-mint" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span className="block text-[11.5px] font-semibold text-mint">
                        Database berhasil direset. Semua data kecuali akun pengguna telah dibersihkan.
                    </span>
                </div>
            )}
            {flash.error && (
                <div className="flex items-start gap-3 rounded-[22px] border border-rose-200 bg-pastel-rose/70 px-4 py-3 dark:border-rose-400/20 dark:bg-rose-500/10" role="alert">
                    <svg className="mt-0.5 h-5 w-5 shrink-0 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span className="block text-[11.5px] font-semibold text-rose-600 dark:text-rose-300">{flash.error}</span>
                </div>
            )}
        </>
    );

    return (
        <AuthenticatedLayout>
            <Head title="Backup & Restore" />

            <div className="space-y-3 md:space-y-4">
                <MobileBackupView
                    activeTab={activeTab}
                    onChangeTab={setActiveTab}
                    autoBackupEnabled={Boolean(autoBackupSetting?.is_enabled)}
                    backupFiles={backupFiles}
                    stats={stats}
                    storageEstimates={storageEstimates}
                    backupName={backupData.backup_name}
                    onBackupNameChange={(val) => setBackupData('backup_name', val)}
                    backupError={backupErrors.backup_name}
                    processingBackup={processingBackup}
                    onCreateBackup={handleCreateBackup}
                    isDatabaseReset={isDatabaseReset}
                    onConfirmReset={confirmReset}
                    onTriggerRestore={() => {
                        if (effectiveCanWriteBackup) fileInputRef.current?.click();
                    }}
                    onRestoreExistingFile={effectiveCanWriteBackup ? handleRestoreExistingFile : undefined}
                    onDownloadFile={handleDownload}
                    onDeleteFile={handleDelete}
                    flashAlerts={flashAlertNodes}
                    canWrite={effectiveCanWriteBackup}
                />

                <div className="hidden space-y-4 md:block">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Backup & Restore' },
                    ]}
                    title="Backup & Restore Database"
                    badge={<StatusBadge tone="success" dot={false}>Keamanan Data</StatusBadge>}
                    subtitle="Buat cadangan, unduh, pulihkan database, serta atur auto-backup terjadwal dan retensi otomatis."
                />

                {/* Mode Tabs */}
                <div className="sikas-card animate-rise inline-flex p-1.5">
                    <PillTabs
                        ariaLabel="Mode Manajemen Backup"
                        value={activeTab}
                        onChange={(key) => setActiveTab(key as 'manual' | 'auto' | 'storage')}
                        items={[
                            {
                                key: 'manual',
                                label: 'Backup & Restore Manual',
                            },
                            {
                                key: 'auto',
                                label: 'Auto-Backup, Retensi & Cloud',
                                badge: autoBackupSetting?.is_enabled ? (
                                    <span className="rounded-full bg-mint/20 px-1.5 py-0.5 text-[9px] font-extrabold text-mint">
                                        Aktif
                                    </span>
                                ) : undefined,
                            },
                            {
                                key: 'storage',
                                label: 'Monitor & Pembersih Storage',
                            },
                        ]}
                    />
                </div>

                {/* Flash Messages */}
                {flashAlertNodes}

                {activeTab === 'manual' ? (
                    <>
                {/* Stats Cards */}
                <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '60ms' }}>
                        <div className="flex items-center gap-2.5">
                            <IconTile tone="violet" size="md">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <ellipse cx="12" cy="5" rx="9" ry="3" />
                                    <path d="M3 5v14a9 3 0 0018 0V5" />
                                    <path d="M3 12a9 3 0 0018 0" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Total Ukuran Database</p>
                                <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Penyimpanan PostgreSQL</p>
                            </div>
                        </div>
                        <p className="mt-3 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">{stats.dbSize}</p>
                    </div>
                    <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '100ms' }}>
                        <div className="flex items-center gap-2.5">
                            <IconTile tone="mint" size="md">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3-7 3V5z" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Total File Backup</p>
                                <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Berkas cadangan</p>
                            </div>
                        </div>
                        <p className="mt-3 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">{backupFiles.length} File</p>
                        <div className="mt-1 text-[10px] font-semibold text-slate-400 dark:text-slate-500">{stats.totalBackupSize}</div>
                    </div>
                    <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '140ms' }}>
                        <div className="flex items-center gap-2.5">
                            <IconTile tone="amber" size="md">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M4 7h16M4 12h16M4 17h10" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Total Record</p>
                                <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Baris data tersimpan</p>
                            </div>
                        </div>
                        <p className="mt-3 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">{stats.totalRecords.toLocaleString()}</p>
                    </div>
                    <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '180ms' }}>
                        <div className="flex items-center gap-2.5">
                            <IconTile tone="sky" size="md">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Backup Terakhir</p>
                                <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Cadangan terbaru</p>
                            </div>
                        </div>
                        <p className="mt-3 break-words text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {stats.lastBackupDate !== '-' ? stats.lastBackupDate : 'Belum ada'}
                        </p>
                    </div>
                </div>

                {/* Actions Area */}
                {effectiveCanWriteBackup && (
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-3">
                    {/* Create Backup */}
                    <div className="lg:col-span-2">
                        <Surface
                            className="animate-rise"
                            title="Buat Backup Baru"
                            subtitle="Mencadangkan seluruh data database PostgreSQL dalam arsip biner (.rsv) terkompresi yang aman dikirim via WhatsApp maupun Cloud. Seluruh file upload (PDF, foto, Word, kop surat) tersimpan aman di Folder Penyimpanan Eksternal."
                            icon={
                                <IconTile tone="violet" size="md">
                                    <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3-7 3V5z" />
                                    </svg>
                                </IconTile>
                            }
                            actions={
                                <StatusBadge tone="success" dot={false}>
                                    Database Saja
                                </StatusBadge>
                            }
                        >
                            <div className="mb-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/70 px-3.5 py-2.5 text-[11px] font-medium leading-relaxed text-emerald-900 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-200">
                                <strong>Mode Database Saja:</strong> Arsip backup hanya mengemas <code className="font-mono font-bold">database.sql</code> sehingga cepat dibuat dan ukuran berkas tetap kecil. Pastikan berkas fisik di <strong>Folder Eksternal</strong> (tab <strong>Storage</strong>) juga dicadangkan secara berkala.
                            </div>

                            <form onSubmit={handleCreateBackup} className="flex flex-col items-stretch gap-3 sm:flex-row sm:items-end">
                                <div className="w-full flex-1">
                                    <InputLabel htmlFor="backup_name" value="Nama Backup (Opsional)" />
                                    <TextInput
                                        id="backup_name"
                                        type="text"
                                        className="mt-1 block w-full"
                                        placeholder="backup_harian"
                                        value={backupData.backup_name}
                                        onChange={(e) => setBackupData('backup_name', e.target.value)}
                                    />
                                    <InputError message={backupErrors.backup_name} className="mt-2" />
                                </div>
                                <PrimaryButton disabled={processingBackup} className="mb-[2px] h-[42px]">
                                    {processingBackup ? 'Memproses...' : 'Buat Backup'}
                                </PrimaryButton>
                            </form>
                            <p className="mt-2 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                File backup akan disimpan dengan ekstensi <strong className="text-slate-600 dark:text-slate-300">.rsv</strong>. Anda dapat mengunduhnya kapan saja.
                            </p>
                        </Surface>
                    </div>

                    {/* Restore / Reset Actions */}
                    <Surface
                        className="animate-rise"
                        title="Tindakan Lain"
                        subtitle="Reset atau pulihkan database dari berkas cadangan."
                        icon={
                            <IconTile tone="amber" size="md">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                            </IconTile>
                        }
                    >
                        <div className="space-y-3">
                            <div>
                                <DangerButton
                                    type="button"
                                    onClick={confirmReset}
                                    disabled={isDatabaseReset}
                                    className="w-full justify-center"
                                >
                                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    {isDatabaseReset ? 'Database Telah Direset' : 'Reset Database'}
                                </DangerButton>
                                <p className="mt-1 text-center text-[10px] font-medium text-rose-500/90 dark:text-rose-400">
                                    Hapus semua data (kecuali akun pengguna)
                                </p>
                            </div>

                            <div className="space-y-2 border-t border-slate-100 pt-3 dark:border-white/5">
                                <input
                                    type="file"
                                    ref={fileInputRef}
                                    onChange={handleFileSelect}
                                    className="hidden"
                                    accept=".rsv,.btb,.sql,.zip"
                                />
                                <SecondaryButton
                                    type="button"
                                    onClick={() => fileInputRef.current?.click()}
                                    className="w-full justify-center"
                                >
                                    <svg className="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                    </svg>
                                    Upload File Restore
                                </SecondaryButton>
                                <SecondaryButton
                                    type="button"
                                    onClick={() => setShowLocalFilePicker(true)}
                                    className="w-full justify-center"
                                >
                                    <svg className="mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z" />
                                    </svg>
                                    Pilih File Lokal (Tanpa Upload)
                                </SecondaryButton>
                                <p className="mt-1 text-center text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                    Mendukung berkas .rsv / .btb / .sql / .zip &gt; 2 GB (Chunked Upload / Lokal)
                                </p>
                            </div>
                        </div>
                    </Surface>
                </div>
                )}

                {/* Backup List */}
                <div className="animate-rise">
                    <DataTable
                        title="Riwayat Backup"
                        subtitle="Daftar berkas cadangan yang tersimpan di server."
                        icon={
                            <IconTile tone="sky" size="sm">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M4 6h16M4 12h16M4 18h10" />
                                </svg>
                            </IconTile>
                        }
                        actions={<StatusBadge tone="info" dot={false} className="text-sikas-num">{backupFiles.length}</StatusBadge>}
                        contentClassName="bento-table-wrapper mx-4 mb-4"
                    >
                                <table className="min-w-full">
                            <thead>
                                <tr>
                                    <th className="text-left">Nama File</th>
                                    <th className="text-left">Mode</th>
                                    <th className="text-left">Ukuran</th>
                                    <th className="text-left">Tanggal Dibuat</th>
                                    <th className="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {backupFiles.length > 0 ? (
                                    backupFiles.map((file, idx) => (
                                        <tr key={idx}>
                                            <td className="whitespace-nowrap">
                                                <div className="flex items-center gap-2 font-bold text-slate-900 dark:text-white">
                                                    <svg className="h-5 w-5 shrink-0 text-brand-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                    </svg>
                                                    {file.name}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap">
                                                <StatusBadge
                                                    tone={
                                                        file.mode === 'database_only'
                                                            ? 'success'
                                                            : file.mode === 'light'
                                                              ? 'info'
                                                              : file.mode === 'sql'
                                                                ? 'neutral'
                                                                : 'violet'
                                                    }
                                                    dot={false}
                                                >
                                                    {file.mode === 'database_only'
                                                        ? 'Database'
                                                        : file.mode === 'light'
                                                          ? 'Ringan (Lama)'
                                                          : file.mode === 'sql'
                                                            ? 'SQL'
                                                            : 'Penuh (Lama)'}
                                                </StatusBadge>
                                            </td>
                                            <td className="whitespace-nowrap text-sikas-num font-semibold text-slate-500 dark:text-slate-400">
                                                {file.size}
                                            </td>
                                            <td className="whitespace-nowrap text-slate-500 dark:text-slate-400">
                                                {file.created_at}
                                            </td>
                                            <td className="whitespace-nowrap text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    {effectiveCanWriteBackup && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRestoreExistingFile(file)}
                                                            className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200/70 bg-emerald-50/70 px-2.5 py-1.5 text-[10px] font-extrabold text-emerald-700 shadow-sm transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-emerald-500/15 dark:text-lime-300 dark:hover:bg-emerald-500/25"
                                                            title="Restore langsung dari server"
                                                        >
                                                            <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                                            </svg>
                                                            Restore
                                                        </button>
                                                    )}
                                                    <button
                                                        onClick={() => handleDownload(file.name)}
                                                        className="inline-flex items-center gap-1.5 rounded-xl border border-slate-100 bg-white px-2.5 py-1.5 text-[10px] font-extrabold text-brand-600 shadow-sm transition hover:-translate-y-0.5 hover:bg-slate-50 hover:text-brand-700 dark:border-white/10 dark:bg-white/5 dark:text-brand-300 dark:hover:bg-white/10"
                                                        title="Download"
                                                    >
                                                        <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                                        </svg>
                                                        Download
                                                    </button>
                                                    {effectiveCanWriteBackup && (
                                                        <button
                                                            onClick={() => handleDelete(file.name)}
                                                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-100 bg-white px-2.5 py-1.5 text-[10px] font-extrabold text-rose-600 shadow-sm transition hover:-translate-y-0.5 hover:bg-slate-50 hover:text-rose-700 dark:border-white/10 dark:bg-white/5 dark:text-rose-400 dark:hover:bg-white/10"
                                                            title="Hapus"
                                                        >
                                                            <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                            </svg>
                                                            Hapus
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={5} className="p-0">
                                            <EmptyState
                                                className="border-0 bg-transparent py-9 dark:bg-transparent"
                                                icon={
                                                    <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3-7 3V5z" />
                                                    </svg>
                                                }
                                                title="Belum ada file backup."
                                            />
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </DataTable>
                </div>
                    </>
                ) : null}
                </div>

                {activeTab === 'auto' && autoBackupSetting && (
                    <AutoBackupPanel
                        setting={autoBackupSetting}
                        runs={backupRuns}
                        schedulerCommands={schedulerCommands}
                        windowsSchedulerStatus={windowsSchedulerStatus}
                        defaultBackupDir={defaultBackupDir}
                        storageEstimates={storageEstimates}
                        canWriteBackup={effectiveCanWriteBackup}
                        appTimezone={appTimezone}
                    />
                )}

                {activeTab === 'storage' && (
                    <div className="space-y-6">
                        <ExternalStoragePanel canWriteBackup={effectiveCanWriteBackup} />
                        <StorageMonitorPanel canWriteBackup={effectiveCanWriteBackup} />
                    </div>
                )}
            </div>

            {/* Reset Confirmation Modal */}
            <Modal
                show={effectiveCanWriteBackup && confirmingReset}
                onClose={closeResetModal}
                closeable={!processingReset}
                ariaLabelledBy="reset-modal-title"
            >
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        handleResetDatabase();
                    }}
                    className="relative flex max-h-[92dvh] flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]"
                >
                    <div className="pointer-events-none absolute -right-10 -top-16 h-44 w-44 rounded-full bg-rose-500/15 blur-3xl" />
                    <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                        <div className="flex items-center gap-3">
                            <IconTile tone="rose" size="lg">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <h2 id="reset-modal-title" className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Apakah Anda yakin ingin mereset database?
                                </h2>
                                <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Konfirmasi dengan password.</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeResetModal}
                            disabled={processingReset}
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-50 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="Tutup"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div className="sikas-scroll min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">
                        <p className="text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            PERINGATAN: Tindakan ini akan <strong className="text-rose-600 dark:text-rose-300">MENGHAPUS SEMUA DATA</strong> transaksi, pengaturan, dan master data (kecuali Tabel Users).
                            Data yang dihapus tidak dapat dipulihkan kembali kecuali Anda memiliki backup.
                            Silakan masukkan password Anda untuk konfirmasi.
                        </p>

                        <div className="mt-5">
                            <InputLabel htmlFor="reset_password" value="Password" className="sr-only" />

                            <TextInput
                                id="reset_password"
                                type="password"
                                name="password"
                                isFocused={true}
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                className="mt-1 block w-full sm:w-3/4"
                                placeholder="Password"
                            />

                            <InputError message={passwordError} className="mt-2" />
                        </div>
                    </div>
                    <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                        <SecondaryButton type="button" onClick={closeResetModal} disabled={processingReset} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                            Batal
                        </SecondaryButton>

                        <DangerButton type="submit" disabled={processingReset} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                            {processingReset ? 'Mereset...' : 'Reset Database'}
                        </DangerButton>
                    </div>
                </form>
            </Modal>

            {/* Delete Confirmation Modal */}
            <Modal show={effectiveCanWriteBackup && confirmingDeletion} onClose={closeDeleteModal}>
                <div className="relative overflow-hidden bg-white dark:bg-[#15131F]">
                    <div className="pointer-events-none absolute -right-10 -top-16 h-40 w-40 rounded-full bg-rose-500/10 blur-3xl" />
                    <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                        <div className="flex items-center gap-3">
                            <IconTile tone="rose" size="lg">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <h2 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Konfirmasi Hapus Backup
                                </h2>
                                <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Konfirmasi tindakan</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeDeleteModal}
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="Tutup"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div className="px-4 py-4 sm:px-6 sm:py-5">
                        <p className="text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            Apakah Anda yakin ingin menghapus file backup <strong className="break-all text-slate-800 dark:text-slate-200">{fileToDelete}</strong>?
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>
                    <div className="flex flex-wrap justify-end gap-2 border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                        <SecondaryButton onClick={closeDeleteModal} disabled={processingDelete} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                            Batal
                        </SecondaryButton>

                        <DangerButton onClick={executeDelete} disabled={processingDelete} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                            {processingDelete ? 'Menghapus...' : 'Hapus'}
                        </DangerButton>
                    </div>
                </div>
            </Modal>

            {/* Restore Confirmation Modal */}
            <Modal show={effectiveCanWriteBackup && showRestoreModal} onClose={closeRestoreModal}>
                <div className="relative flex max-h-[92dvh] flex-col overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                    <div className="pointer-events-none absolute -right-10 -top-16 h-40 w-40 rounded-full bg-amber-400/10 blur-3xl" />
                    <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                        <div className="flex items-center gap-3">
                            <IconTile tone="amber" size="lg">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <h2 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Konfirmasi Restore Database &amp; Berkas
                                </h2>
                                <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Pulihkan skema database dan berkas unggahan.</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeRestoreModal}
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="Tutup"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div className="sikas-scroll min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">
                        <div className="mb-4 rounded-2xl border-l-4 border-amber-400 bg-pastel-amber/70 p-4 dark:bg-amber-400/10">
                            <div className="flex items-start gap-3">
                                <div className="shrink-0 text-amber-500">
                                    <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </div>
                                <div>
                                    <p className="text-[11px] font-medium leading-relaxed text-amber-800 dark:text-amber-200">
                                        PERINGATAN: Proses ini akan <strong>MENIMPA</strong> skema dan seluruh data database saat ini dari file backup yang dipilih.
                                        Pastikan Anda telah membuat backup terbaru sebelum melanjutkan.
                                    </p>
                                    <p className="mt-1 text-[10px] font-medium text-amber-700 dark:text-amber-300">
                                        *Pengaturan jalur <strong>Folder Penyimpanan Eksternal</strong> di komputer ini tidak akan tertimpa. Arsip lama (.rsv dengan berkas fisik &amp; .sql polos) tetap didukung otomatis.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {restoreSource && (
                            <div className="mb-4 rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Berkas sumber restore:</p>
                                    <span className="rounded-full bg-brand-50 px-2 py-0.5 text-[9.5px] font-extrabold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                        {restoreSource.kind === 'upload'
                                            ? 'Upload Bertahap (Chunked)'
                                            : restoreSource.kind === 'existing'
                                              ? 'Riwayat Server'
                                              : 'File Lokal Langsung (0 Upload)'}
                                    </span>
                                </div>
                                <p className="mt-0.5 break-all text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    {restoreSource.kind === 'upload'
                                        ? restoreSource.file.name
                                        : restoreSource.kind === 'existing'
                                          ? restoreSource.fileName
                                          : restoreSource.name}
                                </p>
                                <p className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                    Ukuran:{' '}
                                    {restoreSource.kind === 'upload'
                                        ? formatClientFileSize(restoreSource.file.size)
                                        : restoreSource.sizeText}
                                </p>
                            </div>
                        )}

                        {/* Progress Bar & Status */}
                        {restoreStatus !== 'idle' && (
                            <div className="mb-4 space-y-3 rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                                <div className="flex items-center justify-between text-[11px]">
                                    <div className="flex items-center font-medium">
                                        {restoreStatus === 'processing' || restoreStatus === 'uploading' ? (
                                            <svg className="animate-spin -ml-0.5 mr-2.5 h-4 w-4 text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                                                <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                        ) : restoreStatus === 'completed' ? (
                                            <svg className="w-5 h-5 text-mint mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                        ) : (
                                            <svg className="w-5 h-5 text-rose-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                        )}
                                        <span className={
                                            restoreStatus === 'error'
                                                ? 'text-rose-600 dark:text-rose-300 font-extrabold'
                                                : restoreStatus === 'completed'
                                                    ? 'text-mint font-extrabold'
                                                    : 'text-brand-600 dark:text-brand-300 font-bold'
                                        }>
                                            {restoreMessage || (restoreStatus === 'uploading' ? 'Mengunggah berkas...' : 'Memproses di server...')}
                                        </span>
                                    </div>
                                    <span className="ml-2 text-sikas-num font-extrabold text-slate-700 dark:text-slate-300">
                                        {restoreProgress}%
                                    </span>
                                </div>

                                <div className="h-3 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                    <div
                                        className={`h-3 rounded-full transition-all duration-200 ease-out ${
                                            restoreStatus === 'error'
                                                ? 'bg-rose-500'
                                                : restoreStatus === 'completed'
                                                    ? 'bg-mint'
                                                    : 'bg-brand-500'
                                        }`}
                                        style={{ width: `${restoreProgress}%` }}
                                    ></div>
                                </div>

                                {restoreError && (
                                    <div className="rounded-xl border border-rose-200 bg-pastel-rose/70 p-3 text-[10.5px] font-medium text-rose-600 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                                        <strong>Kendala:</strong> {restoreError}
                                    </div>
                                )}

                                {restoreStatus === 'completed' && (
                                    <p className="text-center text-[10px] font-semibold text-mint">
                                        Sistem sedang memuat ulang halaman secara otomatis...
                                    </p>
                                )}

                                {(restoreStatus === 'uploading' || restoreStatus === 'processing') && (
                                    <p className="text-center text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                        Proses restore sedang berjalan, mohon jangan menutup jendela ini...
                                    </p>
                                )}
                            </div>
                        )}
                    </div>

                    <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                        {restoreStatus === 'error' ? (
                            <SecondaryButton onClick={closeRestoreModal} className="min-h-[44px] w-full justify-center sm:w-auto">
                                Tutup
                            </SecondaryButton>
                        ) : (
                            <>
                                <SecondaryButton onClick={closeRestoreModal} disabled={restoreStatus === 'uploading' || restoreStatus === 'processing'} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                                    Batal
                                </SecondaryButton>

                                <PrimaryButton disabled={restoreStatus !== 'idle'} onClick={executeRestore} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                                    {restoreStatus === 'idle' ? 'Mulai Restore' : 'Sedang Memproses...'}
                                </PrimaryButton>
                            </>
                        )}
                    </div>
                </div>
            </Modal>

            {/* NPSN Modal (Secret Alt+9) */}
            <Modal
                show={effectiveCanWriteBackup && showNpsnModal}
                onClose={closeNpsnModal}
                closeable={!processingNpsn}
                ariaLabelledBy="npsn-modal-title"
            >
                <div className="relative overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                    <div className="pointer-events-none absolute -right-10 -top-16 h-40 w-40 rounded-full bg-brand-500/10 blur-3xl" />
                    <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                        <div className="flex items-center gap-3">
                            <IconTile tone="violet" size="lg">
                                <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0">
                                <h2 id="npsn-modal-title" className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    Edit APP_NPSN_CODE
                                </h2>
                                <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                    {isDatabaseReset
                                        ? 'Masukkan kode NPSN baru yang terdaftar dalam lisensi aplikasi.'
                                        : 'Anda harus melakukan Reset Database terlebih dahulu sebelum dapat mengubah NPSN.'}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeNpsnModal}
                            disabled={processingNpsn}
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-50 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="Tutup"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div className="sikas-scroll min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">
                        {!isDatabaseReset && (
                            <div className="mb-4 flex items-start gap-2.5 rounded-2xl border border-amber-200/70 bg-pastel-amber p-3.5 text-[11px] font-semibold text-amber-800 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-200">
                                <svg className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                </svg>
                                <span>
                                    Silakan jalankan <strong>Reset Database</strong> pada kartu <strong>Tindakan Lain</strong> terlebih dahulu untuk membuka form perubahan NPSN.
                                </span>
                            </div>
                        )}

                        <form onSubmit={submitNpsn}>
                            <InputLabel htmlFor="npsn_code" value="NPSN Code" />
                            <TextInput
                                id="npsn_code"
                                type="text"
                                name="npsn_code"
                                value={npsnData.npsn_code}
                                onChange={(e) => setNpsnData('npsn_code', e.target.value)}
                                className="mt-1 block w-full"
                                disabled={!isDatabaseReset || processingNpsn}
                                isFocused={isDatabaseReset}
                            />
                            <InputError message={npsnErrors.npsn_code} className="mt-2" />

                            <div className="mt-5 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4 pb-safe dark:border-white/5">
                                <SecondaryButton onClick={closeNpsnModal} type="button" disabled={processingNpsn} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                                    Batal
                                </SecondaryButton>
                                <PrimaryButton disabled={processingNpsn || !isDatabaseReset} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                                    {processingNpsn ? 'Menyimpan...' : 'Simpan NPSN'}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </Modal>

            <LocalBackupFilePickerModal
                show={effectiveCanWriteBackup && showLocalFilePicker}
                onClose={() => setShowLocalFilePicker(false)}
                onSelect={handleSelectLocalBackupFile}
            />
        </AuthenticatedLayout>
    );
}
