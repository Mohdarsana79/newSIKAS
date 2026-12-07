import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import axios from 'axios';
import ModalFormSpk, { SpkEditData } from './ModalFormSpk';
import ModalPreview from './ModalPreview';
import ModalPrintSettings from './ModalPrintSettings';
import ModalConfirmDelete from './ModalConfirmDelete';
import { CalendarDays, ClipboardList, Edit, Eye, Files, FileText, Trash2 } from 'lucide-react';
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

const SELECT_CLASS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export default function SpkIndex() {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('spk');
    const pageProps = usePage<any>().props;
    const routePrefix = pageProps.routePrefix || '';
    const canManageTemplates = resolveCanManageSpjTemplates(pageProps, 'spk');
    const {
        templates: customTemplates,
        variableCatalog,
        libreOfficeAvailable,
        selectedFormat,
        setSelectedFormat,
        activeCustomTemplateId,
        activeCustomTemplate,
        fetchTemplates: fetchCustomTemplates,
    } = useSpjCustomTemplates('spk');
    const [showTemplateModal, setShowTemplateModal] = useState(false);

    let activeTab = 'BOSP Reguler';
    if (routePrefix === 'silpa-') activeTab = 'SiLPA BOSP Reguler';
    else if (routePrefix === 'kinerja-') activeTab = 'BOSP Kinerja';
    else if (routePrefix === 'kinerja-silpa-') activeTab = 'SiLPA BOSP Kinerja';
    else if (routePrefix === 'bosda-') activeTab = 'BOS Daerah';

    const [spks, setSpks] = useState<any[]>([]);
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
    const [editData, setEditData] = useState<SpkEditData | null>(null);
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
            const { data } = await axios.get(vroute('api.spk.tahun'));
            if (data.success) setYears(data.data);
        } catch {
            // noop
        }
    };

    const fetchData = async () => {
        setLoading(true);
        try {
            const { data } = await axios.get(vroute('api.spk.search'), {
                params: { search, tahun: selectedYear },
            });
            if (data.success) {
                setSpks(data.data);
                setStats({ total: data.total });
            }
        } catch {
            showToast('Gagal memuat data SPK', 'error');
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
            const { data } = await axios.delete(vroute('spk.destroy', { id: deleteId }));
            if (data.success) {
                showToast(data.message, 'success');
                fetchData();
            }
        } catch {
            showToast('Gagal menghapus SPK', 'error');
        }
    };

    const handleOpenPreview = (spk: any) => {
        if (activeCustomTemplateId !== null) {
            if (!libreOfficeAvailable) {
                showToast('Preview PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            setPreviewData({
                title: `${spk.uraian} (${activeCustomTemplate?.nama ?? 'Template Kustom'})`,
                url: vroute('spk.custom.preview', { id: spk.id, template: activeCustomTemplateId }),
                docxUrl: vroute('spk.custom.docx', { id: spk.id, template: activeCustomTemplateId }),
            });
            setShowPreviewModal(true);
            return;
        }
        setPreviewData({ title: spk.uraian, url: spk.preview_url, docxUrl: null });
        setShowPreviewModal(true);
    };

    const handleOpenPrint = (spk: any) => {
        if (activeCustomTemplateId !== null) {
            if (!libreOfficeAvailable) {
                showToast('Unduh PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            window.open(
                vroute('spk.custom.pdf', { id: spk.id, template: activeCustomTemplateId }),
                '_blank',
                'noopener,noreferrer',
            );
            return;
        }
        setEditData(spk);
        setShowPrintModal(true);
    };

    return (
        <AuthenticatedLayout>
            <Head title="SPK (Surat Perintah Kerja)" />

            {/* Tampilan Android Neo-Bento (< md) */}
            <MobileBastSpView
                docType="spk"
                items={spks}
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
                            docType="spk"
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
                onDownloadDocx={(spk) => {
                    if (activeCustomTemplateId === null) return;
                    window.open(
                        vroute('spk.custom.docx', { id: spk.id, template: activeCustomTemplateId }),
                        '_blank',
                        'noopener,noreferrer',
                    );
                }}
                onEdit={(spk) => {
                    if (!canWrite) return;
                    setEditData(spk);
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
                        { label: 'SPK' },
                    ]}
                    title="Surat Perintah Kerja (SPK)"
                    badge={<StatusBadge tone="info">SPJ</StatusBadge>}
                    subtitle="Buat Surat Perintah Kerja, kelola rincian pekerjaan beserta spesifikasi, hitung pajak PMK 131/2024, dan ekspor PDF/Word."
                />

                {/* Kartu Ringkasan */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4" style={{ animationDelay: '60ms' }}>
                        <div className="flex items-center justify-between gap-2">
                            <IconTile tone="sky" size="md" className="transition-transform duration-300 group-hover:scale-110">
                                <ClipboardList />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total SPK
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {stats.total}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Dokumen SPK terdaftar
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
                            {spks.length}
                            <span className="ml-1.5 text-[10.5px] font-bold text-slate-400 dark:text-slate-500">baris</span>
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Sesuai pencarian &amp; tahun aktif
                        </p>
                    </div>

                    <div className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4" style={{ animationDelay: '160ms' }}>
                        <div className="flex items-center justify-between gap-2">
                            <IconTile tone="violet" size="md" className="transition-transform duration-300 group-hover:scale-110">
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
                        <div role="tablist" aria-label="Varian BOSP SPK" className="flex items-center gap-1 overflow-x-auto p-0.5">
                            {['BOSP Reguler', 'BOSP Kinerja', 'SiLPA BOSP Reguler', 'SiLPA BOSP Kinerja', 'BOS Daerah'].map((tab) => (
                                <button
                                    key={tab}
                                    type="button"
                                    role="tab"
                                    aria-selected={activeTab === tab}
                                    onClick={() => {
                                        if (activeTab === tab) return;
                                        if (tab === 'BOSP Reguler') router.visit(route('spk.index'));
                                        if (tab === 'BOSP Kinerja') router.visit(route('kinerja-spk.index'));
                                        if (tab === 'SiLPA BOSP Reguler') router.visit(route('silpa-spk.index'));
                                        if (tab === 'SiLPA BOSP Kinerja') router.visit(route('kinerja-silpa-spk.index'));
                                        if (tab === 'BOS Daerah') router.visit(route('bosda-spk.index'));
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
                                        placeholder="Cari Nomor SPK, nama paket, uraian, penyedia..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                    />
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                <SpjTemplateSelector
                                    docType="spk"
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
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2.5} d="M12 6v6m0 0v6m-6-6h6m-6 0H6" />
                                        </svg>
                                        Buat SPK Baru
                                    </PrimaryButton>
                                )}
                            </div>
                        </div>
                    </Surface>
                </div>

                {/* Tabel Daftar SPK */}
                <DataTable
                    className="animate-rise"
                    title="Daftar Surat Perintah Kerja (SPK)"
                    subtitle="SPK beserta rincian pekerjaan, spesifikasi, dan rekap pajak PMK 131/2024 per transaksi BKU."
                    icon={
                        <IconTile tone="sky" size="md">
                            <ClipboardList />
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
                        ) : spks.length > 0 ? (
                            <MobileCardList>
                                {spks.map((spk, idx) => (
                                    <MobileListItem
                                        key={spk.id}
                                        index={idx}
                                        tone="sky"
                                        icon={<ClipboardList className="h-5 w-5" />}
                                        title={spk.uraian}
                                        subtitle={`No. SPK: ${spk.nomor_spk || '-'} • ${spk.item_count || 0} Item`}
                                        meta={spk.tanggal}
                                        footer={
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPreview(spk)}
                                                    className="inline-flex min-h-[36px] flex-1 items-center justify-center gap-1 rounded-xl bg-emerald-50 px-2.5 py-1.5 text-[11px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                                                >
                                                    <Eye size={14} /> Preview
                                                </button>
                                                {canWrite && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setEditData(spk);
                                                                setShowModal(true);
                                                            }}
                                                            className="inline-flex min-h-[36px] items-center justify-center gap-1 rounded-xl bg-amber-50 px-2.5 py-1.5 text-[11px] font-extrabold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                                                        >
                                                            <Edit size={14} /> Edit
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => confirmDelete(spk.id)}
                                                            className="inline-flex min-h-[36px] items-center justify-center rounded-xl bg-rose-50 px-2.5 py-1.5 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300"
                                                            aria-label="Hapus SPK"
                                                        >
                                                            <Trash2 size={14} />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        }
                                    />
                                ))}
                            </MobileCardList>
                        ) : (
                            <EmptyState title="Belum ada data SPK" />
                        )
                    }
                >
                    <table className="min-w-full">
                        <thead>
                            <tr>
                                <th className="text-left">No</th>
                                <th className="text-left">No. SPK &amp; Tanggal</th>
                                <th className="text-left">Nama Paket &amp; Penyedia</th>
                                <th className="text-center">Rincian &amp; Pajak</th>
                                <th className="text-right">Total Harga</th>
                                <th className="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {loading ? (
                                <tr>
                                    <td colSpan={6} className="px-6 py-8 text-center !text-[11.5px] font-semibold text-slate-400 dark:text-slate-500">
                                        Memuat data...
                                    </td>
                                </tr>
                            ) : spks.length > 0 ? (
                                spks.map((spk) => (
                                    <tr key={spk.id}>
                                        <td className="text-sikas-num">{spk.number}</td>
                                        <td className="whitespace-nowrap">
                                            <div className="font-mono text-[12px] font-bold text-slate-900 dark:text-white">
                                                {spk.nomor_spk || '-'}
                                            </div>
                                            <div className="text-[10.5px] text-slate-400 dark:text-slate-500">
                                                {spk.tanggal}
                                            </div>
                                        </td>
                                        <td className="max-w-xs">
                                            <div className="truncate font-semibold text-slate-800 dark:text-slate-200" title={spk.uraian}>
                                                {spk.uraian}
                                            </div>
                                            <div className="truncate text-[10.5px] text-slate-400 dark:text-slate-500">
                                                {spk.nama_paket ? `${spk.nama_paket} • ` : ''}
                                                {spk.pihak_kedua_instansi || spk.pihak_kedua_nama || '-'}
                                            </div>
                                        </td>
                                        <td className="text-center">
                                            <div className="flex flex-wrap items-center justify-center gap-1">
                                                <StatusBadge tone="info" dot={false}>
                                                    {spk.item_count || 0} Item
                                                </StatusBadge>
                                                <StatusBadge tone={spk.tampilkan_pajak ? 'success' : 'neutral'} dot={false}>
                                                    {spk.tampilkan_pajak ? 'PPN 12%' : 'Non-PPN'}
                                                </StatusBadge>
                                            </div>
                                        </td>
                                        <td className="text-sikas-num whitespace-nowrap text-right font-bold text-slate-900 dark:text-white">
                                            Rp {Number(spk.total_harga || 0).toLocaleString('id-ID')}
                                        </td>
                                        <td>
                                            <div className="flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPreview(spk)}
                                                    className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-brand-500/10 hover:text-brand-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-brand-300"
                                                    title={activeCustomTemplate ? `Preview PDF (${activeCustomTemplate.nama})` : 'Preview PDF'}
                                                >
                                                    <Eye size={18} />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleOpenPrint(spk)}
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
                                                                vroute('spk.custom.docx', { id: spk.id, template: activeCustomTemplateId }),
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
                                                                setEditData(spk);
                                                                setShowModal(true);
                                                            }}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-amber-400/10 hover:text-amber-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-amber-300"
                                                            title="Edit SPK"
                                                        >
                                                            <Edit size={18} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => confirmDelete(spk.id)}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-rose-300"
                                                            title="Hapus SPK"
                                                        >
                                                            <Trash2 size={18} />
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan={6} className="px-6 py-4">
                                        <EmptyState
                                            title="Belum ada data Surat Perintah Kerja (SPK)"
                                            description="Klik tombol Buat SPK Baru untuk membuat SPK dari transaksi BKU beserta rincian pekerjaan dan pajaknya."
                                            icon={<ClipboardList className="h-6 w-6" />}
                                        />
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </DataTable>
            </div>

            {canWrite && (
                <ModalFormSpk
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

            <ModalPreview
                show={showPreviewModal}
                onClose={() => setShowPreviewModal(false)}
                title={previewData?.title || 'Preview SPK'}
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
                    title="Hapus Surat Perintah Kerja (SPK)"
                />
            )}

            <SpjTemplateModal
                show={showTemplateModal}
                onClose={() => setShowTemplateModal(false)}
                docType="spk"
                templates={customTemplates}
                variableCatalog={variableCatalog}
                libreOfficeAvailable={libreOfficeAvailable}
                canManage={canManageTemplates}
                onTemplatesChanged={fetchCustomTemplates}
            />
        </AuthenticatedLayout>
    );
}
