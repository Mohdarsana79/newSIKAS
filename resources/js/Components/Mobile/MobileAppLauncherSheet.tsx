import BottomSheet from '@/Components/Mobile/BottomSheet';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import useColorMode from '@/Hooks/useColorMode';
import { SPRING_SNAPPY, TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import {
    canAccessFeatureModule,
    OPEN_ARKAS_PATH_MODAL_EVENT,
} from '@/Utils/featureSearchCatalog';
import { Link, router, usePage } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    Activity,
    BarChart3,
    BookOpen,
    Building2,
    ChevronRight,
    ClipboardCheck,
    CloudDownload,
    Database,
    FileCheck2,
    FileSpreadsheet,
    FileText,
    FolderKanban,
    Globe,
    HardDrive,
    Home,
    Layers,
    LogOut,
    Moon,
    Network,
    PieChart,
    Plane,
    Printer,
    Receipt,
    Search,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Sparkles,
    Sun,
    UserRound,
    Users,
    Wallet,
    Wrench,
} from 'lucide-react';
import { ReactNode, useMemo, useState } from 'react';

type BudgetVariantKey = 'reguler' | 'kinerja' | 'silpa' | 'kinerja_silpa' | 'bosda';

interface VariantOption {
    key: BudgetVariantKey;
    label: string;
    short: string;
    prefix: string;
    chipClass: string;
}

const VARIANT_OPTIONS: VariantOption[] = [
    {
        key: 'reguler',
        label: 'BOSP Reguler',
        short: 'Reguler',
        prefix: '',
        chipClass: 'from-emerald-700 to-emerald-500 text-white',
    },
    {
        key: 'kinerja',
        label: 'BOSP Kinerja',
        short: 'Kinerja',
        prefix: 'kinerja-',
        chipClass: 'from-brand-600 to-indigo-500 text-white',
    },
    {
        key: 'silpa',
        label: 'SiLPA Reguler',
        short: 'SiLPA',
        prefix: 'silpa-',
        chipClass: 'from-sky-600 to-cyan-500 text-white',
    },
    {
        key: 'kinerja_silpa',
        label: 'SiLPA Kinerja',
        short: 'SiLPA Kin.',
        prefix: 'kinerja-silpa-',
        chipClass: 'from-amber-600 to-orange-500 text-white',
    },
    {
        key: 'bosda',
        label: 'BOS Daerah',
        short: 'BOSDA',
        prefix: 'bosda-',
        chipClass: 'from-teal-600 to-emerald-500 text-white',
    },
];

interface LauncherItem {
    id: string;
    label: string;
    keywords: string;
    category: 'utama' | 'pelengkap' | 'master' | 'sistem';
    tone: IconTileTone;
    icon: ReactNode;
    routeName?: string;
    variantScoped?: boolean;
    moduleKey?: string;
    minLevel?: 'read' | 'write';
    onAction?: () => void;
    badge?: string;
}

function safeRouteUrl(routeName: string, prefix = ''): string | null {
    if (typeof route === 'undefined') return null;
    try {
        const prefixed = prefix ? `${prefix}${routeName}` : routeName;
        if (typeof route().has === 'function' && route().has(prefixed)) {
            return route(prefixed);
        }
        if (typeof route().has === 'function' && route().has(routeName)) {
            return route(routeName);
        }
        return route(routeName);
    } catch {
        return null;
    }
}

interface MobileAppLauncherSheetProps {
    open: boolean;
    onClose: () => void;
    onOpenCopilot?: () => void;
}

/**
 * App Launcher & Pusat Menu Android lengkap:
 * - Kartu Profil cepat + Dark Mode + Logout
 * - Switcher 4 Varian BOSP (Reguler, Kinerja, SiLPA, SiLPA Kinerja)
 * - Pencarian instan seluruh modul RBAC
 * - Grid ikon squircle full-color untuk semua 30+ fitur newSIKAS
 */
export default function MobileAppLauncherSheet({
    open,
    onClose,
    onOpenCopilot,
}: MobileAppLauncherSheetProps) {
    const pageProps = usePage<PageProps & { variant?: string; systemUpdate?: { hasUpdate?: boolean } }>().props;
    const user = pageProps.auth?.user;
    const perms = pageProps.auth?.permissions;
    const activePageVariant = (pageProps.variant as BudgetVariantKey | undefined) ?? 'reguler';
    const hasSystemUpdate = Boolean(pageProps.systemUpdate?.hasUpdate);

    const [selectedVariant, setSelectedVariant] = useState<BudgetVariantKey>(activePageVariant);
    const [search, setSearch] = useState('');
    const [colorMode, setColorMode] = useColorMode();
    const isDark = colorMode === 'dark';

    const activePrefix = useMemo(
        () => VARIANT_OPTIONS.find((v) => v.key === selectedVariant)?.prefix ?? '',
        [selectedVariant],
    );

    const isKepalaSekolah = Boolean(user?.is_kepala_sekolah || user?.role === 'kepala_sekolah');
    const roleLabel = user?.role_name || (isKepalaSekolah ? 'Kepala Sekolah' : 'Bendahara / Admin');

    const allItems = useMemo<LauncherItem[]>(
        () => [
            // Utama & Pembukuan
            { id: 'dashboard', label: 'Beranda', keywords: 'dashboard utama statistik', category: 'utama', tone: 'mint', icon: <Home />, routeName: 'dashboard', moduleKey: 'dashboard' },
            { id: 'pbd_arkas', label: 'PBD ARKAS', keywords: 'pbd rapor pendidikan rkjp rkt rancangan arkas ai', category: 'utama', tone: 'violet', icon: <FolderKanban />, routeName: 'pbd-arkas.index', moduleKey: 'pbd_arkas', badge: 'AI' },
            { id: 'penganggaran', label: 'Anggaran', keywords: 'penganggaran rkas pagu', category: 'utama', tone: 'violet', icon: <PieChart />, routeName: 'penganggaran.index', variantScoped: true, moduleKey: 'penganggaran' },
            { id: 'penatausahaan', label: 'BKU & Kas', keywords: 'penatausahaan bku transaksi', category: 'utama', tone: 'lime', icon: <Wallet />, routeName: 'penatausahaan.index', variantScoped: true, moduleKey: 'penatausahaan' },
            { id: 'rekapitulasi', label: 'Rekapitulasi', keywords: 'rekap buku bank tunai pajak', category: 'utama', tone: 'sky', icon: <BarChart3 />, routeName: 'penatausahaan.rekapitulasi', variantScoped: true, moduleKey: 'penatausahaan' },
            { id: 'sts', label: 'STS', keywords: 'surat tanda setoran', category: 'utama', tone: 'amber', icon: <Receipt />, routeName: 'sts.index', variantScoped: true, moduleKey: 'sts' },
            { id: 'arkas_tools', label: 'ARKAS Tools', keywords: 'arkas sinkron cek', category: 'utama', tone: 'peach', icon: <Wrench />, routeName: 'arkas-tools.index', moduleKey: 'arkas_tools' },
            { id: 'referensi_kode', label: 'Ref. Kode', keywords: 'referensi kode kegiatan rekening', category: 'utama', tone: 'slate', icon: <BookOpen />, routeName: 'referensi-kode.index', moduleKey: 'referensi_kode' },
            {
                id: 'copilot',
                label: 'AI Copilot',
                keywords: 'ai assistant copilot tanya',
                category: 'utama',
                tone: 'violet',
                icon: <Sparkles />,
                onAction: () => {
                    onClose();
                    onOpenCopilot?.();
                },
                badge: 'AI',
            },

            // Fitur Pelengkap & SPJ
            { id: 'kwitansi', label: 'Kwitansi', keywords: 'kwitansi bukti bayar', category: 'pelengkap', tone: 'lime', icon: <Receipt />, routeName: 'kwitansi.index', variantScoped: true, moduleKey: 'kwitansi' },
            { id: 'tanda_terima', label: 'Tanda Terima', keywords: 'tanda terima honor', category: 'pelengkap', tone: 'mint', icon: <FileCheck2 />, routeName: 'tanda-terima.index', variantScoped: true, moduleKey: 'tanda_terima' },
            { id: 'bast', label: 'BAST', keywords: 'berita acara serah terima', category: 'pelengkap', tone: 'sky', icon: <FileText />, routeName: 'bast.index', variantScoped: true, moduleKey: 'bast' },
            { id: 'surat_pesanan', label: 'Surat Pesanan', keywords: 'sp surat pesanan barang', category: 'pelengkap', tone: 'amber', icon: <ShoppingCart />, routeName: 'surat-pesanan.index', variantScoped: true, moduleKey: 'surat_pesanan' },
            { id: 'shp', label: 'SHP', keywords: 'shp surat hasil pemeriksaan barang pekerjaan', category: 'pelengkap', tone: 'mint', icon: <ClipboardCheck />, routeName: 'shp.index', variantScoped: true, moduleKey: 'shp' },
            { id: 'bap', label: 'BAP', keywords: 'bap berita acara pembayaran foto dokumentasi', category: 'pelengkap', tone: 'rose', icon: <FileCheck2 />, routeName: 'bap.index', variantScoped: true, moduleKey: 'bap' },
            { id: 'spk', label: 'SPK', keywords: 'spk surat perintah kerja rincian pekerjaan ppn', category: 'pelengkap', tone: 'sky', icon: <FileText />, routeName: 'spk.index', variantScoped: true, moduleKey: 'spk' },
            { id: 'sppd_perjis', label: 'SPPD & Perjis', keywords: 'sppd perjis perjalanan dinas kwitansi uang harian', category: 'pelengkap', tone: 'lime', icon: <Plane />, routeName: 'sppd-perjis.index', variantScoped: true, moduleKey: 'sppd_perjis' },
            { id: 'rekening_koran', label: 'Rekening Koran', keywords: 'rekening koran mutasi bank arsip pdf gambar', category: 'pelengkap', tone: 'mint', icon: <Building2 />, routeName: 'rekening-koran.index', variantScoped: true, moduleKey: 'rekening_koran' },
            { id: 'dokumen', label: 'Dokumen', keywords: 'dokumen arsip spj', category: 'pelengkap', tone: 'violet', icon: <FolderKanban />, routeName: 'dokumen.index', variantScoped: true, moduleKey: 'dokumen' },
            { id: 'sk_surat', label: 'SK & Surat', keywords: 'sk surat dinas arsip', category: 'pelengkap', tone: 'peach', icon: <FileText />, routeName: 'sk-surat.index', variantScoped: true, moduleKey: 'sk_surat' },
            { id: 'laporan', label: 'Laporan', keywords: 'sptj spmth sp2b lph laporan', category: 'pelengkap', tone: 'rose', icon: <FileSpreadsheet />, routeName: 'laporan.index', variantScoped: true, moduleKey: 'laporan' },
            { id: 'poster', label: 'Poster BOSP', keywords: 'poster transparansi png', category: 'pelengkap', tone: 'sky', icon: <Layers />, routeName: 'poster-transparansi.index', variantScoped: true, moduleKey: 'poster_transparansi' },
            { id: 'cetak_spj', label: 'Cetak SPJ', keywords: 'cetak bundle cover spj', category: 'pelengkap', tone: 'mint', icon: <Printer />, routeName: 'cetak-spj.index', variantScoped: true, moduleKey: 'cetak_spj' },

            // Data Master
            { id: 'sekolah', label: 'Profil Sekolah', keywords: 'sekolah npsn kop surat', category: 'master', tone: 'mint', icon: <Building2 />, routeName: 'sekolah-profile.index', moduleKey: 'sekolah_profile' },
            { id: 'kegiatan', label: 'Kode Kegiatan', keywords: 'kode kegiatan snp program', category: 'master', tone: 'violet', icon: <Layers />, routeName: 'kode-kegiatan.index', moduleKey: 'kode_kegiatan' },
            { id: 'rekening', label: 'Rek. Belanja', keywords: 'rekening belanja akun', category: 'master', tone: 'sky', icon: <BookOpen />, routeName: 'rekening-belanja.index', moduleKey: 'rekening_belanja' },
            { id: 'ptk', label: 'Data PTK', keywords: 'ptk guru pegawai honor', category: 'master', tone: 'amber', icon: <Users />, routeName: 'data-ptk.index', moduleKey: 'data_ptk' },

            // Sistem & Integrasi
            {
                id: 'path_arkas',
                label: 'Path ARKAS',
                keywords: 'path arkas database',
                category: 'sistem',
                tone: 'peach',
                icon: <Database />,
                moduleKey: 'path_arkas',
                minLevel: 'write',
                onAction: () => {
                    onClose();
                    window.dispatchEvent(new CustomEvent(OPEN_ARKAS_PATH_MODAL_EVENT));
                },
            },
            { id: 'backup', label: 'Backup Data', keywords: 'backup restore gdrive', category: 'sistem', tone: 'mint', icon: <HardDrive />, routeName: 'backup.index', moduleKey: 'backup' },
            { id: 'network', label: 'Jaringan LAN', keywords: 'network ip lan server', category: 'sistem', tone: 'violet', icon: <Network />, routeName: 'network-settings.index', moduleKey: 'network_settings' },
            { id: 'roles', label: 'Role & User', keywords: 'manajemen role pengguna izin', category: 'sistem', tone: 'amber', icon: <ShieldCheck />, routeName: 'management-role.index', moduleKey: 'user_management' },
            { id: 'logs', label: 'Log Aktivitas', keywords: 'audit trail log aktivitas', category: 'sistem', tone: 'slate', icon: <Activity />, routeName: 'activity-logs.index', moduleKey: 'activity_logs' },
            { id: 'update', label: 'Update Sistem', keywords: 'update versi patch', category: 'sistem', tone: 'rose', icon: <CloudDownload />, routeName: 'system-update.index', moduleKey: 'system_update', badge: hasSystemUpdate ? 'BARU' : undefined },
            { id: 'transparansi', label: 'Portal Publik', keywords: 'transparansi publik bosp', category: 'sistem', tone: 'lime', icon: <Globe />, routeName: 'transparansi.index' },
        ],
        [hasSystemUpdate, onClose, onOpenCopilot],
    );

    const visibleItems = useMemo(() => {
        const q = search.trim().toLowerCase();
        return allItems.filter((item) => {
            if (item.moduleKey && !canAccessFeatureModule(user, perms, item.moduleKey, item.minLevel ?? 'read')) {
                return false;
            }
            if (!q) return true;
            return (
                item.label.toLowerCase().includes(q) ||
                item.keywords.toLowerCase().includes(q)
            );
        });
    }, [allItems, perms, search, user]);

    const groups = useMemo(
        () =>
            [
                { key: 'utama', title: 'Menu Utama & Pembukuan' },
                { key: 'pelengkap', title: 'Fitur Pelengkap & SPJ' },
                { key: 'master', title: 'Data Master Sekolah' },
                { key: 'sistem', title: 'Sistem & Integrasi' },
            ]
                .map((g) => ({
                    ...g,
                    items: visibleItems.filter((item) => item.category === g.key),
                }))
                .filter((g) => g.items.length > 0),
        [visibleItems],
    );

    const handleNavigate = (item: LauncherItem) => {
        if (item.onAction) {
            item.onAction();
            return;
        }
        if (!item.routeName) return;
        const url = safeRouteUrl(item.routeName, item.variantScoped ? activePrefix : '');
        if (url) {
            onClose();
            router.visit(url);
        }
    };

    return (
        <BottomSheet
            open={open}
            onClose={onClose}
            height="tall"
            title="Semua Menu newSIKAS"
            subtitle="Pilih varian BOSP atau ketuk modul untuk berpindah cepat"
            icon={
                <div className="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-700 to-teal-500 text-white shadow-sm">
                    <Settings className="h-5 w-5" />
                </div>
            }
        >
            <div className="space-y-5 pb-4">
                {/* Kartu Profil Ringkas + Dark Mode Toggle */}
                <div className="flex items-center justify-between gap-3 rounded-[22px] border border-slate-100 bg-slate-50/80 p-3 dark:border-white/8 dark:bg-white/[0.03]">
                    <Link
                        href={route('profile.edit')}
                        onClick={onClose}
                        className="flex min-w-0 flex-1 items-center gap-3"
                    >
                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-600 via-teal-500 to-brand-500 text-[15px] font-extrabold text-white ring-2 ring-lime-300 ring-offset-2 ring-offset-white dark:ring-offset-[#15131F]">
                            {user?.name ? user.name.charAt(0).toUpperCase() : 'U'}
                        </span>
                        <div className="min-w-0">
                            <p className="truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                {user?.name || 'Pengguna SIKAS'}
                            </p>
                            <div className="mt-0.5 flex items-center gap-1.5">
                                <StatusBadge tone={isKepalaSekolah ? 'violet' : 'success'} dot>
                                    {roleLabel}
                                </StatusBadge>
                            </div>
                        </div>
                        <ChevronRight className="ml-auto h-4 w-4 shrink-0 text-slate-400" />
                    </Link>

                    <div className="flex shrink-0 items-center gap-1.5 border-l border-slate-200/80 pl-2.5 dark:border-white/10">
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setColorMode(isDark ? 'light' : 'dark')}
                            aria-label={isDark ? 'Mode terang' : 'Mode gelap'}
                            className="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-slate-600 shadow-sm ring-1 ring-slate-200/70 dark:bg-white/10 dark:text-amber-300 dark:ring-white/10"
                        >
                            {isDark ? <Sun className="h-[18px] w-[18px]" /> : <Moon className="h-[18px] w-[18px]" />}
                        </motion.button>
                    </div>
                </div>

                {/* Switcher 4 Varian BOSP */}
                <div className="space-y-2">
                    <p className="px-0.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                        Sumber Dana / Varian BOSP
                    </p>
                    <div className="grid grid-cols-2 gap-2">
                        {VARIANT_OPTIONS.map((variant) => {
                            const active = selectedVariant === variant.key;
                            return (
                                <motion.button
                                    key={variant.key}
                                    type="button"
                                    whileTap={TAP_CARD}
                                    onClick={() => setSelectedVariant(variant.key)}
                                    className={cn(
                                        'relative flex min-h-[44px] items-center justify-between rounded-2xl px-3.5 py-2.5 text-left text-[12px] font-extrabold transition-all',
                                        active
                                            ? `bg-gradient-to-r ${variant.chipClass} shadow-md`
                                            : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-300',
                                    )}
                                >
                                    <span className="truncate">{variant.label}</span>
                                    {active && (
                                        <motion.span
                                            layoutId="launcher-variant-dot"
                                            transition={SPRING_SNAPPY}
                                            className="h-2 w-2 shrink-0 rounded-full bg-lime-300 shadow-sm"
                                        />
                                    )}
                                </motion.button>
                            );
                        })}
                    </div>
                </div>

                {/* Pencarian Modul Instan */}
                <div className="relative">
                    <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari menu: RKAS, BKU, Kwitansi, SPTJ, ARKAS..."
                        className="w-full rounded-2xl border border-slate-200/90 bg-slate-50 py-2.5 pl-10 pr-4 text-[13px] font-medium text-slate-900 placeholder:text-slate-400 focus:border-emerald-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-white/10 dark:bg-white/[0.04] dark:text-white dark:placeholder:text-slate-500"
                    />
                </div>

                {/* Grid Ikon Squircle Berkelompok */}
                <div className="space-y-5">
                    {groups.map((group) => (
                        <div key={group.key} className="space-y-2.5">
                            <p className="px-0.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                {group.title}
                            </p>
                            <div className="grid grid-cols-4 gap-2.5">
                                {group.items.map((item) => (
                                    <motion.button
                                        key={item.id}
                                        type="button"
                                        whileTap={TAP_BUTTON}
                                        onClick={() => handleNavigate(item)}
                                        className="group flex flex-col items-center gap-1.5 rounded-2xl p-1.5 text-center transition hover:bg-slate-50 dark:hover:bg-white/[0.04]"
                                    >
                                        <div className="relative">
                                            <IconTile
                                                tone={item.tone}
                                                size="lg"
                                                className="h-12 w-12 rounded-[18px] shadow-sm [&>svg]:h-5 [&>svg]:w-5"
                                            >
                                                {item.icon}
                                            </IconTile>
                                            {item.badge && (
                                                <span className="absolute -right-1.5 -top-1.5 rounded-full bg-rose-500 px-1.5 py-0.5 text-[8.5px] font-extrabold leading-none text-white ring-2 ring-white dark:ring-[#15131F]">
                                                    {item.badge}
                                                </span>
                                            )}
                                        </div>
                                        <span className="line-clamp-2 text-[10.5px] font-bold leading-tight text-slate-700 dark:text-slate-200">
                                            {item.label}
                                        </span>
                                    </motion.button>
                                ))}
                            </div>
                        </div>
                    ))}

                    {groups.length === 0 && (
                        <p className="py-8 text-center text-[12.5px] font-semibold text-slate-400">
                            Tidak ada menu yang cocok dengan "{search}".
                        </p>
                    )}
                </div>

                {/* Aksi Akun Bawah (Profil & Keluar) */}
                <div className="grid grid-cols-2 gap-2.5 border-t border-slate-100 pt-4 dark:border-white/8">
                    <Link
                        href={route('profile.edit')}
                        onClick={onClose}
                        className="flex min-h-[46px] items-center justify-center gap-2 rounded-2xl bg-slate-100 px-4 py-2.5 text-[12.5px] font-extrabold text-slate-700 transition active:scale-95 dark:bg-white/10 dark:text-slate-200"
                    >
                        <UserRound className="h-4 w-4" />
                        <span>Profil Saya</span>
                    </Link>
                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        onClick={onClose}
                        className="flex min-h-[46px] items-center justify-center gap-2 rounded-2xl bg-rose-50 px-4 py-2.5 text-[12.5px] font-extrabold text-rose-600 ring-1 ring-rose-200/80 transition active:scale-95 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/25"
                    >
                        <LogOut className="h-4 w-4" />
                        <span>Keluar</span>
                    </Link>
                </div>
            </div>
        </BottomSheet>
    );
}
