import { useMemo } from 'react';
import { format } from 'date-fns';
import { Download, Edit, Eye, FileText, Plus, Printer, ReceiptText, Trash2, Users } from 'lucide-react';
import DataTable from '@/Components/ui/DataTable';
import DatePicker, { parseYmdDate } from '@/Components/DatePicker';
import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import TextInput from '@/Components/TextInput';
import InputLabel from '@/Components/InputLabel';
import { MobileCardList, MobileCardSkeleton, MobileListItem } from '@/Components/Mobile/MobileCardList';
import SpjTemplateSelector from '@/Components/SpjCustomTemplate/SpjTemplateSelector';
import { SpjCustomTemplate, SpjSelectedFormat } from '@/Components/SpjCustomTemplate/types';
import NeoSelect, { NeoSelectOption } from './NeoSelect';
import { SppdItem, TahunOption } from './types';

interface TabSppdProps {
    activeVariantLabel: string;
    records: SppdItem[];
    loading: boolean;
    total: number;
    years: TahunOption[];
    selectedYear: string;
    onChangeYear: (val: string) => void;
    search: string;
    onChangeSearch: (val: string) => void;
    startDate: string;
    onChangeStartDate: (val: string) => void;
    endDate: string;
    onChangeEndDate: (val: string) => void;
    canWrite: boolean;
    canManageTemplates: boolean;
    templates: SpjCustomTemplate[];
    selectedFormat: SpjSelectedFormat;
    onChangeFormat: (val: SpjSelectedFormat) => void;
    libreOfficeAvailable: boolean;
    activeCustomTemplateId: number | null;
    onOpenTemplateModal: () => void;
    onCreate: () => void;
    onEdit: (item: SppdItem) => void;
    onDelete: (item: SppdItem) => void;
    onPreview: (item: SppdItem) => void;
    onPrint: (item: SppdItem) => void;
    onDownloadDocx: (item: SppdItem) => void;
    onCreateKwitansiFromSppd: (item: SppdItem) => void;
    onDownloadAll: (output: 'pdf' | 'docx') => void;
}

export default function TabSppd({
    activeVariantLabel,
    records,
    loading,
    total,
    years,
    selectedYear,
    onChangeYear,
    search,
    onChangeSearch,
    startDate,
    onChangeStartDate,
    endDate,
    onChangeEndDate,
    canWrite,
    canManageTemplates,
    templates,
    selectedFormat,
    onChangeFormat,
    libreOfficeAvailable,
    activeCustomTemplateId,
    onOpenTemplateModal,
    onCreate,
    onEdit,
    onDelete,
    onPreview,
    onPrint,
    onDownloadDocx,
    onCreateKwitansiFromSppd,
    onDownloadAll,
}: TabSppdProps) {
    const yearOptions: NeoSelectOption[] = useMemo(
        () => [
            { value: '', label: 'Semua Tahun' },
            ...years.map((y) => ({
                value: String(y.id),
                label: `Tahun ${y.tahun_anggaran}`,
            })),
        ],
        [years],
    );

    return (
        <div className="space-y-4">
            <Surface padding="sm" className="animate-rise [animation-delay:240ms]">
                <div className="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
                    <div className="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <InputLabel htmlFor="sppd-filter-tahun" value="Tahun Anggaran" />
                            <div className="mt-1.5">
                                <NeoSelect
                                    inputId="sppd-filter-tahun"
                                    options={yearOptions}
                                    value={selectedYear}
                                    onChange={onChangeYear}
                                    isSearchable={false}
                                />
                            </div>
                        </div>
                        <div>
                            <InputLabel htmlFor="sppd-filter-start" value="Dari Tanggal" />
                            <div className="mt-1.5">
                                <DatePicker
                                    id="sppd-filter-start"
                                    value={startDate}
                                    placeholder="Tanggal mulai"
                                    displayFormat="dd/MM/yyyy"
                                    clearable
                                    onChange={(date) => onChangeStartDate(date ? format(date, 'yyyy-MM-dd') : '')}
                                />
                            </div>
                        </div>
                        <div>
                            <InputLabel htmlFor="sppd-filter-end" value="Sampai Tanggal" />
                            <div className="mt-1.5">
                                <DatePicker
                                    id="sppd-filter-end"
                                    value={endDate}
                                    minDate={parseYmdDate(startDate)}
                                    placeholder="Tanggal selesai"
                                    displayFormat="dd/MM/yyyy"
                                    clearable
                                    onChange={(date) => onChangeEndDate(date ? format(date, 'yyyy-MM-dd') : '')}
                                />
                            </div>
                        </div>
                        <div>
                            <InputLabel htmlFor="sppd-filter-search" value="Pencarian" />
                            <TextInput
                                id="sppd-filter-search"
                                value={search}
                                onChange={(e) => onChangeSearch(e.target.value)}
                                placeholder="No. SPPD, pegawai, tujuan..."
                                className="w-full"
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-end gap-2">
                        <SpjTemplateSelector
                            docType="sppd"
                            templates={templates}
                            selectedFormat={selectedFormat}
                            onChangeFormat={onChangeFormat}
                            onOpenModal={onOpenTemplateModal}
                            canManage={canManageTemplates}
                            libreOfficeAvailable={libreOfficeAvailable}
                            compact
                        />

                        {activeCustomTemplateId !== null ? (
                            <div className="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => onDownloadAll('docx')}
                                    className="inline-flex items-center gap-1.5 rounded-2xl border border-brand-200 bg-brand-50 px-3 py-2 text-[11px] font-bold text-brand-700 shadow-sm transition hover:bg-brand-100 dark:border-brand-400/25 dark:bg-brand-500/15 dark:text-brand-200"
                                >
                                    <Download className="h-3.5 w-3.5" />
                                    Download All (.docx)
                                </button>
                                {libreOfficeAvailable && (
                                    <button
                                        type="button"
                                        onClick={() => onDownloadAll('pdf')}
                                        className="inline-flex items-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-3 py-2 text-[11px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                                    >
                                        <Printer className="h-3.5 w-3.5" />
                                        Download All (.pdf)
                                    </button>
                                )}
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => onDownloadAll('pdf')}
                                className="inline-flex items-center gap-1.5 rounded-2xl border border-slate-200/90 bg-white px-3 py-2 text-[11px] font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200"
                            >
                                <Download className="h-3.5 w-3.5" />
                                Download All PDF
                            </button>
                        )}

                        {canWrite && (
                            <PrimaryButton type="button" onClick={onCreate}>
                                <Plus className="h-4 w-4" />
                                Buat SPPD Baru
                            </PrimaryButton>
                        )}
                    </div>
                </div>
            </Surface>

            <DataTable
                className="animate-rise"
                title="Daftar Surat Perintah Perjalanan Dinas (SPPD)"
                subtitle={`Menampilkan ${records.length} dari ${total} dokumen SPPD terdaftar.`}
                icon={
                    <IconTile tone="lime" size="md">
                        <FileText />
                    </IconTile>
                }
                actions={
                    <StatusBadge tone="neutral" dot={false}>
                        {activeVariantLabel}
                    </StatusBadge>
                }
                mobileCards={
                    loading ? (
                        <MobileCardSkeleton count={3} />
                    ) : records.length === 0 ? (
                        <EmptyState
                            title="Belum ada SPPD"
                            description="Buat SPPD baru untuk mencatat surat perintah perjalanan dinas beserta pengikutnya."
                        />
                    ) : (
                        <MobileCardList>
                            {records.map((item, idx) => (
                                <MobileListItem
                                    key={item.id}
                                    index={idx}
                                    tone="lime"
                                    icon={<FileText className="h-5 w-5" />}
                                    title={item.nomor_sppd}
                                    subtitle={`${item.pegawai_nama} • ${item.tempat_tujuan}`}
                                    badge={
                                        <StatusBadge tone={item.kwitansi_count > 0 ? 'success' : 'neutral'} dot={false}>
                                            {item.kwitansi_count > 0 ? `${item.kwitansi_count} Perjis` : `${item.lama_perjalanan} hari`}
                                        </StatusBadge>
                                    }
                                    meta={item.tanggal_display}
                                    footer={
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => onPreview(item)}
                                                className="inline-flex min-h-[34px] flex-1 items-center justify-center gap-1 rounded-xl bg-emerald-50 px-2.5 py-1.5 text-[11px] font-extrabold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                                            >
                                                <Eye size={14} /> Preview
                                            </button>
                                            {canWrite && (
                                                <button
                                                    type="button"
                                                    onClick={() => onCreateKwitansiFromSppd(item)}
                                                    className="inline-flex min-h-[34px] items-center justify-center gap-1 rounded-xl bg-sky-50 px-2.5 py-1.5 text-[11px] font-extrabold text-sky-700 dark:bg-sky-500/15 dark:text-sky-300"
                                                >
                                                    <ReceiptText size={14} /> + Kwitansi
                                                </button>
                                            )}
                                            {canWrite && (
                                                <button
                                                    type="button"
                                                    onClick={() => onEdit(item)}
                                                    className="inline-flex min-h-[34px] items-center justify-center gap-1 rounded-xl bg-amber-50 px-2.5 py-1.5 text-[11px] font-extrabold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                                                >
                                                    <Edit size={14} /> Edit
                                                </button>
                                            )}
                                            {canWrite && (
                                                <button
                                                    type="button"
                                                    onClick={() => onDelete(item)}
                                                    className="inline-flex min-h-[34px] items-center justify-center rounded-xl bg-rose-50 px-2.5 py-1.5 text-[11px] font-extrabold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300"
                                                    aria-label="Hapus SPPD"
                                                >
                                                    <Trash2 size={14} />
                                                </button>
                                            )}
                                        </div>
                                    }
                                />
                            ))}
                        </MobileCardList>
                    )
                }
            >
                <table className="bento-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nomor SPPD</th>
                            <th>Pegawai &amp; Pengikut</th>
                            <th>Tujuan &amp; Jadwal</th>
                            <th className="text-center">Status Perjis</th>
                            <th className="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {loading ? (
                            <tr>
                                <td colSpan={6} className="py-10 text-center text-[12px] font-semibold text-slate-400">
                                    Memuat data SPPD...
                                </td>
                            </tr>
                        ) : records.length === 0 ? (
                            <tr>
                                <td colSpan={6} className="py-6">
                                    <EmptyState
                                        title="Belum ada SPPD"
                                        description="Klik tombol Buat SPPD Baru untuk membuat Surat Perintah Perjalanan Dinas pertama pada varian ini."
                                    />
                                </td>
                            </tr>
                        ) : (
                            records.map((item) => (
                                <tr key={item.id}>
                                    <td className="text-sikas-num">{item.number}</td>
                                    <td className="whitespace-nowrap">
                                        <div className="font-mono text-[12px] font-bold text-slate-900 dark:text-white">
                                            {item.nomor_sppd}
                                        </div>
                                        <div className="text-[10.5px] text-slate-400 dark:text-slate-500">
                                            TA {item.tahun_anggaran}
                                        </div>
                                    </td>
                                    <td>
                                        <div className="font-semibold text-slate-800 dark:text-slate-100">
                                            {item.pegawai_nama}
                                        </div>
                                        <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10.5px] text-slate-400 dark:text-slate-500">
                                            <span>{item.pegawai_jabatan || '-'}</span>
                                            {item.pengikut_count > 0 && (
                                                <StatusBadge tone="violet" dot={false}>
                                                    <Users className="mr-1 inline h-3 w-3" />+{item.pengikut_count} pengikut
                                                </StatusBadge>
                                            )}
                                        </div>
                                    </td>
                                    <td>
                                        <div className="font-semibold text-slate-800 dark:text-slate-200">
                                            {item.tempat_tujuan}
                                        </div>
                                        <div className="text-[10.5px] text-slate-400 dark:text-slate-500">
                                            {item.tanggal_display} ({item.lama_perjalanan} hari)
                                        </div>
                                    </td>
                                    <td className="text-center">
                                        <StatusBadge tone={item.kwitansi_count > 0 ? 'success' : 'neutral'} dot={false}>
                                            {item.kwitansi_count > 0 ? `${item.kwitansi_count} Kwitansi` : 'Belum ada Perjis'}
                                        </StatusBadge>
                                    </td>
                                    <td>
                                        <div className="flex items-center justify-end gap-1.5">
                                            {canWrite && (
                                                <button
                                                    type="button"
                                                    onClick={() => onCreateKwitansiFromSppd(item)}
                                                    className="inline-flex h-8 items-center gap-1 rounded-xl border border-emerald-200/80 bg-emerald-50/80 px-2.5 text-[10.5px] font-extrabold text-emerald-700 transition hover:bg-emerald-100 dark:border-emerald-500/25 dark:bg-emerald-500/15 dark:text-emerald-300"
                                                    title="Buat Kwitansi Perjis dari SPPD ini"
                                                >
                                                    <ReceiptText className="h-3.5 w-3.5" />
                                                    <span>Buat Kwitansi</span>
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => onPreview(item)}
                                                className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-brand-500/10 hover:text-brand-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-brand-300"
                                                title="Preview PDF"
                                            >
                                                <Eye size={17} />
                                            </button>
                                            {activeCustomTemplateId !== null ? (
                                                <button
                                                    type="button"
                                                    onClick={() => onDownloadDocx(item)}
                                                    className="inline-flex h-8 items-center justify-center rounded-xl border border-brand-200/80 bg-brand-50/70 px-2 text-[10px] font-extrabold text-brand-700 transition hover:bg-brand-100 dark:border-brand-400/25 dark:bg-brand-500/10 dark:text-brand-300"
                                                    title="Unduh Word (.docx)"
                                                >
                                                    DOCX
                                                </button>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => onPrint(item)}
                                                    className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-mint/10 hover:text-mint dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-mint"
                                                    title="Pengaturan Cetak & PDF"
                                                >
                                                    <Printer size={17} />
                                                </button>
                                            )}
                                            {canWrite && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={() => onEdit(item)}
                                                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-amber-400/10 hover:text-amber-600 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-amber-300"
                                                        title="Edit SPPD"
                                                    >
                                                        <Edit size={17} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => onDelete(item)}
                                                        className="inline-flex h-8 w-8 items-center justify-center rounded-xl text-slate-400 transition hover:bg-rose-500/10 hover:text-rose-500 dark:text-slate-500 dark:hover:bg-white/5 dark:hover:text-rose-300"
                                                        title="Hapus SPPD"
                                                    >
                                                        <Trash2 size={17} />
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </DataTable>
        </div>
    );
}
