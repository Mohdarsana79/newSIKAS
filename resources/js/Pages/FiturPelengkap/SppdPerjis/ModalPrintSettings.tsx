import { useState } from 'react';
import { Printer, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import InputLabel from '@/Components/InputLabel';
import NeoSelect, { NeoSelectOption } from './NeoSelect';

const PAPER_OPTIONS: NeoSelectOption[] = [
    { value: 'A4', label: 'A4 (210 x 297 mm)' },
    { value: 'F4', label: 'F4 / Folio (210 x 330 mm)' },
    { value: 'Letter', label: 'Letter (8.5 x 11 in)' },
    { value: 'Legal', label: 'Legal (8.5 x 14 in)' },
];

const ORIENTATION_OPTIONS: NeoSelectOption[] = [
    { value: 'portrait', label: 'Portrait (Vertikal)' },
    { value: 'landscape', label: 'Landscape (Horizontal)' },
];

const FONT_SIZE_OPTIONS: NeoSelectOption[] = [
    { value: '8pt', label: '8pt (Padat)' },
    { value: '9pt', label: '9pt' },
    { value: '10pt', label: '10pt (Standar)' },
    { value: '11pt', label: '11pt' },
];

export default function ModalPrintSettings({
    show,
    onClose,
    pdfUrl,
    title = 'Pengaturan Cetak PDF',
}: {
    show: boolean;
    onClose: () => void;
    pdfUrl: string;
    title?: string;
}) {
    const [paperSize, setPaperSize] = useState('F4');
    const [orientation, setOrientation] = useState('portrait');
    const [fontSize, setFontSize] = useState('10pt');

    const handlePrint = () => {
        if (!pdfUrl) return;
        const url = new URL(pdfUrl, window.location.origin);
        url.searchParams.set('paperSize', paperSize);
        url.searchParams.set('orientation', orientation);
        url.searchParams.set('fontSize', fontSize);

        window.open(url.toString(), '_blank', 'noopener,noreferrer');
        onClose();
    };

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="sm"
            ariaLabelledBy="sppd-print-modal-title"
            ariaDescribedBy="sppd-print-modal-desc"
        >
            <div className="relative overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                    <div className="absolute -right-12 -top-16 h-44 w-44 rounded-full bg-pastel-sky/75 blur-3xl dark:bg-brand-500/15" />
                    <div className="absolute -bottom-12 -left-12 h-36 w-36 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="ink" size="md">
                            <Printer />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="sppd-print-modal-title"
                                    className="truncate text-[14.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {title}
                                </h2>
                                <StatusBadge tone="info" dot={false}>
                                    PDF
                                </StatusBadge>
                            </div>
                            <p
                                id="sppd-print-modal-desc"
                                className="mt-0.5 truncate text-[10.5px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Atur ukuran kertas, orientasi halaman, dan ukuran font.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup pengaturan cetak"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <div className="relative space-y-4 px-6 py-5">
                    <div>
                        <InputLabel htmlFor="sppd-print-paper" value="Ukuran Kertas" />
                        <div className="mt-1.5">
                            <NeoSelect
                                inputId="sppd-print-paper"
                                options={PAPER_OPTIONS}
                                value={paperSize}
                                onChange={(val) => setPaperSize(val || 'F4')}
                                isSearchable={false}
                            />
                        </div>
                    </div>

                    <div>
                        <InputLabel htmlFor="sppd-print-orientation" value="Orientasi Halaman" />
                        <div className="mt-1.5">
                            <NeoSelect
                                inputId="sppd-print-orientation"
                                options={ORIENTATION_OPTIONS}
                                value={orientation}
                                onChange={(val) => setOrientation(val || 'portrait')}
                                isSearchable={false}
                            />
                        </div>
                    </div>

                    <div>
                        <InputLabel htmlFor="sppd-print-font" value="Ukuran Font" />
                        <div className="mt-1.5">
                            <NeoSelect
                                inputId="sppd-print-font"
                                options={FONT_SIZE_OPTIONS}
                                value={fontSize}
                                onChange={(val) => setFontSize(val || '10pt')}
                                isSearchable={false}
                            />
                        </div>
                    </div>
                </div>

                <div className="relative flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5 dark:border-white/10 dark:bg-white/[0.02]">
                    <SecondaryButton type="button" onClick={onClose}>
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="button" onClick={handlePrint}>
                        <Printer className="h-4 w-4" />
                        Cetak PDF
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    );
}
