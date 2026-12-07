import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList } from '@/Components/Mobile/MobileCardList';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PillTabs from '@/Components/ui/PillTabs';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { motion } from 'framer-motion';
import {
    AlertTriangle,
    ChevronRight,
    Database,
    Download,
    FileArchive,
    HardDrive,
    Plus,
    Sparkles,
    Trash2,
    UploadCloud,
} from 'lucide-react';
import type { StorageEstimates } from '@/Pages/Backup/Partials/AutoBackupPanel';
import React, { useState } from 'react';

export interface MobileBackupFileItem {
    name: string;
    size: string;
    mode?: 'database_only' | 'light' | 'full' | 'sql';
    created_at: string;
    path: string;
}

interface MobileBackupViewProps {
    activeTab: 'manual' | 'auto' | 'storage';
    onChangeTab: (tab: 'manual' | 'auto' | 'storage') => void;
    autoBackupEnabled: boolean;
    backupFiles: MobileBackupFileItem[];
    stats: {
        totalRecords: number;
        dbSize: string;
        totalBackupSize: string;
        lastBackupDate: string;
    };
    storageEstimates?: StorageEstimates | null;
    backupName: string;
    onBackupNameChange: (val: string) => void;
    backupError?: string;
    processingBackup: boolean;
    onCreateBackup: (e: React.FormEvent) => void;
    isDatabaseReset: boolean;
    onConfirmReset: () => void;
    onTriggerRestore: () => void;
    onRestoreExistingFile?: (file: MobileBackupFileItem) => void;
    onDownloadFile: (fileName: string) => void;
    onDeleteFile: (fileName: string) => void;
    canWrite?: boolean;
    flashAlerts?: React.ReactNode;
}

/**
 * Tampilan Mobile (< md) halaman Backup & Restore Database bergaya Neo-Bento Dark Emerald:
 * - Segmented 2-Tab Switcher: Backup Manual | Auto-Backup & Cloud
 * - Hero Dark Emerald dengan ukuran DB, total file, total record, dan tanggal backup terakhir
 * - Form Buat Backup inline + 2 Quick Action Tiles (Restore .rsv & Reset Database)
 * - Daftar file backup tap-untuk-BottomSheet (Download & Hapus)
 */
export default function MobileBackupView({
    activeTab,
    onChangeTab,
    autoBackupEnabled,
    backupFiles,
    stats,
    storageEstimates = null,
    backupName,
    onBackupNameChange,
    backupError,
    processingBackup,
    onCreateBackup,
    isDatabaseReset,
    onConfirmReset,
    onTriggerRestore,
    onRestoreExistingFile,
    onDownloadFile,
    onDeleteFile,
    canWrite = true,
    flashAlerts,
}: MobileBackupViewProps) {
    const [selectedFile, setSelectedFile] = useState<MobileBackupFileItem | null>(null);

    const sheetActions: MobileSheetAction[] = selectedFile
        ? [
              ...(onRestoreExistingFile
                  ? [
                        {
                            id: 'restore',
                            label: 'Restore Cadangan Ini',
                            icon: <UploadCloud className="h-4 w-4" />,
                            tone: 'primary' as const,
                            onClick: () => {
                                const file = selectedFile;
                                setSelectedFile(null);
                                onRestoreExistingFile(file);
                            },
                        },
                    ]
                  : []),
              {
                  id: 'download',
                  label: 'Unduh File Cadangan (.rsv)',
                  icon: <Download className="h-4 w-4" />,
                  tone: 'primary',
                  onClick: () => {
                      const name = selectedFile.name;
                      setSelectedFile(null);
                      onDownloadFile(name);
                  },
              },
              ...(canWrite
                  ? [
                        {
                            id: 'delete',
                            label: 'Hapus File Backup',
                            icon: <Trash2 className="h-4 w-4" />,
                            tone: 'danger' as const,
                            onClick: () => {
                                const name = selectedFile.name;
                                setSelectedFile(null);
                                onDeleteFile(name);
                            },
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <div className="space-y-3.5 pb-2 md:hidden">
            {/* Segmented Mode Switcher */}
            <PillTabs
                ariaLabel="Mode Manajemen Backup"
                variant="segmented"
                fullWidth
                value={activeTab}
                onChange={(key) => onChangeTab(key as 'manual' | 'auto' | 'storage')}
                items={[
                    { key: 'manual', label: 'Backup' },
                    {
                        key: 'auto',
                        label: (
                            <span className="inline-flex items-center gap-1">
                                <span>Auto</span>
                                {autoBackupEnabled && (
                                    <span className="rounded-full bg-emerald-500/20 px-1.5 py-0.5 text-[9px] font-extrabold text-emerald-700 dark:text-lime-300">
                                        On
                                    </span>
                                )}
                            </span>
                        ),
                    },
                    { key: 'storage', label: 'Storage' },
                ]}
            />

            {flashAlerts}

            {activeTab === 'manual' && (
                <div className="space-y-3.5">
                    {/* Neo-Bento Dark Emerald Hero Card */}
                    <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)] sm:p-5">
                        <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                        <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                        <div className="relative flex items-start justify-between gap-2.5">
                            <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm">
                                <Sparkles className="h-3 w-3" />
                                <span>Keamanan Database</span>
                            </div>

                            <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-white/20 bg-black/20 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-lime-200 text-sikas-num">
                                {backupFiles.length} File ({stats.totalBackupSize})
                            </span>
                        </div>

                        <div className="relative mt-3 flex items-baseline gap-2">
                            <span className="font-mono text-2xl font-extrabold tracking-tight text-sikas-num">
                                {stats.dbSize}
                            </span>
                            <span className="text-[11.5px] font-bold text-emerald-100/85">
                                Ukuran PostgreSQL
                            </span>
                        </div>

                        {/* 2 Glass Micro-Tiles */}
                        <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                                    Total Record
                                </p>
                                <p className="mt-1 truncate font-mono text-[14px] font-extrabold text-white text-sikas-num">
                                    {stats.totalRecords.toLocaleString()}
                                </p>
                                <p className="mt-0.5 text-[10px] font-medium text-emerald-100/70">
                                    Baris data tersimpan
                                </p>
                            </div>
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                                    Backup Terakhir
                                </p>
                                <p className="mt-1 truncate text-[12px] font-extrabold text-white">
                                    {stats.lastBackupDate !== '-' ? stats.lastBackupDate : 'Belum ada'}
                                </p>
                                <p className="mt-0.5 text-[10px] font-medium text-emerald-100/70">
                                    Cadangan terbaru
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Inline Form Buat Backup Baru */}
                    {canWrite && (
                        <>
                            <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2.5">
                                        <IconTile tone="violet" size="sm">
                                            <HardDrive className="h-4 w-4" />
                                        </IconTile>
                                        <div>
                                            <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                Buat Backup Baru (.rsv)
                                            </h2>
                                            <p className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                                Mode Database Saja (ringan &amp; cepat)
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <form onSubmit={onCreateBackup} className="space-y-2.5">
                                    <div>
                                        <InputLabel htmlFor="mobile_backup_name" value="Nama Backup (Opsional)" />
                                        <TextInput
                                            id="mobile_backup_name"
                                            type="text"
                                            className="mt-1 block w-full"
                                            placeholder="backup_harian"
                                            value={backupName}
                                            onChange={(e) => onBackupNameChange(e.target.value)}
                                        />
                                        <InputError message={backupError} className="mt-1.5" />
                                    </div>
                                    <PrimaryButton
                                        type="submit"
                                        disabled={processingBackup}
                                        className="min-h-[44px] w-full justify-center"
                                    >
                                        <Plus className="mr-1.5 h-4 w-4" />
                                        {processingBackup ? 'Memproses Backup...' : 'Buat Backup Sekarang'}
                                    </PrimaryButton>
                                </form>
                            </div>

                            {/* 2 Neo-Bento Quick Action Tiles: Restore & Reset */}
                            <div className="grid grid-cols-2 gap-2.5">
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onTriggerRestore}
                                    className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-slate-200/85 bg-white p-3 text-left shadow-sm dark:border-white/10 dark:bg-[#191627]"
                                >
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pastel-sky text-sky-700 dark:bg-sky/15 dark:text-sky-300">
                                        <UploadCloud className="h-4 w-4" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                            Restore DB
                                        </p>
                                        <p className="truncate text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                            Upload .rsv (&gt; 2 GB)
                                        </p>
                                    </div>
                                </motion.button>

                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    disabled={isDatabaseReset}
                                    onClick={onConfirmReset}
                                    className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-rose-200/80 bg-rose-50/70 p-3 text-left shadow-sm disabled:opacity-50 dark:border-rose-400/20 dark:bg-rose-500/10"
                                >
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-500 text-white shadow-sm">
                                        <AlertTriangle className="h-4 w-4" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-[12px] font-extrabold text-rose-800 dark:text-rose-200">
                                            {isDatabaseReset ? 'Sudah Direset' : 'Reset DB'}
                                        </p>
                                        <p className="truncate text-[10px] font-semibold text-rose-600/85 dark:text-rose-300/80">
                                            Bersihkan data
                                        </p>
                                    </div>
                                </motion.button>
                            </div>
                        </>
                    )}

                    {/* Section Header Riwayat Backup */}
                    <div className="flex items-center justify-between px-1">
                        <div>
                            <h3 className="text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Riwayat File Backup
                            </h3>
                            <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                {canWrite ? 'Ketuk file untuk mengunduh atau menghapus' : 'Ketuk file untuk mengunduh cadangan'}
                            </p>
                        </div>
                        <span className="rounded-full bg-emerald-50 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                            {backupFiles.length} File
                        </span>
                    </div>

                    {/* Backup File Cards */}
                    {backupFiles.length === 0 ? (
                        <div className="rounded-[24px] border border-slate-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                            <EmptyState
                                icon={<Database className="h-7 w-7" />}
                                title="Belum ada file backup"
                                description="Buat cadangan pertama Anda melalui form di atas."
                            />
                        </div>
                    ) : (
                        <MobileCardList>
                            {backupFiles.map((file, idx) => (
                                <motion.button
                                    key={`${file.name}-${idx}`}
                                    type="button"
                                    whileTap={TAP_CARD}
                                    onClick={() => setSelectedFile(file)}
                                    className="flex w-full items-center gap-3 rounded-[22px] border border-slate-200/85 bg-white p-3.5 text-left shadow-[0_6px_20px_-10px_rgba(15,23,42,0.12)] transition dark:border-white/10 dark:bg-[#191627]"
                                >
                                    <IconTile tone="sky" size="lg">
                                        <FileArchive className="h-4 w-4" />
                                    </IconTile>

                                    <div className="min-w-0 flex-1">
                                        <h4 className="truncate font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                            {file.name}
                                        </h4>
                                        <div className="mt-1 flex flex-wrap items-center gap-2 text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                            <span className="rounded-md bg-emerald-50 px-1.5 py-0.5 font-mono font-extrabold text-emerald-700 text-sikas-num dark:bg-emerald-500/15 dark:text-emerald-300">
                                                {file.size}
                                            </span>
                                            <span
                                                className={`rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold ${
                                                    file.mode === 'database_only'
                                                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                                        : file.mode === 'light'
                                                          ? 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300'
                                                          : file.mode === 'sql'
                                                            ? 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                                            : 'bg-violet-50 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300'
                                                }`}
                                            >
                                                {file.mode === 'database_only'
                                                    ? 'Database'
                                                    : file.mode === 'light'
                                                      ? 'Ringan'
                                                      : file.mode === 'sql'
                                                        ? 'SQL'
                                                        : 'Penuh'}
                                            </span>
                                            <span className="truncate">{file.created_at}</span>
                                        </div>
                                    </div>

                                    <ChevronRight className="h-4 w-4 shrink-0 text-slate-400" />
                                </motion.button>
                            ))}
                        </MobileCardList>
                    )}

                    {/* Action Sheet per File */}
                    <MobileActionSheet
                        open={Boolean(selectedFile)}
                        onClose={() => setSelectedFile(null)}
                        title={selectedFile?.name || 'Detail Backup'}
                        subtitle="Berkas cadangan database & aset"
                        heroBadge={selectedFile?.size}
                        details={
                            selectedFile
                                ? [
                                      { label: 'Nama Berkas', value: selectedFile.name, fullWidth: true },
                                      { label: 'Ukuran File', value: selectedFile.size },
                                      { label: 'Tanggal Dibuat', value: selectedFile.created_at },
                                  ]
                                : undefined
                        }
                        actions={sheetActions}
                    />
                </div>
            )}
        </div>
    );
}
