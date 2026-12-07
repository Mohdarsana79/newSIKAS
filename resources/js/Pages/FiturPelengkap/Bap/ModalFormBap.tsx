import { useEffect, useMemo, useRef, useState } from 'react';
import { format } from 'date-fns';
import Select from 'react-select';
import axios from 'axios';
import {
    Building2,
    CalendarDays,
    Camera,
    FileCheck2,
    FileText,
    Image as ImageIcon,
    Layers,
    Sparkles,
    Trash2,
    UploadCloud,
    User,
    X,
} from 'lucide-react';
import Modal from '@/Components/Modal';
import DatePicker from '@/Components/DatePicker';
import SearchableSelect from '@/Components/SearchableSelect';
import useVariantRoute from '@/Hooks/useVariantRoute';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import {
    resolveSpjCustomFormVariables,
    SpjCustomTemplate,
} from '@/Components/SpjCustomTemplate/types';
import { cn } from '@/lib/utils';
import { BAST_SELECT_CLASS_NAMES, SelectOption } from '../Bast/bastModalTheme';

export interface BapFotoItem {
    path: string;
    url: string;
    caption: string;
    original_name: string;
}

interface NewFotoUpload {
    id: string;
    file: File;
    previewUrl: string;
    caption: string;
}

interface BkuAvailableOption {
    id: number | string;
    tanggal: string;
    uraian: string;
    nominal: number;
    jenis_nip_kepala_sekolah?: string;
    prefill?: {
        tanggal_bap?: string;
        pihak_pertama_nama?: string;
        pihak_pertama_nip?: string;
        pihak_pertama_jabatan?: string;
        pihak_pertama_alamat?: string;
        pihak_kedua_nama?: string;
        pihak_kedua_jabatan?: string;
        pihak_kedua_instansi?: string;
        pihak_kedua_alamat?: string;
        nomor_sp?: string;
        tanggal_sp?: string;
        uraian_pekerjaan?: string;
        nomor_pemeriksaan?: string;
        tanggal_pemeriksaan?: string;
        persentase_pekerjaan?: string;
        nama_kegiatan?: string;
        nominal?: number;
    };
}

export interface BapEditData {
    id: number;
    buku_kas_umum_id?: number | string | null;
    kinerja_buku_kas_umum_id?: number | string | null;
    silpa_buku_kas_umum_id?: number | string | null;
    kinerja_silpa_buku_kas_umum_id?: number | string | null;
    bosda_buku_kas_umum_id?: number | string | null;
    nomor_bap?: string | null;
    tanggal_bap_raw?: string | null;
    tanggal?: string | null;
    jenis_nip_kepala_sekolah?: string | null;
    pihak_pertama_nama?: string | null;
    pihak_pertama_nip?: string | null;
    pihak_pertama_jabatan?: string | null;
    pihak_pertama_alamat?: string | null;
    pihak_kedua_nama?: string | null;
    pihak_kedua_jabatan?: string | null;
    pihak_kedua_instansi?: string | null;
    pihak_kedua_alamat?: string | null;
    nomor_sp?: string | null;
    tanggal_sp_raw?: string | null;
    uraian_pekerjaan?: string | null;
    nomor_pemeriksaan?: string | null;
    tanggal_pemeriksaan_raw?: string | null;
    persentase_pekerjaan?: string | null;
    nama_kegiatan?: string | null;
    nominal?: number | null;
    foto_dokumentasi?: BapFotoItem[];
    tampilkan_foto_pdf?: boolean;
    custom_variables?: Record<string, unknown> | null;
}

interface ModalFormBapProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: BapEditData | null;
    customTemplates?: SpjCustomTemplate[];
    activeCustomTemplate?: SpjCustomTemplate | null;
}

const MAX_FOTOS = 4;
const MAX_FOTO_BYTES = 4 * 1024 * 1024;
const ALLOWED_FOTO_TYPES = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'];

const TEXTAREA_CLASS =
    'mt-1.5 block w-full rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

const SECTION_CLASS =
    'rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]';

const SECTION_TITLE_CLASS =
    'text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400';

const TAHAP_OPTIONS: SelectOption[] = [
    { value: '', label: 'Semua Tahap' },
    { value: 'Tahap 1', label: 'Tahap 1 (Januari - Juni)' },
    { value: 'Tahap 2', label: 'Tahap 2 (Juli - Desember)' },
];

function normalizeInitialDate(raw?: string | null, fallbackDisplay?: string | null): string {
    if (raw) {
        return raw.split(/[ T]/)[0];
    }
    if (fallbackDisplay) {
        const slashMatch = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(fallbackDisplay);
        if (slashMatch) {
            const [, d, m, y] = slashMatch;
            return `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}`;
        }
        return fallbackDisplay.split(/[ T]/)[0];
    }
    return '';
}

function formatRupiahDisplay(val: string | number): string {
    const num = Number(val);
    if (!Number.isFinite(num) || num <= 0) return 'Rp 0';
    return 'Rp ' + num.toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

export default function ModalFormBap({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormBapProps) {
    const vroute = useVariantRoute();
    const [bkuOptions, setBkuOptions] = useState<BkuAvailableOption[]>([]);
    const [loadingBku, setLoadingBku] = useState(false);

    const resolvedTahunAnggaran = useMemo(() => {
        if (!tahun) return '';
        const matched = years.find((y) => String(y.id) === String(tahun));
        return matched ? String(matched.tahun_anggaran) : String(tahun);
    }, [tahun, years]);

    const [modalTahun, setModalTahun] = useState<string>(resolvedTahunAnggaran);
    const [modalTahap, setModalTahap] = useState<string>('');
    const [processing, setProcessing] = useState(false);
    const [idLabelKs, setIdLabelKs] = useState<string>('NIP');

    const [data, setData] = useState({
        bku_id: '',
        nomor_bap: '',
        tanggal_bap: '',
        pihak_pertama_nama: '',
        pihak_pertama_nip: '',
        pihak_pertama_jabatan: '',
        pihak_pertama_alamat: '',
        pihak_kedua_nama: '',
        pihak_kedua_jabatan: 'Direktur',
        pihak_kedua_instansi: '',
        pihak_kedua_alamat: '',
        nomor_sp: '',
        tanggal_sp: '',
        uraian_pekerjaan: '',
        nomor_pemeriksaan: '',
        tanggal_pemeriksaan: '',
        persentase_pekerjaan: '100%',
        nama_kegiatan: 'Kegiatan Biaya Operasional Sekolah',
        nominal: '',
    });

    const [tampilkanFotoPdf, setTampilkanFotoPdf] = useState(true);
    const [existingFotos, setExistingFotos] = useState<BapFotoItem[]>([]);
    const [newFotos, setNewFotos] = useState<NewFotoUpload[]>([]);
    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});
    const photoInputRef = useRef<HTMLInputElement | null>(null);
    const modalShellRef = useRef<HTMLDivElement | null>(null);
    const objectUrlsRef = useRef<Set<string>>(new Set());

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    const revokeAllObjectUrls = () => {
        objectUrlsRef.current.forEach((url) => URL.revokeObjectURL(url));
        objectUrlsRef.current.clear();
    };

    useEffect(() => {
        if (!show) {
            return;
        }
        if (editData) {
            const bkuId =
                editData.buku_kas_umum_id ||
                editData.kinerja_buku_kas_umum_id ||
                editData.silpa_buku_kas_umum_id ||
                editData.kinerja_silpa_buku_kas_umum_id ||
                editData.bosda_buku_kas_umum_id ||
                '';

            setIdLabelKs(editData.jenis_nip_kepala_sekolah || 'NIP');
            setData({
                bku_id: String(bkuId),
                nomor_bap: editData.nomor_bap || '',
                tanggal_bap: normalizeInitialDate(editData.tanggal_bap_raw, editData.tanggal),
                pihak_pertama_nama: editData.pihak_pertama_nama || '',
                pihak_pertama_nip: editData.pihak_pertama_nip || '',
                pihak_pertama_jabatan: editData.pihak_pertama_jabatan || '',
                pihak_pertama_alamat: editData.pihak_pertama_alamat || '',
                pihak_kedua_nama: editData.pihak_kedua_nama || '',
                pihak_kedua_jabatan: editData.pihak_kedua_jabatan || '',
                pihak_kedua_instansi: editData.pihak_kedua_instansi || '',
                pihak_kedua_alamat: editData.pihak_kedua_alamat || '',
                nomor_sp: editData.nomor_sp || '',
                tanggal_sp: normalizeInitialDate(editData.tanggal_sp_raw),
                uraian_pekerjaan: editData.uraian_pekerjaan || '',
                nomor_pemeriksaan: editData.nomor_pemeriksaan || '',
                tanggal_pemeriksaan: normalizeInitialDate(editData.tanggal_pemeriksaan_raw),
                persentase_pekerjaan: editData.persentase_pekerjaan || '100%',
                nama_kegiatan: editData.nama_kegiatan || 'Kegiatan Biaya Operasional Sekolah',
                nominal: editData.nominal != null ? String(Math.round(Number(editData.nominal))) : '',
            });
            setTampilkanFotoPdf(editData.tampilkan_foto_pdf ?? true);
            setExistingFotos(Array.isArray(editData.foto_dokumentasi) ? editData.foto_dokumentasi : []);
            revokeAllObjectUrls();
            setNewFotos([]);
            const initialCustom: Record<string, string> = {};
            if (editData.custom_variables && typeof editData.custom_variables === 'object') {
                Object.entries(editData.custom_variables).forEach(([k, v]) => {
                    initialCustom[k] = v != null ? String(v) : '';
                });
            }
            setCustomVariables(initialCustom);
        } else {
            setIdLabelKs('NIP');
            setData({
                bku_id: '',
                nomor_bap: '',
                tanggal_bap: '',
                pihak_pertama_nama: '',
                pihak_pertama_nip: '',
                pihak_pertama_jabatan: 'Kepala Sekolah',
                pihak_pertama_alamat: '',
                pihak_kedua_nama: '',
                pihak_kedua_jabatan: 'Direktur',
                pihak_kedua_instansi: '',
                pihak_kedua_alamat: '',
                nomor_sp: '',
                tanggal_sp: '',
                uraian_pekerjaan: '',
                nomor_pemeriksaan: '',
                tanggal_pemeriksaan: '',
                persentase_pekerjaan: '100%',
                nama_kegiatan: 'Kegiatan Biaya Operasional Sekolah',
                nominal: '',
            });
            setTampilkanFotoPdf(true);
            setExistingFotos([]);
            revokeAllObjectUrls();
            setNewFotos([]);
            setCustomVariables({});
            setModalTahun(resolvedTahunAnggaran);
            setModalTahap('');
        }
    }, [show, editData, resolvedTahunAnggaran]);

    useEffect(() => {
        if (!show) {
            revokeAllObjectUrls();
            setNewFotos([]);
        }
    }, [show]);

    useEffect(() => {
        return () => revokeAllObjectUrls();
    }, []);

    const bkuAvailableUrl = vroute('api.bap.bku-available');

    useEffect(() => {
        if (!show || editData) return;

        const controller = new AbortController();
        setLoadingBku(true);

        axios
            .get<{ success: boolean; data: BkuAvailableOption[] }>(bkuAvailableUrl, {
                params: { tahun: modalTahun, tahap: modalTahap },
                signal: controller.signal,
            })
            .then((res) => {
                if (res.data.success) {
                    setBkuOptions(res.data.data);
                }
            })
            .catch((error: unknown) => {
                if (!axios.isCancel(error)) {
                    console.error(error);
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setLoadingBku(false);
                }
            });

        return () => controller.abort();
    }, [show, editData, modalTahun, modalTahap, bkuAvailableUrl]);

    const tahunOptions = useMemo<SelectOption[]>(() => {
        const base: SelectOption[] = [
            { value: '', label: 'Semua Tahun' },
            ...years.map((y) => ({
                value: String(y.tahun_anggaran),
                label: String(y.tahun_anggaran),
            })),
        ];

        if (modalTahun && !base.some((opt) => opt.value === String(modalTahun))) {
            base.splice(1, 0, { value: String(modalTahun), label: String(modalTahun) });
        }

        return base;
    }, [years, modalTahun]);

    const handleBkuChange = (id: string | number) => {
        const selected = bkuOptions.find((b) => String(b.id) === String(id));
        if (!selected) return;

        const p = selected.prefill;
        if (selected.jenis_nip_kepala_sekolah) {
            setIdLabelKs(selected.jenis_nip_kepala_sekolah);
        }

        setData((prev) => ({
            ...prev,
            bku_id: String(id),
            tanggal_bap: p?.tanggal_bap || selected.tanggal || prev.tanggal_bap,
            pihak_pertama_nama: p?.pihak_pertama_nama || prev.pihak_pertama_nama,
            pihak_pertama_nip: p?.pihak_pertama_nip || prev.pihak_pertama_nip,
            pihak_pertama_jabatan: p?.pihak_pertama_jabatan || prev.pihak_pertama_jabatan,
            pihak_pertama_alamat: p?.pihak_pertama_alamat || prev.pihak_pertama_alamat,
            pihak_kedua_nama: p?.pihak_kedua_nama || prev.pihak_kedua_nama,
            pihak_kedua_jabatan: p?.pihak_kedua_jabatan || prev.pihak_kedua_jabatan,
            pihak_kedua_instansi: p?.pihak_kedua_instansi || prev.pihak_kedua_instansi,
            pihak_kedua_alamat: p?.pihak_kedua_alamat || prev.pihak_kedua_alamat,
            nomor_sp: p?.nomor_sp || prev.nomor_sp,
            tanggal_sp: p?.tanggal_sp || prev.tanggal_sp,
            uraian_pekerjaan: p?.uraian_pekerjaan || selected.uraian || prev.uraian_pekerjaan,
            nomor_pemeriksaan: p?.nomor_pemeriksaan || prev.nomor_pemeriksaan,
            tanggal_pemeriksaan: p?.tanggal_pemeriksaan || prev.tanggal_pemeriksaan,
            persentase_pekerjaan: p?.persentase_pekerjaan || prev.persentase_pekerjaan || '100%',
            nama_kegiatan: p?.nama_kegiatan || prev.nama_kegiatan || 'Kegiatan Biaya Operasional Sekolah',
            nominal: p?.nominal != null ? String(Math.round(Number(p.nominal))) : String(Math.round(selected.nominal)),
        }));
    };

    const totalFotoCount = existingFotos.length + newFotos.length;

    const addPhotoFiles = (fileList: FileList | File[]) => {
        const incoming = Array.from(fileList);
        if (incoming.length === 0) return;

        const validFiles: File[] = [];
        let hasInvalidType = false;
        let hasOversizedFile = false;

        for (const file of incoming) {
            const isValidType =
                ALLOWED_FOTO_TYPES.includes(file.type.toLowerCase()) ||
                /\.(png|jpe?g|webp)$/i.test(file.name);
            if (!isValidType) {
                hasInvalidType = true;
                continue;
            }
            if (file.size > MAX_FOTO_BYTES) {
                hasOversizedFile = true;
                continue;
            }
            validFiles.push(file);
        }

        if (hasInvalidType) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'Format foto harus PNG, JPG, JPEG, atau WEBP.', type: 'error' },
                }),
            );
        }
        if (hasOversizedFile) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: 'Ukuran setiap foto dokumentasi maksimal 4 MB.', type: 'error' },
                }),
            );
        }

        if (validFiles.length === 0) {
            return;
        }

        const remainingSlots = Math.max(0, MAX_FOTOS - totalFotoCount);
        const picked = validFiles.slice(0, remainingSlots);
        if (validFiles.length > remainingSlots) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message: `Maksimal ${MAX_FOTOS} foto dokumentasi per BAP.`, type: 'error' },
                }),
            );
        }

        if (picked.length === 0) {
            return;
        }

        const appended: NewFotoUpload[] = picked.map((file, idx) => {
            const previewUrl = URL.createObjectURL(file);
            objectUrlsRef.current.add(previewUrl);
            return {
                id: `${Date.now()}-${idx}-${Math.random().toString(36).slice(2, 7)}`,
                file,
                previewUrl,
                caption: '',
            };
        });

        setNewFotos((prev) => [...prev, ...appended]);

        if (modalShellRef.current) {
            modalShellRef.current.scrollTop = 0;
            modalShellRef.current.scrollLeft = 0;
        }
    };

    const handleAddPhotos = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files.length > 0) {
            addPhotoFiles(e.target.files);
        }
        if (photoInputRef.current) {
            photoInputRef.current.value = '';
        } else {
            e.target.value = '';
        }
    };

    const handleRemoveExistingFoto = (path: string) => {
        setExistingFotos((prev) => prev.filter((item) => item.path !== path));
    };

    const handleRemoveNewFoto = (id: string) => {
        const target = newFotos.find((item) => item.id === id);
        if (target) {
            URL.revokeObjectURL(target.previewUrl);
            objectUrlsRef.current.delete(target.previewUrl);
        }
        setNewFotos((prev) => prev.filter((item) => item.id !== id));
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);

        try {
            const storeUrl = vroute('bap.store');
            const bkuFk = storeUrl.includes('bosda')
                ? 'bosda_buku_kas_umum_id'
                : storeUrl.includes('kinerja-silpa')
                  ? 'kinerja_silpa_buku_kas_umum_id'
                  : storeUrl.includes('silpa')
                    ? 'silpa_buku_kas_umum_id'
                    : storeUrl.includes('kinerja')
                      ? 'kinerja_buku_kas_umum_id'
                      : 'buku_kas_umum_id';

            const formData = new FormData();
            if (editData) {
                formData.append('_method', 'PUT');
                formData.append(
                    'existing_fotos',
                    JSON.stringify(
                        existingFotos.map((item) => ({
                            path: item.path,
                            caption: item.caption,
                            original_name: item.original_name,
                        })),
                    ),
                );
            } else {
                formData.append(bkuFk, data.bku_id);
            }

            formData.append('nomor_bap', data.nomor_bap);
            formData.append('tanggal_bap', data.tanggal_bap);
            formData.append('pihak_pertama_nama', data.pihak_pertama_nama);
            formData.append('pihak_pertama_nip', data.pihak_pertama_nip);
            formData.append('pihak_pertama_jabatan', data.pihak_pertama_jabatan);
            formData.append('pihak_pertama_alamat', data.pihak_pertama_alamat);
            formData.append('pihak_kedua_nama', data.pihak_kedua_nama);
            formData.append('pihak_kedua_jabatan', data.pihak_kedua_jabatan);
            formData.append('pihak_kedua_instansi', data.pihak_kedua_instansi);
            formData.append('pihak_kedua_alamat', data.pihak_kedua_alamat);
            formData.append('nomor_sp', data.nomor_sp);
            formData.append('tanggal_sp', data.tanggal_sp);
            formData.append('uraian_pekerjaan', data.uraian_pekerjaan);
            formData.append('nomor_pemeriksaan', data.nomor_pemeriksaan);
            formData.append('tanggal_pemeriksaan', data.tanggal_pemeriksaan);
            formData.append('persentase_pekerjaan', data.persentase_pekerjaan);
            formData.append('nama_kegiatan', data.nama_kegiatan);
            if (data.nominal !== '') {
                formData.append('nominal', data.nominal);
            }
            formData.append('tampilkan_foto_pdf', tampilkanFotoPdf ? '1' : '0');
            formData.append('custom_variables', JSON.stringify(customVariables));

            newFotos.forEach((item, index) => {
                formData.append(`foto_files[${index}]`, item.file);
                formData.append(`foto_captions[${index}]`, item.caption);
            });

            const targetUrl = editData ? vroute('bap.update', { id: editData.id }) : storeUrl;
            const res = await axios.post<{ success: boolean; message?: string }>(targetUrl, formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'BAP berhasil disimpan', type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            } else {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Gagal menyimpan BAP', type: 'error' },
                    }),
                );
            }
        } catch (error: unknown) {
            const message = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Terjadi kesalahan saat menyimpan BAP'
                : 'Terjadi kesalahan saat menyimpan BAP';
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: { message, type: 'error' },
                }),
            );
        } finally {
            setProcessing(false);
        }
    };

    const isEditing = Boolean(editData);

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            ariaLabelledBy="bap-form-modal-title"
            ariaDescribedBy="bap-form-modal-desc"
        >
            <div
                ref={modalShellRef}
                className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-clip rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark"
            >
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]"
                >
                    <div
                        className={cn(
                            'absolute -right-14 -top-20 h-56 w-56 rounded-full blur-3xl',
                            isEditing
                                ? 'bg-pastel-amber/75 dark:bg-amber-500/15'
                                : 'bg-pastel-rose/75 dark:bg-rose-500/15',
                        )}
                    />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'rose'} size="md">
                            <FileCheck2 />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="bap-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit Berita Acara Pembayaran (BAP)' : 'Buat BAP Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'danger'} dot={false}>
                                    {isEditing ? 'Mode Ubah' : 'Baru'}
                                </StatusBadge>
                            </div>
                            <p
                                id="bap-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Lengkapi Berita Acara Pembayaran beserta foto dokumentasi pembayarannya.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal BAP"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        {/* Grup 1: Pemilihan BKU & Identitas BAP */}
                        <div className={cn(SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <CalendarDays className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                <span className={SECTION_TITLE_CLASS}>Transaksi BKU &amp; Identitas BAP</span>
                            </div>

                            {!isEditing && (
                                <div className="space-y-3 rounded-2xl border border-brand-200/70 bg-white p-3.5 dark:border-brand-400/20 dark:bg-white/[0.02]">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="bap-tahun" value="Filter Tahun Anggaran" />
                                            <Select<SelectOption, false>
                                                inputId="bap-tahun"
                                                unstyled
                                                isSearchable={false}
                                                menuPlacement="bottom"
                                                options={tahunOptions}
                                                value={tahunOptions.find((o) => o.value === modalTahun) || tahunOptions[0]}
                                                onChange={(opt) => setModalTahun(opt?.value || '')}
                                                classNames={BAST_SELECT_CLASS_NAMES}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="bap-tahap" value="Filter Tahap" />
                                            <Select<SelectOption, false>
                                                inputId="bap-tahap"
                                                unstyled
                                                isSearchable={false}
                                                menuPlacement="bottom"
                                                options={TAHAP_OPTIONS}
                                                value={TAHAP_OPTIONS.find((o) => o.value === modalTahap) || TAHAP_OPTIONS[0]}
                                                onChange={(opt) => setModalTahap(opt?.value || '')}
                                                classNames={BAST_SELECT_CLASS_NAMES}
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel value="Pilih Transaksi BKU (Otomatis Mengisi Data SP / BAST & Nominal)" required />
                                        <SearchableSelect
                                            options={bkuOptions.map((b) => ({
                                                ...b,
                                                nominal_formatted: formatRupiahDisplay(b.nominal),
                                            }))}
                                            value={data.bku_id}
                                            onChange={handleBkuChange}
                                            searchFields={['tanggal', 'uraian', 'nominal_formatted']}
                                            displayColumns={[
                                                { header: 'Tanggal', field: 'tanggal', width: 'w-24 flex-none' },
                                                { header: 'Nominal', field: 'nominal_formatted', width: 'w-32 flex-none' },
                                                { header: 'Uraian BKU', field: 'uraian', width: 'flex-1' },
                                            ]}
                                            labelRenderer={(opt) =>
                                                `${opt.tanggal} • ${opt.uraian} (${opt.nominal_formatted})`
                                            }
                                            placeholder={
                                                loadingBku
                                                    ? 'Memuat daftar transaksi BKU...'
                                                    : bkuOptions.length === 0
                                                      ? 'Semua transaksi BKU sudah dibuatkan BAP'
                                                      : 'Cari & pilih transaksi BKU...'
                                            }
                                        />
                                    </div>
                                </div>
                            )}

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="bap-nomor" value="Nomor BAP" />
                                    <TextInput
                                        id="bap-nomor"
                                        type="text"
                                        placeholder="Contoh: 007.BAP/IHCS - BOSD/IX/2026"
                                        value={data.nomor_bap}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_bap: e.target.value }))}
                                    />
                                </div>

                                <div>
                                    <InputLabel htmlFor="bap-tanggal" value="Tanggal BAP" />
                                    <DatePicker
                                        id="bap-tanggal"
                                        value={data.tanggal_bap}
                                        onChange={(date) =>
                                            setData((p) => ({
                                                ...p,
                                                tanggal_bap: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                    />
                                </div>

                                <div>
                                    <div className="mb-1 flex items-center justify-between gap-2">
                                        <InputLabel htmlFor="bap-nominal" value="Nominal Pembayaran (Rp)" />
                                        <span className="font-mono text-[10.5px] font-extrabold text-emerald-700 dark:text-lime-300">
                                            {formatRupiahDisplay(data.nominal)}
                                        </span>
                                    </div>
                                    <TextInput
                                        id="bap-nominal"
                                        type="number"
                                        min="0"
                                        step="1"
                                        placeholder="800000"
                                        value={data.nominal}
                                        onChange={(e) => setData((p) => ({ ...p, nominal: e.target.value }))}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Grup 2: Pihak Pertama & Pihak Kedua */}
                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div className={cn(SECTION_CLASS, 'space-y-3')}>
                                <div className="flex items-center justify-between gap-2 border-b border-slate-200/70 pb-2 dark:border-white/10">
                                    <div className="flex items-center gap-2">
                                        <User className="h-3.5 w-3.5 text-brand-500" />
                                        <span className={SECTION_TITLE_CLASS}>1. Pihak Pertama (Sekolah / KPA)</span>
                                    </div>
                                    <StatusBadge tone="violet" dot={false}>
                                        {idLabelKs}
                                    </StatusBadge>
                                </div>
                                <div>
                                    <InputLabel value="Nama Lengkap" />
                                    <TextInput
                                        type="text"
                                        value={data.pihak_pertama_nama}
                                        onChange={(e) => setData((p) => ({ ...p, pihak_pertama_nama: e.target.value }))}
                                    />
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value={`${idLabelKs} Pihak Pertama`} />
                                        <TextInput
                                            type="text"
                                            value={data.pihak_pertama_nip}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_nip: e.target.value }))}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Jabatan" />
                                        <TextInput
                                            type="text"
                                            value={data.pihak_pertama_jabatan}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_jabatan: e.target.value }))}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel value="Alamat Sekolah / Pihak Pertama" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        value={data.pihak_pertama_alamat}
                                        onChange={(e) => setData((p) => ({ ...p, pihak_pertama_alamat: e.target.value }))}
                                    />
                                </div>
                            </div>

                            <div className={cn(SECTION_CLASS, 'space-y-3')}>
                                <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2 dark:border-white/10">
                                    <Building2 className="h-3.5 w-3.5 text-amber-500" />
                                    <span className={SECTION_TITLE_CLASS}>2. Pihak Kedua (Penyedia / Yang Menerima)</span>
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Nama Penerima" />
                                        <TextInput
                                            type="text"
                                            value={data.pihak_kedua_nama}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_kedua_nama: e.target.value }))}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Jabatan" />
                                        <TextInput
                                            type="text"
                                            placeholder="Contoh: Direktur"
                                            value={data.pihak_kedua_jabatan}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_kedua_jabatan: e.target.value }))}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel value="Nama Perusahaan / Toko / Instansi" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: CV. Mitra Edusarana Utama"
                                        value={data.pihak_kedua_instansi}
                                        onChange={(e) => setData((p) => ({ ...p, pihak_kedua_instansi: e.target.value }))}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Alamat Pihak Kedua" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        value={data.pihak_kedua_alamat}
                                        onChange={(e) => setData((p) => ({ ...p, pihak_kedua_alamat: e.target.value }))}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Grup 3: Dasar Pembayaran (Surat Pesanan & BA Pemeriksaan / BAST) */}
                        <div className={cn(SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <FileText className="h-3.5 w-3.5 text-sky-500" />
                                <span className={SECTION_TITLE_CLASS}>Dasar Pembayaran (Berdasarkan Poin 1 &amp; 2)</span>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div>
                                    <InputLabel value="1. Nomor Surat Pesanan (Order)" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: 007.SP/MEU/IX/2026"
                                        value={data.nomor_sp}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_sp: e.target.value }))}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Tanggal Surat Pesanan" />
                                    <DatePicker
                                        value={data.tanggal_sp}
                                        onChange={(date) =>
                                            setData((p) => ({
                                                ...p,
                                                tanggal_sp: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <InputLabel value="Untuk Pekerjaan / Uraian Barang & Jasa" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        placeholder="Contoh: Materai 10.000"
                                        value={data.uraian_pekerjaan}
                                        onChange={(e) => setData((p) => ({ ...p, uraian_pekerjaan: e.target.value }))}
                                    />
                                </div>

                                <div>
                                    <InputLabel value="2. Nomor BA Pemeriksaan Hasil Pekerjaan / BAST" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: 007.SHP/MEU/IX/2026"
                                        value={data.nomor_pemeriksaan}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_pemeriksaan: e.target.value }))}
                                    />
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Tanggal Pemeriksaan" />
                                        <DatePicker
                                            value={data.tanggal_pemeriksaan}
                                            onChange={(date) =>
                                                setData((p) => ({
                                                    ...p,
                                                    tanggal_pemeriksaan: date ? format(date, 'yyyy-MM-dd') : '',
                                                }))
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Capaian Pekerjaan" />
                                        <TextInput
                                            type="text"
                                            placeholder="100%"
                                            value={data.persentase_pekerjaan}
                                            onChange={(e) => setData((p) => ({ ...p, persentase_pekerjaan: e.target.value }))}
                                        />
                                    </div>
                                </div>
                                <div className="md:col-span-2">
                                    <InputLabel value="Untuk Kegiatan" />
                                    <TextInput
                                        type="text"
                                        placeholder="Kegiatan Biaya Operasional Sekolah"
                                        value={data.nama_kegiatan}
                                        onChange={(e) => setData((p) => ({ ...p, nama_kegiatan: e.target.value }))}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Grup 4: Upload Foto Dokumentasi Pembayaran */}
                        <div className={cn(SECTION_CLASS, 'space-y-4')}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <Camera className="h-3.5 w-3.5 text-rose-500" />
                                    <span className={SECTION_TITLE_CLASS}>Foto Dokumentasi Pembayaran (Maks. {MAX_FOTOS} Foto)</span>
                                </div>
                                <StatusBadge tone={totalFotoCount > 0 ? 'success' : 'neutral'} dot={false}>
                                    {totalFotoCount} / {MAX_FOTOS} Foto
                                </StatusBadge>
                            </div>

                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <input
                                    ref={photoInputRef}
                                    type="file"
                                    accept="image/png,image/jpeg,image/jpg,image/webp"
                                    multiple
                                    disabled={totalFotoCount >= MAX_FOTOS}
                                    onChange={handleAddPhotos}
                                    className="hidden"
                                    tabIndex={-1}
                                />
                                <button
                                    type="button"
                                    disabled={totalFotoCount >= MAX_FOTOS}
                                    onClick={() => photoInputRef.current?.click()}
                                    className={cn(
                                        'inline-flex items-center gap-2 rounded-xl border border-dashed px-4 py-2.5 text-[11.5px] font-bold transition',
                                        totalFotoCount >= MAX_FOTOS
                                            ? 'cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400 dark:border-white/5 dark:bg-white/[0.02]'
                                            : 'cursor-pointer border-brand-300 bg-white text-brand-700 hover:border-brand-500 hover:bg-brand-50/40 dark:border-brand-400/30 dark:bg-white/5 dark:text-brand-200',
                                    )}
                                >
                                    <UploadCloud className="h-4 w-4" />
                                    <span>
                                        {totalFotoCount >= MAX_FOTOS
                                            ? 'Batas Maksimal 4 Foto Tercapai'
                                            : 'Pilih Foto Dokumentasi (PNG / JPG / WEBP)'}
                                    </span>
                                </button>

                                <label className="flex cursor-pointer items-center gap-2 text-[11.5px] font-semibold text-slate-700 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        checked={tampilkanFotoPdf}
                                        onChange={(e) => setTampilkanFotoPdf(e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                    />
                                    <span>Lampirkan di Halaman 2 PDF Bawaan</span>
                                </label>
                            </div>

                            {totalFotoCount > 0 ? (
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    {existingFotos.map((foto, idx) => (
                                        <div
                                            key={foto.path}
                                            className="flex flex-col gap-2 rounded-2xl border border-slate-200 bg-white p-2.5 shadow-sm dark:border-white/10 dark:bg-slate-900/60"
                                        >
                                            <div className="relative aspect-[4/3] overflow-hidden rounded-xl bg-slate-100 dark:bg-black/30">
                                                <img
                                                    src={foto.url}
                                                    alt={foto.caption || `Dokumentasi ${idx + 1}`}
                                                    className="h-full w-full object-cover"
                                                />
                                                <span className="absolute left-2 top-2 rounded-md bg-slate-900/75 px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-white">
                                                    Foto #{idx + 1}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => handleRemoveExistingFoto(foto.path)}
                                                    className="absolute right-2 top-2 inline-flex h-6 w-6 items-center justify-center rounded-lg bg-rose-600/90 text-white shadow transition hover:bg-rose-700"
                                                    title="Hapus foto ini"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </button>
                                            </div>
                                            <TextInput
                                                type="text"
                                                placeholder={`Keterangan Foto ${idx + 1} (opsional)`}
                                                value={foto.caption}
                                                onChange={(e) =>
                                                    setExistingFotos((prev) =>
                                                        prev.map((item) =>
                                                            item.path === foto.path ? { ...item, caption: e.target.value } : item,
                                                        ),
                                                    )
                                                }
                                                className="!py-1.5 !text-[11px]"
                                            />
                                        </div>
                                    ))}

                                    {newFotos.map((foto, idx) => {
                                        const slotNumber = existingFotos.length + idx + 1;
                                        return (
                                            <div
                                                key={foto.id}
                                                className="flex flex-col gap-2 rounded-2xl border border-dashed border-brand-300 bg-white p-2.5 shadow-sm dark:border-brand-400/40 dark:bg-slate-900/60"
                                            >
                                                <div className="relative aspect-[4/3] overflow-hidden rounded-xl bg-slate-100 dark:bg-black/30">
                                                    <img
                                                        src={foto.previewUrl}
                                                        alt={foto.caption || `Foto Baru ${slotNumber}`}
                                                        className="h-full w-full object-cover"
                                                    />
                                                    <span className="absolute left-2 top-2 rounded-md bg-brand-600 px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-white">
                                                        Baru #{slotNumber}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveNewFoto(foto.id)}
                                                        className="absolute right-2 top-2 inline-flex h-6 w-6 items-center justify-center rounded-lg bg-rose-600/90 text-white shadow transition hover:bg-rose-700"
                                                        title="Batal unggah foto ini"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                                <TextInput
                                                    type="text"
                                                    placeholder={`Keterangan Foto ${slotNumber} (opsional)`}
                                                    value={foto.caption}
                                                    onChange={(e) =>
                                                        setNewFotos((prev) =>
                                                            prev.map((item) =>
                                                                item.id === foto.id ? { ...item, caption: e.target.value } : item,
                                                            ),
                                                        )
                                                    }
                                                    className="!py-1.5 !text-[11px]"
                                                />
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => totalFotoCount < MAX_FOTOS && photoInputRef.current?.click()}
                                    className="flex w-full cursor-pointer flex-col items-center justify-center rounded-2xl border border-dashed border-slate-200 bg-white/70 py-5 text-center transition hover:border-brand-300 hover:bg-white dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-brand-400/30"
                                >
                                    <ImageIcon className="mb-1.5 h-6 w-6 text-slate-300 dark:text-slate-600" />
                                    <p className="text-[11.5px] font-bold text-slate-500 dark:text-slate-400">
                                        Belum ada foto dokumentasi pembayaran dipilih.
                                    </p>
                                    <p className="mt-0.5 text-[10px] text-slate-400 dark:text-slate-500">
                                        Klik untuk memilih foto (maks. 4 foto, 4 MB/foto). Otomatis muncul di halaman 2 PDF bawaan serta tag {'${foto_dokumentasi_1}'} s/d {'${foto_dokumentasi_4}'} pada Template Word.
                                    </p>
                                </button>
                            )}
                        </div>

                        {/* Grup 5: Variabel Kustom Template Word (jika ada) */}
                        {customFormVariables.length > 0 && (
                            <div className={cn(SECTION_CLASS, 'space-y-4')}>
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                    <div className="flex items-center gap-2">
                                        <Sparkles className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                        <div>
                                            <span className={SECTION_TITLE_CLASS}>Variabel Kustom Template Word</span>
                                            <p className="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                                {activeCustomTemplate
                                                    ? `Kolom otomatis dari tag kustom pada template "${activeCustomTemplate.nama}".`
                                                    : 'Kolom otomatis dari tag kustom yang terdeteksi pada template BAP Anda.'}
                                            </p>
                                        </div>
                                    </div>
                                    <StatusBadge tone="info" dot={false}>
                                        {customFormVariables.length} tag kustom
                                    </StatusBadge>
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {customFormVariables.map((field) => (
                                        <div key={field.key} className={field.isLongText ? 'md:col-span-2' : ''}>
                                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-1.5">
                                                <InputLabel htmlFor={`bap-custom-${field.key}`} value={field.label} />
                                                <code className="rounded-md border border-brand-200/70 bg-brand-50/70 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-300">
                                                    {field.tag}
                                                </code>
                                            </div>
                                            {field.isLongText ? (
                                                <textarea
                                                    id={`bap-custom-${field.key}`}
                                                    className={TEXTAREA_CLASS}
                                                    rows={2}
                                                    placeholder={`Masukkan ${field.label.toLowerCase()}...`}
                                                    value={customVariables[field.key] ?? ''}
                                                    onChange={(e) =>
                                                        setCustomVariables((prev) => ({
                                                            ...prev,
                                                            [field.key]: e.target.value,
                                                        }))
                                                    }
                                                />
                                            ) : (
                                                <TextInput
                                                    id={`bap-custom-${field.key}`}
                                                    type="text"
                                                    placeholder={`Masukkan ${field.label.toLowerCase()}...`}
                                                    value={customVariables[field.key] ?? ''}
                                                    onChange={(e) =>
                                                        setCustomVariables((prev) => ({
                                                            ...prev,
                                                            [field.key]: e.target.value,
                                                        }))
                                                    }
                                                />
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Footer */}
                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing || (!isEditing && !data.bku_id)}>
                            {processing ? 'Menyimpan...' : 'Simpan BAP'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
