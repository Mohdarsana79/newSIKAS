import EmptyState from '@/Components/ui/EmptyState';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge, { type StatusTone } from '@/Components/ui/StatusBadge';
import Surface from '@/Components/ui/Surface';
import { ArrowRight, History, Search, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { SarprasMeta, SarprasMutasi, formatRupiah } from '../types';
import { SARPRAS_INPUT_CLASS, SarprasTablePagination } from './SarprasModalShell';

interface Props {
    mutasis: SarprasMutasi[];
    meta: SarprasMeta;
}

const MUTASI_TONE: Record<string, StatusTone> = {
    perolehan: 'success',
    pindah_ruangan: 'info',
    ubah_kondisi: 'warning',
    perbaikan: 'sky' as StatusTone,
    penghapusan: 'danger',
    pemulihan: 'violet',
};

const resolveTone = (jenis: string): StatusTone => {
    if (jenis === 'perbaikan') return 'info';
    return MUTASI_TONE[jenis] ?? 'neutral';
};

export default function MutasiTab({ mutasis, meta }: Props) {
    const [jenisFilter, setJenisFilter] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(20);

    const counts = useMemo(() => {
        const map: Record<string, number> = {};
        mutasis.forEach((m) => {
            map[m.jenis_mutasi] = (map[m.jenis_mutasi] ?? 0) + 1;
        });
        return map;
    }, [mutasis]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        return mutasis.filter((m) => {
            if (jenisFilter && m.jenis_mutasi !== jenisFilter) return false;
            if (!q) return true;
            return (
                (m.barang?.nama_barang ?? '').toLowerCase().includes(q) ||
                (m.barang?.kode_barang ?? '').toLowerCase().includes(q) ||
                (m.no_dokumen ?? '').toLowerCase().includes(q) ||
                (m.catatan ?? '').toLowerCase().includes(q)
            );
        });
    }, [mutasis, jenisFilter, search]);

    useEffect(() => {
        setPage(1);
    }, [jenisFilter, search, perPage]);

    const lastPage = Math.max(1, Math.ceil(filtered.length / perPage));
    const safePage = Math.min(page, lastPage);
    const paginated = useMemo(
        () => filtered.slice((safePage - 1) * perPage, safePage * perPage),
        [filtered, safePage, perPage],
    );

    return (
        <div className="space-y-4">
            <Surface padding="sm">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex items-center gap-3">
                        <IconTile tone="peach" size="md">
                            <History />
                        </IconTile>
                        <div>
                            <h3 className="text-[14px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                                Riwayat Mutasi, Perbaikan &amp; Penghapusan
                            </h3>
                            <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                Menampilkan <span className="sikas-num font-bold text-slate-700 dark:text-slate-200">{filtered.length}</span> dari{' '}
                                <span className="sikas-num">{mutasis.length}</span> catatan log aset
                            </p>
                        </div>
                    </div>

                    <div className="relative w-full sm:w-72">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari barang / kode / no. dokumen..."
                            className={`${SARPRAS_INPUT_CLASS} h-[38px] pl-9 pr-8`}
                        />
                        {search && (
                            <button
                                type="button"
                                onClick={() => setSearch('')}
                                aria-label="Hapus pencarian"
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 dark:hover:text-white"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                </div>

                {/* Filter Chips */}
                <div className="mt-3 flex flex-wrap gap-1.5 border-t border-slate-100 pt-3 dark:border-white/10">
                    <button
                        type="button"
                        onClick={() => setJenisFilter('')}
                        className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold transition ${
                            jenisFilter === ''
                                ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                        }`}
                    >
                        Semua
                        <span className="sikas-num rounded-full bg-white/20 px-1.5 py-0.5 text-[9.5px] leading-none dark:bg-black/15">
                            {mutasis.length}
                        </span>
                    </button>
                    {Object.entries(meta.jenis_mutasi).map(([k, lbl]) => {
                        const active = jenisFilter === k;
                        const cnt = counts[k] ?? 0;
                        return (
                            <button
                                key={k}
                                type="button"
                                onClick={() => setJenisFilter(active ? '' : k)}
                                className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold transition ${
                                    active
                                        ? 'bg-slate-900 text-white shadow-sm dark:bg-lime-400 dark:text-slate-950'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10'
                                }`}
                            >
                                {lbl}
                                <span
                                    className={`sikas-num rounded-full px-1.5 py-0.5 text-[9.5px] leading-none ${
                                        active
                                            ? 'bg-white/20 dark:bg-black/15'
                                            : 'bg-white/80 text-slate-500 dark:bg-white/10 dark:text-slate-300'
                                    }`}
                                >
                                    {cnt}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </Surface>

            <Surface padding="none">
                <div className="bento-table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis</th>
                                <th>Barang</th>
                                <th>Perpindahan Ruangan</th>
                                <th className="text-center">Jml</th>
                                <th>Kondisi / Biaya</th>
                                <th>Dokumen &amp; Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-6">
                                        <EmptyState
                                            icon={<History className="h-6 w-6" />}
                                            title="Belum Ada Catatan Mutasi"
                                            description="Tidak ada log mutasi aset yang sesuai dengan filter atau pencarian saat ini."
                                        />
                                    </td>
                                </tr>
                            ) : (
                                paginated.map((m) => (
                                    <tr key={m.id}>
                                        <td className="whitespace-nowrap sikas-num font-bold text-slate-700 dark:text-slate-200">
                                            {m.tanggal_mutasi}
                                        </td>
                                        <td className="whitespace-nowrap">
                                            <StatusBadge tone={resolveTone(m.jenis_mutasi)} dot>
                                                {meta.jenis_mutasi[m.jenis_mutasi] ?? m.jenis_mutasi}
                                            </StatusBadge>
                                        </td>
                                        <td>
                                            <div className="font-extrabold text-slate-900 dark:text-white">
                                                {m.barang?.nama_barang ?? `Barang #${m.barang_id}`}
                                            </div>
                                            {m.barang?.kode_barang && (
                                                <div className="font-mono text-[10px] font-semibold text-slate-500 dark:text-slate-400">
                                                    {m.barang.kode_barang}
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            {m.dari_ruangan || m.ke_ruangan ? (
                                                <div className="inline-flex flex-wrap items-center gap-1.5 rounded-xl bg-slate-100/80 px-2.5 py-1 text-[10.5px] font-bold text-slate-700 dark:bg-white/5 dark:text-slate-200">
                                                    <span>{m.dari_ruangan?.nama_ruangan ?? 'Gudang'}</span>
                                                    <ArrowRight className="h-3 w-3 text-slate-400" />
                                                    <span className="text-slate-900 dark:text-lime-300">
                                                        {m.ke_ruangan?.nama_ruangan ?? 'Gudang'}
                                                    </span>
                                                </div>
                                            ) : (
                                                <span className="text-slate-400">—</span>
                                            )}
                                        </td>
                                        <td className="text-center sikas-num">
                                            <span className="inline-flex min-w-[28px] items-center justify-center rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-900 dark:bg-white/10 dark:text-white">
                                                {m.jumlah_diproses}
                                            </span>
                                        </td>
                                        <td>
                                            {m.kondisi_sebelum && (
                                                <div className="text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                                    Sebelum: {m.kondisi_sebelum}
                                                </div>
                                            )}
                                            {m.kondisi_sesudah && (
                                                <div className="text-[10.5px] font-bold text-slate-800 dark:text-slate-100">
                                                    {m.kondisi_sesudah}
                                                </div>
                                            )}
                                            {m.biaya_perbaikan !== null && m.biaya_perbaikan > 0 && (
                                                <div className="sikas-num mt-0.5 inline-flex rounded-full bg-pastel-sky px-2 py-0.5 text-[10px] font-extrabold text-sky dark:bg-sky/10">
                                                    {formatRupiah(m.biaya_perbaikan)}
                                                </div>
                                            )}
                                        </td>
                                        <td className="max-w-[260px]">
                                            {m.no_dokumen && (
                                                <div className="font-mono text-[10.5px] font-extrabold text-slate-800 dark:text-white">
                                                    {m.no_dokumen}
                                                </div>
                                            )}
                                            <div className="text-[10.5px] font-medium text-slate-600 dark:text-slate-300">
                                                {m.catatan ?? '—'}
                                            </div>
                                            {m.creator && (
                                                <div className="mt-1 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[9.5px] font-bold text-slate-500 dark:bg-white/5 dark:text-slate-400">
                                                    {m.creator.name}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
                <SarprasTablePagination
                    currentPage={safePage}
                    perPage={perPage}
                    total={filtered.length}
                    onPageChange={setPage}
                    onPerPageChange={setPerPage}
                    unitLabel="log"
                />
            </Surface>
        </div>
    );
}
