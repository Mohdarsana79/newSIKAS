import AnimatedNumber from '@/Components/Mobile/AnimatedNumber';
import { EASE_SMOOTH } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import { ArrowUpRight } from 'lucide-react';

interface MobileHealthGaugeProps {
    title: string;
    statusLabel: string;
    subtitle: string;
    percentage: number;
    className?: string;
}

/**
 * Kartu skor kesehatan akun & anggaran bergaya layar Profile Finora ("92% Excellent ↗")
 * dengan animasi SVG circular ring halus.
 */
export default function MobileHealthGauge({
    title,
    statusLabel,
    subtitle,
    percentage,
    className,
}: MobileHealthGaugeProps) {
    const clamped = Math.min(100, Math.max(0, Math.round(percentage)));
    const radius = 26;
    const circumference = 2 * Math.PI * radius;
    const strokeOffset = circumference * (1 - clamped / 100);

    return (
        <motion.div
            initial={{ opacity: 0, y: 12 }}
            animate={{ opacity: 1, y: 0 }}
            transition={EASE_SMOOTH}
            className={cn(
                'sikas-mobile-hero-emerald sikas-shimmer-line relative flex items-center justify-between gap-4 overflow-hidden rounded-[24px] p-5 text-white',
                className,
            )}
        >
            <div aria-hidden="true" className="pointer-events-none absolute -right-8 -top-10 h-28 w-28 rounded-full bg-lime-300/20 blur-2xl" />

            <div className="relative z-10 min-w-0 flex-1">
                <p className="text-[11px] font-semibold text-emerald-100/90">{title}</p>
                <p className="mt-0.5 flex items-center gap-1 text-[20px] font-extrabold leading-tight tracking-tight text-white">
                    <span>{statusLabel}</span>
                    <ArrowUpRight className="h-[18px] w-[18px] shrink-0 text-lime-300" />
                </p>
                <p className="mt-1 text-[11.5px] font-medium leading-snug text-emerald-100/85">
                    {subtitle}
                </p>
            </div>

            <div className="relative z-10 flex h-[68px] w-[68px] shrink-0 items-center justify-center">
                <svg className="h-full w-full -rotate-90" viewBox="0 0 64 64" aria-hidden="true">
                    <circle
                        cx="32"
                        cy="32"
                        r={radius}
                        fill="none"
                        stroke="rgba(255,255,255,0.22)"
                        strokeWidth="6"
                    />
                    <motion.circle
                        cx="32"
                        cy="32"
                        r={radius}
                        fill="none"
                        stroke="#D8F275"
                        strokeWidth="6"
                        strokeLinecap="round"
                        strokeDasharray={circumference}
                        initial={{ strokeDashoffset: circumference }}
                        animate={{ strokeDashoffset: strokeOffset }}
                        transition={{ duration: 0.9, ease: [0.22, 1, 0.36, 1] }}
                    />
                </svg>
                <span className="sikas-num absolute text-[14px] font-extrabold text-white">
                    <AnimatedNumber value={clamped} mode="percent" duration={800} />
                </span>
            </div>
        </motion.div>
    );
}
