import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import StatusBadge from '@/Components/ui/StatusBadge';
import {
    BkuKegiatanCard,
    detectAccountTaxes,
    getCardSubtotal,
    getTarifPPh21NonASN,
} from './BkuMultiKegiatanTypes';

interface BkuStep3TaxSummaryProps {
    kegiatanCards: BkuKegiatanCard[];
    fetchedActivities: any[];
    fetchedAccounts: any[];
    isSiplah: boolean;
    hasNpwp: boolean;
    formatCurrency: (num: number | string | undefined | null) => string;
    getDisplayRkasItemUraian: (item: any) => { primary: string; secondary: string | null };
    onUpdateCard: (cardUid: string, updater: (prev: BkuKegiatanCard) => BkuKegiatanCard) => void;
    onOpenTarifModal: () => void;
}

export default function BkuStep3TaxSummary({
    kegiatanCards,
    fetchedActivities,
    fetchedAccounts,
    isSiplah,
    hasNpwp,
    formatCurrency,
    getDisplayRkasItemUraian,
    onUpdateCard,
    onOpenTarifModal,
}: BkuStep3TaxSummaryProps) {
    const activeCards = kegiatanCards.filter((c) => c.items.length > 0);
    const totalNotaTransaksi = activeCards.reduce((sum, card) => sum + getCardSubtotal(card), 0);
    const totalPajakPusat = activeCards.reduce((sum, card) => sum + (Number(card.total_pajak) || 0), 0);
    const totalPajakDaerah = activeCards.reduce((sum, card) => sum + (Number(card.total_pajak_daerah) || 0), 0);

    return (
        <div className="space-y-4">
            {activeCards.map((card, idx) => {
                const activity = fetchedActivities.find((a) => String(a.id) === String(card.kegiatan_id));
                const account = fetchedAccounts.find((a) => String(a.id) === String(card.rekening_id));
                const cardSubtotal = getCardSubtotal(card);
                const detectedTaxes = detectAccountTaxes(card.rekening_id, card.items, fetchedAccounts);

                return (
                    <div
                        key={card.uid}
                        className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white dark:border-white/10 dark:bg-white/[0.02]"
                    >
                        {/* Header Card Kegiatan */}
                        <div className="flex items-center justify-between border-b border-brand-500/10 bg-pastel-lavender/65 px-5 py-3 dark:border-brand-400/20 dark:bg-brand-500/10">
                            <div className="flex items-center gap-2.5">
                                <span className="flex h-6 w-6 items-center justify-center rounded-lg bg-white text-[11px] font-extrabold text-brand-600 shadow-sm dark:bg-brand-500/20 dark:text-brand-300">
                                    {idx + 1}
                                </span>
                                <h4 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">
                                    Kegiatan {idx + 1}
                                </h4>
                            </div>
                            <StatusBadge tone="violet" dot={false}>
                                Ringkasan Item
                            </StatusBadge>
                        </div>

                        <div className="space-y-4 p-5">
                            <div className="space-y-1 text-[11.5px] text-slate-600 dark:text-slate-300">
                                <div>
                                    <span className="font-bold text-slate-800 dark:text-white">Kegiatan:</span>{' '}
                                    {activity ? `${activity.kode} - ${activity.uraian}` : '-'}
                                </div>
                                <div>
                                    <span className="font-bold text-slate-800 dark:text-white">Rekening:</span>{' '}
                                    {account ? `${account.kode_rekening} - ${account.rincian_objek}` : '-'}
                                </div>
                                {card.uraian_opsional.trim() !== '' && (
                                    <div>
                                        <span className="font-bold text-slate-800 dark:text-white">Uraian Belanja:</span>{' '}
                                        {card.uraian_opsional}
                                    </div>
                                )}
                            </div>

                            {/* Items Breakdown */}
                            <div className="pt-1">
                                <div className="mb-2 text-[10.5px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">
                                    Uraian yang dipilih
                                </div>
                                <div className="space-y-2.5">
                                    {card.items.map((item, i) => {
                                        const displayUraian = getDisplayRkasItemUraian(item);
                                        return (
                                            <div
                                                key={`${item.rkas_id}-${i}`}
                                                className="rounded-xl border border-slate-100 bg-slate-50/70 px-3.5 py-2.5 dark:border-white/5 dark:bg-white/[0.03]"
                                            >
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0 flex-1">
                                                        <div className="text-[12px] font-bold text-slate-800 dark:text-white">
                                                            {displayUraian.primary}
                                                        </div>
                                                        {displayUraian.secondary && (
                                                            <div className="mt-0.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                                                SIKAS: {displayUraian.secondary}
                                                            </div>
                                                        )}
                                                    </div>
                                                    <span className="text-sikas-num shrink-0 text-[12px] font-extrabold text-slate-900 dark:text-white">
                                                        {formatCurrency(item.total)}
                                                    </span>
                                                </div>
                                                <div className="mt-1 text-[10.5px] font-medium text-slate-400 dark:text-slate-500">
                                                    Jumlah:{' '}
                                                    <span className="text-sikas-num font-semibold text-slate-600 dark:text-slate-300">
                                                        {item.volume}
                                                    </span>{' '}
                                                    • Harga:{' '}
                                                    <span className="text-sikas-num font-semibold text-slate-600 dark:text-slate-300">
                                                        {formatCurrency(item.harga_satuan)}
                                                    </span>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="mt-3.5 flex items-center justify-end gap-2 border-t border-slate-100 pt-3 dark:border-white/5">
                                    <span className="text-[11.5px] font-bold text-slate-500 dark:text-slate-400">
                                        Subtotal Kegiatan {idx + 1}:
                                    </span>
                                    <span className="text-sikas-num text-[14px] font-extrabold text-brand-600 dark:text-brand-300">
                                        {formatCurrency(cardSubtotal)}
                                    </span>
                                </div>
                            </div>

                            {/* Per-Kegiatan Tax Controls */}
                            <div className="space-y-3.5 rounded-2xl border border-slate-100 bg-slate-50/60 p-4 dark:border-white/5 dark:bg-white/[0.02]">
                                <label className="inline-flex cursor-pointer items-center gap-2.5">
                                    <input
                                        type="checkbox"
                                        checked={card.has_tax}
                                        onChange={(e) => {
                                            const checked = e.target.checked;
                                            onUpdateCard(card.uid, (prev) => ({
                                                ...prev,
                                                siplah_tax_lock: null,
                                                tax_manually_edited: true,
                                                has_tax: checked,
                                                total_pajak: checked ? prev.total_pajak : 0,
                                            }));
                                        }}
                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                                    />
                                    <span className="text-[12px] font-bold text-slate-800 dark:text-white">
                                        Kenakan pajak pada Kegiatan {idx + 1}
                                    </span>
                                </label>

                                {card.has_tax && (
                                    <div className="space-y-4 rounded-2xl border border-slate-200/80 bg-white p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                        <div className="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                                            <div>
                                                <InputLabel value="Jenis Pajak" />
                                                <select
                                                    value={card.pajak}
                                                    onChange={(e) => {
                                                        const nextPajak = e.target.value;
                                                        onUpdateCard(card.uid, (prev) => ({
                                                            ...prev,
                                                            siplah_tax_lock: null,
                                                            tax_manually_edited: true,
                                                            pajak: nextPajak,
                                                            status_pegawai: nextPajak !== 'PPh 21' ? '' : prev.status_pegawai,
                                                            golongan_asn: nextPajak !== 'PPh 21' ? '' : prev.golongan_asn,
                                                        }));
                                                    }}
                                                    className="mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                >
                                                    <option value="PPN">PPN</option>
                                                    <option value="PPh 21">PPh 21</option>
                                                    <option value="PPh 22">PPh 22</option>
                                                    <option value="PPh 23">PPh 23</option>
                                                    <option value="PPh 4(2)">PPh 4(2)</option>
                                                </select>
                                            </div>
                                            <div>
                                                <InputLabel value="Persen (%)" />
                                                <TextInput
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    value={card.persen_pajak}
                                                    onChange={(e) => {
                                                        const val = e.target.value;
                                                        onUpdateCard(card.uid, (prev) => ({
                                                            ...prev,
                                                            siplah_tax_lock: null,
                                                            tax_manually_edited: true,
                                                            persen_pajak: val,
                                                        }));
                                                    }}
                                                    className="mt-1 text-sikas-num font-bold [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                                    placeholder="Isi persen pajak"
                                                />
                                            </div>
                                            <div>
                                                <InputLabel value="Total Pajak" />
                                                <TextInput
                                                    value={formatCurrency(card.total_pajak)}
                                                    disabled
                                                    className="mt-1 bg-slate-100/80 text-sikas-num font-bold dark:bg-white/[0.04]"
                                                />
                                            </div>
                                        </div>

                                        {isSiplah && Number(card.total_pajak || 0) > 0 && (
                                            <div className="flex items-start gap-2.5 rounded-xl border border-emerald-200/80 bg-pastel-mint/55 px-3.5 py-2.5 dark:border-emerald-400/25 dark:bg-emerald-500/10">
                                                <svg className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                                                    <path strokeLinecap="round" strokeLinejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                <p className="text-[11px] font-semibold leading-relaxed text-emerald-800 dark:text-emerald-200">
                                                    Belanja SIPLah aktif — Pajak <strong>{formatCurrency(card.total_pajak)}</strong> akan otomatis ditandai sudah disetor (<span className="font-mono">No. Bukti: -</span>) pada tanggal transaksi saat disimpan.
                                                </p>
                                            </div>
                                        )}

                                        {card.pajak === 'PPh 21' && detectedTaxes.is_pph21 && (
                                            <div className="border-t border-slate-100 pt-3.5 dark:border-white/5">
                                                <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
                                                    <div>
                                                        <InputLabel value="Status Penerima Honor" />
                                                        <select
                                                            value={card.status_pegawai}
                                                            onChange={(e) => {
                                                                const status = e.target.value as 'ASN' | 'Non-ASN' | '';
                                                                onUpdateCard(card.uid, (prev) => ({
                                                                    ...prev,
                                                                    siplah_tax_lock: null,
                                                                    tax_manually_edited: true,
                                                                    status_pegawai: status,
                                                                    golongan_asn: '',
                                                                    persen_pajak:
                                                                        status === 'Non-ASN'
                                                                            ? String(getTarifPPh21NonASN(cardSubtotal, hasNpwp))
                                                                            : prev.persen_pajak,
                                                                }));
                                                            }}
                                                            className="mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                        >
                                                            <option value="">-- Pilih Status --</option>
                                                            <option value="ASN">ASN (PNS)</option>
                                                            <option value="Non-ASN">Non-ASN</option>
                                                        </select>

                                                        {card.status_pegawai === 'Non-ASN' && (
                                                            <div className="mt-2.5 rounded-xl border border-amber-200/70 bg-pastel-amber/70 p-3 dark:border-amber-400/20 dark:bg-amber-400/10">
                                                                <div className="flex items-center justify-between gap-2">
                                                                    <p className="text-[11px] font-medium text-amber-800 dark:text-amber-200">
                                                                        Tarif: <strong>{card.persen_pajak}%</strong>
                                                                        {hasNpwp ? ' (NPWP)' : ' (Non-NPWP — 2x)'}
                                                                    </p>
                                                                    <button
                                                                        type="button"
                                                                        onClick={onOpenTarifModal}
                                                                        className="text-[11px] font-bold text-brand-600 underline hover:text-brand-700 dark:text-brand-300 dark:hover:text-brand-200"
                                                                    >
                                                                        Info Pajak
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        )}
                                                    </div>

                                                    {card.status_pegawai === 'ASN' && (
                                                        <div className="rounded-xl border border-sky/20 bg-pastel-sky/60 p-3.5 dark:border-sky/20 dark:bg-sky/[0.08]">
                                                            <InputLabel value="Golongan PNS" />
                                                            <select
                                                                value={card.golongan_asn}
                                                                onChange={(e) => {
                                                                    const gol = e.target.value;
                                                                    let rate = '0';
                                                                    if (gol === 'Golongan III') rate = '5';
                                                                    else if (gol === 'Golongan IV') rate = '15';
                                                                    onUpdateCard(card.uid, (prev) => ({
                                                                        ...prev,
                                                                        siplah_tax_lock: null,
                                                                        tax_manually_edited: true,
                                                                        golongan_asn: gol,
                                                                        persen_pajak: rate,
                                                                    }));
                                                                }}
                                                                className="mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                            >
                                                                <option value="">-- Pilih Golongan --</option>
                                                                <option value="Golongan I">Golongan I (0%)</option>
                                                                <option value="Golongan II">Golongan II (0%)</option>
                                                                <option value="Golongan III">Golongan III (5%)</option>
                                                                <option value="Golongan IV">Golongan IV (15%)</option>
                                                            </select>
                                                            {card.golongan_asn && (
                                                                <p className="mt-2 text-[11px] font-medium text-blue-700 dark:text-blue-300">
                                                                    Tarif PPh 21 untuk {card.golongan_asn}:{' '}
                                                                    <strong>{card.persen_pajak}%</strong>
                                                                </p>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                )}

                                {/* Local Tax Checkbox */}
                                <div className="border-t border-slate-100 pt-3 dark:border-white/5">
                                    <label className="inline-flex cursor-pointer items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={card.has_local_tax}
                                            onChange={(e) => {
                                                const checked = e.target.checked;
                                                onUpdateCard(card.uid, (prev) => ({
                                                    ...prev,
                                                    tax_manually_edited: true,
                                                    has_local_tax: checked,
                                                    total_pajak_daerah: checked ? prev.total_pajak_daerah : 0,
                                                }));
                                            }}
                                            className="h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                                        />
                                        <span className="text-[12px] font-bold text-slate-800 dark:text-white">
                                            Kenakan pajak daerah pada Kegiatan {idx + 1}
                                        </span>
                                    </label>
                                </div>

                                {card.has_local_tax && (
                                    <div className="rounded-2xl border border-slate-200/80 bg-white p-4 dark:border-white/10 dark:bg-white/[0.02]">
                                        <div className="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                                            <div>
                                                <InputLabel value="Jenis Pajak Daerah" />
                                                <select
                                                    value={card.pajak_daerah}
                                                    onChange={(e) => {
                                                        const val = e.target.value;
                                                        onUpdateCard(card.uid, (prev) => ({
                                                            ...prev,
                                                            tax_manually_edited: true,
                                                            pajak_daerah: val,
                                                        }));
                                                    }}
                                                    className="mt-1 block w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white"
                                                >
                                                    <option value="SPPD">SPPD</option>
                                                    <option value="PB1">PB1</option>
                                                </select>
                                            </div>
                                            <div>
                                                <InputLabel value="Persen (%)" />
                                                <TextInput
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    value={card.persen_pajak_daerah}
                                                    onChange={(e) => {
                                                        const val = e.target.value;
                                                        onUpdateCard(card.uid, (prev) => ({
                                                            ...prev,
                                                            tax_manually_edited: true,
                                                            persen_pajak_daerah: val,
                                                        }));
                                                    }}
                                                    className="mt-1 text-sikas-num font-bold [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                                />
                                            </div>
                                            <div>
                                                <InputLabel value="Total Pajak Daerah" />
                                                <TextInput
                                                    value={formatCurrency(card.total_pajak_daerah)}
                                                    disabled
                                                    className="mt-1 bg-slate-100/80 text-sikas-num font-bold dark:bg-white/[0.04]"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                );
            })}

            {/* Ringkasan Total Seluruh Nota */}
            <div className="rounded-2xl border border-brand-500/20 bg-pastel-lavender/45 p-4 dark:border-brand-400/20 dark:bg-brand-500/10">
                <div className="mb-2.5 flex items-center justify-between">
                    <span className="text-[11px] font-extrabold uppercase tracking-[0.12em] text-brand-700 dark:text-brand-300">
                        Ringkasan Total 1 Nota
                    </span>
                    <StatusBadge tone="violet" dot={false}>
                        {activeCards.length} Kegiatan
                    </StatusBadge>
                </div>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border border-white/80 bg-white/90 px-3.5 py-2.5 dark:border-white/10 dark:bg-white/[0.04]">
                        <div className="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">
                            Total Belanja Kotor
                        </div>
                        <div className="text-sikas-num mt-0.5 text-[14px] font-extrabold text-slate-900 dark:text-white">
                            {formatCurrency(totalNotaTransaksi)}
                        </div>
                    </div>
                    <div className="rounded-xl border border-white/80 bg-white/90 px-3.5 py-2.5 dark:border-white/10 dark:bg-white/[0.04]">
                        <div className="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">
                            Total Pajak Pusat
                        </div>
                        <div className="text-sikas-num mt-0.5 text-[14px] font-extrabold text-emerald-700 dark:text-emerald-300">
                            {formatCurrency(totalPajakPusat)}
                        </div>
                    </div>
                    <div className="rounded-xl border border-white/80 bg-white/90 px-3.5 py-2.5 dark:border-white/10 dark:bg-white/[0.04]">
                        <div className="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">
                            Total Pajak Daerah
                        </div>
                        <div className="text-sikas-num mt-0.5 text-[14px] font-extrabold text-amber-700 dark:text-amber-300">
                            {formatCurrency(totalPajakDaerah)}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
