import { useEffect, useMemo, useState } from 'react';
import Select from 'react-select';
import axios from 'axios';
import { format } from 'date-fns';
import { CalendarDays, FileText, Layers, Plus, Receipt, Sparkles, Trash2, User, UserCheck, X } from 'lucide-react';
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
import { BAST_SELECT_CLASS_NAMES, SelectOption } from './bastModalTheme';

interface ModalFormBastProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: any | null;
    customTemplates?: SpjCustomTemplate[];
    activeCustomTemplate?: SpjCustomTemplate | null;
}

const TEXTAREA_CLASS =
    'mt-1 block w-full rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

const SECTION_CLASS =
    'rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]';

const SECTION_TITLE_CLASS =
    'text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400';

const TAHAP_OPTIONS: SelectOption[] = [
    { value: '', label: 'Semua Tahap' },
    { value: 'Tahap 1', label: 'Tahap 1 (Januari - Juni)' },
    { value: 'Tahap 2', label: 'Tahap 2 (Juli - Desember)' },
];

interface BkuOptionItem {
    id: number | string;
    nomor_nota?: string | null;
    uraian?: string;
    tanggal?: string;
    tahap?: '' | 'Tahap 1' | 'Tahap 2' | string;
    nominal?: number | string;
    penganggaran_id?: number | string | null;
    tahun_anggaran?: string | number | null;
    pihak_pertama_nama?: string;
    pihak_pertama_alamat?: string;
    pihak_pertama_instansi?: string;
    pihak_kedua_nama?: string;
    pihak_kedua_nip?: string;
    pihak_kedua_instansi?: string;
    pihak_kedua_alamat?: string;
    [key: string]: unknown;
}

function normalizeNota(value: unknown): string {
    const raw = value != null ? String(value).trim() : '';
    return raw !== '' && raw !== '-' ? raw.toLowerCase() : '';
}

function resolveBkuTahap(item: BkuOptionItem | null | undefined): '' | 'Tahap 1' | 'Tahap 2' {
    if (item?.tahap === 'Tahap 1' || item?.tahap === 'Tahap 2') {
        return item.tahap;
    }
    const rawDate = typeof item?.tanggal === 'string' ? item.tanggal.trim() : '';
    const match = /^\d{4}-(\d{2})-\d{2}/.exec(rawDate);
    if (!match) return '';
    const month = Number(match[1]);
    if (month >= 1 && month <= 6) return 'Tahap 1';
    if (month >= 7 && month <= 12) return 'Tahap 2';
    return '';
}

function matchesBkuFilter(item: BkuOptionItem | null | undefined, tahun: string, tahap: string): boolean {
    if (!item) return false;
    if (tahun && String(item.tahun_anggaran ?? '') !== String(tahun)) {
        return false;
    }
    if ((tahap === 'Tahap 1' || tahap === 'Tahap 2') && resolveBkuTahap(item) !== tahap) {
        return false;
    }
    return true;
}

export default function ModalFormBast({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormBastProps) {
    const vroute = useVariantRoute();
    const [bkuOptions, setBkuOptions] = useState<BkuOptionItem[]>([]);
    const [knownBkuById, setKnownBkuById] = useState<Record<string, BkuOptionItem>>({});
    const [selectedBkuIds, setSelectedBkuIds] = useState<string[]>(['']);
    const [loadingBku, setLoadingBku] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [modalTahun, setModalTahun] = useState('');
    const [modalTahap, setModalTahap] = useState('');
    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    const [data, setData] = useState({
        nomor_bast: '',
        tanggal_bast: '',
        kosongkan_tanggal_pdf: false,
        kosongkan_ttd_pdf: false,
        pihak_pertama_nama: '',
        pihak_pertama_jabatan: '',
        pihak_pertama_instansi: '',
        pihak_pertama_alamat: '',
        pihak_kedua_nama: '',
        pihak_kedua_nip: '',
        pihak_kedua_jabatan: '',
        pihak_kedua_instansi: '',
        pihak_kedua_alamat: '',
    });

    useEffect(() => {
        if (show) {
            if (editData) {
                const bkuFk =
                    editData.bosda_buku_kas_umum_id ||
                    editData.kinerja_silpa_buku_kas_umum_id ||
                    editData.silpa_buku_kas_umum_id ||
                    editData.kinerja_buku_kas_umum_id ||
                    editData.buku_kas_umum_id;

                const initialBkuIds: string[] =
                    Array.isArray(editData.bku_ids) && editData.bku_ids.length > 0
                        ? editData.bku_ids.map((id: number | string) => String(id))
                        : bkuFk
                          ? [String(bkuFk)]
                          : [''];

                setSelectedBkuIds(initialBkuIds);
                if (Array.isArray(editData.bku_items) && editData.bku_items.length > 0) {
                    setKnownBkuById((prev) => {
                        const next = { ...prev };
                        editData.bku_items.forEach((item: any) => {
                            next[String(item.id)] = {
                                ...item,
                                penganggaran_id: item.penganggaran_id ?? editData.tahun_anggaran_id ?? null,
                                tahun_anggaran: item.tahun_anggaran ?? editData.tahun_anggaran ?? '',
                            };
                        });
                        return next;
                    });
                }

                setModalTahun(editData.tahun_anggaran ? String(editData.tahun_anggaran) : '');
                setModalTahap('');

                setData({
                    nomor_bast: editData.nomor_bast || '',
                    tanggal_bast: editData.tanggal_bast_raw || editData.tanggal || '',
                    kosongkan_tanggal_pdf: Boolean(editData.kosongkan_tanggal_pdf),
                    kosongkan_ttd_pdf: Boolean(editData.kosongkan_ttd_pdf),
                    pihak_pertama_nama: editData.pihak_pertama_nama || '',
                    pihak_pertama_jabatan: editData.pihak_pertama_jabatan || '',
                    pihak_pertama_instansi: editData.pihak_pertama_instansi || '',
                    pihak_pertama_alamat: editData.pihak_pertama_alamat || '',
                    pihak_kedua_nama: editData.pihak_kedua_nama || '',
                    pihak_kedua_nip: editData.pihak_kedua_nip || '',
                    pihak_kedua_jabatan: editData.pihak_kedua_jabatan || '',
                    pihak_kedua_instansi: editData.pihak_kedua_instansi || '',
                    pihak_kedua_alamat: editData.pihak_kedua_alamat || '',
                });
                const initialCustom: Record<string, string> = {};
                if (editData.custom_variables && typeof editData.custom_variables === 'object') {
                    Object.entries(editData.custom_variables).forEach(([k, v]) => {
                        initialCustom[k] = v != null ? String(v) : '';
                    });
                }
                setCustomVariables(initialCustom);
            } else {
                const matchedYear = years.find(
                    (y) => String(y.id) === String(tahun) || String(y.tahun_anggaran) === String(tahun),
                );
                setSelectedBkuIds(['']);
                setModalTahun(matchedYear ? String(matchedYear.tahun_anggaran) : '');
                setModalTahap('');

                setData({
                    nomor_bast: '',
                    tanggal_bast: '',
                    kosongkan_tanggal_pdf: false,
                    kosongkan_ttd_pdf: false,
                    pihak_pertama_nama: '',
                    pihak_pertama_jabatan: 'Pimpinan',
                    pihak_pertama_instansi: '',
                    pihak_pertama_alamat: '',
                    pihak_kedua_nama: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: 'Kepala Sekolah',
                    pihak_kedua_instansi: 'Sekolah',
                    pihak_kedua_alamat: '',
                });
                setCustomVariables({});
            }
        }
    }, [show, editData, tahun, years]);

    const bkuAvailableUrl = vroute('api.bast.bku-available');

    useEffect(() => {
        if (!show) return;

        const controller = new AbortController();
        setLoadingBku(true);
        setBkuOptions([]);

        axios
            .get(bkuAvailableUrl, {
                params: {
                    tahun: modalTahun,
                    tahap: modalTahap,
                    bast_id: editData?.id || undefined,
                },
                signal: controller.signal,
            })
            .then((res) => {
                if (controller.signal.aborted) return;
                if (res.data?.success) {
                    const rows = Array.isArray(res.data.data) ? res.data.data : [];
                    setBkuOptions(rows);
                    setKnownBkuById((prev) => {
                        const next = { ...prev };
                        rows.forEach((row: BkuOptionItem) => {
                            next[String(row.id)] = row;
                        });
                        return next;
                    });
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
    }, [show, editData?.id, modalTahun, modalTahap, bkuAvailableUrl]);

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

    const pruneSelectedByFilter = (nextTahun: string, nextTahap: string) => {
        setSelectedBkuIds((prev) => {
            const kept = prev.filter((id) => {
                const cleanId = id.trim();
                if (!cleanId) return false;
                const item = knownBkuById[cleanId];
                return item ? matchesBkuFilter(item, nextTahun, nextTahap) : true;
            });
            return kept.length > 0 ? kept : [''];
        });
    };

    const handleTahunChange = (nextTahun: string) => {
        setModalTahun(nextTahun);
        pruneSelectedByFilter(nextTahun, modalTahap);
    };

    const handleTahapChange = (nextTahap: string) => {
        setModalTahap(nextTahap);
        pruneSelectedByFilter(modalTahun, nextTahap);
    };

    const validSelectedIds = useMemo(
        () => selectedBkuIds.map((id) => id.trim()).filter((id) => id !== ''),
        [selectedBkuIds],
    );

    const selectedBkuItems = useMemo(
        () => validSelectedIds.map((id) => knownBkuById[id]).filter(Boolean),
        [validSelectedIds, knownBkuById],
    );

    const anchorBku = selectedBkuItems[0] ?? null;
    const anchorNotaRaw = normalizeNota(anchorBku?.nomor_nota);

    const unselectedSameNotaCount = useMemo(() => {
        if (!anchorNotaRaw) return 0;
        const selectedSet = new Set(validSelectedIds);
        return bkuOptions.filter((opt) => {
            if (!matchesBkuFilter(opt, modalTahun, modalTahap)) return false;
            if (selectedSet.has(String(opt.id))) return false;
            if (anchorBku?.penganggaran_id && opt.penganggaran_id && opt.penganggaran_id !== anchorBku.penganggaran_id) {
                return false;
            }
            const nota = normalizeNota(opt.nomor_nota);
            return nota !== '' && nota === anchorNotaRaw;
        }).length;
    }, [anchorNotaRaw, anchorBku, bkuOptions, validSelectedIds, modalTahun, modalTahap]);

    const selectedSummary = useMemo(() => {
        const uniqueNotes: string[] = [];
        let totalNominal = 0;

        selectedBkuItems.forEach((item) => {
            totalNominal += Number(item.nominal || 0);
            const nota = item.nomor_nota && item.nomor_nota !== '-' ? String(item.nomor_nota).trim() : '';
            if (nota && !uniqueNotes.includes(nota)) {
                uniqueNotes.push(nota);
            }
        });

        return {
            count: validSelectedIds.length,
            uniqueNotes,
            totalNominal,
        };
    }, [selectedBkuItems, validSelectedIds]);

    const buildRowOptions = (rowIndex: number) => {
        const currentId = selectedBkuIds[rowIndex] || '';
        const otherSelectedIds = new Set(
            selectedBkuIds.filter((id, idx) => idx !== rowIndex && id.trim() !== ''),
        );
        const otherItems = Array.from(otherSelectedIds)
            .map((id) => knownBkuById[id])
            .filter(Boolean);
        const yearConstraintId = otherItems[0]?.penganggaran_id ?? null;

        const mergedPool = bkuOptions.filter((opt) => matchesBkuFilter(opt, modalTahun, modalTahap));
        if (
            currentId &&
            knownBkuById[currentId] &&
            matchesBkuFilter(knownBkuById[currentId], modalTahun, modalTahap) &&
            !mergedPool.some((o) => String(o.id) === currentId)
        ) {
            mergedPool.unshift(knownBkuById[currentId]);
        }

        const enriched = mergedPool
            .filter((opt) => {
                if (otherSelectedIds.has(String(opt.id))) return false;
                if (yearConstraintId && opt.penganggaran_id && opt.penganggaran_id !== yearConstraintId) {
                    return false;
                }
                return true;
            })
            .map((opt) => {
                const nota = normalizeNota(opt.nomor_nota);
                const isSameNota = Boolean(anchorNotaRaw && nota && nota === anchorNotaRaw);
                return {
                    ...opt,
                    nomor_nota: opt.nomor_nota || '-',
                    nominal_formatted: 'Rp ' + Number(opt.nominal || 0).toLocaleString('id-ID'),
                    _isSameNota: isSameNota,
                };
            });

        if (anchorNotaRaw) {
            enriched.sort((a, b) => Number(b._isSameNota) - Number(a._isSameNota));
        }

        return enriched;
    };

    const handleRowBkuChange = (rowIndex: number, id: string | number) => {
        const nextId = String(id);
        setSelectedBkuIds((prev) => prev.map((val, idx) => (idx === rowIndex ? nextId : val)));

        if (!editData && rowIndex === 0) {
            const selected = knownBkuById[nextId] || bkuOptions.find((b) => String(b.id) === nextId);
            if (selected) {
                setData((prev) => ({
                    ...prev,
                    tanggal_bast: selected.tanggal ?? '',
                    pihak_pertama_nama: selected.pihak_pertama_nama ?? '',
                    pihak_pertama_instansi: selected.pihak_pertama_instansi ?? '',
                    pihak_pertama_alamat: selected.pihak_pertama_alamat ?? '',
                    pihak_kedua_nama: selected.pihak_kedua_nama ?? '',
                    pihak_kedua_nip: selected.pihak_kedua_nip ?? '',
                    pihak_kedua_instansi: selected.pihak_kedua_instansi ?? '',
                    pihak_kedua_alamat: selected.pihak_kedua_alamat ?? '',
                }));
            }
        }
    };

    const handleAddBkuRow = () => {
        setSelectedBkuIds((prev) => [...prev, '']);
    };

    const handleRemoveBkuRow = (rowIndex: number) => {
        setSelectedBkuIds((prev) => {
            if (prev.length <= 1) return prev;
            return prev.filter((_, idx) => idx !== rowIndex);
        });
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (validSelectedIds.length === 0) return;

        setProcessing(true);
        try {
            const payload = {
                ...data,
                bku_ids: validSelectedIds.map((id) => Number(id)),
                custom_variables: customVariables,
            };

            let res;
            if (editData) {
                res = await axios.put(vroute('bast.update', { id: editData.id }), payload);
            } else {
                res = await axios.post(vroute('bast.store'), payload);
            }

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message, type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            }
        } catch (error: any) {
            window.dispatchEvent(
                new CustomEvent('toast-notification', {
                    detail: {
                        message: error.response?.data?.message || 'Terjadi kesalahan',
                        type: 'error',
                    },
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
            ariaLabelledBy="bast-form-modal-title"
            ariaDescribedBy="bast-form-modal-desc"
        >
            <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <div className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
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
                                    id="bast-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit BAST' : 'Tambah BAST Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'lime'} dot={false}>
                                    {isEditing ? 'Edit Data' : 'Tambah Data'}
                                </StatusBadge>
                            </div>
                            <p
                                id="bast-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400"
                            >
                                Lengkapi data berita acara serah terima barang beserta tanggal BAST.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-40 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5 pb-8">
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Layers className="h-3.5 w-3.5 text-sky" />
                                        <p className={SECTION_TITLE_CLASS}>Transaksi BKU</p>
                                    </div>
                                    {selectedSummary.count > 1 && (
                                        <StatusBadge tone="violet" dot={false}>
                                            {selectedSummary.count} Transaksi Digabung
                                        </StatusBadge>
                                    )}
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div>
                                        <InputLabel htmlFor="bast-tahun" value="Tahun Anggaran" className="mb-1.5" />
                                        <Select<SelectOption, false>
                                            inputId="bast-tahun"
                                            unstyled
                                            isSearchable
                                            isClearable={false}
                                            menuPlacement="bottom"
                                            options={tahunOptions}
                                            value={
                                                tahunOptions.find((opt) => opt.value === String(modalTahun)) ?? null
                                            }
                                            onChange={(opt) => handleTahunChange(opt ? opt.value : '')}
                                            classNames={BAST_SELECT_CLASS_NAMES}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="bast-tahap" value="Tahap" className="mb-1.5" />
                                        <Select<SelectOption, false>
                                            inputId="bast-tahap"
                                            unstyled
                                            isSearchable={false}
                                            isClearable={false}
                                            menuPlacement="bottom"
                                            options={TAHAP_OPTIONS}
                                            value={TAHAP_OPTIONS.find((opt) => opt.value === modalTahap) ?? null}
                                            onChange={(opt) => handleTahapChange(opt ? opt.value : '')}
                                            classNames={BAST_SELECT_CLASS_NAMES}
                                        />
                                    </div>
                                </div>

                                <div className="mt-4 space-y-3">
                                    {selectedBkuIds.map((selectedId, rowIndex) => {
                                        const rowOptions = buildRowOptions(rowIndex);
                                        return (
                                            <div
                                                key={`bku-row-${rowIndex}`}
                                                className="rounded-2xl border border-slate-200/80 bg-white/80 p-3 dark:border-white/10 dark:bg-white/[0.03]"
                                            >
                                                <div className="mb-1.5 flex items-center justify-between gap-2">
                                                    <InputLabel className="!mb-0">
                                                        {rowIndex === 0
                                                            ? 'Transaksi BKU #1 (Utama)'
                                                            : `Transaksi BKU #${rowIndex + 1} (Tambahan)`}{' '}
                                                        <span className="text-rose-500">*</span>
                                                    </InputLabel>
                                                    {selectedBkuIds.length > 1 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRemoveBkuRow(rowIndex)}
                                                            className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[10.5px] font-bold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                                            title="Hapus transaksi ini dari BAST"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                            Hapus
                                                        </button>
                                                    )}
                                                </div>

                                                <SearchableSelect
                                                    value={selectedId}
                                                    onChange={(val) => handleRowBkuChange(rowIndex, val)}
                                                    options={rowOptions}
                                                    searchFields={[
                                                        'nomor_nota',
                                                        'tanggal',
                                                        'uraian',
                                                        'nominal_formatted',
                                                    ]}
                                                    displayColumns={[
                                                        {
                                                            header: 'No. Nota',
                                                            field: 'nomor_nota',
                                                            width: 'w-36 flex-none',
                                                            render: (opt) => (
                                                                <div className="flex flex-wrap items-center gap-1">
                                                                    <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] font-bold text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                                        {opt.nomor_nota || '-'}
                                                                    </span>
                                                                    {rowIndex > 0 && opt._isSameNota && (
                                                                        <span className="rounded-full bg-lime-100 px-1.5 py-0.5 text-[9px] font-extrabold text-emerald-700 dark:bg-lime-400/20 dark:text-lime-300">
                                                                            Nota Sama
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            ),
                                                        },
                                                        { header: 'Tanggal', field: 'tanggal', width: 'w-24 flex-none' },
                                                        {
                                                            header: 'Anggaran',
                                                            field: 'nominal_formatted',
                                                            width: 'w-28 flex-none',
                                                        },
                                                        { header: 'Uraian BKU', field: 'uraian', width: 'flex-1' },
                                                    ]}
                                                    rowClassName={(opt) =>
                                                        rowIndex > 0 && opt._isSameNota
                                                            ? 'bg-lime-50/40 dark:bg-lime-400/[0.04]'
                                                            : ''
                                                    }
                                                    labelRenderer={(opt) =>
                                                        `[${opt.nomor_nota || '-'}] ${opt.tanggal} - ${opt.nominal_formatted} - ${opt.uraian}`
                                                    }
                                                    placeholder="-- Cari No. Nota / Transaksi BKU --"
                                                />
                                            </div>
                                        );
                                    })}

                                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                        <button
                                            type="button"
                                            onClick={handleAddBkuRow}
                                            className="inline-flex items-center gap-1.5 rounded-xl border border-dashed border-brand-300 bg-brand-50/70 px-3.5 py-2 text-[11.5px] font-extrabold text-brand-700 transition hover:border-brand-400 hover:bg-brand-100/80 dark:border-brand-400/30 dark:bg-brand-500/10 dark:text-brand-300 dark:hover:bg-brand-500/20"
                                        >
                                            <Plus className="h-3.5 w-3.5" />
                                            Tambah Transaksi BKU
                                        </button>

                                        {unselectedSameNotaCount > 0 && anchorBku && (
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-lime-100/80 px-2.5 py-1 text-[10.5px] font-bold text-emerald-800 dark:bg-lime-400/15 dark:text-lime-300">
                                                <Receipt className="h-3 w-3" />
                                                {unselectedSameNotaCount} belanja lain dengan No. Nota{' '}
                                                {anchorBku.nomor_nota} tersedia
                                            </span>
                                        )}
                                    </div>

                                    {loadingBku && (
                                        <p className="text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                                            Memuat transaksi BKU...
                                        </p>
                                    )}

                                    {selectedSummary.count > 0 && (
                                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200/70 bg-white/90 px-3.5 py-2.5 text-[11px] dark:border-white/10 dark:bg-white/[0.04]">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-bold text-slate-600 dark:text-slate-300">
                                                    Terpilih: {selectedSummary.count} BKU
                                                </span>
                                                <span className="text-slate-300 dark:text-slate-600">•</span>
                                                <span className="font-semibold text-slate-500 dark:text-slate-400">
                                                    No. Nota:{' '}
                                                    <span className="font-mono font-bold text-slate-700 dark:text-slate-200">
                                                        {selectedSummary.uniqueNotes.length > 0
                                                            ? selectedSummary.uniqueNotes.join(', ')
                                                            : '-'}
                                                    </span>
                                                </span>
                                            </div>
                                            <span className="text-sikas-num font-extrabold text-slate-900 dark:text-white">
                                                Total: Rp {selectedSummary.totalNominal.toLocaleString('id-ID')}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* Identitas BAST */}
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <CalendarDays className="h-3.5 w-3.5 text-lime-600 dark:text-lime-400" />
                                    <p className={SECTION_TITLE_CLASS}>Identitas BAST</p>
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div>
                                        <InputLabel htmlFor="bast-nomor" value="Nomor BAST" className="mb-1.5" />
                                        <TextInput
                                            id="bast-nomor"
                                            type="text"
                                            value={data.nomor_bast}
                                            onChange={(e) => setData({ ...data, nomor_bast: e.target.value })}
                                            placeholder="Masukkan nomor (opsional)"
                                        />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="bast-tanggal" value="Tanggal BAST" className="mb-1.5" />
                                        <DatePicker
                                            id="bast-tanggal"
                                            value={data.tanggal_bast}
                                            onChange={(date) =>
                                                setData((prev) => ({
                                                    ...prev,
                                                    tanggal_bast: date ? format(date, 'yyyy-MM-dd') : '',
                                                }))
                                            }
                                            placeholder="Pilih tanggal BAST"
                                        />
                                    </div>
                                </div>

                                <div className="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2">
                                    <label className="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-3 transition hover:border-brand-300 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-lime-400/40">
                                        <input
                                            type="checkbox"
                                            checked={data.kosongkan_tanggal_pdf}
                                            onChange={(e) =>
                                                setData((prev) => ({
                                                    ...prev,
                                                    kosongkan_tanggal_pdf: e.target.checked,
                                                }))
                                            }
                                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                                        />
                                        <div className="min-w-0">
                                            <span className="block text-[12px] font-bold text-slate-800 dark:text-white">
                                                Kosongkan hari, tanggal, bulan, dan tahun untuk ditulis tangan
                                            </span>
                                            <span className="mt-0.5 block text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                                {data.kosongkan_tanggal_pdf
                                                    ? 'Pada PDF & Preview akan tampil garis kosong (________________) sehingga dapat ditulis tangan setelah dicetak.'
                                                    : 'Sistem otomatis mengisi hari, tanggal, bulan, dan tahun dalam ejaan terbilang sesuai Tanggal BAST.'}
                                            </span>
                                        </div>
                                    </label>

                                    <label className="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-3 transition hover:border-brand-300 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-lime-400/40">
                                        <input
                                            type="checkbox"
                                            checked={data.kosongkan_ttd_pdf}
                                            onChange={(e) =>
                                                setData((prev) => ({
                                                    ...prev,
                                                    kosongkan_ttd_pdf: e.target.checked,
                                                }))
                                            }
                                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                                        />
                                        <div className="min-w-0">
                                            <span className="block text-[12px] font-bold text-slate-800 dark:text-white">
                                                Kosongkan kolom tanda tangan (TTD) untuk ditulis tangan
                                            </span>
                                            <span className="mt-0.5 block text-[10.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                                {data.kosongkan_ttd_pdf
                                                    ? 'Pada kolom TTD PIHAK PERTAMA dan PIHAK KEDUA hanya tampil garis kosong (_________________________).'
                                                    : 'Sistem otomatis mengisi nama PIHAK PERTAMA serta nama dan NIP PIHAK KEDUA pada kolom TTD.'}
                                            </span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            {/* Pihak Pertama & Kedua */}
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div className={SECTION_CLASS}>
                                    <div className="mb-3.5 flex items-center gap-2">
                                        <User className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                        <p className={SECTION_TITLE_CLASS}>Pihak Pertama (Yang Menyerahkan)</p>
                                    </div>

                                    <div className="space-y-3.5">
                                        <div>
                                            <InputLabel>Nama / Pimpinan</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_pertama_nama}
                                                onChange={(e) => setData({ ...data, pihak_pertama_nama: e.target.value })}
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Jabatan</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_pertama_jabatan}
                                                onChange={(e) =>
                                                    setData({ ...data, pihak_pertama_jabatan: e.target.value })
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Instansi / Toko</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_pertama_instansi}
                                                onChange={(e) =>
                                                    setData({ ...data, pihak_pertama_instansi: e.target.value })
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Alamat</InputLabel>
                                            <textarea
                                                className={TEXTAREA_CLASS}
                                                rows={2}
                                                value={data.pihak_pertama_alamat}
                                                onChange={(e) =>
                                                    setData({ ...data, pihak_pertama_alamat: e.target.value })
                                                }
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className={SECTION_CLASS}>
                                    <div className="mb-3.5 flex items-center gap-2">
                                        <UserCheck className="h-3.5 w-3.5 text-mint" />
                                        <p className={SECTION_TITLE_CLASS}>Pihak Kedua (Yang Menerima)</p>
                                    </div>

                                    <div className="space-y-3.5">
                                        <div>
                                            <InputLabel>Nama</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_kedua_nama}
                                                onChange={(e) => setData({ ...data, pihak_kedua_nama: e.target.value })}
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>NIP / Identitas (Opsional)</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_kedua_nip}
                                                onChange={(e) => setData({ ...data, pihak_kedua_nip: e.target.value })}
                                                placeholder="Otomatis dari Kepala Sekolah (kosongkan jika tidak ada)"
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Jabatan</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_kedua_jabatan}
                                                onChange={(e) => setData({ ...data, pihak_kedua_jabatan: e.target.value })}
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Instansi / Sekolah</InputLabel>
                                            <TextInput
                                                type="text"
                                                value={data.pihak_kedua_instansi}
                                                onChange={(e) =>
                                                    setData({ ...data, pihak_kedua_instansi: e.target.value })
                                                }
                                                className="mt-1.5"
                                            />
                                        </div>
                                        <div>
                                            <InputLabel>Alamat</InputLabel>
                                            <textarea
                                                className={TEXTAREA_CLASS}
                                                rows={2}
                                                value={data.pihak_kedua_alamat}
                                                onChange={(e) => setData({ ...data, pihak_kedua_alamat: e.target.value })}
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>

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
                                                        : 'Kolom otomatis dari tag kustom yang terdeteksi pada template BAST Anda.'}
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
                                                    <InputLabel value={field.label} />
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

                    <div className="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing || validSelectedIds.length === 0}>
                            {processing ? 'Menyimpan...' : 'Simpan BAST'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
