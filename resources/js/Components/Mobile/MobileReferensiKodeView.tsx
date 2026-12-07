import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { AnimatePresence, motion } from 'framer-motion';
import {
    AlertTriangle,
    CalendarDays,
    ChevronDown,
    CreditCard,
    Download,
    FileSpreadsheet,
    Layers,
    RefreshCw,
    Search,
    Sparkles,
    Tag,
} from 'lucide-react';
import { useMemo, useState } from 'react';

interface YearStats {
    kegiatan: number;
    rekening: number;
}

export interface MobileReferensiKodeViewProps {
    activeTab: 'kegiatan' | 'rekening' | 'satuan';
    onChangeTab: (tab: 'kegiatan' | 'rekening' | 'satuan') => void;
    selectedYear: string;
    resolvedYears: string[];
    onYearChange: (yr: string) => void;
    statsPerYear: Record<string, YearStats>;
    satuanCount: number;
    selectedYearHasTransactions: boolean;
    // Data & filters
    kegiatanData: any[];
    filteredKegiatan: any[];
    kegiatanLoading: boolean;
    kegiatanSyncing: boolean;
    kegiatanError: string;
    searchKegiatan: string;
    setSearchKegiatan: (q: string) => void;
    kegiatanNewCount: number;
    kegiatanUpdateCount: number;
    rekeningData: any[];
    filteredRekening: any[];
    rekeningLoading: boolean;
    rekeningSyncing: boolean;
    rekeningError: string;
    searchRekening: string;
    setSearchRekening: (q: string) => void;
    rekeningNewCount: number;
    rekeningUpdateCount: number;
    satuanData: any[];
    filteredSatuan: any[];
    satuanLoading: boolean;
    satuanSyncing: boolean;
    satuanError: string;
    searchSatuan: string;
    setSearchSatuan: (q: string) => void;
    satuanNewCount: number;
    satuanUpdateCount: number;
    // Actions
    onFetchData: (tipe: 'kegiatan' | 'rekening' | 'satuan') => void;
    onTriggerSync: (tipe: 'kegiatan' | 'rekening' | 'satuan') => void;
    onExportCsv: (tipe: 'kegiatan' | 'rekening' | 'satuan') => void;
    canWrite?: boolean;
}

/**
 * Tampilan Referensi Kode ARKAS (Kegiatan, Rekening Belanja, Satuan) khusus Android (< md) bergaya Neo-Bento Dark Emerald.
 */
export default function MobileReferensiKodeView({
    activeTab,
    onChangeTab,
    selectedYear,
    resolvedYears,
    onYearChange,
    statsPerYear,
    satuanCount,
    selectedYearHasTransactions,
    kegiatanData,
    filteredKegiatan,
    kegiatanLoading,
    kegiatanSyncing,
    kegiatanError,
    searchKegiatan,
    setSearchKegiatan,
    kegiatanNewCount,
    kegiatanUpdateCount,
    rekeningData,
    filteredRekening,
    rekeningLoading,
    rekeningSyncing,
    rekeningError,
    searchRekening,
    setSearchRekening,
    rekeningNewCount,
    rekeningUpdateCount,
    satuanData,
    filteredSatuan,
    satuanLoading,
    satuanSyncing,
    satuanError,
    searchSatuan,
    setSearchSatuan,
    satuanNewCount,
    satuanUpdateCount,
    onFetchData,
    onTriggerSync,
    onExportCsv,
    canWrite = true,
}: MobileReferensiKodeViewProps) {
    const [yearSheetOpen, setYearSheetOpen] = useState(false);
    const [selectedDetail, setSelectedDetail] = useState<{ kind: 'kegiatan' | 'rekening' | 'satuan'; data: any } | null>(
        null,
    );

    const selectedYearStats = statsPerYear[selectedYear] ?? { kegiatan: 0, rekening: 0 };

    const activeState = useMemo(() => {
        if (activeTab === 'kegiatan') {
            return {
                title: `Kode Kegiatan TA ${selectedYear}`,
                localCount: selectedYearStats.kegiatan,
                pulledData: kegiatanData,
                filteredData: filteredKegiatan,
                loading: kegiatanLoading,
                syncing: kegiatanSyncing,
                error: kegiatanError,
                search: searchKegiatan,
                setSearch: setSearchKegiatan,
                newCount: kegiatanNewCount,
                updateCount: kegiatanUpdateCount,
                placeholder: 'Cari kode, program, atau uraian...',
                icon: <Layers className="h-5 w-5" />,
            };
        }
        if (activeTab === 'rekening') {
            return {
                title: `Rekening Belanja TA ${selectedYear}`,
                localCount: selectedYearStats.rekening,
                pulledData: rekeningData,
                filteredData: filteredRekening,
                loading: rekeningLoading,
                syncing: rekeningSyncing,
                error: rekeningError,
                search: searchRekening,
                setSearch: setSearchRekening,
                newCount: rekeningNewCount,
                updateCount: rekeningUpdateCount,
                placeholder: 'Cari kode atau uraian rekening...',
                icon: <CreditCard className="h-5 w-5" />,
            };
        }
        return {
            title: 'Satuan Baku ARKAS',
            localCount: satuanCount,
            pulledData: satuanData,
            filteredData: filteredSatuan,
            loading: satuanLoading,
            syncing: satuanSyncing,
            error: satuanError,
            search: searchSatuan,
            setSearch: setSearchSatuan,
            newCount: satuanNewCount,
            updateCount: satuanUpdateCount,
            placeholder: 'Cari nama satuan atau unit...',
            icon: <Tag className="h-5 w-5" />,
        };
    }, [
        activeTab,
        filteredKegiatan,
        filteredRekening,
        filteredSatuan,
        kegiatanData,
        kegiatanError,
        kegiatanLoading,
        kegiatanNewCount,
        kegiatanSyncing,
        kegiatanUpdateCount,
        rekeningData,
        rekeningError,
        rekeningLoading,
        rekeningNewCount,
        rekeningSyncing,
        rekeningUpdateCount,
        satuanCount,
        satuanData,
        satuanError,
        satuanLoading,
        satuanNewCount,
        satuanSyncing,
        satuanUpdateCount,
        searchKegiatan,
        searchRekening,
        searchSatuan,
        selectedYear,
        selectedYearStats.kegiatan,
        selectedYearStats.rekening,
        setSearchKegiatan,
        setSearchRekening,
        setSearchSatuan,
    ]);

    const canSync =
        activeState.pulledData.length > 0 &&
        !activeState.loading &&
        !activeState.syncing &&
        (activeState.newCount > 0 || activeState.updateCount > 0);

    return (
        <div className="space-y-4 pb-20 md:hidden">
            {/* 1. Segmented Tab Switcher */}
            <PillTabs
                ariaLabel="Tab Referensi Kode ARKAS"
                variant="segmented"
                fullWidth
                value={activeTab}
                onChange={(k) => onChangeTab(k as 'kegiatan' | 'rekening' | 'satuan')}
                items={[
                    { key: 'kegiatan', label: `Kegiatan (${selectedYearStats.kegiatan})` },
                    { key: 'rekening', label: `Rekening (${selectedYearStats.rekening})` },
                    { key: 'satuan', label: `Satuan (${satuanCount})` },
                ]}
            />

            {/* 2. Neo-Bento Dark Emerald Hero Card */}
            <motion.section
                initial={{ opacity: 0, y: 12, scale: 0.985 }}
                animate={{ opacity: 1, y: 0, scale: 1 }}
                transition={EASE_SMOOTH}
                className="sikas-mobile-hero-emerald sikas-shimmer-line relative overflow-hidden rounded-[28px] border border-emerald-300/20 p-5 text-white"
            >
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-12 -top-12 h-44 w-44 rounded-full bg-lime-300/20 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -bottom-16 -left-12 h-44 w-44 rounded-full bg-emerald-300/20 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 opacity-[0.07]"
                    style={{
                        backgroundImage:
                            'radial-gradient(circle at 1px 1px, rgba(255,255,255,0.9) 1px, transparent 0)',
                        backgroundSize: '18px 18px',
                    }}
                />

                <div className="relative space-y-4">
                    <div className="flex items-center justify-between gap-2">
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[0.12em] text-lime-200 backdrop-blur-md">
                            <Sparkles className="h-3 w-3" />
                            <span>Referensi ARKAS</span>
                        </div>

                        {activeTab === 'satuan' ? (
                            <span className="inline-flex items-center rounded-full border border-white/20 bg-white/15 px-3 py-1 text-[11px] font-extrabold text-white backdrop-blur-md">
                                Global Semua Tahun
                            </span>
                        ) : (
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={() => setYearSheetOpen(true)}
                                className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11.5px] font-extrabold text-white shadow-sm backdrop-blur-md"
                            >
                                <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                                <span>TA {selectedYear}</span>
                                <ChevronDown className="h-3.5 w-3.5 opacity-85" />
                            </motion.button>
                        )}
                    </div>

                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                {activeState.title}
                            </p>
                            <p className="sikas-num mt-1 truncate text-[26px] font-black leading-tight tracking-tight text-white">
                                {activeState.localCount.toLocaleString('id-ID')}{' '}
                                <span className="text-[13px] font-bold text-emerald-100/80">Tersimpan</span>
                            </p>
                            <p className="mt-1 text-[11px] font-semibold text-emerald-100/80">
                                {activeState.pulledData.length > 0
                                    ? `${activeState.pulledData.length} data ditarik dari arkas.db`
                                    : 'Ketuk Tarik Data untuk membandingkan arkas.db'}
                            </p>
                        </div>

                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                            {activeState.icon}
                        </div>
                    </div>

                    {/* 2 Bento Micro-Tiles */}
                    <div className="grid grid-cols-2 gap-2.5">
                        <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3 backdrop-blur-md">
                            <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                Data Baru (ARKAS)
                            </p>
                            <p className="sikas-num mt-1 text-[16px] font-black text-lime-200">
                                {activeState.newCount.toLocaleString('id-ID')}
                            </p>
                        </div>

                        <div className="rounded-[20px] border border-white/15 bg-white/[0.10] p-3 backdrop-blur-md">
                            <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                Perlu Update
                            </p>
                            <p className="sikas-num mt-1 text-[16px] font-black text-amber-200">
                                {activeState.updateCount.toLocaleString('id-ID')}
                            </p>
                        </div>
                    </div>

                    {activeTab !== 'satuan' && selectedYearHasTransactions && (
                        <div className="flex items-center gap-2 rounded-2xl border border-amber-300/30 bg-amber-400/15 px-3 py-2 text-[11px] font-bold text-amber-100">
                            <AlertTriangle className="h-3.5 w-3.5 shrink-0 text-amber-300" />
                            <span>Tahun {selectedYear} sudah memiliki transaksi RKAS/BKU</span>
                        </div>
                    )}
                </div>
            </motion.section>

            {/* Error Banner */}
            {activeState.error && (
                <div className="rounded-2xl border border-rose-200 bg-pastel-rose/70 p-3 text-[11.5px] font-semibold text-rose-700 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300">
                    {activeState.error}
                </div>
            )}

            {/* Quick Search (ketika data sudah ditarik) */}
            {activeState.pulledData.length > 0 && (
                <div className="space-y-2">
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="search"
                            value={activeState.search}
                            onChange={(e) => activeState.setSearch(e.target.value)}
                            placeholder={activeState.placeholder}
                            className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                        />
                    </div>
                    <p className="px-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                        Menampilkan <strong className="sikas-num text-slate-800 dark:text-white">{activeState.filteredData.length}</strong> dari{' '}
                        {activeState.pulledData.length} item
                    </p>
                </div>
            )}

            {/* List Kartu */}
            <AnimatePresence mode="wait">
                <motion.div
                    key={`${activeTab}-${selectedYear}`}
                    variants={mobileFadeSlideVariants}
                    initial="hidden"
                    animate="visible"
                    exit="exit"
                >
                    {activeState.loading ? (
                        <MobileCardSkeleton count={4} />
                    ) : activeState.filteredData.length > 0 ? (
                        <MobileCardList>
                            {activeState.filteredData.map((item: any, idx: number) => {
                                const statusTone: IconTileTone =
                                    item.status === 'Data Baru'
                                        ? 'mint'
                                        : item.status === 'Perlu Update'
                                          ? 'amber'
                                          : 'slate';
                                const statusBadge = (
                                    <StatusBadge
                                        tone={
                                            item.status === 'Data Baru'
                                                ? 'success'
                                                : item.status === 'Perlu Update'
                                                  ? 'warning'
                                                  : 'neutral'
                                        }
                                        dot={false}
                                    >
                                        {item.status || 'Sudah Ada'}
                                    </StatusBadge>
                                );

                                if (activeTab === 'kegiatan') {
                                    return (
                                        <MobileListItem
                                            key={`${item.id_kode}-${idx}`}
                                            index={idx}
                                            tone={statusTone}
                                            icon={<Layers className="h-5 w-5" />}
                                            title={item.uraian_kode || item.sub_program || '-'}
                                            subtitle={`${item.id_kode} • ${item.program || '-'}`}
                                            meta={
                                                item.sumber_dana === 'kinerja'
                                                    ? 'Kinerja'
                                                    : item.sumber_dana === 'semua'
                                                      ? 'Semua'
                                                      : 'Reguler'
                                            }
                                            badge={statusBadge}
                                            onClick={() => setSelectedDetail({ kind: 'kegiatan', data: item })}
                                            showChevron
                                        />
                                    );
                                }

                                if (activeTab === 'rekening') {
                                    const taxes = [
                                        item.is_ppn && 'PPN',
                                        item.is_pph21 && 'PPh21',
                                        item.is_pph22 && 'PPh22',
                                        item.is_pph23 && 'PPh23',
                                        item.is_pph4 && 'PPh4(2)',
                                    ].filter(Boolean);

                                    return (
                                        <MobileListItem
                                            key={`${item.kode_rekening}-${idx}`}
                                            index={idx}
                                            tone={statusTone}
                                            icon={<CreditCard className="h-5 w-5" />}
                                            title={item.rekening || '-'}
                                            subtitle={item.kode_rekening}
                                            meta={taxes.length > 0 ? taxes.join(' · ') : 'Bebas Pajak'}
                                            badge={statusBadge}
                                            onClick={() => setSelectedDetail({ kind: 'rekening', data: item })}
                                            showChevron
                                        />
                                    );
                                }

                                return (
                                    <MobileListItem
                                        key={`${item.ref_satuan_id || item.satuan}-${idx}`}
                                        index={idx}
                                        tone={statusTone}
                                        icon={<Tag className="h-5 w-5" />}
                                        title={item.satuan || '-'}
                                        subtitle={`Unit: ${item.unit || '-'}`}
                                        badge={
                                            <div className="flex flex-wrap items-center gap-1">
                                                <StatusBadge tone={item.is_active ? 'success' : 'danger'} dot={false}>
                                                    {item.is_active ? 'Aktif' : 'Kedaluwarsa'}
                                                </StatusBadge>
                                                {statusBadge}
                                            </div>
                                        }
                                        onClick={() => setSelectedDetail({ kind: 'satuan', data: item })}
                                        showChevron
                                    />
                                );
                            })}
                        </MobileCardList>
                    ) : (
                        <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                            <IconTile tone="mint" size="lg">
                                {activeState.icon}
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                {activeState.search
                                    ? 'Data tidak ditemukan'
                                    : activeTab === 'satuan'
                                      ? 'Belum menarik daftar satuan baku'
                                      : `Siap menarik data TA ${selectedYear}`}
                            </p>
                            <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                                {activeState.search
                                    ? 'Coba ubah kata kunci pencarian Anda.'
                                    : 'Ketuk tombol di bawah untuk menarik daftar terbaru langsung dari database arkas.db.'}
                            </p>
                            {!activeState.search && (
                                <motion.button
                                    type="button"
                                    whileTap={TAP_BUTTON}
                                    onClick={() => onFetchData(activeTab)}
                                    className="mt-4 inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-emerald-800 to-emerald-600 px-5 py-2.5 text-[12px] font-extrabold text-white shadow-md"
                                >
                                    <Download className="h-4 w-4" />
                                    <span>
                                        {activeTab === 'satuan' ? 'Tarik Data Satuan' : `Tarik Data ${selectedYear}`}
                                    </span>
                                </motion.button>
                            )}
                        </div>
                    )}
                </motion.div>
            </AnimatePresence>

            {/* Sticky Action Bar */}
            <StickyMobileActionBar>
                {activeState.pulledData.length > 0 && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={activeState.loading || activeState.syncing}
                        onClick={() => onExportCsv(activeTab)}
                        className="flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-slate-100 px-3 py-2 text-[12px] font-extrabold text-slate-700 disabled:opacity-40 dark:bg-white/10 dark:text-slate-200"
                    >
                        <FileSpreadsheet className="h-4 w-4 text-emerald-600 dark:text-lime-300" />
                        <span>CSV</span>
                    </motion.button>
                )}

                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    disabled={activeState.loading || activeState.syncing}
                    onClick={() => onFetchData(activeTab)}
                    className="flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-50 px-3.5 py-2 text-[12px] font-extrabold text-emerald-800 ring-1 ring-emerald-200 disabled:opacity-50 dark:bg-emerald-500/15 dark:text-emerald-200 dark:ring-emerald-500/25"
                >
                    <Download className="h-4 w-4" />
                    <span>{activeState.loading ? 'Menarik...' : 'Tarik Data'}</span>
                </motion.button>

                {canWrite && (
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        disabled={!canSync}
                        onClick={() => onTriggerSync(activeTab)}
                        className="flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-3.5 py-2 text-[12px] font-extrabold text-white shadow-md disabled:opacity-40"
                    >
                        <RefreshCw className={cn('h-4 w-4', activeState.syncing && 'animate-spin')} />
                        <span>{activeState.syncing ? 'Sync...' : 'Sync DB'}</span>
                    </motion.button>
                )}
            </StickyMobileActionBar>

            {/* Year Picker Bottom Sheet */}
            <BottomSheet
                open={yearSheetOpen}
                onClose={() => setYearSheetOpen(false)}
                title="Pilih Tahun Referensi"
                subtitle="Referensi kode terisolasi per tahun anggaran"
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    {resolvedYears.map((yr) => {
                        const active = yr === selectedYear;
                        const st = statsPerYear[yr] ?? { kegiatan: 0, rekening: 0 };
                        const cnt = activeTab === 'kegiatan' ? st.kegiatan : st.rekening;

                        return (
                            <motion.button
                                key={yr}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => {
                                    onYearChange(yr);
                                    setYearSheetOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <div>
                                    <p className="text-[14px] font-extrabold text-slate-900 dark:text-white">
                                        Tahun {yr}
                                    </p>
                                    <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {cnt.toLocaleString('id-ID')} {activeTab === 'kegiatan' ? 'kode kegiatan' : 'rekening belanja'} lokal
                                    </p>
                                </div>
                                {active && (
                                    <StatusBadge tone="success" dot>
                                        Aktif
                                    </StatusBadge>
                                )}
                            </motion.button>
                        );
                    })}
                </div>
            </BottomSheet>

            {/* Detail Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedDetail)}
                onClose={() => setSelectedDetail(null)}
                icon={
                    <IconTile tone="mint" size="md">
                        {activeState.icon}
                    </IconTile>
                }
                title={
                    selectedDetail?.kind === 'kegiatan'
                        ? selectedDetail.data.uraian_kode
                        : selectedDetail?.kind === 'rekening'
                          ? selectedDetail.data.rekening
                          : selectedDetail?.data?.satuan || 'Detail Referensi'
                }
                subtitle={
                    selectedDetail?.kind === 'kegiatan'
                        ? `Kode: ${selectedDetail.data.id_kode}`
                        : selectedDetail?.kind === 'rekening'
                          ? `Kode: ${selectedDetail.data.kode_rekening}`
                          : `Unit: ${selectedDetail?.data?.unit || '-'}`
                }
                details={
                    selectedDetail?.kind === 'kegiatan'
                        ? [
                              { label: 'Program', value: selectedDetail.data.program || '-', fullWidth: true },
                              { label: 'Sub Program', value: selectedDetail.data.sub_program || '-', fullWidth: true },
                              { label: 'Sumber Dana', value: selectedDetail.data.sumber_dana || 'reguler' },
                              { label: 'Status', value: selectedDetail.data.status || 'Sudah Ada' },
                          ]
                        : selectedDetail?.kind === 'rekening'
                          ? [
                                { label: 'PPN', value: selectedDetail.data.is_ppn ? 'Ya' : 'Tidak' },
                                { label: 'PPh 21', value: selectedDetail.data.is_pph21 ? 'Ya' : 'Tidak' },
                                { label: 'PPh 22', value: selectedDetail.data.is_pph22 ? 'Ya' : 'Tidak' },
                                { label: 'PPh 23', value: selectedDetail.data.is_pph23 ? 'Ya' : 'Tidak' },
                                { label: 'PPh 4(2)', value: selectedDetail.data.is_pph4 ? 'Ya' : 'Tidak' },
                                { label: 'Status', value: selectedDetail.data.status || 'Sudah Ada' },
                            ]
                          : selectedDetail?.kind === 'satuan'
                            ? [
                                  { label: 'ID Satuan', value: selectedDetail.data.ref_satuan_id || '-' },
                                  { label: 'Status ARKAS', value: selectedDetail.data.is_active ? 'Aktif' : 'Kedaluwarsa' },
                              ]
                            : undefined
                }
                actions={[]}
            />
        </div>
    );
}
