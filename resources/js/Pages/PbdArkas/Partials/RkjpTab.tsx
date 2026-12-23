import DangerButton from '@/Components/DangerButton';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatCard from '@/Components/StatCard';
import TextInput from '@/Components/TextInput';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import { PillTabs } from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertTriangle,
    BookMarked,
    CheckCircle2,
    ClipboardList,
    Edit,
    FileSpreadsheet,
    Plus,
    Printer,
    Search,
    Sparkles,
    Trash2,
    Wallet,
    X,
} from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';
import {
    CAPAIAN_LEVEL_ORDER,
    CAPAIAN_META,
    type AiRkjpSuggestionItem,
    type CapaianLevel,
    type PbdPlan,
    type PbdRkjpItem,
} from '../types';
import {
    PBD_ACTION_LINK_CLASS,
    PBD_INPUT_CLASS,
    PBD_SELECT_CLASS,
    PBD_TEXTAREA_CLASS,
    PbdAiLoadingSkeleton,
    PbdAiStatusBanners,
    PbdModalShell,
} from './PbdModalShell';

interface RkjpTabProps {
    plan: PbdPlan;
    canWrite: boolean;
    hasApiKey: boolean;
    onNotify: (type: 'success' | 'error', text: string) => void;
    onGoToArkasTab: () => void;
}

const SUMBER_INPUT_META: Record<PbdRkjpItem['sumber_input'], { label: string; tone: 'violet' | 'info' | 'warning' | 'neutral' }> = {
    ai: { label: 'AI', tone: 'violet' },
    rekomendasi: { label: 'Rekomendasi', tone: 'info' },
    import_excel: { label: 'Impor Excel', tone: 'warning' },
    manual: { label: 'Manual', tone: 'neutral' },
};

export default function RkjpTab({
    plan,
    canWrite,
    hasApiKey,
    onNotify,
    onGoToArkasTab,
}: RkjpTabProps) {
    const items = plan.rkjp_items ?? [];
    const recommendations = plan.recommendations ?? [];
    const canMutate = canWrite && plan.status !== 'final';

    // Quick Search & Filter
    const [costFilter, setCostFilter] = useState<'all' | 'biaya' | 'non_biaya'>('all');
    const [searchQuery, setSearchQuery] = useState('');

    // Manual Modal State
    const [showFormModal, setShowFormModal] = useState(false);
    const [editingItem, setEditingItem] = useState<PbdRkjpItem | null>(null);
    const [savingForm, setSavingForm] = useState(false);
    const [formState, setFormState] = useState({
        kode_indikator: '',
        capaian_level: 'kurang' as CapaianLevel,
        identifikasi: '',
        akar_masalah: '',
        kegiatan_benahi: '',
        penjelasan_implementasi: '',
        butuh_biaya: true,
    });

    // Recommendation Picker Modal
    const [showRecModal, setShowRecModal] = useState(false);
    const [recSearch, setRecSearch] = useState('');
    const [recSheetFilter, setRecSheetFilter] = useState<'prioritas' | 'keseluruhan'>('prioritas');
    const [selectedRecIds, setSelectedRecIds] = useState<number[]>([]);
    const [savingBatchRec, setSavingBatchRec] = useState(false);

    // AI Draft Modal
    const [showAiModal, setShowAiModal] = useState(false);
    const [aiFocus, setAiFocus] = useState<'kurang' | 'kurang_sedang' | 'semua'>('kurang_sedang');
    const [aiMaxItemsInput, setAiMaxItemsInput] = useState('8');
    const [aiNotes, setAiNotes] = useState('');
    const [aiGenerating, setAiGenerating] = useState(false);
    const [aiError, setAiError] = useState<string | null>(null);
    const [aiDraftItems, setAiDraftItems] = useState<(AiRkjpSuggestionItem & { _selected: boolean })[]>([]);
    const [savingAiBatch, setSavingAiBatch] = useState(false);

    // Delete Modal
    const [deletingItem, setDeletingItem] = useState<PbdRkjpItem | null>(null);
    const [deletingBusy, setDeletingBusy] = useState(false);

    const openAiModal = () => {
        if (!canMutate) return;
        setAiError(null);
        setShowAiModal(true);
    };

    const openCreateModal = () => {
        if (!canMutate) return;
        setEditingItem(null);
        setFormState({
            kode_indikator: '',
            capaian_level: 'kurang',
            identifikasi: '',
            akar_masalah: '',
            kegiatan_benahi: '',
            penjelasan_implementasi: '',
            butuh_biaya: true,
        });
        setShowFormModal(true);
    };

    const openEditModal = (item: PbdRkjpItem) => {
        if (!canMutate) return;
        setEditingItem(item);
        setFormState({
            kode_indikator: item.kode_indikator || '',
            capaian_level: item.capaian_level || 'kurang',
            identifikasi: item.identifikasi,
            akar_masalah: item.akar_masalah,
            kegiatan_benahi: item.kegiatan_benahi,
            penjelasan_implementasi: item.penjelasan_implementasi,
            butuh_biaya: item.butuh_biaya,
        });
        setShowFormModal(true);
    };

    const handleFormSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!canMutate) return;
        setSavingForm(true);

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setShowFormModal(false);
                onNotify('success', editingItem ? 'Kegiatan RKJP diperbarui.' : 'Kegiatan RKJP ditambahkan.');
            },
            onFinish: () => setSavingForm(false),
        };

        if (editingItem) {
            router.put(route('pbd-arkas.rkjp.update', [plan.id, editingItem.id]), formState, options);
        } else {
            router.post(route('pbd-arkas.rkjp.store', plan.id), { ...formState, sumber_input: 'manual' }, options);
        }
    };

    const confirmDelete = () => {
        if (!canMutate || !deletingItem) return;
        setDeletingBusy(true);
        router.delete(route('pbd-arkas.rkjp.destroy', [plan.id, deletingItem.id]), {
            preserveScroll: true,
            onSuccess: () => {
                setDeletingItem(null);
                onNotify('success', 'Kegiatan RKJP berhasil dihapus.');
            },
            onFinish: () => setDeletingBusy(false),
        });
    };

    const filteredItems = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return items.filter((item) => {
            if (costFilter === 'biaya' && !item.butuh_biaya) return false;
            if (costFilter === 'non_biaya' && item.butuh_biaya) return false;
            if (!q) return true;
            return (
                item.identifikasi.toLowerCase().includes(q) ||
                item.akar_masalah.toLowerCase().includes(q) ||
                item.kegiatan_benahi.toLowerCase().includes(q) ||
                item.penjelasan_implementasi.toLowerCase().includes(q)
            );
        });
    }, [items, costFilter, searchQuery]);

    const filteredRecs = useMemo(() => {
        const q = recSearch.trim().toLowerCase();
        return recommendations.filter((r) => {
            if (r.sumber_sheet !== recSheetFilter) return false;
            if (!q) return true;
            return (
                r.identifikasi_nama.toLowerCase().includes(q) ||
                (r.akar_masalah_l2 || '').toLowerCase().includes(q) ||
                r.kegiatan_benahi.toLowerCase().includes(q)
            );
        });
    }, [recommendations, recSheetFilter, recSearch]);

    const handleSaveSelectedRecs = () => {
        if (!canMutate || selectedRecIds.length === 0) return;
        const chosen = recommendations.filter((r) => selectedRecIds.includes(r.id));
        if (chosen.length === 0) return;

        setSavingBatchRec(true);
        router.post(
            route('pbd-arkas.rkjp.batch', plan.id),
            {
                items: chosen.map((r) => ({
                    recommendation_id: r.id,
                    kode_indikator: r.identifikasi_kode,
                    capaian_level: r.capaian_level,
                    identifikasi: r.identifikasi_nama,
                    akar_masalah: r.akar_masalah_l2 || r.akar_masalah_l1 || r.identifikasi_nama,
                    kegiatan_benahi: r.kegiatan_benahi,
                    penjelasan_implementasi: r.inspirasi_kegiatan_benahi || r.kegiatan_benahi,
                    butuh_biaya: Boolean(r.kegiatan_arkas_list && r.kegiatan_arkas_list.length > 0),
                    sumber_input: 'rekomendasi',
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowRecModal(false);
                    setSelectedRecIds([]);
                    onNotify('success', `${chosen.length} kegiatan dari Rekomendasi ditambahkan ke RKJP.`);
                },
                onFinish: () => setSavingBatchRec(false),
            },
        );
    };

    const handleGenerateAiDraft = async () => {
        if (!canMutate) return;
        const parsedMax = parseInt(aiMaxItemsInput, 10);
        const clampedMax = Number.isNaN(parsedMax) ? 8 : Math.min(20, Math.max(3, parsedMax));
        setAiMaxItemsInput(String(clampedMax));
        setAiError(null);
        setAiGenerating(true);
        try {
            const res = await axios.post(route('pbd-arkas.ai.suggest-rkjp', plan.id), {
                focus: aiFocus,
                max_items: clampedMax,
                catatan_sekolah: aiNotes,
            });

            if (res.data?.success && Array.isArray(res.data.items)) {
                setAiDraftItems(
                    res.data.items.map((row: AiRkjpSuggestionItem) => ({
                        ...row,
                        _selected: true,
                    })),
                );
            } else {
                const msg = res.data?.message || 'AI gagal menyusun draf RKJP.';
                setAiError(msg);
                onNotify('error', msg);
            }
        } catch (err: any) {
            const validationErrors = err?.response?.data?.errors;
            const firstValidationMsg = validationErrors
                ? (Object.values(validationErrors).flat()[0] as string | undefined)
                : undefined;
            const msg = firstValidationMsg || err?.response?.data?.message || 'Gagal menghubungi AI untuk menyusun RKJP.';
            setAiError(msg);
            onNotify('error', msg);
        } finally {
            setAiGenerating(false);
        }
    };

    const handleSaveAiDraft = () => {
        if (!canMutate) return;
        const selected = aiDraftItems.filter((item) => item._selected);
        if (selected.length === 0) return;

        setSavingAiBatch(true);
        router.post(
            route('pbd-arkas.rkjp.batch', plan.id),
            {
                items: selected.map((item) => ({
                    recommendation_id: item.recommendation_id,
                    kode_indikator: item.kode_indikator,
                    capaian_level: item.capaian_level,
                    identifikasi: item.identifikasi,
                    akar_masalah: item.akar_masalah,
                    kegiatan_benahi: item.kegiatan_benahi,
                    penjelasan_implementasi: item.penjelasan_implementasi,
                    butuh_biaya: item.butuh_biaya,
                    sumber_input: 'ai',
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowAiModal(false);
                    setAiDraftItems([]);
                    onNotify('success', `${selected.length} kegiatan RKJP hasil AI berhasil disimpan.`);
                },
                onFinish: () => setSavingAiBatch(false),
            },
        );
    };

    const biayaCount = items.filter((i) => i.butuh_biaya).length;
    const nonBiayaCount = items.length - biayaCount;
    const budgetedCount = items.filter((i) => i.butuh_biaya && (i.arkas_items_count ?? 0) > 0).length;
    const biayaPct = items.length > 0 ? Math.round((biayaCount / items.length) * 100) : 0;
    const arkasMappedPct = biayaCount > 0 ? Math.round((budgetedCount / biayaCount) * 100) : 0;
    const aiSelectedCount = aiDraftItems.filter((i) => i._selected).length;

    return (
        <div className="space-y-4">
            {/* Ringkasan Bento RKJP */}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <StatCard
                    title="Total Kegiatan RKJP"
                    value={items.length}
                    tone="violet"
                    icon={<ClipboardList />}
                    description={`${nonBiayaCount} tanpa biaya · ${biayaCount} berbiaya`}
                />
                <StatCard
                    title="Membutuhkan Biaya BOSP"
                    value={biayaCount}
                    tone="mint"
                    icon={<Wallet />}
                    description="Perlu dirinci ke Lembar Kerja ARKAS"
                    progress={biayaPct}
                    progressLabel={`${biayaPct}%`}
                />
                <StatCard
                    title="Sudah Dirinci di ARKAS"
                    value={budgetedCount}
                    tone="sky"
                    icon={<CheckCircle2 />}
                    description={`Dari ${biayaCount} kegiatan berbiaya`}
                    progress={arkasMappedPct}
                    progressLabel={`${arkasMappedPct}%`}
                />
            </div>

            <Surface
                title={`Lembar Rencana Kerja Jangka Pendek (RKJP) ${plan.tahun_perencanaan}`}
                subtitle={`${items.length} kegiatan terdata · ${biayaCount} membutuhkan biaya`}
                icon={
                    <IconTile tone="violet" size="md">
                        <ClipboardList />
                    </IconTile>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={route('pbd-arkas.export.rkjp-pdf', plan.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={PBD_ACTION_LINK_CLASS}
                        >
                            <Printer className="h-3.5 w-3.5" />
                            PDF RKJP
                        </a>
                        <a
                            href={route('pbd-arkas.export.excel', plan.id)}
                            className={PBD_ACTION_LINK_CLASS}
                        >
                            <FileSpreadsheet className="h-3.5 w-3.5" />
                            Excel
                        </a>

                        {canMutate && (
                            <>
                                {recommendations.length > 0 && (
                                    <SecondaryButton type="button" onClick={() => setShowRecModal(true)}>
                                        <BookMarked className="h-3.5 w-3.5" />
                                        Ambil Rekomendasi
                                    </SecondaryButton>
                                )}
                                <SecondaryButton type="button" onClick={openAiModal}>
                                    <Sparkles className="h-3.5 w-3.5 text-brand-500 dark:text-lime-300" />
                                    Bantu Susun AI
                                </SecondaryButton>
                                <PrimaryButton type="button" onClick={openCreateModal}>
                                    <Plus className="h-4 w-4" />
                                    Tambah Manual
                                </PrimaryButton>
                            </>
                        )}
                    </div>
                }
            >
                {items.length === 0 ? (
                    <EmptyState
                        icon={<ClipboardList className="h-7 w-7" />}
                        title="Lembar Kerja RKJP Masih Kosong"
                        description="Anda bisa menambahkan kegiatan pembenahan secara manual, memilih langsung dari Rekomendasi Prioritas Rapor Pendidikan, atau meminta bantuan AI."
                        action={
                            canMutate ? (
                                <div className="flex flex-wrap justify-center gap-2">
                                    <PrimaryButton type="button" onClick={openCreateModal}>
                                        <Plus className="h-4 w-4" />
                                        Input Manual
                                    </PrimaryButton>
                                    <SecondaryButton type="button" onClick={openAiModal}>
                                        <Sparkles className="h-4 w-4 text-brand-500 dark:text-lime-300" />
                                        Bantu Susun dengan AI
                                    </SecondaryButton>
                                </div>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="space-y-3.5">
                        {/* Filter Cepat & Pencarian RKJP */}
                        <div className="flex flex-col gap-2.5 rounded-2xl border border-slate-100 bg-slate-50/75 p-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="flex flex-wrap items-center gap-1.5">
                                {(
                                    [
                                        { key: 'all', label: `Semua (${items.length})` },
                                        { key: 'biaya', label: `Butuh Biaya (${biayaCount})` },
                                        { key: 'non_biaya', label: `Tanpa Biaya (${nonBiayaCount})` },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setCostFilter(tab.key)}
                                        className={`rounded-xl px-3 py-1.5 text-[11px] font-extrabold transition ${
                                            costFilter === tab.key
                                                ? 'bg-slate-900 text-white shadow-pill dark:bg-lime-400 dark:text-slate-950'
                                                : 'border border-slate-200/80 bg-white text-slate-600 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="sikas-num text-[11px] font-bold text-slate-400 dark:text-slate-500">
                                    {filteredItems.length} dari {items.length} baris
                                </span>
                                <div className="relative w-full sm:w-64">
                                    <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="text"
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="Cari identifikasi / kegiatan benahi..."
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

                        {/* Tabel Bento RKJP */}
                        <div className="overflow-hidden rounded-2xl border border-slate-100 dark:border-white/10">
                            <div className="bento-table-wrapper">
                                <table>
                                    <thead>
                                        <tr>
                                            <th className="text-center">No</th>
                                            <th>Identifikasi</th>
                                            <th>Akar Masalah</th>
                                            <th>Kegiatan Benahi</th>
                                            <th>Penjelasan Implementasi</th>
                                            <th className="text-center">Biaya?</th>
                                            {canMutate && <th className="text-right">Aksi</th>}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredItems.map((item, idx) => {
                                            const meta = item.capaian_level ? (CAPAIAN_META[item.capaian_level] ?? CAPAIAN_META.tidak_tersedia) : null;
                                            const sourceMeta = SUMBER_INPUT_META[item.sumber_input];
                                            return (
                                                <tr key={item.id} className="!align-top">
                                                    <td className="sikas-num text-center font-mono !align-top text-slate-500">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="min-w-[175px] !align-top">
                                                        <p className="text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                            {item.identifikasi}
                                                        </p>
                                                        <div className="mt-1.5 flex flex-wrap gap-1">
                                                            {meta && (
                                                                <StatusBadge tone={meta.tone} dot>
                                                                    {meta.shortLabel}
                                                                </StatusBadge>
                                                            )}
                                                            <StatusBadge tone={sourceMeta.tone} dot={false}>
                                                                {sourceMeta.label}
                                                            </StatusBadge>
                                                        </div>
                                                    </td>
                                                    <td className="min-w-[170px] !align-top leading-relaxed">
                                                        {item.akar_masalah}
                                                    </td>
                                                    <td className="min-w-[210px] !align-top font-bold leading-relaxed text-slate-800 dark:text-slate-100">
                                                        {item.kegiatan_benahi}
                                                    </td>
                                                    <td className="min-w-[250px] whitespace-pre-line !align-top text-[11.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                                        {item.penjelasan_implementasi}
                                                    </td>
                                                    <td className="!align-top text-center">
                                                        {item.butuh_biaya ? (
                                                            <div className="flex flex-col items-center gap-1.5">
                                                                <StatusBadge tone="success">Ya</StatusBadge>
                                                                <button
                                                                    type="button"
                                                                    onClick={onGoToArkasTab}
                                                                    className="sikas-num whitespace-nowrap rounded-lg bg-brand-50 px-2 py-0.5 text-[10px] font-extrabold text-brand-700 transition hover:bg-brand-100 dark:bg-lime-400/15 dark:text-lime-300 dark:hover:bg-lime-400/25"
                                                                >
                                                                    {(item.arkas_items_count ?? 0) > 0
                                                                        ? `${item.arkas_items_count} baris ARKAS`
                                                                        : 'Rinci di ARKAS →'}
                                                                </button>
                                                            </div>
                                                        ) : (
                                                            <StatusBadge tone="neutral">Tidak</StatusBadge>
                                                        )}
                                                    </td>
                                                    {canMutate && (
                                                        <td className="!align-top text-right">
                                                            <div className="flex justify-end gap-1.5">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openEditModal(item)}
                                                                    className="sikas-icon-btn h-8 w-8"
                                                                    title="Edit Kegiatan RKJP"
                                                                >
                                                                    <Edit className="h-3.5 w-3.5" />
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => setDeletingItem(item)}
                                                                    className="sikas-icon-btn h-8 w-8 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 dark:hover:border-rose-500/30 dark:hover:bg-rose-500/15 dark:hover:text-rose-300"
                                                                    title="Hapus Kegiatan RKJP"
                                                                >
                                                                    <Trash2 className="h-3.5 w-3.5" />
                                                                </button>
                                                            </div>
                                                        </td>
                                                    )}
                                                </tr>
                                            );
                                        })}
                                        {filteredItems.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={canMutate ? 7 : 6}
                                                    className="py-8 text-center text-[12px] font-semibold text-slate-400"
                                                >
                                                    Tidak ada kegiatan RKJP yang cocok dengan filter atau pencarian.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </Surface>

            {/* 1. Modal Input/Edit Manual RKJP (Fullscreen Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={showFormModal}
                    onClose={() => !savingForm && setShowFormModal(false)}
                    size="fullscreen"
                    maxWidth="full"
                    tone="violet"
                    icon={editingItem ? <Edit /> : <ClipboardList />}
                    title={editingItem ? 'Edit Kegiatan RKJP' : 'Tambah Kegiatan RKJP Manual'}
                    subtitle="Catat identifikasi masalah Rapor Pendidikan, akar masalah, kegiatan benahi, serta status kebutuhannya terhadap anggaran BOSP."
                    headerStats={[
                        { label: 'Mode Form', value: editingItem ? 'Edit Baris' : 'Input Baru', accent: 'white' },
                        {
                            label: 'Kategori Capaian',
                            value: (CAPAIAN_META[formState.capaian_level] ?? CAPAIAN_META.tidak_tersedia).label,
                            accent: (CAPAIAN_META[formState.capaian_level] ?? CAPAIAN_META.tidak_tersedia).heroAccent,
                        },
                        {
                            label: 'Butuh Biaya',
                            value: formState.butuh_biaya ? 'Ya (BOSP)' : 'Tidak (Non-Biaya)',
                            accent: formState.butuh_biaya ? 'lime' : 'sky',
                        },
                    ]}
                    disabledClose={savingForm}
                    asForm
                    onSubmit={handleFormSubmit}
                    bodyClassName="lg:flex lg:flex-col lg:overflow-hidden"
                    footer={
                        <div className="mx-auto flex w-full max-w-[1440px] flex-wrap items-center justify-between gap-2">
                            <span className="text-[11.5px] font-medium text-slate-400">
                                Kolom bertanda * wajib diisi. Tekan Esc atau klik Batal untuk menutup tanpa menyimpan.
                            </span>
                            <div className="flex items-center gap-2.5">
                                <SecondaryButton type="button" onClick={() => setShowFormModal(false)} disabled={savingForm}>
                                    Batal
                                </SecondaryButton>
                                <PrimaryButton type="submit" disabled={savingForm}>
                                    {savingForm ? 'Menyimpan...' : 'Simpan Kegiatan RKJP'}
                                </PrimaryButton>
                            </div>
                        </div>
                    }
                >
                    <div className="mx-auto grid w-full max-w-[1440px] grid-cols-1 gap-5 lg:min-h-0 lg:flex-1 lg:grid-cols-12">
                        <div className="flex flex-col gap-4 lg:col-span-5">
                            <div className="rounded-[22px] border border-white bg-white p-5 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-4 flex items-center gap-2">
                                    <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-black text-white dark:bg-lime-400 dark:text-slate-950">
                                        1
                                    </span>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                        Identitas Indikator & Capaian Rapor
                                    </p>
                                </div>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Kode Indikator (Opsional)" />
                                        <TextInput
                                            value={formState.kode_indikator}
                                            onChange={(e) => setFormState({ ...formState, kode_indikator: e.target.value })}
                                            className={`${PBD_INPUT_CLASS} font-mono`}
                                            placeholder="mis. A.3 atau D.1.5"
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Kategori Capaian Rapor" />
                                        <select
                                            value={formState.capaian_level}
                                            onChange={(e) => setFormState({ ...formState, capaian_level: e.target.value as CapaianLevel })}
                                            className={PBD_SELECT_CLASS}
                                        >
                                            {CAPAIAN_LEVEL_ORDER.map((level) => (
                                                <option key={level} value={level}>
                                                    {CAPAIAN_META[level].label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <InputLabel value="Identifikasi (Indikator Prioritas Perbaikan)" required />
                                        <TextInput
                                            required
                                            value={formState.identifikasi}
                                            onChange={(e) => setFormState({ ...formState, identifikasi: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                            placeholder="Contoh: A.3 Karakter"
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <InputLabel value="Akar Masalah" required />
                                        <TextInput
                                            required
                                            value={formState.akar_masalah}
                                            onChange={(e) => setFormState({ ...formState, akar_masalah: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                            placeholder="Contoh: A.3.12 Kemandirian"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="rounded-[22px] border border-white bg-white p-5 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-3 flex items-center gap-2">
                                    <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-600 text-[11px] font-black text-white dark:bg-mint dark:text-slate-950">
                                        2
                                    </span>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                        Status Kebutuhan Anggaran BOSP
                                    </p>
                                </div>

                                <label
                                    className={`flex cursor-pointer items-start gap-3 rounded-2xl border p-4 text-[12.5px] font-bold transition ${
                                        formState.butuh_biaya
                                            ? 'border-mint/45 bg-pastel-mint/70 text-emerald-950 dark:border-mint/35 dark:bg-mint/15 dark:text-emerald-200'
                                            : 'border-slate-200 bg-slate-50/70 text-slate-700 hover:bg-slate-100/70 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300'
                                    }`}
                                >
                                    <input
                                        type="checkbox"
                                        checked={formState.butuh_biaya}
                                        onChange={(e) => setFormState({ ...formState, butuh_biaya: e.target.checked })}
                                        className="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                    />
                                    <div>
                                        <p>Kegiatan ini membutuhkan anggaran biaya BOSP</p>
                                        <p className="mt-1 text-[11.5px] font-medium leading-relaxed opacity-80">
                                            Jika dicentang, kegiatan otomatis muncul di Tab 3 (Lembar Kerja ARKAS) untuk dirincikan barang/jasa dan kode rekening belanjanya.
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div className="flex flex-col lg:col-span-7 lg:min-h-0">
                            <div className="flex flex-1 flex-col rounded-[22px] border border-white bg-white p-5 shadow-card lg:min-h-0 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-4 flex flex-none items-center gap-2">
                                    <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-black text-white dark:bg-lime-400 dark:text-slate-950">
                                        3
                                    </span>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                        Rincian Kegiatan Pembenahan & Implementasi
                                    </p>
                                </div>
                                <div className="sikas-scroll flex flex-1 flex-col gap-4 overflow-y-auto pr-0.5 lg:min-h-0">
                                    <div>
                                        <InputLabel value="Kegiatan Benahi" required />
                                        <textarea
                                            required
                                            rows={4}
                                            value={formState.kegiatan_benahi}
                                            onChange={(e) => setFormState({ ...formState, kegiatan_benahi: e.target.value })}
                                            className={`${PBD_TEXTAREA_CLASS} text-[13px]`}
                                            placeholder="Tuliskan nama/ringkasan kegiatan pembenahan..."
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Penjelasan Implementasi Kegiatan" required />
                                        <textarea
                                            required
                                            rows={10}
                                            value={formState.penjelasan_implementasi}
                                            onChange={(e) => setFormState({ ...formState, penjelasan_implementasi: e.target.value })}
                                            className={`${PBD_TEXTAREA_CLASS} min-h-[220px] text-[13px]`}
                                            placeholder="Jelaskan langkah konkret pelaksanaan di sekolah..."
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </PbdModalShell>
            )}

            {/* 2. Modal Pilih dari Rekomendasi Kemendikdasmen (6xl × 95vh Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={showRecModal}
                    onClose={() => !savingBatchRec && setShowRecModal(false)}
                    size="workspace"
                    maxWidth="6xl"
                    tone="amber"
                    icon={<BookMarked />}
                    title="Pilih dari Rekomendasi Kemendikdasmen"
                    subtitle="Centang rekomendasi resmi dari sheet 2.2 Prioritas atau 2.1 Keseluruhan untuk dimasukkan sekaligus ke Lembar Kerja RKJP."
                    headerStats={[
                        { label: 'Sheet Aktif', value: recSheetFilter === 'prioritas' ? '2.2 Prioritas' : '2.1 Keseluruhan', accent: 'white' },
                        { label: 'Tampil', value: `${filteredRecs.length} item`, accent: 'amber' },
                        { label: 'Dipilih', value: `${selectedRecIds.length} item`, accent: 'lime' },
                    ]}
                    disabledClose={savingBatchRec}
                    bodyClassName="flex flex-col gap-3.5 lg:overflow-hidden"
                    footer={
                        <>
                            <span className="sikas-num text-[12px] font-bold text-slate-600 dark:text-slate-300">
                                {selectedRecIds.length} rekomendasi dipilih dari {filteredRecs.length} tampil
                            </span>
                            <div className="flex items-center gap-2">
                                <SecondaryButton type="button" onClick={() => setShowRecModal(false)} disabled={savingBatchRec}>
                                    Batal
                                </SecondaryButton>
                                <PrimaryButton
                                    type="button"
                                    disabled={savingBatchRec || selectedRecIds.length === 0}
                                    onClick={handleSaveSelectedRecs}
                                >
                                    {savingBatchRec ? 'Menyimpan...' : 'Simpan ke RKJP'}
                                </PrimaryButton>
                            </div>
                        </>
                    }
                >
                    <div className="flex flex-none flex-col gap-3 rounded-[20px] border border-white bg-white p-3.5 shadow-card sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/[0.03]">
                        <PillTabs
                            value={recSheetFilter}
                            onChange={(k) => setRecSheetFilter(k as 'prioritas' | 'keseluruhan')}
                            variant="soft"
                            items={[
                                { key: 'prioritas', label: '2.2 Prioritas' },
                                { key: 'keseluruhan', label: '2.1 Keseluruhan' },
                            ]}
                        />

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    const visibleIds = filteredRecs.map((r) => r.id);
                                    setSelectedRecIds((prev) => Array.from(new Set([...prev, ...visibleIds])));
                                }}
                                className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                            >
                                Pilih Tampil
                            </button>
                            {selectedRecIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedRecIds([])}
                                    className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold text-rose-600 hover:bg-rose-50 dark:border-white/10 dark:bg-white/5 dark:text-rose-300"
                                >
                                    Bersihkan
                                </button>
                            )}
                            <div className="relative w-full sm:w-64">
                                <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={recSearch}
                                    onChange={(e) => setRecSearch(e.target.value)}
                                    placeholder="Cari indikator / akar masalah..."
                                    className="w-full rounded-xl border border-slate-200/90 bg-slate-50/70 py-2 pl-8 pr-3 text-[11.5px] font-semibold text-slate-800 shadow-sm focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                />
                            </div>
                        </div>
                    </div>

                    <div className="sikas-scroll grid grid-cols-1 gap-3 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pr-1 xl:grid-cols-2">
                        {filteredRecs.map((rec) => {
                            const checked = selectedRecIds.includes(rec.id);
                            const meta = CAPAIAN_META[rec.capaian_level] ?? CAPAIAN_META.tidak_tersedia;
                            return (
                                <label
                                    key={rec.id}
                                    className={`flex cursor-pointer items-start gap-3 rounded-[20px] border p-4 transition-all ${
                                        checked
                                            ? 'border-brand-400 bg-pastel-lavender/35 shadow-sm dark:border-lime-400/50 dark:bg-lime-400/10'
                                            : 'border-white bg-white shadow-sm hover:-translate-y-0.5 hover:border-slate-200 dark:border-white/10 dark:bg-white/[0.03] dark:hover:bg-white/[0.05]'
                                    }`}
                                >
                                    <input
                                        type="checkbox"
                                        checked={checked}
                                        onChange={() =>
                                            setSelectedRecIds((prev) =>
                                                prev.includes(rec.id) ? prev.filter((id) => id !== rec.id) : [...prev, rec.id],
                                            )
                                        }
                                        className="mt-1 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                    />
                                    <div className="min-w-0 flex-1 text-[12px]">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-extrabold text-slate-900 dark:text-white">{rec.identifikasi_nama}</span>
                                            <StatusBadge tone={meta.tone} dot>
                                                {meta.shortLabel}
                                            </StatusBadge>
                                        </div>
                                        <p className="mt-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                            Akar: {rec.akar_masalah_l2 || rec.akar_masalah_l1}
                                        </p>
                                        <p className="mt-1.5 leading-relaxed text-slate-700 dark:text-slate-300">
                                            {rec.kegiatan_benahi}
                                        </p>
                                    </div>
                                </label>
                            );
                        })}
                        {filteredRecs.length === 0 && (
                            <div className="rounded-2xl border border-dashed border-slate-200 py-10 text-center text-[12px] font-semibold text-slate-400 xl:col-span-2 dark:border-white/10">
                                Tidak ada rekomendasi yang cocok dengan pencarian Anda.
                            </div>
                        )}
                    </div>
                </PbdModalShell>
            )}

            {/* 3. Modal Bantu Susun RKJP dengan AI + Pratinjau (6xl × 95vh Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={showAiModal}
                    onClose={() => !aiGenerating && !savingAiBatch && setShowAiModal(false)}
                    size="workspace"
                    maxWidth="6xl"
                    tone="violet"
                    icon={<Sparkles />}
                    title="Bantu Susun Lembar Kerja RKJP dengan AI"
                    subtitle="AI membaca indikator Merah/Kuning/Hijau Rapor Pendidikan, lalu menyarankan draf untuk Anda review sebelum disimpan."
                    headerStats={[
                        {
                            label: 'Fokus Capaian',
                            value: aiFocus === 'kurang' ? 'Merah Saja' : aiFocus === 'kurang_sedang' ? 'Merah & Kuning' : 'Semua',
                            accent: 'white',
                        },
                        { label: 'Maks Usulan', value: `${aiMaxItemsInput || 8} baris`, accent: 'sky' },
                        { label: 'Draf Terpilih', value: `${aiSelectedCount} / ${aiDraftItems.length}`, accent: 'lime' },
                    ]}
                    disabledClose={aiGenerating || savingAiBatch}
                    bodyClassName="flex flex-col gap-3 lg:overflow-hidden"
                    footer={
                        <>
                            <span className="text-[11px] font-medium text-slate-400">
                                Anda dapat mencentang atau mengubah status biaya sebelum menyimpan ke Lembar Kerja RKJP.
                            </span>
                            <div className="flex items-center gap-2">
                                <SecondaryButton
                                    type="button"
                                    onClick={() => setShowAiModal(false)}
                                    disabled={aiGenerating || savingAiBatch}
                                >
                                    Tutup
                                </SecondaryButton>
                                {aiDraftItems.length > 0 && (
                                    <PrimaryButton
                                        type="button"
                                        onClick={handleSaveAiDraft}
                                        disabled={savingAiBatch || aiSelectedCount === 0}
                                    >
                                        {savingAiBatch
                                            ? 'Menyimpan...'
                                            : `Simpan ${aiSelectedCount} Item Terpilih ke RKJP`}
                                    </PrimaryButton>
                                )}
                            </div>
                        </>
                    }
                >
                    <PbdAiStatusBanners
                        hasApiKey={hasApiKey}
                        aiError={aiError}
                        onDismissError={() => setAiError(null)}
                    />

                    <div className="grid grid-cols-1 gap-4 lg:min-h-0 lg:flex-1 lg:grid-cols-12">
                        {/* Kolom Kiri: Parameter AI (Tetap Diam di Kiri) */}
                        <div className="lg:col-span-4">
                            <div className="space-y-3.5 rounded-[20px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <p className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-brand-700 dark:text-lime-300">
                                    Preferensi Penyusunan Draf AI
                                </p>

                                <div className="space-y-3">
                                    <div>
                                        <InputLabel value="Fokus Capaian Rapor" />
                                        <select
                                            value={aiFocus}
                                            onChange={(e) => setAiFocus(e.target.value as any)}
                                            className={PBD_SELECT_CLASS}
                                        >
                                            <option value="kurang">Merah (Kurang) Saja</option>
                                            <option value="kurang_sedang">Merah (Kurang) & Kuning (Sedang)</option>
                                            <option value="semua">Semua (Kurang, Sedang & Penguatan Baik)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Jumlah Usulan Baris (3–20)" />
                                        <TextInput
                                            type="number"
                                            min={3}
                                            max={20}
                                            value={aiMaxItemsInput}
                                            onChange={(e) => setAiMaxItemsInput(e.target.value)}
                                            onBlur={() => {
                                                const parsed = parseInt(aiMaxItemsInput, 10);
                                                const clamped = Number.isNaN(parsed) ? 8 : Math.min(20, Math.max(3, parsed));
                                                setAiMaxItemsInput(String(clamped));
                                            }}
                                            className={`${PBD_INPUT_CLASS} sikas-num font-mono`}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Catatan / Prioritas Sekolah (Opsional)" />
                                        <textarea
                                            rows={3}
                                            value={aiNotes}
                                            onChange={(e) => setAiNotes(e.target.value)}
                                            placeholder="mis. fokus literasi, numerasi, dan penguatan UKS"
                                            className={PBD_TEXTAREA_CLASS}
                                        />
                                    </div>
                                </div>

                                <PrimaryButton
                                    type="button"
                                    onClick={handleGenerateAiDraft}
                                    disabled={aiGenerating || !hasApiKey}
                                    className="w-full"
                                >
                                    <Sparkles className="h-4 w-4" />
                                    {aiGenerating ? 'Menyusun Draf RKJP...' : 'Generate Draf RKJP'}
                                </PrimaryButton>
                            </div>
                        </div>

                        {/* Kolom Kanan: Kanvas Pratinjau (Scroll Mandiri) */}
                        <div className="sikas-scroll lg:col-span-8 lg:min-h-0 lg:overflow-y-auto lg:pr-1">
                            {aiGenerating ? (
                                <PbdAiLoadingSkeleton
                                    label="AI sedang menyusun usulan program & kegiatan benahi RKJP berdasarkan Rapor Pendidikan..."
                                    rows={5}
                                />
                            ) : aiDraftItems.length > 0 ? (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-white bg-white px-4 py-3 shadow-sm dark:border-white/10 dark:bg-white/[0.03]">
                                        <p className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                            Pratinjau Draf RKJP ({aiSelectedCount} dari {aiDraftItems.length} dipilih)
                                        </p>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => setAiDraftItems((prev) => prev.map((d) => ({ ...d, _selected: true })))}
                                                className="rounded-xl border border-slate-200 bg-white px-3 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                            >
                                                Pilih Semua
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setAiDraftItems((prev) => prev.map((d) => ({ ...d, _selected: false })))}
                                                className="rounded-xl border border-slate-200 bg-white px-3 py-1 text-[11px] font-bold text-slate-500 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-400"
                                            >
                                                Batal Pilih
                                            </button>
                                        </div>
                                    </div>

                                    {aiDraftItems.map((draft, idx) => {
                                        const meta = CAPAIAN_META[draft.capaian_level] ?? CAPAIAN_META.kurang;
                                        return (
                                            <div
                                                key={idx}
                                                className={`rounded-[20px] border p-4 text-[12px] transition-all ${
                                                    draft._selected
                                                        ? 'border-brand-300 bg-white shadow-sm dark:border-lime-400/50 dark:bg-white/[0.04]'
                                                        : 'border-slate-200/80 bg-slate-50/50 opacity-60 dark:border-white/10 dark:bg-transparent'
                                                }`}
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <label className="flex cursor-pointer items-start gap-2.5 font-extrabold text-slate-900 dark:text-white">
                                                        <input
                                                            type="checkbox"
                                                            checked={draft._selected}
                                                            onChange={(e) => {
                                                                const next = [...aiDraftItems];
                                                                next[idx] = { ...next[idx], _selected: e.target.checked };
                                                                setAiDraftItems(next);
                                                            }}
                                                            className="mt-1 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                                        />
                                                        <div>
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span>{draft.identifikasi}</span>
                                                                <StatusBadge tone={meta.tone} dot>
                                                                    {meta.shortLabel}
                                                                </StatusBadge>
                                                            </div>
                                                            <p className="mt-0.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                                Akar Masalah: {draft.akar_masalah}
                                                            </p>
                                                        </div>
                                                    </label>

                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            const next = [...aiDraftItems];
                                                            next[idx] = { ...next[idx], butuh_biaya: !next[idx].butuh_biaya };
                                                            setAiDraftItems(next);
                                                        }}
                                                        className={`rounded-full px-3 py-1 text-[10.5px] font-extrabold transition ${
                                                            draft.butuh_biaya
                                                                ? 'bg-pastel-mint text-emerald-800 ring-1 ring-mint/30 dark:bg-mint/15 dark:text-mint'
                                                                : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-white/10 dark:text-slate-300 dark:ring-white/10'
                                                        }`}
                                                    >
                                                        Biaya: {draft.butuh_biaya ? 'Ya (Klik ubah)' : 'Tidak (Klik ubah)'}
                                                    </button>
                                                </div>
                                                <p className="mt-2 font-bold text-slate-800 dark:text-slate-100">{draft.kegiatan_benahi}</p>
                                                <p className="mt-1 leading-relaxed text-slate-600 dark:text-slate-300">
                                                    {draft.penjelasan_implementasi}
                                                </p>
                                                {draft.alasan && (
                                                    <div className="mt-2 rounded-xl bg-pastel-lavender/45 px-3 py-1.5 text-[11px] font-semibold text-brand-800 dark:bg-brand-500/15 dark:text-lime-300">
                                                        Alasan AI: {draft.alasan}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <div className="flex min-h-[340px] flex-col items-center justify-center rounded-[22px] border border-dashed border-slate-200 bg-white/80 p-8 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                    <IconTile tone="violet" size="lg">
                                        <Sparkles />
                                    </IconTile>
                                    <p className="mt-3 text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        Siap Menyusun Draf RKJP Berbasis Data
                                    </p>
                                    <p className="mt-1 max-w-md text-[12px] font-medium text-slate-500 dark:text-slate-400">
                                        Atur fokus capaian & jumlah baris di panel kiri, lalu klik <strong>Generate Draf RKJP</strong>. Anda bebas mencentang atau mengubah status biaya sebelum menyimpan.
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>
                </PbdModalShell>
            )}

            {/* 4. Modal Konfirmasi Hapus RKJP (Compact Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={Boolean(deletingItem)}
                    onClose={() => !deletingBusy && setDeletingItem(null)}
                    size="compact"
                    maxWidth="md"
                    tone="rose"
                    icon={<AlertTriangle />}
                    title="Hapus Kegiatan RKJP?"
                    subtitle="Tindakan ini tidak dapat dibatalkan."
                    disabledClose={deletingBusy}
                    footer={
                        <div className="flex w-full justify-end gap-2">
                            <SecondaryButton type="button" onClick={() => setDeletingItem(null)} disabled={deletingBusy}>
                                Batal
                            </SecondaryButton>
                            <DangerButton type="button" onClick={confirmDelete} disabled={deletingBusy}>
                                {deletingBusy ? 'Menghapus...' : 'Ya, Hapus'}
                            </DangerButton>
                        </div>
                    }
                >
                    <div className="space-y-2.5 text-[12px] text-slate-600 dark:text-slate-300">
                        <p>Anda yakin ingin menghapus kegiatan RKJP berikut?</p>
                        {deletingItem && (
                            <div className="rounded-2xl border border-rose-200/70 bg-pastel-rose/50 p-3 dark:border-rose-500/20 dark:bg-rose-500/10">
                                <p className="font-extrabold text-slate-900 dark:text-white">{deletingItem.identifikasi}</p>
                                <p className="mt-0.5 text-[11.5px] text-slate-700 dark:text-slate-200">
                                    {deletingItem.kegiatan_benahi}
                                </p>
                            </div>
                        )}
                    </div>
                </PbdModalShell>
            )}
        </div>
    );
}
