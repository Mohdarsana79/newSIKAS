import { useReducedMotion } from '@/Hooks/useReducedMotion';
import { useEffect, useRef, useState } from 'react';

export type AnimatedNumberMode = 'currency' | 'shortCurrency' | 'percent' | 'number';

interface AnimatedNumberProps {
    value: number;
    mode?: AnimatedNumberMode;
    duration?: number;
    decimals?: number;
    prefix?: string;
    suffix?: string;
    className?: string;
    hidden?: boolean;
    hiddenMask?: string;
}

const easeOutExpo = (t: number) => (t >= 1 ? 1 : 1 - Math.pow(2, -10 * t));

export function formatShortRupiah(numValue: number): string {
    const abs = Math.abs(numValue);
    const sign = numValue < 0 ? '-' : '';
    if (abs >= 1_000_000_000_000) {
        return `${sign}Rp ${(abs / 1_000_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} T`;
    }
    if (abs >= 1_000_000_000) {
        return `${sign}Rp ${(abs / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
    }
    if (abs >= 1_000_000) {
        return `${sign}Rp ${(abs / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} JT`;
    }
    return `${sign}Rp ${Math.round(abs).toLocaleString('id-ID')}`;
}

function formatAnimatedValue(val: number, mode: AnimatedNumberMode, decimals: number): string {
    if (!Number.isFinite(val)) return mode === 'percent' ? '0%' : 'Rp 0';
    switch (mode) {
        case 'currency':
            return `${val < 0 ? '-' : ''}Rp ${Math.round(Math.abs(val)).toLocaleString('id-ID')}`;
        case 'shortCurrency':
            return formatShortRupiah(val);
        case 'percent':
            return `${val.toLocaleString('id-ID', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            })}%`;
        default:
            return val.toLocaleString('id-ID', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            });
    }
}

/**
 * Angka animasi count-up untuk Hero Balance Card & metrik Android.
 * Mendukung mode blur privasi dan otomatis mematikan animasi jika reduced-motion aktif.
 */
export default function AnimatedNumber({
    value,
    mode = 'currency',
    duration = 650,
    decimals = 0,
    prefix = '',
    suffix = '',
    className = '',
    hidden = false,
    hiddenMask = 'Rp ••••••••',
}: AnimatedNumberProps) {
    const reducedMotion = useReducedMotion();
    const numericTarget = Number.isFinite(Number(value)) ? Number(value) : 0;
    const prevTargetRef = useRef<number>(0);
    const [displayVal, setDisplayVal] = useState<number>(reducedMotion ? numericTarget : 0);

    useEffect(() => {
        if (reducedMotion || typeof window === 'undefined' || typeof requestAnimationFrame === 'undefined') {
            setDisplayVal(numericTarget);
            prevTargetRef.current = numericTarget;
            return;
        }

        const from = prevTargetRef.current;
        const delta = numericTarget - from;
        if (Math.abs(delta) < 0.0001) {
            setDisplayVal(numericTarget);
            return;
        }

        let frameId = 0;
        const start = performance.now();

        const tick = (now: number) => {
            const progress = Math.min((now - start) / duration, 1);
            const current = progress < 1 ? from + delta * easeOutExpo(progress) : numericTarget;
            setDisplayVal(current);
            if (progress < 1) {
                frameId = requestAnimationFrame(tick);
            } else {
                prevTargetRef.current = numericTarget;
            }
        };

        frameId = requestAnimationFrame(tick);

        return () => {
            cancelAnimationFrame(frameId);
            prevTargetRef.current = numericTarget;
        };
    }, [numericTarget, duration, reducedMotion]);

    if (hidden) {
        return (
            <span className={`sikas-num select-none tracking-widest opacity-90 transition-all duration-200 ${className}`}>
                {hiddenMask}
            </span>
        );
    }

    return (
        <span className={`sikas-num ${className}`}>
            {prefix}
            {formatAnimatedValue(displayVal, mode, decimals)}
            {suffix}
        </span>
    );
}
