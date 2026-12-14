export interface BkuSelectedRkasItem {
    rkas_id: number;
    uraian: string;
    uraian_arkas?: string;
    volume: number;
    sisa_volume_limit: number;
    satuan: string;
    harga_satuan: number;
    total: number;
    kegiatan_id: string;
    rekening_id: string;
}

export interface BkuSiplahTaxLock {
    itemsKey: string;
    hasTax: boolean;
    pajak: string;
    persenPajak: string;
    totalPajak: number;
}

export interface BkuKegiatanCard {
    uid: string;
    bku_id: number | null;
    kegiatan_id: string;
    rekening_id: string;
    uraian_opsional: string;
    items: BkuSelectedRkasItem[];
    has_tax: boolean;
    pajak: string;
    persen_pajak: string;
    total_pajak: number;
    status_pegawai: 'ASN' | 'Non-ASN' | '';
    golongan_asn: string;
    has_local_tax: boolean;
    pajak_daerah: string;
    persen_pajak_daerah: string;
    total_pajak_daerah: number;
    tax_manually_edited: boolean;
    siplah_tax_lock?: BkuSiplahTaxLock | null;
}

export interface DetectedAccountTaxes {
    is_ppn: boolean;
    is_pph21: boolean;
    is_pph22: boolean;
    is_pph23: boolean;
    is_pph4: boolean;
}

let cardSequence = 0;

export function generateCardUid(prefix = 'keg'): string {
    cardSequence += 1;
    return `${prefix}-${Date.now()}-${cardSequence}`;
}

export function createEmptyKegiatanCard(uid?: string): BkuKegiatanCard {
    return {
        uid: uid || generateCardUid(),
        bku_id: null,
        kegiatan_id: '',
        rekening_id: '',
        uraian_opsional: '',
        items: [],
        has_tax: false,
        pajak: 'PPN',
        persen_pajak: '',
        total_pajak: 0,
        status_pegawai: '',
        golongan_asn: '',
        has_local_tax: false,
        pajak_daerah: 'PB1',
        persen_pajak_daerah: '',
        total_pajak_daerah: 0,
        tax_manually_edited: false,
        siplah_tax_lock: null,
    };
}

export function getCardSubtotal(card: BkuKegiatanCard): number {
    return (card.items || []).reduce((sum, item) => sum + (Number(item.total) || 0), 0);
}

export function getCardItemsKey(card: BkuKegiatanCard): string {
    return (card.items || [])
        .map((item) => `${Number(item.rkas_id)}`)
        .sort()
        .join(',');
}

// Tarif PPh 21 Non-PNS sesuai PP 58 Tahun 2023 & PMK 168 Tahun 2023
export const TARIF_PPH21_DENGAN_NPWP = [
    { min: 0, max: 5400000, rate: 0 },
    { min: 5400000, max: 5650000, rate: 0.25 },
    { min: 5650000, max: 5950000, rate: 0.5 },
    { min: 5950000, max: 6300000, rate: 0.75 },
    { min: 6300000, max: 6750000, rate: 1 },
    { min: 6750000, max: 7500000, rate: 1.25 },
    { min: 7500000, max: 8550000, rate: 1.5 },
    { min: 8550000, max: 9650000, rate: 1.75 },
    { min: 9650000, max: 10050000, rate: 2 },
    { min: 10050000, max: 10350000, rate: 2.25 },
    { min: 10350000, max: 10700000, rate: 2.5 },
    { min: 10700000, max: 11050000, rate: 3 },
    { min: 11050000, max: 11600000, rate: 3.5 },
    { min: 11600000, max: 12500000, rate: 4 },
    { min: 12500000, max: 13750000, rate: 5 },
    { min: 13750000, max: 15100000, rate: 6 },
];

export const TARIF_PPH21_TANPA_NPWP = [
    { min: 0, max: 5400000, rate: 0 },
    { min: 5400000, max: 5650000, rate: 0.5 },
    { min: 5650000, max: 5950000, rate: 1 },
    { min: 5950000, max: 6300000, rate: 1.5 },
    { min: 6300000, max: 6750000, rate: 2 },
    { min: 6750000, max: 7500000, rate: 2.5 },
    { min: 7500000, max: 8550000, rate: 3 },
    { min: 8550000, max: 9650000, rate: 3.5 },
    { min: 9650000, max: 10050000, rate: 4 },
    { min: 10050000, max: 10350000, rate: 4.5 },
    { min: 10350000, max: 10700000, rate: 5 },
    { min: 10700000, max: 11050000, rate: 6 },
    { min: 11050000, max: 11600000, rate: 7 },
    { min: 11600000, max: 12500000, rate: 8 },
    { min: 12500000, max: 13750000, rate: 10 },
    { min: 13750000, max: 15100000, rate: 12 },
];

export function getTarifPPh21NonASN(totalTransaksi: number, hasNpwp: boolean): number {
    const tarif = hasNpwp ? TARIF_PPH21_DENGAN_NPWP : TARIF_PPH21_TANPA_NPWP;
    for (const t of tarif) {
        if (totalTransaksi >= t.min && totalTransaksi < t.max) return t.rate;
    }
    return tarif[tarif.length - 1].rate;
}

export function detectAccountTaxes(
    rekeningId: string,
    items: BkuSelectedRkasItem[],
    fetchedAccounts: any[],
): DetectedAccountTaxes {
    const rekeningIds = Array.from(
        new Set(
            [rekeningId, ...(items || []).map((i) => String(i.rekening_id || ''))].filter(Boolean),
        ),
    );
    const selectedAccounts = fetchedAccounts.filter((acc: any) =>
        rekeningIds.includes(String(acc.id)),
    );

    return {
        is_ppn: selectedAccounts.some((a: any) => Boolean(a.is_ppn)),
        is_pph21: selectedAccounts.some((a: any) => Boolean(a.is_pph21)),
        is_pph22: selectedAccounts.some((a: any) => Boolean(a.is_pph22)),
        is_pph23: selectedAccounts.some((a: any) => Boolean(a.is_pph23)),
        is_pph4: selectedAccounts.some((a: any) => Boolean(a.is_pph4)),
    };
}

export function recalculateCardTaxes(
    card: BkuKegiatanCard,
    totalNotaTransaksi: number,
    hasNpwp: boolean,
    fetchedAccounts: any[],
    allowAutoDetect: boolean,
): BkuKegiatanCard {
    const cardSubtotal = getCardSubtotal(card);
    const itemsKey = getCardItemsKey(card);

    let hasTax = card.has_tax;
    let pajak = card.pajak;
    let persenPajak = card.persen_pajak;

    const siplahLock = card.siplah_tax_lock;
    if (
        siplahLock &&
        siplahLock.itemsKey === itemsKey &&
        hasTax === siplahLock.hasTax &&
        pajak === siplahLock.pajak &&
        String(persenPajak) === String(siplahLock.persenPajak)
    ) {
        const nextLocalTax =
            card.has_local_tax && card.persen_pajak_daerah
                ? Math.floor(cardSubtotal * (Number(card.persen_pajak_daerah) / 100))
                : 0;
        if (card.total_pajak === siplahLock.totalPajak && card.total_pajak_daerah === nextLocalTax) {
            return card;
        }
        return {
            ...card,
            total_pajak: siplahLock.totalPajak,
            total_pajak_daerah: nextLocalTax,
        };
    }

    if (allowAutoDetect && !card.tax_manually_edited && card.items.length > 0 && fetchedAccounts.length > 0) {
        const taxes = detectAccountTaxes(card.rekening_id, card.items, fetchedAccounts);

        if (taxes.is_pph21) {
            hasTax = true;
            pajak = 'PPh 21';
        } else if (taxes.is_pph23 && !taxes.is_pph21) {
            if (taxes.is_ppn && totalNotaTransaksi >= 2000000) {
                hasTax = true;
                pajak = 'PPN';
                persenPajak = '11';
            } else {
                hasTax = true;
                pajak = 'PPh 23';
                persenPajak = hasNpwp ? '2' : '4';
            }
        } else if (taxes.is_pph22) {
            hasTax = true;
            pajak = 'PPh 22';
            persenPajak = hasNpwp ? '1.5' : '3';
        } else if (taxes.is_ppn && totalNotaTransaksi >= 2000000) {
            hasTax = true;
            pajak = 'PPN';
            persenPajak = '11';
        } else {
            hasTax = false;
        }
    }

    let totalPajak = 0;
    if (hasTax && persenPajak !== '' && persenPajak !== null && persenPajak !== undefined) {
        const persen = Number(persenPajak);
        if (!Number.isNaN(persen)) {
            totalPajak =
                pajak === 'PPN'
                    ? Math.floor(cardSubtotal * (persen / (100 + persen)))
                    : Math.floor(cardSubtotal * (persen / 100));
        }
    }

    let totalPajakDaerah = 0;
    if (
        card.has_local_tax &&
        card.persen_pajak_daerah !== '' &&
        card.persen_pajak_daerah !== null &&
        card.persen_pajak_daerah !== undefined
    ) {
        const persenDaerah = Number(card.persen_pajak_daerah);
        if (!Number.isNaN(persenDaerah)) {
            totalPajakDaerah = Math.floor(cardSubtotal * (persenDaerah / 100));
        }
    }

    if (
        hasTax === card.has_tax &&
        pajak === card.pajak &&
        String(persenPajak) === String(card.persen_pajak) &&
        totalPajak === card.total_pajak &&
        totalPajakDaerah === card.total_pajak_daerah
    ) {
        return card;
    }

    return {
        ...card,
        has_tax: hasTax,
        pajak,
        persen_pajak: persenPajak,
        total_pajak: totalPajak,
        total_pajak_daerah: totalPajakDaerah,
    };
}

export function buildKegiatanCardsFromBkuRows(rows: any[]): {
    cards: BkuKegiatanCard[];
    seedVolumesByCardUid: Record<string, Record<number, number>>;
} {
    const seedVolumesByCardUid: Record<string, Record<number, number>> = {};

    const cards = rows.map((row: any, idx: number) => {
        const uid = generateCardUid(`edit-${row.id || idx}`);
        const details = row.uraian_details || row.uraianDetails || [];
        const kegId = String(row.kode_kegiatan_id || row.kode_kegiatan?.id || details[0]?.kode_kegiatan_id || '');
        const rekId = String(
            row.rekening_belanja_id || row.rekening_belanja?.id || details[0]?.rekening_belanja_id || details[0]?.rekening_id || '',
        );

        const mappedItems: BkuSelectedRkasItem[] = details.map((d: any) => ({
            rkas_id:
                Number(
                    d.rkas_id ||
                        d.rkas_perubahan_id ||
                        d.kinerja_rkas_id ||
                        d.kinerja_rkas_perubahan_id ||
                        d.silpa_rkas_id ||
                        d.kinerja_silpa_rkas_id ||
                        d.bosda_rkas_id ||
                        d.bosda_rkas_perubahan_id ||
                        0,
                ) || 0,
            uraian: d.uraian || '',
            uraian_arkas: d.uraian_arkas || '',
            volume: Number(d.volume || 0),
            sisa_volume_limit: Number(d.volume || 0),
            satuan: d.satuan || '',
            harga_satuan: Number(d.harga_satuan || 0),
            total: Number(d.jumlah || d.volume * d.harga_satuan || 0),
            kegiatan_id: String(d.kode_kegiatan_id || kegId),
            rekening_id: String(d.rekening_belanja_id || rekId),
        }));

        const seedVolumes: Record<number, number> = {};
        mappedItems.forEach((mi) => {
            if (mi.rkas_id > 0) {
                seedVolumes[mi.rkas_id] = (seedVolumes[mi.rkas_id] || 0) + Number(mi.volume || 0);
            }
        });
        seedVolumesByCardUid[uid] = seedVolumes;

        const hasTax = !!(row.pajak && Number(row.total_pajak) > 0);
        const hasLocalTax = !!(row.pajak_daerah && Number(row.total_pajak_daerah) > 0);

        return {
            uid,
            bku_id: Number(row.id) || null,
            kegiatan_id: kegId,
            rekening_id: rekId,
            uraian_opsional: row.uraian_opsional || '',
            items: mappedItems,
            has_tax: hasTax,
            pajak: row.pajak || 'PPN',
            persen_pajak: row.persen_pajak !== null && row.persen_pajak !== undefined ? String(row.persen_pajak) : '',
            total_pajak: Number(row.total_pajak || 0),
            status_pegawai: '',
            golongan_asn: '',
            has_local_tax: hasLocalTax,
            pajak_daerah: row.pajak_daerah || 'PB1',
            persen_pajak_daerah:
                row.persen_pajak_daerah !== null && row.persen_pajak_daerah !== undefined
                    ? String(row.persen_pajak_daerah)
                    : '',
            total_pajak_daerah: Number(row.total_pajak_daerah || 0),
            tax_manually_edited: true,
            siplah_tax_lock: null,
        } satisfies BkuKegiatanCard;
    });

    return {
        cards: cards.length > 0 ? cards : [createEmptyKegiatanCard()],
        seedVolumesByCardUid,
    };
}
