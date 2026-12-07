import Sidebar from '@/Components/Sidebar';
import Navbar from '@/Components/Navbar';
import MobileAppLauncherSheet from '@/Components/Mobile/MobileAppLauncherSheet';
import MobileBottomNav from '@/Components/Mobile/MobileBottomNav';
import MobileTopBar from '@/Components/Mobile/MobileTopBar';
import { PropsWithChildren, ReactNode, useEffect, useRef, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import useVariantRoute from '@/Hooks/useVariantRoute';
import ChangelogModal from '@/Components/ChangelogModal';
import Toast from '@/Components/Toast';
import UpdateAvailableToast from '@/Components/UpdateAvailableToast';
import CopilotDrawer from '@/Components/Ai/CopilotDrawer';

export type CopilotWindowState = 'closed' | 'normal' | 'minimized' | 'maximized';

const AUTO_BACKUP_HEARTBEAT_KEY = 'sikas:auto-backup:last-heartbeat';
const HEARTBEAT_THROTTLE_MS = 60_000;
const HEARTBEAT_INTERVAL_MS = 5 * 60_000;

/**
 * App shell SIKAS Neo-Bento:
 * - Kanvas aurora lembut dengan sidebar mengambang (12px dari tepi browser).
 * - Konten utama berjarak dari sidebar, transisi halus saat rail diciutkan.
 * - Navbar kaca melayang (sticky) dengan padanan dark mode.
 */
export default function Authenticated({
    header,
    hideMobileHeader = false,
    children,
}: PropsWithChildren<{ header?: ReactNode; hideMobileHeader?: boolean }>) {
    const [sidebarOpen, setSidebarOpen] = useState<boolean>(() =>
        typeof window !== 'undefined' ? window.innerWidth >= 1024 : true,
    );
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [copilotState, setCopilotState] = useState<CopilotWindowState>('closed');
    const { auth, externalStorage } = usePage<PageProps>().props;
    const vRoute = useVariantRoute();
    const canWriteBackup = auth?.permissions?.modules?.backup === 'write';
    const isBendahara = Boolean(auth?.user?.is_bendahara || auth?.user?.role === 'bendahara');
    const [dismissedStorageBanner, setDismissedStorageBanner] = useState(false);
    const showExternalStorageBanner =
        !dismissedStorageBanner &&
        isBendahara &&
        Boolean(externalStorage && (!externalStorage.configured || !externalStorage.available));
    const heartbeatInFlightRef = useRef(false);

    // Tutup / ciutkan sidebar otomatis hanya di bawah 1024px (HP/tablet); di laptop & PC (>= 1024px, skala 80%) biarkan terbuka.
    useEffect(() => {
        if (typeof window !== 'undefined' && window.innerWidth < 1024) {
            setSidebarOpen(false);
        }
    }, []);

    // In-App Zero-Setup Auto-Backup Heartbeat (terkoordinasi lintas tab via localStorage, online & offline, serta auto-retry saat online kembali)
    useEffect(() => {
        if (typeof window === 'undefined' || !canWriteBackup) return;

        let cancelled = false;
        const triggerHeartbeat = (bypassThrottle = false) => {
            if (cancelled || heartbeatInFlightRef.current) return;
            try {
                const now = Date.now();
                if (!bypassThrottle) {
                    const lastTs = Number(window.localStorage.getItem(AUTO_BACKUP_HEARTBEAT_KEY) || '0');
                    if (now - lastTs < HEARTBEAT_THROTTLE_MS) {
                        return;
                    }
                }
                window.localStorage.setItem(AUTO_BACKUP_HEARTBEAT_KEY, String(now));
                heartbeatInFlightRef.current = true;
                window.axios
                    .post(vRoute('backup.auto-heartbeat'), {
                        online: typeof navigator !== 'undefined' ? navigator.onLine : true,
                    })
                    .catch(() => {
                        // Fail-safe: jangan pernah mengganggu aktivitas pengguna
                    })
                    .finally(() => {
                        heartbeatInFlightRef.current = false;
                    });
            } catch {
                heartbeatInFlightRef.current = false;
            }
        };

        const initialTimer = window.setTimeout(() => triggerHeartbeat(false), 3_000);
        const intervalId = window.setInterval(() => triggerHeartbeat(false), HEARTBEAT_INTERVAL_MS);
        const handleOnline = () => triggerHeartbeat(true);
        window.addEventListener('online', handleOnline);

        return () => {
            cancelled = true;
            window.clearTimeout(initialTimer);
            window.clearInterval(intervalId);
            window.removeEventListener('online', handleOnline);
        };
    }, [canWriteBackup]);

    return (
        <div className="sikas-canvas min-h-[100dvh] lg:min-h-screen font-sans text-slate-900 antialiased selection:bg-lime-200 selection:text-slate-950 dark:text-slate-100 dark:selection:bg-lime-400/30 dark:selection:text-white">
            <Toast />
            <UpdateAvailableToast sidebarOpen={sidebarOpen} />
            <ChangelogModal />
            <CopilotDrawer
                copilotState={copilotState}
                setCopilotState={setCopilotState}
                sidebarOpen={sidebarOpen}
            />

            {/* Sidebar mengambang (desktop; di mobile tetap terpasang untuk event modal Path ARKAS) */}
            <Sidebar isOpen={sidebarOpen} setIsOpen={setSidebarOpen} />

            {/* App Launcher Android (< lg) */}
            <MobileAppLauncherSheet
                open={mobileMenuOpen}
                onClose={() => setMobileMenuOpen(false)}
                onOpenCopilot={() => setCopilotState('normal')}
            />

            {/* Kolom konten */}
            <div
                className={`flex min-h-[100dvh] lg:min-h-screen flex-col transition-[padding] duration-300 ease-out ${
                    sidebarOpen ? 'lg:pl-[276px]' : 'lg:pl-[98px]'
                }`}
            >
                {/* Top AppBar Android (< lg) */}
                <MobileTopBar
                    copilotState={copilotState}
                    setCopilotState={setCopilotState}
                    onOpenMenu={() => setMobileMenuOpen(true)}
                />

                {/* Navbar Desktop (>= lg, direct child agar sticky top tetap aktif penuh saat scroll) */}
                <Navbar
                    header={header}
                    sidebarOpen={sidebarOpen}
                    setSidebarOpen={setSidebarOpen}
                    copilotState={copilotState}
                    setCopilotState={setCopilotState}
                />

                {/* Slot header tambahan pada mobile bila halaman mengirim prop header */}
                {header && !hideMobileHeader && (
                    <div className="px-3 pt-2 lg:hidden">
                        <div className="sikas-mobile-card px-3.5 py-2.5 [&>*]:!mt-0">{header}</div>
                    </div>
                )}

                <main className="flex-1 overflow-x-clip">
                    <div className="px-3 pb-28 pt-3 sm:px-4 sm:pt-4 lg:px-5 lg:pb-6 lg:pt-5">
                        {showExternalStorageBanner && externalStorage && (
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300/80 bg-amber-50/95 px-4 py-3 text-xs text-amber-950 shadow-sm dark:border-amber-500/35 dark:bg-amber-500/15 dark:text-amber-100">
                                <div className="min-w-0 flex-1">
                                    <p className="font-extrabold">
                                        {externalStorage.configured
                                            ? 'Folder Penyimpanan Eksternal sedang tidak tersedia / offline.'
                                            : 'Folder Penyimpanan Eksternal belum diatur.'}
                                    </p>
                                    <p className="mt-0.5 text-[11px] opacity-90">
                                        {externalStorage.message ||
                                            'Atur folder penyimpanan eksternal terlebih dahulu agar unggahan dokumen dan foto baru dapat disimpan.'}
                                    </p>
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    <Link
                                        href={`${vRoute('backup.index')}?tab=storage`}
                                        className="inline-flex items-center rounded-xl bg-amber-600 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-amber-700"
                                    >
                                        Atur Folder Penyimpanan
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => setDismissedStorageBanner(true)}
                                        className="rounded-lg px-2 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-200/60 dark:text-amber-200 dark:hover:bg-white/10"
                                    >
                                        Tutup
                                    </button>
                                </div>
                            </div>
                        )}
                        {children}
                    </div>
                </main>
            </div>

            {/* Navigasi Bawah Persisten Android (< lg) */}
            <MobileBottomNav
                menuOpen={mobileMenuOpen}
                onOpenMenu={() => setMobileMenuOpen(true)}
            />
        </div>
    );
}
