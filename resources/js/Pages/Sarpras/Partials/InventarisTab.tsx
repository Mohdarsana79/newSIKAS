import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertTriangle,
    Archive,
    ArrowRightLeft,
    CheckCircle2,
    Download,
    Edit3,
    ExternalLink,
    Eye,
    FileSpreadsheet,
    ImageOff,
    ImagePlus,
    Loader2,
    Package,
    Plus,
    Printer,
    QrCode,
    RefreshCw,
    RotateCcw,
    Search,
    Trash2,
    Wrench,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { InventarisJumpFilters } from '../Index';
import { BkuCandidate, SarprasBarang, SarprasMeta, SarprasRuangan, formatRupiah } from '../types';
import {
    SARPRAS_ACTION_LINK_CLASS,
    SARPRAS_INPUT_CLASS,
    SARPRAS_LABEL_CLASS,
    SARPRAS_SELECT_CLASS,
    SARPRAS_TEXTAREA_CLASS,
    SarprasConfirmModal,
    SarprasInlineAlert,
    SarprasModalShell,
    SarprasRupiahInput,
    SarprasSectionCard,
    SarprasTablePagination,
    extractApiError,
    notifySarpras,
} from './SarprasModalShell';

interface Props {
    barangs: SarprasBarang[];
    ruangans: SarprasRuangan[];
    meta: SarprasMeta;
    canWrite: boolean;
    initialFilters?: InventarisJumpFilters | null;
}

export default function InventarisTab({ barangs, ruangans, meta, canWrite, initialFilters }: Props) {
    const [search, setSearch] = useState('');
    const [ruanganFilter, setRuanganFilter] = useState('');
    const [kibFilter, setKibFilter] = useState('');
    const [kondisiFilter, setKondisiFilter] = useState('');
    const [modeFilter, setModeFilter] = useState('');
    const [includeArchived, setIncludeArchived] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(20);
    const [bkuPage, setBkuPage] = useState(1);
    const [bkuPerPage, setBkuPerPage] = useState(15);

    useEffect(() => {
        if (!initialFilters) return;
        setRuanganFilter(initialFilters.ruangan ?? '');
        setKibFilter(initialFilters.kib ?? '');
        setKondisiFilter(initialFilters.kondisi ?? '');
        setModeFilter('');
        setSearch('');
    }, [initialFilters]);

    // Add/Edit manual modal
    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState<SarprasBarang | null>(null);
    const [saving, setSaving] = useState(false);
    const [form, setForm] = useState({
        ruangan_id: '',
        kode_barang: '',
        kategori_kib: 'kib_b',
        tracking_mode: 'batch' as 'batch' | 'unit',
        nama_barang: '',
        merk_model: '',
        no_seri_pabrik: '',
        ukuran: '',
        bahan: '',
        tahun_perolehan: String(new Date().getFullYear()),
        asal_perolehan: 'bosp_reguler',
        harga_satuan: '0',
        jumlah_baik: '1',
        jumlah_rusak_ringan: '0',
        jumlah_rusak_berat: '0',
        no_bukti_perolehan: '',
        keterangan: '',
    });
    const [fotoFile, setFotoFile] = useState<File | null>(null);
    const [fotoPreview, setFotoPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!fotoFile) {
            setFotoPreview(null);
            return;
        }
        const url = URL.createObjectURL(fotoFile);
        setFotoPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [fotoFile]);

    // Mutasi modal
    const [mutasiTarget, setMutasiTarget] = useState<SarprasBarang | null>(null);
    const [mutasiForm, setMutasiForm] = useState({
        jenis_mutasi: 'pindah_ruangan',
        tanggal_mutasi: new Date().toISOString().slice(0, 10),
        ke_ruangan_id: '',
        jumlah_diproses: '1',
        move_baik: '1',
        move_rusak_ringan: '0',
        move_rusak_berat: '0',
        jumlah_baik: '0',
        jumlah_rusak_ringan: '0',
        jumlah_rusak_berat: '0',
        from_rusak_ringan: '0',
        from_rusak_berat: '0',
        biaya_perbaikan: '',
        status_aset: 'dihapuskan',
        no_dokumen: '',
        catatan: '',
    });

    // BKU Import modal
    const [showBku, setShowBku] = useState(false);
    const [bkuLoading, setBkuLoading] = useState(false);
    const [bkuCandidates, setBkuCandidates] = useState<BkuCandidate[]>([]);
    const [bkuFilters, setBkuFilters] = useState({
        variant: '',
        tahun: String(new Date().getFullYear()),
        include_ekstrakomptabel: false,
        search: '',
    });
    const [bkuSelections, setBkuSelections] = useState<
        Record<string, { selected: boolean; qty_impor: number; tracking_mode: 'batch' | 'unit'; ruangan_id: string; kategori_kib: string }>
    >({});

    const [formError, setFormError] = useState<string | null>(null);
    const [mutasiError, setMutasiError] = useState<string | null>(null);
    const [bkuError, setBkuError] = useState<string | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<SarprasBarang | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const [previewFotoTarget, setPreviewFotoTarget] = useState<SarprasBarang | null>(null);
    const [previewImgError, setPreviewImgError] = useState(false);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        return barangs.filter((b) => {
            if (!includeArchived && b.status_aset === 'dihapuskan') return false;
            if (ruanganFilter === 'none' && b.ruangan_id !== null) return false;
            if (ruanganFilter && ruanganFilter !== 'none' && String(b.ruangan_id) !== ruanganFilter) return false;
            if (kibFilter && b.kategori_kib !== kibFilter) return false;
            if (modeFilter && b.tracking_mode !== modeFilter) return false;
            if (kondisiFilter === 'baik' && b.jumlah_baik < 1) return false;
            if (kondisiFilter === 'rusak_ringan' && b.jumlah_rusak_ringan < 1) return false;
            if (kondisiFilter === 'rusak_berat' && b.jumlah_rusak_berat < 1) return false;
            if (!q) return true;
            return (
                b.nama_barang.toLowerCase().includes(q) ||
                b.kode_barang.toLowerCase().includes(q) ||
                (b.merk_model ?? '').toLowerCase().includes(q) ||
                (b.no_seri_pabrik ?? '').toLowerCase().includes(q)
            );
        });
    }, [barangs, search, ruanganFilter, kibFilter, kondisiFilter, modeFilter, includeArchived]);

    const filteredNilai = useMemo(() => filtered.reduce((acc, b) => acc + Number(b.total_harga || 0), 0), [filtered]);
    const hasActiveFilters = Boolean(search || ruanganFilter || kibFilter || kondisiFilter || modeFilter || includeArchived);

    useEffect(() => {
        setPage(1);
    }, [search, ruanganFilter, kibFilter, kondisiFilter, modeFilter, includeArchived, perPage]);

    const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
    const safePage = Math.min(page, lastPage);
    const paginated = useMemo(
        () => filtered.slice((safePage - 1) * perPage, safePage * perPage),
        [filtered, safePage, perPage],
    );

    const bkuLastPage = Math.max(1, Math.ceil(bkuCandidates.length / bkuPerPage));
    const safeBkuPage = Math.min(bkuPage, bkuLastPage);
    const paginatedBkuCandidates = useMemo(
        () => bkuCandidates.slice((safeBkuPage - 1) * bkuPerPage, safeBkuPage * bkuPerPage),
        [bkuCandidates, safeBkuPage, bkuPerPage],
    );

    const pageAllSelected = paginated.length > 0 && paginated.every((b) => selectedIds.includes(b.id));

    const exportQuery = useMemo(() => {
        const p = new URLSearchParams();
        if (ruanganFilter) p.set('ruangan_id', ruanganFilter);
        if (kibFilter) p.set('kategori_kib', kibFilter);
        if (kondisiFilter) p.set('kondisi', kondisiFilter);
        if (modeFilter) p.set('tracking_mode', modeFilter);
        if (search) p.set('search', search);
        if (includeArchived) p.set('include_archived', '1');
        return p.toString();
    }, [ruanganFilter, kibFilter, kondisiFilter, modeFilter, search, includeArchived]);

    const formTotalUnit = editing
        ? editing.jumlah_total
        : Number(form.jumlah_baik || 0) + Number(form.jumlah_rusak_ringan || 0) + Number(form.jumlah_rusak_berat || 0);
    const formEstimasiTotal = formTotalUnit * Number(form.harga_satuan || 0);

    const bkuSelectedStats = useMemo(() => {
        let rows = 0;
        let units = 0;
        bkuCandidates.forEach((c) => {
            const key = `${c.source_variant}:${c.source_bku_detail_id}`;
            const sel = bkuSelections[key];
            if (sel?.selected && c.sisa_qty > 0) {
                rows++;
                units += Number(sel.qty_impor || 0);
            }
        });
        return { rows, units };
    }, [bkuCandidates, bkuSelections]);

    const resetFilters = () => {
        setSearch('');
        setRuanganFilter('');
        setKibFilter('');
        setKondisiFilter('');
        setModeFilter('');
        setIncludeArchived(false);
    };

    const toggleSelect = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const toggleAll = () => {
        const pageIds = paginated.map((b) => b.id);
        if (pageAllSelected) {
            setSelectedIds((prev) => prev.filter((id) => !pageIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...pageIds])));
        }
    };

    const selectAllFiltered = () => {
        setSelectedIds(filtered.map((b) => b.id));
    };

    const openCreate = () => {
        setEditing(null);
        setFotoFile(null);
        setFormError(null);
        setForm({
            ruangan_id: ruanganFilter && ruanganFilter !== 'none' ? ruanganFilter : '',
            kode_barang: '',
            kategori_kib: kibFilter || 'kib_b',
            tracking_mode: 'batch',
            nama_barang: '',
            merk_model: '',
            no_seri_pabrik: '',
            ukuran: '',
            bahan: '',
            tahun_perolehan: String(new Date().getFullYear()),
            asal_perolehan: 'bosp_reguler',
            harga_satuan: '0',
            jumlah_baik: '1',
            jumlah_rusak_ringan: '0',
            jumlah_rusak_berat: '0',
            no_bukti_perolehan: '',
            keterangan: '',
        });
        setShowForm(true);
    };

    const openEdit = (b: SarprasBarang) => {
        setEditing(b);
        setFotoFile(null);
        setFormError(null);
        setForm({
            ruangan_id: b.ruangan_id ? String(b.ruangan_id) : '',
            kode_barang: b.kode_barang,
            kategori_kib: b.kategori_kib,
            tracking_mode: b.tracking_mode,
            nama_barang: b.nama_barang,
            merk_model: b.merk_model ?? '',
            no_seri_pabrik: b.no_seri_pabrik ?? '',
            ukuran: b.ukuran ?? '',
            bahan: b.bahan ?? '',
            tahun_perolehan: String(b.tahun_perolehan),
            asal_perolehan: b.asal_perolehan,
            harga_satuan: String(b.harga_satuan),
            jumlah_baik: String(b.jumlah_baik),
            jumlah_rusak_ringan: String(b.jumlah_rusak_ringan),
            jumlah_rusak_berat: String(b.jumlah_rusak_berat),
            no_bukti_perolehan: b.no_bukti_perolehan ?? '',
            keterangan: b.keterangan ?? '',
        });
        setShowForm(true);
    };

    const handleSaveBarang = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormError(null);
        try {
            const fd = new FormData();
            Object.entries(form).forEach(([k, v]) => {
                if (v !== '') fd.append(k, String(v));
            });
            if (fotoFile) fd.append('foto', fotoFile);
            if (editing) {
                await axios.post(route('sarpras.barang.update', editing.id), fd);
            } else {
                await axios.post(route('sarpras.barang.store'), fd);
            }
            setShowForm(false);
            notifySarpras(editing ? 'Data barang berhasil diperbarui.' : 'Barang inventaris berhasil ditambahkan.');
            router.reload({ only: ['barangs', 'ruangans', 'mutasis', 'summary'] });
        } catch (err: unknown) {
            setFormError(extractApiError(err, 'Gagal menyimpan barang. Periksa kembali isian Anda.'));
        } finally {
            setSaving(false);
        }
    };

    const openMutasi = (b: SarprasBarang) => {
        setMutasiError(null);
        setMutasiTarget(b);
        setMutasiForm({
            jenis_mutasi: b.status_aset === 'dihapuskan' ? 'pemulihan' : 'pindah_ruangan',
            tanggal_mutasi: new Date().toISOString().slice(0, 10),
            ke_ruangan_id: '',
            jumlah_diproses: String(b.jumlah_total),
            move_baik: String(b.jumlah_baik),
            move_rusak_ringan: String(b.jumlah_rusak_ringan),
            move_rusak_berat: String(b.jumlah_rusak_berat),
            jumlah_baik: String(b.jumlah_baik),
            jumlah_rusak_ringan: String(b.jumlah_rusak_ringan),
            jumlah_rusak_berat: String(b.jumlah_rusak_berat),
            from_rusak_ringan: String(b.jumlah_rusak_ringan),
            from_rusak_berat: '0',
            biaya_perbaikan: '',
            status_aset: 'dihapuskan',
            no_dokumen: '',
            catatan: '',
        });
    };

    const handleSubmitMutasi = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!mutasiTarget) return;
        setSaving(true);
        setMutasiError(null);
        try {
            await axios.post(route('sarpras.barang.mutasi', mutasiTarget.id), {
                ...mutasiForm,
                ke_ruangan_id: mutasiForm.ke_ruangan_id === '' ? null : Number(mutasiForm.ke_ruangan_id),
                jumlah_diproses: Number(mutasiForm.jumlah_diproses),
                move_baik: Number(mutasiForm.move_baik),
                move_rusak_ringan: Number(mutasiForm.move_rusak_ringan),
                move_rusak_berat: Number(mutasiForm.move_rusak_berat),
                jumlah_baik: Number(mutasiForm.jumlah_baik),
                jumlah_rusak_ringan: Number(mutasiForm.jumlah_rusak_ringan),
                jumlah_rusak_berat: Number(mutasiForm.jumlah_rusak_berat),
                from_rusak_ringan: Number(mutasiForm.from_rusak_ringan),
                from_rusak_berat: Number(mutasiForm.from_rusak_berat),
                biaya_perbaikan: mutasiForm.biaya_perbaikan === '' ? null : Number(mutasiForm.biaya_perbaikan),
            });
            setMutasiTarget(null);
            notifySarpras('Mutasi & perubahan kondisi aset berhasil dicatat.');
            router.reload({ only: ['barangs', 'ruangans', 'mutasis', 'summary'] });
        } catch (err: unknown) {
            setMutasiError(extractApiError(err, 'Gagal mencatat mutasi. Periksa kembali data yang diisi.'));
        } finally {
            setSaving(false);
        }
    };

    const handleDeleteBarang = (b: SarprasBarang) => {
        setDeleteError(null);
        setDeleteTarget(b);
    };

    const confirmDeleteBarang = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        setDeleteError(null);
        try {
            await axios.delete(route('sarpras.barang.destroy', deleteTarget.id));
            notifySarpras(`Barang ${deleteTarget.nama_barang} berhasil dihapus.`);
            setDeleteTarget(null);
            router.reload({ only: ['barangs', 'ruangans', 'mutasis', 'summary'] });
        } catch (err: unknown) {
            setDeleteError(extractApiError(err, 'Gagal menghapus barang inventaris.'));
        } finally {
            setDeleting(false);
        }
    };

    const loadBkuCandidates = async (override?: Partial<typeof bkuFilters>) => {
        const f = { ...bkuFilters, ...(override ?? {}) };
        setBkuLoading(true);
        setBkuError(null);
        try {
            const res = await axios.get(route('sarpras.import.bku.candidates'), {
                params: {
                    variant: f.variant,
                    tahun: f.tahun,
                    include_ekstrakomptabel: f.include_ekstrakomptabel ? 1 : 0,
                    search: f.search,
                },
            });
            const items: BkuCandidate[] = res.data.items ?? [];
            setBkuCandidates(items);
            setBkuPage(1);
            const nextSel: typeof bkuSelections = {};
            items.forEach((c) => {
                const key = `${c.source_variant}:${c.source_bku_detail_id}`;
                nextSel[key] = bkuSelections[key] ?? {
                    selected: false,
                    qty_impor: Math.max(1, c.sisa_qty),
                    tracking_mode: c.qty_nota > 1 && c.is_belanja_modal ? 'unit' : 'batch',
                    ruangan_id: '',
                    kategori_kib: c.suggested_kategori_kib,
                };
            });
            setBkuSelections(nextSel);
        } catch (err: unknown) {
            setBkuError(extractApiError(err, 'Gagal memuat kandidat transaksi BKU.'));
        } finally {
            setBkuLoading(false);
        }
    };

    const toggleSelectAllBku = () => {
        const available = bkuCandidates.filter((c) => c.sisa_qty > 0);
        const allSelected = available.length > 0 && available.every((c) => bkuSelections[`${c.source_variant}:${c.source_bku_detail_id}`]?.selected);
        const next = { ...bkuSelections };
        available.forEach((c) => {
            const key = `${c.source_variant}:${c.source_bku_detail_id}`;
            if (next[key]) next[key] = { ...next[key], selected: !allSelected };
        });
        setBkuSelections(next);
    };

    const handleCommitBku = async () => {
        const chosen = bkuCandidates
            .filter((c) => {
                const key = `${c.source_variant}:${c.source_bku_detail_id}`;
                return bkuSelections[key]?.selected && c.sisa_qty > 0;
            })
            .map((c) => {
                const key = `${c.source_variant}:${c.source_bku_detail_id}`;
                const s = bkuSelections[key];
                return {
                    source_variant: c.source_variant,
                    source_bku_detail_id: c.source_bku_detail_id,
                    qty_impor: s.qty_impor,
                    tracking_mode: s.tracking_mode,
                    ruangan_id: s.ruangan_id === '' ? null : Number(s.ruangan_id),
                    kategori_kib: s.kategori_kib,
                    nama_barang: c.uraian,
                };
            });

        if (chosen.length === 0) {
            setBkuError('Pilih minimal 1 baris BKU yang masih memiliki sisa kuantitas.');
            return;
        }
        setBkuLoading(true);
        setBkuError(null);
        try {
            const res = await axios.post(route('sarpras.import.bku.commit'), { items: chosen });
            setShowBku(false);
            notifySarpras(res.data.message || 'Berhasil menarik inventaris dari BKU.');
            router.reload({ only: ['barangs', 'ruangans', 'mutasis', 'summary'] });
        } catch (err: unknown) {
            setBkuError(extractApiError(err, 'Gagal menarik baris BKU ke inventaris.'));
        } finally {
            setBkuLoading(false);
        }
    };

    const mutasiMoveSum = Number(mutasiForm.move_baik || 0) + Number(mutasiForm.move_rusak_ringan || 0) + Number(mutasiForm.move_rusak_berat || 0);
    const mutasiKondisiSum = Number(mutasiForm.jumlah_baik || 0) + Number(mutasiForm.jumlah_rusak_ringan || 0) + Number(mutasiForm.jumlah_rusak_berat || 0);

    return (
        <div className="space-y-4">
            {/* Bento Toolbar */}
            <Surface padding="sm">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-center gap-3">
                        <IconTile tone="violet" size="md">
                            <Package />
                        </IconTile>
                        <div>
                            <h3 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Inventaris Barang (Batch &amp; Per-Unit)
                            </h3>
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{filtered.length}</span> baris • Total nilai{' '}
                                <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{formatRupiah(filteredNilai)}</span>
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <a
                            href={`${route('sarpras.export.qr-labels')}?${selectedIds.length > 0 ? `ids=${selectedIds.join(',')}` : ruanganFilter && ruanganFilter !== 'none' ? `ruangan_id=${ruanganFilter}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className={SARPRAS_ACTION_LINK_CLASS}
                        >
                            <QrCode className="h-3.5 w-3.5 text-brand-500" />
                            Cetak QR{selectedIds.length > 0 ? ` (${selectedIds.length})` : ''}
                        </a>
                        <a
                            href={`${route('sarpras.export.inventaris')}?format=pdf&${exportQuery}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-2xl bg-pastel-sky px-3.5 py-2 text-[11.5px] font-extrabold text-sky transition hover:-translate-y-0.5 dark:bg-sky/15"
                        >
                            <Printer className="h-3.5 w-3.5" /> PDF
                        </a>
                        <a
                            href={`${route('sarpras.export.inventaris')}?format=xlsx&${exportQuery}`}
                            className="inline-flex items-center gap-1.5 rounded-2xl bg-pastel-mint px-3.5 py-2 text-[11.5px] font-extrabold text-mint transition hover:-translate-y-0.5 dark:bg-mint/15"
                        >
                            <FileSpreadsheet className="h-3.5 w-3.5" /> Excel
                        </a>
                        {canWrite && (
                            <>
                                <SecondaryButton
                                    type="button"
                                    onClick={() => {
                                        setShowBku(true);
                                        void loadBkuCandidates();
                                    }}
                                    className="px-3.5 py-2"
                                >
                                    <Download className="h-3.5 w-3.5 text-brand-500" />
                                    Tarik BKU
                                </SecondaryButton>
                                <PrimaryButton type="button" onClick={openCreate} className="px-3.5 py-2">
                                    <Plus className="h-4 w-4" />
                                    Tambah Manual
                                </PrimaryButton>
                            </>
                        )}
                    </div>
                </div>

                {/* Filters */}
                <div className="mt-3 grid grid-cols-2 gap-2 border-t border-slate-100 pt-3 md:grid-cols-6 dark:border-white/10">
                    <div className="relative col-span-2">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama / kode / merk / seri..."
                            className={`${SARPRAS_INPUT_CLASS} h-[36px] pl-9 pr-8`}
                        />
                        {search && (
                            <button
                                type="button"
                                onClick={() => setSearch('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                    <select value={ruanganFilter} onChange={(e) => setRuanganFilter(e.target.value)} className={`${SARPRAS_SELECT_CLASS} h-[36px]`}>
                        <option value="">Semua Ruangan</option>
                        <option value="none">Gudang / Belum Ditempatkan</option>
                        {ruangans.map((r) => (
                            <option key={r.id} value={r.id}>{r.nama_ruangan}</option>
                        ))}
                    </select>
                    <select value={kibFilter} onChange={(e) => setKibFilter(e.target.value)} className={`${SARPRAS_SELECT_CLASS} h-[36px]`}>
                        <option value="">Semua KIB</option>
                        {Object.entries(meta.kategori_kib).map(([k, v]) => (
                            <option key={k} value={k}>{v}</option>
                        ))}
                    </select>
                    <select value={kondisiFilter} onChange={(e) => setKondisiFilter(e.target.value)} className={`${SARPRAS_SELECT_CLASS} h-[36px]`}>
                        <option value="">Semua Kondisi</option>
                        <option value="baik">Ada Baik (B)</option>
                        <option value="rusak_ringan">Ada Rusak Ringan</option>
                        <option value="rusak_berat">Ada Rusak Berat</option>
                    </select>
                    <select value={modeFilter} onChange={(e) => setModeFilter(e.target.value)} className={`${SARPRAS_SELECT_CLASS} h-[36px]`}>
                        <option value="">Semua Mode</option>
                        <option value="batch">Batch</option>
                        <option value="unit">Unit</option>
                    </select>
                </div>

                <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                    <label className="inline-flex cursor-pointer items-center gap-2 text-[11.5px] font-semibold text-slate-600 dark:text-slate-300">
                        <input
                            type="checkbox"
                            checked={includeArchived}
                            onChange={(e) => setIncludeArchived(e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                        />
                        Tampilkan aset yang sudah dihapuskan / arsip
                    </label>
                    {hasActiveFilters && (
                        <button
                            type="button"
                            onClick={resetFilters}
                            className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-[10.5px] font-bold text-slate-600 transition hover:bg-slate-200 dark:bg-white/10 dark:text-slate-300"
                        >
                            <RotateCcw className="h-3 w-3" /> Reset Filter
                        </button>
                    )}
                </div>
            </Surface>

            {/* Selection Action Bar */}
            {selectedIds.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-900 px-4 py-2.5 text-white shadow-lg dark:bg-lime-400 dark:text-slate-950">
                    <span className="text-[12px] font-extrabold">
                        <span className="sikas-num">{selectedIds.length}</span> baris barang dipilih
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        {filtered.length > selectedIds.length && (
                            <button
                                type="button"
                                onClick={selectAllFiltered}
                                className="rounded-xl bg-white/10 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-white/20 dark:bg-slate-950/10 dark:text-slate-950"
                            >
                                Pilih semua ({filtered.length})
                            </button>
                        )}
                        <a
                            href={`${route('sarpras.export.qr-labels')}?ids=${selectedIds.join(',')}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-xl bg-lime-400 px-3 py-1.5 text-[11px] font-extrabold text-slate-950 transition hover:bg-lime-300 dark:bg-slate-900 dark:text-white"
                        >
                            <QrCode className="h-3.5 w-3.5" />
                            Cetak Stiker QR ({selectedIds.length})
                        </a>
                        <button
                            type="button"
                            onClick={() => setSelectedIds([])}
                            className="rounded-xl bg-white/10 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-white/20 dark:bg-slate-950/10 dark:text-slate-950"
                        >
                            Batal Pilih
                        </button>
                    </div>
                </div>
            )}

            {/* Table */}
            <Surface padding="none">
                <div className="bento-table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th className="w-9 text-center">
                                    <input
                                        type="checkbox"
                                        checked={pageAllSelected}
                                        onChange={toggleAll}
                                        aria-label="Pilih semua baris pada halaman ini"
                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                    />
                                </th>
                                <th>Kode / Register</th>
                                <th>Barang</th>
                                <th>Ruangan</th>
                                <th>KIB / Mode</th>
                                <th className="text-center">Jml (B / RR / RB)</th>
                                <th className="text-right">Total Nilai</th>
                                <th>Asal / Thn</th>
                                <th className="text-center">Foto</th>
                                <th className="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.length === 0 ? (
                                <tr>
                                    <td colSpan={10} className="p-6">
                                        <EmptyState
                                            icon={<Package className="h-6 w-6" />}
                                            title="Belum Ada Barang Inventaris"
                                            description="Tambahkan manual, tarik dari transaksi BKU, atau impor dari Excel Profil Dapodik."
                                            action={
                                                canWrite ? (
                                                    <div className="flex flex-wrap justify-center gap-2">
                                                        <SecondaryButton type="button" onClick={() => { setShowBku(true); void loadBkuCandidates(); }}>
                                                            <Download className="h-3.5 w-3.5 text-brand-500" /> Tarik dari BKU
                                                        </SecondaryButton>
                                                        <PrimaryButton type="button" onClick={openCreate}>
                                                            <Plus className="h-3.5 w-3.5" /> Tambah Manual
                                                        </PrimaryButton>
                                                    </div>
                                                ) : undefined
                                            }
                                        />
                                    </td>
                                </tr>
                            ) : (
                                paginated.map((b) => (
                                    <tr key={b.id} className={b.status_aset === 'dihapuskan' ? 'opacity-65' : undefined}>
                                        <td className="text-center">
                                            <input
                                                type="checkbox"
                                                checked={selectedIds.includes(b.id)}
                                                onChange={() => toggleSelect(b.id)}
                                                className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                            />
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <div className="font-mono text-[11px] font-extrabold text-brand-600 dark:text-lime-300">
                                                {b.kode_barang}
                                            </div>
                                            <div className="sikas-num text-[10px] font-semibold text-slate-400">
                                                Reg. {b.register_label}
                                            </div>
                                        </td>
                                        <td>
                                            <div className="min-w-0">
                                                <div className="font-extrabold text-slate-900 dark:text-white">
                                                    {b.nama_barang}
                                                </div>
                                                <div className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                                    {b.merk_model || '—'}
                                                    {b.no_seri_pabrik ? ` • SN: ${b.no_seri_pabrik}` : ''}
                                                </div>
                                                {b.status_aset !== 'aktif' && (
                                                    <StatusBadge tone="danger" dot={false} className="mt-1">
                                                        {b.status_aset === 'dihapuskan' ? 'ARSIP / DIHAPUS' : 'DIUSULKAN HAPUS'}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="font-semibold text-slate-700 dark:text-slate-200">
                                            {b.ruangan?.nama_ruangan ?? 'Gudang Umum'}
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <div className="flex flex-wrap items-center gap-1">
                                                <StatusBadge tone="neutral" dot={false}>
                                                    {b.kategori_kib.replace('_', ' ').toUpperCase()}
                                                </StatusBadge>
                                                <StatusBadge tone={b.tracking_mode === 'unit' ? 'violet' : 'warning'} dot={false}>
                                                    {b.tracking_mode.toUpperCase()}
                                                </StatusBadge>
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap text-center">
                                            <div className="sikas-num text-[12px] font-black text-slate-900 dark:text-white">
                                                {b.jumlah_total}
                                            </div>
                                            <div className="sikas-num mt-0.5 inline-flex items-center gap-1 text-[9.5px] font-extrabold">
                                                <span className="rounded bg-pastel-mint px-1 py-0.5 text-mint dark:bg-mint/15">{b.jumlah_baik}B</span>
                                                <span className="rounded bg-pastel-amber px-1 py-0.5 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">{b.jumlah_rusak_ringan}RR</span>
                                                <span className="rounded bg-pastel-rose px-1 py-0.5 text-rose-500 dark:bg-rose-500/15 dark:text-rose-300">{b.jumlah_rusak_berat}RB</span>
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap sikas-num text-right font-extrabold text-slate-900 dark:text-white">
                                            {formatRupiah(b.total_harga)}
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <div className="text-[10.5px] font-semibold text-slate-700 dark:text-slate-300">
                                                {meta.asal_perolehan[b.asal_perolehan] ?? b.asal_perolehan}
                                            </div>
                                            <div className="sikas-num text-[10px] font-semibold text-slate-400">
                                                {b.tahun_perolehan}
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap text-center">
                                            {b.foto_url ? (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setPreviewImgError(false);
                                                        setPreviewFotoTarget(b);
                                                    }}
                                                    className="inline-flex items-center gap-1 rounded-xl bg-pastel-sky px-2.5 py-1.5 text-[10.5px] font-extrabold text-sky transition hover:-translate-y-0.5 hover:brightness-95 dark:bg-sky/15"
                                                >
                                                    <Eye className="h-3.5 w-3.5" />
                                                    Lihat Foto
                                                </button>
                                            ) : (
                                                <span className="text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                                    Belum ada
                                                </span>
                                            )}
                                        </td>
                                        <td className="whitespace-nowrap text-right">
                                            <div className="inline-flex items-center gap-1">
                                                <a
                                                    href={route('sarpras.label.show', b.qr_token)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="sikas-icon-btn h-7 w-7 hover:text-brand-600 dark:hover:text-lime-300"
                                                    title="Lihat Label QR"
                                                >
                                                    <QrCode className="h-3.5 w-3.5" />
                                                </a>
                                                {canWrite && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => openMutasi(b)}
                                                            className="sikas-icon-btn h-7 w-7 hover:text-sky"
                                                            title="Mutasi / Kondisi"
                                                        >
                                                            <ArrowRightLeft className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => openEdit(b)}
                                                            className="sikas-icon-btn h-7 w-7 hover:text-amber-600"
                                                            title="Edit barang"
                                                        >
                                                            <Edit3 className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteBarang(b)}
                                                            className="sikas-icon-btn h-7 w-7 hover:text-rose-600"
                                                            title="Hapus permanen"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <SarprasTablePagination
                    currentPage={safePage}
                    perPage={perPage}
                    total={filtered.length}
                    onPageChange={setPage}
                    onPerPageChange={setPerPage}
                    unitLabel="barang"
                />
            </Surface>

            {/* Modal Tambah / Edit Barang */}
            <SarprasModalShell
                show={showForm}
                onClose={() => !saving && setShowForm(false)}
                disabledClose={saving}
                size="workspace"
                maxWidth="3xl"
                tone="violet"
                asForm
                onSubmit={handleSaveBarang}
                icon={<Package />}
                title={editing ? 'Edit Barang Inventaris' : 'Tambah Barang Manual'}
                subtitle="Pola pencatatan hybrid: pilih Batch untuk barang massal atau Unit untuk aset bernilai tinggi."
                badge={
                    editing ? (
                        <span className="rounded-full bg-white/15 px-2 py-0.5 font-mono text-[10px] font-extrabold text-lime-300">
                            {editing.kode_barang}
                        </span>
                    ) : undefined
                }
                headerStats={[
                    { label: 'Mode', value: form.tracking_mode === 'unit' ? 'Per-Unit' : 'Batch', accent: 'sky' },
                    { label: 'Total Unit', value: `${formTotalUnit} unit`, accent: 'white' },
                    { label: 'Estimasi Nilai', value: formatRupiah(formEstimasiTotal), accent: 'lime' },
                ]}
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            Nomor register dialokasikan otomatis per kode barang &amp; tahun.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setShowForm(false)} disabled={saving}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={saving}>
                                {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {saving ? 'Menyimpan...' : 'Simpan Barang'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                <div className="space-y-3.5">
                    <SarprasInlineAlert message={formError} onDismiss={() => setFormError(null)} />
                    <SarprasSectionCard title="Identitas & Penempatan" icon={<Package />} tone="violet">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Nama / Jenis Barang *</label>
                                <input
                                    type="text"
                                    required
                                    value={form.nama_barang}
                                    onChange={(e) => setForm({ ...form, nama_barang: e.target.value })}
                                    placeholder="mis. Laptop Lenovo ThinkPad / Kursi Siswa Kayu"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Kategori KIB</label>
                                <select value={form.kategori_kib} onChange={(e) => setForm({ ...form, kategori_kib: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {Object.entries(meta.kategori_kib).map(([k, v]) => (
                                        <option key={k} value={k}>{v}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Kode Barang (opsional)</label>
                                <input
                                    type="text"
                                    value={form.kode_barang}
                                    onChange={(e) => setForm({ ...form, kode_barang: e.target.value })}
                                    placeholder="Otomatis jika kosong"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1 font-mono`}
                                />
                            </div>
                            {!editing && (
                                <>
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Mode Pencatatan</label>
                                        <select
                                            value={form.tracking_mode}
                                            onChange={(e) => {
                                                const m = e.target.value as 'batch' | 'unit';
                                                setForm({
                                                    ...form,
                                                    tracking_mode: m,
                                                    jumlah_baik: m === 'unit' ? '1' : form.jumlah_baik,
                                                    jumlah_rusak_ringan: m === 'unit' ? '0' : form.jumlah_rusak_ringan,
                                                    jumlah_rusak_berat: m === 'unit' ? '0' : form.jumlah_rusak_berat,
                                                });
                                            }}
                                            className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                        >
                                            <option value="batch">Batch (Massal / Berkelompok)</option>
                                            <option value="unit">Unit (1 Fisik per Baris)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Ruangan Penempatan</label>
                                        <select value={form.ruangan_id} onChange={(e) => setForm({ ...form, ruangan_id: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                            <option value="">Gudang / Belum Ditempatkan</option>
                                            {ruangans.map((r) => (
                                                <option key={r.id} value={r.id}>{r.nama_ruangan}</option>
                                            ))}
                                        </select>
                                    </div>
                                </>
                            )}
                        </div>
                    </SarprasSectionCard>

                    <SarprasSectionCard title="Spesifikasi & Perolehan" icon={<FileSpreadsheet />} tone="sky">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Merk / Model</label>
                                <input type="text" value={form.merk_model} onChange={(e) => setForm({ ...form, merk_model: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>No. Seri Pabrik</label>
                                <input type="text" value={form.no_seri_pabrik} onChange={(e) => setForm({ ...form, no_seri_pabrik: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1 font-mono`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Ukuran</label>
                                <input type="text" value={form.ukuran} onChange={(e) => setForm({ ...form, ukuran: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Bahan</label>
                                <input type="text" value={form.bahan} onChange={(e) => setForm({ ...form, bahan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Tahun Perolehan</label>
                                <input type="number" required value={form.tahun_perolehan} onChange={(e) => setForm({ ...form, tahun_perolehan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Asal / Sumber Perolehan</label>
                                <select value={form.asal_perolehan} onChange={(e) => setForm({ ...form, asal_perolehan: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {Object.entries(meta.asal_perolehan).map(([k, v]) => (
                                        <option key={k} value={k}>{v}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Harga Satuan (Rp)</label>
                                <SarprasRupiahInput
                                    value={form.harga_satuan}
                                    onValueChange={(val) => setForm({ ...form, harga_satuan: val || '0' })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>No. Bukti / Nota / BAST</label>
                                <input type="text" value={form.no_bukti_perolehan} onChange={(e) => setForm({ ...form, no_bukti_perolehan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                            </div>
                        </div>
                    </SarprasSectionCard>

                    {!editing && (
                        <SarprasSectionCard title="Jumlah & Kondisi Awal" icon={<CheckCircle2 />} tone="mint">
                            <div className="grid grid-cols-3 gap-3">
                                <div className="rounded-2xl border border-emerald-200/80 bg-pastel-mint/50 p-3 dark:border-mint/20 dark:bg-mint/10">
                                    <label className="text-[10.5px] font-extrabold text-emerald-700 dark:text-emerald-300">Baik (B)</label>
                                    <input type="number" min="0" value={form.jumlah_baik} onChange={(e) => setForm({ ...form, jumlah_baik: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1.5 text-center`} />
                                </div>
                                <div className="rounded-2xl border border-amber-200/80 bg-pastel-amber/50 p-3 dark:border-amber-400/20 dark:bg-amber-400/10">
                                    <label className="text-[10.5px] font-extrabold text-amber-700 dark:text-amber-300">Rusak Ringan</label>
                                    <input type="number" min="0" value={form.jumlah_rusak_ringan} onChange={(e) => setForm({ ...form, jumlah_rusak_ringan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1.5 text-center`} />
                                </div>
                                <div className="rounded-2xl border border-rose-200/80 bg-pastel-rose/50 p-3 dark:border-rose-400/20 dark:bg-rose-500/10">
                                    <label className="text-[10.5px] font-extrabold text-rose-700 dark:text-rose-300">Rusak Berat</label>
                                    <input type="number" min="0" value={form.jumlah_rusak_berat} onChange={(e) => setForm({ ...form, jumlah_rusak_berat: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1.5 text-center`} />
                                </div>
                            </div>
                        </SarprasSectionCard>
                    )}

                    <SarprasSectionCard title="Foto & Keterangan" icon={<ImagePlus />} tone="amber">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="flex items-center gap-3 sm:col-span-3">
                                {(fotoPreview || editing?.foto_url) && (
                                    <img
                                        src={fotoPreview ?? editing?.foto_url ?? ''}
                                        alt="Preview"
                                        className="h-16 w-16 shrink-0 rounded-2xl border border-slate-200 object-cover dark:border-white/10"
                                    />
                                )}
                                <label className="flex flex-1 cursor-pointer items-center gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 px-4 py-3 text-[11.5px] font-semibold text-slate-600 transition hover:border-lime-400 hover:bg-white dark:border-white/15 dark:bg-white/[0.03] dark:text-slate-300">
                                    <ImagePlus className="h-4 w-4 text-amber-500" />
                                    <span className="truncate">{fotoFile ? fotoFile.name : 'Pilih foto barang (JPG, PNG, WEBP, maks 4MB)'}</span>
                                    <input type="file" accept="image/*" onChange={(e) => setFotoFile(e.target.files?.[0] ?? null)} className="hidden" />
                                </label>
                            </div>
                            <div className="sm:col-span-3">
                                <label className={SARPRAS_LABEL_CLASS}>Keterangan</label>
                                <textarea rows={2} value={form.keterangan} onChange={(e) => setForm({ ...form, keterangan: e.target.value })} className={`${SARPRAS_TEXTAREA_CLASS} mt-1`} />
                            </div>
                        </div>
                    </SarprasSectionCard>
                </div>
            </SarprasModalShell>

            {/* Modal Mutasi & Kondisi */}
            <SarprasModalShell
                show={Boolean(mutasiTarget)}
                onClose={() => !saving && setMutasiTarget(null)}
                disabledClose={saving}
                size="compact"
                maxWidth="2xl"
                tone="sky"
                asForm
                onSubmit={handleSubmitMutasi}
                icon={<ArrowRightLeft />}
                title="Mutasi & Update Kondisi Aset"
                subtitle={mutasiTarget ? `${mutasiTarget.kode_barang} • ${mutasiTarget.nama_barang}` : ''}
                headerStats={
                    mutasiTarget
                        ? [
                              { label: 'Total Unit', value: `${mutasiTarget.jumlah_total} unit`, accent: 'white' },
                              { label: 'Baik', value: mutasiTarget.jumlah_baik, accent: 'lime' },
                              { label: 'RR / RB', value: `${mutasiTarget.jumlah_rusak_ringan} / ${mutasiTarget.jumlah_rusak_berat}`, accent: 'amber' },
                          ]
                        : undefined
                }
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            Setiap perubahan dicatat otomatis di tab Riwayat Mutasi.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setMutasiTarget(null)} disabled={saving}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={saving}>
                                {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {saving ? 'Menyimpan...' : 'Simpan Mutasi'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                {mutasiTarget && (
                    <div className="space-y-3.5">
                        <SarprasInlineAlert message={mutasiError} onDismiss={() => setMutasiError(null)} />
                        {/* Action Picker Cards */}
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {(mutasiTarget.status_aset === 'dihapuskan'
                                ? [{ key: 'pemulihan', label: 'Pulihkan Aset', icon: RotateCcw }]
                                : [
                                      { key: 'pindah_ruangan', label: 'Pindah Ruangan', icon: ArrowRightLeft },
                                      { key: 'ubah_kondisi', label: 'Ubah Kondisi', icon: AlertTriangle },
                                      { key: 'perbaikan', label: 'Perbaikan', icon: Wrench },
                                      { key: 'penghapusan', label: 'Arsip / Hapus', icon: Archive },
                                  ]
                            ).map(({ key, label, icon: Icon }) => {
                                const active = mutasiForm.jenis_mutasi === key;
                                return (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => setMutasiForm({ ...mutasiForm, jenis_mutasi: key })}
                                        className={`flex flex-col items-center gap-1.5 rounded-2xl border p-3 text-center text-[11px] font-extrabold transition ${
                                            active
                                                ? 'border-lime-400 bg-lime-100/70 text-slate-950 shadow-sm dark:bg-lime-400/20 dark:text-lime-200'
                                                : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 dark:border-white/10 dark:bg-white/5 dark:text-slate-300'
                                        }`}
                                    >
                                        <Icon className="h-4 w-4" />
                                        {label}
                                    </button>
                                );
                            })}
                        </div>

                        <SarprasSectionCard>
                            <div className="space-y-3">
                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>Tanggal Mutasi</label>
                                    <input type="date" value={mutasiForm.tanggal_mutasi} onChange={(e) => setMutasiForm({ ...mutasiForm, tanggal_mutasi: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                                </div>

                                {mutasiForm.jenis_mutasi === 'pindah_ruangan' && (
                                    <>
                                        <div>
                                            <label className={SARPRAS_LABEL_CLASS}>Ruangan Tujuan *</label>
                                            <select required value={mutasiForm.ke_ruangan_id} onChange={(e) => setMutasiForm({ ...mutasiForm, ke_ruangan_id: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                                <option value="">-- Pilih Ruangan Tujuan --</option>
                                                {ruangans.filter((r) => r.id !== mutasiTarget.ruangan_id).map((r) => (
                                                    <option key={r.id} value={r.id}>{r.nama_ruangan}</option>
                                                ))}
                                            </select>
                                        </div>
                                        {mutasiTarget.tracking_mode === 'batch' && mutasiTarget.jumlah_total > 1 && (
                                            <>
                                                <div>
                                                    <label className={SARPRAS_LABEL_CLASS}>Jumlah Dipindahkan (maks {mutasiTarget.jumlah_total})</label>
                                                    <input type="number" min="1" max={mutasiTarget.jumlah_total} value={mutasiForm.jumlah_diproses} onChange={(e) => setMutasiForm({ ...mutasiForm, jumlah_diproses: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`} />
                                                </div>
                                                {Number(mutasiForm.jumlah_diproses) < mutasiTarget.jumlah_total && (
                                                    <div className="rounded-2xl border border-slate-200 bg-slate-50/80 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                                        <div className="grid grid-cols-3 gap-2">
                                                            <div>
                                                                <label className="text-[10.5px] font-bold text-emerald-700 dark:text-emerald-300">Baik</label>
                                                                <input type="number" min="0" value={mutasiForm.move_baik} onChange={(e) => setMutasiForm({ ...mutasiForm, move_baik: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 h-[36px] text-center`} />
                                                            </div>
                                                            <div>
                                                                <label className="text-[10.5px] font-bold text-amber-700 dark:text-amber-300">RR</label>
                                                                <input type="number" min="0" value={mutasiForm.move_rusak_ringan} onChange={(e) => setMutasiForm({ ...mutasiForm, move_rusak_ringan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 h-[36px] text-center`} />
                                                            </div>
                                                            <div>
                                                                <label className="text-[10.5px] font-bold text-rose-700 dark:text-rose-300">RB</label>
                                                                <input type="number" min="0" value={mutasiForm.move_rusak_berat} onChange={(e) => setMutasiForm({ ...mutasiForm, move_rusak_berat: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 h-[36px] text-center`} />
                                                            </div>
                                                        </div>
                                                        <p className={`sikas-num mt-2 text-[11px] font-bold ${mutasiMoveSum === Number(mutasiForm.jumlah_diproses) ? 'text-emerald-600' : 'text-rose-600'}`}>
                                                            Total rincian: {mutasiMoveSum} / {mutasiForm.jumlah_diproses} unit
                                                        </p>
                                                    </div>
                                                )}
                                            </>
                                        )}
                                    </>
                                )}

                                {mutasiForm.jenis_mutasi === 'ubah_kondisi' && (
                                    <div className="rounded-2xl border border-slate-200 bg-slate-50/80 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                        <div className="grid grid-cols-3 gap-2">
                                            <div>
                                                <label className="text-[10.5px] font-bold text-emerald-700 dark:text-emerald-300">Baik (B)</label>
                                                <input type="number" min="0" value={mutasiForm.jumlah_baik} onChange={(e) => setMutasiForm({ ...mutasiForm, jumlah_baik: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 text-center`} />
                                            </div>
                                            <div>
                                                <label className="text-[10.5px] font-bold text-amber-700 dark:text-amber-300">Rusak Ringan</label>
                                                <input type="number" min="0" value={mutasiForm.jumlah_rusak_ringan} onChange={(e) => setMutasiForm({ ...mutasiForm, jumlah_rusak_ringan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 text-center`} />
                                            </div>
                                            <div>
                                                <label className="text-[10.5px] font-bold text-rose-700 dark:text-rose-300">Rusak Berat</label>
                                                <input type="number" min="0" value={mutasiForm.jumlah_rusak_berat} onChange={(e) => setMutasiForm({ ...mutasiForm, jumlah_rusak_berat: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 text-center`} />
                                            </div>
                                        </div>
                                        <p className={`sikas-num mt-2 text-[11px] font-bold ${mutasiKondisiSum === mutasiTarget.jumlah_total ? 'text-emerald-600' : 'text-rose-600'}`}>
                                            Total: {mutasiKondisiSum} / {mutasiTarget.jumlah_total} unit {mutasiKondisiSum === mutasiTarget.jumlah_total ? '✓ sesuai' : '— harus sama dengan total'}
                                        </p>
                                    </div>
                                )}

                                {mutasiForm.jenis_mutasi === 'perbaikan' && (
                                    <div className="grid grid-cols-1 gap-2 rounded-2xl border border-sky/25 bg-pastel-sky/45 p-3 sm:grid-cols-3 dark:bg-sky/10">
                                        <div>
                                            <label className="text-[10.5px] font-bold text-slate-700 dark:text-slate-200">Dari RR (maks {mutasiTarget.jumlah_rusak_ringan})</label>
                                            <input type="number" min="0" max={mutasiTarget.jumlah_rusak_ringan} value={mutasiForm.from_rusak_ringan} onChange={(e) => setMutasiForm({ ...mutasiForm, from_rusak_ringan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 h-[36px] text-center`} />
                                        </div>
                                        <div>
                                            <label className="text-[10.5px] font-bold text-slate-700 dark:text-slate-200">Dari RB (maks {mutasiTarget.jumlah_rusak_berat})</label>
                                            <input type="number" min="0" max={mutasiTarget.jumlah_rusak_berat} value={mutasiForm.from_rusak_berat} onChange={(e) => setMutasiForm({ ...mutasiForm, from_rusak_berat: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1 h-[36px] text-center`} />
                                        </div>
                                        <div>
                                            <label className="text-[10.5px] font-bold text-slate-700 dark:text-slate-200">Biaya Servis</label>
                                            <SarprasRupiahInput compact value={mutasiForm.biaya_perbaikan} onValueChange={(v) => setMutasiForm({ ...mutasiForm, biaya_perbaikan: v })} className="mt-1" />
                                        </div>
                                    </div>
                                )}

                                {mutasiForm.jenis_mutasi === 'penghapusan' && (
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Status Arsip</label>
                                        <select value={mutasiForm.status_aset} onChange={(e) => setMutasiForm({ ...mutasiForm, status_aset: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                            <option value="dihapuskan">Dihapuskan / Arsip (Keluar dari KIR aktif)</option>
                                            <option value="diusulkan_hapus">Diusulkan Hapus (Masih tampil dg tanda)</option>
                                        </select>
                                    </div>
                                )}

                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>No. Dokumen / Berita Acara (opsional)</label>
                                    <input type="text" value={mutasiForm.no_dokumen} onChange={(e) => setMutasiForm({ ...mutasiForm, no_dokumen: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                                </div>
                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>Catatan / Alasan</label>
                                    <textarea rows={2} value={mutasiForm.catatan} onChange={(e) => setMutasiForm({ ...mutasiForm, catatan: e.target.value })} className={`${SARPRAS_TEXTAREA_CLASS} mt-1`} />
                                </div>
                            </div>
                        </SarprasSectionCard>
                    </div>
                )}
            </SarprasModalShell>

            {/* Modal Tarik dari BKU Lintas Varian */}
            <SarprasModalShell
                show={showBku}
                onClose={() => !bkuLoading && setShowBku(false)}
                disabledClose={bkuLoading}
                size="workspace"
                maxWidth="6xl"
                tone="violet"
                icon={<Download />}
                title="Tarik Inventaris dari Transaksi BKU"
                subtitle="Default menampilkan Belanja Modal (5.2.*) lintas semua varian BOSP & BOSDA dengan proteksi anti over-import."
                headerStats={[
                    { label: 'Kandidat', value: bkuCandidates.length, accent: 'white' },
                    { label: 'Baris Dipilih', value: bkuSelectedStats.rows, accent: 'sky' },
                    { label: 'Total Unit', value: `${bkuSelectedStats.units} unit`, accent: 'lime' },
                ]}
                footer={
                    <>
                        <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                            <span className="sikas-num font-extrabold text-slate-800 dark:text-white">{bkuSelectedStats.rows}</span> baris ({bkuSelectedStats.units} unit) siap ditarik ke inventaris.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setShowBku(false)} disabled={bkuLoading}>
                                Tutup
                            </SecondaryButton>
                            <PrimaryButton type="button" disabled={bkuLoading || bkuSelectedStats.rows === 0} onClick={handleCommitBku}>
                                {bkuLoading && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {bkuLoading ? 'Memproses...' : 'Tarik Baris Terpilih'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                <div className="space-y-3.5">
                    <SarprasInlineAlert message={bkuError} onDismiss={() => setBkuError(null)} />

                    <div className="space-y-2.5 rounded-2xl border border-slate-200/80 bg-white p-3 shadow-sm dark:border-white/10 dark:bg-white/[0.03]">
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                            <div className="sm:col-span-3">
                                <select
                                    value={bkuFilters.variant}
                                    onChange={(e) => {
                                        setBkuFilters({ ...bkuFilters, variant: e.target.value });
                                        void loadBkuCandidates({ variant: e.target.value });
                                    }}
                                    className={`${SARPRAS_SELECT_CLASS} h-[36px]`}
                                >
                                    <option value="">Semua Varian</option>
                                    <option value="reguler">BOSP Reguler</option>
                                    <option value="kinerja">BOSP Kinerja</option>
                                    <option value="silpa">SiLPA Reguler</option>
                                    <option value="kinerja_silpa">SiLPA Kinerja</option>
                                    <option value="bosda">BOS Daerah</option>
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <input
                                    type="number"
                                    value={bkuFilters.tahun}
                                    onChange={(e) => setBkuFilters({ ...bkuFilters, tahun: e.target.value })}
                                    className={`${SARPRAS_INPUT_CLASS} sikas-num h-[36px]`}
                                    placeholder="Tahun"
                                />
                            </div>
                            <div className="relative sm:col-span-7">
                                <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={bkuFilters.search}
                                    onChange={(e) => setBkuFilters({ ...bkuFilters, search: e.target.value })}
                                    onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void loadBkuCandidates(); } }}
                                    className={`${SARPRAS_INPUT_CLASS} h-[36px] pl-9`}
                                    placeholder="Cari uraian / rekening / no. nota..."
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5 dark:border-white/10">
                            <label className="inline-flex cursor-pointer items-center gap-2 text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                <input
                                    type="checkbox"
                                    checked={bkuFilters.include_ekstrakomptabel}
                                    onChange={(e) => {
                                        setBkuFilters({ ...bkuFilters, include_ekstrakomptabel: e.target.checked });
                                        void loadBkuCandidates({ include_ekstrakomptabel: e.target.checked });
                                    }}
                                    className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                />
                                Sertakan 5.1.* (Ekstrakomptabel)
                            </label>
                            <div className="flex items-center gap-2">
                                <SecondaryButton type="button" onClick={() => void loadBkuCandidates()} className="h-[34px] px-3 py-1.5 text-[11px]">
                                    <RefreshCw className={`h-3.5 w-3.5 ${bkuLoading ? 'animate-spin' : ''}`} /> Muat
                                </SecondaryButton>
                                <button
                                    type="button"
                                    onClick={toggleSelectAllBku}
                                    className="h-[34px] rounded-2xl bg-slate-100 px-3 text-[11px] font-extrabold text-slate-700 transition hover:bg-slate-200 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/15"
                                >
                                    Pilih Tersedia
                                </button>
                            </div>
                        </div>
                    </div>

                    <div className="bento-table-wrapper max-h-[52vh] overflow-y-auto sikas-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th className="w-8"></th>
                                    <th>Uraian &amp; Nota</th>
                                    <th className="text-center">Varian / Thn</th>
                                    <th className="text-center">Sisa Qty</th>
                                    <th className="text-center">Qty Impor</th>
                                    <th>Mode</th>
                                    <th>Ruangan Tujuan</th>
                                </tr>
                            </thead>
                            <tbody>
                                {bkuCandidates.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="p-8">
                                            <EmptyState
                                                icon={bkuLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : <Download className="h-6 w-6" />}
                                                title={bkuLoading ? 'Memuat kandidat BKU...' : 'Tidak Ada Transaksi BKU Cocok'}
                                                description="Coba ubah tahun, varian, atau centang opsi Sertakan 5.1.* untuk melihat ekstrakomptabel."
                                            />
                                        </td>
                                    </tr>
                                ) : (
                                    paginatedBkuCandidates.map((c) => {
                                        const key = `${c.source_variant}:${c.source_bku_detail_id}`;
                                        const sel = bkuSelections[key];
                                        if (!sel) return null;
                                        const disabled = c.sisa_qty < 1;
                                        return (
                                            <tr
                                                key={key}
                                                className={
                                                    disabled
                                                        ? 'opacity-50'
                                                        : sel.selected
                                                          ? '!bg-lime-50/80 dark:!bg-lime-400/10'
                                                          : undefined
                                                }
                                            >
                                                <td className="text-center">
                                                    <input
                                                        type="checkbox"
                                                        disabled={disabled}
                                                        checked={sel.selected}
                                                        onChange={(e) =>
                                                            setBkuSelections({
                                                                ...bkuSelections,
                                                                [key]: { ...sel, selected: e.target.checked },
                                                            })
                                                        }
                                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                                    />
                                                </td>
                                                <td>
                                                    <div className="font-extrabold text-slate-900 dark:text-white">{c.uraian}</div>
                                                    <div className="sikas-num text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                                        {c.kode_rekening} • Nota: {c.no_bukti || '—'} • {formatRupiah(c.harga_satuan)}/{c.satuan}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap text-center">
                                                    <StatusBadge tone="info" dot={false}>{c.variant_title}</StatusBadge>
                                                    <div className="sikas-num mt-0.5 text-[10px] text-slate-400">{c.tahun_anggaran}</div>
                                                </td>
                                                <td className="sikas-num text-center">
                                                    <StatusBadge tone={c.sisa_qty > 0 ? 'success' : 'neutral'} dot={false}>
                                                        {c.sisa_qty}/{c.qty_nota}
                                                    </StatusBadge>
                                                </td>
                                                <td className="text-center">
                                                    <input
                                                        type="number"
                                                        disabled={disabled}
                                                        min={1}
                                                        max={Math.max(1, c.sisa_qty)}
                                                        value={sel.qty_impor}
                                                        onChange={(e) =>
                                                            setBkuSelections({
                                                                ...bkuSelections,
                                                                [key]: { ...sel, qty_impor: Number(e.target.value) },
                                                            })
                                                        }
                                                        className={`${SARPRAS_INPUT_CLASS} sikas-num h-[32px] w-16 px-2 text-center`}
                                                    />
                                                </td>
                                                <td>
                                                    <select
                                                        disabled={disabled}
                                                        value={sel.tracking_mode}
                                                        onChange={(e) =>
                                                            setBkuSelections({
                                                                ...bkuSelections,
                                                                [key]: { ...sel, tracking_mode: e.target.value as 'batch' | 'unit' },
                                                            })
                                                        }
                                                        className={`${SARPRAS_SELECT_CLASS} h-[32px] py-1 pr-7 text-[11px]`}
                                                    >
                                                        <option value="batch">Batch</option>
                                                        <option value="unit">Pecah Unit</option>
                                                    </select>
                                                </td>
                                                <td>
                                                    <select
                                                        disabled={disabled}
                                                        value={sel.ruangan_id}
                                                        onChange={(e) =>
                                                            setBkuSelections({
                                                                ...bkuSelections,
                                                                [key]: { ...sel, ruangan_id: e.target.value },
                                                            })
                                                        }
                                                        className={`${SARPRAS_SELECT_CLASS} h-[32px] py-1 pr-7 text-[11px]`}
                                                    >
                                                        <option value="">Gudang Umum</option>
                                                        {ruangans.map((r) => (
                                                            <option key={r.id} value={r.id}>{r.nama_ruangan}</option>
                                                        ))}
                                                    </select>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>
                    <SarprasTablePagination
                        currentPage={safeBkuPage}
                        perPage={bkuPerPage}
                        total={bkuCandidates.length}
                        onPageChange={setBkuPage}
                        onPerPageChange={(n) => {
                            setBkuPerPage(n);
                            setBkuPage(1);
                        }}
                        perPageOptions={[10, 15, 30, 50]}
                        unitLabel="kandidat"
                        className="rounded-2xl border border-slate-200/80 dark:border-white/10"
                    />
                </div>
            </SarprasModalShell>

            <SarprasConfirmModal
                show={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                onConfirm={confirmDeleteBarang}
                loading={deleting}
                error={deleteError}
                onDismissError={() => setDeleteError(null)}
                title={deleteTarget ? `Hapus permanen ${deleteTarget.nama_barang}?` : 'Hapus Barang?'}
                description="Untuk penghapusan resmi BMD gunakan menu Mutasi → Arsip / Hapus. Penghapusan permanen akan menghapus baris ini beserta riwayat mutasinya."
                confirmLabel="Hapus Permanen"
            />

            {/* Modal Preview Foto Barang */}
            <SarprasModalShell
                show={Boolean(previewFotoTarget)}
                onClose={() => setPreviewFotoTarget(null)}
                size="compact"
                maxWidth="2xl"
                tone="sky"
                icon={<Eye />}
                title="Preview Foto Barang"
                subtitle={previewFotoTarget ? `${previewFotoTarget.kode_barang} • Reg. ${previewFotoTarget.register_label}` : ''}
                headerStats={
                    previewFotoTarget
                        ? [
                              { label: 'Ruangan', value: previewFotoTarget.ruangan?.nama_ruangan ?? 'Gudang Umum', accent: 'white' },
                              { label: 'Kondisi', value: `${previewFotoTarget.jumlah_baik}B / ${previewFotoTarget.jumlah_rusak_ringan}RR / ${previewFotoTarget.jumlah_rusak_berat}RB`, accent: 'lime' },
                          ]
                        : undefined
                }
                footer={
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            {previewFotoTarget?.foto_url && !previewImgError && (
                                <a
                                    href={previewFotoTarget.foto_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={SARPRAS_ACTION_LINK_CLASS}
                                >
                                    <ExternalLink className="h-3.5 w-3.5 text-sky" />
                                    Buka Tab Baru
                                </a>
                            )}
                            {canWrite && previewFotoTarget && (
                                <SecondaryButton
                                    type="button"
                                    onClick={() => {
                                        const target = previewFotoTarget;
                                        setPreviewFotoTarget(null);
                                        openEdit(target);
                                    }}
                                    className="px-3.5 py-2"
                                >
                                    <Edit3 className="h-3.5 w-3.5 text-amber-500" />
                                    Ganti Foto
                                </SecondaryButton>
                            )}
                        </div>
                        <SecondaryButton type="button" onClick={() => setPreviewFotoTarget(null)}>
                            Tutup
                        </SecondaryButton>
                    </>
                }
            >
                {previewFotoTarget && (
                    <div className="space-y-3.5">
                        <div className="flex min-h-[260px] items-center justify-center overflow-hidden rounded-2xl border border-slate-200/80 bg-slate-100/80 p-2 dark:border-white/10 dark:bg-white/[0.03]">
                            {previewFotoTarget.foto_url && !previewImgError ? (
                                <img
                                    src={previewFotoTarget.foto_url}
                                    alt={previewFotoTarget.nama_barang}
                                    onError={() => setPreviewImgError(true)}
                                    className="max-h-[60vh] w-full rounded-xl object-contain"
                                />
                            ) : (
                                <div className="flex flex-col items-center justify-center px-6 py-10 text-center">
                                    <IconTile tone="slate" size="lg">
                                        <ImageOff />
                                    </IconTile>
                                    <p className="mt-3 text-[13px] font-extrabold text-slate-800 dark:text-white">
                                        Foto tidak dapat dimuat
                                    </p>
                                    <p className="mt-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        File gambar mungkin belum tersimpan atau telah dipindahkan.
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="rounded-2xl border border-slate-200/80 bg-white p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <div className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                        {previewFotoTarget.nama_barang}
                                    </div>
                                    <div className="mt-0.5 text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                                        {previewFotoTarget.merk_model || 'Tanpa merk/model'}
                                        {previewFotoTarget.no_seri_pabrik ? ` • SN: ${previewFotoTarget.no_seri_pabrik}` : ''}
                                    </div>
                                </div>
                                <div className="sikas-num inline-flex items-center gap-1 text-[10px] font-extrabold">
                                    <span className="rounded-lg bg-pastel-mint px-2 py-1 text-mint dark:bg-mint/15">{previewFotoTarget.jumlah_baik}B</span>
                                    <span className="rounded-lg bg-pastel-amber px-2 py-1 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">{previewFotoTarget.jumlah_rusak_ringan}RR</span>
                                    <span className="rounded-lg bg-pastel-rose px-2 py-1 text-rose-500 dark:bg-rose-500/15 dark:text-rose-300">{previewFotoTarget.jumlah_rusak_berat}RB</span>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </SarprasModalShell>
        </div>
    );
}
