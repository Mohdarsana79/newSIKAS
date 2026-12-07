import { useEffect, useMemo, useRef, useState } from 'react';
import { format } from 'date-fns';
import axios from 'axios';
import {
    Building2,
    Calculator,
    Image as ImageIcon,
    Landmark,
    Plus,
    Sparkles,
    Trash2,
    UploadCloud,
    UserCheck,
    X,
} from 'lucide-react';
import Modal from '@/Components/Modal';
import DatePicker from '@/Components/DatePicker';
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

export interface RekeningKoranMutasiItem {
    no_arsip: string;
    tanggal_transaksi: string;
    kode: string;
    keterangan: string;
    mutasi_debet: number;
    mutasi_kredit: number;
    user_id?: string;
    cab_lok?: string;
    saldo?: number;
    dk?: string;
}

export interface RekeningKoranEditData {
    id: number;
    tahun_anggaran: string;
    nama_bank: string;
    kantor_cabang?: string | null;
    alamat_bank?: string | null;
    logo_bank_path?: string | null;
    logo_bank_url?: string | null;
    nama_nasabah: string;
    alamat_nasabah?: string | null;
    nomor_rekening: string;
    mata_uang?: string | null;
    npwp?: string | null;
    periode_awal_raw?: string | null;
    periode_akhir_raw?: string | null;
    saldo_awal?: number;
    mutasi_items?: RekeningKoranMutasiItem[];
    kota_cetak?: string | null;
    tanggal_cetak_raw?: string | null;
    nama_penandatangan?: string | null;
    jabatan_penandatangan?: string | null;
    custom_variables?: Record<string, string> | null;
}

interface ModalFormRekeningKoranProps {
    show: boolean;
    onClose: () => void;
    onSuccess: () => void;
    tahun: string;
    years: { tahun_anggaran: string; id: number }[];
    editData: RekeningKoranEditData | null;
    customTemplates?: SpjCustomTemplate[];
    activeCustomTemplate?: SpjCustomTemplate | null;
}

const SELECT_CLASS =
    'mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

const TEXTAREA_CLASS =
    'mt-1 block w-full rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

const MAX_LOGO_BYTES = 2 * 1024 * 1024;

const createEmptyMutasiRow = (): RekeningKoranMutasiItem => ({
    no_arsip: '',
    tanggal_transaksi: format(new Date(), 'dd/MM/yyyy'),
    kode: '',
    keterangan: '',
    mutasi_debet: 0,
    mutasi_kredit: 0,
    user_id: '',
    cab_lok: '',
});

const formatCurrencyId = (amount: number): string => {
    const abs = Math.abs(amount);
    const formatted = new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(abs);
    return amount < 0 ? `-Rp ${formatted}` : `Rp ${formatted}`;
};

const showToast = (message: string, type: 'success' | 'error' = 'success') => {
    window.dispatchEvent(new CustomEvent('toast-notification', { detail: { message, type } }));
};

export default function ModalFormRekeningKoran({
    show,
    onClose,
    onSuccess,
    tahun,
    years,
    editData,
    customTemplates = [],
    activeCustomTemplate = null,
}: ModalFormRekeningKoranProps) {
    const vroute = useVariantRoute();
    const logoInputRef = useRef<HTMLInputElement | null>(null);
    const modalShellRef = useRef<HTMLDivElement | null>(null);

    const [processing, setProcessing] = useState(false);
    const [loadingDefaults, setLoadingDefaults] = useState(false);

    const [tahunAnggaran, setTahunAnggaran] = useState(
        tahun || (years[0]?.tahun_anggaran ?? String(new Date().getFullYear())),
    );
    const [namaBank, setNamaBank] = useState('');
    const [kantorCabang, setKantorCabang] = useState('');
    const [alamatBank, setAlamatBank] = useState('');

    const [logoBankFile, setLogoBankFile] = useState<File | null>(null);
    const [existingLogoUrl, setExistingLogoUrl] = useState<string | null>(null);
    const [logoObjectPreviewUrl, setLogoObjectPreviewUrl] = useState<string | null>(null);
    const [removeLogoBank, setRemoveLogoBank] = useState(false);

    const [namaNasabah, setNamaNasabah] = useState('');
    const [alamatNasabah, setAlamatNasabah] = useState('');
    const [nomorRekening, setNomorRekening] = useState('');
    const [mataUang, setMataUang] = useState('IDR');
    const [npwp, setNpwp] = useState('');
    const [periodeAwal, setPeriodeAwal] = useState('');
    const [periodeAkhir, setPeriodeAkhir] = useState('');

    const [saldoAwal, setSaldoAwal] = useState<number>(0);
    const [mutasiItems, setMutasiItems] = useState<RekeningKoranMutasiItem[]>([createEmptyMutasiRow()]);

    const [kotaCetak, setKotaCetak] = useState('');
    const [tanggalCetak, setTanggalCetak] = useState(format(new Date(), 'yyyy-MM-dd'));
    const [namaPenandatangan, setNamaPenandatangan] = useState('');
    const [jabatanPenandatangan, setJabatanPenandatangan] = useState('Bendahara Sekolah');

    const [customVariables, setCustomVariables] = useState<Record<string, string>>({});

    const customFormVariables = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    useEffect(() => {
        return () => {
            if (logoObjectPreviewUrl) {
                URL.revokeObjectURL(logoObjectPreviewUrl);
            }
        };
    }, [logoObjectPreviewUrl]);

    const applyDefaultsFromServer = async (targetYear?: string) => {
        setLoadingDefaults(true);
        try {
            const { data } = await axios.get(vroute('api.rekening-koran.defaults'), {
                params: targetYear ? { tahun: targetYear } : {},
            });
            if (data.success && data.data) {
                const d = data.data;
                if (d.tahun_anggaran) setTahunAnggaran(String(d.tahun_anggaran));
                setNamaBank(d.nama_bank || '');
                setKantorCabang(d.kantor_cabang || '');
                setAlamatBank(d.alamat_bank || '');
                setNamaNasabah(d.nama_nasabah || '');
                setAlamatNasabah(d.alamat_nasabah || '');
                setMataUang(d.mata_uang || 'IDR');
                setKotaCetak(d.kota_cetak || '');
                setNamaPenandatangan(d.nama_penandatangan || '');
                setJabatanPenandatangan(d.jabatan_penandatangan || 'Bendahara Sekolah');
            }
        } catch {
            // noop
        } finally {
            setLoadingDefaults(false);
        }
    };

    useEffect(() => {
        if (!show) return;

        setLogoBankFile(null);
        setRemoveLogoBank(false);
        setLogoObjectPreviewUrl((prev) => {
            if (prev) URL.revokeObjectURL(prev);
            return null;
        });

        if (editData) {
            setTahunAnggaran(
                String(
                    editData.tahun_anggaran ||
                        tahun ||
                        years[0]?.tahun_anggaran ||
                        new Date().getFullYear(),
                ),
            );
            setNamaBank(editData.nama_bank || '');
            setKantorCabang(editData.kantor_cabang || '');
            setAlamatBank(editData.alamat_bank || '');
            setExistingLogoUrl(editData.logo_bank_url || null);
            setNamaNasabah(editData.nama_nasabah || '');
            setAlamatNasabah(editData.alamat_nasabah || '');
            setNomorRekening(editData.nomor_rekening || '');
            setMataUang(editData.mata_uang || 'IDR');
            setNpwp(editData.npwp || '');
            setPeriodeAwal(editData.periode_awal_raw || '');
            setPeriodeAkhir(editData.periode_akhir_raw || '');
            setSaldoAwal(Number(editData.saldo_awal ?? 0));
            setMutasiItems(
                editData.mutasi_items && editData.mutasi_items.length > 0
                    ? editData.mutasi_items.map((item) => ({
                          no_arsip: item.no_arsip || '',
                          tanggal_transaksi:
                              item.tanggal_transaksi ||
                              (item as unknown as { tanggal?: string }).tanggal ||
                              '',
                          kode: item.kode || '',
                          keterangan:
                              item.keterangan ||
                              (item as unknown as { uraian?: string }).uraian ||
                              '',
                          mutasi_debet: Number(item.mutasi_debet ?? 0),
                          mutasi_kredit: Number(item.mutasi_kredit ?? 0),
                          user_id: item.user_id || '',
                          cab_lok: item.cab_lok || '',
                      }))
                    : [createEmptyMutasiRow()],
            );
            setKotaCetak(editData.kota_cetak || '');
            setTanggalCetak(editData.tanggal_cetak_raw || format(new Date(), 'yyyy-MM-dd'));
            setNamaPenandatangan(editData.nama_penandatangan || '');
            setJabatanPenandatangan(editData.jabatan_penandatangan || 'Bendahara Sekolah');
            setCustomVariables(editData.custom_variables || {});
            return;
        }

        const resolvedYear =
            tahun || years[0]?.tahun_anggaran || String(new Date().getFullYear());
        setTahunAnggaran(String(resolvedYear));
        setExistingLogoUrl(null);
        setNomorRekening('');
        setNpwp('');
        setPeriodeAwal(`${resolvedYear}-01-01`);
        setPeriodeAkhir(format(new Date(), 'yyyy-MM-dd'));
        setSaldoAwal(0);
        setMutasiItems([createEmptyMutasiRow()]);
        setTanggalCetak(format(new Date(), 'yyyy-MM-dd'));
        setCustomVariables({});

        applyDefaultsFromServer(String(resolvedYear));
    }, [show, editData, tahun, years]);

    const computedSummary = useMemo(() => {
        let running = Number.isFinite(saldoAwal) ? saldoAwal : 0;
        let totalDebet = 0;
        let totalKredit = 0;

        const rows = mutasiItems.map((item) => {
            const debet = Math.max(0, Number(item.mutasi_debet) || 0);
            const kredit = Math.max(0, Number(item.mutasi_kredit) || 0);
            running = Math.round((running + kredit - debet) * 100) / 100;
            totalDebet = Math.round((totalDebet + debet) * 100) / 100;
            totalKredit = Math.round((totalKredit + kredit) * 100) / 100;

            return {
                ...item,
                mutasi_debet: debet,
                mutasi_kredit: kredit,
                saldo: running,
                dk: running >= 0 ? 'K' : 'D',
            };
        });

        return {
            rows,
            totalDebet,
            totalKredit,
            saldoAkhir: running,
            saldoAkhirDk: running >= 0 ? 'K' : 'D',
        };
    }, [mutasiItems, saldoAwal]);

    const handlePickLogo = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (logoInputRef.current) {
            logoInputRef.current.value = '';
        }
        if (!file) return;

        const isImage =
            ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'].includes(
                file.type.toLowerCase(),
            ) || /\.(png|jpe?g|webp)$/i.test(file.name);

        if (!isImage) {
            showToast('Logo bank harus berupa PNG, JPG, JPEG, atau WEBP.', 'error');
            return;
        }
        if (file.size > MAX_LOGO_BYTES) {
            showToast('Ukuran maksimal logo bank adalah 2 MB.', 'error');
            return;
        }

        setLogoBankFile(file);
        setRemoveLogoBank(false);
        setLogoObjectPreviewUrl((prev) => {
            if (prev) URL.revokeObjectURL(prev);
            return URL.createObjectURL(file);
        });
    };

    const handleClearLogo = () => {
        setLogoBankFile(null);
        setLogoObjectPreviewUrl((prev) => {
            if (prev) URL.revokeObjectURL(prev);
            return null;
        });
        setExistingLogoUrl(null);
        setRemoveLogoBank(true);
    };

    const handleUpdateRow = <K extends keyof RekeningKoranMutasiItem>(
        index: number,
        field: K,
        value: RekeningKoranMutasiItem[K],
    ) => {
        setMutasiItems((prev) =>
            prev.map((row, i) => (i === index ? { ...row, [field]: value } : row)),
        );
    };

    const handleAddRow = () => {
        setMutasiItems((prev) => [
            ...prev,
            {
                no_arsip: '',
                tanggal_transaksi:
                    prev[prev.length - 1]?.tanggal_transaksi || format(new Date(), 'dd/MM/yyyy'),
                kode: '',
                keterangan: '',
                mutasi_debet: 0,
                mutasi_kredit: 0,
                user_id: prev[prev.length - 1]?.user_id || '',
                cab_lok: prev[prev.length - 1]?.cab_lok || '',
            },
        ]);
    };

    const handleRemoveRow = (index: number) => {
        setMutasiItems((prev) => {
            if (prev.length <= 1) {
                return [createEmptyMutasiRow()];
            }
            return prev.filter((_, i) => i !== index);
        });
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();

        const validItems = computedSummary.rows.filter(
            (row) => row.keterangan.trim() !== '' || row.mutasi_debet > 0 || row.mutasi_kredit > 0,
        );

        if (!namaBank.trim() || !namaNasabah.trim() || !nomorRekening.trim()) {
            showToast('Nama bank, nama nasabah, dan nomor rekening wajib diisi.', 'error');
            return;
        }

        setProcessing(true);
        try {
            const formData = new FormData();
            formData.append('tahun_anggaran', tahunAnggaran);
            formData.append('nama_bank', namaBank.trim());
            formData.append('kantor_cabang', kantorCabang.trim());
            formData.append('alamat_bank', alamatBank.trim());
            formData.append('nama_nasabah', namaNasabah.trim());
            formData.append('alamat_nasabah', alamatNasabah.trim());
            formData.append('nomor_rekening', nomorRekening.trim());
            formData.append('mata_uang', mataUang.trim() || 'IDR - INDONESIAN RUPIAH');
            formData.append('npwp', npwp.trim());
            formData.append('periode_awal', periodeAwal);
            formData.append('periode_akhir', periodeAkhir);
            formData.append('saldo_awal', String(Number.isFinite(saldoAwal) ? saldoAwal : 0));
            formData.append(
                'mutasi_items',
                JSON.stringify(
                    validItems.map((row) => ({
                        no_arsip: row.no_arsip.trim(),
                        tanggal_transaksi: row.tanggal_transaksi.trim(),
                        kode: row.kode.trim(),
                        keterangan: row.keterangan.trim(),
                        mutasi_debet: row.mutasi_debet,
                        mutasi_kredit: row.mutasi_kredit,
                        user_id: (row.user_id ?? '').trim(),
                        cab_lok: (row.cab_lok ?? '').trim(),
                    })),
                ),
            );
            formData.append('kota_cetak', kotaCetak.trim());
            formData.append('tanggal_cetak', tanggalCetak);
            formData.append('nama_penandatangan', namaPenandatangan.trim());
            formData.append('jabatan_penandatangan', jabatanPenandatangan.trim());

            if (Object.keys(customVariables).length > 0) {
                formData.append('custom_variables', JSON.stringify(customVariables));
            }
            if (logoBankFile) {
                formData.append('logo_bank', logoBankFile);
            }
            if (editData && removeLogoBank) {
                formData.append('remove_logo_bank', '1');
            }

            const url = editData
                ? vroute('rekening-koran.update', { id: editData.id })
                : vroute('rekening-koran.store');
            if (editData) {
                formData.append('_method', 'PUT');
            }

            const { data } = await axios.post(url, formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });

            if (data.success) {
                showToast(
                    data.message ||
                        (editData
                            ? 'Catatan Rekening Koran berhasil diperbarui.'
                            : 'Catatan Rekening Koran berhasil disimpan.'),
                    'success',
                );
                onSuccess();
                onClose();
            }
        } catch (error: unknown) {
            const msg = axios.isAxiosError<{ message?: string }>(error)
                ? error.response?.data?.message || 'Gagal menyimpan catatan Rekening Koran.'
                : 'Gagal menyimpan catatan Rekening Koran.';
            showToast(msg, 'error');
        } finally {
            setProcessing(false);
        }
    };

    const currentLogoPreview = logoObjectPreviewUrl || (!removeLogoBank ? existingLogoUrl : null);

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="5xl"
            ariaLabelledBy="rk-form-modal-title"
            ariaDescribedBy="rk-form-modal-desc"
        >
            <div
                ref={modalShellRef}
                className="relative flex max-h-[92dvh] flex-col overflow-clip rounded-[26px] bg-white shadow-card-light dark:bg-[#15131F] dark:shadow-card-dark"
            >
                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3">
                        <IconTile tone="sky" size="md">
                            <Landmark />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex items-center gap-2">
                                <h2
                                    id="rk-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {editData
                                        ? 'Edit Catatan Rekening Koran'
                                        : 'Buat Catatan Rekening Koran'}
                                </h2>
                                <StatusBadge tone="info" dot={false}>
                                    Manual Ledger
                                </StatusBadge>
                            </div>
                            <p
                                id="rk-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Catat rincian mutasi rekening bank beserta saldo awal, debet/kredit otomatis, dan opsi logo bank.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup form rekening koran"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {/* Body */}
                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">
                        {/* Seksi 1: Tahun & Identitas Bank */}
                        <div className="rounded-2xl border border-slate-200/80 bg-slate-50/60 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <Building2 className="h-4 w-4 text-sky-600 dark:text-sky-400" />
                                    <h3 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                        1. Identitas Bank &amp; Header Laporan
                                    </h3>
                                </div>
                                <button
                                    type="button"
                                    disabled={loadingDefaults}
                                    onClick={() => applyDefaultsFromServer(tahunAnggaran)}
                                    className="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-white px-2.5 py-1 text-[11px] font-bold text-brand-700 transition hover:bg-brand-50 disabled:opacity-60 dark:border-brand-400/25 dark:bg-white/5 dark:text-brand-300"
                                >
                                    <Sparkles className="h-3.5 w-3.5" />
                                    {loadingDefaults ? 'Memuat...' : 'Isi Identitas Sekolah'}
                                </button>
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 md:grid-cols-4">
                                <div>
                                    <InputLabel value="Tahun Anggaran" required />
                                    <select
                                        value={tahunAnggaran}
                                        onChange={(e) => setTahunAnggaran(e.target.value)}
                                        className={SELECT_CLASS}
                                    >
                                        {years.map((y) => (
                                            <option key={y.id} value={y.tahun_anggaran}>
                                                {y.tahun_anggaran}
                                            </option>
                                        ))}
                                        {!years.some(
                                            (y) => String(y.tahun_anggaran) === String(tahunAnggaran),
                                        ) && <option value={tahunAnggaran}>{tahunAnggaran}</option>}
                                    </select>
                                </div>
                                <div>
                                    <InputLabel value="Nama Bank" required />
                                    <TextInput
                                        type="text"
                                        required
                                        placeholder="Contoh: Bank Daerah / BRI / BNI"
                                        value={namaBank}
                                        onChange={(e) => setNamaBank(e.target.value)}
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <InputLabel value="Kantor Cabang / Unit" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: Kantor Cabang / Unit"
                                        value={kantorCabang}
                                        onChange={(e) => setKantorCabang(e.target.value)}
                                    />
                                </div>
                            </div>

                            <div className="mt-3.5 grid grid-cols-1 gap-3.5 md:grid-cols-3">
                                <div className="md:col-span-2">
                                    <InputLabel value="Alamat Bank" />
                                    <textarea
                                        rows={2}
                                        className={TEXTAREA_CLASS}
                                        placeholder="Alamat lengkap kantor bank cabang/unit..."
                                        value={alamatBank}
                                        onChange={(e) => setAlamatBank(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Logo Bank (Opsional)" />
                                    <input
                                        ref={logoInputRef}
                                        type="file"
                                        accept="image/png,image/jpeg,image/jpg,image/webp"
                                        onChange={handlePickLogo}
                                        className="hidden"
                                        tabIndex={-1}
                                    />
                                    <div className="mt-1 flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => logoInputRef.current?.click()}
                                            className="flex flex-1 items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 bg-white px-3 py-2 text-[11.5px] font-bold text-slate-700 transition hover:border-brand-400 hover:text-brand-700 dark:border-white/15 dark:bg-white/5 dark:text-slate-200"
                                        >
                                            {currentLogoPreview ? (
                                                <img
                                                    src={currentLogoPreview}
                                                    alt="Logo Bank"
                                                    className="h-7 w-12 rounded object-contain"
                                                />
                                            ) : (
                                                <UploadCloud className="h-4 w-4 text-slate-400" />
                                            )}
                                            <span>
                                                {logoBankFile
                                                    ? 'Ganti Logo'
                                                    : currentLogoPreview
                                                      ? 'Ubah Logo'
                                                      : 'Upload Logo'}
                                            </span>
                                        </button>
                                        {currentLogoPreview && (
                                            <button
                                                type="button"
                                                onClick={handleClearLogo}
                                                className="inline-flex h-9 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-2.5 text-[11px] font-bold text-rose-600 transition hover:bg-rose-100 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-300"
                                                title="Hapus logo bank"
                                            >
                                                <ImageIcon className="mr-1 h-3.5 w-3.5" />
                                                Hapus
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Seksi 2: Identitas Nasabah & Periode */}
                        <div className="rounded-2xl border border-slate-200/80 bg-white p-4 dark:border-white/10 dark:bg-white/[0.015]">
                            <h3 className="mb-3 text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                2. Identitas Nasabah, Rekening &amp; Periode
                            </h3>
                            <div className="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                                <div>
                                    <InputLabel value="Nama Nasabah / Sekolah" required />
                                    <TextInput
                                        type="text"
                                        required
                                        placeholder="Contoh: SD Negeri 01 Contoh"
                                        value={namaNasabah}
                                        onChange={(e) => setNamaNasabah(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Nomor Rekening" required />
                                    <TextInput
                                        type="text"
                                        required
                                        placeholder="Contoh: 0000123456789"
                                        value={nomorRekening}
                                        onChange={(e) => setNomorRekening(e.target.value)}
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-2.5">
                                    <div>
                                        <InputLabel value="Mata Uang" />
                                        <TextInput
                                            type="text"
                                            placeholder="IDR"
                                            value={mataUang}
                                            onChange={(e) => setMataUang(e.target.value)}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="NPWP" />
                                        <TextInput
                                            type="text"
                                            placeholder="Opsional"
                                            value={npwp}
                                            onChange={(e) => setNpwp(e.target.value)}
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="mt-3.5 grid grid-cols-1 gap-3.5 md:grid-cols-4">
                                <div className="md:col-span-2">
                                    <InputLabel value="Alamat Nasabah / Sekolah" />
                                    <TextInput
                                        type="text"
                                        placeholder="Desa / Kecamatan / Kabupaten"
                                        value={alamatNasabah}
                                        onChange={(e) => setAlamatNasabah(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Periode Awal" />
                                    <DatePicker
                                        value={periodeAwal}
                                        onChange={(d) =>
                                            setPeriodeAwal(d ? format(d, 'yyyy-MM-dd') : '')
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Periode Akhir" />
                                    <DatePicker
                                        value={periodeAkhir}
                                        onChange={(d) =>
                                            setPeriodeAkhir(d ? format(d, 'yyyy-MM-dd') : '')
                                        }
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Seksi 3: Tabel Mutasi Rekening Koran */}
                        <div className="rounded-2xl border border-slate-200/80 bg-white p-4 dark:border-white/10 dark:bg-white/[0.015]">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Calculator className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                    <h3 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                        3. Mutasi Transaksi &amp; Saldo Berjalan
                                    </h3>
                                </div>
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <div className="flex items-center gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-1.5 dark:border-white/10 dark:bg-white/5">
                                        <span className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                                            Saldo Awal (Rp):
                                        </span>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={Number.isFinite(saldoAwal) ? saldoAwal : 0}
                                            onChange={(e) => setSaldoAwal(Number(e.target.value) || 0)}
                                            className="w-32 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-right font-mono text-[12px] font-bold text-slate-900 focus:border-lime-400 focus:outline-none dark:border-white/10 dark:bg-[#15131F] dark:text-white"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        onClick={handleAddRow}
                                        className="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                                    >
                                        <Plus className="h-3.5 w-3.5" />
                                        Tambah Baris Mutasi
                                    </button>
                                </div>
                            </div>

                            <div className="overflow-x-auto rounded-xl border border-slate-200/80 dark:border-white/10">
                                <table className="min-w-full divide-y divide-slate-200/80 text-[11.5px] dark:divide-white/10">
                                    <thead className="bg-slate-50 dark:bg-white/[0.04]">
                                        <tr className="text-left text-[10px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                            <th className="px-2.5 py-2">No</th>
                                            <th className="px-2.5 py-2 min-w-[90px]">No Arsip</th>
                                            <th className="px-2.5 py-2 min-w-[120px]">Tgl Trans</th>
                                            <th className="px-2.5 py-2 min-w-[70px]">Kode</th>
                                            <th className="px-2.5 py-2 min-w-[200px]">Uraian Transaksi</th>
                                            <th className="px-2.5 py-2 min-w-[115px] text-right">Mutasi Debet</th>
                                            <th className="px-2.5 py-2 min-w-[115px] text-right">Mutasi Kredit</th>
                                            <th className="px-2.5 py-2 min-w-[125px] text-right">Saldo (D/K)</th>
                                            <th className="px-2 py-2 text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-transparent">
                                        {computedSummary.rows.map((row, idx) => (
                                            <tr key={idx} className="align-top">
                                                <td className="px-2.5 py-2 font-mono text-[11px] font-bold text-slate-400">
                                                    {idx + 1}
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="text"
                                                        value={row.no_arsip}
                                                        onChange={(e) =>
                                                            handleUpdateRow(idx, 'no_arsip', e.target.value)
                                                        }
                                                        placeholder="OBD1..."
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11.5px] font-medium text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="text"
                                                        value={row.tanggal_transaksi}
                                                        onChange={(e) =>
                                                            handleUpdateRow(
                                                                idx,
                                                                'tanggal_transaksi',
                                                                e.target.value,
                                                            )
                                                        }
                                                        placeholder="20/01/2026"
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11.5px] font-medium text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="text"
                                                        value={row.kode}
                                                        onChange={(e) =>
                                                            handleUpdateRow(idx, 'kode', e.target.value)
                                                        }
                                                        placeholder="299"
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11.5px] font-medium text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="text"
                                                        value={row.keterangan}
                                                        onChange={(e) =>
                                                            handleUpdateRow(idx, 'keterangan', e.target.value)
                                                        }
                                                        placeholder="Contoh: PENCAIRAN DANA BOS REGULER / PB KE REK..."
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11.5px] font-medium text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={row.mutasi_debet}
                                                        onChange={(e) =>
                                                            handleUpdateRow(
                                                                idx,
                                                                'mutasi_debet',
                                                                Math.max(0, Number(e.target.value) || 0),
                                                            )
                                                        }
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-right font-mono text-[11.5px] font-semibold text-rose-600 dark:border-white/10 dark:bg-white/5 dark:text-rose-300"
                                                    />
                                                </td>
                                                <td className="px-2 py-1.5">
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        value={row.mutasi_kredit}
                                                        onChange={(e) =>
                                                            handleUpdateRow(
                                                                idx,
                                                                'mutasi_kredit',
                                                                Math.max(0, Number(e.target.value) || 0),
                                                            )
                                                        }
                                                        className="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-right font-mono text-[11.5px] font-semibold text-emerald-600 dark:border-white/10 dark:bg-white/5 dark:text-emerald-300"
                                                    />
                                                </td>
                                                <td className="px-2.5 py-2 text-right font-mono text-[11.5px] font-extrabold text-slate-900 dark:text-white whitespace-nowrap">
                                                    {formatCurrencyId(row.saldo)}{' '}
                                                    <span className="ml-1 inline-block rounded bg-slate-100 px-1 text-[10px] font-black text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                                        {row.dk}
                                                    </span>
                                                </td>
                                                <td className="px-2 py-1.5 text-center">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveRow(idx)}
                                                        className="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-500/10 dark:hover:text-rose-300"
                                                        title="Hapus baris mutasi"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {/* Ringkasan Saldo */}
                            <div className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <div className="rounded-xl border border-slate-200/70 bg-slate-50 px-3 py-2 dark:border-white/10 dark:bg-white/[0.03]">
                                    <div className="text-[10px] font-bold uppercase text-slate-400">
                                        SALDO AWAL
                                    </div>
                                    <div className="mt-0.5 font-mono text-[12px] font-extrabold text-slate-900 dark:text-white">
                                        {formatCurrencyId(saldoAwal)}
                                    </div>
                                </div>
                                <div className="rounded-xl border border-rose-200/70 bg-rose-50/50 px-3 py-2 dark:border-rose-500/20 dark:bg-rose-500/5">
                                    <div className="text-[10px] font-bold uppercase text-rose-500">
                                        MUTASI DB
                                    </div>
                                    <div className="mt-0.5 font-mono text-[12px] font-extrabold text-rose-700 dark:text-rose-300">
                                        {formatCurrencyId(computedSummary.totalDebet)}
                                    </div>
                                </div>
                                <div className="rounded-xl border border-emerald-200/70 bg-emerald-50/50 px-3 py-2 dark:border-emerald-500/20 dark:bg-emerald-500/5">
                                    <div className="text-[10px] font-bold uppercase text-emerald-600">
                                        MUTASI KR
                                    </div>
                                    <div className="mt-0.5 font-mono text-[12px] font-extrabold text-emerald-700 dark:text-emerald-300">
                                        {formatCurrencyId(computedSummary.totalKredit)}
                                    </div>
                                </div>
                                <div className="rounded-xl border border-brand-200/80 bg-brand-50/60 px-3 py-2 dark:border-brand-400/25 dark:bg-brand-500/10">
                                    <div className="text-[10px] font-bold uppercase text-brand-700 dark:text-brand-300">
                                        SALDO AKHIR ({computedSummary.saldoAkhirDk})
                                    </div>
                                    <div className="mt-0.5 font-mono text-[12px] font-extrabold text-brand-900 dark:text-white">
                                        {formatCurrencyId(computedSummary.saldoAkhir)}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Seksi 4: Penandatangan & Tanggal Cetak */}
                        <div className="rounded-2xl border border-slate-200/80 bg-slate-50/60 p-4 dark:border-white/10 dark:bg-white/[0.02]">
                            <div className="mb-3 flex items-center gap-2">
                                <UserCheck className="h-4 w-4 text-violet-600 dark:text-violet-400" />
                                <h3 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                    4. Lokasi, Tanggal Cetak &amp; Penandatangan
                                </h3>
                            </div>
                            <div className="grid grid-cols-1 gap-3.5 md:grid-cols-4">
                                <div>
                                    <InputLabel value="Kota Cetak" />
                                    <TextInput
                                        type="text"
                                        placeholder="Contoh: Nama Kota / Kecamatan"
                                        value={kotaCetak}
                                        onChange={(e) => setKotaCetak(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Tanggal Cetak" />
                                    <DatePicker
                                        value={tanggalCetak}
                                        onChange={(d) =>
                                            setTanggalCetak(d ? format(d, 'yyyy-MM-dd') : '')
                                        }
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Nama Penandatangan" />
                                    <TextInput
                                        type="text"
                                        placeholder="Nama Kepala Sekolah / Bendahara"
                                        value={namaPenandatangan}
                                        onChange={(e) => setNamaPenandatangan(e.target.value)}
                                    />
                                </div>
                                <div>
                                    <InputLabel value="Jabatan Penandatangan" />
                                    <TextInput
                                        type="text"
                                        placeholder="Bendahara Sekolah"
                                        value={jabatanPenandatangan}
                                        onChange={(e) => setJabatanPenandatangan(e.target.value)}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Seksi 5: Variabel Custom Template Word */}
                        {customFormVariables.length > 0 && (
                            <div className="rounded-2xl border border-brand-200/80 bg-brand-50/40 p-4 dark:border-brand-400/20 dark:bg-brand-500/5">
                                <h3 className="mb-2.5 text-[12.5px] font-extrabold text-brand-900 dark:text-brand-200">
                                    Variabel Tambahan Template Word Kustom
                                </h3>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {customFormVariables.map((v) => (
                                        <div key={v.key}>
                                            <InputLabel value={v.label || v.key} />
                                            <TextInput
                                                type="text"
                                                placeholder={`Isi nilai ${v.label || v.key}...`}
                                                value={customVariables[v.key] ?? ''}
                                                onChange={(e) =>
                                                    setCustomVariables((prev) => ({
                                                        ...prev,
                                                        [v.key]: e.target.value,
                                                    }))
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Footer */}
                    <div className="flex shrink-0 items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/5 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose} disabled={processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={processing}>
                            {processing
                                ? 'Menyimpan...'
                                : editData
                                  ? 'Perbarui Catatan'
                                  : 'Simpan Catatan'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
