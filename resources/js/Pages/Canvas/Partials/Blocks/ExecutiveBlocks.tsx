import Chart from 'react-apexcharts';
import { ApexOptions } from 'apexcharts';
import {
    Building2,
    CalendarDays,
    CheckCircle2,
    Circle,
    Plus,
    Sparkles,
    Trash2,
    UserCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { formatPercent, formatRupiah, makeSlideId } from '../../catalog';
import { CanvasThemeConfig } from '../../themes';
import {
    CanvasNoteItem,
    CanvasSlide,
    CanvasVariantKey,
    CoverData,
    PenutupData,
    RingkasanEksekutifData,
} from '../../types';

interface ExecutiveCoverProps {
    data: CoverData;
    slide: CanvasSlide;
    theme: CanvasThemeConfig;
    year: number;
    variantTitle: string;
    rkasMode: string;
}

export function CoverSekolahBlock({
    data,
    slide,
    theme,
    year,
    variantTitle,
    rkasMode,
}: ExecutiveCoverProps) {
    return (
        <div className="relative flex h-full w-full flex-col justify-between overflow-hidden rounded-[26px] p-6 sm:p-10">
            {/* Aurora glow decor */}
            <div className={`pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full blur-3xl ${theme.coverGlowA}`} />
            <div className={`pointer-events-none absolute -bottom-28 -left-20 h-80 w-80 rounded-full blur-3xl ${theme.coverGlowB}`} />

            <div className="relative z-10 flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-3.5 py-1 text-[11px] font-bold uppercase tracking-wider ${theme.badgeBg}`}>
                        <Sparkles className="h-3.5 w-3.5" />
                        SIKAS Canvas Live
                    </span>
                    <span className={`inline-flex items-center rounded-full px-3.5 py-1 text-[11px] uppercase tracking-wider ${theme.accentPill}`}>
                        TA {year} • {variantTitle}
                    </span>
                    <span className={`inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-bold ${theme.cardSubtleBg} ${theme.muted}`}>
                        {rkasMode === 'perubahan' ? 'RKAS Perubahan' : 'RKAS Awal'}
                    </span>
                </div>
                {slide.meetingDate && (
                    <span className={`inline-flex items-center gap-1.5 text-xs font-semibold ${theme.muted}`}>
                        <CalendarDays className="h-4 w-4" />
                        {slide.meetingDate}
                    </span>
                )}
            </div>

            <div className="relative z-10 my-auto max-w-4xl py-6">
                <div className="mb-3 h-1 w-16 rounded-full bg-lime-400" />
                <p className={`text-xs font-extrabold uppercase tracking-[0.22em] ${theme.muted}`}>
                    {data.sekolah.nama_sekolah} • NPSN {data.sekolah.npsn}
                </p>
                <h1 className={`mt-2.5 text-3xl font-extrabold leading-[1.1] tracking-tight sm:text-5xl ${theme.heading}`}>
                    {slide.title}
                </h1>
                {slide.subtitle && (
                    <p className={`mt-3 max-w-2xl text-sm font-medium leading-relaxed sm:text-lg ${theme.text}`}>
                        {slide.subtitle}
                    </p>
                )}
                <div className={`mt-5 flex flex-wrap items-center gap-2 text-xs font-medium ${theme.muted}`}>
                    <Building2 className="h-4 w-4 shrink-0" />
                    <span>
                        {[data.sekolah.alamat, data.sekolah.kecamatan, data.sekolah.kabupaten_kota, data.sekolah.provinsi]
                            .filter((v) => v && v !== '-')
                            .join(', ') || 'Alamat belum dilengkapi'}
                    </span>
                </div>
            </div>

            <div className="relative z-10 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div className={`rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className={`text-[10px] font-bold uppercase tracking-wider ${theme.muted}`}>
                        Total Pagu Aktif
                    </div>
                    <div className={`sikas-num mt-1 text-xl font-extrabold sm:text-2xl ${theme.heading}`}>
                        {formatRupiah(data.total_pagu)}
                    </div>
                </div>
                <div className={`rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className={`text-[10px] font-bold uppercase tracking-wider ${theme.muted}`}>
                        Sumber Dana Aktif
                    </div>
                    <div className={`sikas-num mt-1 text-xl font-extrabold sm:text-2xl ${theme.heading}`}>
                        {data.active_variants_count} Varian
                    </div>
                </div>
                <div className={`rounded-2xl p-4 ${theme.cardBg}`}>
                    <div className={`text-[10px] font-bold uppercase tracking-wider ${theme.muted}`}>
                        Pemateri / Pengelola
                    </div>
                    <div className={`mt-1 truncate text-base font-extrabold sm:text-lg ${theme.heading}`}>
                        {slide.presenter || data.bendahara || 'Tim Pengelola Dana'}
                    </div>
                </div>
            </div>
        </div>
    );
}

interface RingkasanEksekutifProps {
    data: RingkasanEksekutifData;
    theme: CanvasThemeConfig;
    activeVariant: CanvasVariantKey;
    onSelectVariant?: (variant: CanvasVariantKey) => void;
    compact?: boolean;
}

export function RingkasanEksekutifBlock({
    data,
    theme,
    activeVariant,
    onSelectVariant,
    compact = false,
}: RingkasanEksekutifProps) {
    const categories = data.variants.map((v) =>
        v.title
            .replace('SiLPA BOSP ', 'SiLPA ')
            .replace('BOSP ', '')
            .replace('BOS Daerah', 'BOSDA'),
    );

    const options: ApexOptions = {
        chart: {
            type: 'bar',
            toolbar: { show: false },
            background: 'transparent',
            fontFamily: 'inherit',
        },
        theme: { mode: theme.chartMode },
        colors: [theme.palette[0], theme.palette[2]],
        plotOptions: {
            bar: {
                borderRadius: 6,
                columnWidth: '58%',
                dataLabels: { position: 'top' },
            },
        },
        dataLabels: { enabled: false },
        grid: { borderColor: theme.chartGridColor, strokeDashArray: 4 },
        xaxis: {
            categories,
            labels: { style: { colors: theme.chartTextColor, fontSize: '11px', fontWeight: 600 } },
        },
        yaxis: {
            labels: {
                style: { colors: theme.chartTextColor, fontSize: '10px' },
                formatter: (val) => formatRupiah(val, true).replace('Rp ', ''),
            },
        },
        tooltip: {
            theme: theme.chartMode,
            y: { formatter: (val) => formatRupiah(val) },
        },
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            labels: { colors: theme.chartTextColor },
        },
    };

    const series = [
        { name: 'Pagu Anggaran', data: data.variants.map((v) => v.pagu_anggaran) },
        { name: 'Realisasi BKU', data: data.variants.map((v) => v.realisasi_bku) },
    ];

    return (
        <div className="flex h-full flex-col gap-3">
            {/* 4 KPI */}
            <div className={`grid gap-2.5 ${compact ? 'grid-cols-2' : 'grid-cols-2 lg:grid-cols-4'}`}>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.primary}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-80">Total Pagu (5 Varian)</div>
                    <div className="sikas-num mt-1 text-lg font-extrabold xl:text-xl">
                        {formatRupiah(data.summary.total_pagu, compact)}
                    </div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.lime}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-80">Total Rencana RKAS</div>
                    <div className="sikas-num mt-1 text-lg font-extrabold xl:text-xl">
                        {formatRupiah(data.summary.total_rencana, compact)}
                    </div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.mint}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-80">Realisasi BKU</div>
                    <div className="sikas-num mt-1 text-lg font-extrabold xl:text-xl">
                        {formatRupiah(data.summary.total_realisasi, compact)}
                    </div>
                </div>
                <div className={`rounded-2xl border p-3.5 ${theme.kpiAccent.amber}`}>
                    <div className="text-[10px] font-bold uppercase tracking-wider opacity-80">
                        Serapan • Sisa Kas
                    </div>
                    <div className="sikas-num mt-1 flex items-baseline gap-2 text-lg font-extrabold xl:text-xl">
                        <span>{formatPercent(data.summary.persentase_serapan)}</span>
                        <span className="text-xs font-bold opacity-75">
                            ({formatRupiah(data.summary.sisa_kas, true)})
                        </span>
                    </div>
                </div>
            </div>

            {/* Chart + 5 variant cards */}
            <div className={`grid min-h-0 flex-1 gap-3 ${compact ? 'grid-cols-1' : 'grid-cols-1 lg:grid-cols-12'}`}>
                <div className={`flex flex-col rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-7'}`}>
                    <div className={`text-xs font-bold ${theme.heading}`}>
                        Perbandingan Pagu vs Realisasi Lintas Varian
                    </div>
                    <div className="min-h-[190px] flex-1">
                        <Chart options={options} series={series} type="bar" height="100%" />
                    </div>
                </div>
                <div className={`flex flex-col gap-2 overflow-auto rounded-2xl p-3.5 ${theme.cardBg} ${compact ? '' : 'lg:col-span-5'}`}>
                    <div className="flex items-center justify-between">
                        <span className={`text-xs font-bold ${theme.heading}`}>Ringkasan per Sumber Dana</span>
                        {onSelectVariant && (
                            <button
                                type="button"
                                onClick={() => onSelectVariant('all')}
                                className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold transition ${
                                    activeVariant === 'all' ? theme.accentPill : `${theme.cardSubtleBg} ${theme.muted}`
                                }`}
                            >
                                Gabungan
                            </button>
                        )}
                    </div>
                    <div className="space-y-2">
                        {data.variants.map((item) => {
                            const selected = activeVariant === item.variant;
                            return (
                                <button
                                    key={item.variant}
                                    type="button"
                                    onClick={() => onSelectVariant?.(item.variant)}
                                    className={`w-full rounded-xl border p-2.5 text-left transition ${
                                        selected
                                            ? 'border-lime-400 ring-2 ring-lime-400/30 ' + theme.cardSubtleBg
                                            : theme.cardSubtleBg + ' hover:border-indigo-400/50'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className={`text-xs font-bold ${theme.heading}`}>{item.title}</span>
                                        <span className={`sikas-num text-[11px] font-extrabold ${item.has_data ? '' : 'opacity-40'} ${theme.text}`}>
                                            {formatPercent(item.persentase_serapan)}
                                        </span>
                                    </div>
                                    <div className={`mt-1 flex items-center justify-between text-[11px] ${theme.muted}`}>
                                        <span className="sikas-num">Pagu: {formatRupiah(item.pagu_anggaran, true)}</span>
                                        <span className="sikas-num">BKU: {formatRupiah(item.realisasi_bku, true)}</span>
                                    </div>
                                    <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-500/20">
                                        <div
                                            className="h-full rounded-full bg-gradient-to-r from-indigo-500 to-lime-400 transition-all"
                                            style={{ width: `${Math.min(100, Math.max(0, item.persentase_serapan))}%` }}
                                        />
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
}

interface CatatanRapatProps {
    slide: CanvasSlide;
    theme: CanvasThemeConfig;
    onUpdateNotes?: (notes: CanvasNoteItem[]) => void;
    readOnly?: boolean;
}

export function CatatanRapatBlock({
    slide,
    theme,
    onUpdateNotes,
    readOnly = false,
}: CatatanRapatProps) {
    const [newText, setNewText] = useState('');
    const notes = slide.notes ?? [];

    const handleAdd = () => {
        const trimmed = newText.trim();
        if (!trimmed || !onUpdateNotes) return;
        onUpdateNotes([...notes, { id: makeSlideId('note'), text: trimmed, done: false }]);
        setNewText('');
    };

    const handleToggle = (id: string) => {
        if (!onUpdateNotes) return;
        onUpdateNotes(notes.map((n) => (n.id === id ? { ...n, done: !n.done } : n)));
    };

    const handleEdit = (id: string, text: string) => {
        if (!onUpdateNotes) return;
        onUpdateNotes(notes.map((n) => (n.id === id ? { ...n, text } : n)));
    };

    const handleDelete = (id: string) => {
        if (!onUpdateNotes) return;
        onUpdateNotes(notes.filter((n) => n.id !== id));
    };

    return (
        <div className={`flex h-full flex-col gap-3 rounded-2xl p-5 ${theme.cardBg}`}>
            <div className="flex items-center justify-between gap-2">
                <div>
                    <span className={`text-[10px] font-bold uppercase tracking-wider ${theme.muted}`}>
                        Poin Keputusan &amp; Tindak Lanjut
                    </span>
                    <div className={`text-sm font-extrabold ${theme.heading}`}>
                        {notes.filter((n) => n.done).length} / {notes.length} poin disepakati
                    </div>
                </div>
            </div>

            <div className="sikas-scroll flex-1 space-y-2.5 overflow-auto pr-1">
                {notes.length === 0 ? (
                    <div className={`rounded-xl border border-dashed p-6 text-center text-xs ${theme.border} ${theme.muted}`}>
                        Belum ada catatan rapat. Tambahkan poin pembahasan di bawah.
                    </div>
                ) : (
                    notes.map((note, idx) => (
                        <div
                            key={note.id}
                            className={`flex items-start gap-3 rounded-xl border p-3 transition ${theme.cardSubtleBg}`}
                        >
                            <button
                                type="button"
                                disabled={readOnly}
                                onClick={() => handleToggle(note.id)}
                                className="mt-0.5 shrink-0 text-emerald-500 transition hover:scale-110 disabled:opacity-60"
                                aria-label="Tandai selesai"
                            >
                                {note.done ? (
                                    <CheckCircle2 className="h-5 w-5" />
                                ) : (
                                    <Circle className={`h-5 w-5 ${theme.muted}`} />
                                )}
                            </button>
                            <div className="min-w-0 flex-1">
                                <span className={`mr-1.5 text-[10px] font-bold ${theme.muted}`}>#{idx + 1}</span>
                                {readOnly ? (
                                    <span className={`text-sm font-medium ${note.done ? 'line-through opacity-60' : ''} ${theme.text}`}>
                                        {note.text}
                                    </span>
                                ) : (
                                    <input
                                        type="text"
                                        value={note.text}
                                        onChange={(e) => handleEdit(note.id, e.target.value)}
                                        className={`w-full border-0 bg-transparent p-0 text-sm font-medium focus:ring-0 ${
                                            note.done ? 'line-through opacity-60' : ''
                                        } ${theme.text}`}
                                    />
                                )}
                            </div>
                            {!readOnly && onUpdateNotes && (
                                <button
                                    type="button"
                                    onClick={() => handleDelete(note.id)}
                                    className="shrink-0 rounded-lg p-1 text-rose-400 transition hover:bg-rose-500/10 hover:text-rose-500"
                                    aria-label="Hapus catatan"
                                >
                                    <Trash2 className="h-4 w-4" />
                                </button>
                            )}
                        </div>
                    ))
                )}
            </div>

            {!readOnly && onUpdateNotes && (
                <div className="flex items-center gap-2 pt-1 print:hidden">
                    <input
                        type="text"
                        value={newText}
                        onChange={(e) => setNewText(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                handleAdd();
                            }
                        }}
                        placeholder="Ketik poin keputusan rapat lalu tekan Enter..."
                        className={`flex-1 rounded-xl border px-3.5 py-2 text-xs font-medium focus:border-indigo-400 focus:ring-indigo-400 ${theme.cardSubtleBg} ${theme.heading}`}
                    />
                    <button
                        type="button"
                        onClick={handleAdd}
                        className={`inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs transition hover:brightness-95 ${theme.accentPill}`}
                    >
                        <Plus className="h-3.5 w-3.5" />
                        Tambah
                    </button>
                </div>
            )}
        </div>
    );
}

interface PenutupProps {
    data: PenutupData;
    slide: CanvasSlide;
    theme: CanvasThemeConfig;
    year: number;
}

export function PenutupPengesahanBlock({ data, slide, theme, year }: PenutupProps) {
    const signers = [
        {
            role: 'Mengetahui, Kepala Sekolah',
            name: data.signers.kepala_sekolah,
            nip: data.signers.nip_kepala_sekolah,
            icon: UserCheck,
        },
        {
            role: 'Penyusun, Bendahara',
            name: data.signers.bendahara,
            nip: data.signers.nip_bendahara,
            icon: Users,
        },
        {
            role: 'Menyetujui, Komite Sekolah',
            name: data.signers.komite,
            nip: 'Perwakilan Orang Tua / Masyarakat',
            icon: Building2,
        },
    ];

    return (
        <div className="relative flex h-full flex-col justify-between overflow-hidden rounded-[26px] p-6 sm:p-10">
            <div className={`pointer-events-none absolute -left-24 -top-24 h-72 w-72 rounded-full blur-3xl ${theme.coverGlowB}`} />
            <div className={`pointer-events-none absolute -bottom-24 -right-24 h-72 w-72 rounded-full blur-3xl ${theme.coverGlowA}`} />

            <div className="relative z-10 mx-auto max-w-3xl text-center">
                <span className={`inline-flex items-center rounded-full px-3.5 py-1 text-[11px] uppercase tracking-wider ${theme.accentPill}`}>
                    Penutup &amp; Pengesahan • TA {year}
                </span>
                <div className="mx-auto mt-4 h-1 w-16 rounded-full bg-lime-400" />
                <h2 className={`mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl ${theme.heading}`}>
                    Terima Kasih
                </h2>
                <p className={`mt-3 text-sm leading-relaxed sm:text-base ${theme.text}`}>
                    {slide.closingMessage ||
                        'Terima kasih atas perhatian dan dukungan seluruh unsur sekolah serta Komite Sekolah dalam menjaga tata kelola anggaran yang transparan dan akuntabel.'}
                </p>
                <p className={`mt-2 text-xs font-semibold ${theme.muted}`}>
                    {data.sekolah.nama_sekolah} • {data.sekolah.kabupaten_kota}
                </p>
            </div>

            <div className="relative z-10 grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                {signers.map((s) => {
                    const Icon = s.icon;
                    return (
                        <div key={s.role} className={`flex flex-col justify-between rounded-2xl p-5 ${theme.cardBg}`}>
                            <div className="flex items-center gap-2">
                                <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${theme.badgeBg}`}>
                                    <Icon className="h-4 w-4" />
                                </span>
                                <span className={`text-[11px] font-bold uppercase tracking-wider ${theme.muted}`}>
                                    {s.role}
                                </span>
                            </div>
                            <div className="mt-8 border-t border-dashed pt-3" style={{ borderColor: 'rgba(148,163,184,0.4)' }}>
                                <div className={`text-sm font-extrabold ${theme.heading}`}>
                                    {s.name || '-'}
                                </div>
                                <div className={`sikas-num mt-0.5 text-[11px] font-medium ${theme.muted}`}>
                                    {s.nip || '-'}
                                </div>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
