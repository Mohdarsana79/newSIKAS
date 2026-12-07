import React, { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import {
    BookOpen,
    Check,
    Copy,
    Download,
    FileText,
    FolderOpen,
    Info,
    Pencil,
    Search,
    Trash2,
    UploadCloud,
    X,
} from 'lucide-react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge, { StatusTone } from '@/Components/ui/StatusBadge';
import { cn } from '@/lib/utils';
import {
    formatSpjCustomVariableLabel,
    SPJ_CUSTOM_FORM_DOC_TYPES,
    SPJ_DOCUMENT_LABELS,
    SPJ_REKAPITULASI_DOC_TYPES,
    SpjCustomTemplate,
    SpjDocumentType,
    SpjVariableGroup,
} from './types';

interface SpjTemplateModalProps {
    show: boolean;
    onClose: () => void;
    docType: SpjDocumentType;
    templates: SpjCustomTemplate[];
    variableCatalog: SpjVariableGroup[];
    libreOfficeAvailable: boolean;
    canManage: boolean;
    onTemplatesChanged: () => Promise<void> | void;
}

const MAX_TEMPLATE_BYTES = 10 * 1024 * 1024; // 10 MB

const CATALOG_TYPE_BADGES: Record<SpjVariableGroup['type'], { tone: StatusTone; label: string }> = {
    table: { tone: 'info', label: 'Baris Tabel' },
    image: { tone: 'violet', label: 'Gambar' },
    text: { tone: 'neutral', label: 'Teks' },
};

function formatBytes(bytes: number): string {
    if (!bytes || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function extractAxiosErrorMessage(err: unknown, fallback: string): string {
    if (axios.isAxiosError(err)) {
        const data = err.response?.data as
            | { message?: string; errors?: Record<string, string[] | string> }
            | undefined;
        if (data?.errors && typeof data.errors === 'object') {
            const first = Object.values(data.errors).flat()[0];
            if (typeof first === 'string' && first.trim() !== '') {
                return first;
            }
        }
        if (typeof data?.message === 'string' && data.message.trim() !== '') {
            return data.message;
        }
    }

    return fallback;
}

export default function SpjTemplateModal({
    show,
    onClose,
    docType,
    templates,
    variableCatalog,
    libreOfficeAvailable,
    canManage,
    onTemplatesChanged,
}: SpjTemplateModalProps) {
    const docLabel = SPJ_DOCUMENT_LABELS[docType];
    const uid = useId();
    const titleId = `${uid}-title`;
    const descId = `${uid}-desc`;
    const tabTemplatesId = `${uid}-tab-templates`;
    const tabVariablesId = `${uid}-tab-variables`;
    const panelTemplatesId = `${uid}-panel-templates`;
    const panelVariablesId = `${uid}-panel-variables`;
    const inputNamaId = `${uid}-nama`;
    const inputDeskripsiId = `${uid}-deskripsi`;
    const inputFileId = `${uid}-file`;
    const inputSearchId = `${uid}-var-search`;

    const [activeTab, setActiveTab] = useState<'templates' | 'variables'>('templates');
    const [editingTemplate, setEditingTemplate] = useState<SpjCustomTemplate | null>(null);
    const [nama, setNama] = useState('');
    const [deskripsi, setDeskripsi] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [successMessage, setSuccessMessage] = useState('');
    const [confirmDeleteId, setConfirmDeleteId] = useState<number | null>(null);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const [varSearch, setVarSearch] = useState('');
    const [copiedTag, setCopiedTag] = useState<string | null>(null);
    const [editingCustomValuesId, setEditingCustomValuesId] = useState<number | null>(null);
    const [customValuesDraft, setCustomValuesDraft] = useState<Record<string, string>>({});
    const [savingCustomValuesId, setSavingCustomValuesId] = useState<number | null>(null);

    const fileInputRef = useRef<HTMLInputElement>(null);
    const modalContainerRef = useRef<HTMLDivElement>(null);
    const copyTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const requestControllerRef = useRef<AbortController | null>(null);
    const sessionEpochRef = useRef(0);

    const clearCopyTimer = useCallback(() => {
        if (copyTimeoutRef.current !== null) {
            clearTimeout(copyTimeoutRef.current);
            copyTimeoutRef.current = null;
        }
    }, []);

    const clearFormFields = useCallback((template: SpjCustomTemplate | null = null) => {
        setEditingTemplate(template);
        setNama(template?.nama ?? '');
        setDeskripsi(template?.deskripsi ?? '');
        setFile(null);
        setErrorMessage('');
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    }, []);

    useEffect(() => {
        return () => {
            sessionEpochRef.current += 1;
            clearCopyTimer();
            requestControllerRef.current?.abort();
        };
    }, [clearCopyTimer]);

    useEffect(() => {
        sessionEpochRef.current += 1;
        requestControllerRef.current?.abort();
        requestControllerRef.current = null;

        setActiveTab('templates');
        clearFormFields(null);
        setSuccessMessage('');
        setConfirmDeleteId(null);
        setDeletingId(null);
        setSubmitting(false);
        setVarSearch('');
        setCopiedTag(null);
        setEditingCustomValuesId(null);
        setCustomValuesDraft({});
        setSavingCustomValuesId(null);
        clearCopyTimer();
    }, [show, docType, clearFormFields, clearCopyTimer]);

    const openCustomValuesEditor = (tpl: SpjCustomTemplate) => {
        if (editingCustomValuesId === tpl.id) {
            setEditingCustomValuesId(null);
            setCustomValuesDraft({});
            return;
        }
        const initial: Record<string, string> = {};
        const existing = tpl.default_custom_values ?? {};
        for (const rawKey of tpl.detected_variables?.unrecognized ?? []) {
            const key = String(rawKey ?? '').replace(/^\$\{?|\}?$/g, '').trim();
            if (key) {
                initial[key] = typeof existing[key] === 'string' ? existing[key] : '';
            }
        }
        setEditingCustomValuesId(tpl.id);
        setCustomValuesDraft(initial);
        setErrorMessage('');
        setSuccessMessage('');
    };

    const handleSaveCustomValues = async (tpl: SpjCustomTemplate) => {
        if (!canManage) return;
        setSavingCustomValuesId(tpl.id);
        setErrorMessage('');
        setSuccessMessage('');
        try {
            const response = await axios.patch(
                route('api.spj-templates.custom-values', { type: docType, template: tpl.id }),
                { default_custom_values: customValuesDraft },
            );
            if (response.data?.success) {
                setSuccessMessage(`Nilai default tag kustom untuk "${tpl.nama}" berhasil disimpan.`);
                setEditingCustomValuesId(null);
                await onTemplatesChanged();
            }
        } catch (err) {
            setErrorMessage(extractAxiosErrorMessage(err, 'Gagal menyimpan nilai default tag kustom.'));
        } finally {
            setSavingCustomValuesId(null);
        }
    };

    const startEdit = (tpl: SpjCustomTemplate) => {
        clearFormFields(tpl);
        setSuccessMessage('');
        setConfirmDeleteId(null);
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!canManage) return;

        setErrorMessage('');
        setSuccessMessage('');

        if (!nama.trim()) {
            setErrorMessage('Nama template wajib diisi.');
            return;
        }
        if (!editingTemplate && !file) {
            setErrorMessage('Pilih file Microsoft Word (.docx) terlebih dahulu.');
            return;
        }
        if (file && !file.name.toLowerCase().endsWith('.docx')) {
            setErrorMessage('Hanya file berformat .docx yang diizinkan.');
            return;
        }
        if (file && file.size > MAX_TEMPLATE_BYTES) {
            setErrorMessage('Ukuran file template maksimal 10 MB.');
            return;
        }

        const formData = new FormData();
        formData.append('nama', nama.trim());
        formData.append('deskripsi', deskripsi.trim());
        if (file) {
            formData.append('file', file);
        }

        const epoch = sessionEpochRef.current;
        requestControllerRef.current?.abort();
        const controller = new AbortController();
        requestControllerRef.current = controller;

        setSubmitting(true);
        try {
            const url = editingTemplate
                ? route('api.spj-templates.update', { type: docType, template: editingTemplate.id })
                : route('api.spj-templates.store', { type: docType });

            const response = await axios.post<{ success?: boolean; message?: string }>(url, formData, {
                signal: controller.signal,
            });

            if (sessionEpochRef.current !== epoch) return;

            if (response.data?.success) {
                const okMsg =
                    response.data.message ||
                    (editingTemplate
                        ? `Template ${docLabel} berhasil diperbarui.`
                        : `Template ${docLabel} berhasil diunggah.`);
                clearFormFields(null);
                setSuccessMessage(okMsg);
                try {
                    await onTemplatesChanged();
                } catch {
                    // Refresh daftar gagal, namun upload/edit sendiri sudah sukses
                }
            } else {
                setErrorMessage(response.data?.message || 'Gagal menyimpan template.');
            }
        } catch (err: unknown) {
            if (axios.isCancel(err) || sessionEpochRef.current !== epoch) return;
            setErrorMessage(
                extractAxiosErrorMessage(err, 'Terjadi kesalahan saat mengunggah template.'),
            );
        } finally {
            if (sessionEpochRef.current === epoch) {
                setSubmitting(false);
            }
        }
    };

    const handleDelete = async (id: number) => {
        if (!canManage) return;

        const epoch = sessionEpochRef.current;
        requestControllerRef.current?.abort();
        const controller = new AbortController();
        requestControllerRef.current = controller;

        setDeletingId(id);
        setErrorMessage('');
        setSuccessMessage('');

        try {
            const response = await axios.delete<{ success?: boolean; message?: string }>(
                route('api.spj-templates.destroy', { type: docType, template: id }),
                { signal: controller.signal },
            );

            if (sessionEpochRef.current !== epoch) return;

            if (response.data?.success) {
                if (editingTemplate?.id === id) {
                    clearFormFields(null);
                }
                setConfirmDeleteId(null);
                setSuccessMessage(`Template ${docLabel} berhasil dihapus.`);
                try {
                    await onTemplatesChanged();
                } catch {
                    // Refresh daftar gagal, namun penghapusan sudah berhasil
                }
            } else {
                setErrorMessage(response.data?.message || 'Gagal menghapus template.');
            }
        } catch (err: unknown) {
            if (axios.isCancel(err) || sessionEpochRef.current !== epoch) return;
            setErrorMessage(
                extractAxiosErrorMessage(err, 'Terjadi kesalahan saat menghapus template.'),
            );
        } finally {
            if (sessionEpochRef.current === epoch) {
                setDeletingId(null);
            }
        }
    };

    const handleCopyTag = async (tag: string) => {
        try {
            let copied = false;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(tag);
                copied = true;
            } else {
                const textarea = document.createElement('textarea');
                textarea.value = tag;
                textarea.setAttribute('readonly', '');
                textarea.className = 'fixed -left-[9999px] top-0 opacity-0 pointer-events-none';
                const host = modalContainerRef.current ?? document.body;
                host.appendChild(textarea);
                textarea.select();
                copied = document.execCommand('copy');
                host.removeChild(textarea);
            }

            if (!copied) return;

            clearCopyTimer();
            setCopiedTag(tag);
            copyTimeoutRef.current = setTimeout(() => {
                setCopiedTag((prev) => (prev === tag ? null : prev));
                copyTimeoutRef.current = null;
            }, 1500);
        } catch {
            // Abaikan bila clipboard diblokir browser
        }
    };

    const handleTabKeyDown = (e: React.KeyboardEvent<HTMLButtonElement>) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            setActiveTab((prev) => (prev === 'templates' ? 'variables' : 'templates'));
        }
    };

    const filteredCatalog = useMemo(() => {
        const query = varSearch.trim().toLowerCase();
        if (!query) return variableCatalog;

        return variableCatalog
            .map((group) => ({
                ...group,
                items: group.items.filter(
                    (item) =>
                        item.tag.toLowerCase().includes(query) ||
                        item.label.toLowerCase().includes(query) ||
                        item.example.toLowerCase().includes(query) ||
                        group.group.toLowerCase().includes(query),
                ),
            }))
            .filter((group) => group.items.length > 0);
    }, [variableCatalog, varSearch]);

    const isBusy = submitting || deletingId !== null || savingCustomValuesId !== null;
    const isEditing = Boolean(editingTemplate);
    const supportsCustomFormInputs = SPJ_CUSTOM_FORM_DOC_TYPES.includes(docType);
    const supportsDefaultCustomValues = SPJ_REKAPITULASI_DOC_TYPES.includes(docType);

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            closeable={!isBusy}
            ariaLabelledBy={titleId}
            ariaDescribedBy={descId}
        >
            <div
                ref={modalContainerRef}
                className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark"
            >
                {/* Ambient glow Neo-Bento */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]"
                >
                    <div
                        className={cn(
                            'absolute -right-14 -top-20 h-56 w-56 rounded-full blur-3xl',
                            isEditing
                                ? 'bg-pastel-amber/75 dark:bg-amber-500/15'
                                : 'bg-pastel-lavender/75 dark:bg-brand-500/15',
                        )}
                    />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-lime-200/60 blur-3xl dark:bg-lime-400/10" />
                </div>

                {/* Header Neo-Bento */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'violet'} size="md">
                            <FileText />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id={titleId}
                                    className="truncate text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    Template {docLabel} Kustom (Word)
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'lime'} dot={false}>
                                    {isEditing ? 'Edit Template' : 'Word .docx'}
                                </StatusBadge>
                            </div>
                            <p
                                id={descId}
                                className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400"
                            >
                                Unggah desain {docLabel} .docx buatan sendiri — otomatis berlaku di seluruh 4 varian BOSP.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        disabled={isBusy}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        title="Tutup"
                        aria-label="Tutup"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Tab Switcher Neo-Bento */}
                <div className="relative flex shrink-0 flex-wrap items-center justify-between gap-2.5 border-b border-slate-100 bg-slate-50/70 px-6 py-3 dark:border-white/10 dark:bg-white/[0.02]">
                    <div
                        role="tablist"
                        aria-label="Navigasi kelola template"
                        className="inline-flex rounded-2xl border border-slate-200/80 bg-white p-1 shadow-sm dark:border-white/10 dark:bg-white/5"
                    >
                        <button
                            id={tabTemplatesId}
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'templates'}
                            aria-controls={panelTemplatesId}
                            onClick={() => setActiveTab('templates')}
                            onKeyDown={handleTabKeyDown}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-[11px] font-extrabold transition',
                                activeTab === 'templates'
                                    ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white',
                            )}
                        >
                            <FolderOpen className="h-3.5 w-3.5" />
                            <span>Daftar &amp; Upload ({templates.length})</span>
                        </button>
                        <button
                            id={tabVariablesId}
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'variables'}
                            aria-controls={panelVariablesId}
                            onClick={() => setActiveTab('variables')}
                            onKeyDown={handleTabKeyDown}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-[11px] font-extrabold transition',
                                activeTab === 'variables'
                                    ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white',
                            )}
                        >
                            <BookOpen className="h-3.5 w-3.5" />
                            <span>Katalog Variabel</span>
                        </button>
                    </div>

                    <a
                        href={route('api.spj-templates.sample', { type: docType })}
                        className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3.5 py-2 text-[11px] font-bold text-slate-700 shadow-sm transition hover:border-brand-300 hover:bg-brand-50/60 hover:text-brand-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                    >
                        <Download className="h-3.5 w-3.5" />
                        <span>Download Contoh .docx</span>
                    </a>
                </div>

                {/* Body */}
                <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                    {!libreOfficeAvailable && (
                        <div
                            role="status"
                            className="flex items-start gap-2.5 rounded-2xl border border-amber-200/90 bg-pastel-amber/60 px-4 py-3 text-[11px] font-medium text-amber-800 dark:border-amber-400/20 dark:bg-amber-500/10 dark:text-amber-300"
                        >
                            <Info className="mt-0.5 h-4 w-4 shrink-0" />
                            <p>
                                <strong className="font-extrabold">Info LibreOffice:</strong> LibreOffice belum terdeteksi di server ini. Anda tetap bisa mengunduh hasil dalam format <strong>Word (.docx)</strong>; untuk Preview/Unduh <strong>PDF</strong>, pastikan LibreOffice tersedia.
                            </p>
                        </div>
                    )}

                    {errorMessage && (
                        <div
                            role="alert"
                            className="rounded-2xl border border-rose-200 bg-pastel-rose/70 px-4 py-3 text-[11.5px] font-bold text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300"
                        >
                            {errorMessage}
                        </div>
                    )}

                    {successMessage && (
                        <div
                            role="status"
                            className="rounded-2xl border border-mint/25 bg-pastel-mint/70 px-4 py-3 text-[11.5px] font-bold text-emerald-700 dark:border-mint/25 dark:bg-mint/10 dark:text-mint"
                        >
                            {successMessage}
                        </div>
                    )}

                    {activeTab === 'templates' ? (
                        <div
                            id={panelTemplatesId}
                            role="tabpanel"
                            aria-labelledby={tabTemplatesId}
                            className={cn(
                                'grid grid-cols-1 items-start gap-5',
                                canManage && 'lg:grid-cols-12',
                            )}
                        >
                            {canManage && (
                                <form
                                    onSubmit={handleSubmit}
                                    className="space-y-4 rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 sm:p-5 lg:sticky lg:top-0 lg:col-span-5 dark:border-white/10 dark:bg-white/[0.03]"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2.5">
                                            <IconTile tone={isEditing ? 'amber' : 'violet'} size="sm">
                                                {isEditing ? <Pencil /> : <UploadCloud />}
                                            </IconTile>
                                            <div>
                                                <h3 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                    {editingTemplate
                                                        ? `Edit: ${editingTemplate.nama}`
                                                        : `Unggah Template ${docLabel} Baru`}
                                                </h3>
                                                <p className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                                    {editingTemplate
                                                        ? 'Perbarui nama, deskripsi, atau ganti berkas .docx.'
                                                        : 'Pilih file Microsoft Word berisi tag placeholder.'}
                                                </p>
                                            </div>
                                        </div>
                                        {editingTemplate && (
                                            <button
                                                type="button"
                                                onClick={() => clearFormFields(null)}
                                                className="shrink-0 rounded-lg px-2 py-1 text-[10.5px] font-bold text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                            >
                                                Batal Edit
                                            </button>
                                        )}
                                    </div>

                                    <div className="space-y-3.5">
                                        <div>
                                            <InputLabel htmlFor={inputNamaId} value="Nama Template" required className="mb-1.5" />
                                            <TextInput
                                                id={inputNamaId}
                                                type="text"
                                                placeholder={`Mis. ${docLabel} Format Dinas`}
                                                value={nama}
                                                onChange={(e) => setNama(e.target.value)}
                                                maxLength={120}
                                            />
                                        </div>

                                        <div>
                                            <InputLabel htmlFor={inputDeskripsiId} value="Deskripsi (Opsional)" className="mb-1.5" />
                                            <TextInput
                                                id={inputDeskripsiId}
                                                type="text"
                                                placeholder="Catatan singkat ukuran kertas / kegunaan"
                                                value={deskripsi}
                                                onChange={(e) => setDeskripsi(e.target.value)}
                                                maxLength={255}
                                            />
                                        </div>

                                        <div>
                                            <InputLabel
                                                htmlFor={inputFileId}
                                                value={
                                                    editingTemplate
                                                        ? 'Ganti File Word (.docx) — opsional'
                                                        : 'File Template Word (.docx)'
                                                }
                                                required={!editingTemplate}
                                                className="mb-1.5"
                                            />
                                            <input
                                                id={inputFileId}
                                                ref={fileInputRef}
                                                type="file"
                                                accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                                                className="block w-full cursor-pointer rounded-2xl border border-dashed border-slate-300 bg-white px-3 py-2.5 text-[11px] font-semibold text-slate-700 transition file:mr-3 file:rounded-xl file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-[10.5px] file:font-bold file:text-white hover:border-lime-400 dark:border-white/15 dark:bg-white/5 dark:text-slate-200 dark:file:bg-lime-400 dark:file:text-slate-950"
                                            />
                                            <p className="mt-1.5 text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                                                Maksimal 10 MB. Gunakan placeholder seperti{' '}
                                                <code className="rounded bg-slate-200/70 px-1 py-0.5 text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                    {'${kop_surat}'}
                                                </code>{' '}
                                                dan cek tab <strong>Katalog Variabel</strong>.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200/70 pt-3 dark:border-white/10">
                                        {editingTemplate && (
                                            <SecondaryButton type="button" onClick={() => clearFormFields(null)} disabled={isBusy}>
                                                Batal
                                            </SecondaryButton>
                                        )}
                                        <PrimaryButton type="submit" disabled={isBusy}>
                                            {submitting
                                                ? 'Memproses...'
                                                : editingTemplate
                                                  ? 'Simpan Perubahan'
                                                  : 'Unggah Template'}
                                        </PrimaryButton>
                                    </div>
                                </form>
                            )}

                            {/* Daftar Template Tersimpan */}
                            <div
                                className={cn(
                                    'space-y-3 rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 sm:p-5 dark:border-white/10 dark:bg-white/[0.03]',
                                    canManage && 'lg:col-span-7',
                                )}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">
                                        Template Tersimpan
                                    </h3>
                                    <StatusBadge tone="neutral" dot={false}>
                                        {templates.length} template
                                    </StatusBadge>
                                </div>

                                {templates.length === 0 ? (
                                    <div className="rounded-2xl border border-dashed border-slate-200 bg-white/70 px-4 py-10 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                        <p className="text-[12.5px] font-bold text-slate-700 dark:text-slate-200">
                                            Belum ada template kustom {docLabel}.
                                        </p>
                                        <p className="mt-1 text-[11px] text-slate-400 dark:text-slate-500">
                                            {canManage
                                                ? 'Unduh contoh .docx di kanan atas, sesuaikan di Microsoft Word, lalu unggah di formulir ini.'
                                                : 'Belum ada template kustom yang ditambahkan oleh pengelola dokumen.'}
                                        </p>
                                    </div>
                                ) : (
                                    <div
                                        className={cn(
                                            'grid grid-cols-1 gap-3',
                                            !canManage && 'md:grid-cols-2',
                                        )}
                                    >
                                        {templates.map((templateItem) => {
                                            const recognizedCount = templateItem.detected_variables?.recognized?.length ?? 0;
                                            const unrecognized = templateItem.detected_variables?.unrecognized ?? [];
                                            const unclosed = templateItem.detected_variables?.unclosed ?? [];
                                            const isBeingEdited = editingTemplate?.id === templateItem.id;

                                            return (
                                                <div
                                                    key={templateItem.id}
                                                    className={cn(
                                                        'rounded-2xl border bg-white p-4 shadow-sm transition dark:bg-[#15131F]/80',
                                                        isBeingEdited
                                                            ? 'border-amber-400 ring-2 ring-amber-200/70 dark:border-amber-400/60 dark:ring-amber-400/15'
                                                            : 'border-slate-200/80 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20',
                                                    )}
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <h4 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                                    {templateItem.nama}
                                                                </h4>
                                                                <StatusBadge tone="lime" dot={false}>
                                                                    {recognizedCount} tag valid
                                                                </StatusBadge>
                                                                {templateItem.has_item_table && (
                                                                    <StatusBadge tone="info" dot={false}>
                                                                        Tabel Dinamis
                                                                    </StatusBadge>
                                                                )}
                                                                {unrecognized.length > 0 && (
                                                                    <StatusBadge
                                                                        tone={supportsCustomFormInputs || supportsDefaultCustomValues ? 'info' : 'warning'}
                                                                        dot={false}
                                                                    >
                                                                        {supportsCustomFormInputs
                                                                            ? `${unrecognized.length} tag input form`
                                                                            : supportsDefaultCustomValues
                                                                              ? `${unrecognized.length} tag kustom`
                                                                              : `${unrecognized.length} tak dikenal`}
                                                                    </StatusBadge>
                                                                )}
                                                                {unclosed.length > 0 && (
                                                                    <StatusBadge tone="danger" dot={false}>
                                                                        {unclosed.length} belum ditutup
                                                                    </StatusBadge>
                                                                )}
                                                            </div>
                                                            {templateItem.deskripsi && (
                                                                <p className="mt-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                                    {templateItem.deskripsi}
                                                                </p>
                                                            )}
                                                            <p className="mt-1.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                                {templateItem.original_filename} · {formatBytes(templateItem.file_size)}
                                                                {templateItem.creator_name ? ` · oleh ${templateItem.creator_name}` : ''}
                                                            </p>
                                                            {unrecognized.length > 0 && (
                                                                <p
                                                                    className={cn(
                                                                        'mt-1.5 text-[10px] font-medium',
                                                                        supportsCustomFormInputs || supportsDefaultCustomValues
                                                                            ? 'text-sky-600 dark:text-sky-400'
                                                                            : 'text-amber-600 dark:text-amber-400',
                                                                    )}
                                                                >
                                                                    {supportsCustomFormInputs
                                                                        ? `Tag input form manual (diisi saat Tambah/Edit ${docLabel}): `
                                                                        : supportsDefaultCustomValues
                                                                          ? 'Tag kustom tambahan (dapat diisi nilai default di bawah): '
                                                                          : 'Tag tidak dikenali: '}
                                                                    {unrecognized.map((tagName) => `\${${tagName}}`).join(', ')}
                                                                </p>
                                                            )}
                                                            {unclosed.length > 0 && (
                                                                <p className="mt-1 text-[10px] font-medium text-rose-600 dark:text-rose-400">
                                                                    Tag lupa tutup kurung: {unclosed.map((tagName) => `\${${tagName}`).join(', ')}
                                                                </p>
                                                            )}
                                                        </div>

                                                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                                                            <a
                                                                href={route('api.spj-templates.download', {
                                                                    type: docType,
                                                                    template: templateItem.id,
                                                                })}
                                                                className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-2.5 py-1.5 text-[10.5px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/10"
                                                                title="Unduh file .docx sumber"
                                                            >
                                                                <Download className="h-3 w-3" />
                                                                <span>Sumber</span>
                                                            </a>
                                                            {canManage && supportsDefaultCustomValues && unrecognized.length > 0 && (
                                                                <button
                                                                    type="button"
                                                                    disabled={isBusy}
                                                                    onClick={() => openCustomValuesEditor(templateItem)}
                                                                    className={cn(
                                                                        'inline-flex items-center gap-1 rounded-xl border px-2.5 py-1.5 text-[10.5px] font-bold transition disabled:opacity-40',
                                                                        editingCustomValuesId === templateItem.id
                                                                            ? 'border-sky-400 bg-sky-50 text-sky-700 dark:border-sky-400/40 dark:bg-sky-500/15 dark:text-sky-300'
                                                                            : 'border-sky-200/80 bg-sky-50/70 text-sky-700 hover:bg-sky-100 dark:border-sky-400/20 dark:bg-sky-500/10 dark:text-sky-300',
                                                                    )}
                                                                >
                                                                    <span>Nilai Tag</span>
                                                                </button>
                                                            )}
                                                            {canManage && (
                                                                <>
                                                                    <button
                                                                        type="button"
                                                                        disabled={isBusy}
                                                                        onClick={() => startEdit(templateItem)}
                                                                        className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-2.5 py-1.5 text-[10.5px] font-bold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700 disabled:opacity-40 dark:border-white/10 dark:text-slate-200 dark:hover:bg-amber-500/10"
                                                                    >
                                                                        <Pencil className="h-3 w-3" />
                                                                        <span>Edit</span>
                                                                    </button>
                                                                    {confirmDeleteId === templateItem.id ? (
                                                                        <div className="flex items-center gap-1">
                                                                            <button
                                                                                type="button"
                                                                                disabled={deletingId === templateItem.id}
                                                                                onClick={() => handleDelete(templateItem.id)}
                                                                                className="rounded-xl bg-rose-600 px-2.5 py-1.5 text-[10.5px] font-extrabold text-white transition hover:bg-rose-700 disabled:opacity-50"
                                                                            >
                                                                                {deletingId === templateItem.id ? '...' : 'Ya, Hapus'}
                                                                            </button>
                                                                            <button
                                                                                type="button"
                                                                                disabled={deletingId === templateItem.id}
                                                                                onClick={() => setConfirmDeleteId(null)}
                                                                                className="rounded-xl border border-slate-200 px-2 py-1.5 text-[10.5px] font-bold text-slate-500 hover:bg-slate-50 disabled:opacity-40 dark:border-white/10"
                                                                            >
                                                                                Batal
                                                                            </button>
                                                                        </div>
                                                                    ) : (
                                                                        <button
                                                                            type="button"
                                                                            disabled={isBusy}
                                                                            onClick={() => setConfirmDeleteId(templateItem.id)}
                                                                            className="inline-flex items-center gap-1 rounded-xl border border-rose-200/80 bg-rose-50/70 px-2.5 py-1.5 text-[10.5px] font-bold text-rose-600 transition hover:bg-rose-100 disabled:opacity-40 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                                                                        >
                                                                            <Trash2 className="h-3 w-3" />
                                                                            <span>Hapus</span>
                                                                        </button>
                                                                    )}
                                                                </>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {supportsDefaultCustomValues && editingCustomValuesId === templateItem.id && unrecognized.length > 0 && (
                                                        <div className="mt-3 space-y-2.5 rounded-xl border border-sky-200/80 bg-sky-50/50 p-3 dark:border-sky-400/20 dark:bg-sky-500/5">
                                                            <div className="flex items-center justify-between gap-2">
                                                                <p className="text-[11px] font-extrabold text-sky-800 dark:text-sky-300">
                                                                    Nilai Default Tag Kustom (otomatis terisi saat cetak Rekapitulasi & Cetak SPJ)
                                                                </p>
                                                            </div>
                                                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                                {unrecognized.map((rawKey) => {
                                                                    const key = String(rawKey ?? '').replace(/^\$\{?|\}?$/g, '').trim();
                                                                    if (!key) return null;
                                                                    return (
                                                                        <div key={key}>
                                                                            <label className="mb-1 block text-[10px] font-bold text-slate-600 dark:text-slate-300">
                                                                                {formatSpjCustomVariableLabel(key)}{' '}
                                                                                <code className="rounded bg-white/80 px-1 py-0.5 text-[9.5px] text-sky-700 dark:bg-white/10 dark:text-sky-300">
                                                                                    {`\${${key}}`}
                                                                                </code>
                                                                            </label>
                                                                            <TextInput
                                                                                type="text"
                                                                                value={customValuesDraft[key] ?? ''}
                                                                                onChange={(e) =>
                                                                                    setCustomValuesDraft((prev) => ({
                                                                                        ...prev,
                                                                                        [key]: e.target.value,
                                                                                    }))
                                                                                }
                                                                                placeholder={`Isi nilai untuk \${${key}}`}
                                                                            />
                                                                        </div>
                                                                    );
                                                                })}
                                                            </div>
                                                            <div className="flex items-center justify-end gap-2 pt-1">
                                                                <SecondaryButton
                                                                    type="button"
                                                                    onClick={() => setEditingCustomValuesId(null)}
                                                                    disabled={savingCustomValuesId === templateItem.id}
                                                                >
                                                                    Tutup
                                                                </SecondaryButton>
                                                                <PrimaryButton
                                                                    type="button"
                                                                    onClick={() => handleSaveCustomValues(templateItem)}
                                                                    disabled={savingCustomValuesId === templateItem.id}
                                                                >
                                                                    {savingCustomValuesId === templateItem.id ? 'Menyimpan...' : 'Simpan Nilai Tag'}
                                                                </PrimaryButton>
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div
                            id={panelVariablesId}
                            role="tabpanel"
                            aria-labelledby={tabVariablesId}
                            className="space-y-4"
                        >
                            <div className="rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                                <InputLabel htmlFor={inputSearchId} value="Cari Tag Variabel" className="mb-1.5" />
                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <TextInput
                                        id={inputSearchId}
                                        type="text"
                                        className="pl-10"
                                        placeholder={`Cari variabel ${docLabel} (mis. kop_surat, item_, pihak_, tanggal...)`}
                                        value={varSearch}
                                        onChange={(e) => setVarSearch(e.target.value)}
                                    />
                                </div>
                                <p className="mt-1.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                    Klik kartu tag variabel mana saja untuk menyalin otomatis ke clipboard lalu tempel di Microsoft Word.
                                </p>
                            </div>

                            {filteredCatalog.length === 0 ? (
                                <div className="rounded-2xl border border-dashed border-slate-200 py-10 text-center dark:border-white/10">
                                    <p className="text-[12px] font-semibold text-slate-400">
                                        Tidak ada variabel yang cocok dengan kata kunci &ldquo;{varSearch}&rdquo;.
                                    </p>
                                </div>
                            ) : (
                                filteredCatalog.map((group) => {
                                    const badgeMeta = CATALOG_TYPE_BADGES[group.type] ?? CATALOG_TYPE_BADGES.text;
                                    return (
                                        <div
                                            key={group.group}
                                            className="rounded-[20px] border border-slate-200/80 bg-white p-4 sm:p-5 dark:border-white/10 dark:bg-white/[0.02]"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <h4 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                                    {group.group}
                                                </h4>
                                                <StatusBadge tone={badgeMeta.tone} dot={false}>
                                                    {badgeMeta.label}
                                                </StatusBadge>
                                            </div>
                                            <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                                {group.description}
                                            </p>

                                            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                                {group.items.map((item) => {
                                                    const isCopied = copiedTag === item.tag;
                                                    return (
                                                        <button
                                                            key={item.key}
                                                            type="button"
                                                            onClick={() => handleCopyTag(item.tag)}
                                                            className={cn(
                                                                'flex flex-col items-start rounded-xl border px-3 py-2.5 text-left transition',
                                                                isCopied
                                                                    ? 'border-mint/40 bg-pastel-mint/60 dark:border-mint/30 dark:bg-mint/10'
                                                                    : 'border-slate-100 bg-slate-50/75 hover:border-brand-300 hover:bg-brand-50/50 dark:border-white/5 dark:bg-white/[0.03] dark:hover:border-brand-400/30',
                                                            )}
                                                        >
                                                            <div className="flex w-full items-center justify-between gap-2">
                                                                <code className="truncate text-[11px] font-extrabold text-brand-700 dark:text-brand-300">
                                                                    {item.tag}
                                                                </code>
                                                                <span
                                                                    className={cn(
                                                                        'inline-flex shrink-0 items-center gap-1 text-[9.5px] font-extrabold',
                                                                        isCopied
                                                                            ? 'text-emerald-600 dark:text-emerald-400'
                                                                            : 'text-slate-400',
                                                                    )}
                                                                >
                                                                    {isCopied ? (
                                                                        <>
                                                                            <Check className="h-3 w-3" />
                                                                            <span>Disalin!</span>
                                                                        </>
                                                                    ) : (
                                                                        <>
                                                                            <Copy className="h-3 w-3" />
                                                                            <span>Salin</span>
                                                                        </>
                                                                    )}
                                                                </span>
                                                            </div>
                                                            <span className="mt-1 text-[10.5px] font-semibold text-slate-700 dark:text-slate-200">
                                                                {item.label}
                                                            </span>
                                                            <span className="mt-0.5 text-[9.5px] text-slate-400 dark:text-slate-500">
                                                                Contoh: {item.example}
                                                            </span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    )}
                </div>

                {/* Footer Neo-Bento */}
                <div className="relative flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5 dark:border-white/5 dark:bg-white/[0.02]">
                    <span className="hidden text-[11px] font-semibold text-slate-400 sm:inline dark:text-slate-500">
                        Format didukung: Microsoft Word (.docx) · Ukuran maksimal 10 MB
                    </span>
                    <SecondaryButton type="button" onClick={onClose} disabled={isBusy} className="ml-auto">
                        Tutup
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
