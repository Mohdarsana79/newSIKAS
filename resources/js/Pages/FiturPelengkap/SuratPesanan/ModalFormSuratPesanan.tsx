import { useEffect, useMemo, useState } from 'react';
import Select from 'react-select';
import axios from 'axios';
import { format } from 'date-fns';
import {
    Building2,
    CalendarDays,
    FileText,
    Layers,
    Plus,
    Receipt,
    ScrollText,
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
    pihak_kesatu_nama?: string;
    pihak_kesatu_nip?: string | null;
    pihak_kesatu_instansi?: string;
    pihak_kesatu_alamat?: string;
    pihak_kedua_nama_perusahaan?: string;
    pihak_kedua_alamat?: string;
    [key: string]: unknown;
}

export interface SuratPesananEditData {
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
    const [knownBkuById, setKnownBkuById] = useState<Record<string, BkuAvailableOption>>({});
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

    // Index.tsx dapat mengirim selectedYear sebagai ID penganggaran ("3") maupun tahun_anggaran ("2025")
    const resolvedTahunAnggaran = useMemo(() => {
        if (!tahun) return '';
        const matched = years.find(
            (y) => String(y.id) === String(tahun) || String(y.tahun_anggaran) === String(tahun),
        );
        return matched ? String(matched.tahun_anggaran) : String(tahun);
    }, [tahun, years]);

    const [data, setData] = useState({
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

            const initialBkuIds: string[] =
                Array.isArray(editData.bku_ids) && editData.bku_ids.length > 0
                    ? editData.bku_ids.map((id) => String(id))
                    : bkuFk
                      ? [String(bkuFk)]
                      : [''];

            setSelectedBkuIds(initialBkuIds);
            if (Array.isArray(editData.bku_items) && editData.bku_items.length > 0) {
                setKnownBkuById((prev) => {
                    const next = { ...prev };
                    editData.bku_items?.forEach((item) => {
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
            setSelectedBkuIds(['']);
            setData({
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
        if (!show) return;

        const controller = new AbortController();
        setLoadingBku(true);
        setBkuOptions([]);

        axios
            .get<{ success: boolean; data: BkuAvailableOption[] }>(bkuAvailableUrl, {
                params: {
                    tahun: modalTahun,
                    tahap: modalTahap,
                    surat_pesanan_id: editData?.id || undefined,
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
    const anchorTokoRaw = normalizeToko(
        anchorBku?.toko_penerima || anchorBku?.pihak_kedua_nama_perusahaan,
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
            const isSameNota = Boolean(
                anchorNotaRaw && normalizeNota(opt.nomor_nota) === anchorNotaRaw,
            );
            const isSameToko = Boolean(
                anchorTokoRaw &&
                    normalizeToko(opt.toko_penerima || opt.pihak_kedua_nama_perusahaan) ===
                        anchorTokoRaw,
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
            const nota =
                item.nomor_nota && item.nomor_nota !== '-' ? String(item.nomor_nota).trim() : '';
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
                const tokoDisplay = opt.toko_penerima || opt.pihak_kedua_nama_perusahaan || '-';
                const tokoNorm = normalizeToko(tokoDisplay);
                const isSameNota = Boolean(anchorNotaRaw && nota && nota === anchorNotaRaw);
                const isSameToko = Boolean(anchorTokoRaw && tokoNorm && tokoNorm === anchorTokoRaw);
                const matchRank =
                    isSameNota && isSameToko ? 3 : isSameNota ? 2 : isSameToko ? 1 : 0;

                return {
                    ...opt,
                    nomor_nota: opt.nomor_nota || '-',
                    toko_penerima: tokoDisplay,
                    nominal_formatted: 'Rp ' + Number(opt.nominal || 0).toLocaleString('id-ID'),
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
        setSelectedBkuIds((prev) => prev.map((val, idx) => (idx === rowIndex ? nextId : val)));

        if (!editData && rowIndex === 0) {
            const selected =
                knownBkuById[nextId] || bkuOptions.find((b) => String(b.id) === nextId);
            if (selected) {
                setData((prev) => ({
                    ...prev,
                    tanggal_sp: normalizeInitialDate({ tanggal: selected.tanggal }),
                    pihak_kesatu_nama: selected.pihak_kesatu_nama || '',
                    pihak_kesatu_nip: selected.pihak_kesatu_nip ?? '',
                    pihak_kesatu_instansi: selected.pihak_kesatu_instansi || '',
                    pihak_kesatu_alamat: selected.pihak_kesatu_alamat || '',
                    pihak_kedua_nama_perusahaan:
                        selected.pihak_kedua_nama_perusahaan ||
                        (selected.toko_penerima !== '-' ? selected.toko_penerima : '') ||
                        '',
                    pihak_kedua_alamat: selected.pihak_kedua_alamat || '',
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

            const res = editData
                ? await axios.put<{ success: boolean; message?: string }>(
                      vroute('surat-pesanan.update', editData.id),
                      payload,
                  )
                : await axios.post<{ success: boolean; message?: string }>(
                      vroute('surat-pesanan.store'),
                      payload,
                  );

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
                        {/* Transaksi BKU (Mode Tambah & Edit) */}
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
                                        onChange={(opt) => handleTahunChange(opt ? opt.value : '')}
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
                                            key={`sp-bku-row-${rowIndex}`}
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
                                                        title="Hapus transaksi ini dari Surat Pesanan"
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
                                                                <span
                                                                    className="truncate text-[11px] font-semibold text-slate-700 dark:text-slate-200"
                                                                    title={opt.toko_penerima || '-'}
                                                                >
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
                                                    {
                                                        header: 'Anggaran',
                                                        field: 'nominal_formatted',
                                                        width: 'w-28 flex-none',
                                                    },
                                                    { header: 'Uraian BKU', field: 'uraian', width: 'flex-1' },
                                                ]}
                                                rowClassName={(opt) => {
                                                    if (rowIndex === 0) return '';
                                                    if (opt._isSameNota) {
                                                        return 'bg-lime-50/40 dark:bg-lime-400/[0.04]';
                                                    }
                                                    if (opt._isSameToko) {
                                                        return 'bg-sky-50/45 dark:bg-sky-400/[0.04]';
                                                    }
                                                    return '';
                                                }}
                                                labelRenderer={(opt) =>
                                                    `[${opt.nomor_nota || '-'}] ${
                                                        opt.toko_penerima && opt.toko_penerima !== '-'
                                                            ? `${opt.toko_penerima} • `
                                                            : ''
                                                    }${opt.tanggal} - ${opt.nominal_formatted} - ${opt.uraian}`
                                                }
                                                placeholder="-- Cari No. Nota / Toko / Transaksi BKU --"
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
                                                {unselectedMatchCounts.sameNota} belanja lain dengan No. Nota{' '}
                                                {anchorBku.nomor_nota}
                                            </span>
                                        )}
                                        {unselectedMatchCounts.sameTokoOnly > 0 && anchorBku && (
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-sky-100/80 px-2.5 py-1 text-[10.5px] font-bold text-sky-800 dark:bg-sky-400/15 dark:text-sky-300">
                                                <Building2 className="h-3 w-3" />
                                                {unselectedMatchCounts.sameTokoOnly} belanja lain dari{' '}
                                                {anchorBku.toko_penerima || anchorBku.pihak_kedua_nama_perusahaan}
                                            </span>
                                        )}
                                    </div>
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
                        <PrimaryButton type="submit" disabled={processing || validSelectedIds.length === 0}>
                            {processing ? 'Menyimpan...' : 'Simpan Surat Pesanan'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
