import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import axios from 'axios';
import ModalFormBap, { BapEditData } from './ModalFormBap';
import ModalNomorNotaBast, { type BastNotaModalData } from '../Bast/ModalNomorNotaBast';
import ModalPreview from './ModalPreview';
import ModalPrintSettings from './ModalPrintSettings';
import ModalConfirmDelete from './ModalConfirmDelete';
import { CalendarDays, Camera, Edit, Eye, FileCheck2, Files, FileText, Receipt, Trash2 } from 'lucide-react';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import DataTable from '@/Components/ui/DataTable';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StatusBadge from '@/Components/ui/StatusBadge';
import IconTile from '@/Components/ui/IconTile';
import EmptyState from '@/Components/ui/EmptyState';
import MobileBastSpView from '@/Components/Mobile/MobileBastSpView';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SpjTemplateSelector from '@/Components/SpjCustomTemplate/SpjTemplateSelector';
import SpjTemplateModal from '@/Components/SpjCustomTemplate/SpjTemplateModal';
import { resolveCanManageSpjTemplates, useSpjCustomTemplates } from '@/Components/SpjCustomTemplate/types';

const showToast = (message: string, type: 'success' | 'error' = 'success') => {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
};

function getBapNotaMeta(bap: any): { notaCount: number; hasNota: boolean } {
    const notaCount = Array.isArray(bap?.nomor_nota_list)
        ? bap.nomor_nota_list.filter((n: unknown) => {
              const trimmed = n != null ? String(n).trim() : '';
              return trimmed !== '' && trimmed !== '-';
          }).length
        : 0;
    const hasBku = Array.isArray(bap?.bku_items) && bap.bku_items.length > 0;
    const hasDisplay = Boolean(bap?.nomor_nota_display && bap.nomor_nota_display !== '-');
    return { notaCount, hasNota: notaCount > 0 || hasBku || hasDisplay };
}

const SELECT_CLASS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export default function BapIndex() {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('bap');
    const pageProps = usePage<any>().props;
    const routePrefix = pageProps.routePrefix || '';
    const canManageTemplates = resolveCanManageSpjTemplates(pageProps, 'bap');
    const {
        templates: customTemplates,
        variableCatalog,
        libreOfficeAvailable,
        selectedFormat,
        setSelectedFormat,
        activeCustomTemplateId,
        activeCustomTemplate,
        fetchTemplates: fetchCustomTemplates,
    } = useSpjCustomTemplates('bap');
    const [showTemplateModal, setShowTemplateModal] = useState(false);

    let activeTab = 'BOSP Reguler';
    if (routePrefix === 'silpa-') activeTab = 'SiLPA BOSP Reguler';
    else if (routePrefix === 'kinerja-') activeTab = 'BOSP Kinerja';
    else if (routePrefix === 'kinerja-silpa-') activeTab = 'SiLPA BOSP Kinerja';
    else if (routePrefix === 'bosda-') activeTab = 'BOS Daerah';

    const [baps, setBaps] = useState<any[]>([]);
    const [loading, setLoading] = useState(true);
    const [stats, setStats] = useState({ total: 0 });
    const [years, setYears] = useState<{ tahun_anggaran: string; id: number }[]>([]);
    const [selectedYear, setSelectedYear] = useState('');
    const [search, setSearch] = useState('');

    const [showModal, setShowModal] = useState(false);
    const [showPreviewModal, setShowPreviewModal] = useState(false);
    const [showPrintModal, setShowPrintModal] = useState(false);
    const [showDeleteModal, setShowDeleteModal] = useState(false);
    const [deleteId, setDeleteId] = useState<number | null>(null);
    const [editData, setEditData] = useState<BapEditData | null>(null);
    const [notaModalBap, setNotaModalBap] = useState<BastNotaModalData | null>(null);
    const [previewData, setPreviewData] = useState<{ title: string; url: string; docxUrl?: string | null } | null>(null);

    useEffect(() => {
        fetchYears();
    }, []);

    useEffect(() => {
        const t = setTimeout(() => {
            fetchData();
        }, 400);
        return () => clearTimeout(t);
    }, [search, selectedYear]);

    const fetchYears = async () => {
        try {
            const { data } = await axios.get(vroute('api.bap.tahun'));
            if (data.success) setYears(data.data);
        } catch {
            // noop
        }
    };

    const fetchData = async () => {
        setLoading(true);
        try {
            const { data } = await axios.get(vroute('api.bap.search'), {
                params: { search, tahun: selectedYear },
            });
            if (data.success) {
                setBaps(data.data);
                setStats({ total: data.total });
            }
        } catch {
            showToast('Gagal memuat data BAP', 'error');
        } finally {
            setLoading(false);
        }
    };

    const confirmDelete = (id: number) => {
        if (!canWrite) return;
        setDeleteId(id);
        setShowDeleteModal(true);
    };

    const handleDelete = async () => {
        if (!canWrite || !deleteId) return;
        try {
            const { data } = await axios.delete(vroute('bap.destroy', { id: deleteId }));
            if (data.success) {
                showToast(data.message, 'success');
                fetchData();
            }
        } catch {
            showToast('Gagal menghapus BAP', 'error');
        }
    };

    const handleOpenPreview = (bap: any) => {
        if (activeCustomTemplateId !== null) {
            if (!libreOfficeAvailable) {
                showToast('Preview PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            setPreviewData({
                title: `${bap.uraian} (${activeCustomTemplate?.nama ?? 'Template Kustom'})`,
                url: vroute('bap.custom.preview', { id: bap.id, template: activeCustomTemplateId }),
                docxUrl: vroute('bap.custom.docx', { id: bap.id, template: activeCustomTemplateId }),
            });
            setShowPreviewModal(true);
            return;
        }
        setPreviewData({ title: bap.uraian, url: bap.preview_url, docxUrl: null });
        setShowPreviewModal(true);
    };

    const handleOpenPrint = (bap: any) => {
        if (activeCustomTemplateId !== null) {
            if (!libreOfficeAvailable) {
                showToast('Unduh PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            window.open(
                vroute('bap.custom.pdf', { id: bap.id, template: activeCustomTemplateId }),
                '_blank',
                'noopener,noreferrer',
            );
            return;
        }
        setEditData(bap);
        setShowPrintModal(true);
    };

    return (
        <AuthenticatedLayout>
            <Head title="BAP (Berita Acara Pembayaran)" />

            {/* Tampilan Android Neo-Bento (< md) */}
            <MobileBastSpView
                docType="bap"
                items={baps}
                loading={loading}
                totalCount={stats.total}
                years={years}
                selectedYear={selectedYear}
                onYearChange={setSelectedYear}
                search={search}
                onSearchChange={setSearch}
                customTemplatesCount={customTemplates.length}
                activeTemplateName={activeCustomTemplate?.nama ?? null}
                templateSelectorSlot={
                    customTemplates.length > 0 || canManageTemplates ? (
                        <SpjTemplateSelector
                            docType="bap"
                            templates={customTemplates}
                            selectedFormat={selectedFormat}
                            onChangeFormat={setSelectedFormat}
                            onOpenModal={() => setShowTemplateModal(true)}
                            canManage={canManageTemplates}
                            libreOfficeAvailable={libreOfficeAvailable}
                        />
                    ) : undefined
                }
                onOpenCreate={() => {
                    if (!canWrite) return;
                    setEditData(null);
                    setShowModal(true);
                }}
                onOpenTemplates={() => {
                    if (canManageTemplates) setShowTemplateModal(true);
                }}
                onPreview={handleOpenPreview}
                onPrint={handleOpenPrint}
                onDownloadDocx={(bap) => {
                    if (activeCustomTemplateId === null) return;
                    window.open(
                        vroute('bap.custom.docx', { id: bap.id, template: activeCustomTemplateId }),
                        '_blank',
                        'noopener,noreferrer',
                    );
                }}
                onEdit={(bap) => {
                    if (!canWrite) return;
                    setEditData(bap);
                    setShowModal(true);
                }}
                onDelete={confirmDelete}
                canWrite={canWrite}
            />

            {/* Tampilan Desktop Neo-Bento (>= md) */}
            <div className="hidden space-y-4 md:block">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Dokumen SPJ' },
                        { label: 'BAP' },
                    ]}
                    title="Berita Acara Pembayaran (BAP)"
                    badge={<StatusBadge tone="danger">SPJ</StatusBadge>}
                    subtitle="Buat Berita Acara Pembayaran, unggah foto dokumentasi pembayaran, dan ekspor PDF/Word."
                />

                {/* Kartu Ringkasan */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4" style={{ animationDelay: '60ms' }}>
                        <div className="flex items-center justify-between gap-2">
                            <IconTile tone="rose" size="md" className="transition-transform duration-300 group-hover:scale-110">
                                <FileCheck2 />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total BAP
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {stats.total}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Dokumen BAP terdaftar
                        </p>
                    </div>

                    <div className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4" style={{ animationDelay: '110ms' }}>
                        <div className="flex items-center justify-between gap-2">
                            <IconTile tone="lime" size="md" className="transition-transform duration-300 group-hover:scale-110">
                                <Files />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Ditampilkan
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {baps.length}
                            <span className="ml-1.5 text-[10.5px] font-bold text-slate-400 dark:text-slate-500">baris</span>
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Sesuai pencarian &amp; tahun aktif
                        </p>
                    </div>

                    <div className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4" style={{ animationDelay: '160ms' }}>
                        <div className="flex items-center justify-between gap-2">
                            <IconTile tone="sky" size="md" className="transition-transform duration-300 group-hover:scale-110">
                                <CalendarDays />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Tahun Anggaran
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {years.length}
                            <span className="ml-1.5 text-[10.5px] font-bold text-slate-400 dark:text-slate-500">tahun</span>
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Pilihan tahun tersedia
                        </p>
                    </div>
                </div>

                {/* Tab varian BOSP */}
                <div className="animate-rise" style={{ animationDelay: '200ms' }}>
                    <Surface padding="sm">
                        <div role="tablist" aria-label="Varian BOSP BAP" className="flex items-center gap-1 overflow-x-auto p-0.5">
                            {['BOSP Reguler', 'BOSP Kinerja', 'SiLPA BOSP Reguler', 'SiLPA BOSP Kinerja', 'BOS Daerah'].map((tab) => (
                                <button
                                    key={tab}
                                    type="button"
                                    role="tab"
                                    aria-selected={activeTab === tab}
                                    onClick={() => {
                                        if (activeTab === tab) return;
                                        if (tab === 'BOSP Reguler') router.visit(route('bap.index'));
                                        if (tab === 'BOSP Kinerja') router.visit(route('kinerja-bap.index'));
                                        if (tab === 'SiLPA BOSP Reguler') router.visit(route('silpa-bap.index'));
                                        if (tab === 'SiLPA BOSP Kinerja') router.visit(route('kinerja-silpa-bap.index'));
                                        if (tab === 'BOS Daerah') router.visit(route('bosda-bap.index'));
                                    }}
                                    className={`flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11px] font-bold transition-all duration-200 ${
                                        activeTab === tab
                                            ? 'bg-slate-900 text-white shadow-pill dark:bg-white dark:text-slate-900'
                                            : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white'
                                    }`}
                                >
                                    {activeTab === tab && <span className="h-1.5 w-1.5 rounded-full bg-lime-300" />}
                                    {tab}
                                </button>
                            ))}
                        </div>
                    </Surface>
                </div>

                {/* Toolbar filter & aksi */}
                <div className="animate-rise" style={{ animationDelay: '240ms' }}>
                    <Surface padding="sm">
                        <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                            <div className="flex flex-1 flex-col gap-3 sm:flex-row">
                                <div className="w-full sm:w-52">
                                    <InputLabel>Tahun Anggaran</InputLabel>
                                    <select
                                        className={SELECT_CLASS}
                                        value={selectedYear}
                                        onChange={(e) => setSelectedYear(e.target.value)}
                                    >
                                        <option value="">Semua Tahun</option>
                                        {years.map((y) => (
                                            <option key={y.id} value={y.id}>
                                                {y.tahun_anggaran}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="min-w-0 flex-1">
                                    <InputLabel>Pencarian</InputLabel>
                                    <TextInput
                                        type="text"
                                        placeholder="Cari No. Nota, Nomor BAP, uraian pekerjaan, penyedia..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                    />
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                <SpjTemplateSelector
                                    docType="bap"
                                    templates={customTemplates}
                                    selectedFormat={selectedFormat}
                                    onChangeFormat={setSelectedFormat}
                                    onOpenModal={() => setShowTemplateModal(true)}
                                    canManage={canManageTemplates}
                                    libreOfficeAvailable={libreOfficeAvailable}
                                />
                                {canWrite && (
                                    <PrimaryButton
                                        onClick={() => {
                                            setEditData(null);
                                            setShowModal(true);
                                        }}
                                    >
                                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2.5} d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                        </svg>
                                        Buat BAP Baru
                                    </PrimaryButton>
                                )}
                            </div>
                        </div>
                    </Surface>
                </div>

                {/* Tabel Daftar BAP */}
                <DataTable
                    className="animate-rise"
                    title="Daftar Berita Acara Pembayaran (BAP)"
                    subtitle="BAP beserta lampiran foto dokumentasi pembayaran per transaksi BKU."
                    icon={
                        <IconTile tone="rose" size="md">
                            <FileCheck2 />
                        </IconTile>
                    }
                    actions={
                        <StatusBadge tone="neutral" dot={false}>
                            {activeTab}
                        </StatusBadge>
                    }
                    mobileCards={
                        loading ? (
                            <MobileCardSkeleton count={4} />
                        ) : baps.length > 0 ? (
                            <MobileCardList>
                                {baps.map((bap, idx) => {
                                    const { notaCount, hasNota } = getBapNotaMeta(bap);
                                    return (
                                    <MobileListItem
                                        key={bap.id}
                                        index={idx}
                                        tone="rose"
                                        icon={<FileCheck2 className="h-5 w-5" />}
                                        title={bap.uraian}
                                        subtitle={`No. BAP: ${bap.nomor_bap || '-'} • ${bap.foto_count || 0} Foto`}
                                        meta={bap.tanggal}
                                        badge={
                                            hasNota || (bap.bku_count ?? 0) > 1 ? (
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {hasNota && (
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                setNotaModalBap(bap);
                                                            }}
                                                            className="inline-flex items-center gap-1 rounded-full border border-brand-200/80 bg-brand-50/80 px-2 py-0.5 text-[10px] font-extrabold text-brand-700 transition hover:bg-brand-100 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200"
                                                            title="Lihat daftar nomor nota"
                                                        >
                                                            <Receipt className="h-3 w-3" />
                                                            <span>{notaCount > 0 ? `${notaCount} Nota` : 'Nota'}</span>
                                                        </button>
                                                    )}
                                                    {bap.bku_count > 1 && (
                                                        <StatusBadge tone="violet" dot={false}>
                                                            {bap.bku_count} BKU
                                                        </StatusBadge>
                                                    )}
                                                </div>
                                            ) : undefined
                                        }
                                        footer={
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPreview(bap)}
                                                    className="inline-flex min-h-[36px] flex-1 items-center justify-center gap-1 rounded-xl bg-emerald-50 px-2.5 py-1.5 text-[11px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                                                >
                                                    <Eye size={14} /> Preview
                                                </button>
                                                {canWrite && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setEditData(bap);
                                                                setShowModal(true);
                                                            }}
                                                            className="inline-flex min-h-[36px] items-center justify-center gap-1 rounded-xl bg-amber-50 px-2.5 py-1.5 text-[11px] font-extrabold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                                                        >
                                                            <Edit size={14} /> Edit
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => confirmDelete(bap.id)}
                                                            className="inline-flex min-h-[36px] items-center justify-center rounded-xl bg-rose-50 px-2.5 py-1.5 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300"
                                                            aria-label="Hapus BAP"
                                                        >
                                                            <Trash2 size={14} />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        }
                                    />
                                    );
                                })}
                            </MobileCardList>
                        ) : (
                            <EmptyState title="Belum ada data BAP" />
                        )
                    }
                >
                    <table className="min-w-full">
                        <thead>
                            <tr>
                                <th className="text-left">No</th>
                                <th className="text-left">No. BAP &amp; Tanggal</th>
                                <th className="text-left">No. Nota</th>
                                <th className="text-left">Pekerjaan &amp; Pihak Kedua</th>
                                <th className="text-right">Nominal</th>
                                <th className="text-center">Dokumentasi</th>
                                <th className="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td colSpan={7} className="px-6 py-8 text-center !text-[11.5px] font-semibold text-slate-400 dark:text-slate-500">
                                        Memuat data...
                                    </td>
                                </tr>
                            ) : baps.length > 0 ? (
                                baps.map((bap) => {
                                    const { notaCount, hasNota } = getBapNotaMeta(bap);
                                    return (
                                    <tr key={bap.id}>
                                        <td className="text-sikas-num">{bap.number}</td>
                                        <td className="whitespace-nowrap">
                                            <div className="font-mono text-[12px] font-bold text-slate-900 dark:text-white">
                                                {bap.nomor_bap || '-'}
                                            </div>
                                            <div className="text-[10.5px] text-slate-400 dark:text-slate-500">
                                                {bap.tanggal}
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap">
                                            {!hasNota ? (
                                                <span className="text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                                                    -
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => setNotaModalBap(bap)}
                                                    title={bap.nomor_nota_display || 'Lihat daftar nomor nota'}
                                                    className="inline-flex items-center gap-1.5 rounded-full border border-brand-200/80 bg-brand-50/75 px-2.5 py-1 text-[11px] font-extrabold text-brand-700 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:bg-brand-100/80 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200 dark:hover:bg-brand-500/25"
                                                >
                                                    <Receipt className="h-3 w-3 shrink-0" />
                                                    <span>{notaCount > 0 ? `${notaCount} Nota` : 'Lihat Nota'}</span>
                                                </button>
                                            )}
                                        </td>
                                        <td className="max-w-xs">
                                            <div className="flex items-center gap-2">
                                                <span className="truncate font-semibold text-slate-800 dark:text-slate-200" title={bap.uraian}>
                                                    {bap.uraian}
                                                </span>
                                                {bap.bku_count > 1 && (
                                                    <StatusBadge tone="violet" dot={false}>
                                                        {bap.bku_count} BKU
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <div className="truncate text-[10.5px] text-slate-400 dark:text-slate-500">
                                                {bap.pihak_kedua_instansi || bap.pihak_kedua_nama || '-'}
                                            </div>
                                        </td>
                                        <td className="text-sikas-num whitespace-nowrap text-right font-bold text-slate-900 dark:text-white">
                                            Rp {Number(bap.nominal || 0).toLocaleString('id-ID')}
                                        </td>
                                        <td className="text-center">
                                            <StatusBadge tone={bap.foto_count > 0 ? 'success' : 'neutral'} dot={false}>
                                                <Camera className="mr-1 h-3 w-3" />
                                                {bap.foto_count || 0} Foto
                                            </StatusBadge>
                                        </td>
                                        <td>
                                            <div className="flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPreview(bap)}
                                                    className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-brand-500/10 hover:text-brand-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-brand-300"
                                                    title={activeCustomTemplate ? `Preview PDF (${activeCustomTemplate.nama})` : 'Preview PDF'}
                                                >
                                                    <Eye size={18} />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPrint(bap)}
                                                    className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-mint/10 hover:text-mint dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-mint"
                                                    title={activeCustomTemplate ? `Unduh PDF (${activeCustomTemplate.nama})` : 'Cetak / Unduh PDF'}
                                                >
                                                    <FileText size={18} />
                                                </button>
                                                {activeCustomTemplateId !== null && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            window.open(
                                                                vroute('bap.custom.docx', { id: bap.id, template: activeCustomTemplateId }),
                                                                '_blank',
                                                                'noopener,noreferrer',
                                                            );
                                                        }}
                                                        className="inline-flex h-8 items-center justify-center rounded-xl border border-brand-200/80 bg-brand-50/70 px-2 text-[10px] font-extrabold text-brand-700 transition hover:bg-brand-100 dark:border-brand-400/25 dark:bg-brand-500/10 dark:text-brand-300"
                                                        title={`Unduh Word (.docx) — ${activeCustomTemplate?.nama ?? 'Template Kustom'}`}
                                                    >
                                                        DOCX
                                                    </button>
                                                )}
                                                {canWrite && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setEditData(bap);
                                                                setShowModal(true);
                                                            }}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-amber-400/10 hover:text-amber-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-amber-300"
                                                            title="Edit BAP"
                                                        >
                                                            <Edit size={18} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => confirmDelete(bap.id)}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-rose-300"
                                                            title="Hapus BAP"
                                                        >
                                                            <Trash2 size={18} />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                    );
                                })
                            ) : (
                                <tr>
                                    <td colSpan={7} className="px-6 py-4">
                                        <EmptyState
                                            title="Belum ada data Berita Acara Pembayaran (BAP)"
                                            description="Klik tombol Buat BAP Baru untuk membuat BAP dari transaksi BKU dan mengunggah foto dokumentasi."
                                            icon={<FileCheck2 className="h-6 w-6" />}
                                        />
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </DataTable>
            </div>

            {canWrite && (
                <ModalFormBap
                    show={showModal}
                    onClose={() => setShowModal(false)}
                    onSuccess={fetchData}
                    tahun={selectedYear}
                    years={years}
                    editData={editData}
                    customTemplates={customTemplates}
                    activeCustomTemplate={activeCustomTemplate}
                />
            )}

            <ModalNomorNotaBast
                show={Boolean(notaModalBap)}
                onClose={() => setNotaModalBap(null)}
                bast={notaModalBap}
                docNumberLabel="No. BAP"
            />

            <ModalPreview
                show={showPreviewModal}
                onClose={() => setShowPreviewModal(false)}
                title={previewData?.title || 'Preview BAP'}
                url={previewData?.url || ''}
                docxUrl={previewData?.docxUrl}
            />

            <ModalPrintSettings
                show={showPrintModal}
                onClose={() => setShowPrintModal(false)}
                pdfUrl={(editData as any)?.pdf_url || ''}
            />

            {canWrite && (
                <ModalConfirmDelete
                    show={showDeleteModal}
                    onClose={() => setShowDeleteModal(false)}
                    onConfirm={handleDelete}
                    title="Hapus Berita Acara Pembayaran"
                />
            )}

            <SpjTemplateModal
                show={showTemplateModal}
                onClose={() => setShowTemplateModal(false)}
                docType="bap"
                templates={customTemplates}
                variableCatalog={variableCatalog}
                libreOfficeAvailable={libreOfficeAvailable}
                canManage={canManageTemplates}
                onTemplatesChanged={fetchCustomTemplates}
            />
        </AuthenticatedLayout>
    );
}
