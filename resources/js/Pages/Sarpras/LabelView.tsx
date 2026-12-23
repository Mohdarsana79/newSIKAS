import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Building2,
    Calendar,
    CheckCircle2,
    Layers,
    Package,
    ShieldCheck,
    XCircle,
} from 'lucide-react';

interface Props {
    sekolah: { nama_sekolah: string; npsn: string };
    item: {
        id: number;
        kode_barang: string;
        register_label: string;
        nama_barang: string;
        merk_model: string | null;
        kategori_kib_label: string;
        ruangan_nama: string;
        ruangan_kode: string;
        tahun_perolehan: number;
        jumlah_total: number;
        jumlah_baik: number;
        jumlah_rusak_ringan: number;
        jumlah_rusak_berat: number;
        status_aset: string;
        foto_url: string | null;
    };
    canManage: boolean;
    qrSvg: string;
}

export default function LabelView({ sekolah, item, canManage, qrSvg }: Props) {
    return (
        <div className="sikas-canvas min-h-screen px-4 py-8 sm:py-12">
            <Head title={`Inventaris – ${item.nama_barang}`} />

            <div className="mx-auto max-w-md">
                <div className="sikas-card overflow-hidden rounded-[28px] p-2.5 sm:p-3">
                    {/* Inset Dark Neo-Bento Hero Header */}
                    <div className="relative overflow-hidden rounded-[22px] border border-brand-900/60 bg-gradient-to-br from-[#1B1046] via-[#261763] to-[#13112B] p-4 text-white shadow-lg">
                        <div
                            aria-hidden
                            className="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-brand-400/25 blur-3xl"
                        />
                        <div
                            aria-hidden
                            className="pointer-events-none absolute -bottom-10 -left-10 h-28 w-28 rounded-full bg-lime-400/20 blur-3xl"
                        />
                        <div className="relative flex items-start gap-3">
                            <IconTile tone="lime" size="md">
                                <Package />
                            </IconTile>
                            <div className="min-w-0 flex-1">
                                <div className="inline-flex items-center gap-1 rounded-full bg-white/10 px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider text-lime-300 ring-1 ring-white/15">
                                    <ShieldCheck className="h-3 w-3" />
                                    Label Inventaris Resmi
                                </div>
                                <h1 className="mt-1.5 text-[17px] font-black leading-snug tracking-tight text-white">
                                    {sekolah.nama_sekolah}
                                </h1>
                                <p className="sikas-num text-[11px] font-semibold text-brand-100/80">
                                    NPSN {sekolah.npsn}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-3.5 px-1.5 pb-1.5 pt-4">
                        {item.foto_url && (
                            <div className="overflow-hidden rounded-[20px] border border-slate-200/80 bg-slate-50 shadow-sm dark:border-white/10 dark:bg-white/5">
                                <img
                                    src={item.foto_url}
                                    alt={item.nama_barang}
                                    className="h-52 w-full object-cover"
                                />
                            </div>
                        )}

                        {/* Identity & QR Tile */}
                        <div className="flex items-start justify-between gap-3 rounded-[20px] border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <div className="min-w-0 flex-1">
                                <StatusBadge tone="violet" dot>
                                    {item.kode_barang} &bull; Reg. {item.register_label}
                                </StatusBadge>
                                <h2 className="mt-2 text-[19px] font-black leading-tight tracking-tight text-slate-900 dark:text-white">
                                    {item.nama_barang}
                                </h2>
                                {item.merk_model && (
                                    <p className="mt-0.5 text-[12px] font-semibold text-slate-500 dark:text-slate-400">
                                        {item.merk_model}
                                    </p>
                                )}
                            </div>
                            <div
                                className="shrink-0 rounded-2xl border border-slate-200/80 bg-white p-1.5 shadow-sm dark:border-white/15"
                                dangerouslySetInnerHTML={{ __html: qrSvg }}
                            />
                        </div>

                        {/* 2x2 Info Bento Tiles */}
                        <div className="grid grid-cols-2 gap-2.5">
                            <div className="rounded-2xl border border-slate-200/70 bg-white p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    <Building2 className="h-3.5 w-3.5 text-sky" />
                                    Ruangan
                                </div>
                                <div className="mt-1 truncate text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                    {item.ruangan_nama}
                                </div>
                                <div className="font-mono text-[10px] font-semibold text-slate-400">
                                    {item.ruangan_kode}
                                </div>
                            </div>

                            <div className="rounded-2xl border border-slate-200/70 bg-white p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    <Calendar className="h-3.5 w-3.5 text-brand-500" />
                                    Tahun
                                </div>
                                <div className="sikas-num mt-1 text-[16px] font-black text-slate-900 dark:text-white">
                                    {item.tahun_perolehan}
                                </div>
                                <div className="text-[10px] font-semibold text-slate-400">
                                    Tahun perolehan
                                </div>
                            </div>

                            <div className="rounded-2xl border border-slate-200/70 bg-white p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    <Layers className="h-3.5 w-3.5 text-amber-500" />
                                    Kategori
                                </div>
                                <div className="mt-1 text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    {item.kategori_kib_label}
                                </div>
                            </div>

                            <div className="rounded-2xl border border-slate-200/70 bg-white p-3 dark:border-white/10 dark:bg-white/[0.03]">
                                <div className="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    <Package className="h-3.5 w-3.5 text-mint" />
                                    Jumlah Fisik
                                </div>
                                <div className="sikas-num mt-1 text-[16px] font-black text-slate-900 dark:text-white">
                                    {item.jumlah_total}{' '}
                                    <span className="text-[11px] font-bold text-slate-500">unit</span>
                                </div>
                            </div>
                        </div>

                        {/* 3-Col Condition Tiles */}
                        <div className="grid grid-cols-3 gap-2 text-center">
                            <div className="rounded-2xl border border-emerald-200/80 bg-pastel-mint/70 p-2.5 dark:border-mint/20 dark:bg-mint/10">
                                <CheckCircle2 className="mx-auto mb-1 h-4 w-4 text-emerald-600 dark:text-mint" />
                                <div className="sikas-num text-[17px] font-black leading-none text-emerald-900 dark:text-emerald-200">
                                    {item.jumlah_baik}
                                </div>
                                <div className="mt-1 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">
                                    Baik
                                </div>
                            </div>
                            <div className="rounded-2xl border border-amber-200/80 bg-pastel-amber/70 p-2.5 dark:border-amber-400/20 dark:bg-amber-400/10">
                                <AlertTriangle className="mx-auto mb-1 h-4 w-4 text-amber-600 dark:text-amber-300" />
                                <div className="sikas-num text-[17px] font-black leading-none text-amber-900 dark:text-amber-200">
                                    {item.jumlah_rusak_ringan}
                                </div>
                                <div className="mt-1 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                                    R. Ringan
                                </div>
                            </div>
                            <div className="rounded-2xl border border-rose-200/80 bg-pastel-rose/70 p-2.5 dark:border-rose-400/20 dark:bg-rose-500/10">
                                <XCircle className="mx-auto mb-1 h-4 w-4 text-rose-600 dark:text-rose-300" />
                                <div className="sikas-num text-[17px] font-black leading-none text-rose-900 dark:text-rose-200">
                                    {item.jumlah_rusak_berat}
                                </div>
                                <div className="mt-1 text-[10px] font-bold text-rose-700 dark:text-rose-300">
                                    R. Berat
                                </div>
                            </div>
                        </div>

                        {item.status_aset !== 'aktif' && (
                            <div className="rounded-2xl border border-rose-300/70 bg-pastel-rose/80 px-3.5 py-2.5 text-center text-[11.5px] font-extrabold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-300">
                                Status Aset:{' '}
                                {item.status_aset === 'dihapuskan' ? 'DIHAPUSKAN / ARSIP' : 'DIUSULKAN HAPUS'}
                            </div>
                        )}

                        {canManage && (
                            <Link
                                href={route('sarpras.index')}
                                className="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-lime-400 px-4 py-3 text-[12.5px] font-extrabold text-slate-950 shadow-lime transition-all duration-200 hover:-translate-y-0.5 hover:bg-lime-300"
                            >
                                Kelola di Modul Sarpras
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                        )}
                    </div>
                </div>

                <p className="mt-4 text-center text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                    SIKAS &bull; Sistem Informasi Inventaris &amp; KIR Sekolah
                </p>
            </div>
        </div>
    );
}
