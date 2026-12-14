import { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import IconTile from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { EASE_SMOOTH, SPRING_SHEET, SPRING_SNAPPY, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import axios from 'axios';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertOctagon,
    AlertTriangle,
    ArrowRight,
    Brain,
    Check,
    CheckCircle2,
    Copy,
    Database,
    ExternalLink,
    HelpCircle,
    Layers,
    Package,
    RotateCw,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    Wallet,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

export interface ArkasDiagnosticModalProps {
    isOpen: boolean;
    onClose: () => void;
    tahun?: number | string;
    scope?: 'comprehensive' | 'bku_month' | 'rkas';
    context?: {
        bulan?: string;
        bulan_angka?: number;
        penganggaran_id?: number | string;
        [key: string]: any;
    };
    onProceedWithAction?: () => void;
    actionButtonLabel?: string;
}

export default function ArkasDiagnosticModal({
    isOpen,
    onClose,
    tahun = 2026,
    scope = 'comprehensive',
    context = {},
    onProceedWithAction,
    actionButtonLabel,
}: ArkasDiagnosticModalProps) {
    const vroute = useVariantRoute();
    const [loading, setLoading] = useState(false);
    const [diagnosticResult, setDiagnosticResult] = useState<any>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [checkedSteps, setCheckedSteps] = useState<Record<number, boolean>>({});
    const [copied, setCopied] = useState(false);
    const [activeTab, setActiveTab] = useState<'overview' | 'months' | 'checklist'>('overview');
    const [onlyDiffMonths, setOnlyDiffMonths] = useState(false);

    const runDiagnostic = async () => {
        setLoading(true);
        setErrorMessage(null);
        setCheckedSteps({});

        try {
            let res;
            if (scope === 'comprehensive') {
                res = await axios.post(vroute('arkas-tools.ai-diagnose'), {
                    tahun,
                });
            } else {
                res = await axios.post(vroute('arkas-tools.ai-diagnose-context'), {
                    scope,
                    tahun,
                    context,
                });
            }

            if (res.data.status === 'success') {
                setDiagnosticResult(res.data.data);
            } else {
                setErrorMessage(res.data.message || 'Gagal memuat diagnosa ARKAS.');
            }
        } catch (err: any) {
            console.error('Error running ARKAS diagnostic:', err);
            const msg = err.response?.data?.message || err.message || 'Terjadi kesalahan jaringan saat diagnosa.';
            setErrorMessage(msg);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (isOpen) {
            runDiagnostic();
            setActiveTab('overview');
            setOnlyDiffMonths(false);
        }
    }, [isOpen, scope, context?.bulan, context?.bulan_angka, tahun]);

    useEffect(() => {
        if (!isOpen) return;
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
        };
        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    const toggleStep = (stepNumber: number) => {
        setCheckedSteps((prev) => ({
            ...prev,
            [stepNumber]: !prev[stepNumber],
        }));
    };

    const copyChecklistToClipboard = () => {
        if (!diagnosticResult) return;
        const ai = diagnosticResult.ai_analysis || {};
        const headline = diagnosticResult.headline || '';
        const risks = (ai.overwrite_risks || []).join('\n- ');
        const causes = (ai.root_causes || []).join('\n- ');
        const steps = (ai.action_checklist || [])
            .map((s: any) => `${s.step}. [${s.system}] ${s.action}`)
            .join('\n');

        const text = `=== HASIL DIAGNOSA & REKONSILIASI ARKAS-SIKAS (AI) ===
Tahun: ${tahun} | Status: ${diagnosticResult.overall_status}
Diagnosa: ${headline}

RISIKO PENIMPAAN / TIMPA ULANG:
- ${risks || 'Tidak ada risiko kritis.'}

PENYEBAB SELISIH:
- ${causes || 'Data sinkron.'}

LANGKAH REMEDIASI BERTAHAP:
${steps || 'Tidak ada tindakan diperlukan.'}

Dibuat otomatis oleh SIKAS AI Suite`;

        navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2500);
    };

    const overallStatus = diagnosticResult?.overall_status || 'HEALTHY';
    const aiAnalysis = diagnosticResult?.ai_analysis || {};
    const diffSummary = diagnosticResult?.diff_summary?.full_diff || diagnosticResult?.diff_summary || {};
    const connectionHealth = diagnosticResult?.connection_health || {};
    const overwriteRisks: string[] = aiAnalysis?.overwrite_risks || [];
    const rootCauses: string[] = aiAnalysis?.root_causes || [];
    const actionChecklist: any[] = aiAnalysis?.action_checklist || [];
    const monthsList: any[] = diffSummary?.months || [];

    const visibleMonths = useMemo(() => {
        if (!onlyDiffMonths) return monthsList;
        return monthsList.filter((m: any) => m.diff?.has_difference || m.overwrite_risk);
    }, [monthsList, onlyDiffMonths]);

    const completedStepsCount = useMemo(
        () => actionChecklist.filter((s: any) => checkedSteps[s.step]).length,
        [actionChecklist, checkedSteps],
    );
    const checklistPct =
        actionChecklist.length > 0 ? Math.round((completedStepsCount / actionChecklist.length) * 100) : 0;

    const formatCurrency = (val: number) => {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
        }).format(val || 0);
    };

    const statusVisual = useMemo(() => {
        if (overallStatus === 'HEALTHY') {
            return {
                bgClass: 'sikas-mobile-hero-emerald border-emerald-300/20',
                dotClass: 'bg-lime-300 shadow-[0_0_8px_rgba(190,242,100,0.9)]',
                pillText: 'SINKRON & AMAN',
                iconBg: 'bg-lime-400/20 text-lime-200 ring-lime-300/30',
                icon: <ShieldCheck className="h-5 w-5" />,
            };
        }
        if (overallStatus === 'WARNING_DIFFERENCE') {
            return {
                bgClass:
                    'bg-gradient-to-br from-[#451a03] via-[#78350f] to-[#065f46] border-amber-300/25 shadow-[0_18px_40px_-20px_rgba(120,53,15,0.65)]',
                dotClass: 'bg-amber-300 shadow-[0_0_8px_rgba(252,211,77,0.9)]',
                pillText: 'PERLU PERHATIAN',
                iconBg: 'bg-amber-400/20 text-amber-200 ring-amber-300/30',
                icon: <AlertTriangle className="h-5 w-5" />,
            };
        }
        return {
            bgClass:
                'bg-gradient-to-br from-[#4c0519] via-[#881337] to-[#1e1b4b] border-rose-300/25 shadow-[0_18px_40px_-20px_rgba(136,19,55,0.65)]',
            dotClass: 'bg-rose-300 shadow-[0_0_8px_rgba(253,164,175,0.9)]',
            pillText: overallStatus === 'BLOCKED_CONFLICT' ? 'RISIKO PENIMPAAN' : 'KONEKSI TERPUTUS',
            iconBg: 'bg-rose-400/20 text-rose-200 ring-rose-300/30',
            icon: <ShieldAlert className="h-5 w-5" />,
        };
    }, [overallStatus]);

    const tabItems = useMemo(() => {
        const items: { key: string; label: string; count?: number }[] = [
            { key: 'overview', label: 'Ringkasan' },
        ];
        if (monthsList.length > 0) {
            items.push({
                key: 'months',
                label: '12 Bulan',
                count: diffSummary?.bku?.differing_months_count || undefined,
            });
        }
        items.push({
            key: 'checklist',
            label: 'Remediasi',
            count: actionChecklist.length || undefined,
        });
        return items;
    }, [monthsList.length, diffSummary?.bku?.differing_months_count, actionChecklist.length]);

    return (
        <AnimatePresence>
            {isOpen && (
                <div
                    className="fixed inset-0 z-[70] flex items-end justify-center p-0 md:items-center md:p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Asisten Diagnosa & Rekonsiliasi ARKAS"
                >
                    {/* Backdrop */}
                    <motion.div
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.2 }}
                        onClick={onClose}
                        className="fixed inset-0 bg-slate-950/60 backdrop-blur-sm"
                    />

                    {/* Neo-Bento Sheet (Android) / Dialog (Desktop) */}
                    <motion.div
                        initial={{ opacity: 0, y: 36, scale: 0.98 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{ opacity: 0, y: 36, scale: 0.98 }}
                        transition={SPRING_SHEET}
                        className="relative z-10 flex max-h-[92dvh] w-full max-w-4xl flex-col overflow-hidden rounded-t-[28px] border border-slate-200/80 bg-[#F7F9F8] shadow-2xl dark:border-white/10 dark:bg-[#111019] md:max-h-[90vh] md:rounded-[28px]"
                    >
                        {/* Grabber Handle khusus Android */}
                        <div className="flex shrink-0 justify-center bg-white pt-2.5 pb-1 dark:bg-[#15131F] md:hidden">
                            <span className="h-1.5 w-11 rounded-full bg-slate-300/90 dark:bg-white/20" />
                        </div>

                        {/* Header Neo-Bento */}
                        <div className="relative flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 bg-white px-4 py-3.5 dark:border-white/8 dark:bg-[#15131F] md:px-6 md:py-4">
                            <div className="flex min-w-0 items-center gap-3">
                                <IconTile tone="violet" size="lg" className="h-10 w-10 shrink-0 rounded-2xl md:h-11 md:w-11">
                                    <Brain className="h-5 w-5" />
                                </IconTile>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <h3 className="truncate text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white md:text-[17px]">
                                            Diagnosa AI ARKAS
                                        </h3>
                                        <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-pastel-lavender px-2 py-0.5 text-[10px] font-extrabold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">
                                            <Sparkles className="h-2.5 w-2.5" />
                                            {aiAnalysis?.provider_label || 'SIKAS AI Engine'}
                                        </span>
                                    </div>
                                    <p className="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {scope === 'bku_month'
                                            ? `Selisih BKU ${context.bulan || ''} • TA ${tahun}`
                                            : scope === 'rkas'
                                              ? `Audit Integritas Pagu & RKAS • TA ${tahun}`
                                              : `Rekonsiliasi Antar-Sistem • TA ${tahun}`}
                                    </p>
                                </div>
                            </div>

                            <div className="flex shrink-0 items-center gap-1.5">
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={runDiagnostic}
                                    disabled={loading}
                                    title="Pindai Ulang"
                                    aria-label="Pindai Ulang"
                                    className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200/80 bg-slate-50 text-slate-600 transition hover:bg-slate-100 hover:text-brand-600 disabled:opacity-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-300"
                                >
                                    <RotateCw className={cn('h-4 w-4', loading && 'animate-spin text-brand-600 dark:text-lime-300')} />
                                </motion.button>
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onClose}
                                    aria-label="Tutup modal"
                                    className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200/80 bg-slate-50 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 dark:border-white/10 dark:bg-white/5 dark:text-slate-400 dark:hover:text-white"
                                >
                                    <X className="h-4 w-4" />
                                </motion.button>
                            </div>
                        </div>

                        {/* Body Content */}
                        <div className="flex-1 overflow-y-auto px-4 py-4 space-y-4 md:px-6 md:py-5 md:space-y-5">
                            {loading ? (
                                <div className="flex flex-col items-center justify-center rounded-[26px] border border-slate-200/70 bg-white px-5 py-12 text-center shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                    <div className="relative">
                                        <div className="flex h-16 w-16 items-center justify-center rounded-[22px] bg-gradient-to-br from-emerald-800 via-emerald-600 to-brand-600 text-white shadow-lg">
                                            <Brain className="h-8 w-8 animate-pulse" />
                                        </div>
                                        <span className="absolute -right-1 -top-1 flex h-4 w-4">
                                            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-lime-400 opacity-75" />
                                            <span className="relative inline-flex h-4 w-4 rounded-full bg-lime-400 ring-2 ring-white dark:ring-[#15131F]" />
                                        </span>
                                    </div>
                                    <h4 className="mt-4 text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                        Memindai Database ARKAS &amp; Menghitung Diff...
                                    </h4>
                                    <p className="mt-1 max-w-sm text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                        Mesin AI sedang memverifikasi integritas pagu RKAS, status tutup buku 12 bulan, dan mendeteksi risiko penimpaan data.
                                    </p>
                                    <div className="mt-5 flex flex-wrap items-center justify-center gap-2">
                                        {['SQLCipher ARKAS', 'Pagu RKAS', 'BKU 12 Bulan'].map((step) => (
                                            <span
                                                key={step}
                                                className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200/80 bg-emerald-50/80 px-3 py-1 text-[10.5px] font-extrabold text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300"
                                            >
                                                <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500" />
                                                {step}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ) : errorMessage ? (
                                <div className="rounded-[24px] border border-rose-200 bg-rose-50/90 p-5 dark:border-rose-500/25 dark:bg-rose-500/10">
                                    <div className="flex items-start gap-3">
                                        <IconTile tone="rose" size="md">
                                            <AlertOctagon />
                                        </IconTile>
                                        <div className="min-w-0 flex-1 space-y-1.5">
                                            <h4 className="text-[14px] font-extrabold text-rose-900 dark:text-rose-200">
                                                Diagnosa Mengalami Kendala
                                            </h4>
                                            <p className="text-[12px] font-medium leading-relaxed text-rose-700 dark:text-rose-300">
                                                {errorMessage}
                                            </p>
                                            <motion.button
                                                type="button"
                                                whileTap={TAP_BUTTON}
                                                onClick={runDiagnostic}
                                                className="mt-2 inline-flex items-center gap-1.5 rounded-full bg-rose-600 px-4 py-2 text-[11.5px] font-extrabold text-white shadow-sm"
                                            >
                                                <RotateCw className="h-3.5 w-3.5" />
                                                Coba Pindai Lagi
                                            </motion.button>
                                        </div>
                                    </div>
                                </div>
                            ) : diagnosticResult ? (
                                <>
                                    {/* Neo-Bento Adaptive Status Hero Card */}
                                    <div
                                        className={cn(
                                            'sikas-shimmer-line relative overflow-hidden rounded-[24px] border p-4 text-white md:p-5',
                                            statusVisual.bgClass,
                                        )}
                                    >
                                        <div
                                            aria-hidden="true"
                                            className="pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full bg-lime-300/20 blur-3xl"
                                        />
                                        <div
                                            aria-hidden="true"
                                            className="pointer-events-none absolute inset-0 opacity-[0.07]"
                                            style={{
                                                backgroundImage:
                                                    'radial-gradient(circle at 1px 1px, rgba(255,255,255,0.9) 1px, transparent 0)',
                                                backgroundSize: '18px 18px',
                                            }}
                                        />

                                        <div className="relative space-y-3.5">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex min-w-0 items-start gap-3">
                                                    <span
                                                        className={cn(
                                                            'flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl ring-1 backdrop-blur-md',
                                                            statusVisual.iconBg,
                                                        )}
                                                    >
                                                        {statusVisual.icon}
                                                    </span>
                                                    <div className="min-w-0">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/15 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-[0.12em] text-white backdrop-blur-md">
                                                                <span className={cn('h-1.5 w-1.5 rounded-full', statusVisual.dotClass)} />
                                                                {statusVisual.pillText}
                                                            </span>
                                                            {connectionHealth.db_path && (
                                                                <span className="max-w-[180px] truncate rounded-full bg-black/20 px-2.5 py-0.5 text-[10px] font-semibold text-white/75">
                                                                    {connectionHealth.db_path}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <h4 className="mt-1.5 text-[14.5px] font-extrabold leading-snug text-white md:text-[16px]">
                                                            {diagnosticResult.headline}
                                                        </h4>
                                                        {connectionHealth.notes && (
                                                            <p className="mt-1 text-[11px] font-medium leading-relaxed text-white/75">
                                                                {connectionHealth.notes}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* 3 Micro-Stats di dalam Hero */}
                                            <div className="grid grid-cols-3 gap-2">
                                                <div className="rounded-2xl border border-white/12 bg-black/20 px-3 py-2 backdrop-blur-md">
                                                    <p className="text-[9px] font-extrabold uppercase tracking-[0.1em] text-white/65">
                                                        Selisih Pagu
                                                    </p>
                                                    <p className="sikas-num mt-0.5 truncate text-[12.5px] font-black text-white">
                                                        {formatShortRupiah(diffSummary?.rkas?.diff || 0)}
                                                    </p>
                                                </div>
                                                <div className="rounded-2xl border border-white/12 bg-black/20 px-3 py-2 backdrop-blur-md">
                                                    <p className="text-[9px] font-extrabold uppercase tracking-[0.1em] text-white/65">
                                                        Selisih BKU
                                                    </p>
                                                    <p className="sikas-num mt-0.5 truncate text-[12.5px] font-black text-lime-200">
                                                        {formatShortRupiah(diffSummary?.bku?.total_belanja_diff || 0)}
                                                    </p>
                                                </div>
                                                <div className="rounded-2xl border border-white/12 bg-black/20 px-3 py-2 backdrop-blur-md">
                                                    <p className="text-[9px] font-extrabold uppercase tracking-[0.1em] text-white/65">
                                                        Beda Bulan
                                                    </p>
                                                    <p className="sikas-num mt-0.5 truncate text-[12.5px] font-black text-white">
                                                        {diffSummary?.bku?.differing_months_count || 0} Bulan
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Peringatan Risiko Timpa Ulang (Jika Ada) */}
                                    {overwriteRisks.length > 0 && (
                                        <div className="rounded-[22px] border border-rose-200/90 bg-rose-50/90 p-4 dark:border-rose-500/25 dark:bg-rose-500/10">
                                            <div className="flex items-center gap-2 text-[12.5px] font-extrabold text-rose-800 dark:text-rose-200">
                                                <AlertOctagon className="h-4 w-4 shrink-0 text-rose-600 dark:text-rose-300" />
                                                <span>Peringatan Risiko Timpa Ulang</span>
                                            </div>
                                            <ul className="mt-2 space-y-1.5">
                                                {overwriteRisks.map((risk: string, idx: number) => (
                                                    <li
                                                        key={idx}
                                                        className="flex items-start gap-2 text-[11.5px] font-semibold leading-relaxed text-rose-700 dark:text-rose-300"
                                                    >
                                                        <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-rose-500" />
                                                        <span>{risk}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}

                                    {/* Navigasi Tab Segmented Neo-Bento */}
                                    <PillTabs
                                        ariaLabel="Tab hasil diagnosa ARKAS"
                                        variant="segmented"
                                        fullWidth
                                        value={activeTab}
                                        onChange={(k) => setActiveTab(k as 'overview' | 'months' | 'checklist')}
                                        items={tabItems}
                                    />

                                    {/* Tab 1: Ringkasan Komparasi */}
                                    {activeTab === 'overview' && (
                                        <motion.div
                                            key="overview"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            transition={EASE_SMOOTH}
                                            className="space-y-4"
                                        >
                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                {/* Tile 1: Pagu RKAS */}
                                                <div className="rounded-[22px] border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2.5">
                                                            <IconTile tone="mint" size="sm">
                                                                <Layers />
                                                            </IconTile>
                                                            <span className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                                                Pagu RKAS
                                                            </span>
                                                        </div>
                                                        <StatusBadge
                                                            tone={Math.abs(diffSummary?.rkas?.diff || 0) > 1 ? 'danger' : 'success'}
                                                            dot={false}
                                                        >
                                                            {Math.abs(diffSummary?.rkas?.diff || 0) > 1 ? 'Selisih' : 'Cocok'}
                                                        </StatusBadge>
                                                    </div>

                                                    <div className="mt-3 grid grid-cols-2 gap-2">
                                                        <div className="rounded-xl bg-slate-50 p-2.5 dark:bg-white/[0.04]">
                                                            <p className="text-[9.5px] font-bold uppercase text-slate-400">ARKAS</p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                {formatCurrency(diffSummary?.rkas?.arkas_pagu || 0)}
                                                            </p>
                                                        </div>
                                                        <div className="rounded-xl bg-slate-50 p-2.5 dark:bg-white/[0.04]">
                                                            <p className="text-[9.5px] font-bold uppercase text-slate-400">SIKAS</p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                {formatCurrency(diffSummary?.rkas?.sikas_pagu || 0)}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="mt-2.5 flex items-center justify-between border-t border-slate-100 pt-2.5 text-[11.5px] dark:border-white/6">
                                                        <span className="font-semibold text-slate-500">Selisih Pagu</span>
                                                        <span
                                                            className={cn(
                                                                'sikas-num font-extrabold',
                                                                Math.abs(diffSummary?.rkas?.diff || 0) > 1
                                                                    ? 'text-rose-600 dark:text-rose-400'
                                                                    : 'text-emerald-600 dark:text-emerald-400',
                                                            )}
                                                        >
                                                            {formatCurrency(diffSummary?.rkas?.diff || 0)}
                                                        </span>
                                                    </div>
                                                </div>

                                                {/* Tile 2: Realisasi Belanja BKU */}
                                                <div className="rounded-[22px] border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2.5">
                                                            <IconTile tone="violet" size="sm">
                                                                <Wallet />
                                                            </IconTile>
                                                            <span className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                                                Belanja Kas
                                                            </span>
                                                        </div>
                                                        <StatusBadge
                                                            tone={
                                                                Math.abs(diffSummary?.bku?.total_belanja_diff || 0) > 1
                                                                    ? 'warning'
                                                                    : 'success'
                                                            }
                                                            dot={false}
                                                        >
                                                            {Math.abs(diffSummary?.bku?.total_belanja_diff || 0) > 1
                                                                ? 'Selisih'
                                                                : 'Cocok'}
                                                        </StatusBadge>
                                                    </div>

                                                    <div className="mt-3 grid grid-cols-2 gap-2">
                                                        <div className="rounded-xl bg-pastel-lavender/45 p-2.5 dark:bg-brand-500/10">
                                                            <p className="text-[9.5px] font-bold uppercase text-brand-600 dark:text-brand-300">
                                                                ARKAS
                                                            </p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-brand-800 dark:text-brand-200">
                                                                {formatCurrency(diffSummary?.bku?.total_arkas_belanja || 0)}
                                                            </p>
                                                        </div>
                                                        <div className="rounded-xl bg-slate-50 p-2.5 dark:bg-white/[0.04]">
                                                            <p className="text-[9.5px] font-bold uppercase text-slate-400">SIKAS</p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                {formatCurrency(diffSummary?.bku?.total_sikas_belanja || 0)}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="mt-2.5 flex items-center justify-between border-t border-slate-100 pt-2.5 text-[11.5px] dark:border-white/6">
                                                        <span className="font-semibold text-slate-500">Selisih Belanja</span>
                                                        <span
                                                            className={cn(
                                                                'sikas-num font-extrabold',
                                                                Math.abs(diffSummary?.bku?.total_belanja_diff || 0) > 1
                                                                    ? 'text-amber-600 dark:text-amber-400'
                                                                    : 'text-emerald-600 dark:text-emerald-400',
                                                            )}
                                                        >
                                                            {formatCurrency(diffSummary?.bku?.total_belanja_diff || 0)}
                                                        </span>
                                                    </div>
                                                </div>

                                                {/* Tile 3: Katalog Barang & SSH */}
                                                <div className="rounded-[22px] border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2.5">
                                                            <IconTile tone="sky" size="sm">
                                                                <Package />
                                                            </IconTile>
                                                            <span className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                                                Katalog SSH
                                                            </span>
                                                        </div>
                                                        <StatusBadge
                                                            tone={(diffSummary?.ref_barang?.diff || 0) > 0 ? 'info' : 'success'}
                                                            dot={false}
                                                        >
                                                            {(diffSummary?.ref_barang?.diff || 0) > 0 ? 'Update' : 'Lengkap'}
                                                        </StatusBadge>
                                                    </div>

                                                    <div className="mt-3 grid grid-cols-2 gap-2">
                                                        <div className="rounded-xl bg-pastel-sky/50 p-2.5 dark:bg-sky/10">
                                                            <p className="text-[9.5px] font-bold uppercase text-sky-700 dark:text-sky-300">
                                                                ARKAS
                                                            </p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                {(diffSummary?.ref_barang?.arkas_count || 0).toLocaleString()} item
                                                            </p>
                                                        </div>
                                                        <div className="rounded-xl bg-slate-50 p-2.5 dark:bg-white/[0.04]">
                                                            <p className="text-[9.5px] font-bold uppercase text-slate-400">SIKAS</p>
                                                            <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                {(diffSummary?.ref_barang?.sikas_count || 0).toLocaleString()} item
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="mt-2.5 flex items-center justify-between border-t border-slate-100 pt-2.5 text-[11.5px] dark:border-white/6">
                                                        <span className="font-semibold text-slate-500">Belum Tersinkron</span>
                                                        <span
                                                            className={cn(
                                                                'sikas-num font-extrabold',
                                                                (diffSummary?.ref_barang?.diff || 0) > 0
                                                                    ? 'text-brand-600 dark:text-brand-300'
                                                                    : 'text-emerald-600 dark:text-emerald-400',
                                                            )}
                                                        >
                                                            {(diffSummary?.ref_barang?.diff || 0).toLocaleString()} item
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Analisis Akar Masalah (Root Causes) */}
                                            {rootCauses.length > 0 && (
                                                <div className="rounded-[24px] border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                                    <div className="mb-3 flex items-center gap-2.5">
                                                        <IconTile tone="violet" size="sm">
                                                            <HelpCircle />
                                                        </IconTile>
                                                        <div>
                                                            <h4 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                                Penyebab Selisih &amp; Diagnosa AI
                                                            </h4>
                                                            <p className="text-[10.5px] font-medium text-slate-400">
                                                                {rootCauses.length} poin temuan utama
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div className="space-y-2">
                                                        {rootCauses.map((cause: string, i: number) => (
                                                            <div
                                                                key={i}
                                                                className="flex items-start gap-2.5 rounded-2xl border border-slate-100 bg-slate-50/80 p-3 text-[12px] font-medium leading-relaxed text-slate-700 dark:border-white/6 dark:bg-white/[0.03] dark:text-slate-200"
                                                            >
                                                                <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-lg bg-pastel-lavender text-[10.5px] font-extrabold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">
                                                                    {i + 1}
                                                                </span>
                                                                <span>{cause}</span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}
                                        </motion.div>
                                    )}

                                    {/* Tab 2: Perbandingan 12 Bulan */}
                                    {activeTab === 'months' && (
                                        <motion.div
                                            key="months"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            transition={EASE_SMOOTH}
                                            className="space-y-3"
                                        >
                                            {/* Filter cepat khusus jika ada bulan yang berbeda */}
                                            {(diffSummary?.bku?.differing_months_count || 0) > 0 && (
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="text-[11.5px] font-bold text-slate-500 dark:text-slate-400">
                                                        Menampilkan {visibleMonths.length} dari {monthsList.length} bulan
                                                    </p>
                                                    <motion.button
                                                        type="button"
                                                        whileTap={TAP_BUTTON}
                                                        onClick={() => setOnlyDiffMonths((p) => !p)}
                                                        className={cn(
                                                            'rounded-full px-3 py-1 text-[11px] font-extrabold transition',
                                                            onlyDiffMonths
                                                                ? 'bg-amber-500 text-white shadow-sm'
                                                                : 'border border-slate-200 bg-white text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300',
                                                        )}
                                                    >
                                                        {onlyDiffMonths ? 'Tampilkan Semua' : 'Hanya Yang Selisih'}
                                                    </motion.button>
                                                </div>
                                            )}

                                            {/* Tampilan Kartu Neo-Bento untuk Android (< md) */}
                                            <div className="space-y-2.5 md:hidden">
                                                {visibleMonths.map((m: any) => {
                                                    const isSelectedMonth =
                                                        scope === 'bku_month' && context.bulan_angka === m.bulan;
                                                    const diffNom = m.diff?.belanja_nominal || 0;
                                                    const hasDiff = m.diff?.has_difference;

                                                    return (
                                                        <div
                                                            key={m.bulan}
                                                            className={cn(
                                                                'rounded-[22px] border bg-white p-3.5 shadow-sm dark:bg-[#15131F]',
                                                                m.overwrite_risk
                                                                    ? 'border-rose-200 dark:border-rose-500/30'
                                                                    : isSelectedMonth
                                                                      ? 'border-emerald-400 ring-2 ring-emerald-500/15 dark:border-lime-400/50'
                                                                      : hasDiff
                                                                        ? 'border-amber-200/90 dark:border-amber-500/25'
                                                                        : 'border-slate-200/80 dark:border-white/8',
                                                            )}
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <div className="flex items-center gap-2">
                                                                    <span className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                                                        {m.nama_bulan}
                                                                    </span>
                                                                    {isSelectedMonth && (
                                                                        <StatusBadge tone="violet" dot={false}>
                                                                            Dipilih
                                                                        </StatusBadge>
                                                                    )}
                                                                    {m.arkas.is_closed ? (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-600 dark:text-emerald-400">
                                                                            <CheckCircle2 className="h-3 w-3" />
                                                                            Tutup ARKAS
                                                                        </span>
                                                                    ) : m.arkas.belanja_count > 0 ? (
                                                                        <span className="text-[10px] font-bold text-amber-600 dark:text-amber-400">
                                                                            Draft ARKAS
                                                                        </span>
                                                                    ) : (
                                                                        <span className="text-[10px] font-semibold text-slate-400">
                                                                            Kosong
                                                                        </span>
                                                                    )}
                                                                </div>

                                                                {m.overwrite_risk ? (
                                                                    <StatusBadge tone="danger" dot={false}>
                                                                        Risiko Timpa
                                                                    </StatusBadge>
                                                                ) : hasDiff ? (
                                                                    <StatusBadge tone="warning" dot={false}>
                                                                        Selisih
                                                                    </StatusBadge>
                                                                ) : (
                                                                    <StatusBadge tone="success" dot={false}>
                                                                        Cocok
                                                                    </StatusBadge>
                                                                )}
                                                            </div>

                                                            <div className="mt-2.5 grid grid-cols-2 gap-2">
                                                                <div className="rounded-xl bg-pastel-lavender/45 p-2.5 dark:bg-brand-500/10">
                                                                    <p className="text-[9.5px] font-bold uppercase text-brand-600 dark:text-brand-300">
                                                                        ARKAS ({m.arkas.belanja_count} nota)
                                                                    </p>
                                                                    <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-brand-800 dark:text-brand-200">
                                                                        {formatCurrency(m.arkas.belanja_nominal)}
                                                                    </p>
                                                                </div>
                                                                <div className="rounded-xl bg-slate-50 p-2.5 dark:bg-white/[0.04]">
                                                                    <p className="text-[9.5px] font-bold uppercase text-slate-400">
                                                                        SIKAS ({m.sikas.belanja_count} trx)
                                                                    </p>
                                                                    <p className="sikas-num mt-0.5 truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                        {formatCurrency(m.sikas.belanja_nominal)}
                                                                    </p>
                                                                </div>
                                                            </div>

                                                            {Math.abs(diffNom) > 1 && (
                                                                <div className="mt-2 flex items-center justify-between rounded-xl bg-amber-50/80 px-3 py-1.5 text-[11px] dark:bg-amber-500/10">
                                                                    <span className="font-bold text-amber-800 dark:text-amber-300">
                                                                        Selisih Nominal
                                                                    </span>
                                                                    <span className="sikas-num font-extrabold text-amber-700 dark:text-amber-200">
                                                                        {formatCurrency(diffNom)}
                                                                    </span>
                                                                </div>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            {/* Tampilan Tabel Neo-Bento untuk Desktop (>= md) */}
                                            <div className="hidden overflow-x-auto rounded-[22px] border border-slate-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-[#15131F] md:block">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="border-b border-slate-100 bg-slate-50/80 text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:border-white/8 dark:bg-white/[0.03] dark:text-slate-400">
                                                        <tr>
                                                            <th className="px-4 py-3">Bulan</th>
                                                            <th className="px-4 py-3">Status ARKAS</th>
                                                            <th className="px-4 py-3 text-right">Belanja ARKAS</th>
                                                            <th className="px-4 py-3 text-right">Belanja SIKAS</th>
                                                            <th className="px-4 py-3 text-right">Selisih</th>
                                                            <th className="px-4 py-3 text-center">Status</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-100 dark:divide-white/6">
                                                        {visibleMonths.map((m: any) => {
                                                            const isSelectedMonth =
                                                                scope === 'bku_month' && context.bulan_angka === m.bulan;
                                                            const diffNom = m.diff?.belanja_nominal || 0;
                                                            const hasDiff = m.diff?.has_difference;

                                                            return (
                                                                <tr
                                                                    key={m.bulan}
                                                                    className={cn(
                                                                        'transition hover:bg-slate-50/80 dark:hover:bg-white/[0.03]',
                                                                        isSelectedMonth &&
                                                                            'bg-emerald-50/50 font-medium dark:bg-emerald-500/10',
                                                                    )}
                                                                >
                                                                    <td className="px-4 py-3 font-extrabold text-slate-900 dark:text-white">
                                                                        <div className="flex items-center gap-1.5">
                                                                            {m.nama_bulan}
                                                                            {isSelectedMonth && (
                                                                                <StatusBadge tone="violet" dot={false}>
                                                                                    Dipilih
                                                                                </StatusBadge>
                                                                            )}
                                                                        </div>
                                                                    </td>
                                                                    <td className="px-4 py-3">
                                                                        {m.arkas.is_closed ? (
                                                                            <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-400">
                                                                                <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                                                                Tutup Buku
                                                                            </span>
                                                                        ) : m.arkas.belanja_count > 0 ? (
                                                                            <span className="inline-flex items-center gap-1 text-[11px] font-bold text-amber-600 dark:text-amber-400">
                                                                                <AlertTriangle className="h-3.5 w-3.5 text-amber-500" />
                                                                                Draft
                                                                            </span>
                                                                        ) : (
                                                                            <span className="text-[11px] font-medium text-slate-400">
                                                                                Kosong
                                                                            </span>
                                                                        )}
                                                                    </td>
                                                                    <td className="sikas-num px-4 py-3 text-right font-bold text-brand-700 dark:text-brand-300">
                                                                        {formatCurrency(m.arkas.belanja_nominal)}
                                                                        <span className="block text-[10px] font-medium text-slate-400">
                                                                            {m.arkas.belanja_count} nota
                                                                        </span>
                                                                    </td>
                                                                    <td className="sikas-num px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">
                                                                        {formatCurrency(m.sikas.belanja_nominal)}
                                                                        <span className="block text-[10px] font-medium text-slate-400">
                                                                            {m.sikas.belanja_count} transaksi
                                                                        </span>
                                                                    </td>
                                                                    <td
                                                                        className={cn(
                                                                            'sikas-num px-4 py-3 text-right font-extrabold',
                                                                            Math.abs(diffNom) > 1
                                                                                ? 'text-amber-600 dark:text-amber-400'
                                                                                : 'text-slate-400',
                                                                        )}
                                                                    >
                                                                        {formatCurrency(diffNom)}
                                                                    </td>
                                                                    <td className="px-4 py-3 text-center">
                                                                        {m.overwrite_risk ? (
                                                                            <StatusBadge tone="danger" dot={false}>
                                                                                Risiko Timpa
                                                                            </StatusBadge>
                                                                        ) : hasDiff ? (
                                                                            <StatusBadge tone="warning" dot={false}>
                                                                                Selisih
                                                                            </StatusBadge>
                                                                        ) : (
                                                                            <StatusBadge tone="success" dot={false}>
                                                                                Cocok
                                                                            </StatusBadge>
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            );
                                                        })}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </motion.div>
                                    )}

                                    {/* Tab 3: Langkah Remediasi Interaktif */}
                                    {activeTab === 'checklist' && (
                                        <motion.div
                                            key="checklist"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            transition={EASE_SMOOTH}
                                            className="space-y-3.5"
                                        >
                                            {/* Header Progres + Tombol Salin */}
                                            <div className="rounded-[22px] border border-slate-200/80 bg-white p-4 shadow-sm dark:border-white/8 dark:bg-[#15131F]">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <p className="text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                            Progres Remediasi ({completedStepsCount}/{actionChecklist.length})
                                                        </p>
                                                        <p className="text-[10.5px] font-medium text-slate-400">
                                                            Ketuk tiap langkah untuk menandai selesai
                                                        </p>
                                                    </div>
                                                    <motion.button
                                                        type="button"
                                                        whileTap={TAP_BUTTON}
                                                        onClick={copyChecklistToClipboard}
                                                        className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-[11px] font-extrabold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                                    >
                                                        {copied ? (
                                                            <>
                                                                <Check className="h-3.5 w-3.5 text-emerald-600" />
                                                                <span className="text-emerald-600 dark:text-emerald-400">Tersalin!</span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Copy className="h-3.5 w-3.5" />
                                                                <span>Salin</span>
                                                            </>
                                                        )}
                                                    </motion.button>
                                                </div>

                                                <div className="mt-3 h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                                    <motion.div
                                                        initial={{ width: 0 }}
                                                        animate={{ width: `${checklistPct}%` }}
                                                        transition={SPRING_SNAPPY}
                                                        className="h-full rounded-full bg-gradient-to-r from-emerald-600 to-lime-400"
                                                    />
                                                </div>
                                            </div>

                                            <div className="space-y-2.5">
                                                {actionChecklist.length > 0 ? (
                                                    actionChecklist.map((stepItem: any, idx: number) => {
                                                        const isDone = !!checkedSteps[stepItem.step];
                                                        const isArkas = stepItem.system === 'ARKAS';
                                                        const isSikas = stepItem.system === 'SIKAS';

                                                        return (
                                                            <motion.button
                                                                key={idx}
                                                                type="button"
                                                                whileTap={TAP_CARD}
                                                                onClick={() => toggleStep(stepItem.step)}
                                                                className={cn(
                                                                    'flex w-full items-start gap-3 rounded-[20px] border p-3.5 text-left transition',
                                                                    isDone
                                                                        ? 'border-emerald-200/90 bg-emerald-50/70 opacity-80 dark:border-emerald-500/25 dark:bg-emerald-500/10'
                                                                        : 'border-slate-200/80 bg-white shadow-sm hover:border-emerald-300 dark:border-white/8 dark:bg-[#15131F]',
                                                                )}
                                                            >
                                                                <span
                                                                    className={cn(
                                                                        'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition',
                                                                        isDone
                                                                            ? 'border-emerald-600 bg-emerald-600 text-white dark:border-lime-400 dark:bg-lime-400 dark:text-slate-950'
                                                                            : 'border-slate-300 dark:border-slate-600',
                                                                    )}
                                                                >
                                                                    {isDone && <Check className="h-3 w-3" strokeWidth={3} />}
                                                                </span>
                                                                <div className="min-w-0 flex-1">
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        <span className="text-[10.5px] font-extrabold uppercase tracking-wider text-slate-400">
                                                                            Langkah {stepItem.step}
                                                                        </span>
                                                                        <span
                                                                            className={cn(
                                                                                'rounded-full px-2 py-0.5 text-[9.5px] font-extrabold',
                                                                                isArkas
                                                                                    ? 'bg-pastel-lavender text-brand-700 dark:bg-brand-500/20 dark:text-brand-300'
                                                                                    : isSikas
                                                                                      ? 'bg-pastel-sky text-sky-700 dark:bg-sky/20 dark:text-sky-300'
                                                                                      : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300',
                                                                            )}
                                                                        >
                                                                            {stepItem.system}
                                                                        </span>
                                                                    </div>
                                                                    <p
                                                                        className={cn(
                                                                            'mt-1 text-[12px] font-semibold leading-relaxed',
                                                                            isDone
                                                                                ? 'text-slate-400 line-through'
                                                                                : 'text-slate-800 dark:text-slate-100',
                                                                        )}
                                                                    >
                                                                        {stepItem.action}
                                                                    </p>
                                                                </div>
                                                            </motion.button>
                                                        );
                                                    })
                                                ) : (
                                                    <div className="rounded-[22px] border border-emerald-200/80 bg-emerald-50/70 p-6 text-center dark:border-emerald-500/25 dark:bg-emerald-500/10">
                                                        <CheckCircle2 className="mx-auto h-7 w-7 text-emerald-600 dark:text-emerald-400" />
                                                        <p className="mt-2 text-[13px] font-extrabold text-emerald-900 dark:text-emerald-200">
                                                            Tidak ada tindakan remediasi diperlukan
                                                        </p>
                                                    </div>
                                                )}
                                            </div>
                                        </motion.div>
                                    )}
                                </>
                            ) : null}
                        </div>

                        {/* Footer Neo-Bento + Safe Area */}
                        <div className="pb-safe flex shrink-0 flex-col-reverse gap-2.5 border-t border-slate-100 bg-white px-4 py-3.5 dark:border-white/8 dark:bg-[#15131F] sm:flex-row sm:items-center sm:justify-between md:px-6">
                            <div className="flex items-center justify-center sm:justify-start">
                                {scope !== 'comprehensive' && (
                                    <Link
                                        href={vroute('arkas-tools.index')}
                                        className="inline-flex items-center gap-1.5 text-[11.5px] font-extrabold text-emerald-700 transition hover:text-emerald-800 dark:text-lime-300"
                                    >
                                        <Database className="h-3.5 w-3.5" />
                                        <span>Buka Pusat Arkas Tools</span>
                                        <ExternalLink className="h-3 w-3" />
                                    </Link>
                                )}
                            </div>

                            <div className="flex w-full items-center gap-2 sm:w-auto sm:justify-end">
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={onClose}
                                    className="flex min-h-[42px] flex-1 items-center justify-center rounded-2xl border border-slate-200/90 bg-white px-4 py-2 text-[12px] font-extrabold text-slate-700 transition hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 sm:flex-none"
                                >
                                    Tutup
                                </motion.button>
                                {onProceedWithAction && (
                                    <motion.button
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={() => {
                                            onClose();
                                            onProceedWithAction();
                                        }}
                                        className="flex min-h-[42px] flex-[1.5] items-center justify-center gap-1.5 rounded-2xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-5 py-2 text-[12px] font-extrabold text-white shadow-md transition hover:from-emerald-700 hover:to-emerald-500 dark:from-lime-400 dark:to-emerald-400 dark:text-slate-950 sm:flex-none"
                                    >
                                        <span>{actionButtonLabel || 'Lanjutkan Tindakan'}</span>
                                        <ArrowRight className="h-4 w-4" />
                                    </motion.button>
                                )}
                            </div>
                        </div>
                    </motion.div>
                </div>
            )}
        </AnimatePresence>
    );
}
