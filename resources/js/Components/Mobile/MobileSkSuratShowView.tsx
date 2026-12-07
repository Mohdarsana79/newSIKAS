import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import EmptyState from '@/Components/ui/EmptyState';
import PillTabs from '@/Components/ui/PillTabs';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { motion } from 'framer-motion';
import {
    ArrowLeft,
    BookOpen,
    Calendar,
    ChevronRight,
    Download,
    Edit2,
    FileCheck,
    FileDown,
    FileText,
    Hash,
    Plus,
    Search,
    Settings,
    Sparkles,
    Trash2,
    UploadCloud,
    X,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';
import FolderIconTile from '@/Pages/SkSurat/Partials/FolderIconTile';
import type { FolderTheme } from '@/Pages/SkSurat/Partials/folderColors';
import {
    getSkVariantBadge,
    type SkDokumen,
    type SkTemplate,
} from '@/Pages/SkSurat/Partials/types';
import useVariantRoute from '@/Hooks/useVariantRoute';

export interface MobileSkFolderDetail {
    id: number;
    nama_folder: string;
    deskripsi?: string | null;
    warna?: string;
    templates: SkTemplate[];
    dokumens: SkDokumen[];
}

interface MobileSkSuratShowViewProps {
    folder: MobileSkFolderDetail;
    folderTheme: FolderTheme;
    activeVariant?: string;
    canWrite: boolean;
    search: string;
    tipeFilter: string;
    onSearchChange: (val: string) => void;
    onTipeFilterChange: (tipe: string) => void;
    onFilter: (newSearch?: string, newTipe?: string) => void;
    onBackToIndex: () => void;
    onOpenManageTemplates: () => void;
    onOpenTagReference: () => void;
    onOpenUploadArsip: () => void;
    onOpenCreateDokumen: () => void;
    onEditDokumen: (doc: SkDokumen) => void;
    onDeleteDokumen: (doc: SkDokumen) => void;
    resolveNomorSurat: (doc: SkDokumen) => string | null;
    resolveTanggalSurat: (doc: SkDokumen) => string | null;
}

/**
 * Tampilan Mobile (< md) Halaman Detail Folder SK & Surat bergaya Neo-Bento Dark Emerald:
 * - Bar navigasi atas ringkas (Kembali + Tag + Master Template)
 * - Neo-Bento Dark Emerald Hero Card (Total dokumen, rasio PHPWord vs Arsip, chip template)
 * - Pencarian + Segmented PillTabs filter tipe dokumen (Semua | PHPWord | Arsip)
 * - Kartu Dokumen interaktif -> tap membuka MobileActionSheet (Unduh DOCX / Ekspor PDF / Unduh Arsip / Edit / Hapus)
 * - StickyMobileActionBar (Upload Arsip & Buat Surat Word)
 */
export default function MobileSkSuratShowView({
    folder,
    folderTheme,
    activeVariant = 'reguler',
    canWrite,
    search,
    tipeFilter,
    onSearchChange,
    onTipeFilterChange,
    onFilter,
    onBackToIndex,
    onOpenManageTemplates,
    onOpenTagReference,
    onOpenUploadArsip,
    onOpenCreateDokumen,
    onEditDokumen,
    onDeleteDokumen,
    resolveNomorSurat,
    resolveTanggalSurat,
}: MobileSkSuratShowViewProps) {
    const vRoute = useVariantRoute();
    const activeVariantBadge = getSkVariantBadge(activeVariant);
    const [selectedDoc, setSelectedDoc] = useState<SkDokumen | null>(null);

    const { generatedCount, uploadedCount, generatedPct } = useMemo(() => {
        const gen = folder.dokumens.filter((d) => d.tipe === 'generated').length;
        const upl = folder.dokumens.filter((d) => d.tipe !== 'generated').length;
        const total = folder.dokumens.length;
        return {
            generatedCount: gen,
            uploadedCount: upl,
            generatedPct: total > 0 ? Math.round((gen / total) * 100) : 0,
        };
    }, [folder.dokumens]);

    const openExternalUrl = (url: string) => {
        window.open(url, '_blank', 'noopener,noreferrer');
    };

    const sheetActions: MobileSheetAction[] = selectedDoc
        ? [
              ...(selectedDoc.tipe === 'generated'
                  ? [
                        {
                            id: 'download-docx',
                            label: 'Unduh Dokumen Word (.docx)',
                            icon: <Download className="h-4 w-4" />,
                            tone: 'primary' as const,
                            onClick: () => {
                                const id = selectedDoc.id;
                                setSelectedDoc(null);
                                openExternalUrl(vRoute('sk-surat.dokumen.download-docx', id));
                            },
                        },
                        {
                            id: 'export-pdf',
                            label: 'Ekspor & Buka PDF',
                            icon: <FileDown className="h-4 w-4" />,
                            tone: 'amber' as const,
                            onClick: () => {
                                const id = selectedDoc.id;
                                setSelectedDoc(null);
                                openExternalUrl(vRoute('sk-surat.dokumen.export-pdf', id));
                            },
                        },
                        ...(canWrite
                            ? [
                                  {
                                      id: 'edit-doc',
                                      label: 'Ubah Data Isian Surat',
                                      icon: <Edit2 className="h-4 w-4" />,
                                      tone: 'secondary' as const,
                                      onClick: () => {
                                          const doc = selectedDoc;
                                          setSelectedDoc(null);
                                          onEditDokumen(doc);
                                      },
                                  },
                              ]
                            : []),
                    ]
                  : [
                        {
                            id: 'download-archive',
                            label: 'Unduh Berkas Arsip Fisik',
                            icon: <Download className="h-4 w-4" />,
                            tone: 'primary' as const,
                            onClick: () => {
                                const id = selectedDoc.id;
                                setSelectedDoc(null);
                                openExternalUrl(vRoute('sk-surat.dokumen.download-archive', id));
                            },
                        },
                    ]),
              ...(canWrite
                  ? [
                        {
                            id: 'delete-doc',
                            label: 'Hapus Dokumen',
                            icon: <Trash2 className="h-4 w-4" />,
                            tone: 'danger' as const,
                            onClick: () => {
                                const doc = selectedDoc;
                                setSelectedDoc(null);
                                onDeleteDokumen(doc);
                            },
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <div className="space-y-4 pb-24 md:hidden">
            {/* Compact Top Context Strip */}
            <div className="flex items-center justify-between gap-2">
                <motion.button
                    type="button"
                    whileTap={TAP_BUTTON}
                    onClick={onBackToIndex}
                    className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3 py-1.5 text-[11.5px] font-extrabold text-slate-700 shadow-sm dark:border-white/10 dark:bg-[#191627] dark:text-slate-200"
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    <span>Semua Folder</span>
                </motion.button>

                <div className="flex items-center gap-1.5">
                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenTagReference}
                        className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-slate-200/90 bg-white px-2.5 py-1.5 text-[11px] font-extrabold text-slate-700 shadow-sm dark:border-white/10 dark:bg-[#191627] dark:text-slate-200"
                    >
                        <BookOpen className="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                        <span>Tag</span>
                    </motion.button>

                    {canWrite && (
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onOpenManageTemplates}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-[11px] font-extrabold text-emerald-800 shadow-sm dark:border-emerald-400/20 dark:bg-emerald-500/15 dark:text-emerald-300"
                        >
                            <Settings className="h-3.5 w-3.5" />
                            <span>Template ({folder.templates.length})</span>
                        </motion.button>
                    )}
                </div>
            </div>

            {/* Neo-Bento Dark Emerald Hero Card */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-5 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)]">
                <div className="pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full bg-lime-300/15 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-12 left-4 h-28 w-28 rounded-full bg-emerald-300/15 blur-2xl" />

                <div className="relative flex items-start gap-3">
                    <div className="rounded-2xl bg-white/95 p-0.5 shadow-sm">
                        <FolderIconTile theme={folderTheme} size="lg" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <div className="inline-flex items-center gap-1 rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-[0.14em] text-lime-200">
                            <Sparkles className="h-2.5 w-2.5" />
                            <span>Folder Arsip • {activeVariantBadge.shortLabel}</span>
                        </div>
                        <h1 className="mt-1 truncate text-[16px] font-extrabold tracking-tight text-white">
                            {folder.nama_folder}
                        </h1>
                        {folder.deskripsi && (
                            <p className="mt-0.5 line-clamp-2 text-[11px] font-medium text-emerald-100/80">
                                {folder.deskripsi}
                            </p>
                        )}
                    </div>
                </div>

                {/* Progress + Total Dokumen */}
                <div className="relative mt-4 flex items-end justify-between gap-3">
                    <div>
                        <p className="text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-100/75">
                            Total Dokumen Tampil
                        </p>
                        <p className="mt-0.5 font-mono text-2xl font-extrabold text-white text-sikas-num">
                            {folder.dokumens.length}{' '}
                            <span className="font-sans text-[12px] font-bold text-emerald-100/80">
                                berkas
                            </span>
                        </p>
                    </div>
                    <span className="rounded-full bg-black/25 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-lime-200">
                        {generatedPct}% PHPWord
                    </span>
                </div>
                <div className="relative mt-2 h-1.5 w-full overflow-hidden rounded-full bg-black/25">
                    <div
                        className="h-full rounded-full bg-gradient-to-r from-lime-300 to-emerald-300 transition-all duration-500"
                        style={{ width: `${generatedPct}%` }}
                    />
                </div>

                {/* 2 Micro-Tiles */}
                <div className="relative mt-4 grid grid-cols-2 gap-2.5">
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                            <FileText className="h-3.5 w-3.5 text-lime-300" />
                            <span>Surat Word</span>
                        </div>
                        <p className="mt-1 font-mono text-lg font-extrabold text-white text-sikas-num">
                            {generatedCount}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                            <FileCheck className="h-3.5 w-3.5 text-sky-200" />
                            <span>Arsip Scan</span>
                        </div>
                        <p className="mt-1 font-mono text-lg font-extrabold text-white text-sikas-num">
                            {uploadedCount}
                        </p>
                    </div>
                </div>
            </div>

            {/* Search & Filter */}
            <div className="space-y-2.5">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        onFilter();
                    }}
                    className="flex items-center gap-2"
                >
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => onSearchChange(e.target.value)}
                            placeholder="Cari perihal, nomor surat, atau keterangan..."
                            className="min-h-[44px] w-full rounded-2xl border border-slate-200/90 bg-white py-2.5 pl-10 pr-9 text-[12.5px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-4 focus:ring-emerald-200/50 dark:border-white/10 dark:bg-[#191627] dark:text-white dark:placeholder:text-slate-500"
                        />
                        {search && (
                            <button
                                type="button"
                                onClick={() => {
                                    onSearchChange('');
                                    onFilter('', tipeFilter);
                                }}
                                aria-label="Reset pencarian"
                                className="absolute right-2.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-white/10"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                    <motion.button
                        type="submit"
                        whileTap={TAP_BUTTON}
                        className="min-h-[44px] shrink-0 rounded-2xl bg-slate-900 px-4 text-[12px] font-extrabold text-white shadow-sm dark:bg-lime-400 dark:text-slate-950"
                    >
                        Cari
                    </motion.button>
                </form>

                <PillTabs
                    variant="segmented"
                    fullWidth
                    ariaLabel="Filter tipe dokumen SK & Surat"
                    value={tipeFilter || ''}
                    onChange={(val) => {
                        onTipeFilterChange(val);
                        onFilter(search, val);
                    }}
                    items={[
                        { key: '', label: 'Semua' },
                        { key: 'generated', label: 'Surat Word' },
                        { key: 'uploaded', label: 'Arsip Scan' },
                    ]}
                />
            </div>

            {/* Document List */}
            {folder.dokumens.length === 0 ? (
                <div className="rounded-[24px] border border-slate-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <EmptyState
                        icon={<FileText className="h-7 w-7" />}
                        title="Belum ada dokumen di folder ini"
                        description={
                            canWrite
                                ? 'Buat surat otomatis dari Master Template Word atau unggah hasil scan arsip fisik.'
                                : 'Belum ada dokumen atau arsip fisik yang disimpan dalam folder ini.'
                        }
                        action={
                            canWrite ? (
                                <div className="flex flex-col gap-2 w-full">
                                    <button
                                        type="button"
                                        onClick={onOpenCreateDokumen}
                                        className="inline-flex min-h-[42px] w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm"
                                    >
                                        <Plus className="h-4 w-4" />
                                        Buat Surat dari Word
                                    </button>
                                    <button
                                        type="button"
                                        onClick={onOpenUploadArsip}
                                        className="inline-flex min-h-[42px] w-full items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-[12px] font-extrabold text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <UploadCloud className="h-4 w-4 text-emerald-600" />
                                        Upload Arsip Fisik
                                    </button>
                                </div>
                            ) : undefined
                        }
                    />
                </div>
            ) : (
                <MobileCardList>
                    {folder.dokumens.map((doc) => {
                        const isGenerated = doc.tipe === 'generated';
                        const nomor = resolveNomorSurat(doc);
                        const tanggal = resolveTanggalSurat(doc);
                        const variantBadge = getSkVariantBadge(doc.sumber_data?.variant || activeVariant);

                        return (
                            <motion.button
                                key={doc.id}
                                type="button"
                                whileTap={TAP_CARD}
                                onClick={() => setSelectedDoc(doc)}
                                className={cn(
                                    'flex w-full items-center gap-3 rounded-[22px] border border-slate-200/85 bg-white p-3.5 text-left shadow-[0_6px_20px_-10px_rgba(15,23,42,0.12)] transition dark:border-white/10 dark:bg-[#191627]'
                                )}
                            >
                                <div
                                    className={cn(
                                        'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border',
                                        isGenerated
                                            ? 'border-brand-200/80 bg-brand-50 text-brand-600 dark:border-brand-400/20 dark:bg-brand-500/15 dark:text-brand-300'
                                            : 'border-emerald-200/80 bg-emerald-50 text-emerald-600 dark:border-emerald-400/20 dark:bg-emerald-500/15 dark:text-emerald-300'
                                    )}
                                >
                                    {isGenerated ? (
                                        <FileText className="h-5 w-5" />
                                    ) : (
                                        <FileCheck className="h-5 w-5" />
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span
                                            className={cn(
                                                'inline-flex items-center rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider',
                                                isGenerated
                                                    ? 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300'
                                                    : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                            )}
                                        >
                                            {isGenerated ? 'PHPWord' : 'Arsip Scan'}
                                        </span>
                                        <span
                                            className={cn(
                                                'inline-flex items-center rounded-md px-1.5 py-0.5 text-[9.5px] font-extrabold tracking-wide',
                                                variantBadge.mobileClass
                                            )}
                                        >
                                            {variantBadge.shortLabel}
                                        </span>
                                        {tanggal && (
                                            <span className="inline-flex items-center gap-1 font-mono text-[10px] font-bold text-slate-400 dark:text-slate-500">
                                                <Calendar className="h-3 w-3" />
                                                {tanggal}
                                            </span>
                                        )}
                                    </div>

                                    <h3 className="mt-1 line-clamp-2 text-[13px] font-extrabold leading-snug text-slate-900 dark:text-white">
                                        {doc.perihal}
                                    </h3>

                                    <div className="mt-1 flex flex-wrap items-center gap-2 text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">
                                        {nomor && (
                                            <span className="inline-flex items-center gap-1 truncate font-mono text-sikas-num text-slate-600 dark:text-slate-300">
                                                <Hash className="h-3 w-3 text-slate-400" />
                                                {nomor}
                                            </span>
                                        )}
                                        <span className="truncate">
                                            {isGenerated
                                                ? doc.template?.judul || 'Template Word'
                                                : doc.file_name_original || 'Berkas Arsip'}
                                        </span>
                                    </div>
                                </div>

                                <ChevronRight className="h-4 w-4 shrink-0 text-slate-400" />
                            </motion.button>
                        );
                    })}
                </MobileCardList>
            )}

            {/* Document Action Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(selectedDoc)}
                onClose={() => setSelectedDoc(null)}
                title={selectedDoc?.perihal || 'Detail Dokumen'}
                subtitle={
                    selectedDoc
                        ? `${selectedDoc.tipe === 'generated' ? 'Surat Dinamis PHPWord' : 'Arsip Fisik / Scan Dokumen'} • ${getSkVariantBadge(selectedDoc.sumber_data?.variant || activeVariant).label}`
                        : undefined
                }
                icon={
                    selectedDoc ? (
                        <div
                            className={cn(
                                'flex h-10 w-10 items-center justify-center rounded-xl',
                                selectedDoc.tipe === 'generated'
                                    ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300'
                                    : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300'
                            )}
                        >
                            {selectedDoc.tipe === 'generated' ? (
                                <FileText className="h-5 w-5" />
                            ) : (
                                <FileCheck className="h-5 w-5" />
                            )}
                        </div>
                    ) : undefined
                }
                details={
                    selectedDoc
                        ? [
                              {
                                  label: 'Nomor Surat',
                                  value: resolveNomorSurat(selectedDoc) || '-',
                              },
                              {
                                  label: 'Tanggal Surat',
                                  value: resolveTanggalSurat(selectedDoc) || '-',
                              },
                              {
                                  label:
                                      selectedDoc.tipe === 'generated'
                                          ? 'Master Template'
                                          : 'Nama Berkas',
                                  value:
                                      selectedDoc.tipe === 'generated'
                                          ? selectedDoc.template?.judul || '-'
                                          : selectedDoc.file_name_original || '-',
                                  fullWidth: true,
                              },
                              ...(selectedDoc.keterangan
                                  ? [
                                        {
                                            label: 'Keterangan',
                                            value: selectedDoc.keterangan,
                                            fullWidth: true,
                                        },
                                    ]
                                  : []),
                              ...(selectedDoc.user?.name
                                  ? [
                                        {
                                            label: 'Dibuat Oleh',
                                            value: selectedDoc.user.name,
                                            fullWidth: true,
                                        },
                                    ]
                                  : []),
                          ]
                        : undefined
                }
                actions={sheetActions}
            />

            {/* Sticky Mobile Action Bar */}
            <StickyMobileActionBar>
                {canWrite ? (
                    <>
                        <button
                            type="button"
                            onClick={onOpenUploadArsip}
                            className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-[12px] font-extrabold text-slate-700 shadow-sm transition active:scale-[0.98] dark:border-white/10 dark:bg-white/10 dark:text-slate-200"
                        >
                            <UploadCloud className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                            <span>Upload Arsip</span>
                        </button>
                        <button
                            type="button"
                            onClick={onOpenCreateDokumen}
                            className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#064e3b] to-[#047857] px-3 py-2.5 text-[12px] font-extrabold text-white shadow-md transition active:scale-[0.98]"
                        >
                            <Plus className="h-4 w-4 text-lime-300" />
                            <span>Buat Surat Word</span>
                        </button>
                    </>
                ) : (
                    <button
                        type="button"
                        onClick={onOpenTagReference}
                        className="inline-flex min-h-[44px] w-full items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-[12px] font-extrabold text-slate-700 shadow-sm transition active:scale-[0.98] dark:border-white/10 dark:bg-white/10 dark:text-slate-200"
                    >
                        <BookOpen className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                        <span>Referensi Tag SIKAS</span>
                    </button>
                )}
            </StickyMobileActionBar>
        </div>
    );
}
