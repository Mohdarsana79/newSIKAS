import DangerButton from '@/Components/DangerButton';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SearchableSelect from '@/Components/SearchableSelect';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertTriangle,
    Calculator,
    Database,
    Edit,
    Eye,
    FileSpreadsheet,
    Plus,
    Printer,
    Search,
    Sparkles,
    Trash2,
    Wallet,
    X,
} from 'lucide-react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';
import {
    formatRupiah,
    formatUraianArkas,
    type AiArkasSuggestionItem,
    type KodeKegiatanOption,
    type PbdArkasItem,
    type PbdPlan,
    type SshCatalogItem,
} from '../types';
import {
    PBD_ACTION_LINK_CLASS,
    PBD_INPUT_CLASS,
    PBD_SELECT_CLASS,
    PBD_TEXTAREA_CLASS,
    PbdAiLoadingSkeleton,
    PbdAiStatusBanners,
    PbdModalShell,
    PbdRupiahInput,
} from './PbdModalShell';

interface ArkasTabProps {
    plan: PbdPlan;
    canWrite: boolean;
    hasApiKey: boolean;
    satuanOptions: string[];
    kodeKegiatanOptions: KodeKegiatanOption[];
    onNotify: (type: 'success' | 'error', text: string) => void;
}

export default function ArkasTab({
    plan,
    canWrite,
    hasApiKey,
    satuanOptions,
    kodeKegiatanOptions,
    onNotify,
}: ArkasTabProps) {
    const items = plan.arkas_items ?? [];
    const rkjpItems = plan.rkjp_items ?? [];
    const recommendations = plan.recommendations ?? [];
    const rkjpButuhBiaya = useMemo(() => rkjpItems.filter((i) => i.butuh_biaya), [rkjpItems]);
    const canMutate = canWrite && plan.status !== 'final';

    // Mode tampilan & cetak uraian: ARKAS (SSH + No. Rekening) vs SIKAS (Bahasa Jelas)
    const [uraianMode, setUraianMode] = useState<'arkas' | 'sikas'>('arkas');

    // Quick Search & Filter
    const [sourceFilter, setSourceFilter] = useState<'all' | 'manual' | 'ai'>('all');
    const [searchQuery, setSearchQuery] = useState('');

    const grandTotal = useMemo(
        () => items.reduce((acc, row) => acc + Number(row.total || 0), 0),
        [items],
    );
    const targetPagu = Number(plan.target_pagu_anggaran || 0);
    const sisaPagu = targetPagu - grandTotal;
    const progressPct = targetPagu > 0 ? Math.min(100, Math.round((grandTotal / targetPagu) * 100)) : 0;

    // Manual Form Modal
    const [showFormModal, setShowFormModal] = useState(false);
    const [editingItem, setEditingItem] = useState<PbdArkasItem | null>(null);
    const [savingForm, setSavingForm] = useState(false);
    const [formState, setFormState] = useState({
        rkjp_item_id: '' as string,
        kegiatan_benahi: '',
        penjelasan_implementasi: '',
        kegiatan_arkas: '',
        kode_kegiatan_ref: '',
        id_barang_ssh: '',
        uraian_kegiatan_arkas: '',
        kode_rekening_ref: '',
        uraian_sikas: '',
        bulan_dianggarkan: 'Maret',
        jumlah: '1',
        satuan: 'paket',
        harga_satuan: '0',
    });

    // SSH Catalog Search inside Manual Modal
    const [sshQuery, setSshQuery] = useState('');
    const [sshResults, setSshResults] = useState<SshCatalogItem[]>([]);
    const [sshLoading, setSshLoading] = useState(false);
    const [sshYearUsed, setSshYearUsed] = useState<number | null>(null);
    const [selectedSshBatasAtas, setSelectedSshBatasAtas] = useState<number | null>(null);

    useEffect(() => {
        if (!showFormModal) return;
        let cancelled = false;
        const timer = window.setTimeout(async () => {
            setSshLoading(true);
            try {
                const res = await axios.get(route('pbd-arkas.ssh-search'), {
                    params: {
                        q: sshQuery.trim(),
                        year: plan.tahun_perencanaan,
                        limit: 20,
                    },
                });
                if (!cancelled && res.data?.success) {
                    setSshResults(res.data.items ?? []);
                    setSshYearUsed(res.data.year ?? null);
                }
            } catch {
                if (!cancelled) {
                    setSshResults([]);
                }
            } finally {
                if (!cancelled) {
                    setSshLoading(false);
                }
            }
        }, 280);

        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [showFormModal, sshQuery, plan.tahun_perencanaan]);

    // Suggested Kegiatan ARKAS based on linked RKJP recommendation
    const linkedArkasSuggestions = useMemo(() => {
        if (!formState.rkjp_item_id) return [];
        const rkjp = rkjpItems.find((r) => String(r.id) === formState.rkjp_item_id);
        if (!rkjp?.recommendation_id) return [];
        const rec = recommendations.find((r) => r.id === rkjp.recommendation_id);
        return rec?.kegiatan_arkas_list ?? [];
    }, [formState.rkjp_item_id, rkjpItems, recommendations]);

    const kodeKegiatanSelectOptions = useMemo(() => {
        const mapped = kodeKegiatanOptions.map((k) => ({
            id: k.kode,
            kode: k.kode,
            uraian: k.uraian,
        }));
        const currentKode = formState.kode_kegiatan_ref.trim();
        if (currentKode && !mapped.some((k) => k.kode === currentKode)) {
            mapped.unshift({
                id: currentKode,
                kode: currentKode,
                uraian: formState.kegiatan_arkas || currentKode,
            });
        }
        return mapped;
    }, [kodeKegiatanOptions, formState.kode_kegiatan_ref, formState.kegiatan_arkas]);

    // AI Draft Modal
    const [showAiModal, setShowAiModal] = useState(false);
    const [selectedRkjpIds, setSelectedRkjpIds] = useState<number[]>([]);
    const [catatanAnggaran, setCatatanAnggaran] = useState('');
    const [aiGenerating, setAiGenerating] = useState(false);
    const [aiError, setAiError] = useState<string | null>(null);
    const [aiDraftItems, setAiDraftItems] = useState<(AiArkasSuggestionItem & { _selected: boolean })[]>([]);
    const [savingAiBatch, setSavingAiBatch] = useState(false);

    // Delete Modal
    const [deletingItem, setDeletingItem] = useState<PbdArkasItem | null>(null);
    const [deletingBusy, setDeletingBusy] = useState(false);

    const openCreateModal = () => {
        if (!canMutate) return;
        const defaultRkjp = rkjpButuhBiaya[0] ?? null;
        setEditingItem(null);
        setSshQuery('');
        setSelectedSshBatasAtas(null);
        setFormState({
            rkjp_item_id: defaultRkjp ? String(defaultRkjp.id) : '',
            kegiatan_benahi: defaultRkjp ? defaultRkjp.kegiatan_benahi : '',
            penjelasan_implementasi: defaultRkjp ? defaultRkjp.penjelasan_implementasi : '',
            kegiatan_arkas: '',
            kode_kegiatan_ref: '',
            id_barang_ssh: '',
            uraian_kegiatan_arkas: '',
            kode_rekening_ref: '',
            uraian_sikas: '',
            bulan_dianggarkan: 'Maret',
            jumlah: '1',
            satuan: satuanOptions[0] || 'paket',
            harga_satuan: '0',
        });
        setShowFormModal(true);
    };

    const openEditModal = (item: PbdArkasItem) => {
        if (!canMutate) return;
        setEditingItem(item);
        setSshQuery('');
        setSelectedSshBatasAtas(null);
        setFormState({
            rkjp_item_id: item.rkjp_item_id ? String(item.rkjp_item_id) : '',
            kegiatan_benahi: item.kegiatan_benahi,
            penjelasan_implementasi: item.penjelasan_implementasi,
            kegiatan_arkas: item.kegiatan_arkas,
            kode_kegiatan_ref: item.kode_kegiatan_ref || '',
            id_barang_ssh: item.id_barang_ssh || '',
            uraian_kegiatan_arkas: item.uraian_kegiatan_arkas,
            kode_rekening_ref: item.kode_rekening_ref || '',
            uraian_sikas: item.uraian_sikas || '',
            bulan_dianggarkan: item.bulan_dianggarkan,
            jumlah: String(item.jumlah),
            satuan: item.satuan,
            harga_satuan: String(item.harga_satuan),
        });
        setShowFormModal(true);
    };

    const handlePickSshItem = (ssh: SshCatalogItem) => {
        const batas = Number(ssh.batas_atas || 0);
        setSelectedSshBatasAtas(batas > 0 ? batas : null);
        setFormState((prev) => {
            const currentHarga = Number(prev.harga_satuan || 0);
            const nextHarga =
                batas > 0 && (currentHarga <= 0 || currentHarga > batas)
                    ? String(Math.round(batas))
                    : prev.harga_satuan;

            return {
                ...prev,
                id_barang_ssh: ssh.id_barang,
                uraian_kegiatan_arkas: ssh.nama_barang,
                kode_rekening_ref: ssh.kode_rekening || '',
                satuan: ssh.satuan || prev.satuan,
                harga_satuan: nextHarga,
            };
        });
    };

    const handleSelectKodeKegiatan = (kodeValue: string) => {
        const normalized = kodeValue.trim().toLowerCase();
        const matched = kodeKegiatanOptions.find((k) => k.kode.trim().toLowerCase() === normalized);
        setFormState((prev) => ({
            ...prev,
            kode_kegiatan_ref: matched ? matched.kode : kodeValue,
            kegiatan_arkas: matched ? matched.uraian : prev.kegiatan_arkas,
        }));
    };

    const handleSelectRkjpInForm = (rkjpIdStr: string) => {
        const rkjp = rkjpItems.find((r) => String(r.id) === rkjpIdStr);
        setFormState((prev) => ({
            ...prev,
            rkjp_item_id: rkjpIdStr,
            kegiatan_benahi: rkjp ? rkjp.kegiatan_benahi : prev.kegiatan_benahi,
            penjelasan_implementasi: rkjp ? rkjp.penjelasan_implementasi : prev.penjelasan_implementasi,
        }));
    };

    const handleFormSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!canMutate) return;
        if (!formState.uraian_kegiatan_arkas.trim()) {
            onNotify('error', 'Pilih item barang/jasa dari Katalog SSH ARKAS Tools di panel kiri terlebih dahulu.');
            return;
        }
        setSavingForm(true);

        const payload = {
            rkjp_item_id: formState.rkjp_item_id ? Number(formState.rkjp_item_id) : null,
            kegiatan_benahi: formState.kegiatan_benahi,
            penjelasan_implementasi: formState.penjelasan_implementasi,
            kegiatan_arkas: formState.kegiatan_arkas,
            kode_kegiatan_ref: formState.kode_kegiatan_ref || null,
            id_barang_ssh: formState.id_barang_ssh || null,
            uraian_kegiatan_arkas: formState.uraian_kegiatan_arkas,
            kode_rekening_ref: formState.kode_rekening_ref || null,
            uraian_sikas: formState.uraian_sikas.trim() || null,
            bulan_dianggarkan: formState.bulan_dianggarkan,
            jumlah: Number(formState.jumlah || 1),
            satuan: formState.satuan,
            harga_satuan: Number(formState.harga_satuan || 0),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setShowFormModal(false);
                onNotify('success', editingItem ? 'Rincian ARKAS diperbarui.' : 'Rincian ARKAS ditambahkan.');
            },
            onFinish: () => setSavingForm(false),
        };

        if (editingItem) {
            router.put(route('pbd-arkas.arkas.update', [plan.id, editingItem.id]), payload, options);
        } else {
            router.post(route('pbd-arkas.arkas.store', plan.id), { ...payload, sumber_input: 'manual' }, options);
        }
    };

    const confirmDelete = () => {
        if (!canMutate || !deletingItem) return;
        setDeletingBusy(true);
        router.delete(route('pbd-arkas.arkas.destroy', [plan.id, deletingItem.id]), {
            preserveScroll: true,
            onSuccess: () => {
                setDeletingItem(null);
                onNotify('success', 'Baris Lembar Kerja ARKAS berhasil dihapus.');
            },
            onFinish: () => setDeletingBusy(false),
        });
    };

    const filteredItems = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return items.filter((item) => {
            if (sourceFilter === 'manual' && item.sumber_input !== 'manual') return false;
            if (sourceFilter === 'ai' && item.sumber_input !== 'ai') return false;
            if (!q) return true;
            return (
                item.kegiatan_benahi.toLowerCase().includes(q) ||
                item.kegiatan_arkas.toLowerCase().includes(q) ||
                (item.kode_kegiatan_ref || '').toLowerCase().includes(q) ||
                item.uraian_kegiatan_arkas.toLowerCase().includes(q) ||
                (item.kode_rekening_ref || '').toLowerCase().includes(q) ||
                (item.uraian_sikas || '').toLowerCase().includes(q) ||
                item.bulan_dianggarkan.toLowerCase().includes(q)
            );
        });
    }, [items, sourceFilter, searchQuery]);

    const openAiDraftModal = () => {
        const unbudgetedIds = rkjpButuhBiaya
            .filter((r) => (r.arkas_items_count ?? 0) === 0)
            .map((r) => r.id);
        setSelectedRkjpIds(unbudgetedIds.length > 0 ? unbudgetedIds : rkjpButuhBiaya.map((r) => r.id));
        setAiDraftItems([]);
        setAiError(null);
        setShowAiModal(true);
    };

    const handleGenerateAiDraft = async () => {
        if (!canMutate || selectedRkjpIds.length === 0) return;
        setAiError(null);
        setAiGenerating(true);
        try {
            const res = await axios.post(
                route('pbd-arkas.ai.suggest-arkas', plan.id),
                {
                    rkjp_item_ids: selectedRkjpIds,
                    catatan_anggaran: catatanAnggaran,
                },
                { timeout: 180000 },
            );
            if (res.data?.success && Array.isArray(res.data.items)) {
                setAiDraftItems(
                    res.data.items.map((row: AiArkasSuggestionItem) => ({
                        ...row,
                        _selected: true,
                    })),
                );
                if (Array.isArray(res.data.warnings) && res.data.warnings.length > 0) {
                    const warnText = `Sebagian batch tidak selesai: ${res.data.warnings[0]}`;
                    setAiError(warnText);
                    onNotify('error', warnText);
                }
            } else {
                const msg = res.data?.message || 'AI gagal merincikan anggaran ARKAS.';
                setAiError(msg);
                onNotify('error', msg);
            }
        } catch (err: any) {
            const validationErrors = err?.response?.data?.errors;
            const firstValidationMsg = validationErrors
                ? (Object.values(validationErrors).flat()[0] as string | undefined)
                : undefined;
            const msg = firstValidationMsg || err?.response?.data?.message || 'Gagal menghubungi AI untuk merincikan ARKAS.';
            setAiError(msg);
            onNotify('error', msg);
        } finally {
            setAiGenerating(false);
        }
    };

    const handleSaveAiBatch = () => {
        if (!canMutate) return;
        const selected = aiDraftItems.filter((i) => i._selected);
        if (selected.length === 0) return;

        setSavingAiBatch(true);
        router.post(
            route('pbd-arkas.arkas.batch', plan.id),
            {
                items: selected.map((row) => ({
                    rkjp_item_id: row.rkjp_item_id,
                    kegiatan_benahi: row.kegiatan_benahi,
                    penjelasan_implementasi: row.penjelasan_implementasi,
                    kegiatan_arkas: row.kegiatan_arkas,
                    kode_kegiatan_ref: row.kode_kegiatan_ref,
                    id_barang_ssh: row.id_barang_ssh,
                    uraian_kegiatan_arkas: row.uraian_kegiatan_arkas,
                    kode_rekening_ref: row.kode_rekening_ref,
                    uraian_sikas: row.uraian_sikas,
                    bulan_dianggarkan: row.bulan_dianggarkan,
                    jumlah: Number(row.jumlah || 1),
                    satuan: row.satuan,
                    harga_satuan: Number(row.harga_satuan || 0),
                    sumber_input: 'ai',
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowAiModal(false);
                    setAiDraftItems([]);
                    onNotify('success', `${selected.length} baris rancangan ARKAS hasil AI berhasil disimpan.`);
                },
                onFinish: () => setSavingAiBatch(false),
            },
        );
    };

    const liveFormTotal = Number(formState.jumlah || 0) * Number(formState.harga_satuan || 0);
    const aiSelectedCount = aiDraftItems.filter((i) => i._selected).length;
    const aiSelectedTotal = aiDraftItems
        .filter((i) => i._selected)
        .reduce((acc, i) => acc + Number(i.jumlah || 0) * Number(i.harga_satuan || 0), 0);
    const aiCount = items.filter((i) => i.sumber_input === 'ai').length;
    const manualCount = items.filter((i) => i.sumber_input === 'manual').length;
    const projectedRemainingAfterAi = sisaPagu - aiSelectedTotal;
    const exceedsSshBatas =
        selectedSshBatasAtas !== null && Number(formState.harga_satuan || 0) > selectedSshBatasAtas;

    const arkasPdfUrl = `${route('pbd-arkas.export.arkas-pdf', plan.id)}?uraian_mode=${uraianMode}`;
    const excelExportUrl = `${route('pbd-arkas.export.excel', plan.id)}?uraian_mode=${uraianMode}`;

    return (
        <div className="space-y-4">
            {/* Hero Bento Monitor Target Pagu */}
            <div className="sikas-card relative overflow-hidden p-4 sm:p-5">
                <div
                    aria-hidden
                    className={`pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full blur-3xl ${
                        sisaPagu < 0 && targetPagu > 0
                            ? 'bg-pastel-rose/90 dark:bg-rose-500/15'
                            : 'bg-pastel-sky/90 dark:bg-sky/15'
                    }`}
                />
                <div
                    aria-hidden
                    className="pointer-events-none absolute -bottom-12 left-1/3 h-32 w-32 rounded-full bg-lime-200/45 blur-3xl dark:bg-lime-400/10"
                />

                <div className="relative space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <IconTile tone={sisaPagu < 0 && targetPagu > 0 ? 'rose' : 'sky'} size="md">
                                <Wallet />
                            </IconTile>
                            <div>
                                <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                    Monitor Pagu & Rancangan ARKAS {plan.tahun_perencanaan}
                                </p>
                                <p className="text-[12.5px] font-bold text-slate-700 dark:text-slate-200">
                                    Acuan Dana: <span className="font-extrabold text-slate-900 dark:text-white">{plan.sumber_dana_acuan}</span>
                                </p>
                            </div>
                        </div>

                        {targetPagu > 0 && (
                            <StatusBadge
                                tone={sisaPagu < 0 ? 'danger' : progressPct >= 95 ? 'success' : 'violet'}
                                dot
                            >
                                {sisaPagu < 0 ? 'Melebihi Target Pagu' : `${progressPct}% Terencana`}
                            </StatusBadge>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total Rancangan ARKAS
                            </p>
                            <p className="sikas-num mt-1 text-[18px] font-extrabold text-slate-900 dark:text-white">
                                {formatRupiah(grandTotal)}
                            </p>
                        </div>
                        <div className="rounded-2xl border border-slate-100 bg-slate-50/75 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Target Estimasi Pagu
                            </p>
                            <p className="sikas-num mt-1 text-[18px] font-extrabold text-slate-800 dark:text-slate-100">
                                {targetPagu > 0 ? formatRupiah(targetPagu) : 'Belum ditetapkan'}
                            </p>
                        </div>
                        <div
                            className={`rounded-2xl border p-3.5 ${
                                targetPagu <= 0
                                    ? 'border-slate-100 bg-slate-50/75 dark:border-white/10 dark:bg-white/[0.03]'
                                    : sisaPagu < 0
                                      ? 'border-rose-200/70 bg-pastel-rose/55 dark:border-rose-500/25 dark:bg-rose-500/10'
                                      : 'border-mint/25 bg-pastel-mint/55 dark:border-mint/25 dark:bg-mint/10'
                            }`}
                        >
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                {targetPagu > 0 && sisaPagu < 0 ? 'Kelebihan Pagu' : 'Sisa Pagu Tersedia'}
                            </p>
                            <p
                                className={`sikas-num mt-1 text-[18px] font-extrabold ${
                                    targetPagu <= 0
                                        ? 'text-slate-600 dark:text-slate-300'
                                        : sisaPagu < 0
                                          ? 'text-rose-600 dark:text-rose-300'
                                          : 'text-emerald-700 dark:text-mint'
                                }`}
                            >
                                {targetPagu > 0 ? formatRupiah(Math.abs(sisaPagu)) : '—'}
                            </p>
                        </div>
                    </div>

                    {targetPagu > 0 && (
                        <div className="space-y-1.5">
                            <div className="h-2.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                <div
                                    className={`h-full rounded-full transition-all duration-500 ${
                                        sisaPagu < 0
                                            ? 'bg-gradient-to-r from-rose-400 to-rose-500'
                                            : 'bg-gradient-to-r from-brand-500 via-sky-500 to-lime-400'
                                    }`}
                                    style={{ width: `${progressPct}%` }}
                                />
                            </div>
                        </div>
                    )}
                </div>
            </div>

            <Surface
                title={`Lembar Kerja Rancangan ARKAS ${plan.tahun_perencanaan}`}
                subtitle={`${items.length} baris rincian belanja · Mode aktif: ${
                    uraianMode === 'sikas' ? 'Uraian SIKAS (Bahasa Jelas)' : 'Uraian ARKAS (SSH + No. Rekening)'
                }`}
                icon={
                    <IconTile tone="sky" size="md">
                        <Calculator />
                    </IconTile>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={arkasPdfUrl}
                            target="_blank"
                            rel="noreferrer"
                            className={PBD_ACTION_LINK_CLASS}
                        >
                            <Printer className="h-3.5 w-3.5" />
                            {uraianMode === 'sikas' ? 'Cetak PDF (SIKAS)' : 'Cetak PDF (ARKAS)'}
                        </a>
                        <a
                            href={excelExportUrl}
                            className={PBD_ACTION_LINK_CLASS}
                        >
                            <FileSpreadsheet className="h-3.5 w-3.5" />
                            Excel ({uraianMode === 'sikas' ? 'SIKAS' : 'ARKAS'})
                        </a>
                        {canMutate && (
                            <>
                                {rkjpButuhBiaya.length > 0 && (
                                    <SecondaryButton type="button" onClick={openAiDraftModal}>
                                        <Sparkles className="h-3.5 w-3.5 text-brand-500 dark:text-lime-300" />
                                        Bantu Rincikan AI
                                    </SecondaryButton>
                                )}
                                <PrimaryButton type="button" onClick={openCreateModal}>
                                    <Plus className="h-4 w-4" />
                                    Tambah Baris Manual
                                </PrimaryButton>
                            </>
                        )}
                    </div>
                }
            >
                {items.length === 0 ? (
                    <EmptyState
                        icon={<Calculator className="h-7 w-7" />}
                        title="Lembar Kerja ARKAS Belum Diisi"
                        description="Rincikan kegiatan RKJP yang membutuhkan biaya secara manual dari katalog SSH ARKAS atau gunakan bantuan AI untuk memetakan Uraian SSH beserta Uraian SIKAS-nya."
                        action={
                            canMutate ? (
                                <div className="flex flex-wrap justify-center gap-2">
                                    <PrimaryButton type="button" onClick={openCreateModal}>
                                        <Plus className="h-4 w-4" />
                                        Tambah Rincian Manual
                                    </PrimaryButton>
                                    {rkjpButuhBiaya.length > 0 && (
                                        <SecondaryButton type="button" onClick={openAiDraftModal}>
                                            <Sparkles className="h-4 w-4 text-brand-500 dark:text-lime-300" />
                                            Bantu Rincikan dengan AI
                                        </SecondaryButton>
                                    )}
                                </div>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="space-y-3.5">
                        {/* Mode Switcher Cek Uraian ARKAS vs Cek Uraian SIKAS */}
                        <div className="flex flex-col gap-2.5 rounded-2xl border border-brand-200/60 bg-pastel-lavender/30 p-3 sm:flex-row sm:items-center sm:justify-between dark:border-brand-400/20 dark:bg-brand-500/10">
                            <div className="flex items-center gap-2">
                                <Eye className="h-4 w-4 text-brand-600 dark:text-lime-300" />
                                <span className="text-[11.5px] font-extrabold text-slate-800 dark:text-slate-100">
                                    Tampilan & Cetak Kolom Uraian:
                                </span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setUraianMode('arkas')}
                                    className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11.5px] font-extrabold transition ${
                                        uraianMode === 'arkas'
                                            ? 'bg-slate-900 text-white shadow-pill dark:bg-white dark:text-slate-950'
                                            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200'
                                    }`}
                                >
                                    <Database className="h-3.5 w-3.5" />
                                    Cek Uraian ARKAS (SSH)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setUraianMode('sikas')}
                                    className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11.5px] font-extrabold transition ${
                                        uraianMode === 'sikas'
                                            ? 'bg-lime-400 text-slate-950 shadow-lime'
                                            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200'
                                    }`}
                                >
                                    <Sparkles className="h-3.5 w-3.5" />
                                    Cek Uraian SIKAS
                                </button>
                            </div>
                        </div>

                        {/* Filter Cepat & Pencarian ARKAS */}
                        <div className="flex flex-col gap-2.5 rounded-2xl border border-slate-100 bg-slate-50/75 p-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="flex flex-wrap items-center gap-1.5">
                                {(
                                    [
                                        { key: 'all', label: `Semua (${items.length})` },
                                        { key: 'ai', label: `Bantuan AI (${aiCount})` },
                                        { key: 'manual', label: `Input Manual (${manualCount})` },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setSourceFilter(tab.key)}
                                        className={`rounded-xl px-3 py-1.5 text-[11px] font-extrabold transition ${
                                            sourceFilter === tab.key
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
                                        placeholder="Cari kegiatan / uraian / rekening..."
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

                        {/* Tabel Bento ARKAS */}
                        <div className="overflow-hidden rounded-2xl border border-slate-100 dark:border-white/10">
                            <div className="bento-table-wrapper">
                                <table>
                                    <thead>
                                        <tr>
                                            <th className="text-center">No</th>
                                            <th>Kegiatan Benahi</th>
                                            <th>Penjelasan Implementasi</th>
                                            <th>Kegiatan ARKAS</th>
                                            <th>
                                                {uraianMode === 'sikas'
                                                    ? 'Uraian Kegiatan (SIKAS)'
                                                    : 'Uraian Kegiatan ARKAS (SSH)'}
                                            </th>
                                            <th className="text-center">Bulan</th>
                                            <th className="text-right">Jml</th>
                                            <th className="text-center">Satuan</th>
                                            <th className="text-right">Harga Satuan</th>
                                            <th className="text-right">Total</th>
                                            {canMutate && <th className="text-right">Aksi</th>}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredItems.map((item, idx) => (
                                            <tr key={item.id} className="!align-top">
                                                <td className="sikas-num !align-top text-center font-mono text-slate-500">
                                                    {idx + 1}
                                                </td>
                                                <td className="min-w-[155px] !align-top font-bold leading-relaxed text-slate-800 dark:text-slate-100">
                                                    {item.kegiatan_benahi}
                                                </td>
                                                <td className="min-w-[175px] !align-top text-[11.5px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                                                    {item.penjelasan_implementasi}
                                                </td>
                                                <td className="min-w-[175px] !align-top">
                                                    <div className="font-extrabold leading-snug text-slate-900 dark:text-white">
                                                        {item.kegiatan_arkas}
                                                    </div>
                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                        {item.kode_kegiatan_ref && (
                                                            <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                                {item.kode_kegiatan_ref}
                                                            </span>
                                                        )}
                                                        {item.sumber_input === 'ai' && (
                                                            <StatusBadge tone="violet" dot={false}>
                                                                AI
                                                            </StatusBadge>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="min-w-[220px] !align-top">
                                                    {uraianMode === 'sikas' ? (
                                                        <div>
                                                            <p className="font-bold leading-relaxed text-slate-900 dark:text-white">
                                                                {formatUraianArkas(
                                                                    item.uraian_sikas || item.uraian_kegiatan_arkas,
                                                                    item.kode_rekening_ref,
                                                                )}
                                                            </p>
                                                            <div className="mt-1 flex flex-wrap gap-1">
                                                                {item.kode_rekening_ref && (
                                                                    <span className="inline-block rounded-md bg-pastel-sky px-1.5 py-0.5 font-mono text-[10px] font-bold text-sky-800 dark:bg-sky/15 dark:text-sky-300">
                                                                        Rek: {item.kode_rekening_ref}
                                                                    </span>
                                                                )}
                                                                {!item.uraian_sikas && (
                                                                    <span className="inline-block rounded-md bg-pastel-amber px-1.5 py-0.5 text-[10px] font-bold text-amber-700 dark:bg-amber-400/15 dark:text-amber-300">
                                                                        Mengikuti uraian ARKAS (edit manual untuk menyesuaikan)
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <div>
                                                            <p className="font-semibold leading-relaxed text-slate-800 dark:text-slate-200">
                                                                {formatUraianArkas(item.uraian_kegiatan_arkas, item.kode_rekening_ref)}
                                                            </p>
                                                            {item.kode_rekening_ref && (
                                                                <span className="mt-1 inline-block rounded-md bg-pastel-sky px-1.5 py-0.5 font-mono text-[10px] font-bold text-sky-800 dark:bg-sky/15 dark:text-sky-300">
                                                                    Rek: {item.kode_rekening_ref}
                                                                </span>
                                                            )}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="!align-top whitespace-nowrap text-center">
                                                    <StatusBadge tone="info" dot={false}>
                                                        {item.bulan_dianggarkan}
                                                    </StatusBadge>
                                                </td>
                                                <td className="sikas-num !align-top whitespace-nowrap text-right font-mono font-bold">
                                                    {item.jumlah}
                                                </td>
                                                <td className="!align-top whitespace-nowrap text-center">{item.satuan}</td>
                                                <td className="sikas-num !align-top whitespace-nowrap text-right font-mono">
                                                    {formatRupiah(item.harga_satuan)}
                                                </td>
                                                <td className="sikas-num !align-top whitespace-nowrap text-right font-mono font-extrabold text-slate-900 dark:text-white">
                                                    {formatRupiah(item.total)}
                                                </td>
                                                {canMutate && (
                                                    <td className="!align-top text-right">
                                                        <div className="flex justify-end gap-1.5">
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditModal(item)}
                                                                className="sikas-icon-btn h-8 w-8"
                                                                title="Edit Baris ARKAS"
                                                            >
                                                                <Edit className="h-3.5 w-3.5" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => setDeletingItem(item)}
                                                                className="sikas-icon-btn h-8 w-8 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 dark:hover:border-rose-500/30 dark:hover:bg-rose-500/15 dark:hover:text-rose-300"
                                                                title="Hapus Baris ARKAS"
                                                            >
                                                                <Trash2 className="h-3.5 w-3.5" />
                                                            </button>
                                                        </div>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                        {filteredItems.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={canMutate ? 11 : 10}
                                                    className="py-8 text-center text-[12px] font-semibold text-slate-400"
                                                >
                                                    Tidak ada baris rancangan ARKAS yang cocok dengan filter atau pencarian.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                    <tfoot>
                                        <tr className="bg-lime-100/70 font-extrabold dark:bg-lime-400/10">
                                            <td
                                                colSpan={9}
                                                className="px-4 py-3 text-right text-[11px] uppercase tracking-wider text-slate-700 dark:text-slate-200"
                                            >
                                                Total Rancangan Lembar Kerja ARKAS
                                            </td>
                                            <td className="sikas-num whitespace-nowrap px-4 py-3 text-right font-mono text-[13px] font-extrabold text-brand-700 dark:text-lime-300">
                                                {formatRupiah(grandTotal)}
                                            </td>
                                            {canMutate && <td />}
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </Surface>

            {/* 1. Modal Input/Edit Manual ARKAS + Picker Katalog SSH (Fullscreen Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={showFormModal}
                    onClose={() => !savingForm && setShowFormModal(false)}
                    size="fullscreen"
                    maxWidth="full"
                    tone="sky"
                    icon={editingItem ? <Edit /> : <Calculator />}
                    title={editingItem ? 'Edit Baris Lembar Kerja ARKAS' : 'Tambah Baris Lembar Kerja ARKAS'}
                    subtitle="Pilih item dari Katalog SSH ARKAS Tools (otomatis mengisi rekening, satuan, dan batas atas harga) lalu lengkapi pemetaan kegiatan & Uraian SIKAS."
                    headerStats={[
                        { label: 'Status SSH', value: formState.id_barang_ssh ? 'Terhubung SSH' : 'Input Manual', accent: formState.id_barang_ssh ? 'lime' : 'amber' },
                        {
                            label: 'Batas Atas SSH',
                            value: selectedSshBatasAtas !== null ? formatRupiah(selectedSshBatasAtas) : 'Tidak dibatasi',
                            accent: 'sky',
                        },
                        { label: 'Estimasi Baris', value: formatRupiah(liveFormTotal), accent: 'lime' },
                    ]}
                    disabledClose={savingForm}
                    asForm
                    onSubmit={handleFormSubmit}
                    bodyClassName="lg:flex lg:flex-col lg:overflow-hidden"
                    footer={
                        <div className="mx-auto flex w-full max-w-[1520px] flex-wrap items-center justify-between gap-2">
                            <span className="sikas-num text-[12px] font-bold text-slate-500 dark:text-slate-400">
                                Estimasi Total Baris: <strong className="text-slate-900 dark:text-white">{formatRupiah(liveFormTotal)}</strong>
                            </span>
                            <div className="flex items-center gap-2.5">
                                <SecondaryButton type="button" onClick={() => setShowFormModal(false)} disabled={savingForm}>
                                    Batal
                                </SecondaryButton>
                                <PrimaryButton type="submit" disabled={savingForm}>
                                    {savingForm ? 'Menyimpan...' : 'Simpan Baris ARKAS'}
                                </PrimaryButton>
                            </div>
                        </div>
                    }
                >
                    <div className="mx-auto grid w-full max-w-[1520px] grid-cols-1 gap-5 lg:min-h-0 lg:flex-1 lg:grid-cols-12">
                        {/* Kolom Kiri: Panel Penuh Katalog SSH ARKAS Tools (1 Scrollbar Bersih) */}
                        <div className="flex flex-col rounded-[22px] border border-brand-200/70 bg-white p-4 shadow-card lg:col-span-4 lg:min-h-0 dark:border-brand-400/20 dark:bg-white/[0.03]">
                            <div className="flex flex-none flex-wrap items-start justify-between gap-2">
                                <div className="flex items-start gap-2">
                                    <span className="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-black text-white dark:bg-lime-400 dark:text-slate-950">
                                        1
                                    </span>
                                    <div>
                                        <p className="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-brand-700 dark:text-lime-300">
                                            <Database className="h-3.5 w-3.5" />
                                            Katalog SSH ARKAS Tools {sshYearUsed ? `(${sshYearUsed})` : ''}
                                        </p>
                                        <p className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500">
                                            Klik barang/jasa untuk mengisi uraian, rekening & harga batas atas.
                                        </p>
                                    </div>
                                </div>
                                {formState.id_barang_ssh && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSelectedSshBatasAtas(null);
                                            setFormState((prev) => ({
                                                ...prev,
                                                id_barang_ssh: '',
                                                uraian_kegiatan_arkas: '',
                                                kode_rekening_ref: '',
                                            }));
                                        }}
                                        className="inline-flex items-center gap-1 rounded-full bg-pastel-mint px-2.5 py-0.5 text-[10.5px] font-extrabold text-emerald-800 transition hover:bg-emerald-200 dark:bg-mint/15 dark:text-mint"
                                        title="Lepas tautan item SSH"
                                    >
                                        <span>Terhubung SSH</span>
                                        <X className="h-3 w-3" />
                                    </button>
                                )}
                            </div>

                            <div className="relative mt-3 flex-none">
                                <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={sshQuery}
                                    onChange={(e) => setSshQuery(e.target.value)}
                                    placeholder="Cari SSH (Narasumber, HVS, Konsumsi, 5.1.02)..."
                                    className="h-[40px] w-full rounded-xl border border-slate-200/90 bg-slate-50/70 py-2 pl-8 pr-8 text-[12px] font-semibold text-slate-800 shadow-sm focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                />
                                {sshQuery && (
                                    <button
                                        type="button"
                                        onClick={() => setSshQuery('')}
                                        className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>

                            <div className="sikas-scroll mt-3 min-h-[260px] flex-1 space-y-1.5 overflow-y-auto rounded-2xl border border-slate-100 bg-slate-50/60 p-2 dark:border-white/10 dark:bg-[#15131F]">
                                {sshLoading ? (
                                    <p className="px-3 py-3 text-[11.5px] font-semibold text-slate-400">
                                        Memuat katalog SSH ARKAS...
                                    </p>
                                ) : sshResults.length === 0 ? (
                                    <p className="px-3 py-3 text-[11.5px] font-semibold text-slate-400">
                                        Tidak ditemukan item SSH untuk kata kunci tersebut.
                                    </p>
                                ) : (
                                    sshResults.map((ssh) => {
                                        const active = formState.id_barang_ssh === ssh.id_barang;
                                        return (
                                            <button
                                                key={ssh.id_barang}
                                                type="button"
                                                onClick={() => handlePickSshItem(ssh)}
                                                className={`flex w-full items-start justify-between gap-2.5 rounded-xl border px-3 py-2.5 text-left text-[12px] transition ${
                                                    active
                                                        ? 'border-lime-400 bg-lime-100/80 text-slate-900 shadow-sm dark:bg-lime-400/20 dark:text-white'
                                                        : 'border-transparent bg-white hover:border-slate-200 hover:bg-slate-50 dark:bg-white/[0.03] dark:hover:bg-white/[0.07]'
                                                }`}
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-bold leading-snug text-slate-900 dark:text-white">
                                                        {ssh.nama_barang}
                                                    </p>
                                                    <p className="mt-0.5 font-mono text-[10.5px] text-slate-500 dark:text-slate-400">
                                                        Rek: {ssh.kode_rekening || '-'} · Satuan: {ssh.satuan || '-'}
                                                    </p>
                                                </div>
                                                {ssh.batas_atas > 0 && (
                                                    <span className="sikas-num shrink-0 rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-[10.5px] font-extrabold text-slate-700 dark:bg-white/10 dark:text-lime-300">
                                                        Maks {formatRupiah(ssh.batas_atas)}
                                                    </span>
                                                )}
                                            </button>
                                        );
                                    })
                                )}
                            </div>
                        </div>

                        {/* Kolom Kanan: Workspace Form Lengkap (Ruang Lebar Tanpa Scroll Sempit) */}
                        <div className="sikas-scroll flex flex-col gap-4 lg:col-span-8 lg:min-h-0 lg:overflow-y-auto lg:pr-1">
                            {/* Langkah 2: Tautan Kegiatan RKJP & Konteks Benahi */}
                            <div className="rounded-[22px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-3 flex items-center gap-2">
                                    <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-black text-white dark:bg-lime-400 dark:text-slate-950">
                                        2
                                    </span>
                                    <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                        Tautan Kegiatan RKJP & Konteks Benahi
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-12">
                                    {rkjpButuhBiaya.length > 0 && (
                                        <div className="lg:col-span-4">
                                            <InputLabel value="Tautkan Kegiatan RKJP Berbiaya" />
                                            <select
                                                value={formState.rkjp_item_id}
                                                onChange={(e) => handleSelectRkjpInForm(e.target.value)}
                                                className={PBD_SELECT_CLASS}
                                            >
                                                <option value="">-- Tanpa Tautan / Input Bebas --</option>
                                                {rkjpButuhBiaya.map((r) => (
                                                    <option key={r.id} value={r.id}>
                                                        {r.identifikasi} — {r.kegiatan_benahi.slice(0, 68)}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                    <div className={rkjpButuhBiaya.length > 0 ? 'lg:col-span-4' : 'lg:col-span-6'}>
                                        <InputLabel value="Kegiatan Benahi" required />
                                        <textarea
                                            required
                                            rows={2}
                                            value={formState.kegiatan_benahi}
                                            onChange={(e) => setFormState({ ...formState, kegiatan_benahi: e.target.value })}
                                            className={PBD_TEXTAREA_CLASS}
                                            placeholder="Ringkasan kegiatan pembenahan RKJP..."
                                        />
                                    </div>
                                    <div className={rkjpButuhBiaya.length > 0 ? 'lg:col-span-4' : 'lg:col-span-6'}>
                                        <InputLabel value="Penjelasan Implementasi" required />
                                        <textarea
                                            required
                                            rows={2}
                                            value={formState.penjelasan_implementasi}
                                            onChange={(e) => setFormState({ ...formState, penjelasan_implementasi: e.target.value })}
                                            className={PBD_TEXTAREA_CLASS}
                                            placeholder="Langkah implementasi di sekolah..."
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Langkah 3: Pemetaan Kegiatan ARKAS, Uraian SSH & Uraian SIKAS */}
                            <div className="rounded-[22px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-black text-white dark:bg-lime-400 dark:text-slate-950">
                                            3
                                        </span>
                                        <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                            Pemetaan Kegiatan & Uraian (ARKAS / SIKAS)
                                        </p>
                                    </div>
                                    {linkedArkasSuggestions.length > 0 && (
                                        <span className="text-[11px] font-bold text-sky-700 dark:text-sky-300">
                                            Klik padanan Rapor di bawah untuk mengisi Kegiatan ARKAS
                                        </span>
                                    )}
                                </div>

                                {linkedArkasSuggestions.length > 0 && (
                                    <div className="sikas-scroll mb-3.5 flex max-h-[68px] flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-sky/20 bg-pastel-sky/30 p-2 dark:border-white/10 dark:bg-white/[0.02]">
                                        {linkedArkasSuggestions.map((s, idx) => (
                                            <button
                                                key={idx}
                                                type="button"
                                                onClick={() => setFormState((prev) => ({ ...prev, kegiatan_arkas: s }))}
                                                className={`rounded-lg border px-2.5 py-1 text-left text-[11px] font-bold transition ${
                                                    formState.kegiatan_arkas === s
                                                        ? 'border-sky-400 bg-sky-100 text-sky-950 shadow-sm dark:bg-sky/25 dark:text-white'
                                                        : 'border-sky/20 bg-white text-sky-900 hover:bg-sky-50 dark:border-white/10 dark:bg-white/5 dark:text-sky-200'
                                                }`}
                                            >
                                                + {s}
                                            </button>
                                        ))}
                                    </div>
                                )}

                                <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-12">
                                    <div className="sm:col-span-4">
                                        <InputLabel value="Kode Kegiatan Ref" />
                                        {kodeKegiatanSelectOptions.length > 0 ? (
                                            <SearchableSelect
                                                value={formState.kode_kegiatan_ref}
                                                onChange={(val) => handleSelectKodeKegiatan(String(val))}
                                                options={kodeKegiatanSelectOptions}
                                                searchFields={['kode', 'uraian']}
                                                displayColumns={[
                                                    { header: 'KODE', field: 'kode', width: 'w-24 font-mono font-bold' },
                                                    { header: 'KEGIATAN ARKAS', field: 'uraian', width: 'flex-1' },
                                                ]}
                                                placeholder="Pilih kode kegiatan..."
                                                labelRenderer={(opt) => opt.kode}
                                            />
                                        ) : (
                                            <TextInput
                                                value={formState.kode_kegiatan_ref}
                                                onChange={(e) => handleSelectKodeKegiatan(e.target.value)}
                                                className={`${PBD_INPUT_CLASS} font-mono`}
                                                placeholder="mis. 04.06.01"
                                            />
                                        )}
                                    </div>
                                    <div className="sm:col-span-8">
                                        <InputLabel value="Kegiatan ARKAS" required />
                                        <TextInput
                                            required
                                            value={formState.kegiatan_arkas}
                                            onChange={(e) => setFormState({ ...formState, kegiatan_arkas: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                            placeholder="Otomatis terisi saat Kode Kegiatan dipilih..."
                                        />
                                    </div>

                                    <div className="sm:col-span-8">
                                        <InputLabel value="Uraian ARKAS (Nama Barang/Jasa SSH)" required />
                                        <TextInput
                                            required
                                            readOnly
                                            value={formState.uraian_kegiatan_arkas}
                                            className={`${PBD_INPUT_CLASS} cursor-not-allowed !bg-slate-100/85 text-slate-700 dark:!bg-white/[0.04] dark:text-slate-200`}
                                            placeholder="Otomatis terisi saat memilih item SSH di panel kiri"
                                            title="Terisi otomatis dari Katalog SSH ARKAS Tools"
                                        />
                                    </div>
                                    <div className="sm:col-span-4">
                                        <InputLabel value="No. Rekening Belanja (SSH)" />
                                        <TextInput
                                            readOnly
                                            value={formState.kode_rekening_ref}
                                            className={`${PBD_INPUT_CLASS} cursor-not-allowed !bg-slate-100/85 font-mono text-slate-700 dark:!bg-white/[0.04] dark:text-slate-200`}
                                            placeholder="Otomatis dari SSH"
                                            title="Terisi otomatis dari Katalog SSH ARKAS Tools"
                                        />
                                    </div>

                                    <div className="sm:col-span-8">
                                        <InputLabel value="Uraian SIKAS (Bahasa Jelas & Tidak Rancu)" />
                                        <TextInput
                                            value={formState.uraian_sikas}
                                            onChange={(e) => setFormState({ ...formState, uraian_sikas: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                            placeholder="Contoh: Honorarium Narasumber Kegiatan Numerasi"
                                        />
                                    </div>
                                    <div className="sm:col-span-4">
                                        <InputLabel value="Bulan Dianggarkan" required />
                                        <TextInput
                                            required
                                            value={formState.bulan_dianggarkan}
                                            onChange={(e) => setFormState({ ...formState, bulan_dianggarkan: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                            placeholder="Maret / Mei, Okt"
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Langkah 4: Rincian Volume & Harga Satuan */}
                            <div className="rounded-[22px] border border-white bg-white p-4 shadow-card dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <span className="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-600 text-[11px] font-black text-white dark:bg-mint dark:text-slate-950">
                                            4
                                        </span>
                                        <p className="text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-600 dark:text-slate-300">
                                            Rincian Volume & Harga Satuan
                                        </p>
                                    </div>
                                    {selectedSshBatasAtas !== null && (
                                        <StatusBadge tone={exceedsSshBatas ? 'warning' : 'info'} dot={false}>
                                            Batas Atas SSH: {formatRupiah(selectedSshBatasAtas)}
                                        </StatusBadge>
                                    )}
                                </div>
                                <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-12">
                                    <div className="sm:col-span-2">
                                        <InputLabel value="Jumlah" required />
                                        <TextInput
                                            required
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            value={formState.jumlah}
                                            onChange={(e) => setFormState({ ...formState, jumlah: e.target.value })}
                                            className={`${PBD_INPUT_CLASS} sikas-num text-right font-mono`}
                                        />
                                    </div>
                                    <div className="sm:col-span-3">
                                        <InputLabel value="Satuan" required />
                                        <TextInput
                                            required
                                            list="pbd-satuan-list"
                                            value={formState.satuan}
                                            onChange={(e) => setFormState({ ...formState, satuan: e.target.value })}
                                            className={PBD_INPUT_CLASS}
                                        />
                                        <datalist id="pbd-satuan-list">
                                            {satuanOptions.map((s) => (
                                                <option key={s} value={s} />
                                            ))}
                                        </datalist>
                                    </div>
                                    <div className="sm:col-span-4">
                                        <InputLabel value="Harga Satuan (Rp)" required />
                                        <PbdRupiahInput
                                            required
                                            value={formState.harga_satuan}
                                            onValueChange={(val) => setFormState({ ...formState, harga_satuan: val })}
                                            placeholder="344.000"
                                        />
                                    </div>
                                    <div className="sm:col-span-3">
                                        <InputLabel value="Total Estimasi" />
                                        <div className="sikas-num flex h-[40px] items-center justify-end rounded-xl border border-lime-300/80 bg-lime-100/80 px-3.5 font-mono text-[13px] font-extrabold text-slate-900 dark:border-lime-400/30 dark:bg-lime-400/15 dark:text-lime-300">
                                            {formatRupiah(liveFormTotal)}
                                        </div>
                                    </div>
                                </div>
                                {exceedsSshBatas && (
                                    <p className="mt-2.5 rounded-xl bg-pastel-amber/60 px-3 py-1.5 text-[11.5px] font-bold text-amber-800 dark:bg-amber-400/10 dark:text-amber-300">
                                        Harga satuan melebihi batas atas SSH ({formatRupiah(selectedSshBatasAtas!)}). Pastikan sesuai ketentuan sebelum menyimpan.
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                </PbdModalShell>
            )}

            {/* 2. Modal Bantu Rincikan ARKAS dengan AI (6xl × 95vh Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={showAiModal}
                    onClose={() => !aiGenerating && !savingAiBatch && setShowAiModal(false)}
                    size="workspace"
                    maxWidth="6xl"
                    tone="sky"
                    icon={<Sparkles />}
                    title="Bantu Rincikan Lembar Kerja ARKAS dengan AI"
                    subtitle="AI mencocokkan katalog SSH ARKAS Tools (uraian, kode rekening, satuan & batas atas harga) sekaligus menyusun Uraian SIKAS yang jelas."
                    headerStats={[
                        { label: 'RKJP Dipilih', value: `${selectedRkjpIds.length} / ${rkjpButuhBiaya.length}`, accent: 'white' },
                        { label: 'Baris Usulan', value: `${aiSelectedCount} / ${aiDraftItems.length}`, accent: 'sky' },
                        { label: 'Total Usulan AI', value: formatRupiah(aiSelectedTotal), accent: 'lime' },
                    ]}
                    disabledClose={aiGenerating || savingAiBatch}
                    bodyClassName="flex flex-col gap-3 lg:overflow-hidden"
                    footer={
                        <>
                            {aiDraftItems.length > 0 ? (
                                <div className="flex flex-wrap items-center gap-2 text-[11.5px] font-bold">
                                    <span className="sikas-num text-slate-600 dark:text-slate-300">
                                        Total Usulan: <strong className="text-slate-900 dark:text-white">{formatRupiah(aiSelectedTotal)}</strong>
                                    </span>
                                    {targetPagu > 0 && (
                                        <StatusBadge tone={projectedRemainingAfterAi < 0 ? 'danger' : 'success'} dot={false}>
                                            {projectedRemainingAfterAi < 0
                                                ? `Melebihi pagu ${formatRupiah(Math.abs(projectedRemainingAfterAi))}`
                                                : `Sisa setelah simpan: ${formatRupiah(projectedRemainingAfterAi)}`}
                                        </StatusBadge>
                                    )}
                                </div>
                            ) : (
                                <span className="text-[11px] font-medium text-slate-400">
                                    Pilih minimal 1 kegiatan RKJP berbiaya untuk dirincikan AI.
                                </span>
                            )}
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
                                        onClick={handleSaveAiBatch}
                                        disabled={savingAiBatch || aiSelectedCount === 0}
                                    >
                                        {savingAiBatch
                                            ? 'Menyimpan...'
                                            : `Simpan ${aiSelectedCount} Baris ke ARKAS`}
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
                        {/* Kolom Kiri: Checklist RKJP Berbiaya & Catatan (Scroll Mandiri & Kontrol Diam) */}
                        <div className="flex flex-col space-y-3 rounded-[22px] border border-white bg-white p-4 shadow-card lg:col-span-4 lg:min-h-0 dark:border-white/10 dark:bg-white/[0.03]">
                            <div className="flex flex-none flex-wrap items-center justify-between gap-2">
                                <InputLabel
                                    className="!mb-0"
                                    value={`RKJP Berbiaya (${selectedRkjpIds.length}/${rkjpButuhBiaya.length})`}
                                />
                                <div className="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedRkjpIds(rkjpButuhBiaya.map((r) => r.id))}
                                        className="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        Semua
                                    </button>
                                    {selectedRkjpIds.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setSelectedRkjpIds([])}
                                            className="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-500 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-400"
                                        >
                                            Bersihkan
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="sikas-scroll max-h-60 flex-1 space-y-1.5 overflow-y-auto rounded-2xl border border-slate-100 bg-slate-50/70 p-2 lg:min-h-0 lg:max-h-none dark:border-white/10 dark:bg-[#15131F]">
                                {rkjpButuhBiaya.map((r) => {
                                    const checked = selectedRkjpIds.includes(r.id);
                                    return (
                                        <label
                                            key={r.id}
                                            className={`flex cursor-pointer items-start gap-2.5 rounded-xl border px-3 py-2 text-[11.5px] transition ${
                                                checked
                                                    ? 'border-brand-300 bg-white shadow-sm dark:border-lime-400/50 dark:bg-white/[0.06]'
                                                    : 'border-transparent bg-white/70 hover:bg-white dark:bg-[#191627]'
                                            }`}
                                        >
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                onChange={() =>
                                                    setSelectedRkjpIds((prev) =>
                                                        prev.includes(r.id) ? prev.filter((id) => id !== r.id) : [...prev, r.id],
                                                    )
                                                }
                                                className="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                            />
                                            <span className="font-semibold text-slate-800 dark:text-slate-200">
                                                <strong className="text-slate-900 dark:text-white">{r.identifikasi}</strong> — {r.kegiatan_benahi}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>

                            <div className="flex-none">
                                <InputLabel value="Catatan Penganggaran (Opsional)" />
                                <textarea
                                    rows={2}
                                    value={catatanAnggaran}
                                    onChange={(e) => setCatatanAnggaran(e.target.value)}
                                    placeholder="mis. prioritaskan pengadaan buku pengayaan dan honor narasumber kombel"
                                    className={PBD_TEXTAREA_CLASS}
                                />
                            </div>

                            <PrimaryButton
                                type="button"
                                onClick={handleGenerateAiDraft}
                                disabled={aiGenerating || selectedRkjpIds.length === 0 || !hasApiKey}
                                className="w-full flex-none"
                            >
                                <Sparkles className="h-4 w-4" />
                                {aiGenerating ? 'Merincikan...' : 'Generate Draf ARKAS'}
                            </PrimaryButton>
                        </div>

                        {/* Kolom Kanan: Kanvas Pratinjau ARKAS + Edit Uraian SIKAS (Scroll Mandiri) */}
                        <div className="sikas-scroll lg:col-span-8 lg:min-h-0 lg:overflow-y-auto lg:pr-1">
                            {aiGenerating ? (
                                <PbdAiLoadingSkeleton
                                    label="AI sedang memetakan katalog SSH ARKAS, nomor rekening belanja, batas atas harga, dan Uraian SIKAS..."
                                    rows={5}
                                />
                            ) : aiDraftItems.length > 0 ? (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-white bg-white px-4 py-3 shadow-sm dark:border-white/10 dark:bg-white/[0.03]">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                Pratinjau Draf Rancangan ({aiSelectedCount} dari {aiDraftItems.length} dipilih)
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => setAiDraftItems((prev) => prev.map((d) => ({ ...d, _selected: true })))}
                                                className="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                            >
                                                Pilih Semua
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setAiDraftItems((prev) => prev.map((d) => ({ ...d, _selected: false })))}
                                                className="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-500 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-400"
                                            >
                                                Batal Pilih
                                            </button>
                                        </div>
                                        <span className="sikas-num rounded-xl bg-lime-100 px-3 py-1 font-mono text-[12.5px] font-extrabold text-slate-900 dark:bg-lime-400/15 dark:text-lime-300">
                                            Total Usulan: {formatRupiah(aiSelectedTotal)}
                                        </span>
                                    </div>

                                    {aiDraftItems.map((draft, idx) => (
                                        <div
                                            key={idx}
                                            className={`rounded-[20px] border p-4 text-[11.5px] transition-all ${
                                                draft._selected
                                                    ? 'border-brand-300 bg-white shadow-sm dark:border-lime-400/50 dark:bg-white/[0.04]'
                                                    : 'border-slate-200/80 bg-slate-50/50 opacity-60 dark:border-white/10 dark:bg-transparent'
                                            }`}
                                        >
                                            <div className="flex items-start gap-3">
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
                                                <div className="grid flex-1 grid-cols-1 gap-3 lg:grid-cols-12">
                                                    <div className="lg:col-span-4">
                                                        <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400">
                                                            Kegiatan ARKAS
                                                        </p>
                                                        <p className="mt-0.5 text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                            {draft.kegiatan_arkas}
                                                        </p>
                                                        <p className="mt-1 text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                                            Benahi: {draft.kegiatan_benahi}
                                                        </p>
                                                        <div className="mt-1.5 flex flex-wrap gap-1">
                                                            {draft.kode_kegiatan_ref && (
                                                                <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                                    Keg: {draft.kode_kegiatan_ref}
                                                                </span>
                                                            )}
                                                            {draft.kode_rekening_ref && (
                                                                <span className="rounded-md bg-pastel-sky px-1.5 py-0.5 font-mono text-[10px] font-bold text-sky-800 dark:bg-sky/15 dark:text-sky-300">
                                                                    Rek: {draft.kode_rekening_ref}
                                                                </span>
                                                            )}
                                                            {draft.id_barang_ssh && (
                                                                <StatusBadge tone="success" dot={false}>
                                                                    SSH Resmi
                                                                </StatusBadge>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2 lg:col-span-4">
                                                        <div>
                                                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400">
                                                                Uraian ARKAS (SSH + Rekening)
                                                            </p>
                                                            <p className="mt-0.5 font-semibold leading-snug text-slate-800 dark:text-slate-200">
                                                                {formatUraianArkas(draft.uraian_kegiatan_arkas, draft.kode_rekening_ref)}
                                                            </p>
                                                        </div>
                                                        <div>
                                                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-600 dark:text-lime-300">
                                                                Uraian SIKAS (Bahasa Jelas)
                                                            </p>
                                                            <input
                                                                type="text"
                                                                value={draft.uraian_sikas || ''}
                                                                onChange={(e) => {
                                                                    const next = [...aiDraftItems];
                                                                    next[idx] = { ...next[idx], uraian_sikas: e.target.value };
                                                                    setAiDraftItems(next);
                                                                }}
                                                                className="mt-1 h-[36px] w-full rounded-xl border border-slate-200/90 bg-slate-50/70 px-3 py-1.5 text-[12px] font-semibold text-slate-800 focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                            />
                                                        </div>
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <StatusBadge tone="info" dot={false}>
                                                                Bulan: {draft.bulan_dianggarkan}
                                                            </StatusBadge>
                                                            {draft.batas_atas_ssh && (
                                                                <StatusBadge tone="neutral" dot={false}>
                                                                    Maks SSH: {formatRupiah(draft.batas_atas_ssh)}
                                                                </StatusBadge>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2 lg:col-span-4">
                                                        <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400">
                                                            Vol × Harga Satuan
                                                        </p>
                                                        <div className="grid grid-cols-12 items-center gap-1.5">
                                                            <input
                                                                type="number"
                                                                min="0.01"
                                                                step="0.01"
                                                                value={draft.jumlah}
                                                                onChange={(e) => {
                                                                    const j = Number(e.target.value || 1);
                                                                    const next = [...aiDraftItems];
                                                                    next[idx] = {
                                                                        ...next[idx],
                                                                        jumlah: j,
                                                                        total: j * next[idx].harga_satuan,
                                                                    };
                                                                    setAiDraftItems(next);
                                                                }}
                                                                className="sikas-num col-span-4 h-[36px] rounded-xl border border-slate-200/90 bg-slate-50/70 px-2 py-1 text-right font-mono text-[11.5px] font-bold focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                            />
                                                            <span className="col-span-8 truncate text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                                {draft.satuan}
                                                            </span>
                                                        </div>
                                                        <PbdRupiahInput
                                                            compact
                                                            value={draft.harga_satuan}
                                                            onValueChange={(val) => {
                                                                const h = Number(val || 0);
                                                                const next = [...aiDraftItems];
                                                                next[idx] = {
                                                                    ...next[idx],
                                                                    harga_satuan: h,
                                                                    total: next[idx].jumlah * h,
                                                                };
                                                                setAiDraftItems(next);
                                                            }}
                                                            placeholder="344.000"
                                                        />
                                                        <p className="sikas-num text-right font-mono text-[12.5px] font-extrabold text-brand-700 dark:text-lime-300">
                                                            {formatRupiah(draft.jumlah * draft.harga_satuan)}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="flex min-h-[380px] flex-col items-center justify-center rounded-[22px] border border-dashed border-slate-200 bg-white/80 p-8 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                    <IconTile tone="sky" size="lg">
                                        <Database />
                                    </IconTile>
                                    <p className="mt-3 text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        Pemetaan Otomatis SSH & Uraian SIKAS
                                    </p>
                                    <p className="mt-1 max-w-md text-[12px] font-medium text-slate-500 dark:text-slate-400">
                                        Centang kegiatan RKJP berbiaya di panel kiri, lalu klik <strong>Generate Draf ARKAS</strong>. AI akan mencocokkan katalog SSH resmi, nomor rekening belanja, batas atas harga, serta menyusun Uraian SIKAS yang jelas.
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>
                </PbdModalShell>
            )}

            {/* 3. Modal Konfirmasi Hapus Baris ARKAS (Compact Neo-Bento) */}
            {canMutate && (
                <PbdModalShell
                    show={Boolean(deletingItem)}
                    onClose={() => !deletingBusy && setDeletingItem(null)}
                    size="compact"
                    maxWidth="md"
                    tone="rose"
                    icon={<AlertTriangle />}
                    title="Hapus Baris ARKAS?"
                    subtitle="Rincian anggaran ini akan dihapus permanen dari Lembar Kerja ARKAS."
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
                        <p>Anda yakin ingin menghapus rincian belanja berikut?</p>
                        {deletingItem && (
                            <div className="rounded-2xl border border-rose-200/70 bg-pastel-rose/50 p-3 dark:border-rose-500/20 dark:bg-rose-500/10">
                                <p className="font-extrabold text-slate-900 dark:text-white">
                                    {uraianMode === 'sikas'
                                        ? formatUraianArkas(
                                              deletingItem.uraian_sikas || deletingItem.uraian_kegiatan_arkas,
                                              deletingItem.kode_rekening_ref,
                                          )
                                        : formatUraianArkas(deletingItem.uraian_kegiatan_arkas, deletingItem.kode_rekening_ref)}
                                </p>
                                <p className="mt-0.5 text-[11.5px] text-slate-700 dark:text-slate-200">
                                    {deletingItem.kegiatan_arkas} · <strong className="sikas-num">{formatRupiah(deletingItem.total)}</strong>
                                </p>
                            </div>
                        )}
                    </div>
                </PbdModalShell>
            )}
        </div>
    );
}
