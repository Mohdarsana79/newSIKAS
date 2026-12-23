import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { CoverLayoutThumbnailSvg } from '@/Pages/FiturPelengkap/CetakSpj/components/CoverStudio/CoverAssets';
import CoverCanvas from '@/Pages/FiturPelengkap/CetakSpj/components/CoverStudio/CoverCanvas';
import {
    COVER_LAYOUT_LIST,
    COVER_PALETTE_LIST,
    resolveCoverPalette,
} from '@/Pages/FiturPelengkap/CetakSpj/components/CoverStudio/coverThemes';
import { captureCanvasElementToPngBytes } from '@/Pages/FiturPelengkap/CetakSpj/services/spjPdfAssembler';
import type {
    SpjCoverConfig,
    SpjCoverLayoutCategory,
    SpjCoverLayoutKey,
    SpjCoverPaletteKey,
    SpjManifest,
} from '@/Pages/FiturPelengkap/CetakSpj/types';
import axios from 'axios';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Download,
    Image as ImageIcon,
    Palette,
    Sparkles,
    Trash2,
    Upload,
} from 'lucide-react';
import { ChangeEvent, useMemo, useRef, useState } from 'react';
import type {
    PbdCoverAssets,
    PbdCoverConfig,
    PbdPlan,
    PbdReport,
    PbdReportPairingSummary,
} from '../types';

type DocKey = 'pbd' | 'rkjm' | 'rkts';

interface PbdCoverStudioProps {
    plan: PbdPlan;
    report: PbdReport | null;
    summary: PbdReportPairingSummary | null;
    rkjmMulai: number;
    rkjmSelesai: number;
    tahunAjaranLabel: string;
    namaDinas: string;
    canEdit: boolean;
    onReportUpdated: (report: PbdReport) => void;
    onCoverReadyChange: (ready: { pbd: boolean; rkjm: boolean; rkts: boolean }) => void;
    onNotify: (type: 'success' | 'error', text: string) => void;
}

const DOC_META: { key: DocKey; label: string; defaultTitle: (p: PbdPlan, y1: number, y2: number) => string; badge: string }[] = [
    {
        key: 'pbd',
        label: 'Laporan PBD',
        badge: 'LAPORAN PERENCANAAN BERBASIS DATA (PBD)',
        defaultTitle: (p) => `PBD & RANCANGAN RKAS ${p.tahun_perencanaan}`,
    },
    {
        key: 'rkjm',
        label: 'Laporan RKJM',
        badge: 'RENCANA KERJA JANGKA MENENGAH (RKJM)',
        defaultTitle: (_p, y1, y2) => `RKJM PERIODE ${y1}–${y2}`,
    },
    {
        key: 'rkts',
        label: 'Laporan RKTS / RKT',
        badge: 'RENCANA KERJA TAHUNAN SEKOLAH (RKTS / RKT)',
        defaultTitle: (p) => `RKTS / RKT TAHUN ${p.tahun_perencanaan}`,
    },
];

const DEFAULT_ASSETS: PbdCoverAssets = {
    logo_daerah_data_uri: null,
    logo_sekolah_data_uri: null,
    foto_sekolah_data_uri: null,
    cover_images_ready: { pbd: false, rkjm: false, rkts: false },
};

const INPUT_CLS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3 py-1.5 text-[12px] text-slate-800 shadow-sm transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-200/50 disabled:bg-slate-100 disabled:text-slate-500 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-100';

export default function PbdCoverStudio({
    plan,
    report,
    summary,
    rkjmMulai,
    rkjmSelesai,
    tahunAjaranLabel,
    namaDinas,
    canEdit,
    onReportUpdated,
    onCoverReadyChange,
    onNotify,
}: PbdCoverStudioProps) {
    const [open, setOpen] = useState(false);
    const [activeDoc, setActiveDoc] = useState<DocKey>('pbd');
    const [captureDoc, setCaptureDoc] = useState<DocKey>('pbd');
    const [layoutFilter, setLayoutFilter] = useState<'all' | SpjCoverLayoutCategory>('all');
    const [coverMode, setCoverMode] = useState<'interactive' | 'classic'>(
        report?.cover_mode === 'classic' ? 'classic' : 'interactive',
    );
    const [assets, setAssets] = useState<PbdCoverAssets>(summary?.cover_assets ?? DEFAULT_ASSETS);
    const [photoUploading, setPhotoUploading] = useState(false);
    const [rendering, setRendering] = useState(false);
    const [renderProgress, setRenderProgress] = useState('');

    const photoInputRef = useRef<HTMLInputElement | null>(null);
    const stageRef = useRef<HTMLDivElement | null>(null);

    const savedCfg = report?.cover_config_json ?? {};
    const [cfg, setCfg] = useState<PbdCoverConfig>({
        layout: savedCfg.layout ?? 'bosp_wave',
        palette: savedCfg.palette ?? 'royal_bosp',
        custom_primary: savedCfg.custom_primary ?? '#0A3D79',
        custom_accent: savedCfg.custom_accent ?? '#F59E0B',
        ink_saver: Boolean(savedCfg.ink_saver ?? false),
        instansi_atas: savedCfg.instansi_atas ?? `PEMERINTAH DAERAH\n${(namaDinas || 'DINAS PENDIDIKAN DAN KEBUDAYAAN').toUpperCase()}`,
        subjudul_override: savedCfg.subjudul_override ?? '',
        label_jilid: savedCfg.label_jilid ?? '',
        nama_sekolah_override: savedCfg.nama_sekolah_override ?? '',
        alamat_override: savedCfg.alamat_override ?? '',
        kontak_sekolah_override: savedCfg.kontak_sekolah_override ?? '',
        show_logo_daerah: savedCfg.show_logo_daerah ?? Boolean(assets.logo_daerah_data_uri),
        show_logo_sekolah: savedCfg.show_logo_sekolah ?? Boolean(assets.logo_sekolah_data_uri),
        show_logo_bosp: savedCfg.show_logo_bosp ?? true,
        show_foto_sekolah: savedCfg.show_foto_sekolah ?? Boolean(assets.foto_sekolah_data_uri),
        photo_focus: savedCfg.photo_focus ?? 'center',
        photo_blend: savedCfg.photo_blend ?? 'balanced',
        show_ringkasan_keuangan: savedCfg.show_ringkasan_keuangan ?? true,
        show_qr_code: savedCfg.show_qr_code ?? false,
        show_penanggung_jawab: savedCfg.show_penanggung_jawab ?? true,
        show_geometric_pattern: savedCfg.show_geometric_pattern ?? true,
        use_kop_surat_pengesahan: savedCfg.use_kop_surat_pengesahan ?? true,
        judul_pbd: savedCfg.judul_pbd ?? '',
        judul_rkjm: savedCfg.judul_rkjm ?? '',
        judul_rkts: savedCfg.judul_rkts ?? '',
    });

    const buildSpjManifestFor = (docKey: DocKey): SpjManifest => {
        const schoolName = (cfg.nama_sekolah_override || '').trim() || summary?.school_name || plan.nama_satuan || 'Satuan Pendidikan';
        const periodLabel =
            docKey === 'rkjm'
                ? `Periode ${rkjmMulai}–${rkjmSelesai} • Rapor Pendidikan ${plan.tahun_rapor}`
                : `Tahun Anggaran ${plan.tahun_perencanaan}${tahunAjaranLabel ? ` • TA ${tahunAjaranLabel}` : ''}`;
        const grandTotal = summary?.grand_total ?? 0;
        const targetPagu = plan.target_pagu_anggaran || grandTotal;
        const serapan = targetPagu > 0 ? Math.min(100, Math.round((grandTotal / targetPagu) * 100)) : 0;

        return {
            meta: {
                variant: 'reguler',
                variant_label: plan.sumber_dana_acuan || 'BOSP Reguler',
                is_silpa: false,
                tahun: plan.tahun_perencanaan,
                penganggaran_id: null,
                has_penganggaran: true,
                periode_type: 'tahunan',
                periode_label: periodLabel,
                bulan_awal: 1,
                bulan_akhir: 12,
                start_date: `${plan.tahun_perencanaan}-01-01`,
                end_date: `${plan.tahun_perencanaan}-12-31`,
                months: [],
                available_years: [plan.tahun_perencanaan],
                paper_size: 'A4',
                grouping_mode: 'per_jenis',
                sp2b_mode: 'tahap',
                libreoffice_available: false,
                generated_at_formatted: `Rapor ${plan.tahun_rapor}`,
            },
            sekolah: {
                nama_sekolah: schoolName,
                npsn: summary?.npsn || plan.npsn || '-',
                status_sekolah: summary?.status || 'Negeri',
                jenjang_sekolah: '-',
                alamat_lengkap: (cfg.alamat_override || '').trim() || '-',
                kecamatan: plan.tempat_pengesahan || '',
                kabupaten_kota: '',
                provinsi: '',
                logo_daerah_data_uri: assets.logo_daerah_data_uri,
                logo_sekolah_data_uri: assets.logo_sekolah_data_uri,
                foto_sekolah_data_uri: assets.foto_sekolah_data_uri,
            },
            penanggung_jawab: {
                kepala_sekolah: plan.mengesahkan_nama || 'Kepala Sekolah',
                nip_kepala_sekolah: plan.mengesahkan_nip || '',
                jenis_nip_kepala_sekolah: plan.mengesahkan_jenis_nip || 'NIP',
                bendahara: plan.mengetahui_nama || 'Ketua Komite Sekolah',
                nip_bendahara: '',
                jenis_nip_bendahara: '',
                komite: plan.mengetahui_nama || '',
            },
            ringkasan_keuangan: {
                pagu_anggaran: targetPagu,
                dana_diterima: targetPagu,
                total_realisasi: grandTotal,
                sisa_dana: Math.max(0, targetPagu - grandTotal),
                persentase_serapan: serapan,
                persentase_serapan_aktual: serapan,
                jumlah_transaksi: summary?.counts.programs ?? 0,
            },
            preset: null,
            chapters: [],
            external_attachments: [],
            readiness_summary: {
                ready: summary?.counts.main_indicators ?? 0,
                partial: 0,
                empty: 0,
                total_items: summary?.counts.programs ?? 0,
                total_chunks: 0,
            },
        };
    };

    const buildSpjConfigFor = (docKey: DocKey): SpjCoverConfig => {
        const meta = DOC_META.find((m) => m.key === docKey)!;
        const customTitle =
            docKey === 'pbd' ? cfg.judul_pbd : docKey === 'rkjm' ? cfg.judul_rkjm : cfg.judul_rkts;

        return {
            layout: (cfg.layout || 'bosp_wave') as SpjCoverLayoutKey,
            palette: (cfg.palette || 'royal_bosp') as SpjCoverPaletteKey,
            custom_primary: cfg.custom_primary || '#0A3D79',
            custom_accent: cfg.custom_accent || '#F59E0B',
            ink_saver: Boolean(cfg.ink_saver),
            instansi_atas: cfg.instansi_atas || `PEMERINTAH DAERAH\n${(namaDinas || 'DINAS PENDIDIKAN').toUpperCase()}`,
            badge_dokumen: meta.badge,
            judul_utama: (customTitle || '').trim() || meta.defaultTitle(plan, rkjmMulai, rkjmSelesai),
            subjudul_override: cfg.subjudul_override || '',
            label_jilid: cfg.label_jilid || '',
            nama_sekolah_override: cfg.nama_sekolah_override || '',
            alamat_override: cfg.alamat_override || '',
            kontak_sekolah_override: cfg.kontak_sekolah_override || '',
            show_logo_daerah: Boolean(cfg.show_logo_daerah && assets.logo_daerah_data_uri),
            show_logo_sekolah: Boolean(cfg.show_logo_sekolah && assets.logo_sekolah_data_uri),
            show_logo_bosp: Boolean(cfg.show_logo_bosp),
            show_foto_sekolah: Boolean(cfg.show_foto_sekolah && assets.foto_sekolah_data_uri),
            photo_focus: cfg.photo_focus || 'center',
            photo_blend: cfg.photo_blend || 'balanced',
            show_ringkasan_keuangan: Boolean(cfg.show_ringkasan_keuangan),
            show_qr_code: Boolean(cfg.show_qr_code),
            show_penanggung_jawab: Boolean(cfg.show_penanggung_jawab),
            show_geometric_pattern: Boolean(cfg.show_geometric_pattern),
            photo_path: cfg.photo_path ?? null,
            photo_data_uri: assets.foto_sekolah_data_uri,
            kepala_sekolah_override: '',
            nip_kepala_sekolah_override: '',
            bendahara_override: '',
            nip_bendahara_override: '',
        };
    };

    const previewManifest = useMemo(() => buildSpjManifestFor(activeDoc), [activeDoc, cfg, assets, summary, plan, rkjmMulai, rkjmSelesai, tahunAjaranLabel, namaDinas]);
    const previewConfig = useMemo(() => buildSpjConfigFor(activeDoc), [activeDoc, cfg, assets, plan, rkjmMulai, rkjmSelesai, namaDinas]);
    const captureManifest = useMemo(() => buildSpjManifestFor(captureDoc), [captureDoc, cfg, assets, summary, plan, rkjmMulai, rkjmSelesai, tahunAjaranLabel, namaDinas]);
    const captureConfig = useMemo(() => buildSpjConfigFor(captureDoc), [captureDoc, cfg, assets, plan, rkjmMulai, rkjmSelesai, namaDinas]);

    const activePalette = resolveCoverPalette(previewConfig);
    const filteredLayouts =
        layoutFilter === 'all' ? COVER_LAYOUT_LIST : COVER_LAYOUT_LIST.filter((l) => l.category === layoutFilter);

    const handleUploadPhoto = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !canEdit) return;
        setPhotoUploading(true);
        try {
            const fd = new FormData();
            fd.append('photo', file);
            const res = await axios.post(route('pbd-arkas.report.cover-photo.upload', plan.id), fd, {
                headers: { Accept: 'application/json', 'Content-Type': 'multipart/form-data' },
            });
            setAssets((prev) => ({ ...prev, foto_sekolah_data_uri: res.data.photo_data_uri }));
            setCfg((prev) => ({ ...prev, show_foto_sekolah: true }));
            onReportUpdated(res.data.report);
            onNotify('success', 'Foto sekolah berhasil dipasang di cover.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal mengunggah foto sekolah.');
        } finally {
            setPhotoUploading(false);
            if (photoInputRef.current) photoInputRef.current.value = '';
        }
    };

    const handleDeletePhoto = async () => {
        if (!canEdit) return;
        try {
            const res = await axios.delete(route('pbd-arkas.report.cover-photo.delete', plan.id), {
                headers: { Accept: 'application/json' },
            });
            setAssets((prev) => ({ ...prev, foto_sekolah_data_uri: null }));
            setCfg((prev) => ({ ...prev, show_foto_sekolah: false, photo_path: null }));
            onReportUpdated(res.data.report);
            onNotify('success', 'Foto kustom cover dihapus.');
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal menghapus foto cover.');
        }
    };

    const waitTwoFrames = () =>
        new Promise<void>((resolve) => {
            requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(resolve, 60)));
        });

    const handleSaveAndRenderAll = async () => {
        if (!canEdit) return;
        setRendering(true);
        try {
            setRenderProgress('Menyimpan konfigurasi cover...');
            const saveRes = await axios.patch(
                route('pbd-arkas.report.update', plan.id),
                {
                    cover_mode: coverMode,
                    cover_config_json: cfg,
                },
                { headers: { Accept: 'application/json' } },
            );
            let latestReport: PbdReport = saveRes.data.report;

            if (coverMode === 'interactive') {
                const bgColor = cfg.ink_saver ? '#FFFFFF' : activePalette.surfaceTint;
                const ready = { ...assets.cover_images_ready };

                for (const docMeta of DOC_META) {
                    setRenderProgress(`Merender cover ${docMeta.label}...`);
                    setCaptureDoc(docMeta.key);
                    await waitTwoFrames();
                    if (!stageRef.current) continue;

                    const pngBytes = await captureCanvasElementToPngBytes(stageRef.current, 'A4', bgColor);
                    const blob = new Blob([pngBytes as BlobPart], { type: 'image/png' });
                    const fd = new FormData();
                    fd.append('image', blob, `cover_${docMeta.key}.png`);
                    const upRes = await axios.post(
                        route('pbd-arkas.report.cover-image', { plan: plan.id, docType: docMeta.key }),
                        fd,
                        { headers: { Accept: 'application/json', 'Content-Type': 'multipart/form-data' } },
                    );
                    latestReport = upRes.data.report;
                    ready[docMeta.key] = true;
                }

                setAssets((prev) => ({ ...prev, cover_images_ready: ready }));
                onCoverReadyChange(ready);
            }

            onReportUpdated(latestReport);
            onNotify(
                'success',
                coverMode === 'interactive'
                    ? 'Cover interaktif PBD, RKJM, dan RKTS berhasil dirender & siap diekspor (PDF & Word)!'
                    : 'Pengaturan Cover Teks Klasik (editable di Word) berhasil disimpan.',
            );
        } catch (err: any) {
            onNotify('error', err?.response?.data?.message || 'Gagal merender cover interaktif.');
        } finally {
            setRendering(false);
            setRenderProgress('');
        }
    };

    const handleDownloadActivePng = async () => {
        if (!stageRef.current) return;
        setRendering(true);
        try {
            setCaptureDoc(activeDoc);
            await waitTwoFrames();
            const bgColor = cfg.ink_saver ? '#FFFFFF' : activePalette.surfaceTint;
            const pngBytes = await captureCanvasElementToPngBytes(stageRef.current, 'A4', bgColor);
            const url = URL.createObjectURL(new Blob([pngBytes as BlobPart], { type: 'image/png' }));
            const a = document.createElement('a');
            a.href = url;
            a.download = `Cover_${activeDoc.toUpperCase()}_${plan.tahun_perencanaan}.png`;
            a.click();
            URL.revokeObjectURL(url);
        } catch {
            onNotify('error', 'Gagal mengunduh PNG cover.');
        } finally {
            setRendering(false);
        }
    };

    const allReady = assets.cover_images_ready.pbd && assets.cover_images_ready.rkjm && assets.cover_images_ready.rkts;

    return (
        <Surface
            title="Studio Cover Interaktif & Tata Letak Resmi (Arial Narrow)"
            subtitle="Kustomisasi sampul PBD, RKJM, dan RKTS dengan pratinjau langsung — disisipkan pixel-perfect ke PDF & Word (.docx)."
            icon={
                <IconTile tone="violet" size="md">
                    <Palette />
                </IconTile>
            }
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge tone={coverMode === 'interactive' ? (allReady ? 'success' : 'warning') : 'neutral'} dot>
                        {coverMode === 'interactive'
                            ? allReady
                                ? 'Cover Interaktif Siap'
                                : 'Perlu Render Cover'
                            : 'Cover Teks Klasik'}
                    </StatusBadge>
                    <SecondaryButton type="button" onClick={() => setOpen((v) => !v)}>
                        {open ? <ChevronUp className="mr-1 h-4 w-4" /> : <ChevronDown className="mr-1 h-4 w-4" />}
                        {open ? 'Tutup Studio' : 'Buka Studio Cover'}
                    </SecondaryButton>
                </div>
            }
        >
            {open && (
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    {/* Left: Controls */}
                    <div className="space-y-4 xl:col-span-7">
                        {/* Mode Cover & Kop Surat */}
                        <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-3.5 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    disabled={!canEdit}
                                    onClick={() => setCoverMode('interactive')}
                                    className={`rounded-xl px-3.5 py-2 text-[12px] font-extrabold transition ${
                                        coverMode === 'interactive'
                                            ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-900'
                                            : 'border border-slate-200 bg-white text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300'
                                    }`}
                                >
                                    <Sparkles className="mr-1 inline h-3.5 w-3.5" />
                                    Cover Interaktif (Pixel-Perfect)
                                </button>
                                <button
                                    type="button"
                                    disabled={!canEdit}
                                    onClick={() => setCoverMode('classic')}
                                    className={`rounded-xl px-3.5 py-2 text-[12px] font-extrabold transition ${
                                        coverMode === 'classic'
                                            ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-900'
                                            : 'border border-slate-200 bg-white text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300'
                                    }`}
                                >
                                    Cover Teks Klasik (Editable di Word)
                                </button>
                            </div>
                            <label className="mt-2.5 flex cursor-pointer items-center gap-2 text-[11.5px] font-semibold text-slate-700 dark:text-slate-300">
                                <input
                                    type="checkbox"
                                    disabled={!canEdit}
                                    checked={cfg.use_kop_surat_pengesahan ?? true}
                                    onChange={(e) => setCfg({ ...cfg, use_kop_surat_pengesahan: e.target.checked })}
                                    className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600"
                                />
                                Tampilkan Kop Surat Sekolah pada Lembar Pengesahan &amp; Berita Acara (PDF)
                            </label>
                        </div>

                        {/* Preset Layout Grid */}
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                    Pilih Desain Cover ({filteredLayouts.length})
                                </span>
                                <div className="flex gap-1">
                                    {(['all', 'resmi', 'eksekutif'] as const).map((f) => (
                                        <button
                                            key={f}
                                            type="button"
                                            onClick={() => setLayoutFilter(f)}
                                            className={`rounded-lg px-2 py-1 text-[10.5px] font-bold transition ${
                                                layoutFilter === f
                                                    ? 'bg-brand-600 text-white'
                                                    : 'bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300'
                                            }`}
                                        >
                                            {f === 'all' ? 'Semua' : f === 'resmi' ? 'Resmi' : 'Eksekutif'}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                                {filteredLayouts.map((item) => {
                                    const active = cfg.layout === item.key;
                                    return (
                                        <button
                                            key={item.key}
                                            type="button"
                                            disabled={!canEdit}
                                            onClick={() => setCfg({ ...cfg, layout: item.key })}
                                            className={`flex flex-col items-center gap-1 rounded-xl border p-1.5 text-center transition ${
                                                active
                                                    ? 'border-brand-500 bg-pastel-lavender/40 ring-2 ring-brand-300/60 dark:border-lime-400 dark:bg-lime-400/10'
                                                    : 'border-slate-200/80 bg-white hover:border-brand-300 dark:border-white/10 dark:bg-white/[0.03]'
                                            }`}
                                        >
                                            <div className="h-16 w-12 overflow-hidden rounded border border-slate-200 bg-white">
                                                <CoverLayoutThumbnailSvg layout={item.key} primary={activePalette.primary} accent={activePalette.accent} />
                                            </div>
                                            <span className="line-clamp-2 text-[9.5px] font-bold leading-tight text-slate-700 dark:text-slate-200">
                                                {item.label}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Palette + Ink Saver */}
                        <div className="space-y-2">
                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                Palet Warna &amp; Mode Cetak
                            </span>
                            <div className="flex flex-wrap items-center gap-2">
                                {COVER_PALETTE_LIST.map((p) => {
                                    const active = cfg.palette === p.key;
                                    return (
                                        <button
                                            key={p.key}
                                            type="button"
                                            disabled={!canEdit}
                                            onClick={() => setCfg({ ...cfg, palette: p.key })}
                                            className={`inline-flex items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-[11px] font-bold transition ${
                                                active
                                                    ? 'border-slate-900 bg-slate-900 text-white dark:border-lime-400 dark:bg-lime-400 dark:text-slate-900'
                                                    : 'border-slate-200 bg-white text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-300'
                                            }`}
                                        >
                                            <span className="h-3 w-3 rounded-full border border-white/60" style={{ backgroundColor: p.primary }} />
                                            <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: p.accent }} />
                                            {p.label}
                                        </button>
                                    );
                                })}
                                <label className="ml-auto flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-[11px] font-bold text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        disabled={!canEdit}
                                        checked={Boolean(cfg.ink_saver)}
                                        onChange={(e) => setCfg({ ...cfg, ink_saver: e.target.checked })}
                                        className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600"
                                    />
                                    Hemat Tinta
                                </label>
                            </div>
                        </div>

                        {/* Text Overrides & Toggles */}
                        <div className="grid grid-cols-1 gap-3 rounded-2xl border border-slate-100 bg-slate-50/75 p-3.5 sm:grid-cols-2 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="sm:col-span-2">
                                <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">
                                    Teks Instansi Atas (1 baris per baris)
                                </label>
                                <textarea
                                    rows={2}
                                    disabled={!canEdit}
                                    className={INPUT_CLS}
                                    value={cfg.instansi_atas ?? ''}
                                    onChange={(e) => setCfg({ ...cfg, instansi_atas: e.target.value })}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">
                                    Override Judul {DOC_META.find((d) => d.key === activeDoc)?.label}
                                </label>
                                <input
                                    disabled={!canEdit}
                                    className={INPUT_CLS}
                                    placeholder={DOC_META.find((d) => d.key === activeDoc)?.defaultTitle(plan, rkjmMulai, rkjmSelesai)}
                                    value={(activeDoc === 'pbd' ? cfg.judul_pbd : activeDoc === 'rkjm' ? cfg.judul_rkjm : cfg.judul_rkts) ?? ''}
                                    onChange={(e) =>
                                        setCfg({
                                            ...cfg,
                                            [activeDoc === 'pbd' ? 'judul_pbd' : activeDoc === 'rkjm' ? 'judul_rkjm' : 'judul_rkts']:
                                                e.target.value,
                                        })
                                    }
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[10px] font-extrabold uppercase text-slate-500">Label Jilid / Opsional</label>
                                <input
                                    disabled={!canEdit}
                                    className={INPUT_CLS}
                                    placeholder="mis. EDISI REVISI I"
                                    value={cfg.label_jilid ?? ''}
                                    onChange={(e) => setCfg({ ...cfg, label_jilid: e.target.value })}
                                />
                            </div>
                            <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
                                {[
                                    ['show_logo_daerah', 'Logo Daerah'],
                                    ['show_logo_sekolah', 'Logo Sekolah'],
                                    ['show_logo_bosp', 'Badge BOSP'],
                                    ['show_foto_sekolah', 'Foto Sekolah'],
                                    ['show_ringkasan_keuangan', 'Kartu Anggaran'],
                                    ['show_penanggung_jawab', 'Penanggung Jawab'],
                                ].map(([key, label]) => (
                                    <label key={key} className="flex cursor-pointer items-center gap-1.5 text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                                        <input
                                            type="checkbox"
                                            disabled={!canEdit}
                                            checked={Boolean((cfg as any)[key])}
                                            onChange={(e) => setCfg({ ...cfg, [key]: e.target.checked })}
                                            className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600"
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            <div className="flex flex-wrap items-center gap-2 sm:col-span-2">
                                <input ref={photoInputRef} type="file" accept="image/*" className="hidden" onChange={handleUploadPhoto} />
                                <SecondaryButton type="button" disabled={!canEdit || photoUploading} onClick={() => photoInputRef.current?.click()}>
                                    {assets.foto_sekolah_data_uri ? <ImageIcon className="mr-1.5 h-3.5 w-3.5" /> : <Upload className="mr-1.5 h-3.5 w-3.5" />}
                                    {photoUploading ? 'Mengunggah...' : assets.foto_sekolah_data_uri ? 'Ganti Foto Sekolah' : 'Upload Foto Sekolah'}
                                </SecondaryButton>
                                {assets.foto_sekolah_data_uri && canEdit && (
                                    <button
                                        type="button"
                                        onClick={handleDeletePhoto}
                                        className="inline-flex h-9 items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 text-[11px] font-bold text-rose-700"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Hapus Foto
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {canEdit && (
                                <PrimaryButton type="button" disabled={rendering} onClick={handleSaveAndRenderAll}>
                                    <CheckCircle2 className="mr-1.5 h-4 w-4" />
                                    {rendering ? renderProgress || 'Memproses...' : 'Simpan & Render Cover Semua Dokumen'}
                                </PrimaryButton>
                            )}
                            <SecondaryButton type="button" disabled={rendering} onClick={handleDownloadActivePng}>
                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                Unduh PNG ({activeDoc.toUpperCase()})
                            </SecondaryButton>
                        </div>
                    </div>

                    {/* Right: Live Scaled A4 Preview */}
                    <div className="flex flex-col items-center gap-3 xl:col-span-5">
                        <div className="flex flex-wrap justify-center gap-1.5">
                            {DOC_META.map((doc) => {
                                const selected = activeDoc === doc.key;
                                const isReady = assets.cover_images_ready[doc.key];
                                return (
                                    <button
                                        key={doc.key}
                                        type="button"
                                        onClick={() => setActiveDoc(doc.key)}
                                        className={`inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-[11px] font-extrabold transition ${
                                            selected
                                                ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-900'
                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300'
                                        }`}
                                    >
                                        {doc.label}
                                        {isReady && <CheckCircle2 className={`h-3 w-3 ${selected ? 'text-lime-300 dark:text-slate-900' : 'text-emerald-500'}`} />}
                                    </button>
                                );
                            })}
                        </div>

                        <div
                            className="relative overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-lg dark:border-white/15"
                            style={{ width: 318, height: 450 }}
                        >
                            <div
                                style={{
                                    width: 794,
                                    height: 1123,
                                    transform: 'scale(0.4)',
                                    transformOrigin: 'top left',
                                    fontFamily: "'Arial Narrow', Arial, sans-serif",
                                }}
                            >
                                <CoverCanvas manifest={previewManifest} config={previewConfig} paperSize="A4" />
                            </div>
                        </div>
                        <p className="text-center text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                            Pratinjau A4 langsung — klik <strong>Simpan &amp; Render Cover Semua Dokumen</strong> agar otomatis masuk ke PDF &amp; Word (.docx).
                        </p>
                    </div>
                </div>
            )}

            {/* Off-screen 1:1 A4 capture stage for 300-DPI PNG rendering */}
            <div
                aria-hidden
                style={{
                    position: 'fixed',
                    left: '-10000px',
                    top: 0,
                    pointerEvents: 'none',
                    zIndex: -1,
                    width: 794,
                    height: 1123,
                    overflow: 'hidden',
                }}
            >
                <div style={{ fontFamily: "'Arial Narrow', Arial, sans-serif" }}>
                    <CoverCanvas ref={stageRef} manifest={captureManifest} config={captureConfig} paperSize="A4" />
                </div>
            </div>
        </Surface>
    );
}
