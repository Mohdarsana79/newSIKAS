import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge, { type StatusTone } from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    ClipboardList,
    Edit3,
    ExternalLink,
    Eye,
    FileSpreadsheet,
    ImageOff,
    ImagePlus,
    Loader2,
    Plus,
    Printer,
    Search,
    Send,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { PbdPlanOption, SarprasKebutuhan, SarprasMeta, SarprasRuangan, formatRupiah } from '../types';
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
    kebutuhans: SarprasKebutuhan[];
    ruangans: SarprasRuangan[];
    pbdPlans: PbdPlanOption[];
    meta: SarprasMeta;
    canWrite: boolean;
    canPushPbd: boolean;
}

const STATUS_TONE: Record<string, StatusTone> = {
    usulan: 'neutral',
    disetujui: 'success',
    masuk_pbd: 'violet',
    terealisasi: 'info',
    ditolak: 'danger',
};

const PRIORITAS_TONE: Record<string, StatusTone> = {
    tinggi: 'danger',
    sedang: 'warning',
    rendah: 'neutral',
};

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export default function KebutuhanTab({ kebutuhans, ruangans, pbdPlans, meta, canWrite, canPushPbd }: Props) {
    const [tahunFilter, setTahunFilter] = useState(String(meta.default_tahun_rencana));
    const [statusFilter, setStatusFilter] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(20);

    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState<SarprasKebutuhan | null>(null);
    const [saving, setSaving] = useState(false);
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

    const [form, setForm] = useState({
        tahun_rencana: String(meta.default_tahun_rencana),
        ruangan_id: '',
        barang_referensi_id: '',
        jenis_kebutuhan: 'pengadaan_baru',
        kategori_kib: 'kib_b',
        nama_kebutuhan: '',
        spesifikasi: '',
        volume: '1',
        satuan: 'unit',
        estimasi_harga_satuan: '0',
        id_barang_ssh: '',
        kode_rekening_ref: '',
        sumber_dana_rencana: 'BOSP Reguler',
        prioritas: 'sedang',
        alasan_kebutuhan: '',
        status: 'usulan',
    });

    // Auto-suggestions
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [suggestions, setSuggestions] = useState<any[]>([]);
    const [loadingSugg, setLoadingSugg] = useState(false);

    // SSH lookup
    const [sshQuery, setSshQuery] = useState('');
    const [sshLoading, setSshLoading] = useState(false);
    const [sshResults, setSshResults] = useState<Array<{ id_barang: string; nama_barang: string; kode_rekening: string; satuan: string; batas_atas: number }>>([]);

    // Push to PBD modal
    const [pushTarget, setPushTarget] = useState<SarprasKebutuhan | null>(null);
    const [pushForm, setPushForm] = useState({ pbd_plan_id: '', rkjp_item_id: '', bulan_dianggarkan: 'Jan' });

    const [formError, setFormError] = useState<string | null>(null);
    const [pushError, setPushError] = useState<string | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<SarprasKebutuhan | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const [previewFotoTarget, setPreviewFotoTarget] = useState<SarprasKebutuhan | null>(null);
    const [previewImgError, setPreviewImgError] = useState(false);

    const byYear = useMemo(
        () => kebutuhans.filter((k) => !tahunFilter || String(k.tahun_rencana) === tahunFilter),
        [kebutuhans, tahunFilter],
    );

    const statusCounts = useMemo(() => {
        const map: Record<string, number> = {};
        byYear.forEach((k) => {
            map[k.status] = (map[k.status] ?? 0) + 1;
        });
        return map;
    }, [byYear]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        return byYear.filter((k) => {
            if (statusFilter && k.status !== statusFilter) return false;
            if (!q) return true;
            return (
                k.nama_kebutuhan.toLowerCase().includes(q) ||
                (k.spesifikasi ?? '').toLowerCase().includes(q) ||
                (k.kode_rekening_ref ?? '').toLowerCase().includes(q) ||
                (k.ruangan?.nama_ruangan ?? '').toLowerCase().includes(q)
            );
        });
    }, [byYear, statusFilter, search]);

    const totalEstimasi = useMemo(() => filtered.reduce((acc, k) => acc + Number(k.estimasi_total || 0), 0), [filtered]);
    const formEstimasiTotal = Number(form.volume || 0) * Number(form.estimasi_harga_satuan || 0);

    useEffect(() => {
        setPage(1);
    }, [tahunFilter, statusFilter, search, perPage]);

    const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
    const safePage = Math.min(page, lastPage);
    const paginated = useMemo(
        () => filtered.slice((safePage - 1) * perPage, safePage * perPage),
        [filtered, safePage, perPage],
    );

    const openCreate = (preset?: Partial<typeof form>) => {
        setEditing(null);
        setFotoFile(null);
        setFormError(null);
        setSshResults([]);
        setSshQuery('');
        setForm({
            tahun_rencana: tahunFilter || String(meta.default_tahun_rencana),
            ruangan_id: '',
            barang_referensi_id: '',
            jenis_kebutuhan: 'pengadaan_baru',
            kategori_kib: 'kib_b',
            nama_kebutuhan: '',
            spesifikasi: '',
            volume: '1',
            satuan: 'unit',
            estimasi_harga_satuan: '0',
            id_barang_ssh: '',
            kode_rekening_ref: '',
            sumber_dana_rencana: 'BOSP Reguler',
            prioritas: 'sedang',
            alasan_kebutuhan: '',
            status: 'usulan',
            ...(preset ?? {}),
        });
        setShowForm(true);
    };

    const openEdit = (k: SarprasKebutuhan) => {
        setEditing(k);
        setFotoFile(null);
        setFormError(null);
        setSshResults([]);
        setSshQuery('');
        setForm({
            tahun_rencana: String(k.tahun_rencana),
            ruangan_id: k.ruangan_id ? String(k.ruangan_id) : '',
            barang_referensi_id: k.barang_referensi_id ? String(k.barang_referensi_id) : '',
            jenis_kebutuhan: k.jenis_kebutuhan,
            kategori_kib: k.kategori_kib,
            nama_kebutuhan: k.nama_kebutuhan,
            spesifikasi: k.spesifikasi ?? '',
            volume: String(k.volume),
            satuan: k.satuan,
            estimasi_harga_satuan: String(k.estimasi_harga_satuan),
            id_barang_ssh: k.id_barang_ssh ?? '',
            kode_rekening_ref: k.kode_rekening_ref ?? '',
            sumber_dana_rencana: k.sumber_dana_rencana,
            prioritas: k.prioritas,
            alasan_kebutuhan: k.alasan_kebutuhan ?? '',
            status: k.status,
        });
        setShowForm(true);
    };

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormError(null);
        try {
            const fd = new FormData();
            Object.entries(form).forEach(([k, v]) => {
                if (v !== '') fd.append(k, String(v));
            });
            if (fotoFile) fd.append('foto_kondisi', fotoFile);
            if (editing) {
                await axios.post(route('sarpras.kebutuhan.update', editing.id), fd);
            } else {
                await axios.post(route('sarpras.kebutuhan.store'), fd);
            }
            setShowForm(false);
            notifySarpras(editing ? 'Usulan kebutuhan berhasil diperbarui.' : 'Usulan kebutuhan berhasil ditambahkan.');
            router.reload({ only: ['kebutuhans', 'summary'] });
        } catch (err: unknown) {
            setFormError(extractApiError(err, 'Gagal menyimpan usulan. Periksa kembali isian Anda.'));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = (k: SarprasKebutuhan) => {
        setDeleteError(null);
        setDeleteTarget(k);
    };

    const confirmDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        setDeleteError(null);
        try {
            await axios.delete(route('sarpras.kebutuhan.destroy', deleteTarget.id));
            notifySarpras(`Usulan "${deleteTarget.nama_kebutuhan}" berhasil dihapus.`);
            setDeleteTarget(null);
            router.reload({ only: ['kebutuhans', 'summary'] });
        } catch (err: unknown) {
            setDeleteError(extractApiError(err, 'Gagal menghapus usulan kebutuhan.'));
        } finally {
            setDeleting(false);
        }
    };

    const loadSuggestions = async () => {
        setShowSuggestions(true);
        setLoadingSugg(true);
        try {
            const res = await axios.get(route('sarpras.kebutuhan.suggestions'), {
                params: { tahun_rencana: tahunFilter || meta.default_tahun_rencana },
            });
            setSuggestions(res.data.items ?? []);
        } finally {
            setLoadingSugg(false);
        }
    };

    const handleSearchSsh = async () => {
        if (!sshQuery.trim()) return;
        setSshLoading(true);
        try {
            const res = await axios.get(route('sarpras.ssh-search'), { params: { q: sshQuery } });
            setSshResults(res.data.items ?? []);
        } finally {
            setSshLoading(false);
        }
    };

    const handlePushPbd = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!pushTarget) return;
        setSaving(true);
        setPushError(null);
        try {
            const res = await axios.post(route('sarpras.kebutuhan.push-pbd', pushTarget.id), {
                pbd_plan_id: Number(pushForm.pbd_plan_id),
                rkjp_item_id: pushForm.rkjp_item_id === '' ? null : Number(pushForm.rkjp_item_id),
                bulan_dianggarkan: pushForm.bulan_dianggarkan,
            });
            setPushTarget(null);
            notifySarpras(res.data.message || 'Usulan berhasil dikirim ke PBD ARKAS.');
            router.reload({ only: ['kebutuhans', 'summary'] });
        } catch (err: unknown) {
            setPushError(extractApiError(err, 'Gagal mengirim usulan ke PBD ARKAS.'));
        } finally {
            setSaving(false);
        }
    };

    const selectedPlan = pbdPlans.find((p) => String(p.id) === pushForm.pbd_plan_id);

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <Surface padding="sm">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-center gap-3">
                        <IconTile tone="amber" size="md">
                            <ClipboardList />
                        </IconTile>
                        <div>
                            <h3 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Usulan Kebutuhan Sarpras Sekolah
                            </h3>
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{filtered.length}</span> usulan • Total estimasi{' '}
                                <span className="sikas-num font-extrabold text-slate-900 dark:text-lime-300">{formatRupiah(totalEstimasi)}</span>
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="number"
                            value={tahunFilter}
                            onChange={(e) => setTahunFilter(e.target.value)}
                            className={`${SARPRAS_INPUT_CLASS} sikas-num h-[36px] w-24`}
                            placeholder="Tahun"
                        />
                        <a
                            href={`${route('sarpras.export.kebutuhan')}?format=pdf${tahunFilter ? `&tahun_rencana=${tahunFilter}` : ''}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-2xl bg-pastel-sky px-3.5 py-2 text-[11.5px] font-extrabold text-sky transition hover:-translate-y-0.5 dark:bg-sky/15"
                        >
                            <Printer className="h-3.5 w-3.5" /> PDF
                        </a>
                        <a
                            href={`${route('sarpras.export.kebutuhan')}?format=xlsx${tahunFilter ? `&tahun_rencana=${tahunFilter}` : ''}`}
                            className="inline-flex items-center gap-1.5 rounded-2xl bg-pastel-mint px-3.5 py-2 text-[11.5px] font-extrabold text-mint transition hover:-translate-y-0.5 dark:bg-mint/15"
                        >
                            <FileSpreadsheet className="h-3.5 w-3.5" /> Excel
                        </a>
                        {canWrite && (
                            <>
                                <SecondaryButton type="button" onClick={loadSuggestions} className="px-3.5 py-2">
                                    <Sparkles className="h-3.5 w-3.5 text-amber-500" />
                                    Auto-Saran
                                </SecondaryButton>
                                <PrimaryButton type="button" onClick={() => openCreate()} className="px-3.5 py-2">
                                    <Plus className="h-4 w-4" />
                                    Tambah Usulan
                                </PrimaryButton>
                            </>
                        )}
                    </div>
                </div>

                {/* Search & Status Pills */}
                <div className="mt-3 flex flex-col gap-2.5 border-t border-slate-100 pt-3 md:flex-row md:items-center md:justify-between dark:border-white/10">
                    <div className="relative w-full md:w-72">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari kebutuhan / ruangan / rekening..."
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

                    <div className="flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            onClick={() => setStatusFilter('')}
                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[10.5px] font-bold transition ${
                                statusFilter === ''
                                    ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300'
                            }`}
                        >
                            Semua
                            <span className="sikas-num rounded-full bg-white/20 px-1.5 py-0.5 text-[9.5px] leading-none dark:bg-black/15">
                                {byYear.length}
                            </span>
                        </button>
                        {Object.entries(meta.status_kebutuhan).map(([k, lbl]) => {
                            const active = statusFilter === k;
                            return (
                                <button
                                    key={k}
                                    type="button"
                                    onClick={() => setStatusFilter(active ? '' : k)}
                                    className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[10.5px] font-bold transition ${
                                        active
                                            ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300'
                                    }`}
                                >
                                    {lbl}
                                    <span
                                        className={`sikas-num rounded-full px-1.5 py-0.5 text-[9.5px] leading-none ${
                                            active ? 'bg-white/20 dark:bg-black/15' : 'bg-white/80 text-slate-500 dark:bg-white/10 dark:text-slate-300'
                                        }`}
                                    >
                                        {statusCounts[k] ?? 0}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </Surface>

            {/* Table */}
            <Surface padding="none">
                <div className="bento-table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Kebutuhan</th>
                                <th>Ruangan / Jenis</th>
                                <th className="text-center">Vol</th>
                                <th className="text-right">Estimasi Total</th>
                                <th>Sumber Dana</th>
                                <th className="text-center">Prioritas</th>
                                <th className="text-center">Status</th>
                                <th className="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="p-6">
                                        <EmptyState
                                            icon={<ClipboardList className="h-6 w-6" />}
                                            title={`Belum Ada Usulan Tahun ${tahunFilter || 'Ini'}`}
                                            description="Gunakan Auto-Saran untuk menarik otomatis aset/ruangan rusak berat atau tambahkan usulan secara manual."
                                            action={
                                                canWrite ? (
                                                    <div className="flex flex-wrap justify-center gap-2">
                                                        <SecondaryButton type="button" onClick={loadSuggestions}>
                                                            <Sparkles className="h-3.5 w-3.5 text-amber-500" /> Auto-Saran
                                                        </SecondaryButton>
                                                        <PrimaryButton type="button" onClick={() => openCreate()}>
                                                            <Plus className="h-3.5 w-3.5" /> Tambah Usulan
                                                        </PrimaryButton>
                                                    </div>
                                                ) : undefined
                                            }
                                        />
                                    </td>
                                </tr>
                            ) : (
                                paginated.map((k) => (
                                    <tr key={k.id}>
                                        <td>
                                            <div className="font-extrabold text-slate-900 dark:text-white">{k.nama_kebutuhan}</div>
                                            {k.spesifikasi && (
                                                <div className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">{k.spesifikasi}</div>
                                            )}
                                            {k.kode_rekening_ref && (
                                                <div className="mt-0.5 font-mono text-[10px] font-bold text-brand-600 dark:text-lime-300">
                                                    Rek: {k.kode_rekening_ref}
                                                </div>
                                            )}
                                            {k.foto_kondisi_url && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setPreviewImgError(false);
                                                        setPreviewFotoTarget(k);
                                                    }}
                                                    className="mt-1 inline-flex items-center gap-1 rounded-lg bg-pastel-sky px-2 py-0.5 text-[10px] font-extrabold text-sky transition hover:brightness-95 dark:bg-sky/15"
                                                >
                                                    <Eye className="h-3 w-3" />
                                                    Lihat Foto
                                                </button>
                                            )}
                                        </td>
                                        <td>
                                            <div className="font-semibold text-slate-800 dark:text-slate-200">{k.ruangan?.nama_ruangan ?? '—'}</div>
                                            <div className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                                {meta.jenis_kebutuhan[k.jenis_kebutuhan] ?? k.jenis_kebutuhan}
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap sikas-num text-center font-bold text-slate-800 dark:text-slate-200">
                                            {k.volume} {k.satuan}
                                        </td>
                                        <td className="whitespace-nowrap sikas-num text-right font-extrabold text-slate-900 dark:text-white">
                                            {formatRupiah(k.estimasi_total)}
                                        </td>
                                        <td className="font-semibold text-slate-700 dark:text-slate-300">{k.sumber_dana_rencana}</td>
                                        <td className="text-center">
                                            <StatusBadge tone={PRIORITAS_TONE[k.prioritas] ?? 'neutral'} dot={false}>
                                                {meta.prioritas_kebutuhan[k.prioritas] ?? k.prioritas}
                                            </StatusBadge>
                                        </td>
                                        <td className="text-center">
                                            <StatusBadge tone={STATUS_TONE[k.status] ?? 'neutral'} dot>
                                                {meta.status_kebutuhan[k.status] ?? k.status}
                                            </StatusBadge>
                                            {k.pbd_plan && (
                                                <div className="sikas-num mt-0.5 text-[10px] font-bold text-brand-600 dark:text-lime-300">
                                                    PBD {k.pbd_plan.tahun_perencanaan}
                                                </div>
                                            )}
                                        </td>
                                        <td className="whitespace-nowrap text-right">
                                            <div className="inline-flex items-center gap-1">
                                                {canPushPbd && k.status !== 'masuk_pbd' && k.status !== 'terealisasi' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setPushError(null);
                                                            setPushTarget(k);
                                                            setPushForm({
                                                                pbd_plan_id: pbdPlans[0] ? String(pbdPlans[0].id) : '',
                                                                rkjp_item_id: '',
                                                                bulan_dianggarkan: 'Jan',
                                                            });
                                                        }}
                                                        className="inline-flex items-center gap-1 rounded-xl bg-pastel-lavender px-2.5 py-1 text-[10px] font-extrabold text-brand-600 transition hover:brightness-95 dark:bg-brand-500/20 dark:text-brand-300"
                                                        title="Kirim ke PBD ARKAS"
                                                    >
                                                        <Send className="h-3 w-3" /> PBD
                                                    </button>
                                                )}
                                                {canWrite && (
                                                    <>
                                                        <button type="button" onClick={() => openEdit(k)} className="sikas-icon-btn h-7 w-7 hover:text-amber-600" title="Edit">
                                                            <Edit3 className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button type="button" onClick={() => handleDelete(k)} className="sikas-icon-btn h-7 w-7 hover:text-rose-600" title="Hapus">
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
                    unitLabel="usulan"
                />
            </Surface>

            {/* Modal Tambah / Edit Usulan */}
            <SarprasModalShell
                show={showForm}
                onClose={() => !saving && setShowForm(false)}
                disabledClose={saving}
                size="workspace"
                maxWidth="3xl"
                tone="amber"
                asForm
                onSubmit={handleSave}
                icon={<ClipboardList />}
                title={editing ? 'Edit Usulan Kebutuhan' : 'Tambah Usulan Kebutuhan'}
                subtitle="Ambil harga referensi langsung dari SSH ARKAS atau isi estimasi manual."
                headerStats={[
                    { label: 'Tahun Rencana', value: form.tahun_rencana || '-', accent: 'white' },
                    { label: 'Volume', value: `${form.volume || 0} ${form.satuan}`, accent: 'sky' },
                    { label: 'Estimasi Total', value: formatRupiah(formEstimasiTotal), accent: 'lime' },
                ]}
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            Usulan siap dikirim ke PBD ARKAS berstatus Draft setelah disimpan.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setShowForm(false)} disabled={saving}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={saving}>
                                {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {saving ? 'Menyimpan...' : 'Simpan Usulan'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                <div className="space-y-3.5">
                    <SarprasInlineAlert message={formError} onDismiss={() => setFormError(null)} />
                    {/* SSH ARKAS Quick Lookup */}
                    <SarprasSectionCard
                        title="Referensi Harga SSH ARKAS (opsional)"
                        subtitle="Ketik nama barang atau kode rekening lalu tekan Enter / Cari"
                        icon={<Search />}
                        tone="sky"
                    >
                        <div className="flex gap-2">
                            <input
                                type="text"
                                value={sshQuery}
                                onChange={(e) => setSshQuery(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        void handleSearchSsh();
                                    }
                                }}
                                placeholder="mis. laptop, meja siswa, printer, proyektor..."
                                className={`${SARPRAS_INPUT_CLASS} flex-1`}
                            />
                            <SecondaryButton type="button" onClick={handleSearchSsh} disabled={sshLoading} className="shrink-0">
                                {sshLoading ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Search className="h-3.5 w-3.5" />}
                                Cari
                            </SecondaryButton>
                        </div>
                        {sshResults.length > 0 && (
                            <div className="sikas-scroll mt-2.5 max-h-40 divide-y divide-slate-100 overflow-y-auto rounded-2xl border border-sky/20 bg-white dark:divide-white/5 dark:border-white/10 dark:bg-white/[0.03]">
                                {sshResults.map((s) => (
                                    <button
                                        key={`${s.id_barang}-${s.kode_rekening}`}
                                        type="button"
                                        onClick={() => {
                                            setForm({
                                                ...form,
                                                nama_kebutuhan: s.nama_barang,
                                                satuan: s.satuan || 'unit',
                                                estimasi_harga_satuan: String(s.batas_atas),
                                                id_barang_ssh: s.id_barang,
                                                kode_rekening_ref: s.kode_rekening,
                                            });
                                            setSshResults([]);
                                        }}
                                        className="flex w-full items-center justify-between gap-3 px-3.5 py-2 text-left text-[11.5px] transition hover:bg-pastel-sky/50 dark:hover:bg-sky/10"
                                    >
                                        <div className="min-w-0">
                                            <div className="truncate font-bold text-slate-900 dark:text-white">{s.nama_barang}</div>
                                            <div className="font-mono text-[10px] text-slate-500 dark:text-slate-400">
                                                {s.kode_rekening} • {s.satuan}
                                            </div>
                                        </div>
                                        <span className="sikas-num shrink-0 rounded-full bg-pastel-sky px-2.5 py-0.5 text-[10.5px] font-extrabold text-sky dark:bg-sky/15">
                                            {formatRupiah(s.batas_atas)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </SarprasSectionCard>

                    <SarprasSectionCard title="Detail Usulan & Estimasi Biaya" icon={<ClipboardList />} tone="amber">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Nama Kebutuhan *</label>
                                <input type="text" required value={form.nama_kebutuhan} onChange={(e) => setForm({ ...form, nama_kebutuhan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Tahun Rencana</label>
                                <input type="number" required value={form.tahun_rencana} onChange={(e) => setForm({ ...form, tahun_rencana: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`} />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Ruangan Terkait</label>
                                <select value={form.ruangan_id} onChange={(e) => setForm({ ...form, ruangan_id: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    <option value="">Umum / Lintas Ruangan</option>
                                    {ruangans.map((r) => <option key={r.id} value={r.id}>{r.nama_ruangan}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Jenis Kebutuhan</label>
                                <select value={form.jenis_kebutuhan} onChange={(e) => setForm({ ...form, jenis_kebutuhan: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {Object.entries(meta.jenis_kebutuhan).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Kategori KIB</label>
                                <select value={form.kategori_kib} onChange={(e) => setForm({ ...form, kategori_kib: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {Object.entries(meta.kategori_kib).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                </select>
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>Volume</label>
                                    <input type="number" step="0.01" min="0.01" required value={form.volume} onChange={(e) => setForm({ ...form, volume: e.target.value })} className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`} />
                                </div>
                                <div>
                                    <label className={SARPRAS_LABEL_CLASS}>Satuan</label>
                                    <input type="text" required value={form.satuan} onChange={(e) => setForm({ ...form, satuan: e.target.value })} className={`${SARPRAS_INPUT_CLASS} mt-1`} />
                                </div>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Estimasi Harga Satuan</label>
                                <SarprasRupiahInput
                                    value={form.estimasi_harga_satuan}
                                    onValueChange={(v) => setForm({ ...form, estimasi_harga_satuan: v || '0' })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Sumber Dana Rencana</label>
                                <select value={form.sumber_dana_rencana} onChange={(e) => setForm({ ...form, sumber_dana_rencana: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {['BOSP Reguler', 'BOSP Kinerja', 'DAK Fisik', 'BOSDA', 'Komite/Lainnya'].map((s) => <option key={s} value={s}>{s}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Prioritas</label>
                                <select value={form.prioritas} onChange={(e) => setForm({ ...form, prioritas: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                    {Object.entries(meta.prioritas_kebutuhan).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                </select>
                            </div>
                            {editing && (
                                <div className="sm:col-span-2">
                                    <label className={SARPRAS_LABEL_CLASS}>Status</label>
                                    <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className={`${SARPRAS_SELECT_CLASS} mt-1`}>
                                        {Object.entries(meta.status_kebutuhan).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                    </select>
                                </div>
                            )}
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Spesifikasi</label>
                                <textarea rows={2} value={form.spesifikasi} onChange={(e) => setForm({ ...form, spesifikasi: e.target.value })} className={`${SARPRAS_TEXTAREA_CLASS} mt-1`} />
                            </div>
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Alasan / Justifikasi Kebutuhan</label>
                                <textarea rows={2} value={form.alasan_kebutuhan} onChange={(e) => setForm({ ...form, alasan_kebutuhan: e.target.value })} className={`${SARPRAS_TEXTAREA_CLASS} mt-1`} />
                            </div>
                            <div className="flex items-center gap-3 sm:col-span-2">
                                {(fotoPreview || editing?.foto_kondisi_url) && (
                                    <img
                                        src={fotoPreview ?? editing?.foto_kondisi_url ?? ''}
                                        alt="Preview"
                                        className="h-14 w-14 shrink-0 rounded-2xl border border-slate-200 object-cover dark:border-white/10"
                                    />
                                )}
                                <label className="flex flex-1 cursor-pointer items-center gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 px-4 py-3 text-[11.5px] font-semibold text-slate-600 transition hover:border-lime-400 hover:bg-white dark:border-white/15 dark:bg-white/[0.03] dark:text-slate-300">
                                    <ImagePlus className="h-4 w-4 text-amber-500" />
                                    <span className="truncate">{fotoFile ? fotoFile.name : 'Unggah foto bukti kondisi (opsional)'}</span>
                                    <input type="file" accept="image/*" onChange={(e) => setFotoFile(e.target.files?.[0] ?? null)} className="hidden" />
                                </label>
                            </div>
                        </div>
                    </SarprasSectionCard>
                </div>
            </SarprasModalShell>

            {/* Modal Auto-Saran */}
            <SarprasModalShell
                show={showSuggestions}
                onClose={() => setShowSuggestions(false)}
                size="compact"
                maxWidth="2xl"
                tone="amber"
                icon={<Sparkles />}
                title="Auto-Saran Kebutuhan dari Aset/Ruang Rusak"
                subtitle={`Rekomendasi otomatis tahun rencana ${tahunFilter || meta.default_tahun_rencana}`}
                headerStats={[
                    { label: 'Ditemukan', value: `${suggestions.length} saran`, accent: 'lime' },
                ]}
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            Klik Adopsi untuk mengisi formulir usulan secara otomatis.
                        </span>
                        <SecondaryButton type="button" onClick={() => setShowSuggestions(false)}>
                            Tutup
                        </SecondaryButton>
                    </>
                }
            >
                {loadingSugg ? (
                    <div className="space-y-2.5">
                        {[1, 2, 3].map((i) => (
                            <div key={i} className="animate-pulse rounded-2xl border border-slate-200/70 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <div className="h-3.5 w-1/2 rounded-full bg-slate-200 dark:bg-white/10" />
                                <div className="mt-2 h-3 w-4/5 rounded-full bg-slate-100 dark:bg-white/5" />
                            </div>
                        ))}
                    </div>
                ) : suggestions.length === 0 ? (
                    <EmptyState
                        icon={<Sparkles className="h-6 w-6 text-amber-500" />}
                        title="Tidak Ada Saran Baru"
                        description="Seluruh aset atau ruangan rusak berat sudah masuk daftar usulan atau kondisi saat ini baik."
                    />
                ) : (
                    <div className="space-y-2.5">
                        {suggestions.map((s) => (
                            <div
                                key={s.source_key}
                                className="flex items-start justify-between gap-3 rounded-2xl border border-amber-200/80 bg-pastel-amber/40 p-3.5 transition hover:border-amber-300 dark:border-amber-400/20 dark:bg-amber-400/10"
                            >
                                <div className="flex min-w-0 items-start gap-2.5">
                                    <IconTile tone="amber" size="sm">
                                        <Sparkles />
                                    </IconTile>
                                    <div className="min-w-0">
                                        <div className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                            {s.nama_kebutuhan}
                                        </div>
                                        <div className="mt-0.5 text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                            {s.alasan_kebutuhan}
                                        </div>
                                        <div className="sikas-num mt-1 text-[10.5px] font-bold text-slate-500 dark:text-slate-400">
                                            {s.ruangan_nama} • {s.volume} {s.satuan} • Est. {formatRupiah(s.estimasi_harga_satuan * s.volume)}
                                        </div>
                                    </div>
                                </div>
                                <PrimaryButton
                                    type="button"
                                    onClick={() => {
                                        setShowSuggestions(false);
                                        openCreate({
                                            tahun_rencana: String(s.tahun_rencana),
                                            ruangan_id: s.ruangan_id ? String(s.ruangan_id) : '',
                                            barang_referensi_id: s.barang_referensi_id ? String(s.barang_referensi_id) : '',
                                            jenis_kebutuhan: s.jenis_kebutuhan,
                                            kategori_kib: s.kategori_kib,
                                            nama_kebutuhan: s.nama_kebutuhan,
                                            spesifikasi: s.spesifikasi ?? '',
                                            volume: String(s.volume),
                                            satuan: s.satuan,
                                            estimasi_harga_satuan: String(s.estimasi_harga_satuan),
                                            sumber_dana_rencana: s.sumber_dana_rencana,
                                            prioritas: s.prioritas,
                                            alasan_kebutuhan: s.alasan_kebutuhan,
                                        });
                                    }}
                                    className="shrink-0 px-3 py-1.5 text-[11px]"
                                >
                                    Adopsi
                                </PrimaryButton>
                            </div>
                        ))}
                    </div>
                )}
            </SarprasModalShell>

            {/* Modal Kirim ke PBD ARKAS */}
            <SarprasModalShell
                show={Boolean(pushTarget)}
                onClose={() => !saving && setPushTarget(null)}
                disabledClose={saving}
                size="compact"
                maxWidth="lg"
                tone="violet"
                asForm
                onSubmit={handlePushPbd}
                icon={<Send />}
                title="Kirim Usulan ke PBD ARKAS"
                subtitle="Usulan akan ditambahkan sebagai baris rancangan pada Lembar Kerja ARKAS."
                footer={
                    <>
                        <span />
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setPushTarget(null)} disabled={saving}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={saving || pbdPlans.length === 0}>
                                {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {saving ? 'Mengirim...' : 'Kirim ke PBD ARKAS'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                {pushTarget && (
                    <div className="space-y-3.5">
                        <SarprasInlineAlert message={pushError} onDismiss={() => setPushError(null)} />
                        <div className="rounded-2xl border border-brand-200/60 bg-pastel-lavender/45 p-3.5 dark:border-brand-400/20 dark:bg-brand-500/10">
                            <div className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                {pushTarget.nama_kebutuhan}
                            </div>
                            <div className="sikas-num mt-0.5 text-[11.5px] font-bold text-brand-700 dark:text-lime-300">
                                {pushTarget.volume} {pushTarget.satuan} • {formatRupiah(pushTarget.estimasi_total)}
                            </div>
                        </div>

                        {pbdPlans.length === 0 ? (
                            <EmptyState
                                icon={<ClipboardList className="h-6 w-6" />}
                                title="Tidak Ada Rencana PBD Draft"
                                description="Buat rencana PBD berstatus Draft terlebih dahulu di menu PBD ARKAS sebelum mengirim usulan."
                            />
                        ) : (
                            <SarprasSectionCard>
                                <div className="space-y-3">
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Pilih Rencana PBD (Draft) *</label>
                                        <select
                                            required
                                            value={pushForm.pbd_plan_id}
                                            onChange={(e) => setPushForm({ ...pushForm, pbd_plan_id: e.target.value, rkjp_item_id: '' })}
                                            className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                        >
                                            {pbdPlans.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    PBD {p.tahun_perencanaan} – {p.nama_satuan || 'Sekolah'}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Tautkan ke Kegiatan RKJP (opsional)</label>
                                        <select
                                            value={pushForm.rkjp_item_id}
                                            onChange={(e) => setPushForm({ ...pushForm, rkjp_item_id: e.target.value })}
                                            className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                        >
                                            <option value="">Otomatis buat baris RKJP Sarpras baru</option>
                                            {(selectedPlan?.rkjp_items ?? []).map((r) => (
                                                <option key={r.id} value={r.id}>{r.kegiatan_benahi}</option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className={SARPRAS_LABEL_CLASS}>Bulan Dianggarkan</label>
                                        <input
                                            type="text"
                                            value={pushForm.bulan_dianggarkan}
                                            onChange={(e) => setPushForm({ ...pushForm, bulan_dianggarkan: e.target.value })}
                                            className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                            placeholder="mis. Jan, Jul"
                                        />
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            {MONTHS.map((m) => {
                                                const active = pushForm.bulan_dianggarkan.trim() === m;
                                                return (
                                                    <button
                                                        key={m}
                                                        type="button"
                                                        onClick={() => setPushForm({ ...pushForm, bulan_dianggarkan: m })}
                                                        className={`rounded-lg px-2 py-1 text-[10px] font-bold transition ${
                                                            active
                                                                ? 'bg-slate-900 text-lime-300 dark:bg-lime-400 dark:text-slate-950'
                                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/10 dark:text-slate-300'
                                                        }`}
                                                    >
                                                        {m}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                </div>
                            </SarprasSectionCard>
                        )}
                    </div>
                )}
            </SarprasModalShell>

            <SarprasConfirmModal
                show={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                onConfirm={confirmDelete}
                loading={deleting}
                error={deleteError}
                onDismissError={() => setDeleteError(null)}
                title={deleteTarget ? `Hapus "${deleteTarget.nama_kebutuhan}"?` : 'Hapus Usulan?'}
                description="Usulan kebutuhan ini akan dihapus dari daftar rencana tahun tersebut."
                confirmLabel="Ya, Hapus Usulan"
            />

            {/* Modal Preview Foto Kondisi */}
            <SarprasModalShell
                show={Boolean(previewFotoTarget)}
                onClose={() => setPreviewFotoTarget(null)}
                size="compact"
                maxWidth="2xl"
                tone="amber"
                icon={<Eye />}
                title="Preview Foto Bukti Kondisi"
                subtitle={previewFotoTarget ? `${previewFotoTarget.nama_kebutuhan} • ${previewFotoTarget.tahun_rencana}` : ''}
                footer={
                    <>
                        <div>
                            {previewFotoTarget?.foto_kondisi_url && !previewImgError && (
                                <a
                                    href={previewFotoTarget.foto_kondisi_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={SARPRAS_ACTION_LINK_CLASS}
                                >
                                    <ExternalLink className="h-3.5 w-3.5 text-amber-500" />
                                    Buka Tab Baru
                                </a>
                            )}
                        </div>
                        <SecondaryButton type="button" onClick={() => setPreviewFotoTarget(null)}>
                            Tutup
                        </SecondaryButton>
                    </>
                }
            >
                {previewFotoTarget && (
                    <div className="flex min-h-[260px] items-center justify-center overflow-hidden rounded-2xl border border-slate-200/80 bg-slate-100/80 p-2 dark:border-white/10 dark:bg-white/[0.03]">
                        {previewFotoTarget.foto_kondisi_url && !previewImgError ? (
                            <img
                                src={previewFotoTarget.foto_kondisi_url}
                                alt={previewFotoTarget.nama_kebutuhan}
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
                            </div>
                        )}
                    </div>
                )}
            </SarprasModalShell>
        </div>
    );
}
