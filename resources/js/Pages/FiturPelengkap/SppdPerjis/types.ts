export type RincianBiayaKategori = 'uang_harian' | 'transportasi' | 'penginapan' | 'lainnya';

export interface PengikutItem {
    nama: string;
    tanggal_lahir: string;
    keterangan: string;
}

export interface RincianBiayaItem {
    kategori: RincianBiayaKategori;
    uraian: string;
    qty: number;
    satuan: string;
    tarif: number;
    subtotal: number;
}

export interface BkuComparison {
    bku_id: number;
    bku_nominal: number;
    total_perjis: number;
    selisih: number;
    status: 'match' | 'under' | 'over';
    warning: string | null;
}

export interface SppdItem {
    id: number;
    number: number;
    variant: string;
    tahun_anggaran: number;
    penganggaran_id?: number | null;
    buku_kas_umum_id?: number | null;
    bku_label?: string | null;
    lembar_ke?: string | null;
    kode_no?: string | null;
    nomor_sppd: string;
    ppk_jabatan: string;
    ppk_nama: string;
    ppk_nip?: string | null;
    pegawai_nama: string;
    pegawai_nip?: string | null;
    pegawai_pangkat_golongan?: string | null;
    pegawai_jabatan?: string | null;
    tingkat_biaya?: string | null;
    maksud_perjalanan: string;
    alat_angkutan?: string | null;
    tempat_berangkat: string;
    tempat_tujuan: string;
    tanggal_berangkat_raw: string;
    tanggal_kembali_raw: string;
    tanggal_display: string;
    lama_perjalanan: number;
    pengikut: PengikutItem[];
    pengikut_count: number;
    instansi_pembebanan?: string | null;
    akun_mak?: string | null;
    keterangan_lain?: string | null;
    dikeluarkan_di?: string | null;
    tanggal_dikeluarkan_raw?: string;
    visum_berangkat_jabatan?: string | null;
    visum_berangkat_nama?: string | null;
    visum_berangkat_nip?: string | null;
    catatan_lain_visum?: string | null;
    perhatian_visum?: string | null;
    custom_variables?: Record<string, string>;
    kwitansi_count: number;
    preview_url: string;
    pdf_url: string;
}

export interface KwitansiPerjisItem {
    id: number;
    number: number;
    variant: string;
    tahun_anggaran: number;
    penganggaran_id?: number | null;
    buku_kas_umum_id?: number | null;
    sppd_id?: number | null;
    sppd_nomor?: string | null;
    nomor_rincian: string;
    kode_sub_kegiatan?: string | null;
    kode_rekening?: string | null;
    no_bukti?: string | null;
    terima_dari: string;
    peserta_nama: string;
    peserta_nip?: string | null;
    peserta_jabatan?: string | null;
    peserta_pangkat_golongan?: string | null;
    tempat_tujuan: string;
    tujuan_singkat?: string | null;
    maksud_perjalanan?: string | null;
    tanggal_berangkat_raw: string;
    tanggal_kembali_raw: string;
    tanggal_tugas_display: string;
    lama_dinas: number;
    tingkat_perjalanan?: string | null;
    uraian_keperluan_override?: string | null;
    untuk_keperluan: string;
    rincian_biaya: RincianBiayaItem[];
    total_uang_harian: number;
    total_transportasi: number;
    total_penginapan: number;
    total_lainnya: number;
    jumlah_biaya: number;
    terbilang: string;
    tanggal_kwitansi_raw?: string;
    tanggal_kwitansi_display: string;
    kpa_jabatan?: string | null;
    kpa_nama?: string | null;
    kpa_nip?: string | null;
    bendahara_jabatan?: string | null;
    bendahara_nama?: string | null;
    bendahara_nip?: string | null;
    penerima_jabatan?: string | null;
    custom_variables?: Record<string, string>;
    bku_comparison?: BkuComparison | null;
    preview_url: string;
    pdf_url: string;
}

export interface TahunOption {
    id: number;
    penganggaran_id: number | null;
    tahun_anggaran: string;
}

export interface BkuOption {
    id: number;
    penganggaran_id: number;
    tahun_anggaran: number;
    no_bukti: string;
    kode_sub_kegiatan: string;
    nama_kegiatan: string;
    kode_rekening: string;
    rincian_objek: string;
    uraian: string;
    tanggal: string;
    tanggal_display: string;
    nominal: number;
}

export interface PtkOption {
    id: number;
    tahun: number;
    nama: string;
    nip_nuptk: string;
    jabatan: string;
    jenis_ptk_arkas: number;
}

export interface SppdPesertaChoice {
    key: string;
    label: string;
    nama: string;
    nip: string;
    jabatan: string;
    pangkat_golongan: string;
}

export interface SppdOption {
    id: number;
    tahun_anggaran: number;
    buku_kas_umum_id: number | null;
    kode_sub_kegiatan: string;
    kode_rekening: string;
    no_bukti: string;
    nomor_sppd: string;
    tempat_tujuan: string;
    maksud_perjalanan: string;
    tanggal_berangkat: string;
    tanggal_kembali: string;
    lama_perjalanan: number;
    tingkat_biaya: string;
    ppk_jabatan: string;
    ppk_nama: string;
    ppk_nip: string;
    peserta_choices: SppdPesertaChoice[];
}

export interface SppdPerjisDefaults {
    tahun_anggaran: number;
    penganggaran_id: number | null;
    sumber_dana: string;
    nama_sekolah: string;
    tempat_berangkat: string;
    dikeluarkan_di: string;
    instansi_pembebanan: string;
    ppk_jabatan: string;
    ppk_nama: string;
    ppk_nip: string;
    visum_berangkat_jabatan: string;
    visum_berangkat_nama: string;
    visum_berangkat_nip: string;
    perhatian_visum: string;
    kpa_jabatan: string;
    kpa_nama: string;
    kpa_nip: string;
    bendahara_jabatan: string;
    bendahara_nama: string;
    bendahara_nip: string;
    penerima_jabatan: string;
    terima_dari: string;
}

export interface PerjisSummaryStats {
    total_dokumen: number;
    total_biaya: number;
    total_uang_harian: number;
    total_transportasi: number;
    total_penginapan: number;
    total_lainnya: number;
}

export const SELECT_CLASS =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const TEXTAREA_CLASS =
    'mt-1.5 block w-full rounded-2xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-[12px] font-semibold text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-lime-400 focus:outline-none focus:ring-4 focus:ring-lime-200/60 dark:border-white/10 dark:bg-white/5 dark:text-white dark:placeholder:text-slate-500 dark:focus:border-lime-400/70 dark:focus:ring-lime-400/10';

export const MODAL_SECTION_CLASS =
    'rounded-[20px] border border-slate-200/80 bg-slate-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]';

export const MODAL_SECTION_TITLE_CLASS =
    'text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400';

export const KATEGORI_META: Record<
    RincianBiayaKategori,
    { code: string; label: string; defaultSatuan: string; placeholder: string }
> = {
    uang_harian: {
        code: 'a',
        label: 'Uang Harian Perjalanan Dinas',
        defaultSatuan: 'hari',
        placeholder: 'Mis. Non PNS / Golongan III / Uang Harian',
    },
    transportasi: {
        code: 'b',
        label: 'Biaya Transportasi',
        defaultSatuan: 'kali',
        placeholder: 'Mis. Balikpapan (BPN) - Batam (BTH)',
    },
    penginapan: {
        code: 'c',
        label: 'Biaya Penginapan',
        defaultSatuan: 'malam',
        placeholder: 'Mis. Penginapan / Hotel',
    },
    lainnya: {
        code: 'd',
        label: 'Biaya Lainnya',
        defaultSatuan: 'paket',
        placeholder: 'Mis. Uang Representasi / Airport Tax',
    },
};

export function formatIdr(value: number): string {
    const num = Number.isFinite(value) ? Math.round(value) : 0;
    return `Rp ${new Intl.NumberFormat('id-ID').format(num)}`;
}

export function formatThousandsId(value: number): string {
    if (!Number.isFinite(value) || value <= 0) return '';
    return new Intl.NumberFormat('id-ID').format(Math.round(value));
}

export function parseRupiahDigits(raw: string): number {
    const digitsOnly = raw.replace(/\D+/g, '').slice(0, 12);
    if (!digitsOnly) return 0;
    const parsed = Number.parseInt(digitsOnly, 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

export function calculateInclusiveDays(startDate: string, endDate: string): number {
    if (!startDate || !endDate) return 1;
    const start = new Date(`${startDate}T00:00:00`);
    const end = new Date(`${endDate}T00:00:00`);
    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) {
        return 1;
    }
    const diffMs = end.getTime() - start.getTime();
    return Math.max(1, Math.round(diffMs / 86_400_000) + 1);
}

function convertChunkId(num: number): string {
    const ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
    const tens = ['', '', 'dua puluh', 'tiga puluh', 'empat puluh', 'lima puluh', 'enam puluh', 'tujuh puluh', 'delapan puluh', 'sembilan puluh'];
    const teens = ['sepuluh', 'sebelas', 'dua belas', 'tiga belas', 'empat belas', 'lima belas', 'enam belas', 'tujuh belas', 'delapan belas', 'sembilan belas'];

    const words: string[] = [];
    let n = num;
    const hundreds = Math.floor(n / 100);
    if (hundreds > 0) {
        words.push(hundreds === 1 ? 'seratus' : `${ones[hundreds]} ratus`);
        n %= 100;
    }
    if (n >= 10 && n <= 19) {
        words.push(teens[n - 10]);
    } else {
        const tensDigit = Math.floor(n / 10);
        const onesDigit = n % 10;
        if (tensDigit > 0) words.push(tens[tensDigit]);
        if (onesDigit > 0) words.push(ones[onesDigit]);
    }
    return words.join(' ');
}

export function terbilangRupiah(amount: number): string {
    const rounded = Math.round(Math.max(0, Number.isFinite(amount) ? amount : 0));
    if (rounded === 0) return 'Nol Rupiah';

    const units = ['', 'ribu', 'juta', 'miliar', 'triliun'];
    const words: string[] = [];
    let n = rounded;
    let unitIndex = 0;

    while (n > 0) {
        const chunk = n % 1000;
        if (chunk !== 0) {
            if (unitIndex === 1 && chunk === 1) {
                words.unshift('seribu');
            } else {
                const cw = convertChunkId(chunk);
                words.unshift(unitIndex > 0 ? `${cw} ${units[unitIndex]}` : cw);
            }
        }
        n = Math.floor(n / 1000);
        unitIndex++;
    }

    return `${words.join(' ')} rupiah`
        .toLowerCase()
        .replace(/\b\w/g, (c) => c.toUpperCase());
}
