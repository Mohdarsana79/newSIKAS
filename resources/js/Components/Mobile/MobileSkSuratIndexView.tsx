import MobileActionSheet, { MobileSheetAction } from '@/Components/Mobile/MobileActionSheet';
import { MobileCardList } from '@/Components/Mobile/MobileCardList';
import StickyMobileActionBar from '@/Components/Mobile/StickyMobileActionBar';
import EmptyState from '@/Components/ui/EmptyState';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    BookOpen,
    ChevronRight,
    Edit2,
    FileText,
    Folder,
    FolderOpen,
    FolderPlus,
    MoreVertical,
    Plus,
    Search,
    Sparkles,
    Trash2,
    UploadCloud,
    X,
} from 'lucide-react';
import React, { useState } from 'react';
import FolderIconTile from '@/Pages/SkSurat/Partials/FolderIconTile';
import type { FolderTheme } from '@/Pages/SkSurat/Partials/folderColors';

export interface MobileSkFolderItem {
    id: number;
    nama_folder: string;
    deskripsi?: string | null;
    warna?: string;
    dokumens_count: number;
    templates_count: number;
    updated_at: string;
    user?: { id: number; name: string };
}

interface MobileSkSuratIndexViewProps {
    variantKey?: string;
    folders: {
        data: MobileSkFolderItem[];
        links: any[];
        total: number;
    };
    totalFolders: number;
    totalDokumens: number;
    totalGenerated: number;
    totalUploaded: number;
    search: string;
    onSearchChange: (val: string) => void;
    onSearchSubmit: (e: React.FormEvent) => void;
    onClearSearch: () => void;
    isKepalaSekolah: boolean;
    onOpenCreateFolder: () => void;
    onOpenEditFolder: (folder: MobileSkFolderItem) => void;
    onRequestDeleteFolder: (folder: MobileSkFolderItem) => void;
    onOpenTagReference: () => void;
    onOpenFolder: (folder: MobileSkFolderItem) => void;
    resolveFolderTheme: (warna?: string | null) => FolderTheme;
}

const VARIANT_ITEMS = [
    { key: 'reguler', shortLabel: 'Reguler', fullLabel: 'BOSP Reguler', routeName: 'sk-surat.index' },
    { key: 'kinerja', shortLabel: 'Kinerja', fullLabel: 'BOSP Kinerja', routeName: 'kinerja-sk-surat.index' },
    { key: 'silpa', shortLabel: 'SiLPA Reg', fullLabel: 'SiLPA BOSP Reguler', routeName: 'silpa-sk-surat.index' },
    { key: 'kinerja_silpa', shortLabel: 'SiLPA Kin', fullLabel: 'SiLPA BOSP Kinerja', routeName: 'kinerja-silpa-sk-surat.index' },
    { key: 'bosda', shortLabel: 'BOSDA', fullLabel: 'BOS Daerah', routeName: 'bosda-sk-surat.index' },
];

/**
 * Tampilan Mobile (< md) Halaman Index SK & Dokumen Surat bergaya Neo-Bento Dark Emerald:
 * - Strip switcher 5 varian sumber dana 1-baris
 * - Hero Dark Emerald dengan ringkasan folder, total dokumen, rasio PHPWord vs Arsip Scan
 * - Pencarian folder cepat dengan tombol reset
 * - Daftar kartu folder berwarna interaktif + MobileActionSheet untuk kelola folder
 * - StickyMobileActionBar untuk akses cepat Referensi Tag SIKAS & Buat Folder
 */
export default function MobileSkSuratIndexView({
    variantKey = 'reguler',
    folders,
    totalFolders,
    totalDokumens,
    totalGenerated,
    totalUploaded,
    search,
    onSearchChange,
    onSearchSubmit,
    onClearSearch,
    isKepalaSekolah,
    onOpenCreateFolder,
    onOpenEditFolder,
    onRequestDeleteFolder,
    onOpenTagReference,
    onOpenFolder,
    resolveFolderTheme,
}: MobileSkSuratIndexViewProps) {
    const [sheetFolder, setSheetFolder] = useState<MobileSkFolderItem | null>(null);
    const activeVariant = VARIANT_ITEMS.find((v) => v.key === variantKey) ?? VARIANT_ITEMS[0];

    const totalTypedDocs = totalGenerated + totalUploaded;
    const generatedPct =
        totalTypedDocs > 0 ? Math.round((totalGenerated / totalTypedDocs) * 100) : 0;

    const sheetActions: MobileSheetAction[] = sheetFolder
        ? [
              {
                  id: 'open',
                  label: 'Buka Folder & Dokumen',
                  icon: <FolderOpen className="h-4 w-4" />,
                  tone: 'primary',
                  onClick: () => {
                      const target = sheetFolder;
                      setSheetFolder(null);
                      onOpenFolder(target);
                  },
              },
              ...(!isKepalaSekolah
                  ? [
                        {
                            id: 'edit',
                            label: 'Ubah Info & Warna Folder',
                            icon: <Edit2 className="h-4 w-4" />,
                            tone: 'secondary' as const,
                            onClick: () => {
                                const target = sheetFolder;
                                setSheetFolder(null);
                                onOpenEditFolder(target);
                            },
                        },
                        {
                            id: 'delete',
                            label: 'Hapus Folder',
                            icon: <Trash2 className="h-4 w-4" />,
                            tone: 'danger' as const,
                            onClick: () => {
                                const target = sheetFolder;
                                setSheetFolder(null);
                                onRequestDeleteFolder(target);
                            },
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <div className="space-y-4 pb-24 md:hidden">
            {/* Strip Varian Sumber Dana 1-Baris */}
            <div className="no-scrollbar -mx-3.5 flex items-center gap-1.5 overflow-x-auto px-3.5 py-0.5">
                {VARIANT_ITEMS.map((v) => {
                    const active = v.key === variantKey;
                    return (
                        <motion.button
                            key={v.key}
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => !active && router.visit(route(v.routeName))}
                            className={cn(
                                'shrink-0 rounded-full px-3.5 py-2 text-[11.5px] font-extrabold transition',
                                active
                                    ? 'bg-emerald-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                    : 'border border-slate-200/80 bg-white text-slate-600 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-300',
                            )}
                        >
                            {v.shortLabel}
                        </motion.button>
                    );
                })}
            </div>

            {/* Neo-Bento Dark Emerald Hero Card */}
            <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-5 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)]">
                <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                <div className="relative flex items-start justify-between gap-3">
                    <div>
                        <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm">
                            <Sparkles className="h-3 w-3" />
                            <span>SK &amp; Surat • {activeVariant.shortLabel}</span>
                        </div>
                        <div className="mt-2.5 flex items-baseline gap-2">
                            <span className="font-mono text-3xl font-extrabold tracking-tight text-sikas-num">
                                {totalDokumens}
                            </span>
                            <span className="text-[12px] font-bold text-emerald-100/90">
                                Dokumen Tersimpan
                            </span>
                        </div>
                        <p className="mt-0.5 text-[11px] font-medium text-emerald-100/80">
                            Tersusun di <span className="font-bold text-white">{totalFolders}</span>{' '}
                            folder arsip &amp; template Word
                        </p>
                    </div>

                    <motion.button
                        type="button"
                        whileTap={TAP_BUTTON}
                        onClick={onOpenTagReference}
                        className="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[11px] font-extrabold text-white backdrop-blur-md transition hover:bg-white/25"
                    >
                        <BookOpen className="h-3.5 w-3.5 text-lime-300" />
                        <span>Tag SIKAS</span>
                    </motion.button>
                </div>

                {/* Progress Bar Rasio Dokumen */}
                <div className="relative mt-4">
                    <div className="mb-1.5 flex items-center justify-between text-[10px] font-bold text-emerald-100/85">
                        <span>Komposisi Surat Dinamis vs Arsip Scan</span>
                        <span className="font-mono text-lime-200">{generatedPct}% Word</span>
                    </div>
                    <div className="h-2 w-full overflow-hidden rounded-full bg-black/25">
                        <div
                            className="h-full rounded-full bg-gradient-to-r from-lime-300 to-emerald-300 transition-all duration-500"
                            style={{ width: `${generatedPct}%` }}
                        />
                    </div>
                </div>

                {/* 2 Glass Micro-Tiles */}
                <div className="relative mt-4 grid grid-cols-2 gap-2.5">
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                            <FileText className="h-3.5 w-3.5 text-lime-300" />
                            <span>Surat PHPWord</span>
                        </div>
                        <p className="mt-1 font-mono text-lg font-extrabold text-white text-sikas-num">
                            {totalGenerated}
                        </p>
                    </div>
                    <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                        <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                            <UploadCloud className="h-3.5 w-3.5 text-sky-200" />
                            <span>Arsip Scan</span>
                        </div>
                        <p className="mt-1 font-mono text-lg font-extrabold text-white text-sikas-num">
                            {totalUploaded}
                        </p>
                    </div>
                </div>
            </div>

            {/* Search Bento Bar */}
            <form onSubmit={onSearchSubmit} className="flex items-center gap-2">
                <div className="relative flex-1">
                    <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => onSearchChange(e.target.value)}
                        placeholder="Cari nama folder atau deskripsi..."
                        className="min-h-[44px] w-full rounded-2xl border border-slate-200/90 bg-white py-2.5 pl-10 pr-9 text-[12.5px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-4 focus:ring-emerald-200/50 dark:border-white/10 dark:bg-[#191627] dark:text-white dark:placeholder:text-slate-500"
                    />
                    {search && (
                        <button
                            type="button"
                            onClick={onClearSearch}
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
                    className="min-h-[44px] shrink-0 rounded-2xl bg-slate-900 px-4 text-[12px] font-extrabold text-white shadow-sm transition hover:bg-slate-800 dark:bg-lime-400 dark:text-slate-950"
                >
                    Cari
                </motion.button>
            </form>

            {/* Section Header */}
            <div className="flex items-center justify-between px-1">
                <div>
                    <h2 className="text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Daftar Folder SK &amp; Surat
                    </h2>
                    <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                        Ketuk folder untuk membuka dokumen &amp; template
                    </p>
                </div>
                <span className="rounded-full bg-emerald-50 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                    {folders.data.length} Folder
                </span>
            </div>

            {/* Folder List */}
            {folders.data.length === 0 ? (
                <div className="rounded-[24px] border border-slate-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#191627]">
                    <EmptyState
                        icon={<Folder className="h-7 w-7" />}
                        title="Belum ada folder SK atau Surat"
                        description={
                            isKepalaSekolah
                                ? 'Belum ada folder dokumen yang dibuat oleh Bendahara atau Operator.'
                                : 'Buat folder pertama untuk mengorganisir template Word & arsip surat sekolah.'
                        }
                        action={
                            !isKepalaSekolah ? (
                                <button
                                    type="button"
                                    onClick={onOpenCreateFolder}
                                    className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2 text-[12px] font-extrabold text-white shadow-sm transition hover:bg-emerald-800"
                                >
                                    <Plus className="h-4 w-4" />
                                    Buat Folder Baru
                                </button>
                            ) : undefined
                        }
                    />
                </div>
            ) : (
                <MobileCardList>
                    {folders.data.map((folder) => {
                        const theme = resolveFolderTheme(folder.warna);

                        return (
                            <motion.div
                                key={folder.id}
                                whileTap={TAP_CARD}
                                style={theme.cardStyle}
                                className={cn(
                                    'relative flex items-center gap-3 rounded-[22px] border bg-white p-3.5 shadow-[0_6px_20px_-10px_rgba(15,23,42,0.12)] transition dark:bg-[#191627]',
                                    theme.border
                                )}
                            >
                                <button
                                    type="button"
                                    onClick={() => onOpenFolder(folder)}
                                    className="flex min-w-0 flex-1 items-center gap-3 text-left"
                                >
                                    <FolderIconTile theme={theme} size="lg" />

                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            <h3 className="truncate text-[13.5px] font-extrabold text-slate-900 dark:text-white">
                                                {folder.nama_folder}
                                            </h3>
                                        </div>
                                        <p className="mt-0.5 line-clamp-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            {folder.deskripsi || 'Tidak ada deskripsi folder.'}
                                        </p>
                                        <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                            <span className="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                <FileText className="h-3 w-3 text-emerald-600 dark:text-emerald-400" />
                                                <span className="font-mono text-sikas-num">
                                                    {folder.dokumens_count}
                                                </span>{' '}
                                                Dokumen
                                            </span>
                                            <span className="inline-flex items-center gap-1 rounded-lg bg-brand-50 px-2 py-0.5 text-[10px] font-extrabold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                                <span className="font-mono text-sikas-num">
                                                    {folder.templates_count}
                                                </span>{' '}
                                                Template
                                            </span>
                                        </div>
                                    </div>

                                    <ChevronRight className="h-4 w-4 shrink-0 text-slate-400" />
                                </button>

                                {!isKepalaSekolah && (
                                    <button
                                        type="button"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            setSheetFolder(folder);
                                        }}
                                        aria-label={`Opsi folder ${folder.nama_folder}`}
                                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-100 bg-slate-50/80 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-slate-400"
                                    >
                                        <MoreVertical className="h-4 w-4" />
                                    </button>
                                )}
                            </motion.div>
                        );
                    })}
                </MobileCardList>
            )}

            {/* Pagination (Bila > 1 halaman) */}
            {folders.links && folders.links.length > 3 && (
                <div className="flex flex-wrap items-center justify-center gap-1.5 pt-1">
                    {folders.links.map((link: any, i: number) => (
                        <Link
                            key={i}
                            href={link.url || '#'}
                            preserveScroll
                            className={cn(
                                'inline-flex min-h-[36px] min-w-[36px] items-center justify-center rounded-xl px-3 text-[11px] font-bold transition',
                                link.active
                                    ? 'bg-emerald-700 text-white shadow-sm'
                                    : link.url
                                      ? 'border border-slate-200 bg-white text-slate-600 dark:border-white/10 dark:bg-[#191627] dark:text-slate-300'
                                      : 'cursor-not-allowed text-slate-300 dark:text-slate-600'
                            )}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ))}
                </div>
            )}

            {/* Folder Action Bottom Sheet */}
            <MobileActionSheet
                open={Boolean(sheetFolder)}
                onClose={() => setSheetFolder(null)}
                title={sheetFolder?.nama_folder || 'Detail Folder'}
                subtitle={sheetFolder?.deskripsi || 'Kelola folder SK & Dokumen Surat'}
                icon={
                    sheetFolder ? (
                        <FolderIconTile
                            theme={resolveFolderTheme(sheetFolder.warna)}
                            size="sm"
                        />
                    ) : undefined
                }
                details={
                    sheetFolder
                        ? [
                              {
                                  label: 'Jumlah Dokumen',
                                  value: `${sheetFolder.dokumens_count} dokumen`,
                              },
                              {
                                  label: 'Master Template',
                                  value: `${sheetFolder.templates_count} template`,
                              },
                              ...(sheetFolder.user?.name
                                  ? [
                                        {
                                            label: 'Dibuat Oleh',
                                            value: sheetFolder.user.name,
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
                <button
                    type="button"
                    onClick={onOpenTagReference}
                    className={cn(
                        'inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-[12px] font-extrabold text-slate-700 shadow-sm transition active:scale-[0.98] dark:border-white/10 dark:bg-white/10 dark:text-slate-200',
                        isKepalaSekolah ? 'w-full' : 'flex-1'
                    )}
                >
                    <BookOpen className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                    <span>Referensi Tag</span>
                </button>

                {!isKepalaSekolah && (
                    <button
                        type="button"
                        onClick={onOpenCreateFolder}
                        className="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#064e3b] to-[#047857] px-3.5 py-2.5 text-[12px] font-extrabold text-white shadow-md transition active:scale-[0.98]"
                    >
                        <FolderPlus className="h-4 w-4 text-lime-300" />
                        <span>Buat Folder</span>
                    </button>
                )}
            </StickyMobileActionBar>
        </div>
    );
}
