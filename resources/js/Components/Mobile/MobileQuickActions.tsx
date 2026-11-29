import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import { SPRING_SNAPPY, TAP_BUTTON } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { ReactNode } from 'react';

export interface QuickActionItem {
    id: string;
    label: string;
    icon: ReactNode;
    tone: IconTileTone;
    href?: string;
    onClick?: () => void;
    badge?: string;
}

interface MobileQuickActionsProps {
    items: QuickActionItem[];
    className?: string;
}

/**
 * 4 tombol aksi cepat khas layar Home Finora (ikon squircle pastel + label ringkas).
 * Mendukung navigasi Inertia Link maupun callback onClick dengan feedback tap spring.
 */
export default function MobileQuickActions({ items, className }: MobileQuickActionsProps) {
    return (
        <div
            className={cn(
                'grid gap-2.5',
                items.length === 3 ? 'grid-cols-3' : items.length === 2 ? 'grid-cols-2' : 'grid-cols-4',
                className,
            )}
        >
            {items.map((item, idx) => {
                const inner = (
                    <motion.div
                        initial={{ opacity: 0, y: 10 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ ...SPRING_SNAPPY, delay: idx * 0.04 }}
                        whileTap={TAP_BUTTON}
                        className="group flex flex-col items-center gap-1.5 rounded-[20px] py-1.5 text-center"
                    >
                        <div className="relative">
                            <IconTile
                                tone={item.tone}
                                size="lg"
                                className="h-[52px] w-[52px] rounded-[18px] shadow-sm transition-transform duration-200 group-hover:-translate-y-0.5 [&>svg]:h-5 [&>svg]:w-5"
                            >
                                {item.icon}
                            </IconTile>
                            {item.badge && (
                                <span className="absolute -right-1.5 -top-1.5 rounded-full bg-rose-500 px-1.5 py-0.5 text-[9px] font-extrabold leading-none text-white shadow-sm ring-2 ring-white dark:ring-[#0B0A12]">
                                    {item.badge}
                                </span>
                            )}
                        </div>
                        <span className="max-w-full truncate text-[11.5px] font-bold text-slate-700 dark:text-slate-200">
                            {item.label}
                        </span>
                    </motion.div>
                );

                if (item.href) {
                    return (
                        <Link
                            key={item.id}
                            href={item.href}
                            className="focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-2xl"
                        >
                            {inner}
                        </Link>
                    );
                }

                return (
                    <button
                        key={item.id}
                        type="button"
                        onClick={item.onClick}
                        className="focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-2xl"
                    >
                        {inner}
                    </button>
                );
            })}
        </div>
    );
}
