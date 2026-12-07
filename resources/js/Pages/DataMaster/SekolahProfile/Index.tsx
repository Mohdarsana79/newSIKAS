import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { PageProps } from '@/types';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { FormEventHandler, useState, useEffect } from 'react';
import DangerButton from '@/Components/DangerButton';
import KopSuratBuilder from './Partials/KopSuratBuilder';
import KopUploadPanel from './Partials/KopUploadPanel';
import SekolahModals from './Partials/SekolahModals';
import { Building2, Sparkles, Image as ImageIcon, UploadCloud, CheckCircle2, AlertTriangle, RefreshCw } from 'lucide-react';
import PageHeader from '@/Components/ui/PageHeader';
import Surface from '@/Components/ui/Surface';
import PillTabs from '@/Components/ui/PillTabs';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import EmptyState from '@/Components/ui/EmptyState';
import MobileSekolahProfileView from '@/Components/Mobile/MobileSekolahProfileView';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import { getKopMediaUrl } from '@/lib/kopMediaUrl';
import { KopBorderStyle, normalizeKopBorder, resolveActiveKopBorder } from '@/lib/kopBorder';
import KopBorderLine from '@/Components/KopBorderLine';

interface Sekolah {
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
    kop_surat_upload?: string;
    kop_surat_builder?: string;
    logo_daerah?: string;
    logo_sekolah?: string;
    kop_mode?: string;
    kop_border?: KopBorderStyle;
    kop_border_upload?: KopBorderStyle;
    kop_teks_html?: string;
    kop_jenis?: string;
    kop_dokumen?: Record<string, boolean>;
    website_sync_url?: string;
    website_sync_token?: string;
}

export default function Index({ auth, sekolah, licensedNpsn }: PageProps<{ sekolah?: Sekolah; licensedNpsn?: string }>) {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('sekolah_profile');
    const [activeTab, setActiveTab] = useState<'profil' | 'kop'>('profil');
    const activeKopJenis: 'upload' | 'builder' =
        (sekolah?.kop_jenis || '').toLowerCase() === 'upload' ? 'upload' : 'builder';
    const [kopSubMode, setKopSubMode] = useState<'upload' | 'builder'>(activeKopJenis);
    const [switchingKopJenis, setSwitchingKopJenis] = useState(false);
    const [isModalOpen, setIsModalOpen] = useState(false);

    const [isUploadOpen, setIsUploadOpen] = useState(false);
    const [isDeleteKopOpen, setIsDeleteKopOpen] = useState(false);
    const [deleteKopScope, setDeleteKopScope] = useState<'all' | 'upload' | 'builder'>('all');
    const [isPreviewOpen, setIsPreviewOpen] = useState(false);
    const [previewBorderOverride, setPreviewBorderOverride] = useState<KopBorderStyle | null>(null);
    const [kopImageError, setKopImageError] = useState(false);
    const [kopImageRetryCount, setKopImageRetryCount] = useState(0);

    const activeKopPath =
        activeKopJenis === 'upload'
            ? sekolah?.kop_surat_upload || sekolah?.kop_surat
            : sekolah?.kop_surat_builder || sekolah?.kop_surat;
    const baseActiveKopUrl = getKopMediaUrl(activeKopPath);
    const activeKopUrl = baseActiveKopUrl
        ? kopImageRetryCount > 0
            ? `${baseActiveKopUrl}${baseActiveKopUrl.includes('?') ? '&' : '?'}r=${kopImageRetryCount}`
            : baseActiveKopUrl
        : null;
    const previewKopPath =
        activeTab === 'kop' && kopSubMode === 'upload'
            ? sekolah?.kop_surat_upload || sekolah?.kop_surat
            : activeKopPath;
    const savedUploadBorder = normalizeKopBorder(sekolah?.kop_border_upload, 'none');
    const activeKopBorder = resolveActiveKopBorder(sekolah);
    const previewKopBorder: KopBorderStyle =
        previewBorderOverride ??
        (activeTab === 'kop' && kopSubMode === 'upload' ? savedUploadBorder : activeKopBorder);

    const openPreviewModal = (overrideBorder?: KopBorderStyle) => {
        setPreviewBorderOverride(overrideBorder ?? null);
        setIsPreviewOpen(true);
    };

    const hasUploadedKop = Boolean(sekolah?.kop_surat_upload || (activeKopJenis === 'upload' && sekolah?.kop_surat));
    const hasBuilderKop = Boolean(sekolah?.kop_surat_builder || sekolah?.kop_teks_html || (activeKopJenis === 'builder' && sekolah?.kop_surat));

    useEffect(() => {
        setKopImageError(false);
        setKopImageRetryCount(0);
    }, [sekolah?.kop_surat, sekolah?.kop_surat_upload, sekolah?.kop_surat_builder, sekolah?.kop_jenis]);

    useEffect(() => {
        setKopSubMode(activeKopJenis);
    }, [activeKopJenis]);

    // Form for Data Sekolah
    const { data, setData, post, put, processing, errors, reset } = useForm({
        nama_sekolah: '',
        npsn: sekolah?.npsn || licensedNpsn || '',
        status_sekolah: '',
        jenjang_sekolah: '',
        kelurahan_desa: '',
        kecamatan: '',
        kabupaten_kota: '',
        provinsi: '',
        alamat: '',
    });

    // Form for Kop Surat
    const {
        data: kopData,
        setData: setKopData,
        post: postKop,
        processing: kopProcessing,
        errors: kopErrors,
    } = useForm({
        kop_surat: null as File | null,
        kop_border_upload: savedUploadBorder as KopBorderStyle,
    });

    useEffect(() => {
        setKopData('kop_border_upload', savedUploadBorder);
    }, [savedUploadBorder]);

    useEffect(() => {
        if (sekolah) {
            setData({
                nama_sekolah: sekolah.nama_sekolah,
                npsn: sekolah.npsn,
                status_sekolah: sekolah.status_sekolah,
                jenjang_sekolah: sekolah.jenjang_sekolah,
                kelurahan_desa: sekolah.kelurahan_desa,
                kecamatan: sekolah.kecamatan,
                kabupaten_kota: sekolah.kabupaten_kota,
                provinsi: sekolah.provinsi,
                alamat: sekolah.alamat,
            });
        } else if (licensedNpsn) {
            setData('npsn', licensedNpsn);
        }
    }, [sekolah, licensedNpsn]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!canWrite) return;
        if (sekolah) {
            put(vroute('sekolah-profile.update', sekolah.id), {
                onSuccess: () => setIsModalOpen(false),
            });
        } else {
            post(vroute('sekolah-profile.store'), {
                onSuccess: () => setIsModalOpen(false),
            });
        }
    };

    const submitKop: FormEventHandler = (e) => {
        e.preventDefault();
        if (!canWrite) return;
        if (sekolah) {
            postKop(vroute('sekolah-profile.upload-kop', sekolah.id), {
                forceFormData: true,
                onSuccess: () => {
                    setKopData('kop_surat', null);
                    setIsUploadOpen(false);
                },
            });
        }
    };

    const handleDeleteKop = (scope: 'all' | 'upload' | 'builder' = 'all') => {
        if (!canWrite) return;
        setDeleteKopScope(scope);
        setIsDeleteKopOpen(true);
    };

    const confirmDeleteKop = () => {
        if (!canWrite) return;
        if (sekolah) {
            router.delete(vroute('sekolah-profile.delete-kop', sekolah.id), {
                data: { scope: deleteKopScope },
                onSuccess: () => setIsDeleteKopOpen(false),
            });
        }
    };

    const handleSwitchKopJenis = (target: 'upload' | 'builder') => {
        if (!sekolah || switchingKopJenis) return;
        setKopSubMode(target);
        if (!canWrite || target === activeKopJenis) return;

        const targetReady = target === 'upload' ? hasUploadedKop : hasBuilderKop;
        if (!targetReady) {
            return;
        }

        setSwitchingKopJenis(true);
        router.post(
            vroute('sekolah-profile.update-kop-jenis', sekolah.id),
            { kop_jenis: target },
            {
                preserveScroll: true,
                onFinish: () => setSwitchingKopJenis(false),
            },
        );
    };

    return (
        <AuthenticatedLayout>
            <Head title="Profil Sekolah" />

            <div className="space-y-3 md:space-y-4">
                <MobileSekolahProfileView
                    sekolah={sekolah}
                    activeTab={activeTab}
                    onChangeTab={setActiveTab}
                    kopImageError={kopImageError}
                    onKopImageError={() => setKopImageError(true)}
                    onOpenEditModal={() => {
                        if (canWrite) setIsModalOpen(true);
                    }}
                    onOpenPreviewKop={() => openPreviewModal()}
                    onOpenUploadKop={() => {
                        if (canWrite) setIsUploadOpen(true);
                    }}
                    onDeleteKop={() => handleDeleteKop('all')}
                    canWrite={canWrite}
                />

                <div className="hidden space-y-4 md:block">
                <PageHeader
                    className="animate-rise"
                    breadcrumb={[
                        { label: 'Dashboard' },
                        { label: 'Data Master' },
                        { label: 'Profil Sekolah' },
                    ]}
                    title="Profil Sekolah"
                    badge={<StatusBadge tone="violet" dot={false}>Data Master</StatusBadge>}
                    subtitle="Identitas satuan pendidikan dan pengaturan kop surat resmi."
                    actions={
                        canWrite ? (
                            <PrimaryButton onClick={() => setIsModalOpen(true)}>
                                <svg className="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    {sekolah ? (
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    ) : (
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    )}
                                </svg>
                                {sekolah ? 'Update Data' : 'Input Data'}
                            </PrimaryButton>
                        ) : undefined
                    }
                />

                {/* Tab navigasi */}
                <div className="animate-rise" style={{ animationDelay: '60ms' }}>
                    <Surface padding="sm">
                        <PillTabs
                            ariaLabel="Tab profil sekolah"
                            variant="soft"
                            value={activeTab}
                            items={[
                                {
                                    key: 'profil',
                                    label: (
                                        <span className="flex items-center gap-1.5">
                                            <Building2 className="h-4 w-4" />
                                            Profil & Data Sekolah
                                        </span>
                                    ),
                                },
                                {
                                    key: 'kop',
                                    label: (
                                        <span className="flex items-center gap-1.5">
                                            <Sparkles className="h-4 w-4 text-amber-500" />
                                            Pengaturan Kop Surat
                                        </span>
                                    ),
                                    badge: (
                                        <span className="ml-1.5 rounded-full bg-brand-500/10 px-2 py-0.5 text-[9px] font-extrabold text-brand-600 dark:text-brand-300">
                                            {activeKopJenis === 'upload' ? 'Mode Upload' : 'Kop Builder'}
                                        </span>
                                    ),
                                },
                            ]}
                            onChange={(key) => setActiveTab(key as 'profil' | 'kop')}
                        />
                    </Surface>
                </div>

                {activeTab === 'profil' && (
                    <div className="space-y-4">
                        {/* Kartu ringkas identitas */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '110ms' }}>
                                <div className="flex items-center gap-2.5">
                                    <IconTile tone="sky" size="md">
                                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                        </svg>
                                    </IconTile>
                                    <div className="min-w-0">
                                        <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">NPSN</p>
                                        <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Nomor Pokok Sekolah</p>
                                    </div>
                                </div>
                                <p className="mt-3 truncate font-mono text-[17px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {sekolah?.npsn || '-'}
                                </p>
                            </div>

                            <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '160ms' }}>
                                <div className="flex items-center gap-2.5">
                                    <IconTile tone="mint" size="md">
                                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </IconTile>
                                    <div className="min-w-0">
                                        <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Status Sekolah</p>
                                        <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Negeri / Swasta</p>
                                    </div>
                                </div>
                                <div className="mt-3">
                                    {sekolah?.status_sekolah ? (
                                        <StatusBadge tone={sekolah.status_sekolah === 'Negeri' ? 'success' : 'warning'}>
                                            {sekolah.status_sekolah}
                                        </StatusBadge>
                                    ) : (
                                        <span className="text-[17px] font-extrabold text-slate-900 dark:text-white">-</span>
                                    )}
                                </div>
                            </div>

                            <div className="sikas-card sikas-card-hover animate-rise p-4" style={{ animationDelay: '210ms' }}>
                                <div className="flex items-center gap-2.5">
                                    <IconTile tone="violet" size="md">
                                        <Building2 className="h-5 w-5" />
                                    </IconTile>
                                    <div className="min-w-0">
                                        <p className="text-[11.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">Jenjang</p>
                                        <p className="text-[9.5px] font-medium text-slate-400 dark:text-slate-500">Jenjang pendidikan</p>
                                    </div>
                                </div>
                                <p className="mt-3 truncate text-[17px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                    {sekolah?.jenjang_sekolah || '-'}
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            {/* Kolom kiri: Informasi Sekolah */}
                            <div className="lg:col-span-2">
                                <Surface
                                    className="h-full"
                                    title="Informasi Sekolah"
                                    subtitle="Kelola data identitas satuan pendidikan Anda."
                                    icon={
                                        <IconTile tone="violet" size="md">
                                            <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                            </svg>
                                        </IconTile>
                                    }
                                    actions={
                                        <PrimaryButton onClick={() => setIsModalOpen(true)}>
                                            <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                {sekolah ? (
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                ) : (
                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                                )}
                                            </svg>
                                            {sekolah ? 'Update Data' : 'Input Data'}
                                        </PrimaryButton>
                                    }
                                >
                                    {sekolah ? (
                                        <dl className="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2">
                                            <div className="border-b border-slate-100 pb-3 dark:border-white/5">
                                                <dt className="mb-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Nama Sekolah</dt>
                                                <dd className="text-[15px] font-extrabold text-slate-900 dark:text-white">{sekolah.nama_sekolah}</dd>
                                            </div>
                                            <div className="border-b border-slate-100 pb-3 dark:border-white/5">
                                                <dt className="mb-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">NPSN</dt>
                                                <dd className="inline-block rounded-lg bg-slate-50 px-2 py-1 font-mono text-[15px] font-extrabold text-slate-900 dark:bg-white/5 dark:text-white">{sekolah.npsn}</dd>
                                            </div>

                                            <div className="border-b border-slate-100 pb-3 dark:border-white/5">
                                                <dt className="mb-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Status</dt>
                                                <dd className="text-[13px] text-slate-900 dark:text-slate-200">
                                                    <StatusBadge tone={sekolah.status_sekolah === 'Negeri' ? 'success' : 'warning'}>
                                                        {sekolah.status_sekolah}
                                                    </StatusBadge>
                                                </dd>
                                            </div>
                                            <div className="border-b border-slate-100 pb-3 dark:border-white/5">
                                                <dt className="mb-1 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Jenjang</dt>
                                                <dd className="text-[13px] font-semibold text-slate-900 dark:text-slate-200">{sekolah.jenjang_sekolah}</dd>
                                            </div>

                                            <div className="mt-2 md:col-span-2">
                                                <h4 className="mb-3 text-[10px] font-extrabold uppercase tracking-[0.14em] text-brand-600 dark:text-brand-300">Situsasi Wilayah</h4>
                                                <div className="grid grid-cols-1 gap-4 rounded-2xl border border-slate-100 bg-slate-50/60 p-4 sm:grid-cols-2 dark:border-white/5 dark:bg-white/[0.02]">
                                                    <div>
                                                        <dt className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Provinsi</dt>
                                                        <dd className="text-[12px] font-semibold text-slate-800 dark:text-slate-200">{sekolah.provinsi}</dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Kabupaten/Kota</dt>
                                                        <dd className="text-[12px] font-semibold text-slate-800 dark:text-slate-200">{sekolah.kabupaten_kota}</dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Kecamatan</dt>
                                                        <dd className="text-[12px] font-semibold text-slate-800 dark:text-slate-200">{sekolah.kecamatan}</dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Kelurahan/Desa</dt>
                                                        <dd className="text-[12px] font-semibold text-slate-800 dark:text-slate-200">{sekolah.kelurahan_desa}</dd>
                                                    </div>
                                                    <div className="mt-2 border-t border-slate-100 pt-3 sm:col-span-2 dark:border-white/5">
                                                        <dt className="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Alamat Lengkap</dt>
                                                        <dd className="mt-1 text-[12px] font-semibold text-slate-800 dark:text-slate-200">{sekolah.alamat}</dd>
                                                    </div>
                                                </div>
                                            </div>
                                        </dl>
                                    ) : (
                                        <EmptyState
                                            className="border-0 bg-transparent py-12 dark:bg-transparent"
                                            icon={<Building2 className="h-6 w-6" />}
                                            title="Data Sekolah Belum Lengkap"
                                            description="Silakan lengkapi data profil sekolah untuk memulai menggunakan aplikasi SIKAS."
                                            action={
                                                canWrite ? (
                                                    <PrimaryButton onClick={() => setIsModalOpen(true)}>
                                                        Update Data Sekarang
                                                    </PrimaryButton>
                                                ) : undefined
                                            }
                                        />
                                    )}
                                </Surface>
                            </div>

                            {/* Kolom kanan: Kop Surat */}
                            <div className="animate-rise" style={{ animationDelay: '160ms' }}>
                                <Surface
                                    className="flex h-full flex-col"
                                    title="Kop Sekolah"
                                    subtitle="Pratinjau dan pengaturan kop surat."
                                    actions={
                                        activeKopPath ? (
                                            <StatusBadge tone={activeKopJenis === 'upload' ? 'info' : 'violet'} dot={false}>
                                                {activeKopJenis === 'upload' ? 'Gambar Upload' : 'Kop Builder'}
                                            </StatusBadge>
                                        ) : undefined
                                    }
                                    icon={
                                        <IconTile tone="rose" size="md">
                                            <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                        </IconTile>
                                    }
                                >
                                    {activeKopUrl && !kopImageError ? (
                                        <div className="flex flex-1 flex-col gap-4">
                                            <div className="group relative flex min-h-[200px] flex-1 cursor-pointer items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 p-2 dark:border-white/10 dark:bg-white/[0.02]" onClick={() => openPreviewModal()}>
                                                <div className="w-full rounded-xl bg-white p-2.5 shadow-sm transition-transform duration-300 group-hover:scale-[1.02]">
                                                    <img
                                                        src={activeKopUrl}
                                                        alt="Kop Surat"
                                                        className="h-auto w-full object-contain"
                                                        onError={() => setKopImageError(true)}
                                                    />
                                                    <KopBorderLine border={activeKopBorder} surface="paper" className="mt-1.5" />
                                                </div>
                                                <div className="absolute inset-0 flex flex-col items-center justify-center rounded-xl bg-black/40 opacity-0 transition-opacity duration-300 group-hover:opacity-100">
                                                    <svg className="mb-2 h-10 w-10 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                    </svg>
                                                    <span className="text-[12px] font-extrabold text-white">Klik untuk Perbesar</span>
                                                </div>
                                            </div>
                                            {canWrite && (
                                                <div className="space-y-2">
                                                    <DangerButton onClick={() => handleDeleteKop('all')} className="w-full justify-center text-[11px]">
                                                        <svg className="w-3.5 h-3.5 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                        Hapus Kop Aktif
                                                    </DangerButton>
                                                </div>
                                            )}
                                        </div>
                                    ) : activeKopPath && kopImageError ? (
                                        <div className="flex flex-1 flex-col items-center justify-center rounded-2xl border-2 border-dashed border-amber-300/80 bg-amber-50/70 p-6 text-center dark:border-amber-400/30 dark:bg-amber-500/10">
                                            <AlertTriangle className="mb-2 h-7 w-7 text-amber-500" />
                                            <p className="text-[12px] font-bold text-amber-800 dark:text-amber-200">
                                                Pratinjau Kop Gagal Dimuat
                                            </p>
                                            <p className="mt-1 text-[10.5px] text-amber-700/80 dark:text-amber-300/80">
                                                File kop tersimpan tidak dapat ditampilkan. Coba muat ulang pratinjau atau unggah ulang di tab Pengaturan Kop Surat.
                                            </p>
                                            <SecondaryButton
                                                type="button"
                                                onClick={() => {
                                                    setKopImageError(false);
                                                    setKopImageRetryCount((c) => c + 1);
                                                }}
                                                className="mt-3 text-[11px]"
                                            >
                                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                                Muat Ulang Pratinjau
                                            </SecondaryButton>
                                        </div>
                                    ) : (
                                        <div className="flex flex-1 flex-col">
                                            <EmptyState
                                                className="flex-1 py-8"
                                                icon={
                                                    <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                    </svg>
                                                }
                                                title="Kop Surat Belum Ada"
                                                description={'Atur kop surat (Upload Gambar Kop atau Kop Surat Builder) melalui tab "Pengaturan Kop Surat".'}
                                                action={
                                                    !sekolah ? (
                                                        <p className="mt-2 rounded-lg bg-rose-50 px-2.5 py-1 text-[10.5px] font-semibold text-rose-600 dark:bg-rose-500/10 dark:text-rose-300">
                                                            Input data sekolah dulu!
                                                        </p>
                                                    ) : undefined
                                                }
                                            />
                                        </div>
                                    )}
                                </Surface>
                            </div>
                        </div>
                    </div>
                )}
                </div>

                {/* TAB 2: PENGATURAN KOP SURAT (PILIH MODE UPLOAD GAMBAR VS KOP BUILDER - MOBILE & DESKTOP) */}
                {activeTab === 'kop' && (
                    <div className="animate-rise space-y-4">
                        {sekolah ? (
                            <>
                                {/* Pemilih Mode Kop Aktif untuk Semua Dokumen PDF */}
                                <Surface
                                    title="Pilih Sumber Kop Surat Aktif"
                                    subtitle="Tentukan apakah dokumen PDF menggunakan Gambar Kop Sekolah yang diunggah atau desain dari Kop Surat Builder. Keduanya tersimpan terpisah dan dapat diganti kapan saja."
                                    icon={
                                        <IconTile tone="violet" size="md">
                                            <ImageIcon className="h-5 w-5" />
                                        </IconTile>
                                    }
                                    actions={
                                        <StatusBadge tone={activeKopJenis === 'upload' ? 'info' : 'violet'} dot>
                                            Aktif: {activeKopJenis === 'upload' ? 'Gambar Kop Upload' : 'Kop Surat Builder'}
                                        </StatusBadge>
                                    }
                                >
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                        {/* Opsi 1: Gambar Kop Upload */}
                                        <div
                                            onClick={() => handleSwitchKopJenis('upload')}
                                            className={`cursor-pointer rounded-2xl border-2 p-4 transition-all ${
                                                kopSubMode === 'upload'
                                                    ? 'border-sky-500 bg-sky-50/60 shadow-sm dark:border-sky-400/70 dark:bg-sky-500/10'
                                                    : 'border-slate-200/80 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02]'
                                            }`}
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex items-center gap-3">
                                                    <IconTile tone="sky" size="md">
                                                        <UploadCloud className="h-5 w-5" />
                                                    </IconTile>
                                                    <div>
                                                        <h4 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            Gambar Kop Sekolah (Upload)
                                                        </h4>
                                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                            Unggah file gambar kop utuh berformat PNG / JPG / WEBP.
                                                        </p>
                                                    </div>
                                                </div>
                                                {activeKopJenis === 'upload' && hasUploadedKop ? (
                                                    <StatusBadge tone="success" dot={false}>
                                                        <CheckCircle2 className="mr-1 h-3 w-3" />
                                                        Aktif di PDF
                                                    </StatusBadge>
                                                ) : (
                                                    <StatusBadge tone={hasUploadedKop ? 'info' : 'neutral'} dot={false}>
                                                        {hasUploadedKop ? 'Siap Dipakai' : 'Belum Upload'}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        </div>

                                        {/* Opsi 2: Kop Surat Builder */}
                                        <div
                                            onClick={() => handleSwitchKopJenis('builder')}
                                            className={`cursor-pointer rounded-2xl border-2 p-4 transition-all ${
                                                kopSubMode === 'builder'
                                                    ? 'border-brand-500 bg-pastel-lavender/50 shadow-sm dark:border-lime-400/70 dark:bg-lime-400/10'
                                                    : 'border-slate-200/80 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02]'
                                            }`}
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex items-center gap-3">
                                                    <IconTile tone="violet" size="md">
                                                        <Sparkles className="h-5 w-5" />
                                                    </IconTile>
                                                    <div>
                                                        <h4 className="text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            Kop Surat Builder (Tiptap)
                                                        </h4>
                                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                            Susun teks, font, garis pemisah, dan 1–2 logo secara interaktif.
                                                        </p>
                                                    </div>
                                                </div>
                                                {activeKopJenis === 'builder' && hasBuilderKop ? (
                                                    <StatusBadge tone="success" dot={false}>
                                                        <CheckCircle2 className="mr-1 h-3 w-3" />
                                                        Aktif di PDF
                                                    </StatusBadge>
                                                ) : (
                                                    <StatusBadge tone={hasBuilderKop ? 'violet' : 'neutral'} dot={false}>
                                                        {hasBuilderKop ? 'Siap Dipakai' : 'Belum Disimpan'}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </Surface>

                                {kopSubMode === 'upload' ? (
                                    <KopUploadPanel
                                        sekolah={sekolah}
                                        onOpenPreview={(liveBorder) => openPreviewModal(liveBorder)}
                                        onDeleteUploadedKop={() => handleDeleteKop('upload')}
                                        canWrite={canWrite}
                                    />
                                ) : (
                                    <KopSuratBuilder sekolah={sekolah} canWrite={canWrite} />
                                )}
                            </>
                        ) : (
                            <EmptyState
                                className="py-12"
                                icon={<Building2 className="h-6 w-6" />}
                                title="Data Profil Sekolah Belum Lengkap"
                                description={'Silakan lengkapi identitas profil sekolah terlebih dahulu pada tab "Profil & Data Sekolah" sebelum menyusun kop surat resmi.'}
                                action={
                                    canWrite ? (
                                        <PrimaryButton
                                            onClick={() => {
                                                setActiveTab('profil');
                                                setIsModalOpen(true);
                                            }}
                                        >
                                            Lengkapi Profil Sekolah
                                        </PrimaryButton>
                                    ) : undefined
                                }
                            />
                        )}
                    </div>
                )}
            </div>

            <SekolahModals
                sekolah={sekolah}
                licensedNpsn={licensedNpsn}
                isModalOpen={canWrite && isModalOpen}
                onCloseModal={() => setIsModalOpen(false)}
                data={data}
                setData={setData}
                errors={errors}
                processing={processing}
                onSubmit={submit}
                isUploadOpen={canWrite && isUploadOpen}
                onCloseUpload={() => {
                    setKopData('kop_border_upload', savedUploadBorder);
                    setIsUploadOpen(false);
                }}
                kopFile={kopData.kop_surat}
                onChangeKopFile={(file) => setKopData('kop_surat', file)}
                kopBorderUpload={kopData.kop_border_upload}
                onChangeKopBorderUpload={(border) => setKopData('kop_border_upload', border)}
                kopErrors={kopErrors}
                kopProcessing={kopProcessing}
                onSubmitKop={submitKop}
                isDeleteKopOpen={canWrite && isDeleteKopOpen}
                onCloseDeleteKop={() => setIsDeleteKopOpen(false)}
                onConfirmDeleteKop={confirmDeleteKop}
                isPreviewOpen={isPreviewOpen}
                onClosePreview={() => {
                    setIsPreviewOpen(false);
                    setPreviewBorderOverride(null);
                }}
                previewKopPath={previewKopPath}
                previewKopBorder={previewKopBorder}
            />
        </AuthenticatedLayout>
    );
}
