import { CanvasThemeKey } from './types';

export interface CanvasThemeConfig {
    key: CanvasThemeKey;
    label: string;
    shortLabel: string;
    swatch: string;
    slideBg: string;
    cardBg: string;
    cardSubtleBg: string;
    border: string;
    heading: string;
    text: string;
    muted: string;
    badgeBg: string;
    accentPill: string;
    tableHead: string;
    tableRowHover: string;
    divider: string;
    coverGlowA: string;
    coverGlowB: string;
    chartMode: 'light' | 'dark';
    chartTextColor: string;
    chartGridColor: string;
    palette: string[];
    kpiAccent: {
        primary: string;
        lime: string;
        mint: string;
        amber: string;
        rose: string;
    };
}

export const CANVAS_THEMES: Record<CanvasThemeKey, CanvasThemeConfig> = {
    aurora_light: {
        key: 'aurora_light',
        label: 'Aurora Light',
        shortLabel: 'Aurora',
        swatch: 'linear-gradient(135deg, #f8fafc 0%, #ede9fe 55%, #ecfccb 100%)',
        slideBg: 'sikas-canvas-theme-aurora text-slate-900',
        cardBg: 'bg-white/90 border border-slate-200/80 shadow-[0_12px_32px_-16px_rgba(30,29,46,0.16)]',
        cardSubtleBg: 'bg-slate-50/90 border border-slate-200/70',
        border: 'border-slate-200/80',
        heading: 'text-slate-900',
        text: 'text-slate-700',
        muted: 'text-slate-500',
        badgeBg: 'bg-indigo-50 text-indigo-700 border border-indigo-200/70',
        accentPill: 'bg-lime-400 text-slate-950 font-extrabold',
        tableHead: 'bg-slate-100 text-slate-700',
        tableRowHover: 'hover:bg-indigo-50/50',
        divider: 'border-slate-200/80',
        coverGlowA: 'bg-violet-400/25',
        coverGlowB: 'bg-lime-400/30',
        chartMode: 'light',
        chartTextColor: '#475569',
        chartGridColor: 'rgba(148, 163, 184, 0.25)',
        palette: ['#6366F1', '#84CC16', '#10B981', '#F59E0B', '#EC4899', '#0EA5E9', '#8B5CF6', '#F97316'],
        kpiAccent: {
            primary: 'bg-indigo-50 border-indigo-200/70 text-indigo-700',
            lime: 'bg-lime-100/80 border-lime-300/70 text-lime-900',
            mint: 'bg-emerald-50 border-emerald-200/70 text-emerald-800',
            amber: 'bg-amber-50 border-amber-200/70 text-amber-800',
            rose: 'bg-rose-50 border-rose-200/70 text-rose-800',
        },
    },
    midnight_obsidian: {
        key: 'midnight_obsidian',
        label: 'Midnight Obsidian',
        shortLabel: 'Obsidian',
        swatch: 'linear-gradient(135deg, #0f172a 0%, #1e1b4b 60%, #365314 100%)',
        slideBg: 'sikas-canvas-theme-obsidian text-slate-100',
        cardBg: 'bg-[#161527]/90 border border-white/[0.09] backdrop-blur-md shadow-[0_18px_40px_-20px_rgba(0,0,0,0.7)]',
        cardSubtleBg: 'bg-white/[0.05] border border-white/[0.09]',
        border: 'border-white/10',
        heading: 'text-white',
        text: 'text-slate-200',
        muted: 'text-slate-400',
        badgeBg: 'bg-violet-500/20 text-violet-200 border border-violet-400/30',
        accentPill: 'bg-lime-400 text-slate-950 font-extrabold',
        tableHead: 'bg-[#1b1931] text-slate-200',
        tableRowHover: 'hover:bg-indigo-400/[0.08]',
        divider: 'border-white/10',
        coverGlowA: 'bg-violet-600/30',
        coverGlowB: 'bg-lime-400/20',
        chartMode: 'dark',
        chartTextColor: '#CBD5E1',
        chartGridColor: 'rgba(148, 163, 184, 0.16)',
        palette: ['#A3E635', '#818CF8', '#34D399', '#FBBF24', '#F472B6', '#38BDF8', '#C084FC', '#FB923C'],
        kpiAccent: {
            primary: 'bg-indigo-500/15 border-indigo-400/30 text-indigo-200',
            lime: 'bg-lime-400/15 border-lime-300/30 text-lime-200',
            mint: 'bg-emerald-500/15 border-emerald-400/30 text-emerald-200',
            amber: 'bg-amber-500/15 border-amber-400/30 text-amber-200',
            rose: 'bg-rose-500/15 border-rose-400/30 text-rose-200',
        },
    },
    emerald_formal: {
        key: 'emerald_formal',
        label: 'Emerald Formal',
        shortLabel: 'Emerald',
        swatch: 'linear-gradient(135deg, #064e3b 0%, #065f46 55%, #f59e0b 100%)',
        slideBg: 'sikas-canvas-theme-emerald text-emerald-950',
        cardBg: 'bg-white/95 border border-emerald-900/12 shadow-[0_12px_28px_-16px_rgba(6,78,59,0.22)]',
        cardSubtleBg: 'bg-emerald-50/65 border border-emerald-900/10',
        border: 'border-emerald-900/15',
        heading: 'text-emerald-950',
        text: 'text-emerald-900/90',
        muted: 'text-emerald-800/65',
        badgeBg: 'bg-emerald-900 text-amber-200 border border-emerald-800',
        accentPill: 'bg-amber-400 text-emerald-950 font-extrabold',
        tableHead: 'bg-[#e3f2eb] text-emerald-950',
        tableRowHover: 'hover:bg-emerald-50/80',
        divider: 'border-emerald-900/12',
        coverGlowA: 'bg-emerald-500/20',
        coverGlowB: 'bg-amber-400/25',
        chartMode: 'light',
        chartTextColor: '#065F46',
        chartGridColor: 'rgba(6, 95, 70, 0.14)',
        palette: ['#047857', '#D97706', '#0F766E', '#059669', '#B45309', '#1D4ED8', '#0D9488', '#65A30D'],
        kpiAccent: {
            primary: 'bg-emerald-900/8 border-emerald-900/15 text-emerald-900',
            lime: 'bg-amber-100/85 border-amber-300/80 text-amber-950',
            mint: 'bg-teal-50 border-teal-200/80 text-teal-900',
            amber: 'bg-orange-50 border-orange-200/80 text-orange-900',
            rose: 'bg-rose-50 border-rose-200/80 text-rose-900',
        },
    },
};

export const CANVAS_THEME_LIST: CanvasThemeConfig[] = [
    CANVAS_THEMES.aurora_light,
    CANVAS_THEMES.midnight_obsidian,
    CANVAS_THEMES.emerald_formal,
];
