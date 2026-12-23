import BottomSheet from '@/Components/Mobile/BottomSheet';
import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { EASE_SMOOTH, mobileFadeSlideVariants, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import {
    CalendarDays,
    ChevronDown,
    ClipboardList,
    Edit,
    Eye,
    FileCheck2,
    FileText,
    List,
    Plus,
    Printer,
    Search,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { ReactNode, useMemo, useState } from 'react';

export interface BastSpYear {
    id: number;
    tahun_anggaran: string;
}

export interface MobileBastSpViewProps {
    docType: 'bast' | 'surat_pesanan' | 'shp' | 'bap' | 'spk';
    items: any[];
    loading: boolean;
    totalCount: number;
    years: BastSpYear[];
    selectedYear: string;
    onYearChange: (yearId: string) => void;
    search: string;
    onSearchChange: (val: string) => void;
    customTemplatesCount: number;
    activeTemplateName?: string | null;
    templateSelectorSlot?: ReactNode;
    onOpenCreate: () => void;
    onOpenTemplates: () => void;
    onPreview: (item: any) => void;
    onPrint: (item: any) => void;
    onDownloadDocx?: (item: any) => void;
    onDetail?: (item: any) => void;
    onEdit: (item: any) => void;
    onDelete: (id: number) => void;
    canWrite?: boolean;
}

const BAST_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'bast.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-bast.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-bast.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-bast.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-bast.index' },
];

const SP_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'surat-pesanan.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-surat-pesanan.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-surat-pesanan.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-surat-pesanan.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-surat-pesanan.index' },
];

const SHP_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'shp.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-shp.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-shp.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-shp.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-shp.index' },
];

const BAP_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'bap.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-bap.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-bap.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-bap.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-bap.index' },
];

const SPK_VARIANTS = [
    { key: 'reguler', prefix: '', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'spk.index' },
    { key: 'kinerja', prefix: 'kinerja-', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-spk.index' },
    { key: 'silpa', prefix: 'silpa-', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-spk.index' },
    { key: 'kinerja_silpa', prefix: 'kinerja-silpa-', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-spk.index' },
    { key: 'bosda', prefix: 'bosda-', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-spk.index' },
];

/**
 * Tampilan bersama BAST & Surat Pesanan khusus Android (< md) bergaya Neo-Bento Dark Emerald:
 * - Strip switcher 4 varian BOSP 1-baris
 * - Neo-Bento Dark Emerald Hero Card + Year Picker Bottom Sheet + Template Kustom tile
 * - Pencarian cepat + Daftar kartu interaktif -> ketuk membuka Bottom Sheet Detail/Preview/Cetak/Edit/Hapus
 * - Sticky Action Bar "+ Tambah BAST / Surat Pesanan"
 */
export default function MobileBastSpView({
    docType,
    items,
    loading,
    totalCount,
    years,
    selectedYear,
    onYearChange,
    search,
    onSearchChange,
    customTemplatesCount,
    activeTemplateName,
    templateSelectorSlot,
    onOpenCreate,
    onOpenTemplates,
    onPreview,
    onPrint,
    onDownloadDocx,
    onDetail,
    onEdit,
    onDelete,
    canWrite = true,
}: MobileBastSpViewProps) {
    const routePrefix = usePage<any>().props.routePrefix || '';
    const [yearSheetOpen, setYearSheetOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<any | null>(null);

    const isBast = docType === 'bast';
    const isShp = docType === 'shp';
    const isBap = docType === 'bap';
    const isSpk = docType === 'spk';
    const supportsMultiBku = isBast || docType === 'surat_pesanan' || isShp || isBap;
    const docLabel = isBast ? 'BAST' : isShp ? 'SHP' : isBap ? 'BAP' : isSpk ? 'SPK' : 'Surat Pesanan';
    const docShort = isBast ? 'No. BAST' : isShp ? 'No. SHP' : isBap ? 'No. BAP' : isSpk ? 'No. SPK' : 'No. SP';
    const variants = isBast ? BAST_VARIANTS : isShp ? SHP_VARIANTS : isBap ? BAP_VARIANTS : isSpk ? SPK_VARIANTS : SP_VARIANTS;
    const activeVariant = variants.find((v) => v.prefix === routePrefix) ?? variants[0];

    const selectedYearObj = years.find((y) => String(y.id) === String(selectedYear));

    const selectedActions = useMemo<MobileSheetAction[]>(() => {
        if (!selectedItem) return [];
        const list: MobileSheetAction[] = [
            {
                id: 'preview',
                label: activeTemplateName ? `Preview (${activeTemplateName})` : `Preview ${docLabel}`,
                icon: <Eye className="h-4 w-4" />,
                tone: 'sky',
                onClick: () => onPreview(selectedItem),
            },
            {
                id: 'print',
                label: activeTemplateName ? `Cetak PDF (${activeTemplateName})` : `Cetak PDF ${docLabel}`,
                icon: <Printer className="h-4 w-4" />,
                tone: 'primary',
                onClick: () => onPrint(selectedItem),
            },
        ];

        if (activeTemplateName && onDownloadDocx) {
            list.push({
                id: 'docx',
                label: `Unduh Word (.docx)`,
                icon: <FileText className="h-4 w-4" />,
                tone: 'secondary',
                onClick: () => onDownloadDocx(selectedItem),
            });
        }

        if (onDetail) {
            list.push({
                id: 'detail',
                label: `Rincian Barang ${docLabel}`,
                icon: <List className="h-4 w-4" />,
                tone: 'secondary',
                onClick: () => onDetail(selectedItem),
            });
        }

        if (canWrite) {
            list.push(
                {
                    id: 'edit',
                    label: `Edit ${docLabel}`,
                    icon: <Edit className="h-4 w-4" />,
                    tone: 'amber',
                    onClick: () => onEdit(selectedItem),
                },
                {
                    id: 'delete',
                    label: `Hapus ${docLabel}`,
                    icon: <Trash2 className="h-4 w-4" />,
                    tone: 'danger',
                    onClick: () => onDelete(selectedItem.id),
                },
            );
        }

        return list;
    }, [activeTemplateName, canWrite, docLabel, onDelete, onDetail, onDownloadDocx, onEdit, onPreview, onPrint, selectedItem]);

    const switchVariant = (routeName: string) => {
        try {
            router.visit(route(routeName));
        } catch {
            // noop
        }
    };

    const getDocNumber = (item: any) =>
        (isBast ? item?.nomor_bast : isShp ? item?.nomor_shp : isBap ? item?.nomor_bap : isSpk ? item?.nomor_spk : item?.nomor_sp) || '-';

    return (
        <div className="space-y-4 pb-20 md:hidden">
            {/* 1. Strip Varian BOSP 1-Baris */}
            <div className="no-scrollbar -mx-3.5 flex items-center gap-1.5 overflow-x-auto px-3.5 py-0.5">
                {variants.map((v) => {
                    const active = v.key === activeVariant.key;
                    return (
                        <motion.button
                            key={v.key}
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => !active && switchVariant(v.routeName)}
                            className={cn(
                                'shrink-0 rounded-full px-3.5 py-2 text-[11.5px] font-extrabold transition',
                                active
                                    ? 'bg-emerald-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                            )}
                        >
                            {v.shortLabel}
                        </motion.button>
                    );
                })}
            </div>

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
                            <span>SPJ · {activeVariant.fullLabel}</span>
                        </div>

                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setYearSheetOpen(true)}
                            className="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11.5px] font-extrabold text-white shadow-sm backdrop-blur-md"
                        >
                            <CalendarDays className="h-3.5 w-3.5 text-lime-300" />
                            <span>{selectedYearObj ? `TA ${selectedYearObj.tahun_anggaran}` : 'Semua Tahun'}</span>
                            <ChevronDown className="h-3.5 w-3.5 opacity-85" />
                        </motion.button>
                    </div>

                    <div className="flex items-center justify-between gap-3 rounded-[22px] border border-white/15 bg-black/15 p-4 backdrop-blur-md">
                        <div className="min-w-0 flex-1">
                            <p className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-emerald-100/75">
                                Total {docLabel} Terdaftar
                            </p>
                            <p className="sikas-num mt-1 truncate text-[28px] font-black leading-tight tracking-tight text-white">
                                {totalCount.toLocaleString('id-ID')}{' '}
                                <span className="text-[13px] font-bold text-emerald-100/80">Dokumen</span>
                            </p>
                            <p className="mt-1 text-[11px] font-semibold text-emerald-100/80">
                                Menampilkan {items.length} baris sesuai filter aktif
                            </p>
                        </div>

                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                            {isBast ? <FileCheck2 className="h-6 w-6" /> : <ClipboardList className="h-6 w-6" />}
                        </div>
                    </div>

                    {/* 2 Bento Micro-Tiles */}
                    <div className={canWrite ? 'grid grid-cols-2 gap-2.5' : 'grid grid-cols-1 gap-2.5'}>
                        <motion.button
                            type="button"
                            whileTap={TAP_CARD}
                            onClick={() => setYearSheetOpen(true)}
                            className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-400/20 text-sky-200 ring-1 ring-sky-300/30">
                                    <CalendarDays className="h-4 w-4" />
                                </span>
                                <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-emerald-100/80">
                                    Filter
                                </span>
                            </div>
                            <div className="mt-2">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                    Tahun Anggaran
                                </p>
                                <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                    {years.length} Pilihan
                                </p>
                            </div>
                        </motion.button>

                        {canWrite && (
                            <motion.button
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={onOpenTemplates}
                                className="flex flex-col justify-between rounded-[20px] border border-white/15 bg-white/[0.10] p-3.5 text-left backdrop-blur-md transition active:bg-white/[0.16]"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-lime-400/20 text-lime-200 ring-1 ring-lime-300/30">
                                        <FileText className="h-4 w-4" />
                                    </span>
                                    <span className="rounded-full bg-white/10 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-lime-200">
                                        Word
                                    </span>
                                </div>
                                <div className="mt-2">
                                    <p className="text-[9.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-100/75">
                                        Template Kustom
                                    </p>
                                    <p className="sikas-num mt-0.5 text-[15px] font-black text-white">
                                        {customTemplatesCount} Desain
                                    </p>
                                </div>
                            </motion.button>
                        )}
                    </div>
                </div>
            </motion.section>

            {/* Template Selector Slot (jika tersedia) */}
            {templateSelectorSlot && <div className="sikas-mobile-card p-3">{templateSelectorSlot}</div>}

            {/* 3. Pencarian Cepat */}
            <div className="relative">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    type="search"
                    value={search}
                    onChange={(e) => onSearchChange(e.target.value)}
                    placeholder={
                        supportsMultiBku
                            ? `Cari No. Nota, uraian BKU, atau ${docShort}...`
                            : `Cari uraian BKU atau ${docShort}...`
                    }
                    className="w-full rounded-full border border-slate-200/90 bg-white py-2.5 pl-10 pr-4 text-[13px] font-semibold text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                />
            </div>

            {/* 4. Daftar Kartu */}
            <AnimatePresence mode="wait">
                <motion.div
                    key={`${selectedYear}-${search}`}
                    variants={mobileFadeSlideVariants}
                    initial="hidden"
                    animate="visible"
                    exit="exit"
                >
                    {loading ? (
                        <MobileCardSkeleton count={4} />
                    ) : items.length > 0 ? (
                        <MobileCardList>
                            {items.map((item, idx) => (
                                <MobileListItem
                                    key={item.id}
                                    index={idx}
                                    tone={isBast ? 'violet' : 'amber'}
                                    icon={isBast ? <FileCheck2 className="h-5 w-5" /> : <ClipboardList className="h-5 w-5" />}
                                    title={item.uraian || '-'}
                                    subtitle={
                                        supportsMultiBku
                                            ? `${docShort}: ${getDocNumber(item)} • Nota: ${item.nomor_nota_display || '-'}`
                                            : `${docShort}: ${getDocNumber(item)}`
                                    }
                                    meta={item.tanggal}
                                    badge={
                                        activeTemplateName || (supportsMultiBku && item.bku_count > 1) ? (
                                            <div className="flex flex-wrap items-center gap-1">
                                                {supportsMultiBku && item.bku_count > 1 && (
                                                    <StatusBadge tone="violet" dot={false}>
                                                        {item.bku_count} BKU
                                                    </StatusBadge>
                                                )}
                                                {activeTemplateName && (
                                                    <StatusBadge tone="violet" dot={false}>
                                                        {activeTemplateName}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        ) : undefined
                                    }
                                    onClick={() => setSelectedItem(item)}
                                    showChevron
                                />
                            ))}
                        </MobileCardList>
                    ) : (
                        <div className="sikas-mobile-card flex flex-col items-center p-7 text-center">
                            <IconTile tone="slate" size="lg">
                                {isBast ? <FileCheck2 /> : <ClipboardList />}
                            </IconTile>
                            <p className="mt-3 text-[14px] font-extrabold text-slate-900 dark:text-white">
                                Tidak ada data {docLabel}
                            </p>
                            <p className="mt-1 max-w-[260px] text-[11.5px] font-medium leading-relaxed text-slate-400">
                                {search || selectedYear
                                    ? 'Ubah kata kunci pencarian atau pilih Semua Tahun.'
                                    : `Ketuk tombol Tambah ${docLabel} di bawah untuk membuat dokumen baru dari BKU.`}
                            </p>
                        </div>
                    )}
                </motion.div>
            </AnimatePresence>

            {/* 5. Sticky Action Bar */}
            {canWrite && (
                <StickyMobileActionBar>
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenCreate}
                        className="flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-800 to-emerald-600 px-4 py-2.5 text-[13px] font-extrabold text-white shadow-md"
                    >
                        <Plus className="h-4 w-4" />
                        <span>Tambah {docLabel}</span>
                    </motion.button>
                </StickyMobileActionBar>
            )}

            {/* 6. Year Picker Bottom Sheet */}
            <BottomSheet
                open={yearSheetOpen}
                onClose={() => setYearSheetOpen(false)}
                title={`Pilih Tahun ${docLabel}`}
                subtitle="Filter dokumen berdasarkan tahun anggaran"
                icon={
                    <IconTile tone="mint" size="md">
                        <CalendarDays />
                    </IconTile>
                }
            >
                <div className="space-y-2">
                    <motion.button
                        type="button"
                        whileTap={TAP_CARD}
                        onClick={() => {
                            onYearChange('');
                            setYearSheetOpen(false);
                        }}
                        className={cn(
                            'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                            selectedYear === ''
                                ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                        )}
                    >
                        <span className="text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                            Semua Tahun Anggaran
                        </span>
                        {selectedYear === '' && (
                            <StatusBadge tone="success" dot>
                                Aktif
                            </StatusBadge>
                        )}
                    </motion.button>

                    {years.map((y) => {
                        const active = String(y.id) === String(selectedYear);
                        return (
                            <motion.button
                                key={y.id}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => {
                                    onYearChange(String(y.id));
                                    setYearSheetOpen(false);
                                }}
                                className={cn(
                                    'flex w-full items-center justify-between gap-3 rounded-2xl border p-3.5 text-left transition',
                                    active
                                        ? 'border-emerald-500 bg-emerald-50/80 dark:border-lime-400/50 dark:bg-lime-400/10'
                                        : 'border-slate-100 bg-white dark:border-white/8 dark:bg-white/[0.03]',
                                )}
                            >
                                <span className="sikas-num text-[14px] font-extrabold text-slate-900 dark:text-white">
                                    Tahun {y.tahun_anggaran}
                                </span>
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

            {/* 7. Action Bottom Sheet per Item */}
            <MobileActionSheet
                open={Boolean(selectedItem)}
                onClose={() => setSelectedItem(null)}
                icon={
                    <IconTile tone={isBast ? 'violet' : 'amber'} size="md">
                        {isBast ? <FileCheck2 /> : <ClipboardList />}
                    </IconTile>
                }
                title={selectedItem?.uraian || `Detail ${docLabel}`}
                subtitle={selectedItem ? `${docShort}: ${getDocNumber(selectedItem)} • ${selectedItem.tanggal}` : ''}
                details={
                    selectedItem
                        ? [
                              { label: docShort, value: getDocNumber(selectedItem) },
                              ...(supportsMultiBku
                                  ? [
                                        { label: 'No. Nota', value: selectedItem.nomor_nota_display || '-' },
                                        ...(selectedItem.bku_count > 1
                                            ? [{ label: 'Jumlah BKU', value: `${selectedItem.bku_count} Transaksi` }]
                                            : []),
                                    ]
                                  : []),
                              { label: 'Tanggal', value: selectedItem.tanggal || '-' },
                          ]
                        : undefined
                }
                actions={selectedActions}
            />
        </div>
    );
}
