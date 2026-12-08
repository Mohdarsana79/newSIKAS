import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';
import { FileText, ReceiptText, Wallet } from 'lucide-react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import SpjTemplateModal from '@/Components/SpjCustomTemplate/SpjTemplateModal';
import {
    resolveCanManageSpjTemplates,
    SpjDocumentType,
    useSpjCustomTemplates,
} from '@/Components/SpjCustomTemplate/types';
import TabSppd from './TabSppd';
import TabKwitansiPerjis from './TabKwitansiPerjis';
import ModalFormSppd from './ModalFormSppd';
import ModalFormKwitansiPerjis from './ModalFormKwitansiPerjis';
import ModalPreview from './ModalPreview';
import ModalPrintSettings from './ModalPrintSettings';
import ModalConfirmDelete from './ModalConfirmDelete';
import {
    formatIdr,
    KwitansiPerjisItem,
    PerjisSummaryStats,
    SppdItem,
    SppdPerjisDefaults,
    TahunOption,
} from './types';

declare const route: (name: string, params?: any, absolute?: boolean) => string;

const VARIANT_TABS = [
    { key: 'reguler', label: 'BOSP Reguler', prefix: '' },
    { key: 'kinerja', label: 'BOSP Kinerja', prefix: 'kinerja-' },
    { key: 'silpa', label: 'SiLPA BOSP Reguler', prefix: 'silpa-' },
    { key: 'kinerja_silpa', label: 'SiLPA BOSP Kinerja', prefix: 'kinerja-silpa-' },
    { key: 'bosda', label: 'BOS Daerah', prefix: 'bosda-' },
] as const;

const showToast = (message: string, type: 'success' | 'error' = 'success') => {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
};

export default function SppdPerjisIndex() {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('sppd_perjis');
    const pageProps = usePage<any>().props;
    const routePrefix = (pageProps.routePrefix as string) || '';

    const activeVariantLabel =
        VARIANT_TABS.find((t) => t.prefix === routePrefix)?.label ?? 'BOSP Reguler';

    const canManageTemplates = resolveCanManageSpjTemplates(pageProps, 'sppd');

    const sppdTemplateState = useSpjCustomTemplates('sppd');
    const perjisTemplateState = useSpjCustomTemplates('kwitansi_perjis');
    const [templateModalDocType, setTemplateModalDocType] = useState<SpjDocumentType | null>(null);

    const [activeSubTab, setActiveSubTab] = useState<'sppd' | 'kwitansi'>(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            return params.get('tab') === 'kwitansi' ? 'kwitansi' : 'sppd';
        }
        return 'sppd';
    });

    const [years, setYears] = useState<TahunOption[]>([]);
    const [defaults, setDefaults] = useState<SppdPerjisDefaults | null>(null);
    const [selectedYear, setSelectedYear] = useState('');
    const [searchSppd, setSearchSppd] = useState('');
    const [searchPerjis, setSearchPerjis] = useState('');
    const [startDate, setStartDate] = useState('');
    const [endDate, setEndDate] = useState('');

    // SPPD State
    const [sppds, setSppds] = useState<SppdItem[]>([]);
    const [loadingSppd, setLoadingSppd] = useState(true);
    const [totalSppd, setTotalSppd] = useState(0);

    // Perjis State
    const [perjisList, setPerjisList] = useState<KwitansiPerjisItem[]>([]);
    const [loadingPerjis, setLoadingPerjis] = useState(true);
    const [totalPerjis, setTotalPerjis] = useState(0);
    const [perjisSummary, setPerjisSummary] = useState<PerjisSummaryStats>({
        total_dokumen: 0,
        total_biaya: 0,
        total_uang_harian: 0,
        total_transportasi: 0,
        total_penginapan: 0,
        total_lainnya: 0,
    });

    // Modals
    const [showSppdModal, setShowSppdModal] = useState(false);
    const [editSppdData, setEditSppdData] = useState<SppdItem | null>(null);

    const [showPerjisModal, setShowPerjisModal] = useState(false);
    const [editPerjisData, setEditPerjisData] = useState<KwitansiPerjisItem | null>(null);
    const [prefillSppdForPerjis, setPrefillSppdForPerjis] = useState<SppdItem | null>(null);

    const [previewState, setPreviewState] = useState<{ title: string; url: string; docxUrl?: string | null }>({
        title: '',
        url: '',
        docxUrl: null,
    });
    const [showPreviewModal, setShowPreviewModal] = useState(false);

    const [printState, setPrintState] = useState<{ title: string; url: string }>({ title: '', url: '' });
    const [showPrintModal, setShowPrintModal] = useState(false);

    const [deleteTarget, setDeleteTarget] = useState<{
        kind: 'sppd' | 'perjis';
        id: number;
        title: string;
        message: string;
    } | null>(null);
    const [showDeleteModal, setShowDeleteModal] = useState(false);

    useEffect(() => {
        axios
            .get(vroute('api.sppd-perjis.tahun'))
            .then((res) => {
                if (res.data?.success) setYears(res.data.data || []);
            })
            .catch(() => {});

        axios
            .get(vroute('api.sppd-perjis.defaults'))
            .then((res) => {
                if (res.data?.success) setDefaults(res.data.data || null);
            })
            .catch(() => {});
    }, []);

    useEffect(() => {
        if (!selectedYear) return;
        axios
            .get(vroute('api.sppd-perjis.defaults'), { params: { tahun: selectedYear } })
            .then((res) => {
                if (res.data?.success) setDefaults(res.data.data || null);
            })
            .catch(() => {});
    }, [selectedYear]);

    const fetchSppds = async () => {
        setLoadingSppd(true);
        try {
            const { data } = await axios.get(vroute('api.sppd.search'), {
                params: {
                    tahun: selectedYear,
                    search: searchSppd,
                    start_date: startDate,
                    end_date: endDate,
                },
            });
            if (data.success) {
                setSppds(data.data || []);
                setTotalSppd(Number(data.total ?? 0));
            }
        } catch {
            showToast('Gagal memuat daftar SPPD.', 'error');
        } finally {
            setLoadingSppd(false);
        }
    };

    const fetchPerjis = async () => {
        setLoadingPerjis(true);
        try {
            const { data } = await axios.get(vroute('api.kwitansi-perjis.search'), {
                params: {
                    tahun: selectedYear,
                    search: searchPerjis,
                    start_date: startDate,
                    end_date: endDate,
                },
            });
            if (data.success) {
                setPerjisList(data.data || []);
                setTotalPerjis(Number(data.total ?? 0));
                if (data.summary) setPerjisSummary(data.summary);
            }
        } catch {
            showToast('Gagal memuat daftar Kwitansi Perjis.', 'error');
        } finally {
            setLoadingPerjis(false);
        }
    };

    useEffect(() => {
        const timer = setTimeout(() => {
            fetchSppds();
        }, 300);
        return () => clearTimeout(timer);
    }, [selectedYear, searchSppd, startDate, endDate]);

    useEffect(() => {
        const timer = setTimeout(() => {
            fetchPerjis();
        }, 300);
        return () => clearTimeout(timer);
    }, [selectedYear, searchPerjis, startDate, endDate]);

    const switchSubTab = (tab: 'sppd' | 'kwitansi') => {
        setActiveSubTab(tab);
        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
        }
    };

    const handleSwitchVariant = (prefix: string) => {
        if (prefix === routePrefix) return;
        router.visit(route(`${prefix}sppd-perjis.index`, { tab: activeSubTab }));
    };

    const handlePreviewSppd = (item: SppdItem) => {
        if (sppdTemplateState.activeCustomTemplateId !== null) {
            if (!sppdTemplateState.libreOfficeAvailable) {
                showToast('Preview PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            setPreviewState({
                title: `SPPD ${item.nomor_sppd} (${sppdTemplateState.activeCustomTemplate?.nama ?? 'Template Kustom'})`,
                url: vroute('sppd.custom.preview', { id: item.id, template: sppdTemplateState.activeCustomTemplateId }),
                docxUrl: vroute('sppd.custom.docx', { id: item.id, template: sppdTemplateState.activeCustomTemplateId }),
            });
        } else {
            setPreviewState({
                title: `SPPD ${item.nomor_sppd} — ${item.pegawai_nama}`,
                url: item.preview_url,
                docxUrl: null,
            });
        }
        setShowPreviewModal(true);
    };

    const handlePreviewPerjis = (item: KwitansiPerjisItem) => {
        if (perjisTemplateState.activeCustomTemplateId !== null) {
            if (!perjisTemplateState.libreOfficeAvailable) {
                showToast('Preview PDF kustom memerlukan LibreOffice. Gunakan tombol DOCX.', 'error');
                return;
            }
            setPreviewState({
                title: `Kwitansi Perjis ${item.peserta_nama} (${perjisTemplateState.activeCustomTemplate?.nama ?? 'Template Kustom'})`,
                url: vroute('kwitansi-perjis.custom.preview', { id: item.id, template: perjisTemplateState.activeCustomTemplateId }),
                docxUrl: vroute('kwitansi-perjis.custom.docx', { id: item.id, template: perjisTemplateState.activeCustomTemplateId }),
            });
        } else {
            setPreviewState({
                title: `Kwitansi Perjis — ${item.peserta_nama}`,
                url: item.preview_url,
                docxUrl: null,
            });
        }
        setShowPreviewModal(true);
    };

    const handleDownloadAllSppd = (output: 'pdf' | 'docx') => {
        if (sppds.length === 0) {
            showToast('Tidak ada data SPPD yang sesuai dengan filter untuk diunduh.', 'error');
            return;
        }

        const params = new URLSearchParams();
        if (selectedYear) params.set('tahun', selectedYear);
        if (searchSppd) params.set('search', searchSppd);
        if (startDate) params.set('start_date', startDate);
        if (endDate) params.set('end_date', endDate);

        const query = params.toString();

        if (sppdTemplateState.activeCustomTemplateId !== null) {
            params.set('output', output);
            const base = vroute('sppd.custom.download-all', { template: sppdTemplateState.activeCustomTemplateId });
            window.open(`${base}?${params.toString()}`, '_blank', 'noopener,noreferrer');
            return;
        }

        const base = vroute('sppd.download-all');
        setPrintState({
            title: `Pengaturan Cetak Download All SPPD (${sppds.length} data)`,
            url: query ? `${base}?${query}` : base,
        });
        setShowPrintModal(true);
    };

    const handleDownloadAllPerjis = (output: 'pdf' | 'docx') => {
        if (perjisList.length === 0) {
            showToast('Tidak ada data Kwitansi Perjis yang sesuai dengan filter untuk diunduh.', 'error');
            return;
        }

        const params = new URLSearchParams();
        if (selectedYear) params.set('tahun', selectedYear);
        if (searchPerjis) params.set('search', searchPerjis);
        if (startDate) params.set('start_date', startDate);
        if (endDate) params.set('end_date', endDate);
        const query = params.toString();

        if (perjisTemplateState.activeCustomTemplateId !== null) {
            params.set('output', output);
            const base = vroute('kwitansi-perjis.custom.download-all', { template: perjisTemplateState.activeCustomTemplateId });
            window.open(`${base}?${params.toString()}`, '_blank', 'noopener,noreferrer');
            return;
        }

        const base = vroute('kwitansi-perjis.download-all');
        setPrintState({
            title: `Pengaturan Cetak Download All Kwitansi Perjis (${perjisList.length} data)`,
            url: query ? `${base}?${query}` : base,
        });
        setShowPrintModal(true);
    };

    const handleExecuteDelete = async () => {
        if (!canWrite || !deleteTarget) return;
        try {
            const url =
                deleteTarget.kind === 'sppd'
                    ? vroute('sppd.destroy', { id: deleteTarget.id })
                    : vroute('kwitansi-perjis.destroy', { id: deleteTarget.id });
            const { data } = await axios.delete(url);
            if (data.success) {
                showToast(data.message || 'Data berhasil dihapus.');
                fetchSppds();
                fetchPerjis();
            } else {
                showToast(data.message || 'Gagal menghapus data.', 'error');
            }
        } catch {
            showToast('Terjadi kesalahan saat menghapus data.', 'error');
        }
    };

    const activeTemplateState =
        templateModalDocType === 'kwitansi_perjis' ? perjisTemplateState : sppdTemplateState;

    return (
        <AuthenticatedLayout>
            <Head title="SPPD & Perjis" />

            <div className="space-y-4">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Fitur Pelengkap' },
                        { label: 'SPPD & Perjis' },
                    ]}
                    title="SPPD & Perjis"
                    badge={<StatusBadge tone="info">SPJ</StatusBadge>}
                    subtitle="Kelola Surat Perintah Perjalanan Dinas (SPPD), perhitungan otomatis Kwitansi Perjalanan Dinas (Perjis), dan kustomisasi format Word (.docx)."
                />

                {/* 3 Kartu KPI Ringkasan Neo-Bento */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div
                        className="group sikas-card sikas-card-hover animate-rise relative overflow-hidden p-4"
                        style={{ animationDelay: '50ms' }}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <IconTile
                                tone="lime"
                                size="md"
                                className="transition-transform duration-300 group-hover:scale-110"
                            >
                                <FileText />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total SPPD
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {totalSppd}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Dokumen SPPD terdaftar ({activeVariantLabel})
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
                                <ReceiptText />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total Kwitansi Perjis
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            {totalPerjis}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Kwitansi perjalanan dinas otomatis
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
                                <Wallet />
                            </IconTile>
                            <span className="text-[9px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                Total Biaya Perjalanan
                            </span>
                        </div>
                        <p className="mt-2 text-sikas-num text-[19px] font-extrabold tracking-tight text-emerald-600 dark:text-emerald-400">
                            {formatIdr(perjisSummary.total_biaya)}
                        </p>
                        <p className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                            Akumulasi rincian biaya aktif
                        </p>
                    </div>
                </div>

                {/* 5 Tab Varian Anggaran */}
                <div className="animate-rise" style={{ animationDelay: '190ms' }}>
                    <Surface padding="sm">
                        <div
                            role="tablist"
                            aria-label="Varian BOSP SPPD & Perjis"
                            className="flex items-center gap-1 overflow-x-auto p-0.5"
                        >
                            {VARIANT_TABS.map((tab) => {
                                const isActive = routePrefix === tab.prefix;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={isActive}
                                        onClick={() => handleSwitchVariant(tab.prefix)}
                                        className={`flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11px] font-bold transition-all duration-200 ${
                                            isActive
                                                ? 'bg-slate-900 text-white shadow-pill dark:bg-white dark:text-slate-900'
                                                : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white'
                                        }`}
                                    >
                                        {isActive && <span className="h-1.5 w-1.5 rounded-full bg-lime-300" />}
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>
                    </Surface>
                </div>

                {/* 2 Sub-Tab: SPPD & Kwitansi Perjis */}
                <div className="animate-rise" style={{ animationDelay: '220ms' }}>
                    <Surface padding="sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-1.5" role="tablist">
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={activeSubTab === 'sppd'}
                                    onClick={() => switchSubTab('sppd')}
                                    className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-[12px] font-extrabold transition ${
                                        activeSubTab === 'sppd'
                                            ? 'bg-brand-600 text-white shadow-sm'
                                            : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <FileText className="h-4 w-4" />
                                    SPPD
                                    <span className="rounded-full bg-black/15 px-1.5 py-0.5 text-[10px]">
                                        {totalSppd}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={activeSubTab === 'kwitansi'}
                                    onClick={() => switchSubTab('kwitansi')}
                                    className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-[12px] font-extrabold transition ${
                                        activeSubTab === 'kwitansi'
                                            ? 'bg-emerald-600 text-white shadow-sm'
                                            : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <ReceiptText className="h-4 w-4" />
                                    Kwitansi Perjis
                                    <span className="rounded-full bg-black/15 px-1.5 py-0.5 text-[10px]">
                                        {totalPerjis}
                                    </span>
                                </button>
                            </div>

                            <div className="text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                                Terintegrasi ke Cetak SPJ Gabungan (BAB IV)
                            </div>
                        </div>
                    </Surface>
                </div>

                {activeSubTab === 'sppd' ? (
                    <TabSppd
                        activeVariantLabel={activeVariantLabel}
                        records={sppds}
                        loading={loadingSppd}
                        total={totalSppd}
                        years={years}
                        selectedYear={selectedYear}
                        onChangeYear={setSelectedYear}
                        search={searchSppd}
                        onChangeSearch={setSearchSppd}
                        startDate={startDate}
                        onChangeStartDate={setStartDate}
                        endDate={endDate}
                        onChangeEndDate={setEndDate}
                        canWrite={canWrite}
                        canManageTemplates={canManageTemplates}
                        templates={sppdTemplateState.templates}
                        selectedFormat={sppdTemplateState.selectedFormat}
                        onChangeFormat={sppdTemplateState.setSelectedFormat}
                        libreOfficeAvailable={sppdTemplateState.libreOfficeAvailable}
                        activeCustomTemplateId={sppdTemplateState.activeCustomTemplateId}
                        onOpenTemplateModal={() => setTemplateModalDocType('sppd')}
                        onCreate={() => {
                            setEditSppdData(null);
                            setShowSppdModal(true);
                        }}
                        onEdit={(item) => {
                            setEditSppdData(item);
                            setShowSppdModal(true);
                        }}
                        onDelete={(item) => {
                            setDeleteTarget({
                                kind: 'sppd',
                                id: item.id,
                                title: 'Hapus SPPD',
                                message: `Hapus SPPD ${item.nomor_sppd} (${item.pegawai_nama})? Kwitansi Perjis yang terkait tidak ikut terhapus.`,
                            });
                            setShowDeleteModal(true);
                        }}
                        onPreview={handlePreviewSppd}
                        onPrint={(item) => {
                            setPrintState({ title: `Cetak SPPD ${item.nomor_sppd}`, url: item.pdf_url });
                            setShowPrintModal(true);
                        }}
                        onDownloadDocx={(item) => {
                            if (sppdTemplateState.activeCustomTemplateId === null) return;
                            const url = vroute('sppd.custom.docx', {
                                id: item.id,
                                template: sppdTemplateState.activeCustomTemplateId,
                            });
                            window.open(url, '_blank', 'noopener,noreferrer');
                        }}
                        onCreateKwitansiFromSppd={(item) => {
                            setEditPerjisData(null);
                            setPrefillSppdForPerjis(item);
                            setShowPerjisModal(true);
                        }}
                        onDownloadAll={handleDownloadAllSppd}
                    />
                ) : (
                    <TabKwitansiPerjis
                        activeVariantLabel={activeVariantLabel}
                        records={perjisList}
                        loading={loadingPerjis}
                        total={totalPerjis}
                        summary={perjisSummary}
                        years={years}
                        selectedYear={selectedYear}
                        onChangeYear={setSelectedYear}
                        search={searchPerjis}
                        onChangeSearch={setSearchPerjis}
                        startDate={startDate}
                        onChangeStartDate={setStartDate}
                        endDate={endDate}
                        onChangeEndDate={setEndDate}
                        canWrite={canWrite}
                        canManageTemplates={canManageTemplates}
                        templates={perjisTemplateState.templates}
                        selectedFormat={perjisTemplateState.selectedFormat}
                        onChangeFormat={perjisTemplateState.setSelectedFormat}
                        libreOfficeAvailable={perjisTemplateState.libreOfficeAvailable}
                        activeCustomTemplateId={perjisTemplateState.activeCustomTemplateId}
                        onOpenTemplateModal={() => setTemplateModalDocType('kwitansi_perjis')}
                        onCreate={() => {
                            setEditPerjisData(null);
                            setPrefillSppdForPerjis(null);
                            setShowPerjisModal(true);
                        }}
                        onEdit={(item) => {
                            setPrefillSppdForPerjis(null);
                            setEditPerjisData(item);
                            setShowPerjisModal(true);
                        }}
                        onDelete={(item) => {
                            setDeleteTarget({
                                kind: 'perjis',
                                id: item.id,
                                title: 'Hapus Kwitansi Perjis',
                                message: `Hapus Kwitansi Perjis atas nama ${item.peserta_nama} (${item.nomor_rincian})?`,
                            });
                            setShowDeleteModal(true);
                        }}
                        onPreview={handlePreviewPerjis}
                        onPrint={(item) => {
                            setPrintState({ title: `Cetak Kwitansi Perjis ${item.peserta_nama}`, url: item.pdf_url });
                            setShowPrintModal(true);
                        }}
                        onDownloadDocx={(item) => {
                            if (perjisTemplateState.activeCustomTemplateId === null) return;
                            const url = vroute('kwitansi-perjis.custom.docx', {
                                id: item.id,
                                template: perjisTemplateState.activeCustomTemplateId,
                            });
                            window.open(url, '_blank', 'noopener,noreferrer');
                        }}
                        onDownloadAll={handleDownloadAllPerjis}
                    />
                )}
            </div>

            <ModalFormSppd
                show={showSppdModal}
                onClose={() => setShowSppdModal(false)}
                onSuccess={(msg) => {
                    showToast(msg);
                    fetchSppds();
                }}
                editData={editSppdData}
                years={years}
                defaults={defaults}
                customTemplates={sppdTemplateState.templates}
                activeCustomTemplate={sppdTemplateState.activeCustomTemplate}
            />

            <ModalFormKwitansiPerjis
                show={showPerjisModal}
                onClose={() => {
                    setShowPerjisModal(false);
                    setPrefillSppdForPerjis(null);
                }}
                onSuccess={(msg, warning) => {
                    showToast(msg);
                    if (warning) {
                        showToast(warning, 'error');
                    }
                    fetchSppds();
                    fetchPerjis();
                    if (prefillSppdForPerjis) {
                        switchSubTab('kwitansi');
                    }
                }}
                editData={editPerjisData}
                prefillSppd={prefillSppdForPerjis}
                years={years}
                defaults={defaults}
                customTemplates={perjisTemplateState.templates}
                activeCustomTemplate={perjisTemplateState.activeCustomTemplate}
            />

            <ModalPreview
                show={showPreviewModal}
                onClose={() => setShowPreviewModal(false)}
                title={previewState.title}
                url={previewState.url}
                docxUrl={previewState.docxUrl}
            />

            <ModalPrintSettings
                show={showPrintModal}
                onClose={() => setShowPrintModal(false)}
                pdfUrl={printState.url}
                title={printState.title}
            />

            <ModalConfirmDelete
                show={showDeleteModal}
                onClose={() => setShowDeleteModal(false)}
                onConfirm={handleExecuteDelete}
                title={deleteTarget?.title}
                message={deleteTarget?.message}
            />

            {templateModalDocType && (
                <SpjTemplateModal
                    show={true}
                    onClose={() => setTemplateModalDocType(null)}
                    docType={templateModalDocType}
                    templates={activeTemplateState.templates}
                    variableCatalog={activeTemplateState.variableCatalog}
                    libreOfficeAvailable={activeTemplateState.libreOfficeAvailable}
                    canManage={canManageTemplates}
                    onTemplatesChanged={activeTemplateState.fetchTemplates}
                />
            )}
        </AuthenticatedLayout>
    );
}
