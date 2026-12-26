import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm, router } from '@inertiajs/react';
import useVariantRoute from '@/Hooks/useVariantRoute';
import usePermission from '@/Hooks/usePermission';
import { useState, useEffect, useMemo, useRef } from 'react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import InputError from '@/Components/InputError';
import DangerButton from '@/Components/DangerButton';
import DatePicker from '@/Components/DatePicker';
import { format } from 'date-fns';
import { id } from 'date-fns/locale';
import Dropdown from '@/Components/Dropdown';
import axios from 'axios';
import ArkasDiagnosticModal from '@/Components/Ai/ArkasDiagnosticModal';
import { Brain, ArrowDownToLine, ArrowUpFromLine, ArrowLeft, Plus } from 'lucide-react';
import PageHeader from '@/Components/ui/PageHeader';
import DataTable from '@/Components/ui/DataTable';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import EmptyState from '@/Components/ui/EmptyState';
import KasBankTransferModal from './Partials/KasBankTransferModal';
import DetailPembelanjaanModal from './Partials/DetailPembelanjaanModal';
import TutupBkuModal from './Partials/TutupBkuModal';
import LaporPajakModal, { LaporPajakInitialData } from './Partials/LaporPajakModal';
import LaporPajakDaerahModal, { LaporPajakDaerahInitialData } from './Partials/LaporPajakDaerahModal';
import BkuKegiatanCardEditor from './Partials/BkuKegiatanCardEditor';
import BkuStep3TaxSummary from './Partials/BkuStep3TaxSummary';
import {
    BkuKegiatanCard,
    BkuSelectedRkasItem,
    TARIF_PPH21_DENGAN_NPWP,
    TARIF_PPH21_TANPA_NPWP,
    buildKegiatanCardsFromBkuRows,
    createEmptyKegiatanCard,
    generateCardUid,
    getCardItemsKey,
    getCardSubtotal,
    recalculateCardTaxes,
} from './Partials/BkuMultiKegiatanTypes';
import MobileBkuView from '@/Components/Mobile/MobileBkuView';

/**
 * Helper: Parse string tanggal dari server (format YYYY-MM-DD atau ISO UTC)
 * sebagai local midnight — mencegah timezone offset WIB (UTC+7).
 *
 * Masalah: new Date('2026-05-01T00:00:00.000000Z') di WIB = 2026-04-30T17:00:00+07:00
 * Solusi:  parseLocalDate('2026-05-01T00:00:00.000000Z') = new Date(2026, 4, 1) = 2026-05-01 lokal
 */
function parseLocalDate(dateStr: string): Date {
    const part = dateStr.split(/[T ]/)[0]; // Ambil bagian 'YYYY-MM-DD'
    const [y, m, d] = part.split('-').map(Number);
    return new Date(y, m - 1, d); // Local midnight — tidak ada timezone shift
}

interface BkuProps {
    bulan: string;
    tahun: string;
    penganggaran: any;
    penerimaanDanas: any[];
    penarikanTunais: any[];
    setorTunais: any[];
    totalDanaTersedia: number;
    saldoTunai: number;
    saldoNonTunai: number;
    anggaranBulanIni: number;
    totalDibelanjakanBulanIni: number;
    totalDibelanjakanSampaiBulanIni: number;
    anggaranBelumDibelanjakan: number;
    bkuData: any[];
    is_closed: boolean;
    bunga_bank: number;
    pajak_bunga_bank: number;
    has_transactions: boolean;
    rkasItems: any[];
    lastNoteNumber?: string;
    closing_date?: string;
    auth: any;
    variant?: string;
    routePrefix?: string;
    penganggaranFk?: string;
    allUsedNotes: any[];
}

export default function Bku({
    bulan,
    tahun,
    penganggaran,
    penerimaanDanas,
    penarikanTunais,
    setorTunais,
    totalDanaTersedia,
    saldoTunai,
    saldoNonTunai,
    anggaranBulanIni,
    totalDibelanjakanBulanIni,
    totalDibelanjakanSampaiBulanIni,
    anggaranBelumDibelanjakan,
    bkuData,
    is_closed,
    bunga_bank,
    pajak_bunga_bank,
    has_transactions,
    rkasItems, // Receive rkasItems prop
    lastNoteNumber,
    closing_date,
    auth,
    allUsedNotes,
    variant = 'reguler',
    routePrefix = '',
    penganggaranFk = 'penganggaran_id'
}: BkuProps) {
    const vroute = useVariantRoute();
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('penatausahaan');
    const supportsArkas = variant !== 'bosda';
    const variantLabel =
        variant === 'kinerja'
            ? 'BOSP Kinerja'
            : variant === 'silpa'
              ? 'SiLPA BOSP Reguler'
              : variant === 'kinerja_silpa'
                ? 'SiLPA BOSP Kinerja'
                : variant === 'bosda'
                  ? 'BOS Daerah'
                  : 'BOSP Reguler';
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isEditMode, setIsEditMode] = useState(false);
    const [editingBkuId, setEditingBkuId] = useState<number | null>(null);
    const [editingBkuIds, setEditingBkuIds] = useState<number[]>([]);
    const [originalJenisTransaksi, setOriginalJenisTransaksi] = useState<string>('');
    const [kegiatanCards, setKegiatanCards] = useState<BkuKegiatanCard[]>(() => [createEmptyKegiatanCard()]);
    const [originalEditVolumesByCard, setOriginalEditVolumesByCard] = useState<Record<string, Record<number, number>>>({});
    const originalEditSeedByCardRef = useRef<Record<string, Record<number, number>>>({});
    const step2ScrollContainerRef = useRef<HTMLDivElement | null>(null);

    const [isTarikTunaiOpen, setIsTarikTunaiOpen] = useState(false);
    const [isSetorTunaiOpen, setIsSetorTunaiOpen] = useState(false);
    const [isTutupBkuOpen, setIsTutupBkuOpen] = useState(false);
    const [laporPajakTarget, setLaporPajakTarget] = useState<(LaporPajakInitialData & { id: number }) | null>(null);
    const [laporPajakDaerahTarget, setLaporPajakDaerahTarget] = useState<(LaporPajakDaerahInitialData & { id: number }) | null>(null);
    const [alamatTokoError, setAlamatTokoError] = useState('');
    const [tanggalTransaksiError, setTanggalTransaksiError] = useState('');
    const [jenisTransaksiError, setJenisTransaksiError] = useState('');
    const [npwpError, setNpwpError] = useState('');

    // Search State
    const [isSearchVisible, setIsSearchVisible] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');

    // Form handling for BKU (Spending) - Defined early for dependency usage
    const { data, setData, post, put, processing, errors, reset, clearErrors, transform } = useForm({
        // Common
        [penganggaranFk]: penganggaran.id,
        bulan: bulan,

        // Step 1
        is_siplah: false,
        tanggal_transaksi: '',
        jenis_transaksi: '',
        no_entity: false,
        nama_toko: '',
        nama_penerima_pembayaran: '',
        alamat_toko: '',
        nomor_telepon: '',
        npwp: '',
        no_npwp: false,

        // Step 2
        nomor_nota: '', // Initialize empty to allow auto-generation
        tanggal_nota: '',
        id_transaksi_arkas: '',
        nomor_nota_arkas: '',
        items: [] as any[],

        // Step 3
        bebas_pajak: false,
        has_tax: false,
        pajak: 'PPN',
        persen_pajak: '',
        total_pajak: 0,
        has_local_tax: false,
        pajak_daerah: 'PB1',
        persen_pajak_daerah: '',
        total_pajak_daerah: 0,

        // Tutup BKU
        bunga_bank: '',
        pajak_bunga: '',
    });

    // Toggle Lihat Uraian Arkas / SIKAS
    const [showArkasUraian, setShowArkasUraian] = useState(false);

    // State Deteksi & Picker Belanja SIPLah dari database ARKAS
    const [siplahArkasItems, setSiplahArkasItems] = useState<any[]>([]);
    const [isLoadingSiplahArkas, setIsLoadingSiplahArkas] = useState(false);
    const [siplahArkasError, setSiplahArkasError] = useState<string | null>(null);
    const [siplahArkasChecked, setSiplahArkasChecked] = useState(false);
    const [selectedSiplahNoBukti, setSelectedSiplahNoBukti] = useState<string | null>(null);
    const [siplahAppliedNotice, setSiplahAppliedNotice] = useState<string | null>(null);
    const siplahAbortRef = useRef<AbortController | null>(null);

    const resetSiplahPickerState = () => {
        siplahAbortRef.current?.abort();
        setSiplahArkasItems([]);
        setIsLoadingSiplahArkas(false);
        setSiplahArkasError(null);
        setSiplahArkasChecked(false);
        setSelectedSiplahNoBukti(null);
        setSiplahAppliedNotice(null);
    };

    const fetchArkasSiplahNotas = async () => {
        if (!supportsArkas || !tahun || !bulan) return;

        siplahAbortRef.current?.abort();
        const controller = new AbortController();
        siplahAbortRef.current = controller;

        setIsLoadingSiplahArkas(true);
        setSiplahArkasError(null);

        try {
            const response = await axios.get(vroute('api.bku.check-arkas-siplah'), {
                params: { tahun, bulan },
                signal: controller.signal,
            });

            if (controller.signal.aborted) return;

            const payload = response.data;
            setSiplahArkasChecked(true);
            if (payload?.success) {
                setSiplahArkasItems(Array.isArray(payload.items) ? payload.items : []);
                if ((!payload.items || payload.items.length === 0) && payload.message) {
                    setSiplahArkasError(payload.message);
                }
            } else {
                setSiplahArkasItems([]);
                setSiplahArkasError(payload?.message || 'Gagal mendeteksi nota SIPLah dari database ARKAS.');
            }
        } catch (err: any) {
            if (axios.isCancel(err)) return;
            setSiplahArkasChecked(true);
            setSiplahArkasItems([]);
            setSiplahArkasError(err?.response?.data?.message || err?.message || 'Tidak dapat terhubung ke database ARKAS. Anda tetap dapat mengisi form secara manual.');
        } finally {
            if (!controller.signal.aborted) {
                setIsLoadingSiplahArkas(false);
            }
        }
    };

    const handleToggleSiplah = (checked: boolean) => {
        setData((prev) => ({
            ...prev,
            is_siplah: checked,
            ...(checked ? { no_entity: false } : { id_transaksi_arkas: '', nomor_nota_arkas: '' }),
        }));

        if (checked) {
            if (supportsArkas && !siplahArkasChecked) {
                void fetchArkasSiplahNotas();
            }
        } else {
            setKegiatanCards((prev) => prev.map((c) => ({ ...c, siplah_tax_lock: null })));
            setSelectedSiplahNoBukti(null);
            setSiplahAppliedNotice(null);
        }
    };

    const handleApplySiplahNota = (nota: any) => {
        const resolvedItems: BkuSelectedRkasItem[] = Array.isArray(nota.resolved_items) ? nota.resolved_items : [];
        const hasTaxFromArkas = Number(nota.total_pajak || 0) > 0 && nota.pajak && nota.pajak !== 'Tanpa Pajak';
        const resolvedPajak = hasTaxFromArkas ? String(nota.pajak) : 'PPN';
        const resolvedPersen = hasTaxFromArkas
            ? String(nota.persen_pajak || (nota.pajak === 'PPN' ? 11 : ''))
            : '';
        const resolvedTotalPajak = hasTaxFromArkas ? Number(nota.total_pajak || 0) : 0;

        const hasNpwp = !!(nota.npwp && String(nota.npwp).trim() !== '' && String(nota.npwp).trim() !== '-');

        setData((prev) => ({
            ...prev,
            is_siplah: true,
            no_entity: false,
            tanggal_transaksi: nota.tanggal_transaksi || prev.tanggal_transaksi,
            tanggal_nota: nota.tanggal_transaksi || prev.tanggal_nota,
            jenis_transaksi: nota.jenis_transaksi || prev.jenis_transaksi,
            nama_toko: nota.nama_toko || '',
            nama_penerima_pembayaran: '',
            alamat_toko: nota.alamat_toko || '',
            nomor_telepon: nota.nomor_telepon || '',
            npwp: hasNpwp ? String(nota.npwp).trim() : '',
            no_npwp: !hasNpwp,
            id_transaksi_arkas: nota.no_bukti || '',
            nomor_nota_arkas: nota.no_nota || nota.no_bukti || '',
            items: resolvedItems.length > 0 ? resolvedItems : prev.items,
            bebas_pajak: !hasTaxFromArkas,
            has_tax: hasTaxFromArkas,
            pajak: resolvedPajak,
            persen_pajak: resolvedPersen,
            total_pajak: resolvedTotalPajak,
        }));

        if (resolvedItems.length > 0) {
            const groupedMap = new Map<string, BkuSelectedRkasItem[]>();
            resolvedItems.forEach((item) => {
                const kegId = String(item.kegiatan_id || nota.kegiatan_id || '');
                const rekId = String(item.rekening_id || nota.rekening_id || '');
                const key = `${kegId}-${rekId}`;
                const existing = groupedMap.get(key) || [];
                existing.push({ ...item, kegiatan_id: kegId, rekening_id: rekId });
                groupedMap.set(key, existing);
            });

            const nextCards: BkuKegiatanCard[] = Array.from(groupedMap.values()).map((groupItems, idx) => {
                const baseCard = createEmptyKegiatanCard(generateCardUid('siplah'));
                const kegId = String(groupItems[0]?.kegiatan_id || '');
                const rekId = String(groupItems[0]?.rekening_id || '');
                const cardWithItems: BkuKegiatanCard = {
                    ...baseCard,
                    kegiatan_id: kegId,
                    rekening_id: rekId,
                    items: groupItems,
                };
                if (idx === 0) {
                    const cardItemsKey = getCardItemsKey(cardWithItems);
                    return {
                        ...cardWithItems,
                        has_tax: hasTaxFromArkas,
                        pajak: resolvedPajak,
                        persen_pajak: resolvedPersen,
                        total_pajak: resolvedTotalPajak,
                        tax_manually_edited: true,
                        siplah_tax_lock: {
                            itemsKey: cardItemsKey,
                            hasTax: hasTaxFromArkas,
                            pajak: resolvedPajak,
                            persenPajak: resolvedPersen,
                            totalPajak: resolvedTotalPajak,
                        },
                    };
                }
                return cardWithItems;
            });

            fetchedCardPairRef.current = {};
            setKegiatanCards(nextCards);
        } else {
            const singleCard = createEmptyKegiatanCard(generateCardUid('siplah'));
            singleCard.kegiatan_id = nota.kegiatan_id ? String(nota.kegiatan_id) : '';
            singleCard.rekening_id = nota.rekening_id ? String(nota.rekening_id) : '';
            singleCard.has_tax = hasTaxFromArkas;
            singleCard.pajak = resolvedPajak;
            singleCard.persen_pajak = resolvedPersen;
            singleCard.total_pajak = resolvedTotalPajak;
            singleCard.tax_manually_edited = true;
            fetchedCardPairRef.current = {};
            setKegiatanCards([singleCard]);
        }

        clearStep1Errors();
        setSelectedSiplahNoBukti(nota.no_bukti || nota.siplah_invoice || nota.nama_toko);

        const marketLabel = nota.siplah_marketplace ? `${nota.siplah_marketplace} • ` : '';
        if (resolvedItems.length > 0 && Number(nota.unmatched_item_count || 0) === 0) {
            setSiplahAppliedNotice(
                `Data SIPLah (${marketLabel}${nota.no_bukti || nota.nama_toko}) berhasil diisikan otomatis beserta ${resolvedItems.length} item RKAS & pajak ${formatCurrency(resolvedTotalPajak)}.`
            );
        } else {
            setSiplahAppliedNotice(
                `Data penyedia & pajak SIPLah (${marketLabel}${nota.no_bukti || nota.nama_toko}) berhasil diisi. Silakan lengkapi/periksa pilihan item RKAS pada Langkah 2.`
            );
        }
    };

    useEffect(() => {
        return () => {
            siplahAbortRef.current?.abort();
        };
    }, []);

    const getDisplayBkuIdTransaksi = (item: any): string => {
        if (showArkasUraian && typeof item?.id_transaksi_arkas === 'string' && item.id_transaksi_arkas.trim() !== '') {
            return item.id_transaksi_arkas.trim();
        }
        return item?.id_transaksi || '-';
    };

    const getDisplayBkuUraian = (item: any): string => {
        if (showArkasUraian) {
            const rekeningNama = typeof item?.rekening_belanja?.rincian_objek === 'string'
                ? item.rekening_belanja.rincian_objek.trim()
                : '';
            if (rekeningNama !== '') {
                return rekeningNama;
            }
            if (typeof item?.uraian_arkas === 'string' && item.uraian_arkas.trim() !== '') {
                return item.uraian_arkas.trim();
            }
        }
        return item?.uraian_opsional || item?.uraian || '-';
    };

    const getDisplayRkasItemUraian = (item: any): { primary: string; secondary: string | null } => {
        const sikasUraian = typeof item?.uraian === 'string' ? item.uraian.trim() : '';
        const arkasUraian = typeof item?.uraian_arkas === 'string' ? item.uraian_arkas.trim() : '';
        if (showArkasUraian && arkasUraian !== '') {
            return {
                primary: arkasUraian,
                secondary: sikasUraian !== '' && sikasUraian.toLowerCase() !== arkasUraian.toLowerCase() ? sikasUraian : null,
            };
        }
        return { primary: sikasUraian || arkasUraian || '-', secondary: null };
    };

    // ARKAS BKU Monthly Pull State
    const [isArkasMonthlyModalOpen, setIsArkasMonthlyModalOpen] = useState(false);
    const [arkasMonthlyLoading, setArkasMonthlyLoading] = useState(false);
    const [arkasMonthlyData, setArkasMonthlyData] = useState<any>(null);
    const [isMonthlyOverwriteChecked, setIsMonthlyOverwriteChecked] = useState(false);
    const [pullingMonthlyBku, setPullingMonthlyBku] = useState(false);
    const [isArkasAiModalOpen, setIsArkasAiModalOpen] = useState(false);

    const handleOpenArkasMonthlyModal = async () => {
        if (!canWrite) return;
        setIsArkasMonthlyModalOpen(true);
        setArkasMonthlyLoading(true);
        setArkasMonthlyData(null);
        setIsMonthlyOverwriteChecked(false);

        try {
            const response = await axios.get(vroute('bku.check-arkas', {
                penganggaranId: penganggaran.id,
                bulan: bulan
            }));
            setArkasMonthlyData(response.data);
        } catch (error: any) {
            console.error("Error checking ARKAS BKU monthly:", error);
            setArkasMonthlyData({
                status: 'error',
                message: error.response?.data?.message || 'Gagal memeriksa database ARKAS.'
            });
        } finally {
            setArkasMonthlyLoading(false);
        }
    };

    const handleExecutePullArkasMonthly = () => {
        setPullingMonthlyBku(true);
        router.post(vroute('bku.pull-arkas', {
            penganggaranId: penganggaran.id,
            bulan: bulan
        }), {
            overwrite: isMonthlyOverwriteChecked
        }, {
            onSuccess: () => {
                setIsArkasMonthlyModalOpen(false);
                setPullingMonthlyBku(false);
            },
            onError: (err) => {
                console.error("Error pulling monthly BKU:", err);
                setPullingMonthlyBku(false);
            }
        });
    };

    const [isReopenModalOpen, setIsReopenModalOpen] = useState(false);
    const [isReopening, setIsReopening] = useState(false);
    const [currentStep, setCurrentStep] = useState(1);
    const [isNoteConfirmationOpen, setIsNoteConfirmationOpen] = useState(false);
    const [isDuplicateCombinationModalOpen, setIsDuplicateCombinationModalOpen] = useState(false);
    const [duplicateCombinationErrorText, setDuplicateCombinationErrorText] = useState('');

    // Step 2 Multi-Kegiatan & AI Local State
    const [generatingAiCardUid, setGeneratingAiCardUid] = useState<string | null>(null);
    const [aiVariantIndexByCard, setAiVariantIndexByCard] = useState<Record<string, number>>({});
    const [isAiApiKeyModalOpen, setIsAiApiKeyModalOpen] = useState<boolean>(false);
    const [aiErrorMessage, setAiErrorMessage] = useState<string>('');

    // API State
    const [fetchedActivities, setFetchedActivities] = useState<any[]>([]);
    const [fetchedAccounts, setFetchedAccounts] = useState<any[]>([]);
    const [rkasItemsByCard, setRkasItemsByCard] = useState<Record<string, any[]>>({});
    const [loadingRkasByCard, setLoadingRkasByCard] = useState<Record<string, boolean>>({});
    const fetchedCardPairRef = useRef<Record<string, string>>({});
    const [isLoadingActivities, setIsLoadingActivities] = useState(false);

    // Search Toko State
    const [tokoResults, setTokoResults] = useState<any[]>([]);
    const [showTokoDropdown, setShowTokoDropdown] = useState(false);
    const [isSearchingToko, setIsSearchingToko] = useState(false);
    const tokoSearchRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Search Penerima Pembayaran State
    const [penerimaResults, setPenerimaResults] = useState<any[]>([]);
    const [showPenerimaDropdown, setShowPenerimaDropdown] = useState(false);
    const [isSearchingPenerima, setIsSearchingPenerima] = useState(false);
    const penerimaSearchRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Tax Tarif Info Modal State
    const [showTarifModal, setShowTarifModal] = useState(false);

    // Fetch Activities and Accounts on Modal Open
    useEffect(() => {
        if (isModalOpen && bulan && tahun) {
            setIsLoadingActivities(true);
            const params: any = { tahun, bulan };
            const activeExcludeIds = editingBkuIds.length > 0 ? editingBkuIds : editingBkuId ? [editingBkuId] : [];
            if (isEditMode && activeExcludeIds.length > 0) {
                params.exclude_bku_id = activeExcludeIds.join(',');
            }
            axios
                .get(vroute('api.bku.kegiatan-rekening'), { params })
                .then((res) => {
                    if (res.data.success) {
                        setFetchedActivities(res.data.kegiatan_list);
                        setFetchedAccounts(res.data.rekening_list);
                    }
                })
                .catch((err) => {
                    console.error('Error fetching activities:', err);
                    setFetchedActivities([]);
                    setFetchedAccounts([]);
                })
                .finally(() => setIsLoadingActivities(false));
        }
    }, [isModalOpen, bulan, tahun, isEditMode, editingBkuId, editingBkuIds]);

    // Fetch RKAS Uraian Items per KegiatanCard when its kegiatan_id + rekening_id change
    useEffect(() => {
        if (!isModalOpen) {
            fetchedCardPairRef.current = {};
            setRkasItemsByCard({});
            setLoadingRkasByCard({});
            return;
        }

        const activeUids = new Set(kegiatanCards.map((c) => c.uid));
        Object.keys(fetchedCardPairRef.current).forEach((uid) => {
            if (!activeUids.has(uid)) {
                delete fetchedCardPairRef.current[uid];
            }
        });

        const excludeIds = editingBkuIds.length > 0 ? editingBkuIds : editingBkuId ? [editingBkuId] : [];
        const excludeParam = isEditMode && excludeIds.length > 0 ? excludeIds.join(',') : '';

        kegiatanCards.forEach((card) => {
            const pairKey =
                card.kegiatan_id && card.rekening_id
                    ? `${card.kegiatan_id}-${card.rekening_id}-${excludeParam}`
                    : '';

            if (!pairKey) {
                if (fetchedCardPairRef.current[card.uid]) {
                    delete fetchedCardPairRef.current[card.uid];
                    setRkasItemsByCard((prev) => {
                        const next = { ...prev };
                        delete next[card.uid];
                        return next;
                    });
                }
                return;
            }

            if (fetchedCardPairRef.current[card.uid] === pairKey) {
                return;
            }

            fetchedCardPairRef.current[card.uid] = pairKey;
            setLoadingRkasByCard((prev) => ({ ...prev, [card.uid]: true }));

            const params: any = { kegiatan_id: card.kegiatan_id };
            if (excludeParam) {
                params.exclude_bku_id = excludeParam;
            }

            axios
                .get(vroute('api.bku.uraian', { tahun, bulan, rekeningId: card.rekening_id }), { params })
                .then((res) => {
                    if (fetchedCardPairRef.current[card.uid] !== pairKey) return;
                    const fetchedList: any[] = res.data?.success && Array.isArray(res.data.data) ? res.data.data : [];

                    setRkasItemsByCard((prev) => ({ ...prev, [card.uid]: fetchedList }));

                    if (isEditMode && fetchedList.length > 0) {
                        // Konsolidasi multi-bulan detail ke canonical RKAS ID & sinkronkan sisa_volume_limit per card
                        setKegiatanCards((prevCards) =>
                            prevCards.map((c) => {
                                if (c.uid !== card.uid || c.items.length === 0) return c;
                                const consolidated: BkuSelectedRkasItem[] = [];
                                const groupedIndexByRkasId = new Map<number, number>();

                                c.items.forEach((item) => {
                                    const itemIdNum = Number(item.rkas_id) || 0;
                                    const matchingRkas =
                                        itemIdNum > 0
                                            ? fetchedList.find((r: any) => {
                                                  if (Number(r.id) === itemIdNum) return true;
                                                  return (
                                                      Array.isArray(r.rkas_ids) &&
                                                      r.rkas_ids.some((rid: any) => Number(rid) === itemIdNum)
                                                  );
                                              })
                                            : undefined;

                                    if (matchingRkas) {
                                        const canonicalId = Number(matchingRkas.id);
                                        const resolvedArkasUraian =
                                            (typeof matchingRkas.uraian_arkas === 'string' &&
                                            matchingRkas.uraian_arkas.trim() !== ''
                                                ? matchingRkas.uraian_arkas.trim()
                                                : '') || (typeof item.uraian_arkas === 'string' ? item.uraian_arkas : '');

                                        if (groupedIndexByRkasId.has(canonicalId)) {
                                            const existingIdx = groupedIndexByRkasId.get(canonicalId)!;
                                            const existing = consolidated[existingIdx];
                                            const mergedVolume = Number(existing.volume || 0) + Number(item.volume || 0);
                                            consolidated[existingIdx] = {
                                                ...existing,
                                                volume: mergedVolume,
                                                total:
                                                    mergedVolume *
                                                    Number(existing.harga_satuan || matchingRkas.harga_satuan || 0),
                                                sisa_volume_limit: Number(matchingRkas.sisa_volume || 0),
                                                uraian_arkas: resolvedArkasUraian || existing.uraian_arkas || '',
                                            };
                                        } else {
                                            groupedIndexByRkasId.set(canonicalId, consolidated.length);
                                            consolidated.push({
                                                ...item,
                                                rkas_id: canonicalId,
                                                sisa_volume_limit: Number(matchingRkas.sisa_volume || 0),
                                                uraian_arkas: resolvedArkasUraian,
                                            });
                                        }
                                    } else {
                                        consolidated.push({ ...item, rkas_id: itemIdNum });
                                    }
                                });

                                const isDifferent =
                                    consolidated.length !== c.items.length ||
                                    consolidated.some(
                                        (item, idx) =>
                                            (Number(item.rkas_id) || 0) !== (Number(c.items[idx]?.rkas_id) || 0) ||
                                            (Number(item.volume) || 0) !== (Number(c.items[idx]?.volume) || 0) ||
                                            (Number(item.sisa_volume_limit) || 0) !==
                                                (Number(c.items[idx]?.sisa_volume_limit) || 0) ||
                                            String(item.uraian_arkas || '') !== String(c.items[idx]?.uraian_arkas || ''),
                                    );

                                return isDifferent ? { ...c, items: consolidated } : c;
                            }),
                        );

                        const seedVolumes = originalEditSeedByCardRef.current[card.uid] || {};
                        const nextOriginalVolumes: Record<number, number> = { ...seedVolumes };
                        fetchedList.forEach((r: any) => {
                            const canonicalId = Number(r.id);
                            const candidateIds = Array.from(
                                new Set<number>(
                                    [
                                        canonicalId,
                                        ...(Array.isArray(r.rkas_ids) ? r.rkas_ids.map((rid: any) => Number(rid)) : []),
                                    ].filter((id) => id > 0),
                                ),
                            );
                            const sumOrig = candidateIds.reduce((sum, rid) => sum + (seedVolumes[rid] || 0), 0);
                            if (sumOrig > 0) {
                                nextOriginalVolumes[canonicalId] = sumOrig;
                            }
                        });
                        setOriginalEditVolumesByCard((prev) => ({ ...prev, [card.uid]: nextOriginalVolumes }));
                    }
                })
                .catch((err) => {
                    console.error('Error fetching uraian:', err);
                    if (fetchedCardPairRef.current[card.uid] === pairKey) {
                        setRkasItemsByCard((prev) => ({ ...prev, [card.uid]: [] }));
                    }
                })
                .finally(() => {
                    setLoadingRkasByCard((prev) => ({ ...prev, [card.uid]: false }));
                });
        });
    }, [kegiatanCards, isModalOpen, tahun, bulan, isEditMode, editingBkuId, editingBkuIds]);

    const isCardItemVolumeBlocked = (
        cardUid: string,
        item: { rkas_id: number; volume: number; sisa_volume_limit?: number },
    ): boolean => {
        const maxAvail = Number(item.sisa_volume_limit || 0);
        const vol = Number(item.volume || 0);
        if (vol <= maxAvail) return false;
        if (isEditMode) {
            const origVol = originalEditVolumesByCard[cardUid]?.[Number(item.rkas_id)] || 0;
            if (origVol > 0 && vol <= origVol) {
                return false;
            }
        }
        return true;
    };

    const hasVolumeError = useMemo(() => {
        return kegiatanCards.some((card) =>
            card.items.some((item) => isCardItemVolumeBlocked(card.uid, item)),
        );
    }, [kegiatanCards, isEditMode, originalEditVolumesByCard]);

    const hasHargaSatuanError = useMemo(() => {
        return kegiatanCards.some((card) =>
            card.items.some(
                (item) =>
                    !Number.isFinite(Number(item.harga_satuan)) ||
                    Number(item.harga_satuan) <= 0,
            ),
        );
    }, [kegiatanCards]);

    const totalSelectedItemsCount = useMemo(
        () => kegiatanCards.reduce((sum, card) => sum + card.items.length, 0),
        [kegiatanCards],
    );

    const hasEmptyKegiatanCard = useMemo(
        () => kegiatanCards.some((card) => card.items.length === 0),
        [kegiatanCards],
    );

    const handleSelectCardActivity = (cardUid: string, activityId: string) => {
        delete fetchedCardPairRef.current[cardUid];
        setRkasItemsByCard((prev) => {
            const next = { ...prev };
            delete next[cardUid];
            return next;
        });
        setKegiatanCards((prev) =>
            prev.map((c) =>
                c.uid === cardUid
                    ? {
                          ...c,
                          kegiatan_id: activityId,
                          rekening_id: '',
                          items: [],
                          tax_manually_edited: false,
                          siplah_tax_lock: null,
                      }
                    : c,
            ),
        );
    };

    const handleSelectCardAccount = (cardUid: string, accountId: string) => {
        delete fetchedCardPairRef.current[cardUid];
        setKegiatanCards((prev) =>
            prev.map((c) =>
                c.uid === cardUid
                    ? {
                          ...c,
                          rekening_id: accountId,
                          items: [],
                          tax_manually_edited: false,
                          siplah_tax_lock: null,
                      }
                    : c,
            ),
        );
    };

    const handleToggleCardItem = (cardUid: string, rkasItem: any, isChecked: boolean) => {
        setKegiatanCards((prev) =>
            prev.map((c) => {
                if (c.uid !== cardUid) return c;
                let newItems = [...c.items];
                if (isChecked) {
                    if (!newItems.some((i) => Number(i.rkas_id) === Number(rkasItem.id))) {
                        const rkasHarga = Number(rkasItem.harga_satuan) || 0;
                        const rkasVol = Number(rkasItem.sisa_volume) || 0;
                        newItems.push({
                            rkas_id: rkasItem.id,
                            uraian: rkasItem.uraian,
                            uraian_arkas: rkasItem.uraian_arkas || '',
                            volume: rkasVol,
                            sisa_volume_limit: rkasVol,
                            satuan: rkasItem.satuan,
                            harga_satuan: rkasHarga,
                            total: rkasVol * rkasHarga,
                            kegiatan_id: c.kegiatan_id,
                            rekening_id: c.rekening_id,
                        });
                    }
                } else {
                    newItems = newItems.filter((i) => Number(i.rkas_id) !== Number(rkasItem.id));
                }
                return { ...c, items: newItems };
            }),
        );
    };

    const handleToggleCardSelectAll = (cardUid: string, isChecked: boolean) => {
        const visibleItems = rkasItemsByCard[cardUid] || [];
        const visibleIds = visibleItems.map((item) => Number(item.id));
        setKegiatanCards((prev) =>
            prev.map((c) => {
                if (c.uid !== cardUid) return c;
                let newItems = [...c.items];
                if (isChecked) {
                    visibleItems.forEach((item) => {
                        if (!newItems.some((i) => Number(i.rkas_id) === Number(item.id))) {
                            const rkasHarga = Number(item.harga_satuan) || 0;
                            const rkasVol = Number(item.sisa_volume) || 0;
                            newItems.push({
                                rkas_id: item.id,
                                uraian: item.uraian,
                                uraian_arkas: item.uraian_arkas || '',
                                volume: rkasVol,
                                sisa_volume_limit: rkasVol,
                                satuan: item.satuan,
                                harga_satuan: rkasHarga,
                                total: rkasVol * rkasHarga,
                                kegiatan_id: c.kegiatan_id,
                                rekening_id: c.rekening_id,
                            });
                        }
                    });
                } else {
                    newItems = newItems.filter((i) => !visibleIds.includes(Number(i.rkas_id)));
                }
                return { ...c, items: newItems };
            }),
        );
    };

    const handleUpdateCardItemVolume = (cardUid: string, rkasId: number, volume: number) => {
        setKegiatanCards((prev) =>
            prev.map((c) => {
                if (c.uid !== cardUid) return c;
                return {
                    ...c,
                    items: c.items.map((item) =>
                        Number(item.rkas_id) === Number(rkasId)
                            ? { ...item, volume, total: volume * (Number(item.harga_satuan) || 0) }
                            : item,
                    ),
                };
            }),
        );
    };

    const handleUpdateCardItemHargaSatuan = (
        cardUid: string,
        rkasId: number,
        hargaSatuan: number,
    ) => {
        const safeHarga = Number.isFinite(hargaSatuan) && hargaSatuan >= 0 ? hargaSatuan : 0;
        setKegiatanCards((prev) =>
            prev.map((c) => {
                if (c.uid !== cardUid) return c;
                return {
                    ...c,
                    siplah_tax_lock: null,
                    items: c.items.map((item) =>
                        Number(item.rkas_id) === Number(rkasId)
                            ? {
                                  ...item,
                                  harga_satuan: safeHarga,
                                  total: Number(item.volume || 0) * safeHarga,
                              }
                            : item,
                    ),
                };
            }),
        );
    };

    const handleAddKegiatanCard = () => {
        setKegiatanCards((prev) => [...prev, createEmptyKegiatanCard()]);
        setTimeout(() => {
            if (step2ScrollContainerRef.current) {
                step2ScrollContainerRef.current.scrollTo({
                    top: step2ScrollContainerRef.current.scrollHeight,
                    behavior: 'smooth',
                });
            }
        }, 60);
    };

    const handleRemoveKegiatanCard = (cardUid: string) => {
        delete fetchedCardPairRef.current[cardUid];
        setRkasItemsByCard((prev) => {
            const next = { ...prev };
            delete next[cardUid];
            return next;
        });
        setKegiatanCards((prev) => {
            if (prev.length <= 1) return prev;
            return prev.filter((c) => c.uid !== cardUid);
        });
    };

    const handleUpdateCardState = (cardUid: string, updater: (prev: BkuKegiatanCard) => BkuKegiatanCard) => {
        setKegiatanCards((prev) => prev.map((c) => (c.uid === cardUid ? updater(c) : c)));
    };

    useEffect(() => {
        if (!isModalOpen) {
            setKegiatanCards([createEmptyKegiatanCard()]);
            setEditingBkuIds([]);
            setOriginalEditVolumesByCard({});
            originalEditSeedByCardRef.current = {};
            setRkasItemsByCard({});
            setLoadingRkasByCard({});
            setAiVariantIndexByCard({});
            setGeneratingAiCardUid(null);
            fetchedCardPairRef.current = {};
            setIsDuplicateCombinationModalOpen(false);
            setDuplicateCombinationErrorText('');
        }
    }, [isModalOpen]);

    const totalTransaksi = useMemo(
        () => kegiatanCards.reduce((sum, card) => sum + getCardSubtotal(card), 0),
        [kegiatanCards],
    );

    const hasNpwp = !!(data.npwp && data.npwp.trim() !== '' && !data.no_npwp);

    const cardsTaxFingerprint = useMemo(
        () =>
            kegiatanCards
                .map(
                    (c) =>
                        `${c.uid}:${c.rekening_id}:${getCardItemsKey(c)}:${getCardSubtotal(c)}:${c.has_tax}:${c.pajak}:${c.persen_pajak}:${c.has_local_tax}:${c.pajak_daerah}:${c.persen_pajak_daerah}:${c.tax_manually_edited}`,
                )
                .join('|'),
        [kegiatanCards],
    );

    // Hitung & deteksi otomatis pajak per KegiatanCard (PPN threshold menggunakan total seluruh nota)
    useEffect(() => {
        setKegiatanCards((prevCards) => {
            let changed = false;
            const nextCards = prevCards.map((card) => {
                const updated = recalculateCardTaxes(card, totalTransaksi, hasNpwp, fetchedAccounts, true);
                if (updated !== card) {
                    changed = true;
                }
                return updated;
            });
            return changed ? nextCards : prevCards;
        });
    }, [cardsTaxFingerprint, totalTransaksi, hasNpwp, fetchedAccounts]);

    // Delete Confirmation State
    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [isValidationModalOpen, setIsValidationModalOpen] = useState(false);
    const [isDetailModalOpen, setIsDetailModalOpen] = useState(false);
    const [selectedDetailItem, setSelectedDetailItem] = useState<any>(null);

    const [itemToDelete, setItemToDelete] = useState<{ id: number, type: 'penarikan' | 'setor' | 'bku' | 'penerimaan' } | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    // Delete All BKU State
    const [isDeleteAllBkuModalOpen, setIsDeleteAllBkuModalOpen] = useState(false);
    const [isDeletingAll, setIsDeletingAll] = useState(false);

    const openDetailModal = (item: any) => {
        setSelectedDetailItem(item);
        setIsDetailModalOpen(true);
    };

    // Helper for currency formatting - SAFER VERSION
    const formatCurrency = (number: number | string | undefined | null) => {
        const val = typeof number === 'string' ? parseFloat(number) : number;
        if (val === undefined || val === null || isNaN(val)) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            }).format(0);
        }
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }).format(val);
    };

    // Form handling for Penarikan Tunai
    const tarikForm = useForm({
        [penganggaranFk]: penganggaran.id,
        tanggal_penarikan: '',
        jumlah_penarikan: '',
    });

    // Form handling for Setor Tunai
    const setorForm = useForm({
        [penganggaranFk]: penganggaran.id,
        tanggal_setor: '',
        jumlah_setor: '',
    });

    // Form handling for Tutup BKU
    const tutupForm = useForm({
        [penganggaranFk]: penganggaran.id,
        bulan: bulan,
        bunga_bank: '',
        pajak_bunga: '',
        tanggal_tutup: '',
    });

    const steps = [
        { number: 1, title: "Detail Transaksi" },
        { number: 2, title: "Detail Barang/Jasa" },
        { number: 3, title: "Perhitungan Pajak" }
    ];

    // Date constraints
    const yearInt = parseInt(tahun);

    // Map Indonesian month names to indices (0-11)
    const monthMap: { [key: string]: number } = {
        'januari': 0, 'februari': 1, 'maret': 2, 'april': 3, 'mei': 4, 'juni': 5,
        'juli': 6, 'agustus': 7, 'september': 8, 'oktober': 9, 'november': 10, 'desember': 11
    };

    const normalizedBulan = bulan.toLowerCase();
    const currentMonthIndex = monthMap[normalizedBulan] ?? 0;

    const startOfActiveMonth = new Date(yearInt, currentMonthIndex, 1);
    // Last day of the active month (day 0 of next month returns last day of previous)
    const endOfActiveMonth = new Date(yearInt, currentMonthIndex + 1, 0);

    // Find the earliest date of fund reception (termasuk tanggal SiLPA / saldo awal bila ada)
    // Gunakan parseLocalDate agar tidak terjadi timezone offset (UTC → WIB)
    const earliestReceptionDate = (penerimaanDanas || [])
        .flatMap((p: any) => {
            const dates: Date[] = [];
            if (p.tanggal_terima) {
                dates.push(parseLocalDate(p.tanggal_terima));
            }
            if (Number(p.saldo_awal || 0) > 0 && p.tanggal_saldo_awal) {
                dates.push(parseLocalDate(p.tanggal_saldo_awal));
            }
            return dates;
        })
        .sort((a: Date, b: Date) => a.getTime() - b.getTime())[0];

    const disabledWithdrawalDates = [
        { before: startOfActiveMonth },
        { after: endOfActiveMonth },
        // Disable dates before the first fund reception
        ...(earliestReceptionDate ? [{ before: earliestReceptionDate }] : [])
    ];

    // Find the earliest date of cash withdrawal (Penarikan Tunai) - Adjusted for Stages
    // Gunakan parseLocalDate agar tidak terjadi timezone offset (UTC → WIB)
    const globalEarliestWithdrawal = (penarikanTunais || [])
        .map((p: any) => parseLocalDate(p.tanggal_penarikan))
        .sort((a: Date, b: Date) => a.getTime() - b.getTime())[0];

    // Stage 2 Logic (July - December)
    const isStage2 = currentMonthIndex >= 6; // July index is 6
    const startOfStage2 = new Date(yearInt, 6, 1);

    // Gunakan parseLocalDate agar tidak terjadi timezone offset (UTC → WIB)
    const earliestStage2Withdrawal = (penarikanTunais || [])
        .map((p: any) => parseLocalDate(p.tanggal_penarikan))
        .filter((d: Date) => d >= startOfStage2)
        .sort((a: Date, b: Date) => a.getTime() - b.getTime())[0];

    // If in Stage 2 and there is a Stage 2 withdrawal, enforce it. Otherwise use global.
    const effectiveEarliestWithdrawal = (isStage2 && earliestStage2Withdrawal)
        ? earliestStage2Withdrawal
        : globalEarliestWithdrawal;

    const disabledDepositDates = [
        { before: startOfActiveMonth },
        { after: endOfActiveMonth },
        // Disable dates before the effective earliest cash withdrawal
        ...(effectiveEarliestWithdrawal ? [{ before: effectiveEarliestWithdrawal }] : [])
    ];

    const clearStep1Errors = () => {
        setTanggalTransaksiError('');
        setJenisTransaksiError('');
        setAlamatTokoError('');
        setNpwpError('');
        clearErrors();
    };

    const openCreateModal = () => {
        if (!canWrite) return;
        setIsEditMode(false);
        setEditingBkuId(null);
        setEditingBkuIds([]);
        setOriginalJenisTransaksi('');
        setKegiatanCards([createEmptyKegiatanCard()]);
        setOriginalEditVolumesByCard({});
        originalEditSeedByCardRef.current = {};
        setRkasItemsByCard({});
        fetchedCardPairRef.current = {};
        resetSiplahPickerState();
        clearStep1Errors();
        reset();
        setCurrentStep(1);
        setIsModalOpen(true);
    };

    const closeModal = () => {
        // Jangan tutup modal utama jika modal tarif pajak sedang terbuka
        if (showTarifModal) return;
        setIsModalOpen(false);
        setIsEditMode(false);
        setEditingBkuId(null);
        setEditingBkuIds([]);
        setOriginalJenisTransaksi('');
        setKegiatanCards([createEmptyKegiatanCard()]);
        setOriginalEditVolumesByCard({});
        originalEditSeedByCardRef.current = {};
        setRkasItemsByCard({});
        fetchedCardPairRef.current = {};
        resetSiplahPickerState();
        clearStep1Errors();
        setCurrentStep(1);
        reset();
    };

    // Search Toko Handler (debounced)
    const handleSearchToko = (value: string) => {
        setData('nama_toko', value);
        
        if (tokoSearchRef.current) {
            clearTimeout(tokoSearchRef.current);
        }

        if (value.trim().length < 2) {
            setTokoResults([]);
            setShowTokoDropdown(false);
            return;
        }

        // Tampilkan dropdown segera dengan status "Mencari..."
        setShowTokoDropdown(true);
        setIsSearchingToko(true);

        tokoSearchRef.current = setTimeout(() => {
            console.log("Searching toko for:", value);
            axios.get(vroute('api.bku.search-toko', { q: value }))
                .then(res => {
                    console.log("Search response:", res.data);
                    if (res.data.success) {
                        setTokoResults(res.data.data || []);
                    } else {
                        setTokoResults([]);
                    }
                })
                .catch(err => {
                    console.error("Search error:", err.response || err);
                    setTokoResults([]);
                })
                .finally(() => {
                    setIsSearchingToko(false);
                });
        }, 500); // 500ms debounce
    };

    const selectToko = (toko: any) => {
        setData((prevData: any) => ({
            ...prevData,
            nama_toko: toko.nama_toko || '',
            alamat_toko: toko.alamat_toko || '',
            nomor_telepon: toko.nomor_telepon || '',
            npwp: toko.npwp || '',
            no_npwp: !toko.npwp || toko.npwp === '-' || String(toko.npwp).trim() === ''
        }));
        setShowTokoDropdown(false);
    };

    const addNewToko = () => {
        // Cukup tutup dropdown, nama_toko sudah terisi dari input
        setShowTokoDropdown(false);
    };

    // Search Penerima Pembayaran Handler (debounced)
    const handleSearchPenerima = (value: string) => {
        setData('nama_penerima_pembayaran', value);
        
        if (penerimaSearchRef.current) {
            clearTimeout(penerimaSearchRef.current);
        }

        if (value.trim().length < 2) {
            setPenerimaResults([]);
            setShowPenerimaDropdown(false);
            return;
        }

        setShowPenerimaDropdown(true);
        setIsSearchingPenerima(true);

        penerimaSearchRef.current = setTimeout(() => {
            axios.get(vroute('api.bku.search-penerima', { q: value }))
                .then(res => {
                    if (res.data.success) {
                        setPenerimaResults(res.data.data || []);
                    } else {
                        setPenerimaResults([]);
                    }
                })
                .catch(err => {
                    console.error("Search error:", err.response || err);
                    setPenerimaResults([]);
                })
                .finally(() => {
                    setIsSearchingPenerima(false);
                });
        }, 500);
    };

    const selectPenerima = (penerima: any) => {
        setData({
            ...data,
            nama_penerima_pembayaran: penerima.nama_penerima_pembayaran || '',
            alamat_toko: penerima.alamat_toko || '',
            nomor_telepon: penerima.nomor_telepon || '',
            npwp: penerima.npwp || '',
            no_npwp: !penerima.npwp || penerima.npwp === '-' || String(penerima.npwp).trim() === ''
        });
        setShowPenerimaDropdown(false);
    };

    const addNewPenerima = () => {
        setShowPenerimaDropdown(false);
    };


    const generateNextBpu = () => {
        // Jika tidak ada lastNoteNumber, mulai dari BPU-001
        if (!lastNoteNumber) return 'BPU-001';
        
        // Cari angka terakhir dari BPU-XXX
        const match = lastNoteNumber.match(/BPU-(\d+)/);
        if (match) {
            const nextNumber = parseInt(match[1]) + 1;
            return `BPU-${String(nextNumber).padStart(3, '0')}`;
        }
        
        return 'BPU-001';
    };

    const hasZeroBalanceForSelectedJenis = (jenis: string): boolean => {
        if (jenis !== 'Tunai' && jenis !== 'Nontunai') return false;
        if (isEditMode && originalJenisTransaksi && jenis === originalJenisTransaksi) {
            return false;
        }
        const availableSaldo = jenis === 'Tunai' ? Number(saldoTunai || 0) : Number(saldoNonTunai || 0);
        return availableSaldo <= 0;
    };

    const focusJenisTransaksi = () => {
        setTimeout(() => {
            const element = document.getElementById('jenis_transaksi');
            if (element) element.focus();
        }, 0);
    };

    const findDuplicateCombinationCards = (noteNumber: string): Record<string, string> => {
        const normalizedNote = String(noteNumber || '').trim().toLowerCase();
        if (!normalizedNote) return {};

        const excludedIds = new Set<number>(
            isEditMode
                ? (editingBkuIds.length > 0 ? editingBkuIds : editingBkuId ? [editingBkuId] : [])
                : [],
        );

        const conflicts: Record<string, string> = {};
        const seenInModal = new Map<string, string>();

        kegiatanCards.forEach((card) => {
            if (!card.kegiatan_id || !card.rekening_id) return;
            const pairKey = `${card.kegiatan_id}-${card.rekening_id}`;

            if (seenInModal.has(pairKey)) {
                const firstUid = seenInModal.get(pairKey)!;
                conflicts[firstUid] = 'Nomor nota, kegiatan, dan rekening belanja ini sudah ada.';
                conflicts[card.uid] = 'Nomor nota, kegiatan, dan rekening belanja ini sudah ada.';
                return;
            }
            seenInModal.set(pairKey, card.uid);

            const existsInDb = (allUsedNotes || []).some((n: any) => {
                if (excludedIds.has(Number(n.id))) return false;
                const noteA = String(n.id_transaksi || '').trim().toLowerCase();
                const noteB = String(n.nomor_nota || '').trim().toLowerCase();
                if (noteA !== normalizedNote && noteB !== normalizedNote) return false;
                return (
                    String(n.kode_kegiatan_id || '') === String(card.kegiatan_id) &&
                    String(n.rekening_belanja_id || '') === String(card.rekening_id)
                );
            });

            if (existsInDb) {
                conflicts[card.uid] = 'Nomor nota, kegiatan, dan rekening belanja ini sudah ada.';
            }
        });

        return conflicts;
    };

    const duplicateCardConflicts = useMemo(
        () => findDuplicateCombinationCards(data.nomor_nota),
        [kegiatanCards, data.nomor_nota, allUsedNotes, isEditMode, editingBkuId, editingBkuIds],
    );

    const nextStep = () => {
        if (currentStep === 1) {
            if (data.jenis_transaksi && hasZeroBalanceForSelectedJenis(data.jenis_transaksi)) {
                setJenisTransaksiError('Belum ada penerimaan pada jenis transaksi ini');
                focusJenisTransaksi();
                return;
            } else if (!data.tanggal_transaksi) {
                setTanggalTransaksiError('Wajib di isi');
                setTimeout(() => {
                    const element = document.getElementById('tanggal_transaksi');
                    if (element) element.focus();
                }, 0);
                return;
            } else if (!data.jenis_transaksi) {
                setJenisTransaksiError('Wajib pilih jenis transaksi');
                focusJenisTransaksi();
                return;
            } else if (!data.alamat_toko) {
                setAlamatTokoError('Wajib di isi');
                setTimeout(() => {
                    const element = document.getElementById('alamat_toko');
                    if (element) element.focus();
                }, 0);
                return;
            } else if (!data.npwp && !data.no_npwp) {
                setNpwpError('Wajib di isi. Centang jika tidak memiliki NPWP.');
                return;
            }
        }
        
        if (currentStep === 2) {
            if (data.nomor_nota && Object.keys(duplicateCardConflicts).length > 0) {
                setDuplicateCombinationErrorText('');
                setIsDuplicateCombinationModalOpen(true);
                return;
            }

            // Jika masih kosong, tampilkan konfirmasi auto-generate BPU-XXX.
            if (!data.nomor_nota) {
                setIsNoteConfirmationOpen(true);
                return;
            }
        }

        setJenisTransaksiError('');
        setNpwpError('');
        setCurrentStep(prev => Math.min(prev + 1, 3));
    };

    const handleConfirmEmptyNote = () => {
        const nextBpu = generateNextBpu();
        setData('nomor_nota', nextBpu);
        setIsNoteConfirmationOpen(false);
        const conflicts = findDuplicateCombinationCards(nextBpu);
        if (Object.keys(conflicts).length > 0) {
            setDuplicateCombinationErrorText('');
            setIsDuplicateCombinationModalOpen(true);
            return;
        }
        // Lanjut ke step berikutnya setelah auto-generate
        setTimeout(() => {
            setCurrentStep(3);
        }, 100);
    };

    const prevStep = () => {
        setCurrentStep(prev => Math.max(prev - 1, 1));
    };



    // Helper format nominal tanpa prefix "Rp" untuk input & tombol Isi Maksimal
    const formatNominalInput = (numberValue: number) => {
        return formatCurrency(numberValue).replace('Rp', '').trim();
    };

    // Handle Currency Format for Tarik/Setor
    const handleCurrencyChange = (e: React.ChangeEvent<HTMLInputElement>, formHandler: any, field: string) => {
        let value = e.target.value.replace(/[^0-9]/g, '');
        const numberValue = parseInt(value, 10);
        if (!isNaN(numberValue)) {
            formHandler.setData(field, formatNominalInput(numberValue));
        } else {
            formHandler.setData(field, '');
        }
    };

    // Submit Handlers
    const submitTarikTunai = (e: React.FormEvent) => {
        e.preventDefault();

        // Parse amount (remove dots/formatting)
        const amountStr = String(tarikForm.data.jumlah_penarikan).replace(/\./g, '');
        const amount = parseInt(amountStr, 10);

        // Validation Logic
        if (saldoNonTunai <= 0) {
            tarikForm.setError('jumlah_penarikan', 'Saldo Non Tunai kosong, tidak dapat melakukan penarikan.');
            return;
        }

        if (isNaN(amount) || amount <= 0) {
            tarikForm.setError('jumlah_penarikan', 'Jumlah penarikan harus lebih dari 0.');
            return;
        }

        if (amount > saldoNonTunai) {
            tarikForm.setError('jumlah_penarikan', 'Jumlah penarikan melebihi Saldo Non Tunai tersedia.');
            return;
        }

        tarikForm.clearErrors();

        tarikForm.transform((data) => ({
            ...data,
            jumlah_penarikan: amount
        }));

        tarikForm.post(vroute('penarikan-tunai.store'), {
            onSuccess: () => {
                setIsTarikTunaiOpen(false);
                tarikForm.reset();
            }
        });
    };

    const submitSetorTunai = (e: React.FormEvent) => {
        e.preventDefault();

        // Parse amount (remove dots/formatting)
        const amountStr = String(setorForm.data.jumlah_setor).replace(/\./g, '');
        const amount = parseInt(amountStr, 10);

        if (isNaN(amount) || amount <= 0) {
            setorForm.setError('jumlah_setor', 'Jumlah setor harus lebih dari 0.');
            return;
        }

        // Use transform instead of direct post to ensure clean data is sent
        setorForm.transform((data) => ({
            ...data,
            jumlah_setor: String(amount) // Send as string or number depending on backend, usually numbers are fine but form helpers sometimes prefer matching types. Backend expects numeric.
        }));

        setorForm.post(vroute('setor-tunai.store'), {
            onSuccess: () => {
                setIsSetorTunaiOpen(false);
                setorForm.reset();
            }
        });
    };

    const submitTutupBku = (e: React.FormEvent) => {
        e.preventDefault();

        // Sanitize inputs first
        const bungaBankRaw = tutupForm.data.bunga_bank ? String(tutupForm.data.bunga_bank).replace(/[^0-9]/g, '') : '0';
        const pajakBungaRaw = tutupForm.data.pajak_bunga ? String(tutupForm.data.pajak_bunga).replace(/[^0-9]/g, '') : '0';

        tutupForm.transform((data) => ({
            ...data,
            bunga_bank: bungaBankRaw,
            pajak_bunga: pajakBungaRaw,
        }));

        tutupForm.post(vroute('bku.tutup'), {
            onSuccess: () => {
                setIsTutupBkuOpen(false);
                tutupForm.reset();
            },
            onError: (errors: any) => {
                console.error("BKU Closure Error:", errors);
            }
        });
    };

    const submitBku = (e: React.FormEvent) => {
        e.preventDefault();

        if (!data.alamat_toko) {
            setAlamatTokoError('Wajib di isi');
            // Modal removed as per request
            return;
        }
        setAlamatTokoError('');

        transform((formData) => {
            const activeCards = kegiatanCards.filter((card) => card.items.length > 0);
            const allFlatItems = activeCards.flatMap((card) =>
                card.items.map((item) => ({
                    id: item.rkas_id,
                    uraian_text: item.uraian,
                    uraian_arkas: item.uraian_arkas || null,
                    satuan: item.satuan,
                    jumlah_belanja: item.total,
                    volume: item.volume,
                    harga_satuan: item.harga_satuan,
                    kegiatan_id: item.kegiatan_id || card.kegiatan_id,
                    rekening_id: item.rekening_id || card.rekening_id,
                })),
            );

            const kegiatanEntries = activeCards.map((card) => ({
                bku_id: card.bku_id,
                kegiatan_id: card.kegiatan_id,
                rekening_id: card.rekening_id,
                uraian_opsional: card.uraian_opsional,
                pajak: card.has_tax ? card.pajak : null,
                persen_pajak: card.has_tax ? card.persen_pajak : null,
                total_pajak: card.has_tax ? card.total_pajak : 0,
                pajak_daerah: card.has_local_tax ? card.pajak_daerah : null,
                persen_pajak_daerah: card.has_local_tax ? card.persen_pajak_daerah : null,
                total_pajak_daerah: card.has_local_tax ? card.total_pajak_daerah : 0,
                uraian_items: card.items.map((item) => ({
                    id: item.rkas_id,
                    uraian_text: item.uraian,
                    uraian_arkas: item.uraian_arkas || null,
                    satuan: item.satuan,
                    jumlah_belanja: item.total,
                    volume: item.volume,
                    harga_satuan: item.harga_satuan,
                    kegiatan_id: item.kegiatan_id || card.kegiatan_id,
                    rekening_id: item.rekening_id || card.rekening_id,
                })),
            }));

            const firstCard = activeCards[0];

            return {
                ...formData,
                uraian_opsional: firstCard?.uraian_opsional || '',
                nama_penyedia: formData.nama_toko,
                nama_penerima: formData.nama_penerima_pembayaran,
                alamat: formData.alamat_toko,
                jenis_transaksi: formData.jenis_transaksi === 'Tunai' ? 'tunai' : 'non-tunai',
                kode_kegiatan_id: activeCards.map((c) => c.kegiatan_id),
                kode_rekening_id: activeCards.map((c) => c.rekening_id),
                uraian_items: allFlatItems,
                kegiatan_entries: kegiatanEntries,
                ...(isEditMode && editingBkuIds.length > 0 ? { sibling_bku_ids: editingBkuIds } : {}),
                pajak: firstCard?.has_tax ? firstCard.pajak : null,
                persen_pajak: firstCard?.has_tax ? firstCard.persen_pajak : null,
                total_pajak: firstCard?.has_tax ? firstCard.total_pajak : 0,
                pajak_daerah: firstCard?.has_local_tax ? firstCard.pajak_daerah : null,
                persen_pajak_daerah: firstCard?.has_local_tax ? firstCard.persen_pajak_daerah : null,
                total_pajak_daerah: firstCard?.has_local_tax ? firstCard.total_pajak_daerah : 0,
            };
        });

        const handleSubmitError = (err: any) => {
            if (err?.jenis_transaksi) {
                setJenisTransaksiError(err.jenis_transaksi);
                setCurrentStep(1);
                focusJenisTransaksi();
            } else if (err?.nomor_nota) {
                setDuplicateCombinationErrorText(String(err.nomor_nota));
                setCurrentStep(2);
                setIsDuplicateCombinationModalOpen(true);
            }
        };

        if (isEditMode && editingBkuId) {
            put(vroute('bku.update', editingBkuId), {
                onSuccess: () => {
                    closeModal();
                },
                onError: (errors: any) => {
                    console.error("Update BKU Error:", errors);
                    handleSubmitError(errors);
                },
                preserveScroll: true,
            });
        } else {
            post(vroute('bku.store'), {
                onSuccess: () => {
                    closeModal();
                },
                onError: (errors: any) => {
                    console.error("Store BKU Error:", errors);
                    handleSubmitError(errors);
                },
                preserveScroll: true,
            });
        }
    };

    const handleReopenBku = () => {
        if (!canWrite) return;
        setIsReopenModalOpen(true);
    };

    const confirmReopen = () => {
        setIsReopening(true);
        router.post(vroute('bku.reopen'), {
            [penganggaranFk]: penganggaran.id,
            bulan: bulan
        }, {
            onSuccess: () => {
                setIsReopenModalOpen(false);
                setIsReopening(false);
            },
            onFinish: () => {
                setIsReopening(false);
            }
        });
    };



    const openLaporPajakModal = (id: number, currentData: any) => {
        if (!canWrite) return;
        setLaporPajakTarget({
            id,
            tanggal_lapor: currentData.tanggal_lapor || '',
            kode_masa_pajak: currentData.kode_masa_pajak || '',
            ntpn: currentData.ntpn || '',
        });
    };

    const openLaporPajakDaerahModal = (id: number, currentData: any) => {
        if (!canWrite) return;
        setLaporPajakDaerahTarget({
            id,
            tanggal_lapor_pajak_daerah: currentData.tanggal_lapor_pajak_daerah || '',
            nomor_bukti_lapor_pajak_daerah: currentData.nomor_bukti_lapor_pajak_daerah || '',
            pajak_daerah: currentData.pajak_daerah || 'PB1',
            persen_pajak_daerah: currentData.persen_pajak_daerah || '',
            total_pajak_daerah: currentData.total_pajak_daerah || 0,
            uraian: getDisplayBkuUraian(currentData),
        });
    };

    const matchesActiveMonthYear = (rawDate: string | null | undefined): boolean => {
        if (!rawDate) return false;
        const monthMap: { [key: string]: number } = {
            'januari': 0, 'februari': 1, 'maret': 2, 'april': 3, 'mei': 4, 'juni': 5,
            'juli': 6, 'agustus': 7, 'september': 8, 'oktober': 9, 'november': 10, 'desember': 11
        };

        const itemDate = parseLocalDate(rawDate);
        const itemMonth = itemDate.getMonth();
        const itemYear = itemDate.getFullYear();

        const normalizedBulan = bulan.toLowerCase();
        const targetMonth = monthMap[normalizedBulan];
        const targetYear = parseInt(tahun);

        if (targetMonth === undefined) {
            const formattedMonth = format(itemDate, 'MMMM', { locale: id }).toLowerCase();
            return formattedMonth === normalizedBulan && String(itemYear) === String(tahun);
        }

        return itemMonth === targetMonth && itemYear === targetYear;
    };

    // Combine and Sort Transactions for Display
    const combinedTransactions = [
        // Dana SiLPA / Saldo Awal Tahun Sebelumnya
        ...(penerimaanDanas || []).filter((item: any) => {
            return Number(item.saldo_awal || 0) > 0 && matchesActiveMonthYear(item.tanggal_saldo_awal);
        }).map((item: any) => ({
            ...item,
            type: 'saldo_awal',
            silpa_tahun: Math.max(2000, (parseInt(String(tahun), 10) || new Date().getFullYear()) - 1),
        })),

        // Penerimaan Dana
        ...(penerimaanDanas || []).filter((item: any) => {
            return matchesActiveMonthYear(item.tanggal_terima);
        }).map((item: any) => ({ ...item, type: 'penerimaan' })),

        // Penarikan Tunai
        ...(penarikanTunais || []).filter((item: any) => {
            if (!item.tanggal_penarikan) return false;

            const monthMap: { [key: string]: number } = {
                'januari': 0, 'februari': 1, 'maret': 2, 'april': 3, 'mei': 4, 'juni': 5,
                'juli': 6, 'agustus': 7, 'september': 8, 'oktober': 9, 'november': 10, 'desember': 11
            };

            const itemDate = new Date(item.tanggal_penarikan);
            const itemMonth = itemDate.getMonth();
            const itemYear = itemDate.getFullYear();

            const normalizedBulan = bulan.toLowerCase();
            const targetMonth = monthMap[normalizedBulan];
            const targetYear = parseInt(tahun);

            if (targetMonth === undefined) {
                const formattedMonth = format(itemDate, 'MMMM', { locale: id }).toLowerCase();
                return formattedMonth === normalizedBulan && String(itemYear) === String(tahun);
            }

            return itemMonth === targetMonth && itemYear === targetYear;
        }).map((item: any) => ({ ...item, type: 'penarikan' })),

        // Setor Tunai
        ...(setorTunais || []).filter((item: any) => {
            if (!item.tanggal_setor) return false;

            const monthMap: { [key: string]: number } = {
                'januari': 0, 'februari': 1, 'maret': 2, 'april': 3, 'mei': 4, 'juni': 5,
                'juli': 6, 'agustus': 7, 'september': 8, 'oktober': 9, 'november': 10, 'desember': 11
            };

            const itemDate = new Date(item.tanggal_setor);
            const itemMonth = itemDate.getMonth();
            const itemYear = itemDate.getFullYear();

            const normalizedBulan = bulan.toLowerCase();
            const targetMonth = monthMap[normalizedBulan];
            const targetYear = parseInt(tahun);

            if (targetMonth === undefined) {
                const formattedMonth = format(itemDate, 'MMMM', { locale: id }).toLowerCase();
                return formattedMonth === normalizedBulan && String(itemYear) === String(tahun);
            }

            return itemMonth === targetMonth && itemYear === targetYear;
        }).map((item: any) => ({ ...item, type: 'setor' })),

        // BKU Regular
        ...(bkuData || []).map((item: any) => ({ ...item, type: 'bku' }))
    ].sort((a: any, b: any) => {
        const resolveSortRawDate = (row: any) =>
            row.type === 'saldo_awal'
                ? row.tanggal_saldo_awal
                : row.tanggal_terima || row.tanggal_transaksi || row.tanggal_penarikan || row.tanggal_setor;
        const dateA = parseLocalDate(resolveSortRawDate(a)).getTime();
        const dateB = parseLocalDate(resolveSortRawDate(b)).getTime();
        if (dateA !== dateB) return dateA - dateB;
        if (a.type === 'saldo_awal' && b.type !== 'saldo_awal') return -1;
        if (b.type === 'saldo_awal' && a.type !== 'saldo_awal') return 1;
        return 0;
    });

    // Filter Transactions based on Search
    const filteredTransactions = combinedTransactions.filter((item: any) => {
        if (!searchQuery) return true;
        const lowerQuery = searchQuery.toLowerCase();

        const safeString = (val: any) => String(val || '').toLowerCase();

        if (item.type === 'saldo_awal') {
            return safeString('dana silpa').includes(lowerQuery) ||
                safeString('saldo awal').includes(lowerQuery) ||
                safeString(item.silpa_tahun).includes(lowerQuery) ||
                safeString(item.saldo_awal).includes(lowerQuery) ||
                safeString(format(parseLocalDate(item.tanggal_saldo_awal), 'd MMM yyyy', { locale: id })).includes(lowerQuery);
        }
        if (item.type === 'penerimaan') {
            return safeString('Penerimaan Dana').includes(lowerQuery) ||
                safeString(item.sumber_dana).includes(lowerQuery) ||
                safeString(item.is_dana_lainnya ? 'dana lainnya' : '').includes(lowerQuery) ||
                safeString(item.jumlah_dana).includes(lowerQuery) ||
                safeString(format(parseLocalDate(item.tanggal_terima), 'd MMM yyyy', { locale: id })).includes(lowerQuery);
        }
        if (item.type === 'penarikan') {
            return safeString('Tarik Tunai').includes(lowerQuery) ||
                safeString(item.jumlah_penarikan).includes(lowerQuery) ||
                safeString(format(new Date(item.tanggal_penarikan), 'd MMM yyyy', { locale: id })).includes(lowerQuery);
        }
        if (item.type === 'setor') {
            return safeString('Setor Tunai').includes(lowerQuery) ||
                safeString(item.jumlah_setor).includes(lowerQuery) ||
                safeString(format(new Date(item.tanggal_setor), 'd MMM yyyy', { locale: id })).includes(lowerQuery);
        }

        // Regular BKU
        const details = item.uraian_details || item.uraianDetails || [];
        return safeString(item.id_transaksi).includes(lowerQuery) ||
            safeString(item.id_transaksi_arkas).includes(lowerQuery) ||
            safeString(item.nomor_nota).includes(lowerQuery) ||
            safeString(item.nomor_nota_arkas).includes(lowerQuery) ||
            safeString(item.tanggal_transaksi).includes(lowerQuery) ||
            safeString(item.kode_kegiatan?.sub_program).includes(lowerQuery) ||
            safeString(item.uraian).includes(lowerQuery) ||
            safeString(item.uraian_opsional).includes(lowerQuery) ||
            safeString(item.uraian_arkas).includes(lowerQuery) ||
            safeString(item.rekening_belanja?.rincian_objek).includes(lowerQuery) ||
            safeString(item.jenis_transaksi).includes(lowerQuery) ||
            safeString(item.total_transaksi_kotor).includes(lowerQuery) ||
            safeString(item.nama_toko).includes(lowerQuery) ||
            safeString(item.nama_penerima_pembayaran).includes(lowerQuery) ||
            details.some((d: any) => safeString(d.uraian).includes(lowerQuery) || safeString(d.uraian_arkas).includes(lowerQuery));
    });

    const handleEditClick = (item: any) => {
        if (!canWrite) return;
        const normalizedJenis = item.jenis_transaksi
            ? (item.jenis_transaksi.toLowerCase() === 'tunai' ? 'Tunai' : 'Nontunai')
            : '';
        setIsEditMode(true);
        setEditingBkuId(item.id);
        setOriginalJenisTransaksi(normalizedJenis);
        clearStep1Errors();

        // Kumpulkan semua baris BKU dengan Nomor Nota (id_transaksi) yang sama pada bulan aktif
        const noteKey = String(item.id_transaksi || '').trim();
        const siblingRows = noteKey
            ? (bkuData || [])
                  .filter(
                      (row: any) =>
                          !row.is_bunga_record && String(row.id_transaksi || '').trim() === noteKey,
                  )
                  .sort((a: any, b: any) => Number(a.id) - Number(b.id))
            : [item];
        const rowsToLoad = siblingRows.length > 0 ? siblingRows : [item];

        const { cards, seedVolumesByCardUid } = buildKegiatanCardsFromBkuRows(rowsToLoad);
        fetchedCardPairRef.current = {};
        setEditingBkuIds(rowsToLoad.map((r: any) => Number(r.id)).filter((id: number) => id > 0));
        setKegiatanCards(cards);
        originalEditSeedByCardRef.current = seedVolumesByCardUid;
        setOriginalEditVolumesByCard(seedVolumesByCardUid);

        const isNoEntity = !!(item.nama_penerima_pembayaran && !item.nama_toko);

        setData({
            [penganggaranFk]: penganggaran.id,
            bulan: bulan,
            is_siplah: Boolean(item.is_siplah || item.ntpn === '-'),
            tanggal_transaksi: item.tanggal_transaksi ? String(item.tanggal_transaksi).split(' ')[0] : '',
            jenis_transaksi: normalizedJenis,
            no_entity: isNoEntity,
            nama_toko: item.nama_toko || '',
            nama_penerima_pembayaran: item.nama_penerima_pembayaran || '',
            alamat_toko: item.alamat_toko || '',
            nomor_telepon: item.nomor_telepon || '',
            npwp: item.npwp || '',
            no_npwp: !item.npwp || item.npwp === '-' || item.npwp === '',
            nomor_nota: item.id_transaksi || '',
            tanggal_nota: item.tanggal_transaksi ? String(item.tanggal_transaksi).split(' ')[0] : '',
            id_transaksi_arkas: item.id_transaksi_arkas || '',
            nomor_nota_arkas: item.nomor_nota_arkas || '',
            items: cards.flatMap((c) => c.items),
            bebas_pajak: !item.total_pajak && !item.total_pajak_daerah,
            has_tax: !!(item.pajak && Number(item.total_pajak) > 0),
            pajak: item.pajak || 'PPN',
            persen_pajak: item.persen_pajak || '',
            total_pajak: Number(item.total_pajak || 0),
            has_local_tax: !!(item.pajak_daerah && Number(item.total_pajak_daerah) > 0),
            pajak_daerah: item.pajak_daerah || 'PB1',
            persen_pajak_daerah: item.persen_pajak_daerah || '',
            total_pajak_daerah: Number(item.total_pajak_daerah || 0),
            bunga_bank: '',
            pajak_bunga: '',
        });

        setCurrentStep(1);
        setIsModalOpen(true);
    };

    const handleDeleteClick = (id: number, type: 'penarikan' | 'setor' | 'bku' | 'penerimaan') => {
        if (!canWrite) return;
        if (type === 'penerimaan') {
            // Check if there are any Penarikan Tunai in the same month
            const hasWithdrawals = combinedTransactions.some((t: any) => t.type === 'penarikan');
            if (hasWithdrawals) {
                setIsValidationModalOpen(true);
                return;
            }
        }
        setItemToDelete({ id, type });
        setIsDeleteModalOpen(true);
    };

    const confirmDelete = () => {
        if (!itemToDelete) return;

        setIsDeleting(true);
        const { id, type } = itemToDelete;

        if (type === 'penarikan') {
            router.delete(vroute('penarikan-tunai.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    setIsDeleteModalOpen(false);
                    setItemToDelete(null);
                    setIsDeleting(false);
                },
                onError: () => {
                    setIsDeleting(false);
                }
            });
        } else if (type === 'penerimaan') {
            router.delete(vroute('penerimaan-dana.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    setIsDeleteModalOpen(false);
                    setItemToDelete(null);
                    setIsDeleting(false);
                },
                onError: () => {
                    setIsDeleting(false);
                }
            });
        } else if (type === 'setor') {
            router.delete(vroute('setor-tunai.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    setIsDeleteModalOpen(false);
                    setItemToDelete(null);
                    setIsDeleting(false);
                },
                onError: () => {
                    setIsDeleting(false);
                }
            });
        } else {
            router.delete(vroute('bku.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    setIsDeleteModalOpen(false);
                    setItemToDelete(null);
                    setIsDeleting(false);
                },
                onError: () => {
                    setIsDeleting(false);
                }
            });
        }
    };


    const confirmDeleteAllBku = () => {
        setIsDeletingAll(true);
        router.post(vroute('bku.destroy-period'), {
            [penganggaranFk]: penganggaran.id,
            bulan: bulan
        }, {
            onSuccess: () => {
                setIsDeleteAllBkuModalOpen(false);
                setIsDeletingAll(false);
            },
            onError: () => {
                setIsDeletingAll(false);
            },
            onFinish: () => {
                setIsDeletingAll(false);
            }
        });
    };


    const renderStep1 = () => (
        <div className="space-y-4">
            {/* Panel 0: Belanja SIPLah + Deteksi Otomatis Nota SIPLah dari ARKAS */}
            <div className={`rounded-2xl border p-4 transition-colors ${data.is_siplah ? 'border-emerald-300/80 bg-pastel-mint/45 dark:border-emerald-400/25 dark:bg-emerald-500/[0.08]' : 'border-slate-100 bg-slate-50/60 dark:border-white/5 dark:bg-white/[0.02]'}`}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <label className="inline-flex cursor-pointer items-start gap-2.5">
                        <input
                            type="checkbox"
                            checked={data.is_siplah}
                            onChange={(e) => handleToggleSiplah(e.target.checked)}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-emerald-600 shadow-sm focus:ring-emerald-200/60 dark:border-white/20 dark:bg-white/5"
                        />
                        <div>
                            <span className="block text-[12px] font-extrabold text-slate-800 dark:text-white">
                                Centang pembelanjaan ini jika belanja di SIPLah
                            </span>
                            <span className="mt-0.5 block text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                Pajak belanja SIPLah dipotong &amp; disetorkan langsung oleh mitra SIPLah (otomatis lunas dengan No. Bukti &quot;-&quot;).
                            </span>
                        </div>
                    </label>

                    {data.is_siplah && supportsArkas && (
                        <button
                            type="button"
                            onClick={() => void fetchArkasSiplahNotas()}
                            disabled={isLoadingSiplahArkas}
                            className="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/25 bg-emerald-600 px-3 py-1.5 text-[11px] font-extrabold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-emerald-500 dark:hover:bg-emerald-400"
                        >
                            {isLoadingSiplahArkas ? (
                                <svg className="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none">
                                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                </svg>
                            ) : (
                                <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-5.2-5.2M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z" />
                                </svg>
                            )}
                            {isLoadingSiplahArkas ? 'Mendeteksi...' : 'Deteksi SIPLah dari ARKAS'}
                        </button>
                    )}
                </div>

                {data.is_siplah && supportsArkas && (
                    <div className="mt-3 space-y-2.5 border-t border-emerald-200/70 pt-3 dark:border-emerald-400/15">
                        {siplahAppliedNotice && (
                            <div className="rounded-xl border border-emerald-200 bg-white/90 px-3 py-2 text-[11px] font-semibold text-emerald-800 dark:border-emerald-400/25 dark:bg-emerald-500/15 dark:text-emerald-200">
                                {siplahAppliedNotice}
                            </div>
                        )}

                        {isLoadingSiplahArkas ? (
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Membaca nota belanja SIPLah bulan {bulan} {tahun} dari database ARKAS...
                            </p>
                        ) : siplahArkasItems.length > 0 ? (
                            <div className="space-y-2">
                                <p className="text-[10.5px] font-extrabold uppercase tracking-[0.1em] text-emerald-700 dark:text-emerald-300">
                                    Terdeteksi {siplahArkasItems.length} Nota SIPLah di ARKAS ({bulan} {tahun}) — Klik untuk isi otomatis:
                                </p>
                                <div className="max-h-48 space-y-2 overflow-y-auto pr-1">
                                    {siplahArkasItems.map((nota: any, idx: number) => {
                                        const isPicked = selectedSiplahNoBukti && selectedSiplahNoBukti === (nota.no_bukti || nota.siplah_invoice || nota.nama_toko);
                                        return (
                                            <button
                                                key={`${nota.no_bukti || idx}-${idx}`}
                                                type="button"
                                                onClick={() => handleApplySiplahNota(nota)}
                                                className={`flex w-full items-start justify-between gap-3 rounded-xl border px-3 py-2.5 text-left transition ${
                                                    isPicked
                                                        ? 'border-emerald-500 bg-emerald-50/90 ring-2 ring-emerald-500/20 dark:border-emerald-400 dark:bg-emerald-500/15'
                                                        : 'border-slate-200/90 bg-white hover:border-emerald-300 hover:bg-emerald-50/40 dark:border-white/10 dark:bg-white/[0.04] dark:hover:border-emerald-400/30'
                                                }`}
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                                            {nota.nama_toko || 'Penyedia SIPLah'}
                                                        </span>
                                                        {nota.siplah_marketplace && (
                                                            <span className="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[9.5px] font-bold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                                                                {nota.siplah_marketplace}
                                                            </span>
                                                        )}
                                                        {nota.no_bukti && (
                                                            <span className="rounded-md bg-slate-100 px-1.5 py-0.5 text-[9.5px] font-bold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                                {nota.no_bukti}
                                                            </span>
                                                        )}
                                                        {nota.already_recorded && (
                                                            <span className="rounded-md bg-amber-100 px-1.5 py-0.5 text-[9.5px] font-bold text-amber-700 dark:bg-amber-500/20 dark:text-amber-300">
                                                                Sudah Tercatat
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                        {nota.tanggal_transaksi} • {nota.item_count} item • {nota.uraian || nota.siplah_invoice || '-'}
                                                    </p>
                                                </div>
                                                <div className="shrink-0 text-right">
                                                    <div className="text-sikas-num text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                                        {formatCurrency(nota.total_transaksi_kotor || 0)}
                                                    </div>
                                                    <div className="text-sikas-num text-[10px] font-bold text-emerald-700 dark:text-emerald-300">
                                                        {Number(nota.total_pajak || 0) > 0
                                                            ? `${nota.pajak}: ${formatCurrency(nota.total_pajak)}`
                                                            : 'Tanpa Pajak'}
                                                    </div>
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        ) : siplahArkasError ? (
                            <p className="text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                {siplahArkasError} Anda tetap dapat mengisi form pembelanjaan SIPLah secara manual di bawah.
                            </p>
                        ) : null}
                    </div>
                )}
            </div>

            {/* Panel 1: Waktu & Metode Transaksi */}
            <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <InputLabel value="Tanggal Transaksi" />
                        <DatePicker
                            value={data.tanggal_transaksi}
                            onChange={(date) => {
                                const formattedDate = date ? format(date, 'yyyy-MM-dd') : '';
                                setData((prevData) => ({
                                    ...prevData,
                                    tanggal_transaksi: formattedDate,
                                    tanggal_nota: formattedDate // Auto-fill tanggal_nota
                                }));
                                if (formattedDate) setTanggalTransaksiError('');
                            }}
                            className="mt-1"
                            placeholder={
                                data.jenis_transaksi === 'Nontunai'
                                    ? "Tanggal Transaksi"
                                    : ((!penarikanTunais || penarikanTunais.length === 0) ? "Belum ada penarikan tunai" : "Tanggal Transaksi")
                            }
                            startMonth={startOfActiveMonth}
                            endMonth={endOfActiveMonth}
                            disabled={data.jenis_transaksi === 'Nontunai' ? disabledWithdrawalDates : disabledDepositDates}
                            inputDisabled={data.jenis_transaksi === 'Nontunai' ? false : (!penarikanTunais || penarikanTunais.length === 0)}
                            id="tanggal_transaksi"
                        />
                        <InputError message={tanggalTransaksiError} className="mt-1.5" />
                    </div>
                    <div>
                        <InputLabel value="Jenis Transaksi" />
                        <select
                            id="jenis_transaksi"
                            value={data.jenis_transaksi}
                            onChange={(e) => {
                                setData('jenis_transaksi', e.target.value);
                                setJenisTransaksiError('');
                                clearErrors('jenis_transaksi');
                            }}
                            className={`mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-slate-900 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10 ${(jenisTransaksiError || errors.jenis_transaksi) ? 'border-rose-500 focus:border-rose-500 focus:ring-rose-200/60' : ''}`}
                        >
                            <option value=''>Pilih Jenis Transaksi</option>
                            <option value="Tunai">Tunai ({formatCurrency(saldoTunai)})</option>
                            <option value="Nontunai">Nontunai ({formatCurrency(saldoNonTunai)})</option>
                        </select>
                        <InputError message={jenisTransaksiError || errors.jenis_transaksi} className="mt-1.5" />
                    </div>
                </div>
            </div>

            {/* Panel 2: Informasi Toko / Penerima Pembayaran */}
            <div className="space-y-3.5 rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                <label className="inline-flex cursor-pointer items-center gap-2.5">
                    <input
                        type="checkbox"
                        checked={data.no_entity}
                        onChange={(e) => setData('no_entity', e.target.checked)}
                        className="h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                    />
                    <span className="text-[11.5px] font-semibold text-slate-600 dark:text-slate-300">
                        Centang jika pembelanjaan ini tidak memiliki toko/badan usaha
                    </span>
                </label>

                <div>
                    {data.no_entity ? (
                        <>
                            <InputLabel value="Nama Penerima Pembayaran" />
                            <div className="relative mt-1">
                                <div className="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3.5">
                                    {isSearchingPenerima ? (
                                        <svg className="h-4 w-4 animate-spin text-brand-500 dark:text-brand-300" fill="none" viewBox="0 0 24 24">
                                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                        </svg>
                                    ) : (
                                        <svg className="h-4 w-4 text-slate-400 dark:text-slate-500" viewBox="0 0 20 20" fill="currentColor">
                                            <path fillRule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clipRule="evenodd" />
                                        </svg>
                                    )}
                                </div>
                                <TextInput
                                    className="!pl-10"
                                    value={data.nama_penerima_pembayaran}
                                    onChange={(e) => handleSearchPenerima(e.target.value)}
                                    onFocus={() => { if (data.nama_penerima_pembayaran.trim().length >= 2) setShowPenerimaDropdown(true); }}
                                    onBlur={() => setTimeout(() => setShowPenerimaDropdown(false), 200)}
                                    placeholder="Cari atau ketik nama penerima pembayaran"
                                    autoComplete="off"
                                />

                                {/* Dropdown Results */}
                                {showPenerimaDropdown && (
                                    <div className="absolute z-50 mt-1.5 max-h-60 w-full overflow-y-auto rounded-2xl border border-slate-100 bg-white shadow-float dark:border-white/10 dark:bg-[#15131F]">
                                        {isSearchingPenerima ? (
                                            <div className="p-3 text-center text-[11.5px] font-medium text-slate-400 dark:text-slate-500">Mencari...</div>
                                        ) : penerimaResults.length > 0 ? (
                                            <>
                                                {penerimaResults.map((penerima, idx) => (
                                                    <button
                                                        key={idx}
                                                        type="button"
                                                        onMouseDown={(e) => { e.preventDefault(); selectPenerima(penerima); }}
                                                        className="w-full border-b border-slate-100 px-3.5 py-2.5 text-left transition-colors last:border-b-0 hover:bg-pastel-sky/60 dark:border-white/10 dark:hover:bg-white/10"
                                                    >
                                                        <div className="text-[12px] font-bold text-slate-800 dark:text-white">
                                                            {penerima.nama_penerima_pembayaran}
                                                        </div>
                                                    </button>
                                                ))}
                                            </>
                                        ) : data.nama_penerima_pembayaran.trim().length >= 2 ? (
                                            <button
                                                type="button"
                                                onMouseDown={(e) => { e.preventDefault(); addNewPenerima(); }}
                                                className="w-full px-3.5 py-2.5 text-left transition-colors hover:bg-pastel-lavender/60 dark:hover:bg-white/10"
                                            >
                                                <div className="flex items-center gap-2 text-[12px] font-bold text-brand-600 dark:text-brand-300">
                                                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                                                    </svg>
                                                    Gunakan "{data.nama_penerima_pembayaran}"
                                                </div>
                                                <div className="mt-0.5 text-[10.5px] text-slate-400 dark:text-slate-500">
                                                    Penerima baru akan disimpan
                                                </div>
                                            </button>
                                        ) : (
                                            <div className="p-3 text-center text-[11.5px] text-slate-400 dark:text-slate-500">
                                                Ketik minimal 2 huruf untuk mencari
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        </>
                    ) : (
                        <>
                            <InputLabel value="Nama Toko/Badan Usaha" />
                            <div className="relative mt-1">
                                <div className="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-3.5">
                                    {isSearchingToko ? (
                                        <svg className="h-4 w-4 animate-spin text-brand-500 dark:text-brand-300" fill="none" viewBox="0 0 24 24">
                                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                        </svg>
                                    ) : (
                                        <svg className="h-4 w-4 text-slate-400 dark:text-slate-500" viewBox="0 0 20 20" fill="currentColor">
                                            <path fillRule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clipRule="evenodd" />
                                        </svg>
                                    )}
                                </div>
                                <TextInput
                                    className="!pl-10"
                                    value={data.nama_toko}
                                    onChange={(e) => handleSearchToko(e.target.value)}
                                    onFocus={() => { if (data.nama_toko.trim().length >= 2) setShowTokoDropdown(true); }}
                                    onBlur={() => setTimeout(() => setShowTokoDropdown(false), 200)}
                                    placeholder="Cari atau ketik nama toko/badan usaha"
                                    autoComplete="off"
                                />

                                {/* Dropdown Results */}
                                {showTokoDropdown && (
                                    <div className="absolute z-50 mt-1.5 max-h-60 w-full overflow-y-auto rounded-2xl border border-slate-100 bg-white shadow-float dark:border-white/10 dark:bg-[#15131F]">
                                        {isSearchingToko ? (
                                            <div className="p-3 text-center text-[11.5px] font-medium text-slate-400 dark:text-slate-500">Mencari...</div>
                                        ) : tokoResults.length > 0 ? (
                                            <>
                                                {tokoResults.map((toko, idx) => (
                                                    <button
                                                        key={idx}
                                                        type="button"
                                                        onMouseDown={(e) => { e.preventDefault(); selectToko(toko); }}
                                                        className="w-full border-b border-slate-100 px-3.5 py-2.5 text-left transition-colors last:border-b-0 hover:bg-pastel-sky/60 dark:border-white/10 dark:hover:bg-white/10"
                                                    >
                                                        <div className="text-[12px] font-bold text-slate-800 dark:text-white">{toko.nama_toko}</div>
                                                        {toko.alamat_toko && (
                                                            <div className="truncate text-[10.5px] text-slate-500 dark:text-slate-400">{toko.alamat_toko}</div>
                                                        )}
                                                    </button>
                                                ))}
                                                {/* Tambah opsi baru di bawah */}
                                                <button
                                                    type="button"
                                                    onMouseDown={(e) => { e.preventDefault(); addNewToko(); }}
                                                    className="w-full border-t border-slate-100 px-3.5 py-2.5 text-left transition-colors hover:bg-pastel-mint/60 dark:border-white/10 dark:hover:bg-mint/10"
                                                >
                                                    <span className="text-[12px] font-bold text-mint">+ Tambah "{data.nama_toko}"</span>
                                                </button>
                                            </>
                                        ) : (
                                            <div className="p-3">
                                                <p className="mb-2 text-[11.5px] text-slate-500 dark:text-slate-400">
                                                    Kata kunci "<span className="font-semibold text-slate-700 dark:text-slate-200">{data.nama_toko}</span>" tidak ditemukan.
                                                </p>
                                                <button
                                                    type="button"
                                                    onMouseDown={(e) => { e.preventDefault(); addNewToko(); }}
                                                    className="w-full rounded-xl px-3 py-2 text-left transition-colors hover:bg-pastel-mint/60 dark:hover:bg-mint/10"
                                                >
                                                    <span className="text-[12px] font-bold text-mint">+ Tambah "{data.nama_toko}"</span>
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        </>
                    )}
                </div>

                <div>
                    <InputLabel value="Alamat Toko/Badan Usaha" />
                    <TextInput
                        className="mt-1"
                        value={data.alamat_toko}
                        onChange={(e) => {
                            setData('alamat_toko', e.target.value);
                            if (e.target.value) setAlamatTokoError('');
                        }}
                        placeholder="Alamat lengkap toko/badan usaha"
                        id="alamat_toko"
                    />
                    <InputError message={alamatTokoError} className="mt-1.5" />
                </div>

                <div>
                    <InputLabel value={data.no_entity ? 'Nomor Telepon / HP (Opsional)' : 'Nomor Telepon / HP'} />
                    <TextInput
                        className="mt-1 text-sikas-num"
                        value={data.nomor_telepon}
                        onChange={(e) => {
                            const value = e.target.value.replace(/[^0-9+\-\s()]/g, '').slice(0, 25);
                            setData('nomor_telepon', value);
                        }}
                        placeholder="Contoh: 081234567890"
                        id="nomor_telepon"
                        maxLength={25}
                    />
                </div>

                <div>
                    <InputLabel value="NPWP Toko/Badan Usaha" />
                    <TextInput
                        className={`mt-1 text-sikas-num disabled:bg-slate-100 disabled:text-slate-400 dark:disabled:bg-white/[0.03] dark:disabled:text-slate-500 ${npwpError ? 'border-rose-500 focus:border-rose-500 focus:ring-rose-200/60' : ''}`}
                        value={data.npwp}
                        onChange={(e) => {
                            const value = e.target.value.replace(/\D/g, '').slice(0, 16);
                            setData('npwp', value);
                            if (value) setNpwpError('');
                        }}
                        placeholder="NPWP (16 digit angka)"
                        disabled={data.no_npwp}
                        maxLength={16}
                    />
                    <InputError message={npwpError} className="mt-1.5" />
                    <label className="mt-2 inline-flex cursor-pointer items-center gap-2">
                        <input
                            type="checkbox"
                            checked={data.no_npwp}
                            onChange={(e) => {
                                setData('no_npwp', e.target.checked);
                                if (e.target.checked) setNpwpError('');
                            }}
                            className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                        />
                        <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">Tidak punya NPWP</span>
                    </label>
                </div>
            </div>
        </div>
    );

    const handleGenerateAiUraianForCard = async (cardUid: string, isRegenerate: boolean = false) => {
        const targetCard = kegiatanCards.find((c) => c.uid === cardUid);
        if (!targetCard) return;

        const currentActivity = fetchedActivities.find(
            (act) => String(act.id || act.kode) === String(targetCard.kegiatan_id),
        );
        const currentAccount = fetchedAccounts.find(
            (acc) => String(acc.id || acc.kode_rekening) === String(targetCard.rekening_id),
        );

        const kegiatanText = currentActivity
            ? `${currentActivity.kode || ''} - ${currentActivity.uraian || ''}`.trim().replace(/^- |-$/, '')
            : '';
        const rekeningText = currentAccount
            ? `${currentAccount.kode_rekening || ''} - ${currentAccount.rincian_objek || ''}`.trim().replace(/^- |-$/, '')
            : '';

        const rekananText = (data.nama_toko || data.nama_penerima_pembayaran || '').trim();

        if (!targetCard.kegiatan_id && !targetCard.rekening_id && targetCard.items.length === 0) {
            alert('Silakan pilih Jenis Kegiatan, Rekening Belanja, atau rincian item belanja terlebih dahulu agar Asisten AI dapat merumuskan uraian.');
            return;
        }

        const currentVariantIdx = aiVariantIndexByCard[cardUid] || 0;
        const nextVariantIndex = isRegenerate ? currentVariantIdx + 1 : 0;
        setGeneratingAiCardUid(cardUid);

        try {
            const payload = {
                nama_rekanan: rekananText,
                kegiatan: kegiatanText,
                rekening: rekeningText,
                items: targetCard.items.map((item) => ({
                    uraian: item.uraian,
                    volume: item.volume,
                    satuan: item.satuan,
                })),
                jenis_transaksi: data.jenis_transaksi,
                nomor_nota: data.nomor_nota,
                variant_index: nextVariantIndex,
            };

            const res = await axios.post(vroute('api.bku.ai-generate-uraian'), payload);
            if (res.data && res.data.success) {
                handleUpdateCardState(cardUid, (prev) => ({
                    ...prev,
                    uraian_opsional: res.data.uraian,
                }));
                setAiVariantIndexByCard((prev) => ({ ...prev, [cardUid]: nextVariantIndex }));
            }
        } catch (err: any) {
            console.error('Error generating AI Uraian:', err);
            if (err.response && err.response.status === 403 && err.response.data?.error_type === 'NO_API_KEY') {
                setAiErrorMessage(err.response.data.message || 'Provider AI belum dikonfigurasi pada profil Anda.');
                setIsAiApiKeyModalOpen(true);
            } else {
                const errMsg = err.response?.data?.message || 'Gagal memanggil Asisten AI. Pastikan server terhubung.';
                alert(errMsg);
            }
        } finally {
            setGeneratingAiCardUid(null);
        }
    };

    const renderStep2 = () => {
        const isNonTunai = data.jenis_transaksi === 'Nontunai';
        const isDateInputDisabled = isNonTunai ? false : !penarikanTunais || penarikanTunais.length === 0;

        return (
            <div className="space-y-4">
                {/* Panel Nota & Tanggal */}
                <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <InputLabel value="Nomor Nota (Opsional)" />
                            <TextInput
                                className="mt-1"
                                value={data.nomor_nota}
                                onChange={(e) => setData('nomor_nota', e.target.value)}
                                placeholder="Kosongkan untuk auto-generate (BPU-XXX)"
                            />
                            <span className="mt-1.5 flex items-center gap-1.5 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                Nomor Nota Terakhir: <span className="font-bold text-slate-700 dark:text-slate-300">{lastNoteNumber}</span>
                                {lastNoteNumber && lastNoteNumber !== '-' && (
                                    <button
                                        type="button"
                                        onClick={() => setData('nomor_nota', lastNoteNumber)}
                                        className="rounded-lg p-1 text-brand-600 transition-colors hover:bg-pastel-lavender dark:text-brand-300 dark:hover:bg-brand-500/20"
                                        title="Salin nomor nota terakhir"
                                    >
                                        <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                                        </svg>
                                    </button>
                                )}
                            </span>
                        </div>
                        <div>
                            <InputLabel value="Tanggal Belanja/Nota" />
                            <DatePicker
                                value={data.tanggal_nota}
                                onChange={(date) => setData('tanggal_nota', date ? format(date, 'yyyy-MM-dd') : '')}
                                className="mt-1"
                                placeholder={
                                    isNonTunai
                                        ? 'Pilih Tanggal'
                                        : !penarikanTunais || penarikanTunais.length === 0
                                          ? 'Belum ada penarikan tunai'
                                          : 'Pilih Tanggal'
                                }
                                startMonth={startOfActiveMonth}
                                endMonth={endOfActiveMonth}
                                disabled={isNonTunai ? disabledWithdrawalDates : disabledDepositDates}
                                inputDisabled={isDateInputDisabled}
                            />
                        </div>
                    </div>
                </div>

                {/* Daftar Kartu Kegiatan Dinamis */}
                {kegiatanCards.map((card, index) => {
                    const usedPairsByOtherCards = new Set<string>();
                    kegiatanCards.forEach((other) => {
                        if (other.uid !== card.uid && other.kegiatan_id && other.rekening_id) {
                            usedPairsByOtherCards.add(`${other.kegiatan_id}-${other.rekening_id}`);
                        }
                    });

                    return (
                        <BkuKegiatanCardEditor
                            key={card.uid}
                            card={card}
                            index={index}
                            totalCards={kegiatanCards.length}
                            fetchedActivities={fetchedActivities}
                            fetchedAccounts={fetchedAccounts}
                            usedPairsByOtherCards={usedPairsByOtherCards}
                            availableRkasItems={rkasItemsByCard[card.uid] || []}
                            isLoadingItems={Boolean(loadingRkasByCard[card.uid]) || isLoadingActivities}
                            showArkasUraian={showArkasUraian}
                            isEditMode={isEditMode}
                            originalVolumes={originalEditVolumesByCard[card.uid] || {}}
                            isGeneratingAi={generatingAiCardUid === card.uid}
                            formatCurrency={formatCurrency}
                            getDisplayRkasItemUraian={getDisplayRkasItemUraian}
                            onSelectActivity={handleSelectCardActivity}
                            onSelectAccount={handleSelectCardAccount}
                            onChangeUraianOpsional={(uid, val) =>
                                handleUpdateCardState(uid, (prev) => ({ ...prev, uraian_opsional: val }))
                            }
                            onGenerateAiUraian={handleGenerateAiUraianForCard}
                            onToggleItem={handleToggleCardItem}
                            onToggleSelectAll={handleToggleCardSelectAll}
                            onUpdateItemVolume={handleUpdateCardItemVolume}
                            onUpdateItemHargaSatuan={handleUpdateCardItemHargaSatuan}
                            onRemoveCard={handleRemoveKegiatanCard}
                            duplicateErrorMessage={duplicateCardConflicts[card.uid] || null}
                        />
                    );
                })}

                {/* Tombol Tambah Kegiatan */}
                <button
                    type="button"
                    onClick={handleAddKegiatanCard}
                    className="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-brand-400/50 bg-pastel-lavender/35 px-4 py-3 text-[12px] font-extrabold text-brand-700 transition hover:border-brand-500 hover:bg-pastel-lavender/65 dark:border-brand-400/30 dark:bg-brand-500/[0.06] dark:text-brand-300 dark:hover:border-brand-400/60 dark:hover:bg-brand-500/15"
                >
                    <Plus className="h-4 w-4" />
                    <span>Tambah Kegiatan ({kegiatanCards.length + 1})</span>
                </button>
            </div>
        );
    };

    const renderStep3 = () => (
        <BkuStep3TaxSummary
            kegiatanCards={kegiatanCards}
            fetchedActivities={fetchedActivities}
            fetchedAccounts={fetchedAccounts}
            isSiplah={Boolean(data.is_siplah)}
            hasNpwp={hasNpwp}
            formatCurrency={formatCurrency}
            getDisplayRkasItemUraian={getDisplayRkasItemUraian}
            onUpdateCard={handleUpdateCardState}
            onOpenTarifModal={() => setShowTarifModal(true)}
        />
    );




    // Calculate real spending strictly for this month (excluding transactions dated in prev/next months)
    const realSpendingThisMonth = useMemo(() => {
        return (bkuData || []).reduce((acc: number, item: any) => {
            const transDate = new Date(item.tanggal_transaksi);
            if (isNaN(transDate.getTime())) return acc;

            // Check if same month and year as the active BKU
            if (transDate.getMonth() === currentMonthIndex && transDate.getFullYear() === yearInt) {
                return acc + (Number(item.total_transaksi_kotor) || 0);
            }
            return acc;
        }, 0);
    }, [bkuData, currentMonthIndex, yearInt]);

    // Calculate closed state values for UI
    const closingRecord = useMemo(() => bkuData?.find((item: any) => item.is_bunga_record || item.is_bunga_record === 1), [bkuData]);
    const closingDate = closingRecord ? new Date(closingRecord.tanggal_tutup || closingRecord.tanggal_transaksi) : new Date();

    const totalBelanjaTunai = useMemo(() => {
        return (bkuData || []).reduce((acc: number, item: any) => {
            if (item.is_bunga_record) return acc;
            if (item.jenis_transaksi?.toLowerCase() === 'tunai') {
                return acc + (Number(item.total_transaksi_kotor) || 0);
            }
            return acc;
        }, 0);
    }, [bkuData]);

    const totalBelanjaNonTunai = useMemo(() => {
        return (bkuData || []).reduce((acc: number, item: any) => {
            if (item.is_bunga_record) return acc;
            const type = item.jenis_transaksi?.toLowerCase();
            if (type === 'non-tunai' || type === 'nontunai') {
                return acc + (Number(item.total_transaksi_kotor) || 0);
            }
            return acc;
        }, 0);
    }, [bkuData]);

    const totalPajakWajibLapor = useMemo(() => {
        return (bkuData || []).reduce((acc: number, item: any) => {
            if (item.is_bunga_record) return acc;
            return acc + (Number(item.total_pajak) || 0) + (Number(item.total_pajak_daerah) || 0);
        }, 0);
    }, [bkuData]);

    return (
        <AuthenticatedLayout>

            <Head title={`BKU ${bulan} ${tahun}`} />

            <div className="space-y-4">
                {/* Page Header (Desktop & Tablet >= md) */}
                <PageHeader
                    className="hidden animate-rise md:flex"
                    breadcrumb={[{ label: 'Dashboard' }, { label: 'Penatausahaan', href: vroute('penatausahaan.index') }, { label: 'BKU' }]}
                    icon={
                        <Link
                            href={vroute('penatausahaan.index')}
                            title="Kembali ke Penatausahaan"
                            aria-label="Kembali ke Penatausahaan"
                            className="inline-flex h-10 w-10 items-center justify-center rounded-2xl border border-slate-200/90 bg-white text-slate-600 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:bg-pastel-lavender/50 hover:text-brand-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:border-brand-400/40 dark:hover:bg-brand-500/15 dark:hover:text-brand-300"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                    }
                    title={`BKU ${bulan} ${tahun}`}
                    badge={<StatusBadge tone="violet" dot={false}>{variantLabel.toUpperCase()} {tahun}</StatusBadge>}
                    subtitle="Buku Kas Umum per transaksi pada periode ini."
                    actions={
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {canWrite && !is_closed && (
                                <button
                                    onClick={() => setIsDeleteAllBkuModalOpen(true)}
                                    className="inline-flex items-center gap-1.5 rounded-xl px-2 py-1 text-[10.5px] font-bold text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:text-rose-300"
                                >
                                    <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                    Hapus BKU
                                </button>
                            )}
                            {supportsArkas && (
                                <button
                                    type="button"
                                    onClick={() => setShowArkasUraian((prev) => !prev)}
                                    className={`inline-flex items-center gap-2 rounded-2xl border px-4 py-2.5 text-[11.5px] font-bold shadow-sm transition-all duration-200 hover:-translate-y-0.5 ${
                                        showArkasUraian
                                            ? 'border-lime-400 bg-lime-400 text-slate-950 shadow-lime'
                                            : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10'
                                    }`}
                                >
                                    <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                    </svg>
                                    {showArkasUraian ? 'Lihat Uraian SIKAS' : 'Lihat Uraian Arkas'}
                                </button>
                            )}
                            {canWrite && supportsArkas && !is_closed && (
                                <button
                                    onClick={handleOpenArkasMonthlyModal}
                                    className="inline-flex items-center gap-2 rounded-2xl bg-mint px-4 py-2.5 text-[11.5px] font-extrabold text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-600"
                                >
                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    Tarik dari ARKAS
                                </button>
                            )}
                            {canWrite && !is_closed && (
                                <button
                                    onClick={openCreateModal}
                                    className="inline-flex items-center gap-2 rounded-2xl bg-lime-400 px-4 py-2.5 text-[11.5px] font-extrabold text-slate-950 shadow-lime transition-all duration-200 hover:-translate-y-0.5 hover:bg-lime-300"
                                >
                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                                    </svg>
                                    Tambah Pembelanjaan
                                </button>
                            )}
                            {isSearchVisible ? (
                                <div className="relative flex items-center transition-all duration-300 ease-in-out w-full sm:w-64">
                                    <div className="relative w-full">
                                        <div className="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                            <svg className="w-4 h-4 text-slate-500 dark:text-slate-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20">
                                                <path stroke="currentColor" strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z" />
                                            </svg>
                                        </div>
                                        <input
                                            type="text"
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            placeholder="Cari transaksi..."
                                            autoFocus
                                            className="block w-full rounded-xl border border-slate-200/90 bg-white py-2 pl-10 pr-3 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10"
                                        />
                                        <button
                                            onClick={() => {
                                                setIsSearchVisible(false);
                                                setSearchQuery('');
                                            }}
                                            className="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200"
                                        >
                                            <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <button
                                    onClick={() => setIsSearchVisible(true)}
                                    className="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-[11.5px] font-bold text-slate-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                                >
                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                    Cari
                                </button>
                            )}
                            <Link
                                href={vroute('penatausahaan.rekapitulasi', { tahun, bulan: bulan.toLowerCase() })}
                                className="inline-flex items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-[11.5px] font-bold text-slate-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                            >
                                <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                </svg>
                                Cetak
                            </Link>
                            {canWrite && (
                                <button
                                    onClick={is_closed ? handleReopenBku : () => setIsTutupBkuOpen(true)}
                                    className={`inline-flex items-center justify-center gap-2 rounded-2xl px-4 py-2.5 text-[11.5px] font-extrabold shadow-sm transition-all duration-200 hover:-translate-y-0.5 ${is_closed
                                            ? 'bg-mint text-white hover:bg-emerald-600'
                                            : 'bg-slate-900 text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100'
                                        }`}
                                >
                                    {is_closed ? 'Aktifkan Kembali' : 'Tutup BKU'}
                                </button>
                            )}
                        </div>
                    }
                />

                {/* Tampilan Android Neo-Bento (< md) */}
                <MobileBkuView
                    bulan={bulan}
                    tahun={tahun}
                    variantLabel={variantLabel}
                    supportsArkas={supportsArkas}
                    canWrite={canWrite}
                    isClosed={is_closed}
                    closingDate={closing_date}
                    totalDanaTersedia={totalDanaTersedia}
                    saldoTunai={saldoTunai}
                    saldoNonTunai={saldoNonTunai}
                    totalDibelanjakanBulanIni={totalDibelanjakanBulanIni}
                    totalBelanjaTunai={totalBelanjaTunai}
                    totalBelanjaNonTunai={totalBelanjaNonTunai}
                    totalPajakWajibLapor={totalPajakWajibLapor}
                    anggaranBulanIni={anggaranBulanIni}
                    realSpendingThisMonth={realSpendingThisMonth}
                    filteredTransactions={filteredTransactions}
                    searchQuery={searchQuery}
                    setSearchQuery={setSearchQuery}
                    showArkasUraian={showArkasUraian}
                    onToggleArkasUraian={() => setShowArkasUraian((prev) => !prev)}
                    backHref={vroute('penatausahaan.index')}
                    cetakHref={vroute('penatausahaan.rekapitulasi', { tahun, bulan: bulan.toLowerCase() })}
                    formatCurrency={formatCurrency}
                    getDisplayBkuIdTransaksi={getDisplayBkuIdTransaksi}
                    getDisplayBkuUraian={getDisplayBkuUraian}
                    onOpenTarikTunai={() => setIsTarikTunaiOpen(true)}
                    onOpenSetorTunai={() => setIsSetorTunaiOpen(true)}
                    onOpenTambahBelanja={openCreateModal}
                    onOpenArkasPull={handleOpenArkasMonthlyModal}
                    onOpenDeleteAllBku={() => setIsDeleteAllBkuModalOpen(true)}
                    onToggleCloseBku={is_closed ? handleReopenBku : () => setIsTutupBkuOpen(true)}
                    onDetail={openDetailModal}
                    onEdit={handleEditClick}
                    onLaporPajak={openLaporPajakModal}
                    onLaporPajakDaerah={openLaporPajakDaerahModal}
                    onDelete={handleDeleteClick}
                />

                {/* Info Cards Section (Desktop & Tablet >= md) */}
                <div className="hidden md:block">
                {is_closed ? (
                    <div className="animate-rise rounded-[26px] border border-brand-500/15 bg-gradient-to-br from-brand-500 to-brand-600 p-5 mb-6 shadow-card dark:border-brand-400/20">
                        <div className="flex items-center gap-2 mb-6 text-white dark:text-white">
                            <svg className="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                            </svg>
                            <span className="font-bold text-[10pt]">
                                BKU sudah ditutup pada {closing_date ? format(new Date(closing_date), 'd MMM yyyy', { locale: id }) : '-'}
                            </span>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div>
                                <InputLabel value="Total Dibelanjakan Nontunai" className="!text-[10px] !mb-1.5 !text-white/70" />
                                <div className="w-full rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[13px] font-extrabold text-white shadow-sm text-sikas-num">
                                    {formatCurrency(totalBelanjaNonTunai)}
                                </div>
                            </div>
                            <div>
                                <InputLabel value="Total Dibelanjakan Tunai" className="!text-[10px] !mb-1.5 !text-white/70" />
                                <div className="w-full rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[13px] font-extrabold text-white shadow-sm text-sikas-num">
                                    {formatCurrency(totalBelanjaTunai)}
                                </div>
                            </div>
                            <div>
                                <InputLabel value="Pajak Wajib Lapor" className="!text-[10px] !mb-1.5 !text-white/70" />
                                <div className="w-full rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[13px] font-extrabold text-white shadow-sm text-sikas-num">
                                    {formatCurrency(totalPajakWajibLapor)}
                                </div>
                            </div>
                            <div>
                                <div className="flex items-center gap-1 mb-2">
                                    <InputLabel value="Sisa Dana Tersedia" className="!text-[10px] !text-white/70" />
                                    <svg className="w-4 h-4 text-white" fill="currentColor" viewBox="0 0 20 20">
                                        <path fillRule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clipRule="evenodd" />
                                    </svg>
                                </div>
                                <div className="w-full rounded-xl border border-white/20 bg-white/15 px-3 py-2 text-[13px] font-extrabold text-white shadow-sm text-sikas-num">
                                    {formatCurrency(totalDanaTersedia - totalDibelanjakanBulanIni)}
                                </div>
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
                        <div className="animate-rise relative overflow-hidden rounded-[22px] sm:rounded-[26px] border border-sky/10 bg-pastel-sky/40 p-4 sm:p-5 dark:border-sky/20 dark:bg-sky/[0.06]">
                            <div className="flex flex-wrap items-start justify-between gap-2 mb-1.5">
                                <h3 className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">TOTAL DANA TERSEDIA</h3>
                                {canWrite && (
                                    <div className="flex flex-wrap items-center gap-1.5 text-[10.5px] font-bold text-sky-700 dark:text-sky-300">
                                        <button
                                            onClick={() => setIsTarikTunaiOpen(true)}
                                            className="rounded-xl bg-white/70 px-2.5 py-1 shadow-sm transition hover:bg-white dark:bg-white/10 dark:hover:bg-white/15"
                                        >
                                            Tarik Tunai
                                        </button>
                                        <button
                                            onClick={() => setIsSetorTunaiOpen(true)}
                                            className="rounded-xl bg-white/70 px-2.5 py-1 shadow-sm transition hover:bg-white dark:bg-white/10 dark:hover:bg-white/15"
                                        >
                                            Setor Tunai
                                        </button>
                                    </div>
                                )}
                            </div>
                            <div className="mb-4 text-sikas-num text-xl sm:text-[22px] font-extrabold tracking-tight text-slate-900 dark:text-white">{formatCurrency(totalDanaTersedia - totalDibelanjakanBulanIni)}</div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="flex items-center justify-between rounded-xl border border-sky/15 bg-white px-3 py-2 dark:border-sky/20 dark:bg-white/5">
                                    <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Nontunai</span>
                                    <span className="text-sikas-num text-[11.5px] font-extrabold text-sky-700 dark:text-sky-300">{formatCurrency(saldoNonTunai)}</span>
                                </div>
                                <div className="flex items-center justify-between rounded-xl border border-sky/15 bg-white px-3 py-2 dark:border-sky/20 dark:bg-white/5">
                                    <span className="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Tunai</span>
                                    <span className="text-sikas-num text-[11.5px] font-extrabold text-sky-700 dark:text-sky-300">{formatCurrency(saldoTunai)}</span>
                                </div>
                            </div>
                        </div>

                        <div className="sikas-card p-4 sm:p-5">
                            <h3 className="mb-3.5 text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Anggaran Dibelanjakan Sampai Bulan Ini</h3>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <div className="flex items-center gap-1 mb-2">
                                        <span className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">Bisa Dibelanjakan</span>
                                        {/* Icon */}
                                    </div>
                                    <div className="rounded-xl border border-sky/10 bg-pastel-sky/50 px-3 py-2 text-sikas-num text-[12px] font-extrabold text-sky-700 dark:border-sky/20 dark:bg-sky/[0.06] dark:text-sky-300">
                                        {formatCurrency(Math.max(0, anggaranBulanIni - realSpendingThisMonth))}
                                    </div>
                                </div>
                                <div>
                                    <div className="flex items-center gap-1 mb-2">
                                        <span className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">Sudah Dibelanjakan</span>
                                        {/* Icon */}
                                    </div>
                                    <div className="rounded-xl border border-sky/10 bg-pastel-sky/50 px-3 py-2 text-sikas-num text-[12px] font-extrabold text-sky-700 dark:border-sky/20 dark:bg-sky/[0.06] dark:text-sky-300">
                                        {formatCurrency(totalDibelanjakanSampaiBulanIni)}
                                    </div>
                                </div>
                                <div>
                                    <div className="flex items-center gap-1 mb-2">
                                        <span className="text-[10.5px] font-semibold text-slate-500 dark:text-slate-400">Bisa Dianggarkan Ulang</span>
                                        {/* Icon */}
                                    </div>
                                    <div className="rounded-xl border border-sky/10 bg-pastel-sky/50 px-3 py-2 text-sikas-num text-[12px] font-extrabold text-sky-700 dark:border-sky/20 dark:bg-sky/[0.06] dark:text-sky-300">
                                        {formatCurrency(anggaranBelumDibelanjakan)}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* Tabel Transaksi BKU */}
                <div className="animate-rise" style={{ animationDelay: '80ms' }}>
                    <DataTable
                        title="Daftar Transaksi BKU"
                        subtitle="Transaksi penerimaan, penarikan, setor, dan pembelanjaan."
                        icon={
                            <IconTile tone="violet" size="sm">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </IconTile>
                        }
                        actions={<StatusBadge tone="info" dot={false} className="text-sikas-num">{filteredTransactions?.length || 0}</StatusBadge>}
                        contentClassName="mx-3 mb-3 sm:mx-4 sm:mb-4"
                    >
                        <div className="overflow-x-auto overflow-y-auto max-h-[60vh] pb-12">
                            <table className="w-full text-xs text-left">
                            <thead className="bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 text-slate-600 dark:text-slate-300 font-semibold uppercase text-[11px] sticky top-0 z-10">
                                <tr>
                                    <th className="px-3 py-3">ID</th>
                                    <th className="px-3 py-3">Tanggal</th>
                                    <th className="px-3 py-3">Kegiatan</th>
                                    <th className="px-3 py-3">Rekening Belanja</th>
                                    <th className="px-3 py-3">Jenis Transaksi</th>
                                    <th className="px-3 py-3">Anggaran</th>
                                    <th className="px-3 py-3">Dibelanjakan</th>
                                    <th className="px-3 py-3">Pajak Wajib Lapor</th>
                                    <th className="px-3 py-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 dark:divide-white/5">
                                {filteredTransactions && filteredTransactions.length > 0 ? (
                                    filteredTransactions.map((item: any, index: number) => {
                                        if (item.type === 'saldo_awal') {
                                            return (
                                                <tr key={`saldo-awal-${item.id}`} className="bg-pastel-sky/50 dark:bg-sky/[0.06]">
                                                    <td colSpan={8} className="px-6 py-4">
                                                        <div className="flex items-center text-slate-700 dark:text-slate-300">
                                                            <svg className="w-5 h-5 mr-3 text-slate-400 rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                                            </svg>
                                                            <span>
                                                                Anda telah mencatatkan <span className="font-bold">dana SiLPA {item.silpa_tahun} {formatCurrency(item.saldo_awal)}</span> pada {format(parseLocalDate(item.tanggal_saldo_awal), 'd MMM yyyy', { locale: id })}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-6 py-4 text-right" />
                                                </tr>
                                            );
                                        }
                                        if (item.type === 'penerimaan') {
                                            return (
                                                <tr key={`penerimaan-${item.id}`} className="bg-pastel-sky/50 dark:bg-sky/[0.06]">
                                                    <td colSpan={8} className="px-6 py-4">
                                                        <div className="flex items-center text-slate-700 dark:text-slate-300">
                                                            <svg className="w-5 h-5 mr-3 text-slate-400 rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                                            </svg>
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                {item.is_dana_lainnya && (
                                                                    <span className="rounded-md bg-amber-100/90 px-2 py-0.5 text-[9.5px] font-extrabold text-amber-800 ring-1 ring-amber-300/70 dark:bg-amber-500/20 dark:text-amber-300 dark:ring-amber-400/25">
                                                                        Dana Lainnya
                                                                    </span>
                                                                )}
                                                                <span>
                                                                    {item.is_dana_lainnya ? (
                                                                        <>
                                                                            Anda telah mencatatkan <span className="font-bold">{item.sumber_dana} ({formatCurrency(item.jumlah_dana)})</span> pada {format(parseLocalDate(item.tanggal_terima), 'd MMM yyyy', { locale: id })}
                                                                        </>
                                                                    ) : (
                                                                        <>
                                                                            Anda telah mencatatkan <span className="font-bold">penerimaan dana {formatCurrency(item.jumlah_dana)}</span> pada {format(parseLocalDate(item.tanggal_terima), 'd MMM yyyy', { locale: id })}
                                                                        </>
                                                                    )}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="px-6 py-4 text-right">
                                                        {canWrite && (
                                                            <Dropdown>
                                                                <Dropdown.Trigger>
                                                                    <button className="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300 transition-colors p-1 rounded-full hover:bg-slate-100 dark:hover:bg-white/10">
                                                                        <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                                        </svg>
                                                                    </button>
                                                                </Dropdown.Trigger>
                                                                <Dropdown.Content align="right" width="48" contentClasses="py-1 bg-white dark:bg-[#15131F] border border-slate-200 dark:border-white/10">
                                                                    <button
                                                                        className="w-full text-left px-4 py-2 text-[10pt] text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center"
                                                                        onClick={() => handleDeleteClick(item.id, 'penerimaan')}
                                                                    >
                                                                        <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                        </svg>
                                                                        Hapus
                                                                    </button>
                                                                </Dropdown.Content>
                                                            </Dropdown>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        } else if (item.type === 'penarikan') {
                                            return (
                                                <tr key={`penarikan-${item.id}`} className="bg-pastel-sky/50 dark:bg-sky/[0.06] hover:bg-sky/10 dark:hover:bg-sky/10 transition-colors">
                                                    <td colSpan={8} className="px-6 py-4">
                                                        <div className="flex items-center text-slate-700 dark:text-slate-300">
                                                            <svg className="w-5 h-5 mr-3 text-slate-400 rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                                            </svg>
                                                            <span>
                                                                Anda telah melakukan <span className="font-bold">tarik tunai {formatCurrency(item.jumlah_penarikan)}</span> pada {format(new Date(item.tanggal_penarikan), 'd MMM yyyy')}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-6 py-4 text-right">
                                                        {canWrite && (
                                                            <Dropdown>
                                                                <Dropdown.Trigger>
                                                                    <button className="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300 transition-colors p-1 rounded-full hover:bg-slate-100 dark:hover:bg-white/10">
                                                                        <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                                        </svg>
                                                                    </button>
                                                                </Dropdown.Trigger>
                                                                <Dropdown.Content align="right" width="48" contentClasses="py-1 bg-white dark:bg-[#15131F] border border-slate-200 dark:border-white/10">
                                                                    <button
                                                                        className="w-full text-left px-4 py-2 text-[10pt] text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center"
                                                                        onClick={() => handleDeleteClick(item.id, 'penarikan')}
                                                                    >
                                                                        <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                        </svg>
                                                                        Hapus
                                                                    </button>
                                                                </Dropdown.Content>
                                                            </Dropdown>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        } else if (item.type === 'setor') {
                                            return (
                                                <tr key={`setor-${item.id}`} className="bg-pastel-mint/50 dark:bg-mint/[0.06] hover:bg-mint/10 dark:hover:bg-mint/10 transition-colors">
                                                    <td colSpan={8} className="px-6 py-4">
                                                        <div className="flex items-center text-slate-700 dark:text-slate-300">
                                                            <svg className="w-5 h-5 mr-3 text-slate-400 -rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                                            </svg>
                                                            <span>
                                                                Anda telah melakukan <span className="font-bold">setor tunai {formatCurrency(item.jumlah_setor)}</span> pada {format(new Date(item.tanggal_setor), 'd MMM yyyy')}
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-6 py-4 text-right">
                                                        {canWrite && (
                                                            <Dropdown>
                                                                <Dropdown.Trigger>
                                                                    <button className="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300 transition-colors p-1 rounded-full hover:bg-slate-100 dark:hover:bg-white/10">
                                                                        <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                                        </svg>
                                                                    </button>
                                                                </Dropdown.Trigger>
                                                                <Dropdown.Content align="right" width="48" contentClasses="py-1 bg-white dark:bg-[#15131F] border border-slate-200 dark:border-white/10">
                                                                    <button
                                                                        className="w-full text-left px-4 py-2 text-[10pt] text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center"
                                                                        onClick={() => handleDeleteClick(item.id, 'setor')}
                                                                    >
                                                                        <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                        </svg>
                                                                        Hapus
                                                                    </button>
                                                                </Dropdown.Content>
                                                            </Dropdown>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        } else {
                                            return (
                                                <tr key={`bku-${item.id}`} className="bg-white dark:bg-[#15131F] hover:bg-slate-50 dark:hover:bg-white/10">
                                                    <td className="px-6 py-4">{getDisplayBkuIdTransaksi(item)}</td>
                                                    <td className="px-6 py-4">{format(new Date(item.tanggal_transaksi), 'dd/MM/yyyy')}</td>
                                                    <td className="px-6 py-4">{item.kode_kegiatan?.sub_program || '-'}</td>
                                                    <td className="px-6 py-4">{getDisplayBkuUraian(item)}</td>
                                                    <td className="px-6 py-4 capitalize">{item.jenis_transaksi}</td>
                                                    <td className="px-6 py-4 text-right text-sikas-num font-semibold text-mint dark:text-mint">
                                                        {formatCurrency(item.total_transaksi_kotor)}
                                                    </td>
                                                    <td className="px-6 py-4 text-right text-sikas-num font-semibold text-mint dark:text-mint">
                                                        {formatCurrency(item.total_transaksi_kotor)}
                                                    </td>
                                                    <td className="px-6 py-4">
                                                        {(() => {
                                                            const isSiplahTx = Boolean(item.is_siplah || item.ntpn === '-');
                                                            const hasTax = Number(item.total_pajak || 0) > 0;
                                                            const hasLocalTax = Number(item.total_pajak_daerah || 0) > 0;
                                                            const isCentralReported = Boolean(item.ntpn && String(item.ntpn).trim() !== '');
                                                            const isLocalReported = Boolean(
                                                                item.nomor_bukti_lapor_pajak_daerah &&
                                                                    String(item.nomor_bukti_lapor_pajak_daerah).trim() !== '',
                                                            );

                                                            if (!hasTax && !hasLocalTax && !isSiplahTx) {
                                                                return '0';
                                                            }

                                                            return (
                                                                <div className="flex flex-col items-start gap-1">
                                                                    {hasTax && (
                                                                        <span
                                                                            title={
                                                                                isCentralReported
                                                                                    ? `${item.pajak || 'Pajak Pusat'} sudah dilaporkan (NTPN: ${item.ntpn})`
                                                                                    : `${item.pajak || 'Pajak Pusat'} belum dilaporkan`
                                                                            }
                                                                            className={`inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-[10pt] font-bold text-sikas-num ${isCentralReported ? 'bg-pastel-mint text-mint dark:bg-mint/10 dark:text-mint' : 'bg-pastel-rose text-rose-600 dark:bg-rose-500/10 dark:text-rose-300'}`}
                                                                        >
                                                                            {hasLocalTax && (
                                                                                <span className="text-[9px] font-extrabold uppercase tracking-wider opacity-80">
                                                                                    {item.pajak || 'Pusat'}
                                                                                </span>
                                                                            )}
                                                                            <span>{formatCurrency(item.total_pajak)}</span>
                                                                        </span>
                                                                    )}
                                                                    {hasLocalTax && (
                                                                        <span
                                                                            title={
                                                                                isLocalReported
                                                                                    ? `${item.pajak_daerah || 'PB1'} sudah dilaporkan (No. Bukti: ${item.nomor_bukti_lapor_pajak_daerah})`
                                                                                    : `${item.pajak_daerah || 'PB1'} belum dilaporkan (PB1 / SSPD)`
                                                                            }
                                                                            className={`inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-[10pt] font-bold text-sikas-num ${isLocalReported ? 'bg-pastel-mint text-mint dark:bg-mint/10 dark:text-mint' : 'bg-pastel-rose text-rose-600 dark:bg-rose-500/10 dark:text-rose-300'}`}
                                                                        >
                                                                            <span className="text-[9px] font-extrabold uppercase tracking-wider opacity-80">
                                                                                {item.pajak_daerah || 'PB1'}
                                                                            </span>
                                                                            <span>{formatCurrency(item.total_pajak_daerah)}</span>
                                                                        </span>
                                                                    )}
                                                                    {!hasTax && !hasLocalTax && (
                                                                        <span className="text-sikas-num">0</span>
                                                                    )}
                                                                    {isSiplahTx && (
                                                                        <span
                                                                            title="Belanja melalui SIPLah (pajak dipotong & disetorkan langsung oleh mitra SIPLah)"
                                                                            className="inline-flex items-center gap-1 rounded-full border border-sky-200/90 bg-sky-50 px-2 py-0.5 text-[9.5px] font-extrabold uppercase tracking-wider text-sky-700 dark:border-sky-400/25 dark:bg-sky-500/15 dark:text-sky-300"
                                                                        >
                                                                            SIPLah
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            );
                                                        })()}
                                                    </td>
                                                    <td className="px-6 py-4">
                                                        <Dropdown>
                                                            <Dropdown.Trigger>
                                                                <button className="text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300 transition-colors p-1 rounded-full hover:bg-slate-100 dark:hover:bg-white/10">
                                                                    <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                                        <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                                    </svg>
                                                                </button>
                                                            </Dropdown.Trigger>
                                                            <Dropdown.Content align="right" width="48" contentClasses="py-1 bg-white dark:bg-[#15131F] border border-slate-200 dark:border-white/10">

                                                                {canWrite && Number(item.total_pajak || 0) > 0 && (
                                                                    <button
                                                                        className="w-full text-left px-4 py-2 text-[10pt] text-sky-600 dark:text-sky-300 hover:bg-sky/10 dark:hover:bg-sky/10 flex items-center"
                                                                        onClick={() => openLaporPajakModal(item.id, item)}
                                                                    >
                                                                        <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                                        </svg>
                                                                        Lapor Pajak
                                                                    </button>
                                                                )}
                                                                {canWrite && Number(item.total_pajak_daerah || 0) > 0 && (
                                                                    <button
                                                                        className="w-full text-left px-4 py-2 text-[10pt] text-amber-600 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-500/10 flex items-center"
                                                                        onClick={() => openLaporPajakDaerahModal(item.id, item)}
                                                                    >
                                                                        <svg className="w-4 h-4 mr-2 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                                                        </svg>
                                                                        Lapor Pajak Daerah (PB1 / SSPD)
                                                                    </button>
                                                                )}
                                                                {canWrite && !is_closed && (
                                                                    <>
                                                                        <button
                                                                            className="w-full text-left px-4 py-2 text-[10pt] text-brand-600 dark:text-brand-300 hover:bg-brand-500/10 dark:hover:bg-brand-500/10 flex items-center"
                                                                            onClick={() => handleEditClick(item)}
                                                                        >
                                                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                                            </svg>
                                                                            Edit
                                                                        </button>
                                                                        <button
                                                                            className="w-full text-left px-4 py-2 text-[10pt] text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 flex items-center"
                                                                            onClick={() => handleDeleteClick(item.id, 'bku')}
                                                                        >
                                                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                            </svg>
                                                                            Hapus
                                                                        </button>
                                                                    </>
                                                                )}
                                                                <button
                                                                    className="w-full text-left px-4 py-2 text-[10pt] text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/20 flex items-center"
                                                                    onClick={() => openDetailModal(item)}
                                                                >
                                                                    <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                                    </svg>
                                                                    Detail
                                                                </button>
                                                            </Dropdown.Content>
                                                        </Dropdown>
                                                    </td>
                                                </tr>
                                            );
                                        }
                                    })
                                ) : (
                                    <tr>
                                        <td colSpan={9} className="p-0">
                                            <EmptyState
                                                className="border-0 bg-transparent py-9 dark:bg-transparent"
                                                title="Belum ada transaksi"
                                                description="Tambah pembelanjaan atau tarik data dari ARKAS untuk mengisi BKU."
                                                icon={
                                                    <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                    </svg>
                                                }
                                            />
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </DataTable>
            </div>
            </div>

            </div>

            {/* Modal Tambah / Edit Pembelanjaan */}
            <Modal
                show={isModalOpen}
                onClose={closeModal}
                closeable={false}
                maxWidth="6xl"
                ariaLabelledBy="bku-belanja-modal-title"
                ariaDescribedBy="bku-belanja-modal-desc"
            >
                <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-visible rounded-[26px] bg-white sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F]">
                    {/* Layer efek blur dekoratif terpisah agar efek glow tetap terpotong di sudut panel */}
                    <div className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                        <div className="absolute -right-10 -top-16 h-40 w-40 rounded-full bg-brand-500/10 blur-3xl" />
                    </div>

                    {/* Header Neo-Bento */}
                    <div className="relative flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                        <div className="flex items-center gap-3.5">
                            <IconTile tone="violet" size="lg">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                                    <path d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                                </svg>
                            </IconTile>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <h2
                                        id="bku-belanja-modal-title"
                                        className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                    >
                                        {isEditMode ? 'UPDATE Detail Pembelanjaan' : 'Isi Detail Pembelanjaan'}
                                    </h2>
                                    <StatusBadge tone="violet" dot={false}>
                                        Step {currentStep} / 3
                                    </StatusBadge>
                                </div>
                                <p
                                    id="bku-belanja-modal-desc"
                                    className="mt-1 text-[11px] font-medium leading-relaxed text-slate-400 dark:text-slate-500"
                                >
                                    Isi detail barang atau jasa yang Anda belanjakan yang terdapat dalam 1 nota.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeModal}
                            className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="Tutup"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div className="flex min-h-0 flex-1 flex-col px-6 py-4">
                        {/* Stepper Header - Neo-Bento Pill-Bar (tetap 3 step) */}
                        <div className="relative flex shrink-0 flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-100 bg-slate-50/80 px-4 py-2.5 dark:border-white/5 dark:bg-white/[0.03]">
                            <div className="pointer-events-none absolute left-10 right-10 top-1/2 hidden h-0.5 -translate-y-1/2 bg-slate-200/80 sm:block dark:bg-white/10" />
                            {steps.map((step) => {
                                const isDone = currentStep > step.number;
                                const isActive = currentStep === step.number;

                                return (
                                    <div key={step.number} className="relative z-10 flex items-center gap-2.5 bg-transparent pr-2">
                                        <div
                                            className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11.5px] font-extrabold transition-all ${
                                                isDone
                                                    ? 'bg-pastel-mint text-mint ring-1 ring-mint/20 dark:bg-mint/15 dark:text-mint'
                                                    : isActive
                                                      ? 'bg-lime-400 text-slate-950 shadow-lime'
                                                      : 'border border-slate-200/90 bg-white text-slate-400 dark:border-white/10 dark:bg-[#15131F] dark:text-slate-500'
                                            }`}
                                        >
                                            {isDone ? (
                                                <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.5}>
                                                    <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                                </svg>
                                            ) : (
                                                step.number
                                            )}
                                        </div>
                                        <span
                                            className={`text-[12px] tracking-tight transition-colors ${
                                                isDone
                                                    ? 'font-bold text-emerald-700 dark:text-emerald-300'
                                                    : isActive
                                                      ? 'font-extrabold text-slate-900 dark:text-white'
                                                      : 'font-semibold text-slate-400 dark:text-slate-500'
                                            }`}
                                        >
                                            {step.title}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Dynamic Form Content */}
                        <div
                            ref={step2ScrollContainerRef}
                            className="sikas-scroll mt-3.5 min-h-0 flex-1 overflow-y-auto pb-8 pr-1"
                        >
                            {currentStep === 1 && renderStep1()}
                            {currentStep === 2 && renderStep2()}
                            {currentStep === 3 && renderStep3()}
                        </div>

                        {/* Footer Actions */}
                        <div className="mt-4 flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 pt-3.5 dark:border-white/5">
                            {currentStep === 1 ? (
                                <SecondaryButton onClick={closeModal}>Batal</SecondaryButton>
                            ) : (
                                <SecondaryButton onClick={prevStep}>Kembali</SecondaryButton>
                            )}

                            {currentStep < 3 ? (
                                <PrimaryButton
                                    onClick={nextStep}
                                    disabled={
                                        currentStep === 2 &&
                                        (hasVolumeError ||
                                            hasHargaSatuanError ||
                                            totalSelectedItemsCount === 0 ||
                                            hasEmptyKegiatanCard)
                                    }
                                    className={
                                        currentStep === 2 &&
                                        (hasVolumeError ||
                                            hasHargaSatuanError ||
                                            totalSelectedItemsCount === 0 ||
                                            hasEmptyKegiatanCard)
                                            ? 'cursor-not-allowed opacity-50'
                                            : ''
                                    }
                                >
                                    Lanjut
                                </PrimaryButton>
                            ) : (
                                <PrimaryButton
                                    className={processing ? 'cursor-wait opacity-75' : ''}
                                    onClick={submitBku}
                                    disabled={processing}
                                >
                                    {processing ? 'Menyimpan...' : 'Simpan'}
                                </PrimaryButton>
                            )}
                        </div>
                    </div>
                </div>
            </Modal>

            {/* Modal Konfirmasi Nota Kosong */}
            <Modal show={isNoteConfirmationOpen} onClose={() => setIsNoteConfirmationOpen(false)} maxWidth="md">
                <div className="p-6">
                    <div className="flex items-center gap-3 text-amber-600 mb-4">
                        <svg className="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <h3 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">Nomor Nota Kosong</h3>
                    </div>
                    <p className="text-sm text-slate-600 dark:text-slate-400 mb-6">
                        Nomor nota masih kosong, apakah Anda yakin ingin melanjutkan? 
                        <br /><br />
                        Jika lanjut, sistem akan otomatis membuat nomor nota menjadi <span className="font-bold text-sky-600 dark:text-sky-300">{generateNextBpu()}</span>.
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsNoteConfirmationOpen(false)}>Batal</SecondaryButton>
                        <PrimaryButton onClick={handleConfirmEmptyNote} className="!bg-amber-500 hover:!bg-amber-600">Ya, Lanjut</PrimaryButton>
                    </div>
                </div>
            </Modal>

            {/* Modal Peringatan Kombinasi Nomor Nota + Kegiatan + Rekening Sudah Ada */}
            <Modal
                show={isDuplicateCombinationModalOpen}
                onClose={() => setIsDuplicateCombinationModalOpen(false)}
                maxWidth="md"
            >
                <div className="p-6">
                    <div className="mb-4 flex items-center gap-3 text-rose-600 dark:text-rose-400">
                        <svg className="h-8 w-8 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <h3 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            Kombinasi Nomor Nota Sudah Ada
                        </h3>
                    </div>
                    <p className="mb-4 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        {duplicateCombinationErrorText ||
                            'Nomor nota, kegiatan, dan rekening belanja ini sudah ada. Anda tidak dapat melanjutkan sebelum mengubah nomor nota, kegiatan, atau rekening belanja.'}
                    </p>
                    {Object.keys(duplicateCardConflicts).length > 0 && (
                        <ul className="mb-5 space-y-1.5 rounded-xl border border-rose-200/80 bg-rose-50/70 p-3 text-xs font-semibold text-rose-700 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-200">
                            {kegiatanCards.map((card, idx) => {
                                if (!duplicateCardConflicts[card.uid]) return null;
                                const act = fetchedActivities.find((a) => String(a.id) === String(card.kegiatan_id));
                                const acc = fetchedAccounts.find((a) => String(a.id) === String(card.rekening_id));
                                return (
                                    <li key={card.uid}>
                                        • Kegiatan {idx + 1} ({data.nomor_nota}):{' '}
                                        {act ? `${act.kode} - ${act.uraian}` : card.kegiatan_id} /{' '}
                                        {acc ? `${acc.kode_rekening} - ${acc.rincian_objek}` : card.rekening_id}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <div className="flex justify-end">
                        <PrimaryButton
                            onClick={() => setIsDuplicateCombinationModalOpen(false)}
                            className="!bg-rose-500 hover:!bg-rose-600"
                        >
                            Mengerti
                        </PrimaryButton>
                    </div>
                </div>
            </Modal>

            {/* Modal Peringatan Belum Ada API Key DeepSeek */}
            <Modal show={isAiApiKeyModalOpen} onClose={() => setIsAiApiKeyModalOpen(false)} maxWidth="md">
                <div className="p-6">
                    <div className="mb-4 flex items-center gap-3 text-brand-600 dark:text-brand-300">
                        <div className="p-2.5 rounded-xl bg-pastel-lavender ring-1 ring-brand-500/15 dark:bg-brand-500/15 dark:ring-brand-400/25">
                            <Brain className="w-7 h-7 text-brand-600 dark:text-brand-300" />
                        </div>
                        <div>
                            <h3 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">Konfigurasi Provider AI Diperlukan</h3>
                            <p className="text-xs text-slate-500">Asisten AI Penulis Uraian BKU</p>
                        </div>
                    </div>
                    <p className="text-sm text-slate-600 dark:text-slate-400 mb-6 leading-relaxed">
                        {aiErrorMessage || 'Provider AI belum dikonfigurasi pada profil akun Anda. Silakan atur DeepSeek, Google Gemini, atau 9router/AI Lokal pada menu Profil Pengguna untuk mengaktifkan fitur Asisten AI.'}
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsAiApiKeyModalOpen(false)}>Tutup</SecondaryButton>
                        <Link
                            href={route('profile.edit')}
                            className="inline-flex items-center gap-2 rounded-2xl bg-lime-400 px-4 py-2.5 text-[11.5px] font-extrabold text-slate-950 shadow-lime transition-all duration-200 hover:-translate-y-0.5 hover:bg-lime-300"
                        >
                            Buka Pengaturan Profil
                        </Link>
                    </div>
                </div>
            </Modal>

            {/* Modal Tarik Tunai */}
            <KasBankTransferModal
                show={isTarikTunaiOpen}
                onClose={() => setIsTarikTunaiOpen(false)}
                onSubmit={submitTarikTunai}
                processing={tarikForm.processing}
                tone="sky"
                title="Penarikan Tunai"
                subtitle="Isi sesuai dengan detail penarikan yang tertera di slip bank."
                badgeLabel="Bank → Kas Tunai"
                icon={<ArrowDownToLine />}
                balanceLabel="Saldo Non-Tunai Tersedia"
                availableBalance={saldoNonTunai}
                formattedBalance={formatCurrency(saldoNonTunai)}
                dateLabel="Tanggal Tarik Tunai"
                dateValue={tarikForm.data.tanggal_penarikan}
                onDateChange={(date) => tarikForm.setData('tanggal_penarikan', date ? format(date, 'yyyy-MM-dd') : '')}
                dateError={tarikForm.errors.tanggal_penarikan}
                amountLabel="Jumlah Penarikan"
                amountValue={tarikForm.data.jumlah_penarikan}
                onAmountChange={(e) => handleCurrencyChange(e, tarikForm, 'jumlah_penarikan')}
                onFillMax={() => tarikForm.setData('jumlah_penarikan', formatNominalInput(saldoNonTunai))}
                amountError={tarikForm.errors.jumlah_penarikan}
                startMonth={startOfActiveMonth}
                endMonth={endOfActiveMonth}
                disabledDates={disabledWithdrawalDates}
            />

            {/* Modal Setor Tunai */}
            <KasBankTransferModal
                show={isSetorTunaiOpen}
                onClose={() => setIsSetorTunaiOpen(false)}
                onSubmit={submitSetorTunai}
                processing={setorForm.processing}
                tone="mint"
                title="Setor Tunai"
                subtitle="Isi sesuai dengan detail setoran tunai ke rekening bank."
                badgeLabel="Kas Tunai → Bank"
                icon={<ArrowUpFromLine />}
                balanceLabel="Saldo Tunai Tersedia"
                availableBalance={saldoTunai}
                formattedBalance={formatCurrency(saldoTunai)}
                dateLabel="Tanggal Setor Tunai"
                dateValue={setorForm.data.tanggal_setor}
                onDateChange={(date) => setorForm.setData('tanggal_setor', date ? format(date, 'yyyy-MM-dd') : '')}
                dateError={setorForm.errors.tanggal_setor}
                amountLabel="Jumlah Setor"
                amountValue={setorForm.data.jumlah_setor}
                onAmountChange={(e) => handleCurrencyChange(e, setorForm, 'jumlah_setor')}
                onFillMax={() => setorForm.setData('jumlah_setor', formatNominalInput(saldoTunai))}
                amountError={setorForm.errors.jumlah_setor}
                startMonth={startOfActiveMonth}
                endMonth={endOfActiveMonth}
                disabledDates={disabledDepositDates}
            />

            {/* Delete Confirmation Modal */}
            < Modal show={isDeleteModalOpen} onClose={() => setIsDeleteModalOpen(false)} maxWidth="sm" >
                <div className="p-6">
                    <div className="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 dark:bg-red-900/30 rounded-full mb-4">
                        <svg className="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <h3 className="mb-2 text-center text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Konfirmasi Hapus
                    </h3>
                    <p className="text-[10pt] text-center text-slate-500 dark:text-slate-400 mb-6">
                        Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsDeleteModalOpen(false)} disabled={isDeleting}>
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={confirmDelete} disabled={isDeleting}>
                            {isDeleting ? 'Menghapus...' : 'Hapus'}
                        </DangerButton>
                    </div>
                </div>
            </Modal >

            {/* Modal Konfirmasi Hapus Semua BKU */}
            <Modal show={isDeleteAllBkuModalOpen} onClose={() => setIsDeleteAllBkuModalOpen(false)} maxWidth="sm">
                <div className="p-6">
                    <div className="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 dark:bg-red-900/30 rounded-full mb-4">
                        <svg className="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </div>
                    <h3 className="mb-2 text-center text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Hapus Semua Belanja BKU?
                    </h3>
                    <p className="text-[10pt] text-center text-slate-500 dark:text-slate-400 mb-6">
                        Tindakan ini akan menghapus <strong>semua data belanja</strong> pada bulan <strong>{bulan}</strong>. Data Penarikan Tunai, Setor Tunai, dan Penerimaan Dana <strong>tidak akan terhapus</strong>.
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsDeleteAllBkuModalOpen(false)} disabled={isDeletingAll}>
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={confirmDeleteAllBku} disabled={isDeletingAll}>
                            {isDeletingAll ? 'Menghapus...' : 'Hapus Semua'}
                        </DangerButton>
                    </div>
                </div>
            </Modal>



            {/* Modal Tutup BKU */}
            <TutupBkuModal
                show={isTutupBkuOpen}
                onClose={() => setIsTutupBkuOpen(false)}
                onSubmit={submitTutupBku}
                processing={tutupForm.processing}
                bulan={bulan}
                tahun={tahun}
                saldoTunai={saldoTunai}
                saldoNonTunai={saldoNonTunai}
                tanggalTutup={tutupForm.data.tanggal_tutup}
                bungaBank={tutupForm.data.bunga_bank}
                pajakBunga={tutupForm.data.pajak_bunga}
                errors={tutupForm.errors}
                onDateChange={(dateStr) => tutupForm.setData('tanggal_tutup', dateStr)}
                onBungaChange={(e) => handleCurrencyChange(e, tutupForm, 'bunga_bank')}
                onPajakBungaChange={(e) => handleCurrencyChange(e, tutupForm, 'pajak_bunga')}
                startOfActiveMonth={startOfActiveMonth}
                endOfActiveMonth={endOfActiveMonth}
                formatCurrency={formatCurrency}
            />

            {/* Modal Reopen BKU */}
            < Modal show={isReopenModalOpen} onClose={() => setIsReopenModalOpen(false)} maxWidth="sm" >
                <div className="p-6">
                    <div className="flex items-center justify-center w-12 h-12 mx-auto bg-green-100 dark:bg-green-900/30 rounded-full mb-4">
                        <svg className="w-6 h-6 text-mint dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                    </div>
                    <h3 className="mb-2 text-center text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Aktifkan Kembali BKU
                    </h3>
                    <p className="text-[10pt] text-center text-slate-500 dark:text-slate-400 mb-6">
                        Apakah Anda yakin ingin mengaktifkan kembali BKU bulan <strong>{bulan}</strong>? <br className="hidden sm:block" />
                        Transaksi penutupan (bunga bank/pajak) akan dihapus dan Anda dapat mengedit kembali pembelanjaan.
                    </p>
                    <div className="flex justify-end gap-3">
                        <SecondaryButton onClick={() => setIsReopenModalOpen(false)} disabled={isReopening}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton className="bg-green-600 hover:bg-green-700 disabled:opacity-75 disabled:cursor-not-allowed" onClick={confirmReopen} disabled={isReopening}>
                            {isReopening ? (
                                <>
                                    <svg className="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                        <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4"></circle>
                                        <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Memproses...
                                </>
                            ) : (
                                'Aktifkan Kembali'
                            )}
                        </PrimaryButton>
                    </div>
                </div>
            </Modal >


            {/* Validation Modal for Deleting Penerimaan Dana */}
            < Modal show={isValidationModalOpen} onClose={() => setIsValidationModalOpen(false)} maxWidth="sm" >
                <div className="p-6">
                    <div className="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 dark:bg-red-900/30 rounded-full mb-4">
                        <svg className="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <h3 className="mb-2 text-center text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Tidak Dapat Menghapus
                    </h3>
                    <p className="text-[10pt] text-center text-slate-500 dark:text-slate-400 mb-6">
                        Anda tidak dapat menghapus Penerimaan Dana karena terdapat transaksi <strong>Penarikan Tunai</strong>. Silahkan hapus transaksi penarikan tunai terlebih dahulu.
                    </p>
                    <div className="flex justify-center">
                        <SecondaryButton onClick={() => setIsValidationModalOpen(false)}>
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </Modal >
            {/* Modal Lapor Pajak */}
            <LaporPajakModal
                show={laporPajakTarget !== null}
                onClose={() => setLaporPajakTarget(null)}
                bkuId={laporPajakTarget?.id ?? null}
                initialData={laporPajakTarget}
                startOfActiveMonth={startOfActiveMonth}
            />
            {/* Modal Lapor Pajak Daerah (PB1 / SSPD) */}
            <LaporPajakDaerahModal
                show={laporPajakDaerahTarget !== null}
                onClose={() => setLaporPajakDaerahTarget(null)}
                bkuId={laporPajakDaerahTarget?.id ?? null}
                initialData={laporPajakDaerahTarget}
                startOfActiveMonth={startOfActiveMonth}
            />
            {/* Modal Detail Pembelanjaan */}
            <DetailPembelanjaanModal
                show={isDetailModalOpen}
                onClose={() => setIsDetailModalOpen(false)}
                item={selectedDetailItem}
                formatCurrency={formatCurrency}
                showArkasUraian={showArkasUraian}
            />

            {/* Modal Informasi Tarif Pajak PPh 21 — Custom overlay (bukan HeadlessUI Dialog) agar tidak ikut menutup modal induk */}
            {showTarifModal && (
                <div className="fixed inset-0 z-[100] flex items-center justify-center px-4 py-6" onClick={() => setShowTarifModal(false)}>
                    <div className="absolute inset-0 bg-slate-500/75" />
                    <div
                        className="relative bg-white dark:bg-[#15131F] rounded-lg shadow-xl sm:max-w-2xl sm:w-full max-h-[85vh] overflow-hidden animate-in fade-in zoom-in-95 duration-200"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="p-6 max-h-[80vh] overflow-y-auto">
                            <div className="flex justify-between items-center mb-4">
                                <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">Informasi Tarif Pajak</h2>
                                <button onClick={() => setShowTarifModal(false)} className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 transition-colors">
                                    <svg className="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" /></svg>
                                </button>
                            </div>

                            <div className="bg-pastel-sky/50 dark:bg-sky/[0.06] border border-sky/15 dark:border-sky/20 rounded-lg p-3 mb-4">
                                <p className="text-[10pt] text-sky-800 dark:text-sky-200">
                                    Berdasarkan <strong>PP 58 Tahun 2023</strong> dan <strong>PMK 168 Tahun 2023</strong>, terdapat penyesuaian besaran PPh 21 untuk honor.
                                </p>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {/* Tarif Dengan NPWP */}
                                <div>
                                    <h3 className="text-[10pt] font-bold text-mint dark:text-mint mb-2">Tarif Non-PNS dengan NIK/NPWP</h3>
                                    <div className="border border-slate-200 dark:border-white/10 rounded-lg overflow-hidden">
                                        <table className="w-full text-[9pt]">
                                            <thead className="bg-green-50 dark:bg-green-900/30">
                                                <tr>
                                                    <th className="px-2 py-1.5 text-left font-semibold text-slate-700 dark:text-slate-300">Tarif</th>
                                                    <th className="px-2 py-1.5 text-left font-semibold text-slate-700 dark:text-slate-300">Rentang Penghasilan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                                {TARIF_PPH21_DENGAN_NPWP.map((t, i) => (
                                                    <tr key={i} className="hover:bg-slate-50 dark:hover:bg-white/10">
                                                        <td className="px-2 py-1 font-semibold text-mint dark:text-mint">{t.rate}%</td>
                                                        <td className="px-2 py-1 text-slate-600 dark:text-slate-400">Rp {(t.min / 1000000).toFixed(1)} jt - Rp {(t.max / 1000000).toFixed(1)} jt</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                {/* Tarif Tanpa NPWP */}
                                <div>
                                    <h3 className="text-[10pt] font-bold text-rose-600 dark:text-rose-300 mb-2">Tarif Non-PNS tanpa NIK/NPWP</h3>
                                    <div className="border border-slate-200 dark:border-white/10 rounded-lg overflow-hidden">
                                        <table className="w-full text-[9pt]">
                                            <thead className="bg-red-50 dark:bg-red-900/30">
                                                <tr>
                                                    <th className="px-2 py-1.5 text-left font-semibold text-slate-700 dark:text-slate-300">Tarif</th>
                                                    <th className="px-2 py-1.5 text-left font-semibold text-slate-700 dark:text-slate-300">Rentang Penghasilan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-white/5">
                                                {TARIF_PPH21_TANPA_NPWP.map((t, i) => (
                                                    <tr key={i} className="hover:bg-slate-50 dark:hover:bg-white/10">
                                                        <td className="px-2 py-1 font-semibold text-rose-600 dark:text-rose-300">{t.rate}%</td>
                                                        <td className="px-2 py-1 text-slate-600 dark:text-slate-400">Rp {(t.min / 1000000).toFixed(1)} jt - Rp {(t.max / 1000000).toFixed(1)} jt</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            )}
            {/* Modal Tarik BKU dari ARKAS (Bulanan) */}
            <Modal show={isArkasMonthlyModalOpen} onClose={() => !pullingMonthlyBku && setIsArkasMonthlyModalOpen(false)} maxWidth="2xl">
                <div className="p-6">
                    <div className="flex items-center gap-3 border-b border-slate-100 dark:border-white/10 pb-4">
                        <div className="p-2.5 bg-emerald-100 dark:bg-emerald-900/30 rounded-xl text-emerald-600 dark:text-emerald-400">
                            <svg className="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                        </div>
                        <div>
                            <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Tarik BKU Bulan {bulan} dari ARKAS
                            </h2>
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                Tahun Anggaran {tahun} • {bulan}
                            </p>
                        </div>
                    </div>

                    <div className="mt-5">
                        {arkasMonthlyLoading ? (
                            <div className="py-12 flex flex-col items-center justify-center gap-3">
                                <div className="w-9 h-9 border-3 border-emerald-500 border-t-transparent rounded-full animate-spin"></div>
                                <p className="text-sm text-slate-600 dark:text-slate-400 font-medium">
                                    Memeriksa data BKU Bulan {bulan} di database ARKAS...
                                </p>
                            </div>
                        ) : arkasMonthlyData?.status === 'error' || !arkasMonthlyData?.exists ? (
                            <div className="py-8 text-center">
                                <div className="mx-auto w-12 h-12 rounded-full bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center text-amber-600 dark:text-amber-400 mb-3">
                                    <svg className="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </div>
                                <h4 className="text-base font-semibold text-slate-800 dark:text-slate-200 mb-1">
                                    Data BKU Bulan {bulan} Tidak Ditemukan
                                </h4>
                                <p className="text-sm text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                                    {arkasMonthlyData?.message || `Tidak ditemukan catatan transaksi BKU Bulan ${bulan} ${tahun} di database ARKAS.`}
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-5">
                                {/* Ringkasan Data ARKAS Bulan Ini */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="bg-brand-50/60 dark:bg-brand-950/20 border border-brand-200/60 dark:border-brand-800/40 rounded-xl p-3.5">
                                        <span className="text-[10pt] text-brand-700 dark:text-brand-300 font-medium">Belanja Kas Bulan Ini</span>
                                        <div className="text-lg font-bold text-brand-800 dark:text-brand-200 mt-1">
                                            {new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(arkasMonthlyData.arkas_data.nominal_belanja || 0)}
                                        </div>
                                        <div className="text-xs text-brand-600 dark:text-brand-300 mt-0.5">
                                            {arkasMonthlyData.arkas_data.total_nota_belanja || 0} nota ({arkasMonthlyData.arkas_data.total_item_belanja || 0} item belanja)
                                        </div>
                                    </div>
                                    <div className="bg-emerald-50/60 dark:bg-emerald-950/20 border border-emerald-200/60 dark:border-emerald-800/40 rounded-xl p-3.5">
                                        <span className="text-[10pt] text-emerald-700 dark:text-emerald-300 font-medium">Status Bulan di ARKAS</span>
                                        <div className="mt-2">
                                            {arkasMonthlyData.arkas_data.is_closed ? (
                                                <span className="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300">
                                                    ✓ Sudah Ditutup Buku
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300">
                                                    Draft / Belum Ditutup
                                                </span>
                                            )}
                                        </div>
                                        <div className="text-xs text-emerald-600 dark:text-emerald-400 mt-1.5">
                                            {arkasMonthlyData.arkas_data.total_penerimaan > 0 && `${arkasMonthlyData.arkas_data.total_penerimaan} penerimaan dana • `}
                                            {arkasMonthlyData.arkas_data.total_penarikan > 0 && `${arkasMonthlyData.arkas_data.total_penarikan} tarik tunai`}
                                        </div>
                                    </div>
                                </div>

                                {/* Warning jika RKAS belum ada */}
                                {!arkasMonthlyData.has_rkas && (
                                    <div className="p-4 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 rounded-xl flex items-start gap-3">
                                        <svg className="w-5 h-5 text-red-600 dark:text-red-400 mt-0.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                        <div className="text-sm text-red-800 dark:text-red-300">
                                            <span className="font-bold block mb-0.5">Data RKAS Belum Tersedia</span>
                                            Penarikan BKU mewajibkan RKAS di newSIKAS sudah terisi untuk mencocokkan rincian belanja.
                                        </div>
                                    </div>
                                )}

                                {/* Info Mode Sinkronisasi Aman jika sudah ada data BKU bulan ini */}
                                {arkasMonthlyData.has_existing_data && (
                                    <div className="p-4 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-xl space-y-2">
                                        <div className="flex items-start gap-3">
                                            <svg className="w-5 h-5 text-emerald-600 dark:text-emerald-400 mt-0.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <div className="text-sm text-emerald-800 dark:text-emerald-200">
                                                <span className="font-bold block mb-0.5">Mode Penyandingan Aman (Data SIKAS Terlindungi)</span>
                                                Di newSIKAS saat ini sudah tercatat <strong>{arkasMonthlyData.existing_counts.total} transaksi BKU</strong> pada bulan {bulan} {tahun}. Penarikan ini <strong>TIDAK akan menghapus atau menimpa</strong> ID Transaksi, Nomor Nota, maupun Uraian BKU SIKAS Anda, melainkan hanya menyandingkan ID/Nota/Uraian ARKAS agar dapat dilihat melalui tombol <strong>Lihat Uraian Arkas</strong>.
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    <div className="mt-6 flex flex-col items-center justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row dark:border-white/5">
                        <button
                            type="button"
                            onClick={() => {
                                setIsArkasMonthlyModalOpen(false);
                                setIsArkasAiModalOpen(true);
                            }}
                            className="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-brand-700 bg-brand-50 hover:bg-brand-100 dark:bg-brand-950/50 dark:text-brand-300 dark:hover:bg-brand-900/50 rounded-lg border border-brand-200 dark:border-brand-800 transition"
                        >
                            <Brain className="w-4 h-4 text-brand-600 dark:text-brand-300" />
                            Analisis Selisih AI
                        </button>
                        <div className="w-full sm:w-auto flex items-center justify-end gap-3">
                            <SecondaryButton onClick={() => setIsArkasMonthlyModalOpen(false)} disabled={pullingMonthlyBku}>
                                Batal
                            </SecondaryButton>
                            {arkasMonthlyData?.exists && arkasMonthlyData?.has_rkas && (
                                <button
                                    onClick={handleExecutePullArkasMonthly}
                                    disabled={pullingMonthlyBku}
                                    className={`inline-flex items-center px-5 py-2.5 rounded-lg text-xs font-bold uppercase tracking-wider text-white shadow-sm transition-all duration-150 ${
                                        pullingMonthlyBku
                                            ? 'bg-slate-400 dark:bg-white/10 cursor-not-allowed opacity-60'
                                            : 'bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2'
                                    }`}
                                >
                                    {pullingMonthlyBku ? (
                                        <>
                                            <div className="w-4 h-4 mr-2 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                                            Menarik BKU...
                                        </>
                                    ) : (
                                        <>
                                            <svg className="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                            </svg>
                                            {arkasMonthlyData.has_existing_data ? 'Sandingkan BKU ARKAS' : 'Tarik BKU Sekarang'}
                                        </>
                                    )}
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            </Modal>

            {/* Modal Diagnosa Selisih AI ARKAS */}
            <ArkasDiagnosticModal
                isOpen={isArkasAiModalOpen}
                onClose={() => {
                    setIsArkasAiModalOpen(false);
                    setIsArkasMonthlyModalOpen(true);
                }}
                onProceedWithAction={() => {
                    setIsArkasAiModalOpen(false);
                    setIsArkasMonthlyModalOpen(true);
                }}
                actionButtonLabel="Lanjutkan ke Tarik BKU"
                tahun={tahun}
                scope="bku_month"
                context={{
                    bulan: bulan,
                    bulan_angka: ['januari','februari','maret','april','mei','juni','juli','agustus','september','oktober','november','desember'].indexOf(bulan.toLowerCase()) + 1 || 1,
                    penganggaran_id: penganggaran?.id
                }}
            />
        </AuthenticatedLayout >
    );
}
