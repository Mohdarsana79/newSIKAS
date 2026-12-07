import DangerButton from '@/Components/DangerButton';
import InputLabel from '@/Components/InputLabel';
import MobileDokumenBkuView from '@/Components/Mobile/MobileDokumenBkuView';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import ModernMonthSelector from '@/Components/Rkas/ModernMonthSelector';
import SearchableSelect from '@/Components/SearchableSelect';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import Surface from '@/Components/ui/Surface';
import { router, useForm } from '@inertiajs/react';
import usePermission from '@/Hooks/usePermission';
import axios from 'axios';
import React, { useEffect, useState } from 'react';

interface Dokumen {
    id: number;
    buku_kas_umum_id?: number;
    nama_dokumen: string;
    link_drive: string;
}

interface BukuKasUmum {
    id: number;
    uraian: string;
    uraian_opsional?: string | null;
    tanggal_transaksi: string;
    dokumen: Dokumen | null;
}

export interface DokumenBkuTabProps {
    variantKey: 'reguler' | 'silpa' | 'kinerja' | 'kinerja_silpa' | 'bosda';
    penganggarans: { id: number; tahun_anggaran: string }[];
    penganggaranFk: string;
    bkuFk: string;
    apiRouteName: string;
    storeRouteName: string;
    destroyRouteName: string;
}

const MONTHS = [
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

/**
 * Konten Dokumen BKU terpadu untuk 4 varian BOSP (Desktop Neo-Bento + Android Neo-Bento).
 */
export default function DokumenBkuTab({
    variantKey,
    penganggarans,
    penganggaranFk,
    bkuFk,
    apiRouteName,
    storeRouteName,
    destroyRouteName,
}: DokumenBkuTabProps) {
    const { canWrite: canWriteModule } = usePermission();
    const canWrite = canWriteModule('dokumen');
    const [selectedTahun, setSelectedTahun] = useState<string>('');
    const [selectedBulan, setSelectedBulan] = useState<string>('');
    const [search, setSearch] = useState('');
    const [bkuList, setBkuList] = useState<BukuKasUmum[]>([]);
    const [pagination, setPagination] = useState<any>(null);
    const [loading, setLoading] = useState(false);

    const [isModalOpen, setIsModalOpen] = useState(false);
    const [selectedBku, setSelectedBku] = useState<BukuKasUmum | null>(null);

    const { data, setData, post, processing, errors, reset } = useForm<Record<string, string>>({
        [penganggaranFk]: '',
        [bkuFk]: '',
        nama_dokumen: '',
        link_drive: '',
    });

    useEffect(() => {
        if (selectedTahun && selectedBulan) {
            fetchData();
        } else {
            setBkuList([]);
            setPagination(null);
        }
    }, [selectedTahun, selectedBulan, search]);

    const fetchData = async (page = 1) => {
        setLoading(true);
        try {
            const response = await axios.get(route(apiRouteName), {
                params: {
                    [penganggaranFk]: selectedTahun,
                    bulan: selectedBulan,
                    search,
                    page,
                },
            });
            setBkuList(response.data.data);
            setPagination(response.data);
        } catch (error) {
            console.error('Error fetching data:', error);
        } finally {
            setLoading(false);
        }
    };

    const handlePageChange = (url: string) => {
        if (url) {
            const urlObj = new URL(url);
            const page = urlObj.searchParams.get('page');
            if (page) {
                fetchData(parseInt(page, 10));
            }
        }
    };

    const openAddModal = (bku: BukuKasUmum) => {
        if (!canWrite) return;
        setSelectedBku(bku);
        setData({
            [penganggaranFk]: selectedTahun,
            [bkuFk]: bku.id.toString(),
            nama_dokumen: '',
            link_drive: '',
        });
        setIsModalOpen(true);
    };

    const closeModal = () => {
        setIsModalOpen(false);
        reset();
        setSelectedBku(null);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!canWrite) return;
        post(route(storeRouteName), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
                fetchData(pagination?.current_page || 1);
            },
        });
    };

    const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
    const [deleteId, setDeleteId] = useState<number | null>(null);

    const openDeleteModal = (id: number) => {
        if (!canWrite) return;
        setDeleteId(id);
        setIsDeleteModalOpen(true);
    };

    const closeDeleteModal = () => {
        setIsDeleteModalOpen(false);
        setDeleteId(null);
    };

    const confirmDelete = () => {
        if (!canWrite) return;
        if (deleteId) {
            router.delete(route(destroyRouteName, deleteId), {
                onSuccess: () => {
                    closeDeleteModal();
                    fetchData(pagination?.current_page || 1);
                },
            });
        }
    };

    const selectedMonthLabel = MONTHS.find((m) => m.value === String(selectedBulan))?.label ?? '';

    return (
        <>
            {/* Tampilan Android Neo-Bento (< md) */}
            <MobileDokumenBkuView
                variantKey={variantKey}
                penganggarans={penganggarans}
                selectedTahun={selectedTahun}
                onChangeTahun={(tahunId) => {
                    setSelectedTahun(tahunId);
                    setSelectedBulan('');
                }}
                selectedBulan={selectedBulan}
                onChangeBulan={setSelectedBulan}
                search={search}
                onChangeSearch={setSearch}
                bkuList={bkuList}
                pagination={pagination}
                loading={loading}
                onPageChange={handlePageChange}
                onOpenAddModal={openAddModal}
                onOpenDeleteModal={openDeleteModal}
                canWrite={canWrite}
            />

            {/* Tampilan Desktop Neo-Bento (>= md) */}
            <div className="hidden space-y-4 md:block">
                <div className="relative z-20 animate-rise" style={{ animationDelay: '60ms' }}>
                    <Surface padding="sm" overflowVisible>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <InputLabel value="Tahun Anggaran" />
                                <SearchableSelect
                                    value={selectedTahun}
                                    onChange={(value) => {
                                        setSelectedTahun(value.toString());
                                        setSelectedBulan('');
                                    }}
                                    options={penganggarans}
                                    searchFields={['tahun_anggaran']}
                                    displayColumns={[{ header: 'Tahun Anggaran', field: 'tahun_anggaran' }]}
                                    placeholder="Pilih Tahun Anggaran"
                                    labelRenderer={(option) => option.tahun_anggaran}
                                />
                            </div>

                            <div>
                                <InputLabel value="Bulan" />
                                <div className="mt-1">
                                    <ModernMonthSelector
                                        sheetTitle="Pilih Bulan Dokumen BKU"
                                        value={selectedMonthLabel || 'Pilih Bulan'}
                                        disabled={!selectedTahun}
                                        loading={loading}
                                        onChange={(titleMonth) => {
                                            const found = MONTHS.find(
                                                (m) => m.label.toLowerCase() === titleMonth.toLowerCase(),
                                            );
                                            if (found) setSelectedBulan(found.value);
                                        }}
                                        className="w-full"
                                    />
                                </div>
                            </div>

                            <div>
                                <InputLabel value="Cari Data" />
                                <div className="relative">
                                    <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                                        <svg
                                            className="h-3.5 w-3.5 text-slate-400 dark:text-slate-500"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth={2.2}
                                            strokeLinecap="round"
                                        >
                                            <circle cx="11" cy="11" r="7" />
                                            <path d="m21 21-4.3-4.3" />
                                        </svg>
                                    </div>
                                    <TextInput
                                        type="text"
                                        className="pl-9"
                                        placeholder="Cari Uraian..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                    />
                                </div>
                            </div>
                        </div>
                    </Surface>
                </div>

                {/* Table */}
                <div className="animate-rise" style={{ animationDelay: '120ms' }}>
                    <DataTable
                        title="Daftar Transaksi"
                        icon={
                            <IconTile tone="sky" size="sm">
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth={2}
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <path d="M4 7h16M4 12h16M4 17h10" />
                                </svg>
                            </IconTile>
                        }
                        contentClassName="px-3 pb-1 sm:px-4"
                        footer={
                            pagination &&
                            pagination.links &&
                            pagination.links.length > 3 && (
                                <div className="flex flex-1 flex-wrap items-center justify-between gap-3">
                                    <p className="text-[10.5px] font-semibold text-slate-400 dark:text-slate-500">
                                        Menampilkan{' '}
                                        <span className="text-sikas-num font-extrabold text-slate-700 dark:text-slate-200">
                                            {pagination.from || 0}
                                        </span>{' '}
                                        sampai{' '}
                                        <span className="text-sikas-num font-extrabold text-slate-700 dark:text-slate-200">
                                            {pagination.to || 0}
                                        </span>{' '}
                                        dari{' '}
                                        <span className="text-sikas-num font-extrabold text-slate-700 dark:text-slate-200">
                                            {pagination.total}
                                        </span>{' '}
                                        hasil
                                    </p>
                                    <nav className="inline-flex items-center gap-1" aria-label="Pagination">
                                        {pagination.links.map((link: any, index: number) => {
                                            const label = link.label
                                                .replace('&laquo; Previous', 'Sebelumnya')
                                                .replace('Next &raquo;', 'Selanjutnya');

                                            return (
                                                <button
                                                    key={index}
                                                    onClick={() => handlePageChange(link.url)}
                                                    disabled={!link.url || link.active}
                                                    className={`inline-flex h-7 min-w-[28px] items-center justify-center rounded-xl px-2 text-[10px] text-sikas-num transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-50 ${
                                                        link.active
                                                            ? 'bg-lime-400 font-extrabold text-slate-950 shadow-lime'
                                                            : 'font-bold text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white'
                                                    }`}
                                                    dangerouslySetInnerHTML={{ __html: label }}
                                                />
                                            );
                                        })}
                                    </nav>
                                </div>
                            )
                        }
                    >
                        <div className="bento-table-wrapper" style={{ overflowX: 'auto' }}>
                            <table className="w-full min-w-[640px]">
                                <thead>
                                    <tr>
                                        <th className="text-left">No</th>
                                        <th className="text-left">Buku Kas (Uraian)</th>
                                        <th className="text-left">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {loading ? (
                                        <tr>
                                            <td colSpan={3}>
                                                <div className="flex items-center justify-center gap-2 py-6">
                                                    <span className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-slate-200 border-t-slate-400 dark:border-white/10 dark:border-t-lime-400" />
                                                    Loading...
                                                </div>
                                            </td>
                                        </tr>
                                    ) : bkuList.length === 0 ? (
                                        <tr>
                                            <td colSpan={3}>
                                                <EmptyState
                                                    icon={
                                                        <svg
                                                            className="h-6 w-6"
                                                            viewBox="0 0 24 24"
                                                            fill="none"
                                                            stroke="currentColor"
                                                            strokeWidth={2}
                                                            strokeLinecap="round"
                                                            strokeLinejoin="round"
                                                        >
                                                            <path d="M4 7h16M4 12h16M4 17h10" />
                                                        </svg>
                                                    }
                                                    title={
                                                        !selectedTahun || !selectedBulan
                                                            ? 'Silahkan pilih Tahun Anggaran dan Bulan terlebih dahulu'
                                                            : 'Tidak ada data ditemukan'
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ) : (
                                        bkuList.map((item, index) => (
                                            <tr key={item.id}>
                                                <td>
                                                    <span className="text-sikas-num text-slate-400 dark:text-slate-500">
                                                        {(pagination?.from || 1) + index}
                                                    </span>
                                                </td>
                                                <td>
                                                    <div className="text-[12px] font-semibold text-slate-900 dark:text-white">
                                                        {item.uraian_opsional || item.uraian}
                                                        {item.dokumen && (
                                                            <div className="mt-1 flex items-center gap-1.5 text-[9.5px] font-extrabold text-brand-600 dark:text-brand-300">
                                                                <span className="inline-flex h-4 w-4 items-center justify-center rounded-md bg-pastel-lavender dark:bg-brand-500/15">
                                                                    <svg
                                                                        className="h-2.5 w-2.5"
                                                                        viewBox="0 0 24 24"
                                                                        fill="none"
                                                                        stroke="currentColor"
                                                                        strokeWidth={2.5}
                                                                        strokeLinecap="round"
                                                                        strokeLinejoin="round"
                                                                    >
                                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                                        <path d="M14 2v6h6" />
                                                                    </svg>
                                                                </span>
                                                                Dokumen: {item.dokumen.nama_dokumen}
                                                            </div>
                                                        )}
                                                    </div>
                                                </td>
                                                <td>
                                                    <div className="flex items-center gap-1.5">
                                                        {item.dokumen ? (
                                                            <>
                                                                <a
                                                                    href={item.dokumen.link_drive}
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="inline-flex items-center gap-1 rounded-xl bg-pastel-mint px-2.5 py-1.5 text-[9.5px] font-extrabold text-mint ring-1 ring-mint/15 transition hover:-translate-y-0.5 hover:bg-mint/15 dark:bg-mint/10 dark:text-mint dark:ring-mint/20 dark:hover:bg-mint/20"
                                                                >
                                                                    Lihat
                                                                </a>
                                                                {canWrite && (
                                                                    <button
                                                                        onClick={() => openDeleteModal(item.dokumen!.id)}
                                                                        className="inline-flex items-center gap-1 rounded-xl bg-pastel-rose px-2.5 py-1.5 text-[9.5px] font-extrabold text-rose-500 ring-1 ring-rose-500/15 transition hover:-translate-y-0.5 hover:bg-rose-500/15 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-400/20 dark:hover:bg-rose-500/20"
                                                                    >
                                                                        Hapus
                                                                    </button>
                                                                )}
                                                            </>
                                                        ) : (
                                                            canWrite && (item.uraian_opsional || item.uraian) ? (
                                                                <button
                                                                    onClick={() => openAddModal(item)}
                                                                    className="inline-flex items-center gap-1 rounded-xl bg-lime-400 px-2.5 py-1.5 text-[9.5px] font-extrabold text-slate-950 shadow-lime transition hover:-translate-y-0.5 hover:bg-lime-300 dark:bg-lime-400 dark:text-slate-950"
                                                                >
                                                                    Tambah
                                                                </button>
                                                            ) : (
                                                                <span className="text-[11px] font-medium text-slate-400 dark:text-slate-500">-</span>
                                                            )
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </DataTable>
                </div>
            </div>

            {/* Modal Tambah Dokumen (Neo-Bento Desktop & Android Bottom Sheet) */}
            {canWrite && (
            <Modal show={isModalOpen} onClose={closeModal} maxWidth="lg">
                <div className="flex flex-col">
                    <div className="flex items-start gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-white/10 sm:px-5 sm:py-4">
                        <IconTile tone="violet" size="lg" className="shrink-0">
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth={2}
                                strokeLinecap="round"
                                strokeLinejoin="round"
                            >
                                <path d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </IconTile>
                        <div className="min-w-0 flex-1">
                            <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Tambah Dokumen
                            </h2>
                            <p className="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Lengkapi detail dokumen tautan Google Drive untuk transaksi ini.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={closeModal}
                            aria-label="Tutup"
                            className="sikas-icon-btn h-8 w-8 shrink-0"
                        >
                            <svg
                                className="h-4 w-4"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth={2}
                                strokeLinecap="round"
                            >
                                <path d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form onSubmit={handleSubmit}>
                        <div className="space-y-4 px-4 py-4 sm:px-5">
                            <div className="rounded-2xl bg-slate-50 p-3.5 ring-1 ring-slate-100 dark:bg-white/[0.04] dark:ring-white/10">
                                <div className="text-[10px] font-extrabold uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
                                    Uraian Transaksi
                                </div>
                                <div className="mt-1 text-[13px] font-bold leading-relaxed text-slate-900 dark:text-white">
                                    {selectedBku?.uraian_opsional || selectedBku?.uraian}
                                </div>
                            </div>

                            <div className="space-y-3.5">
                                <div>
                                    <InputLabel htmlFor="nama_dokumen" value="Nama Dokumen" />
                                    <TextInput
                                        id="nama_dokumen"
                                        type="text"
                                        className="mt-1 min-h-[44px] !rounded-2xl sm:min-h-[40px]"
                                        value={data.nama_dokumen}
                                        onChange={(e) => setData('nama_dokumen', e.target.value)}
                                        required
                                        placeholder="Contoh: Bukti Pembayaran / Nota Dinas"
                                    />
                                    {errors.nama_dokumen && (
                                        <div className="mt-1.5 text-[11px] font-semibold text-rose-500 dark:text-rose-400">
                                            {errors.nama_dokumen}
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <InputLabel htmlFor="link_drive" value="Link Drive Dokumen" />
                                    <div className="relative mt-1">
                                        <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                                            <span className="text-slate-400 dark:text-slate-500">
                                                <svg
                                                    className="h-4 w-4"
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    strokeWidth={2}
                                                    strokeLinecap="round"
                                                >
                                                    <path d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                                </svg>
                                            </span>
                                        </div>
                                        <TextInput
                                            id="link_drive"
                                            type="url"
                                            className="min-h-[44px] !rounded-2xl pl-9 sm:min-h-[40px]"
                                            value={data.link_drive}
                                            onChange={(e) => setData('link_drive', e.target.value)}
                                            required
                                            placeholder="https://drive.google.com/..."
                                        />
                                    </div>
                                    {errors.link_drive && (
                                        <div className="mt-1.5 text-[11px] font-semibold text-rose-500 dark:text-rose-400">
                                            {errors.link_drive}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center gap-2.5 border-t border-slate-100 px-4 py-3.5 dark:border-white/10 sm:justify-end sm:px-5">
                            <SecondaryButton
                                type="button"
                                onClick={closeModal}
                                disabled={processing}
                                className="min-h-[44px] flex-1 justify-center sm:min-h-0 sm:flex-none"
                            >
                                Batal
                            </SecondaryButton>
                            <PrimaryButton
                                type="submit"
                                disabled={processing}
                                className="min-h-[44px] flex-[1.4] justify-center sm:min-h-0 sm:flex-none"
                            >
                                {processing ? 'Menyimpan...' : 'Simpan Dokumen'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
            )}

            {/* Delete Confirmation Modal */}
            {canWrite && (
            <Modal show={isDeleteModalOpen} onClose={closeDeleteModal} maxWidth="md">
                <div className="flex flex-col">
                    <div className="flex items-start gap-3 px-4 pt-5 sm:px-5">
                        <IconTile tone="rose" size="lg" className="shrink-0">
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth={2}
                                strokeLinecap="round"
                                strokeLinejoin="round"
                            >
                                <path d="M3 6h18M8 6V4a1 1 0 011-1h6a1 1 0 011 1v2m-9 0v14a2 2 0 002 2h6a2 2 0 002-2V6" />
                                <path d="M10 11v6M14 11v6" />
                            </svg>
                        </IconTile>
                        <div className="min-w-0 flex-1">
                            <h2 className="text-[15px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Konfirmasi Hapus
                            </h2>
                            <p className="mt-1 text-[12px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                Apakah Anda yakin ingin menghapus tautan dokumen ini? Tindakan ini tidak dapat dibatalkan.
                            </p>
                        </div>
                    </div>
                    <div className="mt-5 flex items-center gap-2.5 border-t border-slate-100 px-4 py-3.5 dark:border-white/10 sm:justify-end sm:px-5">
                        <SecondaryButton
                            type="button"
                            onClick={closeDeleteModal}
                            className="min-h-[44px] flex-1 justify-center sm:min-h-0 sm:flex-none"
                        >
                            Batal
                        </SecondaryButton>
                        <DangerButton
                            type="button"
                            onClick={confirmDelete}
                            className="min-h-[44px] flex-[1.4] justify-center sm:min-h-0 sm:flex-none"
                        >
                            Hapus
                        </DangerButton>
                    </div>
                </div>
            </Modal>
            )}
        </>
    );
}
