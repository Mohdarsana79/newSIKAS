import FeatureSearchModal from '@/Components/FeatureSearchModal';
import NotificationDropdown from '@/Components/NotificationDropdown';
import type { CopilotWindowState } from '@/Layouts/AuthenticatedLayout';
import { TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { ArrowLeft, MessageSquare, Search, Sparkles } from 'lucide-react';
import { useMemo, useState } from 'react';

interface MobileTopBarProps {
    copilotState?: CopilotWindowState;
    setCopilotState?: (state: CopilotWindowState) => void;
    onOpenMenu: () => void;
}

const VARIANT_LABELS: Record<string, string> = {
    reguler: 'BOSP Reguler',
    kinerja: 'BOSP Kinerja',
    silpa: 'SiLPA Reguler',
    kinerja_silpa: 'SiLPA Kinerja',
    bosda: 'BOS Daerah',
};

function getGreeting(): string {
    const hour = new Date().getHours();
    if (hour < 11) return 'Selamat Pagi,';
    if (hour < 15) return 'Selamat Siang,';
    if (hour < 18) return 'Selamat Sore,';
    return 'Selamat Malam,';
}

function deriveMobileTitle(componentName: string): { title: string; isHome: boolean } {
    if (componentName === 'Dashboard') {
        return { title: 'Beranda', isHome: true };
    }
    const map: Array<[string, string]> = [
        ['Penganggaran/RkasPerubahan/Summary', 'Rekapan Perubahan'],
        ['Penganggaran/RkasPerubahan', 'RKAS Perubahan'],
        ['Penganggaran/SilpaRkas/Summary', 'Rekapan SiLPA'],
        ['Penganggaran/SilpaRkas', 'RKAS SiLPA'],
        ['Penganggaran/Rkas/Summary', 'Rekapan RKAS'],
        ['Penganggaran/Rkas', 'Rincian RKAS'],
        ['Penganggaran/Index', 'Penganggaran'],
        ['Penatausahaan/Bku', 'Buku Kas Umum'],
        ['Penatausahaan/Rekapitulasi', 'Analitik & Rekap'],
        ['Penatausahaan/Sts', 'STS Setoran'],
        ['Penatausahaan/Dokumen', 'Dokumen BKU'],
        ['Penatausahaan/Index', 'Penatausahaan'],
        ['FiturPelengkap/Kwitansi', 'Kwitansi'],
        ['FiturPelengkap/TandaTerima', 'Tanda Terima'],
        ['FiturPelengkap/Bast', 'BAST'],
        ['FiturPelengkap/SuratPesanan', 'Surat Pesanan'],
        ['FiturPelengkap/Bap', 'BAP'],
        ['FiturPelengkap/Spk', 'SPK'],
        ['FiturPelengkap/SppdPerjis', 'SPPD & Perjis'],
        ['FiturPelengkap/RekeningKoran', 'Rekening Koran'],
        ['FiturPelengkap/Laporan', 'Laporan BOSP'],
        ['FiturPelengkap/PosterTransparansi', 'Poster BOSP'],
        ['FiturPelengkap/CetakSpj', 'Cetak SPJ'],
        ['DataMaster/SekolahProfile', 'Profil Sekolah'],
        ['DataMaster/KodeKegiatan', 'Kode Kegiatan'],
        ['DataMaster/RekeningBelanja', 'Rekening Belanja'],
        ['DataMaster/DataPtk', 'Data PTK'],
        ['ArkasTools/ReferensiKode', 'Referensi Kode'],
        ['ArkasTools/Index', 'ARKAS Tools'],
        ['Integrasi/Sync', 'Sync ARKAS'],
        ['Integrasi/Api', 'Integrasi API'],
        ['SkSurat', 'SK & Surat'],
        ['ManagementRole', 'Manajemen Role'],
        ['Backup', 'Backup & Restore'],
        ['NetworkSettings', 'Jaringan LAN'],
        ['ActivityLogs', 'Log Aktivitas'],
        ['SystemUpdate', 'Update Sistem'],
        ['Profile/Edit', 'Profil Saya'],
        ['Transparansi', 'Transparansi'],
    ];

    const match = map.find(([prefix]) => componentName.startsWith(prefix));
    return { title: match ? match[1] : 'newSIKAS', isHome: false };
}

/**
 * Top AppBar khusus Android (< lg):
 * - Pada Beranda: Sapaan personal + nama pengguna + badge Varian aktif (gaya Home Finora).
 * - Pada Sub-halaman: Tombol Back bundar + judul halaman ringkas + klaster aksi cepat.
 */
export default function MobileTopBar({
    copilotState = 'closed',
    setCopilotState,
    onOpenMenu,
}: MobileTopBarProps) {
    const page = usePage<PageProps & { variant?: string }>();
    const user = page.props.auth?.user;
    const activeVariant = (page.props.variant as string | undefined) || 'reguler';
    const [searchOpen, setSearchOpen] = useState(false);

    const { title, isHome } = useMemo(() => deriveMobileTitle(page.component), [page.component]);
    const greeting = useMemo(() => getGreeting(), []);
    const copilotActive = copilotState !== 'closed';

    const handleBack = () => {
        if (typeof window !== 'undefined' && window.history.length > 1) {
            window.history.back();
        } else {
            router.visit(route('dashboard'));
        }
    };

    const toggleCopilot = () => {
        if (!setCopilotState) return;
        setCopilotState(copilotState === 'closed' || copilotState === 'minimized' ? 'normal' : 'closed');
    };

    return (
        <>
            <header className="sticky top-0 z-30 px-3 pt-safe pb-1.5 lg:hidden">
                <div className="sikas-glass flex items-center justify-between gap-2 rounded-[22px] border border-white/80 px-3 py-2 shadow-nav dark:border-white/10">
                    {/* Kiri: Mode Beranda vs Sub-halaman */}
                    {isHome ? (
                        <div className="flex min-w-0 flex-1 items-center gap-2.5">
                            <Link
                                href={route('profile.edit')}
                                aria-label="Buka profil saya"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-600 via-teal-500 to-brand-500 text-[14px] font-extrabold text-white shadow-sm ring-2 ring-lime-300 ring-offset-2 ring-offset-white dark:ring-offset-[#0B0A12]"
                            >
                                {user?.name ? user.name.charAt(0).toUpperCase() : 'U'}
                            </Link>
                            <div className="min-w-0">
                                <p className="flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                    <span className="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse-soft" />
                                    <span>{greeting}</span>
                                </p>
                                <p className="truncate text-[14.5px] font-extrabold leading-tight tracking-tight text-slate-900 dark:text-white">
                                    {user?.name || 'Bendahara Sekolah'}
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="flex min-w-0 flex-1 items-center gap-2.5">
                            <motion.button
                                type="button"
                                whileTap={TAP_BUTTON}
                                onClick={handleBack}
                                aria-label="Kembali"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-slate-200/80 bg-white text-slate-700 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                            >
                                <ArrowLeft className="h-[18px] w-[18px]" />
                            </motion.button>
                            <div className="min-w-0">
                                <h1 className="truncate text-[15.5px] font-extrabold leading-tight tracking-tight text-slate-900 dark:text-white">
                                    {title}
                                </h1>
                                <button
                                    type="button"
                                    onClick={onOpenMenu}
                                    className="mt-0.5 inline-flex items-center gap-1 text-[10.5px] font-bold text-emerald-700 dark:text-lime-300"
                                >
                                    <Sparkles className="h-3 w-3" />
                                    <span>{VARIANT_LABELS[activeVariant] ?? 'BOSP Reguler'}</span>
                                </button>
                            </div>
                        </div>
                    )}

                    {/* Kanan: Klaster Aksi Cepat */}
                    <div className="flex shrink-0 items-center gap-1.5">
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => setSearchOpen(true)}
                            aria-label="Cari fitur newSIKAS"
                            className="flex h-10 w-10 items-center justify-center rounded-full border border-slate-200/80 bg-white text-slate-600 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-slate-300"
                        >
                            <Search className="h-4 w-4" />
                        </motion.button>

                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={toggleCopilot}
                            aria-label={copilotActive ? 'Tutup SIKAS AI Copilot' : 'Buka SIKAS AI Copilot'}
                            className={cn(
                                'relative flex h-10 w-10 items-center justify-center rounded-full transition-colors',
                                copilotActive
                                    ? 'bg-gradient-to-br from-emerald-600 to-teal-500 text-white shadow-md shadow-emerald-600/30'
                                    : 'border border-slate-200/80 bg-white text-slate-600 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-slate-300',
                            )}
                        >
                            <MessageSquare className="h-4 w-4" />
                            <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-lime-400 ring-2 ring-white dark:ring-[#15131F]" />
                        </motion.button>

                        <NotificationDropdown />
                    </div>
                </div>
            </header>

            <FeatureSearchModal
                open={searchOpen}
                onClose={() => setSearchOpen(false)}
                setCopilotState={setCopilotState}
            />
        </>
    );
}
