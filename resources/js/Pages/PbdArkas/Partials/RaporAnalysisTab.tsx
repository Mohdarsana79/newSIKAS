import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatCard from '@/Components/StatCard';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import { PillTabs } from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import type { AiLlmSummary } from '@/types';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    Compass,
    ExternalLink,
    FileSpreadsheet,
    Plus,
    Search,
    Sparkles,
    Upload,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    CAPAIAN_LEVEL_ORDER,
    CAPAIAN_META,
    getExcelCapaianCellClass,
    normalizeCapaianLevel,
    type CapaianLevel,
    type PbdAiAnalysis,
    type PbdPlan,
    type PbdRaporRecommendation,
} from '../types';
import { PBD_SELECT_CLASS, PbdAiLoadingSkeleton } from './PbdModalShell';

interface RaporAnalysisTabProps {
    plan: PbdPlan;
    canWrite: boolean;
    hasApiKey: boolean;
    aiSummary?: AiLlmSummary;
    onOpenUploadModal: () => void;
    onNotify: (type: 'success' | 'error', text: string) => void;
}

export default function RaporAnalysisTab({
    plan,
    canWrite,
    hasApiKey,
    aiSummary,
    onOpenUploadModal,
    onNotify,
}: RaporAnalysisTabProps) {
    const indicators = plan.indicators ?? [];
    const recommendations = plan.recommendations ?? [];
    const canMutate = canWrite && plan.status !== 'final';

    const [viewMode, setViewMode] = useState<'indikator' | 'prioritas' | 'keseluruhan'>('indikator');
    const [levelFilter, setLevelFilter] = useState<'all' | CapaianLevel>('all');
    const [dimensiFilter, setDimensiFilter] = useState<string>('all');
    const [searchQuery, setSearchQuery] = useState('');

    const [aiLoading, setAiLoading] = useState(false);
    const [aiAnalysis, setAiAnalysis] = useState<PbdAiAnalysis | null>(plan.ai_analysis_json);
    const [addingRecId, setAddingRecId] = useState<number | null>(null);

    const stats = useMemo(() => {
        const kurang = indicators.filter((i) => i.capaian_level === 'kurang').length;
        const sedang = indicators.filter((i) => i.capaian_level === 'sedang').length;
        const baik = indicators.filter((i) => i.capaian_level === 'baik').length;
        const total = indicators.length;
        const pct = (n: number) => (total > 0 ? Math.round((n / total) * 100) : 0);
        return {
            kurang,
            sedang,
            baik,
            total,
            kurangPct: pct(kurang),
            sedangPct: pct(sedang),
            baikPct: pct(baik),
        };
    }, [indicators]);

    const prioritasCount = useMemo(
        () => recommendations.filter((r) => r.sumber_sheet === 'prioritas').length,
        [recommendations],
    );
    const keseluruhanCount = useMemo(
        () => recommendations.filter((r) => r.sumber_sheet === 'keseluruhan').length,
        [recommendations],
    );

    const levelCounts = useMemo<Record<'all' | CapaianLevel, number>>(() => {
        const source: Array<{ capaian_level: CapaianLevel }> =
            viewMode === 'indikator'
                ? indicators
                : recommendations.filter((r) => r.sumber_sheet === viewMode);

        const counts = { all: source.length } as Record<'all' | CapaianLevel, number>;
        for (const level of CAPAIAN_LEVEL_ORDER) {
            counts[level] = 0;
        }
        for (const item of source) {
            counts[normalizeCapaianLevel(item.capaian_level)]++;
        }
        return counts;
    }, [viewMode, indicators, recommendations]);

    const dimensions = useMemo(() => {
        const set = new Set<string>();
        indicators.forEach((i) => {
            if (i.dimensi) set.add(i.dimensi);
        });
        return Array.from(set).sort();
    }, [indicators]);

    const filteredIndicators = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return indicators.filter((item) => {
            if (levelFilter !== 'all' && normalizeCapaianLevel(item.capaian_level) !== levelFilter) return false;
            if (dimensiFilter !== 'all' && item.dimensi !== dimensiFilter) return false;
            if (!q) return true;
            return (
                (item.kode_indikator || '').toLowerCase().includes(q) ||
                item.nama_indikator.toLowerCase().includes(q) ||
                (item.capaian_label || '').toLowerCase().includes(q)
            );
        });
    }, [indicators, levelFilter, dimensiFilter, searchQuery]);

    const filteredRecommendations = useMemo(() => {
        const sheet = viewMode === 'prioritas' ? 'prioritas' : 'keseluruhan';
        const q = searchQuery.trim().toLowerCase();
        return recommendations.filter((r) => {
            if (r.sumber_sheet !== sheet) return false;
            if (levelFilter !== 'all' && normalizeCapaianLevel(r.capaian_level) !== levelFilter) return false;
            if (!q) return true;
            return (
                r.identifikasi_nama.toLowerCase().includes(q) ||
                (r.akar_masalah_l2 || '').toLowerCase().includes(q) ||
                r.kegiatan_benahi.toLowerCase().includes(q) ||
                (r.kegiatan_arkas_raw || '').toLowerCase().includes(q)
            );
        });
    }, [recommendations, viewMode, levelFilter, searchQuery]);

    const hasActiveRecFilter = levelFilter !== 'all' || searchQuery !== '';
    const hasActiveIndicatorFilter = hasActiveRecFilter || dimensiFilter !== 'all';

    const resetActiveFilters = () => {
        setLevelFilter('all');
        setDimensiFilter('all');
        setSearchQuery('');
    };

    const renderEmptyFilterRow = (colSpan: number, message: string, showReset: boolean) => (
        <tr>
            <td colSpan={colSpan} className="border border-slate-300 px-4 py-8 text-center text-slate-500 dark:border-white/15">
                <div className="flex flex-col items-center justify-center gap-2">
                    <span>{message}</span>
                    {showReset && (
                        <button
                            type="button"
                            onClick={resetActiveFilters}
                            className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-100 dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/15"
                        >
                            Reset Filter
                        </button>
                    )}
                </div>
            </td>
        </tr>
    );

    const handleRunAiAnalysis = async () => {
        if (!canMutate) return;
        setAiLoading(true);
        try {
            const res = await axios.post(route('pbd-arkas.ai.analyze-rapor', plan.id));
            if (res.data?.success) {
                setAiAnalysis(res.data.data);
                onNotify('success', 'Analisis Rapor Pendidikan oleh AI berhasil diperbarui.');
                router.reload({ only: ['activePlan'] });
            } else {
                onNotify('error', res.data?.message || 'Gagal menjalankan analisis AI.');
            }
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Terjadi kesalahan saat memanggil AI.');
        } finally {
            setAiLoading(false);
        }
    };

    const handleQuickAddRecommendation = (rec: PbdRaporRecommendation) => {
        if (!canMutate) return;
        setAddingRecId(rec.id);
        const firstArkas = rec.kegiatan_arkas_list && rec.kegiatan_arkas_list.length > 0;
        router.post(
            route('pbd-arkas.rkjp.store', plan.id),
            {
                recommendation_id: rec.id,
                kode_indikator: rec.identifikasi_kode,
                capaian_level: rec.capaian_level,
                identifikasi: rec.identifikasi_nama,
                akar_masalah: rec.akar_masalah_l2 || rec.akar_masalah_l1 || rec.identifikasi_nama,
                kegiatan_benahi: rec.kegiatan_benahi,
                penjelasan_implementasi: rec.inspirasi_kegiatan_benahi || rec.kegiatan_benahi,
                butuh_biaya: firstArkas,
                sumber_input: 'rekomendasi',
            },
            {
                preserveScroll: true,
                onSuccess: () => onNotify('success', `"${rec.identifikasi_nama}" ditambahkan ke Lembar Kerja RKJP.`),
                onFinish: () => setAddingRecId(null),
            },
        );
    };

    if (indicators.length === 0 && recommendations.length === 0) {
        return (
            <Surface className="p-6">
                <EmptyState
                    icon={<FileSpreadsheet className="h-7 w-7" />}
                    title="Belum Ada File Rapor Pendidikan yang Diunggah"
                    description="Unggah file Excel resmi Rapor Pendidikan untuk memetakan capaian Merah (Kurang), Kuning (Sedang), dan Hijau (Baik) secara otomatis."
                    action={
                        canMutate ? (
                            <PrimaryButton type="button" onClick={onOpenUploadModal}>
                                <Upload className="mr-1.5 h-4 w-4" />
                                Unggah Excel Rapor Pendidikan
                            </PrimaryButton>
                        ) : undefined
                    }
                />
            </Surface>
        );
    }

    return (
        <div className="space-y-4">
            {/* 4 KPI Capaian */}
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard
                    title="Merah (Kurang)"
                    value={stats.kurang}
                    tone="rose"
                    icon={<AlertCircle />}
                    description="Prioritas pembenahan utama"
                    progress={stats.kurangPct}
                    progressLabel={`${stats.kurangPct}%`}
                />
                <StatCard
                    title="Kuning (Sedang)"
                    value={stats.sedang}
                    tone="amber"
                    icon={<AlertTriangle />}
                    description="Perlu penguatan lanjutan"
                    progress={stats.sedangPct}
                    progressLabel={`${stats.sedangPct}%`}
                />
                <StatCard
                    title="Hijau (Baik)"
                    value={stats.baik}
                    tone="mint"
                    icon={<CheckCircle2 />}
                    description="Pertahankan & tingkatkan"
                    progress={stats.baikPct}
                    progressLabel={`${stats.baikPct}%`}
                />
                <StatCard
                    title="Total Indikator"
                    value={stats.total}
                    tone="violet"
                    icon={<FileSpreadsheet />}
                    description="Dari sheet Laporan Rapor"
                    progress={stats.total > 0 ? 100 : 0}
                    progressLabel={`${prioritasCount} prioritas`}
                />
            </div>

            {/* Panel Analisis AI */}
            <Surface
                title={
                    aiSummary?.configured
                        ? `Analisis & Prioritas AI (${aiSummary.label || 'AI'})`
                        : 'Analisis & Prioritas AI'
                }
                subtitle={
                    aiSummary?.configured && aiSummary.source === 'bendahara'
                        ? `Menggunakan konfigurasi AI Bendahara/Admin (${aiSummary.label || 'AI'})`
                        : plan.file_rapor_original_name
                          ? `Sumber: ${plan.file_rapor_original_name}${plan.tanggal_update_rapor ? ` · ${plan.tanggal_update_rapor}` : ''}`
                          : 'Ringkasan otomatis kondisi Rapor Pendidikan dan arahan benahi'
                }
                icon={
                    <IconTile tone="violet" size="md">
                        <Sparkles />
                    </IconTile>
                }
                badge={
                    aiAnalysis ? (
                        <StatusBadge tone="violet" dot>
                            Tersedia
                        </StatusBadge>
                    ) : undefined
                }
                actions={
                    canMutate && (
                        <div className="flex flex-wrap items-center gap-2">
                            {!hasApiKey && (
                                <Link
                                    href={route('profile.edit')}
                                    className="rounded-xl border border-amber-300 bg-pastel-amber px-3 py-1.5 text-[11px] font-bold text-amber-800 transition hover:brightness-95 dark:border-amber-500/30 dark:bg-amber-500/15 dark:text-amber-300"
                                >
                                    Atur API Key AI di Profil
                                </Link>
                            )}
                            <PrimaryButton
                                type="button"
                                onClick={handleRunAiAnalysis}
                                disabled={aiLoading || !hasApiKey}
                            >
                                <Sparkles className="h-4 w-4" />
                                {aiLoading
                                    ? 'Menganalisis Rapor...'
                                    : aiAnalysis
                                      ? 'Analisis Ulang AI'
                                      : 'Analisis Rapor dengan AI'}
                            </PrimaryButton>
                        </div>
                    )
                }
            >
                {aiLoading ? (
                    <PbdAiLoadingSkeleton
                        label="AI sedang membaca capaian Rapor Pendidikan dan menyusun prioritas pembenahan..."
                        rows={3}
                    />
                ) : aiAnalysis ? (
                    <div className="space-y-4">
                        <div className="rounded-2xl border border-brand-200/70 bg-gradient-to-br from-pastel-lavender/70 via-white to-pastel-sky/40 p-4 text-[12.5px] leading-relaxed text-slate-800 shadow-sm dark:border-brand-400/20 dark:from-brand-500/15 dark:via-[#191627] dark:to-sky/10 dark:text-slate-100">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-2 text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-brand-700 dark:text-lime-300">
                                    <Sparkles className="h-3.5 w-3.5" />
                                    Ringkasan Eksekutif Kondisi Sekolah
                                </span>
                                {plan.ai_analyzed_at && (
                                    <StatusBadge tone="neutral" dot={false}>
                                        Diperbarui
                                    </StatusBadge>
                                )}
                            </div>
                            <p className="font-medium">{aiAnalysis.ringkasan_eksekutif}</p>
                        </div>

                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div className="rounded-2xl border border-rose-200/70 bg-pastel-rose/45 p-4 dark:border-rose-500/20 dark:bg-rose-500/5">
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <h4 className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-rose-700 dark:text-rose-300">
                                        Fokus Masalah Prioritas
                                    </h4>
                                    <StatusBadge tone="danger" dot={false}>
                                        {aiAnalysis.masalah_prioritas.length} temuan
                                    </StatusBadge>
                                </div>
                                <div className="space-y-2.5">
                                    {aiAnalysis.masalah_prioritas.map((m, idx) => (
                                        <div
                                            key={`${m.kode}-${idx}`}
                                            className="rounded-2xl border border-white/90 bg-white/95 p-3.5 shadow-sm transition hover:-translate-y-0.5 dark:border-white/10 dark:bg-[#191627]"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                    <span className="mr-1.5 rounded-lg bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                        {m.kode}
                                                    </span>
                                                    {m.nama}
                                                </span>
                                                <StatusBadge tone={CAPAIAN_META[m.capaian]?.tone || 'danger'} dot>
                                                    {CAPAIAN_META[m.capaian]?.shortLabel || m.capaian} ({m.skor})
                                                </StatusBadge>
                                            </div>
                                            <p className="mt-1.5 text-[11.5px] leading-relaxed text-slate-600 dark:text-slate-300">
                                                {m.alasan_prioritas}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="space-y-4">
                                <div className="rounded-2xl border border-mint/25 bg-pastel-mint/45 p-4 dark:border-mint/20 dark:bg-mint/5">
                                    <h4 className="mb-2.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-300">
                                        Kekuatan Utama Sekolah
                                    </h4>
                                    <ul className="space-y-2 text-[12px] text-slate-700 dark:text-slate-200">
                                        {aiAnalysis.kekuatan_utama.map((k, idx) => (
                                            <li key={idx} className="flex items-start gap-2">
                                                <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-mint" />
                                                <span>{k}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>

                                <div className="rounded-2xl border border-sky/20 bg-pastel-sky/45 p-4 dark:border-sky/20 dark:bg-sky/5">
                                    <h4 className="mb-2.5 flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-sky-700 dark:text-sky-300">
                                        <Compass className="h-3.5 w-3.5" />
                                        Strategi Benahi & Arahan Penganggaran
                                    </h4>
                                    <ol className="space-y-2 text-[12px] text-slate-700 dark:text-slate-200">
                                        {aiAnalysis.strategi_benahi.map((s, idx) => (
                                            <li key={idx} className="flex items-start gap-2">
                                                <span className="sikas-num mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky/15 text-[10px] font-extrabold text-sky-700 dark:bg-sky/25 dark:text-sky-200">
                                                    {idx + 1}
                                                </span>
                                                <span>{s}</span>
                                            </li>
                                        ))}
                                    </ol>
                                    {aiAnalysis.catatan_penganggaran && (
                                        <div className="mt-3 rounded-xl border border-sky/20 bg-white/80 p-3 text-[11.5px] font-semibold text-sky-900 dark:border-white/10 dark:bg-white/[0.04] dark:text-sky-200">
                                            {aiAnalysis.catatan_penganggaran}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 px-5 py-6 text-center text-[12px] font-medium text-slate-500 dark:border-white/10 dark:bg-white/[0.02] dark:text-slate-400">
                        {canMutate
                            ? 'Klik "Analisis Rapor dengan AI" untuk memperoleh ringkasan eksekutif masalah Merah/Kuning dan strategi pembenahan otomatis. Tanpa AI, seluruh data Rapor & Rekomendasi di bawah tetap dapat langsung digunakan.'
                            : 'Belum ada ringkasan analisis AI untuk sesi PBD ini.'}
                    </div>
                )}
            </Surface>

            {/* Eksplorasi Indikator & Rekomendasi Kemendikdasmen (Hybrid Neo-Bento + Excel) */}
            <Surface
                title="Eksplorasi Data Rapor Pendidikan & Rekomendasi PBD"
                subtitle="Struktur kolom mempertahankan format resmi Excel Kemendikdasmen agar tidak membingungkan."
                icon={
                    <IconTile tone="sky" size="md">
                        <FileSpreadsheet />
                    </IconTile>
                }
                actions={
                    <PillTabs
                        value={viewMode}
                        onChange={(k) => setViewMode(k as typeof viewMode)}
                        variant="soft"
                        items={[
                            {
                                key: 'indikator',
                                label: '2. Laporan Rapor',
                                badge: (
                                    <span className="sikas-num rounded-full bg-slate-900/10 px-1.5 py-0.5 text-[10px] font-extrabold leading-none dark:bg-white/15">
                                        {indicators.length}
                                    </span>
                                ),
                            },
                            {
                                key: 'prioritas',
                                label: '2.2 Prioritas',
                                badge: (
                                    <span className="sikas-num rounded-full bg-slate-900/10 px-1.5 py-0.5 text-[10px] font-extrabold leading-none dark:bg-white/15">
                                        {prioritasCount}
                                    </span>
                                ),
                            },
                            {
                                key: 'keseluruhan',
                                label: '2.1 Keseluruhan',
                                badge: (
                                    <span className="sikas-num rounded-full bg-slate-900/10 px-1.5 py-0.5 text-[10px] font-extrabold leading-none dark:bg-white/15">
                                        {keseluruhanCount}
                                    </span>
                                ),
                            },
                        ]}
                    />
                }
            >
                <div className="mb-3.5 flex flex-col gap-2.5 rounded-2xl border border-slate-100 bg-slate-50/75 p-3 lg:flex-row lg:items-center lg:justify-between dark:border-white/10 dark:bg-white/[0.02]">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {[
                            { key: 'all' as const, label: 'Semua Capaian', dot: 'bg-slate-400' },
                            ...CAPAIAN_LEVEL_ORDER.map((level) => ({
                                key: level,
                                label: CAPAIAN_META[level].filterLabel,
                                dot: CAPAIAN_META[level].dotClass,
                            })),
                        ].map((item) => {
                            const isActive = levelFilter === item.key;
                            const count = levelCounts[item.key];
                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    onClick={() => setLevelFilter(item.key)}
                                    className={`inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-[11px] font-extrabold transition ${
                                        isActive
                                            ? 'bg-slate-900 text-white shadow-pill dark:bg-lime-400 dark:text-slate-950'
                                            : 'border border-slate-200/80 bg-white text-slate-600 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <span className={`h-1.5 w-1.5 rounded-full ${item.dot}`} />
                                    <span>{item.label}</span>
                                    <span
                                        className={`sikas-num rounded-full px-1.5 py-0.5 text-[10px] font-extrabold leading-none ${
                                            isActive
                                                ? 'bg-white/20 text-white dark:bg-slate-900/15 dark:text-slate-950'
                                                : 'bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-400'
                                        }`}
                                    >
                                        {count}
                                    </span>
                                </button>
                            );
                        })}

                        {viewMode === 'indikator' && dimensions.length > 0 && (
                            <select
                                value={dimensiFilter}
                                onChange={(e) => setDimensiFilter(e.target.value)}
                                className={`${PBD_SELECT_CLASS} !w-auto !py-1.5 !text-[11px] !font-bold`}
                            >
                                <option value="all">Semua Dimensi</option>
                                {dimensions.map((d) => (
                                    <option key={d} value={d}>
                                        Dimensi {d}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <span className="sikas-num text-[11px] font-bold text-slate-400 dark:text-slate-500">
                            {viewMode === 'indikator'
                                ? `${filteredIndicators.length} dari ${indicators.length} baris`
                                : `${filteredRecommendations.length} rekomendasi`}
                        </span>
                        <div className="relative w-full sm:w-64">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari kode, indikator, atau benahi..."
                                className="w-full rounded-xl border border-slate-200/90 bg-white py-2 pl-8 pr-8 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500"
                            />
                            {searchQuery && (
                                <button
                                    type="button"
                                    onClick={() => setSearchQuery('')}
                                    aria-label="Hapus pencarian"
                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                {viewMode === 'indikator' ? (
                    <div className="sikas-scroll max-h-[70vh] overflow-auto rounded-[20px] border border-slate-200/90 bg-white shadow-inner dark:border-white/10 dark:bg-[#15131F]">
                        <table className="w-full min-w-[1460px] border-collapse text-left text-[11.5px]">
                            <thead className="sticky top-0 z-10 bg-slate-50/95 text-slate-900 shadow-[0_1px_0_0_rgba(203,213,225,1)] backdrop-blur-sm dark:bg-[#1e1b2e]/95 dark:text-slate-100 dark:shadow-[0_1px_0_0_rgba(255,255,255,0.12)]">
                                <tr className="align-top font-extrabold">
                                    <th className="w-[72px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">No</th>
                                    <th className="w-[290px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">Indikator</th>
                                    <th className="w-[175px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">Capaian</th>
                                    <th className="w-[100px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        Skor Rapor {plan.tahun_rapor}
                                    </th>
                                    <th className="w-[280px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">Definisi Capaian</th>
                                    <th className="w-[155px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        Perubahan Skor dari Tahun {plan.tahun_rapor - 1}
                                    </th>
                                    <th className="w-[100px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        Skor Rapor {plan.tahun_rapor - 1}
                                    </th>
                                    <th className="w-[140px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        Peringkat di Kab/Kota
                                    </th>
                                    <th className="w-[140px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        Peringkat secara Nasional
                                    </th>
                                    <th className="w-[140px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">Sumber Data</th>
                                </tr>
                            </thead>
                            <tbody className="text-slate-800 dark:text-slate-200">
                                {filteredIndicators.map((ind) => {
                                    const capaianCellClass = getExcelCapaianCellClass(
                                        ind.capaian_level,
                                        Boolean(ind.capaian_label),
                                    );
                                    const rowBg = ind.is_parent
                                        ? 'bg-slate-50/70 dark:bg-white/[0.02]'
                                        : 'bg-white dark:bg-transparent';

                                    return (
                                        <tr key={ind.id} className={`align-top ${rowBg}`}>
                                            <td className="border border-slate-300 px-2.5 py-2 font-mono text-[11px] font-bold text-slate-900 dark:border-white/15 dark:text-slate-100">
                                                {ind.kode_indikator || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 dark:border-white/15">
                                                <div className={ind.is_parent ? 'font-extrabold text-slate-900 dark:text-white' : 'font-semibold text-slate-900 dark:text-white'}>
                                                    {ind.nama_indikator}
                                                </div>
                                                {ind.deskripsi_indikator && (
                                                    <div className="mt-0.5 whitespace-pre-line text-[11px] leading-snug text-slate-600 dark:text-slate-300">
                                                        {ind.deskripsi_indikator}
                                                    </div>
                                                )}
                                            </td>
                                            <td className={`border border-slate-300 px-2.5 py-2 text-[11px] font-semibold leading-snug dark:border-white/15 ${capaianCellClass}`}>
                                                {ind.capaian_label || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-right font-mono text-[11px] font-bold dark:border-white/15">
                                                {ind.skor_sekarang || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-[11px] leading-snug text-slate-700 dark:border-white/15 dark:text-slate-300">
                                                {ind.definisi_capaian || ''}
                                            </td>
                                            <td
                                                className={`border border-slate-300 px-2.5 py-2 text-[11px] font-semibold dark:border-white/15 ${
                                                    ind.perubahan_arah === 'naik'
                                                        ? 'text-emerald-700 dark:text-emerald-300'
                                                        : ind.perubahan_arah === 'turun'
                                                          ? 'text-rose-700 dark:text-rose-300'
                                                          : 'text-slate-600 dark:text-slate-300'
                                                }`}
                                            >
                                                {ind.perubahan_skor_label || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-right font-mono text-[11px] dark:border-white/15">
                                                {ind.skor_tahun_lalu || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-[11px] dark:border-white/15">
                                                {ind.peringkat_kab_kota || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-[11px] dark:border-white/15">
                                                {ind.peringkat_nasional || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2 text-[11px] dark:border-white/15">
                                                {ind.sumber_data || ''}
                                            </td>
                                        </tr>
                                    );
                                })}
                                {filteredIndicators.length === 0 &&
                                    renderEmptyFilterRow(
                                        10,
                                        'Tidak ada indikator yang sesuai dengan filter.',
                                        hasActiveIndicatorFilter,
                                    )}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="sikas-scroll max-h-[70vh] overflow-auto rounded-[20px] border border-slate-200/90 bg-white shadow-inner dark:border-white/10 dark:bg-[#15131F]">
                        <table className="w-full min-w-[1720px] border-collapse text-left text-[11.5px]">
                            <thead className="sticky top-0 z-10 bg-slate-50/95 text-slate-900 shadow-[0_1px_0_0_rgba(203,213,225,1)] backdrop-blur-sm dark:bg-[#1e1b2e]/95 dark:text-slate-100 dark:shadow-[0_1px_0_0_rgba(255,255,255,0.12)]">
                                <tr className="align-top">
                                    <th rowSpan={2} className="w-[48px] border border-slate-300 px-2 py-2.5 text-center font-extrabold dark:border-white/15">
                                        No
                                    </th>
                                    <th rowSpan={2} className="w-[170px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        <div className="font-extrabold">Identifikasi</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            Indikator prioritas yang menggambarkan kualitas Satdik Anda.
                                        </div>
                                    </th>
                                    <th rowSpan={2} className="w-[125px] border border-slate-300 px-2.5 py-2.5 font-extrabold dark:border-white/15">
                                        Capaian
                                    </th>
                                    <th rowSpan={2} className="w-[72px] border border-slate-300 px-2.5 py-2.5 font-extrabold dark:border-white/15">
                                        Skor
                                    </th>
                                    <th colSpan={2} className="border border-slate-300 px-2.5 py-2 dark:border-white/15">
                                        <div className="font-extrabold">Akar Masalah</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            {viewMode === 'prioritas'
                                                ? 'Indikator yang mempengaruhi capaian indikator prioritas (2 akar masalah utama per indikator prioritas).'
                                                : 'Indikator yang mempengaruhi capaian indikator prioritas'}
                                        </div>
                                    </th>
                                    <th rowSpan={2} className="w-[230px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        <div className="font-extrabold">Kegiatan Benahi</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            Contoh kegiatan yang dapat diterapkan di Satdik Anda.
                                        </div>
                                    </th>
                                    <th rowSpan={2} className="w-[340px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        <div className="font-extrabold">Inspirasi Kegiatan Benahi</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            Contoh kegiatan yang lebih spesifik
                                        </div>
                                    </th>
                                    <th rowSpan={2} className="w-[170px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        <div className="font-extrabold">Tautan Referensi Benahi</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            Kumpulan materi di Rumah Pendidikan.
                                        </div>
                                    </th>
                                    <th rowSpan={2} className="w-[260px] border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                        <div className="font-extrabold">Kegiatan ARKAS</div>
                                        <div className="mt-0.5 text-[10px] font-normal italic leading-snug text-slate-500 dark:text-slate-400">
                                            Padanan nama kegiatan jika Anda ingin menganggarkan kegiatan benahi ke ARKAS.
                                        </div>
                                    </th>
                                    {canMutate && (
                                        <th
                                            rowSpan={2}
                                            className="sticky right-0 z-20 w-[105px] border border-slate-300 bg-slate-50 px-2.5 py-2.5 text-center font-extrabold shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.12)] dark:border-white/15 dark:bg-[#1e1b2e]"
                                        >
                                            Aksi
                                        </th>
                                    )}
                                </tr>
                                <tr className="align-top">
                                    <th className="w-[155px] border border-slate-300 px-2.5 py-2 dark:border-white/15">
                                        <div className="font-extrabold">Level 1</div>
                                        <div className="text-[10px] font-normal italic text-slate-500 dark:text-slate-400">Indikator utama</div>
                                    </th>
                                    <th className="w-[175px] border border-slate-300 px-2.5 py-2 dark:border-white/15">
                                        <div className="font-extrabold">Level 2</div>
                                        <div className="text-[10px] font-normal italic text-slate-500 dark:text-slate-400">
                                            Subindikator akar masalah
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="text-slate-800 dark:text-slate-200">
                                {filteredRecommendations.map((rec) => {
                                    const hasCapaian = Boolean(rec.capaian_label) || rec.capaian_level !== 'tidak_tersedia';
                                    const capaianCellClass = getExcelCapaianCellClass(rec.capaian_level, hasCapaian);
                                    const capaianMeta = CAPAIAN_META[rec.capaian_level] ?? CAPAIAN_META.tidak_tersedia;
                                    const capaianText = rec.capaian_label || (hasCapaian ? capaianMeta.shortLabel : '');
                                    const cleanUrl = rec.tautan_referensi
                                        ? rec.tautan_referensi.replace(/\\+$/, '').trim()
                                        : '';

                                    return (
                                        <tr key={rec.id} className="align-top bg-white hover:bg-slate-50/50 dark:bg-transparent dark:hover:bg-white/[0.02]">
                                            <td className="border border-slate-300 px-2 py-2.5 text-center font-mono font-bold dark:border-white/15">
                                                {rec.no_urut}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2.5 font-bold text-slate-900 dark:border-white/15 dark:text-white">
                                                {rec.identifikasi_nama}
                                            </td>
                                            <td className={`border border-slate-300 px-2.5 py-2.5 text-[11px] font-semibold leading-snug dark:border-white/15 ${capaianCellClass}`}>
                                                {capaianText}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2.5 text-right font-mono font-bold dark:border-white/15">
                                                {rec.skor || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2.5 dark:border-white/15">
                                                {rec.akar_masalah_l1 || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2.5 font-semibold dark:border-white/15">
                                                {rec.akar_masalah_l2 || ''}
                                            </td>
                                            <td className="border border-slate-300 px-2.5 py-2.5 leading-snug dark:border-white/15">
                                                {rec.kegiatan_benahi}
                                            </td>
                                            <td className="whitespace-pre-line border border-slate-300 px-2.5 py-2.5 text-[11px] leading-relaxed text-slate-700 dark:border-white/15 dark:text-slate-300">
                                                {rec.inspirasi_kegiatan_benahi || ''}
                                            </td>
                                            <td className="break-all border border-slate-300 px-2.5 py-2.5 text-[11px] dark:border-white/15">
                                                {cleanUrl ? (
                                                    cleanUrl.startsWith('http') ? (
                                                        <a
                                                            href={cleanUrl}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex items-start gap-1 font-medium text-brand-600 underline hover:text-brand-700 dark:text-lime-300"
                                                        >
                                                            <span>{cleanUrl}</span>
                                                            <ExternalLink className="mt-0.5 h-3 w-3 shrink-0" />
                                                        </a>
                                                    ) : (
                                                        cleanUrl
                                                    )
                                                ) : (
                                                    ''
                                                )}
                                            </td>
                                            <td className="whitespace-pre-line border border-slate-300 px-2.5 py-2.5 text-[11px] leading-relaxed dark:border-white/15">
                                                {rec.kegiatan_arkas_raw ||
                                                    (rec.kegiatan_arkas_list && rec.kegiatan_arkas_list.length > 0
                                                        ? rec.kegiatan_arkas_list.map((a) => `- ${a}`).join('\n')
                                                        : '')}
                                            </td>
                                            {canMutate && (
                                                <td className="sticky right-0 z-10 border border-slate-300 bg-white px-2 py-2.5 text-center shadow-[-4px_0_8px_-4px_rgba(15,23,42,0.08)] dark:border-white/15 dark:bg-[#15131F]">
                                                    <SecondaryButton
                                                        type="button"
                                                        disabled={addingRecId === rec.id}
                                                        onClick={() => handleQuickAddRecommendation(rec)}
                                                        className="!px-2.5 !py-1.5 !text-[11px]"
                                                    >
                                                        <Plus className="mr-1 h-3 w-3" />
                                                        {addingRecId === rec.id ? '...' : 'RKJP'}
                                                    </SecondaryButton>
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                                {filteredRecommendations.length === 0 &&
                                    renderEmptyFilterRow(
                                        canMutate ? 11 : 10,
                                        'Tidak ada data rekomendasi untuk filter yang dipilih.',
                                        hasActiveRecFilter,
                                    )}
                            </tbody>
                        </table>
                    </div>
                )}
            </Surface>
        </div>
    );
}
