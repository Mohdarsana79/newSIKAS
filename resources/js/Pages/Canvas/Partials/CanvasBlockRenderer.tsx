import { AlertTriangle, Inbox, RefreshCw } from 'lucide-react';
import { CanvasThemeConfig } from '../themes';
import {
    AlurKasData,
    BhpBhmData,
    BkpLedgerData,
    BkpRobData,
    CanvasBlockKey,
    CanvasBlockResponse,
    CanvasDrilldownPayload,
    CanvasNoteItem,
    CanvasSlide,
    CanvasSlideReportConfig,
    CanvasVariantKey,
    CoverData,
    DetailPembayaranData,
    GrafikAnggaranData,
    KasOpnameData,
    KelengkapanSpjData,
    LaporanLphData,
    LaporanSp2bData,
    LaporanSpmthData,
    LaporanSptjData,
    LembarKerja221Data,
    OfficialTahapanData,
    PenutupData,
    RealisasiBkuData,
    RekapKasPajakData,
    RekapRealisasiLk2Data,
    RekapRealisasiMatrixData,
    RingkasanEksekutifData,
    RingkasanPbdData,
    RingkasanPtkData,
    RingkasanSarprasData,
    RkaBulananData,
    RkaRekapData,
    RkaRincianData,
    StatusStsData,
} from '../types';
import { RealisasiBkuBlock, RekapKasPajakBlock } from './Blocks/BkuBlocks';
import {
    CatatanRapatBlock,
    CoverSekolahBlock,
    PenutupPengesahanBlock,
    RingkasanEksekutifBlock,
} from './Blocks/ExecutiveBlocks';
import {
    KelengkapanSpjBlock,
    LaporanLphBlock,
    LaporanSp2bBlock,
    LaporanSpmthBlock,
    LaporanSptjBlock,
    RingkasanPtkBlock,
    StatusStsBlock,
} from './Blocks/LaporanResmiBlocks';
import OfficialRkaBulananBlock from './Blocks/OfficialRkaBulananBlock';
import OfficialTahapanBlock from './Blocks/OfficialTahapanBlock';
import {
    BhpBhmBlock,
    BkpLedgerBlock,
    BkpRobBlock,
    KasOpnameBlock,
    RekapRealisasiLk2Block,
    RekapRealisasiMatrixBlock,
} from './Blocks/RekapitulasiBlocks';
import {
    AlurKasBlock,
    DetailPembayaranBlock,
    GrafikAnggaranBlock,
    LembarKerja221Block,
    RkaRekapBlock,
    RkaRincianBlock,
} from './Blocks/RkasBlocks';
import { RingkasanPbdBlock, RingkasanSarprasBlock } from './Blocks/SchoolBlocks';

export interface BlockCacheEntry {
    loading: boolean;
    error: string | null;
    response: CanvasBlockResponse | null;
}

interface CanvasBlockRendererProps {
    blockKey: CanvasBlockKey;
    slide: CanvasSlide;
    entry: BlockCacheEntry | undefined;
    theme: CanvasThemeConfig;
    year: number;
    variant: CanvasVariantKey;
    variantTitle: string;
    rkasMode: 'awal' | 'perubahan';
    privacyMode: boolean;
    compact?: boolean;
    readOnly?: boolean;
    onRetry?: () => void;
    onSelectVariant?: (variant: CanvasVariantKey) => void;
    onDrilldown?: (payload: CanvasDrilldownPayload) => void;
    onUpdateNotes?: (notes: CanvasNoteItem[]) => void;
    onUpdateReportConfig?: (patch: Partial<CanvasSlideReportConfig>) => void;
}

export default function CanvasBlockRenderer({
    blockKey,
    slide,
    entry,
    theme,
    year,
    variant,
    variantTitle,
    rkasMode,
    privacyMode,
    compact = false,
    readOnly = false,
    onRetry,
    onSelectVariant,
    onDrilldown,
    onUpdateNotes,
    onUpdateReportConfig,
}: CanvasBlockRendererProps) {
    // Catatan rapat murni lokal (tersimpan di localStorage) sehingga langsung siap tanpa menunggu jaringan
    if (blockKey === 'catatan_rapat') {
        return (
            <CatatanRapatBlock
                slide={slide}
                theme={theme}
                onUpdateNotes={onUpdateNotes}
                readOnly={readOnly}
            />
        );
    }

    if (!entry || entry.loading) {
        return (
            <div className={`flex h-full min-h-[220px] flex-col gap-3 rounded-2xl p-5 ${theme.cardBg}`}>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[1, 2, 3, 4].map((i) => (
                        <div key={i} className="h-16 animate-pulse rounded-2xl bg-slate-500/15" />
                    ))}
                </div>
                <div className="flex-1 animate-pulse rounded-2xl bg-slate-500/10" />
            </div>
        );
    }

    if (entry.error) {
        return (
            <div className={`flex h-full min-h-[220px] flex-col items-center justify-center gap-3 rounded-2xl p-6 text-center ${theme.cardBg}`}>
                <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-500/15 text-rose-500">
                    <AlertTriangle className="h-6 w-6" />
                </div>
                <div>
                    <div className={`text-sm font-extrabold ${theme.heading}`}>Gagal memuat data blok</div>
                    <p className={`mt-1 max-w-md text-xs ${theme.muted}`}>{entry.error}</p>
                </div>
                {onRetry && (
                    <button
                        type="button"
                        onClick={onRetry}
                        className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs transition hover:brightness-95 print:hidden ${theme.accentPill}`}
                    >
                        <RefreshCw className="h-3.5 w-3.5" />
                        Coba Lagi
                    </button>
                )}
            </div>
        );
    }

    const res = entry.response;
    if (!res || res.empty) {
        const isTahapanBlock =
            blockKey === 'rka_tahapan' ||
            blockKey === 'rka_tahapan_v1' ||
            blockKey === 'rka_tahapan_v2' ||
            blockKey === 'rka_bulanan';
        return (
            <div className={`flex h-full min-h-[220px] flex-col items-center justify-center gap-3 rounded-2xl p-6 text-center ${theme.cardBg}`}>
                <div className={`flex h-12 w-12 items-center justify-center rounded-2xl ${theme.badgeBg}`}>
                    <Inbox className="h-6 w-6" />
                </div>
                <div className={`text-sm font-extrabold ${theme.heading}`}>Data Belum Tersedia</div>
                <p className={`max-w-md text-xs leading-relaxed ${theme.muted}`}>
                    {res?.message || 'Belum ada data untuk filter tahun atau sumber dana yang dipilih.'}
                </p>
                {isTahapanBlock && !readOnly && onUpdateReportConfig && (
                    <div className="flex flex-wrap items-center justify-center gap-2 print:hidden">
                        <button
                            type="button"
                            onClick={() => onUpdateReportConfig({ source: 'awal', programCode: 'all' })}
                            className={`rounded-xl px-3.5 py-1.5 text-xs transition hover:brightness-95 ${theme.accentPill}`}
                        >
                            Beralih ke RKAS Awal
                        </button>
                        <button
                            type="button"
                            onClick={() => onUpdateReportConfig({ source: 'perubahan', programCode: 'all' })}
                            className={`rounded-xl border px-3.5 py-1.5 text-xs font-bold ${theme.cardSubtleBg} ${theme.heading}`}
                        >
                            Coba RKAS Perubahan
                        </button>
                    </div>
                )}
            </div>
        );
    }

    switch (blockKey) {
        case 'cover_sekolah':
            return (
                <CoverSekolahBlock
                    data={res.data as unknown as CoverData}
                    slide={slide}
                    theme={theme}
                    year={year}
                    variantTitle={variantTitle}
                    rkasMode={rkasMode}
                />
            );
        case 'ringkasan_eksekutif':
            return (
                <RingkasanEksekutifBlock
                    data={res.data as unknown as RingkasanEksekutifData}
                    theme={theme}
                    activeVariant={variant}
                    onSelectVariant={onSelectVariant}
                    compact={compact}
                />
            );
        case 'rka_tahapan':
        case 'rka_tahapan_v1':
        case 'rka_tahapan_v2':
            return (
                <OfficialTahapanBlock
                    data={res.data as unknown as OfficialTahapanData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    onDrilldown={readOnly ? undefined : onDrilldown}
                    readOnly={readOnly}
                />
            );
        case 'rka_rekap':
            return (
                <RkaRekapBlock
                    data={res.data as unknown as RkaRekapData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'lembar_kerja_221':
            return (
                <LembarKerja221Block
                    data={res.data as unknown as LembarKerja221Data}
                    theme={theme}
                />
            );
        case 'rka_rincian':
            return (
                <RkaRincianBlock
                    data={res.data as unknown as RkaRincianData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'rka_bulanan':
            return (
                <OfficialRkaBulananBlock
                    data={res.data as unknown as RkaBulananData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    onDrilldown={readOnly ? undefined : onDrilldown}
                    readOnly={readOnly}
                />
            );
        case 'grafik_anggaran':
            return (
                <GrafikAnggaranBlock
                    data={res.data as unknown as GrafikAnggaranData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'alur_kas':
            return (
                <AlurKasBlock
                    data={res.data as unknown as AlurKasData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'detail_pembayaran':
            return (
                <DetailPembayaranBlock
                    data={res.data as unknown as DetailPembayaranData}
                    theme={theme}
                    privacyMode={privacyMode}
                    onDrilldown={readOnly ? undefined : onDrilldown}
                />
            );
        case 'realisasi_bku':
            return (
                <RealisasiBkuBlock
                    data={res.data as unknown as RealisasiBkuData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'rekap_kas_pajak':
            return (
                <RekapKasPajakBlock
                    data={res.data as unknown as RekapKasPajakData}
                    theme={theme}
                    privacyMode={privacyMode}
                    compact={compact}
                />
            );
        case 'bkp_bank':
        case 'bkp_pembantu':
        case 'bkp_umum':
        case 'bkp_pajak':
            return (
                <BkpLedgerBlock
                    data={res.data as unknown as BkpLedgerData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'bkp_rob':
            return (
                <BkpRobBlock
                    data={res.data as unknown as BkpRobData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'bkp_reg':
        case 'ba_penutupan':
        case 'lpkb':
            return (
                <KasOpnameBlock
                    data={res.data as unknown as KasOpnameData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                    compact={compact}
                />
            );
        case 'rekap_realisasi':
            return (
                <RekapRealisasiMatrixBlock
                    data={res.data as unknown as RekapRealisasiMatrixData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'rekap_realisasi_rekening':
            return (
                <RekapRealisasiLk2Block
                    data={res.data as unknown as RekapRealisasiLk2Data}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                    compact={compact}
                />
            );
        case 'bhp':
        case 'bhm':
            return (
                <BhpBhmBlock
                    data={res.data as unknown as BhpBhmData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'laporan_sp2b':
            return (
                <LaporanSp2bBlock
                    data={res.data as unknown as LaporanSp2bData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'laporan_sptj':
            return (
                <LaporanSptjBlock
                    data={res.data as unknown as LaporanSptjData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'laporan_spmth':
            return (
                <LaporanSpmthBlock
                    data={res.data as unknown as LaporanSpmthData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'laporan_lph':
            return (
                <LaporanLphBlock
                    data={res.data as unknown as LaporanLphData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'status_sts':
            return (
                <StatusStsBlock
                    data={res.data as unknown as StatusStsData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'kelengkapan_spj':
            return (
                <KelengkapanSpjBlock
                    data={res.data as unknown as KelengkapanSpjData}
                    theme={theme}
                    reportConfig={slide.reportConfig}
                    onUpdateReportConfig={readOnly ? undefined : onUpdateReportConfig}
                    readOnly={readOnly}
                />
            );
        case 'ringkasan_ptk':
            return (
                <RingkasanPtkBlock
                    data={res.data as unknown as RingkasanPtkData}
                    theme={theme}
                    privacyMode={privacyMode}
                />
            );
        case 'ringkasan_pbd':
            return (
                <RingkasanPbdBlock
                    data={res.data as unknown as RingkasanPbdData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'ringkasan_sarpras':
            return (
                <RingkasanSarprasBlock
                    data={res.data as unknown as RingkasanSarprasData}
                    theme={theme}
                    compact={compact}
                />
            );
        case 'penutup_pengesahan':
            return (
                <PenutupPengesahanBlock
                    data={res.data as unknown as PenutupData}
                    slide={slide}
                    theme={theme}
                    year={year}
                />
            );
        default:
            return null;
    }
}
