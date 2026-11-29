import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import IconTile, { type IconTileTone } from '@/Components/ui/IconTile';
import { exportPosterToPng } from '@/Pages/FiturPelengkap/PosterTransparansi/exportPosterPng';
import { POSTER_PAPER_SIZES } from '@/Pages/FiturPelengkap/PosterTransparansi/paperSizes';
import PosterCanvas from '@/Pages/FiturPelengkap/PosterTransparansi/Partials/PosterCanvas';
import { POSTER_THEMES, POSTER_THEME_LIST } from '@/Pages/FiturPelengkap/PosterTransparansi/themes';
import type { PosterThemeKey } from '@/Pages/FiturPelengkap/PosterTransparansi/types';
import { cn } from '@/lib/utils';
import { Download, ShieldCheck, UserCheck, Users } from 'lucide-react';
import type { PublicActivePosterData } from '../types';

interface PublicPosterSectionProps {
    activeData: PublicActivePosterData;
}

const POSTER_DESIGN_WIDTH = POSTER_PAPER_SIZES.a4.designWidth;

export default function PublicPosterSection({ activeData }: PublicPosterSectionProps) {
    const [themeKey, setThemeKey] = useState<PosterThemeKey>('resmi');
    const [isExportingPng, setIsExportingPng] = useState(false);
    const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; text: string } | null>(null);
    const [previewScale, setPreviewScale] = useState(0.75);
    const [posterHeight, setPosterHeight] = useState(POSTER_PAPER_SIZES.a4.designHeight);

    const previewContainerRef = useRef<HTMLDivElement | null>(null);
    const posterRef = useRef<HTMLDivElement | null>(null);

    const activeTheme = POSTER_THEMES[themeKey];

    useEffect(() => {
        const container = previewContainerRef.current;
        if (!container) return;

        const updateScale = () => {
            const gutter = container.clientWidth < 500 ? 12 : 24;
            const availableWidth = Math.max(260, container.clientWidth - gutter);
            setPreviewScale(Math.min(1, availableWidth / POSTER_DESIGN_WIDTH));
        };

        updateScale();
        const observer = new ResizeObserver(updateScale);
        observer.observe(container);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        const sheet = posterRef.current;
        if (!sheet) return;

        const updateHeight = () => {
            if (sheet.offsetHeight > 0) {
                setPosterHeight(sheet.offsetHeight);
            }
        };

        updateHeight();
        const observer = new ResizeObserver(updateHeight);
        observer.observe(sheet);
        return () => observer.disconnect();
    }, [activeData, themeKey]);

    const handleDownloadPng = async () => {
        const node = posterRef.current;
        if (!node || isExportingPng) return;

        setIsExportingPng(true);
        setFeedback(null);

        try {
            await exportPosterToPng({
                node,
                paperSize: 'a4',
                backgroundColor: activeTheme.pageBg,
                fileName: `transparansi-bosp-${activeData.meta.variant}-${activeData.meta.tahun}-${activeData.meta.periode}.png`,
            });

            setFeedback({
                type: 'success',
                text: 'Poster Transparansi PNG HD (300 DPI) berhasil diunduh.',
            });
        } catch (err) {
            console.error('Gagal mengunduh poster transparansi publik:', err);
            setFeedback({
                type: 'error',
                text: 'Gagal membuat gambar PNG. Silakan coba lagi.',
            });
        } finally {
            setIsExportingPng(false);
        }
    };

    return (
        <>
            <section id="poster" className="relative py-12 sm:py-16">
                <div className="mx-auto max-w-7xl px-3.5 sm:px-6 lg:px-8">
                    {/* Header + Tombol Aksi */}
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <p className="text-[11px] font-extrabold uppercase tracking-[0.18em] text-emerald-700 dark:text-lime-300">
                                Publikasi &amp; Akuntabilitas
                            </p>
                            <h2 className="mt-1.5 font-sans text-xl font-extrabold tracking-[-0.025em] text-slate-900 dark:text-white sm:text-3xl">
                                Poster Infografis Transparansi BOSP
                            </h2>
                            <p className="mt-1.5 max-w-2xl text-sm text-slate-500 dark:text-slate-400">
                                Unduh versi gambar HD (300 DPI) untuk papan pengumuman sekolah atau grup informasi
                                orang tua.
                            </p>
                        </div>

                        <div className="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center">
                            <div className="no-scrollbar flex items-center gap-1 overflow-x-auto rounded-2xl border border-slate-200/90 bg-white p-1 shadow-sm dark:border-white/10 dark:bg-[#15131F]">
                                {POSTER_THEME_LIST.map((theme) => (
                                    <button
                                        key={theme.key}
                                        type="button"
                                        onClick={() => setThemeKey(theme.key)}
                                        className={cn(
                                            'inline-flex min-h-[38px] shrink-0 items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-extrabold transition sm:min-h-0',
                                            themeKey === theme.key
                                                ? 'bg-gradient-to-r from-[#064e3b] to-[#047857] text-white shadow-sm dark:from-lime-400 dark:to-lime-300 dark:text-slate-950'
                                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white',
                                        )}
                                    >
                                        <span
                                            className="h-2.5 w-2.5 rounded-full"
                                            style={{ backgroundColor: theme.previewSwatches[0] }}
                                        />
                                        <span>{theme.name}</span>
                                    </button>
                                ))}
                            </div>

                            <button
                                type="button"
                                onClick={handleDownloadPng}
                                disabled={isExportingPng}
                                className="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-[#064e3b] to-[#047857] px-4 py-2.5 text-xs font-extrabold text-white shadow-sm transition hover:brightness-110 disabled:opacity-60 sm:min-h-0 sm:w-auto dark:from-lime-400 dark:to-lime-300 dark:text-slate-950"
                            >
                                <Download className="h-4 w-4" />
                                {isExportingPng ? 'Menyiapkan PNG HD...' : 'Unduh Poster PNG HD (300 DPI)'}
                            </button>
                        </div>
                    </div>

                    {feedback && (
                        <div
                            className={cn(
                                'mt-4 rounded-2xl border px-4 py-3 text-xs font-bold',
                                feedback.type === 'success'
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-400/30 dark:bg-emerald-500/15 dark:text-emerald-200'
                                    : 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-400/30 dark:bg-rose-500/15 dark:text-rose-200',
                            )}
                        >
                            {feedback.text}
                        </div>
                    )}

                    {/* Area Pratinjau Poster */}
                    <div
                        ref={previewContainerRef}
                        className="mt-6 flex justify-center overflow-hidden rounded-[26px] border border-slate-200/85 bg-slate-100/80 p-2.5 shadow-inner dark:border-white/10 dark:bg-[#15131F] sm:mt-8 sm:p-6"
                    >
                        <div
                            id="public-poster-preview-wrapper"
                            style={{
                                width: `${POSTER_DESIGN_WIDTH * previewScale}px`,
                                height: `${posterHeight * previewScale}px`,
                            }}
                            className="relative"
                        >
                            <div
                                style={{
                                    width: `${POSTER_DESIGN_WIDTH}px`,
                                    transform: `scale(${previewScale})`,
                                    transformOrigin: 'top left',
                                }}
                            >
                                <PosterCanvas
                                    ref={posterRef}
                                    data={activeData}
                                    theme={activeTheme}
                                    showSignatures={true}
                                    showMonthlyTrend={true}
                                    transparencyNote="Publikasi resmi keterbukaan pengelolaan Dana BOSP melalui Portal Transparansi SIKAS. Pertanyaan atau masukan dapat disampaikan melalui Komite Sekolah."
                                    hideNip={true}
                                />
                            </div>
                        </div>
                    </div>

                    {/* Kartu Penanggung Jawab Publik (Tanpa NIP) */}
                    <div className="mt-8 grid grid-cols-1 gap-3.5 sm:mt-10 sm:grid-cols-3 sm:gap-4">
                        <OfficialCard
                            role="Kepala Sekolah"
                            name={activeData.penanggung_jawab.kepala_sekolah}
                            tone="violet"
                            icon={<UserCheck />}
                        />
                        <OfficialCard
                            role="Bendahara Dana BOSP"
                            name={activeData.penanggung_jawab.bendahara}
                            tone="mint"
                            icon={<ShieldCheck />}
                        />
                        <OfficialCard
                            role="Ketua Komite Sekolah"
                            name={activeData.penanggung_jawab.komite}
                            tone="sky"
                            icon={<Users />}
                        />
                    </div>
                </div>
            </section>

            {/* Footer Portal Publik Neo-Bento Dark Emerald */}
            <footer className="border-t border-emerald-400/15 bg-gradient-to-br from-[#04231b] via-[#064e3b] to-[#0a3634] py-10 text-white/85">
                <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <div>
                        <p className="text-sm font-extrabold text-white">
                            Portal Transparansi BOSP · {activeData.sekolah.nama_sekolah}
                        </p>
                        <p className="mt-1 text-xs text-emerald-100/70">
                            Disajikan otomatis dari data resmi SIKAS (Sistem Informasi Kegiatan Anggaran Sekolah).
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-4 text-xs font-extrabold">
                        <Link href="/" className="text-lime-300 transition hover:text-white">
                            Beranda SIKAS
                        </Link>
                        <a href="#ringkasan" className="text-emerald-100/80 transition hover:text-white">
                            Ke Atas ↑
                        </a>
                    </div>
                </div>
            </footer>
        </>
    );
}

function OfficialCard({
    role,
    name,
    tone,
    icon,
}: {
    role: string;
    name: string;
    tone: IconTileTone;
    icon: React.ReactNode;
}) {
    return (
        <div className="flex items-start gap-3.5 rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#15131F] sm:p-5">
            <IconTile tone={tone} size="md">
                {icon}
            </IconTile>
            <div className="min-w-0">
                <p className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-emerald-700 dark:text-lime-300">
                    {role}
                </p>
                <p className="mt-1 truncate text-[15px] font-extrabold text-slate-900 dark:text-white">
                    {name || '-'}
                </p>
                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Penanggung Jawab Pengelolaan BOSP</p>
            </div>
        </div>
    );
}
