import { formatShortRupiah } from '@/Components/Mobile/AnimatedNumber';
import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import MobileHeroCard from '@/Components/Mobile/MobileHeroCard';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import SpjTemplateSelector from '@/Components/SpjCustomTemplate/SpjTemplateSelector';
import { SpjCustomTemplate, SpjDocumentType, SpjSelectedFormat, resolveCanManageSpjTemplates } from '@/Components/SpjCustomTemplate/types';
import { LpkbReportData } from '@/Pages/Penatausahaan/Partials/LaporanPenutupanKasTab';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { PageProps } from '@/types';
import { usePage } from '@inertiajs/react';
import axios from 'axios';
import { EASE_SMOOTH, mobileFadeSlideVariants, SPRING_SNAPPY, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { format } from 'date-fns';
import { AnimatePresence, motion } from 'framer-motion';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    BarChart3,
    BookOpen,
    Building2,
    CheckCircle2,
    ChevronDown,
    Coins,
    FileCheck2,
    FileDown,
    FileSpreadsheet,
    FileText,
    Landmark,
    Layers,
    LayoutGrid,
    Package,
    Printer,
    Receipt,
    Save,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    Wallet,
} from 'lucide-react';
import { FormEvent, ReactNode, useEffect, useMemo, useState } from 'react';

interface TabItem {
    id: string;
    label: string;
}

export interface MobileRekapitulasiViewProps {
    tahun: string;
    tabs: TabItem[];
    activeTab: string;
    onTabChange: (tabId: string) => void;
    bkuMode: 'sikas' | 'arkas';
    onToggleBkuMode: () => void;
    onOpenPajakSettings?: () => void;
    activePajakSettingsCount?: number;
    supportsArkas?: boolean;
    isLoading: boolean;
    // Active month/period controls
    currentMonthValue: string; // Title case e.g. 'Januari'
    onChangeCurrentMonth: (titleMonth: string) => void;
    jenisLaporan: string;
    onChangeJenisLaporan: (val: string) => void;
    periodeRange: string;
    onChangePeriodeRange: (val: string) => void;
    faseRekRealisasi: string;
    onChangeFaseRekRealisasi: (val: string) => void;
    // Data payloads
    bkpBankData: any;
    bkpPembantuData: any;
    bkpUmumData: any;
    bkpPajakData: any;
    bkpRobData: any;
    bkpRegData: any;
    bkpBaData: any;
    lpkbData?: LpkbReportData | null;
    onLpkbNomorSaved?: (nextNomor: string, isCustom: boolean) => void;
    realisasiData: any;
    rekRealisasiData: any;
    bhpData: any;
    bhmData: any;
    // Audit & tools
    tabAuditScores: Record<string, { compliance_score: number; status: string }>;
    onOpenAiAudit: () => void;
    onOpenCheckSaldoAwal?: () => void;
    onOpenCheckSts?: () => void;
    // Export & paper mode
    onPrintCurrentTab: () => void;
    onExportExcelCurrentTab?: () => void;
    showPaperPreview: boolean;
    onTogglePaperPreview: () => void;
    // Custom Word templates
    customTemplates?: SpjCustomTemplate[];
    selectedTemplateFormat?: SpjSelectedFormat;
    onChangeTemplateFormat?: (format: SpjSelectedFormat) => void;
    onOpenTemplateModal?: () => void;
    canManageTemplates?: boolean;
    libreOfficeAvailable?: boolean;
    onDownloadCustomDocx?: () => void;
}

const BOOK_META: Record<string, { desc: string; tone: IconTileTone; icon: ReactNode }> = {
    bkp_bank: { desc: 'Mutasi keluar/masuk rekening bank', tone: 'mint', icon: <Landmark /> },
    bkp_pembantu: { desc: 'Mutasi kas tunai bendahara', tone: 'amber', icon: <Coins /> },
    bkp_umum: { desc: 'Buku Kas Umum gabungan bulanan', tone: 'violet', icon: <BookOpen /> },
    bkp_pajak: { desc: 'Pungutan & penyetoran pajak (PPN/PPh)', tone: 'rose', icon: <Receipt /> },
    rob: { desc: 'Rincian Objek Belanja per rekening', tone: 'sky', icon: <Layers /> },
    reg: { desc: 'Register Penutupan Kas bulanan', tone: 'peach', icon: <FileCheck2 /> },
    ba: { desc: 'Berita Acara Pemeriksaan Kas', tone: 'slate', icon: <ShieldCheck /> },
    lpkb: { desc: 'Laporan Penutupan Kas Bulanan (LPKB)', tone: 'mint', icon: <FileText /> },
    realisasi: { desc: 'Realisasi penggunaan dana per komponen', tone: 'lime', icon: <BarChart3 /> },
    rek_realisasi: { desc: 'Rekap realisasi per jenis belanja', tone: 'mint', icon: <Building2 /> },
    bhp: { desc: 'Buku Belanja Bahan Habis Pakai', tone: 'sky', icon: <Package /> },
    bhm: { desc: 'Buku Belanja Modal / Aset Tetap', tone: 'violet', icon: <Package /> },
};

const MONTHLY_TABS = new Set(['bkp_bank', 'bkp_pembantu', 'bkp_umum', 'bkp_pajak', 'rob', 'reg', 'ba', 'lpkb']);
const EXCEL_TABS = new Set(['bkp_bank', 'bkp_pembantu', 'bkp_umum', 'bkp_pajak']);

function formatRp(val: any): string {
    return `Rp ${Math.round(Number(val) || 0).toLocaleString('id-ID')}`;
}

function safeFmtDate(raw: any): string {
    if (!raw) return '-';
    try {
        return format(new Date(raw), 'dd MMM yyyy');
    } catch {
        return String(raw);
    }
}

/**
 * Tampilan Rekapitulasi Buku Kas (11 Buku) khusus Android (< md) bergaya Finora Fintech:
 * - Hero Saldo/Total live + toggle BKU SIKAS/ARKAS + tombol Pra-Audit AI & Mode Kertas Resmi
 * - 1 baris scrollable tab buku + All-11-Books Picker Bottom Sheet
 * - Pemilih bulan modern (ModernMonthSelector Bottom Sheet) tanpa select OS kaku
 * - Daftar transaksi/ringkasan kartu warna-warni + Detail Bottom Sheet + Sticky Export Bar
 */
export default function MobileRekapitulasiView({
    tahun,
    tabs,
    activeTab,
    onTabChange,
    bkuMode,
    onToggleBkuMode,
    onOpenPajakSettings,
    activePajakSettingsCount = 0,
    supportsArkas = true,
    isLoading,
    currentMonthValue,
    onChangeCurrentMonth,
    jenisLaporan,
    onChangeJenisLaporan,
    periodeRange,
    onChangePeriodeRange,
    faseRekRealisasi,
    onChangeFaseRekRealisasi,
    bkpBankData,
    bkpPembantuData,
    bkpUmumData,
    bkpPajakData,
    bkpRobData,
    bkpRegData,
    bkpBaData,
    lpkbData,
    onLpkbNomorSaved,
    realisasiData,
    rekRealisasiData,
    bhpData,
    bhmData,
    tabAuditScores,
    onOpenAiAudit,
    onOpenCheckSaldoAwal,
    onOpenCheckSts,
    onPrintCurrentTab,
    onExportExcelCurrentTab,
    showPaperPreview,
    onTogglePaperPreview,
    customTemplates = [],
    selectedTemplateFormat = 'default',
    onChangeTemplateFormat,
    onOpenTemplateModal,
    canManageTemplates = false,
    libreOfficeAvailable = true,
    onDownloadCustomDocx,
}: MobileRekapitulasiViewProps) {
    const vroute = useVariantRoute();
    const { props: pageProps } = usePage<PageProps>();
    const canEditLpkbNomor = resolveCanManageSpjTemplates(pageProps, 'lpkb');
    const [bookPickerOpen, setBookPickerOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedRow, setSelectedRow] = useState<any | null>(null);
    const [expandedRob, setExpandedRob] = useState<Record<string, boolean>>({});
    const [mobileLpkbNomor, setMobileLpkbNomor] = useState('');
    const [savingMobileLpkbNomor, setSavingMobileLpkbNomor] = useState(false);
    const [mobileLpkbFeedback, setMobileLpkbFeedback] = useState<string | null>(null);

    useEffect(() => {
        setMobileLpkbNomor(lpkbData?.nomor_surat ?? '');
        setMobileLpkbFeedback(null);
    }, [lpkbData?.nomor_surat, currentMonthValue, tahun]);

    const handleSaveMobileLpkbNomor = async (e: FormEvent) => {
        e.preventDefault();
        if (!canEditLpkbNomor || savingMobileLpkbNomor) return;
        setSavingMobileLpkbNomor(true);
        setMobileLpkbFeedback(null);
        try {
            const response = await axios.post(vroute('api.lpkb.save-nomor'), {
                tahun: Number(tahun),
                bulan: currentMonthValue,
                nomor_surat: mobileLpkbNomor.trim(),
            });
            if (response.data?.success) {
                const nextNomor = String(response.data.nomor_surat ?? '');
                setMobileLpkbNomor(nextNomor);
                onLpkbNomorSaved?.(nextNomor, Boolean(response.data.is_custom));
                setMobileLpkbFeedback('Nomor surat tersimpan.');
            }
        } catch {
            setMobileLpkbFeedback('Gagal menyimpan nomor surat.');
        } finally {
            setSavingMobileLpkbNomor(false);
        }
    };

    const activeTabObj = tabs.find((t) => t.id === activeTab) ?? tabs[0];
    const isArkas = bkuMode === 'arkas';
    const isMonthlyTab = MONTHLY_TABS.has(activeTab);
    const isPeriodTab = ['realisasi', 'bhp', 'bhm'].includes(activeTab);
    const auditScore = tabAuditScores?.[activeTab];

    // Hitung ringkasan hero secara dinamis untuk buku aktif
    const heroSummary = useMemo(() => {
        if (activeTab === 'bkp_bank' || activeTab === 'bkp_pembantu' || activeTab === 'bkp_umum') {
            const payload =
                activeTab === 'bkp_bank'
                    ? bkpBankData
                    : activeTab === 'bkp_pembantu'
                        ? bkpPembantuData
                        : bkpUmumData;
            const saldoAwal = Number(payload?.data?.saldo_awal || 0);
            const totalIn = Number(payload?.data?.total_penerimaan || 0);
            const totalOut = Number(payload?.data?.total_pengeluaran || 0);
            const items: any[] = payload?.items || [];
            const computedSaldo =
                payload?.data?.saldo_akhir !== undefined
                    ? Number(payload.data.saldo_akhir)
                    : items.reduce((bal, it) => bal + Number(it.penerimaan || 0) - Number(it.pengeluaran || 0), saldoAwal);

            return {
                label: `${activeTabObj?.label} • ${currentMonthValue} ${tahun}`,
                amount: computedSaldo,
                badgeText: `${items.length} Transaksi`,
                subtext: `Saldo Awal ${formatShortRupiah(saldoAwal)}`,
                metrics: [
                    { label: 'Total Penerimaan', value: formatShortRupiah(totalIn), tone: 'lime' as const },
                    { label: 'Total Pengeluaran', value: formatShortRupiah(totalOut), tone: 'amber' as const },
                ],
            };
        }

        if (activeTab === 'bkp_pajak') {
            const items: any[] = bkpPajakData?.items || [];
            const saldoAwal = Number(bkpPajakData?.data?.saldo_awal || 0);
            const totalPungut = items.reduce((s, it) => s + Number(it.jumlah || 0), 0);
            const totalSetor = items.reduce((s, it) => s + Number(it.pengeluaran || 0), 0);
            const lastSaldo = items.length > 0 ? Number(items[items.length - 1].saldo || 0) : saldoAwal;

            return {
                label: `BKP Pajak • ${currentMonthValue} ${tahun}`,
                amount: lastSaldo,
                badgeText: `${items.length} Entri Pajak`,
                subtext: `Saldo Awal ${formatShortRupiah(saldoAwal)}`,
                metrics: [
                    { label: 'Total Pungut', value: formatShortRupiah(totalPungut), tone: 'lime' as const },
                    { label: 'Total Setor', value: formatShortRupiah(totalSetor), tone: 'light' as const },
                ],
            };
        }

        if (activeTab === 'rob') {
            const groups: any[] = Object.values(bkpRobData?.rob_data || {});
            const computedGroupTotal = groups.reduce((s, g: any) => {
                const items: any[] = g.transaksi || g.items || [];
                return s + items.reduce((acc, tx) => acc + Number(tx.realisasi || tx.jumlah || 0), 0);
            }, 0);
            const total = Number(bkpRobData?.data?.total_realisasi ?? computedGroupTotal);
            const sisa = Number(bkpRobData?.data?.sisa_anggaran || 0);
            const anggaran = Number(bkpRobData?.data?.saldo_awal || 0);
            return {
                label: `Rincian Objek Belanja • ${currentMonthValue} ${tahun}`,
                amount: total,
                badgeText: `${groups.length} Rekening`,
                subtext: anggaran > 0 ? `Anggaran ${formatShortRupiah(anggaran)}` : `Tahun Anggaran ${tahun}`,
                metrics: [
                    { label: 'Anggaran Belanja', value: formatShortRupiah(anggaran), tone: 'light' as const },
                    { label: 'Sisa Anggaran', value: formatShortRupiah(sisa), tone: 'lime' as const },
                ],
            };
        }

        if (activeTab === 'lpkb') {
            return {
                label: `Laporan Penutupan Kas • ${currentMonthValue} ${tahun}`,
                amount: Number(lpkbData?.saldo_akhir || 0),
                badgeText: lpkbData?.tahap_teks || `Bulan ${currentMonthValue}`,
                subtext: lpkbData?.nomor_surat ? `No. ${lpkbData.nomor_surat}` : `Saldo Awal ${formatShortRupiah(Number(lpkbData?.saldo_awal || 0))}`,
                metrics: [
                    { label: 'Kas Tunai (B.1)', value: formatShortRupiah(Number(lpkbData?.saldo_kas_tunai || 0)), tone: 'lime' as const },
                    { label: 'Bank & Pajak', value: formatShortRupiah(Number(lpkbData?.saldo_bank || 0) + Number(lpkbData?.pajak_belum_disetor || 0)), tone: 'light' as const },
                ],
            };
        }

        if (activeTab === 'rek_realisasi') {
            const r = rekRealisasiData?.realisasi || {};
            return {
                label: `Rekap Realisasi • ${faseRekRealisasi} ${tahun}`,
                amount: Number(r.total || 0),
                badgeText: faseRekRealisasi,
                subtext: rekRealisasiData?.sekolah?.nama_unit || '',
                metrics: [
                    { label: 'Barang & Jasa', value: formatShortRupiah(Number(r.barang_jasa || 0)), tone: 'lime' as const },
                    { label: 'Belanja Modal', value: formatShortRupiah(Number(r.modal_peralatan || 0) + Number(r.modal_aset_lain || 0)), tone: 'light' as const },
                ],
            };
        }

        if (activeTab === 'bhp' || activeTab === 'bhm') {
            const list: any[] = (activeTab === 'bhp' ? bhpData?.data : bhmData?.data) || [];
            const total = list.reduce((s, it) => s + (Number(it.jumlah) || 0), 0);
            return {
                label: `${activeTabObj?.label} • ${tahun}`,
                amount: total,
                badgeText: `${list.length} Item`,
                subtext: `Mode ${jenisLaporan}`,
                metrics: [],
            };
        }

        const totalRealisasi = Object.values(realisasiData?.realisasi_per_komponen || {}).reduce(
            (acc: number, v: any) => acc + (Number(v) || 0),
            0,
        );
        const regSaldo = Number(bkpRegData?.data?.saldo_buku ?? bkpBaData?.data?.saldo_buku ?? totalRealisasi);

        return {
            label: `${activeTabObj?.label} • ${isMonthlyTab ? currentMonthValue : periodeRange} ${tahun}`,
            amount: regSaldo,
            badgeText: isArkas ? 'Mode ARKAS' : 'Mode SIKAS',
            subtext: `Tahun Anggaran ${tahun}`,
            metrics: [],
        };
    }, [
        activeTab,
        activeTabObj?.label,
        bhmData,
        bhpData,
        bkpBaData,
        bkpBankData,
        bkpPajakData,
        bkpPembantuData,
        bkpRegData,
        bkpRobData,
        bkpUmumData,
        currentMonthValue,
        faseRekRealisasi,
        isArkas,
        isMonthlyTab,
        jenisLaporan,
        lpkbData,
        periodeRange,
        realisasiData,
        rekRealisasiData,
        tahun,
    ]);

    // Bangun daftar baris dengan saldo berjalan untuk BKP Bank / Pembantu / Umum
    const ledgerRows = useMemo(() => {
        if (!['bkp_bank', 'bkp_pembantu', 'bkp_umum'].includes(activeTab)) return [];
        const payload =
            activeTab === 'bkp_bank'
                ? bkpBankData
                : activeTab === 'bkp_pembantu'
                    ? bkpPembantuData
                    : bkpUmumData;
        const items: any[] = payload?.items || [];
        let running = Number(payload?.data?.saldo_awal || 0);
        const q = searchQuery.trim().toLowerCase();

        return items
            .map((it, idx) => {
                const penerimaan = Number(it.penerimaan || 0);
                const pengeluaran = Number(it.pengeluaran || 0);
                running = running + penerimaan - pengeluaran;
                return {
                    ...it,
                    _idx: idx,
                    _penerimaan: penerimaan,
                    _pengeluaran: pengeluaran,
                    _saldo: running,
                };
            })
            .filter((it) => {
                if (!q) return true;
                return (
                    String(it.uraian || '').toLowerCase().includes(q) ||
                    String(it.no_bukti || '').toLowerCase().includes(q) ||
                    String(it.kode_rekening || '').toLowerCase().includes(q)
                );
            });
    }, [activeTab, bkpBankData, bkpPembantuData, bkpUmumData, searchQuery]);

    return (
        <div className="space-y-4 pb-16 md:hidden">
            {/* Hero Saldo Buku Kas Finora */}
            <MobileHeroCard
                label={heroSummary.label}
                amount={heroSummary.amount}
                amountMode="currency"
                variant={isArkas ? 'violet' : 'finora'}
                badgeText={heroSummary.badgeText}
                badgePositive
                badgeSubtext={heroSummary.subtext}
                metrics={heroSummary.metrics}
                topRightAction={
                    <div className="flex items-center gap-1.5">
                        {supportsArkas && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onToggleBkuMode}
                                className={cn(
                                    'inline-flex min-h-[34px] items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-extrabold backdrop-blur-md',
                                    isArkas
                                        ? 'bg-lime-300 text-slate-950 shadow-sm'
                                        : 'border border-white/20 bg-white/15 text-white',
                                )}
                            >
                                <ArrowLeftRight className="h-3 w-3" />
                                <span>{isArkas ? 'ARKAS' : 'SIKAS'}</span>
                            </motion.button>
                        )}
                        {onOpenPajakSettings && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenPajakSettings}
                                aria-label="Setting Pajak"
                                className={cn(
                                    'relative inline-flex h-[34px] w-[34px] items-center justify-center rounded-full backdrop-blur-md',
                                    activePajakSettingsCount > 0
                                        ? 'bg-lime-300 text-slate-950 shadow-sm'
                                        : 'border border-white/20 bg-white/15 text-white',
                                )}
                            >
                                <SlidersHorizontal className="h-3.5 w-3.5" />
                                {activePajakSettingsCount > 0 && (
                                    <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-slate-950 px-1 text-[9px] font-black text-lime-300">
                                        {activePajakSettingsCount}
                                    </span>
                                )}
                            </motion.button>
                        )}
                    </div>
                }
                footer={
                    <div className="grid grid-cols-2 gap-2">
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onOpenAiAudit}
                            className="flex min-h-[40px] items-center justify-center gap-1.5 rounded-2xl bg-white/15 px-3 py-2 text-[11.5px] font-extrabold text-white backdrop-blur-md"
                        >
                            <Sparkles className="h-3.5 w-3.5 text-lime-300" />
                            <span>
                                Pra-Audit AI{auditScore ? ` (${auditScore.compliance_score}%)` : ''}
                            </span>
                        </motion.button>
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onTogglePaperPreview}
                            className={cn(
                                'flex min-h-[40px] items-center justify-center gap-1.5 rounded-2xl px-3 py-2 text-[11.5px] font-extrabold backdrop-blur-md',
                                showPaperPreview
                                    ? 'bg-lime-300 text-slate-950 shadow-sm'
                                    : 'bg-white/15 text-white',
                            )}
                        >
                            <FileText className="h-3.5 w-3.5" />
                            <span>{showPaperPreview ? 'Mode Kartu' : 'Kertas Resmi'}</span>
                        </motion.button>
                    </div>
                }
            />

            {/* Single-Row Scrollable Book Tabs + All-11-Books Picker */}
            <div className="flex items-center gap-2">
                <div className="min-w-0 flex-1">
                    <PillTabs
                        ariaLabel="Jenis buku kas rekapitulasi"
                        variant="segmented"
                        value={activeTab}
                        onChange={(id) => {
                            onTabChange(id);
                            setSearchQuery('');
                        }}
                        items={tabs.map((t) => ({ key: t.id, label: t.label }))}
                    />
                </div>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={() => setBookPickerOpen(true)}
                    aria-label="Pilih semua buku kas"
                    className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-slate-200/90 bg-white text-emerald-700 shadow-sm dark:border-white/10 dark:bg-[#15131F] dark:text-lime-300"
                >
                    <LayoutGrid className="h-[18px] w-[18px]" />
                </motion.button>
            </div>

            {/* Pemilih Bulan / Periode Modern + Alat Validasi BKP Bank */}
            <div className="space-y-2.5">
                {isMonthlyTab && (
                    <ModernMonthSelector
                        label="Bulan"
                        value={currentMonthValue}
                        onChange={onChangeCurrentMonth}
                        loading={isLoading}
                        disabled={isLoading}
                        className="w-full justify-between"
                    />
                )}

                {isPeriodTab && (
                    <div className="space-y-2">
                        <PillTabs
                            ariaLabel="Jenis periode laporan"
                            variant="segmented"
                            fullWidth
                            value={jenisLaporan}
                            onChange={(val) => {
                                onChangeJenisLaporan(val);
                                if (val === 'tahunan') onChangePeriodeRange('Tahunan');
                                else if (val === 'tahap') onChangePeriodeRange('Tahap 1');
                                else onChangePeriodeRange(currentMonthValue.toLowerCase());
                            }}
                            items={[
                                { key: 'bulanan', label: 'Bulanan' },
                                { key: 'tahap', label: 'Per Tahap' },
                                { key: 'tahunan', label: 'Tahunan' },
                            ]}
                        />
                        {jenisLaporan === 'bulanan' && (
                            <ModernMonthSelector
                                label="Bulan"
                                value={
                                    periodeRange
                                        ? periodeRange.charAt(0).toUpperCase() + periodeRange.slice(1).toLowerCase()
                                        : currentMonthValue
                                }
                                onChange={(m) => onChangePeriodeRange(m.toLowerCase())}
                                loading={isLoading}
                                className="w-full justify-between"
                            />
                        )}
                        {jenisLaporan === 'tahap' && (
                            <div className="grid grid-cols-2 gap-2">
                                {['Tahap 1', 'Tahap 2'].map((thp) => (
                                    <motion.button
                                        key={thp}
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={() => onChangePeriodeRange(thp)}
                                        className={cn(
                                            'min-h-[40px] rounded-2xl px-3 py-2 text-[12px] font-extrabold transition',
                                            periodeRange === thp
                                                ? 'bg-emerald-700 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                                : 'border border-slate-200 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                                        )}
                                    >
                                        {thp}
                                    </motion.button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {activeTab === 'rek_realisasi' && (
                    <PillTabs
                        ariaLabel="Fase rekap realisasi"
                        variant="segmented"
                        fullWidth
                        value={faseRekRealisasi}
                        onChange={onChangeFaseRekRealisasi}
                        items={[
                            { key: 'Tahunan', label: 'Tahunan' },
                            { key: 'Tahap 1', label: 'Tahap 1' },
                            { key: 'Tahap 2', label: 'Tahap 2' },
                        ]}
                    />
                )}

                {/* Pemilih Format Template Word Kustom */}
                {onChangeTemplateFormat && onOpenTemplateModal && (
                    <div className="rounded-2xl border border-slate-200/80 bg-white/90 p-3 shadow-sm dark:border-white/10 dark:bg-[#15131F]">
                        <SpjTemplateSelector
                            docType={activeTab as SpjDocumentType}
                            templates={customTemplates}
                            selectedFormat={selectedTemplateFormat}
                            onChangeFormat={onChangeTemplateFormat}
                            onOpenModal={onOpenTemplateModal}
                            canManage={canManageTemplates}
                            libreOfficeAvailable={libreOfficeAvailable}
                            compact
                        />
                    </div>
                )}

                {/* Alat validasi khusus BKP Bank */}
                {activeTab === 'bkp_bank' && (onOpenCheckSaldoAwal || onOpenCheckSts) && (
                    <div className={cn('grid gap-2', onOpenCheckSaldoAwal && onOpenCheckSts ? 'grid-cols-2' : 'grid-cols-1')}>
                        {onOpenCheckSaldoAwal && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenCheckSaldoAwal}
                                className="flex min-h-[42px] items-center justify-center gap-1.5 rounded-2xl border border-amber-200/80 bg-pastel-amber/70 px-3 py-2 text-[11.5px] font-extrabold text-amber-800 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-300"
                            >
                                <Coins className="h-4 w-4" />
                                <span>Check Saldo Awal</span>
                            </motion.button>
                        )}
                        {onOpenCheckSts && (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={onOpenCheckSts}
                                className="flex min-h-[42px] items-center justify-center gap-1.5 rounded-2xl border border-emerald-200/80 bg-pastel-mint/70 px-3 py-2 text-[11.5px] font-extrabold text-emerald-800 dark:border-emerald-400/20 dark:bg-mint/10 dark:text-emerald-300"
                            >
                                <CheckCircle2 className="h-4 w-4" />
                                <span>Check STS</span>
                            </motion.button>
                        )}
                    </div>
                )}
            </div>

            {/* Banner Mode Kertas Resmi vs Mode Kartu Interaktif */}
            {showPaperPreview ? (
                <div className="flex items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-3.5 py-2.5 dark:border-emerald-500/25 dark:bg-emerald-500/10">
                    <p className="text-[11.5px] font-bold text-emerald-900 dark:text-emerald-200">
                        Mode Kertas Resmi aktif — geser kertas ke kiri/kanan untuk melihat seluruh kolom.
                    </p>
                    <button
                        type="button"
                        onClick={onTogglePaperPreview}
                        className="shrink-0 rounded-full bg-emerald-700 px-3 py-1 text-[11px] font-extrabold text-white"
                    >
                        Mode Kartu
                    </button>
                </div>
            ) : isLoading ? (
                <MobileCardSkeleton count={4} />
            ) : (
                <AnimatePresence mode="wait">
                    <motion.div
                        key={`${activeTab}-${currentMonthValue}-${periodeRange}-${faseRekRealisasi}`}
                        variants={mobileFadeSlideVariants}
                        initial="hidden"
                        animate="visible"
                        exit="exit"
                        className="space-y-3.5"
                    >
                        {/* Pencarian cepat untuk buku transaksi */}
                        {['bkp_bank', 'bkp_pembantu', 'bkp_umum', 'bkp_pajak', 'bhp', 'bhm'].includes(activeTab) && (
                            <div className="relative">
                                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder={`Cari uraian atau nomor bukti di ${activeTabObj?.label}...`}
                                    className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                                />
                            </div>
                        )}

                        {/* BKP BANK / PEMBANTU / UMUM */}
                        {['bkp_bank', 'bkp_pembantu', 'bkp_umum'].includes(activeTab) && (
                            ledgerRows.length > 0 ? (
                                <MobileCardList>
                                    {ledgerRows.map((row: any, idx: number) => {
                                        const isMasuk = row._penerimaan > 0 && row._pengeluaran === 0;
                                        return (
                                            <MobileListItem
                                                key={row._idx}
                                                index={idx}
                                                tone={isMasuk ? 'mint' : 'rose'}
                                                icon={isMasuk ? <ArrowDownLeft className="h-5 w-5" /> : <ArrowUpRight className="h-5 w-5" />}
                                                title={row.uraian || '-'}
                                                subtitle={`${safeFmtDate(row.tanggal)}${row.no_bukti && row.no_bukti !== '-' ? ` • ${row.no_bukti}` : ''}`}
                                                amount={isMasuk ? `+${formatShortRupiah(row._penerimaan)}` : `-${formatShortRupiah(row._pengeluaran)}`}
                                                amountTone={isMasuk ? 'positive' : 'negative'}
                                                meta={`Saldo ${formatShortRupiah(row._saldo)}`}
                                                onClick={() => setSelectedRow({ kind: 'ledger', data: row })}
                                                showChevron
                                            />
                                        );
                                    })}
                                </MobileCardList>
                            ) : (
                                <div className="sikas-mobile-card p-7 text-center">
                                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-white">
                                        Belum ada transaksi pada bulan {currentMonthValue}
                                    </p>
                                    <p className="mt-1 text-[11.5px] text-slate-400">
                                        Pilih bulan lain atau ketuk Kertas Resmi untuk melihat format penutupan.
                                    </p>
                                </div>
                            )
                        )}

                        {/* BKP PAJAK */}
                        {activeTab === 'bkp_pajak' && (
                            (bkpPajakData?.items || []).length > 0 ? (
                                <MobileCardList>
                                    {(bkpPajakData?.items || [])
                                        .filter((it: any) =>
                                            !searchQuery.trim() ||
                                            String(it.uraian || '').toLowerCase().includes(searchQuery.toLowerCase()),
                                        )
                                        .map((it: any, idx: number) => {
                                            const isSetor = Number(it.pengeluaran || 0) > 0;
                                            return (
                                                <MobileListItem
                                                    key={idx}
                                                    index={idx}
                                                    tone={isSetor ? 'mint' : 'rose'}
                                                    icon={<Receipt className="h-5 w-5" />}
                                                    title={it.uraian || '-'}
                                                    subtitle={`${safeFmtDate(it.tanggal)} • ${it.no_buku || '-'}`}
                                                    amount={
                                                        isSetor
                                                            ? `-${formatShortRupiah(Number(it.pengeluaran || 0))}`
                                                            : `+${formatShortRupiah(Number(it.jumlah || 0))}`
                                                    }
                                                    amountTone={isSetor ? 'positive' : 'negative'}
                                                    meta={`Saldo ${formatShortRupiah(Number(it.saldo || 0))}`}
                                                    badge={
                                                        <>
                                                            {Number(it.ppn || 0) > 0 && <StatusBadge tone="info" dot={false}>PPN</StatusBadge>}
                                                            {Number(it.pph21 || 0) > 0 && <StatusBadge tone="violet" dot={false}>PPh 21</StatusBadge>}
                                                            {Number(it.pph22 || 0) > 0 && <StatusBadge tone="warning" dot={false}>PPh 22</StatusBadge>}
                                                            {Number(it.pph23 || 0) > 0 && <StatusBadge tone="success" dot={false}>PPh 23</StatusBadge>}
                                                            {Number(it.pb1 || 0) > 0 && <StatusBadge tone="warning" dot={false}>PB 1</StatusBadge>}
                                                        </>
                                                    }
                                                    onClick={() => setSelectedRow({ kind: 'pajak', data: it })}
                                                    showChevron
                                                />
                                            );
                                        })}
                                </MobileCardList>
                            ) : (
                                <div className="sikas-mobile-card p-7 text-center">
                                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-white">
                                        Tidak ada transaksi pajak bulan {currentMonthValue}
                                    </p>
                                </div>
                            )
                        )}

                        {/* ROB */}
                        {activeTab === 'rob' && (
                            Object.values(bkpRobData?.rob_data || {}).length > 0 ? (
                                <div className="space-y-2.5">
                                    {Object.values(bkpRobData?.rob_data || {}).map((grp: any, idx: number) => {
                                        const key = `rob-${idx}`;
                                        const isOpen = Boolean(expandedRob[key]);
                                        const items: any[] = grp.transaksi || grp.items || [];
                                        const groupTotal = Number(
                                            grp.total_belanja ??
                                                grp.total ??
                                                items.reduce((acc, tx) => acc + Number(tx.realisasi || tx.jumlah || 0), 0),
                                        );
                                        return (
                                            <div key={key} className="sikas-mobile-card overflow-hidden">
                                                <motion.button
                                                    type="button"
                                                    whileTap={TAP_CARD}
                                                    onClick={() => setExpandedRob((p) => ({ ...p, [key]: !p[key] }))}
                                                    className="flex w-full items-center gap-3 p-3.5 text-left"
                                                >
                                                    <IconTile tone="sky" size="lg" className="h-11 w-11 shrink-0 rounded-2xl">
                                                        <Layers className="h-5 w-5" />
                                                    </IconTile>
                                                    <div className="min-w-0 flex-1">
                                                        <p className="line-clamp-2 text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            {grp.nama_rekening || grp.rincian_objek || grp.kode || grp.kode_rekening}
                                                        </p>
                                                        <p className="mt-0.5 text-[11px] font-semibold text-slate-400">
                                                            {grp.kode || grp.kode_rekening || '-'} • {items.length} transaksi
                                                        </p>
                                                    </div>
                                                    <div className="flex shrink-0 items-center gap-1.5">
                                                        <span className="sikas-num text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            {formatShortRupiah(groupTotal)}
                                                        </span>
                                                        <ChevronDown className={cn('h-4 w-4 text-slate-400 transition-transform', isOpen && 'rotate-180 text-emerald-600')} />
                                                    </div>
                                                </motion.button>
                                                <AnimatePresence initial={false}>
                                                    {isOpen && (
                                                        <motion.div
                                                            initial={{ opacity: 0, height: 0 }}
                                                            animate={{ opacity: 1, height: 'auto' }}
                                                            exit={{ opacity: 0, height: 0 }}
                                                            transition={EASE_SMOOTH}
                                                            className="divide-y divide-slate-100 border-t border-slate-100 bg-slate-50/70 px-4 py-1 dark:divide-white/6 dark:border-white/8 dark:bg-white/[0.02]"
                                                        >
                                                            {items.map((tx: any, iIdx: number) => (
                                                                <div key={iIdx} className="flex items-center justify-between gap-3 py-2.5">
                                                                    <div className="min-w-0 flex-1">
                                                                        <p className="truncate text-[12px] font-bold text-slate-800 dark:text-slate-100">
                                                                            {tx.uraian || '-'}
                                                                        </p>
                                                                        <p className="text-[10.5px] font-medium text-slate-400">
                                                                            {safeFmtDate(tx.tanggal)} • {tx.no_bukti || '-'}
                                                                        </p>
                                                                    </div>
                                                                    <span className="sikas-num shrink-0 text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                                        {formatRp(Number(tx.realisasi || tx.jumlah || 0))}
                                                                    </span>
                                                                </div>
                                                            ))}
                                                        </motion.div>
                                                    )}
                                                </AnimatePresence>
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <div className="sikas-mobile-card p-7 text-center">
                                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-white">
                                        Belum ada data ROB pada bulan {currentMonthValue}
                                    </p>
                                </div>
                            )
                        )}

                        {/* REK REALISASI */}
                        {activeTab === 'rek_realisasi' && rekRealisasiData?.realisasi && (
                            <MobileCardList>
                                {[
                                    { label: 'Belanja Pakai Habis', val: rekRealisasiData.realisasi.pakai_habis, tone: 'sky' as IconTileTone },
                                    { label: 'Belanja Barang & Jasa', val: rekRealisasiData.realisasi.barang_jasa, tone: 'mint' as IconTileTone },
                                    { label: 'Belanja Modal Peralatan', val: rekRealisasiData.realisasi.modal_peralatan, tone: 'violet' as IconTileTone },
                                    { label: 'Belanja Modal Aset Lainnya', val: rekRealisasiData.realisasi.modal_aset_lain, tone: 'amber' as IconTileTone },
                                ].map((row, idx) => {
                                    const tot = Number(rekRealisasiData.realisasi.total || 0) || 1;
                                    const pct = Math.min(100, Math.round((Number(row.val || 0) / tot) * 100));
                                    return (
                                        <MobileListItem
                                            key={idx}
                                            index={idx}
                                            tone={row.tone}
                                            icon={<BarChart3 className="h-5 w-5" />}
                                            title={row.label}
                                            subtitle={`${pct}% dari total realisasi`}
                                            amount={formatShortRupiah(Number(row.val || 0))}
                                            meta={formatRp(row.val)}
                                            progress={pct}
                                            progressTone={row.tone}
                                        />
                                    );
                                })}
                            </MobileCardList>
                        )}

                        {/* BHP / BHM */}
                        {(activeTab === 'bhp' || activeTab === 'bhm') && (
                            ((activeTab === 'bhp' ? bhpData?.data : bhmData?.data) || []).length > 0 ? (
                                <MobileCardList>
                                    {((activeTab === 'bhp' ? bhpData?.data : bhmData?.data) || [])
                                        .filter((it: any) =>
                                            !searchQuery.trim() ||
                                            String(it.uraian || it.nama_barang || '').toLowerCase().includes(searchQuery.toLowerCase()),
                                        )
                                        .map((it: any, idx: number) => (
                                            <MobileListItem
                                                key={idx}
                                                index={idx}
                                                tone={activeTab === 'bhp' ? 'sky' : 'violet'}
                                                icon={<Package className="h-5 w-5" />}
                                                title={it.uraian || it.nama_barang || '-'}
                                                subtitle={`${safeFmtDate(it.tanggal)} • ${it.volume || 1} ${it.satuan || ''}`}
                                                amount={formatShortRupiah(Number(it.jumlah || 0))}
                                                meta={formatRp(it.jumlah)}
                                            />
                                        ))}
                                </MobileCardList>
                            ) : (
                                <div className="sikas-mobile-card p-7 text-center">
                                    <p className="text-[13.5px] font-extrabold text-slate-800 dark:text-white">
                                        Belum ada data {activeTabObj?.label} pada periode ini
                                    </p>
                                </div>
                            )
                        )}

                        {/* REG / BA / LPKB / REALISASI (Dokumen Resmi — Kartu Ringkas + Buka Kertas Resmi) */}
                        {['reg', 'ba', 'lpkb', 'realisasi'].includes(activeTab) && (
                            <div className="sikas-mobile-card space-y-3.5 p-5">
                                <div className="flex items-center gap-3">
                                    <IconTile tone={BOOK_META[activeTab]?.tone ?? 'mint'} size="lg">
                                        {BOOK_META[activeTab]?.icon ?? <FileText />}
                                    </IconTile>
                                    <div className="min-w-0 flex-1">
                                        <h3 className="text-[14.5px] font-extrabold text-slate-900 dark:text-white">
                                            {activeTabObj?.label}
                                        </h3>
                                        <p className="text-[11.5px] font-medium text-slate-500 dark:text-slate-400">
                                            {BOOK_META[activeTab]?.desc}
                                        </p>
                                    </div>
                                </div>

                                {activeTab === 'lpkb' && lpkbData && (
                                    <div className="space-y-2.5 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3.5 text-[11.5px] dark:border-white/10 dark:bg-white/[0.04]">
                                        <form onSubmit={handleSaveMobileLpkbNomor} className="space-y-1.5 border-b border-slate-200/80 pb-2.5 dark:border-white/10">
                                            <label className="block text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                                Nomor Surat LPKB
                                            </label>
                                            <div className="flex items-center gap-1.5">
                                                <input
                                                    type="text"
                                                    maxLength={120}
                                                    value={mobileLpkbNomor}
                                                    disabled={!canEditLpkbNomor || savingMobileLpkbNomor}
                                                    onChange={(e) => {
                                                        setMobileLpkbNomor(e.target.value);
                                                        setMobileLpkbFeedback(null);
                                                    }}
                                                    className="h-9 min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-2.5 font-mono text-[11px] font-bold text-slate-800 disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                />
                                                <button
                                                    type="submit"
                                                    disabled={!canEditLpkbNomor || savingMobileLpkbNomor}
                                                    className="inline-flex h-9 shrink-0 items-center gap-1 rounded-xl bg-slate-900 px-2.5 text-[10.5px] font-extrabold text-white disabled:opacity-50 dark:bg-lime-400 dark:text-slate-950"
                                                >
                                                    <Save className="h-3 w-3" />
                                                    <span>{savingMobileLpkbNomor ? '...' : 'Simpan'}</span>
                                                </button>
                                            </div>
                                            {mobileLpkbFeedback && (
                                                <p className="text-[10px] font-bold text-emerald-700 dark:text-emerald-300">
                                                    {mobileLpkbFeedback}
                                                </p>
                                            )}
                                        </form>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold text-slate-500 dark:text-slate-400">A.1 Saldo Awal</span>
                                            <span className="font-mono font-bold text-slate-800 dark:text-slate-200">{formatRp(lpkbData.saldo_awal)}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold text-slate-500 dark:text-slate-400">A.2 Penerimaan</span>
                                            <span className="font-mono font-bold text-emerald-700 dark:text-emerald-300">{formatRp(lpkbData.jumlah_penerimaan)}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold text-slate-500 dark:text-slate-400">A.3 Pengeluaran</span>
                                            <span className="font-mono font-bold text-rose-600 dark:text-rose-300">{formatRp(lpkbData.jumlah_pengeluaran)}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-t border-slate-200/80 pt-2 dark:border-white/10">
                                            <span className="font-extrabold text-slate-800 dark:text-white">A.4 Saldo Akhir</span>
                                            <span className="font-mono font-extrabold text-slate-900 dark:text-white">{formatRp(lpkbData.saldo_akhir)}</span>
                                        </div>
                                        <div className="grid grid-cols-3 gap-1.5 border-t border-slate-200/80 pt-2 text-[10px] dark:border-white/10">
                                            <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                                <span className="block text-slate-400">B.1 Tunai</span>
                                                <span className="font-mono font-bold text-slate-800 dark:text-white">{formatRp(lpkbData.saldo_kas_tunai)}</span>
                                            </div>
                                            <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                                <span className="block text-slate-400">B.2 Bank</span>
                                                <span className="font-mono font-bold text-slate-800 dark:text-white">{formatRp(lpkbData.saldo_bank)}</span>
                                            </div>
                                            <div className="rounded-xl bg-white px-2 py-1.5 dark:bg-white/5">
                                                <span className="block text-slate-400">B.3 Pajak</span>
                                                <span className="font-mono font-bold text-slate-800 dark:text-white">{formatRp(lpkbData.pajak_belum_disetor)}</span>
                                            </div>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-t border-slate-200/80 pt-2 dark:border-white/10">
                                            <span className="font-extrabold text-slate-800 dark:text-white">B.4 Saldo Total</span>
                                            <span className="font-mono font-extrabold text-emerald-700 dark:text-lime-300">{formatRp(lpkbData.saldo_total)}</span>
                                        </div>
                                    </div>
                                )}

                                <p className="rounded-2xl bg-slate-50 p-3.5 text-[12px] font-medium leading-relaxed text-slate-600 dark:bg-white/[0.04] dark:text-slate-300">
                                    Dokumen {activeTabObj?.label} tersusun dalam format tabel resmi pemerintah beserta tanda tangan Kepala Sekolah &amp; Bendahara. Anda dapat meninjaunya dalam Mode Kertas Resmi atau langsung mencetak PDF.
                                </p>

                                <div className="grid grid-cols-2 gap-2">
                                    <motion.button
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={onTogglePaperPreview}
                                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-2xl bg-emerald-50 px-3 py-2.5 text-[12px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                                    >
                                        <FileText className="h-4 w-4" />
                                        <span>Lihat Kertas</span>
                                    </motion.button>
                                    <motion.button
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={onPrintCurrentTab}
                                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-2xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-3 py-2.5 text-[12px] font-extrabold text-white shadow-sm"
                                    >
                                        <Printer className="h-4 w-4" />
                                        <span>Cetak PDF</span>
                                    </motion.button>
                                </div>
                            </div>
                        )}
                    </motion.div>
                </AnimatePresence>
            )}

            {/* Sticky Export Bar di atas Bottom Nav */}
            <StickyMobileActionBar>
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={onTogglePaperPreview}
                    className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-slate-100 px-3 py-2 text-[12px] font-extrabold text-slate-700 dark:bg-white/10 dark:text-slate-200"
                >
                    <FileText className="h-4 w-4 text-emerald-600 dark:text-lime-300" />
                    <span>{showPaperPreview ? 'Kartu' : 'Kertas'}</span>
                </motion.button>

                {onDownloadCustomDocx && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onDownloadCustomDocx}
                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-sky-50 px-3 py-2 text-[12px] font-extrabold text-sky-700 ring-1 ring-sky-200/80 dark:bg-sky-500/15 dark:text-sky-300 dark:ring-sky-500/25"
                    >
                        <FileDown className="h-4 w-4" />
                        <span>Word</span>
                    </motion.button>
                )}

                {EXCEL_TABS.has(activeTab) && onExportExcelCurrentTab && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onExportExcelCurrentTab}
                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-[12px] font-extrabold text-emerald-700 ring-1 ring-emerald-200/80 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/25"
                    >
                        <FileSpreadsheet className="h-4 w-4" />
                        <span>Excel</span>
                    </motion.button>
                )}

                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={onPrintCurrentTab}
                    className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2 text-[13px] font-extrabold text-white shadow-md"
                >
                    <Printer className="h-4 w-4" />
                    <span>Cetak {activeTabObj?.label}</span>
                </motion.button>
            </StickyMobileActionBar>

            {/* Bottom Sheet Picker 11 Buku Kas */}
            <BottomSheet
                open={bookPickerOpen}
                onClose={() => setBookPickerOpen(false)}
                title="Pilih Buku Rekapitulasi"
                subtitle="11 jenis buku pembukuan BOSP"
                height="tall"
                icon={
                    <IconTile tone="mint" size="md">
                        <LayoutGrid />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {tabs.map((tab) => {
                        const meta = BOOK_META[tab.id] ?? { desc: 'Buku pembukuan', tone: 'slate' as IconTileTone, icon: <BookOpen /> };
                        const active = tab.id === activeTab;
                        const score = tabAuditScores?.[tab.id];
                        return (
                            <motion.button
                                key={tab.id}
                                type="button"
                                whileTap={TAP_CARD}
                                transition={SPRING_SNAPPY}
                                onClick={() => {
                                    onTabChange(tab.id);
                                    setBookPickerOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center gap-3 rounded-2xl border p-3 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <IconTile tone={meta.tone} size="md">
                                    {meta.icon}
                                </IconTile>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                        {tab.label}
                                    </p>
                                    <p className="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {meta.desc}
                                    </p>
                                </div>
                                {score ? (
                                    <StatusBadge tone={score.compliance_score >= 85 ? 'success' : 'warning'} dot={false}>
                                        {score.compliance_score}%
                                    </StatusBadge>
                                ) : active ? (
                                    <StatusBadge tone="success" dot>Aktif</StatusBadge>
                                ) : null}
                            </motion.button>
                        );
                    })}
                </div>
            </BottomSheet>

            {/* Detail Baris Transaksi Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedRow)}
                onClose={() => setSelectedRow(null)}
                icon={
                    <IconTile tone="mint" size="md">
                        <Wallet />
                    </IconTile>
                }
                title={selectedRow?.data?.uraian || 'Detail Transaksi'}
                subtitle={safeFmtDate(selectedRow?.data?.tanggal)}
                heroAmount={
                    selectedRow?.kind === 'ledger'
                        ? selectedRow.data._penerimaan > 0
                            ? `+${formatRp(selectedRow.data._penerimaan)}`
                            : `-${formatRp(selectedRow.data._pengeluaran)}`
                        : selectedRow?.kind === 'pajak'
                            ? Number(selectedRow.data.pengeluaran || 0) > 0
                                ? `-${formatRp(selectedRow.data.pengeluaran)}`
                                : `+${formatRp(selectedRow.data.jumlah)}`
                            : ''
                }
                details={
                    selectedRow?.kind === 'ledger'
                        ? [
                              { label: 'No. Bukti', value: selectedRow.data.no_bukti || '-' },
                              { label: 'Kode Rekening', value: selectedRow.data.kode_rekening || '-' },
                              { label: 'Penerimaan', value: formatRp(selectedRow.data._penerimaan) },
                              { label: 'Pengeluaran', value: formatRp(selectedRow.data._pengeluaran) },
                              { label: 'Saldo Berjalan', value: formatRp(selectedRow.data._saldo), fullWidth: true },
                          ]
                        : selectedRow?.kind === 'pajak'
                            ? [
                                  { label: 'No. Buku', value: selectedRow.data.no_buku || '-' },
                                  { label: 'No. Kode', value: selectedRow.data.no_kode || '-' },
                                  { label: 'PPN', value: formatRp(selectedRow.data.ppn) },
                                  { label: 'PPh 21', value: formatRp(selectedRow.data.pph21) },
                                  { label: 'PPh 22 / 23', value: `${formatRp(selectedRow.data.pph22)} / ${formatRp(selectedRow.data.pph23)}` },
                                  { label: 'PB 1 (Daerah)', value: formatRp(selectedRow.data.pb1) },
                                  { label: 'Saldo Pajak', value: formatRp(selectedRow.data.saldo) },
                              ]
                            : undefined
                }
                actions={[
                    {
                        id: 'print',
                        label: `Cetak PDF ${activeTabObj?.label}`,
                        icon: <Printer className="h-4 w-4" />,
                        tone: 'primary',
                        onClick: onPrintCurrentTab,
                    },
                ]}
            />
        </div>
    );
}
