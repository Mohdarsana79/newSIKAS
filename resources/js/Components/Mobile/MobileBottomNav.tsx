import useVariantRoute from '@/Hooks/useVariantRoute';
import { SPRING_BOUNCY, SPRING_SNAPPY, TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { canAccessFeatureModule } from '@/Utils/featureSearchCatalog';
import { Link, usePage } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { BarChart3, Home, LayoutGrid, PieChart, Wallet } from 'lucide-react';
import { ReactNode } from 'react';

interface MobileBottomNavProps {
    menuOpen: boolean;
    onOpenMenu: () => void;
}

interface BottomNavItem {
    id: string;
    label: string;
    icon: ReactNode;
    href?: string;
    active: boolean;
    highlight?: boolean;
    onClick?: () => void;
}

function safeCurrentMatch(patterns: string[]): boolean {
    if (typeof route === 'undefined') return false;
    return patterns.some((pattern) => {
        try {
            return Boolean(route().current(pattern));
        } catch {
            return false;
        }
    });
}

function safeResolveUrl(resolver: () => string): string | null {
    try {
        return resolver();
    } catch {
        return null;
    }
}

/**
 * Bilah navigasi bawah Android persisten (5 tab utama) bergaya Finora Fintech:
 * - Hanya tampil di layar < lg (`lg:hidden`).
 * - Indikator aktif meluncur mulus dengan Framer Motion `layoutId`.
 * - Mendukung RBAC (`canAccessFeatureModule`) & 4 varian BOSP (`useVariantRoute`).
 */
export default function MobileBottomNav({ menuOpen, onOpenMenu }: MobileBottomNavProps) {
    const { auth } = usePage<PageProps>().props;
    const vRoute = useVariantRoute();
    const user = auth?.user;
    const perms = auth?.permissions;

    const can = (mod: string) => canAccessFeatureModule(user, perms, mod, 'read');

    const isDashboard = safeCurrentMatch(['dashboard']);
    const isAnggaran = safeCurrentMatch([
        '*penganggaran.*',
        '*rkas.*',
        '*rkas-perubahan.*',
        '*silpa-rkas.*',
    ]);
    const isAnalitik = safeCurrentMatch([
        '*penatausahaan.rekapitulasi',
        '*laporan.*',
    ]);
    const isBku =
        !isAnalitik &&
        safeCurrentMatch([
            '*penatausahaan.*',
            '*bku.*',
            '*sts.*',
        ]);

    const items: BottomNavItem[] = [];

    const dashboardHref = safeResolveUrl(() => route('dashboard'));
    if (can('dashboard') && dashboardHref) {
        items.push({
            id: 'home',
            label: 'Beranda',
            icon: <Home className="h-[20px] w-[20px]" strokeWidth={isDashboard && !menuOpen ? 2.4 : 1.9} />,
            href: dashboardHref,
            active: isDashboard && !menuOpen,
        });
    }

    const anggaranHref = safeResolveUrl(() => vRoute('penganggaran.index'));
    if (can('penganggaran') && anggaranHref) {
        items.push({
            id: 'anggaran',
            label: 'Anggaran',
            icon: <PieChart className="h-[20px] w-[20px]" strokeWidth={isAnggaran && !menuOpen ? 2.4 : 1.9} />,
            href: anggaranHref,
            active: isAnggaran && !menuOpen,
        });
    }

    const bkuHref = safeResolveUrl(() => vRoute('penatausahaan.index'));
    if (can('penatausahaan') && bkuHref) {
        items.push({
            id: 'bku',
            label: 'BKU',
            icon: <Wallet className="h-[20px] w-[20px]" strokeWidth={isBku && !menuOpen ? 2.4 : 2} />,
            href: bkuHref,
            active: isBku && !menuOpen,
            highlight: true,
        });
    }

    const analitikHref =
        safeResolveUrl(() => vRoute('penatausahaan.rekapitulasi')) ??
        safeResolveUrl(() => vRoute('laporan.index'));
    if (can('penatausahaan') && analitikHref) {
        items.push({
            id: 'analitik',
            label: 'Analitik',
            icon: <BarChart3 className="h-[20px] w-[20px]" strokeWidth={isAnalitik && !menuOpen ? 2.4 : 1.9} />,
            href: analitikHref,
            active: isAnalitik && !menuOpen,
        });
    }

    items.push({
        id: 'menu',
        label: 'Menu',
        icon: <LayoutGrid className="h-[20px] w-[20px]" strokeWidth={menuOpen ? 2.4 : 1.9} />,
        active: menuOpen,
        onClick: onOpenMenu,
    });

    return (
        <nav
            aria-label="Navigasi utama Android"
            className="fixed inset-x-0 bottom-0 z-40 px-3 pt-1 lg:hidden"
            style={{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom, 0px))' }}
        >
            <div className="sikas-mobile-dock mx-auto flex max-w-md items-center justify-around rounded-[26px] border border-white/80 px-1.5 py-1.5 dark:border-white/10">
                {items.map((item) => {
                    const content = (
                        <motion.div
                            whileTap={TAP_BUTTON}
                            className={cn(
                                'relative flex min-h-[50px] min-w-[54px] flex-col items-center justify-center gap-0.5 rounded-[20px] px-2.5 py-1 transition-colors',
                                item.highlight && !item.active
                                    ? 'text-emerald-700 dark:text-lime-300'
                                    : item.active
                                        ? 'text-emerald-800 dark:text-lime-300'
                                        : 'text-slate-400 dark:text-slate-500',
                            )}
                        >
                            {item.active && (
                                <motion.span
                                    layoutId="sikas-mobile-bottom-pill"
                                    transition={SPRING_SNAPPY}
                                    className="absolute inset-0 rounded-[20px] bg-emerald-500/12 ring-1 ring-emerald-500/20 dark:bg-lime-400/15 dark:ring-lime-400/25"
                                />
                            )}

                            {item.highlight ? (
                                <motion.span
                                    animate={item.active ? { scale: 1.06, y: -1 } : { scale: 1, y: 0 }}
                                    transition={SPRING_BOUNCY}
                                    className={cn(
                                        'relative z-10 flex h-8 w-10 items-center justify-center rounded-2xl transition-all',
                                        item.active
                                            ? 'bg-gradient-to-br from-emerald-700 via-emerald-600 to-teal-500 text-white shadow-md shadow-emerald-600/30 dark:from-lime-400 dark:to-emerald-400 dark:text-slate-950'
                                            : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                                    )}
                                >
                                    {item.icon}
                                </motion.span>
                            ) : (
                                <motion.span
                                    animate={item.active ? { scale: 1.08, y: -1 } : { scale: 1, y: 0 }}
                                    transition={SPRING_BOUNCY}
                                    className="relative z-10 flex h-7 items-center justify-center"
                                >
                                    {item.icon}
                                </motion.span>
                            )}

                            <span
                                className={cn(
                                    'relative z-10 text-[10px] leading-none tracking-tight',
                                    item.active ? 'font-extrabold' : 'font-semibold',
                                )}
                            >
                                {item.label}
                            </span>
                        </motion.div>
                    );

                    if (item.href) {
                        return (
                            <Link
                                key={item.id}
                                href={item.href}
                                aria-current={item.active ? 'page' : undefined}
                                className="flex-1 flex justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-2xl"
                            >
                                {content}
                            </Link>
                        );
                    }

                    return (
                        <button
                            key={item.id}
                            type="button"
                            onClick={item.onClick}
                            aria-expanded={item.id === 'menu' ? menuOpen : undefined}
                            className="flex-1 flex justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-2xl"
                        >
                            {content}
                        </button>
                    );
                })}
            </div>
        </nav>
    );
}
