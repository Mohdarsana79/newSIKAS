import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import axios from 'axios';
import ModalFormRekeningKoran, { RekeningKoranEditData } from './ModalFormRekeningKoran';
import ModalUploadArsip from './ModalUploadArsip';
import ModalPreview from './ModalPreview';
import ModalPrintSettings from './ModalPrintSettings';
import ModalConfirmDelete from './ModalConfirmDelete';
import {
    Archive,
    CalendarDays,
    Download,
    Edit,
    Eye,
    FileSpreadsheet,
    FileText,
    Image as ImageIcon,
    Landmark,
    Printer,
    Trash2,
    UploadCloud,
} from 'lucide-react';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import DataTable from '@/Components/ui/DataTable';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StatusBadge from '@/Components/ui/StatusBadge';
import IconTile from '@/Components/ui/IconTile';
import EmptyState from '@/Components/ui/EmptyState';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SpjTemplateSelector from '@/Components/SpjCustomTemplate/SpjTemplateSelector';
import SpjTemplateModal from '@/Components/SpjCustomTemplate/SpjTemplateModal';
import {
    resolveCanManageSpjTemplates,
    useSpjCustomTemplates,
} from '@/Components/SpjCustomTemplate/types';

const showToast = (message: string, type: 'success' | 'error' = 'success') => {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
};

const SELECT_CLASS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

const formatIdr = (value: number): string => {
    const abs = Math.abs(value);
    const formatted = new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(abs);
    return value < 0 ? `-Rp ${formatted}` : `Rp ${formatted}`;
};

const formatBytes = (bytes: number): string => {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
};

interface RekeningKoranItem extends RekeningKoranEditData {
    number: number;
    periode_display?: string;
    total_mutasi_debet: number;
    total_mutasi_kredit: number;
    saldo_akhir: number;
    saldo_akhir_dk: string;
    mutasi_count: number;
    preview_url: string;
    pdf_url: string;
    uraian?: string;
}

interface RekeningKoranArsipItem {
    id: number;
    number: number;
    tahun_anggaran: string;
    judul: string;
    nama_bank?: string | null;
    nomor_rekening?: string | null;
    periode_awal_raw?: string | null;
    periode_akhir_raw?: string | null;
    periode_display?: string;
    keterangan?: string | null;
    original_filename: string;
    mime_type: string;
    file_kind: 'pdf' | 'image';
    file_size: number;
    uploader_name?: string | null;
    file_url: string;
    download_url: string;
    pdf_url: string;
    created_at?: string | null;
}

export default function RekeningKoranIndex() {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('rekening_koran');
    const pageProps = usePage<any>().props;
    const routePrefix = pageProps.routePrefix || '';
    const canManageTemplates = resolveCanManageSpjTemplates(pageProps, 'rekening_koran');
    const {
        templates: customTemplates,
        variableCatalog,
        libreOfficeAvailable,
        selectedFormat,
        setSelectedFormat,
        activeCustomTemplateId,
        activeCustomTemplate,
        fetchTemplates: fetchCustomTemplates,
    } = useSpjCustomTemplates('rekening_koran');

    const [showTemplateModal, setShowTemplateModal] = useState(false);

    let activeVariantTab = 'BOSP Reguler';
    if (routePrefix === 'silpa-') activeVariantTab = 'SiLPA BOSP Reguler';
    else if (routePrefix === 'kinerja-') activeVariantTab = 'BOSP Kinerja';
    else if (routePrefix === 'kinerja-silpa-') activeVariantTab = 'SiLPA BOSP Kinerja';
    else if (routePrefix === 'bosda-') activeVariantTab = 'BOS Daerah';

    const [activeSectionTab, setActiveSectionTab] = useState<'catatan' | 'arsip'>('catatan');

    const [years, setYears] = useState<{ id: number; tahun_anggaran: string }[]>([]);
    const [selectedYear, setSelectedYear] = useState('');

    // Tab 1: Catatan
    const [records, setRecords] = useState<RekeningKoranItem[]>([]);
    const [loadingCatatan, setLoadingCatatan] = useState(true);
    const [catatanTotal, setCatatanTotal] = useState(0);
    const [searchCatatan, setSearchCatatan] = useState('');

    // Tab 2: Arsip
    const [arsips, setArsips] = useState<RekeningKoranArsipItem[]>([]);
    const [loadingArsip, setLoadingArsip] = useState(true);
    const [arsipTotal, setArsipTotal] = useState(0);
    const [searchArsip, setSearchArsip] = useState('');
    const [arsipKindFilter, setArsipKindFilter] = useState<'all' | 'pdf' | 'image'>('all');

    // Modals
    const [showFormModal, setShowFormModal] = useState(false);
    const [editData, setEditData] = useState<RekeningKoranEditData | null>(null);

    const [showArsipModal, setShowArsipModal] = useState(false);

    const [showPreviewModal, setShowPreviewModal] = useState(false);
    const [previewState, setPreviewState] = useState<{
        title: string;
        url: string;
        mode: 'pdf' | 'image';
        docxUrl?: string | null;
        downloadUrl?: string | null;
    } | null>(null);

    const [showPrintModal, setShowPrintModal] = useState(false);
    const [printPdfUrl, setPrintPdfUrl] = useState('');

    const [showDeleteModal, setShowDeleteModal] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<{
        kind: 'catatan' | 'arsip';
        id: number;
        title: string;
        message: string;
    } | null>(null);

    useEffect(() => {
        fetchYears();
    }, []);

    useEffect(() => {
        const timer = setTimeout(() => {
            fetchCatatan();
        }, 350);
        return () => clearTimeout(timer);
    }, [searchCatatan, selectedYear]);

    useEffect(() => {
        const timer = setTimeout(() => {
            fetchArsip();
        }, 350);
        return () => clearTimeout(timer);
    }, [searchArsip, selectedYear, arsipKindFilter]);

    const fetchYears = async () => {
        try {
            const { data } = await axios.get(vroute('api.rekening-koran.tahun'));
            if (data.success) {
                setYears(data.data || []);
            }
        } catch {
            // noop
        }
    };

    const fetchCatatan = async () => {
        setLoadingCatatan(true);
        try {
            const { data } = await axios.get(vroute('api.rekening-koran.search'), {
                params: { search: searchCatatan, tahun: selectedYear },
            });
            if (data.success) {
                setRecords(data.data || []);
                setCatatanTotal(Number(data.total ?? 0));
            }
        } catch {
            showToast('Gagal memuat daftar catatan Rekening Koran.', 'error');
        } finally {
            setLoadingCatatan(false);
        }
    };

    const fetchArsip = async () => {
        setLoadingArsip(true);
        try {
            const { data } = await axios.get(vroute('api.rekening-koran.arsip.index'), {
                params: {
                    search: searchArsip,
                    tahun: selectedYear,
                    file_kind: arsipKindFilter,
                },
            });
            if (data.success) {
                setArsips(data.data || []);
                setArsipTotal(Number(data.total ?? 0));
            }
        } catch {
            showToast('Gagal memuat daftar arsip Rekening Koran.', 'error');
        } finally {
            setLoadingArsip(false);
        }
    };

    const handleOpenCatatanPreview = (item: RekeningKoranItem) => {
        if (activeCustomTemplateId !== null) {
            setPreviewState({
                title: `Rekening Koran - ${item.nama_nasabah} (${activeCustomTemplate?.nama ?? 'Template Kustom'})`,
                url: vroute('rekening-koran.custom.preview', {
                    id: item.id,
                    template: activeCustomTemplateId,
                }),
                mode: 'pdf',
                docxUrl: vroute('rekening-koran.custom.docx', {
                    id: item.id,
                    template: activeCustomTemplateId,
                }),
                downloadUrl: vroute('rekening-koran.custom.pdf', {
                    id: item.id,
                    template: activeCustomTemplateId,
                }),
            });
        } else {
            setPreviewState({
                title: `Rekening Koran - ${item.nama_nasabah}`,
                url: item.preview_url,
                mode: 'pdf',
                docxUrl: null,
                downloadUrl: item.pdf_url,
            });
        }
        setShowPreviewModal(true);
    };

    const handleOpenCatatanPrint = (item: RekeningKoranItem) => {
        const targetUrl =
            activeCustomTemplateId !== null
                ? vroute('rekening-koran.custom.pdf', {
                      id: item.id,
                      template: activeCustomTemplateId,
                  })
                : item.pdf_url;
        setPrintPdfUrl(targetUrl);
        setShowPrintModal(true);
    };

    const handleOpenArsipPreview = (item: RekeningKoranArsipItem) => {
        setPreviewState({
            title: item.judul || item.original_filename,
            url: item.file_url,
            mode: item.file_kind === 'image' ? 'image' : 'pdf',
            docxUrl: null,
            downloadUrl: item.download_url,
        });
        setShowPreviewModal(true);
    };

    const confirmDelete = (target: {
        kind: 'catatan' | 'arsip';
        id: number;
        title: string;
        message: string;
    }) => {
        if (!canWrite) return;
        setDeleteTarget(target);
        setShowDeleteModal(true);
    };

    const handleExecuteDelete = async () => {
        if (!canWrite || !deleteTarget) return;
        try {
            const url =
                deleteTarget.kind === 'catatan'
                    ? vroute('rekening-koran.destroy', { id: deleteTarget.id })
                    : vroute('api.rekening-koran.arsip.destroy', { id: deleteTarget.id });
            const { data } = await axios.delete(url);
            if (data.success) {
                showToast(data.message || 'Data berhasil dihapus.', 'success');
                setShowDeleteModal(false);
                if (deleteTarget.kind === 'catatan') {
                    fetchCatatan();
                } else {
                    fetchArsip();
                }
            }
        } catch {
            showToast('Gagal menghapus data.', 'error');
        }
    };

    const switchVariantTab = (tab: string) => {
        if (activeVariantTab === tab) return;
        if (tab === 'BOSP Reguler') router.visit(route('rekening-koran.index'));
        else if (tab === 'BOSP Kinerja') router.visit(route('kinerja-rekening-koran.index'));
        else if (tab === 'SiLPA BOSP Reguler') router.visit(route('silpa-rekening-koran.index'));
        else if (tab === 'SiLPA BOSP Kinerja')
            router.visit(route('kinerja-silpa-rekening-koran.index'));
        else if (tab === 'BOS Daerah') router.visit(route('bosda-rekening-koran.index'));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Rekening Koran & Arsip" />

            <div className="space-y-4">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Fitur Pelengkap' },
                        { label: 'Rekening Koran' },
                    ]}
                    title="Rekening Koran & Arsip Bank"
                    badge={<StatusBadge tone="info">SPJ</StatusBadge>}
                    subtitle="Catat mutasi rekening koran dengan format standar atau Word (.docx) kustom, serta simpan arsip scan PDF maupun gambar."
                />

                {/* Kartu Ringkasan */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div
                        className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4"
                        style={{ animationDelay: '50ms' }}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <IconTile
                                tone="sky"
                                size="md"
                                className="transition-transform duration-300 group-hover:scale-110"
                            >
                                <Landmark />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Catatan Rekening
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {catatanTotal}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Dokumen catatan rekening koran
                        </p>
                    </div>

                    <div
                        className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4"
                        style={{ animationDelay: '100ms' }}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <IconTile
                                tone="mint"
                                size="md"
                                className="transition-transform duration-300 group-hover:scale-110"
                            >
                                <Archive />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Arsip PDF &amp; Gambar
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {arsipTotal}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Berkas scan/unduhan tersimpan
                        </p>
                    </div>

                    <div
                        className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4"
                        style={{ animationDelay: '150ms' }}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <IconTile
                                tone="violet"
                                size="md"
                                className="transition-transform duration-300 group-hover:scale-110"
                            >
                                <CalendarDays />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Tahun Anggaran
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {years.length}
                            <span className="ml-1.5 text-[10.5px] font-bold text-slate-400 dark:text-slate-500">
                                tahun
                            </span>
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Tahun anggaran aktif varian ini
                        </p>
                    </div>
                </div>

                {/* Tab Varian BOSP */}
                <Surface padding="sm">
                    <div
                        role="tablist"
                        aria-label="Varian BOSP Rekening Koran"
                        className="flex items-center gap-1 overflow-x-auto p-0.5"
                    >
                        {[
                            'BOSP Reguler',
                            'BOSP Kinerja',
                            'SiLPA BOSP Reguler',
                            'SiLPA BOSP Kinerja',
                            'BOS Daerah',
                        ].map((tab) => (
                            <button
                                key={tab}
                                type="button"
                                role="tab"
                                aria-selected={activeVariantTab === tab}
                                onClick={() => switchVariantTab(tab)}
                                className={`flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11px] font-bold transition-all duration-200 ${
                                    activeVariantTab === tab
                                        ? 'bg-slate-900 text-white shadow-pill dark:bg-white dark:text-slate-900'
                                        : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white'
                                }`}
                            >
                                {activeVariantTab === tab && (
                                    <span className="h-1.5 w-1.5 rounded-full bg-lime-300" />
                                )}
                                {tab}
                            </button>
                        ))}
                    </div>
                </Surface>

                {/* Tab Fitur: Catatan vs Arsip */}
                <Surface padding="sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-1.5" role="tablist">
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeSectionTab === 'catatan'}
                                onClick={() => setActiveSectionTab('catatan')}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-[12px] font-extrabold transition ${
                                    activeSectionTab === 'catatan'
                                        ? 'bg-brand-600 text-white shadow-sm'
                                        : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                }`}
                            >
                                <FileSpreadsheet className="h-4 w-4" />
                                Catatan Rekening Koran
                                <span className="rounded-full bg-black/15 px-1.5 py-0.5 text-[10px]">
                                    {catatanTotal}
                                </span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeSectionTab === 'arsip'}
                                onClick={() => setActiveSectionTab('arsip')}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-[12px] font-extrabold transition ${
                                    activeSectionTab === 'arsip'
                                        ? 'bg-emerald-600 text-white shadow-sm'
                                        : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                }`}
                            >
                                <Archive className="h-4 w-4" />
                                Arsip PDF / Gambar
                                <span className="rounded-full bg-black/15 px-1.5 py-0.5 text-[10px]">
                                    {arsipTotal}
                                </span>
                            </button>
                        </div>

                        <div className="text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                            Terintegrasi ke Cetak SPJ Gabungan (BAB V)
                        </div>
                    </div>
                </Surface>

                {/* KONTEN TAB 1: CATATAN REKENING KORAN */}
                {activeSectionTab === 'catatan' && (
                    <>
                        <Surface padding="sm">
                            <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                                <div className="flex flex-1 flex-col gap-3 sm:flex-row">
                                    <div className="w-full sm:w-48">
                                        <InputLabel>Tahun Anggaran</InputLabel>
                                        <select
                                            className={SELECT_CLASS}
                                            value={selectedYear}
                                            onChange={(e) => setSelectedYear(e.target.value)}
                                        >
                                            <option value="">Semua Tahun</option>
                                            {years.map((y) => (
                                                <option key={y.id} value={y.tahun_anggaran}>
                                                    {y.tahun_anggaran}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <InputLabel>Pencarian</InputLabel>
                                        <TextInput
                                            type="text"
                                            placeholder="Cari nama bank, cabang, nasabah, nomor rekening..."
                                            value={searchCatatan}
                                            onChange={(e) => setSearchCatatan(e.target.value)}
                                        />
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center justify-end gap-2">
                                    <SpjTemplateSelector
                                        docType="rekening_koran"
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
                                                setShowFormModal(true);
                                            }}
                                        >
                                            + Buat Catatan Rekening Koran
                                        </PrimaryButton>
                                    )}
                                </div>
                            </div>
                        </Surface>

                        {/* Mobile View Tab 1 */}
                        <div className="md:hidden">
                            {loadingCatatan ? (
                                <MobileCardSkeleton count={3} />
                            ) : records.length > 0 ? (
                                <MobileCardList>
                                    {records.map((item) => (
                                        <MobileListItem
                                            key={item.id}
                                            title={item.nama_nasabah}
                                            subtitle={`${item.nama_bank} • Rek. ${item.nomor_rekening}`}
                                            badge={
                                                <StatusBadge tone="info" dot={false}>
                                                    {item.tahun_anggaran}
                                                </StatusBadge>
                                            }
                                            amount={formatIdr(item.saldo_akhir)}
                                            meta={
                                                <span>
                                                    Periode: {item.periode_display || '-'} • Saldo ({item.saldo_akhir_dk})
                                                </span>
                                            }
                                            footer={
                                                <div className="flex flex-wrap gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleOpenCatatanPreview(item)}
                                                        className="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700"
                                                    >
                                                        Preview
                                                    </button>
                                                    {canWrite && (
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setEditData(item);
                                                                    setShowFormModal(true);
                                                                }}
                                                                className="rounded-lg bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700"
                                                            >
                                                                Edit
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    confirmDelete({
                                                                        kind: 'catatan',
                                                                        id: item.id,
                                                                        title: 'Hapus Catatan Rekening Koran',
                                                                        message: `Hapus catatan Rekening Koran "${item.nama_nasabah}" (${item.nomor_rekening})?`,
                                                                    })
                                                                }
                                                                className="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </>
                                                    )}
                                                </div>
                                            }
                                        />
                                    ))}
                                </MobileCardList>
                            ) : (
                                <EmptyState
                                    title="Belum ada catatan Rekening Koran"
                                    description="Klik Buat Catatan Rekening Koran untuk mencatat mutasi dan mencetak format Rekening Koran."
                                    icon={<Landmark className="h-6 w-6" />}
                                />
                            )}
                        </div>

                        {/* Desktop Table Tab 1 */}
                        <div className="hidden md:block">
                            <DataTable
                                className="animate-rise"
                                title="Daftar Catatan Rekening Koran"
                                subtitle="Laporan mutasi rekening koran per periode dengan saldo berjalan otomatis dan dukungan template Word kustom."
                                icon={
                                    <IconTile tone="sky" size="md">
                                        <Landmark />
                                    </IconTile>
                                }
                            >
                                <table className="min-w-full divide-y divide-slate-200/80 dark:divide-white/10">
                                    <thead>
                                        <tr className="bg-slate-50/70 text-left text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:bg-white/[0.03] dark:text-slate-400">
                                            <th className="px-4 py-3">No</th>
                                            <th className="px-4 py-3">Bank &amp; Rekening</th>
                                            <th className="px-4 py-3">Nasabah &amp; Periode</th>
                                            <th className="px-4 py-3 text-right">Mutasi DB / KR</th>
                                            <th className="px-4 py-3 text-right">Saldo Akhir</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-transparent">
                                        {loadingCatatan ? (
                                            <tr>
                                                <td
                                                    colSpan={6}
                                                    className="px-6 py-10 text-center text-[12px] font-semibold text-slate-400"
                                                >
                                                    Memuat catatan Rekening Koran...
                                                </td>
                                            </tr>
                                        ) : records.length > 0 ? (
                                            records.map((item) => (
                                                <tr
                                                    key={item.id}
                                                    className="transition hover:bg-slate-50/70 dark:hover:bg-white/[0.02]"
                                                >
                                                    <td className="px-4 py-3 font-mono text-[12px] font-bold text-slate-500">
                                                        {item.number}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-2.5">
                                                            {item.logo_bank_url && (
                                                                <img
                                                                    src={item.logo_bank_url}
                                                                    alt={item.nama_bank}
                                                                    className="h-7 w-10 rounded border border-slate-200 object-contain p-0.5 dark:border-white/10"
                                                                />
                                                            )}
                                                            <div>
                                                                <div className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                                    {item.nama_bank}
                                                                </div>
                                                                <div className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                                    Rek. {item.nomor_rekening}
                                                                    {item.kantor_cabang
                                                                        ? ` • ${item.kantor_cabang}`
                                                                        : ''}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="text-[12.5px] font-bold text-slate-900 dark:text-white">
                                                            {item.nama_nasabah}
                                                        </div>
                                                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                            <StatusBadge tone="info" dot={false}>
                                                                {item.tahun_anggaran}
                                                            </StatusBadge>
                                                            <span>{item.periode_display || '-'}</span>
                                                            <span>• {item.mutasi_count} baris</span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-[11px]">
                                                        <div className="font-semibold text-rose-600 dark:text-rose-300">
                                                            DB: {formatIdr(item.total_mutasi_debet)}
                                                        </div>
                                                        <div className="font-semibold text-emerald-600 dark:text-emerald-300">
                                                            KR: {formatIdr(item.total_mutasi_kredit)}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                        {formatIdr(item.saldo_akhir)}{' '}
                                                        <span className="ml-1 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-black text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                            {item.saldo_akhir_dk}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        <div className="inline-flex items-center justify-end gap-1">
                                                            <button
                                                                type="button"
                                                                onClick={() => handleOpenCatatanPreview(item)}
                                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-sky-500/10 hover:text-sky-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-sky-300"
                                                                title="Preview Rekening Koran"
                                                            >
                                                                <Eye size={17} />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => handleOpenCatatanPrint(item)}
                                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-mint/10 hover:text-mint dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-mint"
                                                                title="Cetak / Unduh PDF"
                                                            >
                                                                <FileText size={17} />
                                                            </button>
                                                            {activeCustomTemplateId !== null && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        window.open(
                                                                            vroute('rekening-koran.custom.docx', {
                                                                                id: item.id,
                                                                                template: activeCustomTemplateId,
                                                                            }),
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
                                                                            setEditData(item);
                                                                            setShowFormModal(true);
                                                                        }}
                                                                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-amber-400/10 hover:text-amber-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-amber-300"
                                                                        title="Edit Catatan Rekening Koran"
                                                                    >
                                                                        <Edit size={17} />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            confirmDelete({
                                                                                kind: 'catatan',
                                                                                id: item.id,
                                                                                title: 'Hapus Catatan Rekening Koran',
                                                                                message: `Hapus catatan Rekening Koran "${item.nama_nasabah}" (${item.nomor_rekening})?`,
                                                                            })
                                                                        }
                                                                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-rose-300"
                                                                        title="Hapus Catatan"
                                                                    >
                                                                        <Trash2 size={17} />
                                                                    </button>
                                                                </>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={6} className="px-6 py-6">
                                                    <EmptyState
                                                        title="Belum ada catatan Rekening Koran"
                                                        description="Klik tombol Buat Catatan Rekening Koran untuk mencatat mutasi transaksi bank secara manual."
                                                        icon={<Landmark className="h-6 w-6" />}
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </DataTable>
                        </div>
                    </>
                )}

                {/* KONTEN TAB 2: ARSIP REKENING KORAN (PDF / GAMBAR) */}
                {activeSectionTab === 'arsip' && (
                    <>
                        <Surface padding="sm">
                            <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                                <div className="flex flex-1 flex-col gap-3 sm:flex-row">
                                    <div className="w-full sm:w-44">
                                        <InputLabel>Tahun Anggaran</InputLabel>
                                        <select
                                            className={SELECT_CLASS}
                                            value={selectedYear}
                                            onChange={(e) => setSelectedYear(e.target.value)}
                                        >
                                            <option value="">Semua Tahun</option>
                                            {years.map((y) => (
                                                <option key={y.id} value={y.tahun_anggaran}>
                                                    {y.tahun_anggaran}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="w-full sm:w-40">
                                        <InputLabel>Format File</InputLabel>
                                        <select
                                            className={SELECT_CLASS}
                                            value={arsipKindFilter}
                                            onChange={(e) =>
                                                setArsipKindFilter(
                                                    e.target.value as 'all' | 'pdf' | 'image',
                                                )
                                            }
                                        >
                                            <option value="all">Semua (PDF &amp; Gambar)</option>
                                            <option value="pdf">PDF Saja</option>
                                            <option value="image">Gambar Saja</option>
                                        </select>
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <InputLabel>Pencarian Arsip</InputLabel>
                                        <TextInput
                                            type="text"
                                            placeholder="Cari judul arsip, nama bank, nomor rekening, nama file..."
                                            value={searchArsip}
                                            onChange={(e) => setSearchArsip(e.target.value)}
                                        />
                                    </div>
                                </div>
                                {canWrite && (
                                    <div className="flex justify-end">
                                        <PrimaryButton onClick={() => setShowArsipModal(true)}>
                                            <UploadCloud className="h-4 w-4" />
                                            Unggah Arsip PDF / Gambar
                                        </PrimaryButton>
                                    </div>
                                )}
                            </div>
                        </Surface>

                        {/* Mobile View Tab 2 */}
                        <div className="md:hidden">
                            {loadingArsip ? (
                                <MobileCardSkeleton count={3} />
                            ) : arsips.length > 0 ? (
                                <MobileCardList>
                                    {arsips.map((item) => (
                                        <MobileListItem
                                            key={item.id}
                                            title={item.judul}
                                            subtitle={`${item.original_filename} • ${formatBytes(item.file_size)}`}
                                            badge={
                                                <StatusBadge
                                                    tone={item.file_kind === 'pdf' ? 'danger' : 'success'}
                                                    dot={false}
                                                >
                                                    {item.file_kind === 'pdf' ? 'PDF' : 'Gambar'}
                                                </StatusBadge>
                                            }
                                            meta={
                                                <span>
                                                    {item.nama_bank || 'Bank'}
                                                    {item.nomor_rekening ? ` (${item.nomor_rekening})` : ''} •{' '}
                                                    {item.periode_display || item.tahun_anggaran}
                                                </span>
                                            }
                                            footer={
                                                <div className="flex flex-wrap gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleOpenArsipPreview(item)}
                                                        className="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700"
                                                    >
                                                        Preview
                                                    </button>
                                                    <a
                                                        href={item.pdf_url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700"
                                                    >
                                                        PDF
                                                    </a>
                                                    {canWrite && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                confirmDelete({
                                                                    kind: 'arsip',
                                                                    id: item.id,
                                                                    title: 'Hapus Arsip Rekening Koran',
                                                                    message: `Hapus berkas arsip "${item.judul}" (${item.original_filename})?`,
                                                                })
                                                            }
                                                            className="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700"
                                                        >
                                                            Hapus
                                                        </button>
                                                    )}
                                                </div>
                                            }
                                        />
                                    ))}
                                </MobileCardList>
                            ) : (
                                <EmptyState
                                    title="Belum ada arsip Rekening Koran"
                                    description="Unggah scan atau unduhan asli rekening koran bank dalam format PDF maupun gambar (PNG/JPG/WEBP)."
                                    icon={<Archive className="h-6 w-6" />}
                                />
                            )}
                        </div>

                        {/* Desktop Table Tab 2 */}
                        <div className="hidden md:block">
                            <DataTable
                                className="animate-rise"
                                title="Arsip Dokumen Rekening Koran (PDF & Gambar)"
                                subtitle="Simpan scan dan berkas rekening koran asli dari bank agar mudah dipratinjau, diunduh, dicetak sebagai PDF, dan digabung dalam SPJ."
                                icon={
                                    <IconTile tone="mint" size="md">
                                        <Archive />
                                    </IconTile>
                                }
                            >
                                <table className="min-w-full divide-y divide-slate-200/80 dark:divide-white/10">
                                    <thead>
                                        <tr className="bg-slate-50/70 text-left text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:bg-white/[0.03] dark:text-slate-400">
                                            <th className="px-4 py-3">No</th>
                                            <th className="px-4 py-3">Format</th>
                                            <th className="px-4 py-3">Judul &amp; Nama Berkas</th>
                                            <th className="px-4 py-3">Bank &amp; Periode</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-transparent">
                                        {loadingArsip ? (
                                            <tr>
                                                <td
                                                    colSpan={5}
                                                    className="px-6 py-10 text-center text-[12px] font-semibold text-slate-400"
                                                >
                                                    Memuat arsip Rekening Koran...
                                                </td>
                                            </tr>
                                        ) : arsips.length > 0 ? (
                                            arsips.map((item) => (
                                                <tr
                                                    key={item.id}
                                                    className="transition hover:bg-slate-50/70 dark:hover:bg-white/[0.02]"
                                                >
                                                    <td className="px-4 py-3 font-mono text-[12px] font-bold text-slate-500">
                                                        {item.number}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {item.file_kind === 'pdf' ? (
                                                            <StatusBadge tone="danger" dot={false}>
                                                                <FileText className="mr-1 inline h-3 w-3" />
                                                                PDF
                                                            </StatusBadge>
                                                        ) : (
                                                            <StatusBadge tone="success" dot={false}>
                                                                <ImageIcon className="mr-1 inline h-3 w-3" />
                                                                Gambar
                                                            </StatusBadge>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                            {item.judul}
                                                        </div>
                                                        <div className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                            {item.original_filename} • {formatBytes(item.file_size)}
                                                            {item.keterangan ? ` • ${item.keterangan}` : ''}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="text-[12px] font-bold text-slate-800 dark:text-slate-200">
                                                            {item.nama_bank || 'Bank'}
                                                            {item.nomor_rekening
                                                                ? ` • ${item.nomor_rekening}`
                                                                : ''}
                                                        </div>
                                                        <div className="mt-0.5 flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                            <StatusBadge tone="neutral" dot={false}>
                                                                {item.tahun_anggaran}
                                                            </StatusBadge>
                                                            <span>{item.periode_display || '-'}</span>
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        <div className="inline-flex items-center justify-end gap-1">
                                                            <button
                                                                type="button"
                                                                onClick={() => handleOpenArsipPreview(item)}
                                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-sky-500/10 hover:text-sky-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-sky-300"
                                                                title="Lihat Preview Arsip"
                                                            >
                                                                <Eye size={17} />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    window.open(
                                                                        item.pdf_url,
                                                                        '_blank',
                                                                        'noopener,noreferrer',
                                                                    )
                                                                }
                                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-emerald-500/10 hover:text-emerald-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-emerald-300"
                                                                title="Buka / Cetak sebagai PDF"
                                                            >
                                                                <Printer size={17} />
                                                            </button>
                                                            <a
                                                                href={item.download_url}
                                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-brand-500/10 hover:text-brand-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-brand-300"
                                                                title="Unduh File Asli"
                                                            >
                                                                <Download size={17} />
                                                            </a>
                                                            {canWrite && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        confirmDelete({
                                                                            kind: 'arsip',
                                                                            id: item.id,
                                                                            title: 'Hapus Arsip Rekening Koran',
                                                                            message: `Hapus berkas arsip "${item.judul}" (${item.original_filename})?`,
                                                                        })
                                                                    }
                                                                    className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-rose-300"
                                                                    title="Hapus Arsip"
                                                                >
                                                                    <Trash2 size={17} />
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={5} className="px-6 py-6">
                                                    <EmptyState
                                                        title="Belum ada arsip Rekening Koran"
                                                        description="Klik tombol Unggah Arsip PDF / Gambar untuk menyimpan scan rekening koran bank."
                                                        icon={<Archive className="h-6 w-6" />}
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </DataTable>
                        </div>
                    </>
                )}
            </div>

            {canWrite && (
                <ModalFormRekeningKoran
                    show={showFormModal}
                    onClose={() => setShowFormModal(false)}
                    onSuccess={fetchCatatan}
                    tahun={selectedYear}
                    years={years}
                    editData={editData}
                    customTemplates={customTemplates}
                    activeCustomTemplate={activeCustomTemplate}
                />
            )}

            {canWrite && (
                <ModalUploadArsip
                    show={showArsipModal}
                    onClose={() => setShowArsipModal(false)}
                    onSuccess={fetchArsip}
                    years={years}
                    defaultTahun={selectedYear}
                />
            )}

            <ModalPreview
                show={showPreviewModal}
                onClose={() => setShowPreviewModal(false)}
                title={previewState?.title || 'Preview Rekening Koran'}
                url={previewState?.url || ''}
                mode={previewState?.mode || 'pdf'}
                docxUrl={previewState?.docxUrl}
                downloadUrl={previewState?.downloadUrl}
            />

            <ModalPrintSettings
                show={showPrintModal}
                onClose={() => setShowPrintModal(false)}
                pdfUrl={printPdfUrl}
            />

            {canWrite && (
                <ModalConfirmDelete
                    show={showDeleteModal}
                    onClose={() => setShowDeleteModal(false)}
                    onConfirm={handleExecuteDelete}
                    title={deleteTarget?.title}
                    message={deleteTarget?.message}
                />
            )}

            <SpjTemplateModal
                show={showTemplateModal}
                onClose={() => setShowTemplateModal(false)}
                docType="rekening_koran"
                templates={customTemplates}
                variableCatalog={variableCatalog}
                libreOfficeAvailable={libreOfficeAvailable}
                canManage={canManageTemplates}
                onTemplatesChanged={fetchCustomTemplates}
            />
        </AuthenticatedLayout>
    );
}
