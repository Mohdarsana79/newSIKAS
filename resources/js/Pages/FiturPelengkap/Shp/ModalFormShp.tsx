import { useEffect, useMemo, useState } from 'react';
import { format } from 'date-fns';
import Select from 'react-select';
import axios from 'axios';
import {
    Building2,
    CalendarDays,
    ClipboardCheck,
    Layers,
    PackageCheck,
    Plus,
    Receipt,
    RefreshCw,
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

export interface ShpRincianItem {
    nama: string;
    jumlah: number | string;
    satuan: string;
    spesifikasi: string;
    kondisi: string;
    bku_id?: number | string | null;
    bku_nomor_nota?: string | null;
}

interface BkuAvailableOption {
    id: number | string;
    nomor_nota?: string | null;
    toko_penerima?: string | null;
    tanggal: string;
    tahap?: '' | 'Tahap 1' | 'Tahap 2' | string;
    uraian: string;
    nominal: number;
    penganggaran_id?: number | string | null;
    tahun_anggaran?: string | number | null;
    jenis_nip_kepala_sekolah?: string;
    items?: ShpRincianItem[];
    prefill?: {
        tanggal_shp?: string;
        nomor_sp?: string;
        tanggal_sp?: string;
        nama_pekerjaan?: string;
        alokasi_anggaran?: string;
        pemeriksa_nama?: string;
        pemeriksa_nip?: string;
        pemeriksa_jabatan?: string;
        nama_satuan_pendidikan?: string;
        pemeriksa_alamat?: string;
        pemeriksa_telepon?: string;
        pihak_pertama_nama?: string;
        pihak_pertama_jabatan?: string;
        pihak_pertama_instansi?: string;
    };
    [key: string]: unknown;
}

export interface ShpEditData {
    id: number;
    buku_kas_umum_id?: number | string | null;
    kinerja_buku_kas_umum_id?: number | string | null;
    silpa_buku_kas_umum_id?: number | string | null;
    kinerja_silpa_buku_kas_umum_id?: number | string | null;
    bosda_buku_kas_umum_id?: number | string | null;
    bku_ids?: Array<number | string>;
    bku_items?: Array<BkuAvailableOption>;
    nomor_nota_list?: string[];
    nomor_nota_display?: string | null;
    bku_count?: number;
    total_nominal?: number;
    tahun_anggaran_id?: number | string | null;
    tahun_anggaran?: string | null;
    nomor_shp?: string | null;
    tanggal_shp_raw?: string | null;
    tanggal?: string | null;
    nomor_sp?: string | null;
    tanggal_sp_raw?: string | null;
    nama_pekerjaan?: string | null;
    alokasi_anggaran?: string | null;
    pemeriksa_nama?: string | null;
    pemeriksa_nip?: string | null;
    pemeriksa_jabatan?: string | null;
    nama_satuan_pendidikan?: string | null;
    pemeriksa_alamat?: string | null;
    pemeriksa_telepon?: string | null;
    jenis_nip_kepala_sekolah?: string | null;
    pihak_pertama_nama?: string | null;
    pihak_pertama_jabatan?: string | null;
    pihak_pertama_instansi?: string | null;
    rincian_items?: ShpRincianItem[];
    custom_variables?: Record<string, unknown> | null;
}

interface ModalFormShpProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: ShpEditData | null;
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

const EMPTY_ITEM: ShpRincianItem = {
    nama: '',
    jumlah: 1,
    satuan: 'Unit',
    spesifikasi: 'Sesuai',
    kondisi: 'Baik',
    bku_id: null,
    bku_nomor_nota: '-',
};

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

function normalizeNota(value: unknown): string {
    const raw = value != null ? String(value).trim() : '';
    return raw !== '' && raw !== '-' ? raw.toLowerCase() : '';
}

function normalizeToko(value: unknown): string {
    const raw = value != null ? String(value).trim().replace(/\s+/g, ' ') : '';
    return raw !== '' && raw !== '-' ? raw.toLowerCase() : '';
}

function resolveBkuTahap(item: BkuAvailableOption | null | undefined): '' | 'Tahap 1' | 'Tahap 2' {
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

function matchesBkuFilter(
    item: BkuAvailableOption | null | undefined,
    tahun: string,
    tahap: string,
): boolean {
    if (!item) return false;
    if (tahun && String(item.tahun_anggaran ?? '') !== String(tahun)) {
        return false;
    }
    if ((tahap === 'Tahap 1' || tahap === 'Tahap 2') && resolveBkuTahap(item) !== tahap) {
        return false;
    }
    return true;
}

function combineBkuPekerjaan(items: BkuAvailableOption[]): string {
    const seen = new Set<string>();
    const result: string[] = [];
    items.forEach((item) => {
        const text = String(item.prefill?.nama_pekerjaan || item.uraian || '').trim();
        if (text && text !== '-' && !seen.has(text)) {
            seen.add(text);
            result.push(text);
        }
    });
    return result.join(', ');
}

function buildItemsFromBkus(items: BkuAvailableOption[]): ShpRincianItem[] {
    const collected: ShpRincianItem[] = [];
    items.forEach((bku) => {
        if (Array.isArray(bku.items) && bku.items.length > 0) {
            bku.items.forEach((it) => {
                collected.push({
                    nama: String(it.nama || '-'),
                    jumlah: it.jumlah ?? 1,
                    satuan: String(it.satuan || 'Unit'),
                    spesifikasi: String(it.spesifikasi || 'Sesuai'),
                    kondisi: String(it.kondisi || 'Baik'),
                    bku_id: bku.id,
                    bku_nomor_nota: String(it.bku_nomor_nota || bku.nomor_nota || '-'),
                });
            });
        } else {
            collected.push({
                nama: String(bku.uraian || '-'),
                jumlah: 1,
                satuan: 'Paket',
                spesifikasi: 'Sesuai',
                kondisi: 'Baik',
                bku_id: bku.id,
                bku_nomor_nota: String(bku.nomor_nota || '-'),
            });
        }
    });
    return collected;
}

export default function ModalFormShp({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormShpProps) {
    const vroute = useVariantRoute();
    const [bkuOptions, setBkuOptions] = useState<BkuAvailableOption[]>([]);
    const [knownBkuById, setKnownBkuById] = useState<Record<string, BkuAvailableOption>>({});
    const [selectedBkuIds, setSelectedBkuIds] = useState<string[]>(['']);
    const [loadingBku, setLoadingBku] = useState(false);

    const resolvedTahunAnggaran = useMemo(() => {
        if (!tahun) return '';
        const matched = years.find(
            (y) => String(y.id) === String(tahun) || String(y.tahun_anggaran) === String(tahun),
        );
        return matched ? String(matched.tahun_anggaran) : String(tahun);
    }, [tahun, years]);

    const [modalTahun, setModalTahun] = useState<string>(resolvedTahunAnggaran);
    const [modalTahap, setModalTahap] = useState<string>('');
    const [processing, setProcessing] = useState(false);
    const [idLabelKs, setIdLabelKs] = useState<string>('NIP');
    const [pekerjaanManuallyEdited, setPekerjaanManuallyEdited] = useState(false);
    const [itemsManuallyEdited, setItemsManuallyEdited] = useState(false);

    const [data, setData] = useState({
        nomor_shp: '',
        tanggal_shp: '',
        nomor_sp: '',
        tanggal_sp: '',
        nama_pekerjaan: '',
        alokasi_anggaran: '',
        pemeriksa_nama: '',
        pemeriksa_nip: '',
        pemeriksa_jabatan: 'Kepala Sekolah',
        nama_satuan_pendidikan: '',
        pemeriksa_alamat: '',
        pemeriksa_telepon: '',
        pihak_pertama_nama: '',
        pihak_pertama_jabatan: '',
        pihak_pertama_instansi: '',
    });

    const [rincianItems, setRincianItems] = useState<ShpRincianItem[]>([]);
    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    useEffect(() => {
        if (!show) return;

        if (editData) {
            const bkuFk =
                editData.buku_kas_umum_id ||
                editData.kinerja_buku_kas_umum_id ||
                editData.silpa_buku_kas_umum_id ||
                editData.kinerja_silpa_buku_kas_umum_id ||
                editData.bosda_buku_kas_umum_id ||
                '';

            const initialBkuIds: string[] =
                Array.isArray(editData.bku_ids) && editData.bku_ids.length > 0
                    ? editData.bku_ids.map((id) => String(id))
                    : bkuFk
                      ? [String(bkuFk)]
                      : [''];

            setSelectedBkuIds(initialBkuIds);
            const initialBkus: BkuAvailableOption[] = Array.isArray(editData.bku_items)
                ? editData.bku_items.map((item) => ({
                      ...item,
                      penganggaran_id: item.penganggaran_id ?? editData.tahun_anggaran_id ?? null,
                      tahun_anggaran: item.tahun_anggaran ?? editData.tahun_anggaran ?? '',
                  }))
                : [];
            if (initialBkus.length > 0) {
                setKnownBkuById((prev) => {
                    const next = { ...prev };
                    initialBkus.forEach((item) => {
                        next[String(item.id)] = item;
                    });
                    return next;
                });
            }

            setModalTahun(editData.tahun_anggaran ? String(editData.tahun_anggaran) : '');
            setModalTahap('');
            setIdLabelKs(editData.jenis_nip_kepala_sekolah || 'NIP');
            setPekerjaanManuallyEdited(Boolean((editData.nama_pekerjaan || '').trim()));
            setItemsManuallyEdited(Array.isArray(editData.rincian_items) && editData.rincian_items.length > 0);

            setData({
                nomor_shp: editData.nomor_shp || '',
                tanggal_shp: normalizeInitialDate(editData.tanggal_shp_raw, editData.tanggal),
                nomor_sp: editData.nomor_sp || '',
                tanggal_sp: normalizeInitialDate(editData.tanggal_sp_raw),
                nama_pekerjaan: editData.nama_pekerjaan || '',
                alokasi_anggaran: editData.alokasi_anggaran || '',
                pemeriksa_nama: editData.pemeriksa_nama || '',
                pemeriksa_nip: editData.pemeriksa_nip || '',
                pemeriksa_jabatan: editData.pemeriksa_jabatan || 'Kepala Sekolah',
                nama_satuan_pendidikan: editData.nama_satuan_pendidikan || '',
                pemeriksa_alamat: editData.pemeriksa_alamat || '',
                pemeriksa_telepon: editData.pemeriksa_telepon || '',
                pihak_pertama_nama: editData.pihak_pertama_nama || '',
                pihak_pertama_jabatan: editData.pihak_pertama_jabatan || '',
                pihak_pertama_instansi: editData.pihak_pertama_instansi || '',
            });
            setRincianItems(Array.isArray(editData.rincian_items) ? editData.rincian_items : []);
            const initialCustom: Record<string, string> = {};
            if (editData.custom_variables && typeof editData.custom_variables === 'object') {
                Object.entries(editData.custom_variables).forEach(([k, v]) => {
                    initialCustom[k] = v != null ? String(v) : '';
                });
            }
            setCustomVariables(initialCustom);
        } else {
            setIdLabelKs('NIP');
            setSelectedBkuIds(['']);
            setPekerjaanManuallyEdited(false);
            setItemsManuallyEdited(false);
            setData({
                nomor_shp: '',
                tanggal_shp: '',
                nomor_sp: '',
                tanggal_sp: '',
                nama_pekerjaan: '',
                alokasi_anggaran: '',
                pemeriksa_nama: '',
                pemeriksa_nip: '',
                pemeriksa_jabatan: 'Kepala Sekolah',
                nama_satuan_pendidikan: '',
                pemeriksa_alamat: '',
                pemeriksa_telepon: '',
                pihak_pertama_nama: '',
                pihak_pertama_jabatan: '',
                pihak_pertama_instansi: '',
            });
            setRincianItems([]);
            setCustomVariables({});
            setModalTahun(resolvedTahunAnggaran);
            setModalTahap('');
        }
    }, [show, editData, resolvedTahunAnggaran]);

    const bkuAvailableUrl = vroute('api.shp.bku-available');

    useEffect(() => {
        if (!show) return;

        const controller = new AbortController();
        setLoadingBku(true);
        setBkuOptions([]);

        axios
            .get<{ success: boolean; data: BkuAvailableOption[] }>(bkuAvailableUrl, {
                params: {
                    tahun: modalTahun,
                    tahap: modalTahap,
                    shp_id: editData?.id || undefined,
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
                        rows.forEach((row) => {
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
    const anchorTokoRaw = normalizeToko(
        anchorBku?.toko_penerima || anchorBku?.prefill?.pihak_pertama_instansi || anchorBku?.prefill?.pihak_pertama_nama,
    );

    const unselectedMatchCounts = useMemo(() => {
        if (!anchorNotaRaw && !anchorTokoRaw) {
            return { sameNota: 0, sameTokoOnly: 0 };
        }
        const selectedSet = new Set(validSelectedIds);
        let sameNota = 0;
        let sameTokoOnly = 0;

        bkuOptions.forEach((opt) => {
            if (!matchesBkuFilter(opt, modalTahun, modalTahap)) return;
            if (selectedSet.has(String(opt.id))) return;
            if (
                anchorBku?.penganggaran_id &&
                opt.penganggaran_id &&
                opt.penganggaran_id !== anchorBku.penganggaran_id
            ) {
                return;
            }
            const isSameNota = Boolean(anchorNotaRaw && normalizeNota(opt.nomor_nota) === anchorNotaRaw);
            const isSameToko = Boolean(
                anchorTokoRaw &&
                    normalizeToko(
                        opt.toko_penerima ||
                            opt.prefill?.pihak_pertama_instansi ||
                            opt.prefill?.pihak_pertama_nama,
                    ) === anchorTokoRaw,
            );
            if (isSameNota) sameNota += 1;
            else if (isSameToko) sameTokoOnly += 1;
        });

        return { sameNota, sameTokoOnly };
    }, [anchorNotaRaw, anchorTokoRaw, anchorBku, bkuOptions, validSelectedIds, modalTahun, modalTahap]);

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

    const syncAutoFromBkus = (
        nextIds: string[],
        lookup: Record<string, BkuAvailableOption> = knownBkuById,
    ) => {
        const items = nextIds
            .map((id) => id.trim())
            .filter((id) => id !== '')
            .map((id) => lookup[id])
            .filter(Boolean);

        if (items.length === 0) return;

        if (!pekerjaanManuallyEdited) {
            const combinedText = combineBkuPekerjaan(items);
            if (combinedText) {
                setData((prev) => ({ ...prev, nama_pekerjaan: combinedText }));
            }
        }

        if (!itemsManuallyEdited) {
            setRincianItems(buildItemsFromBkus(items));
        }
    };

    const handleReloadItemsFromBku = () => {
        if (selectedBkuItems.length === 0) return;
        setItemsManuallyEdited(false);
        setRincianItems(buildItemsFromBkus(selectedBkuItems));
    };

    const pruneSelectedByFilter = (nextTahun: string, nextTahap: string) => {
        setSelectedBkuIds((prev) => {
            const kept = prev.filter((id) => {
                const cleanId = id.trim();
                if (!cleanId) return false;
                const item = knownBkuById[cleanId];
                return item ? matchesBkuFilter(item, nextTahun, nextTahap) : true;
            });
            const next = kept.length > 0 ? kept : [''];
            syncAutoFromBkus(next);
            return next;
        });
    };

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
                const tokoDisplay =
                    opt.toko_penerima ||
                    opt.prefill?.pihak_pertama_instansi ||
                    opt.prefill?.pihak_pertama_nama ||
                    '-';
                const tokoNorm = normalizeToko(tokoDisplay);
                const isSameNota = Boolean(anchorNotaRaw && nota && nota === anchorNotaRaw);
                const isSameToko = Boolean(anchorTokoRaw && tokoNorm && tokoNorm === anchorTokoRaw);
                const matchRank =
                    isSameNota && isSameToko ? 3 : isSameNota ? 2 : isSameToko ? 1 : 0;

                return {
                    ...opt,
                    nomor_nota: opt.nomor_nota || '-',
                    toko_penerima: tokoDisplay,
                    nominal_formatted: formatRupiahDisplay(opt.nominal),
                    _isSameNota: isSameNota,
                    _isSameToko: isSameToko,
                    _matchRank: matchRank,
                };
            });

        if (anchorNotaRaw || anchorTokoRaw) {
            enriched.sort((a, b) => b._matchRank - a._matchRank);
        }

        return enriched;
    };

    const handleRowBkuChange = (rowIndex: number, id: string | number) => {
        const nextId = String(id);
        const nextIds = selectedBkuIds.map((val, idx) => (idx === rowIndex ? nextId : val));
        setSelectedBkuIds(nextIds);

        const selected = knownBkuById[nextId] || bkuOptions.find((b) => String(b.id) === nextId);
        const nextLookup = selected ? { ...knownBkuById, [nextId]: selected } : knownBkuById;
        if (selected && !knownBkuById[nextId]) {
            setKnownBkuById(nextLookup);
        }

        if (!editData && rowIndex === 0 && selected) {
            const p = selected.prefill;
            if (selected.jenis_nip_kepala_sekolah) {
                setIdLabelKs(selected.jenis_nip_kepala_sekolah);
            }
            setData((prev) => ({
                ...prev,
                tanggal_shp: p?.tanggal_shp || selected.tanggal || prev.tanggal_shp,
                nomor_sp: p?.nomor_sp || prev.nomor_sp,
                tanggal_sp: p?.tanggal_sp || prev.tanggal_sp,
                alokasi_anggaran: p?.alokasi_anggaran || prev.alokasi_anggaran,
                pemeriksa_nama: p?.pemeriksa_nama || prev.pemeriksa_nama,
                pemeriksa_nip: p?.pemeriksa_nip || prev.pemeriksa_nip,
                pemeriksa_jabatan: p?.pemeriksa_jabatan || prev.pemeriksa_jabatan || 'Kepala Sekolah',
                nama_satuan_pendidikan: p?.nama_satuan_pendidikan || prev.nama_satuan_pendidikan,
                pemeriksa_alamat: p?.pemeriksa_alamat || prev.pemeriksa_alamat,
                pihak_pertama_nama: p?.pihak_pertama_nama || prev.pihak_pertama_nama,
                pihak_pertama_jabatan: p?.pihak_pertama_jabatan || prev.pihak_pertama_jabatan,
                pihak_pertama_instansi: p?.pihak_pertama_instansi || prev.pihak_pertama_instansi,
            }));
        }

        syncAutoFromBkus(nextIds, nextLookup);
    };

    const handleAddBkuRow = () => {
        setSelectedBkuIds((prev) => [...prev, '']);
    };

    const handleRemoveBkuRow = (rowIndex: number) => {
        setSelectedBkuIds((prev) => {
            if (prev.length <= 1) return prev;
            const next = prev.filter((_, idx) => idx !== rowIndex);
            syncAutoFromBkus(next);
            return next;
        });
    };

    const handleItemChange = (index: number, field: keyof ShpRincianItem, value: string) => {
        setItemsManuallyEdited(true);
        setRincianItems((prev) =>
            prev.map((row, idx) => (idx === index ? { ...row, [field]: value } : row)),
        );
    };

    const handleAddItem = () => {
        setItemsManuallyEdited(true);
        setRincianItems((prev) => [...prev, { ...EMPTY_ITEM }]);
    };

    const handleRemoveItem = (index: number) => {
        setItemsManuallyEdited(true);
        setRincianItems((prev) => prev.filter((_, idx) => idx !== index));
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (validSelectedIds.length === 0) return;

        setProcessing(true);
        try {
            const payload = {
                ...data,
                bku_ids: validSelectedIds.map((id) => Number(id)),
                rincian_items: rincianItems
                    .filter((item) => String(item.nama || '').trim() !== '')
                    .map((item) => ({
                        ...item,
                        jumlah: Number(item.jumlah) || 0,
                    })),
                custom_variables: customVariables,
            };

            const res = editData
                ? await axios.put<{ success: boolean; message?: string }>(
                      vroute('shp.update', editData.id),
                      payload,
                  )
                : await axios.post<{ success: boolean; message?: string }>(
                      vroute('shp.store'),
                      payload,
                  );

            if (res.data.success) {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'SHP berhasil disimpan', type: 'success' },
                    }),
                );
                onSuccess();
                onClose();
            } else {
                window.dispatchEvent(
                    new CustomEvent('toast-notification', {
                        detail: { message: res.data.message || 'Gagal menyimpan SHP', type: 'error' },
                    }),
                );
            }
        } catch (error: unknown) {
            const message = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Terjadi kesalahan saat menyimpan SHP'
                : 'Terjadi kesalahan saat menyimpan SHP';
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
            ariaLabelledBy="shp-form-modal-title"
            ariaDescribedBy="shp-form-modal-desc"
        >
            <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                    <div
                        className={cn(
                            'absolute -right-14 -top-20 h-56 w-56 rounded-full blur-3xl',
                            isEditing
                                ? 'bg-pastel-amber/75 dark:bg-amber-500/15'
                                : 'bg-lime-200/75 dark:bg-emerald-500/15',
                        )}
                    />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'mint'} size="md">
                            <ClipboardCheck />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="shp-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit Surat Hasil Pemeriksaan (SHP)' : 'Buat SHP Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'success'} dot={false}>
                                    {isEditing ? 'Mode Ubah' : 'Baru'}
                                </StatusBadge>
                            </div>
                            <p
                                id="shp-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Pilih satu atau beberapa transaksi BKU, lengkapi identitas, serta rincian spesifikasi &amp; kondisi barang.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal SHP"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5 pb-8">
                        {/* Bagian 1: Transaksi BKU (Multi-BKU) */}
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
                                    <InputLabel htmlFor="shp-tahun" value="Tahun Anggaran" className="mb-1.5" />
                                    <Select<SelectOption, false>
                                        inputId="shp-tahun"
                                        unstyled
                                        isSearchable
                                        isClearable={false}
                                        menuPlacement="bottom"
                                        options={tahunOptions}
                                        value={tahunOptions.find((opt) => opt.value === String(modalTahun)) ?? null}
                                        onChange={(opt) => {
                                            const next = opt ? opt.value : '';
                                            setModalTahun(next);
                                            pruneSelectedByFilter(next, modalTahap);
                                        }}
                                        classNames={BAST_SELECT_CLASS_NAMES}
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="shp-tahap" value="Tahap" className="mb-1.5" />
                                    <Select<SelectOption, false>
                                        inputId="shp-tahap"
                                        unstyled
                                        isSearchable={false}
                                        isClearable={false}
                                        menuPlacement="bottom"
                                        options={TAHAP_OPTIONS}
                                        value={TAHAP_OPTIONS.find((opt) => opt.value === modalTahap) ?? null}
                                        onChange={(opt) => {
                                            const next = opt ? opt.value : '';
                                            setModalTahap(next);
                                            pruneSelectedByFilter(modalTahun, next);
                                        }}
                                        classNames={BAST_SELECT_CLASS_NAMES}
                                    />
                                </div>
                            </div>

                            <div className="mt-4 space-y-2.5">
                                {selectedBkuIds.map((selectedId, rowIndex) => {
                                    const rowOptions = buildRowOptions(rowIndex);
                                    return (
                                        <div
                                            key={`shp-bku-row-${rowIndex}`}
                                            className="rounded-2xl border border-slate-200/80 bg-white/80 p-3 dark:border-white/10 dark:bg-white/[0.03]"
                                        >
                                            <div className="mb-1.5 flex items-center justify-between gap-2">
                                                <InputLabel className="!mb-0">
                                                    {rowIndex === 0
                                                        ? 'Transaksi BKU #1 (Utama — Otomatis Prefill SP & Pemeriksa)'
                                                        : `Transaksi BKU #${rowIndex + 1} (Tambahan)`}{' '}
                                                    <span className="text-rose-500">*</span>
                                                </InputLabel>
                                                {selectedBkuIds.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveBkuRow(rowIndex)}
                                                        className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[10.5px] font-bold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                        Hapus
                                                    </button>
                                                )}
                                            </div>

                                            <SearchableSelect
                                                options={rowOptions}
                                                value={selectedId}
                                                onChange={(val) => handleRowBkuChange(rowIndex, val)}
                                                searchFields={[
                                                    'nomor_nota',
                                                    'toko_penerima',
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
                                                    {
                                                        header: 'Toko / Penerima',
                                                        field: 'toko_penerima',
                                                        width: 'w-40 flex-none',
                                                        render: (opt) => (
                                                            <div className="flex flex-wrap items-center gap-1">
                                                                <span className="truncate text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                                                    {opt.toko_penerima || '-'}
                                                                </span>
                                                                {rowIndex > 0 && opt._isSameToko && (
                                                                    <span className="rounded-full bg-sky-100 px-1.5 py-0.5 text-[9px] font-extrabold text-sky-700 dark:bg-sky-400/20 dark:text-sky-300">
                                                                        Toko Sama
                                                                    </span>
                                                                )}
                                                            </div>
                                                        ),
                                                    },
                                                    { header: 'Tanggal', field: 'tanggal', width: 'w-24 flex-none' },
                                                    { header: 'Nominal', field: 'nominal_formatted', width: 'w-28 flex-none' },
                                                    { header: 'Uraian BKU', field: 'uraian', width: 'flex-1' },
                                                ]}
                                                rowClassName={(opt) => {
                                                    if (rowIndex === 0) return '';
                                                    if (opt._isSameNota) return 'bg-lime-50/40 dark:bg-lime-400/[0.04]';
                                                    if (opt._isSameToko) return 'bg-sky-50/45 dark:bg-sky-400/[0.04]';
                                                    return '';
                                                }}
                                                labelRenderer={(opt) =>
                                                    `[${opt.nomor_nota || '-'}] ${
                                                        opt.toko_penerima && opt.toko_penerima !== '-'
                                                            ? `${opt.toko_penerima} • `
                                                            : ''
                                                    }${opt.tanggal} • ${opt.uraian} (${opt.nominal_formatted})`
                                                }
                                                placeholder={
                                                    loadingBku
                                                        ? 'Memuat daftar transaksi BKU...'
                                                        : rowOptions.length === 0
                                                          ? 'Tidak ada transaksi BKU tersedia'
                                                          : '-- Cari No. Nota / Toko / Transaksi BKU --'
                                                }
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

                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {unselectedMatchCounts.sameNota > 0 && anchorBku && (
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-lime-100/80 px-2.5 py-1 text-[10.5px] font-bold text-emerald-800 dark:bg-lime-400/15 dark:text-lime-300">
                                                <Receipt className="h-3 w-3" />
                                                {unselectedMatchCounts.sameNota} belanja lain No. Nota {anchorBku.nomor_nota}
                                            </span>
                                        )}
                                        {unselectedMatchCounts.sameTokoOnly > 0 && anchorBku && (
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-sky-100/80 px-2.5 py-1 text-[10.5px] font-bold text-sky-800 dark:bg-sky-400/15 dark:text-sky-300">
                                                <Building2 className="h-3 w-3" />
                                                {unselectedMatchCounts.sameTokoOnly} belanja lain dari{' '}
                                                {anchorBku.toko_penerima || anchorBku.prefill?.pihak_pertama_instansi}
                                            </span>
                                        )}
                                    </div>
                                </div>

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
                                            Total: {formatRupiahDisplay(selectedSummary.totalNominal)}
                                        </span>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Bagian 2: Identitas SHP & Referensi Surat Pemesanan */}
                        <div className={SECTION_CLASS}>
                            <div className="mb-3.5 flex items-center gap-2">
                                <CalendarDays className="h-3.5 w-3.5 text-lime-600 dark:text-lime-400" />
                                <p className={SECTION_TITLE_CLASS}>Identitas SHP &amp; Referensi Surat Pemesanan</p>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <InputLabel htmlFor="shp-nomor" value="Nomor SHP" className="mb-1.5" />
                                    <TextInput
                                        id="shp-nomor"
                                        type="text"
                                        value={data.nomor_shp}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_shp: e.target.value }))}
                                        placeholder="Contoh: 025.SHP/MEU/XI/2026"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="shp-tanggal" value="Tanggal SHP" className="mb-1.5" />
                                    <DatePicker
                                        id="shp-tanggal"
                                        value={data.tanggal_shp}
                                        onChange={(date) =>
                                            setData((p) => ({
                                                ...p,
                                                tanggal_shp: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                        placeholder="Pilih tanggal pemeriksaan"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="shp-nomor-sp" value="Nomor Surat Pemesanan" className="mb-1.5" />
                                    <TextInput
                                        id="shp-nomor-sp"
                                        type="text"
                                        value={data.nomor_sp}
                                        onChange={(e) => setData((p) => ({ ...p, nomor_sp: e.target.value }))}
                                        placeholder="Contoh: 025.SP/MEU/XI/2026"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="shp-tanggal-sp" value="Tanggal Surat Pemesanan" className="mb-1.5" />
                                    <DatePicker
                                        id="shp-tanggal-sp"
                                        value={data.tanggal_sp}
                                        onChange={(date) =>
                                            setData((p) => ({
                                                ...p,
                                                tanggal_sp: date ? format(date, 'yyyy-MM-dd') : '',
                                            }))
                                        }
                                        placeholder="Pilih tanggal SP"
                                    />
                                </div>
                            </div>

                            <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div className="md:col-span-2">
                                    <InputLabel htmlFor="shp-pekerjaan" value="Nama Pekerjaan" />
                                    <TextInput
                                        id="shp-pekerjaan"
                                        type="text"
                                        className="mt-1.5"
                                        value={data.nama_pekerjaan}
                                        onChange={(e) => {
                                            setPekerjaanManuallyEdited(true);
                                            setData((p) => ({ ...p, nama_pekerjaan: e.target.value }));
                                        }}
                                        placeholder="Contoh: Pengelolaan Dana BOS Sekolah Dasar"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="shp-alokasi" value="Alokasi Anggaran" />
                                    <TextInput
                                        id="shp-alokasi"
                                        type="text"
                                        className="mt-1.5"
                                        value={data.alokasi_anggaran}
                                        onChange={(e) => setData((p) => ({ ...p, alokasi_anggaran: e.target.value }))}
                                        placeholder="Contoh: BOS Daerah / BOSP Reguler"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Bagian 3: Pemeriksa & Pihak Pertama */}
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <User className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                    <p className={SECTION_TITLE_CLASS}>Pemeriksa / Pihak Kedua (Sekolah)</p>
                                </div>

                                <div className="space-y-3.5">
                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="shp-pemeriksa-nama" value="Nama" />
                                            <TextInput
                                                id="shp-pemeriksa-nama"
                                                type="text"
                                                className="mt-1.5"
                                                value={data.pemeriksa_nama}
                                                onChange={(e) => setData((p) => ({ ...p, pemeriksa_nama: e.target.value }))}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="shp-pemeriksa-nip" value={`${idLabelKs} (Opsional)`} />
                                            <TextInput
                                                id="shp-pemeriksa-nip"
                                                type="text"
                                                className="mt-1.5"
                                                value={data.pemeriksa_nip}
                                                onChange={(e) => setData((p) => ({ ...p, pemeriksa_nip: e.target.value }))}
                                            />
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                        <div>
                                            <InputLabel htmlFor="shp-pemeriksa-jabatan" value="Jabatan" />
                                            <TextInput
                                                id="shp-pemeriksa-jabatan"
                                                type="text"
                                                className="mt-1.5"
                                                value={data.pemeriksa_jabatan}
                                                onChange={(e) => setData((p) => ({ ...p, pemeriksa_jabatan: e.target.value }))}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel htmlFor="shp-pemeriksa-telp" value="No. Telepon (Opsional)" />
                                            <TextInput
                                                id="shp-pemeriksa-telp"
                                                type="text"
                                                className="mt-1.5"
                                                value={data.pemeriksa_telepon}
                                                onChange={(e) => setData((p) => ({ ...p, pemeriksa_telepon: e.target.value }))}
                                                placeholder="Contoh: 082158161119"
                                            />
                                        </div>
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="shp-satuan-pendidikan" value="Nama Satuan Pendidikan" />
                                        <TextInput
                                            id="shp-satuan-pendidikan"
                                            type="text"
                                            className="mt-1.5"
                                            value={data.nama_satuan_pendidikan}
                                            onChange={(e) => setData((p) => ({ ...p, nama_satuan_pendidikan: e.target.value }))}
                                        />
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="shp-pemeriksa-alamat" value="Alamat" />
                                        <textarea
                                            id="shp-pemeriksa-alamat"
                                            className={TEXTAREA_CLASS}
                                            rows={2}
                                            value={data.pemeriksa_alamat}
                                            onChange={(e) => setData((p) => ({ ...p, pemeriksa_alamat: e.target.value }))}
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex items-center gap-2">
                                    <Building2 className="h-3.5 w-3.5 text-mint" />
                                    <p className={SECTION_TITLE_CLASS}>Pihak Pertama (Penyedia / Toko)</p>
                                </div>

                                <div className="space-y-3.5">
                                    <div>
                                        <InputLabel htmlFor="shp-p1-nama" value="Nama Penandatangan" />
                                        <TextInput
                                            id="shp-p1-nama"
                                            type="text"
                                            className="mt-1.5"
                                            value={data.pihak_pertama_nama}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_nama: e.target.value }))}
                                            placeholder="Contoh: Efendi"
                                        />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="shp-p1-jabatan" value="Jabatan (Opsional)" />
                                        <TextInput
                                            id="shp-p1-jabatan"
                                            type="text"
                                            className="mt-1.5"
                                            value={data.pihak_pertama_jabatan}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_jabatan: e.target.value }))}
                                            placeholder="Contoh: Direktur / Pimpinan"
                                        />
                                    </div>
                                    <div>
                                        <InputLabel htmlFor="shp-p1-instansi" value="Nama Perusahaan / Toko (Opsional)" />
                                        <TextInput
                                            id="shp-p1-instansi"
                                            type="text"
                                            className="mt-1.5"
                                            value={data.pihak_pertama_instansi}
                                            onChange={(e) => setData((p) => ({ ...p, pihak_pertama_instansi: e.target.value }))}
                                            placeholder="Contoh: CV. Mitra Edukasi Utama"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Bagian 4: Tabel Rincian Pemeriksaan */}
                        <div className={SECTION_CLASS}>
                            <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <PackageCheck className="h-3.5 w-3.5 text-emerald-600 dark:text-lime-400" />
                                    <p className={SECTION_TITLE_CLASS}>Rincian Barang / Jasa yang Diperiksa</p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={handleReloadItemsFromBku}
                                        disabled={selectedBkuItems.length === 0}
                                        className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 disabled:opacity-40 dark:border-white/10 dark:bg-white/5 dark:text-slate-300"
                                    >
                                        <RefreshCw className="h-3 w-3" />
                                        Ambil Ulang dari BKU
                                    </button>
                                    <button
                                        type="button"
                                        onClick={handleAddItem}
                                        className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-1.5 text-[11px] font-extrabold text-white transition hover:bg-emerald-700"
                                    >
                                        <Plus className="h-3 w-3" />
                                        Tambah Baris
                                    </button>
                                </div>
                            </div>

                            <div className="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white dark:border-white/10 dark:bg-white/[0.02]">
                                <table className="min-w-full divide-y divide-slate-100 text-[12px] dark:divide-white/10">
                                    <thead className="bg-slate-50/90 text-[10px] font-extrabold uppercase tracking-[0.08em] text-slate-500 dark:bg-white/[0.04] dark:text-slate-400">
                                        <tr>
                                            <th className="w-10 px-3 py-2.5 text-center">No</th>
                                            <th className="min-w-[200px] px-3 py-2.5 text-left">Nama Barang / Jasa</th>
                                            <th className="w-24 px-2 py-2.5 text-center">Jumlah</th>
                                            <th className="w-28 px-2 py-2.5 text-left">Satuan</th>
                                            <th className="w-36 px-2 py-2.5 text-left">Spesifikasi</th>
                                            <th className="w-36 px-2 py-2.5 text-left">Kondisi</th>
                                            <th className="w-12 px-2 py-2.5 text-center">Hapus</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                        {rincianItems.length > 0 ? (
                                            rincianItems.map((item, idx) => (
                                                <tr key={`shp-item-${idx}`}>
                                                    <td className="text-sikas-num px-3 py-2 text-center font-bold text-slate-500">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <TextInput
                                                            type="text"
                                                            value={item.nama}
                                                            onChange={(e) => handleItemChange(idx, 'nama', e.target.value)}
                                                            placeholder="Nama barang atau jasa"
                                                            className="!py-1.5 !text-[11.5px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            step="any"
                                                            value={String(item.jumlah)}
                                                            onChange={(e) => handleItemChange(idx, 'jumlah', e.target.value)}
                                                            className="!py-1.5 text-center !text-[11.5px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <TextInput
                                                            type="text"
                                                            value={item.satuan}
                                                            onChange={(e) => handleItemChange(idx, 'satuan', e.target.value)}
                                                            placeholder="Unit/Paket"
                                                            className="!py-1.5 !text-[11.5px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <TextInput
                                                            type="text"
                                                            list="shp-spesifikasi-options"
                                                            value={item.spesifikasi}
                                                            onChange={(e) => handleItemChange(idx, 'spesifikasi', e.target.value)}
                                                            placeholder="Sesuai"
                                                            className="!py-1.5 !text-[11.5px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <TextInput
                                                            type="text"
                                                            list="shp-kondisi-options"
                                                            value={item.kondisi}
                                                            onChange={(e) => handleItemChange(idx, 'kondisi', e.target.value)}
                                                            placeholder="Baik"
                                                            className="!py-1.5 !text-[11.5px]"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2 text-center">
                                                        <button
                                                            type="button"
                                                            onClick={() => handleRemoveItem(idx)}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-lg text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-500/10"
                                                            title="Hapus baris"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td
                                                    colSpan={7}
                                                    className="px-4 py-6 text-center text-[11.5px] font-medium text-slate-400"
                                                >
                                                    Pilih transaksi BKU di atas untuk mengisi otomatis, atau klik{' '}
                                                    <strong>Tambah Baris</strong>.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            <datalist id="shp-spesifikasi-options">
                                <option value="Sesuai" />
                                <option value="Tidak Sesuai" />
                                <option value="Sesuai Sebagian" />
                            </datalist>
                            <datalist id="shp-kondisi-options">
                                <option value="Baik" />
                                <option value="Baik & Lengkap" />
                                <option value="Rusak Ringan" />
                                <option value="Rusak Berat" />
                            </datalist>
                        </div>

                        {/* Variabel Kustom Template */}
                        {customFormVariables.length > 0 && (
                            <div className={SECTION_CLASS}>
                                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Sparkles className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                        <p className={SECTION_TITLE_CLASS}>Variabel Tambahan (Template Kustom)</p>
                                    </div>
                                    <StatusBadge tone="info" dot={false}>
                                        {customFormVariables.length} tag kustom
                                    </StatusBadge>
                                </div>

                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {customFormVariables.map((field) => (
                                        <div key={field.key} className={field.isLongText ? 'md:col-span-2' : ''}>
                                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-1.5">
                                                <InputLabel htmlFor={`shp-custom-${field.key}`} value={field.label} />
                                                <code className="rounded-md border border-brand-200/70 bg-brand-50/70 px-1.5 py-0.5 font-mono text-[10px] font-bold text-brand-700 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-300">
                                                    {field.tag}
                                                </code>
                                            </div>
                                            {field.isLongText ? (
                                                <textarea
                                                    id={`shp-custom-${field.key}`}
                                                    className={TEXTAREA_CLASS}
                                                    rows={2}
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
                                                    id={`shp-custom-${field.key}`}
                                                    type="text"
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
                        <PrimaryButton type="submit" disabled={processing || validSelectedIds.length === 0}>
                            {processing ? 'Menyimpan...' : 'Simpan SHP'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
