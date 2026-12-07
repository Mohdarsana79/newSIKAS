import { useEffect, useMemo, useRef, useState } from 'react';
import { format } from 'date-fns';
import Select from 'react-select';
import axios from 'axios';
import {
    Building2,
    Calculator,
    CalendarDays,
    ClipboardList,
    FileText,
    Plus,
    Sparkles,
    Trash2,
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

export interface SpkRincianItem {
    uraian: string;
    spesifikasi: string;
    qty: number;
    satuan: string;
    harga_satuan: number;
    subtotal: number;
}

interface BkuAvailableOption {
    id: number | string;
    tanggal: string;
    uraian: string;
    nominal: number;
    prefill?: {
        tanggal_spk?: string;
        nama_satuan_pendidikan?: string;
        nama_paket?: string;
        uraian_paket?: string;
        sumber_dana?: string;
        keterangan_berlaku?: string;
        waktu_pelaksana?: string;
        waktu_penyelesaian?: string;
        instruksi_penyedia?: string;
        rincian_items?: SpkRincianItem[];
        sub_total?: number;
        dpp_nilai_lain?: number;
        ppn_12?: number;
        dpp_pph?: number;
        total_harga?: number;
        tampilkan_pajak?: boolean;
        auto_hitung_pajak?: boolean;
        pihak_pertama_nama?: string;
        pihak_pertama_nip?: string;
        pihak_pertama_jabatan?: string;
        pihak_pertama_instansi?: string;
        pihak_kedua_nama?: string;
        pihak_kedua_jabatan?: string;
        pihak_kedua_instansi?: string;
    };
}

export interface SpkEditData {
    id: number;
    buku_kas_umum_id?: number | string | null;
    kinerja_buku_kas_umum_id?: number | string | null;
    silpa_buku_kas_umum_id?: number | string | null;
    kinerja_silpa_buku_kas_umum_id?: number | string | null;
    bosda_buku_kas_umum_id?: number | string | null;
    nomor_spk?: string | null;
    tanggal_spk_raw?: string | null;
    tanggal?: string | null;
    nama_satuan_pendidikan?: string | null;
    nama_paket?: string | null;
    uraian_paket?: string | null;
    sumber_dana?: string | null;
    keterangan_berlaku?: string | null;
    waktu_pelaksana_raw?: string | null;
    waktu_penyelesaian_raw?: string | null;
    instruksi_penyedia?: string | null;
    rincian_items?: SpkRincianItem[];
    sub_total?: number;
    dpp_nilai_lain?: number;
    ppn_12?: number;
    dpp_pph?: number;
    total_harga?: number;
    tampilkan_pajak?: boolean;
    auto_hitung_pajak?: boolean;
    pihak_pertama_nama?: string | null;
    pihak_pertama_nip?: string | null;
    pihak_pertama_jabatan?: string | null;
    pihak_pertama_instansi?: string | null;
    pihak_kedua_nama?: string | null;
    pihak_kedua_jabatan?: string | null;
    pihak_kedua_instansi?: string | null;
    custom_variables?: Record<string, unknown> | null;
}

interface ModalFormSpkProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: SpkEditData | null;
    customTemplates?: SpjCustomTemplate[];
    activeCustomTemplate?: SpjCustomTemplate | null;
}

const DEFAULT_KETERANGAN_BERLAKU =
    'SPK ini mulai berlaku efektif terhitung sejak tanggal di tetapkan dan penyelesaian keseluruhan pekerjaan sebagaimana di maksud dalam SPK ini.';
const DEFAULT_INSTRUKSI_PENYEDIA =
    'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang di perintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.';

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

function calculatePmkTaxClient(subTotal: number) {
    const sub = Math.max(0, Math.round(subTotal));
    if (sub <= 0) {
        return { sub_total: 0, dpp_nilai_lain: 0, ppn_12: 0, dpp_pph: 0, total_harga: 0 };
    }
    const dppPphRaw = sub / 1.11;
    const dppNilaiLainRaw = (11 / 12) * dppPphRaw;
    const ppn12Raw = 0.12 * dppNilaiLainRaw;
    return {
        sub_total: sub,
        dpp_nilai_lain: Math.round(dppNilaiLainRaw),
        ppn_12: Math.round(ppn12Raw),
        dpp_pph: Math.round(dppPphRaw),
        total_harga: sub,
    };
}

function angkaTerbilang(num: number): string {
    const clean = Math.round(Math.max(0, num));
    if (clean === 0) return 'Nol Rupiah';
    const satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    const convert = (n: number): string => {
        if (n < 12) return satuan[n];
        if (n < 20) return `${convert(n - 10)} Belas`;
        if (n < 100) return `${convert(Math.floor(n / 10))} Puluh ${convert(n % 10)}`.trim();
        if (n < 200) return `Seratus ${convert(n - 100)}`.trim();
        if (n < 1000) return `${convert(Math.floor(n / 100))} Ratus ${convert(n % 100)}`.trim();
        if (n < 2000) return `Seribu ${convert(n - 1000)}`.trim();
        if (n < 1000000) return `${convert(Math.floor(n / 1000))} Ribu ${convert(n % 1000)}`.trim();
        if (n < 1000000000) return `${convert(Math.floor(n / 1000000))} Juta ${convert(n % 1000000)}`.trim();
        return `${convert(Math.floor(n / 1000000000))} Miliar ${convert(n % 1000000000)}`.trim();
    };
    return `${convert(clean).replace(/\s+/g, ' ').trim()} Rupiah`;
}

export default function ModalFormSpk({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormSpkProps) {
    const vroute = useVariantRoute();
    const modalShellRef = useRef<HTMLDivElement | null>(null);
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

    const [data, setData] = useState({
        bku_id: '',
        nomor_spk: '',
        tanggal_spk: '',
        nama_satuan_pendidikan: '',
        nama_paket: '',
        uraian_paket: '',
        sumber_dana: '',
        keterangan_berlaku: DEFAULT_KETERANGAN_BERLAKU,
        waktu_pelaksana: '',
        waktu_penyelesaian: '',
        instruksi_penyedia: DEFAULT_INSTRUKSI_PENYEDIA,
        pihak_pertama_nama: '',
        pihak_pertama_nip: '',
        pihak_pertama_jabatan: 'Kepala Sekolah',
        pihak_pertama_instansi: '',
        pihak_kedua_nama: '',
        pihak_kedua_jabatan: 'Direktur',
        pihak_kedua_instansi: '',
    });

    const [rincianItems, setRincianItems] = useState<SpkRincianItem[]>([]);
    const [tampilkanPajak, setTampilkanPajak] = useState(true);
    const [autoHitungPajak, setAutoHitungPajak] = useState(true);
    const [taxFields, setTaxFields] = useState({
        dpp_nilai_lain: '0',
        ppn_12: '0',
        dpp_pph: '0',
        total_harga: '0',
    });
    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    const subTotal = useMemo(
        () => rincianItems.reduce((sum, item) => sum + (Number(item.subtotal) || 0), 0),
        [rincianItems],
    );

    useEffect(() => {
        if (!autoHitungPajak) return;
        const computed = calculatePmkTaxClient(subTotal);
        setTaxFields({
            dpp_nilai_lain: String(computed.dpp_nilai_lain),
            ppn_12: String(computed.ppn_12),
            dpp_pph: String(computed.dpp_pph),
            total_harga: String(computed.total_harga),
        });
    }, [subTotal, autoHitungPajak]);

    useEffect(() => {
        if (!show) return;

        if (editData) {
            const bkuId =
                editData.buku_kas_umum_id ||
                editData.kinerja_buku_kas_umum_id ||
                editData.silpa_buku_kas_umum_id ||
                editData.kinerja_silpa_buku_kas_umum_id ||
                editData.bosda_buku_kas_umum_id ||
                '';

            setData({
                bku_id: String(bkuId),
                nomor_spk: editData.nomor_spk || '',
                tanggal_spk: normalizeInitialDate(editData.tanggal_spk_raw, editData.tanggal),
                nama_satuan_pendidikan: editData.nama_satuan_pendidikan || '',
                nama_paket: editData.nama_paket || '',
                uraian_paket: editData.uraian_paket || '',
                sumber_dana: editData.sumber_dana || '',
                keterangan_berlaku: editData.keterangan_berlaku || DEFAULT_KETERANGAN_BERLAKU,
                waktu_pelaksana: normalizeInitialDate(editData.waktu_pelaksana_raw, editData.tanggal),
                waktu_penyelesaian: normalizeInitialDate(editData.waktu_penyelesaian_raw, editData.tanggal),
                instruksi_penyedia: editData.instruksi_penyedia || DEFAULT_INSTRUKSI_PENYEDIA,
                pihak_pertama_nama: editData.pihak_pertama_nama || '',
                pihak_pertama_nip: editData.pihak_pertama_nip || '',
                pihak_pertama_jabatan: editData.pihak_pertama_jabatan || 'Kepala Sekolah',
                pihak_pertama_instansi: editData.pihak_pertama_instansi || editData.nama_satuan_pendidikan || '',
                pihak_kedua_nama: editData.pihak_kedua_nama || '',
                pihak_kedua_jabatan: editData.pihak_kedua_jabatan || 'Direktur',
                pihak_kedua_instansi: editData.pihak_kedua_instansi || '',
            });

            const loadedItems = Array.isArray(editData.rincian_items) ? editData.rincian_items : [];
            setRincianItems(loadedItems);
            setTampilkanPajak(editData.tampilkan_pajak ?? true);
            const autoFlag = editData.auto_hitung_pajak ?? true;
            setAutoHitungPajak(autoFlag);
            setTaxFields({
                dpp_nilai_lain: String(Math.round(Number(editData.dpp_nilai_lain ?? 0))),
                ppn_12: String(Math.round(Number(editData.ppn_12 ?? 0))),
                dpp_pph: String(Math.round(Number(editData.dpp_pph ?? 0))),
                total_harga: String(Math.round(Number(editData.total_harga ?? editData.sub_total ?? 0))),
            });

            const initialCustom: Record<string, string> = {};
            if (editData.custom_variables && typeof editData.custom_variables === 'object') {
                Object.entries(editData.custom_variables).forEach(([k, v]) => {
                    initialCustom[k] = v != null ? String(v) : '';
                });
            }
            setCustomVariables(initialCustom);
        } else {
            setData({
                bku_id: '',
                nomor_spk: '',
                tanggal_spk: '',
                nama_satuan_pendidikan: '',
                nama_paket: '',
                uraian_paket: '',
                sumber_dana: '',
                keterangan_berlaku: DEFAULT_KETERANGAN_BERLAKU,
                waktu_pelaksana: '',
                waktu_penyelesaian: '',
                instruksi_penyedia: DEFAULT_INSTRUKSI_PENYEDIA,
                pihak_pertama_nama: '',
                pihak_pertama_nip: '',
                pihak_pertama_jabatan: 'Kepala Sekolah',
                pihak_pertama_instansi: '',
                pihak_kedua_nama: '',
                pihak_kedua_jabatan: 'Direktur',
                pihak_kedua_instansi: '',
            });
            setRincianItems([]);
            setTampilkanPajak(true);
            setAutoHitungPajak(true);
            setTaxFields({ dpp_nilai_lain: '0', ppn_12: '0', dpp_pph: '0', total_harga: '0' });
            setCustomVariables({});
            setModalTahun(resolvedTahunAnggaran);
            setModalTahap('');
        }
    }, [show, editData, resolvedTahunAnggaran]);

    const bkuAvailableUrl = vroute('api.spk.bku-available');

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
        setData((prev) => ({
            ...prev,
            bku_id: String(id),
            tanggal_spk: p?.tanggal_spk || selected.tanggal || prev.tanggal_spk,
            nama_satuan_pendidikan: p?.nama_satuan_pendidikan || prev.nama_satuan_pendidikan,
            nama_paket: p?.nama_paket || prev.nama_paket,
            uraian_paket: p?.uraian_paket || selected.uraian || prev.uraian_paket,
            sumber_dana: p?.sumber_dana || prev.sumber_dana,
            keterangan_berlaku: p?.keterangan_berlaku || DEFAULT_KETERANGAN_BERLAKU,
            waktu_pelaksana: p?.waktu_pelaksana || p?.tanggal_spk || selected.tanggal || prev.waktu_pelaksana,
            waktu_penyelesaian: p?.waktu_penyelesaian || p?.tanggal_spk || selected.tanggal || prev.waktu_penyelesaian,
            instruksi_penyedia: p?.instruksi_penyedia || DEFAULT_INSTRUKSI_PENYEDIA,
            pihak_pertama_nama: p?.pihak_pertama_nama || prev.pihak_pertama_nama,
            pihak_pertama_nip: p?.pihak_pertama_nip || prev.pihak_pertama_nip,
            pihak_pertama_jabatan: p?.pihak_pertama_jabatan || prev.pihak_pertama_jabatan || 'Kepala Sekolah',
            pihak_pertama_instansi: p?.pihak_pertama_instansi || p?.nama_satuan_pendidikan || prev.pihak_pertama_instansi,
            pihak_kedua_nama: p?.pihak_kedua_nama || prev.pihak_kedua_nama,
            pihak_kedua_jabatan: p?.pihak_kedua_jabatan || prev.pihak_kedua_jabatan,
            pihak_kedua_instansi: p?.pihak_kedua_instansi || prev.pihak_kedua_instansi,
        }));

        if (Array.isArray(p?.rincian_items) && p.rincian_items.length > 0) {
            setRincianItems(p.rincian_items);
        } else {
            const nominalVal = Number(selected.nominal || 0);
            setRincianItems([
                {
                    uraian: selected.uraian || 'Belanja Barang / Jasa',
                    spesifikasi: '',
                    qty: 1,
                    satuan: 'Paket',
                    harga_satuan: nominalVal,
                    subtotal: nominalVal,
                },
            ]);
        }
    };

    const handleUpdateItem = (index: number, field: keyof SpkRincianItem, rawVal: string) => {
        setRincianItems((prev) =>
            prev.map((row, idx) => {
                if (idx !== index) return row;
                const updated = { ...row };
                if (field === 'qty' || field === 'harga_satuan') {
                    const num = Math.max(0, Number(rawVal) || 0);
                    updated[field] = num;
                    updated.subtotal = Math.round(updated.qty * updated.harga_satuan * 100) / 100;
                } else if (field === 'uraian' || field === 'spesifikasi' || field === 'satuan') {
                    updated[field] = rawVal;
                }
                return updated;
            }),
        );
    };

    const handleAddItemRow = () => {
        setRincianItems((prev) => [
            ...prev,
            { uraian: '', spesifikasi: '', qty: 1, satuan: 'Buah', harga_satuan: 0, subtotal: 0 },
        ]);
    };

    const handleRemoveItemRow = (index: number) => {
        setRincianItems((prev) => prev.filter((_, idx) => idx !== index));
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);

        try {
            const storeUrl = vroute('spk.store');
            const bkuFk = storeUrl.includes('bosda')
                ? 'bosda_buku_kas_umum_id'
                : storeUrl.includes('kinerja-silpa')
                  ? 'kinerja_silpa_buku_kas_umum_id'
                  : storeUrl.includes('silpa')
                    ? 'silpa_buku_kas_umum_id'
                    : storeUrl.includes('kinerja')
                      ? 'kinerja_buku_kas_umum_id'
                      : 'buku_kas_umum_id';

            const payload: Record<string, unknown> = {
                ...data,
                rincian_items: rincianItems,
                sub_total: subTotal,
                dpp_nilai_lain: Number(taxFields.dpp_nilai_lain) || 0,
                ppn_12: Number(taxFields.ppn_12) || 0,
                dpp_pph: Number(taxFields.dpp_pph) || 0,
                total_harga: Number(taxFields.total_harga) || subTotal,
                tampilkan_pajak: tampilkanPajak,
                auto_hitung_pajak: autoHitungPajak,
                custom_variables: customVariables,
            };

            if (!editData) {
                payload[bkuFk] = data.bku_id;
            }

            const res = editData
                ? await axios.put<{ success: boolean; message?: string }>(
                      vroute('spk.update', { id: editData.id }),
                      payload,
                  )
                : await axios.post<{ success: boolean; message?: string }>(storeUrl, payload);

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'SPK berhasil disimpan', type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            } else {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Gagal menyimpan SPK', type: 'error' },
                    }),
                );
            }
        } catch (error: unknown) {
            const message = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Terjadi kesalahan saat menyimpan SPK'
                : 'Terjadi kesalahan saat menyimpan SPK';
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
    const totalHargaNumber = Number(taxFields.total_harga) || subTotal;

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            ariaLabelledBy="spk-form-modal-title"
            ariaDescribedBy="spk-form-modal-desc"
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
                                : 'bg-pastel-sky/75 dark:bg-sky-500/15',
                        )}
                    />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'sky'} size="md">
                            <ClipboardList />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="spk-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit Surat Perintah Kerja (SPK)' : 'Buat SPK Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'info'} dot={false}>
                                    {isEditing ? 'Mode Ubah' : 'Baru'}
                                </StatusBadge>
                            </div>
                            <p
                                id="spk-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Lengkapi Surat Perintah Kerja, spesifikasi rincian pekerjaan, dan perhitungan pajak PMK 131/2024.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal SPK"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        {/* Grup 1: Pemilihan BKU & Identitas Paket SPK */}
                        <div className={cn(SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <CalendarDays className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                <span className={SECTION_TITLE_CLASS}>Transaksi BKU &amp; Identitas Paket SPK</span>
                            </div>

                            {!isEditing && (
                                <div className="space-y-3 rounded-2xl border border-brand-200/70 bg-white p-3.5 dark:border-brand-400/20 dark:bg-white/[0.02]">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="spk-tahun" value="Filter Tahun Anggaran" />
                                            <Select<SelectOption, false>
                                                inputId="spk-tahun"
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
                                            <InputLabel htmlFor="spk-tahap" value="Filter Tahap" />
                                            <Select<SelectOption, false>
                                                inputId="spk-tahap"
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
                                        <InputLabel value="Pilih Transaksi BKU (Otomatis Mengisi Paket, Penyedia & Rincian)" required />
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
                                                      ? 'Semua transaksi BKU sudah dibuatkan SPK'
                                                      : 'Cari & pilih transaksi BKU...'
                                            }
                                        />
                                    </div>
                                </div>
                            )}

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="spk-nomor" value="Nomor SPK" />
                                    <TextInput
                                        id="spk-nomor"
                                        type="text"
                                        placeholder="007.SPK/IHCS-BOSDA/IX/2026"
                                        value={data.nomor_spk}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_spk: e.target.value }))}
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="spk-tanggal" value="Tanggal SPK" />
                                    <DatePicker
                                        id="spk-tanggal"
                                        value={data.tanggal_spk}
                                        onChange={(date) =>
                                            setData((p) => ({
                                                ...p,
                                                tanggal_spk: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="spk-sumber-dana" value="Sumber Dana" />
                                    <TextInput
                                        id="spk-sumber-dana"
                                        type="text"
                                        placeholder="BOS Daerah / BOSP Reguler"
                                        value={data.sumber_dana}
                                        onChange={(e) => setData((p) => ({ ...p, sumber_dana: e.target.value }))}
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <InputLabel value="Nama Satuan Pendidikan" />
                                    <TextInput
                                        type="text"
                                        value={data.nama_satuan_pendidikan}
                                        onChange={(e) => setData((p) => ({ ...p, nama_satuan_pendidikan: e.target.value }))}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Nama Paket (Program / Kegiatan)" />
                                    <TextInput
                                        type="text"
                                        placeholder="Pengelolaan Pendidikan Sekolah Menengah"
                                        value={data.nama_paket}
                                        onChange={(e) => setData((p) => ({ ...p, nama_paket: e.target.value }))}
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <InputLabel value="Uraian Paket Pekerjaan" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: Materai 10.000"
                                        value={data.uraian_paket}
                                        onChange={(e) => setData((p) => ({ ...p, uraian_paket: e.target.value }))}
                                    />
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Waktu Pelaksana Kegiatan" />
                                        <DatePicker
                                            value={data.waktu_pelaksana}
                                            onChange={(date) =>
                                                setData((p) => ({
                                                    ...p,
                                                    waktu_pelaksana: date ? format(date, 'yyyy-MM-dd') : '',
                                                }))
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Waktu Penyelesaian Kegiatan" />
                                        <DatePicker
                                            value={data.waktu_penyelesaian}
                                            onChange={(date) =>
                                                setData((p) => ({
                                                    ...p,
                                                    waktu_penyelesaian: date ? format(date, 'yyyy-MM-dd') : '',
                                                }))
                                            }
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <InputLabel value="Keterangan Masa Berlaku SPK" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        value={data.keterangan_berlaku}
                                        onChange={(e) => setData((p) => ({ ...p, keterangan_berlaku: e.target.value }))}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Instruksi Kepada Penyedia" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        value={data.instruksi_penyedia}
                                        onChange={(e) => setData((p) => ({ ...p, instruksi_penyedia: e.target.value }))}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Grup 2: Rincian Pekerjaan (Editable Table) */}
                        <div className={cn(SECTION_CLASS, 'space-y-3')}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <FileText className="h-3.5 w-3.5 text-sky-500" />
                                    <span className={SECTION_TITLE_CLASS}>Rincian Pekerjaan &amp; Spesifikasi</span>
                                </div>
                                <button
                                    type="button"
                                    onClick={handleAddItemRow}
                                    className="inline-flex items-center gap-1 rounded-xl border border-brand-200 bg-white px-3 py-1.5 text-[11px] font-bold text-brand-700 shadow-sm transition hover:bg-brand-50 dark:border-brand-400/30 dark:bg-white/5 dark:text-brand-200"
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    Tambah Baris
                                </button>
                            </div>

                            <div className="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white dark:border-white/10 dark:bg-slate-900/50">
                                <table className="min-w-full text-[11.5px]">
                                    <thead>
                                        <tr className="border-b border-slate-100 bg-slate-50/80 text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:border-white/5 dark:bg-white/[0.03] dark:text-slate-400">
                                            <th className="w-8 px-2 py-2.5 text-center">No</th>
                                            <th className="min-w-[160px] px-2 py-2.5 text-left">Uraian Barang / Jasa</th>
                                            <th className="min-w-[130px] px-2 py-2.5 text-left">Spesifikasi</th>
                                            <th className="w-20 px-2 py-2.5 text-right">QTY</th>
                                            <th className="w-24 px-2 py-2.5 text-left">Satuan</th>
                                            <th className="w-32 px-2 py-2.5 text-right">Harga Satuan</th>
                                            <th className="w-32 px-2 py-2.5 text-right">Sub Total</th>
                                            <th className="w-10 px-2 py-2.5 text-center"></th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                        {rincianItems.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="px-4 py-4 text-center text-[11px] text-slate-400">
                                                    Pilih transaksi BKU di atas atau klik Tambah Baris untuk mengisi rincian pekerjaan.
                                                </td>
                                            </tr>
                                        ) : (
                                            rincianItems.map((item, idx) => (
                                                <tr key={idx}>
                                                    <td className="px-2 py-2 text-center font-mono font-bold text-slate-500">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="px-1.5 py-1.5">
                                                        <TextInput
                                                            type="text"
                                                            placeholder="Uraian barang/jasa"
                                                            value={item.uraian}
                                                            onChange={(e) => handleUpdateItem(idx, 'uraian', e.target.value)}
                                                            className="!py-1.5 !text-[11px]"
                                                        />
                                                    </td>
                                                    <td className="px-1.5 py-1.5">
                                                        <TextInput
                                                            type="text"
                                                            placeholder="Contoh: 10000 / Merk"
                                                            value={item.spesifikasi}
                                                            onChange={(e) => handleUpdateItem(idx, 'spesifikasi', e.target.value)}
                                                            className="!py-1.5 !text-[11px]"
                                                        />
                                                    </td>
                                                    <td className="px-1.5 py-1.5">
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            step="any"
                                                            value={item.qty}
                                                            onChange={(e) => handleUpdateItem(idx, 'qty', e.target.value)}
                                                            className="!py-1.5 text-right !text-[11px]"
                                                        />
                                                    </td>
                                                    <td className="px-1.5 py-1.5">
                                                        <TextInput
                                                            type="text"
                                                            placeholder="Buah"
                                                            value={item.satuan}
                                                            onChange={(e) => handleUpdateItem(idx, 'satuan', e.target.value)}
                                                            className="!py-1.5 !text-[11px]"
                                                        />
                                                    </td>
                                                    <td className="px-1.5 py-1.5">
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            step="any"
                                                            value={item.harga_satuan}
                                                            onChange={(e) => handleUpdateItem(idx, 'harga_satuan', e.target.value)}
                                                            className="!py-1.5 text-right !text-[11px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-1.5 text-right font-mono text-[11px] font-bold text-slate-800 dark:text-slate-200">
                                                        {formatRupiahDisplay(item.subtotal)}
                                                    </td>
                                                    <td className="px-1.5 py-1.5 text-center">
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRemoveItemRow(idx)}
                                                            className="inline-flex h-7 w-7 items-center justify-center rounded-lg text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-500/10"
                                                            title="Hapus baris"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Grup 3: Kalkulasi Pajak PMK 131/2024 & Terbilang */}
                        <div className={cn(SECTION_CLASS, 'space-y-4')}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <Calculator className="h-3.5 w-3.5 text-emerald-500" />
                                    <span className={SECTION_TITLE_CLASS}>Rekapitulasi Harga &amp; Pajak (PMK 131/2024)</span>
                                </div>
                                <div className="flex flex-wrap items-center gap-4">
                                    <label className="flex cursor-pointer items-center gap-2 text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                        <input
                                            type="checkbox"
                                            checked={autoHitungPajak}
                                            onChange={(e) => setAutoHitungPajak(e.target.checked)}
                                            className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                        />
                                        <span>Hitung Pajak Otomatis (PMK 131/2024)</span>
                                    </label>
                                    <label className="flex cursor-pointer items-center gap-2 text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                        <input
                                            type="checkbox"
                                            checked={tampilkanPajak}
                                            onChange={(e) => setTampilkanPajak(e.target.checked)}
                                            className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-lime-400"
                                        />
                                        <span>Tampilkan Rincian Pajak di PDF</span>
                                    </label>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <div>
                                    <InputLabel value="SUB TOTAL" />
                                    <div className="rounded-xl border border-slate-200/90 bg-white px-3 py-2.5 font-mono text-[12px] font-extrabold text-slate-900 dark:border-white/10 dark:bg-white/5 dark:text-white">
                                        {formatRupiahDisplay(subTotal)}
                                    </div>
                                </div>
                                <div>
                                    <InputLabel value="DPP Nilai Lain" />
                                    <TextInput
                                        type="number"
                                        min="0"
                                        readOnly={autoHitungPajak}
                                        value={taxFields.dpp_nilai_lain}
                                        onChange={(e) => setTaxFields((p) => ({ ...p, dpp_nilai_lain: e.target.value }))}
                                        className={autoHitungPajak ? 'bg-slate-100/80 dark:bg-white/[0.03]' : ''}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="PPN 12%" />
                                    <TextInput
                                        type="number"
                                        min="0"
                                        readOnly={autoHitungPajak}
                                        value={taxFields.ppn_12}
                                        onChange={(e) => setTaxFields((p) => ({ ...p, ppn_12: e.target.value }))}
                                        className={autoHitungPajak ? 'bg-slate-100/80 dark:bg-white/[0.03]' : ''}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="DPP PPH" />
                                    <TextInput
                                        type="number"
                                        min="0"
                                        readOnly={autoHitungPajak}
                                        value={taxFields.dpp_pph}
                                        onChange={(e) => setTaxFields((p) => ({ ...p, dpp_pph: e.target.value }))}
                                        className={autoHitungPajak ? 'bg-slate-100/80 dark:bg-white/[0.03]' : ''}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Total Harga" />
                                    <TextInput
                                        type="number"
                                        min="0"
                                        readOnly={autoHitungPajak}
                                        value={taxFields.total_harga}
                                        onChange={(e) => setTaxFields((p) => ({ ...p, total_harga: e.target.value }))}
                                        className={cn(
                                            'font-extrabold',
                                            autoHitungPajak ? 'bg-slate-100/80 dark:bg-white/[0.03]' : '',
                                        )}
                                    />
                                </div>
                            </div>

                            <div className="rounded-xl border border-emerald-200/70 bg-emerald-50/50 px-3.5 py-2 text-[11.5px] font-bold italic text-emerald-900 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-200">
                                Terbilang: ( {angkaTerbilang(totalHargaNumber)} )
                            </div>
                        </div>

                        {/* Grup 4: Pihak Pertama & Pihak Kedua */}
                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <div className={cn(SECTION_CLASS, 'space-y-3')}>
                                <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2 dark:border-white/10">
                                    <User className="h-3.5 w-3.5 text-brand-500" />
                                    <span className={SECTION_TITLE_CLASS}>1. Kuasa Pengguna Anggaran (Sekolah)</span>
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Nama Kepala Sekolah" />
                                        <TextInput
                                            type="text"
                                            value={data.pihak_pertama_nama}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_nama: e.target.value }))}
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
                                    <InputLabel value="Atas Nama Sekolah / Instansi" />
                                    <TextInput
                                        type="text"
                                        value={data.pihak_pertama_instansi}
                                        onChange={(e) => setData((p) => ({ ...p, pihak_pertama_instansi: e.target.value }))}
                                    />
                                </div>
                            </div>

                            <div className={cn(SECTION_CLASS, 'space-y-3')}>
                                <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2 dark:border-white/10">
                                    <Building2 className="h-3.5 w-3.5 text-amber-500" />
                                    <span className={SECTION_TITLE_CLASS}>2. Penyedia (Pelaksana Pekerjaan)</span>
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Nama Penanggung Jawab" />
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
                            </div>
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
                                                    : 'Kolom otomatis dari tag kustom yang terdeteksi pada template SPK Anda.'}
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
                                                <InputLabel htmlFor={`spk-custom-${field.key}`} value={field.label} />
                                                <code className="rounded-md border border-brand-200/70 bg-brand-50/70 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-300">
                                                    {field.tag}
                                                </code>
                                            </div>
                                            {field.isLongText ? (
                                                <textarea
                                                    id={`spk-custom-${field.key}`}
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
                                                    id={`spk-custom-${field.key}`}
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
                            {processing ? 'Menyimpan...' : 'Simpan SPK'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
