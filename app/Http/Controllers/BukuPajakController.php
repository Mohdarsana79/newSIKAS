<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exports\BkpPajakExport;
use App\Models\Penganggaran; // Assuming SekolahProfile is the correct model from previous context
use App\Models\Sekolah;
use App\Models\SekolahProfile;
use App\Services\BkuArkasDisplayService;
use App\Services\BukuKasService;
use App\Services\RekapPajakSettingService;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class BukuPajakController extends Controller
{
    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);

            return $next($request);
        });
    }

    /**
     * Get data pajak untuk transaksi tertentu
     */
    public function getDataPajak($id)
    {
        try {
            $bku = ($this->BukuKasUmum)::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => [
                    'tanggal_lapor' => $bku->tanggal_lapor ? $bku->tanggal_lapor->format('Y-m-d') : null,
                    'ntpn' => $bku->ntpn,
                    'kode_masa_pajak' => $bku->kode_masa_pajak,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data pajak: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan laporan pajak
     */
    public function laporPajak(Request $request, $id)
    {
        try {
            DB::beginTransaction();

            $validated = $request->validate([
                'tanggal_lapor' => 'required|date',
                'disable_kode_masa_pajak' => 'nullable|boolean',
                'kode_masa_pajak' => 'required_unless:disable_kode_masa_pajak,true,1|nullable|string|max:50',
                'ntpn' => 'required|string|max:16|min:16',
            ], [
                'ntpn.required' => 'NTPN wajib diisi',
                'ntpn.max' => 'NTPN harus 16 digit',
                'ntpn.min' => 'NTPN harus 16 digit',
                'kode_masa_pajak.required_unless' => 'Kode masa pajak wajib diisi',
                'tanggal_lapor.required' => 'Tanggal lapor wajib diisi',
                'tanggal_lapor.date' => 'Format tanggal tidak valid',
            ]);

            $disableKodeMasa = $request->boolean('disable_kode_masa_pajak');
            $kodeMasaPajak = $disableKodeMasa
                ? '-'
                : trim((string) ($validated['kode_masa_pajak'] ?? ''));

            if (! $disableKodeMasa && $kodeMasaPajak === '') {
                throw ValidationException::withMessages([
                    'kode_masa_pajak' => ['Kode masa pajak wajib diisi'],
                ]);
            }

            $bku = ($this->BukuKasUmum)::findOrFail($id);

            // Update data pajak
            $bku->update([
                'tanggal_lapor' => $validated['tanggal_lapor'],
                'kode_masa_pajak' => $kodeMasaPajak,
                'ntpn' => $validated['ntpn'],
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Data pajak berhasil disimpan',
                'data' => $bku,
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error menyimpan lapor pajak: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan data pajak: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get data BKP Pajak
     */
    public function getBkpPajakData(Request $request)
    {
        $tahun = $request->input('tahun');
        $bulan = $request->input('bulan');
        try {
            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)
                ->with('sekolah') // Eager load sekolah
                ->first();

            if (! $penganggaran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data penganggaran tidak ditemukan',
                ], 404);
            }

            $bulanAngka = $this->convertBulanToNumber($bulan);
            $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);

            $dataPajak = $this->siapkanDataRowsBkpPajak($penganggaran, $bulanAngka, $tahun, $isArkasMode);
            $pajakRows = $dataPajak['pajakRows'];
            $totalPenerimaan = $dataPajak['totalPenerimaan'];
            $totalPengeluaran = $dataPajak['totalPengeluaran'];
            $currentSaldo = $dataPajak['currentSaldo'];
            $totalPpn = $dataPajak['totalPpn'];
            $totalPph21 = $dataPajak['totalPph21'];
            $totalPph22 = $dataPajak['totalPph22'];
            $totalPph23 = $dataPajak['totalPph23'];
            $totalPb1 = $dataPajak['totalPb1'];

            // Ambil tanggal tutup BKU jika ada
            $bungaRecord = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                ->whereMonth('tanggal_transaksi', $bulanAngka)
                ->whereYear('tanggal_transaksi', $tahun)
                ->where('is_bunga_record', true)
                ->first();

            $tanggalTutup = ($bungaRecord && $bungaRecord->tanggal_tutup)
                ? Carbon::parse($bungaRecord->tanggal_tutup)
                : Carbon::create($tahun, $bulanAngka, 1)->endOfMonth();

            return response()->json([
                'success' => true,
                'items' => $pajakRows, // Return as items for React
                'data' => [
                    'total_penerimaan' => $totalPenerimaan,
                    'total_pengeluaran' => $totalPengeluaran,
                    'saldo_akhir' => $currentSaldo,
                    'saldo_awal' => $dataPajak['saldoAwalPajak'],
                    'total_pajak' => [
                        'ppn' => $totalPpn,
                        'pph21' => $totalPph21,
                        'pph22' => $totalPph22,
                        'pph23' => $totalPph23,
                        'pb1' => $totalPb1,
                    ],
                    'sekolah' => $penganggaran->sekolah,
                    'kepala_sekolah' => $penganggaran->kepala_sekolah,
                    'nip_kepala_sekolah' => $penganggaran->nip_kepala_sekolah,
                    'jenis_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                    'jenis_nip_kepala_sekolah' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                    'bendahara' => $penganggaran->bendahara,
                    'nip_bendahara' => $penganggaran->nip_bendahara,
                    'jenis_nip_bendahara' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                    'jenis_nip_bendahara' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                    'tanggal_penutupan' => $tanggalTutup->locale('id')->translatedFormat('d F Y'),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error get BKP Pajak data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data BKP Pajak: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate PDF BKP Pajak
     */
    /**
     * Generate PDF BKP Pajak
     */
    public function generateBkpPajakPdf(Request $request)
    {
        try {
            // Get Parameters from Request
            $tahun = $request->query('tahun');
            $bulan = $request->query('bulan');

            // Get Settings
            $paperSize = $request->input('paperSize', 'F4');
            $orientation = PdfPaperHelper::resolveOrientation($request->input('orientation'), 'landscape');
            $fontSize = PdfPaperHelper::resolveFontSize($request->input('fontSize'), '10pt');

            Carbon::setLocale('id');

            // Handle multi-month logic if needed, but for now assuming single month from user request context (dropdown selection)
            // But let's support array logic if similar to BKP Umum
            $monthsToProcess = [$bulan];
            if ($bulan === 'Tahap 1') {
                $monthsToProcess = ['januari', 'februari', 'maret', 'april', 'mei', 'juni'];
            } elseif ($bulan === 'Tahap 2') {
                $monthsToProcess = ['juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
            } elseif ($bulan === 'Tahunan') {
                $monthsToProcess = [
                    'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                    'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
                ];
            }

            $reportData = [];

            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->with('sekolah')->first();
            if (! $penganggaran) {
                return response('Data penganggaran tidak ditemukan', 404);
            }

            // Ambil data sekolah (Global Profile) logic fallback
            $sekolahProfile = SekolahProfile::first();
            // Prefer penganggaran->sekolah which is related to the budget year context usually

            foreach ($monthsToProcess as $m) {
                $bulanAngka = $this->convertBulanToNumber($m);

                // --- CORE LOGIC START (Derived from getBkpPajakData) ---
                $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);
                $dataPajak = $this->siapkanDataRowsBkpPajak($penganggaran, $bulanAngka, $tahun, $isArkasMode);

                $pajakRows = [];
                $pajakRows[] = [
                    'is_saldo_awal' => true,
                    'tanggal' => Carbon::create($tahun, $bulanAngka, 1)->format('Y-m-d'),
                    'uraian' => 'Saldo awal bulan',
                    'saldo' => $dataPajak['saldoAwalPajak'],
                    'no_kode' => '-',
                    'no_buku' => '-',
                    'ppn' => 0, 'pph21' => 0, 'pph22' => 0, 'pph23' => 0, 'pb1' => 0,
                    'jumlah' => 0, 'pengeluaran' => 0,
                ];

                // Append generated rows
                foreach ($dataPajak['pajakRows'] as $row) {
                    $pajakRows[] = $row;
                }

                $totalPenerimaan = $dataPajak['totalPenerimaan'];
                $totalPengeluaran = $dataPajak['totalPengeluaran'];
                $currentSaldo = $dataPajak['currentSaldo'];
                $totalPpn = $dataPajak['totalPpn'];
                $totalPph21 = $dataPajak['totalPph21'];
                $totalPph22 = $dataPajak['totalPph22'];
                $totalPph23 = $dataPajak['totalPph23'];
                $totalPb1 = $dataPajak['totalPb1'];
                // --- CORE LOGIC END ---

                // Ambil tanggal tutup BKU jika ada
                $bungaRecord = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->whereMonth('tanggal_transaksi', $bulanAngka)
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->where('is_bunga_record', true)
                    ->first();

                $tanggalTutup = ($bungaRecord && $bungaRecord->tanggal_tutup)
                    ? Carbon::parse($bungaRecord->tanggal_tutup)
                    : Carbon::create($tahun, $bulanAngka, 1)->endOfMonth();

                $reportData[] = [
                    'tahun' => $tahun,
                    'bulan' => $m,
                    'items' => $pajakRows,
                    'sekolah' => $penganggaran->sekolah,
                    'data' => [
                        'total_penerimaan' => $totalPenerimaan,
                        'total_pengeluaran' => $totalPengeluaran,
                        'saldo_akhir' => $currentSaldo,
                        'total_pajak' => [
                            'ppn' => $totalPpn,
                            'pph21' => $totalPph21,
                            'pph22' => $totalPph22,
                            'pph23' => $totalPph23,
                            'pb1' => $totalPb1,
                        ],
                    ],
                    'kepala_sekolah' => [
                        'nama' => $penganggaran->kepala_sekolah ?? $penganggaran->sekolah->nama_kepala_sekolah,
                        'nip' => $penganggaran->nip_kepala_sekolah ?? $penganggaran->sekolah->nip_kepala_sekolah,
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                    ],
                    'bendahara' => [
                        'nama' => $penganggaran->bendahara ?? $penganggaran->sekolah->nama_bendahara,
                        'nip' => $penganggaran->nip_bendahara ?? $penganggaran->sekolah->nip_bendahara,
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                    ],
                    'formatAkhirBulanLengkapHari' => $tanggalTutup->locale('id')->translatedFormat('d F Y'),
                ];
            }

            $pdf = Pdf::loadView('laporan.bkp_pajak_pdf', [
                'reportData' => $reportData,
                'paperSize' => $paperSize,
                'orientation' => $orientation,
                'fontSize' => $fontSize,
                'sumberDana' => VariantConfig::title($this->variant),
            ]);
            $pdf->setPaper(
                PdfPaperHelper::resolvePaper($paperSize, 'F4'),
                PdfPaperHelper::resolveOrientation($orientation, 'landscape'),
            );

            return $pdf->stream("BKP_Pajak_{$bulan}_{$tahun}.pdf");

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Generate Excel BKP Pajak
     */
    public function generateBkpPajakExcel(Request $request)
    {
        try {
            $tahun = $request->query('tahun');
            $bulan = $request->query('bulan');

            Carbon::setLocale('id');

            // Handle multi-month logic matching PDF
            $monthsToProcess = [$bulan];
            if ($bulan === 'Tahap 1') {
                $monthsToProcess = ['januari', 'februari', 'maret', 'april', 'mei', 'juni'];
            } elseif ($bulan === 'Tahap 2') {
                $monthsToProcess = ['juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
            } elseif ($bulan === 'Tahunan') {
                $monthsToProcess = [
                    'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                    'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
                ];
            }

            $reportData = [];

            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->with('sekolah')->first();
            if (! $penganggaran) {
                return response('Data penganggaran tidak ditemukan', 404);
            }

            foreach ($monthsToProcess as $m) {
                $bulanAngka = $this->convertBulanToNumber($m);

                // --- CORE LOGIC START (Derived from getBkpPajakData) ---
                $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);
                $dataPajak = $this->siapkanDataRowsBkpPajak($penganggaran, $bulanAngka, $tahun, $isArkasMode);

                $pajakRows = [];
                $pajakRows[] = [
                    'is_saldo_awal' => true,
                    'tanggal' => Carbon::create($tahun, $bulanAngka, 1)->format('Y-m-d'),
                    'uraian' => 'Saldo awal bulan',
                    'saldo' => $dataPajak['saldoAwalPajak'],
                    'no_kode' => '-',
                    'no_buku' => '-',
                    'ppn' => 0, 'pph21' => 0, 'pph22' => 0, 'pph23' => 0, 'pb1' => 0,
                    'jumlah' => 0, 'pengeluaran' => 0,
                ];

                // Append generated rows
                foreach ($dataPajak['pajakRows'] as $row) {
                    $pajakRows[] = $row;
                }

                $totalPenerimaan = $dataPajak['totalPenerimaan'];
                $totalPengeluaran = $dataPajak['totalPengeluaran'];
                $currentSaldo = $dataPajak['currentSaldo'];
                $totalPpn = $dataPajak['totalPpn'];
                $totalPph21 = $dataPajak['totalPph21'];
                $totalPph22 = $dataPajak['totalPph22'];
                $totalPph23 = $dataPajak['totalPph23'];
                $totalPb1 = $dataPajak['totalPb1'];

                // Ambil tanggal tutup BKU jika ada
                $bungaRecord = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                    ->whereMonth('tanggal_transaksi', $bulanAngka)
                    ->whereYear('tanggal_transaksi', $tahun)
                    ->where('is_bunga_record', true)
                    ->first();

                $tanggalTutup = ($bungaRecord && $bungaRecord->tanggal_tutup)
                    ? Carbon::parse($bungaRecord->tanggal_tutup)
                    : Carbon::create($tahun, $bulanAngka, 1)->endOfMonth();

                $reportData[] = [
                    'tahun' => $tahun,
                    'bulan' => $m,
                    'items' => $pajakRows,
                    'sekolah' => $penganggaran->sekolah,
                    'data' => [
                        'total_penerimaan' => $totalPenerimaan,
                        'total_pengeluaran' => $totalPengeluaran,
                        'saldo_akhir' => $currentSaldo,
                        'total_pajak' => [
                            'ppn' => $totalPpn,
                            'pph21' => $totalPph21,
                            'pph22' => $totalPph22,
                            'pph23' => $totalPph23,
                            'pb1' => $totalPb1,
                        ],
                    ],
                    'kepala_sekolah' => [
                        'nama' => $penganggaran->kepala_sekolah ?? $penganggaran->sekolah->nama_kepala_sekolah,
                        'nip' => $penganggaran->nip_kepala_sekolah ?? $penganggaran->sekolah->nip_kepala_sekolah,
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_kepala_sekolah ?? null),
                    ],
                    'bendahara' => [
                        'nama' => $penganggaran->bendahara ?? $penganggaran->sekolah->nama_bendahara,
                        'nip' => $penganggaran->nip_bendahara ?? $penganggaran->sekolah->nip_bendahara,
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                        'jenis_nip' => OfficialIdLabel::normalize($penganggaran->jenis_nip_bendahara ?? null),
                    ],
                    'formatAkhirBulanLengkapHari' => $tanggalTutup->locale('id')->translatedFormat('d F Y'),
                ];
            }

            return Excel::download(new BkpPajakExport($reportData, VariantConfig::title($this->variant)), "BKP_Pajak_{$bulan}_{$tahun}.xlsx");

        } catch (\Exception $e) {
            Log::error('Error generating BKP Pajak Excel: '.$e->getMessage());

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // Helper methods
    private function convertBulanToNumber($bulan)
    {
        $bulanList = [
            'Januari' => 1,
            'Februari' => 2,
            'Maret' => 3,
            'April' => 4,
            'Mei' => 5,
            'Juni' => 6,
            'Juli' => 7,
            'Agustus' => 8,
            'September' => 9,
            'Oktober' => 10,
            'November' => 11,
            'Desember' => 12,
        ];

        return $bulanList[ucfirst(strtolower($bulan))] ?? 1;
    }

    private function convertNumberToBulan($angka)
    {
        $bulanList = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $bulanList[$angka] ?? 'Januari';
    }

    private function getTanggalAkhirBulan($tahun, $bulan)
    {
        $bulanAngka = $this->convertBulanToNumber($bulan);

        return Carbon::create($tahun, $bulanAngka, 1)->endOfMonth();
    }

    private function siapkanDataRowsBkpPajak($penganggaran, $bulanAngka, $tahun, bool $isArkasMode = false)
    {
        $displayService = app(BkuArkasDisplayService::class);
        // 1. Terima Pajak (Penerimaan)
        $bkuPajakDiterima = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_transaksi', $bulanAngka)
            ->whereYear('tanggal_transaksi', $tahun)
            ->where(function ($query) {
                $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
            })
            ->where(function ($query) {
                $query->where('total_pajak', '>', 0)
                    ->orWhere('total_pajak_daerah', '>', 0);
            })
            ->with(['kodeKegiatan', 'rekeningBelanja'])
            ->orderBy('tanggal_transaksi', 'asc')
            ->get();

        // 2. Setor Pajak (Pengeluaran — Pajak Pusat & Pajak Daerah Independen)
        $pajakSetting = app(RekapPajakSettingService::class);
        $setorDateCol = $pajakSetting->setorPajakDateColumn();
        $setorDateColDaerah = $pajakSetting->setorPajakDaerahDateColumn();

        $bkuPajakPusatDisetor = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth($setorDateCol, $bulanAngka)
            ->whereYear($setorDateCol, $tahun)
            ->where(function ($query) {
                $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
            })
            ->where('total_pajak', '>', 0)
            ->whereNotNull('ntpn')
            ->whereRaw("TRIM(COALESCE(ntpn, '')) != ''")
            ->with(['kodeKegiatan', 'rekeningBelanja'])
            ->orderBy($setorDateCol, 'asc')
            ->get();

        $bkuPajakDaerahDisetor = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth($setorDateColDaerah, $bulanAngka)
            ->whereYear($setorDateColDaerah, $tahun)
            ->where(function ($query) {
                $query->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
            })
            ->where('total_pajak_daerah', '>', 0)
            ->whereNotNull('nomor_bukti_lapor_pajak_daerah')
            ->whereRaw("TRIM(COALESCE(nomor_bukti_lapor_pajak_daerah, '')) != ''")
            ->with(['kodeKegiatan', 'rekeningBelanja'])
            ->orderBy($setorDateColDaerah, 'asc')
            ->get();

        $pajakRows = [];
        $totalPpn = 0;
        $totalPph21 = 0;
        $totalPph22 = 0;
        $totalPph23 = 0;
        $totalPb1 = 0;

        // --- LOOP 1: TERIMA PAJAK ---
        foreach ($bkuPajakDiterima as $transaksi) {
            $pajakName = strtolower($transaksi->pajak ?? '');
            $baseUraian = $displayService->resolveHeaderUraian($transaksi, $isArkasMode, '');
            $noBuktiFallback = $displayService->resolveNoBukti($transaksi, $isArkasMode);
            $hasPajakPusat = $transaksi->total_pajak > 0;
            $hasPajakDaerah = $transaksi->total_pajak_daerah > 0;

            if ($hasPajakPusat) {
                $ppn = 0;
                $pph21 = 0;
                $pph22 = 0;
                $pph23 = 0;
                if (strpos($pajakName, 'pph21') !== false || strpos($pajakName, 'pph 21') !== false) {
                    $pph21 = $transaksi->total_pajak;
                    $totalPph21 += $pph21;
                } elseif (strpos($pajakName, 'pph22') !== false || strpos($pajakName, 'pph 22') !== false) {
                    $pph22 = $transaksi->total_pajak;
                    $totalPph22 += $pph22;
                } elseif (strpos($pajakName, 'pph23') !== false || strpos($pajakName, 'pph 23') !== false) {
                    $pph23 = $transaksi->total_pajak;
                    $totalPph23 += $pph23;
                } else {
                    $ppn = $transaksi->total_pajak;
                    $totalPpn += $ppn;
                }

                $jumlah = $ppn + $pph21 + $pph22 + $pph23;
                $uraianPusat = '';
                $pctPusat = $transaksi->persen_pajak ? (float) $transaksi->persen_pajak : '';
                if ($pph21 > 0) {
                    $uraianPusat = 'Terima Pajak PPh 21 '.$pctPusat.'% '.$baseUraian;
                } elseif ($pph22 > 0) {
                    $uraianPusat = 'Terima Pajak PPh 22 '.$pctPusat.'% '.$baseUraian;
                } elseif ($pph23 > 0) {
                    $uraianPusat = 'Terima Pajak PPh 23 '.$pctPusat.'% '.$baseUraian;
                } else {
                    $uraianPusat = 'Terima Pajak '.($transaksi->pajak ?? '').' '.$pctPusat.'% '.$baseUraian;
                }

                $pajakRows[] = [
                    'transaksi' => $transaksi,
                    'tanggal' => $transaksi->tanggal_transaksi,
                    'no_kode' => $transaksi->rekeningBelanja->kode_rekening ?? '-',
                    'no_buku' => $transaksi->kode_masa_pajak ?? $noBuktiFallback,
                    'uraian' => $uraianPusat,
                    'ppn' => $ppn, 'pph21' => $pph21, 'pph22' => $pph22, 'pph23' => $pph23, 'pb1' => 0,
                    'jumlah' => $jumlah, // Penerimaan
                    'pengeluaran' => 0,
                    'is_penerimaan' => true,
                ];
            }

            if ($hasPajakDaerah) {
                $pb1 = $transaksi->total_pajak_daerah;
                $totalPb1 += $pb1;
                $pctDaerah = $transaksi->persen_pajak_daerah ? (float) $transaksi->persen_pajak_daerah : '';
                $uraianDaerah = 'Terima Pajak '.($transaksi->pajak_daerah ?: 'PB 1').' '.$pctDaerah.'% '.$baseUraian;

                $pajakRows[] = [
                    'transaksi' => $transaksi,
                    'tanggal' => $transaksi->tanggal_transaksi,
                    'no_kode' => $transaksi->rekeningBelanja->kode_rekening ?? '-',
                    'no_buku' => '-',
                    'uraian' => $uraianDaerah,
                    'ppn' => 0, 'pph21' => 0, 'pph22' => 0, 'pph23' => 0, 'pb1' => $pb1,
                    'jumlah' => $pb1, // Penerimaan
                    'pengeluaran' => 0,
                    'is_penerimaan' => true,
                ];
            }
        }

        // --- LOOP 2: SETOR PAJAK PUSAT ---
        foreach ($bkuPajakPusatDisetor as $transaksi) {
            $pajakName = strtolower($transaksi->pajak ?? '');
            $baseUraian = $displayService->resolveHeaderUraian($transaksi, $isArkasMode, '');
            $noBuktiFallback = $displayService->resolveNoBukti($transaksi, $isArkasMode);

            $ppn = 0;
            $pph21 = 0;
            $pph22 = 0;
            $pph23 = 0;
            if (strpos($pajakName, 'pph21') !== false || strpos($pajakName, 'pph 21') !== false) {
                $pph21 = $transaksi->total_pajak;
            } elseif (strpos($pajakName, 'pph22') !== false || strpos($pajakName, 'pph 22') !== false) {
                $pph22 = $transaksi->total_pajak;
            } elseif (strpos($pajakName, 'pph23') !== false || strpos($pajakName, 'pph 23') !== false) {
                $pph23 = $transaksi->total_pajak;
            } else {
                $ppn = $transaksi->total_pajak;
            }

            $jumlah = $ppn + $pph21 + $pph22 + $pph23;
            $pctPusat = $transaksi->persen_pajak ? (float) $transaksi->persen_pajak : '';
            if ($pph21 > 0) {
                $uraianPusat = 'Setor Pajak PPh 21 '.$pctPusat.'% '.$baseUraian;
            } elseif ($pph22 > 0) {
                $uraianPusat = 'Setor Pajak PPh 22 '.$pctPusat.'% '.$baseUraian;
            } elseif ($pph23 > 0) {
                $uraianPusat = 'Setor Pajak PPh 23 '.$pctPusat.'% '.$baseUraian;
            } else {
                $uraianPusat = 'Setor Pajak '.($transaksi->pajak ?? '').' '.$pctPusat.'% '.$baseUraian;
            }

            $pajakRows[] = [
                'transaksi' => $transaksi,
                'tanggal' => $transaksi->{$setorDateCol},
                'no_kode' => $transaksi->rekeningBelanja->kode_rekening ?? '-',
                'no_buku' => $transaksi->ntpn ?? $noBuktiFallback,
                'uraian' => $uraianPusat,
                'ppn' => $ppn, 'pph21' => $pph21, 'pph22' => $pph22, 'pph23' => $pph23, 'pb1' => 0,
                'jumlah' => 0,
                'pengeluaran' => $jumlah, // Pengeluaran
                'is_penerimaan' => false,
            ];
        }

        // --- LOOP 3: SETOR PAJAK DAERAH (PB1 / SSPD) ---
        foreach ($bkuPajakDaerahDisetor as $transaksi) {
            $baseUraian = $displayService->resolveHeaderUraian($transaksi, $isArkasMode, '');
            $pb1 = $transaksi->total_pajak_daerah;
            $pctDaerah = $transaksi->persen_pajak_daerah ? (float) $transaksi->persen_pajak_daerah : '';
            $uraianDaerah = 'Setor Pajak '.($transaksi->pajak_daerah ?: 'PB 1').' '.$pctDaerah.'% '.$baseUraian;

            $pajakRows[] = [
                'transaksi' => $transaksi,
                'tanggal' => $transaksi->{$setorDateColDaerah},
                'no_kode' => $transaksi->rekeningBelanja->kode_rekening ?? '-',
                'no_buku' => trim((string) ($transaksi->nomor_bukti_lapor_pajak_daerah ?? '')) ?: '-',
                'uraian' => $uraianDaerah,
                'ppn' => 0, 'pph21' => 0, 'pph22' => 0, 'pph23' => 0, 'pb1' => $pb1,
                'jumlah' => 0,
                'pengeluaran' => $pb1, // Pengeluaran
                'is_penerimaan' => false,
            ];
        }

        // SORTING BY TANGGAL
        usort($pajakRows, function ($a, $b) {
            $tA = strtotime($a['tanggal'] instanceof Carbon ? $a['tanggal']->toDateTimeString() : $a['tanggal']);
            $tB = strtotime($b['tanggal'] instanceof Carbon ? $b['tanggal']->toDateTimeString() : $b['tanggal']);
            if ($tA == $tB) {
                return $a['is_penerimaan'] === $b['is_penerimaan'] ? 0 : ($a['is_penerimaan'] ? -1 : 1);
            }

            return $tA - $tB;
        });

        // RECALCULATE SALDO
        $saldoAwalPajak = app(BukuKasService::class)->hitungSaldoPajakSebelumBulan($penganggaran->id, $bulanAngka, $tahun);

        $runningPenerimaan = 0;
        $runningPengeluaran = 0;
        $currentSaldo = $saldoAwalPajak;
        $totalPenerimaan = $saldoAwalPajak;
        $totalPengeluaran = 0;

        foreach ($pajakRows as &$row) {
            if ($row['jumlah'] != 0 || $row['pengeluaran'] != 0) {
                $runningPenerimaan += $row['jumlah'];
                $runningPengeluaran += $row['pengeluaran'];
                $currentSaldo = $saldoAwalPajak + $runningPenerimaan - $runningPengeluaran;
            }
            $totalPenerimaan += $row['jumlah'];
            $totalPengeluaran += $row['pengeluaran'];
            $row['saldo'] = $currentSaldo;
        }

        return [
            'pajakRows' => $pajakRows,
            'totalPenerimaan' => $totalPenerimaan,
            'totalPengeluaran' => $totalPengeluaran,
            'currentSaldo' => $currentSaldo,
            'totalPpn' => $totalPpn,
            'totalPph21' => $totalPph21,
            'totalPph22' => $totalPph22,
            'totalPph23' => $totalPph23,
            'totalPb1' => $totalPb1,
            'saldoAwalPajak' => $saldoAwalPajak,
        ];
    }

    protected function renderVariant($component, $props = [])
    {
        $var = $this->variant ?? (request()->route() ? (request()->route()->parameter('variant') ?? request()->get('_variant', 'reguler')) : 'reguler');
        if (app()->bound('variant')) {
            $var = app('variant');
        }

        return Inertia::render(VariantConfig::pagePrefix($var).$component, array_merge($props, [
            'variant' => $var,
            'routePrefix' => VariantConfig::routePrefix($var),
        ]));
    }
}
