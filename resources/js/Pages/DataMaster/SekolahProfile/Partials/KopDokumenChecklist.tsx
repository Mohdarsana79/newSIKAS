import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';
import { Check, CheckCircle2, FileSpreadsheet, FileText, Layers, Save, SlidersHorizontal } from 'lucide-react';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Surface from '@/Components/ui/Surface';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import { cn } from '@/lib/utils';
import useVariantRoute from '@/Hooks/useVariantRoute';

export interface KopDocOptionItem {
    key: string;
    label: string;
    desc: string;
}

export const KOP_RKAS_AWAL_DOCS: KopDocOptionItem[] = [
    { key: 'rkas_alur_kas', label: 'Alur Kas', desc: 'Laporan alur kas dan rencana penerimaan' },
    { key: 'rkas_lembar_kerja_221', label: 'Lembar Kerja 2.2.1', desc: 'Indikator & tolok ukur kinerja belanja langsung' },
    { key: 'rkas_rincian', label: 'Rincian Belanja', desc: 'Rincian belanja per sub program dan kode rekening' },
    { key: 'rkas_rincian_pencairan', label: 'Rincian Pencairan', desc: 'Rincian rencana pencairan per tahapan & bulan' },
    { key: 'rkas_rka_bulanan', label: 'RKA Bulanan', desc: 'Matriks rencana alokasi belanja bulanan' },
    { key: 'rkas_rka_rekap', label: 'RKA Rekapitulasi', desc: 'Rekapitulasi anggaran per program & sumber dana' },
    { key: 'rkas_rka_tahapan', label: 'RKA Tahapan', desc: 'Alokasi belanja per tahapan pencairan (Tahap 1 & 2)' },
    { key: 'rkas_rka_tahapan_v1', label: 'RKA Tahapan V1', desc: 'Format alternatif RKA Tahapan detail rekening' },
];

export const KOP_RKAS_PERUBAHAN_DOCS: KopDocOptionItem[] = [
    { key: 'rkas_perubahan_alur_kas', label: 'Alur Kas Perubahan', desc: 'Laporan arus kas pada periode perubahan' },
    { key: 'rkas_perubahan_lembar_kerja_221', label: 'Lembar Kerja 2.2.1 Perubahan', desc: 'Kertas kerja evaluasi tolok ukur belanja perubahan' },
    { key: 'rkas_perubahan_rincian', label: 'Rincian Belanja Perubahan', desc: 'Perbandingan rincian sebelum dan sesudah perubahan' },
    { key: 'rkas_perubahan_rka_bulanan', label: 'RKA Bulanan Perubahan', desc: 'Matriks alokasi anggaran bulanan periode perubahan' },
    { key: 'rkas_perubahan_rka_rekap', label: 'RKA Rekapitulasi Perubahan', desc: 'Rekapitulasi anggaran pergeseran dan perubahan' },
    { key: 'rkas_perubahan_rka_tahapan', label: 'RKA Tahapan Perubahan', desc: 'Alokasi tahapan belanja pada RKAS Perubahan' },
    { key: 'rkas_perubahan_rka_tahapan_v1', label: 'RKA Tahapan V1 Perubahan', desc: 'Format rincian tahapan V1 periode perubahan' },
    { key: 'rkas_perubahan_rka_tahapan_v2', label: 'RKA Tahapan V2 Perubahan', desc: 'Format komparasi tahapan V2 periode perubahan' },
];

export const KOP_BKU_DOCS: KopDocOptionItem[] = [
    { key: 'bku_bkp_bank', label: 'Buku Pembantu Bank', desc: 'Buku transaksi penerimaan & penarikan bank' },
    { key: 'bku_bkp_pembantu', label: 'Buku Pembantu Kas (Tunai)', desc: 'Buku transaksi arus kas tunai bendahara' },
    { key: 'bku_bkp_umum', label: 'Buku Kas Umum (BKU)', desc: 'Buku induk transaksi penatausahaan kas sekolah' },
    { key: 'bku_bkp_pajak', label: 'Buku Pembantu Pajak', desc: 'Buku pungutan & penyetoran PPh 21, 23, PPN' },
    { key: 'bku_rob', label: 'Rincian Objek Belanja (ROB)', desc: 'Realisasi belanja per rincian objek belanja (ROB)' },
    { key: 'bku_reg', label: 'Registrasi Penutupan Kas', desc: 'Buku register penutupan kas bulanan' },
    { key: 'bku_ba', label: 'Berita Acara Pemeriksaan Kas', desc: 'Berita acara penutupan dan pemeriksaan kas' },
    { key: 'bku_lpkb', label: 'Laporan Penutupan Kas Bulanan', desc: 'Laporan penutupan kas bulanan (LPKB) per bulan & tahap' },
    { key: 'bku_realisasi', label: 'Laporan Realisasi Penggunaan Dana', desc: 'Laporan pertanggungjawaban realisasi belanja BOSP' },
    { key: 'bku_rek_realisasi', label: 'Rekap Realisasi per Rekening', desc: 'Rekapitulasi total realisasi belanja per kelompok rekening' },
    { key: 'bku_bhp', label: 'Buku Barang Habis Pakai (BHP)', desc: 'Buku penerimaan & pengeluaran barang persediaan' },
    { key: 'bku_bhm', label: 'Buku Barang Harta Modal (BHM)', desc: 'Buku pencatatan barang inventaris / aset tetap' },
    { key: 'bku_audit', label: 'Laporan Pra-Audit Forensik BKU', desc: 'Lembar hasil penelaahan pra-audit forensik keuangan' },
];

export const KOP_PELENGKAP_DOCS: KopDocOptionItem[] = [
    { key: 'pelengkap_kwitansi', label: 'Kwitansi', desc: 'Kwitansi pembayaran Format 1, 2, 3, 4 & Download Semua' },
    { key: 'pelengkap_tanda_terima', label: 'Tanda Terima', desc: 'Tanda terima honor/kegiatan satuan & Download Semua' },
    { key: 'pelengkap_bast', label: 'BAST (Berita Acara Serah Terima)', desc: 'Dokumen serah terima barang/jasa pengadaan' },
    { key: 'pelengkap_surat_pesanan', label: 'Surat Pesanan (SP)', desc: 'Surat pesanan barang/jasa ke penyedia' },
    { key: 'pelengkap_shp', label: 'SHP (Surat Hasil Pemeriksaan)', desc: 'Surat hasil pemeriksaan barang/jasa hasil pekerjaan' },
    { key: 'pelengkap_bap', label: 'BAP (Berita Acara Pembayaran)', desc: 'Berita acara pembayaran & lampiran foto dokumentasi' },
    { key: 'pelengkap_spk', label: 'SPK (Surat Perintah Kerja)', desc: 'Surat perintah kerja pengadaan barang/jasa ke penyedia' },
    { key: 'pelengkap_sppd', label: 'SPPD (Surat Perintah Perjalanan Dinas)', desc: 'Formulir SPPD halaman 1 & lembar visum perjalanan dinas' },
    { key: 'pelengkap_kwitansi_perjis', label: 'Kwitansi Perjis (Perjalanan Dinas)', desc: 'Rincian biaya & kwitansi perjalanan dinas (Perjis)' },
    { key: 'laporan_sptj', label: 'SPTJ', desc: 'Surat Pernyataan Tanggung Jawab Mutlak' },
    { key: 'laporan_spmth', label: 'SPMTH', desc: 'Surat Pernyataan Telah Menerima Hibah' },
    { key: 'laporan_sp2b', label: 'SP2B', desc: 'Surat Permintaan Pengesahan Belanja' },
    { key: 'laporan_lph', label: 'LPH', desc: 'Laporan Penggunaan Hibah' },
];

const ALL_DOC_GROUPS = [
    { id: 'rkas_awal', title: 'RKAS Awal', icon: FileSpreadsheet, items: KOP_RKAS_AWAL_DOCS },
    { id: 'rkas_perubahan', title: 'RKAS Perubahan', icon: Layers, items: KOP_RKAS_PERUBAHAN_DOCS },
    { id: 'bku', title: 'Penatausahaan & Rekapitulasi BKU', icon: FileText, items: KOP_BKU_DOCS },
    { id: 'pelengkap', title: 'Fitur Pelengkap & Laporan', icon: SlidersHorizontal, items: KOP_PELENGKAP_DOCS },
];

const ALL_KEYS = ALL_DOC_GROUPS.flatMap((g) => g.items.map((item) => item.key));

interface KopDokumenChecklistProps {
    sekolahId: number;
    initialKopDokumen?: Record<string, boolean> | null;
    canWrite?: boolean;
}

export default function KopDokumenChecklist({ sekolahId, initialKopDokumen, canWrite = true }: KopDokumenChecklistProps) {
    const vroute = useVariantRoute();
    const [selectedDocs, setSelectedDocs] = useState<Record<string, boolean>>(() => ({ ...(initialKopDokumen ?? {}) }));
    const [saving, setSaving] = useState(false);
    const [statusMessage, setStatusMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

    useEffect(() => {
        setSelectedDocs({ ...(initialKopDokumen ?? {}) });
    }, [initialKopDokumen]);

    const activeCount = ALL_KEYS.filter((k) => Boolean(selectedDocs[k])).length;

    const toggleOne = (key: string) => {
        if (!canWrite) return;
        setSelectedDocs((prev) => ({ ...prev, [key]: !prev[key] }));
        setStatusMessage(null);
    };

    const toggleGroup = (items: KopDocOptionItem[], enable: boolean) => {
        if (!canWrite) return;
        setSelectedDocs((prev) => {
            const next = { ...prev };
            items.forEach((item) => {
                next[item.key] = enable;
            });
            return next;
        });
        setStatusMessage(null);
    };

    const toggleAll = (enable: boolean) => {
        if (!canWrite) return;
        const next: Record<string, boolean> = {};
        ALL_KEYS.forEach((k) => {
            next[k] = enable;
        });
        setSelectedDocs(next);
        setStatusMessage(null);
    };

    const handleSave = async () => {
        if (!canWrite) return;
        setSaving(true);
        setStatusMessage(null);
        try {
            const response = await axios.post(vroute('sekolah-profile.update-kop-dokumen', sekolahId), {
                kop_dokumen: selectedDocs,
            });
            if (response.data?.success) {
                setStatusMessage({ type: 'success', text: 'Pengaturan dokumen PDF yang menggunakan Kop Surat berhasil disimpan.' });
                router.reload({ only: ['sekolah'] });
            }
        } catch {
            setStatusMessage({ type: 'error', text: 'Gagal menyimpan pengaturan dokumen kop surat.' });
        } finally {
            setSaving(false);
        }
    };

    return (
        <Surface
            title="Penerapan Kop pada Dokumen PDF"
            subtitle="Centang dokumen PDF yang ingin menampilkan Kop Sekolah aktif (berlaku untuk Gambar Kop Upload maupun Kop Builder)."
            icon={
                <IconTile tone="mint" size="md">
                    <SlidersHorizontal className="h-5 w-5" />
                </IconTile>
            }
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge tone={activeCount > 0 ? 'success' : 'warning'} dot={false}>
                        {activeCount} / {ALL_KEYS.length} Dokumen Aktif
                    </StatusBadge>
                    {canWrite && (
                        <>
                            <SecondaryButton type="button" onClick={() => toggleAll(true)} disabled={saving} className="text-[11px]">
                                Centang Semua
                            </SecondaryButton>
                            <SecondaryButton type="button" onClick={() => toggleAll(false)} disabled={saving} className="text-[11px]">
                                Kosongkan
                            </SecondaryButton>
                            <PrimaryButton type="button" onClick={handleSave} disabled={saving} className="text-[11px]">
                                <Save className="h-3.5 w-3.5" />
                                <span>{saving ? 'Menyimpan...' : 'Simpan Pengaturan Dokumen'}</span>
                            </PrimaryButton>
                        </>
                    )}
                </div>
            }
        >
            <div className="space-y-4">
                {statusMessage && (
                    <div
                        className={cn(
                            'flex items-center gap-2 rounded-2xl border px-3.5 py-2.5 text-[11.5px] font-bold',
                            statusMessage.type === 'success'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-500/10 dark:text-emerald-300'
                                : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-400/25 dark:bg-rose-500/10 dark:text-rose-300',
                        )}
                    >
                        <CheckCircle2 className="h-4 w-4 shrink-0" />
                        <span>{statusMessage.text}</span>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {ALL_DOC_GROUPS.map((group) => {
                        const GroupIcon = group.icon;
                        const groupCheckedCount = group.items.filter((i) => Boolean(selectedDocs[i.key])).length;
                        const allChecked = groupCheckedCount === group.items.length;

                        return (
                            <div
                                key={group.id}
                                className="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-white/10 dark:bg-white/[0.02]"
                            >
                                <div className="mb-3 flex items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                    <div className="flex items-center gap-2">
                                        <GroupIcon className="h-4 w-4 text-brand-600 dark:text-brand-300" />
                                        <h4 className="text-[12px] font-extrabold text-slate-800 dark:text-white">
                                            {group.title}
                                        </h4>
                                        <span className="rounded-full bg-slate-200/80 px-2 py-0.5 text-[10px] font-bold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                            {groupCheckedCount}/{group.items.length}
                                        </span>
                                    </div>
                                    {canWrite && (
                                        <button
                                            type="button"
                                            onClick={() => toggleGroup(group.items, !allChecked)}
                                            className="text-[10.5px] font-extrabold text-brand-600 hover:underline dark:text-lime-300"
                                        >
                                            {allChecked ? 'Batal Semua' : 'Pilih Semua'}
                                        </button>
                                    )}
                                </div>

                                <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    {group.items.map((item) => {
                                        const checked = Boolean(selectedDocs[item.key]);
                                        return (
                                            <button
                                                key={item.key}
                                                type="button"
                                                disabled={!canWrite}
                                                onClick={() => toggleOne(item.key)}
                                                className={cn(
                                                    'flex items-start gap-2.5 rounded-xl border px-2.5 py-2 text-left transition',
                                                    !canWrite && 'cursor-default opacity-80',
                                                    checked
                                                        ? 'border-emerald-300/90 bg-emerald-50/80 dark:border-lime-400/35 dark:bg-lime-400/10'
                                                        : 'border-slate-200/70 bg-white hover:border-slate-300 dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-white/20',
                                                )}
                                            >
                                                <span
                                                    className={cn(
                                                        'mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-md border transition',
                                                        checked
                                                            ? 'border-emerald-600 bg-emerald-600 text-white dark:border-lime-400 dark:bg-lime-400 dark:text-slate-950'
                                                            : 'border-slate-300 bg-white dark:border-white/20 dark:bg-transparent',
                                                    )}
                                                >
                                                    {checked && <Check className="h-3 w-3 stroke-[3]" />}
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="block text-[11px] font-bold leading-snug text-slate-800 dark:text-white">
                                                        {item.label}
                                                    </span>
                                                    <span className="block text-[9.5px] font-medium leading-tight text-slate-400 dark:text-slate-500">
                                                        {item.desc}
                                                    </span>
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </Surface>
    );
}
