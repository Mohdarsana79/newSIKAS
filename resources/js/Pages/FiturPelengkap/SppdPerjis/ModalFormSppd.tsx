import React, { useEffect, useMemo, useState } from 'react';
import { format } from 'date-fns';
import axios from 'axios';
import { Briefcase, CalendarDays, FileText, Plus, Sparkles, Trash2, User, Users, X } from 'lucide-react';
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
    MODAL_SECTION_CLASS,
    MODAL_SECTION_TITLE_CLASS,
    PengikutItem,
    PtkOption,
    SppdItem,
    SppdPerjisDefaults,
    TahunOption,
    TEXTAREA_CLASS,
} from './types';

interface ModalFormSppdProps {
    show: boolean;
    onClose: () => void;
    onSuccess: (message: string) => void;
    editData: SppdItem | null;
    years: TahunOption[];
    defaults: SppdPerjisDefaults | null;
    customTemplates: SpjCustomTemplate[];
    activeCustomTemplate: SpjCustomTemplate | null;
}

export default function ModalFormSppd({
    show,
    onClose,
    onSuccess,
    editData,
    years,
    defaults,
    customTemplates,
    activeCustomTemplate,
}: ModalFormSppdProps) {
    const vroute = useVariantRoute();
    const [saving, setSaving] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const [tahunAnggaran, setTahunAnggaran] = useState<string>('');
    const [bukuKasUmumId, setBukuKasUmumId] = useState<string>('');
    const [bkuOptions, setBkuOptions] = useState<BkuOption[]>([]);
    const [ptkOptions, setPtkOptions] = useState<PtkOption[]>([]);
    const [selectedPtkId, setSelectedPtkId] = useState<string>('');

    const [lembarKe, setLembarKe] = useState('');
    const [kodeNo, setKodeNo] = useState('');
    const [nomorSppd, setNomorSppd] = useState('');

    const [ppkJabatan, setPpkJabatan] = useState('Pejabat Pembuat Komitmen (PPK)');
    const [ppkNama, setPpkNama] = useState('');
    const [ppkNip, setPpkNip] = useState('');

    const [pegawaiNama, setPegawaiNama] = useState('');
    const [pegawaiNip, setPegawaiNip] = useState('');
    const [pegawaiPangkatGolongan, setPegawaiPangkatGolongan] = useState('-');
    const [pegawaiJabatan, setPegawaiJabatan] = useState('');
    const [tingkatBiaya, setTingkatBiaya] = useState('B');

    const [maksudPerjalanan, setMaksudPerjalanan] = useState('');
    const [alatAngkutan, setAlatAngkutan] = useState('Angkutan Darat');
    const [tempatBerangkat, setTempatBerangkat] = useState('');
    const [tempatTujuan, setTempatTujuan] = useState('');
    const [tanggalBerangkat, setTanggalBerangkat] = useState('');
    const [tanggalKembali, setTanggalKembali] = useState('');
    const [lamaPerjalanan, setLamaPerjalanan] = useState<number>(1);
    const [lamaManualEdited, setLamaManualEdited] = useState(false);

    const [pengikut, setPengikut] = useState<PengikutItem[]>([]);
    const [instansiPembebanan, setInstansiPembebanan] = useState('');
    const [akunMak, setAkunMak] = useState('');
    const [keteranganLain, setKeteranganLain] = useState('');

    const [dikeluarkanDi, setDikeluarkanDi] = useState('');
    const [tanggalDikeluarkan, setTanggalDikeluarkan] = useState('');
    const [visumBerangkatJabatan, setVisumBerangkatJabatan] = useState('Kepala / Atasan Langsung');
    const [visumBerangkatNama, setVisumBerangkatNama] = useState('');
    const [visumBerangkatNip, setVisumBerangkatNip] = useState('');
    const [catatanLainVisum, setCatatanLainVisum] = useState('');
    const [perhatianVisum, setPerhatianVisum] = useState('');
    const [customValues, setCustomValues] = useState<Record<string, string>>({});

    const customFormFields = useMemo(
        () => resolveSpjCustomFormVariables(customTemplates, activeCustomTemplate),
        [customTemplates, activeCustomTemplate],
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

    useEffect(() => {
        if (!show) return;
        setErrorMessage(null);
        setLamaManualEdited(false);
        setSelectedPtkId('');

        if (editData) {
            setTahunAnggaran(String(editData.tahun_anggaran));
            setBukuKasUmumId(editData.buku_kas_umum_id ? String(editData.buku_kas_umum_id) : '');
            setLembarKe(editData.lembar_ke || '');
            setKodeNo(editData.kode_no || '');
            setNomorSppd(editData.nomor_sppd || '');
            setPpkJabatan(editData.ppk_jabatan || 'Pejabat Pembuat Komitmen (PPK)');
            setPpkNama(editData.ppk_nama || '');
            setPpkNip(editData.ppk_nip || '');
            setPegawaiNama(editData.pegawai_nama || '');
            setPegawaiNip(editData.pegawai_nip || '');
            setPegawaiPangkatGolongan(editData.pegawai_pangkat_golongan || '-');
            setPegawaiJabatan(editData.pegawai_jabatan || '');
            setTingkatBiaya(editData.tingkat_biaya || 'B');
            setMaksudPerjalanan(editData.maksud_perjalanan || '');
            setAlatAngkutan(editData.alat_angkutan || '');
            setTempatBerangkat(editData.tempat_berangkat || '');
            setTempatTujuan(editData.tempat_tujuan || '');
            setTanggalBerangkat(editData.tanggal_berangkat_raw || '');
            setTanggalKembali(editData.tanggal_kembali_raw || '');
            setLamaPerjalanan(editData.lama_perjalanan || 1);
            setPengikut(Array.isArray(editData.pengikut) ? editData.pengikut : []);
            setInstansiPembebanan(editData.instansi_pembebanan || '');
            setAkunMak(editData.akun_mak || '');
            setKeteranganLain(editData.keterangan_lain || '');
            setDikeluarkanDi(editData.dikeluarkan_di || '');
            setTanggalDikeluarkan(editData.tanggal_dikeluarkan_raw || '');
            setVisumBerangkatJabatan(editData.visum_berangkat_jabatan || 'Kepala / Atasan Langsung');
            setVisumBerangkatNama(editData.visum_berangkat_nama || '');
            setVisumBerangkatNip(editData.visum_berangkat_nip || '');
            setCatatanLainVisum(editData.catatan_lain_visum || '');
            setPerhatianVisum(editData.perhatian_visum || defaults?.perhatian_visum || '');
            setCustomValues({ ...(editData.custom_variables || {}) });
        } else {
            const defaultYear = String(defaults?.tahun_anggaran || years[0]?.id || new Date().getFullYear());
            const today = format(new Date(), 'yyyy-MM-dd');
            setTahunAnggaran(defaultYear);
            setBukuKasUmumId('');
            setLembarKe('');
            setKodeNo('');
            setNomorSppd('');
            setPpkJabatan(defaults?.ppk_jabatan || 'Pejabat Pembuat Komitmen (PPK)');
            setPpkNama(defaults?.ppk_nama || '');
            setPpkNip(defaults?.ppk_nip || '');
            setPegawaiNama('');
            setPegawaiNip('');
            setPegawaiPangkatGolongan('-');
            setPegawaiJabatan('');
            setTingkatBiaya('B');
            setMaksudPerjalanan('');
            setAlatAngkutan('Angkutan Darat');
            setTempatBerangkat(defaults?.tempat_berangkat || '');
            setTempatTujuan('');
            setTanggalBerangkat(today);
            setTanggalKembali(today);
            setLamaPerjalanan(1);
            setPengikut([]);
            setInstansiPembebanan(defaults?.instansi_pembebanan || '');
            setAkunMak('');
            setKeteranganLain('');
            setDikeluarkanDi(defaults?.dikeluarkan_di || '');
            setTanggalDikeluarkan(today);
            setVisumBerangkatJabatan(defaults?.visum_berangkat_jabatan || 'Kepala / Atasan Langsung');
            setVisumBerangkatNama(defaults?.visum_berangkat_nama || defaults?.ppk_nama || '');
            setVisumBerangkatNip(defaults?.visum_berangkat_nip || defaults?.ppk_nip || '');
            setCatatanLainVisum('');
            setPerhatianVisum(defaults?.perhatian_visum || '');
            setCustomValues({});
        }
    }, [show, editData, defaults, years]);

    useEffect(() => {
        if (!show || !tahunAnggaran) return;
        let cancelled = false;
        Promise.all([
            axios.get(vroute('api.sppd-perjis.bku-options'), { params: { tahun: tahunAnggaran } }),
            axios.get(vroute('api.sppd-perjis.ptk-options'), { params: { tahun: tahunAnggaran } }),
        ])
            .then(([bkuRes, ptkRes]) => {
                if (cancelled) return;
                if (bkuRes.data?.success) setBkuOptions(bkuRes.data.data || []);
                if (ptkRes.data?.success) setPtkOptions(ptkRes.data.data || []);
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [show, tahunAnggaran]);

    useEffect(() => {
        if (!show || lamaManualEdited || !tanggalBerangkat || !tanggalKembali) return;
        setLamaPerjalanan(calculateInclusiveDays(tanggalBerangkat, tanggalKembali));
    }, [show, tanggalBerangkat, tanggalKembali, lamaManualEdited]);

    const handleSelectBku = (bkuIdStr: string) => {
        setBukuKasUmumId(bkuIdStr);
        const found = bkuOptions.find((b) => String(b.id) === bkuIdStr);
        if (!found) return;

        const makParts = [found.kode_sub_kegiatan, found.kode_rekening].filter(Boolean);
        if (makParts.length > 0) {
            setAkunMak(makParts.join(' / '));
        }
        if (!maksudPerjalanan && found.uraian) {
            setMaksudPerjalanan(found.uraian);
        }
    };

    const handleSelectPtk = (ptkIdStr: string) => {
        setSelectedPtkId(ptkIdStr);
        const found = ptkOptions.find((p) => String(p.id) === ptkIdStr);
        if (!found) return;
        setPegawaiNama(found.nama);
        setPegawaiNip(found.nip_nuptk || '');
        setPegawaiJabatan(found.jabatan || '');
    };

    const addPengikutRow = () => {
        setPengikut((prev) => [...prev, { nama: '', tanggal_lahir: '', keterangan: '' }]);
    };

    const updatePengikutRow = (index: number, field: keyof PengikutItem, value: string) => {
        setPengikut((prev) => prev.map((row, idx) => (idx === index ? { ...row, [field]: value } : row)));
    };

    const removePengikutRow = (index: number) => {
        setPengikut((prev) => prev.filter((_, idx) => idx !== index));
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setErrorMessage(null);

        const payload = {
            tahun_anggaran: Number(tahunAnggaran),
            buku_kas_umum_id: bukuKasUmumId ? Number(bukuKasUmumId) : null,
            lembar_ke: lembarKe || null,
            kode_no: kodeNo || null,
            nomor_sppd: nomorSppd,
            ppk_jabatan: ppkJabatan,
            ppk_nama: ppkNama,
            ppk_nip: ppkNip || null,
            pegawai_nama: pegawaiNama,
            pegawai_nip: pegawaiNip || null,
            pegawai_pangkat_golongan: pegawaiPangkatGolongan || '-',
            pegawai_jabatan: pegawaiJabatan || null,
            tingkat_biaya: tingkatBiaya || null,
            maksud_perjalanan: maksudPerjalanan,
            alat_angkutan: alatAngkutan || null,
            tempat_berangkat: tempatBerangkat,
            tempat_tujuan: tempatTujuan,
            tanggal_berangkat: tanggalBerangkat,
            tanggal_kembali: tanggalKembali,
            lama_perjalanan: Number(lamaPerjalanan) || 1,
            pengikut,
            instansi_pembebanan: instansiPembebanan || null,
            akun_mak: akunMak || null,
            keterangan_lain: keteranganLain || null,
            dikeluarkan_di: dikeluarkanDi || null,
            tanggal_dikeluarkan: tanggalDikeluarkan || null,
            visum_berangkat_jabatan: visumBerangkatJabatan || null,
            visum_berangkat_nama: visumBerangkatNama || null,
            visum_berangkat_nip: visumBerangkatNip || null,
            catatan_lain_visum: catatanLainVisum || null,
            perhatian_visum: perhatianVisum || null,
            custom_variables: customValues,
        };

        try {
            const res = editData
                ? await axios.put(vroute('sppd.update', { id: editData.id }), payload)
                : await axios.post(vroute('sppd.store'), payload);

            if (res.data?.success) {
                onSuccess(res.data.message || 'SPPD berhasil disimpan.');
                onClose();
            } else {
                setErrorMessage(res.data?.message || 'Gagal menyimpan SPPD.');
            }
        } catch (err: any) {
            setErrorMessage(err.response?.data?.message || 'Terjadi kesalahan saat menyimpan SPPD.');
        } finally {
            setSaving(false);
        }
    };

    const isEditing = Boolean(editData);

    return (
        <Modal
            show={show}
            onClose={onClose}
            maxWidth="6xl"
            ariaLabelledBy="sppd-form-modal-title"
            ariaDescribedBy="sppd-form-modal-desc"
        >
            <div className="relative flex h-[calc(100dvh-2rem)] flex-col overflow-clip rounded-[26px] bg-white shadow-card-light sm:h-[calc(100dvh-3rem)] lg:h-[calc(125vh-4rem)] dark:bg-[#15131F] dark:shadow-card-dark">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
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

                <div className="relative flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-6 py-4 dark:border-white/10">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <IconTile tone={isEditing ? 'amber' : 'lime'} size="md">
                            <FileText />
                        </IconTile>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="sppd-form-modal-title"
                                    className="text-[15.5px] font-extrabold tracking-tight text-slate-900 dark:text-white"
                                >
                                    {isEditing ? 'Edit SPPD' : 'Buat SPPD Baru'}
                                </h2>
                                <StatusBadge tone={isEditing ? 'warning' : 'lime'} dot={false}>
                                    {isEditing ? 'Mode Ubah' : 'Baru'}
                                </StatusBadge>
                            </div>
                            <p
                                id="sppd-form-modal-desc"
                                className="mt-0.5 text-[11px] font-medium text-slate-400 dark:text-slate-500"
                            >
                                Surat Perintah Perjalanan Dinas (Halaman 1 Formulir Poin 1–10 &amp; Halaman 2 Visum).
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-500 dark:hover:bg-white/10 dark:hover:text-white"
                        aria-label="Tutup modal SPPD"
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
                                <Briefcase className="h-3.5 w-3.5 text-brand-500 dark:text-brand-300" />
                                <span className={MODAL_SECTION_TITLE_CLASS}>
                                    1. Identitas Surat, Referensi BKU (Opsional) &amp; Pejabat Pembuat Komitmen
                                </span>
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <InputLabel htmlFor="sppd-tahun" value="Tahun Anggaran" required />
                                    <div className="mt-1.5">
                                        <NeoSelect
                                            inputId="sppd-tahun"
                                            options={tahunSelectOptions}
                                            value={tahunAnggaran}
                                            onChange={(val) => setTahunAnggaran(val || tahunAnggaran)}
                                            isSearchable={false}
                                        />
                                    </div>
                                </div>
                                <div className="sm:col-span-2 lg:col-span-3">
                                    <InputLabel htmlFor="sppd-bku" value="Hubungkan Transaksi BKU (Opsional — Autofill MAK)" />
                                    <div className="mt-1.5">
                                        <NeoSelect
                                            inputId="sppd-bku"
                                            options={bkuSelectOptions}
                                            value={bukuKasUmumId}
                                            onChange={handleSelectBku}
                                            isSearchable
                                            isClearable
                                            autoWidthMenu
                                            menuMaxWidth={760}
                                            tableColumns={BKU_TABLE_COLUMNS}
                                            placeholder="Cari transaksi BKU atau biarkan kosong untuk isi manual..."
                                        />
                                    </div>
                                </div>

                                <div className="lg:col-span-2">
                                    <InputLabel htmlFor="sppd-nomor" value="Nomor SPPD" required />
                                    <TextInput
                                        id="sppd-nomor"
                                        value={nomorSppd}
                                        onChange={(e) => setNomorSppd(e.target.value)}
                                        placeholder="Mis. 800.1.11.1/749/Disdikbud"
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-lembar" value="Lembar ke" />
                                    <TextInput
                                        id="sppd-lembar"
                                        value={lembarKe}
                                        onChange={(e) => setLembarKe(e.target.value)}
                                        placeholder="Opsional"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-kode-no" value="Kode No." />
                                    <TextInput
                                        id="sppd-kode-no"
                                        value={kodeNo}
                                        onChange={(e) => setKodeNo(e.target.value)}
                                        placeholder="Opsional"
                                        className="w-full"
                                    />
                                </div>

                                <div>
                                    <InputLabel htmlFor="sppd-ppk-jabatan" value="Jabatan PPK / KPA" />
                                    <TextInput
                                        id="sppd-ppk-jabatan"
                                        value={ppkJabatan}
                                        onChange={(e) => setPpkJabatan(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div className="lg:col-span-2">
                                    <InputLabel htmlFor="sppd-ppk-nama" value="Nama PPK / Kepala Sekolah" required />
                                    <TextInput
                                        id="sppd-ppk-nama"
                                        value={ppkNama}
                                        onChange={(e) => setPpkNama(e.target.value)}
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-ppk-nip" value="NIP PPK" />
                                    <TextInput
                                        id="sppd-ppk-nip"
                                        value={ppkNip}
                                        onChange={(e) => setPpkNip(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex flex-col gap-2 border-b border-slate-200/70 pb-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <User className="h-3.5 w-3.5 text-emerald-500 dark:text-emerald-300" />
                                    <span className={MODAL_SECTION_TITLE_CLASS}>
                                        2. Pegawai yang Melaksanakan Perjalanan Dinas
                                    </span>
                                </div>
                                {ptkOptions.length > 0 && (
                                    <div className="w-full sm:w-72">
                                        <NeoSelect
                                            inputId="sppd-ptk-autofill"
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

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="sppd-pegawai-nama" value="Nama Lengkap & Gelar" required />
                                    <TextInput
                                        id="sppd-pegawai-nama"
                                        value={pegawaiNama}
                                        onChange={(e) => setPegawaiNama(e.target.value)}
                                        placeholder="Nama pegawai"
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-pegawai-nip" value="NIP / NUPTK / NIY" />
                                    <TextInput
                                        id="sppd-pegawai-nip"
                                        value={pegawaiNip}
                                        onChange={(e) => setPegawaiNip(e.target.value)}
                                        placeholder="-"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-pegawai-pangkat" value="Pangkat dan Golongan" />
                                    <TextInput
                                        id="sppd-pegawai-pangkat"
                                        value={pegawaiPangkatGolongan}
                                        onChange={(e) => setPegawaiPangkatGolongan(e.target.value)}
                                        placeholder="Pembina / IV.a atau -"
                                        className="w-full"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <InputLabel htmlFor="sppd-pegawai-jabatan" value="Jabatan / Instansi" />
                                    <TextInput
                                        id="sppd-pegawai-jabatan"
                                        value={pegawaiJabatan}
                                        onChange={(e) => setPegawaiJabatan(e.target.value)}
                                        placeholder="Mis. Kepala Sekolah / Guru"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-tingkat" value="Tingkat Biaya Perjalanan Dinas" />
                                    <TextInput
                                        id="sppd-tingkat"
                                        value={tingkatBiaya}
                                        onChange={(e) => setTingkatBiaya(e.target.value)}
                                        placeholder="Tingkat A / B / C"
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex items-center gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <CalendarDays className="h-3.5 w-3.5 text-sky-500 dark:text-sky-300" />
                                <span className={MODAL_SECTION_TITLE_CLASS}>
                                    3. Maksud Perjalanan, Rute &amp; Jadwal
                                </span>
                            </div>

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="sm:col-span-2 lg:col-span-3">
                                    <InputLabel htmlFor="sppd-maksud" value="Maksud Perjalanan Dinas" required />
                                    <textarea
                                        id="sppd-maksud"
                                        rows={2}
                                        value={maksudPerjalanan}
                                        onChange={(e) => setMaksudPerjalanan(e.target.value)}
                                        placeholder="Uraian tujuan kegiatan perjalanan dinas sesuai Surat Tugas..."
                                        className={TEXTAREA_CLASS}
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-angkutan" value="Alat Angkutan" />
                                    <TextInput
                                        id="sppd-angkutan"
                                        value={alatAngkutan}
                                        onChange={(e) => setAlatAngkutan(e.target.value)}
                                        placeholder="Udara / Darat / Laut"
                                        className="w-full"
                                    />
                                </div>

                                <div>
                                    <InputLabel htmlFor="sppd-berangkat" value="Tempat Berangkat" required />
                                    <TextInput
                                        id="sppd-berangkat"
                                        value={tempatBerangkat}
                                        onChange={(e) => setTempatBerangkat(e.target.value)}
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-tujuan" value="Tempat Tujuan" required />
                                    <TextInput
                                        id="sppd-tujuan"
                                        value={tempatTujuan}
                                        onChange={(e) => setTempatTujuan(e.target.value)}
                                        placeholder="Kota / Instansi tujuan"
                                        className="w-full"
                                        required
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-tgl-berangkat" value="Tanggal Berangkat" required />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="sppd-tgl-berangkat"
                                            value={tanggalBerangkat}
                                            displayFormat="dd/MM/yyyy"
                                            onChange={(date) => {
                                                setTanggalBerangkat(date ? format(date, 'yyyy-MM-dd') : '');
                                                setLamaManualEdited(false);
                                            }}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-tgl-kembali" value="Tanggal Kembali" required />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="sppd-tgl-kembali"
                                            value={tanggalKembali}
                                            minDate={parseYmdDate(tanggalBerangkat)}
                                            displayFormat="dd/MM/yyyy"
                                            onChange={(date) => {
                                                setTanggalKembali(date ? format(date, 'yyyy-MM-dd') : '');
                                                setLamaManualEdited(false);
                                            }}
                                        />
                                    </div>
                                </div>

                                <div>
                                    <InputLabel htmlFor="sppd-lama" value="Lama Perjalanan (Hari)" />
                                    <TextInput
                                        id="sppd-lama"
                                        type="number"
                                        min={1}
                                        max={366}
                                        value={String(lamaPerjalanan)}
                                        onChange={(e) => {
                                            setLamaManualEdited(true);
                                            setLamaPerjalanan(Math.max(1, Number(e.target.value) || 1));
                                        }}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-instansi" value="Instansi Pembebanan" />
                                    <TextInput
                                        id="sppd-instansi"
                                        value={instansiPembebanan}
                                        onChange={(e) => setInstansiPembebanan(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-mak" value="Akun / MAK" />
                                    <TextInput
                                        id="sppd-mak"
                                        value={akunMak}
                                        onChange={(e) => setAkunMak(e.target.value)}
                                        placeholder="Kode kegiatan / rekening"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-ket-lain" value="Keterangan Lain (No. Surat Tugas)" />
                                    <TextInput
                                        id="sppd-ket-lain"
                                        value={keteranganLain}
                                        onChange={(e) => setKeteranganLain(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className={cn(MODAL_SECTION_CLASS, 'space-y-4')}>
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/70 pb-2.5 dark:border-white/10">
                                <div className="flex items-center gap-2">
                                    <Users className="h-3.5 w-3.5 text-violet-500 dark:text-violet-300" />
                                    <span className={MODAL_SECTION_TITLE_CLASS}>
                                        4. Pengikut (Poin 8) &amp; Pengesahan / Visum (Hal. 2)
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={addPengikutRow}
                                    className="inline-flex items-center gap-1 rounded-xl bg-lime-400 px-3 py-1.5 text-[11px] font-extrabold text-slate-950 shadow-sm transition hover:bg-lime-300"
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    Tambah Pengikut
                                </button>
                            </div>

                            {pengikut.length > 0 && (
                                <div className="space-y-2 rounded-2xl border border-slate-200/70 bg-white p-3 dark:border-white/10 dark:bg-white/[0.02]">
                                    {pengikut.map((row, idx) => (
                                        <div key={idx} className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                            <div className="sm:col-span-5">
                                                <TextInput
                                                    value={row.nama}
                                                    onChange={(e) => updatePengikutRow(idx, 'nama', e.target.value)}
                                                    placeholder={`Nama Pengikut ${idx + 1}`}
                                                    className="mt-0 w-full"
                                                />
                                            </div>
                                            <div className="sm:col-span-3">
                                                <TextInput
                                                    value={row.tanggal_lahir}
                                                    onChange={(e) => updatePengikutRow(idx, 'tanggal_lahir', e.target.value)}
                                                    placeholder="Tgl Lahir (DD-MM-YYYY)"
                                                    className="mt-0 w-full"
                                                />
                                            </div>
                                            <div className="sm:col-span-3">
                                                <TextInput
                                                    value={row.keterangan}
                                                    onChange={(e) => updatePengikutRow(idx, 'keterangan', e.target.value)}
                                                    placeholder="Jabatan / Keterangan"
                                                    className="mt-0 w-full"
                                                />
                                            </div>
                                            <div className="flex items-center justify-end sm:col-span-1">
                                                <button
                                                    type="button"
                                                    onClick={() => removePengikutRow(idx)}
                                                    className="inline-flex h-9 w-9 items-center justify-center rounded-xl text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-500/15"
                                                    title="Hapus pengikut"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}

                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <InputLabel htmlFor="sppd-dikeluarkan-di" value="Dikeluarkan di" />
                                    <TextInput
                                        id="sppd-dikeluarkan-di"
                                        value={dikeluarkanDi}
                                        onChange={(e) => setDikeluarkanDi(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-tgl-dikeluarkan" value="Tanggal Dikeluarkan" />
                                    <div className="mt-1.5">
                                        <DatePicker
                                            id="sppd-tgl-dikeluarkan"
                                            value={tanggalDikeluarkan}
                                            displayFormat="dd/MM/yyyy"
                                            clearable
                                            onChange={(date) => setTanggalDikeluarkan(date ? format(date, 'yyyy-MM-dd') : '')}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-visum-jab" value="Jabatan Visum Blok I (Berangkat)" />
                                    <TextInput
                                        id="sppd-visum-jab"
                                        value={visumBerangkatJabatan}
                                        onChange={(e) => setVisumBerangkatJabatan(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-visum-nama" value="Nama Atasan Visum Blok I" />
                                    <TextInput
                                        id="sppd-visum-nama"
                                        value={visumBerangkatNama}
                                        onChange={(e) => setVisumBerangkatNama(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-visum-nip" value="NIP Atasan Visum Blok I" />
                                    <TextInput
                                        id="sppd-visum-nip"
                                        value={visumBerangkatNip}
                                        onChange={(e) => setVisumBerangkatNip(e.target.value)}
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <InputLabel htmlFor="sppd-catatan-visum" value="Catatan Lain-Lain Visum (Blok VI)" />
                                    <TextInput
                                        id="sppd-catatan-visum"
                                        value={catatanLainVisum}
                                        onChange={(e) => setCatatanLainVisum(e.target.value)}
                                        className="w-full"
                                    />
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
                            {saving ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan SPPD'}
                        </PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
