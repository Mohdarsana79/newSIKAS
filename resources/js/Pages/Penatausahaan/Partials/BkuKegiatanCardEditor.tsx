import InputLabel from '@/Components/InputLabel';
import SearchableSelect from '@/Components/SearchableSelect';
import TextInput from '@/Components/TextInput';
import StatusBadge from '@/Components/ui/StatusBadge';
import { Trash2 } from 'lucide-react';
import { BkuKegiatanCard, BkuSelectedRkasItem } from './BkuMultiKegiatanTypes';

interface BkuKegiatanCardEditorProps {
    card: BkuKegiatanCard;
    index: number;
    totalCards: number;
    fetchedActivities: any[];
    fetchedAccounts: any[];
    usedPairsByOtherCards: Set<string>;
    availableRkasItems: any[];
    isLoadingItems: boolean;
    showArkasUraian: boolean;
    isEditMode: boolean;
    originalVolumes: Record<number, number>;
    isGeneratingAi: boolean;
    formatCurrency: (num: number | string | undefined | null) => string;
    getDisplayRkasItemUraian: (item: any) => { primary: string; secondary: string | null };
    onSelectActivity: (cardUid: string, activityId: string) => void;
    onSelectAccount: (cardUid: string, accountId: string) => void;
    onChangeUraianOpsional: (cardUid: string, value: string) => void;
    onGenerateAiUraian: (cardUid: string, isRegenerate: boolean) => void;
    onToggleItem: (cardUid: string, rkasItem: any, isChecked: boolean) => void;
    onToggleSelectAll: (cardUid: string, isChecked: boolean) => void;
    onUpdateItemVolume: (cardUid: string, rkasId: number, volume: number) => void;
    onUpdateItemHargaSatuan: (cardUid: string, rkasId: number, hargaSatuan: number) => void;
    onRemoveCard: (cardUid: string) => void;
    duplicateErrorMessage?: string | null;
}

export default function BkuKegiatanCardEditor({
    card,
    index,
    totalCards,
    fetchedActivities,
    fetchedAccounts,
    usedPairsByOtherCards,
    availableRkasItems,
    isLoadingItems,
    showArkasUraian,
    isEditMode,
    originalVolumes,
    isGeneratingAi,
    formatCurrency,
    getDisplayRkasItemUraian,
    onSelectActivity,
    onSelectAccount,
    onChangeUraianOpsional,
    onGenerateAiUraian,
    onToggleItem,
    onToggleSelectAll,
    onUpdateItemVolume,
    onUpdateItemHargaSatuan,
    onRemoveCard,
    duplicateErrorMessage = null,
}: BkuKegiatanCardEditorProps) {
    const isSelected = (rkasId: number) =>
        card.items.some((i) => Number(i.rkas_id) === Number(rkasId));

    const getSelectedItem = (rkasId: number): BkuSelectedRkasItem | undefined =>
        card.items.find((i) => Number(i.rkas_id) === Number(rkasId));

    // Rekening yang tersedia untuk kegiatan terpilih, kecualikan pasangan (kegiatan + rekening) yang sudah dipakai kartu lain
    const availableAccounts = fetchedAccounts.filter((acc: any) => {
        if (!card.kegiatan_id) return false;
        if (String(acc.kegiatan_id) !== String(card.kegiatan_id)) return false;
        const pairKey = `${card.kegiatan_id}-${acc.id}`;
        if (String(acc.id) === String(card.rekening_id)) return true;
        return !usedPairsByOtherCards.has(pairKey);
    });

    // Kegiatan yang masih memiliki minimal 1 rekening belum dipakai kartu lain (tetap izinkan kegiatan aktif)
    const availableActivities = fetchedActivities.filter((act: any) => {
        if (String(act.id) === String(card.kegiatan_id)) return true;
        return fetchedAccounts.some((acc: any) => {
            if (String(acc.kegiatan_id) !== String(act.id)) return false;
            return !usedPairsByOtherCards.has(`${act.id}-${acc.id}`);
        });
    });

    return (
        <div
            className={`rounded-2xl border bg-white dark:bg-white/[0.02] ${
                duplicateErrorMessage
                    ? 'border-rose-300 ring-2 ring-rose-500/15 dark:border-rose-500/45 dark:ring-rose-500/20'
                    : 'border-slate-200/80 dark:border-white/10'
            }`}
        >
            {/* Neo-Bento Pastel Lavender Header */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-t-2xl border-b border-brand-500/10 bg-pastel-lavender/65 px-5 py-3.5 dark:border-brand-400/20 dark:bg-brand-500/10">
                <div className="flex items-center gap-2.5">
                    <span className="flex h-6 w-6 items-center justify-center rounded-lg bg-white text-[11px] font-extrabold text-brand-600 shadow-sm dark:bg-brand-500/20 dark:text-brand-300">
                        {index + 1}
                    </span>
                    <h3 className="text-[13px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                        Kegiatan {index + 1}
                    </h3>
                    {card.bku_id && (
                        <span className="rounded-md bg-white/80 px-2 py-0.5 text-[10px] font-bold text-slate-600 ring-1 ring-slate-200/70 dark:bg-white/10 dark:text-slate-300 dark:ring-white/10">
                            Tersimpan
                        </span>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <StatusBadge tone="violet" dot={false}>
                        Rincian RKAS
                    </StatusBadge>
                    {totalCards > 1 && (
                        <button
                            type="button"
                            onClick={() => onRemoveCard(card.uid)}
                            className="inline-flex items-center gap-1 rounded-xl border border-rose-200/80 bg-rose-50/90 px-2.5 py-1 text-[11px] font-bold text-rose-600 transition hover:bg-rose-100 dark:border-rose-500/25 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20"
                            title={`Hapus Kegiatan ${index + 1}`}
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                            <span>Hapus</span>
                        </button>
                    )}
                </div>
            </div>

            <div className="space-y-4 p-5">
                {/* Kegiatan Select */}
                <div>
                    <InputLabel value="Kegiatan" />
                    <SearchableSelect
                        value={card.kegiatan_id}
                        onChange={(val) => onSelectActivity(card.uid, String(val))}
                        options={availableActivities}
                        searchFields={['kode', 'uraian']}
                        displayColumns={[
                            { header: 'Kode', field: 'kode', width: 'w-24' },
                            { header: 'Uraian Kegiatan', field: 'uraian' },
                        ]}
                        labelRenderer={(opt) => `${opt.kode} - ${opt.uraian}`}
                        placeholder="Pilih Jenis Kegiatan"
                    />
                </div>

                {/* Rekening Belanja Select */}
                <div>
                    <InputLabel value="Rekening Belanja" />
                    <SearchableSelect
                        value={card.rekening_id}
                        onChange={(val) => onSelectAccount(card.uid, String(val))}
                        options={availableAccounts}
                        searchFields={['kode_rekening', 'rincian_objek']}
                        displayColumns={[
                            { header: 'Kode', field: 'kode_rekening', width: 'w-32' },
                            { header: 'Nama Rekening', field: 'rincian_objek' },
                        ]}
                        labelRenderer={(opt) => `${opt.kode_rekening} - ${opt.rincian_objek}`}
                        placeholder={
                            card.kegiatan_id ? 'Pilih Rekening Belanja' : 'Pilih kegiatan terlebih dahulu'
                        }
                        className={!card.kegiatan_id ? 'pointer-events-none opacity-50' : ''}
                    />
                </div>

                {duplicateErrorMessage && (
                    <div
                        role="alert"
                        className="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/90 px-3.5 py-2.5 text-[11.5px] font-bold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-200"
                    >
                        <svg className="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{duplicateErrorMessage}</span>
                    </div>
                )}

                {/* Uraian Belanja (Opsional) */}
                <div>
                    <div className="mb-1.5 flex items-center justify-between gap-2">
                        <InputLabel value="Uraian Belanja (Opsional)" className="!mb-0" />
                        <div className="flex items-center gap-1.5">
                            <button
                                type="button"
                                onClick={() => onGenerateAiUraian(card.uid, false)}
                                disabled={isGeneratingAi}
                                className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-gradient-to-r from-brand-500 via-brand-600 to-brand-700 px-3 py-1.5 text-[10.5px] font-bold text-white shadow-sm transition-all duration-150 hover:from-brand-600 hover:via-brand-700 hover:to-brand-800 disabled:cursor-not-allowed disabled:opacity-60"
                                title="Buat uraian belanja otomatis menggunakan Asisten AI"
                            >
                                {isGeneratingAi ? (
                                    <>
                                        <svg className="h-3.5 w-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
                                        </svg>
                                        <span>Menyusun Uraian...</span>
                                    </>
                                ) : (
                                    <>
                                        <svg className="h-3.5 w-3.5 text-amber-300" fill="currentColor" viewBox="0 0 20 20">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                                        </svg>
                                        <span>Asisten AI</span>
                                    </>
                                )}
                            </button>
                            {card.uraian_opsional && (
                                <button
                                    type="button"
                                    onClick={() => onGenerateAiUraian(card.uid, true)}
                                    disabled={isGeneratingAi}
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-slate-200/90 bg-slate-100 px-2.5 py-1.5 text-[10.5px] font-bold text-slate-700 transition-colors hover:bg-slate-200 disabled:opacity-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10"
                                    title="Buat variasi redaksi kalimat alternatif"
                                >
                                    <svg className="h-3 w-3 text-brand-600 dark:text-brand-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            strokeWidth={2}
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                                        />
                                    </svg>
                                    <span>Variasi</span>
                                </button>
                            )}
                        </div>
                    </div>
                    <textarea
                        value={card.uraian_opsional}
                        onChange={(e) => onChangeUraianOpsional(card.uid, e.target.value)}
                        className="w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-medium text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10"
                        rows={2}
                        placeholder="Detail uraian belanja (jika ada)"
                    />
                    <p className="mt-1.5 flex items-center text-[10.5px] font-medium text-rose-500 dark:text-rose-400">
                        <svg className="mr-1.5 h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Uraian akan otomatis oleh sistem menggunakan uraian rekening belanja jika uraian belanja tidak diisi
                    </p>
                </div>

                {/* Items Section */}
                {card.rekening_id && (
                    <div className="border-t border-slate-100 pt-5 dark:border-white/5">
                        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <h4 className="text-[12.5px] font-extrabold text-slate-900 dark:text-white">Uraian</h4>
                                {showArkasUraian && (
                                    <span className="inline-flex items-center rounded-full bg-lime-400/20 px-2.5 py-0.5 text-[10px] font-extrabold text-lime-800 dark:bg-lime-400/15 dark:text-lime-300">
                                        Mode Uraian Arkas
                                    </span>
                                )}
                            </div>
                            <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-1.5 dark:border-white/10 dark:bg-white/5">
                                <input
                                    type="checkbox"
                                    className="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20"
                                    checked={
                                        availableRkasItems.length > 0 &&
                                        availableRkasItems.every((item) => isSelected(item.id))
                                    }
                                    onChange={(e) => onToggleSelectAll(card.uid, e.target.checked)}
                                />
                                <span className="text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                    Pilih semua uraian
                                </span>
                            </label>
                        </div>

                        <p className="mb-4 text-[11px] font-medium text-slate-400 dark:text-slate-500">
                            Total RKAS: {availableRkasItems.length} | Dipilih: {card.items.length} | Sisa:{' '}
                            {Math.max(0, availableRkasItems.length - card.items.length)}
                        </p>

                        {isLoadingItems ? (
                            <div className="flex items-center justify-center gap-2 py-6 text-xs font-medium text-slate-500 dark:text-slate-400">
                                <svg className="h-4 w-4 animate-spin text-brand-500" viewBox="0 0 24 24" fill="none">
                                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
                                </svg>
                                <span>Memuat uraian RKAS...</span>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {availableRkasItems.map((item: any) => {
                                    const displayUraian = getDisplayRkasItemUraian(item);
                                    const selected = isSelected(item.id);
                                    const currentSelectedItem = getSelectedItem(item.id);
                                    const selectedVol = Number(currentSelectedItem?.volume || 0);
                                    const origVol = originalVolumes[Number(item.id)] || 0;
                                    const rkasHarga = Number(item.harga_satuan) || 0;
                                    const currentHarga = Number(currentSelectedItem?.harga_satuan ?? rkasHarga) || 0;
                                    const hargaDiff = currentHarga - rkasHarga;
                                    const isHargaChanged = Math.abs(hargaDiff) >= 1;
                                    const subtotalItem = selectedVol * currentHarga;

                                    return (
                                        <div
                                            key={item.id}
                                            className={`rounded-2xl border p-4 transition-colors ${
                                                selected
                                                    ? 'border-brand-300 bg-pastel-lavender/35 dark:border-brand-500/30 dark:bg-brand-500/[0.06]'
                                                    : 'border-slate-100 bg-slate-50/50 dark:border-white/5 dark:bg-white/[0.02]'
                                            }`}
                                        >
                                            <div className="flex items-start gap-3">
                                                <input
                                                    type="checkbox"
                                                    checked={selected}
                                                    onChange={(e) => onToggleItem(card.uid, item, e.target.checked)}
                                                    className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 shadow-sm focus:ring-lime-200/60 dark:border-white/20 dark:bg-white/5"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <span className="block text-[12px] font-bold text-slate-800 dark:text-white">
                                                        {displayUraian.primary}
                                                    </span>
                                                    {displayUraian.secondary && (
                                                        <span className="mt-0.5 block text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                            SIKAS: {displayUraian.secondary}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            {selected && (
                                                <div className="mt-3.5 grid grid-cols-1 gap-4 pl-7 md:grid-cols-2">
                                                    <div>
                                                        <InputLabel value="Jumlah yang akan dibelanjakan" />
                                                        <div className="relative mt-1">
                                                            <TextInput
                                                                type="number"
                                                                className="pr-24 text-sikas-num font-bold"
                                                                value={currentSelectedItem?.volume}
                                                                onChange={(e) =>
                                                                    onUpdateItemVolume(
                                                                        card.uid,
                                                                        Number(item.id),
                                                                        parseFloat(e.target.value) || 0,
                                                                    )
                                                                }
                                                                placeholder="0"
                                                            />
                                                            <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5">
                                                                <span className="rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                                    Maks: {item.sisa_volume}
                                                                </span>
                                                            </div>
                                                        </div>
                                                        {selectedVol > item.sisa_volume &&
                                                            (isEditMode && origVol > 0 && selectedVol <= origVol ? (
                                                                <p className="mt-1 text-[10.5px] font-semibold text-amber-600 dark:text-amber-400">
                                                                    Melebihi sisa volume RKAS saat ini (Maks: {item.sisa_volume}), tetapi tetap dapat dilanjutkan karena tidak menambah volume transaksi ({origVol}).
                                                                </p>
                                                            ) : (
                                                                <p className="mt-1 text-[10.5px] font-semibold text-rose-500">
                                                                    Jumlah melebihi volume yang tersedia!
                                                                </p>
                                                            ))}
                                                        <p className="mt-1.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                            Sisa volume kumulatif:{' '}
                                                            <span className="font-bold text-slate-700 dark:text-slate-200">
                                                                {item.sisa_volume} {item.satuan}
                                                            </span>
                                                        </p>
                                                    </div>

                                                    <div>
                                                        <div className="flex items-center justify-between gap-2">
                                                            <InputLabel value="Harga Satuan" />
                                                            {isHargaChanged && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        onUpdateItemHargaSatuan(
                                                                            card.uid,
                                                                            Number(item.id),
                                                                            rkasHarga,
                                                                        )
                                                                    }
                                                                    className="rounded-lg bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600 transition hover:bg-slate-200 dark:bg-white/10 dark:text-slate-300 dark:hover:bg-white/15"
                                                                    title={`Kembalikan ke harga RKAS (${formatCurrency(rkasHarga)})`}
                                                                >
                                                                    Reset RKAS
                                                                </button>
                                                            )}
                                                        </div>
                                                        <div className="relative mt-1">
                                                            <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                                                                <span className="text-[12px] font-bold text-slate-400 dark:text-slate-500">
                                                                    Rp
                                                                </span>
                                                            </div>
                                                            <TextInput
                                                                inputMode="numeric"
                                                                className={`!pl-10 text-sikas-num font-bold ${
                                                                    currentHarga <= 0
                                                                        ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-200/60 dark:border-rose-500/60'
                                                                        : ''
                                                                }`}
                                                                value={
                                                                    currentHarga > 0
                                                                        ? new Intl.NumberFormat('id-ID', {
                                                                              maximumFractionDigits: 2,
                                                                          }).format(currentHarga)
                                                                        : ''
                                                                }
                                                                onChange={(e) => {
                                                                    const digits = e.target.value.replace(/[^0-9]/g, '');
                                                                    const parsed = digits ? parseInt(digits, 10) : 0;
                                                                    onUpdateItemHargaSatuan(
                                                                        card.uid,
                                                                        Number(item.id),
                                                                        parsed,
                                                                    );
                                                                }}
                                                                placeholder="0"
                                                            />
                                                        </div>
                                                        {currentHarga <= 0 ? (
                                                            <p className="mt-1.5 text-[10.5px] font-semibold text-rose-500">
                                                                Harga satuan harus lebih dari Rp 0
                                                            </p>
                                                        ) : isHargaChanged ? (
                                                            <p
                                                                className={`mt-1.5 text-[10.5px] font-semibold ${
                                                                    hargaDiff < 0
                                                                        ? 'text-emerald-600 dark:text-emerald-400'
                                                                        : 'text-amber-600 dark:text-amber-400'
                                                                }`}
                                                            >
                                                                {hargaDiff < 0
                                                                    ? `Lebih rendah ${formatCurrency(Math.abs(hargaDiff))} dari RKAS (${formatCurrency(rkasHarga)})`
                                                                    : `Lebih tinggi ${formatCurrency(hargaDiff)} dari RKAS (${formatCurrency(rkasHarga)})`}{' '}
                                                                • Subtotal: {formatCurrency(subtotalItem)}
                                                            </p>
                                                        ) : (
                                                            <p className="mt-1.5 text-[10.5px] font-medium text-slate-500 dark:text-slate-400">
                                                                Harga RKAS: {formatCurrency(rkasHarga)} • Subtotal:{' '}
                                                                <span className="font-bold text-slate-700 dark:text-slate-200">
                                                                    {formatCurrency(subtotalItem)}
                                                                </span>
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}

                                {availableRkasItems.length === 0 && (
                                    <p className="py-4 text-center text-[11.5px] font-medium italic text-slate-400 dark:text-slate-500">
                                        Tidak ada uraian tersedia untuk rekening ini.
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                )}

                {totalCards > 1 && card.items.length === 0 && (
                    <div className="rounded-xl border border-amber-200/80 bg-amber-50/70 px-3.5 py-2 text-[11px] font-semibold text-amber-800 dark:border-amber-400/20 dark:bg-amber-500/10 dark:text-amber-300">
                        Pilih minimal 1 uraian RKAS pada Kegiatan {index + 1}, atau klik Hapus bila kartu ini tidak digunakan.
                    </div>
                )}
            </div>
        </div>
    );
}
