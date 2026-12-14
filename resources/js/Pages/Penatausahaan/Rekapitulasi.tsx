import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage, router } from '@inertiajs/react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import React, { useState, useEffect } from 'react';
import PrimaryButton from '@/Components/PrimaryButton';
import axios from 'axios';
import { format, isValid } from 'date-fns';
import { id } from 'date-fns/locale';
import PrintSettingsModal, { PrintSettings } from '@/Components/PrintSettingsModal';
import CheckStsModal from './Partials/CheckStsModal';
import TrkSaldoAwalModal from './Partials/TrkSaldoAwalModal';
import RekapPajakSettingModal, { RekapPajakSettings } from './Partials/RekapPajakSettingModal';
import PenerbitanCekModal, { PenerbitanCekSummary } from './Partials/PenerbitanCekModal';
import LaporanPenutupanKasTab, { LpkbReportData } from './Partials/LaporanPenutupanKasTab';
import BkuAuditModal from '@/Components/Ai/BkuAuditModal';
import { Sparkles, SlidersHorizontal, FileDown, FileCheck2 } from 'lucide-react';
import PageHeader from '@/Components/ui/PageHeader';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import DocKopSuratHeader from '@/Components/DocKopSuratHeader';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import MobileRekapitulasiView from '@/Components/Mobile/MobileRekapitulasiView';
import SpjTemplateSelector from '@/Components/SpjCustomTemplate/SpjTemplateSelector';
import SpjTemplateModal from '@/Components/SpjCustomTemplate/SpjTemplateModal';
import {
    SPJ_DOCUMENT_LABELS,
    SpjDocumentType,
    SpjSelectedFormat,
    parseSpjCustomTemplateId,
    resolveCanManageSpjTemplates,
    useSpjCustomTemplates,
} from '@/Components/SpjCustomTemplate/types';

interface RekapitulasiProps {
    auth: any;
    tahun?: string | number | null;
    bulan?: string | null;
    pajakSettings?: RekapPajakSettings;
    penerbitanCekSummary?: PenerbitanCekSummary;
}

const DEFAULT_PAJAK_SETTINGS: RekapPajakSettings = {
    nonaktifkan_pajak_bkp_tunai: false,
    nonaktifkan_pajak_bkp_bank: false,
    sesuaikan_setor_pajak_tanggal_belanja: false,
};

const DEFAULT_MONTH_NAMES = [
    'januari', 'februari', 'maret', 'april', 'mei', 'juni',
    'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
];

export default function Rekapitulasi({ auth, tahun: rawTahun, bulan: rawBulan, pajakSettings: initialPajakSettings, penerbitanCekSummary: initialPenerbitanCekSummary }: RekapitulasiProps) {
    const tahun = rawTahun ? String(rawTahun) : String(new Date().getFullYear());
    const bulan = (rawBulan ? String(rawBulan) : DEFAULT_MONTH_NAMES[new Date().getMonth()] || 'januari').toLowerCase();
    const pageProps = usePage<any>().props;
    const { variant = 'reguler' } = pageProps;
    const supportsArkas = variant !== 'bosda';
    const defaultSumberDana = variant === 'bosda' ? 'BOS Daerah' : variant === 'kinerja' ? 'BOSP Kinerja' : 'BOSP Reguler';
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWritePenatausahaan = canWriteModule('penatausahaan');
    const canWriteSts = canWriteModule('sts');
    const canCheckSts = canWritePenatausahaan && canWriteSts;
    const [activeTab, setActiveTab] = useState('bkp_bank');
    const activeDocType = activeTab as SpjDocumentType;
    const canManageTemplates = resolveCanManageSpjTemplates(pageProps, activeDocType);
    const {
        templates: activeTemplates,
        variableCatalog: activeVariableCatalog,
        libreOfficeAvailable,
        fetchTemplates: fetchActiveTemplates,
    } = useSpjCustomTemplates(activeDocType);
    const [selectedFormatsByTab, setSelectedFormatsByTab] = useState<Record<string, SpjSelectedFormat>>({});
    const [showTemplateModal, setShowTemplateModal] = useState(false);

    const activeSelectedFormat: SpjSelectedFormat = selectedFormatsByTab[activeTab] ?? 'default';
    const activeCustomTemplateId = parseSpjCustomTemplateId(activeSelectedFormat);

    const handleChangeActiveFormat = (nextFormat: SpjSelectedFormat) => {
        setSelectedFormatsByTab((prev) => ({ ...prev, [activeTab]: nextFormat }));
    };

    useEffect(() => {
        const currentId = parseSpjCustomTemplateId(selectedFormatsByTab[activeTab] ?? 'default');
        if (currentId !== null && activeTemplates.length > 0 && !activeTemplates.some((t) => t.id === currentId)) {
            setSelectedFormatsByTab((prev) => ({ ...prev, [activeTab]: 'default' }));
        }
    }, [activeTab, activeTemplates, selectedFormatsByTab]);
    const [showMobilePaperPreview, setShowMobilePaperPreview] = useState(false);
    const [bkuMode, setBkuMode] = useState<'sikas' | 'arkas'>('sikas');
    const isArkasMode = bkuMode === 'arkas';
    const [pajakSettings, setPajakSettings] = useState<RekapPajakSettings>(initialPajakSettings || DEFAULT_PAJAK_SETTINGS);
    const [showPajakSettingModal, setShowPajakSettingModal] = useState(false);
    const [pajakSettingsVersion, setPajakSettingsVersion] = useState(0);
    const [showPenerbitanCekModal, setShowPenerbitanCekModal] = useState(false);
    const [penerbitanCekSummary, setPenerbitanCekSummary] = useState<PenerbitanCekSummary>(
        initialPenerbitanCekSummary || { is_enabled: false, count: 0 },
    );
    const [penerbitanCekVersion, setPenerbitanCekVersion] = useState(0);
    const [penerbitanCekToast, setPenerbitanCekToast] = useState<string | null>(null);
    const activePajakSettingsCount =
        (pajakSettings.nonaktifkan_pajak_bkp_tunai ? 1 : 0) +
        (pajakSettings.nonaktifkan_pajak_bkp_bank ? 1 : 0) +
        (pajakSettings.sesuaikan_setor_pajak_tanggal_belanja ? 1 : 0);
    const [bkpBankData, setBkpBankData] = useState<any>(null);
    const [bkpPembantuData, setBkpPembantuData] = useState<any>(null);
    const [isLoading, setIsLoading] = useState(false);

    // Independent states for month selection
    const [bulanBank, setBulanBank] = useState(bulan);
    const [bulanPembantu, setBulanPembantu] = useState(bulan);

    const [bkpUmumData, setBkpUmumData] = useState<any>(null);
    const [bulanUmum, setBulanUmum] = useState(bulan);

    const [bkpPajakData, setBkpPajakData] = useState<any>(null);
    const [bulanPajak, setBulanPajak] = useState(bulan);

    const [bkpRobData, setBkpRobData] = useState<any>(null);
    const [bulanRob, setBulanRob] = useState(bulan);

    const [bkpRegData, setBkpRegData] = useState<any>(null);
    const [bulanReg, setBulanReg] = useState(bulan);
    const [showAiAuditModal, setShowAiAuditModal] = useState(false);
    const [auditStatusData, setAuditStatusData] = useState<any>(null);
    const [hasDeepSeekKey, setHasDeepSeekKey] = useState(false);
    const [auditTarget, setAuditTarget] = useState<{
        tabType: string;
        tabTitle: string;
        periodeType: 'bulanan' | 'tahapan' | 'tahunan';
        periodeKey: string;
        bulan?: string;
    }>({
        tabType: 'bkp_bank',
        tabTitle: 'BKP Bank (Buku Pembantu Bank)',
        periodeType: 'bulanan',
        periodeKey: bulan,
        bulan: bulan,
    });
    const [tabAuditScores, setTabAuditScores] = useState<Record<string, { compliance_score: number; status: string }>>({});

    const [bkpBaData, setBkpBaData] = useState<any>(null);
    const [bulanBa, setBulanBa] = useState(bulan);

    const [lpkbData, setLpkbData] = useState<LpkbReportData | null>(null);
    const [bulanLpkb, setBulanLpkb] = useState(bulan);

    const [realisasiData, setRealisasiData] = useState<any>(null);
    const [periodeRealisasi, setPeriodeRealisasi] = useState(bulan);
    const [jenisLaporanRealisasi, setJenisLaporanRealisasi] = useState('bulanan');

    const [bhpData, setBhpData] = useState<any>(null);
    const [periodeBhp, setPeriodeBhp] = useState(bulan);
    const [jenisLaporanBhp, setJenisLaporanBhp] = useState('bulanan');

    const [bhmData, setBhmData] = useState<any>(null);
    const [periodeBhm, setPeriodeBhm] = useState(bulan);
    const [jenisLaporanBhm, setJenisLaporanBhm] = useState('bulanan');

    const [rekRealisasiData, setRekRealisasiData] = useState<any>(null);
    const [faseRekRealisasi, setFaseRekRealisasi] = useState('Tahunan');
    const [showPrintRekRealisasiModal, setShowPrintRekRealisasiModal] = useState(false);

    const [showPrintModal, setShowPrintModal] = useState(false);
    const [showPrintBkpTunaiModal, setShowPrintBkpTunaiModal] = useState(false);
    const [showPrintBkpUmumModal, setShowPrintBkpUmumModal] = useState(false);
    const [showPrintBkpPajakModal, setShowPrintBkpPajakModal] = useState(false);
    const [showPrintBkpRobModal, setShowPrintBkpRobModal] = useState(false);
    const [showPrintBkpRegModal, setShowPrintBkpRegModal] = useState(false);
    const [showPrintBkpBaModal, setShowPrintBkpBaModal] = useState(false);
    const [showPrintLpkbModal, setShowPrintLpkbModal] = useState(false);
    const [showPrintRealisasiModal, setShowPrintRealisasiModal] = useState(false);
    const [showPrintBhpModal, setShowPrintBhpModal] = useState(false);
    const [showPrintBhmModal, setShowPrintBhmModal] = useState(false);
    const [showCheckStsModal, setShowCheckStsModal] = useState(false);
    const [showTrkSaldoAwalModal, setShowTrkSaldoAwalModal] = useState(false);

    const monthList = [
        'januari', 'februari', 'maret', 'april', 'mei', 'juni',
        'juli', 'agustus', 'september', 'oktober', 'november', 'desember'
    ];

    useEffect(() => {
        if (activeTab === 'bkp_bank' && tahun && bulanBank) {
            fetchBkpBankData();
        } else if (activeTab === 'bkp_pembantu' && tahun && bulanPembantu) {
            fetchBkpPembantuData();
        } else if (activeTab === 'bkp_umum' && tahun && bulanUmum) {
            fetchBkpUmumData();
        } else if (activeTab === 'bkp_pajak' && tahun && bulanPajak) {
            fetchBkpPajakData();
        } else if (activeTab === 'rob' && tahun && bulanRob) {
            fetchBkpRobData();
        } else if (activeTab === 'reg' && tahun && bulanReg) {
            fetchBkpRegData();
        } else if (activeTab === 'ba' && tahun && bulanBa) {
            fetchBkpBaData();
        } else if (activeTab === 'lpkb' && tahun && bulanLpkb) {
            fetchLpkbData();
        } else if (activeTab === 'realisasi' && tahun) {
            // Re-fetch only if relevant params change.
            fetchRealisasiData();
        } else if (activeTab === 'rek_realisasi' && tahun) {
            fetchRekRealisasiData();
        } else if (activeTab === 'bhp' && tahun) {
            fetchBhpData();
        } else if (activeTab === 'bhm' && tahun) {
            fetchBhmData();
        }
    }, [activeTab, bkuMode, pajakSettingsVersion, penerbitanCekVersion, tahun, bulanBank, bulanPembantu, bulanUmum, bulanPajak, bulanRob, bulanReg, bulanBa, bulanLpkb, periodeRealisasi, jenisLaporanRealisasi, faseRekRealisasi, periodeBhp, jenisLaporanBhp, periodeBhm, jenisLaporanBhm]);

    useEffect(() => {
        if (!penerbitanCekToast) return;
        const timer = window.setTimeout(() => setPenerbitanCekToast(null), 3500);
        return () => window.clearTimeout(timer);
    }, [penerbitanCekToast]);

    // Fetch AI Audit status when active tab or period scope changes
    useEffect(() => {
        fetchAuditStatusForCurrentTab();
    }, [
        activeTab,
        tahun,
        bulanBank,
        bulanPembantu,
        bulanUmum,
        bulanPajak,
        bulanRob,
        bulanReg,
        bulanBa,
        periodeRealisasi,
        jenisLaporanRealisasi,
        faseRekRealisasi,
        periodeBhp,
        jenisLaporanBhp,
        periodeBhm,
        jenisLaporanBhm
    ]);

    const fetchRealisasiData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.realisasi.data', {
                tahun,
                periode: periodeRealisasi,
                jenis_laporan: jenisLaporanRealisasi
            }));
            if (response.data.success) {
                setRealisasiData(response.data);
            }
        } catch (error) {
            console.error("Error fetching Realisasi data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBhpData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bhp.data', {
                tahun,
                periode: periodeBhp,
                jenis_laporan: jenisLaporanBhp,
                bku_mode: bkuMode
            }));
            if (response.data.success) {
                setBhpData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BHP data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBhmData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bhm.data', {
                tahun,
                periode: periodeBhm,
                jenis_laporan: jenisLaporanBhm,
                bku_mode: bkuMode
            }));
            if (response.data.success) {
                setBhmData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BHM data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchRekRealisasiData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.realisasi.rekening', { tahun, fase: faseRekRealisasi }));
            if (response.data.success) {
                setRekRealisasiData(response.data.data);
            }
        } catch (error) {
            console.error("Error fetching Rek Realisasi data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBkpBaData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.ba.data', { tahun, bulan: bulanBa }));
            if (response.data.success) {
                setBkpBaData(response.data);
            }
        } catch (error) {
            console.error("Error fetching Berita Acara data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchLpkbData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.lpkb.data', { tahun, bulan: bulanLpkb }));
            if (response.data.success) {
                setLpkbData(response.data.data);
            }
        } catch (error) {
            console.error('Error fetching Laporan Penutupan Kas Bulanan data:', error);
            setLpkbData(null);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBkpRegData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bkp-reg.data', { tahun, bulan: bulanReg }));
            if (response.data.success) {
                setBkpRegData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP Reg data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const getAuditParamsForTab = (tab: string) => {
        switch (tab) {
            case 'bkp_bank':
                return {
                    tabType: 'bkp_bank',
                    tabTitle: 'BKP Bank (Buku Pembantu Bank)',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanBank || bulan || 'januari').toLowerCase(),
                    bulan: bulanBank || bulan,
                };
            case 'bkp_pembantu':
                return {
                    tabType: 'bkp_pembantu',
                    tabTitle: 'BKP Pembantu Kas (Tunai)',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanPembantu || bulan || 'januari').toLowerCase(),
                    bulan: bulanPembantu || bulan,
                };
            case 'bkp_umum':
                return {
                    tabType: 'bkp_umum',
                    tabTitle: 'Buku Kas Umum (BKU)',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanUmum || bulan || 'januari').toLowerCase(),
                    bulan: bulanUmum || bulan,
                };
            case 'bkp_pajak':
                return {
                    tabType: 'bkp_pajak',
                    tabTitle: 'Buku Pembantu Pajak',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanPajak || bulan || 'januari').toLowerCase(),
                    bulan: bulanPajak || bulan,
                };
            case 'rob':
                return {
                    tabType: 'rob',
                    tabTitle: 'Rincian Objek Belanja (ROB)',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanRob || bulan || 'januari').toLowerCase(),
                    bulan: bulanRob || bulan,
                };
            case 'reg':
                return {
                    tabType: 'reg',
                    tabTitle: 'Register Penutupan Kas',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanReg || bulan || 'januari').toLowerCase(),
                    bulan: bulanReg || bulan,
                };
            case 'ba':
                return {
                    tabType: 'ba',
                    tabTitle: 'Berita Acara Pemeriksaan Kas',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanBa || bulan || 'januari').toLowerCase(),
                    bulan: bulanBa || bulan,
                };
            case 'lpkb':
                return {
                    tabType: 'lpkb',
                    tabTitle: 'Laporan Penutupan Kas Bulanan',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulanLpkb || bulan || 'januari').toLowerCase(),
                    bulan: bulanLpkb || bulan,
                };
            case 'realisasi': {
                const pType: 'bulanan' | 'tahapan' | 'tahunan' = jenisLaporanRealisasi === 'bulanan' ? 'bulanan' : (jenisLaporanRealisasi === 'tahap' ? 'tahapan' : 'tahunan');
                let pKey = 'tahunan';
                if (pType === 'bulanan') {
                    pKey = (periodeRealisasi || bulan || 'januari').toLowerCase();
                } else if (pType === 'tahapan') {
                    pKey = (periodeRealisasi?.toLowerCase() === 'tahap 2') ? 'tahap_2' : 'tahap_1';
                }
                return {
                    tabType: 'realisasi',
                    tabTitle: 'Laporan Realisasi Penggunaan Dana BOSP',
                    periodeType: pType,
                    periodeKey: pKey,
                    bulan: pType === 'bulanan' ? (periodeRealisasi || bulan) : 'januari',
                };
            }
            case 'rek_realisasi': {
                const pType: 'bulanan' | 'tahapan' | 'tahunan' = faseRekRealisasi === 'Tahunan' ? 'tahunan' : 'tahapan';
                const pKey = faseRekRealisasi === 'Tahap 2' ? 'tahap_2' : (faseRekRealisasi === 'Tahunan' ? 'tahunan' : 'tahap_1');
                return {
                    tabType: 'rek_realisasi',
                    tabTitle: 'Rekapitulasi Realisasi (LK-2)',
                    periodeType: pType,
                    periodeKey: pKey,
                    bulan: 'januari',
                };
            }
            case 'bhp': {
                const pType: 'bulanan' | 'tahapan' | 'tahunan' = jenisLaporanBhp === 'bulanan' ? 'bulanan' : (jenisLaporanBhp === 'tahap' ? 'tahapan' : 'tahunan');
                let pKey = 'tahunan';
                if (pType === 'bulanan') {
                    pKey = (periodeBhp || bulan || 'januari').toLowerCase();
                } else if (pType === 'tahapan') {
                    pKey = (periodeBhp?.toLowerCase() === 'tahap 2') ? 'tahap_2' : 'tahap_1';
                }
                return {
                    tabType: 'bhp',
                    tabTitle: 'Buku Pembantu Barang Habis Pakai (BHP)',
                    periodeType: pType,
                    periodeKey: pKey,
                    bulan: pType === 'bulanan' ? (periodeBhp || bulan) : 'januari',
                };
            }
            case 'bhm': {
                const pType: 'bulanan' | 'tahapan' | 'tahunan' = jenisLaporanBhm === 'bulanan' ? 'bulanan' : (jenisLaporanBhm === 'tahap' ? 'tahapan' : 'tahunan');
                let pKey = 'tahunan';
                if (pType === 'bulanan') {
                    pKey = (periodeBhm || bulan || 'januari').toLowerCase();
                } else if (pType === 'tahapan') {
                    pKey = (periodeBhm?.toLowerCase() === 'tahap 2') ? 'tahap_2' : 'tahap_1';
                }
                return {
                    tabType: 'bhm',
                    tabTitle: 'Buku Inventaris Barang Modal / Aset (BHM)',
                    periodeType: pType,
                    periodeKey: pKey,
                    bulan: pType === 'bulanan' ? (periodeBhm || bulan) : 'januari',
                };
            }
            default:
                return {
                    tabType: tab,
                    tabTitle: 'Pra-Audit Forensik AI',
                    periodeType: 'bulanan' as const,
                    periodeKey: (bulan || 'januari').toLowerCase(),
                    bulan: bulan || 'januari',
                };
        }
    };

    const fetchAuditStatusForCurrentTab = async (targetTab?: string) => {
        const tab = targetTab || activeTab;
        const params = getAuditParamsForTab(tab);
        try {
            const response = await axios.get(vroute('api.bku-audit.status'), {
                params: {
                    tahun,
                    tab_type: params.tabType,
                    periode_type: params.periodeType,
                    periode_key: params.periodeKey,
                    bulan: params.bulan,
                }
            });
            if (response.data.success) {
                setHasDeepSeekKey(response.data.has_api_key);
                if (response.data.audit) {
                    const audit = response.data.audit;
                    setTabAuditScores(prev => ({
                        ...prev,
                        [`${params.tabType}_${params.periodeKey}`]: {
                            compliance_score: audit.compliance_score,
                            status: audit.findings?.length === 0 ? 'clean' : (audit.compliance_score >= 85 ? 'good' : 'warning')
                        }
                    }));
                    if (tab === activeTab) {
                        setAuditStatusData(audit);
                    }
                } else {
                    if (tab === activeTab) {
                        setAuditStatusData(null);
                    }
                }
            }
        } catch (error) {
            console.error("Error fetching AI audit status:", error);
        }
    };

    const handleOpenAuditModal = (tab: string) => {
        const params = getAuditParamsForTab(tab);
        setAuditTarget(params);
        setShowAiAuditModal(true);
    };

    const renderAuditButton = (tab: string) => {
        const params = getAuditParamsForTab(tab);
        const scoreData = tabAuditScores[`${params.tabType}_${params.periodeKey}`];

        return (
            <button
                type="button"
                onClick={() => handleOpenAuditModal(tab)}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 bg-gradient-to-r from-purple-600 via-indigo-600 to-indigo-700 hover:from-purple-700 hover:to-indigo-800 text-white rounded-md font-bold text-xs uppercase tracking-wider shadow-sm transition transform hover:-translate-y-0.5 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2"
                title={`Jalankan Pra-Audit AI Forensik untuk ${params.tabTitle}`}
            >
                <Sparkles className="w-4 h-4 text-purple-200" />
                <span>Pra-Audit AI (DeepSeek-R1)</span>
                {scoreData && (
                    <span className={`ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-black ${
                        scoreData.compliance_score >= 85
                            ? 'bg-emerald-400 text-emerald-950'
                            : (scoreData.compliance_score >= 60 ? 'bg-amber-300 text-amber-950' : 'bg-rose-400 text-rose-950')
                    }`}>
                        {scoreData.compliance_score}/100
                    </span>
                )}
            </button>
        );
    };

    const fetchBkpRobData = async () => {
        setIsLoading(true);
        try {
            console.log("Fetching ROB Data for:", { tahun, bulan: bulanRob, bku_mode: bkuMode });
            const response = await axios.get(vroute('api.bkp-rob.data', { tahun, bulan: bulanRob, bku_mode: bkuMode }));
            console.log("ROB Data Response:", response.data);
            if (response.data.success) {
                setBkpRobData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP ROB data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBkpBankData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bkp-bank.data', { tahun, bulan: bulanBank, bku_mode: bkuMode }));
            if (response.data.success) {
                setBkpBankData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP Bank data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBkpPembantuData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bkp-pembantu.data', { tahun, bulan: bulanPembantu, bku_mode: bkuMode }));
            if (response.data.success) {
                setBkpPembantuData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP Pembantu data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    const fetchBkpUmumData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bkp-umum.data', { tahun, bulan: bulanUmum, bku_mode: bkuMode }));
            if (response.data.success) {
                setBkpUmumData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP Umum data:", error);
        } finally {
            setIsLoading(false);
        }
    };



    const fetchBkpPajakData = async () => {
        setIsLoading(true);
        try {
            const response = await axios.get(vroute('api.bkp-pajak.data', { tahun, bulan: bulanPajak, bku_mode: bkuMode }));
            if (response.data.success) {
                setBkpPajakData(response.data);
            }
        } catch (error) {
            console.error("Error fetching BKP Pajak data:", error);
        } finally {
            setIsLoading(false);
        }
    };

    // Format Currency Helper
    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('id-ID', {
            style: 'decimal',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }).format(amount);
    };

    const tabs = [
        { id: 'bkp_bank', label: 'BKP Bank' },
        { id: 'bkp_pembantu', label: 'BKP Pembantu' },
        { id: 'bkp_umum', label: 'BKP Umum' },
        { id: 'bkp_pajak', label: 'BKP Pajak' },
        { id: 'rob', label: 'ROB' },
        { id: 'reg', label: 'REG' },
        { id: 'ba', label: 'Berita Acara' },
        { id: 'lpkb', label: 'Laporan Penutupan Kas' },
        { id: 'realisasi', label: 'Realisasi' },
        { id: 'rek_realisasi', label: 'Rek. Realisasi' },
        { id: 'bhp', label: 'BHP' },
        { id: 'bhm', label: 'BHM' }
    ];

    const buildCustomTemplateUrl = (
        docType: SpjDocumentType,
        templateId: number,
        format: 'pdf' | 'docx',
        overrides?: { bulan?: string; periode?: string; jenis_laporan?: string; fase?: string },
    ) => {
        const routeName = format === 'docx' ? 'rekapitulasi.custom.docx' : 'rekapitulasi.custom.pdf';
        const baseParams: Record<string, any> = {
            type: docType,
            template: templateId,
            tahun,
            bku_mode: bkuMode,
        };

        if (docType === 'rek_realisasi') {
            baseParams.fase = overrides?.fase || faseRekRealisasi;
        } else if (docType === 'realisasi') {
            baseParams.periode = overrides?.periode || periodeRealisasi;
            baseParams.jenis_laporan = overrides?.jenis_laporan || jenisLaporanRealisasi;
        } else if (docType === 'bhp') {
            baseParams.periode = overrides?.periode || periodeBhp;
            baseParams.jenis_laporan = overrides?.jenis_laporan || jenisLaporanBhp;
        } else if (docType === 'bhm') {
            baseParams.periode = overrides?.periode || periodeBhm;
            baseParams.jenis_laporan = overrides?.jenis_laporan || jenisLaporanBhm;
        } else {
            const monthByTab: Record<string, string> = {
                bkp_bank: bulanBank,
                bkp_pembantu: bulanPembantu,
                bkp_umum: bulanUmum,
                bkp_pajak: bulanPajak,
                rob: bulanRob,
                reg: bulanReg,
                ba: bulanBa,
                lpkb: bulanLpkb,
            };
            baseParams.bulan = overrides?.bulan || monthByTab[docType] || bulan;
        }

        return vroute(routeName, baseParams);
    };

    const getCustomTemplateIdForTab = (tabId: string): number | null =>
        parseSpjCustomTemplateId(selectedFormatsByTab[tabId] ?? 'default');

    const handleDownloadCustomDocxForActiveTab = () => {
        if (activeCustomTemplateId === null) return;
        const url = buildCustomTemplateUrl(activeDocType, activeCustomTemplateId, 'docx');
        window.open(url, '_blank');
    };

    const handlePrintCustomPdfForActiveTab = () => {
        if (activeCustomTemplateId === null) return;
        const url = buildCustomTemplateUrl(activeDocType, activeCustomTemplateId, 'pdf');
        window.open(url, '_blank');
    };

    const handleExportExcelBkpBank = () => {
        const url = vroute('bkp-bank.excel', {
            tahun,
            bulan: bulanBank,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpBank = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bkp_bank');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('bkp_bank', customId, 'pdf', { bulan: settings.period || bulanBank }), '_blank');
            return;
        }
        const url = vroute('bkp-bank.cetak', {
            tahun,
            bulan: settings.period || bulanBank, // Use period from settings or fallback
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handleExportExcelBkpTunai = () => {
        const url = vroute('bkp-pembantu.excel', {
            tahun: tahun,
            bulan: bulanPembantu,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpPembantu = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bkp_pembantu');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('bkp_pembantu', customId, 'pdf', { bulan: settings.period || bulanPembantu }), '_blank');
            return;
        }
        const url = vroute('bkp-pembantu.cetak', {
            tahun,
            bulan: settings.period || bulanPembantu,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handleExportExcelBkpUmum = () => {
        const url = vroute('bkp-umum.excel', {
            tahun: tahun,
            bulan: bulanUmum,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpUmum = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bkp_umum');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('bkp_umum', customId, 'pdf', { bulan: settings.period || bulanUmum }), '_blank');
            return;
        }
        const url = vroute('bkp-umum.cetak', {
            tahun,
            bulan: settings.period || bulanUmum,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintRekRealisasi = () => {
        const customId = getCustomTemplateIdForTab('rek_realisasi');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('rek_realisasi', customId, 'pdf', { fase: faseRekRealisasi }), '_blank');
            return;
        }
        const url = vroute('rek-realisasi.cetak', {
            tahun: tahun,
            fase: faseRekRealisasi
        });
        window.open(url, '_blank');
    };

    const handleExportExcelBkpPajak = () => {
        const url = vroute('bkp-pajak.excel', {
            tahun: tahun,
            bulan: bulanPajak,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpPajak = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bkp_pajak');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('bkp_pajak', customId, 'pdf', { bulan: settings.period || bulanPajak }), '_blank');
            return;
        }
        const url = vroute('bkp-pajak.cetak', {
            tahun,
            bulan: settings.period || bulanPajak,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpRob = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('rob');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('rob', customId, 'pdf', { bulan: settings.period || bulanRob }), '_blank');
            return;
        }
        const url = vroute('bkp-rob.cetak', {
            tahun,
            bulan: settings.period || bulanRob,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBkpReg = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('reg');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('reg', customId, 'pdf', { bulan: settings.period || bulanReg }), '_blank');
            return;
        }
        const url = vroute('bkp-reg.cetak', {
            tahun,
            bulan: settings.period || bulanReg,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize
        });
        window.open(url, '_blank');
    };

    const handlePrintBa = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('ba');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('ba', customId, 'pdf', { bulan: settings.period || bulanBa }), '_blank');
            return;
        }
        const url = vroute('ba.cetak', {
            tahun,
            bulan: settings.period || bulanBa,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize
        });
        window.open(url, '_blank');
    };

    const handlePrintLpkb = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('lpkb');
        if (customId !== null) {
            window.open(buildCustomTemplateUrl('lpkb', customId, 'pdf', { bulan: settings.period || bulanLpkb }), '_blank');
            return;
        }
        const url = vroute('lpkb.cetak', {
            tahun,
            bulan: settings.period || bulanLpkb,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
        });
        window.open(url, '_blank');
    };

    const handlePrintRealisasi = (settings: PrintSettings) => {
        let jenis = 'bulanan';
        if (settings.period === 'Tahunan') jenis = 'tahunan';
        else if (settings.period?.startsWith?.('Tahap')) jenis = 'tahap';

        const customId = getCustomTemplateIdForTab('realisasi');
        if (customId !== null) {
            window.open(
                buildCustomTemplateUrl('realisasi', customId, 'pdf', {
                    periode: settings.period || periodeRealisasi,
                    jenis_laporan: jenis,
                }),
                '_blank',
            );
            return;
        }

        const url = vroute('realisasi.cetak', {
            tahun,
            periode: settings.period || periodeRealisasi,
            jenis_laporan: jenis,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize
        });
        window.open(url, '_blank');
    };

    const handlePrintBhp = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bhp');
        if (customId !== null) {
            window.open(
                buildCustomTemplateUrl('bhp', customId, 'pdf', {
                    periode: periodeBhp,
                    jenis_laporan: jenisLaporanBhp,
                }),
                '_blank',
            );
            return;
        }
        const url = vroute('bhp.cetak', {
            tahun,
            periode: periodeBhp,
            jenis_laporan: jenisLaporanBhp,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const handlePrintBhm = (settings: PrintSettings) => {
        const customId = getCustomTemplateIdForTab('bhm');
        if (customId !== null) {
            window.open(
                buildCustomTemplateUrl('bhm', customId, 'pdf', {
                    periode: periodeBhm,
                    jenis_laporan: jenisLaporanBhm,
                }),
                '_blank',
            );
            return;
        }
        const url = vroute('bhm.cetak', {
            tahun,
            periode: periodeBhm,
            jenis_laporan: jenisLaporanBhm,
            paperSize: settings.paperSize,
            orientation: settings.orientation,
            fontSize: settings.fontSize,
            bku_mode: bkuMode
        });
        window.open(url, '_blank');
    };

    const toTitleMonth = (val?: string | null) => {
        const clean = (val || bulan || 'januari').toLowerCase();
        return clean.charAt(0).toUpperCase() + clean.slice(1);
    };

    const getCurrentMobileMonth = (): string => {
        switch (activeTab) {
            case 'bkp_bank': return toTitleMonth(bulanBank);
            case 'bkp_pembantu': return toTitleMonth(bulanPembantu);
            case 'bkp_umum': return toTitleMonth(bulanUmum);
            case 'bkp_pajak': return toTitleMonth(bulanPajak);
            case 'rob': return toTitleMonth(bulanRob);
            case 'reg': return toTitleMonth(bulanReg);
            case 'ba': return toTitleMonth(bulanBa);
            case 'lpkb': return toTitleMonth(bulanLpkb);
            case 'realisasi': return toTitleMonth(periodeRealisasi);
            case 'bhp': return toTitleMonth(periodeBhp);
            case 'bhm': return toTitleMonth(periodeBhm);
            default: return toTitleMonth(bulan);
        }
    };

    const handleMobileMonthChange = (titleMonth: string) => {
        const lower = titleMonth.toLowerCase();
        switch (activeTab) {
            case 'bkp_bank': setBulanBank(lower); break;
            case 'bkp_pembantu': setBulanPembantu(lower); break;
            case 'bkp_umum': setBulanUmum(lower); break;
            case 'bkp_pajak': setBulanPajak(lower); break;
            case 'rob': setBulanRob(lower); break;
            case 'reg': setBulanReg(lower); break;
            case 'ba': setBulanBa(lower); break;
            case 'lpkb': setBulanLpkb(lower); break;
            case 'realisasi': setPeriodeRealisasi(lower); break;
            case 'bhp': setPeriodeBhp(lower); break;
            case 'bhm': setPeriodeBhm(lower); break;
        }
    };

    const currentMobileJenisLaporan =
        activeTab === 'realisasi'
            ? jenisLaporanRealisasi
            : activeTab === 'bhp'
                ? jenisLaporanBhp
                : activeTab === 'bhm'
                    ? jenisLaporanBhm
                    : 'bulanan';

    const handleMobileJenisLaporanChange = (newJenis: string) => {
        const nextPeriode = newJenis === 'bulanan' ? bulan : (newJenis === 'tahap' ? 'Tahap 1' : '');
        if (activeTab === 'realisasi') {
            setJenisLaporanRealisasi(newJenis);
            setPeriodeRealisasi(nextPeriode);
        } else if (activeTab === 'bhp') {
            setJenisLaporanBhp(newJenis);
            setPeriodeBhp(nextPeriode);
        } else if (activeTab === 'bhm') {
            setJenisLaporanBhm(newJenis);
            setPeriodeBhm(nextPeriode);
        }
    };

    const currentMobilePeriodeRange =
        activeTab === 'realisasi'
            ? periodeRealisasi
            : activeTab === 'bhp'
                ? periodeBhp
                : activeTab === 'bhm'
                    ? periodeBhm
                    : bulan;

    const handleMobilePeriodeRangeChange = (val: string) => {
        if (activeTab === 'realisasi') setPeriodeRealisasi(val);
        else if (activeTab === 'bhp') setPeriodeBhp(val);
        else if (activeTab === 'bhm') setPeriodeBhm(val);
    };

    const handleMobilePrintCurrentTab = () => {
        switch (activeTab) {
            case 'bkp_bank': setShowPrintModal(true); break;
            case 'bkp_pembantu': setShowPrintBkpTunaiModal(true); break;
            case 'bkp_umum': setShowPrintBkpUmumModal(true); break;
            case 'bkp_pajak': setShowPrintBkpPajakModal(true); break;
            case 'rob': setShowPrintBkpRobModal(true); break;
            case 'reg': setShowPrintBkpRegModal(true); break;
            case 'ba': setShowPrintBkpBaModal(true); break;
            case 'lpkb': setShowPrintLpkbModal(true); break;
            case 'realisasi': setShowPrintRealisasiModal(true); break;
            case 'rek_realisasi': handlePrintRekRealisasi(); break;
            case 'bhp': setShowPrintBhpModal(true); break;
            case 'bhm': setShowPrintBhmModal(true); break;
        }
    };

    const handleMobileExportExcelCurrentTab = () => {
        switch (activeTab) {
            case 'bkp_bank': handleExportExcelBkpBank(); break;
            case 'bkp_pembantu': handleExportExcelBkpTunai(); break;
            case 'bkp_umum': handleExportExcelBkpUmum(); break;
            case 'bkp_pajak': handleExportExcelBkpPajak(); break;
        }
    };

    const normalizedMobileAuditScores: Record<string, { compliance_score: number; status: string }> = {};
    tabs.forEach((t) => {
        const params = getAuditParamsForTab(t.id);
        const found = tabAuditScores[`${params.tabType}_${params.periodeKey}`];
        if (found) {
            normalizedMobileAuditScores[t.id] = found;
        }
    });

    return (
        <AuthenticatedLayout>
            <Head title="Rekapan BKU" />

            {penerbitanCekToast && (
                <div className="fixed right-5 top-5 z-50 flex items-center gap-2 rounded-2xl border border-emerald-200 bg-white/95 px-4 py-3 text-[12px] font-bold text-emerald-700 shadow-lg backdrop-blur dark:border-emerald-400/30 dark:bg-slate-900/95 dark:text-emerald-300">
                    <FileCheck2 className="h-4 w-4 shrink-0" />
                    <span>{penerbitanCekToast}</span>
                </div>
            )}

            {/* Android / Mobile Finora View (< md) */}
            <MobileRekapitulasiView
                tahun={tahun}
                tabs={tabs}
                activeTab={activeTab}
                onTabChange={setActiveTab}
                bkuMode={bkuMode}
                onToggleBkuMode={() => setBkuMode((prev) => (prev === 'sikas' ? 'arkas' : 'sikas'))}
                onOpenPajakSettings={canWritePenatausahaan ? () => setShowPajakSettingModal(true) : undefined}
                activePajakSettingsCount={activePajakSettingsCount}
                supportsArkas={supportsArkas}
                isLoading={isLoading}
                currentMonthValue={getCurrentMobileMonth()}
                onChangeCurrentMonth={handleMobileMonthChange}
                jenisLaporan={currentMobileJenisLaporan}
                onChangeJenisLaporan={handleMobileJenisLaporanChange}
                periodeRange={currentMobilePeriodeRange}
                onChangePeriodeRange={handleMobilePeriodeRangeChange}
                faseRekRealisasi={faseRekRealisasi}
                onChangeFaseRekRealisasi={setFaseRekRealisasi}
                bkpBankData={bkpBankData}
                bkpPembantuData={bkpPembantuData}
                bkpUmumData={bkpUmumData}
                bkpPajakData={bkpPajakData}
                bkpRobData={bkpRobData}
                bkpRegData={bkpRegData}
                bkpBaData={bkpBaData}
                lpkbData={lpkbData}
                onLpkbNomorSaved={(nextNomor, isCustom) => {
                    setLpkbData((prev) =>
                        prev
                            ? {
                                  ...prev,
                                  nomor_surat: nextNomor,
                                  nomor_surat_is_custom: isCustom,
                              }
                            : prev,
                    );
                }}
                realisasiData={realisasiData}
                rekRealisasiData={rekRealisasiData}
                bhpData={bhpData}
                bhmData={bhmData}
                tabAuditScores={normalizedMobileAuditScores}
                onOpenAiAudit={() => handleOpenAuditModal(activeTab)}
                onOpenCheckSaldoAwal={canWritePenatausahaan ? () => setShowTrkSaldoAwalModal(true) : undefined}
                onOpenCheckSts={canCheckSts ? () => setShowCheckStsModal(true) : undefined}
                onPrintCurrentTab={handleMobilePrintCurrentTab}
                onExportExcelCurrentTab={
                    ['bkp_bank', 'bkp_pembantu', 'bkp_umum', 'bkp_pajak'].includes(activeTab)
                        ? handleMobileExportExcelCurrentTab
                        : undefined
                }
                showPaperPreview={showMobilePaperPreview}
                onTogglePaperPreview={() => setShowMobilePaperPreview((prev) => !prev)}
                customTemplates={activeTemplates}
                selectedTemplateFormat={activeSelectedFormat}
                onChangeTemplateFormat={handleChangeActiveFormat}
                onOpenTemplateModal={() => setShowTemplateModal(true)}
                canManageTemplates={canManageTemplates}
                libreOfficeAvailable={libreOfficeAvailable}
                onDownloadCustomDocx={activeCustomTemplateId !== null ? handleDownloadCustomDocxForActiveTab : undefined}
            />

            <div className={showMobilePaperPreview ? 'mt-4 space-y-4 pb-24 md:mt-0 md:pb-0' : 'space-y-4'}>
                <PageHeader
                    className="hidden animate-rise md:flex"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Penatausahaan' },
                        { label: 'Rekapan BKU' },
                    ]}
                    title="Rekapan Buku Kas"
                    badge={
                        supportsArkas ? (
                            <StatusBadge tone={isArkasMode ? 'violet' : 'info'}>
                                {isArkasMode ? 'BKU ARKAS' : 'BKU SIKAS'}
                            </StatusBadge>
                        ) : (
                            <StatusBadge tone="info">{defaultSumberDana.toUpperCase()}</StatusBadge>
                        )
                    }
                    subtitle="Rekap Buku Kas Pembantu"
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {supportsArkas && (
                                <button
                                    type="button"
                                    onClick={() => setBkuMode((prev) => (prev === 'sikas' ? 'arkas' : 'sikas'))}
                                    className={`inline-flex items-center gap-2 rounded-2xl border px-4 py-2.5 text-[11.5px] font-bold shadow-sm transition-all duration-200 hover:-translate-y-0.5 ${
                                        isArkasMode
                                            ? 'border-lime-400 bg-lime-400 text-slate-950 shadow-lime'
                                            : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                    </svg>
                                    {isArkasMode ? 'Lihat BKU SIKAS' : 'Lihat BKU Arkas'}
                                </button>
                            )}
                            {canWritePenatausahaan && (
                                <button
                                    type="button"
                                    onClick={() => setShowPenerbitanCekModal(true)}
                                    className={`inline-flex items-center gap-2 rounded-2xl border px-4 py-2.5 text-[11.5px] font-bold shadow-sm transition-all duration-200 hover:-translate-y-0.5 ${
                                        penerbitanCekSummary.is_enabled
                                            ? 'border-emerald-300 bg-pastel-mint text-emerald-800 hover:bg-emerald-100/80 dark:border-emerald-400/30 dark:bg-emerald-500/15 dark:text-emerald-200 dark:hover:bg-emerald-500/20'
                                            : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <FileCheck2 className="h-4 w-4" />
                                    <span>Penerbitan Cek</span>
                                    {penerbitanCekSummary.is_enabled && penerbitanCekSummary.count > 0 && (
                                        <span className="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-emerald-600 px-1.5 text-[10px] font-extrabold text-white dark:bg-emerald-400 dark:text-slate-950">
                                            {penerbitanCekSummary.count}
                                        </span>
                                    )}
                                </button>
                            )}
                            {canWritePenatausahaan && (
                                <button
                                    type="button"
                                    onClick={() => setShowPajakSettingModal(true)}
                                    className={`inline-flex items-center gap-2 rounded-2xl border px-4 py-2.5 text-[11.5px] font-bold shadow-sm transition-all duration-200 hover:-translate-y-0.5 ${
                                        activePajakSettingsCount > 0
                                            ? 'border-brand-300 bg-pastel-lavender text-brand-700 hover:bg-brand-100/80 dark:border-brand-400/30 dark:bg-brand-500/15 dark:text-brand-200 dark:hover:bg-brand-500/20'
                                            : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <SlidersHorizontal className="h-4 w-4" />
                                    <span>Setting Pajak</span>
                                    {activePajakSettingsCount > 0 && (
                                        <span className="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-brand-600 px-1.5 text-[10px] font-extrabold text-white dark:bg-brand-400 dark:text-slate-950">
                                            {activePajakSettingsCount}
                                        </span>
                                    )}
                                </button>
                            )}
                        </div>
                    }
                />

                <div className="hidden animate-rise md:block" style={{ animationDelay: '60ms' }}>
                    <div className="sikas-card p-2">
                        {/* Tabs */}
                        <div className="no-scrollbar flex items-center gap-1 overflow-x-auto p-0.5">
                            {tabs.map(tab => (
                                <button
                                    key={tab.id}
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[11px] font-bold transition-all duration-200 ${activeTab === tab.id
                                            ? 'bg-slate-900 text-white shadow-pill dark:bg-white dark:text-slate-900'
                                            : 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white'
                                        }`}
                                >
                                    {activeTab === tab.id && <span className="h-1.5 w-1.5 rounded-full bg-lime-300" />}
                                    {tab.label}
                                </button>
                            ))}
                        </div>

                        {/* Bar Format Template Word Kustom untuk Tab Aktif */}
                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-2 pt-2.5 dark:border-white/10">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                    Format {SPJ_DOCUMENT_LABELS[activeDocType]}:
                                </span>
                                <SpjTemplateSelector
                                    docType={activeDocType}
                                    templates={activeTemplates}
                                    selectedFormat={activeSelectedFormat}
                                    onChangeFormat={handleChangeActiveFormat}
                                    onOpenModal={() => setShowTemplateModal(true)}
                                    canManage={canManageTemplates}
                                    libreOfficeAvailable={libreOfficeAvailable}
                                    compact
                                />
                            </div>

                            {activeCustomTemplateId !== null && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={handleDownloadCustomDocxForActiveTab}
                                        className="inline-flex items-center gap-1.5 rounded-2xl border border-sky-200 bg-sky-50 px-3 py-1.5 text-[11px] font-extrabold text-sky-700 shadow-sm transition hover:-translate-y-0.5 hover:bg-sky-100 dark:border-sky-400/25 dark:bg-sky-500/15 dark:text-sky-300 dark:hover:bg-sky-500/20"
                                    >
                                        <FileDown className="h-3.5 w-3.5" />
                                        <span>Unduh Word (.docx)</span>
                                    </button>
                                    {libreOfficeAvailable && (
                                        <button
                                            type="button"
                                            onClick={handlePrintCustomPdfForActiveTab}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3 py-1.5 text-[11px] font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950 dark:hover:bg-lime-300"
                                        >
                                            <span>Cetak PDF Kustom</span>
                                        </button>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                <div className={showMobilePaperPreview ? 'animate-rise' : 'hidden animate-rise md:block'} style={{ animationDelay: '120ms' }}>
                    <div className="sikas-card p-3 sm:p-5">

                        {/* Content Area */}
                        {activeTab === 'bkp_bank' && (
                            <div className="space-y-5 animate-rise">
                                {/* Control Bar - 2 Baris Terstruktur */}
                                <div className="rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] space-y-3">
                                    {/* Baris 1: Filter Bulan & Aksi Dokumen Output */}
                                    <div className="flex flex-col sm:flex-row justify-between items-center gap-4">
                                        <div className="flex items-center gap-3 w-full sm:w-auto">
                                            <ModernMonthSelector
                                                label="Pilih Bulan"
                                                sheetTitle="Pilih Bulan BKP Bank"
                                                value={toTitleMonth(bulanBank)}
                                                onChange={(m) => setBulanBank(m.toLowerCase())}
                                                loading={isLoading}
                                            />
                                        </div>

                                        <div className="flex items-center gap-2 w-full sm:w-auto justify-end">
                                            <button
                                                onClick={handleExportExcelBkpBank}
                                                className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200 bg-pastel-mint px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/15"
                                            >
                                                <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                </svg>
                                                Export Excel
                                            </button>

                                            <button
                                                onClick={() => setShowPrintModal(true)}
                                                className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3.5 py-2 text-[11px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                                            >
                                                <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                                </svg>
                                                CETAK BKP BANK
                                            </button>
                                        </div>
                                    </div>

                                    {/* Baris 2: Alat Pemeriksaan & Validasi Kas Bank (AI, Saldo Awal, STS) */}
                                    <div className="flex flex-col items-start justify-between gap-3 border-t border-slate-200/70 pt-3 dark:border-white/10 md:flex-row md:items-center">
                                        <div className="flex items-center gap-2 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                            <span className="inline-block h-2 w-2 rounded-full bg-brand-500"></span>
                                            <span>Alat Pemeriksaan & Validasi Kas Bank:</span>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2 w-full md:w-auto justify-start md:justify-end">
                                            {renderAuditButton('bkp_bank')}

                                            {canWritePenatausahaan && (
                                                <button
                                                    onClick={() => setShowTrkSaldoAwalModal(true)}
                                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-amber-300/60 bg-pastel-amber px-3.5 py-2 text-[11px] font-extrabold text-amber-700 transition hover:-translate-y-0.5 hover:bg-amber-100 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-300"
                                                >
                                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    {bkpBankData?.data?.is_trk_saldo_awal_year ? 'Update Check Saldo Awal' : 'Check Saldo Awal'}
                                                </button>
                                            )}

                                            {canCheckSts && (
                                                <button
                                                    onClick={() => setShowCheckStsModal(true)}
                                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200 bg-pastel-mint px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/15"
                                                >
                                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    {bkpBankData?.data?.has_sts_year ? 'Update Check STS' : 'Check STS'}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                </div>

                                <PrintSettingsModal
                                    show={showPrintModal}
                                    onClose={() => setShowPrintModal(false)}
                                    onPrint={handlePrintBkpBank}
                                    title="Cetak BKP Bank"
                                    includePeriodFilters={true} // Enable filter
                                    initialPeriod={bulanBank} // Set default
                                />

                                <CheckStsModal
                                    show={canCheckSts && showCheckStsModal}
                                    onClose={() => setShowCheckStsModal(false)}
                                    currentBulan={bulanBank}
                                    currentTahun={tahun}
                                    onSuccess={() => {
                                        fetchBkpBankData();
                                    }}
                                />

                                <TrkSaldoAwalModal
                                    show={canWritePenatausahaan && showTrkSaldoAwalModal}
                                    onClose={() => setShowTrkSaldoAwalModal(false)}
                                    tahun={tahun}
                                    onSuccess={() => {
                                        fetchBkpBankData();
                                    }}
                                />

                                {/* Report Paper */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    <div className="min-w-[900px]">
                                        <DocKopSuratHeader docKey="bku_bkp_bank" />
                                        {/* Report Header */}
                                        <div className="text-center mb-8">
                                            <h2 className="text-lg font-bold uppercase underline underline-offset-4 text-gray-900 dark:text-gray-100">BUKU KAS PEMBANTU BANK</h2>
                                            <h3 className="text-sm font-bold uppercase mt-1 text-gray-900 dark:text-gray-100">BULAN : {bulanBank.toUpperCase()} TAHUN : {tahun}</h3>
                                        </div>

                                        {/* Metadata */}
                                        <div className="grid grid-cols-[150px_10px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200 font-medium">
                                            <div>NPSN</div>
                                            <div>:</div>
                                            <div>{bkpBankData?.sekolah?.npsn || '-'}</div>

                                            <div>Nama Sekolah</div>
                                            <div>:</div>
                                            <div>{bkpBankData?.sekolah?.nama_sekolah || '-'}</div>

                                            <div>Desa/Kecamatan</div>
                                            <div>:</div>
                                            <div>{bkpBankData?.sekolah?.kelurahan_desa || '-'} / {bkpBankData?.sekolah?.kecamatan || '-'}</div>

                                            <div>Kabupaten / Kota</div>
                                            <div>:</div>
                                            <div>{bkpBankData?.sekolah?.kabupaten || '-'}</div>

                                            <div>Provinsi</div>
                                            <div>:</div>
                                            <div>{bkpBankData?.sekolah?.provinsi || '-'}</div>

                                            <div>Sumber Dana</div>
                                            <div>:</div>
                                            <div>{defaultSumberDana}</div>
                                        </div>

                                        {/* Table */}
                                        <table className="w-full border-collapse border border-gray-800 dark:border-gray-500 text-xs sm:text-sm">
                                            <thead>
                                                <tr className="bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white font-bold text-center">
                                                    <th className="border border-gray-600 p-2 w-24">TANGGAL</th>
                                                    <th className="border border-gray-600 p-2 w-32">KODE REKENING</th>
                                                    <th className="border border-gray-600 p-2 w-24">NO. BUKTI</th>
                                                    <th className="border border-gray-600 p-2">URAIAN</th>
                                                    <th className="border border-gray-600 p-2 w-32">PENERIMAAN</th>
                                                    <th className="border border-gray-600 p-2 w-32">PENGELUARAN</th>
                                                    <th className="border border-gray-600 p-2 w-32">SALDO</th>
                                                </tr>
                                                <tr className="bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-gray-300 text-center font-semibold">
                                                    <td className="border border-gray-600 p-1">1</td>
                                                    <td className="border border-gray-600 p-1">2</td>
                                                    <td className="border border-gray-600 p-1">3</td>
                                                    <td className="border border-gray-600 p-1">4</td>
                                                    <td className="border border-gray-600 p-1">5</td>
                                                    <td className="border border-gray-600 p-1">6</td>
                                                    <td className="border border-gray-600 p-1">7</td>
                                                </tr>
                                            </thead>
                                            <tbody className="text-gray-900 dark:text-gray-100">
                                                {isLoading ? (
                                                    <tr>
                                                        <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500">
                                                            Memuat data...
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    (() => {
                                                        const items = bkpBankData?.items || [];
                                                        const hasSaldoAwalTahunLalu = bkpBankData?.data?.has_saldo_awal_tahun_lalu;

                                                        // Determine Starting Row Data
                                                        let startLabel = '';
                                                        let startBalance = Number(bkpBankData?.data?.saldo_awal || 0);

                                                        const idx = monthList.indexOf(bulanBank.toLowerCase());

                                                        if (hasSaldoAwalTahunLalu && idx !== 0) {
                                                            const monthName = idx !== -1 ? monthList[idx].charAt(0).toUpperCase() + monthList[idx].slice(1) : '';
                                                            startLabel = `Saldo Awal ${monthName} ${tahun}`;
                                                        } else {
                                                            // Logic for "Saldo Bank Bulan ..." (Previous Month)
                                                            if (idx === 0) {
                                                                startLabel = "Saldo Bank Bulan Desember " + (parseInt(tahun) - 1);
                                                            } else {
                                                                startLabel = "Saldo Bank Bulan " + monthList[idx - 1].charAt(0).toUpperCase() + monthList[idx - 1].slice(1) + " " + tahun;
                                                            }
                                                        }

                                                        let runningBalance = startBalance;

                                                        return (
                                                            <>
                                                                {/* Dynamic Header Row */}
                                                                <tr>
                                                                    <td className="border border-gray-600 p-2 text-center">
                                                                        01-{(() => {
                                                                            const monthMap: { [key: string]: string } = {
                                                                                'januari': '01', 'februari': '02', 'maret': '03', 'april': '04',
                                                                                'mei': '05', 'juni': '06', 'juli': '07', 'agustus': '08',
                                                                                'september': '09', 'oktober': '10', 'november': '11', 'desember': '12'
                                                                            };
                                                                            return monthMap[bulanBank.toLowerCase()] || '01';
                                                                        })()}-{tahun}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2"></td>
                                                                    <td className="border border-gray-600 p-2"></td>
                                                                    <td className="border border-gray-600 p-2 font-medium">
                                                                        {startLabel}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {/* Jika Saldo Awal Tahun Lalu, nilai sudah masuk di saldo_awal backend, tampilkan di sini jika mau, atau sembunyikan sesuai PDF? 
                                                                            PDF logic: shows number_format($report['data']['saldo_awal']..). 
                                                                            So we show it.
                                                                        */}
                                                                        {formatCurrency(startBalance)}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">0</td>
                                                                    <td className="border border-gray-600 p-2 text-right font-bold">
                                                                        {formatCurrency(startBalance)}
                                                                    </td>
                                                                </tr>

                                                                {/* Transactions */}
                                                                {items.length === 0 ? (
                                                                    <tr>
                                                                        <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500 italic">
                                                                            Tidak ada transaksi bulan ini
                                                                        </td>
                                                                    </tr>
                                                                ) : (
                                                                    items.map((item: any, index: number) => {
                                                                        const penerimaan = Number(item.penerimaan || 0);
                                                                        const pengeluaran = Number(item.pengeluaran || 0);
                                                                        runningBalance = runningBalance + penerimaan - pengeluaran;

                                                                        return (
                                                                            <tr key={index} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                                <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                                    {format(new Date(item.tanggal), 'dd-MM-yyyy')}
                                                                                </td>
                                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">{item.kode_rekening || ''}</td>
                                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">{item.no_bukti || ''}</td>
                                                                                <td className="border border-gray-600 p-2">{item.uraian_opsional ? item.uraian_opsional : item.uraian}</td>
                                                                                <td className="border border-gray-600 p-2 text-right">
                                                                                    {penerimaan > 0 ? formatCurrency(penerimaan) : '0'}
                                                                                </td>
                                                                                <td className="border border-gray-600 p-2 text-right">
                                                                                    {pengeluaran > 0 ? formatCurrency(pengeluaran) : '0'}
                                                                                </td>
                                                                                <td className="border border-gray-600 p-2 text-right font-medium">
                                                                                    {formatCurrency(runningBalance)}
                                                                                </td>
                                                                            </tr>
                                                                        );
                                                                    })
                                                                )}
                                                                {/* Footer Totals */}
                                                                <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-gray-900 dark:text-gray-100">
                                                                    <td colSpan={4} className="border border-gray-600 p-2 uppercase">Jumlah</td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {(() => {
                                                                            const items = bkpBankData?.items || [];
                                                                            const saldoAwal = Number(bkpBankData?.data?.saldo_awal || 0);
                                                                            const totalPenerimaanItems = items.reduce((acc: number, item: any) => acc + Number(item.penerimaan || 0), 0);
                                                                            return formatCurrency(saldoAwal + totalPenerimaanItems);
                                                                        })()}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {(() => {
                                                                            const items = bkpBankData?.items || [];
                                                                            const totalPengeluaranItems = items.reduce((acc: number, item: any) => acc + Number(item.pengeluaran || 0), 0);
                                                                            return formatCurrency(totalPengeluaranItems);
                                                                        })()}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {(() => {
                                                                            const items = bkpBankData?.items || [];
                                                                            const saldoAwal = Number(bkpBankData?.data?.saldo_awal || 0);
                                                                            const totalPenerimaanItems = items.reduce((acc: number, item: any) => acc + Number(item.penerimaan || 0), 0);
                                                                            const totalPengeluaranItems = items.reduce((acc: number, item: any) => acc + Number(item.pengeluaran || 0), 0);
                                                                            const totalPenerimaan = saldoAwal + totalPenerimaanItems;
                                                                            return formatCurrency(totalPenerimaan - totalPengeluaranItems);
                                                                        })()}
                                                                    </td>
                                                                </tr>
                                                            </>
                                                        );
                                                    })()
                                                )}

                                            </tbody>
                                        </table>

                                        {/* Closing Text */}
                                        <div className="mt-8 text-gray-800 dark:text-gray-200 text-sm">
                                            <p className="mb-2">
                                                {(() => {
                                                    // Determine closing date (Last date of month or Today if current month is open? Assuming last date for report)
                                                    const monthIndex = monthList.indexOf(bulanBank.toLowerCase());
                                                    let dateObj;
                                                    if (monthIndex !== -1 && tahun) {
                                                        dateObj = new Date(parseInt(tahun), monthIndex + 1, 0); // Last day
                                                    } else {
                                                        dateObj = new Date();
                                                    }

                                                    // Safety check
                                                    if (!isValid(dateObj)) dateObj = new Date();

                                                    const hari = format(dateObj, 'EEEE', { locale: id });
                                                    const tanggal = format(dateObj, 'd MMMM yyyy', { locale: id });

                                                    return `Pada hari ini ${hari}, ${tanggal}, Buku Kas Bank Ditutup dengan keadaan/posisi buku sebagai berikut :`;
                                                })()}
                                            </p>
                                            <p className="font-bold">
                                                Saldo Bank : Rp. {(() => {
                                                    const items = bkpBankData?.items || [];
                                                    const saldoAwal = Number(bkpBankData?.data?.saldo_awal || 0);
                                                    const totalPenerimaanItems = items.reduce((acc: number, item: any) => acc + Number(item.penerimaan || 0), 0);
                                                    const totalPengeluaranItems = items.reduce((acc: number, item: any) => acc + Number(item.pengeluaran || 0), 0);
                                                    const totalPenerimaan = saldoAwal + totalPenerimaanItems;
                                                    return formatCurrency(totalPenerimaan - totalPengeluaranItems);
                                                })()}
                                            </p>
                                        </div>

                                        {/* Signatures */}
                                        <div className="mt-16 flex justify-between px-8 text-center text-sm text-gray-900 dark:text-gray-100">
                                            <div>
                                                <p className="mb-24">Menyetujui,<br />Kepala Sekolah</p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpBankData?.kepala_sekolah?.nama || '.........................'}
                                                </p>
                                                <p>{bkpBankData?.kepala_sekolah?.jenis_nip || 'NIP'}. {bkpBankData?.kepala_sekolah?.nip || '.........................'}</p>
                                            </div>
                                            <div>
                                                <p className="mb-24">
                                                    Kec. {bkpBankData?.sekolah?.kecamatan || '................'}, {(() => {
                                                        const monthIndex = monthList.indexOf(bulanBank.toLowerCase());
                                                        let dateObj;
                                                        if (monthIndex !== -1 && tahun) {
                                                            dateObj = new Date(parseInt(tahun), monthIndex + 1, 0);
                                                        } else {
                                                            dateObj = new Date();
                                                        }
                                                        if (!isValid(dateObj)) dateObj = new Date();
                                                        return format(dateObj, 'd MMMM yyyy', { locale: id });
                                                    })()}
                                                    <br />Bendahara,
                                                </p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpBankData?.bendahara?.nama || '.........................'}
                                                </p>
                                                <p>{bkpBankData?.bendahara?.jenis_nip || 'NIP'}. {bkpBankData?.bendahara?.nip || '.........................'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}





                        {activeTab === 'bkp_umum' && (
                            <div className="space-y-5 animate-rise">
                                {/* Control Bar */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4 w-full md:w-auto">
                                        <ModernMonthSelector
                                            label="Pilih Bulan"
                                            sheetTitle="Pilih Bulan BKP Umum"
                                            value={toTitleMonth(bulanUmum)}
                                            onChange={(m) => setBulanUmum(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="mt-4 md:mt-0 flex flex-wrap gap-2">
                                        {renderAuditButton('bkp_umum')}
                                        <button
                                            onClick={handleExportExcelBkpUmum}
                                            className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200 bg-pastel-mint px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/15"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            Export Excel
                                        </button>
                                        <button
                                            onClick={() => setShowPrintBkpUmumModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3.5 py-2 text-[11px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            CETAK BKU UMUM
                                        </button>
                                    </div>
                                </div>
                                <PrintSettingsModal
                                    show={showPrintBkpUmumModal}
                                    onClose={() => setShowPrintBkpUmumModal(false)}
                                    onPrint={handlePrintBkpUmum}
                                    title="Cetak BKU Umum"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanUmum}
                                />

                                {/* Report Paper */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    <div className="min-w-[900px]">
                                        <DocKopSuratHeader docKey="bku_bkp_umum" />
                                        {/* Report Header */}
                                        <div className="text-center mb-8">
                                            <h2 className="text-lg font-bold uppercase underline underline-offset-4 text-gray-900 dark:text-gray-100">BUKU KAS UMUM</h2>
                                            <h3 className="text-sm font-bold uppercase mt-1 text-gray-900 dark:text-gray-100">BULAN : {bulanUmum.toUpperCase()} TAHUN : {tahun}</h3>
                                        </div>

                                        {/* Metadata */}
                                        <div className="grid grid-cols-[150px_10px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200 font-medium">
                                            <div>Nama Sekolah</div>
                                            <div>:</div>
                                            <div>{bkpUmumData?.sekolah?.nama_sekolah || '-'}</div>

                                            <div>Desa / Kecamatan</div>
                                            <div>:</div>
                                            <div>{bkpUmumData?.sekolah?.kelurahan_desa || '-'} / {bkpUmumData?.sekolah?.kecamatan || '-'}</div>

                                            <div>Kabupaten</div>
                                            <div>:</div>
                                            <div>{bkpUmumData?.sekolah?.kabupaten || '-'}</div>

                                            <div>Provinsi</div>
                                            <div>:</div>
                                            <div>{bkpUmumData?.sekolah?.provinsi || '-'}</div>
                                        </div>

                                        {/* Table */}
                                        <table className="w-full border-collapse border border-gray-800 dark:border-gray-500 text-xs sm:text-sm">
                                            <thead>
                                                <tr className="bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white font-bold text-center">
                                                    <th className="border border-gray-600 p-2 w-24">Tanggal</th>
                                                    <th className="border border-gray-600 p-2 w-32">Kode Rekening</th>
                                                    <th className="border border-gray-600 p-2 w-24">No. Bukti</th>
                                                    <th className="border border-gray-600 p-2">Uraian</th>
                                                    <th className="border border-gray-600 p-2 w-32">Penerimaan (Kredit)</th>
                                                    <th className="border border-gray-600 p-2 w-32">Pengeluaran (Debet)</th>
                                                    <th className="border border-gray-600 p-2 w-32">Saldo</th>
                                                </tr>
                                            </thead>
                                            <tbody className="text-gray-900 dark:text-gray-100">
                                                {isLoading ? (
                                                    <tr>
                                                        <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500">
                                                            Memuat data...
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    (() => {
                                                        const items = bkpUmumData?.items || [];
                                                        const saldoAwalBank = Number(bkpUmumData?.data?.saldo_awal_bank ?? bkpUmumData?.data?.saldo_awal ?? 0);
                                                        const saldoAwalTunai = Number(bkpUmumData?.data?.saldo_awal_tunai ?? 0);
                                                        let runningBalance = saldoAwalBank + saldoAwalTunai;

                                                        const monthMap: { [key: string]: string } = {
                                                            'januari': '01', 'februari': '02', 'maret': '03', 'april': '04',
                                                            'mei': '05', 'juni': '06', 'juli': '07', 'agustus': '08',
                                                            'september': '09', 'oktober': '10', 'november': '11', 'desember': '12'
                                                        };
                                                        const m = monthMap[bulanUmum.toLowerCase()] || '01';
                                                        const tanggalAwal = `01-${m}-${tahun}`;

                                                        const monthNames = ['januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
                                                        const idx = monthNames.indexOf(bulanUmum.toLowerCase());
                                                        const prevLabel = idx === 0
                                                            ? `Desember ${parseInt(tahun) - 1}`
                                                            : idx > 0
                                                                ? `${monthNames[idx - 1].charAt(0).toUpperCase() + monthNames[idx - 1].slice(1)} ${tahun}`
                                                                : `${bulanUmum.charAt(0).toUpperCase() + bulanUmum.slice(1)} ${tahun}`;

                                                        const uraianSaldoBank = bkpUmumData?.data?.uraian_saldo_awal_bank || `Saldo Bank Bulan ${prevLabel}`;
                                                        const uraianSaldoTunai = bkpUmumData?.data?.uraian_saldo_awal_tunai || `Saldo Tunai Bulan ${prevLabel}`;

                                                        const renderedRows = [];

                                                        // ALWAYS ADD SALDO AWAL BANK & TUNAI ROWS (ARKAS-ALIGNED)
                                                        renderedRows.push(
                                                            <tr key="saldo-awal-bank" className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                    {tanggalAwal}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 font-medium">
                                                                    {uraianSaldoBank}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-right">
                                                                    {formatCurrency(saldoAwalBank)}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-right text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 text-right font-medium">
                                                                    {formatCurrency(saldoAwalBank)}
                                                                </td>
                                                            </tr>
                                                        );

                                                        renderedRows.push(
                                                            <tr key="saldo-awal-tunai" className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                    {tanggalAwal}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 text-center text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 font-medium">
                                                                    {uraianSaldoTunai}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-right">
                                                                    {formatCurrency(saldoAwalTunai)}
                                                                </td>
                                                                <td className="border border-gray-600 p-2 text-right text-gray-600">-</td>
                                                                <td className="border border-gray-600 p-2 text-right font-medium">
                                                                    {formatCurrency(saldoAwalBank + saldoAwalTunai)}
                                                                </td>
                                                            </tr>
                                                        );

                                                        if (items.length === 0) {
                                                            renderedRows.push(
                                                                <tr key="empty">
                                                                    <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500 italic">
                                                                        Tidak ada transaksi bulan ini
                                                                    </td>
                                                                </tr>
                                                            );
                                                            return renderedRows;
                                                        }

                                                        const transactionRows = items.map((item: any, index: number) => {
                                                            const penerimaan = Number(item.penerimaan || 0);
                                                            const pengeluaran = Number(item.pengeluaran || 0);

                                                            // Correctly update running balance
                                                            runningBalance = runningBalance + penerimaan - pengeluaran;

                                                            return (
                                                                <tr key={index} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                    <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                        {/* Format date properly */}
                                                                        {format(new Date(item.tanggal), 'dd-MM-yyyy')}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-center text-gray-600">
                                                                        {item.kode_rekening !== '-' ? item.kode_rekening : ''}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-center text-gray-600">
                                                                        {item.no_bukti !== '-' ? item.no_bukti : ''}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2">{item.uraian}</td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {penerimaan > 0 ? formatCurrency(penerimaan) : '-'}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {pengeluaran > 0 ? formatCurrency(pengeluaran) : '-'}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right font-medium">
                                                                        {formatCurrency(runningBalance)}
                                                                    </td>
                                                                </tr>
                                                            );
                                                        });

                                                        return [...renderedRows, ...transactionRows];
                                                    })()
                                                )}

                                                {/* Footer Totals */}
                                                <tr className="bg-gray-300 dark:bg-gray-600 font-bold text-gray-900 dark:text-gray-100">
                                                    <td colSpan={4} className="border border-gray-600 p-2 text-center">Jumlah Penutupan</td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpUmumData?.data?.total_penerimaan || 0)}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpUmumData?.data?.total_pengeluaran || 0)}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpUmumData?.data?.saldo_akhir || 0)}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        {/* Closing Text */}
                                        <div className="mt-8 text-gray-800 dark:text-gray-200 text-sm">
                                            <p className="mb-4">
                                                {(() => {
                                                    const monthIndex = monthList.indexOf(bulanUmum.toLowerCase());
                                                    let dateObj;
                                                    if (monthIndex !== -1 && tahun) {
                                                        dateObj = new Date(parseInt(tahun), monthIndex + 1, 0); // Last day
                                                    } else {
                                                        dateObj = new Date();
                                                    }
                                                    if (!isValid(dateObj)) dateObj = new Date();

                                                    const hari = format(dateObj, 'EEEE', { locale: id });
                                                    const tanggal = format(dateObj, 'd MMMM yyyy', { locale: id });

                                                    return `Pada hari ini, ${hari}, tanggal ${tanggal} Buku Kas Umum ditutup dengan keadaan/posisi sebagai berikut :`;
                                                })()}
                                            </p>

                                            <div className="max-w-xl pl-4 space-y-1">
                                                <div className="flex justify-between">
                                                    <span>Saldo Buku Kas Umum :</span>
                                                    <span className="font-bold">Rp. {formatCurrency(bkpUmumData?.data?.saldo_bku || 0)}</span>
                                                </div>
                                                <div className="flex justify-between">
                                                    <span>Saldo Bank :</span>
                                                    <span className="font-bold">Rp. {formatCurrency(bkpUmumData?.data?.saldo_bank || 0)}</span>
                                                </div>
                                                {/* <div className="pl-6 flex justify-between text-xs">
                                                    <span>1. Dana Sekolah :</span>
                                                    <span className="font-bold underline dotted">Rp. {formatCurrency(bkpUmumData?.data?.dana_sekolah || 0)}</span>
                                                </div>
                                                <div className="pl-6 flex justify-between text-xs">
                                                    <span>2. Dana BOSP :</span>
                                                    <span className="font-bold underline dotted">Rp. {formatCurrency(bkpUmumData?.data?.dana_bosp || 0)}</span>
                                                </div> */}
                                                <div className="flex justify-between">
                                                    <span>Saldo Kas Tunai :</span>
                                                    <span className="font-bold">Rp. {formatCurrency(bkpUmumData?.data?.saldo_tunai || 0)}</span>
                                                </div>
                                                <div className="flex justify-between pt-2 border-t border-gray-400 font-bold">
                                                    <span>Jumlah :</span>
                                                    <span>Rp. {formatCurrency(bkpUmumData?.data?.saldo_bku || 0)}</span>
                                                </div>
                                            </div>
                                        </div>

                                        {/* Signatures */}
                                        <div className="mt-16 flex justify-between px-8 text-center text-sm text-gray-900 dark:text-gray-100">
                                            <div>
                                                <p className="mb-24">Mengetahui,<br />Kepala Sekolah</p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpUmumData?.kepala_sekolah?.nama || '.........................'}
                                                </p>
                                                <p>{bkpUmumData?.kepala_sekolah?.jenis_nip || 'NIP'}. {bkpUmumData?.kepala_sekolah?.nip || '.........................'}</p>
                                            </div>
                                            <div>
                                                <p className="mb-24">
                                                    Kec. {bkpUmumData?.sekolah?.kecamatan || '................'}, {(() => {
                                                        const monthIndex = monthList.indexOf(bulanUmum.toLowerCase());
                                                        let dateObj;
                                                        if (monthIndex !== -1 && tahun) {
                                                            dateObj = new Date(parseInt(tahun), monthIndex + 1, 0);
                                                        } else {
                                                            dateObj = new Date();
                                                        }
                                                        if (!isValid(dateObj)) dateObj = new Date();
                                                        return format(dateObj, 'd MMMM yyyy', { locale: id });
                                                    })()}
                                                    <br />Bendahara,
                                                </p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpUmumData?.bendahara?.nama || '.........................'}
                                                </p>
                                                <p>{bkpUmumData?.bendahara?.jenis_nip || 'NIP'}. {bkpUmumData?.bendahara?.nip || '.........................'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}
                        {activeTab === 'bkp_pajak' && (
                            <div className="space-y-5 animate-rise">
                                {/* Control Bar */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4 w-full md:w-auto">
                                        <ModernMonthSelector
                                            label="Pilih Bulan"
                                            sheetTitle="Pilih Bulan BKP Pajak"
                                            value={toTitleMonth(bulanPajak)}
                                            onChange={(m) => setBulanPajak(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="mt-4 md:mt-0 flex flex-wrap gap-2">
                                        {renderAuditButton('bkp_pajak')}
                                        <button
                                            onClick={handleExportExcelBkpPajak}
                                            className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200 bg-pastel-mint px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/15"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            Export Excel
                                        </button>
                                        <button
                                            onClick={() => setShowPrintBkpPajakModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3.5 py-2 text-[11px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            CETAK BKP PAJAK
                                        </button>
                                    </div>
                                </div>

                                <PrintSettingsModal
                                    show={showPrintBkpPajakModal}
                                    onClose={() => setShowPrintBkpPajakModal(false)}
                                    onPrint={handlePrintBkpPajak}
                                    title="Cetak BKP Pajak"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanPajak}
                                />

                                {/* Report Paper */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    <div className="min-w-[1000px]">
                                        <DocKopSuratHeader docKey="bku_bkp_pajak" />
                                        {/* Report Header */}
                                        <div className="text-center mb-8">
                                            <h2 className="text-lg font-bold uppercase text-gray-900 dark:text-gray-100">BUKU PEMBANTU PAJAK</h2>
                                            <h3 className="text-sm font-bold uppercase mt-1 text-gray-900 dark:text-gray-100">BULAN : {bulanPajak.toUpperCase()} {tahun}</h3>
                                        </div>

                                        {/* Metadata */}
                                        <div className="grid grid-cols-[150px_10px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200 font-medium">
                                            <div>NPSN</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.npsn || '-'}</div>

                                            <div>Nama Sekolah</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.nama_sekolah || '-'}</div>

                                            <div>Desa / Kelurahan</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.kelurahan_desa || '-'}</div>

                                            <div>Kecamatan</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.kecamatan || '-'}</div>

                                            <div>Kabupaten / Kota</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.kabupaten_kota || '-'}</div>

                                            <div>Provinsi</div>
                                            <div>:</div>
                                            <div>{bkpPajakData?.data?.sekolah?.provinsi || '-'}</div>

                                            <div>Sumber Dana</div>
                                            <div>:</div>
                                            <div>{defaultSumberDana}</div>
                                        </div>

                                        {/* Table */}
                                        <table className="w-full border-collapse border border-gray-800 dark:border-gray-500 text-xs sm:text-sm">
                                            <thead>
                                                <tr className="bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white font-bold text-center">
                                                    <th className="border border-gray-600 p-2 w-24">Tanggal</th>
                                                    <th className="border border-gray-600 p-2 w-24">No. Kode</th>
                                                    <th className="border border-gray-600 p-2 w-32">No. Buku</th>
                                                    <th className="border border-gray-600 p-2">Uraian</th>
                                                    <th className="border border-gray-600 p-2 w-20">PPN</th>
                                                    <th className="border border-gray-600 p-2 w-20">PPh 21</th>
                                                    <th className="border border-gray-600 p-2 w-20">PPh 22</th>
                                                    <th className="border border-gray-600 p-2 w-20">PPh 23</th>
                                                    <th className="border border-gray-600 p-2 w-20">PB 1</th>
                                                    <th className="border border-gray-600 p-2 w-24">JML</th>
                                                    <th className="border border-gray-600 p-2 w-24">Pengeluaran (Kredit)</th>
                                                    <th className="border border-gray-600 p-2 w-24">Saldo</th>
                                                </tr>
                                            </thead>
                                            <tbody className="text-gray-900 dark:text-gray-100">
                                                {/* Saldo Awal Row */}
                                                <tr>
                                                    <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                        1-{(() => {
                                                            const monthMap: { [key: string]: string } = {
                                                                'januari': '1', 'februari': '2', 'maret': '3', 'april': '4',
                                                                'mei': '5', 'juni': '6', 'juli': '7', 'agustus': '8',
                                                                'september': '9', 'oktober': '10', 'november': '11', 'desember': '12'
                                                            };
                                                            return monthMap[bulanPajak.toLowerCase()] || '1';
                                                        })()}-{tahun}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 font-medium">Saldo awal bulan</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-center">-</td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {bkpPajakData?.data?.saldo_awal !== undefined 
                                                            ? new Intl.NumberFormat('id-ID').format(bkpPajakData.data.saldo_awal) 
                                                            : '0'}
                                                    </td>
                                                </tr>

                                                {isLoading ? (
                                                    <tr>
                                                        <td colSpan={12} className="border border-gray-600 p-8 text-center text-gray-500">
                                                            Memuat data...
                                                        </td>
                                                    </tr>
                                                ) : bkpPajakData?.items && bkpPajakData.items.length > 0 ? (
                                                    bkpPajakData.items.map((item: any, index: number) => (
                                                        <tr key={index} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                            <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                {format(new Date(item.tanggal), 'dd-MM-yyyy')}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-center">
                                                                {item.no_kode || '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-center text-xs">
                                                                {item.no_buku || '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2">
                                                                {item.uraian}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.ppn > 0 ? formatCurrency(item.ppn) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.pph21 > 0 ? formatCurrency(item.pph21) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.pph22 > 0 ? formatCurrency(item.pph22) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.pph23 > 0 ? formatCurrency(item.pph23) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.pb1 > 0 ? formatCurrency(item.pb1) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right font-medium">
                                                                {item.jumlah > 0 ? formatCurrency(item.jumlah) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {item.pengeluaran > 0 ? formatCurrency(item.pengeluaran) : '-'}
                                                            </td>
                                                            <td className="border border-gray-600 p-2 text-right">
                                                                {formatCurrency(item.saldo)}
                                                            </td>
                                                        </tr>
                                                    ))
                                                ) : (
                                                    <tr>
                                                        <td colSpan={12} className="border border-gray-600 p-8 text-center text-gray-500 italic">
                                                            Tidak ada transaksi pajak bulan ini
                                                        </td>
                                                    </tr>
                                                )}

                                                {/* Footer Totals */}
                                                <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-gray-900 dark:text-gray-100">
                                                    <td colSpan={4} className="border border-gray-600 p-2 text-center uppercase">Jumlah Penutupan</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pajak?.ppn || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pajak?.pph21 || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pajak?.pph22 || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pajak?.pph23 || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pajak?.pb1 || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_penerimaan || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.total_pengeluaran || 0)}</td>
                                                    <td className="border border-gray-600 p-2 text-right">{formatCurrency(bkpPajakData?.data?.saldo_akhir || 0)}</td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        {/* Signatures */}
                                        <div className="mt-16 flex justify-between px-8 text-center text-sm text-gray-900 dark:text-gray-100">
                                            <div>
                                                <p className="mb-24">Mengetahui,<br />Kepala Sekolah</p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpPajakData?.data?.kepala_sekolah || '.........................'}
                                                </p>
                                                <p>{bkpPajakData?.data?.jenis_nip_kepala_sekolah || 'NIP'}. {bkpPajakData?.data?.nip_kepala_sekolah || '.........................'}</p>
                                            </div>
                                            <div>
                                                <p className="mb-24">
                                                    Kec. {bkpPajakData?.data?.sekolah?.kecamatan || '................'}, {bkpPajakData?.data?.tanggal_penutupan || '...'}
                                                    <br />Bendahara,
                                                </p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpPajakData?.data?.bendahara || '.........................'}
                                                </p>
                                                <p>{bkpPajakData?.data?.jenis_nip_bendahara || 'NIP'}. {bkpPajakData?.data?.nip_bendahara || '.........................'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}
                        {activeTab === 'rob' && (
                            <div className="space-y-6">
                                {/* Header Section */}
                                <div className="flex flex-col items-start justify-between gap-3 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row md:items-center">
                                    <div className="w-full md:w-auto">
                                        <ModernMonthSelector
                                            label="Bulan"
                                            sheetTitle="Pilih Bulan ROB"
                                            value={toTitleMonth(bulanRob)}
                                            onChange={(m) => setBulanRob(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <h3 className="hidden text-[11.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400 md:block">
                                            BUKU PEMBANTU RINCIAN OBJEK BELANJA - {bulanRob.toUpperCase()} {tahun}
                                        </h3>
                                        {renderAuditButton('rob')}
                                        <button
                                            onClick={() => setShowPrintBkpRobModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3.5 py-2 text-[11px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            CETAK BKP ROB
                                        </button>
                                    </div>
                                </div>
                                <PrintSettingsModal
                                    show={showPrintBkpRobModal}
                                    onClose={() => setShowPrintBkpRobModal(false)}
                                    onPrint={handlePrintBkpRob}
                                    title="Cetak BKP ROB"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanRob}
                                />


                                {/* School Info Header */}
                                <div className="sikas-card p-4 text-sm">
                                    <DocKopSuratHeader docKey="bku_rob" className="mb-4" />
                                    <div className="grid grid-cols-[150px_1fr] gap-2">
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">NPSN</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.npsn || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Nama Sekolah</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.nama_sekolah || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Desa / Kelurahan</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.kelurahan_desa || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Kecamatan</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.kecamatan || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Kabupaten</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.kabupaten_kota || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Provinsi</div>
                                        <div className="text-gray-900 dark:text-gray-100">: {bkpRobData?.data?.sekolah?.provinsi || '-'}</div>
                                        <div className="font-semibold text-gray-600 dark:text-gray-400">Anggaran Belanja</div>
                                        <div className="text-gray-900 dark:text-gray-100 font-bold">: {formatCurrency(bkpRobData?.data?.saldo_awal || 0)}</div>
                                    </div>
                                </div>

                                {/* Table Section */}
                                <div className="overflow-x-auto rounded-lg shadow ring-1 ring-black ring-opacity-5">
                                    <table className="min-w-full divide-y divide-gray-300 dark:divide-gray-600 border-collapse">
                                        <thead className="bg-gray-800 dark:bg-gray-900 text-white leading-normal">
                                            <tr>
                                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider border border-gray-600">Tanggal</th>
                                                <th className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider border border-gray-600">No Bukti</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider border border-gray-600 min-w-[300px]">Uraian</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider border border-gray-600">Realisasi</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider border border-gray-600">Jumlah</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider border border-gray-600">Sisa Anggaran</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800 text-sm">
                                            {isLoading ? (
                                                <tr>
                                                    <td colSpan={6} className="px-4 py-8 text-center text-gray-500">Memuat data...</td>
                                                </tr>
                                            ) : bkpRobData?.rob_data && Object.keys(bkpRobData.rob_data).length > 0 ? (
                                                Object.values(bkpRobData.rob_data).map((group: any, groupIndex: number) => (
                                                    <React.Fragment key={groupIndex}>
                                                        {/* Group Header */}
                                                        <tr className="bg-blue-50 dark:bg-blue-900/20">
                                                            <td colSpan={6} className="px-4 py-2 font-bold text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                {group.kode} - {group.nama_rekening}
                                                            </td>
                                                        </tr>
                                                        {/* Transactions */}
                                                        {group.transaksi.map((item: any, idx: number) => (
                                                            <tr key={`${groupIndex}-${idx}`} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                <td className="px-4 py-2 text-center text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                    {item.tanggal}
                                                                </td>
                                                                <td className="px-4 py-2 text-left text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 text-xs">
                                                                    {item.no_bukti}
                                                                </td>
                                                                <td className="px-4 py-2 text-left text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                    {item.uraian}
                                                                </td>
                                                                <td className="px-4 py-2 text-right text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                    {formatCurrency(item.realisasi)}
                                                                </td>
                                                                <td className="px-4 py-2 text-right text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                    {formatCurrency(item.jumlah)}
                                                                </td>
                                                                <td className="px-4 py-2 text-right text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600">
                                                                    {formatCurrency(item.sisa_anggaran)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </React.Fragment>
                                                ))
                                            ) : (
                                                <tr>
                                                    <td colSpan={6} className="px-4 py-8 text-center text-gray-500 italic">Tidak ada rincian belanja bulan ini</td>
                                                </tr>
                                            )}

                                            {/* Footer Totals */}
                                            <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-gray-900 dark:text-gray-100">
                                                <td colSpan={3} className="px-4 py-3 text-center uppercase border border-gray-300 dark:border-gray-600">Jumlah</td>
                                                <td className="px-4 py-3 text-right border border-gray-300 dark:border-gray-600">
                                                    {formatCurrency(bkpRobData?.data?.total_realisasi || 0)}
                                                </td>
                                                <td className="px-4 py-3 text-right border border-gray-300 dark:border-gray-600">
                                                    {formatCurrency(bkpRobData?.data?.total_realisasi || 0)}
                                                </td>
                                                <td className="px-4 py-3 text-right border border-gray-300 dark:border-gray-600">
                                                    {formatCurrency(bkpRobData?.data?.sisa_anggaran || 0)}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                {/* Signatures */}
                                <div className="mt-12 flex justify-between text-center px-12 bg-white dark:bg-gray-800 p-8 rounded-lg">
                                    <div className="flex flex-col items-center">
                                        <p className="mb-20">Mengetahui,<br />Kepala Sekolah</p>
                                        <p className="font-bold uppercase underline">{bkpRobData?.data?.kepala_sekolah || 'Nama Kepala Sekolah'}</p>
                                        <p>{bkpRobData?.data?.jenis_nip_kepala_sekolah || 'NIP'}. {bkpRobData?.data?.nip_kepala_sekolah || '.......................'}</p>
                                    </div>
                                    <div className="flex flex-col items-center">
                                        <p className="mb-20">
                                            {(() => {
                                                const kecamatan = bkpRobData?.data?.sekolah?.kecamatan || '...';

                                                const dateStr = bkpRobData?.data?.tanggal_penutupan || '...';

                                                return `Kec. ${kecamatan}, ${dateStr}`;
                                            })()}
                                            <br />Bendahara
                                        </p>
                                        <p className="font-bold uppercase underline">{bkpRobData?.data?.bendahara || 'Nama Bendahara'}</p>
                                        <p>{bkpRobData?.data?.jenis_nip_bendahara || 'NIP'}. {bkpRobData?.data?.nip_bendahara || '.......................'}</p>
                                    </div>
                                </div>
                            </div>
                        )}

                        {activeTab === 'reg' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                {/* Header Controls */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4">
                                        <ModernMonthSelector
                                            label="Pilih Bulan"
                                            sheetTitle="Pilih Bulan Register BKP"
                                            value={toTitleMonth(bulanReg)}
                                            onChange={(m) => setBulanReg(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {renderAuditButton('reg')}
                                        <button
                                            onClick={() => setShowPrintBkpRegModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-3.5 py-2 text-[11px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                                        >
                                            CETAK REGISTER BKP
                                        </button>
                                    </div>
                                </div>
                                <PrintSettingsModal
                                    show={showPrintBkpRegModal}
                                    onClose={() => setShowPrintBkpRegModal(false)}
                                    onPrint={handlePrintBkpReg}
                                    title="Cetak Register BKP"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanReg}
                                />

                                {/* Report Header */}
                                <div className="sikas-card p-6">
                                    <DocKopSuratHeader docKey="bku_reg" className="mb-4" />
                                    <div className="text-center mb-6 border-b pb-4 border-gray-200 dark:border-gray-700">
                                        <h2 className="text-xl font-bold text-gray-900 dark:text-white uppercase tracking-wide">Formulir BOS-K7B</h2>
                                        <h3 className="text-lg font-semibold text-gray-700 dark:text-gray-300 uppercase mt-1">REGISTER PENUTUPAN KAS</h3>
                                    </div>

                                    {isLoading ? (
                                        <div className="text-center py-10 text-gray-500">Memuat data...</div>
                                    ) : (
                                        <div className="space-y-6">
                                            {/* Basic Info */}
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm text-gray-700 dark:text-gray-300">
                                                <div className="flex flex-wrap gap-x-2 gap-y-0.5"><span className="w-40 sm:w-48 font-semibold">Tanggal Penutupan Kas</span><span>: {bkpRegData?.data?.tanggalPenutupan}</span></div>
                                                <div className="flex flex-wrap gap-x-2 gap-y-0.5"><span className="w-40 sm:w-48 font-semibold">Nama Penutup Kas</span><span>: {bkpRegData?.data?.namaBendahara}</span></div>
                                                <div className="flex flex-wrap gap-x-2 gap-y-0.5"><span className="w-40 sm:w-48 font-semibold">Tanggal Penutupan Kas Yang Lalu</span><span>: {bkpRegData?.data?.tanggalPenutupanLalu}</span></div>
                                            </div>

                                            {/* Summary */}
                                            <div className="bg-gray-50 dark:bg-gray-900/50 p-4 rounded-md space-y-2 text-sm text-gray-900 dark:text-gray-100">
                                                <div className="flex justify-between md:justify-start gap-2 sm:gap-4">
                                                    <span className="flex-1 sm:flex-initial sm:w-64 font-semibold">Jumlah Total Penerimaan (D)</span>
                                                    <span className="font-mono font-bold whitespace-nowrap">: {formatCurrency(bkpRegData?.data?.totalPenerimaan)}</span>
                                                </div>
                                                <div className="flex justify-between md:justify-start gap-2 sm:gap-4">
                                                    <span className="flex-1 sm:flex-initial sm:w-64 font-semibold">Jumlah Total Pengeluaran (K)</span>
                                                    <span className="font-mono font-bold whitespace-nowrap">: {formatCurrency(bkpRegData?.data?.totalPengeluaran)}</span>
                                                </div>
                                                <div className="flex justify-between md:justify-start gap-2 sm:gap-4 border-t pt-2 border-gray-300 dark:border-gray-600">
                                                    <span className="flex-1 sm:flex-initial sm:w-64 font-bold pl-0 sm:pl-8">Saldo Buku (A = D - K)</span>
                                                    <span className="font-mono font-bold whitespace-nowrap text-blue-600 dark:text-blue-400">: {formatCurrency(bkpRegData?.data?.saldoBuku)}</span>
                                                </div>
                                                <div className="flex justify-between md:justify-start gap-2 sm:gap-4 border-t pt-2 border-gray-300 dark:border-gray-600">
                                                    <span className="flex-1 sm:flex-initial sm:w-64 font-bold pl-0 sm:pl-8">Saldo Kas (B)</span>
                                                    <span className="font-mono font-bold whitespace-nowrap text-green-600 dark:text-green-400">: {formatCurrency(bkpRegData?.data?.saldoKas)}</span>
                                                </div>
                                            </div>

                                            <div className="space-y-4">
                                                <h4 className="font-bold text-gray-900 dark:text-white">Saldo Kas B terdiri dari :</h4>

                                                {/* 1. Uang Kertas */}
                                                <div>
                                                    <h5 className="font-semibold text-gray-800 dark:text-gray-200 mb-2">1. Lembaran uang kertas</h5>
                                                    <div className="overflow-x-auto">
                                                        <table className="min-w-full text-sm">
                                                            <tbody>
                                                                {bkpRegData?.data?.uangKertas?.map((item: any, idx: number) => (
                                                                    <tr key={idx} className="border-b border-gray-100 dark:border-gray-800">
                                                                        <td className="py-1 px-4 text-gray-600 dark:text-gray-400">Lembaran uang kertas</td>
                                                                        <td className="py-1 px-4 text-right font-mono">Rp. {item.denominasi.toLocaleString('id-ID')}</td>
                                                                        <td className="py-1 px-4 text-center font-mono">{item.lembar}</td>
                                                                        <td className="py-1 px-4 text-gray-600 dark:text-gray-400">Lembar</td>
                                                                        <td className="py-1 px-4 text-right font-mono">Rp. {item.jumlah.toLocaleString('id-ID')}</td>
                                                                    </tr>
                                                                ))}
                                                                <tr className="font-bold bg-gray-50 dark:bg-gray-700/30">
                                                                    <td colSpan={4} className="py-2 px-4 text-right">Sub Jumlah (1)</td>
                                                                    <td className="py-2 px-4 text-right font-mono">Rp. {bkpRegData?.data?.totalUangKertas?.toLocaleString('id-ID')}</td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>

                                                {/* 2. Uang Logam */}
                                                <div>
                                                    <h5 className="font-semibold text-gray-800 dark:text-gray-200 mb-2">2. Keping uang logam</h5>
                                                    <div className="overflow-x-auto">
                                                        <table className="min-w-full text-sm">
                                                            <tbody>
                                                                {bkpRegData?.data?.uangLogam?.map((item: any, idx: number) => (
                                                                    <tr key={idx} className="border-b border-gray-100 dark:border-gray-800">
                                                                        <td className="py-1 px-4 text-gray-600 dark:text-gray-400">Keping uang logam</td>
                                                                        <td className="py-1 px-4 text-right font-mono">Rp. {item.denominasi.toLocaleString('id-ID')}</td>
                                                                        <td className="py-1 px-4 text-center font-mono">{item.keping}</td>
                                                                        <td className="py-1 px-4 text-gray-600 dark:text-gray-400">Keping</td>
                                                                        <td className="py-1 px-4 text-right font-mono">Rp. {item.jumlah.toLocaleString('id-ID')}</td>
                                                                    </tr>
                                                                ))}
                                                                <tr className="font-bold bg-gray-50 dark:bg-gray-700/30">
                                                                    <td colSpan={4} className="py-2 px-4 text-right">Sub Jumlah (2)</td>
                                                                    <td className="py-2 px-4 text-right font-mono">Rp. {bkpRegData?.data?.totalUangLogam?.toLocaleString('id-ID')}</td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>

                                                {/* 3. Saldo Bank */}
                                                <div>
                                                    <h5 className="font-semibold text-gray-800 dark:text-gray-200 mb-2">3. Saldo Bank, Surat Berharga, dll</h5>
                                                    <div className="overflow-x-auto">
                                                        <table className="min-w-full text-sm">
                                                            <tbody>
                                                                <tr className="font-bold bg-gray-50 dark:bg-gray-700/30">
                                                                    <td className="py-2 px-4 text-right w-full">Sub Jumlah (3)</td>
                                                                    <td className="py-2 px-4 text-right font-mono min-w-[150px]">Rp. {bkpRegData?.data?.saldoBank?.toLocaleString('id-ID')}</td>
                                                                </tr>
                                                                <tr className="font-bold text-base bg-blue-50 dark:bg-blue-900/20 border-t-2 border-gray-300 dark:border-gray-600">
                                                                    <td className="py-3 px-4 text-right">Jumlah (1 + 2 + 3)</td>
                                                                    <td className="py-3 px-4 text-right font-mono">Rp. {bkpRegData?.data?.saldoAkhirBuku?.toLocaleString('id-ID')}</td>
                                                                </tr>
                                                                <tr className="font-bold text-base bg-red-50 dark:bg-red-900/20 border-t-2 border-red-200 dark:border-red-800">
                                                                    <td className="py-3 px-4 text-right text-red-600 dark:text-red-400">Perbedaan (A-B)</td>
                                                                    <td className="py-3 px-4 text-right font-mono text-red-600 dark:text-red-400">Rp. {bkpRegData?.data?.perbedaan?.toLocaleString('id-ID')}</td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>

                                                {/* Penjelasan Perbedaan */}
                                                <div className="mt-4 p-4 bg-yellow-50 dark:bg-yellow-900/10 border border-yellow-200 dark:border-yellow-800 rounded-md">
                                                    <p className="font-bold text-gray-800 dark:text-gray-200 mb-1">Penjelasan Perbedaan :</p>
                                                    <p className="text-sm italic text-gray-600 dark:text-gray-400">{bkpRegData?.data?.penjelasanPerbedaan}</p>
                                                </div>

                                                {/* Signatures */}
                                                <div className="mt-12 grid grid-cols-1 sm:grid-cols-2 gap-8 text-center text-gray-900 dark:text-gray-100">
                                                    <div>
                                                        <p>Yang diperiksa,</p>
                                                        <div className="h-24"></div>
                                                        <p className="font-bold underline decoration-1 underline-offset-4">{bkpRegData?.data?.namaKepalaSekolah}</p>
                                                        <p>{bkpRegData?.data?.jenisNipKepalaSekolah || 'NIP'}. {bkpRegData?.data?.nipKepalaSekolah}</p>
                                                    </div>
                                                    <div>
                                                        <p>Kec. {bkpRegData?.data?.kecamatan || '.....................'}, {bkpRegData?.data?.tanggalPenutupan}</p>
                                                        <p>Yang Memeriksa,</p>
                                                        <div className="h-24"></div>
                                                        <p className="font-bold underline decoration-1 underline-offset-4">{bkpRegData?.data?.namaBendahara}</p>
                                                        <p>{bkpRegData?.data?.jenisNipBendahara || 'NIP'}. {bkpRegData?.data?.nipBendahara}</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {activeTab === 'ba' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                {/* Header Controls */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4">
                                        <ModernMonthSelector
                                            label="Pilih Bulan"
                                            sheetTitle="Pilih Bulan Berita Acara"
                                            value={toTitleMonth(bulanBa)}
                                            onChange={(m) => setBulanBa(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {renderAuditButton('ba')}
                                        <button
                                            onClick={() => setShowPrintBkpBaModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-3.5 py-2 text-[11px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                                        >
                                            CETAK BERITA ACARA
                                        </button>
                                    </div>
                                </div>
                                <PrintSettingsModal
                                    show={showPrintBkpBaModal}
                                    onClose={() => setShowPrintBkpBaModal(false)}
                                    onPrint={handlePrintBa}
                                    title="Cetak Berita Acara"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanBa}
                                />

                                {/* Report Content */}
                                <div className="sikas-card p-4 sm:p-6">
                                    {isLoading ? (
                                        <div className="text-center py-10 text-gray-500">Memuat data...</div>
                                    ) : (
                                        <div className="max-w-4xl mx-auto space-y-6 text-sm sm:text-base text-gray-900 dark:text-gray-100 font-serif leading-relaxed">
                                            <DocKopSuratHeader docKey="bku_ba" className="mb-4" />
                                            <div className="text-center mb-6 sm:mb-8">
                                                <h2 className="text-base sm:text-lg font-bold uppercase underline underline-offset-4">BERITA ACARA PEMERIKSAAN KAS</h2>
                                            </div>

                                            <div className="text-justify">
                                                <p>
                                                    Pada hari ini, {bkpBaData?.data?.namaHariAkhirBulan} tanggal {bkpBaData?.data?.tanggalPemeriksaan} yang bertanda tangan di bawah ini, kami Kepala Sekolah yang ditunjuk berdasarkan Surat Keputusan No. {bkpBaData?.data?.skKepsek} Tanggal {bkpBaData?.data?.tanggalSkKepsek}
                                                </p>
                                            </div>

                                            <div className="pl-2 sm:pl-8 grid grid-cols-[75px_1fr] sm:grid-cols-[100px_1fr] gap-x-2">
                                                <span>Nama</span>
                                                <span className="font-bold">: {bkpBaData?.data?.namaKepalaSekolah}</span>
                                                <span>Jabatan</span>
                                                <span>: Kepala Sekolah</span>
                                            </div>

                                            <p>Melakukan pemeriksaan kas kepada :</p>

                                            <div className="pl-2 sm:pl-8 grid grid-cols-[75px_1fr] sm:grid-cols-[100px_1fr] gap-x-2">
                                                <span>Nama</span>
                                                <span className="font-bold">: {bkpBaData?.data?.namaBendahara}</span>
                                                <span>Jabatan</span>
                                                <span>: Bendahara BOS</span>
                                            </div>

                                            <div className="text-justify">
                                                <p>
                                                    Yang berdasarkan Surat Keputusan Nomor : {bkpBaData?.data?.skBendahara} Tanggal {bkpBaData?.data?.tanggalSkBendahara} ditugaskan dengan pengurusan uang Bantuan Operasional Sekolah (BOS).
                                                </p>
                                                <p className="mt-4">
                                                    Berdasarkan pemeriksaan kas serta bukti-bukti dalam pengurusan itu, kami menemui kenyataan sebagai berikut :
                                                </p>
                                                <p className="mt-2">
                                                    Jumlah uang yang dihitung di hadapan Bendahara / Pemegang Kas adalah :
                                                </p>
                                            </div>

                                            <div className="pl-4 space-y-2">
                                                <div className="flex justify-between max-w-lg">
                                                    <span className="pl-4">a) Uang kertas bank, uang logam</span>
                                                    <span className="font-mono">: Rp. {bkpBaData?.data?.totalUangKertasLogam?.toLocaleString('id-ID')}</span>
                                                </div>
                                                <div className="flex justify-between max-w-lg">
                                                    <span className="pl-4">b) Saldo Bank</span>
                                                    <span className="font-mono">: Rp. {bkpBaData?.data?.saldoBank?.toLocaleString('id-ID')}</span>
                                                </div>
                                                <div className="flex justify-between max-w-lg">
                                                    <span className="pl-4">c) Surat Berharga dll</span>
                                                    <span className="font-mono">: Rp. -</span>
                                                </div>
                                                <div className="flex justify-between max-w-lg font-bold">
                                                    <span>Jumlah</span>
                                                    <span className="font-mono">: Rp. {bkpBaData?.data?.totalKas?.toLocaleString('id-ID')}</span>
                                                </div>
                                                <div className="flex justify-between max-w-lg">
                                                    <span>Saldo uang menurut Buku Kas Umum</span>
                                                    <span className="font-mono">: Rp. {bkpBaData?.data?.saldoBuku?.toLocaleString('id-ID')}</span>
                                                </div>
                                                <div className="flex justify-between max-w-lg font-bold">
                                                    <span>Perbedaan antara Saldo Kas dan Saldo buku</span>
                                                    <span className="font-mono">: Rp. {Math.abs(bkpBaData?.data?.perbedaan || 0).toLocaleString('id-ID')}</span>
                                                </div>
                                            </div>

                                            {/* Signatures */}
                                            <div className="mt-10 sm:mt-16 pt-6 sm:pt-8">
                                                <div className="mb-4 text-center sm:text-right">
                                                    <p>Kec. {bkpBaData?.data?.namaKecamatan}, {bkpBaData?.data?.tanggalPemeriksaan}</p>
                                                </div>
                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-8 text-center px-2 sm:px-4">
                                                    <div>
                                                        <p className="mb-16 sm:mb-24">Bendahara BOSP</p>
                                                        <p className="font-bold underline decoration-1 underline-offset-4">{bkpBaData?.data?.namaBendahara}</p>
                                                        <p>{bkpBaData?.data?.jenisNipBendahara || 'NIP'}. {bkpBaData?.data?.nipBendahara}</p>
                                                    </div>
                                                    <div>
                                                        <p className="mb-16 sm:mb-24">Kepala Sekolah</p>
                                                        <p className="font-bold underline decoration-1 underline-offset-4">{bkpBaData?.data?.namaKepalaSekolah}</p>
                                                        <p>{bkpBaData?.data?.jenisNipKepalaSekolah || 'NIP'}. {bkpBaData?.data?.nipKepalaSekolah}</p>
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {activeTab === 'lpkb' && (
                            <LaporanPenutupanKasTab
                                tahun={tahun}
                                bulan={bulanLpkb}
                                onChangeBulan={setBulanLpkb}
                                data={lpkbData}
                                isLoading={isLoading}
                                showPrintModal={showPrintLpkbModal}
                                onOpenPrintModal={() => setShowPrintLpkbModal(true)}
                                onClosePrintModal={() => setShowPrintLpkbModal(false)}
                                onPrint={handlePrintLpkb}
                                onNomorSaved={(nextNomor, isCustom) => {
                                    setLpkbData((prev) =>
                                        prev
                                            ? {
                                                  ...prev,
                                                  nomor_surat: nextNomor,
                                                  nomor_surat_is_custom: isCustom,
                                              }
                                            : prev,
                                    );
                                }}
                                auditButton={renderAuditButton('lpkb')}
                            />
                        )}

                        {activeTab === 'realisasi' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                {/* Header Controls */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <div className="flex items-center gap-2">
                                            <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Jenis:</span>
                                            <PillTabs
                                                ariaLabel="Jenis laporan realisasi"
                                                variant="segmented"
                                                value={jenisLaporanRealisasi}
                                                onChange={(newJenis) => {
                                                    setJenisLaporanRealisasi(newJenis);
                                                    if (newJenis === 'bulanan') {
                                                        setPeriodeRealisasi(bulan);
                                                    } else if (newJenis === 'tahap') {
                                                        setPeriodeRealisasi('Tahap 1');
                                                    } else {
                                                        setPeriodeRealisasi('');
                                                    }
                                                }}
                                                items={[
                                                    { key: 'bulanan', label: 'Bulanan' },
                                                    { key: 'tahap', label: 'Tahap' },
                                                    { key: 'tahunan', label: 'Tahunan' },
                                                ]}
                                            />
                                        </div>

                                        {jenisLaporanRealisasi === 'bulanan' && (
                                            <ModernMonthSelector
                                                label="Bulan"
                                                sheetTitle="Pilih Bulan Realisasi"
                                                value={toTitleMonth(periodeRealisasi)}
                                                onChange={(m) => setPeriodeRealisasi(m.toLowerCase())}
                                                loading={isLoading}
                                            />
                                        )}

                                        {jenisLaporanRealisasi === 'tahap' && (
                                            <div className="flex items-center gap-2">
                                                <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Tahap:</span>
                                                <PillTabs
                                                    ariaLabel="Tahap laporan realisasi"
                                                    variant="segmented"
                                                    value={periodeRealisasi === 'Tahap 2' ? 'Tahap 2' : 'Tahap 1'}
                                                    onChange={setPeriodeRealisasi}
                                                    items={[
                                                        { key: 'Tahap 1', label: 'Tahap 1' },
                                                        { key: 'Tahap 2', label: 'Tahap 2' },
                                                    ]}
                                                />
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {renderAuditButton('realisasi')}
                                        <button
                                            onClick={() => setShowPrintRealisasiModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-3.5 py-2 text-[11px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                                        >
                                            CETAK REALISASI
                                        </button>
                                    </div>
                                </div>
                                <PrintSettingsModal
                                    show={showPrintRealisasiModal}
                                    onClose={() => setShowPrintRealisasiModal(false)}
                                    onPrint={handlePrintRealisasi}
                                    title="Cetak Realisasi BOSP"
                                    includePeriodFilters={true}
                                    initialPeriod={periodeRealisasi}
                                />

                                {/* Report Content */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    {isLoading ? (
                                        <div className="text-center py-10 text-gray-500">Memuat data...</div>
                                    ) : (
                                        <div className="min-w-[1200px]">
                                            <DocKopSuratHeader docKey="bku_realisasi" />
                                            <div className="text-center mb-6">
                                                <h2 className="text-lg font-bold uppercase">REKAPITULASI REALISASI PENGGUNAAN DANA BOSP</h2>
                                                <p className="text-sm uppercase font-semibold">PERIODE TANGGAL: {realisasiData?.periode_info?.periode_awal} s.d {realisasiData?.periode_info?.periode_akhir}</p>
                                                <p className="text-sm uppercase font-semibold">{realisasiData?.periode_info?.tahap !== 'Tahunan' ? `TAHAP ${realisasiData?.periode_info?.tahap} TAHUN ${tahun}` : `TAHUN ${tahun}`}</p>
                                            </div>

                                            {/* Metadata */}
                                            <div className="grid grid-cols-[200px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200">
                                                <div className="font-semibold">NPSN</div>
                                                <div>: {realisasiData?.sekolah?.npsn}</div>
                                                <div className="font-semibold">Nama Sekolah</div>
                                                <div>: {realisasiData?.sekolah?.nama_sekolah}</div>
                                                <div className="font-semibold">Kecamatan</div>
                                                <div>: {realisasiData?.sekolah?.kecamatan}</div>
                                                <div className="font-semibold">Kabupaten/Kota</div>
                                                <div>: {realisasiData?.sekolah?.kabupaten_kota}</div>
                                                <div className="font-semibold">Provinsi</div>
                                                <div>: {realisasiData?.sekolah?.provinsi}</div>
                                                <div className="font-semibold">Sumber Dana</div>
                                                <div>: {defaultSumberDana}</div>
                                            </div>

                                            {/* Table */}
                                            <table className="w-full border-collapse border border-gray-400 text-xs">
                                                <thead>
                                                    <tr className="bg-gray-100 dark:bg-gray-700">
                                                        <th rowSpan={3} className="border border-gray-400 p-2">No Urut</th>
                                                        <th rowSpan={3} className="border border-gray-400 p-2 w-64">8 STANDAR</th>
                                                        <th colSpan={11} className="border border-gray-400 p-2">SUB PROGRAM</th>
                                                        <th rowSpan={3} className="border border-gray-400 p-2">Jumlah</th>
                                                    </tr>
                                                    <tr className="bg-gray-50 dark:bg-gray-800">
                                                        <th className="border border-gray-400 p-1 w-20">Penerimaan Peserta Didik Baru</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pengembangan Perpustakaan</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pelaksanaan Kegiatan Pembelajaran dan Ekstrakurikuler</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pelaksanaan Kegiatan Asesmen/Evaluasi Pembelajaran</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pelaksanaan Administrasi Kegiatan Sekolah</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pengembangan Profesi Pendidik dan Tenaga Kependidikan</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pembiayaan Langganan Daya dan Jasa</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pemeliharaan Sarana dan Prasarana Sekolah</th>
                                                        <th className="border border-gray-400 p-1 w-20">Penyediaan Alat Multi Media Pembelajaran</th>
                                                        <th className="border border-gray-400 p-1 w-20">Penyelenggaraan Bursa Kerja Khusus, dll</th>
                                                        <th className="border border-gray-400 p-1 w-20">Pembayaran Honor</th>
                                                    </tr>
                                                    <tr className="bg-gray-100 dark:bg-gray-700 text-center">
                                                        <th className="border border-gray-400 p-1">1</th>
                                                        <th className="border border-gray-400 p-1">2</th>
                                                        <th className="border border-gray-400 p-1">3</th>
                                                        <th className="border border-gray-400 p-1">4</th>
                                                        <th className="border border-gray-400 p-1">5</th>
                                                        <th className="border border-gray-400 p-1">6</th>
                                                        <th className="border border-gray-400 p-1">7</th>
                                                        <th className="border border-gray-400 p-1">8</th>
                                                        <th className="border border-gray-400 p-1">9</th>
                                                        <th className="border border-gray-400 p-1">10</th>
                                                        <th className="border border-gray-400 p-1">11</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {(realisasiData?.realisasi_data || []).map((row: any) => (
                                                        <tr key={row.no_urut} className="hover:bg-gray-50 dark:hover:bg-gray-800">
                                                            <td className="border border-gray-400 p-2 text-center">{row.no_urut}</td>
                                                            <td className="border border-gray-400 p-2">{row.program_kegiatan}</td>
                                                            {/* Columns 1-11 */}
                                                            {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11].map((colId) => (
                                                                <td key={colId} className="border border-gray-400 p-2 text-right">
                                                                    {row.realisasi_komponen[colId] > 0 ? formatCurrency(row.realisasi_komponen[colId]).replace('Rp', '') : '-'}
                                                                </td>
                                                            ))}
                                                            <td className="border border-gray-400 p-2 text-right font-bold">
                                                                {row.total_kegiatan > 0 ? formatCurrency(row.total_kegiatan).replace('Rp', '') : '-'}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                    <tr className="bg-blue-50 dark:bg-blue-900/20 font-bold">
                                                        <td colSpan={2} className="border border-gray-400 p-2 text-center">JUMLAH</td>
                                                        {/* Total Columns 1-11 */}
                                                        {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11].map((colId) => (
                                                            <td key={colId} className="border border-gray-400 p-2 text-right">
                                                                {realisasiData?.realisasi_per_komponen && realisasiData.realisasi_per_komponen[colId] > 0 ? formatCurrency(realisasiData.realisasi_per_komponen[colId]).replace('Rp', '') : '-'}
                                                            </td>
                                                        ))}
                                                        <td className="border border-gray-400 p-2 text-right">
                                                            {realisasiData?.total_realisasi > 0 ? formatCurrency(realisasiData?.total_realisasi).replace('Rp', '') : '-'}
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            {/* Summary Table */}
                                            <div className="mt-6 border border-gray-400 text-sm">
                                                <div className="grid grid-cols-[1fr_auto_200px] border-b border-gray-400 p-2">
                                                    <div>Saldo periode sebelumnya</div>
                                                    <div className="px-2">:</div>
                                                    <div className="text-right">{formatCurrency(realisasiData?.ringkasan_keuangan?.saldo_periode_sebelumnya || 0)}</div>
                                                </div>
                                                <div className="grid grid-cols-[1fr_auto_200px] border-b border-gray-400 p-2">
                                                    <div>Total penerimaan dana BOSP periode ini</div>
                                                    <div className="px-2">:</div>
                                                    <div className="text-right">{formatCurrency(realisasiData?.ringkasan_keuangan?.total_penerimaan_periode_ini || 0)}</div>
                                                </div>
                                                <div className="grid grid-cols-[1fr_auto_200px] border-b border-gray-400 p-2">
                                                    <div>Total penggunaan dana BOSP periode ini</div>
                                                    <div className="px-2">:</div>
                                                    <div className="text-right">{formatCurrency(realisasiData?.ringkasan_keuangan?.total_penggunaan_periode_ini || 0)}</div>
                                                </div>
                                                <div className="grid grid-cols-[1fr_auto_200px] p-2 font-bold bg-gray-50 dark:bg-gray-800">
                                                    <div>Akhir saldo BOSP periode ini</div>
                                                    <div className="px-2">:</div>
                                                    <div className="text-right">{formatCurrency(realisasiData?.ringkasan_keuangan?.akhir_saldo_periode_ini || 0)}</div>
                                                </div>
                                            </div>

                                            {/* Signatures */}
                                            <div className="mt-12 flex justify-between px-12 text-center text-sm">
                                                <div>
                                                    <p className="mb-20">Menyetujui,<br />Kepala Sekolah</p>
                                                    <p className="font-bold underline uppercase">{realisasiData?.penganggaran?.kepala_sekolah}</p>
                                                    <p>{realisasiData?.penganggaran?.jenis_nip_kepala_sekolah || 'NIP'}. {realisasiData?.penganggaran?.nip_kepala_sekolah}</p>
                                                </div>
                                                <div>
                                                    <p className="mb-20">Bendahara / Penanggungjawab Kegiatan</p>
                                                    <p className="font-bold underline uppercase">{realisasiData?.penganggaran?.bendahara}</p>
                                                    <p>{realisasiData?.penganggaran?.jenis_nip_bendahara || 'NIP'}. {realisasiData?.penganggaran?.nip_bendahara}</p>
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {activeTab === 'rek_realisasi' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                {/* Header Controls */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4">
                                        {/* No controls needed for now as per design */}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <div className="flex items-center gap-2">
                                            <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Fase:</span>
                                            <PillTabs
                                                ariaLabel="Fase rekap realisasi"
                                                variant="segmented"
                                                value={faseRekRealisasi}
                                                onChange={setFaseRekRealisasi}
                                                items={[
                                                    { key: 'Tahap 1', label: 'Tahap 1' },
                                                    { key: 'Tahap 2', label: 'Tahap 2' },
                                                    { key: 'Tahunan', label: 'Tahunan' },
                                                ]}
                                            />
                                        </div>
                                        {renderAuditButton('rek_realisasi')}
                                        <button
                                            onClick={handlePrintRekRealisasi}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-3.5 py-2 text-[11px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                                        >
                                            CETAK REK. REALISASI
                                        </button>
                                    </div>
                                </div>

                                {/* Report Content */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    {isLoading ? (
                                        <div className="text-center py-10 text-gray-500">Memuat data...</div>
                                    ) : (
                                        <div className="min-w-[1200px]">
                                            <DocKopSuratHeader docKey="bku_rek_realisasi" />
                                            <div className="text-center mb-6">
                                                <h2 className="text-lg font-bold uppercase">{rekRealisasiData?.sekolah?.nama_unit}</h2>
                                                <h3 className="text-lg font-bold uppercase">
                                                    REKAPITULASI REALISASI LK 2 - {faseRekRealisasi.toUpperCase()} {tahun}
                                                </h3>
                                            </div>

                                            {/* Metadata */}
                                            <div className="grid grid-cols-[150px_10px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200">
                                                <div className="font-semibold">Wilayah</div>
                                                <div>:</div>
                                                <div>{rekRealisasiData?.sekolah?.kecamatan}</div>
                                                <div className="font-semibold">Status Sekolah</div>
                                                <div>:</div>
                                                <div className="capitalize">{rekRealisasiData?.sekolah?.status_sekolah || '-'}</div>
                                                <div className="font-semibold">Bentuk Pendidikan</div>
                                                <div>:</div>
                                                <div className="uppercase">{rekRealisasiData?.sekolah?.jenjang_sekolah || '-'}</div>
                                                <div className="font-semibold">Sumber Dana</div>
                                                <div>:</div>
                                                <div>{rekRealisasiData?.penganggaran?.sumber_dana || 'BOSP Reguler'}</div>
                                            </div>

                                            {/* Table */}
                                            <table className="w-full border-collapse border border-gray-800 dark:border-gray-500 text-xs sm:text-sm">
                                                <thead>
                                                    <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-center">
                                                        <th rowSpan={3} className="border border-gray-600 p-2 w-12">No</th>
                                                        <th rowSpan={3} className="border border-gray-600 p-2 w-32">NPSN</th>
                                                        <th rowSpan={3} className="border border-gray-600 p-2">Nama Unit</th>
                                                        <th rowSpan={3} className="border border-gray-600 p-2 w-32">Kecamatan</th>
                                                        <th colSpan={5} className="border border-gray-600 p-2">REALISASI BELANJA</th>
                                                    </tr>
                                                    <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-center">
                                                        <th colSpan={2} className="border border-gray-600 p-2">OPERASI</th>
                                                        <th colSpan={2} className="border border-gray-600 p-2">MODAL</th>
                                                        <th rowSpan={2} className="border border-gray-600 p-2 w-32">Jumlah</th>
                                                    </tr>
                                                    <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-center">
                                                        <th className="border border-gray-600 p-2 w-32">PAKAI HABIS</th>
                                                        <th className="border border-gray-600 p-2 w-32">BARANG & JASA</th>
                                                        <th className="border border-gray-600 p-2 w-32">PERALATAN & MESIN</th>
                                                        <th className="border border-gray-600 p-2 w-32">ASET TETAP LAINNYA</th>
                                                    </tr>
                                                    <tr className="bg-gray-50 dark:bg-gray-600 text-center text-xs">
                                                        <td className="border border-gray-600 p-1">1</td>
                                                        <td className="border border-gray-600 p-1">2</td>
                                                        <td className="border border-gray-600 p-1">3</td>
                                                        <td className="border border-gray-600 p-1">4</td>
                                                        <td className="border border-gray-600 p-1">6</td>
                                                        <td className="border border-gray-600 p-1">7</td>
                                                        <td className="border border-gray-600 p-1">8</td>
                                                        <td className="border border-gray-600 p-1">9</td>
                                                        <td className="border border-gray-600 p-1">10</td>
                                                    </tr>
                                                </thead>
                                                <tbody className="text-gray-900 dark:text-gray-100">
                                                    {rekRealisasiData && (
                                                        <tr className="text-center hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                            <td className="border border-gray-600 p-2">1</td>
                                                            <td className="border border-gray-600 p-2">{rekRealisasiData.sekolah.npsn}</td>
                                                            <td className="border border-gray-600 p-2 text-left">{rekRealisasiData.sekolah.nama_unit}</td>
                                                            <td className="border border-gray-600 p-2">{rekRealisasiData.sekolah.kecamatan}</td>
                                                            <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData.realisasi.pakai_habis).replace('Rp', '')}</td>
                                                            <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData.realisasi.barang_jasa).replace('Rp', '')}</td>
                                                            <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData.realisasi.modal_peralatan).replace('Rp', '')}</td>
                                                            <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData.realisasi.modal_aset_lain).replace('Rp', '')}</td>
                                                            <td className="border border-gray-600 p-2 text-right font-bold">{formatCurrency(rekRealisasiData.realisasi.total).replace('Rp', '')}</td>
                                                        </tr>
                                                    )}
                                                    <tr className="bg-gray-100 dark:bg-gray-700 font-bold">
                                                        <td colSpan={4} className="border border-gray-600 p-2 text-center uppercase">Jumlah</td>
                                                        <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData?.realisasi?.pakai_habis || 0).replace('Rp', '')}</td>
                                                        <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData?.realisasi?.barang_jasa || 0).replace('Rp', '')}</td>
                                                        <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData?.realisasi?.modal_peralatan || 0).replace('Rp', '')}</td>
                                                        <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData?.realisasi?.modal_aset_lain || 0).replace('Rp', '')}</td>
                                                        <td className="border border-gray-600 p-2 text-right">{formatCurrency(rekRealisasiData?.realisasi?.total || 0).replace('Rp', '')}</td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            {/* Signatures */}
                                            <div className="mt-16 flex justify-between px-8 text-center text-sm text-gray-900 dark:text-gray-100">
                                                <div>
                                                    <p className="mb-24">Menyetujui<br />Kepala Sekolah,</p>
                                                    <p className="font-bold underline uppercase underline-offset-2">
                                                        {rekRealisasiData?.penanggung_jawab?.kepala_sekolah}
                                                    </p>
                                                    <p>{rekRealisasiData?.penanggung_jawab?.jenis_nip_kepala_sekolah || 'NIP'}. {rekRealisasiData?.penanggung_jawab?.nip_kepala_sekolah}</p>
                                                </div>
                                                <div>
                                                    <p className="mb-24">
                                                        {rekRealisasiData?.sekolah?.kecamatan || '................'}, {format(new Date(), 'd MMMM yyyy', { locale: id })}
                                                        <br />Bendahara,
                                                    </p>
                                                    <p className="font-bold underline uppercase underline-offset-2">
                                                        {rekRealisasiData?.penanggung_jawab?.bendahara}
                                                    </p>
                                                    <p>{rekRealisasiData?.penanggung_jawab?.jenis_nip_bendahara || 'NIP'}. {rekRealisasiData?.penanggung_jawab?.nip_bendahara}</p>
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                        {activeTab === 'bkp_pembantu' && (
                            <div className="space-y-5 animate-rise">
                                {/* Control Bar */}
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex items-center gap-4 w-full md:w-auto">
                                        <ModernMonthSelector
                                            label="Pilih Bulan"
                                            sheetTitle="Pilih Bulan BKP Pembantu"
                                            value={toTitleMonth(bulanPembantu)}
                                            onChange={(m) => setBulanPembantu(m.toLowerCase())}
                                            loading={isLoading}
                                        />
                                    </div>
                                    <div className="mt-4 md:mt-0 flex flex-wrap gap-2">
                                        {renderAuditButton('bkp_pembantu')}
                                        <button
                                            onClick={handleExportExcelBkpTunai}
                                            className="inline-flex items-center gap-1.5 rounded-2xl border border-emerald-200 bg-pastel-mint px-3.5 py-2 text-[11px] font-extrabold text-emerald-700 transition hover:-translate-y-0.5 hover:bg-emerald-100 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300 dark:hover:bg-mint/15"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            Export Excel
                                        </button>
                                        <button
                                            onClick={() => setShowPrintBkpTunaiModal(true)}
                                            className="inline-flex items-center gap-1.5 rounded-2xl bg-slate-900 px-3.5 py-2 text-[11px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            CETAK BKP TUNAI
                                        </button>
                                    </div>
                                </div>

                                <PrintSettingsModal
                                    show={showPrintBkpTunaiModal}
                                    onClose={() => setShowPrintBkpTunaiModal(false)}
                                    onPrint={handlePrintBkpPembantu}
                                    title="Cetak BKP Pembantu Tunai"
                                    includePeriodFilters={true}
                                    initialPeriod={bulanPembantu}
                                />

                                {/* Report Paper */}
                                <div className="sikas-card overflow-x-auto p-6">
                                    <div className="min-w-[900px]">
                                        <DocKopSuratHeader docKey="bku_bkp_pembantu" />
                                        {/* Report Header */}
                                        <div className="text-center mb-8">
                                            <h2 className="text-lg font-bold uppercase underline underline-offset-4 text-gray-900 dark:text-gray-100">BUKU KAS PEMBANTU TUNAI</h2>
                                            <h3 className="text-sm font-bold uppercase mt-1 text-gray-900 dark:text-gray-100">BULAN : {bulanPembantu.toUpperCase()} TAHUN : {tahun}</h3>
                                        </div>

                                        {/* Metadata */}
                                        <div className="grid grid-cols-[150px_10px_1fr] gap-y-1 mb-6 text-sm text-gray-800 dark:text-gray-200 font-medium">
                                            <div>NPSN</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.npsn || '-'}</div>

                                            <div>Nama Sekolah</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.nama_sekolah || '-'}</div>

                                            <div>Kelurahan / Desa</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.kelurahan_desa || '-'}</div>

                                            <div>Kecamatan</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.kecamatan || '-'}</div>

                                            <div>Kabupaten / Kota</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.kabupaten || '-'}</div>

                                            <div>Provinsi</div>
                                            <div>:</div>
                                            <div>{bkpPembantuData?.sekolah?.provinsi || '-'}</div>

                                            <div>Sumber Dana</div>
                                            <div>:</div>
                                            <div>{defaultSumberDana}</div>
                                        </div>

                                        {/* Table */}
                                        <table className="w-full border-collapse border border-gray-800 dark:border-gray-500 text-xs sm:text-sm">
                                            <thead>
                                                <tr className="bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white font-bold text-center">
                                                    <th className="border border-gray-600 p-2 w-24">Tanggal</th>
                                                    <th className="border border-gray-600 p-2 w-32">Kode Rekening</th>
                                                    <th className="border border-gray-600 p-2 w-24">No. Bukti</th>
                                                    <th className="border border-gray-600 p-2">Uraian</th>
                                                    <th className="border border-gray-600 p-2 w-32">Penerimaan (Kredit)</th>
                                                    <th className="border border-gray-600 p-2 w-32">Pengeluaran (Debet)</th>
                                                    <th className="border border-gray-600 p-2 w-32">Saldo</th>
                                                </tr>
                                            </thead>
                                            <tbody className="text-gray-900 dark:text-gray-100">
                                                {/* Saldo Kas Tunai Row (Merged with Penarikan Tunai) */}
                                                <tr>
                                                    <td className="border border-gray-600 p-2 text-center">
                                                        01-{(() => {
                                                            const monthMap: { [key: string]: string } = {
                                                                'januari': '01', 'februari': '02', 'maret': '03', 'april': '04',
                                                                'mei': '05', 'juni': '06', 'juli': '07', 'agustus': '08',
                                                                'september': '09', 'oktober': '10', 'november': '11', 'desember': '12'
                                                            };
                                                            return monthMap[bulanPembantu.toLowerCase()] || '01';
                                                        })()}-{tahun}
                                                    </td>
                                                    <td className="border border-gray-600 p-2"></td>
                                                    <td className="border border-gray-600 p-2"></td>
                                                    <td className="border border-gray-600 p-2 font-medium">
                                                        {(() => {
                                                            if (bkpPembantuData?.data?.uraianSaldoAwalTunai) {
                                                                return bkpPembantuData.data.uraianSaldoAwalTunai;
                                                            }
                                                            const monthNames = [
                                                                'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                                                                'juli', 'agustus', 'september', 'oktober', 'november', 'desember'
                                                            ];
                                                            const idx = monthNames.indexOf(bulanPembantu.toLowerCase());
                                                            if (idx === 0) {
                                                                return `Saldo Tunai Bulan Desember ${parseInt(tahun, 10) - 1}`;
                                                            }
                                                            if (idx > 0) {
                                                                const prev = monthNames[idx - 1];
                                                                return `Saldo Tunai Bulan ${prev.charAt(0).toUpperCase() + prev.slice(1)} ${tahun}`;
                                                            }
                                                            return `Saldo Tunai Bulan ${bulanPembantu.charAt(0).toUpperCase() + bulanPembantu.slice(1)} ${tahun}`;
                                                        })()}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {(() => {
                                                            const saldoAwal = Number(bkpPembantuData?.data?.saldoAwalTunai || 0);
                                                            return formatCurrency(saldoAwal);
                                                        })()}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">-</td>
                                                    <td className="border border-gray-600 p-2 text-right font-bold">
                                                        {(() => {
                                                            const saldoAwal = Number(bkpPembantuData?.data?.saldoAwalTunai || 0);
                                                            return formatCurrency(saldoAwal);
                                                        })()}
                                                    </td>
                                                </tr>

                                                {isLoading ? (
                                                    <tr>
                                                        <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500">
                                                            Memuat data...
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    (() => {
                                                        const saldoAwal = Number(bkpPembantuData?.data?.saldoAwalTunai || 0);
                                                        const items = bkpPembantuData?.items || [];
                                                        let runningBalance = saldoAwal;

                                                        if (items.length === 0) {
                                                            return (
                                                                <tr>
                                                                    <td colSpan={7} className="border border-gray-600 p-8 text-center text-gray-500 italic">
                                                                        Tidak ada transaksi belanja bulan ini
                                                                    </td>
                                                                </tr>
                                                            );
                                                        }

                                                        return items.map((item: any, index: number) => {
                                                            const penerimaan = Number(item.penerimaan || 0);
                                                            const pengeluaran = Number(item.pengeluaran || 0);
                                                            runningBalance = runningBalance + penerimaan - pengeluaran;

                                                            return (
                                                                <tr key={index} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                                                    <td className="border border-gray-600 p-2 text-center whitespace-nowrap">
                                                                        {format(new Date(item.tanggal), 'dd-MM-yyyy')}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-center text-gray-600">{item.kode_rekening || '-'}</td>
                                                                    <td className="border border-gray-600 p-2 text-center text-gray-600">{item.no_bukti || '-'}</td>
                                                                    <td className="border border-gray-600 p-2">{item.uraian}</td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {penerimaan > 0 ? formatCurrency(penerimaan) : '-'}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right">
                                                                        {pengeluaran > 0 ? formatCurrency(pengeluaran) : '-'}
                                                                    </td>
                                                                    <td className="border border-gray-600 p-2 text-right font-medium">
                                                                        {formatCurrency(runningBalance)}
                                                                    </td>
                                                                </tr>
                                                            );
                                                        });
                                                    })()
                                                )}

                                                {/* Footer Totals */}
                                                <tr className="bg-gray-100 dark:bg-gray-700 font-bold text-gray-900 dark:text-gray-100">
                                                    <td colSpan={4} className="border border-gray-600 p-2 text-center">Jumlah Penutupan</td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpPembantuData?.data?.totalPenerimaan || 0)}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpPembantuData?.data?.totalPengeluaran || 0)}
                                                    </td>
                                                    <td className="border border-gray-600 p-2 text-right">
                                                        {formatCurrency(bkpPembantuData?.data?.currentSaldo || 0)}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>

                                        {/* Closing Text */}
                                        <div className="mt-8 text-gray-800 dark:text-gray-200 text-sm">
                                            <p className="mb-2">
                                                {(() => {
                                                    const monthIndex = monthList.indexOf(bulanPembantu.toLowerCase());
                                                    let dateObj;
                                                    if (monthIndex !== -1 && tahun) {
                                                        dateObj = new Date(parseInt(tahun), monthIndex + 1, 0);
                                                    } else {
                                                        dateObj = new Date();
                                                    }
                                                    if (!isValid(dateObj)) dateObj = new Date();

                                                    const hari = format(dateObj, 'EEEE', { locale: id });
                                                    const tanggal = format(dateObj, 'd MMMM yyyy', { locale: id });

                                                    return `Pada hari ini ${hari}, tanggal ${tanggal} Buku Kas Pembantu Tunai ditutup dengan keadaan/posisi sebagai berikut :`;
                                                })()}
                                            </p>
                                            <p className="font-bold">
                                                Saldo Kas Tunai : Rp. {formatCurrency(bkpPembantuData?.data?.currentSaldo || 0)}
                                            </p>
                                        </div>

                                        {/* Signatures */}
                                        <div className="mt-16 flex justify-between px-8 text-center text-sm text-gray-900 dark:text-gray-100">
                                            <div>
                                                <p className="mb-24">Menyetujui,<br />Kepala Sekolah</p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpPembantuData?.kepala_sekolah?.nama || '.........................'}
                                                </p>
                                                <p>{bkpPembantuData?.kepala_sekolah?.jenis_nip || 'NIP'}. {bkpPembantuData?.kepala_sekolah?.nip || '.........................'}</p>
                                            </div>
                                            <div>
                                                <p className="mb-24">
                                                    Kec. {bkpPembantuData?.sekolah?.kecamatan || '................'}, {(() => {
                                                        const monthIndex = monthList.indexOf(bulanPembantu.toLowerCase());
                                                        let dateObj;
                                                        if (monthIndex !== -1 && tahun) {
                                                            dateObj = new Date(parseInt(tahun), monthIndex + 1, 0);
                                                        } else {
                                                            dateObj = new Date();
                                                        }
                                                        if (!isValid(dateObj)) dateObj = new Date();
                                                        return format(dateObj, 'd MMMM yyyy', { locale: id });
                                                    })()}
                                                    <br />Bendahara,
                                                </p>
                                                <p className="font-bold underline uppercase underline-offset-2">
                                                    {bkpPembantuData?.bendahara?.nama || '.........................'}
                                                </p>
                                                <p>{bkpPembantuData?.bendahara?.jenis_nip || 'NIP'}. {bkpPembantuData?.bendahara?.nip || '.........................'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {activeTab === 'bhp' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <div className="flex items-center gap-2">
                                            <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Jenis:</span>
                                            <PillTabs
                                                ariaLabel="Jenis laporan BHP"
                                                variant="segmented"
                                                value={jenisLaporanBhp}
                                                onChange={(newJenis) => {
                                                    setJenisLaporanBhp(newJenis);
                                                    if (newJenis === 'bulanan') {
                                                        setPeriodeBhp(bulan);
                                                    } else if (newJenis === 'tahap') {
                                                        setPeriodeBhp('Tahap 1');
                                                    } else {
                                                        setPeriodeBhp('');
                                                    }
                                                }}
                                                items={[
                                                    { key: 'bulanan', label: 'Bulanan' },
                                                    { key: 'tahap', label: 'Tahap' },
                                                    { key: 'tahunan', label: 'Tahunan' },
                                                ]}
                                            />
                                        </div>

                                        {jenisLaporanBhp === 'bulanan' && (
                                            <ModernMonthSelector
                                                label="Bulan"
                                                sheetTitle="Pilih Bulan BHP"
                                                value={toTitleMonth(periodeBhp)}
                                                onChange={(m) => setPeriodeBhp(m.toLowerCase())}
                                                loading={isLoading}
                                            />
                                        )}

                                        {jenisLaporanBhp === 'tahap' && (
                                            <div className="flex items-center gap-2">
                                                <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Tahap:</span>
                                                <PillTabs
                                                    ariaLabel="Tahap laporan BHP"
                                                    variant="segmented"
                                                    value={periodeBhp === 'Tahap 2' ? 'Tahap 2' : 'Tahap 1'}
                                                    onChange={setPeriodeBhp}
                                                    items={[
                                                        { key: 'Tahap 1', label: 'Tahap 1' },
                                                        { key: 'Tahap 2', label: 'Tahap 2' },
                                                    ]}
                                                />
                                            </div>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {renderAuditButton('bhp')}
                                        <PrimaryButton 
                                            onClick={() => setShowPrintBhpModal(true)}

                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            Cetak PDF
                                        </PrimaryButton>
                                    </div>
                                </div>

                                <div className="sikas-card overflow-hidden">
                                    <DocKopSuratHeader docKey="bku_bhp" className="p-4 pb-0" />
                                    <div className="border-b border-slate-100 bg-slate-50/70 p-6 dark:border-white/5 dark:bg-white/[0.03]">
                                        <h3 className="flex items-center gap-3 text-[13.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                            <span className="rounded-xl bg-pastel-lavender p-2 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                                                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                                            </span>
                                            Data Barang Habis Pakai (BHP)
                                        </h3>
                                    </div>

                                    {isLoading ? (
                                        <div className="flex justify-center p-12">
                                            <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
                                        </div>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-sm text-left text-gray-500 dark:text-gray-400">
                                                <thead className="text-xs text-gray-700 uppercase bg-gray-100 dark:bg-gray-700 dark:text-gray-300">
                                                    <tr>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Tanggal</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Kode Kegiatan</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Kode Rekening</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">No. Bukti</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Uraian</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Jml Barang</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Harga Satuan</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Realisasi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {bhpData?.data && bhpData.data.length > 0 ? (
                                                        bhpData.data.map((item: any, idx: number) => (
                                                            <tr key={idx} className="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 whitespace-nowrap">{item.tanggal}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.kode_kegiatan}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.kode_rekening}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.no_bukti}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.uraian}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{item.volume}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{formatCurrency(item.harga_satuan)}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{formatCurrency(item.jumlah)}</td>
                                                            </tr>
                                                        ))
                                                    ) : (
                                                        <tr>
                                                            <td colSpan={8} className="px-4 py-8 text-center text-gray-500">Data tidak tersedia untuk periode ini</td>
                                                        </tr>
                                                    )}
                                                    {bhpData?.data && bhpData.data.length > 0 && (
                                                        <tr className="bg-gray-50 dark:bg-gray-700 font-bold border-t-2 border-gray-300 dark:border-gray-600">
                                                            <td colSpan={7} className="px-4 py-3 text-center text-gray-800 dark:text-gray-200">JUMLAH</td>
                                                            <td className="px-4 py-3 text-right text-gray-800 dark:text-gray-200">{formatCurrency(bhpData.data.reduce((acc: number, curr: any) => acc + (Number(curr.jumlah) || 0), 0))}</td>
                                                        </tr>
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        <PrintSettingsModal
                            show={showPrintBhpModal}
                            onClose={() => setShowPrintBhpModal(false)}
                            onPrint={(settings) => {
                                handlePrintBhp({ ...settings, period: periodeBhp });
                                setShowPrintBhpModal(false);
                            }}
                            title="Pengaturan Cetak Laporan BHP"
                        />

                        {activeTab === 'bhm' && (
                            <div className="mt-6 flex flex-col gap-6 animate-rise">
                                <div className="flex flex-col items-center justify-between gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] md:flex-row">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <div className="flex items-center gap-2">
                                            <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Jenis:</span>
                                            <PillTabs
                                                ariaLabel="Jenis laporan BHM"
                                                variant="segmented"
                                                value={jenisLaporanBhm}
                                                onChange={(newJenis) => {
                                                    setJenisLaporanBhm(newJenis);
                                                    if (newJenis === 'bulanan') {
                                                        setPeriodeBhm(bulan);
                                                    } else if (newJenis === 'tahap') {
                                                        setPeriodeBhm('Tahap 1');
                                                    } else {
                                                        setPeriodeBhm('');
                                                    }
                                                }}
                                                items={[
                                                    { key: 'bulanan', label: 'Bulanan' },
                                                    { key: 'tahap', label: 'Tahap' },
                                                    { key: 'tahunan', label: 'Tahunan' },
                                                ]}
                                            />
                                        </div>

                                        {jenisLaporanBhm === 'bulanan' && (
                                            <ModernMonthSelector
                                                label="Bulan"
                                                sheetTitle="Pilih Bulan BHM"
                                                value={toTitleMonth(periodeBhm)}
                                                onChange={(m) => setPeriodeBhm(m.toLowerCase())}
                                                loading={isLoading}
                                            />
                                        )}

                                        {jenisLaporanBhm === 'tahap' && (
                                            <div className="flex items-center gap-2">
                                                <span className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Tahap:</span>
                                                <PillTabs
                                                    ariaLabel="Tahap laporan BHM"
                                                    variant="segmented"
                                                    value={periodeBhm === 'Tahap 2' ? 'Tahap 2' : 'Tahap 1'}
                                                    onChange={setPeriodeBhm}
                                                    items={[
                                                        { key: 'Tahap 1', label: 'Tahap 1' },
                                                        { key: 'Tahap 2', label: 'Tahap 2' },
                                                    ]}
                                                />
                                            </div>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {renderAuditButton('bhm')}
                                        <PrimaryButton 
                                            onClick={() => setShowPrintBhmModal(true)}

                                        >
                                            <svg className="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            Cetak PDF
                                        </PrimaryButton>
                                    </div>
                                </div>

                                <div className="sikas-card overflow-hidden">
                                    <DocKopSuratHeader docKey="bku_bhm" className="p-4 pb-0" />
                                    <div className="border-b border-slate-100 bg-slate-50/70 p-6 dark:border-white/5 dark:bg-white/[0.03]">
                                        <h3 className="flex items-center gap-3 text-[13.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                            <span className="rounded-xl bg-pastel-lavender p-2 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">
                                                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>
                                            </span>
                                            Data Barang Modal / Aset (BHM)
                                        </h3>
                                    </div>

                                    {isLoading ? (
                                        <div className="flex justify-center p-12">
                                            <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
                                        </div>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-sm text-left text-gray-500 dark:text-gray-400">
                                                <thead className="text-xs text-gray-700 uppercase bg-gray-100 dark:bg-gray-700 dark:text-gray-300">
                                                    <tr>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Tanggal</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Kode Kegiatan</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Kode Rekening</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">No. Bukti</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600">Uraian</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Jml Barang</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Harga Satuan</th>
                                                        <th className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">Realisasi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {bhmData?.data && bhmData.data.length > 0 ? (
                                                        bhmData.data.map((item: any, idx: number) => (
                                                            <tr key={idx} className="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 whitespace-nowrap">{item.tanggal}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.kode_kegiatan}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.kode_rekening}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.no_bukti}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600">{item.uraian}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{item.volume}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{formatCurrency(item.harga_satuan)}</td>
                                                                <td className="px-4 py-3 border border-gray-200 dark:border-gray-600 text-right">{formatCurrency(item.jumlah)}</td>
                                                            </tr>
                                                        ))
                                                    ) : (
                                                        <tr>
                                                            <td colSpan={8} className="px-4 py-8 text-center text-gray-500">Data tidak tersedia untuk periode ini</td>
                                                        </tr>
                                                    )}
                                                    {bhmData?.data && bhmData.data.length > 0 && (
                                                        <tr className="bg-gray-50 dark:bg-gray-700 font-bold border-t-2 border-gray-300 dark:border-gray-600">
                                                            <td colSpan={7} className="px-4 py-3 text-center text-gray-800 dark:text-gray-200">JUMLAH</td>
                                                            <td className="px-4 py-3 text-right text-gray-800 dark:text-gray-200">{formatCurrency(bhmData.data.reduce((acc: number, curr: any) => acc + (Number(curr.jumlah) || 0), 0))}</td>
                                                        </tr>
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        <PrintSettingsModal
                            show={showPrintBhmModal}
                            onClose={() => setShowPrintBhmModal(false)}
                            onPrint={(settings) => {
                                handlePrintBhm({ ...settings, period: periodeBhm });
                                setShowPrintBhmModal(false);
                            }}
                            title="Pengaturan Cetak Laporan BHM"
                        />

                        {activeTab !== 'bkp_bank' && activeTab !== 'bkp_pembantu' && activeTab !== 'bkp_umum' && activeTab !== 'bkp_pajak' && activeTab !== 'rob' && activeTab !== 'reg' && activeTab !== 'ba' && activeTab !== 'lpkb' && activeTab !== 'realisasi' && activeTab !== 'rek_realisasi' && activeTab !== 'bhp' && activeTab !== 'bhm' && (
                            <div className="py-12 text-center text-slate-400 dark:text-slate-500">
                                <svg className="mx-auto mb-4 h-12 w-12 text-slate-300 dark:text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                </svg>
                                <p className="text-[11.5px] font-semibold">Konten {tabs.find(t => t.id === activeTab)?.label} sedang dikembangkan</p>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Modal Setting Pajak Laporan BKU */}
            <RekapPajakSettingModal
                show={canWritePenatausahaan && showPajakSettingModal}
                initialSettings={pajakSettings}
                onClose={() => setShowPajakSettingModal(false)}
                onSaved={(updated) => {
                    setPajakSettings(updated);
                    setPajakSettingsVersion((v) => v + 1);
                }}
            />

            {/* Modal Penerbitan Cek Tabungan */}
            <PenerbitanCekModal
                show={canWritePenatausahaan && showPenerbitanCekModal}
                tahun={tahun}
                defaultBulan={activeTab === 'bkp_umum' ? bulanUmum : bulanBank}
                onClose={() => setShowPenerbitanCekModal(false)}
                onSaved={(summary) => {
                    setPenerbitanCekSummary(summary);
                    setPenerbitanCekVersion((v) => v + 1);
                    setPenerbitanCekToast(
                        summary.is_enabled
                            ? `Penerbitan cek berhasil disimpan (${summary.count} transaksi).`
                            : 'Pencatatan penerbitan cek dinonaktifkan.',
                    );
                }}
            />

            {/* Modal Kelola Template Word (.docx) & Katalog Referensi Tag untuk Tab Aktif */}
            <SpjTemplateModal
                show={showTemplateModal}
                onClose={() => setShowTemplateModal(false)}
                docType={activeDocType}
                templates={activeTemplates}
                variableCatalog={activeVariableCatalog}
                libreOfficeAvailable={libreOfficeAvailable}
                canManage={canManageTemplates}
                onTemplatesChanged={fetchActiveTemplates}
            />

            {/* Multi-Tab Pra-Audit Forensik AI Modal */}
            <BkuAuditModal
                isOpen={showAiAuditModal}
                onClose={() => setShowAiAuditModal(false)}
                tahun={tahun}
                bulan={auditTarget.bulan || bulan}
                tabType={auditTarget.tabType}
                tabTitle={auditTarget.tabTitle}
                initialPeriodeType={auditTarget.periodeType}
                initialPeriodeKey={auditTarget.periodeKey}
                hasApiKey={hasDeepSeekKey}
                initialAuditData={auditStatusData}
                canRunAudit={canWritePenatausahaan}
                onAuditCompleted={(newAudit, tabType) => {
                    setAuditStatusData(newAudit);
                    const pKey = newAudit.periode_key || auditTarget.periodeKey;
                    setTabAuditScores(prev => ({
                        ...prev,
                        [`${tabType}_${pKey}`]: {
                            compliance_score: newAudit.compliance_score,
                            status: newAudit.findings?.length === 0 ? 'clean' : (newAudit.compliance_score >= 85 ? 'good' : 'warning')
                        }
                    }));
                }}
            />
        </AuthenticatedLayout>
    );
}
