import React, { useEffect, useMemo, useState } from 'react';
import { format } from 'date-fns';
import axios from 'axios';
import { AlertTriangle, Calculator, FileCheck2, Plus, Sparkles, Trash2, UserCheck, X } from 'lucide-react';
import Modal from '@/Components/Modal';
import DatePicker, { parseYmdDate } from '@/Components/DatePicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import useVariantRoute from '@/Hooks/useVariantRoute';
import {
    resolveSpjCustomFormVariables,
    SpjCustomTemplate,
} from '@/Components/SpjCustomTemplate/types';
import { cn } from '@/lib/utils';
import NeoSelect, {
    BKU_TABLE_COLUMNS,
    buildBkuSelectOptions,
    NeoSelectOption,
} from './NeoSelect';
import {
    BkuOption,
    calculateInclusiveDays,
    formatIdr,
    formatThousandsId,
    KATEGORI_META,
    KwitansiPerjisItem,
    MODAL_SECTION_CLASS,
    MODAL_SECTION_TITLE_CLASS,
    parseRupiahDigits,
    PtkOption,
    RincianBiayaItem,
    RincianBiayaKategori,
    SppdItem,
    SppdOption,
    SppdPerjisDefaults,
    TahunOption,
    terbilangRupiah,
    TEXTAREA_CLASS,
} from './types';

const KATEGORI_ORDER: RincianBiayaKategori[] = ['uang_harian', 'transportasi', 'penginapan', 'lainnya'];

interface ModalFormKwitansiPerjisProps {
    show: boolean;
    onClose: () => void;
    onSuccess: (message: string, warning?: string | null) => void;
    editData: KwitansiPerjisItem | null;
    prefillSppd: SppdItem | null;
    years: TahunOption[];
    defaults: SppdPerjisDefaults | null;
    customTemplates: SpjCustomTemplate[];
    activeCustomTemplate: SpjCustomTemplate | null;
}

export default function ModalFormKwitansiPerjis({
    show,
    onClose,
    onSuccess,
    editData,
    prefillSppd,
    years,
    defaults,
    customTemplates,
    activeCustomTemplate,
}: ModalFormKwitansiPerjisProps) {
    const vroute = useVariantRoute();
    const [saving, setSaving] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const [tahunAnggaran, setTahunAnggaran] = useState<string>('');
    const [sppdId, setSppdId] = useState<string>('');
    const [bukuKasUmumId, setBukuKasUmumId] = useState<string>('');
    const [sppdOptions, setSppdOptions] = useState<SppdOption[]>([]);
    const [bkuOptions, setBkuOptions] = useState<BkuOption[]>([]);
    const [ptkOptions, setPtkOptions] = useState<PtkOption[]>([]);
    const [selectedPesertaKey, setSelectedPesertaKey] = useState<string>('utama');
    const [selectedPtkId, setSelectedPtkId] = useState<string>('');

    const [nomorRincian, setNomorRincian] = useState('');
    const [kodeSubKegiatan, setKodeSubKegiatan] = useState('');
    const [kodeRekening, setKodeRekening] = useState('');
    const [noBukti, setNoBukti] = useState('');
    const [terimaDari, setTerimaDari] = useState('');

    const [pesertaNama, setPesertaNama] = useState('');
    const [pesertaNip, setPesertaNip] = useState('');
    const [pesertaJabatan, setPesertaJabatan] = useState('');
    const [pesertaPangkatGolongan, setPesertaPangkatGolongan] = useState('-');
    const [tempatTujuan, setTempatTujuan] = useState('');
    const [tujuanSingkat, setTujuanSingkat] = useState('');
    const [maksudPerjalanan, setMaksudPerjalanan] = useState('');
    const [tanggalBerangkat, setTanggalBerangkat] = useState('');
    const [tanggalKembali, setTanggalKembali] = useState('');
    const [tingkatPerjalanan, setTingkatPerjalanan] = useState('B');
    const [uraianKeperluanOverride, setUraianKeperluanOverride] = useState('');

    const [rincianBiaya, setRincianBiaya] = useState<RincianBiayaItem[]>([]);

    const [tanggalKwitansi, setTanggalKwitansi] = useState('');
    const [kpaJabatan, setKpaJabatan] = useState('Kuasa Pengguna Anggaran');
    const [kpaNama, setKpaNama] = useState('');
    const [kpaNip, setKpaNip] = useState('');
    const [bendaharaJabatan, setBendaharaJabatan] = useState('Bendahara Pengeluaran Pembantu');
    const [bendaharaNama, setBendaharaNama] = useState('');
    const [bendaharaNip, setBendaharaNip] = useState('');
    const [penerimaJabatan, setPenerimaJabatan] = useState('Peserta Perjalanan Dinas');
    const [customValues, setCustomValues] = useState<Record<string, string>>({});

    const customFormFields = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
    );

    const buildDefaultRows = (days: number): RincianBiayaItem[] => {
        const nights = Math.max(0, days - 1);
        const rows: RincianBiayaItem[] = [
            { kategori: 'uang_harian', uraian: 'Uang Harian Perjalanan Dinas', qty: days, satuan: 'hari', tarif: 0, subtotal: 0 },
            { kategori: 'transportasi', uraian: 'Biaya Transportasi Pergi - Pulang', qty: 1, satuan: 'kali', tarif: 0, subtotal: 0 },
        ];
        if (nights > 0) {
            rows.push({ kategori: 'penginapan', uraian: 'Biaya Penginapan', qty: nights, satuan: 'malam', tarif: 0, subtotal: 0 });
        }
        return rows;
    };

    useEffect(() => {
        if (!show) return;
        setErrorMessage(null);
        setSelectedPesertaKey('utama');
        setSelectedPtkId('');

        if (editData) {
            setTahunAnggaran(String(editData.tahun_anggaran));
            setSppdId(editData.sppd_id ? String(editData.sppd_id) : '');
            setBukuKasUmumId(editData.buku_kas_umum_id ? String(editData.buku_kas_umum_id) : '');
            setNomorRincian(editData.nomor_rincian || '');
            setKodeSubKegiatan(editData.kode_sub_kegiatan || '');
            setKodeRekening(editData.kode_rekening || '');
            setNoBukti(editData.no_bukti || '');
            setTerimaDari(editData.terima_dari || '');
            setPesertaNama(editData.peserta_nama || '');
            setPesertaNip(editData.peserta_nip || '');
            setPesertaJabatan(editData.peserta_jabatan || '');
            setPesertaPangkatGolongan(editData.peserta_pangkat_golongan || '-');
            setTempatTujuan(editData.tempat_tujuan || '');
            setTujuanSingkat(editData.tujuan_singkat || '');
            setMaksudPerjalanan(editData.maksud_perjalanan || '');
            setTanggalBerangkat(editData.tanggal_berangkat_raw || '');
            setTanggalKembali(editData.tanggal_kembali_raw || '');
            setTingkatPerjalanan(editData.tingkat_perjalanan || 'B');
            setUraianKeperluanOverride(editData.uraian_keperluan_override || '');
            setRincianBiaya(
                Array.isArray(editData.rincian_biaya) && editData.rincian_biaya.length > 0
                    ? editData.rincian_biaya.map((r) => ({ ...r }))
                    : buildDefaultRows(editData.lama_dinas || 1),
            );
            setTanggalKwitansi(editData.tanggal_kwitansi_raw || '');
            setKpaJabatan(editData.kpa_jabatan || 'Kuasa Pengguna Anggaran');
            setKpaNama(editData.kpa_nama || '');
            setKpaNip(editData.kpa_nip || '');
            setBendaharaJabatan(editData.bendahara_jabatan || 'Bendahara Pengeluaran Pembantu');
            setBendaharaNama(editData.bendahara_nama || '');
            setBendaharaNip(editData.bendahara_nip || '');
            setPenerimaJabatan(editData.penerima_jabatan || 'Peserta Perjalanan Dinas');
            setCustomValues({ ...(editData.custom_variables || {}) });
        } else if (prefillSppd) {
            const days = Math.max(1, prefillSppd.lama_perjalanan || 1);
            setTahunAnggaran(String(prefillSppd.tahun_anggaran));
            setSppdId(String(prefillSppd.id));
            setBukuKasUmumId(prefillSppd.buku_kas_umum_id ? String(prefillSppd.buku_kas_umum_id) : '');
            setNomorRincian(prefillSppd.nomor_sppd || '');
            setKodeSubKegiatan('');
            setKodeRekening('');
            setNoBukti('');
            setTerimaDari(defaults?.terima_dari || '');
            setPesertaNama(prefillSppd.pegawai_nama || '');
            setPesertaNip(prefillSppd.pegawai_nip || '');
            setPesertaJabatan(prefillSppd.pegawai_jabatan || '');
            setPesertaPangkatGolongan(prefillSppd.pegawai_pangkat_golongan || '-');
            setTempatTujuan(prefillSppd.tempat_tujuan || '');
            setTujuanSingkat(prefillSppd.tempat_tujuan || '');
            setMaksudPerjalanan(prefillSppd.maksud_perjalanan || '');
            setTanggalBerangkat(prefillSppd.tanggal_berangkat_raw || '');
            setTanggalKembali(prefillSppd.tanggal_kembali_raw || '');
            setTingkatPerjalanan(prefillSppd.tingkat_biaya || 'B');
            setUraianKeperluanOverride('');
            setRincianBiaya(buildDefaultRows(days));
            setTanggalKwitansi(prefillSppd.tanggal_kembali_raw || format(new Date(), 'yyyy-MM-dd'));
            setKpaJabatan(defaults?.kpa_jabatan || 'Kuasa Pengguna Anggaran');
            setKpaNama(defaults?.kpa_nama || prefillSppd.ppk_nama || '');
            setKpaNip(defaults?.kpa_nip || prefillSppd.ppk_nip || '');
            setBendaharaJabatan(defaults?.bendahara_jabatan || 'Bendahara Pengeluaran Pembantu');
            setBendaharaNama(defaults?.bendahara_nama || '');
            setBendaharaNip(defaults?.bendahara_nip || '');
            setPenerimaJabatan(defaults?.penerima_jabatan || 'Peserta Perjalanan Dinas');
            setCustomValues({});
        } else {
            const defaultYear = String(defaults?.tahun_anggaran || years[0]?.id || new Date().getFullYear());
            const today = format(new Date(), 'yyyy-MM-dd');
            setTahunAnggaran(defaultYear);
            setSppdId('');
            setBukuKasUmumId('');
            setNomorRincian('');
            setKodeSubKegiatan('');
            setKodeRekening('');
            setNoBukti('');
            setTerimaDari(defaults?.terima_dari || '');
            setPesertaNama('');
            setPesertaNip('');
            setPesertaJabatan('');
            setPesertaPangkatGolongan('-');
            setTempatTujuan('');
            setTujuanSingkat('');
            setMaksudPerjalanan('');
            setTanggalBerangkat(today);
            setTanggalKembali(today);
            setTingkatPerjalanan('B');
            setUraianKeperluanOverride('');
            setRincianBiaya(buildDefaultRows(1));
            setTanggalKwitansi(today);
            setKpaJabatan(defaults?.kpa_jabatan || 'Kuasa Pengguna Anggaran');
            setKpaNama(defaults?.kpa_nama || '');
            setKpaNip(defaults?.kpa_nip || '');
            setBendaharaJabatan(defaults?.bendahara_jabatan || 'Bendahara Pengeluaran Pembantu');
            setBendaharaNama(defaults?.bendahara_nama || '');
            setBendaharaNip(defaults?.bendahara_nip || '');
            setPenerimaJabatan(defaults?.penerima_jabatan || 'Peserta Perjalanan Dinas');
            setCustomValues({});
        }
    }, [show, editData, prefillSppd, defaults, years]);

    useEffect(() => {
        if (!show || !tahunAnggaran) return;
        let cancelled = false;
        Promise.all([
            axios.get(vroute('api.kwitansi-perjis.sppd-options'), { params: { tahun: tahunAnggaran } }),
            axios.get(vroute('api.sppd-perjis.bku-options'), { params: { tahun: tahunAnggaran } }),
            axios.get(vroute('api.sppd-perjis.ptk-options'), { params: { tahun: tahunAnggaran } }),
        ])
            .then(([sppdRes, bkuRes, ptkRes]) => {
                if (cancelled) return;
                if (sppdRes.data?.success) {
                    const list: SppdOption[] = sppdRes.data.data || [];
                    setSppdOptions(list);
                    if (prefillSppd && !editData) {
                        const matched = list.find((s) => s.id === prefillSppd.id);
                        if (matched) {
                            if (matched.kode_sub_kegiatan) setKodeSubKegiatan(matched.kode_sub_kegiatan);
                            if (matched.kode_rekening) setKodeRekening(matched.kode_rekening);
                            if (matched.no_bukti) setNoBukti(matched.no_bukti);
                        }
                    }
                }
                if (bkuRes.data?.success) setBkuOptions(bkuRes.data.data || []);
                if (ptkRes.data?.success) setPtkOptions(ptkRes.data.data || []);
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [show, tahunAnggaran]);

    const lamaDinas = useMemo(
        () => calculateInclusiveDays(tanggalBerangkat, tanggalKembali),
        [tanggalBerangkat, tanggalKembali],
    );

    const selectedSppdOption = useMemo(
        () => sppdOptions.find((s) => String(s.id) === sppdId) || null,
        [sppdOptions, sppdId],
    );

    const selectedBkuOption = useMemo(
        () => bkuOptions.find((b) => String(b.id) === bukuKasUmumId) || null,
        [bkuOptions, bukuKasUmumId],
    );

    const tahunSelectOptions: NeoSelectOption[] = useMemo(() => {
        const list = years.map((y) => ({
            value: String(y.id),
            label: `Tahun ${y.tahun_anggaran}`,
        }));
        if (tahunAnggaran && !list.some((o) => o.value === tahunAnggaran)) {
            list.unshift({ value: tahunAnggaran, label: `Tahun ${tahunAnggaran}` });
        }
        return list;
    }, [years, tahunAnggaran]);

    const sppdSelectOptions: NeoSelectOption[] = useMemo(
        () => [
            { value: '', label: 'Tanpa SPPD (Isi Manual)' },
            ...sppdOptions.map((s) => ({
                value: String(s.id),
                label: `${s.nomor_sppd} — ${s.peserta_choices[0]?.nama ?? '-'} (${s.tempat_tujuan})`,
            })),
        ],
        [sppdOptions],
    );

    const pesertaSelectOptions: NeoSelectOption[] = useMemo(
        () =>
            (selectedSppdOption?.peserta_choices ?? []).map((c) => ({
                value: c.key,
                label: c.label,
            })),
        [selectedSppdOption],
    );

    const bkuSelectOptions: NeoSelectOption[] = useMemo(
        () => buildBkuSelectOptions(bkuOptions),
        [bkuOptions],
    );

    const ptkSelectOptions: NeoSelectOption[] = useMemo(
        () =>
            ptkOptions.map((p) => ({
                value: String(p.id),
                label: `${p.nama}${p.jabatan ? ` — ${p.jabatan}` : ''}${p.nip_nuptk ? ` (${p.nip_nuptk})` : ''}`,
            })),
        [ptkOptions],
    );

    const totals = useMemo(() => {
        const byKat: Record<RincianBiayaKategori, number> = {
            uang_harian: 0,
            transportasi: 0,
            penginapan: 0,
            lainnya: 0,
        };
        for (const item of rincianBiaya) {
            const sub = Math.max(0, Number(item.qty) || 0) * Math.max(0, Number(item.tarif) || 0);
            byKat[item.kategori] = Math.round((byKat[item.kategori] + sub) * 100) / 100;
        }
        const grand = Math.round(
            (byKat.uang_harian + byKat.transportasi + byKat.penginapan + byKat.lainnya) * 100,
        ) / 100;

        return {
            ...byKat,
            grand,
            terbilang: terbilangRupiah(grand),
        };
    }, [rincianBiaya]);

    const composedKeperluanPreview = useMemo(() => {
        if (uraianKeperluanOverride.trim() !== '') return uraianKeperluanOverride.trim();
        const t = tujuanSingkat.trim() || tempatTujuan.trim();
        const lines: string[] = [t ? `Biaya Perjalanan Dinas ke ${t}` : 'Biaya Perjalanan Dinas'];
        if (pesertaNama.trim()) {
            lines.push(pesertaJabatan.trim() ? `an. ${pesertaNama.trim()} (${pesertaJabatan.trim()})` : `an. ${pesertaNama.trim()}`);
        }
        if (maksudPerjalanan.trim()) {
            lines.push(/^dalam rangka\b/i.test(maksudPerjalanan.trim()) ? maksudPerjalanan.trim() : `Dalam rangka ${maksudPerjalanan.trim()}`);
        }
        if (nomorRincian.trim()) {
            lines.push(`Sesuai dengan perincian Nomor: ${nomorRincian.trim()}`);
        }
        return lines.join('\n');
    }, [uraianKeperluanOverride, tujuanSingkat, tempatTujuan, pesertaNama, pesertaJabatan, maksudPerjalanan, nomorRincian]);

    const handleSelectSppd = (idStr: string) => {
        setSppdId(idStr);
        setSelectedPesertaKey('utama');
        const found = sppdOptions.find((s) => String(s.id) === idStr);
        if (!found) return;

        setNomorRincian(found.nomor_sppd || '');
        setTempatTujuan(found.tempat_tujuan || '');
        setTujuanSingkat(found.tempat_tujuan || '');
        setMaksudPerjalanan(found.maksud_perjalanan || '');
        setTanggalBerangkat(found.tanggal_berangkat || '');
        setTanggalKembali(found.tanggal_kembali || '');
        setTingkatPerjalanan(found.tingkat_biaya || 'B');
        if (found.tanggal_kembali) setTanggalKwitansi(found.tanggal_kembali);

        if (found.buku_kas_umum_id) {
            setBukuKasUmumId(String(found.buku_kas_umum_id));
            setKodeSubKegiatan(found.kode_sub_kegiatan || '');
            setKodeRekening(found.kode_rekening || '');
            setNoBukti(found.no_bukti || '');
        }

        const primary = found.peserta_choices[0];
        if (primary) {
            setPesertaNama(primary.nama);
            setPesertaNip(primary.nip || '');
            setPesertaJabatan(primary.jabatan || '');
            setPesertaPangkatGolongan(primary.pangkat_golongan || '-');
        }

        if (!editData) {
            const days = calculateInclusiveDays(found.tanggal_berangkat, found.tanggal_kembali);
            setRincianBiaya(buildDefaultRows(days));
        }
    };

    const handleSelectPesertaFromSppd = (key: string) => {
        setSelectedPesertaKey(key);
        const choice = selectedSppdOption?.peserta_choices.find((c) => c.key === key);
        if (!choice) return;
        setPesertaNama(choice.nama);
        setPesertaNip(choice.nip || '');
        setPesertaJabatan(choice.jabatan || '');
        setPesertaPangkatGolongan(choice.pangkat_golongan || '-');
    };

    const handleSelectBku = (bkuIdStr: string) => {
        setBukuKasUmumId(bkuIdStr);
        const found = bkuOptions.find((b) => String(b.id) === bkuIdStr);
        if (!found) return;
        if (found.kode_sub_kegiatan) setKodeSubKegiatan(found.kode_sub_kegiatan);
        if (found.kode_rekening) setKodeRekening(found.kode_rekening);
        if (found.no_bukti) setNoBukti(found.no_bukti);
        if (!tanggalKwitansi && found.tanggal) setTanggalKwitansi(found.tanggal);
    };

    const handleSelectPtk = (ptkIdStr: string) => {
        setSelectedPtkId(ptkIdStr);
        const found = ptkOptions.find((p) => String(p.id) === ptkIdStr);
        if (!found) return;
        setPesertaNama(found.nama);
        setPesertaNip(found.nip_nuptk || '');
        setPesertaJabatan(found.jabatan || '');
    };

    const addBiayaRow = (kategori: RincianBiayaKategori) => {
        const defaultQty =
            kategori === 'uang_harian'
                ? lamaDinas
                : kategori === 'penginapan'
                  ? Math.max(1, lamaDinas - 1)
                  : 1;
        setRincianBiaya((prev) => [
            ...prev,
            {
                kategori,
                uraian: '',
                qty: defaultQty,
                satuan: KATEGORI_META[kategori].defaultSatuan,
                tarif: 0,
                subtotal: 0,
            },
        ]);
    };

    const updateBiayaRow = (index: number, patch: Partial<RincianBiayaItem>) => {
        setRincianBiaya((prev) =>
            prev.map((row, idx) => {
                if (idx !== index) return row;
                const merged = { ...row, ...patch };
                const qty = Math.max(0, Number(merged.qty) || 0);
                const tarif = Math.max(0, Number(merged.tarif) || 0);
                return {
                    ...merged,
                    qty,
                    tarif,
                    subtotal: Math.round(qty * tarif * 100) / 100,
                };
            }),
        );
    };

    const removeBiayaRow = (index: number) => {
        setRincianBiaya((prev) => prev.filter((_, idx) => idx !== index));
    };

    const syncQtyWithLamaDinas = () => {
        const nights = Math.max(0, lamaDinas - 1);
        setRincianBiaya((prev) =>
            prev.map((row) => {
                const nextQty =
                    row.kategori === 'uang_harian'
                        ? lamaDinas
                        : row.kategori === 'penginapan'
                          ? nights
                          : row.qty;
                return {
                    ...row,
                    qty: nextQty,
                    subtotal: Math.round(nextQty * (Number(row.tarif) || 0) * 100) / 100,
                };
            }),
        );
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setErrorMessage(null);

        const payload = {
            tahun_anggaran: Number(tahunAnggaran),
            sppd_id: sppdId ? Number(sppdId) : null,
            buku_kas_umum_id: bukuKasUmumId ? Number(bukuKasUmumId) : null,
            nomor_rincian: nomorRincian,
            kode_sub_kegiatan: kodeSubKegiatan || null,
            kode_rekening: kodeRekening || null,
            no_bukti: noBukti || null,
            terima_dari: terimaDari,
            peserta_nama: pesertaNama,
            peserta_nip: pesertaNip || null,
            peserta_jabatan: pesertaJabatan || null,
            peserta_pangkat_golongan: pesertaPangkatGolongan || '-',
            tempat_tujuan: tempatTujuan,
            tujuan_singkat: tujuanSingkat || null,
            maksud_perjalanan: maksudPerjalanan || null,
            tanggal_berangkat: tanggalBerangkat,
            tanggal_kembali: tanggalKembali,
            tingkat_perjalanan: tingkatPerjalanan || null,
            uraian_keperluan_override: uraianKeperluanOverride || null,
            rincian_biaya: rincianBiaya,
            tanggal_kwitansi: tanggalKwitansi || null,
            kpa_jabatan: kpaJabatan || null,
            kpa_nama: kpaNama || null,
            kpa_nip: kpaNip || null,
            bendahara_jabatan: bendaharaJabatan || null,
            bendahara_nama: bendaharaNama || null,
            bendahara_nip: bendaharaNip || null,
            penerima_jabatan: penerimaJabatan || null,
            custom_variables: customValues,
        };

        try {
            const res = editData
                ? await axios.put(vroute('kwitansi-perjis.update', { id: editData.id }), payload)
                : await axios.post(vroute('kwitansi-perjis.store'), payload);

            if (res.data?.success) {
                onSuccess(
                    res.data.message || 'Kwitansi Perjis berhasil disimpan.',
                    res.data?.bku_comparison?.warning || null,
                );
                onClose();
            } else {
                setErrorMessage(res.data?.message || 'Gagal menyimpan Kwitansi Perjis.');
            }
        } catch (err: any) {
            setErrorMessage(err.response?.data?.message || 'Terjadi kesalahan saat menyimpan Kwitansi Perjis.');
        } finally {
            setSaving(false);
        }
    };

    const isEditing = Boolean(editData);
    const bkuNominalDiffWarning =
        selectedBkuOption && totals.grand > 0 && Math.abs(totals.grand - selectedBkuOption.nominal) >= 1
            ? `Nominal kwitansi ini (${formatIdr(totals.grand)}) berbeda dari nominal BKU (${formatIdr(selectedBkuOption.nominal)}). Sistem tetap mengizinkan simpan bila 1 BKU dibagi ke beberapa peserta.`
            : null;

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            ariaLabelledBy="perjis-form-modal-title"
            ariaDescribedBy="perjis-form-modal-desc"
        >
            <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-clip rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                    <div
                        className={cn(
                            'absolute -right-14 -top-20 h-56 w-56 rounded-full blur-3xl',
                            isEditing
                                ? 'bg-pastel-amber/75 dark:bg-amber-500/15'
                                : 'bg-pastel-mint/75 dark:bg-emerald-500/15',
                        )}
                    />
                    <div className="absolute -bottom-16 -left-16 h-48 w-48 rounded-full bg-pastel-lavender/60 blur-3xl dark:bg-brand-500/10" />
                </div>

                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'mint'} size="md">
                            <Calculator />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="perjis-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit Kwitansi Perjis' : 'Buat Kwitansi Perjis Otomatis'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'success'} dot={false}>
                                    {isEditing ? 'Mode Ubah' : 'Baru'}
                                </StatusBadge>
                            </div>
                            <p
                                id="perjis-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Halaman 1 Rincian Biaya Perjalanan Dinas &amp; Halaman 2 Kwitansi terhitung otomatis.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal Kwitansi Perjis"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="relative flex min-h-0 flex-1 flex-col">
                    <div className="sikas-scroll relative min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
                        {errorMessage && (
                            <div className="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[12px] font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-200">
                                {errorMessage}
                            </div>
                        )}

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <FileCheck2 className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                <span className={MODAL_SECTION_TITLE_CLASS}>
                                    1. Sumber Data (Tarik SPPD &amp; Hubungkan BKU Opsional)
                                </span>
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <InputLabel htmlFor="perjis-tahun" value="Tahun Anggaran" required />
                                    <div className="mt-1.5">
                                        <NeoSelect
                                            inputId="perjis-tahun"
                                            options={tahunSelectOptions}
                                            value={tahunAnggaran}
                                            onChange={(val) => setTahunAnggaran(val || tahunAnggaran)}
                                            isSearchable={false}
                                        />
                                    </div>
                                </div>
                                <div className="lg:col-span-2">
                                    <InputLabel htmlFor="perjis-sppd" value="Tarik dari SPPD (Opsional)" />
                                    <div className="mt-1.5">
                                        <NeoSelect
                                            inputId="perjis-sppd"
                                            options={sppdSelectOptions}
                                            value={sppdId}
                                            onChange={handleSelectSppd}
                                            isSearchable
                                            isClearable
                                            placeholder="Pilih SPPD untuk autofill atau isi manual..."
                                        />
                                    </div>
                                </div>

                                {selectedSppdOption && selectedSppdOption.peserta_choices.length > 1 ? (
                                    <div>
                                        <InputLabel htmlFor="perjis-peserta-sppd" value="Pilih Peserta SPPD" />
                                        <div className="mt-1.5">
                                            <NeoSelect
                                                inputId="perjis-peserta-sppd"
                                                options={pesertaSelectOptions}
                                                value={selectedPesertaKey}
                                                onChange={(val) => handleSelectPesertaFromSppd(val || 'utama')}
                                                isSearchable={false}
                                            />
                                        </div>
                                    </div>
                                ) : (
                                    <div>
                                        <InputLabel htmlFor="perjis-nomor" value="Nomor Rincian / SPPD" required />
                                        <TextInput
                                            id="perjis-nomor"
                                            value={nomorRincian}
                                            onChange={(e) => setNomorRincian(e.target.value)}
                                            placeholder="800.1.11.1/749/Disdikbud"
                                            className="w-full"
                                            required
                                        />
                                    </div>
                                )}

                                {selectedSppdOption && selectedSppdOption.peserta_choices.length > 1 && (
                                    <div>
                                        <InputLabel htmlFor="perjis-nomor-multi" value="Nomor Rincian / SPPD" required />
                                        <TextInput
                                            id="perjis-nomor-multi"
                                            value={nomorRincian}
                                            onChange={(e) => setNomorRincian(e.target.value)}
                                            className="w-full"
                                            required
                                        />
                                    </div>
                                )}

                                <div className={selectedSppdOption && selectedSppdOption.peserta_choices.length > 1 ? 'sm:col-span-2 lg:col-span-3' : 'sm:col-span-2 lg:col-span-2'}>
                                    <InputLabel htmlFor="perjis-bku" value="Hubungkan Transaksi BKU (Opsional — Autofill Rekening & Bukti)" />
                                    <div className="mt-1.5">
                                        <NeoSelect
                                            inputId="perjis-bku"
                                            options={bkuSelectOptions}
                                            value={bukuKasUmumId}
                                            onChange={handleSelectBku}
                                            isSearchable
                                            isClearable
                                            autoWidthMenu
                                            menuMaxWidth={760}
                                            tableColumns={BKU_TABLE_COLUMNS}
                                            placeholder="Cari transaksi BKU atau biarkan kosong..."
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-sub-keg" value="Kode Sub Kegiatan" />
                                    <TextInput
                                        id="perjis-sub-keg"
                                        value={kodeSubKegiatan}
                                        onChange={(e) => setKodeSubKegiatan(e.target.value)}
                                        placeholder="1.01.02.2.02.0042"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-rekening" value="Kode Rekening" />
                                    <TextInput
                                        id="perjis-rekening"
                                        value={kodeRekening}
                                        onChange={(e) => setKodeRekening(e.target.value)}
                                        placeholder="5.1.05.05.01.0001"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-no-bukti" value="No. Bukti" />
                                    <TextInput
                                        id="perjis-no-bukti"
                                        value={noBukti}
                                        onChange={(e) => setNoBukti(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex flex-col gap-2 border-b border-slate-200/70 pb-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <UserCheck className="h-3.5 w-3.5 text-emerald-500 dark:text-emerald-300" />
                                    <span className={MODAL_SECTION_TITLE_CLASS}>
                                        2. Peserta &amp; Pelaksanaan Tugas
                                    </span>
                                </div>
                                {ptkOptions.length > 0 && (
                                    <div className="w-full sm:w-72">
                                        <NeoSelect
                                            inputId="perjis-ptk-autofill"
                                            options={ptkSelectOptions}
                                            value={selectedPtkId}
                                            onChange={handleSelectPtk}
                                            isSearchable
                                            isClearable
                                            placeholder="Autofill dari Master PTK..."
                                            autoWidthMenu
                                        />
                                    </div>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <InputLabel htmlFor="perjis-peserta-nama" value="Nama Pejabat / Peserta" required />
                                    <TextInput
                                        id="perjis-peserta-nama"
                                        value={pesertaNama}
                                        onChange={(e) => setPesertaNama(e.target.value)}
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-peserta-nip" value="NIP / NUPTK" />
                                    <TextInput
                                        id="perjis-peserta-nip"
                                        value={pesertaNip}
                                        onChange={(e) => setPesertaNip(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-peserta-jabatan" value="Jabatan" />
                                    <TextInput
                                        id="perjis-peserta-jabatan"
                                        value={pesertaJabatan}
                                        onChange={(e) => setPesertaJabatan(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-peserta-pangkat" value="Pangkat / Golongan" />
                                    <TextInput
                                        id="perjis-peserta-pangkat"
                                        value={pesertaPangkatGolongan}
                                        onChange={(e) => setPesertaPangkatGolongan(e.target.value)}
                                        className="w-full"
                                    />
                                </div>

                                <div className="sm:col-span-2">
                                    <InputLabel htmlFor="perjis-tujuan-lengkap" value="Tempat Tujuan Tugas (Lengkap untuk Hal. 1)" required />
                                    <TextInput
                                        id="perjis-tujuan-lengkap"
                                        value={tempatTujuan}
                                        onChange={(e) => setTempatTujuan(e.target.value)}
                                        placeholder="SMP Negeri 3 Batam Kepulauan Riau"
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-tujuan-singkat" value="Kota Tujuan Singkat (Hal. 2)" />
                                    <TextInput
                                        id="perjis-tujuan-singkat"
                                        value={tujuanSingkat}
                                        onChange={(e) => setTujuanSingkat(e.target.value)}
                                        placeholder="Batam"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-tingkat" value="Tingkat Perjalanan Dinas" />
                                    <TextInput
                                        id="perjis-tingkat"
                                        value={tingkatPerjalanan}
                                        onChange={(e) => setTingkatPerjalanan(e.target.value)}
                                        placeholder="B"
                                        className="w-full"
                                    />
                                </div>

                                <div>
                                    <InputLabel htmlFor="perjis-tgl-berangkat" value="Tanggal Berangkat" required />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="perjis-tgl-berangkat"
                                            value={tanggalBerangkat}
                                            displayFormat="dd/MM/yyyy"
                                            onChange={(date) =>
                                                setTanggalBerangkat(date ? format(date, 'yyyy-MM-dd') : '')
                                            }
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-tgl-kembali" value="Tanggal Kembali" required />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="perjis-tgl-kembali"
                                            value={tanggalKembali}
                                            minDate={parseYmdDate(tanggalBerangkat)}
                                            displayFormat="dd/MM/yyyy"
                                            onChange={(date) =>
                                                setTanggalKembali(date ? format(date, 'yyyy-MM-dd') : '')
                                            }
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel value="Lama Dinas (Otomatis)" />
                                    <div className="mt-1.5 flex items-center gap-2">
                                        <div className="text-sikas-num flex-1 rounded-2xl border border-lime-300/80 bg-lime-50 px-3.5 py-2.5 text-[12px] font-extrabold text-slate-900 dark:border-lime-400/30 dark:bg-lime-400/15 dark:text-lime-200">
                                            {lamaDinas} hari
                                        </div>
                                        <button
                                            type="button"
                                            onClick={syncQtyWithLamaDinas}
                                            className="rounded-2xl border border-slate-200 bg-white px-3 py-2.5 text-[10.5px] font-bold text-slate-700 shadow-sm transition hover:border-lime-400 hover:bg-lime-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                            title="Terapkan lama dinas ke Qty Uang Harian & Penginapan"
                                        >
                                            Sinkron Qty
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-maksud" value="Maksud Perjalanan (Dalam rangka...)" />
                                    <TextInput
                                        id="perjis-maksud"
                                        value={maksudPerjalanan}
                                        onChange={(e) => setMaksudPerjalanan(e.target.value)}
                                        placeholder="mengikuti Uji Petik"
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4 border-emerald-200/80 bg-emerald-50/40 dark:border-emerald-500/20 dark:bg-emerald-500/[0.04]')}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200/60 pb-2.5 dark:border-emerald-500/20">
                                <div className="flex items-center gap-2">
                                    <Calculator className="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-300" />
                                    <span className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-emerald-800 dark:text-emerald-200">
                                        3. Rincian Biaya Perjalanan Dinas (Perhitungan Otomatis)
                                    </span>
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    {KATEGORI_ORDER.map((kat) => (
                                        <button
                                            key={kat}
                                            type="button"
                                            onClick={() => addBiayaRow(kat)}
                                            className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-[10.5px] font-bold text-slate-700 shadow-sm transition hover:border-lime-400 hover:bg-lime-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                        >
                                            <Plus className="h-3 w-3" />
                                            {KATEGORI_META[kat].code}. {KATEGORI_META[kat].label.split(' ')[0]} {KATEGORI_META[kat].label.split(' ')[1]}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {bkuNominalDiffWarning && (
                                <div className="flex items-start gap-2 rounded-2xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-[11.5px] font-semibold text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/15 dark:text-amber-200">
                                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>{bkuNominalDiffWarning}</span>
                                </div>
                            )}

                            <div className="space-y-3">
                                {KATEGORI_ORDER.map((kat) => {
                                    const rowsWithIndex = rincianBiaya
                                        .map((row, index) => ({ row, index }))
                                        .filter((x) => x.row.kategori === kat);

                                    if (rowsWithIndex.length === 0) return null;

                                    return (
                                        <div key={kat} className="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-white/10 dark:bg-white/[0.03]">
                                            <div className="mb-2.5 flex items-center justify-between">
                                                <span className="text-[11.5px] font-extrabold text-slate-800 dark:text-white">
                                                    {KATEGORI_META[kat].code}. {KATEGORI_META[kat].label}
                                                </span>
                                                <span className="text-sikas-num text-[11px] font-extrabold text-emerald-600 dark:text-emerald-400">
                                                    Subtotal: {formatIdr(totals[kat])}
                                                </span>
                                            </div>
                                            <div className="space-y-2">
                                                {rowsWithIndex.map(({ row, index }) => (
                                                    <div key={index} className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                                        <div className="sm:col-span-4">
                                                            <TextInput
                                                                value={row.uraian}
                                                                onChange={(e) => updateBiayaRow(index, { uraian: e.target.value })}
                                                                placeholder={KATEGORI_META[kat].placeholder}
                                                                className="mt-0 w-full"
                                                            />
                                                        </div>
                                                        <div className="sm:col-span-2">
                                                            <TextInput
                                                                type="number"
                                                                step="0.01"
                                                                min={0}
                                                                value={String(row.qty)}
                                                                onChange={(e) =>
                                                                    updateBiayaRow(index, { qty: Math.max(0, Number(e.target.value) || 0) })
                                                                }
                                                                placeholder="Qty"
                                                                className="mt-0 w-full text-right"
                                                            />
                                                        </div>
                                                        <div className="sm:col-span-2">
                                                            <TextInput
                                                                value={row.satuan}
                                                                onChange={(e) => updateBiayaRow(index, { satuan: e.target.value })}
                                                                placeholder="Satuan"
                                                                className="mt-0 w-full"
                                                            />
                                                        </div>
                                                        <div className="sm:col-span-2">
                                                            <div className="relative">
                                                                <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[11px] font-bold text-slate-400 dark:text-slate-500">
                                                                    Rp
                                                                </span>
                                                                <TextInput
                                                                    type="text"
                                                                    inputMode="numeric"
                                                                    value={formatThousandsId(row.tarif)}
                                                                    onChange={(e) =>
                                                                        updateBiayaRow(index, {
                                                                            tarif: parseRupiahDigits(e.target.value),
                                                                        })
                                                                    }
                                                                    placeholder="0"
                                                                    className="mt-0 w-full pl-8 text-right font-semibold tabular-nums"
                                                                />
                                                            </div>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-1.5 sm:col-span-2">
                                                            <span className="text-sikas-num truncate text-[11.5px] font-extrabold text-slate-900 dark:text-white">
                                                                {formatIdr(row.subtotal)}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                onClick={() => removeBiayaRow(index)}
                                                                className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-500/15"
                                                                title="Hapus baris"
                                                            >
                                                                <Trash2 className="h-3.5 w-3.5" />
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="flex flex-col items-start justify-between gap-2 rounded-2xl bg-slate-900 px-4 py-3.5 text-white shadow-card-light sm:flex-row sm:items-center dark:bg-white/10">
                                <div>
                                    <div className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-300">
                                        Terbilang Otomatis (Sinkron Hal. 1 &amp; Hal. 2)
                                    </div>
                                    <div className="mt-0.5 text-[12px] font-semibold italic text-white/90">
                                        {totals.terbilang}
                                    </div>
                                </div>
                                <div className="text-right">
                                    <div className="text-[10px] font-bold uppercase tracking-[0.14em] text-white/60">
                                        JUMLAH BIAYA
                                    </div>
                                    <div className="text-sikas-num text-[19px] font-black text-lime-300">
                                        {formatIdr(totals.grand)}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <FileCheck2 className="h-3.5 w-3.5 text-violet-500 dark:text-violet-300" />
                                <span className={MODAL_SECTION_TITLE_CLASS}>
                                    4. Detail Kwitansi (Hal. 2) &amp; Pejabat Penandatangan (3 Kolom)
                                </span>
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                                <div className="sm:col-span-2">
                                    <InputLabel htmlFor="perjis-terima-dari" value="Terima Dari" required />
                                    <TextInput
                                        id="perjis-terima-dari"
                                        value={terimaDari}
                                        onChange={(e) => setTerimaDari(e.target.value)}
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="perjis-tgl-kwitansi" value="Tanggal Kwitansi" />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="perjis-tgl-kwitansi"
                                            value={tanggalKwitansi}
                                            displayFormat="dd/MM/yyyy"
                                            clearable
                                            onChange={(date) =>
                                                setTanggalKwitansi(date ? format(date, 'yyyy-MM-dd') : '')
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="sm:col-span-2 lg:col-span-3">
                                    <InputLabel htmlFor="perjis-keperluan-override" value="Override Teks 'Untuk Keperluan' (Opsional — kosongkan untuk susunan otomatis)" />
                                    <textarea
                                        id="perjis-keperluan-override"
                                        rows={2}
                                        value={uraianKeperluanOverride}
                                        onChange={(e) => setUraianKeperluanOverride(e.target.value)}
                                        placeholder={composedKeperluanPreview}
                                        className={TEXTAREA_CLASS}
                                    />
                                </div>

                                <div>
                                    <InputLabel value="Jabatan KPA / Kepala Sekolah" />
                                    <TextInput value={kpaJabatan} onChange={(e) => setKpaJabatan(e.target.value)} className="w-full" />
                                </div>
                                <div>
                                    <InputLabel value="Nama KPA / Kepala Sekolah" />
                                    <TextInput value={kpaNama} onChange={(e) => setKpaNama(e.target.value)} className="w-full" />
                                </div>
                                <div>
                                    <InputLabel value="NIP KPA" />
                                    <TextInput value={kpaNip} onChange={(e) => setKpaNip(e.target.value)} className="w-full" />
                                </div>

                                <div>
                                    <InputLabel value="Jabatan Bendahara" />
                                    <TextInput value={bendaharaJabatan} onChange={(e) => setBendaharaJabatan(e.target.value)} className="w-full" />
                                </div>
                                <div>
                                    <InputLabel value="Nama Bendahara" />
                                    <TextInput value={bendaharaNama} onChange={(e) => setBendaharaNama(e.target.value)} className="w-full" />
                                </div>
                                <div>
                                    <InputLabel value="NIP Bendahara" />
                                    <TextInput value={bendaharaNip} onChange={(e) => setBendaharaNip(e.target.value)} className="w-full" />
                                </div>

                                <div>
                                    <InputLabel value="Jabatan Penerima" />
                                    <TextInput value={penerimaJabatan} onChange={(e) => setPenerimaJabatan(e.target.value)} className="w-full" />
                                </div>
                            </div>
                        </div>

                        {customFormFields.length > 0 && (
                            <div className={cn(MODAL_SECTION_CLASS, 'border-amber-200/80 bg-amber-50/60 dark:border-amber-500/25 dark:bg-amber-500/10')}>
                                <div className="mb-3 flex items-center gap-2 border-b border-amber-200/60 pb-2 dark:border-amber-500/20">
                                    <Sparkles className="h-3.5 w-3.5 text-amber-600 dark:text-amber-300" />
                                    <span className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-amber-800 dark:text-amber-200">
                                        Variabel Kustom Template Word (.docx)
                                    </span>
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {customFormFields.map((field) => (
                                        <div key={field.key} className={field.isLongText ? 'sm:col-span-2' : ''}>
                                            <InputLabel value={`${field.label} (${field.tag})`} />
                                            {field.isLongText ? (
                                                <textarea
                                                    rows={2}
                                                    value={customValues[field.key] ?? ''}
                                                    onChange={(e) =>
                                                        setCustomValues((prev) => ({ ...prev, [field.key]: e.target.value }))
                                                    }
                                                    className={TEXTAREA_CLASS}
                                                />
                                            ) : (
                                                <TextInput
                                                    value={customValues[field.key] ?? ''}
                                                    onChange={(e) =>
                                                        setCustomValues((prev) => ({ ...prev, [field.key]: e.target.value }))
                                                    }
                                                    className="w-full"
                                                />
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="relative flex shrink-0 items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/75 px-6 py-3.5 dark:border-white/10 dark:bg-white/[0.02]">
                        <SecondaryButton type="button" onClick={onClose}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={saving}>
                            {saving ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan Kwitansi Perjis'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
