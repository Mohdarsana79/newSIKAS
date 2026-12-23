import { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Eye,
    EyeOff,
    FileSpreadsheet,
    Landmark,
    Printer,
    Receipt,
    Search,
    ShieldCheck,
    Users,
    Wallet,
} from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import StatCard from '@/Components/StatCard';
import Surface from '@/Components/ui/Surface';
import PageHeader from '@/Components/ui/PageHeader';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { PageProps } from '@/types';
import PaymentAnalyticsGrid from './Partials/DetailPembayaran/PaymentAnalyticsGrid';
import TopRecipientsBento from './Partials/DetailPembayaran/TopRecipientsBento';
import PaymentRecipientTable from './Partials/DetailPembayaran/PaymentRecipientTable';
import PaymentDetailModal from './Partials/DetailPembayaran/PaymentDetailModal';
import {
    ALL_FILTER,
    ActiveSummaryMetrics,
    BankDistributionPoint,
    DetailPembayaranFilters,
    DetailPembayaranSummary,
    MonthlyTrendPoint,
    RecipientPaymentGroup,
    SortDirection,
    SortField,
    TrendEntryPoint,
    formatCompactId,
    formatRupiah,
    hasDisplayValue,
} from './Partials/DetailPembayaran/types';

interface DetailPembayaranProps extends Record<string, unknown> {
    anggaran: {
        id: number;
        tahun_anggaran: string | number;
        sumber_dana?: string;
        sekolah?: {
            nama_sekolah?: string;
            npsn?: string;
            kecamatan?: string;
        };
    };
    recipients: RecipientPaymentGroup[];
    summary: DetailPembayaranSummary;
    monthly_trend: MonthlyTrendPoint[];
    trend_entries: TrendEntryPoint[];
    banks: string[];
    filters: DetailPembayaranFilters;
}

export default function DetailPembayaran({
    anggaran,
    recipients,
    summary: initialSummary,
    monthly_trend,
    trend_entries,
    banks,
    filters,
}: PageProps<DetailPembayaranProps>) {
    const vRoute = useVariantRoute();

    const [isDarkMode, setIsDarkMode] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedBank, setSelectedBank] = useState<string>(ALL_FILTER);
    const [showUnassigned, setShowUnassigned] = useState(true);
    const [sortField, setSortField] = useState<SortField>('penghasilan');
    const [sortDirection, setSortDirection] = useState<SortDirection>('desc');
    const [selectedRecipient, setSelectedRecipient] = useState<RecipientPaymentGroup | null>(null);

    useEffect(() => {
        const syncTheme = () => setIsDarkMode(document.documentElement.classList.contains('dark'));
        syncTheme();
        const observer = new MutationObserver(syncTheme);
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    // Reset filter bank bila bank yang dipilih sebelumnya tidak ada pada daftar periode baru
    useEffect(() => {
        if (selectedBank !== ALL_FILTER && !banks.some((b) => b.toLowerCase() === selectedBank.toLowerCase())) {
            setSelectedBank(ALL_FILTER);
        }
    }, [banks, selectedBank]);

    const isArkasMode = useMemo(() => {
        if (typeof window === 'undefined') return false;
        return new URLSearchParams(window.location.search).get('uraian_mode') === 'arkas';
    }, [filters.tahap, filters.bulan]);

    const rkasRouteGroup = filters.is_perubahan ? 'rkas-perubahan' : 'rkas';

    const navigateWithPeriod = (nextTahap: number, nextBulan: string) => {
        const params: Record<string, string | number> = {
            tahap: nextTahap,
            bulan: nextBulan,
        };
        if (isArkasMode) {
            params.uraian_mode = 'arkas';
        }
        router.get(vRoute(`${rkasRouteGroup}.detail-pembayaran`, anggaran.id), params, {
            preserveScroll: true,
        });
    };

    const handleBackToRincianPencairan = () => {
        router.get(vRoute(`${rkasRouteGroup}.summary`, anggaran.id), {
            tab: 'Rincian Pencairan',
        });
    };

    const buildExportUrl = (type: 'pdf' | 'excel'): string => {
        const query: Record<string, string | number> = {
            tahap: filters.tahap,
            bulan: filters.bulan,
            include_unassigned: showUnassigned ? 1 : 0,
        };
        if (selectedBank !== ALL_FILTER) {
            query.bank = selectedBank;
        }
        if (searchQuery.trim() !== '') {
            query.search = searchQuery.trim();
        }
        if (isArkasMode) {
            query.uraian_mode = 'arkas';
        }
        return vRoute(`${rkasRouteGroup}.detail-pembayaran.export-${type}`, {
            id: anggaran.id,
            ...query,
        });
    };

    // Penerima yang lolos filter bank & pencarian (sebelum toggle tanpa rekening)
    const recipientsMatchingBankAndSearch = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();

        return recipients.filter((recipient) => {
            if (selectedBank !== ALL_FILTER && recipient.bank.toLowerCase() !== selectedBank.toLowerCase()) {
                return false;
            }
            if (q !== '') {
                const inMeta = [
                    recipient.nama_penerima,
                    recipient.nomor_rekening,
                    recipient.bank,
                    recipient.jabatan,
                ].some((v) => v.toLowerCase().includes(q));

                const inItems = recipient.items.some(
                    (it) =>
                        it.uraian.toLowerCase().includes(q) ||
                        it.kode_rekening.toLowerCase().includes(q) ||
                        it.kode_kegiatan.toLowerCase().includes(q),
                );

                if (!inMeta && !inItems) {
                    return false;
                }
            }
            return true;
        });
    }, [recipients, selectedBank, searchQuery]);

    // Filter grup penerima secara reaktif pada client agar KPI, grafik, dan tabel selalu sinkron
    const filteredRecipients = useMemo(
        () =>
            showUnassigned
                ? recipientsMatchingBankAndSearch
                : recipientsMatchingBankAndSearch.filter((recipient) => !recipient.is_unassigned),
        [recipientsMatchingBankAndSearch, showUnassigned],
    );

    const hiddenUnassignedCount = useMemo(() => {
        if (showUnassigned) return 0;
        return recipientsMatchingBankAndSearch
            .filter((r) => r.is_unassigned)
            .reduce((sum, r) => sum + r.item_count, 0);
    }, [recipientsMatchingBankAndSearch, showUnassigned]);

    const sortedRecipients = useMemo(() => {
        const list = [...filteredRecipients];
        list.sort((a, b) => {
            if (a.is_unassigned !== b.is_unassigned) {
                return a.is_unassigned ? 1 : -1;
            }
            const cmp =
                sortField === 'nomor_rekening' || sortField === 'nama_penerima'
                    ? a[sortField].localeCompare(b[sortField], 'id', { sensitivity: 'base' })
                    : a[sortField] - b[sortField];
            return sortDirection === 'asc' ? cmp : -cmp;
        });
        return list;
    }, [filteredRecipients, sortField, sortDirection]);

    const handleSort = (field: SortField) => {
        if (sortField === field) {
            setSortDirection((prev) => (prev === 'asc' ? 'desc' : 'asc'));
        } else {
            setSortField(field);
            setSortDirection(field === 'nama_penerima' || field === 'nomor_rekening' ? 'asc' : 'desc');
        }
    };

    const activeSummary: ActiveSummaryMetrics = useMemo(() => {
        let totalPenghasilan = 0;
        let totalPpn = 0;
        let totalPph23 = 0;
        let totalPph21 = 0;
        let totalPajak = 0;
        let totalDiterima = 0;
        let totalItems = 0;
        let assignedCount = 0;
        let unassignedItems = 0;

        filteredRecipients.forEach((r) => {
            totalPenghasilan += r.penghasilan;
            totalPpn += r.pot_ppn;
            totalPph23 += r.pot_pph23;
            totalPph21 += r.pot_pph21;
            totalPajak += r.pajak;
            totalDiterima += r.diterima;
            totalItems += r.item_count;
            if (r.is_unassigned) {
                unassignedItems += r.item_count;
            } else {
                assignedCount += 1;
            }
        });

        const taxRatio = totalPenghasilan > 0 ? (totalPajak / totalPenghasilan) * 100 : 0;
        const netRatio = totalPenghasilan > 0 ? (totalDiterima / totalPenghasilan) * 100 : 0;
        const assignedItems = Math.max(0, totalItems - unassignedItems);
        const assignedItemCoverage = totalItems > 0 ? (assignedItems / totalItems) * 100 : 0;

        return {
            totalPenghasilan,
            totalPpn,
            totalPph23,
            totalPph21,
            totalPajak,
            totalDiterima,
            totalItems,
            assignedCount,
            unassignedItems,
            taxRatio,
            netRatio,
            assignedItemCoverage,
        };
    }, [filteredRecipients]);

    const activeMonthlyTrend = useMemo(() => {
        if (selectedBank === ALL_FILTER && searchQuery.trim() === '' && showUnassigned) {
            return monthly_trend;
        }
        const q = searchQuery.trim().toLowerCase();
        const byMonth: Record<string, MonthlyTrendPoint> = {};
        filters.tahap_months.forEach((m) => {
            byMonth[m] = { bulan: m, penghasilan: 0, pajak: 0, diterima: 0, item_count: 0 };
        });

        trend_entries.forEach((entry) => {
            if (!byMonth[entry.bulan]) return;
            if (!showUnassigned && entry.is_unassigned) return;
            if (selectedBank !== ALL_FILTER && entry.bank.toLowerCase() !== selectedBank.toLowerCase()) return;
            if (q !== '' && !entry.search_blob.includes(q)) return;

            byMonth[entry.bulan].penghasilan += entry.penghasilan;
            byMonth[entry.bulan].pajak += entry.pajak;
            byMonth[entry.bulan].diterima += entry.diterima;
            byMonth[entry.bulan].item_count += entry.item_count;
        });

        return filters.tahap_months.map((m) => byMonth[m]);
    }, [monthly_trend, trend_entries, selectedBank, searchQuery, showUnassigned, filters.tahap_months]);

    const topRecipients = useMemo(
        () =>
            [...filteredRecipients]
                .filter((r) => !r.is_unassigned)
                .sort((a, b) => b.penghasilan - a.penghasilan)
                .slice(0, 10),
        [filteredRecipients],
    );

    const totalAssignedPenghasilan = useMemo(
        () => filteredRecipients.filter((r) => !r.is_unassigned).reduce((sum, r) => sum + r.penghasilan, 0),
        [filteredRecipients],
    );

    const bankDistribution: BankDistributionPoint[] = useMemo(() => {
        const map = new Map<string, BankDistributionPoint>();
        filteredRecipients.forEach((r) => {
            const label = r.is_unassigned
                ? 'Tanpa Rekening'
                : hasDisplayValue(r.bank)
                    ? r.bank
                    : 'Bank Lainnya / Belum Diisi';
            const normKey = label.toLowerCase();
            const current = map.get(normKey) || { label, value: 0, count: 0 };
            current.value += r.penghasilan;
            current.count += 1;
            map.set(normKey, current);
        });
        return Array.from(map.values()).sort((a, b) => b.value - a.value);
    }, [filteredRecipients]);

    const unassignedDescription =
        activeSummary.totalItems === 0 && hiddenUnassignedCount === 0
            ? 'Tidak ada data pada filter ini'
            : hiddenUnassignedCount > 0
                ? `${hiddenUnassignedCount} item tanpa rekening disembunyikan`
                : activeSummary.unassignedItems > 0
                    ? `${activeSummary.unassignedItems} item belum punya rekening`
                    : 'Semua item sudah memiliki rekening';

    const jenisRkasLabel = filters.is_perubahan ? 'RKAS Perubahan' : 'RKAS Awal';

    return (
        <AuthenticatedLayout>
            <Head title={`Detail Pembayaran - ${anggaran.sumber_dana || 'BOS'} ${anggaran.tahun_anggaran}`} />

            <div className="mx-auto max-w-[1440px] space-y-4 px-3 pb-10 sm:px-6">
                <PageHeader
                    breadcrumb={[
                        { label: 'Penganggaran' },
                        { label: jenisRkasLabel, href: vRoute(`${rkasRouteGroup}.summary`, anggaran.id) },
                        {
                            label: 'Rincian Pencairan',
                            href: `${vRoute(`${rkasRouteGroup}.summary`, anggaran.id)}?tab=Rincian+Pencairan`,
                        },
                        { label: 'Detail Pembayaran' },
                    ]}
                    icon={
                        <IconTile tone="ink" size="lg">
                            <Landmark />
                        </IconTile>
                    }
                    title="Detail Pembayaran Penerima"
                    badge={
                        <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge tone="violet" dot={false}>
                                {anggaran.sumber_dana || 'BOS REGULER'} {anggaran.tahun_anggaran}
                            </StatusBadge>
                            <StatusBadge tone={filters.is_perubahan ? 'warning' : 'lime'} dot={false}>
                                {jenisRkasLabel} • Tahap {filters.tahap}
                            </StatusBadge>
                            <StatusBadge tone="info" dot={false}>
                                {filters.bulan === ALL_FILTER ? 'Semua Bulan' : filters.bulan}
                            </StatusBadge>
                        </div>
                    }
                    subtitle={`${anggaran.sekolah?.nama_sekolah || '-'} • Analisis penerimaan dana & potongan pajak per nomor rekening penerima.`}
                    actions={
                        <button
                            type="button"
                            onClick={handleBackToRincianPencairan}
                            className="inline-flex items-center gap-2 rounded-2xl border border-slate-200/90 bg-white px-4 py-2.5 text-[12px] font-extrabold text-slate-700 shadow-sm transition hover:-translate-y-0.5 hover:border-lime-400 hover:bg-lime-50/70 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            Kembali ke Rincian Pencairan
                        </button>
                    }
                />

                {/* Toolbar Filter & Export Neo-Bento */}
                <Surface padding="sm" overflowVisible className="animate-rise">
                    <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <div className="flex items-center gap-2 rounded-2xl border border-slate-200/80 bg-slate-50/80 px-3 py-1.5 dark:border-white/10 dark:bg-white/[0.03]">
                                <span className="text-[9.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                    Tahap
                                </span>
                                <select
                                    value={filters.tahap}
                                    onChange={(e) => navigateWithPeriod(Number(e.target.value), ALL_FILTER)}
                                    className="border-0 bg-transparent py-1 pl-0.5 pr-6 text-[12px] font-extrabold text-slate-800 focus:ring-0 dark:text-white"
                                >
                                    <option
                                        value={1}
                                        disabled={!filters.allowed_tahaps.includes(1)}
                                        className="dark:bg-slate-900"
                                    >
                                        Tahap 1 {!filters.allowed_tahaps.includes(1) ? '(RKAS Awal)' : ''}
                                    </option>
                                    <option
                                        value={2}
                                        disabled={!filters.allowed_tahaps.includes(2)}
                                        className="dark:bg-slate-900"
                                    >
                                        Tahap 2 {!filters.allowed_tahaps.includes(2) ? '(Perubahan/SiLPA)' : ''}
                                    </option>
                                </select>
                            </div>

                            <ModernMonthSelector
                                label="Bulan"
                                value={filters.bulan}
                                allowAll
                                allLabel="Semua Bulan"
                                showStepButtons={false}
                                months={filters.tahap_months}
                                onChange={(val) => navigateWithPeriod(filters.tahap, val)}
                            />

                            <div className="flex items-center gap-2 rounded-2xl border border-slate-200/80 bg-slate-50/80 px-3 py-1.5 dark:border-white/10 dark:bg-white/[0.03]">
                                <span className="text-[9.5px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                    Bank
                                </span>
                                <select
                                    value={selectedBank}
                                    onChange={(e) => setSelectedBank(e.target.value)}
                                    className="border-0 bg-transparent py-1 pl-0.5 pr-6 text-[12px] font-extrabold text-slate-800 focus:ring-0 dark:text-white"
                                >
                                    <option value={ALL_FILTER} className="dark:bg-slate-900">
                                        Semua Bank
                                    </option>
                                    {banks.map((bank) => (
                                        <option key={bank} value={bank} className="dark:bg-slate-900">
                                            {bank}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative">
                                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Cari rekening, nama, uraian..."
                                    className="w-56 rounded-2xl border border-slate-200/90 bg-slate-50/70 py-2 pl-9 pr-3 text-[12px] font-semibold text-slate-800 transition focus:border-lime-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:bg-white/10"
                                />
                            </div>

                            <button
                                type="button"
                                onClick={() => setShowUnassigned((prev) => !prev)}
                                className={`inline-flex items-center gap-1.5 rounded-2xl border px-3.5 py-2 text-[11.5px] font-extrabold transition ${
                                    showUnassigned
                                        ? 'border-amber-300/90 bg-pastel-amber text-amber-800 dark:border-amber-400/30 dark:bg-amber-400/15 dark:text-amber-200'
                                        : 'border-slate-200 bg-white text-slate-500 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-300'
                                }`}
                                title="Tampilkan atau sembunyikan item yang belum memiliki nomor rekening dan nama penerima"
                            >
                                {showUnassigned ? <Eye className="h-3.5 w-3.5" /> : <EyeOff className="h-3.5 w-3.5" />}
                                <span>Tanpa Rekening</span>
                                {initialSummary.unassigned_item_count > 0 && (
                                    <span className="rounded-full bg-amber-200/90 px-1.5 py-0.5 text-[10px] font-black text-amber-950 dark:bg-amber-400/25 dark:text-amber-200">
                                        {initialSummary.unassigned_item_count}
                                    </span>
                                )}
                            </button>

                            <a
                                href={buildExportUrl('pdf')}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-4 py-2 text-[11.5px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                            >
                                <Printer className="h-4 w-4" />
                                Cetak PDF
                            </a>

                            <a
                                href={buildExportUrl('excel')}
                                className="inline-flex items-center gap-1.5 rounded-2xl bg-mint px-4 py-2 text-[11.5px] font-extrabold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-emerald-600"
                            >
                                <FileSpreadsheet className="h-4 w-4" />
                                Export Excel
                            </a>
                        </div>
                    </div>
                </Surface>

                {/* Baris 1: 4 StatCard Neo-Bento Full-Color */}
                <div className="grid grid-cols-1 items-stretch gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="animate-rise h-full" style={{ animationDelay: '60ms' }}>
                        <StatCard
                            title="Total Penghasilan (Bruto)"
                            value={formatRupiah(activeSummary.totalPenghasilan)}
                            tooltip={formatRupiah(activeSummary.totalPenghasilan)}
                            description={`${activeSummary.totalItems} item belanja terpilih`}
                            trend={{ value: `Tahap ${filters.tahap}`, isPositive: true }}
                            tone="violet"
                            progress={activeSummary.totalPenghasilan > 0 ? 100 : 0}
                            progressLabel={activeSummary.totalPenghasilan > 0 ? '100%' : '0%'}
                            icon={<Wallet />}
                        />
                    </div>
                    <div className="animate-rise h-full" style={{ animationDelay: '110ms' }}>
                        <StatCard
                            title="Diterima Bersih (Neto)"
                            value={formatRupiah(activeSummary.totalDiterima)}
                            tooltip={formatRupiah(activeSummary.totalDiterima)}
                            description="Total bersih siap transfer"
                            trend={{ value: `${activeSummary.netRatio.toFixed(1)}%`, isPositive: true }}
                            tone="mint"
                            progress={activeSummary.netRatio}
                            progressLabel={`${activeSummary.netRatio.toFixed(1)}%`}
                            icon={<ShieldCheck />}
                        />
                    </div>
                    <div className="animate-rise h-full" style={{ animationDelay: '160ms' }}>
                        <StatCard
                            title="Total Potongan Pajak"
                            value={formatRupiah(activeSummary.totalPajak)}
                            tooltip={`PPN ${formatRupiah(activeSummary.totalPpn)} · PPh 23 ${formatRupiah(activeSummary.totalPph23)} · PPh 21 ${formatRupiah(activeSummary.totalPph21)}`}
                            description={`PPN ${formatCompactId(activeSummary.totalPpn)} · PPh23 ${formatCompactId(activeSummary.totalPph23)} · PPh21 ${formatCompactId(activeSummary.totalPph21)}`}
                            trend={{ value: `${activeSummary.taxRatio.toFixed(2)}%`, isPositive: activeSummary.totalPajak === 0 }}
                            tone="amber"
                            progress={Math.min(100, activeSummary.taxRatio)}
                            progressLabel={`${activeSummary.taxRatio.toFixed(2)}%`}
                            icon={<Receipt />}
                        />
                    </div>
                    <div className="animate-rise h-full" style={{ animationDelay: '210ms' }}>
                        <StatCard
                            title="Rekening Penerima Aktif"
                            value={`${activeSummary.assignedCount} Penerima`}
                            tooltip={unassignedDescription}
                            description={unassignedDescription}
                            trend={{
                                value:
                                    activeSummary.totalItems === 0
                                        ? 'Kosong'
                                        : activeSummary.unassignedItems === 0
                                            ? 'Lengkap'
                                            : `${activeSummary.unassignedItems} Kosong`,
                                isPositive: activeSummary.totalItems > 0 && activeSummary.unassignedItems === 0,
                            }}
                            tone="sky"
                            progress={activeSummary.assignedItemCoverage}
                            progressLabel={`${activeSummary.assignedItemCoverage.toFixed(0)}%`}
                            icon={<Users />}
                        />
                    </div>
                </div>

                {/* Baris 2: Tren Pembayaran Bulanan (7 Kolom) + Komposisi Pajak / Bank (5 Kolom) */}
                <PaymentAnalyticsGrid
                    tahap={filters.tahap}
                    selectedBulan={filters.bulan}
                    monthlyTrend={activeMonthlyTrend}
                    activeSummary={activeSummary}
                    bankDistribution={bankDistribution}
                    isDarkMode={isDarkMode}
                    onSelectBulan={(bulan) => navigateWithPeriod(filters.tahap, bulan)}
                />

                {/* Baris 3: Peringkat Top 10 Penerima Interaktif (Kartu Peringkat + Mode Grafik) */}
                <TopRecipientsBento
                    topRecipients={topRecipients}
                    totalAssignedPenghasilan={totalAssignedPenghasilan}
                    isDarkMode={isDarkMode}
                    onSelectRecipient={setSelectedRecipient}
                />

                {/* Baris 4: Tabel Penerima Pembayaran Modern + Kartu Mobile */}
                <PaymentRecipientTable
                    recipients={sortedRecipients}
                    activeSummary={activeSummary}
                    sortField={sortField}
                    sortDirection={sortDirection}
                    onSort={handleSort}
                    onSelectRecipient={setSelectedRecipient}
                />
            </div>

            <PaymentDetailModal
                recipient={selectedRecipient}
                onClose={() => setSelectedRecipient(null)}
            />
        </AuthenticatedLayout>
    );
}
