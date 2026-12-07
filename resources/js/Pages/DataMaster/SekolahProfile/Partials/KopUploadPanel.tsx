import React, { useEffect, useMemo, useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Eye, Image as ImageIcon, Minus, RefreshCw, Ruler, Save, Trash2, UploadCloud } from 'lucide-react';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import InputError from '@/Components/InputError';
import KopBorderLine from '@/Components/KopBorderLine';
import KopBorderSelector from './KopBorderSelector';
import KopDokumenChecklist from './KopDokumenChecklist';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { getKopMediaUrl } from '@/lib/kopMediaUrl';
import { KOP_BORDER_LABELS, KopBorderStyle, normalizeKopBorder } from '@/lib/kopBorder';

interface ImageMeta {
    width: number;
    height: number;
}

interface DimensionEvaluation {
    ratioText: string;
    isIdeal: boolean;
    warnings: string[];
}

const MIN_RECOMMENDED_WIDTH = 1200;
const MIN_IDEAL_RATIO = 4.0;
const MAX_IDEAL_RATIO = 7.5;

function evaluateKopDimensions(meta: ImageMeta | null): DimensionEvaluation | null {
    if (!meta || meta.width <= 0 || meta.height <= 0) {
        return null;
    }

    const ratio = meta.width / meta.height;
    const ratioText = `${ratio.toFixed(1)} : 1`;
    const warnings: string[] = [];

    if (meta.width < MIN_RECOMMENDED_WIDTH) {
        warnings.push(
            `Lebar gambar (${meta.width} px) di bawah rekomendasi minimal ${MIN_RECOMMENDED_WIDTH} px — hasil cetak PDF berpotensi kurang tajam.`,
        );
    }

    if (ratio < MIN_IDEAL_RATIO) {
        warnings.push(
            `Proporsi terlalu tinggi (rasio ${ratioText}). Karena tinggi kop di PDF dibatasi ±3 cm, gambar akan tampak menyempit di tengah. Disarankan rasio 5:1 – 6:1 (mis. 2100 × 350 px atau 18 × 3 cm).`,
        );
    } else if (ratio > MAX_IDEAL_RATIO) {
        warnings.push(
            `Proporsi terlalu tipis memanjang (rasio ${ratioText}). Teks kop berisiko terlihat terlalu kecil saat dicetak. Disarankan rasio 5:1 – 6:1.`,
        );
    }

    return {
        ratioText,
        isIdeal: warnings.length === 0,
        warnings,
    };
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

interface KopUploadPanelProps {
    sekolah: {
        id: number;
        kop_surat?: string;
        kop_surat_upload?: string;
        kop_jenis?: string;
        kop_border_upload?: KopBorderStyle;
        kop_dokumen?: Record<string, boolean>;
    };
    onOpenPreview: (liveBorder?: KopBorderStyle) => void;
    onDeleteUploadedKop: () => void;
    canWrite?: boolean;
}

export default function KopUploadPanel({ sekolah, onOpenPreview, onDeleteUploadedKop, canWrite = true }: KopUploadPanelProps) {
    const vroute = useVariantRoute();
    const fileInputRef = useRef<HTMLInputElement>(null);
    const [localPreview, setLocalPreview] = useState<string | null>(null);
    const [localMeta, setLocalMeta] = useState<ImageMeta | null>(null);
    const [savedMeta, setSavedMeta] = useState<ImageMeta | null>(null);
    const [imgError, setImgError] = useState(false);
    const [imgRetryCount, setImgRetryCount] = useState(0);
    const [savingBorder, setSavingBorder] = useState(false);
    const [borderError, setBorderError] = useState<string | undefined>(undefined);

    const savedBorder = normalizeKopBorder(sekolah.kop_border_upload, 'none');

    const { data, setData, post, processing, errors } = useForm({
        kop_surat: null as File | null,
        kop_border_upload: savedBorder as KopBorderStyle,
    });

    const savedUploadPath = sekolah.kop_surat_upload || (sekolah.kop_jenis === 'upload' ? sekolah.kop_surat : undefined);
    const baseSavedUrl = getKopMediaUrl(savedUploadPath);
    const savedUploadUrl = baseSavedUrl
        ? imgRetryCount > 0
            ? `${baseSavedUrl}${baseSavedUrl.includes('?') ? '&' : '?'}r=${imgRetryCount}`
            : baseSavedUrl
        : null;

    useEffect(() => {
        setData('kop_border_upload', savedBorder);
        setBorderError(undefined);
    }, [savedBorder]);

    useEffect(() => {
        setImgError(false);
        setImgRetryCount(0);
        setSavedMeta(null);
    }, [savedUploadPath]);

    useEffect(() => {
        if (!data.kop_surat) {
            setLocalPreview(null);
            setLocalMeta(null);
            return;
        }
        const url = URL.createObjectURL(data.kop_surat);
        setLocalPreview(url);
        setLocalMeta(null);
        return () => URL.revokeObjectURL(url);
    }, [data.kop_surat]);

    const activeMeta = localPreview ? localMeta : savedMeta;
    const dimensionEval = useMemo(() => evaluateKopDimensions(activeMeta), [activeMeta]);
    const hasUnsavedBorder = data.kop_border_upload !== savedBorder;
    const isBusy = processing || savingBorder;

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!canWrite || !data.kop_surat) return;
        setBorderError(undefined);
        post(vroute('sekolah-profile.upload-kop', sekolah.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setImgError(false);
                setImgRetryCount(0);
                setData('kop_surat', null);
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const handleSaveBorderOnly = () => {
        if (!canWrite || !savedUploadPath || isBusy || !hasUnsavedBorder) return;
        setSavingBorder(true);
        setBorderError(undefined);
        router.post(
            vroute('sekolah-profile.update-kop-border-upload', sekolah.id),
            { kop_border_upload: data.kop_border_upload },
            {
                preserveScroll: true,
                onError: (errs) => {
                    setBorderError(errs.kop_border_upload);
                },
                onFinish: () => {
                    setSavingBorder(false);
                },
            },
        );
    };

    return (
        <div className="space-y-4">
            <Surface
                title="Upload Gambar Kop Sekolah"
                subtitle="Unggah file gambar kop surat (PNG / JPG / WEBP, maks. 4 MB) dan pilih gaya garis pembatas (Garis 2, Garis 1, atau Tanpa Garis) yang otomatis tampil di seluruh PDF yang dicentang."
                icon={
                    <IconTile tone="rose" size="md">
                        <UploadCloud className="h-5 w-5" />
                    </IconTile>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-1.5">
                        <StatusBadge tone="violet" dot={false}>
                            {KOP_BORDER_LABELS[data.kop_border_upload]}
                        </StatusBadge>
                        <StatusBadge tone={savedUploadPath ? 'success' : 'neutral'} dot={false}>
                            {savedUploadPath ? 'Gambar Tersedia' : 'Belum Diunggah'}
                        </StatusBadge>
                    </div>
                }
            >
                <div className="space-y-4">
                    {/* Panduan Ukuran & Proporsi Ideal Kop Surat */}
                    <div className="rounded-2xl border border-sky-200/80 bg-sky-50/70 p-3.5 dark:border-sky-400/20 dark:bg-sky-500/10">
                        <div className="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <Ruler className="h-4 w-4 text-sky-600 dark:text-sky-300" />
                                <h4 className="text-[11.5px] font-extrabold text-sky-950 dark:text-sky-100">
                                    Panduan Ukuran Panjang (Lebar) &amp; Tinggi Kop Surat
                                </h4>
                            </div>
                            <StatusBadge tone="info" dot={false}>
                                Area Cetak PDF A4 / F4
                            </StatusBadge>
                        </div>

                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <div className="rounded-xl border border-sky-200/70 bg-white/90 px-3 py-2 dark:border-white/10 dark:bg-slate-900/60">
                                <p className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    Ukuran Piksel (Canva / Photoshop)
                                </p>
                                <p className="mt-0.5 font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    2100 × 350 px
                                </p>
                                <p className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                    atau 2480 × 420 px • min. 1200 × 200 px
                                </p>
                            </div>

                            <div className="rounded-xl border border-sky-200/70 bg-white/90 px-3 py-2 dark:border-white/10 dark:bg-slate-900/60">
                                <p className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    Ukuran Cetak (CorelDraw / Word)
                                </p>
                                <p className="mt-0.5 font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    18 × 3 cm
                                </p>
                                <p className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                    s/d 21 × 3,5 cm (resolusi 300 DPI)
                                </p>
                            </div>

                            <div className="rounded-xl border border-sky-200/70 bg-white/90 px-3 py-2 dark:border-white/10 dark:bg-slate-900/60">
                                <p className="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    Proporsi &amp; Format File
                                </p>
                                <p className="mt-0.5 font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                    Rasio 5:1 – 6:1
                                </p>
                                <p className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                    Landscape • PNG / JPG / WEBP • Maks. 4 MB
                                </p>
                            </div>
                        </div>

                        <p className="mt-2.5 text-[10.5px] font-medium leading-relaxed text-sky-900/80 dark:text-sky-200/80">
                            <strong>Tips agar presisi di PDF:</strong> Potong (<em>crop</em>) ruang putih berlebih di atas/bawah gambar. Jika gambar kop sudah memiliki garis bawah, pilih <strong>Tanpa Garis</strong>; jika belum, pilih <strong>Garis 2</strong> atau <strong>Garis 1</strong> agar garis otomatis selebar margin kertas PDF.
                        </p>
                    </div>

                <div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    {/* Pratinjau Gambar Kop */}
                    <div className="lg:col-span-7">
                        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                {localPreview ? 'Pratinjau Gambar Baru (Belum Disimpan)' : 'Pratinjau Gambar Kop Tersimpan'}
                            </p>
                            {activeMeta && dimensionEval && (
                                <span
                                    className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 font-mono text-[10px] font-extrabold ${
                                        dimensionEval.isIdeal
                                            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                            : 'bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300'
                                    }`}
                                >
                                    {dimensionEval.isIdeal ? (
                                        <CheckCircle2 className="h-3 w-3" />
                                    ) : (
                                        <AlertTriangle className="h-3 w-3" />
                                    )}
                                    <span>
                                        {activeMeta.width} × {activeMeta.height} px • Rasio {dimensionEval.ratioText}
                                        {localPreview && data.kop_surat ? ` • ${formatFileSize(data.kop_surat.size)}` : ''}
                                    </span>
                                </span>
                            )}
                        </div>
                        {localPreview ? (
                            <div className="overflow-hidden rounded-2xl border-2 border-dashed border-brand-300 bg-white p-4 shadow-sm dark:border-brand-400/50">
                                <img
                                    src={localPreview}
                                    alt="Pratinjau Kop Baru"
                                    className="mx-auto max-h-40 w-auto max-w-full object-contain"
                                    onLoad={(e) =>
                                        setLocalMeta({
                                            width: e.currentTarget.naturalWidth,
                                            height: e.currentTarget.naturalHeight,
                                        })
                                    }
                                />
                                <KopBorderLine border={data.kop_border_upload} surface="paper" className="mt-2" />
                            </div>
                        ) : savedUploadUrl && !imgError ? (
                            <div
                                onClick={() => onOpenPreview(data.kop_border_upload)}
                                className="group relative cursor-pointer overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-white p-4 shadow-sm transition hover:border-brand-300 dark:border-white/15"
                            >
                                <img
                                    src={savedUploadUrl}
                                    alt="Gambar Kop Sekolah"
                                    className="mx-auto max-h-40 w-auto max-w-full object-contain"
                                    onLoad={(e) =>
                                        setSavedMeta({
                                            width: e.currentTarget.naturalWidth,
                                            height: e.currentTarget.naturalHeight,
                                        })
                                    }
                                    onError={() => setImgError(true)}
                                />
                                <KopBorderLine border={data.kop_border_upload} surface="paper" className="mt-2" />
                                <div className="mt-2.5 flex items-center justify-center gap-1.5 text-[11px] font-bold text-slate-500 group-hover:text-brand-600">
                                    <Eye className="h-3.5 w-3.5" />
                                    <span>Klik untuk perbesar pratinjau</span>
                                </div>
                            </div>
                        ) : savedUploadPath && imgError ? (
                            <div className="flex min-h-[160px] flex-col items-center justify-center rounded-2xl border-2 border-dashed border-amber-300/80 bg-amber-50/70 p-6 text-center dark:border-amber-400/30 dark:bg-amber-500/10">
                                <AlertTriangle className="mb-2 h-8 w-8 text-amber-500" />
                                <p className="text-[12px] font-bold text-amber-800 dark:text-amber-200">
                                    Gambar kop tersimpan gagal dimuat di pratinjau
                                </p>
                                <p className="mt-0.5 text-[10.5px] text-amber-700/80 dark:text-amber-300/80">
                                    File kop sudah tercatat di sistem, tetapi browser gagal memuat gambarnya. Coba muat ulang atau unggah ulang file kop.
                                </p>
                                <SecondaryButton
                                    type="button"
                                    onClick={() => {
                                        setImgError(false);
                                        setImgRetryCount((c) => c + 1);
                                    }}
                                    className="mt-3 text-[11px]"
                                >
                                    <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                    Muat Ulang Pratinjau
                                </SecondaryButton>
                            </div>
                        ) : (
                            <div className="flex min-h-[160px] flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/70 p-6 text-center dark:border-white/10 dark:bg-white/[0.02]">
                                <ImageIcon className="mb-2 h-8 w-8 text-slate-300 dark:text-slate-600" />
                                <p className="text-[12px] font-bold text-slate-600 dark:text-slate-300">
                                    Belum ada gambar kop sekolah yang diunggah
                                </p>
                                <p className="mt-0.5 text-[10.5px] text-slate-400 dark:text-slate-500">
                                    Gunakan ukuran ideal 2100 × 350 px (18 × 3 cm) dengan latar belakang putih atau transparan.
                                </p>
                            </div>
                        )}

                        {/* Evaluasi Dimensi Otomatis (Peringatan Lunak) */}
                        {dimensionEval && !dimensionEval.isIdeal && (
                            <div className="mt-2.5 rounded-xl border border-amber-200/90 bg-amber-50/80 px-3 py-2.5 text-[11px] text-amber-900 dark:border-amber-400/25 dark:bg-amber-500/10 dark:text-amber-200">
                                <div className="flex items-start gap-2">
                                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                    <div className="space-y-1">
                                        <p className="font-extrabold">
                                            Catatan Ukuran Gambar {localPreview ? 'Terpilih' : 'Tersimpan'} (Tetap Dapat Digunakan)
                                        </p>
                                        <ul className="list-disc space-y-0.5 pl-4 text-[10.5px] font-medium leading-relaxed">
                                            {dimensionEval.warnings.map((warning, idx) => (
                                                <li key={idx}>{warning}</li>
                                            ))}
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        )}

                        {dimensionEval && dimensionEval.isIdeal && localPreview && (
                            <div className="mt-2.5 flex items-center gap-2 rounded-xl border border-emerald-200/90 bg-emerald-50/80 px-3 py-2 text-[11px] font-bold text-emerald-800 dark:border-emerald-400/25 dark:bg-emerald-500/10 dark:text-emerald-200">
                                <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" />
                                <span>Dimensi gambar ideal dan siap dicetak tajam pada dokumen PDF.</span>
                            </div>
                        )}
                    </div>

                    {/* Formulir Upload & Pengaturan Garis Kop */}
                    <form onSubmit={handleSubmit} className="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 lg:col-span-5 dark:border-white/10 dark:bg-white/[0.03]">
                        <div className="space-y-4">
                            {canWrite && (
                                <div>
                                    <label className="mb-1.5 block text-[11px] font-extrabold text-slate-700 dark:text-slate-200">
                                        Pilih File Gambar Kop Sekolah
                                    </label>
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept="image/png,image/jpeg,image/jpg,image/webp,image/gif"
                                        onChange={(e) => setData('kop_surat', e.target.files?.[0] ?? null)}
                                        className="block w-full cursor-pointer rounded-2xl border border-dashed border-slate-300 bg-white px-3 py-2.5 text-[11px] font-semibold text-slate-700 transition file:mr-3 file:rounded-xl file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-[10.5px] file:font-bold file:text-white hover:border-lime-400 dark:border-white/15 dark:bg-white/5 dark:text-slate-200 dark:file:bg-lime-400 dark:file:text-slate-950"
                                    />
                                    <p className="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                        Format: PNG, JPG, JPEG, WEBP (maks. 4 MB). Mengunggah gambar baru otomatis mengaktifkan mode <strong>Gambar Kop Upload</strong> tanpa menghapus desain Kop Builder Anda.
                                    </p>
                                    <InputError message={errors.kop_surat} className="mt-1.5" />
                                </div>
                            )}

                            <div className={canWrite ? 'border-t border-slate-200/70 pt-3.5 dark:border-white/10' : ''}>
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-1.5">
                                        <Minus className="h-3.5 w-3.5 text-brand-600 dark:text-brand-300" />
                                        <span className="text-[11px] font-extrabold text-slate-700 dark:text-slate-200">
                                            Garis Pembatas Kop Surat
                                        </span>
                                    </div>
                                    {hasUnsavedBorder && savedUploadPath && (
                                        <StatusBadge tone="warning" dot={false}>
                                            Belum Disimpan
                                        </StatusBadge>
                                    )}
                                </div>
                                <KopBorderSelector
                                    name="kop_border_upload"
                                    value={data.kop_border_upload}
                                    onChange={(nextBorder) => {
                                        if (!canWrite) return;
                                        setData('kop_border_upload', nextBorder);
                                        setBorderError(undefined);
                                    }}
                                    variant="full"
                                    disabled={!canWrite || isBusy}
                                />
                                <InputError message={errors.kop_border_upload || borderError} className="mt-1.5" />
                            </div>
                        </div>

                        {canWrite && (
                            <div className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200/70 pt-3 dark:border-white/10">
                                {savedUploadPath && (
                                    <DangerButton type="button" onClick={onDeleteUploadedKop} disabled={isBusy} className="text-[11px]">
                                        <Trash2 className="mr-1 h-3.5 w-3.5" />
                                        Hapus Gambar
                                    </DangerButton>
                                )}
                                {savedUploadPath && !data.kop_surat && (
                                    <SecondaryButton
                                        type="button"
                                        onClick={handleSaveBorderOnly}
                                        disabled={isBusy || !hasUnsavedBorder}
                                        className="text-[11px]"
                                    >
                                        <Save className="mr-1 h-3.5 w-3.5" />
                                        <span>{savingBorder ? 'Menyimpan...' : 'Simpan Garis Kop'}</span>
                                    </SecondaryButton>
                                )}
                                <PrimaryButton type="submit" disabled={isBusy || !data.kop_surat} className="text-[11px]">
                                    <UploadCloud className="h-3.5 w-3.5" />
                                    <span>{processing ? 'Mengunggah...' : 'Unggah & Aktifkan Kop'}</span>
                                </PrimaryButton>
                            </div>
                        )}
                    </form>
                </div>
                </div>
            </Surface>

            {/* Panel Checklist Dokumen PDF yang Menampilkan Kop */}
            <KopDokumenChecklist sekolahId={sekolah.id} initialKopDokumen={sekolah.kop_dokumen} canWrite={canWrite} />
        </div>
    );
}
