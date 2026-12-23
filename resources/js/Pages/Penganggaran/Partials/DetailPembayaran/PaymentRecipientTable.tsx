import { useState } from 'react';
import { ArrowUpDown, Check, ChevronRight, Copy, Landmark } from 'lucide-react';
import DataTable from '@/Components/ui/DataTable';
import IconTile from '@/Components/ui/IconTile';
import StatusBadge from '@/Components/ui/StatusBadge';
import EmptyState from '@/Components/ui/EmptyState';
import {
    ActiveSummaryMetrics,
    RecipientPaymentGroup,
    SortDirection,
    SortField,
    copyTextToClipboard,
    formatCompactId,
    formatNumberId,
    formatRupiah,
    getAvatarToneClass,
    getRecipientInitials,
    hasDisplayValue,
} from './types';

interface PaymentRecipientTableProps {
    recipients: RecipientPaymentGroup[];
    activeSummary: ActiveSummaryMetrics;
    sortField: SortField;
    sortDirection: SortDirection;
    onSort: (field: SortField) => void;
    onSelectRecipient: (recipient: RecipientPaymentGroup) => void;
}

export default function PaymentRecipientTable({
    recipients,
    activeSummary,
    sortField,
    sortDirection,
    onSort,
    onSelectRecipient,
}: PaymentRecipientTableProps) {
    const [copiedKey, setCopiedKey] = useState<string | null>(null);

    const handleCopyRekening = async (e: React.MouseEvent, recipient: RecipientPaymentGroup) => {
        e.stopPropagation();
        const ok = await copyTextToClipboard(recipient.nomor_rekening);
        if (!ok) return;
        setCopiedKey(recipient.key);
        window.setTimeout(() => {
            setCopiedKey((prev) => (prev === recipient.key ? null : prev));
        }, 1600);
    };

    const calcSharePct = (penghasilan: number): number =>
        activeSummary.totalPenghasilan > 0 ? (penghasilan / activeSummary.totalPenghasilan) * 100 : 0;

    const renderSortIcon = (field: SortField) => (
        <ArrowUpDown
            className={`ml-1 inline h-3.5 w-3.5 transition ${
                sortField === field
                    ? 'text-brand-600 dark:text-lime-400'
                    : 'text-slate-400 opacity-55 group-hover:opacity-100'
            }`}
            aria-label={sortField === field ? `Urut ${sortDirection}` : undefined}
        />
    );

    return (
        <div className="animate-rise" style={{ animationDelay: '400ms' }}>
            <DataTable
                title="Tabel Penerima Pembayaran"
                subtitle="Klik baris atau tombol Rincian untuk menelusuri item kegiatan, atau klik ikon salin untuk menyalin nomor rekening."
                icon={
                    <IconTile tone="sky" size="sm">
                        <Landmark />
                    </IconTile>
                }
                actions={
                    <StatusBadge tone="violet" dot={false} className="text-sikas-num">
                        {recipients.length} Baris
                    </StatusBadge>
                }
                mobileCards={
                    recipients.length === 0 ? (
                        <EmptyState
                            title="Tidak Ada Data Penerima"
                            description="Sesuaikan filter tahap, bulan, bank, atau kata kunci pencarian."
                        />
                    ) : (
                        <div className="space-y-2.5">
                            <div className="flex items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2 dark:border-white/10 dark:bg-white/[0.03]">
                                <span className="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">
                                    Urutkan
                                </span>
                                <div className="flex items-center gap-1.5">
                                    <select
                                        value={sortField}
                                        onChange={(e) => onSort(e.target.value as SortField)}
                                        className="border-0 bg-transparent py-0.5 pl-1 pr-6 text-[11.5px] font-bold text-slate-800 focus:ring-0 dark:text-white"
                                    >
                                        <option value="penghasilan" className="dark:bg-slate-900">Penghasilan</option>
                                        <option value="diterima" className="dark:bg-slate-900">Diterima Bersih</option>
                                        <option value="pajak" className="dark:bg-slate-900">Pajak</option>
                                        <option value="nama_penerima" className="dark:bg-slate-900">Nama</option>
                                        <option value="nomor_rekening" className="dark:bg-slate-900">Rekening</option>
                                    </select>
                                    <button
                                        type="button"
                                        onClick={() => onSort(sortField)}
                                        className="rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[10px] font-extrabold text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300"
                                    >
                                        {sortDirection === 'asc' ? 'A→Z / ↑' : 'Z→A / ↓'}
                                    </button>
                                </div>
                            </div>
                            {recipients.map((recipient, idx) => {
                                const sharePct = calcSharePct(recipient.penghasilan);
                                const isCopied = copiedKey === recipient.key;

                                return (
                                    <div
                                        key={recipient.key}
                                        onClick={() => onSelectRecipient(recipient)}
                                        className={`cursor-pointer rounded-2xl border p-3.5 transition-all active:scale-[0.99] ${
                                            recipient.is_unassigned
                                                ? 'border-amber-200 bg-pastel-amber/40 dark:border-amber-500/30 dark:bg-amber-500/10'
                                                : 'border-slate-200/80 bg-white hover:border-lime-300 dark:border-white/10 dark:bg-white/[0.03]'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between gap-2.5">
                                            <div className="flex min-w-0 items-center gap-2.5">
                                                <span
                                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl text-[11px] font-black ring-1 ${getAvatarToneClass(
                                                        recipient.nama_penerima,
                                                        recipient.is_unassigned,
                                                    )}`}
                                                >
                                                    {getRecipientInitials(recipient.nama_penerima)}
                                                </span>
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-[10.5px] font-black text-slate-400">
                                                            #{idx + 1}
                                                        </span>
                                                        <p className="truncate text-[13px] font-extrabold text-slate-900 dark:text-white">
                                                            {recipient.nama_penerima}
                                                        </p>
                                                        {recipient.is_unassigned && (
                                                            <StatusBadge tone="warning" dot={false}>
                                                                Perlu Dilengkapi
                                                            </StatusBadge>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                        {hasDisplayValue(recipient.jabatan) ? `${recipient.jabatan} · ` : ''}
                                                        {recipient.item_count} item
                                                    </p>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                        <span className="font-mono text-[11.5px] font-bold text-slate-600 dark:text-slate-300">
                                                            {recipient.nomor_rekening}
                                                        </span>
                                                        {hasDisplayValue(recipient.nomor_rekening) && (
                                                            <button
                                                                type="button"
                                                                onClick={(e) => handleCopyRekening(e, recipient)}
                                                                className="rounded-md p-0.5 text-slate-400 hover:bg-slate-100 hover:text-brand-600 dark:hover:bg-white/10 dark:hover:text-lime-300"
                                                                title="Salin nomor rekening"
                                                            >
                                                                {isCopied ? (
                                                                    <Check className="h-3.5 w-3.5 text-mint" />
                                                                ) : (
                                                                    <Copy className="h-3.5 w-3.5" />
                                                                )}
                                                            </button>
                                                        )}
                                                        {hasDisplayValue(recipient.bank) && (
                                                            <StatusBadge tone="info" dot={false}>
                                                                {recipient.bank}
                                                            </StatusBadge>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                            <span className="text-sikas-num shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                {sharePct.toFixed(1)}%
                                            </span>
                                        </div>

                                        <div className="mt-3 grid grid-cols-3 gap-2 border-t border-slate-100 pt-2.5 text-[11px] dark:border-white/10">
                                            <div>
                                                <p className="text-[10px] font-semibold text-slate-400">Penghasilan</p>
                                                <p className="text-sikas-num font-extrabold text-slate-900 dark:text-white">
                                                    {formatRupiah(recipient.penghasilan)}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] font-semibold text-slate-400">Pajak</p>
                                                <p className="text-sikas-num font-extrabold text-amber-600 dark:text-amber-400">
                                                    {recipient.pajak > 0 ? formatRupiah(recipient.pajak) : '-'}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-[10px] font-semibold text-slate-400">Diterima</p>
                                                <p className="text-sikas-num font-extrabold text-emerald-600 dark:text-emerald-400">
                                                    {formatRupiah(recipient.diterima)}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )
                }
            >
                <table className="min-w-full divide-y divide-slate-200/80 text-sm dark:divide-white/5">
                    <thead className="bg-slate-50/90 dark:bg-white/[0.04]">
                        <tr>
                            <th className="w-16 px-4 py-3.5 text-center text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                Nomor
                            </th>
                            <th
                                onClick={() => onSort('nomor_rekening')}
                                className="group cursor-pointer select-none px-4 py-3.5 text-left text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                            >
                                Rekening {renderSortIcon('nomor_rekening')}
                            </th>
                            <th
                                onClick={() => onSort('nama_penerima')}
                                className="group cursor-pointer select-none px-4 py-3.5 text-left text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                            >
                                Nama {renderSortIcon('nama_penerima')}
                            </th>
                            <th
                                onClick={() => onSort('penghasilan')}
                                className="group cursor-pointer select-none px-4 py-3.5 text-right text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                            >
                                Penghasilan {renderSortIcon('penghasilan')}
                            </th>
                            <th
                                onClick={() => onSort('pajak')}
                                className="group cursor-pointer select-none px-4 py-3.5 text-right text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                            >
                                Pajak {renderSortIcon('pajak')}
                            </th>
                            <th
                                onClick={() => onSort('diterima')}
                                className="group cursor-pointer select-none px-4 py-3.5 text-right text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                            >
                                Diterima Bersih {renderSortIcon('diterima')}
                            </th>
                            <th className="w-28 px-4 py-3.5 text-center text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 bg-white dark:divide-white/5 dark:bg-[#15131F]">
                        {recipients.length === 0 ? (
                            <tr>
                                <td colSpan={7} className="px-4 py-10 text-center">
                                    <EmptyState
                                        title="Tidak Ada Data Penerima"
                                        description="Sesuaikan filter tahap, bulan, bank, atau kata kunci pencarian."
                                    />
                                </td>
                            </tr>
                        ) : (
                            recipients.map((recipient, index) => {
                                const sharePct = calcSharePct(recipient.penghasilan);
                                const isCopied = copiedKey === recipient.key;

                                return (
                                    <tr
                                        key={recipient.key}
                                        onClick={() => onSelectRecipient(recipient)}
                                        className={`group cursor-pointer transition-colors ${
                                            recipient.is_unassigned
                                                ? 'bg-pastel-amber/35 hover:bg-pastel-amber/60 dark:bg-amber-500/10 dark:hover:bg-amber-500/20'
                                                : 'hover:bg-lime-100/35 dark:hover:bg-white/[0.04]'
                                        }`}
                                    >
                                        <td className="px-4 py-3.5 text-center">
                                            <span className="text-sikas-num inline-flex h-6 min-w-[24px] items-center justify-center rounded-lg bg-slate-100 px-1.5 text-[11px] font-extrabold text-slate-600 dark:bg-white/5 dark:text-slate-300">
                                                {index + 1}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono text-[12.5px] font-bold tracking-tight text-slate-800 dark:text-slate-100">
                                                    {recipient.nomor_rekening}
                                                </span>
                                                {hasDisplayValue(recipient.nomor_rekening) && (
                                                    <button
                                                        type="button"
                                                        onClick={(e) => handleCopyRekening(e, recipient)}
                                                        className={`inline-flex h-6 w-6 items-center justify-center rounded-lg transition ${
                                                            isCopied
                                                                ? 'bg-pastel-mint text-mint dark:bg-mint/15'
                                                                : 'text-slate-400 opacity-70 hover:bg-slate-100 hover:text-brand-600 hover:opacity-100 dark:hover:bg-white/10 dark:hover:text-lime-300'
                                                        }`}
                                                        title={isCopied ? 'Tersalin!' : 'Salin nomor rekening'}
                                                    >
                                                        {isCopied ? (
                                                            <Check className="h-3.5 w-3.5" />
                                                        ) : (
                                                            <Copy className="h-3.5 w-3.5" />
                                                        )}
                                                    </button>
                                                )}
                                                {hasDisplayValue(recipient.bank) && (
                                                    <StatusBadge tone="info" dot={false}>
                                                        {recipient.bank}
                                                    </StatusBadge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="flex items-center gap-3">
                                                <span
                                                    className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-2xl text-[11px] font-black ring-1 ${getAvatarToneClass(
                                                        recipient.nama_penerima,
                                                        recipient.is_unassigned,
                                                    )}`}
                                                >
                                                    {getRecipientInitials(recipient.nama_penerima)}
                                                </span>
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-extrabold text-slate-900 dark:text-white">
                                                            {recipient.nama_penerima}
                                                        </span>
                                                        {recipient.is_unassigned && (
                                                            <StatusBadge tone="warning" dot={false}>
                                                                Perlu Dilengkapi
                                                            </StatusBadge>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                        {hasDisplayValue(recipient.jabatan) ? `${recipient.jabatan} · ` : ''}
                                                        {recipient.item_count} item ({recipient.months.join(', ')})
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 text-right">
                                            <div className="text-sikas-num font-extrabold text-slate-900 dark:text-white">
                                                {formatNumberId(recipient.penghasilan)}
                                            </div>
                                            <div className="mt-1 flex items-center justify-end gap-1.5">
                                                <div className="h-1 w-16 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                                                    <div
                                                        className="h-full rounded-full bg-gradient-to-r from-brand-500 to-lime-400"
                                                        style={{ width: `${sharePct > 0 ? Math.min(100, Math.max(3, sharePct)) : 0}%` }}
                                                    />
                                                </div>
                                                <span className="text-sikas-num text-[10px] font-bold text-slate-400 dark:text-slate-500">
                                                    {sharePct.toFixed(1)}%
                                                </span>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 text-right">
                                            <div className="text-sikas-num font-extrabold text-amber-600 dark:text-amber-400">
                                                {recipient.pajak > 0 ? formatNumberId(recipient.pajak) : '-'}
                                            </div>
                                            {recipient.pajak > 0 && (
                                                <div className="mt-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                                    {recipient.pot_ppn > 0 ? `PPN ${formatCompactId(recipient.pot_ppn)} ` : ''}
                                                    {recipient.pot_pph23 > 0 ? `PPh23 ${formatCompactId(recipient.pot_pph23)} ` : ''}
                                                    {recipient.pot_pph21 > 0 ? `PPh21 ${formatCompactId(recipient.pot_pph21)}` : ''}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5 text-right">
                                            <span className="text-sikas-num font-black text-emerald-600 dark:text-emerald-400">
                                                {formatNumberId(recipient.diterima)}
                                            </span>
                                        </td>
                                        <td
                                            className="px-4 py-3.5 text-center"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                onSelectRecipient(recipient);
                                            }}
                                        >
                                            <button
                                                type="button"
                                                className="inline-flex items-center gap-1 rounded-xl bg-pastel-lavender px-3 py-1.5 text-[11px] font-extrabold text-brand-700 transition hover:bg-brand-600 hover:text-white dark:bg-brand-500/15 dark:text-brand-300 dark:hover:bg-lime-400 dark:hover:text-slate-950"
                                            >
                                                <span>Rincian</span>
                                                <ChevronRight className="h-3.5 w-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                    <tfoot className="border-t-2 border-slate-200 bg-slate-50/95 font-extrabold dark:border-white/10 dark:bg-white/[0.06]">
                        <tr>
                            <td
                                colSpan={3}
                                className="px-4 py-4 text-left text-[11.5px] font-black uppercase tracking-[0.14em] text-slate-700 dark:text-slate-200"
                            >
                                Total Keseluruhan ({activeSummary.totalItems} Item Belanja)
                            </td>
                            <td className="text-sikas-num px-4 py-4 text-right text-[13.5px] font-black text-slate-900 dark:text-white">
                                {formatRupiah(activeSummary.totalPenghasilan)}
                            </td>
                            <td className="text-sikas-num px-4 py-4 text-right text-[13.5px] font-black text-amber-700 dark:text-amber-300">
                                {activeSummary.totalPajak > 0 ? formatRupiah(activeSummary.totalPajak) : '-'}
                            </td>
                            <td className="text-sikas-num px-4 py-4 text-right text-[13.5px] font-black text-emerald-700 dark:text-emerald-300">
                                {formatRupiah(activeSummary.totalDiterima)}
                            </td>
                            <td />
                        </tr>
                    </tfoot>
                </table>
            </DataTable>
        </div>
    );
}
