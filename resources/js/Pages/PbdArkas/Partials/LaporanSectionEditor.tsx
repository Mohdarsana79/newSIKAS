import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { RefreshCw, Save, Sparkles } from 'lucide-react';
import { useState } from 'react';
import type { PbdReportSectionKey, PbdReportSections } from '../types';

interface LaporanSectionEditorProps {
    sections: PbdReportSections;
    aiGeneratedSections: PbdReportSectionKey[];
    canEdit: boolean;
    hasApiKey: boolean;
    saving: boolean;
    busySection: string | null;
    onChange: (updated: PbdReportSections) => void;
    onSave: () => void;
    onRegenerateTemplate: (sectionKey: PbdReportSectionKey) => void;
    onRegenerateAi: (sectionKey: PbdReportSectionKey) => void;
}

const SECTION_TABS: { key: PbdReportSectionKey; label: string }[] = [
    { key: 'intro_analysis', label: 'Pengantar & Analisis' },
    { key: 'rkjm', label: 'RKJM 4 Tahun' },
    { key: 'rkt_programs', label: 'Program RKT' },
    { key: 'monev_closing', label: 'Monev & Penutup' },
];

const TEXTAREA_CLS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3 py-2 text-[12px] leading-relaxed text-slate-800 shadow-sm transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-200/50 disabled:bg-slate-100 disabled:text-slate-500 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100 dark:disabled:bg-white/[0.02]';

const INPUT_CLS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3 py-1.5 text-[12px] text-slate-800 shadow-sm transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-200/50 disabled:bg-slate-100 disabled:text-slate-500 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100';

const linesToArray = (value: string): string[] =>
    value
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

const arrayToLines = (arr?: string[]): string => (arr ?? []).join('\n');

export default function LaporanSectionEditor({
    sections,
    aiGeneratedSections,
    canEdit,
    hasApiKey,
    saving,
    busySection,
    onChange,
    onSave,
    onRegenerateTemplate,
    onRegenerateAi,
}: LaporanSectionEditorProps) {
    const [activeSection, setActiveSection] = useState<PbdReportSectionKey>('intro_analysis');
    const isAi = aiGeneratedSections.includes(activeSection);

    const updateIntro = (patch: Partial<NonNullable<PbdReportSections['intro_analysis']>>) => {
        onChange({ ...sections, intro_analysis: { ...(sections.intro_analysis ?? {}), ...patch } });
    };

    const updateRkjm = (patch: Partial<NonNullable<PbdReportSections['rkjm']>>) => {
        onChange({ ...sections, rkjm: { ...(sections.rkjm ?? {}), ...patch } });
    };

    const updateRkt = (patch: Partial<NonNullable<PbdReportSections['rkt_programs']>>) => {
        onChange({ ...sections, rkt_programs: { ...(sections.rkt_programs ?? {}), ...patch } });
    };

    const updateMonev = (patch: Partial<NonNullable<PbdReportSections['monev_closing']>>) => {
        onChange({ ...sections, monev_closing: { ...(sections.monev_closing ?? {}), ...patch } });
    };

    return (
        <Surface
            title="Editor Terstruktur Isi Laporan"
            subtitle="Tinjau dan sunting narasi per bagian sebelum mengunduh Word (.docx) atau PDF (.pdf)."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge tone={isAi ? 'violet' : 'neutral'} dot={false}>
                        {isAi ? 'Sumber: AI' : 'Sumber: Template / Manual'}
                    </StatusBadge>
                    {canEdit && (
                        <>
                            <SecondaryButton
                                type="button"
                                disabled={Boolean(busySection)}
                                onClick={() => onRegenerateTemplate(activeSection)}
                            >
                                <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${busySection === activeSection ? 'animate-spin' : ''}`} />
                                Reset Template
                            </SecondaryButton>
                            <SecondaryButton
                                type="button"
                                disabled={!hasApiKey || Boolean(busySection)}
                                onClick={() => onRegenerateAi(activeSection)}
                            >
                                <Sparkles className="mr-1.5 h-3.5 w-3.5 text-brand-500" />
                                Regenerate AI
                            </SecondaryButton>
                            <PrimaryButton type="button" disabled={saving || Boolean(busySection)} onClick={onSave}>
                                <Save className="mr-1.5 h-3.5 w-3.5" />
                                {saving ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </PrimaryButton>
                        </>
                    )}
                </div>
            }
        >
            <div className="space-y-4">
                <div className="flex flex-wrap gap-2 border-b border-slate-100 pb-3 dark:border-white/10">
                    {SECTION_TABS.map((tab) => {
                        const selected = activeSection === tab.key;
                        const tabAi = aiGeneratedSections.includes(tab.key);
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveSection(tab.key)}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-[12px] font-bold transition ${
                                    selected
                                        ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-900'
                                        : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                }`}
                            >
                                {tab.label}
                                {tabAi && (
                                    <Sparkles className={`h-3 w-3 ${selected ? 'text-lime-300 dark:text-slate-900' : 'text-brand-500'}`} />
                                )}
                            </button>
                        );
                    })}
                </div>

                {activeSection === 'intro_analysis' && (
                    <div className="space-y-4">
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Kata Pengantar (1 baris = 1 paragraf)
                            </label>
                            <textarea
                                rows={4}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={arrayToLines(sections.intro_analysis?.kata_pengantar)}
                                onChange={(e) => updateIntro({ kata_pengantar: linesToArray(e.target.value) })}
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Latar Belakang BAB I (1 baris = 1 paragraf)
                            </label>
                            <textarea
                                rows={4}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={arrayToLines(sections.intro_analysis?.latar_belakang)}
                                onChange={(e) => updateIntro({ latar_belakang: linesToArray(e.target.value) })}
                            />
                        </div>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Tujuan PBD (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.intro_analysis?.tujuan_pbd)}
                                    onChange={(e) => updateIntro({ tujuan_pbd: linesToArray(e.target.value) })}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Manfaat PBD (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.intro_analysis?.manfaat_pbd)}
                                    onChange={(e) => updateIntro({ manfaat_pbd: linesToArray(e.target.value) })}
                                />
                            </div>
                        </div>
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Dasar Hukum (1 baris = 1 regulasi)
                            </label>
                            <textarea
                                rows={4}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={arrayToLines(sections.intro_analysis?.dasar_hukum)}
                                onChange={(e) => updateIntro({ dasar_hukum: linesToArray(e.target.value) })}
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Catatan Validasi Data Dapodik
                            </label>
                            <textarea
                                rows={3}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={arrayToLines(sections.intro_analysis?.catatan_validasi_dapodik)}
                                onChange={(e) => updateIntro({ catatan_validasi_dapodik: linesToArray(e.target.value) })}
                            />
                        </div>
                    </div>
                )}

                {activeSection === 'rkjm' && (
                    <div className="space-y-4">
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Visi Sekolah (Rancangan)
                            </label>
                            <textarea
                                rows={2}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={sections.rkjm?.visi ?? ''}
                                onChange={(e) => updateRkjm({ visi: e.target.value })}
                            />
                        </div>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Misi (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.rkjm?.misi)}
                                    onChange={(e) => updateRkjm({ misi: linesToArray(e.target.value) })}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Tujuan Empat Tahun (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.rkjm?.tujuan_empat_tahun)}
                                    onChange={(e) => updateRkjm({ tujuan_empat_tahun: linesToArray(e.target.value) })}
                                />
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {(['kekuatan', 'kelemahan', 'peluang', 'ancaman'] as const).map((quad) => (
                                <div key={quad}>
                                    <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        SWOT — {quad}
                                    </label>
                                    <textarea
                                        rows={3}
                                        disabled={!canEdit}
                                        className={TEXTAREA_CLS}
                                        value={arrayToLines(sections.rkjm?.swot?.[quad])}
                                        onChange={(e) =>
                                            updateRkjm({
                                                swot: {
                                                    ...(sections.rkjm?.swot ?? {}),
                                                    [quad]: linesToArray(e.target.value),
                                                },
                                            })
                                        }
                                    />
                                </div>
                            ))}
                        </div>
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Arah Anggaran Jangka Menengah
                            </label>
                            <textarea
                                rows={3}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={sections.rkjm?.arah_anggaran ?? ''}
                                onChange={(e) => updateRkjm({ arah_anggaran: e.target.value })}
                            />
                        </div>
                    </div>
                )}

                {activeSection === 'rkt_programs' && (
                    <div className="space-y-4">
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Prinsip Penyusunan RKTS/RKT
                            </label>
                            <textarea
                                rows={3}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={sections.rkt_programs?.prinsip_penyusunan ?? ''}
                                onChange={(e) => updateRkt({ prinsip_penyusunan: e.target.value })}
                            />
                        </div>
                        <div className="space-y-3">
                            {(sections.rkt_programs?.programs ?? []).map((prog, idx) => (
                                <div
                                    key={prog.kode}
                                    className="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-white/10 dark:bg-white/[0.02]"
                                >
                                    <p className="mb-2 text-[12px] font-extrabold text-slate-900 dark:text-white">
                                        {prog.kode}. {prog.nama_program}
                                    </p>
                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2">
                                        <div>
                                            <label className="mb-0.5 block text-[10px] font-bold uppercase text-slate-500">Penanggung Jawab</label>
                                            <input
                                                disabled={!canEdit}
                                                className={INPUT_CLS}
                                                value={prog.penanggung_jawab}
                                                onChange={(e) => {
                                                    const next = [...(sections.rkt_programs?.programs ?? [])];
                                                    next[idx] = { ...next[idx], penanggung_jawab: e.target.value };
                                                    updateRkt({ programs: next });
                                                }}
                                            />
                                        </div>
                                        <div>
                                            <label className="mb-0.5 block text-[10px] font-bold uppercase text-slate-500">Indikator Keberhasilan</label>
                                            <input
                                                disabled={!canEdit}
                                                className={INPUT_CLS}
                                                value={prog.indikator_keberhasilan}
                                                onChange={(e) => {
                                                    const next = [...(sections.rkt_programs?.programs ?? [])];
                                                    next[idx] = { ...next[idx], indikator_keberhasilan: e.target.value };
                                                    updateRkt({ programs: next });
                                                }}
                                            />
                                        </div>
                                        <div className="md:col-span-2">
                                            <label className="mb-0.5 block text-[10px] font-bold uppercase text-slate-500">Tujuan Program</label>
                                            <textarea
                                                rows={2}
                                                disabled={!canEdit}
                                                className={TEXTAREA_CLS}
                                                value={prog.tujuan}
                                                onChange={(e) => {
                                                    const next = [...(sections.rkt_programs?.programs ?? [])];
                                                    next[idx] = { ...next[idx], tujuan: e.target.value };
                                                    updateRkt({ programs: next });
                                                }}
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {activeSection === 'monev_closing' && (
                    <div className="space-y-4">
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Tujuan Monitoring & Evaluasi
                            </label>
                            <textarea
                                rows={2}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={sections.monev_closing?.monev_tujuan ?? ''}
                                onChange={(e) => updateMonev({ monev_tujuan: e.target.value })}
                            />
                        </div>
                        <div className="space-y-2">
                            <p className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Susunan Tim Monev (Otomatis dari PTK Dapodik)
                            </p>
                            <div className="grid grid-cols-1 gap-2 md:grid-cols-2">
                                {(sections.monev_closing?.tim_monev ?? []).map((tm, idx) => (
                                    <div key={idx} className="rounded-xl border border-slate-200/70 bg-slate-50/70 p-2.5 dark:border-white/10 dark:bg-white/[0.02]">
                                        <span className="text-[10px] font-bold uppercase text-slate-500">{tm.peran}</span>
                                        <input
                                            disabled={!canEdit}
                                            className={`${INPUT_CLS} mt-1`}
                                            value={tm.nama}
                                            onChange={(e) => {
                                                const next = [...(sections.monev_closing?.tim_monev ?? [])];
                                                next[idx] = { ...next[idx], nama: e.target.value };
                                                updateMonev({ tim_monev: next });
                                            }}
                                        />
                                    </div>
                                ))}
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Kesimpulan (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.monev_closing?.kesimpulan)}
                                    onChange={(e) => updateMonev({ kesimpulan: linesToArray(e.target.value) })}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Rekomendasi (1 baris = 1 poin)
                                </label>
                                <textarea
                                    rows={4}
                                    disabled={!canEdit}
                                    className={TEXTAREA_CLS}
                                    value={arrayToLines(sections.monev_closing?.rekomendasi)}
                                    onChange={(e) => updateMonev({ rekomendasi: linesToArray(e.target.value) })}
                                />
                            </div>
                        </div>
                        <div>
                            <label className="mb-1 block text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Paragraf Penutup
                            </label>
                            <textarea
                                rows={3}
                                disabled={!canEdit}
                                className={TEXTAREA_CLS}
                                value={sections.monev_closing?.penutup ?? ''}
                                onChange={(e) => updateMonev({ penutup: e.target.value })}
                            />
                        </div>
                    </div>
                )}
            </div>
        </Surface>
    );
}
