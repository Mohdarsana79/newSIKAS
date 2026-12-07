import { useEffect, useRef, useState } from 'react';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { cn } from '@/lib/utils';
import { Download, ExternalLink, Eye, FileText, Image as ImageIcon, Loader2, Maximize2, Minimize2, X } from 'lucide-react';

interface ModalPreviewProps {
    show: boolean;
    onClose: () => void;
    title: string;
    url: string;
    mode?: 'pdf' | 'image';
    docxUrl?: string | null;
    downloadUrl?: string | null;
}

export default function ModalPreview({
    show,
    onClose,
    title,
    url,
    mode = 'pdf',
    docxUrl,
    downloadUrl,
}: ModalPreviewProps) {
    const [isLoading, setIsLoading] = useState(false);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const containerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (show) {
            setIsLoading(Boolean(url));
        }
    }, [show, url, mode]);

    useEffect(() => {
        if (!show && document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
        }
    }, [show]);

    useEffect(() => {
        const handleFullscreenChange = () => {
            setIsFullscreen(document.fullscreenElement === containerRef.current);
        };
        document.addEventListener('fullscreenchange', handleFullscreenChange);
        return () => {
            document.removeEventListener('fullscreenchange', handleFullscreenChange);
            if (document.fullscreenElement) {
                document.exitFullscreen().catch(() => {});
            }
        };
    }, []);

    const toggleFullscreen = async () => {
        if (!containerRef.current) return;
        try {
            if (!document.fullscreenElement) {
                await containerRef.current.requestFullscreen();
            } else {
                await document.exitFullscreen();
            }
        } catch (err) {
            console.error('Fullscreen request failed:', err);
        }
    };

    const isImage = mode === 'image';

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="7xl"
            ariaLabelledBy="rk-preview-modal-title"
            ariaDescribedBy="rk-preview-modal-desc"
        >
            <div
                ref={containerRef}
                className={cn(
                    'relative flex flex-col overflow-clip bg-white dark:bg-[#15131F]',
                    isFullscreen
                        ? 'h-full w-full rounded-none shadow-none'
                        : 'h-[calc(100dvh-2rem)] rounded-[26px] shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:shadow-card-dark',
                )}
            >
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]"
                >
                    <div className="absolute -right-14 -top-20 h-56 w-56 rounded-full bg-pastel-mint/75 blur-3xl dark:bg-emerald-500/15" />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone="mint" size="md">
                            {isImage ? <ImageIcon /> : <Eye />}
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="rk-preview-modal-title"
                                    className="truncate text-[15px] font-extrabold tracking-tight text-slate-900 sm:text-[15.5px] dark:text-white"
                                >
                                    {title}
                                </h2>
                                <StatusBadge tone="lime" dot={false}>
                                    {isImage ? 'Pratinjau Gambar' : 'Pratinjau PDF'}
                                </StatusBadge>
                            </div>
                            <p
                                id="rk-preview-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Pratinjau Rekening Koran &amp; arsip rekening koran tersimpan.
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5">
                        {url && (
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                                title="Buka di Tab Baru"
                                aria-label="Buka di Tab Baru"
                            >
                                <ExternalLink className="h-4 w-4" />
                            </a>
                        )}

                        <button
                            type="button"
                            onClick={toggleFullscreen}
                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                            title={isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'}
                            aria-label={isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'}
                        >
                            {isFullscreen ? <Minimize2 className="h-4 w-4" /> : <Maximize2 className="h-4 w-4" />}
                        </button>

                        <button
                            type="button"
                            onClick={onClose}
                            className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                            title="Tutup pratinjau"
                            aria-label="Tutup pratinjau"
                        >
                            <X className="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <div className="relative flex min-h-0 flex-1 flex-col overflow-hidden bg-slate-100 dark:bg-black/40">
                    {isLoading && (
                        <div
                            role="status"
                            aria-live="polite"
                            className="absolute inset-0 z-10 flex flex-col items-center justify-center bg-slate-50/90 text-slate-500 backdrop-blur-sm dark:bg-[#15131F]/90 dark:text-slate-400"
                        >
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-white shadow-card-light dark:bg-white/5">
                                <Loader2 className="h-6 w-6 animate-spin text-lime-500 dark:text-lime-400" />
                            </div>
                            <span className="mt-3 text-[12px] font-bold text-slate-800 dark:text-slate-200">
                                Memuat Pratinjau Dokumen...
                            </span>
                        </div>
                    )}

                    {show && url ? (
                        isImage ? (
                            <div className="sikas-scroll flex h-full w-full items-center justify-center overflow-auto p-6">
                                <img
                                    key={url}
                                    src={url}
                                    alt={title}
                                    onLoad={() => setIsLoading(false)}
                                    onError={() => setIsLoading(false)}
                                    className="max-h-full max-w-full rounded-xl object-contain shadow-float"
                                />
                            </div>
                        ) : (
                            <iframe
                                key={url}
                                src={url}
                                className="h-full w-full border-0"
                                onLoad={() => setIsLoading(false)}
                                title={title}
                            />
                        )
                    ) : (
                        <div className="flex h-full w-full items-center justify-center text-[12px] font-medium text-slate-400">
                            Tautan dokumen tidak tersedia.
                        </div>
                    )}
                </div>

                <div className="relative flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5 dark:border-white/5 dark:bg-white/[0.02]">
                    <div className="hidden items-center gap-2 sm:flex">
                        <span className="text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                            {isImage
                                ? 'Anda dapat mengunduh gambar asli atau membuka di tab baru.'
                                : 'Gunakan tombol unduh/cetak bawaan browser di bilah atas PDF jika diperlukan.'}
                        </span>
                    </div>

                    <div className="flex w-full items-center justify-end gap-2 sm:w-auto">
                        {docxUrl && (
                            <a
                                href={docxUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3.5 py-2 text-[11px] font-bold text-brand-700 shadow-sm transition hover:bg-brand-100 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200"
                            >
                                <FileText className="h-3.5 w-3.5" />
                                <span>Unduh Word (.docx)</span>
                            </a>
                        )}
                        {downloadUrl && (
                            <a
                                href={downloadUrl}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-[11px] font-bold text-emerald-700 shadow-sm transition hover:bg-emerald-100 dark:border-emerald-500/25 dark:bg-emerald-500/15 dark:text-emerald-200"
                            >
                                <Download className="h-3.5 w-3.5" />
                                <span>Unduh File Asli</span>
                            </a>
                        )}
                        {url && (
                            <a
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[11px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                            >
                                <ExternalLink className="h-3.5 w-3.5" />
                                <span>Buka di Tab Baru</span>
                            </a>
                        )}
                        <SecondaryButton type="button" onClick={onClose}>
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
