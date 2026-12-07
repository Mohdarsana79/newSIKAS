import IconTile from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import type { BackupSummary, UpdateInfo } from '@/Pages/SystemUpdate/Index';
import { TAP_BUTTON } from '@/lib/mobileMotion';
import { motion } from 'framer-motion';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileCode2,
    RefreshCw,
    ShieldCheck,
    Sparkles,
    UploadCloud,
    Zap,
} from 'lucide-react';
import { useState } from 'react';

interface MobileSystemUpdateViewProps {
    info: UpdateInfo;
    backupSummary: BackupSummary;
    isChecking: boolean;
    isBusy: boolean;
    checkFeedback: { type: 'success' | 'info' | 'error'; text: string } | null;
    onCheckUpdate: () => void;
    onOpenOnlineUpdate: () => void;
    onTriggerManualFile: () => void;
    canWrite?: boolean;
}

/**
 * Tampilan Mobile (< md) halaman Update Sistem bergaya Neo-Bento Dark Emerald:
 * - Hero Dark Emerald menampilkan versi terpasang vs versi rilis terbaru + arsip backup
 * - Tombol inline Cek Pembaharuan / Perbarui Sekarang (min 44px)
 * - Segmented Tabs: Rilis & Changelog | Manual (.exe) & Keamanan
 */
export default function MobileSystemUpdateView({
    info,
    backupSummary,
    isChecking,
    isBusy,
    checkFeedback,
    onCheckUpdate,
    onOpenOnlineUpdate,
    onTriggerManualFile,
    canWrite = true,
}: MobileSystemUpdateViewProps) {
    const [activeTab, setActiveTab] = useState<'release' | 'manual'>('release');

    return (
        <div className="space-y-3.5 pb-2 md:hidden">
            {/* Neo-Bento Dark Emerald Hero Card */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)]">
                <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                <div className="relative flex items-start justify-between gap-2">
                    <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-sm">
                        <Sparkles className="h-3 w-3" />
                        <span>Inno Setup x64</span>
                    </div>

                    <span
                        className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10.5px] font-extrabold ${
                            info.has_update
                                ? 'border-amber-300/40 bg-amber-400/20 text-amber-100'
                                : 'border-white/20 bg-black/20 text-lime-200'
                        }`}
                    >
                        <span
                            className={`h-1.5 w-1.5 rounded-full ${
                                info.has_update ? 'bg-amber-300 animate-pulse' : 'bg-lime-300'
                            }`}
                        />
                        {info.has_update ? `Tersedia v${info.latest_version}` : 'Versi Terbaru'}
                    </span>
                </div>

                <div className="relative mt-3 flex items-baseline gap-2">
                    <span className="sikas-num font-mono text-2xl font-extrabold tracking-tight">
                        v{info.current_version}
                    </span>
                    <span className="text-[11.5px] font-bold text-emerald-100/85">
                        Versi Terpasang
                    </span>
                </div>

                {/* 2 Glass Micro-Tiles */}
                <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                            Rilis GitHub
                        </p>
                        <p className="sikas-num mt-1 truncate font-mono text-[14px] font-extrabold text-white">
                            v{info.latest_version}
                        </p>
                        <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                            Cek: {info.checked_at || 'Belum pernah'}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-emerald-100/80">
                            Pra-Update
                        </p>
                        <p className="sikas-num mt-1 truncate text-[13px] font-extrabold text-white">
                            {backupSummary.count} Arsip .rsv
                        </p>
                        <p className="mt-0.5 truncate text-[10px] font-medium text-emerald-100/70">
                            {backupSummary.latest_date !== '-' ? backupSummary.latest_date : 'Auto-Backup Aktif'}
                        </p>
                    </div>
                </div>

                {/* Inline Primary Hero Actions */}
                {canWrite && (
                    <div className="relative mt-3.5 flex flex-col gap-2 sm:flex-row">
                        {info.has_update && info.asset && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenOnlineUpdate}
                                disabled={isBusy}
                                className="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl bg-lime-400 px-4 py-2.5 text-[12px] font-extrabold text-slate-950 shadow-sm transition hover:bg-lime-300 disabled:opacity-50"
                            >
                                <Download className="h-4 w-4" />
                                <span>Perbarui ke v{info.latest_version}</span>
                            </motion.button>
                        )}

                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onCheckUpdate}
                            disabled={isChecking || isBusy}
                            className="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl border border-white/25 bg-white/15 px-4 py-2.5 text-[12px] font-extrabold text-white backdrop-blur-sm transition hover:bg-white/20 disabled:opacity-50"
                        >
                            <RefreshCw className={`h-4 w-4 ${isChecking ? 'animate-spin' : ''}`} />
                            <span>{isChecking ? 'Memeriksa...' : 'Cek Pembaharuan Sekarang'}</span>
                        </motion.button>
                    </div>
                )}
            </div>

            {/* Banner Feedback Hasil Pengecekan */}
            {checkFeedback && (
                <div
                    className={`flex items-start gap-2.5 rounded-[22px] border px-4 py-3 text-[11.5px] font-semibold ${
                        checkFeedback.type === 'success'
                            ? 'border-emerald-200 bg-emerald-50/90 text-emerald-800 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-200'
                            : checkFeedback.type === 'error'
                              ? 'border-rose-200 bg-rose-50/90 text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-200'
                              : 'border-brand-200 bg-pastel-lavender/75 text-brand-800 dark:border-brand-400/25 dark:bg-brand-500/10 dark:text-brand-200'
                    }`}
                    role="alert"
                >
                    {checkFeedback.type === 'error' ? (
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                    ) : (
                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                    )}
                    <span className="leading-relaxed">{checkFeedback.text}</span>
                </div>
            )}

            {/* Segmented Mode Switcher */}
            <PillTabs
                ariaLabel="Navigasi Update Sistem"
                variant="segmented"
                fullWidth
                value={activeTab}
                onChange={(key) => setActiveTab(key as 'release' | 'manual')}
                items={[
                    { key: 'release', label: 'Rilis & Changelog' },
                    { key: 'manual', label: 'Manual (.exe) & Keamanan' },
                ]}
            />

            {activeTab === 'release' && (
                <div className="space-y-3.5">
                    {info.has_update ? (
                        <div className="rounded-[24px] border border-amber-300/70 bg-amber-50/75 p-4 shadow-sm dark:border-amber-400/25 dark:bg-amber-500/10">
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex items-center gap-2.5">
                                    <IconTile tone="amber" size="sm">
                                        <Zap className="h-4 w-4" />
                                    </IconTile>
                                    <div>
                                        <span className="text-[10px] font-extrabold uppercase tracking-[0.12em] text-amber-700 dark:text-amber-300">
                                            Rilis Baru Tersedia
                                        </span>
                                        <h2 className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                            {info.release_name || `newSIKAS v${info.latest_version}`}
                                        </h2>
                                    </div>
                                </div>
                                <StatusBadge tone="warning" dot>
                                    v{info.latest_version}
                                </StatusBadge>
                            </div>

                            <p className="mt-2.5 text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                Diterbitkan: <strong>{info.published_at}</strong> · Ukuran:{' '}
                                <strong className="sikas-num">{info.asset ? info.asset.size_formatted : '-'}</strong>
                            </p>

                            {canWrite && (
                                <PrimaryButton
                                    onClick={onOpenOnlineUpdate}
                                    disabled={!info.asset || isBusy}
                                    className="mt-3 min-h-[44px] w-full justify-center"
                                >
                                    <Download className="mr-2 h-4 w-4" />
                                    Perbarui Aplikasi Sekarang
                                </PrimaryButton>
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-col items-center justify-center rounded-[24px] border border-slate-200/80 bg-white p-5 text-center shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                            <IconTile tone="mint" size="lg">
                                <CheckCircle2 className="h-6 w-6" />
                            </IconTile>
                            <h2 className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                Aplikasi Sudah Versi Terbaru (v{info.current_version})
                            </h2>
                            <p className="mt-1 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Seluruh fitur, skema database, dan modul keamanan pada server ini sudah berada pada rilis paling mutakhir.
                            </p>
                        </div>
                    )}

                    {(info.has_update || info.changelog) && (
                        <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                            <div className="mb-2.5 flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <IconTile tone="sky" size="sm">
                                        <FileCode2 className="h-4 w-4" />
                                    </IconTile>
                                    <h3 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                        Catatan Perubahan (v{info.latest_version})
                                    </h3>
                                </div>
                            </div>
                            <div className="sikas-scroll max-h-72 overflow-y-auto rounded-2xl border border-slate-100 bg-slate-50/80 p-3.5 text-[11.5px] leading-relaxed text-slate-700 whitespace-pre-line dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300">
                                {info.changelog || 'Tidak ada rincian catatan perubahan pada rilis ini.'}
                            </div>
                        </div>
                    )}
                </div>
            )}

            {activeTab === 'manual' && (
                <div className="space-y-3.5">
                    {/* Kartu Upload File .exe */}
                    {canWrite && (
                    <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                        <div className="mb-3 flex items-start justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <IconTile tone="violet" size="sm">
                                    <UploadCloud className="h-4 w-4" />
                                </IconTile>
                                <div>
                                    <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Pembaharuan Manual (.exe)
                                    </h2>
                                    <p className="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                        Gunakan saat internet lambat / mode offline
                                    </p>
                                </div>
                            </div>
                            <StatusBadge tone="violet" dot={false}>
                                Offline
                            </StatusBadge>
                        </div>

                        <div className="rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 p-4 text-center dark:border-white/10 dark:bg-white/[0.02]">
                            <p className="text-[11.5px] font-bold leading-relaxed text-slate-700 dark:text-slate-200">
                                Pilih berkas <code className="rounded bg-slate-200/70 px-1.5 py-0.5 text-[10.5px] font-extrabold text-brand-600 dark:bg-white/10 dark:text-brand-300">newSIKAS_Installer_*.exe</code> atau <code className="rounded bg-slate-200/70 px-1.5 py-0.5 text-[10.5px] font-extrabold text-brand-600 dark:bg-white/10 dark:text-brand-300">newSIKAS_Patch_*.exe</code>
                            </p>
                            <p className="mt-1 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                Sistem tetap membuat Auto-Backup database otomatis sebelum menjalankan installer.
                            </p>
                            <SecondaryButton
                                onClick={onTriggerManualFile}
                                disabled={isBusy}
                                className="mt-3 min-h-[44px] w-full justify-center"
                            >
                                <UploadCloud className="mr-2 h-4 w-4" />
                                Pilih &amp; Pasang File Update (.exe)
                            </SecondaryButton>
                        </div>
                    </div>
                    )}

                    {/* Kartu Standar Keamanan */}
                    <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                        <div className="mb-3 flex items-center gap-2.5">
                            <IconTile tone="mint" size="sm">
                                <ShieldCheck className="h-4 w-4" />
                            </IconTile>
                            <div>
                                <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                    Standar Keamanan Update
                                </h2>
                                <p className="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Perlindungan data anggaran &amp; BKU sekolah
                                </p>
                            </div>
                        </div>

                        <ul className="space-y-2.5 text-[11.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                            <li className="flex items-start gap-2.5">
                                <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-pastel-mint text-mint dark:bg-mint/20">
                                    ✓
                                </span>
                                <span>
                                    <strong>Database Sekolah 100% Aman:</strong> Database dikunci agar tidak pernah tertimpa oleh installer baru.
                                </span>
                            </li>
                            <li className="flex items-start gap-2.5">
                                <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-pastel-mint text-mint dark:bg-mint/20">
                                    ✓
                                </span>
                                <span>
                                    <strong>Wajib Auto-Backup (.rsv):</strong> Sistem otomatis menyimpan cadangan penuh ke menu <em>Backup Database</em> tepat sebelum update dimulai.
                                </span>
                            </li>
                            <li className="flex items-start gap-2.5">
                                <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-pastel-mint text-mint dark:bg-mint/20">
                                    ✓
                                </span>
                                <span>
                                    <strong>Lisensi NPSN Tetap Tersimpan:</strong> Konfigurasi lisensi sekolah tetap dipertahankan tanpa aktivasi ulang.
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            )}
        </div>
    );
}
