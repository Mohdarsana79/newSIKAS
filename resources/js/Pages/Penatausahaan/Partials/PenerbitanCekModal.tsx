import DatePicker from '@/Components/DatePicker';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import IconTile from '@/Components/ui/IconTile';
import useVariantRoute from '@/Hooks/useVariantRoute';
import axios from 'axios';
import { format } from 'date-fns';
import { FileCheck2, Info, Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

export interface PenerbitanCekSummary {
    is_enabled: boolean;
    count: number;
}

interface PenerbitanCekCardForm {
    uid: string;
    tanggal: string;
    keterangan: string;
    mutasi_debit: string;
    mutasi_kredit: string;
}

interface PenerbitanCekModalProps {
    show: boolean;
    tahun: string;
    defaultBulan?: string;
    onClose: () => void;
    onSaved: (summary: PenerbitanCekSummary) => void;
}

const MONTH_INDEX_MAP: Record<string, string> = {
    januari: '01',
    februari: '02',
    maret: '03',
    april: '04',
    mei: '05',
    juni: '06',
    juli: '07',
    agustus: '08',
    september: '09',
    oktober: '10',
    november: '11',
    desember: '12',
};

function createUid(): string {
    return `${Date.now()}_${Math.random().toString(36).slice(2, 9)}`;
}

function getDefaultDate(tahun: string, defaultBulan?: string): string {
    const cleanYear = /^\d{4}$/.test(tahun) ? tahun : String(new Date().getFullYear());
    const monthCode = defaultBulan ? MONTH_INDEX_MAP[defaultBulan.toLowerCase()] : undefined;

    return `${cleanYear}-${monthCode || '01'}-01`;
}

function formatRupiahDisplay(rawDigits: string): string {
    if (!rawDigits) {
        return '';
    }

    const cleaned = rawDigits.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    if (!cleaned || cleaned === '0') {
        return '';
    }

    return cleaned.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function numberToInputDigits(val: unknown): string {
    const num = Number(val ?? 0);
    if (!Number.isFinite(num) || num <= 0) {
        return '';
    }

    return String(Math.round(num));
}

function parseDigitsToNumber(rawDigits: string): number {
    if (!rawDigits) {
        return 0;
    }

    const cleaned = rawDigits.replace(/\D/g, '');
    const parsed = Number(cleaned);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

function formatIdr(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
}

export default function PenerbitanCekModal({
    show,
    tahun,
    defaultBulan,
    onClose,
    onSaved,
}: PenerbitanCekModalProps) {
    const vroute = useVariantRoute();
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [isEnabled, setIsEnabled] = useState(false);
    const [cards, setCards] = useState<PenerbitanCekCardForm[]>([]);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const cardsEndRef = useRef<HTMLDivElement | null>(null);

    const tahunInt = useMemo(() => {
        const parsed = parseInt(tahun, 10);

        return Number.isFinite(parsed) ? parsed : new Date().getFullYear();
    }, [tahun]);

    const minDate = useMemo(() => new Date(tahunInt, 0, 1), [tahunInt]);
    const maxDate = useMemo(() => new Date(tahunInt, 11, 31), [tahunInt]);

    const createEmptyCard = (): PenerbitanCekCardForm => ({
        uid: createUid(),
        tanggal: getDefaultDate(tahun, defaultBulan),
        keterangan: '',
        mutasi_debit: '',
        mutasi_kredit: '',
    });

    useEffect(() => {
        if (!show || !tahun) {
            return;
        }

        let cancelled = false;
        const loadData = async () => {
            setLoading(true);
            setErrorMessage(null);
            setFieldErrors({});
            try {
                const response = await axios.get(vroute('api.rekapitulasi.penerbitan-cek.get', { tahun }));
                if (cancelled) {
                    return;
                }

                const payload = response.data?.data;
                const enabled = Boolean(payload?.is_penerbitan_cek);
                const serverItems = Array.isArray(payload?.items) ? payload.items : [];

                setIsEnabled(enabled);
                if (serverItems.length > 0) {
                    setCards(
                        serverItems.map((item: any) => ({
                            uid: createUid(),
                            tanggal: item.tanggal ? String(item.tanggal).slice(0, 10) : getDefaultDate(tahun, defaultBulan),
                            keterangan: String(item.keterangan ?? ''),
                            mutasi_debit: numberToInputDigits(item.mutasi_debit),
                            mutasi_kredit: numberToInputDigits(item.mutasi_kredit),
                        })),
                    );
                } else if (enabled) {
                    setCards([createEmptyCard()]);
                } else {
                    setCards([]);
                }
            } catch (err: any) {
                if (!cancelled) {
                    setErrorMessage(
                        err?.response?.data?.message || 'Gagal memuat data Penerbitan Cek.',
                    );
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        };

        loadData();

        return () => {
            cancelled = true;
        };
    }, [show, tahun]);

    const handleToggleEnabled = (checked: boolean) => {
        setIsEnabled(checked);
        setErrorMessage(null);
        setFieldErrors({});
        if (checked && cards.length === 0) {
            setCards([createEmptyCard()]);
        }
    };

    const handleAddCard = () => {
        setCards((prev) => [...prev, createEmptyCard()]);
        setTimeout(() => {
            cardsEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 60);
    };

    const handleRemoveCard = (uid: string) => {
        setCards((prev) => (prev.length <= 1 ? prev : prev.filter((c) => c.uid !== uid)));
        setFieldErrors({});
    };

    const updateCardField = (uid: string, field: keyof Omit<PenerbitanCekCardForm, 'uid'>, value: string) => {
        setCards((prev) =>
            prev.map((card) => (card.uid === uid ? { ...card, [field]: value } : card)),
        );
    };

    const totals = useMemo(() => {
        const debit = cards.reduce((sum, card) => sum + parseDigitsToNumber(card.mutasi_debit), 0);
        const kredit = cards.reduce((sum, card) => sum + parseDigitsToNumber(card.mutasi_kredit), 0);

        return {
            debit,
            kredit,
            net: kredit - debit,
        };
    }, [cards]);

    const handleSave = async () => {
        setErrorMessage(null);
        setFieldErrors({});

        if (isEnabled) {
            const nextErrors: Record<string, string> = {};
            if (cards.length === 0) {
                setErrorMessage('Minimal harus ada 1 card Penerbitan Cek.');
                return;
            }

            cards.forEach((card, index) => {
                if (!card.tanggal) {
                    nextErrors[`${index}.tanggal`] = 'Tanggal wajib diisi.';
                } else if (!card.tanggal.startsWith(`${tahunInt}-`)) {
                    nextErrors[`${index}.tanggal`] = `Tanggal harus berada pada tahun anggaran ${tahunInt}.`;
                }

                if (!card.keterangan.trim()) {
                    nextErrors[`${index}.keterangan`] = 'Keterangan wajib diisi.';
                }

                const debitNum = parseDigitsToNumber(card.mutasi_debit);
                const kreditNum = parseDigitsToNumber(card.mutasi_kredit);
                if (debitNum <= 0 && kreditNum <= 0) {
                    nextErrors[`${index}.nominal`] = 'Isi minimal Mutasi Debit atau Mutasi Kredit (> 0).';
                }
            });

            if (Object.keys(nextErrors).length > 0) {
                setFieldErrors(nextErrors);
                setErrorMessage('Mohon lengkapi isian card Penerbitan Cek yang ditandai merah.');
                return;
            }
        }

        setSaving(true);
        try {
            const payload = isEnabled
                ? {
                      is_penerbitan_cek: true,
                      items: cards.map((card) => ({
                          tanggal: card.tanggal,
                          keterangan: card.keterangan.trim(),
                          mutasi_debit: parseDigitsToNumber(card.mutasi_debit),
                          mutasi_kredit: parseDigitsToNumber(card.mutasi_kredit),
                      })),
                  }
                : {
                      is_penerbitan_cek: false,
                  };

            const response = await axios.post(
                vroute('api.rekapitulasi.penerbitan-cek.save', { tahun }),
                payload,
            );

            if (response.data?.success) {
                const savedData = response.data.data;
                onSaved({
                    is_enabled: Boolean(savedData?.is_penerbitan_cek),
                    count: Number(savedData?.count ?? 0),
                });
                onClose();
            } else {
                setErrorMessage(response.data?.message || 'Gagal menyimpan data Penerbitan Cek.');
            }
        } catch (err: any) {
            const serverErrors = err?.response?.data?.errors;
            if (serverErrors && typeof serverErrors === 'object') {
                const mapped: Record<string, string> = {};
                Object.entries(serverErrors).forEach(([key, msgs]) => {
                    const firstMsg = Array.isArray(msgs) ? String(msgs[0]) : String(msgs);
                    const match = /^items\.(\d+)\.(.+)$/.exec(key);
                    if (match) {
                        const [, idx, field] = match;
                        if (field === 'mutasi_debit' || field === 'mutasi_kredit') {
                            mapped[`${idx}.nominal`] = firstMsg;
                        } else {
                            mapped[`${idx}.${field}`] = firstMsg;
                        }
                    }
                });
                setFieldErrors(mapped);
            }
            setErrorMessage(
                err?.response?.data?.message || err?.message || 'Terjadi kesalahan saat menyimpan data Penerbitan Cek.',
            );
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onClose={() => !saving && onClose()} maxWidth="2xl">
            <div className="relative flex max-h-[88vh] flex-col overflow-hidden bg-white dark:bg-[#15131F]">
                <div className="pointer-events-none absolute -right-12 -top-16 h-40 w-40 rounded-full bg-emerald-500/10 blur-3xl" />

                {/* Header */}
                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/5">
                    <div className="flex items-center gap-3">
                        <IconTile tone="mint" size="lg">
                            <FileCheck2 className="h-5 w-5" />
                        </IconTile>
                        <div className="min-w-0">
                            <h2 className="text-[14.5px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Penerbitan Cek Tabungan
                            </h2>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500">
                                Tercatat otomatis di Buku Kas Pembantu Bank &amp; Buku Kas Umum — T.A. {tahun}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => !saving && onClose()}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-white"
                        aria-label="Tutup"
                    >
                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {/* Body */}
                <div className="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                    {errorMessage && (
                        <div className="rounded-xl border border-rose-200 bg-pastel-rose/70 px-3.5 py-2.5 text-[11.5px] font-semibold text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300">
                            {errorMessage}
                        </div>
                    )}

                    {/* Main Toggle Checkbox */}
                    <label
                        className={`flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all ${
                            isEnabled
                                ? 'border-emerald-400/80 bg-pastel-mint/45 dark:border-emerald-400/35 dark:bg-emerald-500/10'
                                : 'border-slate-200/80 bg-slate-50/60 hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.02] dark:hover:border-white/20'
                        }`}
                    >
                        <input
                            type="checkbox"
                            checked={isEnabled}
                            onChange={(e) => handleToggleEnabled(e.target.checked)}
                            disabled={loading || saving}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-emerald-600 shadow-sm focus:ring-emerald-200 dark:border-white/20 dark:bg-white/5"
                        />
                        <div className="min-w-0 flex-1">
                            <span className="block text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                Centang jika daerah anda mewajibkan pencatatan penerbitan cek tabungan
                            </span>
                            <span className="mt-1 block text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Sesuai Rekening Koran Bank: Mutasi Debet dicatat pada kolom <strong>Pengeluaran</strong> dan Mutasi Kredit pada kolom <strong>Penerimaan</strong> di Buku Bank &amp; Buku Kas Umum sesuai bulan tanggal cek.
                            </span>
                        </div>
                    </label>

                    {loading ? (
                        <div className="flex items-center justify-center rounded-2xl border border-dashed border-slate-200 py-10 dark:border-white/10">
                            <div className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-500 border-t-transparent" />
                            <span className="ml-2.5 text-[11.5px] font-semibold text-slate-500 dark:text-slate-400">
                                Memuat data penerbitan cek...
                            </span>
                        </div>
                    ) : !isEnabled ? (
                        <div className="flex items-start gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-4 text-[11.5px] text-slate-600 dark:border-white/10 dark:bg-white/[0.02] dark:text-slate-300">
                            <Info className="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                            <div className="leading-relaxed">
                                {cards.length > 0 ? (
                                    <>
                                        Pencatatan penerbitan cek saat ini dinonaktifkan. Terdapat <strong>{cards.length}</strong> data tersimpan yang tetap aman dan disembunyikan dari BKP Bank, BKP Umum, ekspor, serta perhitungan saldo. Centang kembali kotak di atas untuk mengaktifkan lagi.
                                    </>
                                ) : (
                                    <>
                                        Pencatatan penerbitan cek tidak aktif untuk tahun anggaran {tahun}. Centang kotak di atas apabila daerah Anda mewajibkan pencatatan penerbitan cek tabungan.
                                    </>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-3.5">
                            {cards.map((card, index) => {
                                const errTanggal = fieldErrors[`${index}.tanggal`];
                                const errKeterangan = fieldErrors[`${index}.keterangan`];
                                const errNominal = fieldErrors[`${index}.nominal`];

                                return (
                                    <div
                                        key={card.uid}
                                        className="rounded-2xl border border-slate-200/90 bg-slate-50/60 p-4 transition hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.03]"
                                    >
                                        <div className="mb-3 flex items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                            <div className="flex items-center gap-2">
                                                <span className="inline-flex h-6 min-w-[24px] items-center justify-center rounded-lg bg-slate-900 px-2 text-[10.5px] font-extrabold text-white dark:bg-white dark:text-slate-900">
                                                    #{index + 1}
                                                </span>
                                                <span className="text-[12px] font-extrabold tracking-tight text-slate-800 dark:text-white">
                                                    Card Penerbitan Cek {index + 1}
                                                </span>
                                            </div>
                                            {cards.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={() => handleRemoveCard(card.uid)}
                                                    disabled={saving}
                                                    className="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-white px-2.5 py-1 text-[10.5px] font-bold text-rose-600 transition hover:bg-rose-50 dark:border-rose-400/20 dark:bg-white/5 dark:text-rose-300 dark:hover:bg-rose-500/10"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                    Hapus
                                                </button>
                                            )}
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            {/* Tanggal */}
                                            <div>
                                                <label className="mb-1 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                    Tanggal <span className="text-rose-500">*</span>
                                                </label>
                                                <DatePicker
                                                    value={card.tanggal}
                                                    onChange={(date) => {
                                                        updateCardField(
                                                            card.uid,
                                                            'tanggal',
                                                            date ? format(date, 'yyyy-MM-dd') : '',
                                                        );
                                                    }}
                                                    minDate={minDate}
                                                    maxDate={maxDate}
                                                    startMonth={minDate}
                                                    endMonth={maxDate}
                                                    displayFormat="dd MMMM yyyy"
                                                    placeholder="Pilih tanggal cek"
                                                    className={errTanggal ? 'border-rose-400 focus:ring-rose-200' : ''}
                                                />
                                                {errTanggal && (
                                                    <p className="mt-1 text-[10.5px] font-semibold text-rose-600 dark:text-rose-400">
                                                        {errTanggal}
                                                    </p>
                                                )}
                                            </div>

                                            {/* Keterangan */}
                                            <div>
                                                <label className="mb-1 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                    Keterangan <span className="text-rose-500">*</span>
                                                </label>
                                                <input
                                                    type="text"
                                                    value={card.keterangan}
                                                    onChange={(e) => updateCardField(card.uid, 'keterangan', e.target.value)}
                                                    placeholder="Mis. Penerbitan Cek Tabungan"
                                                    maxLength={255}
                                                    className={`w-full rounded-xl border bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-lime-400 focus:ring-4 focus:ring-lime-200/60 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 ${
                                                        errKeterangan
                                                            ? 'border-rose-400 focus:border-rose-400 focus:ring-rose-200/60'
                                                            : 'border-slate-200/90 dark:border-white/10'
                                                    }`}
                                                />
                                                {errKeterangan && (
                                                    <p className="mt-1 text-[10.5px] font-semibold text-rose-600 dark:text-rose-400">
                                                        {errKeterangan}
                                                    </p>
                                                )}
                                            </div>

                                            {/* Mutasi Debet (Pengeluaran) */}
                                            <div>
                                                <label className="mb-1 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                    Mutasi Debet <span className="font-semibold normal-case text-rose-600 dark:text-rose-400">(Masuk Pengeluaran)</span>
                                                </label>
                                                <div className="relative">
                                                    <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[11.5px] font-extrabold text-slate-400">
                                                        Rp
                                                    </span>
                                                    <input
                                                        type="text"
                                                        inputMode="numeric"
                                                        value={formatRupiahDisplay(card.mutasi_debit)}
                                                        onChange={(e) =>
                                                            updateCardField(
                                                                card.uid,
                                                                'mutasi_debit',
                                                                e.target.value.replace(/\D/g, ''),
                                                            )
                                                        }
                                                        placeholder="0"
                                                        className={`w-full rounded-xl border bg-white py-2.5 pl-10 pr-3.5 text-right text-[12px] font-bold text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-lime-400 focus:ring-4 focus:ring-lime-200/60 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 ${
                                                            errNominal
                                                                ? 'border-rose-400'
                                                                : 'border-slate-200/90 dark:border-white/10'
                                                        }`}
                                                    />
                                                </div>
                                            </div>

                                            {/* Mutasi Kredit (Penerimaan) */}
                                            <div>
                                                <label className="mb-1 block text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                    Mutasi Kredit <span className="font-semibold normal-case text-emerald-600 dark:text-emerald-400">(Masuk Penerimaan)</span>
                                                </label>
                                                <div className="relative">
                                                    <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[11.5px] font-extrabold text-slate-400">
                                                        Rp
                                                    </span>
                                                    <input
                                                        type="text"
                                                        inputMode="numeric"
                                                        value={formatRupiahDisplay(card.mutasi_kredit)}
                                                        onChange={(e) =>
                                                            updateCardField(
                                                                card.uid,
                                                                'mutasi_kredit',
                                                                e.target.value.replace(/\D/g, ''),
                                                            )
                                                        }
                                                        placeholder="0"
                                                        className={`w-full rounded-xl border bg-white py-2.5 pl-10 pr-3.5 text-right text-[12px] font-bold text-slate-800 shadow-sm placeholder:text-slate-400 focus:border-lime-400 focus:ring-4 focus:ring-lime-200/60 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 ${
                                                            errNominal
                                                                ? 'border-rose-400'
                                                                : 'border-slate-200/90 dark:border-white/10'
                                                        }`}
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        {errNominal && (
                                            <p className="mt-2 text-[10.5px] font-semibold text-rose-600 dark:text-rose-400">
                                                {errNominal}
                                            </p>
                                        )}
                                    </div>
                                );
                            })}

                            {/* Add Card Button */}
                            <button
                                type="button"
                                onClick={handleAddCard}
                                disabled={saving}
                                className="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-emerald-300/90 bg-pastel-mint/30 px-4 py-3 text-[12px] font-extrabold text-emerald-700 transition hover:border-emerald-400 hover:bg-pastel-mint/60 dark:border-emerald-400/30 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Form Penerbitan Cek
                            </button>

                            {/* Summary Bar */}
                            <div className="grid grid-cols-1 gap-2 rounded-2xl border border-slate-200/80 bg-slate-900 p-3.5 text-white dark:border-white/10 dark:bg-white/[0.06] sm:grid-cols-3">
                                <div>
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400">
                                        Total Mutasi Debet (Pengeluaran)
                                    </span>
                                    <span className="mt-0.5 block text-[13px] font-extrabold text-rose-300">
                                        {formatIdr(totals.debit)}
                                    </span>
                                </div>
                                <div>
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400">
                                        Total Mutasi Kredit (Penerimaan)
                                    </span>
                                    <span className="mt-0.5 block text-[13px] font-extrabold text-lime-300">
                                        {formatIdr(totals.kredit)}
                                    </span>
                                </div>
                                <div>
                                    <span className="block text-[9.5px] font-bold uppercase tracking-wider text-slate-400">
                                        Selisih Bersih Saldo Bank
                                    </span>
                                    <span className="mt-0.5 block text-[13px] font-extrabold text-white">
                                        {totals.net > 0 ? `+${formatIdr(totals.net)}` : formatIdr(totals.net)}
                                    </span>
                                </div>
                            </div>

                            <div ref={cardsEndRef} />
                        </div>
                    )}
                </div>

                {/* Footer */}
                <div className="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 px-6 py-4 dark:border-white/5">
                    <SecondaryButton type="button" onClick={onClose} disabled={saving}>
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="button" onClick={handleSave} disabled={saving || loading}>
                        {saving ? 'Menyimpan...' : 'Simpan Penerbitan Cek'}
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    );
}
