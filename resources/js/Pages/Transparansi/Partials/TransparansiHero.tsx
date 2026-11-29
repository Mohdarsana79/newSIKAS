import type { PosterPeriode } from '@/Pages/FiturPelengkap/PosterTransparansi/types';
import { cn } from '@/lib/utils';
import {
    type BudgetVariantKey,
    type PublicTransparansiOverview,
    formatCompactRupiah,
    formatRupiah,
} from '../types';

interface TransparansiHeroProps {
    overview: PublicTransparansiOverview;
    selectedVariant: BudgetVariantKey;
    selectedTahun: number;
    selectedPeriode: PosterPeriode;
    isLoading: boolean;
    onVariantChange: (variant: BudgetVariantKey) => void;
    onTahunChange: (tahun: number) => void;
    onPeriodeChange: (periode: PosterPeriode) => void;
}

const PERIODE_OPTIONS: readonly { value: PosterPeriode; label: string; shortLabel: string }[] = [
    { value: 'tahunan', label: '1 Tahun Penuh', shortLabel: 'Tahunan' },
    { value: 'tahap_1', label: 'Tahap 1 (Jan–Jun)', shortLabel: 'Tahap 1' },
    { value: 'tahap_2', label: 'Tahap 2 (Jul–Des)', shortLabel: 'Tahap 2' },
];

export default function TransparansiHero({
    overview,
    selectedVariant,
    selectedTahun,
    selectedPeriode,
    isLoading,
    onVariantChange,
    onTahunChange,
    onPeriodeChange,
}: TransparansiHeroProps) {
    const { sekolah, aggregate, variants_summary, meta } = overview;
    const yearsList = meta.available_years.length > 0 ? meta.available_years : [selectedTahun];

    return (
        <section
            id="ringkasan"
            className="relative isolate overflow-hidden bg-gradient-to-br from-[#04231b] via-[#064e3b] to-[#0a3634] pb-16 pt-24 text-white sm:pb-24 sm:pt-32 print:hidden"
        >
            {/* Latar Neo-Bento Dark Emerald + Aurora Lime */}
            <div aria-hidden className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
                <img
                    src="/images/landing/hero-mountain.jpg"
                    alt=""
                    className="h-full w-full object-cover object-center opacity-20 mix-blend-luminosity"
                    loading="eager"
                />
                <div
                    className="absolute inset-0"
                    style={{
                        background:
                            'linear-gradient(125deg, rgba(4,35,27,0.92) 0%, rgba(6,78,59,0.78) 52%, rgba(10,54,52,0.88) 100%)',
                    }}
                />
                <div
                    className="absolute inset-0"
                    style={{
                        background:
                            'radial-gradient(44rem 28rem at 85% 16%, rgba(163,230,53,0.18), transparent 65%), radial-gradient(36rem 24rem at 12% 78%, rgba(52,211,153,0.18), transparent 65%)',
                    }}
                />
            </div>

            <div className="relative z-10 mx-auto max-w-7xl px-3.5 sm:px-6 lg:px-8">
                {/* Baris Atas: Identitas Sekolah & Kartu Agregat Gabungan */}
                <div className="grid gap-6 lg:grid-cols-[1.2fr_0.95fr] lg:items-center lg:gap-8">
                    <div>
                        <div className="inline-flex items-center gap-2 rounded-full border border-lime-300/35 bg-lime-400/10 px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-[0.14em] text-lime-200 backdrop-blur-sm sm:px-3.5 sm:text-[11px]">
                            <span className="h-2 w-2 rounded-full bg-lime-300 shadow-[0_0_10px_#bef264]" />
                            Portal Keterbukaan Informasi BOSP
                        </div>

                        <div className="mt-4 flex items-start gap-3.5 sm:mt-5 sm:gap-4">
                            {(sekolah.logo_sekolah_data_uri || sekolah.logo_daerah_data_uri) && (
                                <div className="flex shrink-0 items-center gap-2">
                                    {sekolah.logo_daerah_data_uri && (
                                        <div className="flex h-12 w-12 items-center justify-center rounded-2xl border border-white/20 bg-white/10 p-1.5 backdrop-blur-md sm:h-14 sm:w-14">
                                            <img
                                                src={sekolah.logo_daerah_data_uri}
                                                alt="Logo Daerah"
                                                className="h-full w-full object-contain"
                                            />
                                        </div>
                                    )}
                                    {sekolah.logo_sekolah_data_uri && (
                                        <div className="flex h-12 w-12 items-center justify-center rounded-2xl border border-white/20 bg-white/10 p-1.5 backdrop-blur-md sm:h-14 sm:w-14">
                                            <img
                                                src={sekolah.logo_sekolah_data_uri}
                                                alt="Logo Sekolah"
                                                className="h-full w-full object-contain"
                                            />
                                        </div>
                                    )}
                                </div>
                            )}

                            <div className="min-w-0">
                                <h1 className="font-sans text-xl font-extrabold leading-tight tracking-[-0.03em] text-white sm:text-4xl">
                                    {sekolah.nama_sekolah}
                                </h1>
                                <div className="mt-2 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs font-medium text-emerald-100/80 sm:text-sm">
                                    <span className="rounded-lg border border-lime-300/30 bg-lime-400/15 px-2 py-0.5 font-mono text-[11px] font-bold text-lime-200">
                                        NPSN: {sekolah.npsn}
                                    </span>
                                    {sekolah.jenjang_sekolah && <span>{sekolah.jenjang_sekolah}</span>}
                                    {sekolah.status_sekolah && <span>· {sekolah.status_sekolah}</span>}
                                </div>
                                {sekolah.alamat_lengkap && (
                                    <p className="mt-2 line-clamp-2 max-w-2xl text-xs leading-relaxed text-emerald-100/70 sm:line-clamp-none sm:text-[13.5px]">
                                        {sekolah.alamat_lengkap}
                                    </p>
                                )}
                            </div>
                        </div>

                        <p className="mt-4 hidden max-w-2xl text-sm leading-relaxed text-emerald-100/80 sm:mt-5 sm:block sm:text-[15px]">
                            Halaman resmi keterbukaan pengelolaan Dana BOSP bagi orang tua siswa, komite sekolah, dan
                            masyarakat. Telusuri alokasi pagu, realisasi belanja, RKA Tahapan RKAS Awal &amp; RKAS
                            Perubahan, hingga poster transparansi siap cetak.
                        </p>
                    </div>

                    {/* Kartu Neo-Bento Glass: Ringkasan Gabungan Seluruh Varian Tahun Terpilih */}
                    <div className="rounded-[26px] border border-white/20 bg-gradient-to-b from-white/[0.14] via-white/[0.08] to-black/25 p-4 shadow-[0_24px_60px_-20px_rgba(0,0,0,0.6)] backdrop-blur-2xl sm:rounded-[28px] sm:p-6">
                        <div className="flex items-center justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-[10.5px] font-extrabold uppercase tracking-[0.14em] text-lime-200/90 sm:text-[11px]">
                                    Total Gabungan BOSP · {selectedTahun}
                                </p>
                                <p className="mt-1 truncate text-xl font-extrabold tracking-[-0.03em] text-white tabular-nums sm:text-3xl">
                                    {formatRupiah(aggregate.total_pagu)}
                                </p>
                            </div>
                            <div className="shrink-0 rounded-2xl border border-lime-300/35 bg-lime-400/15 px-3 py-2 text-right">
                                <p className="text-[9.5px] font-extrabold uppercase tracking-[0.12em] text-lime-200 sm:text-[10px]">
                                    Serapan
                                </p>
                                <p className="text-base font-extrabold text-white tabular-nums sm:text-lg">
                                    {aggregate.persentase_serapan_aktual.toFixed(1).replace('.', ',')}%
                                </p>
                            </div>
                        </div>

                        <div className="mt-4 h-2.5 w-full overflow-hidden rounded-full bg-white/15">
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-emerald-300 via-lime-300 to-lime-400 transition-all duration-500"
                                style={{ width: `${aggregate.persentase_serapan}%` }}
                            />
                        </div>

                        <div className="mt-4 grid grid-cols-3 gap-2 sm:mt-5 sm:gap-2.5">
                            <div className="rounded-2xl border border-white/15 bg-white/[0.07] p-2.5 sm:p-3">
                                <p className="truncate text-[9.5px] font-bold uppercase tracking-wider text-emerald-100/75 sm:text-[10px]">
                                    Dana Diterima
                                </p>
                                <p className="mt-1 truncate text-xs font-extrabold text-white tabular-nums sm:text-sm" title={formatRupiah(aggregate.total_dana_diterima)}>
                                    {formatCompactRupiah(aggregate.total_dana_diterima)}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-white/15 bg-white/[0.07] p-2.5 sm:p-3">
                                <p className="truncate text-[9.5px] font-bold uppercase tracking-wider text-emerald-100/75 sm:text-[10px]">
                                    Realisasi
                                </p>
                                <p className="mt-1 truncate text-xs font-extrabold text-lime-200 tabular-nums sm:text-sm" title={formatRupiah(aggregate.total_realisasi)}>
                                    {formatCompactRupiah(aggregate.total_realisasi)}
                                </p>
                            </div>
                            <div className="rounded-2xl border border-white/15 bg-white/[0.07] p-2.5 sm:p-3">
                                <p className="truncate text-[9.5px] font-bold uppercase tracking-wider text-emerald-100/75 sm:text-[10px]">
                                    Varian Aktif
                                </p>
                                <p className="mt-1 truncate text-xs font-extrabold text-white tabular-nums sm:text-sm">
                                    {aggregate.active_variants_count} dari 4
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Filter Bar Neo-Bento: Tahun Anggaran + Periode + 4 Tab Varian BOSP */}
                <div className="mt-6 rounded-[26px] border border-white/15 bg-black/25 p-3.5 shadow-2xl backdrop-blur-2xl sm:mt-10 sm:p-5">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        {/* Pemilih Tahun & Periode */}
                        <div className="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
                            <label className="flex min-h-[44px] items-center justify-between gap-2 rounded-2xl border border-white/15 bg-white/[0.08] px-3.5 py-2 text-xs font-semibold text-white/85 sm:min-h-0 sm:justify-start">
                                <span className="text-emerald-100/75">Tahun Anggaran</span>
                                <select
                                    value={selectedTahun}
                                    onChange={(e) => onTahunChange(Number(e.target.value))}
                                    aria-label="Pilih Tahun Anggaran"
                                    className="cursor-pointer border-0 bg-transparent py-0 pl-1 pr-6 text-sm font-extrabold text-lime-300 focus:ring-0 [&>option]:bg-[#06382b] [&>option]:text-white"
                                >
                                    {yearsList.map((y) => (
                                        <option key={y} value={y}>
                                            {y}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <div className="grid grid-cols-3 rounded-2xl border border-white/15 bg-white/[0.06] p-1 sm:inline-flex">
                                {PERIODE_OPTIONS.map((opt) => {
                                    const active = selectedPeriode === opt.value;
                                    return (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            onClick={() => onPeriodeChange(opt.value)}
                                            className={cn(
                                                'min-h-[38px] rounded-xl px-2.5 py-1.5 text-center text-xs font-extrabold transition-all sm:min-h-0 sm:px-3',
                                                active
                                                    ? 'bg-lime-400 text-slate-950 shadow-sm'
                                                    : 'text-white/80 hover:bg-white/10 hover:text-white',
                                            )}
                                        >
                                            <span className="hidden sm:inline">{opt.label}</span>
                                            <span className="sm:hidden">{opt.shortLabel}</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex items-center justify-between gap-2 text-[11px] text-emerald-100/70 sm:text-xs">
                            {isLoading ? (
                                <span className="inline-flex items-center gap-2 font-semibold text-lime-200">
                                    <span className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-lime-300 border-t-transparent" />
                                    Memperbarui data...
                                </span>
                            ) : (
                                <span>Diperbarui: {meta.generated_at_formatted}</span>
                            )}
                        </div>
                    </div>

                    {/* 4 Kartu Bento Varian BOSP (2x2 di Android, 4 kolom di Desktop) */}
                    <div className="mt-3.5 grid grid-cols-2 gap-2.5 sm:mt-4 lg:grid-cols-4">
                        {variants_summary.map((item) => {
                            const active = selectedVariant === item.variant;
                            return (
                                <button
                                    key={item.variant}
                                    type="button"
                                    onClick={() => onVariantChange(item.variant)}
                                    className={cn(
                                        'group relative flex flex-col items-start rounded-2xl border p-3 text-left transition-all duration-200 sm:p-3.5',
                                        active
                                            ? 'border-lime-300 bg-gradient-to-br from-lime-400/20 via-emerald-400/15 to-transparent shadow-[0_14px_30px_-14px_rgba(163,230,53,0.55)]'
                                            : 'border-white/12 bg-white/[0.05] hover:border-white/25 hover:bg-white/[0.09]',
                                    )}
                                >
                                    <div className="flex w-full items-center justify-between gap-1.5">
                                        <span
                                            className={cn(
                                                'truncate text-[11.5px] font-extrabold tracking-tight sm:text-xs',
                                                active ? 'text-lime-200' : 'text-white',
                                            )}
                                        >
                                            {item.label}
                                        </span>
                                        <span
                                            className={cn(
                                                'inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[9.5px] font-bold sm:px-2 sm:text-[10px]',
                                                item.has_data
                                                    ? 'bg-emerald-400/20 text-emerald-200'
                                                    : 'bg-white/10 text-white/55',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'h-1.5 w-1.5 rounded-full',
                                                    item.has_data ? 'bg-lime-300' : 'bg-white/40',
                                                )}
                                            />
                                            <span className="hidden sm:inline">{item.has_data ? 'Tersedia' : 'Kosong'}</span>
                                        </span>
                                    </div>

                                    <p className="mt-2 truncate text-[13px] font-extrabold text-white tabular-nums sm:hidden">
                                        {item.has_data ? formatCompactRupiah(item.pagu_anggaran) : 'Belum ada data'}
                                    </p>
                                    <p className="mt-2 hidden truncate text-sm font-extrabold text-white tabular-nums sm:block">
                                        {item.has_data ? formatRupiah(item.pagu_anggaran) : 'Belum ada data'}
                                    </p>

                                    <div className="mt-1.5 flex w-full flex-wrap items-center justify-between gap-1 text-[10.5px] text-emerald-100/75 sm:text-[11px]">
                                        <span>
                                            Serapan:{' '}
                                            <strong className="text-white tabular-nums">
                                                {item.has_data
                                                    ? `${item.persentase_serapan.toFixed(1).replace('.', ',')}%`
                                                    : '0%'}
                                            </strong>
                                        </span>
                                        <div className="hidden items-center gap-1 sm:flex">
                                            {item.has_rkas_awal && (
                                                <span className="rounded bg-white/10 px-1.5 py-0.5 text-[9.5px] font-bold text-lime-200">
                                                    Awal
                                                </span>
                                            )}
                                            {item.has_rkas_perubahan && (
                                                <span className="rounded bg-amber-400/20 px-1.5 py-0.5 text-[9.5px] font-bold text-amber-200">
                                                    Perubahan
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>

            {/* Wave Transisi Halus ke Zona Terang / Gelap */}
            <div aria-hidden className="pointer-events-none absolute inset-x-0 bottom-0 overflow-hidden leading-none">
                <svg
                    viewBox="0 0 1440 56"
                    preserveAspectRatio="none"
                    className="h-7 w-full fill-[#F4F5F9] dark:fill-[#0B0A12] sm:h-12"
                >
                    <path d="M0,28 C360,64 1080,0 1440,34 L1440,56 L0,56 Z" />
                </svg>
            </div>
        </section>
    );
}
