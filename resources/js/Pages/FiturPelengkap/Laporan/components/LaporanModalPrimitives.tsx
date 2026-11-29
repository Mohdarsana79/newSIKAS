import React, { useEffect, useId, useMemo, useRef, useState } from 'react';
import Select, { ClassNamesConfig } from 'react-select';
import {
    AlertTriangle,
    ArrowRight,
    Calculator,
    Check,
    Download,
    ExternalLink,
    Eye,
    FileText,
    Loader2,
    Maximize2,
    Minimize2,
    Printer,
    Trash2,
    X,
} from 'lucide-react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import IconTile, { IconTileTone } from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import {
    createModalPortalStyles,
    MODAL_SELECT_MAX_MENU_HEIGHT,
    useModalPortalHost,
} from '@/Components/Rkas/modalSelectPortal';
import { cn } from '@/lib/utils';

export interface LaporanSelectOption {
    value: string;
    label: string;
}

export const LAPORAN_SELECT_CLASS_NAMES: ClassNamesConfig<LaporanSelectOption, false> = {
    container: () => 'relative w-full',
    control: ({ isFocused, isDisabled }) =>
        cn(
            'min-h-[41px] rounded-xl border px-3.5 py-1.5 text-[12px] font-semibold shadow-sm transition',
            isDisabled
                ? 'cursor-not-allowed border-slate-200/90 bg-slate-100 text-slate-400 dark:border-white/10 dark:bg-white/5 dark:text-slate-500'
                : 'cursor-pointer bg-white text-slate-800 dark:bg-white/5 dark:text-white',
            !isDisabled && isFocused
                ? 'border-lime-400 ring-4 ring-lime-200/60 dark:border-lime-400/70 dark:ring-lime-400/10'
                : !isDisabled && 'border-slate-200/90 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20',
        ),
    valueContainer: () => 'min-w-0 flex-1 overflow-hidden py-0.5 pr-1',
    placeholder: () => 'truncate text-[12px] font-medium text-slate-400 dark:text-slate-500',
    singleValue: () => 'min-w-0 max-w-full truncate text-[12px] font-semibold text-slate-800 dark:text-white',
    input: () =>
        'text-[12px] font-semibold text-slate-800 dark:text-white [&_input]:!border-0 [&_input]:!outline-none [&_input]:!ring-0 [&_input]:!shadow-none',
    indicatorsContainer: () => 'shrink-0 gap-1.5 pl-2',
    indicatorSeparator: () => 'my-1.5 w-px bg-slate-200 dark:bg-white/10',
    dropdownIndicator: ({ isFocused }) =>
        cn(
            'rounded-lg p-0.5 transition',
            isFocused
                ? 'text-brand-600 dark:text-lime-300'
                : 'text-slate-400 hover:text-slate-700 dark:text-slate-500 dark:hover:text-white',
        ),
    menu: () =>
        'z-[9999] mt-1.5 overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-float dark:border-white/10 dark:bg-[#1A1728]',
    menuList: () => 'sikas-scroll max-h-56 space-y-0.5 overflow-y-auto',
    option: ({ isSelected, isFocused }) =>
        cn(
            'cursor-pointer rounded-xl px-3 py-2 text-left text-[12px] font-semibold transition',
            isSelected
                ? 'bg-pastel-lavender/90 text-brand-800 dark:bg-brand-500/25 dark:text-brand-200'
                : isFocused
                  ? 'bg-slate-100 text-slate-900 dark:bg-white/10 dark:text-white'
                  : 'text-slate-700 dark:text-slate-200',
        ),
    noOptionsMessage: () => 'px-3 py-3 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500',
};

export const PAPER_SIZE_OPTIONS: LaporanSelectOption[] = [
    { value: 'A4', label: 'A4' },
    { value: 'Letter', label: 'Letter' },
    { value: 'Folio', label: 'Folio (F4)' },
    { value: 'Legal', label: 'Legal' },
];

export const FONT_SIZE_OPTIONS: LaporanSelectOption[] = [
    { value: '8pt', label: '8 pt' },
    { value: '9pt', label: '9 pt' },
    { value: '10pt', label: '10 pt' },
    { value: '11pt', label: '11 pt' },
    { value: '12pt', label: '12 pt' },
];

/**
 * Neo-Bento wrapper around unstyled react-select with zoom-compensated portal support.
 */
export function LaporanSelect({
    inputId,
    options,
    value,
    onChange,
    placeholder = 'Pilih...',
    isSearchable = false,
    isDisabled = false,
    noOptionsMessage = 'Data tidak ditemukan',
}: {
    inputId?: string;
    options: LaporanSelectOption[];
    value: string | number | null | undefined;
    onChange: (nextValue: string) => void;
    placeholder?: string;
    isSearchable?: boolean;
    isDisabled?: boolean;
    noOptionsMessage?: string;
}) {
    const wrapperRef = useRef<HTMLDivElement>(null);
    const portalHost = useModalPortalHost(wrapperRef);
    const portalStyles = useMemo(
        () => createModalPortalStyles<LaporanSelectOption>(portalHost, wrapperRef, 160),
        [portalHost],
    );

    const stringValue = value !== null && value !== undefined ? String(value) : '';
    const selectedOption = options.find((opt) => opt.value === stringValue) ?? null;

    return (
        <div ref={wrapperRef} className="relative w-full">
            <Select<LaporanSelectOption, false>
                inputId={inputId}
                unstyled
                isClearable={false}
                isSearchable={isSearchable}
                isDisabled={isDisabled}
                menuPlacement="auto"
                menuPosition="fixed"
                menuPortalTarget={portalHost}
                menuShouldScrollIntoView={false}
                maxMenuHeight={MODAL_SELECT_MAX_MENU_HEIGHT}
                styles={portalStyles}
                options={options}
                value={selectedOption}
                onChange={(opt) => onChange(opt ? opt.value : '')}
                placeholder={placeholder}
                noOptionsMessage={() => noOptionsMessage}
                classNames={LAPORAN_SELECT_CLASS_NAMES}
            />
        </div>
    );
}

/**
 * Isolated Neo-Bento ambient glow layer placed inside modal containers.
 */
function ModalAmbientGlow({ tone = 'violet' }: { tone?: 'violet' | 'amber' | 'rose' }) {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]"
        >
            <div
                className={cn(
                    'absolute -right-14 -top-20 h-56 w-56 rounded-full blur-3xl',
                    tone === 'rose'
                        ? 'bg-rose-500/15 dark:bg-rose-500/[0.10]'
                        : tone === 'amber'
                          ? 'bg-pastel-amber/75 dark:bg-amber-500/15'
                          : 'bg-pastel-lavender/75 dark:bg-brand-500/15',
                )}
            />
            {tone !== 'rose' && (
                <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-lime-200/60 blur-3xl dark:bg-lime-400/10" />
            )}
        </div>
    );
}

function ModalCloseButton({
    onClick,
    disabled = false,
    label = 'Tutup',
}: {
    onClick: () => void;
    disabled?: boolean;
    label?: string;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            title={label}
            aria-label={label}
            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
        >
            <X className="h-4 w-4" />
        </button>
    );
}

/**
 * Unified Neo-Bento Add/Edit form modal shell for Laporan tabs.
 */
export function LaporanFormModal({
    show,
    onClose,
    maxWidth = '6xl',
    title,
    subtitle,
    submitLabel = 'Simpan',
    savingLabel = 'Menyimpan...',
    isSaving = false,
    submitDisabled = false,
    isEditing,
    onSubmit,
    children,
}: {
    show: boolean;
    onClose: () => void;
    maxWidth?: 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl';
    title: string;
    subtitle: string;
    submitLabel?: string;
    savingLabel?: string;
    isSaving?: boolean;
    submitDisabled?: boolean;
    isEditing?: boolean;
    onSubmit: (e: React.FormEvent) => void;
    children: React.ReactNode;
}) {
    const uid = useId();
    const titleId = `${uid}-title`;
    const descId = `${uid}-desc`;

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth={maxWidth}
            closeable={!isSaving}
            ariaLabelledBy={titleId}
            ariaDescribedBy={descId}
        >
            <div className="relative flex h-[92dvh] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <ModalAmbientGlow tone={isEditing ? 'amber' : 'violet'} />

                {/* Header Neo-Bento */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3 sm:gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'violet'} size="md">
                            <FileText />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id={titleId}
                                    className="truncate text-[14.5px] sm:text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {title}
                                </h2>
                                {isEditing !== undefined && (
                                    <StatusBadge tone={isEditing ? 'warning' : 'lime'} dot={false}>
                                        {isEditing ? 'Edit Data' : 'Tambah Data'}
                                    </StatusBadge>
                                )}
                            </div>
                            <p
                                id={descId}
                                className="mt-0.5 truncate text-[10.5px] sm:text-[11px] font-medium text-slate-500 dark:text-slate-400"
                            >
                                {subtitle}
                            </p>
                        </div>
                    </div>
                    <ModalCloseButton onClick={onClose} disabled={isSaving} />
                </div>

                <form onSubmit={onSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 pb-8 sm:px-6 sm:py-5">
                        {children}
                    </div>

                    {/* Footer Neo-Bento */}
                    <div className="relative flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton
                            type="button"
                            onClick={onClose}
                            disabled={isSaving}
                            className="min-h-[44px] flex-1 justify-center sm:flex-none"
                        >
                            Batal
                        </SecondaryButton>
                        <PrimaryButton
                            type="submit"
                            disabled={isSaving || submitDisabled}
                            className="min-h-[44px] flex-1 justify-center sm:flex-none"
                        >
                            {isSaving ? (
                                <span className="inline-flex items-center gap-2">
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    {savingLabel}
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-2">
                                    <Check className="h-4 w-4" />
                                    {submitLabel}
                                </span>
                            )}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}

/**
 * Shared Neo-Bento action button for auto-calculating report values from BKU/RKAS.
 */
export function LaporanCalculateButton({
    onClick,
    isCalculating,
    label,
    className,
}: {
    onClick: () => void;
    isCalculating: boolean;
    label: string;
    className?: string;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={isCalculating}
            className={cn(
                'inline-flex h-[41px] items-center justify-center gap-2 rounded-xl border border-brand-500/20 bg-pastel-lavender px-4 text-[11px] font-extrabold text-brand-700 shadow-sm transition hover:-translate-y-0.5 hover:bg-brand-200/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:translate-y-0 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200 dark:hover:bg-brand-500/25',
                className,
            )}
        >
            {isCalculating ? (
                <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    <span>Menghitung...</span>
                </>
            ) : (
                <>
                    <Calculator className="h-4 w-4" />
                    <span>{label}</span>
                </>
            )}
        </button>
    );
}

type SectionTone = 'neutral' | 'mint' | 'sky' | 'rose' | 'violet' | 'amber';

const SECTION_TONE_CLASSES: Record<SectionTone, string> = {
    neutral: 'border-slate-200/70 bg-slate-50/75 dark:border-white/10 dark:bg-white/[0.03]',
    mint: 'border-mint/20 bg-pastel-mint/45 dark:border-mint/20 dark:bg-mint/[0.06]',
    sky: 'border-sky/20 bg-pastel-sky/45 dark:border-sky/20 dark:bg-sky/[0.06]',
    rose: 'border-rose-500/15 bg-pastel-rose/40 dark:border-rose-400/20 dark:bg-rose-500/[0.06]',
    violet: 'border-brand-500/15 bg-pastel-lavender/45 dark:border-brand-400/20 dark:bg-brand-500/[0.07]',
    amber: 'border-amber-500/15 bg-pastel-amber/50 dark:border-amber-400/20 dark:bg-amber-400/[0.06]',
};

const SECTION_TITLE_CLASSES: Record<SectionTone, string> = {
    neutral: 'text-slate-500 dark:text-slate-400',
    mint: 'text-emerald-700 dark:text-mint',
    sky: 'text-sky-700 dark:text-sky',
    rose: 'text-rose-600 dark:text-rose-300',
    violet: 'text-brand-700 dark:text-brand-300',
    amber: 'text-amber-700 dark:text-amber-300',
};

/**
 * Bento section wrapper with optional icon tile and header action slot.
 */
export function LaporanSectionCard({
    title,
    tone = 'neutral',
    icon,
    iconTone,
    headerAction,
    children,
    className,
}: {
    title: string;
    tone?: SectionTone;
    icon?: React.ReactNode;
    iconTone?: IconTileTone;
    headerAction?: React.ReactNode;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('rounded-2xl border p-3.5 sm:p-5', SECTION_TONE_CLASSES[tone], className)}>
            <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2.5">
                    {icon && (
                        <IconTile tone={iconTone ?? (tone === 'neutral' ? 'violet' : tone)} size="sm">
                            {icon}
                        </IconTile>
                    )}
                    <h3
                        className={cn(
                            'text-[10px] font-extrabold uppercase tracking-[0.14em]',
                            SECTION_TITLE_CLASSES[tone],
                        )}
                    >
                        {title}
                    </h3>
                </div>
                {headerAction}
            </div>
            {children}
        </div>
    );
}

const METRIC_TONE_CLASSES: Record<SectionTone, string> = {
    neutral: 'border-slate-200/80 bg-white dark:border-white/10 dark:bg-white/[0.04]',
    violet: 'border-brand-500/20 bg-pastel-lavender/60 dark:border-brand-400/25 dark:bg-brand-500/10',
    mint: 'border-mint/25 bg-pastel-mint/60 dark:border-mint/25 dark:bg-mint/10',
    sky: 'border-sky/25 bg-pastel-sky/60 dark:border-sky/25 dark:bg-sky/10',
    amber: 'border-amber-500/20 bg-pastel-amber/60 dark:border-amber-400/20 dark:bg-amber-400/10',
    rose: 'border-rose-500/20 bg-pastel-rose/60 dark:border-rose-400/25 dark:bg-rose-500/10',
};

const METRIC_VALUE_CLASSES: Record<SectionTone, string> = {
    neutral: 'text-slate-900 dark:text-white',
    violet: 'text-brand-700 dark:text-brand-300',
    mint: 'text-emerald-700 dark:text-mint',
    sky: 'text-sky-700 dark:text-sky',
    amber: 'text-amber-700 dark:text-amber-300',
    rose: 'text-rose-600 dark:text-rose-400',
};

/**
 * Compact Neo-Bento KPI display card for read-only calculated monetary values.
 */
export function LaporanMetricCard({
    label,
    value,
    tone = 'neutral',
    sublabel,
    className,
}: {
    label: string;
    value: string;
    tone?: SectionTone;
    sublabel?: string;
    className?: string;
}) {
    return (
        <div className={cn('rounded-2xl border p-3.5 shadow-sm transition', METRIC_TONE_CLASSES[tone], className)}>
            <span className="block text-[9.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                {label}
            </span>
            <div className={cn('text-sikas-num mt-1.5 text-[16px] font-extrabold leading-tight', METRIC_VALUE_CLASSES[tone])}>
                {value}
            </div>
            {sublabel && (
                <span className="mt-1 block text-[10px] font-medium text-slate-400 dark:text-slate-500">
                    {sublabel}
                </span>
            )}
        </div>
    );
}

/**
 * Unified Neo-Bento Delete confirmation modal.
 */
export function LaporanDeleteModal({
    show,
    onClose,
    onConfirm,
    title,
    message,
}: {
    show: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title: string;
    message: string;
}) {
    const uid = useId();
    const titleId = `${uid}-title`;
    const descId = `${uid}-desc`;

    return (
        <Modal show={show} onClose={onClose} maxWidth="sm" ariaLabelledBy={titleId} ariaDescribedBy={descId}>
            <div className="relative overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                <ModalAmbientGlow tone="rose" />

                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <IconTile tone="rose" size="lg">
                            <Trash2 className="h-5 w-5" />
                        </IconTile>
                        <div className="min-w-0">
                            <h2 id={titleId} className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                {title}
                            </h2>
                            <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                Konfirmasi penghapusan data
                            </p>
                        </div>
                    </div>
                    <ModalCloseButton onClick={onClose} />
                </div>

                <div className="relative px-4 py-4 sm:px-6 sm:py-5">
                    <p id={descId} className="text-[12px] font-medium leading-relaxed text-slate-600 dark:text-slate-300">
                        {message}
                    </p>
                </div>

                <div className="relative flex flex-wrap justify-end gap-2 border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                    <SecondaryButton onClick={onClose} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                        Batal
                    </SecondaryButton>
                    <DangerButton onClick={onConfirm} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                        Hapus
                    </DangerButton>
                </div>
            </div>
        </Modal>
    );
}

/**
 * Unified Neo-Bento Print Settings modal using LaporanSelect (never clips dropdowns).
 */
export function LaporanPrintSettingsModal({
    show,
    onClose,
    paperSize,
    fontSize,
    onPaperSizeChange,
    onFontSizeChange,
    onPrint,
}: {
    show: boolean;
    onClose: () => void;
    paperSize: string;
    fontSize: string;
    onPaperSizeChange: (paperSize: string) => void;
    onFontSizeChange: (fontSize: string) => void;
    onPrint: () => void;
}) {
    const uid = useId();
    const titleId = `${uid}-title`;
    const descId = `${uid}-desc`;

    return (
        <Modal show={show} onClose={onClose} maxWidth="sm" ariaLabelledBy={titleId} ariaDescribedBy={descId}>
            <div className="relative overflow-visible rounded-[26px] bg-white dark:bg-[#15131F]">
                <ModalAmbientGlow tone="violet" />

                <div className="relative flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="ink" size="md">
                            <Printer className="h-4 w-4" />
                        </IconTile>
                        <div className="min-w-0">
                            <h2 id={titleId} className="truncate text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Pengaturan Cetak
                            </h2>
                            <p id={descId} className="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                Atur ukuran kertas &amp; font PDF.
                            </p>
                        </div>
                    </div>
                    <ModalCloseButton onClick={onClose} />
                </div>

                <div className="relative space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                    <div>
                        <InputLabel htmlFor="laporan_paper_size" value="Ukuran Kertas" />
                        <LaporanSelect
                            inputId="laporan_paper_size"
                            options={PAPER_SIZE_OPTIONS}
                            value={paperSize}
                            onChange={onPaperSizeChange}
                            isSearchable={false}
                        />
                    </div>
                    <div>
                        <InputLabel htmlFor="laporan_font_size" value="Ukuran Font" />
                        <LaporanSelect
                            inputId="laporan_font_size"
                            options={FONT_SIZE_OPTIONS}
                            value={fontSize}
                            onChange={onFontSizeChange}
                            isSearchable={false}
                        />
                    </div>
                </div>

                <div className="relative flex flex-wrap justify-end gap-2 rounded-b-[26px] border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                    <SecondaryButton onClick={onClose} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                        Batal
                    </SecondaryButton>
                    <PrimaryButton onClick={onPrint} className="min-h-[44px] flex-1 justify-center sm:flex-none">
                        <Printer className="h-4 w-4" />
                        Cetak PDF
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    );
}

/**
 * Unified Neo-Bento duplicate / validation warning modal.
 */
export function LaporanValidationModal({
    show,
    onClose,
    title = 'Data Duplikat Terdeteksi',
    message,
    hint,
}: {
    show: boolean;
    onClose: () => void;
    title?: string;
    message: string;
    hint: string;
}) {
    const uid = useId();
    const titleId = `${uid}-title`;
    const descId = `${uid}-desc`;

    return (
        <Modal show={show} onClose={onClose} maxWidth="md" ariaLabelledBy={titleId} ariaDescribedBy={descId}>
            <div className="relative overflow-hidden rounded-[26px] bg-white dark:bg-[#15131F]">
                <ModalAmbientGlow tone="rose" />

                <div className="relative flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <IconTile tone="rose" size="lg">
                            <AlertTriangle className="h-5 w-5" />
                        </IconTile>
                        <div className="min-w-0">
                            <h2 id={titleId} className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                {title}
                            </h2>
                            <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                Periksa kembali data yang akan disimpan.
                            </p>
                        </div>
                    </div>
                    <ModalCloseButton onClick={onClose} />
                </div>

                <div className="relative space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                    <div className="rounded-2xl border-l-4 border-rose-500 bg-pastel-rose/80 p-4 dark:bg-rose-500/10">
                        <p id={descId} className="text-[12px] font-bold leading-relaxed text-rose-700 dark:text-rose-300">
                            {message}
                        </p>
                    </div>
                    <p className="text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                        {hint}
                    </p>
                </div>

                <div className="relative border-t border-slate-100 px-4 py-3.5 pb-safe sm:px-6 sm:py-4 dark:border-white/5">
                    <button
                        type="button"
                        onClick={onClose}
                        className="group flex min-h-[44px] w-full items-center justify-center gap-2 rounded-2xl bg-slate-900 px-4 py-3 text-[12px] font-extrabold text-white shadow-pill transition hover:-translate-y-0.5 hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100"
                    >
                        <span>Saya Mengerti</span>
                        <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-1" />
                    </button>
                </div>
            </div>
        </Modal>
    );
}

/**
 * Unified Neo-Bento PDF preview modal across Laporan tabs (maxWidth 6xl, tall viewport, fullscreen & loading states).
 */
export function LaporanPdfPreviewModal({
    show,
    onClose,
    previewId,
    title,
    pdfUrl,
    onOpenPrintSettings,
    customDownloadUrl = null,
    customDocxUrl = null,
}: {
    show: boolean;
    onClose: () => void;
    previewId: string;
    title: string;
    pdfUrl: string;
    onOpenPrintSettings: () => void;
    customDownloadUrl?: string | null;
    customDocxUrl?: string | null;
}) {
    const [isLoading, setIsLoading] = useState(false);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const containerRef = useRef<HTMLDivElement>(null);

    const normalizedPdfUrl = pdfUrl.trim();
    const hasValidUrl = Boolean(normalizedPdfUrl) && !normalizedPdfUrl.startsWith('?');

    // Reset loading overlay whenever modal opens or URL changes
    useEffect(() => {
        if (show) {
            setIsLoading(hasValidUrl);
        }
    }, [show, normalizedPdfUrl, hasValidUrl]);

    // Exit fullscreen automatically if modal is closed
    useEffect(() => {
        if (!show && document.fullscreenElement === containerRef.current) {
            document.exitFullscreen().catch(() => {});
        }
    }, [show]);

    // Sync fullscreen state with target container & clean up on unmount
    useEffect(() => {
        const handleFullscreenChange = () => {
            setIsFullscreen(document.fullscreenElement === containerRef.current);
        };
        document.addEventListener('fullscreenchange', handleFullscreenChange);
        return () => {
            document.removeEventListener('fullscreenchange', handleFullscreenChange);
            if (document.fullscreenElement === containerRef.current) {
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

    const titleId = `${previewId}-title`;
    const descId = `${previewId}-desc`;

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            ariaLabelledBy={titleId}
            ariaDescribedBy={descId}
        >
            <div
                id={previewId}
                ref={containerRef}
                className={cn(
                    'relative flex flex-col overflow-hidden bg-white dark:bg-[#15131F]',
                    isFullscreen
                        ? 'h-full w-full rounded-none shadow-none'
                        : 'h-[92dvh] rounded-[26px] shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:shadow-card-dark',
                )}
            >
                <ModalAmbientGlow tone="violet" />

                {/* Header Neo-Bento */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6 sm:py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3 sm:gap-3.5">
                        <IconTile tone="lime" size="md">
                            <Eye />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id={titleId}
                                    className="truncate text-[14px] sm:text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {title}
                                </h2>
                                <StatusBadge tone="lime" dot={false}>
                                    Pratinjau PDF
                                </StatusBadge>
                            </div>
                            <p
                                id={descId}
                                className="mt-0.5 hidden sm:block text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Pratinjau dokumen cetak resmi laporan keuangan BOSP.
                            </p>
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                        {hasValidUrl && (
                            <a
                                href={normalizedPdfUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex h-9 w-9 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                                title="Buka di Tab Baru"
                                aria-label="Buka di Tab Baru"
                            >
                                <ExternalLink className="h-4 w-4" />
                            </a>
                        )}

                        <button
                            type="button"
                            onClick={toggleFullscreen}
                            className="hidden sm:inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                            title={isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'}
                            aria-label={isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'}
                        >
                            {isFullscreen ? (
                                <Minimize2 className="h-4 w-4" />
                            ) : (
                                <Maximize2 className="h-4 w-4" />
                            )}
                        </button>

                        <ModalCloseButton onClick={onClose} label="Tutup pratinjau" />
                    </div>
                </div>

                {/* Mobile Helper Banner: Android WebView/Chrome sering tidak menampilkan PDF di iframe */}
                {hasValidUrl && (
                    <div className="relative flex shrink-0 items-center justify-between gap-3 border-b border-emerald-200/70 bg-emerald-50/90 px-4 py-2.5 md:hidden dark:border-emerald-400/20 dark:bg-emerald-500/10">
                        <div className="min-w-0">
                            <p className="text-[11px] font-extrabold text-emerald-900 dark:text-emerald-200">
                                Pratinjau cepat Android
                            </p>
                            <p className="text-[10px] font-medium text-emerald-700/80 dark:text-emerald-300/80">
                                Jika PDF tidak muncul di bawah, buka di viewer perangkat.
                            </p>
                        </div>
                        <a
                            href={normalizedPdfUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl bg-emerald-700 px-3 py-1.5 text-[11px] font-extrabold text-white shadow-sm"
                        >
                            <ExternalLink className="h-3.5 w-3.5" />
                            <span>Buka PDF</span>
                        </a>
                    </div>
                )}

                {/* PDF Viewer Body */}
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
                            <span className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                Menyiapkan berkas PDF untuk ditampilkan
                            </span>
                        </div>
                    )}

                    {show && hasValidUrl ? (
                        <iframe
                            key={normalizedPdfUrl}
                            src={normalizedPdfUrl}
                            className="h-full w-full border-0"
                            onLoad={() => setIsLoading(false)}
                            title={title}
                        />
                    ) : (
                        <div className="flex h-full w-full items-center justify-center text-[12px] font-medium text-slate-400">
                            Tautan dokumen tidak tersedia.
                        </div>
                    )}
                </div>

                {/* Footer Neo-Bento */}
                <div className="relative flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-4 py-3.5 pb-safe sm:px-6 dark:border-white/5 dark:bg-white/[0.02]">
                    <div className="hidden items-center gap-2 sm:flex">
                        <span className="text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                            Atur ukuran kertas &amp; font melalui tombol cetak atau unduh berkas langsung.
                        </span>
                    </div>

                    <div className="flex w-full flex-wrap items-center justify-end gap-2 sm:w-auto">
                        <SecondaryButton
                            type="button"
                            onClick={onClose}
                            className="min-h-[42px] flex-1 justify-center sm:flex-none"
                        >
                            Tutup
                        </SecondaryButton>
                        {customDocxUrl && (
                            <button
                                type="button"
                                onClick={() => window.open(customDocxUrl, '_blank', 'noopener,noreferrer')}
                                className="inline-flex min-h-[42px] flex-1 sm:flex-none items-center justify-center gap-2 rounded-2xl border border-brand-200 bg-pastel-lavender/70 px-4 py-2.5 text-[11.5px] font-extrabold text-brand-700 shadow-sm transition hover:-translate-y-0.5 hover:bg-pastel-lavender dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200 dark:hover:bg-brand-500/25"
                            >
                                <Download className="h-4 w-4" />
                                Unduh Word (.docx)
                            </button>
                        )}
                        <PrimaryButton
                            type="button"
                            className="min-h-[42px] flex-1 justify-center sm:flex-none"
                            onClick={() => {
                                if (customDownloadUrl) {
                                    window.open(customDownloadUrl, '_blank', 'noopener,noreferrer');
                                    return;
                                }
                                onOpenPrintSettings();
                            }}
                        >
                            <Download className="h-4 w-4" />
                            Download / Cetak PDF
                        </PrimaryButton>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
