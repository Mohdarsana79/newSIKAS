import { useEffect, useMemo, useState } from 'react';
import Select from 'react-select';
import axios from 'axios';
import { format } from 'date-fns';
import {
    Building2,
    CalendarDays,
    FileText,
    Layers,
    ScrollText,
    Sparkles,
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

interface BkuAvailableOption {
    id: number | string;
    tanggal: string;
    uraian: string;
    nominal: number;
    pihak_kesatu_nama?: string;
    pihak_kesatu_nip?: string | null;
    pihak_kesatu_instansi?: string;
    pihak_kesatu_alamat?: string;
    pihak_kedua_nama_perusahaan?: string;
    pihak_kedua_alamat?: string;
}

export interface SuratPesananEditData {
    id: number;
    buku_kas_umum_id?: number | string | null;
    kinerja_buku_kas_umum_id?: number | string | null;
    silpa_buku_kas_umum_id?: number | string | null;
    kinerja_silpa_buku_kas_umum_id?: number | string | null;
    bosda_buku_kas_umum_id?: number | string | null;
    nomor_sp?: string | null;
    tanggal_sp_raw?: string | null;
    tanggal?: string | null;
    pihak_kesatu_nama?: string | null;
    pihak_kesatu_nip?: string | null;
    pihak_kesatu_jabatan?: string | null;
    pihak_kesatu_instansi?: string | null;
    pihak_kesatu_alamat?: string | null;
    pihak_kedua_nama_perusahaan?: string | null;
    pihak_kedua_penanggung_jawab?: string | null;
    pihak_kedua_alamat?: string | null;
    pihak_kedua_npwp?: string | null;
    pihak_kedua_platform?: string | null;
    waktu_pengiriman?: string | null;
    kondisi_barang?: string | null;
    ketentuan_pembayaran?: string | null;
    sumber_dana?: string | null;
    custom_variables?: Record<string, unknown> | null;
}

interface ModalFormSuratPesananProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: SuratPesananEditData | null;
    customTemplates?: SpjCustomTemplate[];
    activeCustomTemplate?: SpjCustomTemplate | null;
}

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

/** Normalisasi tanggal mentah backend (Y-m-d atau d/m/Y) ke yyyy-MM-dd untuk DatePicker. */
function normalizeInitialDate(
    source: { tanggal_sp_raw?: string | null; tanggal?: string | null } | null,
): string {
    if (!source) return '';
    if (source.tanggal_sp_raw) {
        return source.tanggal_sp_raw.split(/[ T]/)[0];
    }
    if (source.tanggal) {
        const slashMatch = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(source.tanggal);
        if (slashMatch) {
            const [, d, m, y] = slashMatch;
            return `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}`;
        }
        return source.tanggal.split(/[ T]/)[0];
    }
    return '';
}

export default function ModalFormSuratPesanan({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormSuratPesananProps) {
    const vroute = useVariantRoute();
    const [bkuOptions, setBkuOptions] = useState<BkuAvailableOption[]>([]);
    const [loadingBku, setLoadingBku] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [modalTahun, setModalTahun] = useState('');
    const [modalTahap, setModalTahap] = useState('');
    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    // Index.tsx dapat mengirim selectedYear sebagai ID penganggaran ("3") maupun tahun_anggaran ("2025")
    const resolvedTahunAnggaran = useMemo(() => {
        if (!tahun) return '';
        const matched = years.find(
            (y) => String(y.id) === String(tahun) || String(y.tahun_anggaran) === String(tahun),
        );
        return matched ? String(matched.tahun_anggaran) : String(tahun);
    }, [tahun, years]);

    const [data, setData] = useState({
        bku_id: '',
        nomor_sp: '',
        tanggal_sp: '',
        pihak_kesatu_nama: '',
        pihak_kesatu_nip: '',
        pihak_kesatu_jabatan: '',
        pihak_kesatu_instansi: '',
        pihak_kesatu_alamat: '',
        pihak_kedua_nama_perusahaan: '',
        pihak_kedua_penanggung_jawab: '',
        pihak_kedua_alamat: '',
        pihak_kedua_npwp: '',
        pihak_kedua_platform: '',
        waktu_pengiriman: '',
        kondisi_barang: '',
        ketentuan_pembayaran: '',
        sumber_dana: '',
    });

    useEffect(() => {
        if (!show) return;

        if (editData) {
            const bkuFk =
                editData.bosda_buku_kas_umum_id ||
                editData.kinerja_silpa_buku_kas_umum_id ||
                editData.silpa_buku_kas_umum_id ||
                editData.kinerja_buku_kas_umum_id ||
                editData.buku_kas_umum_id;

            setData({
                bku_id: bkuFk ? String(bkuFk) : '',
                nomor_sp: editData.nomor_sp || '',
                tanggal_sp: normalizeInitialDate(editData),
                pihak_kesatu_nama: editData.pihak_kesatu_nama || '',
                pihak_kesatu_nip: editData.pihak_kesatu_nip || '',
                pihak_kesatu_jabatan: editData.pihak_kesatu_jabatan || '',
                pihak_kesatu_instansi: editData.pihak_kesatu_instansi || '',
                pihak_kesatu_alamat: editData.pihak_kesatu_alamat || '',
                pihak_kedua_nama_perusahaan: editData.pihak_kedua_nama_perusahaan || '',
                pihak_kedua_penanggung_jawab: editData.pihak_kedua_penanggung_jawab || '',
                pihak_kedua_alamat: editData.pihak_kedua_alamat || '',
                pihak_kedua_npwp: editData.pihak_kedua_npwp || '',
                pihak_kedua_platform: editData.pihak_kedua_platform || '',
                waktu_pengiriman: editData.waktu_pengiriman || '',
                kondisi_barang: editData.kondisi_barang || '',
                ketentuan_pembayaran: editData.ketentuan_pembayaran || '',
                sumber_dana: editData.sumber_dana || '',
            });
            const initialCustom: Record<string, string> = {};
            if (editData.custom_variables && typeof editData.custom_variables === 'object') {
                Object.entries(editData.custom_variables).forEach(([k, v]) => {
                    initialCustom[k] = v != null ? String(v) : '';
                });
            }
            setCustomVariables(initialCustom);
        } else {
            const tahunLabel = resolvedTahunAnggaran || String(new Date().getFullYear());
            setData({
                bku_id: '',
                nomor_sp: '',
                tanggal_sp: '',
                pihak_kesatu_nama: '',
                pihak_kesatu_nip: '',
                pihak_kesatu_jabatan: 'Kepala Sekolah',
                pihak_kesatu_instansi: 'Sekolah',
                pihak_kesatu_alamat: '',
                pihak_kedua_nama_perusahaan: '',
                pihak_kedua_penanggung_jawab: 'Pimpinan',
                pihak_kedua_alamat: '',
                pihak_kedua_npwp: '',
                pihak_kedua_platform: '',
                waktu_pengiriman:
                    'Barang harus dikirimkan selambat-lambatnya setelah Surat Pesanan ini disetujui.',
                kondisi_barang:
                    'Barang yang dikirim harus dalam keadaan baru, tidak cacat, dan sesuai dengan spesifikasi yang tertera. PIHAK KESATU berhak menolak barang yang tidak sesuai.',
                ketentuan_pembayaran:
                    'Pembayaran akan ditransfer ke rekening PIHAK KEDUA setelah seluruh barang diterima dengan baik yang dibuktikan dengan penandatanganan Berita Acara Serah Terima (BAST).',
                sumber_dana:
                    `Pembiayaan pengadaan barang ini dibebankan pada dana Bantuan Operasional Satuan Pendidikan (BOSP) Tahun Anggaran ${tahunLabel}.`,
            });
            setCustomVariables({});
            setModalTahun(resolvedTahunAnggaran);
            setModalTahap('');
        }
    }, [show, editData, resolvedTahunAnggaran]);

    const bkuAvailableUrl = vroute('api.surat-pesanan.bku-available');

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
        if (selected) {
            setData((prev) => ({
                ...prev,
                bku_id: id.toString(),
                tanggal_sp: normalizeInitialDate({ tanggal: selected.tanggal }),
                pihak_kesatu_nama: selected.pihak_kesatu_nama || '',
                pihak_kesatu_nip: selected.pihak_kesatu_nip ?? '',
                pihak_kesatu_instansi: selected.pihak_kesatu_instansi || '',
                pihak_kesatu_alamat: selected.pihak_kesatu_alamat || '',
                pihak_kedua_nama_perusahaan: selected.pihak_kedua_nama_perusahaan || '',
                pihak_kedua_alamat: selected.pihak_kedua_alamat || '',
            }));
        } else {
            setData((prev) => ({ ...prev, bku_id: id.toString() }));
        }
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        try {
            const storeUrl = vroute('surat-pesanan.store');
            const bkuFk = storeUrl.includes('bosda')
                ? 'bosda_buku_kas_umum_id'
                : storeUrl.includes('kinerja-silpa')
                  ? 'kinerja_silpa_buku_kas_umum_id'
                  : storeUrl.includes('silpa')
                    ? 'silpa_buku_kas_umum_id'
                    : storeUrl.includes('kinerja')
                      ? 'kinerja_buku_kas_umum_id'
                      : 'buku_kas_umum_id';

            const payload = {
                ...data,
                [bkuFk]: data.bku_id,
                custom_variables: customVariables,
            };

            const res = editData
                ? await axios.put<{ success: boolean; message?: string }>(
                      vroute('surat-pesanan.update', { id: editData.id }),
                      payload,
                  )
                : await axios.post<{ success: boolean; message?: string }>(storeUrl, payload);

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Berhasil disimpan', type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            } else {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: {
                            message: res.data.message || 'Gagal menyimpan Surat Pesanan',
                            type: 'error',
                        },
                    }),
                );
            }
        } catch (error: unknown) {
            const message = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Terjadi kesalahan'
                : 'Terjadi kesalahan';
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
            ariaLabelledBy="sp-form-modal-title"
            ariaDescribedBy="sp-form-modal-desc"
        >
            <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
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
                                    id="sp-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit Surat Pesanan' : 'Tambah Surat Pesanan Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'lime'} dot={false}>
                                    {isEditing ? 'Edit Data' : 'Tambah Data'}
                                </StatusBadge>
                            </div>
                            <p
                                id="sp-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400"
                            >
                                Lengkapi data surat pesanan pengadaan barang, pihak terkait, serta syarat dan ketentuan.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        title="Tutup"
                        aria-label="Tutup"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5 pb-8">
                        {/* Transaksi BKU (hanya saat Tambah Baru) */}
                        {!isEditing && (
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <Layers className="h-3.5 w-3.5 text-sky" />
                                    <p className={SECTION_TITLE_CLASS}>Transaksi BKU</p>
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div>
                                        <InputLabel htmlFor="sp-tahun" value="Tahun Anggaran" className="mb-1.5" />
                                        <Select<SelectOption, false>
                                            inputId="sp-tahun"
                                            unstyled
                                            isSearchable
                                            isClearable={false}
                                            menuPlacement="bottom"
                                            options={tahunOptions}
                                            value={
                                                tahunOptions.find((opt) => opt.value === String(modalTahun)) ?? null
                                            }
                                            onChange={(opt) => setModalTahun(opt ? opt.value : '')}
                                            classNames={BAST_SELECT_CLASS_NAMES}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="sp-tahap" value="Tahap" className="mb-1.5" />
                                        <Select<SelectOption, false>
                                            inputId="sp-tahap"
                                            unstyled
                                            isSearchable={false}
                                            isClearable={false}
                                            menuPlacement="bottom"
                                            options={TAHAP_OPTIONS}
                                            value={TAHAP_OPTIONS.find((opt) => opt.value === modalTahap) ?? null}
                                            onChange={(opt) => setModalTahap(opt ? opt.value : '')}
                                            classNames={BAST_SELECT_CLASS_NAMES}
                                        />
                                    </div>
                                </div>

                                <div className="mt-4">
                                    <InputLabel className="mb-1.5">
                                        Pilih Transaksi (BKU) <span className="text-rose-500">*</span>
                                    </InputLabel>
                                    <SearchableSelect
                                        value={data.bku_id}
                                        onChange={handleBkuChange}
                                        options={bkuOptions.map((b) => ({
                                            ...b,
                                            nominal_formatted: 'Rp ' + b.nominal.toLocaleString('id-ID'),
                                        }))}
                                        searchFields={['tanggal', 'uraian', 'nominal_formatted']}
                                        displayColumns={[
                                            { header: 'Tanggal', field: 'tanggal', width: 'w-24 flex-none' },
                                            { header: 'Anggaran', field: 'nominal_formatted', width: 'w-32 flex-none' },
                                            { header: 'Uraian BKU', field: 'uraian', width: 'flex-1' },
                                        ]}
                                        labelRenderer={(opt) =>
                                            `${opt.tanggal} - ${opt.nominal_formatted} - ${opt.uraian}`
                                        }
                                        placeholder="-- Cari Transaksi --"
                                    />
                                    {loadingBku && (
                                        <p className="mt-1.5 text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                                            Memuat transaksi BKU...
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Identitas Surat Pesanan */}
                        <div className={SECTION_CLASS}>
                            <div className="mb-3.5 flex items-center gap-2">
                                <CalendarDays className="h-3.5 w-3.5 text-lime-600 dark:text-lime-400" />
                                <p className={SECTION_TITLE_CLASS}>Identitas Surat Pesanan</p>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="sp-nomor" value="Nomor Surat Pesanan" className="mb-1.5" />
                                    <TextInput
                                        id="sp-nomor"
                                        type="text"
                                        value={data.nomor_sp}
                                        onChange={(e) => setData((prev) => ({ ...prev, nomor_sp: e.target.value }))}
                                        placeholder="Masukkan nomor (opsional)"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sp-tanggal" value="Tanggal Surat Pesanan" className="mb-1.5" />
                                    <DatePicker
                                        id="sp-tanggal"
                                        value={data.tanggal_sp}
                                        onChange={(date) =>
                                            setData((prev) => ({
                                                ...prev,
                                                tanggal_sp: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                        placeholder="Pilih tanggal surat pesanan"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Pihak Kesatu & Pihak Kedua */}
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <User className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                    <p className={SECTION_TITLE_CLASS}>Pihak Kesatu (Sekolah / Pemesan)</p>
                                </div>

                                <div className="space-y-3.5">
                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="sp-p1-nama">Nama</InputLabel>
                                            <TextInput
                                                id="sp-p1-nama"
                                                type="text"
                                                value={data.pihak_kesatu_nama}
                                                onChange={(e) =>
                                                    setData((prev) => ({ ...prev, pihak_kesatu_nama: e.target.value }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="sp-p1-nip">NIP (Opsional)</InputLabel>
                                            <TextInput
                                                id="sp-p1-nip"
                                                type="text"
                                                value={data.pihak_kesatu_nip}
                                                onChange={(e) =>
                                                    setData((prev) => ({ ...prev, pihak_kesatu_nip: e.target.value }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="sp-p1-jabatan">Jabatan</InputLabel>
                                            <TextInput
                                                id="sp-p1-jabatan"
                                                type="text"
                                                value={data.pihak_kesatu_jabatan}
                                                onChange={(e) =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        pihak_kesatu_jabatan: e.target.value,
                                                    }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="sp-p1-instansi">Instansi / Sekolah</InputLabel>
                                            <TextInput
                                                id="sp-p1-instansi"
                                                type="text"
                                                value={data.pihak_kesatu_instansi}
                                                onChange={(e) =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        pihak_kesatu_instansi: e.target.value,
                                                    }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="sp-p1-alamat">Alamat</InputLabel>
                                        <textarea
                                            id="sp-p1-alamat"
                                            className={TEXTAREA_CLASS}
                                            rows={2}
                                            value={data.pihak_kesatu_alamat}
                                            onChange={(e) =>
                                                setData((prev) => ({ ...prev, pihak_kesatu_alamat: e.target.value }))
                                            }
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <Building2 className="h-3.5 w-3.5 text-mint" />
                                    <p className={SECTION_TITLE_CLASS}>Pihak Kedua (Toko / Penyedia)</p>
                                </div>

                                <div className="space-y-3.5">
                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="sp-p2-perusahaan">Nama Perusahaan / Toko</InputLabel>
                                            <TextInput
                                                id="sp-p2-perusahaan"
                                                type="text"
                                                value={data.pihak_kedua_nama_perusahaan}
                                                onChange={(e) =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        pihak_kedua_nama_perusahaan: e.target.value,
                                                    }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="sp-p2-pj">Penanggung Jawab / Pemilik</InputLabel>
                                            <TextInput
                                                id="sp-p2-pj"
                                                type="text"
                                                value={data.pihak_kedua_penanggung_jawab}
                                                onChange={(e) =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        pihak_kedua_penanggung_jawab: e.target.value,
                                                    }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="sp-p2-npwp">NPWP (Opsional)</InputLabel>
                                            <TextInput
                                                id="sp-p2-npwp"
                                                type="text"
                                                value={data.pihak_kedua_npwp}
                                                onChange={(e) =>
                                                    setData((prev) => ({ ...prev, pihak_kedua_npwp: e.target.value }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="sp-p2-platform">Platform (SIPLah, dll) - Opsional</InputLabel>
                                            <TextInput
                                                id="sp-p2-platform"
                                                type="text"
                                                value={data.pihak_kedua_platform}
                                                onChange={(e) =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        pihak_kedua_platform: e.target.value,
                                                    }))
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="sp-p2-alamat">Alamat Toko</InputLabel>
                                        <textarea
                                            id="sp-p2-alamat"
                                            className={TEXTAREA_CLASS}
                                            rows={2}
                                            value={data.pihak_kedua_alamat}
                                            onChange={(e) =>
                                                setData((prev) => ({ ...prev, pihak_kedua_alamat: e.target.value }))
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Syarat dan Ketentuan */}
                        <div className={SECTION_CLASS}>
                            <div className="mb-3.5 flex items-center gap-2">
                                <ScrollText className="h-3.5 w-3.5 text-amber-500 dark:text-amber-400" />
                                <p className={SECTION_TITLE_CLASS}>Syarat dan Ketentuan</p>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div>
                                    <InputLabel htmlFor="sp-waktu-pengiriman">Waktu Pengiriman</InputLabel>
                                    <textarea
                                        id="sp-waktu-pengiriman"
                                        className={TEXTAREA_CLASS}
                                        rows={2}
                                        value={data.waktu_pengiriman}
                                        onChange={(e) =>
                                            setData((prev) => ({ ...prev, waktu_pengiriman: e.target.value }))
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sp-kondisi-barang">Kondisi Barang</InputLabel>
                                    <textarea
                                        id="sp-kondisi-barang"
                                        className={TEXTAREA_CLASS}
                                        rows={2}
                                        value={data.kondisi_barang}
                                        onChange={(e) =>
                                            setData((prev) => ({ ...prev, kondisi_barang: e.target.value }))
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sp-ketentuan-pembayaran">Ketentuan Pembayaran</InputLabel>
                                    <textarea
                                        id="sp-ketentuan-pembayaran"
                                        className={TEXTAREA_CLASS}
                                        rows={2}
                                        value={data.ketentuan_pembayaran}
                                        onChange={(e) =>
                                            setData((prev) => ({ ...prev, ketentuan_pembayaran: e.target.value }))
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sp-sumber-dana">Sumber Dana</InputLabel>
                                    <textarea
                                        id="sp-sumber-dana"
                                        className={TEXTAREA_CLASS}
                                        rows={2}
                                        value={data.sumber_dana}
                                        onChange={(e) =>
                                            setData((prev) => ({ ...prev, sumber_dana: e.target.value }))
                                        }
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Variabel Tambahan (Template Kustom) */}
                        {customFormVariables.length > 0 && (
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Sparkles className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                        <div>
                                            <p className={SECTION_TITLE_CLASS}>
                                                Variabel Tambahan (Template Kustom)
                                            </p>
                                            <p className="mt-0.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                                {activeCustomTemplate
                                                    ? `Kolom otomatis dari tag kustom pada template "${activeCustomTemplate.nama}".`
                                                    : 'Kolom otomatis dari tag kustom yang terdeteksi pada template Surat Pesanan Anda.'}
                                            </p>
                                        </div>
                                    </div>
                                    <StatusBadge tone="info" dot={false}>
                                        {customFormVariables.length} tag kustom
                                    </StatusBadge>
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {customFormVariables.map((field) => (
                                        <div
                                            key={field.key}
                                            className={field.isLongText ? 'md:col-span-2' : ''}
                                        >
                                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-1.5">
                                                <InputLabel htmlFor={`sp-custom-${field.key}`} value={field.label} />
                                                <div className="flex items-center gap-1.5">
                                                    {!activeCustomTemplate && field.templateNames.length > 0 && (
                                                        <span className="truncate text-[9.5px] font-semibold text-slate-400 dark:text-slate-500">
                                                            {field.templateNames.join(', ')}
                                                        </span>
                                                    )}
                                                    <code className="rounded-md border border-brand-200/70 bg-brand-50/70 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-300">
                                                        {field.tag}
                                                    </code>
                                                </div>
                                            </div>

                                            {field.isLongText ? (
                                                <textarea
                                                    id={`sp-custom-${field.key}`}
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
                                                    id={`sp-custom-${field.key}`}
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

                    {/* Footer Neo-Bento */}
                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing || (!isEditing && !data.bku_id)}>
                            {processing ? 'Menyimpan...' : 'Simpan Surat Pesanan'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
