import type { Transition, Variants } from 'framer-motion';

/**
 * Preset animasi Android native (Framer Motion) untuk newSIKAS Mobile UI.
 * Seluruh animasi hanya memanipulasi properti GPU-composited (transform, opacity).
 */
export const SPRING_SNAPPY: Transition = {
    type: 'spring',
    stiffness: 460,
    damping: 32,
    mass: 0.8,
};

export const SPRING_SHEET: Transition = {
    type: 'spring',
    stiffness: 360,
    damping: 34,
    mass: 0.9,
};

export const SPRING_BOUNCY: Transition = {
    type: 'spring',
    stiffness: 420,
    damping: 22,
};

export const EASE_SMOOTH: Transition = {
    duration: 0.32,
    ease: [0.22, 1, 0.36, 1],
};

export const mobileListContainerVariants: Variants = {
    hidden: { opacity: 0 },
    visible: {
        opacity: 1,
        transition: {
            staggerChildren: 0.035,
            delayChildren: 0.02,
        },
    },
};

export const mobileListItemVariants: Variants = {
    hidden: { opacity: 0, y: 12, scale: 0.985 },
    visible: {
        opacity: 1,
        y: 0,
        scale: 1,
        transition: {
            duration: 0.28,
            ease: [0.22, 1, 0.36, 1],
        },
    },
};

export const mobileFadeSlideVariants: Variants = {
    hidden: { opacity: 0, y: 10 },
    visible: {
        opacity: 1,
        y: 0,
        transition: EASE_SMOOTH,
    },
    exit: {
        opacity: 0,
        y: -8,
        transition: { duration: 0.18, ease: 'easeIn' },
    },
};

export const TAP_CARD = { scale: 0.975 };
export const TAP_BUTTON = { scale: 0.92 };
export const TAP_SUBTLE = { scale: 0.96 };
