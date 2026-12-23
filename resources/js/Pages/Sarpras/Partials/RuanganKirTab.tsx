import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import { PillTabs } from '@/Components/ui/PillTabs';
import StatusBadge, { type StatusTone } from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    Building2,
    Edit3,
    FileSpreadsheet,
    Loader2,
    Package,
    Plus,
    Printer,
    QrCode,
    Search,
    Trash2,
    UploadCloud,
    UserRound,
    X,
} from 'lucide-react';
import { DragEvent, useEffect, useMemo, useState } from 'react';
import { DapodikPreviewData, SarprasMeta, SarprasPtkOption, SarprasRuangan, formatRupiah } from '../types';
import {
    SARPRAS_INPUT_CLASS,
    SARPRAS_LABEL_CLASS,
    SARPRAS_SELECT_CLASS,
    SARPRAS_TEXTAREA_CLASS,
    SarprasConfirmModal,
    SarprasInlineAlert,
    SarprasModalShell,
    SarprasSectionCard,
    SarprasTablePagination,
    extractApiError,
    notifySarpras,
} from './SarprasModalShell';

interface Props {
    ruangans: SarprasRuangan[];
    ptkOptions: SarprasPtkOption[];
    meta: SarprasMeta;
    canWrite: boolean;
    onViewRoomAssets?: (ruanganId: number) => void;
}

const KONDISI_TONE: Record<string, StatusTone> = {
    baik: 'success',
    rusak_ringan: 'warning',
    rusak_sedang: 'warning',
    rusak_berat: 'danger',
};

const KONDISI_GLOW: Record<string, string> = {
    baik: 'bg-pastel-mint/70 dark:bg-mint/10',
    rusak_ringan: 'bg-pastel-amber/70 dark:bg-amber-400/10',
    rusak_sedang: 'bg-pastel-peach/70 dark:bg-peach/10',
    rusak_berat: 'bg-pastel-rose/70 dark:bg-rose-500/10',
};

const KONDISI_ICON_TONE: Record<string, IconTileTone> = {
    baik: 'mint',
    rusak_ringan: 'amber',
    rusak_sedang: 'peach',
    rusak_berat: 'rose',
};

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).slice(0, 2);
    return parts.map((p) => p.charAt(0).toUpperCase()).join('') || '?';
}

export default function RuanganKirTab({ ruangans, ptkOptions, meta, canWrite, onViewRoomAssets }: Props) {
    const [search, setSearch] = useState('');
    const [kondisiFilter, setKondisiFilter] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(9);
    const [dapodikPage, setDapodikPage] = useState(1);
    const [dapodikPerPage, setDapodikPerPage] = useState(15);

    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState<SarprasRuangan | null>(null);
    const [saving, setSaving] = useState(false);
    const [form, setForm] = useState({
        kode_ruangan: '',
        nama_ruangan: '',
        jenis_ruangan: 'kelas',
        gedung: '',
        lantai: '',
        panjang_m: '',
        lebar_m: '',
        kondisi_ruangan: 'baik',
        penanggung_jawab_ptk_id: '',
        penanggung_jawab_nama: '',
        penanggung_jawab_nip: '',
        keterangan: '',
    });

    const [showDapodik, setShowDapodik] = useState(false);
    const [dapodikLoading, setDapodikLoading] = useState(false);
    const [isDragging, setIsDragging] = useState(false);
    const [dapodikTab, setDapodikTab] = useState<'ruangans' | 'barangs'>('ruangans');
    const [dapodikPreview, setDapodikPreview] = useState<DapodikPreviewData | null>(null);

    const [formError, setFormError] = useState<string | null>(null);
    const [dapodikError, setDapodikError] = useState<string | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<SarprasRuangan | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const kondisiCounts = useMemo(() => {
        const map: Record<string, number> = {};
        ruangans.forEach((r) => {
            map[r.kondisi_ruangan] = (map[r.kondisi_ruangan] ?? 0) + 1;
        });
        return map;
    }, [ruangans]);

    const filteredRuangans = useMemo(() => {
        const q = search.trim().toLowerCase();
        return ruangans.filter((r) => {
            if (kondisiFilter && r.kondisi_ruangan !== kondisiFilter) return false;
            if (!q) return true;
            return (
                r.nama_ruangan.toLowerCase().includes(q) ||
                r.kode_ruangan.toLowerCase().includes(q) ||
                (r.penanggung_jawab_nama ?? '').toLowerCase().includes(q) ||
                (r.penanggung_jawab_ptk?.nama ?? '').toLowerCase().includes(q) ||
                (r.gedung ?? '').toLowerCase().includes(q)
            );
        });
    }, [ruangans, search, kondisiFilter]);

    const totalNilaiSemua = useMemo(
        () => ruangans.reduce((acc, r) => acc + Number(r.total_nilai ?? 0), 0),
        [ruangans],
    );

    useEffect(() => {
        setPage(1);
    }, [search, kondisiFilter, perPage]);

    const lastPage = Math.max(1, Math.ceil(filteredRuangans.length / perPage));
    const safePage = Math.min(page, lastPage);
    const paginatedRuangans = useMemo(
        () => filteredRuangans.slice((safePage - 1) * perPage, safePage * perPage),
        [filteredRuangans, safePage, perPage],
    );

    const dapodikRuangans = dapodikPreview?.ruangans ?? [];
    const dapodikBarangs = dapodikPreview?.barangs ?? [];
    const dapodikTotal = dapodikTab === 'ruangans' ? dapodikRuangans.length : dapodikBarangs.length;
    const dapodikLastPage = Math.max(1, Math.ceil(dapodikTotal / dapodikPerPage));
    const safeDapodikPage = Math.min(dapodikPage, dapodikLastPage);
    const paginatedDapodikRuangans = dapodikRuangans.slice((safeDapodikPage - 1) * dapodikPerPage, safeDapodikPage * dapodikPerPage);
    const paginatedDapodikBarangs = dapodikBarangs.slice((safeDapodikPage - 1) * dapodikPerPage, safeDapodikPage * dapodikPerPage);

    const liveLuas = useMemo(() => {
        const p = Number(form.panjang_m);
        const l = Number(form.lebar_m);
        if (!form.panjang_m || !form.lebar_m || Number.isNaN(p) || Number.isNaN(l) || p <= 0 || l <= 0) {
            return '-';
        }
        return `${(p * l).toLocaleString('id-ID', { maximumFractionDigits: 2 })} m²`;
    }, [form.panjang_m, form.lebar_m]);

    const openCreate = () => {
        setEditing(null);
        setFormError(null);
        setForm({
            kode_ruangan: '',
            nama_ruangan: '',
            jenis_ruangan: 'kelas',
            gedung: '',
            lantai: '',
            panjang_m: '',
            lebar_m: '',
            kondisi_ruangan: 'baik',
            penanggung_jawab_ptk_id: '',
            penanggung_jawab_nama: '',
            penanggung_jawab_nip: '',
            keterangan: '',
        });
        setShowForm(true);
    };

    const openEdit = (r: SarprasRuangan) => {
        setEditing(r);
        setFormError(null);
        setForm({
            kode_ruangan: r.kode_ruangan,
            nama_ruangan: r.nama_ruangan,
            jenis_ruangan: r.jenis_ruangan,
            gedung: r.gedung ?? '',
            lantai: r.lantai ?? '',
            panjang_m: r.panjang_m !== null ? String(r.panjang_m) : '',
            lebar_m: r.lebar_m !== null ? String(r.lebar_m) : '',
            kondisi_ruangan: r.kondisi_ruangan,
            penanggung_jawab_ptk_id: r.penanggung_jawab_ptk_id ? String(r.penanggung_jawab_ptk_id) : '',
            penanggung_jawab_nama: r.penanggung_jawab_nama ?? '',
            penanggung_jawab_nip: r.penanggung_jawab_nip ?? '',
            keterangan: r.keterangan ?? '',
        });
        setShowForm(true);
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormError(null);
        try {
            const payload = {
                ...form,
                panjang_m: form.panjang_m === '' ? null : Number(form.panjang_m),
                lebar_m: form.lebar_m === '' ? null : Number(form.lebar_m),
                penanggung_jawab_ptk_id: form.penanggung_jawab_ptk_id === '' ? null : Number(form.penanggung_jawab_ptk_id),
            };
            if (editing) {
                await axios.put(route('sarpras.ruangan.update', editing.id), payload);
            } else {
                await axios.post(route('sarpras.ruangan.store'), payload);
            }
            setShowForm(false);
            notifySarpras(editing ? 'Data ruangan berhasil diperbarui.' : 'Ruangan baru berhasil ditambahkan.');
            router.reload({ only: ['ruangans', 'summary'] });
        } catch (err: unknown) {
            setFormError(extractApiError(err, 'Gagal menyimpan ruangan. Periksa kembali isian Anda.'));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = (r: SarprasRuangan) => {
        setDeleteError(null);
        setDeleteTarget(r);
    };

    const confirmDelete = async () => {
        if (!deleteTarget) return;
        setDeleting(true);
        setDeleteError(null);
        try {
            await axios.delete(route('sarpras.ruangan.destroy', deleteTarget.id));
            notifySarpras(`Ruangan ${deleteTarget.nama_ruangan} berhasil dihapus.`);
            setDeleteTarget(null);
            router.reload({ only: ['ruangans', 'summary'] });
        } catch (err: unknown) {
            setDeleteError(extractApiError(err, 'Ruangan tidak dapat dihapus.'));
        } finally {
            setDeleting(false);
        }
    };

    const processDapodikFile = async (file: File) => {
        setDapodikLoading(true);
        setDapodikError(null);
        try {
            const fd = new FormData();
            fd.append('file', file);
            const res = await axios.post(route('sarpras.import.dapodik.preview'), fd);
            setDapodikPreview(res.data.data);
            setDapodikTab('ruangans');
            setDapodikPage(1);
        } catch (err: unknown) {
            setDapodikError(
                extractApiError(err, 'Pastikan file adalah Excel Profil Sekolah Dapodik (.xlsx).'),
            );
        } finally {
            setDapodikLoading(false);
        }
    };

    const handleDapodikFile = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        await processDapodikFile(file);
        e.target.value = '';
    };

    const handleDapodikDrop = async (e: DragEvent<HTMLLabelElement>) => {
        e.preventDefault();
        setIsDragging(false);
        const file = e.dataTransfer.files?.[0];
        if (file) {
            await processDapodikFile(file);
        }
    };

    const handleCommitDapodik = async () => {
        if (!dapodikPreview) return;
        setDapodikLoading(true);
        setDapodikError(null);
        try {
            const res = await axios.post(route('sarpras.import.dapodik.commit'), {
                ruangans: dapodikPreview.ruangans,
                barangs: dapodikPreview.barangs,
            });
            setShowDapodik(false);
            setDapodikPreview(null);
            notifySarpras(res.data.message || 'Impor Excel Dapodik selesai.');
            router.reload();
        } catch (err: unknown) {
            setDapodikError(extractApiError(err, 'Terjadi kesalahan saat menyimpan hasil impor.'));
        } finally {
            setDapodikLoading(false);
        }
    };

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <Surface padding="sm">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-center gap-3">
                        <IconTile tone="sky" size="md">
                            <Building2 />
                        </IconTile>
                        <div>
                            <h3 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Master Ruangan &amp; Kartu Inventaris Ruangan (KIR)
                            </h3>
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{ruangans.length}</span> ruangan • Total nilai aset{' '}
                                <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{formatRupiah(totalNilaiSemua)}</span>
                            </p>
                        </div>
                    </div>

                    {canWrite && (
                        <div className="flex flex-wrap gap-2">
                            <SecondaryButton
                                type="button"
                                onClick={() => {
                                    setDapodikError(null);
                                    setDapodikPreview(null);
                                    setShowDapodik(true);
                                }}
                                className="px-3.5 py-2"
                            >
                                <UploadCloud className="h-3.5 w-3.5 text-emerald-600 dark:text-mint" />
                                Impor Excel Dapodik
                            </SecondaryButton>
                            <PrimaryButton type="button" onClick={openCreate} className="px-3.5 py-2">
                                <Plus className="h-4 w-4" />
                                Tambah Ruangan
                            </PrimaryButton>
                        </div>
                    )}
                </div>

                {/* Search & Kondisi Filter Strip */}
                <div className="mt-3 flex flex-col gap-2.5 border-t border-slate-100 pt-3 md:flex-row md:items-center md:justify-between dark:border-white/10">
                    <div className="relative w-full md:w-72">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama, kode, gedung, atau PJ..."
                            className={`${SARPRAS_INPUT_CLASS} h-[36px] pl-9 pr-8`}
                        />
                        {search && (
                            <button
                                type="button"
                                onClick={() => setSearch('')}
                                aria-label="Hapus pencarian"
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 dark:hover:text-white"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            onClick={() => setKondisiFilter('')}
                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[10.5px] font-bold transition ${
                                kondisiFilter === ''
                                    ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                            }`}
                        >
                            Semua
                            <span className="sikas-num rounded-full bg-white/20 px-1.5 py-0.5 text-[9.5px] leading-none dark:bg-black/15">
                                {ruangans.length}
                            </span>
                        </button>
                        {Object.entries(meta.kondisi_ruangan).map(([k, lbl]) => {
                            const active = kondisiFilter === k;
                            const cnt = kondisiCounts[k] ?? 0;
                            return (
                                <button
                                    key={k}
                                    type="button"
                                    onClick={() => setKondisiFilter(active ? '' : k)}
                                    className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[10.5px] font-bold transition ${
                                        active
                                            ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    {lbl}
                                    <span
                                        className={`sikas-num rounded-full px-1.5 py-0.5 text-[9.5px] leading-none ${
                                            active
                                                ? 'bg-white/20 dark:bg-black/15'
                                                : 'bg-white/80 text-slate-500 dark:bg-white/10 dark:text-slate-300'
                                        }`}
                                    >
                                        {cnt}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </Surface>

            {/* Room Bento Cards */}
            {filteredRuangans.length === 0 ? (
                <Surface>
                    <EmptyState
                        icon={<Building2 className="h-6 w-6" />}
                        title={ruangans.length === 0 ? 'Belum Ada Data Ruangan' : 'Ruangan Tidak Ditemukan'}
                        description={
                            ruangans.length === 0
                                ? 'Tambahkan ruangan secara manual atau impor otomatis dari Excel Profil Sekolah Dapodik.'
                                : 'Coba ubah kata kunci pencarian atau filter kondisi ruangan.'
                        }
                        action={
                            canWrite && ruangans.length === 0 ? (
                                <div className="flex flex-wrap justify-center gap-2">
                                    <SecondaryButton type="button" onClick={() => { setDapodikPreview(null); setShowDapodik(true); }}>
                                        <UploadCloud className="h-3.5 w-3.5 text-emerald-600" />
                                        Impor Dapodik
                                    </SecondaryButton>
                                    <PrimaryButton type="button" onClick={openCreate}>
                                        <Plus className="h-3.5 w-3.5" />
                                        Tambah Ruangan
                                    </PrimaryButton>
                                </div>
                            ) : undefined
                        }
                    />
                </Surface>
            ) : (
                <div className="space-y-4">
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {paginatedRuangans.map((r) => {
                        const pjName = r.penanggung_jawab_nama || r.penanggung_jawab_ptk?.nama || '';
                        return (
                            <article
                                key={r.id}
                                className="sikas-card sikas-card-hover group relative flex flex-col justify-between overflow-hidden p-4"
                            >
                                <div
                                    aria-hidden
                                    className={`pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full blur-2xl transition-transform duration-500 group-hover:scale-125 ${
                                        KONDISI_GLOW[r.kondisi_ruangan] ?? KONDISI_GLOW.baik
                                    }`}
                                />

                                <div className="relative">
                                    <div className="flex items-start justify-between gap-2.5">
                                        <div className="flex min-w-0 items-start gap-2.5">
                                            <IconTile tone={KONDISI_ICON_TONE[r.kondisi_ruangan] ?? 'sky'} size="sm">
                                                <Building2 />
                                            </IconTile>
                                            <div className="min-w-0">
                                                <span className="inline-flex rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-extrabold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                    {r.kode_ruangan}
                                                </span>
                                                <h4 className="mt-1 truncate text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                                    {r.nama_ruangan}
                                                </h4>
                                                <p className="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                    {meta.jenis_ruangan[r.jenis_ruangan] ?? r.jenis_ruangan}
                                                    {r.gedung ? ` • ${r.gedung}` : ''}
                                                    {r.lantai ? ` Lt. ${r.lantai}` : ''}
                                                    {r.luas_m2 ? ` • ${r.luas_m2} m²` : ''}
                                                </p>
                                            </div>
                                        </div>
                                        <StatusBadge tone={KONDISI_TONE[r.kondisi_ruangan] ?? 'neutral'} dot>
                                            {meta.kondisi_ruangan[r.kondisi_ruangan] ?? r.kondisi_ruangan}
                                        </StatusBadge>
                                    </div>

                                    <div className="mt-3.5 grid grid-cols-2 gap-2">
                                        <div className="rounded-2xl border border-slate-100 bg-slate-50/80 px-3 py-2 dark:border-white/5 dark:bg-white/[0.03]">
                                            <div className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">
                                                Jumlah Barang
                                            </div>
                                            <div className="sikas-num mt-0.5 text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                {Number(r.total_unit ?? 0).toLocaleString('id-ID')}{' '}
                                                <span className="text-[10px] font-semibold text-slate-500">
                                                    unit
                                                </span>
                                            </div>
                                            <div className="sikas-num text-[9.5px] font-semibold text-slate-400">
                                                {r.jumlah_item ?? 0} baris inventaris
                                            </div>
                                        </div>
                                        <div className="rounded-2xl border border-slate-100 bg-slate-50/80 px-3 py-2 dark:border-white/5 dark:bg-white/[0.03]">
                                            <div className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">
                                                Nilai Aset
                                            </div>
                                            <div className="sikas-num mt-0.5 truncate text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                {formatRupiah(Number(r.total_nilai ?? 0))}
                                            </div>
                                            <div className="text-[9.5px] font-semibold text-slate-400">
                                                Aktif tercatat
                                            </div>
                                        </div>
                                    </div>

                                    <div className="mt-3 flex items-center gap-2">
                                        {pjName ? (
                                            <span className="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-pastel-lavender text-[10px] font-extrabold text-brand-600 dark:bg-brand-500/20 dark:text-brand-300">
                                                {getInitials(pjName)}
                                            </span>
                                        ) : (
                                            <span className="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-white/10">
                                                <UserRound className="h-3 w-3" />
                                            </span>
                                        )}
                                        <span className="truncate text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                            {pjName || 'Penanggung jawab belum ditentukan'}
                                        </span>
                                    </div>
                                </div>

                                <div className="relative mt-3.5 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-white/10">
                                    <div className="flex flex-wrap gap-1.5">
                                        <a
                                            href={route('sarpras.export.kir', { ruangan: r.id, format: 'pdf' })}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-xl bg-pastel-sky px-2.5 py-1.5 text-[10.5px] font-extrabold text-sky transition hover:brightness-95 dark:bg-sky/15"
                                        >
                                            <Printer className="h-3 w-3" /> KIR PDF
                                        </a>
                                        <a
                                            href={route('sarpras.export.kir', { ruangan: r.id, format: 'xlsx' })}
                                            className="inline-flex items-center gap-1 rounded-xl bg-pastel-mint px-2.5 py-1.5 text-[10.5px] font-extrabold text-mint transition hover:brightness-95 dark:bg-mint/15"
                                        >
                                            <FileSpreadsheet className="h-3 w-3" /> Excel
                                        </a>
                                        <a
                                            href={route('sarpras.export.qr-labels', { ruangan_id: r.id })}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 rounded-xl bg-slate-100 px-2.5 py-1.5 text-[10.5px] font-extrabold text-slate-700 transition hover:bg-slate-200 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/15"
                                        >
                                            <QrCode className="h-3 w-3" /> QR
                                        </a>
                                        {onViewRoomAssets && (
                                            <button
                                                type="button"
                                                onClick={() => onViewRoomAssets(r.id)}
                                                className="inline-flex items-center gap-1 rounded-xl bg-pastel-lavender px-2.5 py-1.5 text-[10.5px] font-extrabold text-brand-600 transition hover:brightness-95 dark:bg-brand-500/15 dark:text-brand-300"
                                                title="Lihat aset di ruangan ini"
                                            >
                                                <Package className="h-3 w-3" /> Aset
                                            </button>
                                        )}
                                    </div>
                                    {canWrite && (
                                        <div className="flex gap-1">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(r)}
                                                className="sikas-icon-btn h-7 w-7"
                                                title="Edit ruangan"
                                            >
                                                <Edit3 className="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(r)}
                                                className="sikas-icon-btn h-7 w-7 hover:text-rose-600 dark:hover:text-rose-400"
                                                title="Hapus ruangan"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </article>
                        );
                    })}
                </div>
                <Surface padding="none">
                    <SarprasTablePagination
                        currentPage={safePage}
                        perPage={perPage}
                        total={filteredRuangans.length}
                        onPageChange={setPage}
                        onPerPageChange={setPerPage}
                        perPageOptions={[9, 18, 36]}
                        unitLabel="ruangan"
                        className="border-t-0"
                    />
                </Surface>
                </div>
            )}

            {/* Modal Tambah / Edit Ruangan */}
            <SarprasModalShell
                show={showForm}
                onClose={() => !saving && setShowForm(false)}
                disabledClose={saving}
                size="compact"
                maxWidth="2xl"
                tone="sky"
                asForm
                onSubmit={handleSubmit}
                icon={<Building2 />}
                title={editing ? 'Edit Data Ruangan' : 'Tambah Ruangan Baru'}
                subtitle="Lengkapi identitas, dimensi, dan penanggung jawab untuk cetak KIR resmi."
                badge={
                    editing ? (
                        <span className="rounded-full bg-white/15 px-2 py-0.5 font-mono text-[10px] font-extrabold text-lime-300">
                            {editing.kode_ruangan}
                        </span>
                    ) : undefined
                }
                headerStats={[
                    { label: 'Luas Otomatis', value: liveLuas, accent: 'lime' },
                    {
                        label: 'Kondisi',
                        value: meta.kondisi_ruangan[form.kondisi_ruangan] ?? form.kondisi_ruangan,
                        accent: form.kondisi_ruangan === 'rusak_berat' ? 'rose' : form.kondisi_ruangan === 'baik' ? 'sky' : 'amber',
                    },
                ]}
                footer={
                    <>
                        <span className="text-[11px] font-medium text-slate-400">
                            * Wajib diisi. Kode ruangan dibuat otomatis jika dikosongkan.
                        </span>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={() => setShowForm(false)} disabled={saving}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={saving}>
                                {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {saving ? 'Menyimpan...' : 'Simpan Ruangan'}
                            </PrimaryButton>
                        </div>
                    </>
                }
            >
                <div className="space-y-3.5">
                    <SarprasInlineAlert message={formError} onDismiss={() => setFormError(null)} />
                    <SarprasSectionCard
                        title="Identitas & Dimensi Ruangan"
                        icon={<Building2 />}
                        tone="sky"
                    >
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Kode Ruangan (opsional)</label>
                                <input
                                    type="text"
                                    value={form.kode_ruangan}
                                    onChange={(e) => setForm({ ...form, kode_ruangan: e.target.value })}
                                    placeholder="Otomatis jika kosong"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1 font-mono`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Jenis Ruangan</label>
                                <select
                                    value={form.jenis_ruangan}
                                    onChange={(e) => setForm({ ...form, jenis_ruangan: e.target.value })}
                                    className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                >
                                    {Object.entries(meta.jenis_ruangan).map(([k, v]) => (
                                        <option key={k} value={k}>{v}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Nama Ruangan *</label>
                                <input
                                    type="text"
                                    required
                                    value={form.nama_ruangan}
                                    onChange={(e) => setForm({ ...form, nama_ruangan: e.target.value })}
                                    placeholder="mis. Ruang Kelas VII A"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Gedung (opsional)</label>
                                <input
                                    type="text"
                                    value={form.gedung}
                                    onChange={(e) => setForm({ ...form, gedung: e.target.value })}
                                    placeholder="mis. Gedung A"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Lantai (opsional)</label>
                                <input
                                    type="text"
                                    value={form.lantai}
                                    onChange={(e) => setForm({ ...form, lantai: e.target.value })}
                                    placeholder="mis. 1"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Panjang (m)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={form.panjang_m}
                                    onChange={(e) => setForm({ ...form, panjang_m: e.target.value })}
                                    placeholder="0"
                                    className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Lebar (m)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={form.lebar_m}
                                    onChange={(e) => setForm({ ...form, lebar_m: e.target.value })}
                                    placeholder="0"
                                    className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`}
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Kondisi Fisik Ruangan</label>
                                <select
                                    value={form.kondisi_ruangan}
                                    onChange={(e) => setForm({ ...form, kondisi_ruangan: e.target.value })}
                                    className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                >
                                    {Object.entries(meta.kondisi_ruangan).map(([k, v]) => (
                                        <option key={k} value={k}>{v}</option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    </SarprasSectionCard>

                    <SarprasSectionCard
                        title="Penanggung Jawab & Keterangan"
                        icon={<UserRound />}
                        tone="violet"
                    >
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Pilih dari Data PTK</label>
                                <select
                                    value={form.penanggung_jawab_ptk_id}
                                    onChange={(e) => {
                                        const selected = ptkOptions.find((p) => String(p.id) === e.target.value);
                                        setForm({
                                            ...form,
                                            penanggung_jawab_ptk_id: e.target.value,
                                            penanggung_jawab_nama: selected?.nama ?? form.penanggung_jawab_nama,
                                        });
                                    }}
                                    className={`${SARPRAS_SELECT_CLASS} mt-1`}
                                >
                                    <option value="">-- Pilih dari Data PTK --</option>
                                    {ptkOptions.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.nama}{p.nuptk ? ` (${p.nuptk})` : ''}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>Nama PJ (Manual/Override)</label>
                                <input
                                    type="text"
                                    value={form.penanggung_jawab_nama}
                                    onChange={(e) => setForm({ ...form, penanggung_jawab_nama: e.target.value })}
                                    placeholder="Nama penanggung jawab"
                                    className={`${SARPRAS_INPUT_CLASS} mt-1`}
                                />
                            </div>
                            <div>
                                <label className={SARPRAS_LABEL_CLASS}>NIP PJ (opsional)</label>
                                <input
                                    type="text"
                                    value={form.penanggung_jawab_nip}
                                    onChange={(e) => setForm({ ...form, penanggung_jawab_nip: e.target.value })}
                                    placeholder="NIP untuk tanda tangan KIR"
                                    className={`${SARPRAS_INPUT_CLASS} sikas-num mt-1`}
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <label className={SARPRAS_LABEL_CLASS}>Keterangan</label>
                                <textarea
                                    rows={2}
                                    value={form.keterangan}
                                    onChange={(e) => setForm({ ...form, keterangan: e.target.value })}
                                    placeholder="Catatan tambahan kondisi atau pemanfaatan ruangan..."
                                    className={`${SARPRAS_TEXTAREA_CLASS} mt-1`}
                                />
                            </div>
                        </div>
                    </SarprasSectionCard>
                </div>
            </SarprasModalShell>

            {/* Modal Impor Excel Profil Dapodik */}
            <SarprasModalShell
                show={showDapodik}
                onClose={() => !dapodikLoading && setShowDapodik(false)}
                disabledClose={dapodikLoading}
                size="workspace"
                maxWidth="4xl"
                tone="mint"
                icon={<UploadCloud />}
                title="Impor Ruangan & Sarana dari Excel Profil Dapodik"
                subtitle="Sinkronisasi idempoten — impor ulang akan memperbarui data yang sama tanpa menggandakan baris."
                headerStats={
                    dapodikPreview
                        ? [
                              { label: 'Ruangan Baru', value: dapodikPreview.summary.ruangan_create, accent: 'sky' },
                              { label: 'Sarana Baru', value: dapodikPreview.summary.barang_create, accent: 'lime' },
                              { label: 'Update', value: dapodikPreview.summary.ruangan_update + dapodikPreview.summary.barang_update, accent: 'amber' },
                          ]
                        : undefined
                }
                footer={
                    dapodikPreview ? (
                        <>
                            <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                {dapodikPreview.sekolah_nama ? `${dapodikPreview.sekolah_nama} • ` : ''}
                                {dapodikPreview.downloaded_at ? `Unduhan: ${dapodikPreview.downloaded_at}` : 'Siap disimpan ke Sarpras'}
                            </span>
                            <div className="flex items-center gap-2">
                                <SecondaryButton type="button" onClick={() => setDapodikPreview(null)} disabled={dapodikLoading}>
                                    Ganti File
                                </SecondaryButton>
                                <PrimaryButton type="button" onClick={handleCommitDapodik} disabled={dapodikLoading}>
                                    {dapodikLoading && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                    {dapodikLoading ? 'Menyimpan...' : 'Simpan Hasil Impor'}
                                </PrimaryButton>
                            </div>
                        </>
                    ) : (
                        <>
                            <span className="text-[11px] font-medium text-slate-400">
                                Mendukung format Excel (.xlsx / .xls) hasil unduhan Profil Sekolah Dapodik.
                            </span>
                            <SecondaryButton type="button" onClick={() => setShowDapodik(false)}>
                                Tutup
                            </SecondaryButton>
                        </>
                    )
                }
            >
                <SarprasInlineAlert
                    message={dapodikError}
                    onDismiss={() => setDapodikError(null)}
                    className="mb-3.5"
                />
                {!dapodikPreview ? (
                    <label
                        onDragOver={(e) => { e.preventDefault(); setIsDragging(true); }}
                        onDragLeave={() => setIsDragging(false)}
                        onDrop={handleDapodikDrop}
                        className={`flex cursor-pointer flex-col items-center justify-center rounded-[24px] border-2 border-dashed p-12 text-center transition-all duration-200 ${
                            isDragging
                                ? 'border-lime-400 bg-lime-50/70 dark:bg-lime-400/10'
                                : 'border-emerald-300 bg-pastel-mint/35 hover:border-emerald-400 hover:bg-pastel-mint/55 dark:border-mint/30 dark:bg-mint/5'
                        }`}
                    >
                        <IconTile tone="mint" size="lg" className="mb-3 h-14 w-14">
                            {dapodikLoading ? <Loader2 className="animate-spin" /> : <UploadCloud />}
                        </IconTile>
                        <span className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                            {dapodikLoading ? 'Membaca file Excel Dapodik...' : 'Tarik & lepas file Excel di sini, atau klik untuk memilih'}
                        </span>
                        <span className="mt-1 max-w-md text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                            Sistem otomatis membaca sheet Prasarana, Sarana, dan Blockgrant serta mendeteksi baris baru vs pembaruan.
                        </span>
                        <input type="file" accept=".xlsx,.xls" onChange={handleDapodikFile} className="hidden" disabled={dapodikLoading} />
                    </label>
                ) : (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div className="rounded-2xl border border-sky/20 bg-pastel-sky/60 p-3 text-center dark:bg-sky/10">
                                <div className="sikas-num text-[20px] font-black text-sky">{dapodikPreview.summary.ruangan_create}</div>
                                <div className="text-[10.5px] font-bold text-slate-600 dark:text-slate-300">Ruangan Baru</div>
                            </div>
                            <div className="rounded-2xl border border-slate-200 bg-white p-3 text-center dark:border-white/10 dark:bg-white/5">
                                <div className="sikas-num text-[20px] font-black text-slate-700 dark:text-slate-200">{dapodikPreview.summary.ruangan_update}</div>
                                <div className="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">Ruangan Update</div>
                            </div>
                            <div className="rounded-2xl border border-mint/25 bg-pastel-mint/60 p-3 text-center dark:bg-mint/10">
                                <div className="sikas-num text-[20px] font-black text-mint">{dapodikPreview.summary.barang_create}</div>
                                <div className="text-[10.5px] font-bold text-slate-600 dark:text-slate-300">Sarana Baru</div>
                            </div>
                            <div className="rounded-2xl border border-amber-300/40 bg-pastel-amber/60 p-3 text-center dark:bg-amber-400/10">
                                <div className="sikas-num text-[20px] font-black text-amber-600 dark:text-amber-300">{dapodikPreview.summary.barang_update}</div>
                                <div className="text-[10.5px] font-bold text-slate-600 dark:text-slate-300">Sarana Update</div>
                            </div>
                        </div>

                        <PillTabs
                            variant="segmented"
                            value={dapodikTab}
                            onChange={(k) => {
                                setDapodikTab(k as 'ruangans' | 'barangs');
                                setDapodikPage(1);
                            }}
                            items={[
                                { key: 'ruangans', label: 'Prasarana / Ruangan', badge: <span className="sikas-num text-[10px] opacity-80">({dapodikPreview.ruangans.length})</span> },
                                { key: 'barangs', label: 'Sarana / Barang', badge: <span className="sikas-num text-[10px] opacity-80">({dapodikPreview.barangs.length})</span> },
                            ]}
                        />

                        {dapodikTab === 'ruangans' ? (
                            <div className="bento-table-wrapper max-h-72 overflow-y-auto sikas-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Prasarana / Ruangan</th>
                                            <th className="text-center">Ukuran (m)</th>
                                            <th className="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {paginatedDapodikRuangans.map((r) => (
                                            <tr key={r.signature}>
                                                <td className="font-bold text-slate-900 dark:text-white">{r.nama_ruangan}</td>
                                                <td className="sikas-num text-center">{r.panjang_m && r.lebar_m ? `${r.panjang_m} × ${r.lebar_m}` : '—'}</td>
                                                <td className="text-center">
                                                    <StatusBadge tone={r.action === 'create' ? 'info' : 'neutral'} dot={false}>
                                                        {r.action === 'create' ? 'BARU' : 'UPDATE'}
                                                    </StatusBadge>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <div className="bento-table-wrapper max-h-72 overflow-y-auto sikas-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Jenis Sarana</th>
                                            <th>Letak</th>
                                            <th className="text-center">Jml (B / RB)</th>
                                            <th className="text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {paginatedDapodikBarangs.map((b) => (
                                            <tr key={b.signature}>
                                                <td className="font-bold text-slate-900 dark:text-white">{b.nama_barang}</td>
                                                <td className="text-slate-600 dark:text-slate-300">{b.letak || '—'}</td>
                                                <td className="sikas-num text-center">
                                                    {b.jumlah_total} ({b.jumlah_baik} / {b.jumlah_rusak_berat})
                                                </td>
                                                <td className="text-center">
                                                    <StatusBadge tone={b.action === 'create' ? 'success' : 'warning'} dot={false}>
                                                        {b.action === 'create' ? 'BARU' : 'UPDATE'}
                                                    </StatusBadge>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <SarprasTablePagination
                            currentPage={safeDapodikPage}
                            perPage={dapodikPerPage}
                            total={dapodikTotal}
                            onPageChange={setDapodikPage}
                            onPerPageChange={(n) => {
                                setDapodikPerPage(n);
                                setDapodikPage(1);
                            }}
                            perPageOptions={[10, 15, 30, 50]}
                            unitLabel={dapodikTab === 'ruangans' ? 'ruangan' : 'sarana'}
                            className="rounded-2xl border border-slate-200/80 dark:border-white/10"
                        />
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
                title={deleteTarget ? `Hapus ${deleteTarget.nama_ruangan}?` : 'Hapus Ruangan?'}
                description="Ruangan hanya dapat dihapus jika tidak lagi memiliki barang inventaris aktif di dalamnya."
                confirmLabel="Ya, Hapus Ruangan"
            />
        </div>
    );
}
