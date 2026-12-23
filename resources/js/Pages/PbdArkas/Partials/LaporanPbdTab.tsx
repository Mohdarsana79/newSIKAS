import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import axios from 'axios';
import {
    AlertTriangle,
    BookOpen,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    FileText,
    Printer,
    Save,
    Sparkles,
    Trash2,
    Upload,
    Wand2,
} from 'lucide-react';
import { ChangeEvent, useRef, useState } from 'react';
import {
    formatRupiah,
    type PbdLampiranConfig,
    type PbdPlan,
    type PbdReport,
    type PbdReportPairingSummary,
    type PbdReportSectionKey,
    type PbdReportSections,
} from '../types';
import LaporanSectionEditor from './LaporanSectionEditor';
import PbdCoverStudio from './PbdCoverStudio';

interface LaporanPbdTabProps {
    plan: PbdPlan;
    initialSummary: PbdReportPairingSummary | null;
    canWrite: boolean;
    hasApiKey: boolean;
    onNotify: (type: 'success' | 'error', text: string) => void;
    onGoToTab: (tab: 'rapor' | 'rkjp' | 'arkas') => void;
}

const SECTION_STEPS: { key: PbdReportSectionKey; label: string }[] = [
    { key: 'intro_analysis', label: 'Pendahuluan & Analisis Rapor' },
    { key: 'rkjm', label: 'RKJM 4 Tahun & SWOT' },
    { key: 'rkt_programs', label: 'Matriks & Program RKT' },
    { key: 'monev_closing', label: 'Monev, Risiko & Penutup' },
];

const DEFAULT_LAMPIRAN: PbdLampiranConfig = {
    lampiran_1: true,
    lampiran_2: true,
    lampiran_3: true,
    lampiran_4: true,
    lampiran_5: true,
    lampiran_6: true,
};

const LAMPIRAN_LABELS: { key: keyof PbdLampiranConfig; title: string; num: number }[] = [
    { key: 'lampiran_1', num: 1, title: 'Data Lengkap Rapor Pendidikan' },
    { key: 'lampiran_2', num: 2, title: 'Rekomendasi Keseluruhan PBD' },
    { key: 'lampiran_3', num: 3, title: 'Lembar Kerja RKJP' },
    { key: 'lampiran_4', num: 4, title: 'Lembar Kerja Rancangan ARKAS' },
    { key: 'lampiran_5', num: 5, title: 'Instrumen Refleksi & Daftar Hadir' },
    { key: 'lampiran_6', num: 6, title: 'Berita Acara Penyusunan PBD' },
];

const INPUT_CLS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-[12px] text-slate-800 shadow-sm transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-200/50 disabled:bg-slate-100 disabled:text-slate-500 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100';

export default function LaporanPbdTab({
    plan,
    initialSummary,
    canWrite,
    hasApiKey,
    onNotify,
    onGoToTab,
}: LaporanPbdTabProps) {
    const isFinal = plan.status === 'final';
    const canEdit = canWrite && !isFinal;
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const [summary, setSummary] = useState<PbdReportPairingSummary | null>(initialSummary);
    const [dapodikName, setDapodikName] = useState<string | null>(plan.dapodik_file_original_name ?? null);
    const [dapodikDate, setDapodikDate] = useState<string | null>(plan.dapodik_downloaded_at ?? null);
    const [uploadingDapodik, setUploadingDapodik] = useState(false);

    const [report, setReport] = useState<PbdReport | null>(plan.report ?? null);
    const [sections, setSections] = useState<PbdReportSections>(plan.report?.sections_json ?? {});
    const [lampiran, setLampiran] = useState<PbdLampiranConfig>({
        ...DEFAULT_LAMPIRAN,
        ...(plan.report?.lampiran_config_json ?? {}),
    });

    const [meta, setMeta] = useState({
        tahun_rkjm_mulai: String(plan.report?.tahun_rkjm_mulai ?? plan.tahun_perencanaan),
        tahun_rkjm_selesai: String(plan.report?.tahun_rkjm_selesai ?? plan.tahun_perencanaan + 3),
        tahun_ajaran_label:
            plan.report?.tahun_ajaran_label ??
            `${plan.tahun_perencanaan - 1}/${plan.tahun_perencanaan} – ${plan.tahun_perencanaan}/${plan.tahun_perencanaan + 1}`,
        nama_dinas_kabupaten: plan.report?.nama_dinas_kabupaten ?? 'Dinas Pendidikan dan Kebudayaan',
        pengawas_nama: plan.report?.pengawas_nama ?? '',
        pengawas_nip: plan.report?.pengawas_nip ?? '',
        kadis_nama: plan.report?.kadis_nama ?? '',
        kadis_nip: plan.report?.kadis_nip ?? '',
    });

    const [savingMeta, setSavingMeta] = useState(false);
    const [savingSections, setSavingSections] = useState(false);
    const [generatingTemplate, setGeneratingTemplate] = useState(false);
    const [busySection, setBusySection] = useState<string | null>(null);
    const [aiProgress, setAiProgress] = useState<{ active: boolean; current: number; total: number; label: string }>({
        active: false,
        current: 0,
        total: SECTION_STEPS.length,
        label: '',
    });

    const readiness = summary?.readiness;
    const canGenerate = Boolean(readiness?.can_generate);

    const applyServerReport = (nextReport: PbdReport) => {
        setReport(nextReport);
        if (nextReport.sections_json) {
            setSections(nextReport.sections_json);
        }
        if (nextReport.lampiran_config_json) {
            setLampiran({ ...DEFAULT_LAMPIRAN, ...nextReport.lampiran_config_json });
        }
    };

    const handleUploadDapodik = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !canEdit) return;
        setUploadingDapodik(true);
        try {
            const fd = new FormData();
            fd.append('file', file);
            const res = await axios.post(route('pbd-arkas.dapodik.upload', plan.id), fd, {
                headers: { Accept: 'application/json', 'Content-Type': 'multipart/form-data' },
            });
            setSummary(res.data.pairing_summary);
            setDapodikName(res.data.dapodik_file_original_name);
            setDapodikDate(res.data.dapodik_downloaded_at);
            onNotify('success', res.data.message || 'Profil Dapodik berhasil diunggah.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal mengunggah Excel Profil Dapodik.');
        } finally {
            setUploadingDapodik(false);
            if (fileInputRef.current) fileInputRef.current.value = '';
        }
    };

    const handleDeleteDapodik = async () => {
        if (!canEdit) return;
        try {
            const res = await axios.delete(route('pbd-arkas.dapodik.destroy', plan.id), {
                headers: { Accept: 'application/json' },
            });
            setSummary(res.data.pairing_summary);
            setDapodikName(null);
            setDapodikDate(null);
            onNotify('success', res.data.message || 'Profil Dapodik dihapus.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal menghapus Profil Dapodik.');
        }
    };

    const handleSaveMeta = async (lampiranOverride?: PbdLampiranConfig) => {
        if (!canEdit) return;
        setSavingMeta(true);
        try {
            const res = await axios.patch(
                route('pbd-arkas.report.update', plan.id),
                {
                    tahun_rkjm_mulai: Number(meta.tahun_rkjm_mulai) || plan.tahun_perencanaan,
                    tahun_rkjm_selesai: Number(meta.tahun_rkjm_selesai) || plan.tahun_perencanaan + 3,
                    tahun_ajaran_label: meta.tahun_ajaran_label,
                    nama_dinas_kabupaten: meta.nama_dinas_kabupaten,
                    pengawas_nama: meta.pengawas_nama,
                    pengawas_nip: meta.pengawas_nip,
                    kadis_nama: meta.kadis_nama,
                    kadis_nip: meta.kadis_nip,
                    lampiran_config_json: lampiranOverride ?? lampiran,
                },
                { headers: { Accept: 'application/json' } },
            );
            applyServerReport(res.data.report);
            onNotify('success', res.data.message || 'Pengaturan laporan disimpan.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal menyimpan pengaturan laporan.');
        } finally {
            setSavingMeta(false);
        }
    };

    const handleToggleLampiran = (key: keyof PbdLampiranConfig) => {
        const next = { ...lampiran, [key]: !lampiran[key] };
        setLampiran(next);
        if (canEdit) {
            axios
                .patch(route('pbd-arkas.report.update', plan.id), { lampiran_config_json: next }, { headers: { Accept: 'application/json' } })
                .then((res) => setReport(res.data.report))
                .catch(() => {});
        }
    };

    const handleGenerateTemplate = async (sectionKey?: PbdReportSectionKey) => {
        if (!canEdit || !canGenerate) return;
        if (sectionKey) setBusySection(sectionKey);
        else setGeneratingTemplate(true);
        try {
            const res = await axios.post(
                route('pbd-arkas.report.generate-template', plan.id),
                sectionKey ? { section_key: sectionKey } : {},
                { headers: { Accept: 'application/json' } },
            );
            applyServerReport(res.data.report);
            onNotify('success', res.data.message || 'Laporan berhasil disusun dari Template Sistem.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal menyusun laporan dari Template Sistem.');
        } finally {
            setGeneratingTemplate(false);
            setBusySection(null);
        }
    };

    const handleGenerateAiSection = async (sectionKey: PbdReportSectionKey) => {
        if (!canEdit || !canGenerate || !hasApiKey) return;
        setBusySection(sectionKey);
        try {
            const res = await axios.post(
                route('pbd-arkas.report.generate-ai-section', plan.id),
                { section_key: sectionKey },
                { headers: { Accept: 'application/json' } },
            );
            applyServerReport(res.data.report);
            onNotify('success', res.data.message || 'Seksi laporan berhasil digenerate dengan AI.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal generate seksi laporan dengan AI.');
        } finally {
            setBusySection(null);
        }
    };

    const handleGenerateAllAi = async () => {
        if (!canEdit || !canGenerate || !hasApiKey) return;
        setAiProgress({ active: true, current: 0, total: SECTION_STEPS.length, label: 'Memulai penyusunan AI...' });
        let failed = false;

        for (let i = 0; i < SECTION_STEPS.length; i++) {
            const step = SECTION_STEPS[i];
            setAiProgress({ active: true, current: i + 1, total: SECTION_STEPS.length, label: step.label });
            setBusySection(step.key);
            try {
                const res = await axios.post(
                    route('pbd-arkas.report.generate-ai-section', plan.id),
                    { section_key: step.key },
                    { headers: { Accept: 'application/json' } },
                );
                applyServerReport(res.data.report);
            } catch (err: any) {
                failed = true;
                onNotify('error', `Berhenti di tahap "${step.label}": ${err?.response?.data?.message || 'Kesalahan AI'}`);
                break;
            }
        }

        setBusySection(null);
        setAiProgress({ active: false, current: 0, total: SECTION_STEPS.length, label: '' });
        if (!failed) {
            onNotify('success', 'Seluruh 4 seksi Laporan PBD, RKJM, dan RKTS berhasil digenerate dengan AI!');
        }
    };

    const handleSaveSections = async () => {
        if (!canEdit) return;
        setSavingSections(true);
        try {
            const res = await axios.patch(
                route('pbd-arkas.report.update', plan.id),
                { sections_json: sections },
                { headers: { Accept: 'application/json' } },
            );
            applyServerReport(res.data.report);
            onNotify('success', 'Isi laporan berhasil disimpan.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal menyimpan isi laporan.');
        } finally {
            setSavingSections(false);
        }
    };

    const lampiranQueryString = LAMPIRAN_LABELS.filter((l) => lampiran[l.key])
        .map((l) => l.num)
        .join(',');

    const exportUrl = (docType: 'pbd' | 'rkjm' | 'rkts', format: 'docx' | 'pdf') => {
        const base = route('pbd-arkas.report.export', { plan: plan.id, docType, format });
        if (docType === 'pbd') {
            return `${base}?lampiran=${encodeURIComponent(lampiranQueryString)}`;
        }
        return base;
    };

    return (
        <div className="space-y-4">
            {/* PANEL 1: Kesiapan Prasyarat & Upload Profil Dapodik */}
            <Surface
                title="1. Kesiapan Data & Upload Profil Sekolah Dapodik"
                subtitle="Sistem otomatis membedah 7 sheet Excel Dapodik dan memadukannya dengan Rapor Pendidikan, RKJP & ARKAS."
                icon={
                    <IconTile tone="sky" size="md">
                        <FileSpreadsheet />
                    </IconTile>
                }
                actions={
                    canEdit && (
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept=".xlsx,.xls"
                                className="hidden"
                                onChange={handleUploadDapodik}
                            />
                            <SecondaryButton
                                type="button"
                                disabled={uploadingDapodik}
                                onClick={() => fileInputRef.current?.click()}
                            >
                                <Upload className="mr-1.5 h-3.5 w-3.5" />
                                {uploadingDapodik ? 'Membedah Excel...' : dapodikName ? 'Ganti Excel Dapodik' : 'Upload Profil Dapodik'}
                            </SecondaryButton>
                            {dapodikName && (
                                <button
                                    type="button"
                                    onClick={handleDeleteDapodik}
                                    className="inline-flex h-9 items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 text-[11px] font-bold text-rose-700 transition hover:bg-rose-100 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                    Hapus
                                </button>
                            )}
                        </div>
                    )
                }
            >
                <div className="space-y-3.5">
                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            {
                                ok: Boolean(readiness?.has_rapor),
                                title: 'Rapor Pendidikan',
                                desc: `${readiness?.rapor_count ?? 0} indikator`,
                                tab: 'rapor' as const,
                                required: true,
                            },
                            {
                                ok: Boolean(readiness?.has_rkjp),
                                title: 'Lembar Kerja RKJP',
                                desc: `${readiness?.rkjp_count ?? 0} item`,
                                tab: 'rkjp' as const,
                                required: true,
                            },
                            {
                                ok: Boolean(readiness?.has_arkas),
                                title: 'Lembar Kerja ARKAS',
                                desc: `${readiness?.arkas_count ?? 0} baris • ${formatRupiah(summary?.grand_total ?? 0)}`,
                                tab: 'arkas' as const,
                                required: true,
                            },
                            {
                                ok: Boolean(readiness?.has_dapodik),
                                title: 'Profil Dapodik (.xlsx)',
                                desc: dapodikName ? `${dapodikName}${dapodikDate ? ` • ${dapodikDate}` : ''}` : 'Fallback Profil SIKAS',
                                tab: null,
                                required: false,
                            },
                        ].map((item) => (
                            <div
                                key={item.title}
                                className={`flex items-start gap-2.5 rounded-2xl border p-3 ${
                                    item.ok
                                        ? 'border-emerald-200/80 bg-emerald-50/70 dark:border-emerald-500/25 dark:bg-emerald-500/10'
                                        : item.required
                                          ? 'border-rose-200/80 bg-rose-50/70 dark:border-rose-500/25 dark:bg-rose-500/10'
                                          : 'border-amber-200/80 bg-amber-50/60 dark:border-amber-500/25 dark:bg-amber-500/10'
                                }`}
                            >
                                {item.ok ? (
                                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" />
                                ) : (
                                    <AlertTriangle
                                        className={`mt-0.5 h-4 w-4 shrink-0 ${
                                            item.required ? 'text-rose-600 dark:text-rose-300' : 'text-amber-600 dark:text-amber-300'
                                        }`}
                                    />
                                )}
                                <div className="min-w-0 flex-1">
                                    <p className="text-[12px] font-extrabold text-slate-900 dark:text-white">{item.title}</p>
                                    <p className="truncate text-[11px] font-medium text-slate-600 dark:text-slate-300" title={item.desc}>
                                        {item.desc}
                                    </p>
                                    {!item.ok && item.tab && (
                                        <button
                                            type="button"
                                            onClick={() => onGoToTab(item.tab!)}
                                            className="mt-1 text-[11px] font-extrabold text-brand-600 hover:underline dark:text-lime-300"
                                        >
                                            Lengkapi di Tab {item.tab === 'rapor' ? '1' : item.tab === 'rkjp' ? '2' : '3'} →
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>

                    {summary && (
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                            {[
                                { label: 'PTK', val: `${summary.counts.ptk} orang` },
                                { label: 'Peserta Didik', val: `${summary.counts.murid} murid` },
                                { label: 'Rombel', val: `${summary.counts.rombel} kelas` },
                                { label: 'Prasarana', val: `${summary.counts.prasarana} ruang` },
                                { label: 'Sarana Tidak Laik', val: `${summary.counts.sarana_tidak_laik} unit` },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-slate-100 bg-slate-50/80 px-3 py-2 text-center dark:border-white/10 dark:bg-white/[0.02]"
                                >
                                    <p className="text-[9.5px] font-extrabold uppercase tracking-wider text-slate-400">{stat.label}</p>
                                    <p className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">{stat.val}</p>
                                </div>
                            ))}
                        </div>
                    )}

                    {summary?.validation_notes && summary.validation_notes.length > 0 && (
                        <div className="rounded-2xl border border-amber-200/80 bg-amber-50/75 p-3 text-[11.5px] text-amber-950 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100">
                            <p className="mb-1 flex items-center gap-1.5 font-extrabold">
                                <AlertTriangle className="h-3.5 w-3.5" />
                                Catatan Validasi Otomatis Dapodik ({summary.validation_notes.length} temuan):
                            </p>
                            <ul className="list-disc space-y-0.5 pl-5">
                                {summary.validation_notes.map((n, idx) => (
                                    <li key={idx}>{n}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </Surface>

            {/* PANEL 2: Mode Penyusunan & Pengesahan Tambahan */}
            <Surface
                title="2. Penyusunan Laporan & Pengesahan Pejabat"
                subtitle="Pilih mode penyusunan (Template Sistem instan atau AI 4 tahap) dan lengkapi pejabat pengesahan."
                icon={
                    <IconTile tone="violet" size="md">
                        <Wand2 />
                    </IconTile>
                }
                actions={
                    report && (
                        <StatusBadge tone={report.generation_mode === 'ai' ? 'violet' : report.generation_mode === 'hybrid' ? 'warning' : 'success'} dot>
                            {report.generation_mode === 'ai'
                                ? 'AI Lengkap'
                                : report.generation_mode === 'hybrid'
                                  ? 'Hybrid (AI + Template)'
                                  : 'Template Sistem'}
                        </StatusBadge>
                    )
                }
            >
                <div className="space-y-4">
                    {!canGenerate && (
                        <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-[12px] font-semibold text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                            Prasyarat belum lengkap: {readiness?.missing_requirements.join(', ')}. Lengkapi Tab RKJP &amp; ARKAS terlebih dahulu sebelum menyusun atau mengunduh laporan.
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-2.5">
                        <SecondaryButton
                            type="button"
                            disabled={!canEdit || !canGenerate || generatingTemplate || aiProgress.active}
                            onClick={() => handleGenerateTemplate()}
                        >
                            <FileText className="mr-1.5 h-4 w-4" />
                            {generatingTemplate ? 'Menyusun Template...' : 'Susun dengan Template Sistem'}
                        </SecondaryButton>
                        <PrimaryButton
                            type="button"
                            disabled={!canEdit || !canGenerate || !hasApiKey || aiProgress.active || generatingTemplate}
                            onClick={handleGenerateAllAi}
                        >
                            <Sparkles className="mr-1.5 h-4 w-4" />
                            {aiProgress.active
                                ? `AI Tahap ${aiProgress.current}/${aiProgress.total}...`
                                : 'Generate Semua dengan AI (4 Tahap)'}
                        </PrimaryButton>
                        {!hasApiKey && (
                            <span className="text-[11px] font-semibold text-amber-700 dark:text-amber-300">
                                API Key AI belum diatur — gunakan Template Sistem atau atur AI di Profil Akun.
                            </span>
                        )}
                    </div>

                    {aiProgress.active && (
                        <div className="space-y-1.5 rounded-xl border border-brand-200 bg-pastel-lavender/40 p-3 dark:border-brand-400/30 dark:bg-brand-500/10">
                            <div className="flex justify-between text-[11px] font-bold text-brand-800 dark:text-brand-200">
                                <span>Menyusun: {aiProgress.label}</span>
                                <span>
                                    {aiProgress.current}/{aiProgress.total}
                                </span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full bg-white/80 dark:bg-white/10">
                                <div
                                    className="h-full rounded-full bg-brand-600 transition-all duration-300"
                                    style={{ width: `${(aiProgress.current / aiProgress.total) * 100}%` }}
                                />
                            </div>
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-3 rounded-2xl border border-slate-100 bg-slate-50/75 p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-white/10 dark:bg-white/[0.02]">
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">RKJM Mulai</label>
                            <input type="number" disabled={!canEdit} className={INPUT_CLS} value={meta.tahun_rkjm_mulai} onChange={(e) => setMeta({ ...meta, tahun_rkjm_mulai: e.target.value })} />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">RKJM Selesai</label>
                            <input type="number" disabled={!canEdit} className={INPUT_CLS} value={meta.tahun_rkjm_selesai} onChange={(e) => setMeta({ ...meta, tahun_rkjm_selesai: e.target.value })} />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">Tahun Ajaran (Cover)</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.tahun_ajaran_label} onChange={(e) => setMeta({ ...meta, tahun_ajaran_label: e.target.value })} />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">Nama Dinas Kab/Kota</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.nama_dinas_kabupaten} onChange={(e) => setMeta({ ...meta, nama_dinas_kabupaten: e.target.value })} />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">Nama Pengawas Sekolah</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.pengawas_nama} onChange={(e) => setMeta({ ...meta, pengawas_nama: e.target.value })} placeholder="Opsional" />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">NIP Pengawas</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.pengawas_nip} onChange={(e) => setMeta({ ...meta, pengawas_nip: e.target.value })} placeholder="Opsional" />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">Nama Kepala Dinas</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.kadis_nama} onChange={(e) => setMeta({ ...meta, kadis_nama: e.target.value })} placeholder="Opsional" />
                        </div>
                        <div>
                            <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">NIP Kepala Dinas</label>
                            <input disabled={!canEdit} className={INPUT_CLS} value={meta.kadis_nip} onChange={(e) => setMeta({ ...meta, kadis_nip: e.target.value })} placeholder="Opsional" />
                        </div>
                        {canEdit && (
                            <div className="flex justify-end sm:col-span-2 lg:col-span-4">
                                <SecondaryButton type="button" disabled={savingMeta} onClick={() => handleSaveMeta()}>
                                    <Save className="mr-1.5 h-3.5 w-3.5" />
                                    {savingMeta ? 'Menyimpan...' : 'Simpan Pengaturan Periode & Pejabat'}
                                </SecondaryButton>
                            </div>
                        )}
                    </div>
                </div>
            </Surface>

            {/* PANEL 2.5: Studio Cover Interaktif */}
            <PbdCoverStudio
                plan={plan}
                report={report}
                summary={summary}
                rkjmMulai={Number(meta.tahun_rkjm_mulai) || plan.tahun_perencanaan}
                rkjmSelesai={Number(meta.tahun_rkjm_selesai) || plan.tahun_perencanaan + 3}
                tahunAjaranLabel={meta.tahun_ajaran_label}
                namaDinas={meta.nama_dinas_kabupaten}
                canEdit={canEdit}
                onReportUpdated={applyServerReport}
                onCoverReadyChange={(ready) =>
                    setSummary((prev) =>
                        prev
                            ? {
                                  ...prev,
                                  cover_assets: {
                                      logo_daerah_data_uri: prev.cover_assets?.logo_daerah_data_uri ?? null,
                                      logo_sekolah_data_uri: prev.cover_assets?.logo_sekolah_data_uri ?? null,
                                      foto_sekolah_data_uri: prev.cover_assets?.foto_sekolah_data_uri ?? null,
                                      cover_images_ready: ready,
                                  },
                              }
                            : prev,
                    )
                }
                onNotify={onNotify}
            />

            {/* PANEL 3: 3 Kartu Export Mandiri (PBD, RKJM, RKTS) */}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                {[
                    {
                        type: 'pbd' as const,
                        title: 'Laporan PBD Lengkap',
                        desc: 'Cover, Pengesahan, BAB I–VI (Profil Dapodik, Analisis Rapor + Grafik, IRB, RKJM, RKTS/RKAS, Monev, Penutup) & Lampiran pilihan.',
                        tone: 'violet' as const,
                    },
                    {
                        type: 'rkjm' as const,
                        title: `Laporan RKJM (${meta.tahun_rkjm_mulai}–${meta.tahun_rkjm_selesai})`,
                        desc: 'Dokumen mandiri 4 tahun: Profil Sekolah, Analisis & SWOT, Visi/Misi/Tujuan, Sasaran 4 Tahun, Peta Jalan Program & Arah Anggaran.',
                        tone: 'sky' as const,
                    },
                    {
                        type: 'rkts' as const,
                        title: `Laporan RKTS / RKT (${plan.tahun_perencanaan})`,
                        desc: 'Dokumen tahunan: Profil, Ringkasan Prioritas PBD, Matriks & Lembar Program, Rancangan RKAS, Uji Batas BOS, Kas Bulanan & Kalender.',
                        tone: 'mint' as const,
                    },
                ].map((doc) => (
                    <div key={doc.type} className="sikas-card flex flex-col justify-between gap-4 p-4">
                        <div className="space-y-2">
                            <div className="flex items-center gap-2.5">
                                <IconTile tone={doc.tone} size="sm">
                                    <BookOpen />
                                </IconTile>
                                <h3 className="text-[14px] font-extrabold text-slate-900 dark:text-white">{doc.title}</h3>
                            </div>
                            <p className="text-[11.5px] leading-relaxed text-slate-600 dark:text-slate-300">{doc.desc}</p>

                            {doc.type === 'pbd' && (
                                <div className="mt-2 rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-white/10 dark:bg-white/[0.02]">
                                    <p className="mb-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                                        Sertakan Lampiran:
                                    </p>
                                    <div className="grid grid-cols-2 gap-1.5">
                                        {LAMPIRAN_LABELS.map((l) => (
                                            <label key={l.key} className="flex cursor-pointer items-center gap-1.5 text-[11px] font-medium text-slate-700 dark:text-slate-300">
                                                <input
                                                    type="checkbox"
                                                    checked={lampiran[l.key]}
                                                    onChange={() => handleToggleLampiran(l.key)}
                                                    className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                                />
                                                <span className="truncate" title={l.title}>
                                                    Lamp. {l.num}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            {canGenerate ? (
                                <>
                                    <a
                                        href={exportUrl(doc.type, 'docx')}
                                        className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-brand-200 bg-pastel-lavender/60 px-3 py-2 text-[11.5px] font-extrabold text-brand-800 transition hover:bg-pastel-lavender dark:border-brand-400/30 dark:bg-brand-500/15 dark:text-brand-200"
                                    >
                                        <Download className="h-3.5 w-3.5" />
                                        Word (.docx)
                                    </a>
                                    <a
                                        href={exportUrl(doc.type, 'pdf')}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-900 px-3 py-2 text-[11.5px] font-extrabold text-white transition hover:bg-slate-800 dark:border-lime-400/30 dark:bg-lime-400 dark:text-slate-900"
                                    >
                                        <Printer className="h-3.5 w-3.5" />
                                        PDF (.pdf)
                                    </a>
                                </>
                            ) : (
                                <span className="col-span-2 rounded-xl bg-slate-100 py-2 text-center text-[11px] font-bold text-slate-400 dark:bg-white/5">
                                    Lengkapi prasyarat untuk mengunduh
                                </span>
                            )}
                        </div>
                    </div>
                ))}
            </div>

            {/* Ringkasan Uji Batas Komponen BOS */}
            {summary && summary.uji_batas_komponen.length > 0 && (
                <Surface
                    title="Uji Batas Komponen Dana BOSP (Otomatis dari Tab ARKAS)"
                    subtitle={`Total Rancangan RKAS: ${formatRupiah(summary.grand_total)}`}
                >
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[540px] text-left text-[12px]">
                            <thead>
                                <tr className="border-b border-slate-200 text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:border-white/10">
                                    <th className="py-2 pr-3">Komponen</th>
                                    <th className="py-2 pr-3">Ketentuan</th>
                                    <th className="py-2 pr-3 text-right">Anggaran</th>
                                    <th className="py-2 pr-3 text-center">Persentase</th>
                                    <th className="py-2 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                {summary.uji_batas_komponen.map((row) => (
                                    <tr key={row.komponen}>
                                        <td className="py-2.5 pr-3 font-bold text-slate-800 dark:text-slate-100">{row.komponen}</td>
                                        <td className="py-2.5 pr-3 text-slate-600 dark:text-slate-300">{row.ketentuan}</td>
                                        <td className="sikas-num py-2.5 pr-3 text-right font-bold">{formatRupiah(row.anggaran)}</td>
                                        <td className="sikas-num py-2.5 pr-3 text-center font-bold">{row.persentase.toFixed(1)}%</td>
                                        <td className="py-2.5 text-center">
                                            <StatusBadge tone={row.memenuhi ? 'success' : 'warning'} dot={false}>
                                                {row.hasil}
                                            </StatusBadge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Surface>
            )}

            {/* PANEL 4: Editor Terstruktur 4 Seksi */}
            {report && (
                <LaporanSectionEditor
                    sections={sections}
                    aiGeneratedSections={report.ai_generated_sections ?? []}
                    canEdit={canEdit}
                    hasApiKey={hasApiKey}
                    saving={savingSections}
                    busySection={busySection}
                    onChange={setSections}
                    onSave={handleSaveSections}
                    onRegenerateTemplate={(k) => handleGenerateTemplate(k)}
                    onRegenerateAi={(k) => handleGenerateAiSection(k)}
                />
            )}
        </div>
    );
}
