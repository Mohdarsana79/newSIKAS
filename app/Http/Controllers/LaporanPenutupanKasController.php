<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Models\LaporanPenutupanKasSetting;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\BukuKasService;
use App\Services\RekapitulasiTemplates\RekapitulasiTemplateDataResolver;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LaporanPenutupanKasController extends Controller
{
    protected BukuKasService $bukuKasService;

    protected string $variant = VariantConfig::REGULER;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    public function __construct(BukuKasService $bukuKasService)
    {
        $this->bukuKasService = $bukuKasService;

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? (string) app('variant') : VariantConfig::REGULER;
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);

            return $next($request);
        });
    }

    /**
     * Label nama dana untuk judul Bagian A, Bagian B, dan penandatangan sesuai 5 varian.
     */
    public static function namaDanaBendaharaForVariant(string $variant): string
    {
        $resolved = VariantConfig::isValid($variant) ? $variant : VariantConfig::REGULER;

        return 'Dana '.VariantConfig::title($resolved);
    }

    /**
     * Susun paragraf pembuka resmi Laporan Penutupan Kas Bulanan.
     */
    public static function buildOpeningText(
        string $namaDanaBendahara,
        string $tahapTeks,
        string $namaSekolah,
        string $kabupatenKota,
        float $saldoAkhir,
    ): string {
        $nominalText = 'Rp '.number_format((float) round($saldoAkhir), 0, ',', '.');
        $lokasiText = $kabupatenKota !== '' && $kabupatenKota !== '-'
            ? "{$namaSekolah} - {$kabupatenKota}"
            : $namaSekolah;

        return "Dengan Memperhatikan Peraturan Menteri Dalam Negeri Republik Indonesia Nomor 24 Tahun 2020 tentang Pengelolaan Dana Bantuan Operasional Sekolah pada Pemerintah Daerah dan Peraturan Menteri Pendidikan dan Kebudayaan Nomor 8 Tahun 2020 tentang Petunjuk Teknis Bantuan Operasional Sekolah Reguler, bersama ini kami sampaikan Laporan Penutupan Kas Bulanan yang terdapat di Bendahara {$namaDanaBendahara} {$tahapTeks} {$lokasiText} adalah sejumlah {$nominalText} dengan perincian sebagai berikut :";
    }

    /**
     * API data JSON untuk 1 bulan (dipakai pratinjau UI Rekapitulasi & RekapitulasiTemplateDataResolver).
     */
    public function getData(Request $request): JsonResponse
    {
        $tahun = (int) $request->input('tahun', date('Y'));
        $bulanInput = (string) $request->input('bulan', 'Januari');

        try {
            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)
                ->with('sekolah')
                ->first();

            if (! $penganggaran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data penganggaran tidak ditemukan',
                ], 404);
            }

            $report = $this->buildMonthlyReport($penganggaran, $tahun, $bulanInput);

            return response()->json([
                'success' => true,
                'data' => $report,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error get Laporan Penutupan Kas Bulanan data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data Laporan Penutupan Kas Bulanan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan / perbarui Nomor Surat LPKB per (variant, penganggaran_id, bulan).
     */
    public function saveNomorSurat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => 'required|integer|min:2000|max:2100',
            'bulan' => 'required|string|max:20',
            'nomor_surat' => 'nullable|string|max:120',
        ], [
            'tahun.required' => 'Tahun anggaran wajib diisi.',
            'bulan.required' => 'Bulan laporan wajib diisi.',
            'nomor_surat.max' => 'Nomor surat maksimal 120 karakter.',
        ]);

        $tahun = (int) $validated['tahun'];
        $bulanTitle = ucfirst(strtolower(trim((string) $validated['bulan'])));
        $bulanKey = strtolower($bulanTitle);
        $bulanAngka = $this->bukuKasService->convertBulanToNumber($bulanTitle);

        $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
        if (! $penganggaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data penganggaran tidak ditemukan.',
            ], 404);
        }

        $cleanNomor = trim((string) ($validated['nomor_surat'] ?? ''));

        if ($cleanNomor === '') {
            LaporanPenutupanKasSetting::query()
                ->where('variant', $this->variant)
                ->where('penganggaran_id', $penganggaran->id)
                ->where('bulan', $bulanKey)
                ->delete();

            $resolved = [
                'nomor_surat' => LaporanPenutupanKasSetting::defaultNomorSurat($bulanAngka, $tahun),
                'is_custom' => false,
            ];
        } else {
            LaporanPenutupanKasSetting::query()->updateOrCreate(
                [
                    'variant' => $this->variant,
                    'penganggaran_id' => $penganggaran->id,
                    'bulan' => $bulanKey,
                ],
                [
                    'nomor_surat' => $cleanNomor,
                ]
            );

            $resolved = [
                'nomor_surat' => $cleanNomor,
                'is_custom' => true,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Nomor surat Laporan Penutupan Kas berhasil disimpan.',
            'nomor_surat' => $resolved['nomor_surat'],
            'is_custom' => $resolved['is_custom'],
        ]);
    }

    /**
     * Cetak PDF Laporan Penutupan Kas Bulanan (mendukung bulan tunggal & multi-bulan Tahap 1/Tahap 2/Tahunan).
     */
    public function generatePdf(Request $request)
    {
        try {
            $tahun = (int) $request->query('tahun', date('Y'));
            $bulanInput = (string) $request->query('bulan', 'Januari');

            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)
                ->with('sekolah')
                ->first();

            if (! $penganggaran) {
                return response()->json(['error' => 'Data penganggaran tidak ditemukan'], 404);
            }

            $monthsToProcess = array_map(
                static fn (string $m): string => ucfirst(strtolower($m)),
                app(RekapitulasiTemplateDataResolver::class)->expandMonthsForMonthlyDoc(SpjTemplate::TYPE_LPKB, $bulanInput),
            );
            $reports = [];

            foreach ($monthsToProcess as $bulan) {
                $reports[] = $this->buildMonthlyReport($penganggaran, $tahun, $bulan);
            }

            $printSettings = [
                'ukuran_kertas' => (string) $request->input('paperSize', 'A4'),
                'orientasi' => PdfPaperHelper::resolveOrientation($request->input('orientation'), 'portrait'),
                'font_size' => PdfPaperHelper::resolveFontSize($request->input('fontSize'), '10pt'),
            ];

            $pdf = Pdf::loadView('laporan.laporan_penutupan_kas_pdf', [
                'reports' => $reports,
                'printSettings' => $printSettings,
                'tanggal_cetak' => now()->format('d/m/Y'),
            ]);
            $pdf->setPaper(
                PdfPaperHelper::resolvePaper($printSettings['ukuran_kertas'], 'A4'),
                PdfPaperHelper::resolveOrientation($printSettings['orientasi'], 'portrait'),
            );
            $pdf->setOptions([
                'defaultFont' => 'Arial',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
            ]);

            $safePeriod = preg_replace('/[^A-Za-z0-9_-]+/', '_', $bulanInput) ?: 'Bulan';

            return $pdf->stream("Laporan_Penutupan_Kas_{$safePeriod}_{$tahun}.pdf");
        } catch (\Throwable $e) {
            Log::error('Error generating Laporan Penutupan Kas PDF: '.$e->getMessage());

            return response()->json(['error' => 'Gagal membuat PDF Laporan Penutupan Kas: '.$e->getMessage()], 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMonthlyReport(object $penganggaran, int $tahun, string $bulanInput): array
    {
        $bulan = ucfirst(strtolower(trim($bulanInput)));
        $bulanKey = strtolower($bulan);
        $bulanAngka = $this->bukuKasService->convertBulanToNumber($bulan);

        $sekolah = $penganggaran->sekolah ?? SekolahProfile::first();
        $calc = $this->bukuKasService->getLaporanPenutupanKasData($penganggaran->id, $tahun, $bulan, $bulanAngka);

        $startOfMonth = Carbon::create($tahun, $bulanAngka, 1);
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $tanggalAwalBulan = $startOfMonth->locale('id')->translatedFormat('j F Y');
        $tanggalAkhirBulan = $endOfMonth->locale('id')->translatedFormat('j F Y');

        $bungaRecord = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_transaksi', $bulanAngka)
            ->whereYear('tanggal_transaksi', $tahun)
            ->where('is_bunga_record', true)
            ->first();

        $tanggalPenutupan = ($bungaRecord && $bungaRecord->tanggal_tutup)
            ? Carbon::parse($bungaRecord->tanggal_tutup)->locale('id')->translatedFormat('j F Y')
            : $tanggalAkhirBulan;

        $nomorResolved = LaporanPenutupanKasSetting::resolveNomorSurat(
            $this->variant,
            (int) $penganggaran->id,
            $bulanKey,
            $bulanAngka,
            $tahun,
        );

        $tahapTeks = $bulanAngka <= 6 ? 'Tahap Satu' : 'Tahap Dua';
        $tahapRomawi = $bulanAngka <= 6 ? 'I' : 'II';
        $bulanRomawi = LaporanPenutupanKasSetting::bulanRomawi($bulanAngka);
        $namaDanaBendahara = self::namaDanaBendaharaForVariant($this->variant);
        $namaSekolah = (string) ($sekolah->nama_sekolah ?? 'Sekolah');
        $kabupatenKota = (string) ($sekolah->kabupaten_kota ?? ($sekolah->kecamatan ?? ''));

        $teksPembuka = self::buildOpeningText(
            $namaDanaBendahara,
            $tahapTeks,
            $namaSekolah,
            $kabupatenKota,
            (float) $calc['saldo_akhir'],
        );

        return [
            'variant' => $this->variant,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'bulan_upper' => strtoupper($bulan),
            'bulan_angka' => $bulanAngka,
            'bulan_romawi' => $bulanRomawi,
            'tahap_teks' => $tahapTeks,
            'tahap_romawi' => $tahapRomawi,
            'nomor_surat' => $nomorResolved['nomor_surat'],
            'nomor_surat_is_custom' => $nomorResolved['is_custom'],
            'nomor_surat_default' => LaporanPenutupanKasSetting::defaultNomorSurat($bulanAngka, $tahun),
            'nama_dana_bendahara' => $namaDanaBendahara,
            'tanggal_awal_bulan' => $tanggalAwalBulan,
            'tanggal_akhir_bulan' => $tanggalAkhirBulan,
            'tanggal_penutupan' => $tanggalPenutupan,
            'teks_pembuka' => $teksPembuka,
            'saldo_awal' => $calc['saldo_awal'],
            'jumlah_penerimaan' => $calc['jumlah_penerimaan'],
            'jumlah_pengeluaran' => $calc['jumlah_pengeluaran'],
            'saldo_akhir' => $calc['saldo_akhir'],
            'saldo_kas_tunai' => $calc['saldo_kas_tunai'],
            'saldo_bank' => $calc['saldo_bank'],
            'pajak_belum_disetor' => $calc['pajak_belum_disetor'],
            'saldo_total' => $calc['saldo_total'],
            'penganggaran' => $penganggaran,
            'sekolah' => $sekolah,
            'nama_sekolah' => $namaSekolah,
            'kabupaten_kota' => $kabupatenKota !== '' ? $kabupatenKota : '-',
            'kecamatan' => (string) ($sekolah->kecamatan ?? '-'),
            'nama_kepala_sekolah' => (string) ($penganggaran->kepala_sekolah ?? '-'),
            'nip_kepala_sekolah' => (string) ($penganggaran->nip_kepala_sekolah ?? ''),
            'jenis_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
            'nama_bendahara' => (string) ($penganggaran->bendahara ?? '-'),
            'nip_bendahara' => (string) ($penganggaran->nip_bendahara ?? ''),
            'jenis_nip_bendahara' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
        ];
    }
}
