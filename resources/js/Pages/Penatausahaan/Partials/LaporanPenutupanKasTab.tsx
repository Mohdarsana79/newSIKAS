import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, FileText, Printer, Save } from 'lucide-react';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import PrintSettingsModal, { PrintSettings } from '@/Components/PrintSettingsModal';
import DocKopSuratHeader from '@/Components/DocKopSuratHeader';
import { resolveCanManageSpjTemplates } from '@/Components/SpjCustomTemplate/types';
import useVariantRoute from '@/Hooks/useVariantRoute';
import { PageProps } from '@/types';

export interface LpkbReportData {
    variant: string;
    tahun: number;
    bulan: string;
    bulan_upper: string;
    bulan_angka: number;
    bulan_romawi: string;
    tahap_teks: string;
    tahap_romawi: string;
    nomor_surat: string;
    nomor_surat_is_custom: boolean;
    nomor_surat_default: string;
    nama_dana_bendahara: string;
    tanggal_awal_bulan: string;
    tanggal_akhir_bulan: string;
    tanggal_penutupan: string;
    teks_pembuka: string;
    saldo_awal: number;
    jumlah_penerimaan: number;
    jumlah_pengeluaran: number;
    saldo_akhir: number;
    saldo_kas_tunai: number;
    saldo_bank: number;
    pajak_belum_disetor: number;
    saldo_total: number;
    nama_sekolah: string;
    kabupaten_kota: string;
    kecamatan: string;
    nama_kepala_sekolah: string;
    nip_kepala_sekolah: string;
    jenis_nip_kepala_sekolah: string;
    nama_bendahara: string;
    nip_bendahara: string;
    jenis_nip_bendahara: string;
}

export interface LaporanPenutupanKasTabProps {
    tahun: string;
    bulan: string;
    onChangeBulan: (bulanLower: string) => void;
    data: LpkbReportData | null;
    isLoading: boolean;
    showPrintModal: boolean;
    onOpenPrintModal: () => void;
    onClosePrintModal: () => void;
    onPrint: (settings: PrintSettings) => void;
    onNomorSaved: (nextNomor: string, isCustom: boolean) => void;
    auditButton?: React.ReactNode;
}

function toTitleMonth(value: string): string {
    if (!value) return 'Januari';
    return value.charAt(0).toUpperCase() + value.slice(1).toLowerCase();
}

function fmtAmount(val: number | undefined | null, dashOnZero = false): string {
    const rounded = Math.round(Number(val) || 0);
    if (dashOnZero && rounded === 0) {
        return '-';
    }
    return rounded.toLocaleString('id-ID');
}

export default function LaporanPenutupanKasTab({
    tahun,
    bulan,
    onChangeBulan,
    data,
    isLoading,
    showPrintModal,
    onOpenPrintModal,
    onClosePrintModal,
    onPrint,
    onNomorSaved,
    auditButton,
}: LaporanPenutupanKasTabProps) {
    const vroute = useVariantRoute();
    const { props } = usePage<PageProps>();
    const isReadOnly = !resolveCanManageSpjTemplates(props, 'lpkb');

    const [nomorInput, setNomorInput] = useState('');
    const [savingNomor, setSavingNomor] = useState(false);
    const [nomorFeedback, setNomorFeedback] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

    useEffect(() => {
        setNomorInput(data?.nomor_surat ?? '');
        setNomorFeedback(null);
    }, [data?.nomor_surat, bulan, tahun]);

    const handleSaveNomor = async (e: React.FormEvent) => {
        e.preventDefault();
        if (isReadOnly || savingNomor) return;

        setSavingNomor(true);
        setNomorFeedback(null);
        try {
            const response = await axios.post(vroute('api.lpkb.save-nomor'), {
                tahun: Number(tahun),
                bulan: toTitleMonth(bulan),
                nomor_surat: nomorInput.trim(),
            });
            if (response.data?.success) {
                const savedNomor = String(response.data.nomor_surat ?? '');
                const isCustom = Boolean(response.data.is_custom);
                setNomorInput(savedNomor);
                onNomorSaved(savedNomor, isCustom);
                setNomorFeedback({
                    type: 'success',
                    text: isCustom
                        ? 'Nomor surat berhasil disimpan.'
                        : 'Nomor surat dikembalikan ke format default.',
                });
            }
        } catch (err: any) {
            const msg =
                err?.response?.data?.errors?.nomor_surat?.[0] ||
                err?.response?.data?.message ||
                'Gagal menyimpan nomor surat.';
            setNomorFeedback({ type: 'error', text: msg });
        } finally {
            setSavingNomor(false);
        }
    };

    const nipKs = (data?.nip_kepala_sekolah ?? '').trim();
    const nipBendahara = (data?.nip_bendahara ?? '').trim();
    const showNipKs = nipKs !== '' && nipKs !== '-';
    const showNipBendahara = nipBendahara !== '' && nipBendahara !== '-';
    const kotaTtd =
        data?.kabupaten_kota && data.kabupaten_kota !== '-'
            ? data.kabupaten_kota
            : data?.kecamatan && data.kecamatan !== '-'
              ? data.kecamatan
              : '';

    return (
        <div className="mt-6 flex flex-col gap-5 animate-rise">
            {/* Header Controls: Pilih Bulan, Nomor Surat, & Cetak */}
            <div className="flex flex-col gap-4 rounded-[22px] border border-slate-100 bg-slate-50/70 p-4 dark:border-white/5 dark:bg-white/[0.03] lg:flex-row lg:items-end lg:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
                    <ModernMonthSelector
                        label="Pilih Bulan"
                        sheetTitle="Pilih Bulan Laporan Penutupan Kas"
                        value={toTitleMonth(bulan)}
                        onChange={(m) => onChangeBulan(m.toLowerCase())}
                        loading={isLoading}
                    />

                    <form onSubmit={handleSaveNomor} className="flex flex-wrap items-end gap-2">
                        <div>
                            <label
                                htmlFor="lpkb_nomor_surat"
                                className="mb-1 block text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500"
                            >
                                Nomor Surat Laporan
                            </label>
                            <input
                                id="lpkb_nomor_surat"
                                type="text"
                                maxLength={120}
                                value={nomorInput}
                                disabled={isReadOnly || savingNomor || isLoading}
                                onChange={(e) => {
                                    setNomorInput(e.target.value);
                                    setNomorFeedback(null);
                                }}
                                placeholder={data?.nomor_surat_default || '421.2/001/LPKB/I/2026'}
                                className="h-[42px] w-full min-w-[230px] rounded-2xl border border-slate-200/90 bg-white px-3.5 text-[12px] font-bold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 disabled:cursor-not-allowed disabled:opacity-60 sm:w-[270px] dark:border-white/10 dark:bg-white/5 dark:text-white"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={isReadOnly || savingNomor || isLoading}
                            className="inline-flex h-[42px] items-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3.5 text-[11px] font-extrabold text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                        >
                            <Save className="h-3.5 w-3.5" />
                            <span>{savingNomor ? 'Menyimpan...' : 'Simpan Nomor'}</span>
                        </button>
                    </form>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {auditButton}
                    <button
                        type="button"
                        onClick={onOpenPrintModal}
                        className="inline-flex items-center gap-1.5 rounded-2xl bg-lime-400 px-3.5 py-2.5 text-[11px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300"
                    >
                        <Printer className="h-3.5 w-3.5" />
                        <span>CETAK LAPORAN PENUTUPAN KAS</span>
                    </button>
                </div>
            </div>

            {nomorFeedback && (
                <div
                    className={`flex items-center gap-2 rounded-2xl border px-3.5 py-2.5 text-[11.5px] font-bold ${
                        nomorFeedback.type === 'success'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-500/10 dark:text-emerald-300'
                            : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300'
                    }`}
                >
                    <CheckCircle2 className="h-4 w-4 shrink-0" />
                    <span>{nomorFeedback.text}</span>
                </div>
            )}

            <PrintSettingsModal
                show={showPrintModal}
                onClose={onClosePrintModal}
                onPrint={onPrint}
                title="Cetak Laporan Penutupan Kas Bulanan"
                includePeriodFilters={true}
                initialPeriod={bulan}
            />

            {/* Pratinjau Kertas Resmi Laporan Penutupan Kas Bulanan */}
            <div className="sikas-card p-6 sm:p-8">
                {isLoading ? (
                    <div className="flex flex-col items-center justify-center gap-2 py-12 text-slate-400">
                        <FileText className="h-7 w-7 animate-pulse" />
                        <span className="text-xs font-bold">Memuat Laporan Penutupan Kas Bulanan...</span>
                    </div>
                ) : !data ? (
                    <div className="py-12 text-center text-xs font-semibold text-slate-400">
                        Data penganggaran belum tersedia untuk periode ini.
                    </div>
                ) : (
                    <div className="mx-auto max-w-[780px] rounded-2xl border border-slate-200/80 bg-white p-6 text-[13px] leading-relaxed text-black shadow-sm sm:p-10 dark:border-white/15">
                        <DocKopSuratHeader docKey="bku_lpkb" className="mb-5" />

                        {/* Judul */}
                        <div className="mb-5 text-center font-bold">
                            <p className="text-[15px] uppercase tracking-wide">LAPORAN PENUTUPAN KAS BULANAN</p>
                            <p className="mt-0.5 text-[13.5px] uppercase">
                                BULAN : {data.bulan_upper} {data.tahun}
                            </p>
                            <p className="mt-0.5 text-[13.5px]">
                                NOMOR : {nomorInput.trim() || data.nomor_surat}
                            </p>
                        </div>

                        {/* Paragraf Pembuka */}
                        <p className="mb-6 text-justify leading-[1.6]">{data.teks_pembuka}</p>

                        {/* Kotak Bingkai Tebal Bagian A & B */}
                        <div className="mb-8 overflow-x-auto border-2 border-black px-4 py-3.5 sm:px-6 sm:py-4">
                            <table className="w-full border-collapse text-[13px]">
                                <tbody>
                                    <tr className="font-bold">
                                        <td className="w-7 py-1 align-top">A</td>
                                        <td colSpan={4} className="py-1 pb-2">
                                            Kas di Bendahara {data.nama_dana_bendahara}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="w-11 py-1 pl-2 align-top">A.1</td>
                                        <td className="py-1">Saldo awal bulan tanggal {data.tanggal_awal_bulan}</td>
                                        <td className="w-9 py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="w-32 py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.saldo_awal, false)}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="py-1 pl-2 align-top">A.2</td>
                                        <td className="py-1">Jumlah Penerimaan</td>
                                        <td className="py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.jumlah_penerimaan, false)}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="py-1 pl-2 align-top">A.3</td>
                                        <td className="py-1">Jumlah Pengeluaran</td>
                                        <td className="py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.jumlah_pengeluaran, false)}
                                        </td>
                                    </tr>
                                    <tr className="font-bold">
                                        <td className="py-1.5" />
                                        <td className="py-1.5 pl-2 align-top">A.4</td>
                                        <td className="py-1.5">Saldo Akhir bulan tanggal {data.tanggal_akhir_bulan}</td>
                                        <td className="border-t-2 border-black py-1.5 pl-3 text-left whitespace-nowrap">
                                            Rp
                                        </td>
                                        <td className="border-t-2 border-black py-1.5 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.saldo_akhir, false)}
                                        </td>
                                    </tr>

                                    <tr className="font-bold">
                                        <td className="pt-5 pb-2 align-top">B</td>
                                        <td colSpan={4} className="pt-5 pb-2">
                                            Rekapitulasi Posisi Kas di Bendahara {data.nama_dana_bendahara}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="py-1 pl-2 align-top">B.1</td>
                                        <td className="py-1">Saldo di Kas Tunai</td>
                                        <td className="py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.saldo_kas_tunai, true)}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="py-1 pl-2 align-top">B.2</td>
                                        <td className="py-1">Saldo di Bank</td>
                                        <td className="py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.saldo_bank, true)}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className="py-1" />
                                        <td className="py-1 pl-2 align-top">B.3</td>
                                        <td className="py-1">Pajak yang belum di setorkan</td>
                                        <td className="py-1 pl-3 text-left whitespace-nowrap">Rp</td>
                                        <td className="py-1 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.pajak_belum_disetor, true)}
                                        </td>
                                    </tr>
                                    <tr className="font-bold">
                                        <td className="py-1.5" />
                                        <td className="py-1.5 pl-2 align-top">B.4</td>
                                        <td className="py-1.5">Saldo Total</td>
                                        <td className="border-t-2 border-black py-1.5 pl-3 text-left whitespace-nowrap">
                                            Rp
                                        </td>
                                        <td className="border-t-2 border-black py-1.5 text-right font-mono whitespace-nowrap">
                                            {fmtAmount(data.saldo_total, false)}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {/* Tanda Tangan 2 Kolom */}
                        <div className="grid grid-cols-1 gap-8 pt-2 sm:grid-cols-2">
                            <div className="space-y-1">
                                <p className="invisible hidden sm:block">&nbsp;</p>
                                <p>Mengetahui</p>
                                <p>Kepala {data.nama_sekolah}</p>
                                <div className="h-16" />
                                <p className="font-bold underline">{data.nama_kepala_sekolah}</p>
                                {showNipKs && (
                                    <p className="text-[12px]">
                                        {data.jenis_nip_kepala_sekolah}. {nipKs}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-1 sm:pl-10">
                                <p>
                                    {kotaTtd ? `${kotaTtd}, ` : ''}
                                    {data.tanggal_penutupan}
                                </p>
                                <p className="invisible hidden sm:block">&nbsp;</p>
                                <p>Bendahara {data.nama_dana_bendahara}</p>
                                <div className="h-16" />
                                <p className="font-bold underline">{data.nama_bendahara}</p>
                                {showNipBendahara && (
                                    <p className="text-[12px]">
                                        {data.jenis_nip_bendahara}. {nipBendahara}
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
