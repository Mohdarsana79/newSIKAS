<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig; // Added Sts model
// Adjusted Model Name
use App\Exports\BkpBankExport;
use App\Models\PenerbitanCek;
use App\Models\Sts;
use App\Services\BkuArkasDisplayService;
use App\Services\BukuKasService;
use App\Services\RekapPajakSettingService;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class BukuBankController extends Controller
{
    protected BukuKasService $bukuKasService;

    protected string $variant;

    protected string $Penganggaran;

    protected string $PenerimaanDana;

    protected string $BukuKasUmum;

    protected string $PenarikanTunai;

    protected string $SetorTunai;

    protected string $Sts;

    public function __construct(?BukuKasService $bukuKasService = null)
    {
        $this->bukuKasService = $bukuKasService ?? app(BukuKasService::class);

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->PenerimaanDana = VariantConfig::getModelClass('penerimaan_dana', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->PenarikanTunai = VariantConfig::getModelClass('penarikan_tunai', $this->variant);
            $this->SetorTunai = VariantConfig::getModelClass('setor_tunai', $this->variant);
            $this->Sts = VariantConfig::getModelClass('sts', $this->variant);

            return $next($request);
        });
    }

    /**
     * Get data BKP Bank (digunakan oleh AJAX)
     */
    public function getBkpBankData(Request $request)
    {
        $tahun = $request->input('tahun');
        $bulan = $request->input('bulan');

        try {
            $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);
            $data = $this->getBkpBankDataInternal($tahun, $bulan, $isArkasMode);

            if (! $data) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data penganggaran tidak ditemukan',
                ], 404);
            }

            return response()->json(array_merge(['success' => true], $data));

        } catch (\Exception $e) {
            Log::error('Error get BKP Bank data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data BKP Bank: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate PDF for BKP Bank
     */
    public function generateBkpBankPdf(Request $request)
    {
        try {
            // Get Parameters from Request
            $tahun = $request->query('tahun');
            $bulan = $request->query('bulan');

            // Get Settings
            $paperSize = $request->input('paperSize', 'F4');
            $orientation = PdfPaperHelper::resolveOrientation($request->input('orientation'), 'portrait');
            $fontSize = PdfPaperHelper::resolveFontSize($request->input('fontSize'), '11pt');

            Carbon::setLocale('id');

            // List of months to process
            $monthsToProcess = [];

            if ($bulan === 'Tahap 1') {
                $monthsToProcess = ['januari', 'februari', 'maret', 'april', 'mei', 'juni'];
            } elseif ($bulan === 'Tahap 2') {
                $monthsToProcess = ['juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
            } elseif ($bulan === 'Tahunan') {
                $monthsToProcess = [
                    'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                    'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
                ];
            } else {
                $monthsToProcess = [$bulan];
            }

            $reportData = [];
            $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);

            foreach ($monthsToProcess as $m) {
                // Call Internal with SINGLE month
                $data = $this->getBkpBankDataInternal($tahun, $m, $isArkasMode);

                if ($data) {
                    $bulanAngka = $this->convertBulanToNumber($m);
                    $endOfMonth = Carbon::createFromDate($tahun, $bulanAngka, 1)->endOfMonth();

                    $tanggalCetakDOB = $endOfMonth->isoFormat('D MMMM Y');
                    $tanggalCetakFormatted = $endOfMonth->isoFormat('dddd, D MMMM Y');
                    $bulanAngkaStr = str_pad($bulanAngka, 2, '0', STR_PAD_LEFT);

                    $reportData[] = [
                        'tahun' => $tahun,
                        'bulan' => $m,
                        'bulanAngkaStr' => $bulanAngkaStr,
                        'items' => $data['items'],
                        'data' => $data['data'],
                        'sekolah' => $data['sekolah'],
                        'kepala_sekolah' => $data['kepala_sekolah'],
                        'bendahara' => $data['bendahara'],
                        'tanggalCetakDOB' => $tanggalCetakDOB,
                        'tanggalCetakFormatted' => $tanggalCetakFormatted,
                    ];
                }
            }

            if (empty($reportData)) {
                return response('Data tidak ditemukan', 404);
            }

            $pdf = Pdf::loadView('laporan.bkp_bank_pdf', [
                'reportData' => $reportData, // Array of monthly data
                'paperSize' => $paperSize,
                'orientation' => $orientation,
                'fontSize' => $fontSize,
                'sumberDana' => VariantConfig::title($this->variant),
            ]);

            $pdf->setPaper(
                PdfPaperHelper::resolvePaper($paperSize, 'F4'),
                PdfPaperHelper::resolveOrientation($orientation, 'portrait'),
            );

            return $pdf->stream('BKP_Bank_'.$bulan.'_'.$tahun.'.pdf');

        } catch (\Exception $e) {
            Log::error('Error generating PDF BKP Bank: '.$e->getMessage());

            return response('Error generating PDF: '.$e->getMessage(), 500);
        }
    }

    /**
     * Generate Excel for BKP Bank
     */
    public function generateBkpBankExcel(Request $request)
    {
        try {
            $tahun = $request->query('tahun');
            $bulan = $request->query('bulan');

            Carbon::setLocale('id');

            // List of months to process
            $monthsToProcess = [];

            if ($bulan === 'Tahap 1') {
                $monthsToProcess = ['januari', 'februari', 'maret', 'april', 'mei', 'juni'];
            } elseif ($bulan === 'Tahap 2') {
                $monthsToProcess = ['juli', 'agustus', 'september', 'oktober', 'november', 'desember'];
            } elseif ($bulan === 'Tahunan') {
                $monthsToProcess = [
                    'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                    'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
                ];
            } else {
                $monthsToProcess = [$bulan];
            }

            $reportData = [];
            $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);

            foreach ($monthsToProcess as $m) {
                // Call Internal with SINGLE month
                $data = $this->getBkpBankDataInternal($tahun, $m, $isArkasMode);

                if ($data) {
                    $bulanAngka = $this->convertBulanToNumber($m);
                    $endOfMonth = Carbon::createFromDate($tahun, $bulanAngka, 1)->endOfMonth();

                    $tanggalCetakDOB = $endOfMonth->locale('id')->isoFormat('D MMMM Y');
                    $tanggalCetakFormatted = $endOfMonth->locale('id')->isoFormat('dddd, D MMMM Y');
                    $bulanAngkaStr = str_pad($bulanAngka, 2, '0', STR_PAD_LEFT);

                    $reportData[] = [
                        'tahun' => $tahun,
                        'bulan' => $m,
                        'bulanAngkaStr' => $bulanAngkaStr,
                        'items' => $data['items'],
                        'data' => $data['data'],
                        'sekolah' => $data['sekolah'],
                        'kepala_sekolah' => $data['kepala_sekolah'],
                        'bendahara' => $data['bendahara'],
                        'tanggalCetakDOB' => $tanggalCetakDOB,
                        'tanggalCetakFormatted' => $tanggalCetakFormatted,
                    ];
                }
            }

            if (empty($reportData)) {
                return response('Data tidak ditemukan', 404);
            }

            return Excel::download(new BkpBankExport($reportData, VariantConfig::title($this->variant)), 'BKP_Bank_'.$bulan.'_'.$tahun.'.xlsx');

        } catch (\Exception $e) {
            Log::error('Error generating Excel BKP Bank: '.$e->getMessage());

            return response('Error generating Excel: '.$e->getMessage(), 500);
        }
    }

    /**
     * Get TRK Saldo Awal Data
     */
    public function getTrkSaldoAwal($tahun)
    {
        $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
        if (! $penganggaran) {
            return response()->json(['success' => false, 'message' => 'Tahun anggaran tidak ditemukan']);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'is_trk_saldo_awal' => (bool) $penganggaran->is_trk_saldo_awal,
                'tanggal_trk_saldo_awal' => $penganggaran->tanggal_trk_saldo_awal,
                'jumlah_trk_saldo_awal' => $penganggaran->jumlah_trk_saldo_awal,
            ],
        ]);
    }

    /**
     * Save TRK Saldo Awal Data
     */
    public function saveTrkSaldoAwal(Request $request)
    {
        $request->validate([
            'tahun' => 'required',
            'is_trk_saldo_awal' => 'required|boolean',
            'tanggal_trk_saldo_awal' => 'nullable|date',
            'jumlah_trk_saldo_awal' => 'nullable|numeric',
        ]);

        try {
            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $request->tahun)->first();
            if (! $penganggaran) {
                return response()->json(['success' => false, 'message' => 'Penganggaran not found'], 404);
            }

            $penganggaran->is_trk_saldo_awal = $request->is_trk_saldo_awal;
            if ($request->is_trk_saldo_awal) {
                $penganggaran->tanggal_trk_saldo_awal = $request->tanggal_trk_saldo_awal;
                $penganggaran->jumlah_trk_saldo_awal = $request->jumlah_trk_saldo_awal;
            } else {
                $penganggaran->tanggal_trk_saldo_awal = null;
                $penganggaran->jumlah_trk_saldo_awal = null;
            }
            $penganggaran->save();

            return response()->json(['success' => true, 'message' => 'Data TRK Saldo Awal berhasil disimpan']);
        } catch (\Exception $e) {
            Log::error('Error saving TRK Saldo Awal: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Internal helper to fetch data
     */
    private function getBkpBankDataInternal($tahun, $bulan, bool $isArkasMode = false)
    {
        $displayService = app(BkuArkasDisplayService::class);
        $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();

        if (! $penganggaran) {
            return null;
        }

        // We assume $bulan here is always a SINGLE month string if called from loop,
        // BUT logic for "Tahap 1" inside here is still valid if called via AJAX with range string.
        // However, for PDF generation we are explicitly passing single months in the loop.
        // So we need to handle the case where "penerimaan" logic might expect a range?
        // No, standard logic works for single months too.

        $bulanAwal = 1;
        $bulanAkhir = 12;

        if ($bulan === 'Tahap 1') {
            $bulanAwal = 1;
            $bulanAkhir = 6;
        } elseif ($bulan === 'Tahap 2') {
            $bulanAwal = 7;
            $bulanAkhir = 12;
        } elseif ($bulan === 'Tahunan') {
            $bulanAwal = 1;
            $bulanAkhir = 12;
        } else {
            $bulanAngka = $this->convertBulanToNumber($bulan);
            $bulanAwal = $bulanAngka;
            $bulanAkhir = $bulanAngka;
        }

        // Ambil data penerimaan dana
        $penerimaanDanas = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_terima', '>=', $bulanAwal)
            ->whereMonth('tanggal_terima', '<=', $bulanAkhir)
            ->whereYear('tanggal_terima', $tahun)
            ->orderBy('tanggal_terima', 'asc')
            ->get();

        // Ambil data penarikan tunai
        $penarikanTunais = ($this->PenarikanTunai)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_penarikan', '>=', $bulanAwal)
            ->whereMonth('tanggal_penarikan', '<=', $bulanAkhir)
            ->whereYear('tanggal_penarikan', $tahun)
            ->orderBy('tanggal_penarikan', 'asc')
            ->get();

        // Ambil data setor tunai (pengembalian uang kas tunai ke rekening bank)
        $setorTunais = ($this->SetorTunai)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_setor', '>=', $bulanAwal)
            ->whereMonth('tanggal_setor', '<=', $bulanAkhir)
            ->whereYear('tanggal_setor', $tahun)
            ->orderBy('tanggal_setor', 'asc')
            ->get();

        // Ambil data bunga bank
        $bungaRecords = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_transaksi', '>=', $bulanAwal)
            ->whereMonth('tanggal_transaksi', '<=', $bulanAkhir)
            ->whereYear('tanggal_transaksi', $tahun)
            ->where('is_bunga_record', true)
            ->orderBy('tanggal_transaksi', 'asc')
            ->get();

        // Ambil data STS yang masuk Buku Bank
        // Ambil data STS yang masuk Buku Bank
        $stsRecords = ($this->Sts)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->where('is_bkp', true)
            ->whereMonth('tanggal_bayar', '>=', $bulanAwal)
            ->whereMonth('tanggal_bayar', '<=', $bulanAkhir)
            ->whereYear('tanggal_bayar', $tahun)
            ->orderBy('tanggal_bayar', 'asc')
            ->get();

        $penerbitanCekRecords = PenerbitanCek::activeForMonthRange(
            $this->variant,
            $penganggaran,
            (int) $tahun,
            $bulanAwal,
            $bulanAkhir
        );

        // Check for TRK Saldo Awal
        $trkSaldoAwal = null;
        if ($penganggaran->is_trk_saldo_awal && $penganggaran->tanggal_trk_saldo_awal && $penganggaran->jumlah_trk_saldo_awal) {
            $tglTrk = Carbon::parse($penganggaran->tanggal_trk_saldo_awal);
            // Check if TRK date falls within range
            if ($tglTrk->year == $tahun &&
                $tglTrk->month >= $bulanAwal &&
                $tglTrk->month <= $bulanAkhir) {
                $trkSaldoAwal = [
                    'tanggal' => $tglTrk->format('Y-m-d'),
                    'jumlah' => $penganggaran->jumlah_trk_saldo_awal,
                ];
            }
        }

        // Ambil data belanja NON-TUNAI bulan ini
        $belanjaNonTunai = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->where('is_bunga_record', false)
            ->where('jenis_transaksi', 'non-tunai')
            ->whereMonth('tanggal_transaksi', '>=', $bulanAwal)
            ->whereMonth('tanggal_transaksi', '<=', $bulanAkhir)
            ->whereYear('tanggal_transaksi', $tahun)
            ->sum('total_transaksi_kotor');

        // Saldo Awal is calculated before the Start Month
        $saldoAwal = $this->hitungSaldoBankSebelumBulan($penganggaran->id, $bulanAwal);

        // Ambil list belanja NON-TUNAI untuk item
        $belanjaNonTunaiList = ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->with(['kodeKegiatan', 'rekeningBelanja', 'uraianDetails.kodeKegiatan', 'uraianDetails.rekeningBelanja'])
            ->where('is_bunga_record', false)
            ->where('jenis_transaksi', 'non-tunai')
            ->whereMonth('tanggal_transaksi', '>=', $bulanAwal)
            ->whereMonth('tanggal_transaksi', '<=', $bulanAkhir)
            ->whereYear('tanggal_transaksi', $tahun)
            ->orderBy('tanggal_transaksi', 'asc')
            ->orderBy('id_transaksi', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // Ambil data Pajak Disetor Non-Tunai bulan ini (menghormati Setting Pajak, dipisah antara Pajak Pusat dan Pajak Daerah)
        $pajakSetting = app(RekapPajakSettingService::class);
        $hidePajakBank = $pajakSetting->isHidePajakBkpBank();
        $setorDateCol = $pajakSetting->setorPajakDateColumn();
        $setorDateColDaerah = $pajakSetting->setorPajakDaerahDateColumn();

        $bkuPajakPusatDisetorNonTunai = $hidePajakBank
            ? collect()
            : ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                ->with(['rekeningBelanja'])
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'non-tunai')
                ->whereMonth($setorDateCol, '>=', $bulanAwal)
                ->whereMonth($setorDateCol, '<=', $bulanAkhir)
                ->whereYear($setorDateCol, $tahun)
                ->where('total_pajak', '>', 0)
                ->whereNotNull('ntpn')
                ->whereRaw("TRIM(COALESCE(ntpn, '')) != ''")
                ->orderBy($setorDateCol, 'asc')
                ->get();

        $bkuPajakDaerahDisetorNonTunai = $hidePajakBank
            ? collect()
            : ($this->BukuKasUmum)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                ->with(['rekeningBelanja'])
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'non-tunai')
                ->whereMonth($setorDateColDaerah, '>=', $bulanAwal)
                ->whereMonth($setorDateColDaerah, '<=', $bulanAkhir)
                ->whereYear($setorDateColDaerah, $tahun)
                ->where('total_pajak_daerah', '>', 0)
                ->whereNotNull('nomor_bukti_lapor_pajak_daerah')
                ->whereRaw("TRIM(COALESCE(nomor_bukti_lapor_pajak_daerah, '')) != ''")
                ->orderBy($setorDateColDaerah, 'asc')
                ->get();

        // Calculate Totals within the range
        $totalPajakDiterimaNonTunai = $hidePajakBank
            ? 0
            : $belanjaNonTunaiList->sum(function ($b) {
                return (float) ($b->total_pajak ?? 0) + (float) ($b->total_pajak_daerah ?? 0);
            });

        $totalPajakDisetorNonTunai = $hidePajakBank
            ? 0
            : (float) $bkuPajakPusatDisetorNonTunai->sum(fn ($b) => (float) ($b->total_pajak ?? 0))
                + (float) $bkuPajakDaerahDisetorNonTunai->sum(fn ($b) => (float) ($b->total_pajak_daerah ?? 0));

        $totalPenerimaanDana = $penerimaanDanas->sum('jumlah_dana');
        $totalPenarikan = $penarikanTunais->sum('jumlah_penarikan');
        $totalSetorTunai = $setorTunais->sum('jumlah_setor');
        $totalBunga = $bungaRecords->sum('bunga_bank');
        $totalPajakBunga = $bungaRecords->sum('pajak_bunga_bank');
        $totalSts = $stsRecords->sum('jumlah_bayar');
        $totalTrk = $trkSaldoAwal ? $trkSaldoAwal['jumlah'] : 0;
        $totalPenerbitanCekDebit = (float) $penerbitanCekRecords->sum('mutasi_debit');
        $totalPenerbitanCekKredit = (float) $penerbitanCekRecords->sum('mutasi_kredit');
        $totalBelanjaNonTunai = $belanjaNonTunai;

        // Construct Unified Items
        $items = [];

        if ($trkSaldoAwal) {
            $items[] = [
                'tanggal' => $trkSaldoAwal['tanggal'],
                'uraian' => 'Penarikan Saldo Awal',
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '',
                'penerimaan' => 0,
                'pengeluaran' => $trkSaldoAwal['jumlah'],
                'type' => 'trk_saldo_awal',
                'group_id' => 0,
                'sort_order' => 3,
            ];
        }

        $blockCounter = 100;
        $groupMap = [];
        $rkasMaps = $isArkasMode ? $displayService->loadRkasArkasMaps($this->variant, $penganggaran->id) : null;

        foreach ($belanjaNonTunaiList as $bnt) {
            $blockCounter++;
            $groupMap[$bnt->id] = $blockCounter;

            $noBukti = $displayService->resolveNoBukti($bnt, $isArkasMode);
            $headerUraian = $displayService->resolveHeaderUraian($bnt, $isArkasMode, 'Non Tunai');

            if ($isArkasMode) {
                $expandedItems = $displayService->expandArkasItems($bnt, $rkasMaps);
                foreach ($expandedItems as $expItem) {
                    $items[] = [
                        'tanggal' => $bnt->tanggal_transaksi,
                        'uraian' => $expItem['uraian'],
                        'uraian_opsional' => null,
                        'no_bukti' => $noBukti,
                        'kode_kegiatan' => $expItem['kode_kegiatan'],
                        'kode_rekening' => $expItem['kode_rekening'],
                        'penerimaan' => 0,
                        'pengeluaran' => $expItem['jumlah'],
                        'type' => 'belanja_non_tunai',
                        'group_id' => $blockCounter,
                        'sort_order' => 10,
                    ];
                }
            } else {
                $items[] = [
                    'tanggal' => $bnt->tanggal_transaksi,
                    'uraian' => $bnt->uraian ?? 'Non Tunai',
                    'uraian_opsional' => $bnt->uraian_opsional,
                    'no_bukti' => $noBukti,
                    'kode_kegiatan' => $bnt->kodeKegiatan->kode ?? '-',
                    'kode_rekening' => $bnt->rekeningBelanja->kode_rekening ?? '-',
                    'penerimaan' => 0,
                    'pengeluaran' => $bnt->total_transaksi_kotor,
                    'type' => 'belanja_non_tunai',
                    'group_id' => $blockCounter,
                    'sort_order' => 10,
                ];
            }

            if (! $hidePajakBank) {
                // Baris Terima Pajak Pusat
                if ($bnt->total_pajak > 0) {
                    $pct = $bnt->persen_pajak ? (float) $bnt->persen_pajak : '';
                    $uraianPajak = 'Terima Pajak '.($bnt->pajak ?? '').' '.$pct.'% '.$headerUraian;

                    $items[] = [
                        'tanggal' => $bnt->tanggal_transaksi,
                        'uraian' => $uraianPajak,
                        'uraian_opsional' => null,
                        'no_bukti' => $bnt->kode_masa_pajak ?? $noBukti,
                        'kode_kegiatan' => '-',
                        'kode_rekening' => '-',
                        'penerimaan' => (float) $bnt->total_pajak,
                        'pengeluaran' => 0,
                        'type' => 'terima_pajak',
                        'group_id' => $blockCounter,
                        'sort_order' => 11,
                    ];
                }

                // Baris Terima Pajak Daerah
                if ($bnt->total_pajak_daerah > 0) {
                    $pct = $bnt->persen_pajak_daerah ? (float) $bnt->persen_pajak_daerah : '';
                    $uraianPajakDaerah = 'Terima Pajak Daerah '.($bnt->pajak_daerah ?? '').' '.$pct.'% '.$headerUraian;

                    $items[] = [
                        'tanggal' => $bnt->tanggal_transaksi,
                        'uraian' => $uraianPajakDaerah,
                        'uraian_opsional' => null,
                        'no_bukti' => '-',
                        'kode_kegiatan' => '-',
                        'kode_rekening' => '-',
                        'penerimaan' => (float) $bnt->total_pajak_daerah,
                        'pengeluaran' => 0,
                        'type' => 'terima_pajak_daerah',
                        'group_id' => $blockCounter,
                        'sort_order' => 11,
                    ];
                }
            }
        }

        // Loop Tambahkan Baris Setor Pajak Non-Tunai (Pajak Pusat & Pajak Daerah Independen)
        foreach ($bkuPajakPusatDisetorNonTunai as $bku) {
            if ($bku->total_pajak <= 0) {
                continue;
            }
            $currentGroupId = $groupMap[$bku->id] ?? null;
            if (! $currentGroupId) {
                $blockCounter++;
                $currentGroupId = $blockCounter;
                $groupMap[$bku->id] = $currentGroupId;
            }
            $headerUraian = $displayService->resolveHeaderUraian($bku, $isArkasMode, 'Non Tunai');

            $pct = $bku->persen_pajak ? (float) $bku->persen_pajak : '';
            $uraianPajak = 'Setor Pajak '.($bku->pajak ?? '').' '.$pct.'% '.$headerUraian;

            $items[] = [
                'tanggal' => $bku->{$setorDateCol},
                'uraian' => $uraianPajak,
                'uraian_opsional' => null,
                'no_bukti' => $bku->ntpn ?? '-',
                'kode_kegiatan' => '-',
                'kode_rekening' => '-',
                'penerimaan' => 0,
                'pengeluaran' => (float) $bku->total_pajak,
                'type' => 'setor_pajak',
                'group_id' => $currentGroupId,
                'sort_order' => 12,
            ];
        }

        foreach ($bkuPajakDaerahDisetorNonTunai as $bku) {
            if ($bku->total_pajak_daerah <= 0) {
                continue;
            }
            $currentGroupId = $groupMap[$bku->id] ?? null;
            if (! $currentGroupId) {
                $blockCounter++;
                $currentGroupId = $blockCounter;
                $groupMap[$bku->id] = $currentGroupId;
            }
            $headerUraian = $displayService->resolveHeaderUraian($bku, $isArkasMode, 'Non Tunai');

            $pct = $bku->persen_pajak_daerah ? (float) $bku->persen_pajak_daerah : '';
            $uraianPajakDaerah = 'Setor Pajak Daerah '.($bku->pajak_daerah ?? '').' '.$pct.'% '.$headerUraian;

            $items[] = [
                'tanggal' => $bku->{$setorDateColDaerah},
                'uraian' => $uraianPajakDaerah,
                'uraian_opsional' => null,
                'no_bukti' => trim((string) ($bku->nomor_bukti_lapor_pajak_daerah ?? '')) ?: '-',
                'kode_kegiatan' => '-',
                'kode_rekening' => '-',
                'penerimaan' => 0,
                'pengeluaran' => (float) $bku->total_pajak_daerah,
                'type' => 'setor_pajak_daerah',
                'group_id' => $currentGroupId,
                'sort_order' => 12,
            ];
        }

        $hasSaldoAwalTahunLalu = false;
        foreach ($penerimaanDanas as $p) {
            // LOGIKA TAMBAHAN: Pisahkan saldo awal jika ada
            if (VariantConfig::isInitialCarryoverStage($this->variant, $p->sumber_dana) && $p->saldo_awal > 0) {
                // Merge Saldo Awal Tahun Lalu into Saldo Awal Report
                $saldoAwal += $p->saldo_awal;
                $hasSaldoAwalTahunLalu = true;
            }

            $items[] = [
                'tanggal' => $p->tanggal_terima,
                'uraian' => $p->is_dana_lainnya ? trim((string) $p->sumber_dana) : 'Terima Dana '.$p->sumber_dana,
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '',
                'penerimaan' => $p->jumlah_dana,
                'pengeluaran' => 0,
                'type' => 'penerimaan',
                'group_id' => 0,
                'sort_order' => 1,
            ];
        }

        foreach ($penarikanTunais as $p) {
            $items[] = [
                'tanggal' => $p->tanggal_penarikan,
                'uraian' => 'Penarikan Tunai',
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '',
                'penerimaan' => 0,
                'pengeluaran' => $p->jumlah_penarikan,
                'type' => 'penarikan',
                'group_id' => 0,
                'sort_order' => 5,
            ];
        }

        foreach ($setorTunais as $s) {
            $items[] = [
                'tanggal' => $s->tanggal_setor,
                'uraian' => 'Setor Tunai',
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '',
                'penerimaan' => $s->jumlah_setor,
                'pengeluaran' => 0,
                'type' => 'setor_tunai',
                'group_id' => 0,
                'sort_order' => 6,
            ];
        }

        foreach ($bungaRecords as $bungaRecord) {
            $items[] = [
                'tanggal' => $bungaRecord->tanggal_transaksi,
                'uraian' => 'Bunga Bank Bulan '.Carbon::parse($bungaRecord->tanggal_transaksi)->locale('id')->isoFormat('MMMM'),
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '299',
                'penerimaan' => $bungaRecord->bunga_bank,
                'pengeluaran' => 0,
                'type' => 'bunga',
                'group_id' => 999,
                'sort_order' => 20,
            ];

            $items[] = [
                'tanggal' => $bungaRecord->tanggal_transaksi,
                'uraian' => 'Pajak Bunga Bulan '.Carbon::parse($bungaRecord->tanggal_transaksi)->locale('id')->isoFormat('MMMM'),
                'no_bukti' => '',
                'kode_kegiatan' => '',
                'kode_rekening' => '199',
                'penerimaan' => 0,
                'pengeluaran' => $bungaRecord->pajak_bunga_bank,
                'type' => 'pajak_bunga',
                'group_id' => 999,
                'sort_order' => 21,
            ];
        }

        foreach ($stsRecords as $sts) {
            $items[] = [
                'tanggal' => $sts->tanggal_bayar,
                'uraian' => 'Pembayaran STS No. '.($sts->no_bukti ?? $sts->nomor_sts ?? '-'),
                'no_bukti' => $sts->no_bukti ?? $sts->nomor_sts ?? '-',
                'kode_kegiatan' => '',
                'kode_rekening' => '',
                'penerimaan' => 0,
                'pengeluaran' => $sts->jumlah_bayar,
                'type' => 'sts',
                'group_id' => 0,
                'sort_order' => 7,
            ];
        }

        foreach ($penerbitanCekRecords as $cek) {
            $items[] = [
                'tanggal' => $cek->tanggal->format('Y-m-d'),
                'uraian' => $cek->keterangan,
                'uraian_opsional' => null,
                'no_bukti' => '-',
                'kode_kegiatan' => '-',
                'kode_rekening' => '-',
                'penerimaan' => (float) $cek->mutasi_kredit,
                'pengeluaran' => (float) $cek->mutasi_debit,
                'type' => 'penerbitan_cek',
                'group_id' => 0,
                'sort_order' => 4,
            ];
        }

        $totalPenerimaan = $saldoAwal + $totalPenerimaanDana + $totalSetorTunai + $totalBunga + $totalPajakDiterimaNonTunai + $totalPenerbitanCekKredit;
        $totalPengeluaran = $totalPenarikan + $totalPajakBunga + $totalSts + $totalTrk + $totalBelanjaNonTunai + $totalPajakDisetorNonTunai + $totalPenerbitanCekDebit;
        $saldoAkhir = $totalPenerimaan - $totalPengeluaran;

        // Sort items (Date -> Group ID -> Sort Order)
        usort($items, function ($a, $b) {
            $tA = strtotime($a['tanggal'] instanceof Carbon ? $a['tanggal']->toDateTimeString() : $a['tanggal']);
            $tB = strtotime($b['tanggal'] instanceof Carbon ? $b['tanggal']->toDateTimeString() : $b['tanggal']);
            if ($tA !== $tB) {
                return $tA - $tB;
            }

            if (($a['group_id'] ?? 0) !== ($b['group_id'] ?? 0)) {
                return ($a['group_id'] ?? 0) - ($b['group_id'] ?? 0);
            }

            return ($a['sort_order'] ?? 99) - ($b['sort_order'] ?? 99);
        });

        return [
            'items' => $items,
            'data' => [
                'saldo_awal' => $saldoAwal,
                'total_penerimaan_dana' => $totalPenerimaanDana,
                'total_penarikan' => $totalPenarikan,
                'total_setor_tunai' => $totalSetorTunai,
                'total_bunga' => $totalBunga,
                'total_pajak' => $totalPajakBunga,
                'total_pajak_diterima' => $totalPajakDiterimaNonTunai,
                'total_pajak_disetor' => $totalPajakDisetorNonTunai,
                'total_sts' => $totalSts,
                'total_trk' => $totalTrk,
                'total_penerbitan_cek_debit' => $totalPenerbitanCekDebit,
                'total_penerbitan_cek_kredit' => $totalPenerbitanCekKredit,
                'total_belanja_non_tunai' => $totalBelanjaNonTunai,
                'saldo_akhir' => $saldoAkhir,
                'total_penerimaan' => $totalPenerimaan,
                'total_pengeluaran' => $totalPengeluaran,
                'has_saldo_awal_tahun_lalu' => $hasSaldoAwalTahunLalu,
                'is_trk_saldo_awal_year' => (bool) $penganggaran->is_trk_saldo_awal,
                'is_penerbitan_cek_year' => (bool) $penganggaran->is_penerbitan_cek,
                'has_sts_year' => ($this->Sts)::where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)->exists(),
            ],
            'sekolah' => [
                'nama_sekolah' => $penganggaran->sekolah->nama_sekolah,
                'npsn' => $penganggaran->sekolah->npsn,
                'alamat' => $penganggaran->sekolah->alamat_sekolah,
                'kelurahan_desa' => $penganggaran->sekolah->kelurahan_desa,
                'kecamatan' => $penganggaran->sekolah->kecamatan,
                'kabupaten' => $penganggaran->sekolah->kabupaten_kota,
                'provinsi' => $penganggaran->sekolah->provinsi,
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
        ];
    }

    // ... (Helper Methods Implementation) ...
    private function convertBulanToNumber($bulan)
    {
        $bulanList = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
            // Capitalized
            'Januari' => 1, 'Februari' => 2, 'Maret' => 3, 'April' => 4,
            'Mei' => 5, 'Juni' => 6, 'Juli' => 7, 'Agustus' => 8,
            'September' => 9, 'Oktober' => 10, 'November' => 11, 'Desember' => 12,
        ];

        return $bulanList[$bulan] ?? 1;
    }

    private function hitungSaldoBankSebelumBulan($penganggaran_id, $bulanTarget)
    {
        try {
            if ($bulanTarget == 1) {
                return 0;
            }

            return $this->bukuKasService->hitungSaldoBankSebelumBulan($penganggaran_id, $bulanTarget);
        } catch (\Exception $e) {
            Log::error('Error hitungSaldoBankSebelumBulan: '.$e->getMessage());

            return 0;
        }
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
