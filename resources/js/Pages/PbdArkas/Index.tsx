import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import PageHeader from '@/Components/ui/PageHeader';
import { PillTabs } from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import usePermission from '@/Hooks/usePermission';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CalendarRange,
    CheckCircle2,
    ClipboardList,
    FileSpreadsheet,
    Lock,
    Plus,
    Upload,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import ArkasTab from './Partials/ArkasTab';
import LaporanPbdTab from './Partials/LaporanPbdTab';
import PengesahanExportTab from './Partials/PengesahanExportTab';
import RaporAnalysisTab from './Partials/RaporAnalysisTab';
import RkjpTab from './Partials/RkjpTab';
import UploadRaporModal from './Partials/UploadRaporModal';
import type { AiLlmSummary } from '@/types';
import type { KodeKegiatanOption, PbdPlan, PbdReportPairingSummary } from './types';

interface PbdArkasPageProps {
    plans: PbdPlan[];
    activePlan: PbdPlan | null;
    reportPairingSummary?: PbdReportPairingSummary | null;
    satuanOptions: string[];
    kodeKegiatanOptions: KodeKegiatanOption[];
    latestPagu: number;
    hasApiKey: boolean;
    aiSummary?: AiLlmSummary;
}

export default function PbdArkasIndex({
    plans,
    activePlan,
    reportPairingSummary = null,
    satuanOptions,
    kodeKegiatanOptions,
    latestPagu,
    hasApiKey,
    aiSummary,
}: PbdArkasPageProps) {
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('pbd_arkas');
    const flash = (usePage().props as any)?.flash as { success?: string; error?: string } | undefined;

    const [activeTab, setActiveTab] = useState<'rapor' | 'rkjp' | 'arkas' | 'laporan' | 'pengesahan'>('rapor');
    const [uploadModalMode, setUploadModalMode] = useState<'create' | 'reupload' | null>(null);
    const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

    useEffect(() => {
        if (flash?.success) {
            setToast({ type: 'success', text: flash.success });
        } else if (flash?.error) {
            setToast({ type: 'error', text: flash.error });
        }
    }, [flash?.success, flash?.error]);

    const handleSelectPlan = (planId: string) => {
        router.get(route('pbd-arkas.index'), { plan_id: planId }, { preserveState: true, preserveScroll: true });
    };

    const renderTabBadge = (tabKey: typeof activeTab, count: number) => (
        <span
            className={`sikas-num rounded-full px-1.5 py-0.5 text-[10px] font-extrabold leading-none ${
                activeTab === tabKey
                    ? 'bg-white/20 text-white dark:bg-slate-900/15 dark:text-slate-900'
                    : 'bg-slate-200/80 text-slate-600 dark:bg-white/10 dark:text-slate-300'
            }`}
        >
            {count}
        </span>
    );

    return (
        <AuthenticatedLayout>
            <Head title="PBD ARKAS — Rapor Pendidikan, RKJP & Rancangan ARKAS" />

            <div className="space-y-4 sm:space-y-5">
                <PageHeader
                    title="PBD ARKAS"
                    subtitle="Perencanaan Berbasis Data: analisis Excel Rapor Pendidikan, penyusunan RKJP/RKT, dan Lembar Kerja Rancangan ARKAS."
                    breadcrumb={[
                        { label: 'Beranda', href: route('dashboard') },
                        { label: 'PBD ARKAS' },
                    ]}
                    icon={
                        <IconTile tone="violet" size="md">
                            <ClipboardList />
                        </IconTile>
                    }
                    badge={
                        activePlan ? (
                            <StatusBadge tone={activePlan.status === 'final' ? 'success' : 'warning'} dot>
                                {activePlan.status === 'final' ? 'Final (Terkunci)' : 'Draft'}
                            </StatusBadge>
                        ) : undefined
                    }
                    actions={
                        canWrite && (
                            <div className="flex flex-wrap items-center gap-2">
                                {activePlan && activePlan.status !== 'final' && (
                                    <SecondaryButton type="button" onClick={() => setUploadModalMode('reupload')}>
                                        <Upload className="mr-1.5 h-3.5 w-3.5" />
                                        Unggah Ulang Rapor
                                    </SecondaryButton>
                                )}
                                <PrimaryButton type="button" onClick={() => setUploadModalMode('create')}>
                                    <Plus className="mr-1.5 h-4 w-4" />
                                    Sesi / Upload Rapor Baru
                                </PrimaryButton>
                            </div>
                        )
                    }
                />

                {toast && (
                    <div
                        className={`sikas-card flex items-center justify-between gap-3 px-4 py-3 text-[12px] font-bold ${
                            toast.type === 'success'
                                ? 'border-mint/30 bg-pastel-mint/70 text-emerald-900 dark:border-mint/25 dark:bg-mint/10 dark:text-emerald-200'
                                : 'border-rose-300/60 bg-pastel-rose/75 text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-200'
                        }`}
                    >
                        <div className="flex min-w-0 items-center gap-2.5">
                            <IconTile tone={toast.type === 'success' ? 'mint' : 'rose'} size="sm">
                                {toast.type === 'success' ? <CheckCircle2 /> : <AlertCircle />}
                            </IconTile>
                            <span className="leading-snug">{toast.text}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            aria-label="Tutup notifikasi"
                            className="sikas-icon-btn h-7 w-7 shrink-0"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>
                )}

                {!activePlan ? (
                    <Surface className="p-8">
                        <EmptyState
                            icon={<FileSpreadsheet className="h-8 w-8" />}
                            title="Belum Ada Perencanaan PBD ARKAS"
                            description="Mulai dengan mengunggah file Excel Rapor Pendidikan (misal Tahun 2026) untuk menyusun RKJP/RKT dan Lembar Kerja Rancangan ARKAS Tahun berikutnya (2027), atau buat sesi kosong untuk input manual."
                            action={
                                canWrite ? (
                                    <PrimaryButton type="button" onClick={() => setUploadModalMode('create')}>
                                        <Upload className="mr-1.5 h-4 w-4" />
                                        Unggah Rapor Pendidikan / Buat Sesi
                                    </PrimaryButton>
                                ) : undefined
                            }
                        />
                    </Surface>
                ) : (
                    <>
                        {/* Bar Selector Siklus + Tab Navigasi */}
                        <div className="sikas-card relative overflow-hidden p-3.5 sm:p-4">
                            <div
                                aria-hidden
                                className="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-pastel-lavender/45 blur-2xl dark:bg-brand-500/10"
                            />
                            <div className="relative flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <IconTile tone="lime" size="sm">
                                        <CalendarRange />
                                    </IconTile>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                            Siklus
                                        </span>
                                        <select
                                            value={String(activePlan.id)}
                                            onChange={(e) => handleSelectPlan(e.target.value)}
                                            className="rounded-xl border border-slate-200/90 bg-slate-50/90 px-3 py-2 text-[12px] font-extrabold text-slate-800 shadow-sm transition focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10"
                                        >
                                            {plans.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    Rapor {p.tahun_rapor} → Perencanaan {p.tahun_perencanaan} ({p.status === 'final' ? 'Final' : 'Draft'})
                                                </option>
                                            ))}
                                        </select>
                                        {activePlan.sumber_dana_acuan && (
                                            <StatusBadge tone="violet" dot={false}>
                                                {activePlan.sumber_dana_acuan}
                                            </StatusBadge>
                                        )}
                                    </div>
                                </div>

                                <PillTabs
                                    value={activeTab}
                                    onChange={(k) => setActiveTab(k as typeof activeTab)}
                                    variant="solid"
                                    items={[
                                        {
                                            key: 'rapor',
                                            label: '1. Analisis Rapor',
                                            badge: renderTabBadge('rapor', activePlan.indicators?.length ?? 0),
                                        },
                                        {
                                            key: 'rkjp',
                                            label: '2. Lembar Kerja RKJP',
                                            badge: renderTabBadge('rkjp', activePlan.rkjp_items?.length ?? 0),
                                        },
                                        {
                                            key: 'arkas',
                                            label: '3. Lembar Kerja ARKAS',
                                            badge: renderTabBadge('arkas', activePlan.arkas_items?.length ?? 0),
                                        },
                                        {
                                            key: 'laporan',
                                            label: '4. Laporan PBD, RKTS & RKJM',
                                            badge: (
                                                <span
                                                    className={`rounded-full px-1.5 py-0.5 text-[9px] font-extrabold leading-none ${
                                                        activeTab === 'laporan'
                                                            ? 'bg-white/20 text-white dark:bg-slate-900/15 dark:text-slate-900'
                                                            : activePlan.report
                                                              ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                              : 'bg-slate-200/80 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                                    }`}
                                                >
                                                    {activePlan.report ? 'Siap' : 'Baru'}
                                                </span>
                                            ),
                                        },
                                        {
                                            key: 'pengesahan',
                                            label: '5. Pengesahan & Export',
                                        },
                                    ]}
                                />
                            </div>
                        </div>

                        {activePlan.status === 'final' && (
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-[22px] border border-mint/25 bg-pastel-mint/70 px-4 py-3 text-[12px] font-semibold text-emerald-900 shadow-sm dark:border-mint/25 dark:bg-mint/10 dark:text-emerald-200">
                                <span className="flex items-center gap-2">
                                    <IconTile tone="mint" size="sm">
                                        <Lock />
                                    </IconTile>
                                    Dokumen PBD ARKAS berstatus Final dan terkunci untuk mencegah perubahan tidak sengaja.
                                </span>
                                {canWrite && (
                                    <button
                                        type="button"
                                        onClick={() => setActiveTab('pengesahan')}
                                        className="rounded-xl bg-white/80 px-3 py-1.5 text-[11px] font-extrabold text-emerald-800 shadow-sm transition hover:bg-white dark:bg-white/10 dark:text-emerald-200 dark:hover:bg-white/15"
                                    >
                                        Kelola Status di Tab Pengesahan →
                                    </button>
                                )}
                            </div>
                        )}

                        {activeTab === 'rapor' && (
                            <RaporAnalysisTab
                                key={activePlan.id}
                                plan={activePlan}
                                canWrite={canWrite}
                                hasApiKey={hasApiKey}
                                aiSummary={aiSummary}
                                onOpenUploadModal={() => setUploadModalMode('reupload')}
                                onNotify={(type, text) => setToast({ type, text })}
                            />
                        )}

                        {activeTab === 'rkjp' && (
                            <RkjpTab
                                key={activePlan.id}
                                plan={activePlan}
                                canWrite={canWrite}
                                hasApiKey={hasApiKey}
                                onNotify={(type, text) => setToast({ type, text })}
                                onGoToArkasTab={() => setActiveTab('arkas')}
                            />
                        )}

                        {activeTab === 'arkas' && (
                            <ArkasTab
                                key={activePlan.id}
                                plan={activePlan}
                                canWrite={canWrite}
                                hasApiKey={hasApiKey}
                                satuanOptions={satuanOptions}
                                kodeKegiatanOptions={kodeKegiatanOptions}
                                onNotify={(type, text) => setToast({ type, text })}
                            />
                        )}

                        {activeTab === 'laporan' && (
                            <LaporanPbdTab
                                key={activePlan.id}
                                plan={activePlan}
                                initialSummary={reportPairingSummary}
                                canWrite={canWrite}
                                hasApiKey={hasApiKey}
                                onNotify={(type, text) => setToast({ type, text })}
                                onGoToTab={(tab) => setActiveTab(tab)}
                            />
                        )}

                        {activeTab === 'pengesahan' && (
                            <PengesahanExportTab
                                key={activePlan.id}
                                plan={activePlan}
                                canWrite={canWrite}
                                onNotify={(type, text) => setToast({ type, text })}
                            />
                        )}
                    </>
                )}
            </div>

            {canWrite && uploadModalMode && (
                <UploadRaporModal
                    show={Boolean(uploadModalMode)}
                    mode={uploadModalMode}
                    plan={uploadModalMode === 'reupload' ? activePlan : null}
                    defaultPagu={latestPagu}
                    onClose={() => setUploadModalMode(null)}
                />
            )}
        </AuthenticatedLayout>
    );
}
