import { EASE_SMOOTH } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { ReactNode } from 'react';

interface StickyMobileActionBarProps {
    children: ReactNode;
    className?: string;
}

/**
 * Bar aksi utama mengambang di atas MobileBottomNav (khusus layar < lg).
 */
export default function StickyMobileActionBar({ children, className }: StickyMobileActionBarProps) {
    return (
        <motion.div
            initial={{ opacity: 0, y: 18 }}
            animate={{ opacity: 1, y: 0 }}
            transition={EASE_SMOOTH}
            className={cn(
                'fixed inset-x-3 bottom-[82px] z-[35] lg:hidden',
                className,
            )}
            style={{ paddingBottom: 'env(safe-area-inset-bottom, 0px)' }}
        >
            <div className="sikas-mobile-dock flex items-center gap-2 rounded-2xl border border-white/80 p-2 shadow-float dark:border-white/10">
                {children}
            </div>
        </motion.div>
    );
}
