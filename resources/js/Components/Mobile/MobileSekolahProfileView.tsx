import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import PillTabs from '@/Components/ui/PillTabs';
import StatusBadge from '@/Components/ui/StatusBadge';
import { TAP_BUTTON, TAP_CARD } from '@/lib/mobileMotion';
import { motion } from 'framer-motion';
import {
    Building2,
    Edit2,
    Eye,
    Image as ImageIcon,
    MapPin,
    Plus,
    Sparkles,
    Trash2,
    UploadCloud,
} from 'lucide-react';
import React from 'react';

export interface MobileSekolahData {
    id: number;
    nama_sekolah: string;
    npsn: string;
    status_sekolah: string;
    jenjang_sekolah: string;
    kelurahan_desa: string;
    kecamatan: string;
    kabupaten_kota: string;
    provinsi: string;
    alamat: string;
    kop_surat?: string;
}

interface MobileSekolahProfileViewProps {
    sekolah?: MobileSekolahData;
    activeTab: 'profil' | 'kop';
    onChangeTab: (tab: 'profil' | 'kop') => void;
    kopImageError: boolean;
    onKopImageError: () => void;
    onOpenEditModal: () => void;
    onOpenPreviewKop: () => void;
    onOpenUploadKop: () => void;
    onDeleteKop: () => void;
}

/**
 * Tampilan Mobile (< md) halaman Profil Sekolah bergaya Neo-Bento Dark Emerald:
 * - Segmented switcher 2 tab: Profil Sekolah | Editor Kop Surat
 * - Hero Dark Emerald dengan NPSN, Nama Sekolah, dan 2 micro-tiles Status & Jenjang
 * - 2 Neo-Bento Quick Action Tiles inline (Update/Input Data & Desain Kop Surat)
 * - Kartu Wilayah & Alamat Lengkap + Pratinjau Kop Surat interaktif
 */
export default function MobileSekolahProfileView({
    sekolah,
    activeTab,
    onChangeTab,
    kopImageError,
    onKopImageError,
    onOpenEditModal,
    onOpenPreviewKop,
    onOpenUploadKop,
    onDeleteKop,
}: MobileSekolahProfileViewProps) {
    return (
        <div className="space-y-3.5 pb-2 md:hidden">
            {/* Segmented Tab Switcher */}
            <PillTabs
                ariaLabel="Tab profil sekolah"
                variant="segmented"
                fullWidth
                value={activeTab}
                onChange={(val) => onChangeTab(val as 'profil' | 'kop')}
                items={[
                    {
                        key: 'profil',
                        label: (
                            <span className="inline-flex items-center gap-1.5">
                                <Building2 className="h-3.5 w-3.5" />
                                <span>Profil Sekolah</span>
                            </span>
                        ),
                    },
                    {
                        key: 'kop',
                        label: (
                            <span className="inline-flex items-center gap-1.5">
                                <Sparkles className="h-3.5 w-3.5 text-amber-500" />
                                <span>Kop Surat</span>
                            </span>
                        ),
                    },
                ]}
            />

            {activeTab === 'profil' && (
                <div className="space-y-3.5">
                    {/* Neo-Bento Dark Emerald Hero Card */}
                    <div className="relative overflow-hidden rounded-[26px] bg-gradient-to-br from-[#064e3b] via-[#047857] to-[#0f766e] p-4 text-white shadow-[0_18px_40px_-14px_rgba(6,78,59,0.48)] sm:p-5">
                        <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-lime-300/15 blur-2xl" />
                        <div className="pointer-events-none absolute -bottom-14 left-6 h-32 w-32 rounded-full bg-emerald-300/15 blur-2xl" />

                        <div className="relative flex items-start justify-between gap-2.5">
                            <div className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm">
                                <Building2 className="h-3 w-3" />
                                <span>Identitas Sekolah</span>
                            </div>

                            <span className="inline-flex shrink-0 items-center rounded-full border border-white/20 bg-black/20 px-2.5 py-1 font-mono text-[10.5px] font-extrabold text-lime-200 text-sikas-num">
                                NPSN {sekolah?.npsn || '-'}
                            </span>
                        </div>

                        <div className="relative mt-3">
                            <h1 className="text-[17px] font-extrabold leading-snug tracking-tight text-white">
                                {sekolah?.nama_sekolah || 'Data Sekolah Belum Lengkap'}
                            </h1>
                            <p className="mt-1 flex items-center gap-1 text-[11px] font-medium text-emerald-100/80">
                                <MapPin className="h-3.5 w-3.5 shrink-0 text-lime-300" />
                                <span className="truncate">
                                    {sekolah
                                        ? `${sekolah.kecamatan}, ${sekolah.kabupaten_kota}, ${sekolah.provinsi}`
                                        : 'Lengkapi identitas satuan pendidikan Anda.'}
                                </span>
                            </p>
                        </div>

                        {/* 2 Glass Micro-Tiles */}
                        <div className="relative mt-3.5 grid grid-cols-2 gap-2.5">
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                                    Status Sekolah
                                </p>
                                <p className="mt-1 truncate text-[14px] font-extrabold text-white">
                                    {sekolah?.status_sekolah || '-'}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-sm">
                                <p className="text-[10px] font-bold uppercase tracking-[0.12em] text-emerald-100/80">
                                    Jenjang
                                </p>
                                <p className="mt-1 truncate text-[14px] font-extrabold text-white">
                                    {sekolah?.jenjang_sekolah || '-'}
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* 2 Neo-Bento Quick Action Tiles Inline */}
                    <div className="grid grid-cols-2 gap-2.5">
                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={onOpenEditModal}
                            className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-emerald-500/20 bg-gradient-to-br from-emerald-50 to-lime-50/80 p-3 text-left shadow-[0_6px_18px_-10px_rgba(6,78,59,0.18)] transition dark:border-emerald-400/25 dark:from-emerald-500/15 dark:to-lime-500/10"
                        >
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#064e3b] text-lime-300 shadow-sm dark:bg-lime-400 dark:text-slate-950">
                                {sekolah ? <Edit2 className="h-4 w-4" /> : <Plus className="h-4 w-4" />}
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[12px] font-extrabold text-emerald-950 dark:text-white">
                                    {sekolah ? 'Update Data' : 'Input Data'}
                                </p>
                                <p className="truncate text-[10px] font-semibold text-emerald-700/85 dark:text-emerald-300/80">
                                    Profil sekolah
                                </p>
                            </div>
                        </motion.button>

                        <motion.button
                            type="button"
                            whileTap={TAP_BUTTON}
                            onClick={() => onChangeTab('kop')}
                            className="flex min-w-0 items-center gap-2.5 rounded-2xl border border-slate-200/85 bg-white p-3 text-left shadow-[0_6px_18px_-10px_rgba(15,23,42,0.14)] transition dark:border-white/10 dark:bg-[#191627]"
                        >
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pastel-lavender text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                <Sparkles className="h-4 w-4" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    Editor Kop
                                </p>
                                <p className="truncate text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                    Tiptap Studio
                                </p>
                            </div>
                        </motion.button>
                    </div>

                    {/* Bento Card: Situasi Wilayah & Alamat */}
                    <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <IconTile tone="violet" size="sm">
                                    <MapPin className="h-4 w-4" />
                                </IconTile>
                                <div>
                                    <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Lokasi &amp; Alamat Sekolah
                                    </h2>
                                    <p className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                        Data wilayah administratif resmi
                                    </p>
                                </div>
                            </div>
                            {sekolah?.status_sekolah && (
                                <StatusBadge tone={sekolah.status_sekolah === 'Negeri' ? 'success' : 'warning'}>
                                    {sekolah.status_sekolah}
                                </StatusBadge>
                            )}
                        </div>

                        {sekolah ? (
                            <div className="grid grid-cols-2 gap-2.5">
                                <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Provinsi
                                    </span>
                                    <span className="mt-0.5 block truncate text-[12px] font-extrabold text-slate-800 dark:text-slate-100">
                                        {sekolah.provinsi}
                                    </span>
                                </div>
                                <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Kabupaten / Kota
                                    </span>
                                    <span className="mt-0.5 block truncate text-[12px] font-extrabold text-slate-800 dark:text-slate-100">
                                        {sekolah.kabupaten_kota}
                                    </span>
                                </div>
                                <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Kecamatan
                                    </span>
                                    <span className="mt-0.5 block truncate text-[12px] font-extrabold text-slate-800 dark:text-slate-100">
                                        {sekolah.kecamatan}
                                    </span>
                                </div>
                                <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Kelurahan / Desa
                                    </span>
                                    <span className="mt-0.5 block truncate text-[12px] font-extrabold text-slate-800 dark:text-slate-100">
                                        {sekolah.kelurahan_desa}
                                    </span>
                                </div>
                                <div className="col-span-2 rounded-xl border border-slate-100 bg-slate-50/80 p-3 dark:border-white/5 dark:bg-white/[0.03]">
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Alamat Lengkap
                                    </span>
                                    <span className="mt-1 block text-[12px] font-semibold leading-relaxed text-slate-800 dark:text-slate-200">
                                        {sekolah.alamat}
                                    </span>
                                </div>
                            </div>
                        ) : (
                            <EmptyState
                                className="border-0 bg-transparent py-6 dark:bg-transparent"
                                icon={<Building2 className="h-6 w-6" />}
                                title="Data Sekolah Belum Lengkap"
                                description="Lengkapi identitas sekolah sebelum menyusun kop surat resmi."
                                action={
                                    <PrimaryButton onClick={onOpenEditModal} className="min-h-[42px]">
                                        Input Data Sekarang
                                    </PrimaryButton>
                                }
                            />
                        )}
                    </div>

                    {/* Bento Card: Kop Sekolah Aktif */}
                    <div className="rounded-[24px] border border-slate-200/85 bg-white p-4 shadow-[0_8px_24px_-12px_rgba(15,23,42,0.12)] dark:border-white/10 dark:bg-[#191627]">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <IconTile tone="rose" size="sm">
                                    <ImageIcon className="h-4 w-4" />
                                </IconTile>
                                <div>
                                    <h2 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                        Kop Surat Resmi
                                    </h2>
                                    <p className="text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                        Pratinjau untuk dokumen PDF &amp; SPJ
                                    </p>
                                </div>
                            </div>
                            <StatusBadge tone={sekolah?.kop_surat && !kopImageError ? 'success' : 'neutral'} dot={false}>
                                {sekolah?.kop_surat && !kopImageError ? 'Aktif' : 'Belum Ada'}
                            </StatusBadge>
                        </div>

                        {sekolah?.kop_surat && !kopImageError ? (
                            <div className="space-y-3">
                                <motion.button
                                    type="button"
                                    whileTap={TAP_CARD}
                                    onClick={onOpenPreviewKop}
                                    className="group relative block w-full overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 p-2 text-left dark:border-white/10 dark:bg-white/[0.02]"
                                >
                                    <img
                                        src={`/storage/${sekolah.kop_surat.replace('public/', '')}`}
                                        alt="Kop Surat"
                                        className="h-auto w-full rounded-xl bg-white shadow-sm"
                                        onError={onKopImageError}
                                    />
                                    <div className="mt-2 flex items-center justify-center gap-1.5 text-[11px] font-extrabold text-emerald-700 dark:text-lime-300">
                                        <Eye className="h-3.5 w-3.5" />
                                        <span>Ketuk untuk Perbesar Pratinjau</span>
                                    </div>
                                </motion.button>

                                <div className="grid grid-cols-2 gap-2">
                                    <PrimaryButton
                                        type="button"
                                        onClick={() => onChangeTab('kop')}
                                        className="min-h-[42px] justify-center text-[11.5px]"
                                    >
                                        <Sparkles className="h-3.5 w-3.5" />
                                        <span>Edit Kop</span>
                                    </PrimaryButton>
                                    <button
                                        type="button"
                                        onClick={onOpenUploadKop}
                                        className="inline-flex min-h-[42px] items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3 text-[11.5px] font-extrabold text-slate-700 shadow-sm transition dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <UploadCloud className="h-3.5 w-3.5 text-emerald-600" />
                                        <span>Upload File</span>
                                    </button>
                                </div>
                                <DangerButton
                                    type="button"
                                    onClick={onDeleteKop}
                                    className="min-h-[42px] w-full justify-center text-[11.5px]"
                                >
                                    <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                    Hapus Kop Surat
                                </DangerButton>
                            </div>
                        ) : (
                            <EmptyState
                                className="border-0 bg-slate-50/70 py-6 dark:bg-white/[0.02]"
                                icon={<ImageIcon className="h-6 w-6" />}
                                title="Kop Surat Belum Tersedia"
                                description="Susun kop surat resmi berstandar dinas langsung via Tiptap Studio atau unggah file PNG/JPG."
                                action={
                                    <div className="flex w-full flex-col gap-2">
                                        <PrimaryButton
                                            onClick={() => onChangeTab('kop')}
                                            disabled={!sekolah}
                                            className="min-h-[42px] w-full justify-center text-[11.5px]"
                                        >
                                            <Sparkles className="h-4 w-4" />
                                            Desain Kop Surat (Tiptap)
                                        </PrimaryButton>
                                        <button
                                            type="button"
                                            disabled={!sekolah}
                                            onClick={onOpenUploadKop}
                                            className="inline-flex min-h-[42px] w-full items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3 text-[11.5px] font-extrabold text-slate-700 shadow-sm disabled:opacity-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                        >
                                            <UploadCloud className="h-4 w-4 text-emerald-600" />
                                            Upload Gambar Kop Manual
                                        </button>
                                        {!sekolah && (
                                            <p className="rounded-lg bg-rose-50 px-2.5 py-1.5 text-[10.5px] font-semibold text-rose-600 dark:bg-rose-500/10 dark:text-rose-300">
                                                Lengkapi data sekolah terlebih dahulu!
                                            </p>
                                        )}
                                    </div>
                                }
                            />
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
