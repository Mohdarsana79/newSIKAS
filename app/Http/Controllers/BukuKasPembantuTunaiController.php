<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exports\BkpPembantuTunaiExport;
use App\Models\Penganggaran;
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

class BukuKasPembantuTunaiController extends Controller
{
    protected $bukuKasService;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $PenarikanTunai;

    protected string $SetorTunai;

    public function __construct(BukuKasService $bukuKasService)
    {

        $this->bukuKasService = $bukuKasService;

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->PenarikanTunai = VariantConfig::getModelClass('penarikan_tunai', $this->variant);
            $this->SetorTunai = VariantConfig::getModelClass('setor_tunai', $this->variant);

            return $next($request);
        });
    }

    /**
     * Get tanggal penarikan tunai terakhir untuk penganggaran tertentu
     */
    public function getTanggalPenarikanTunai($penganggaran_id)
    {
        try {
            Log::info('Getting tanggal penarikan for penganggaran:', [VariantConfig::penganggaranFk($this->variant) => $penganggaran_id]);

            // Validasi penganggaran_id
            if (! is_numeric($penganggaran_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'ID penganggaran tidak valid',
                ], 400);
            }

            $penarikanTerakhir = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran_id)
                ->orderBy('tanggal_penarikan', 'desc')
                ->first();

            Log::info('Penarikan terakhir found:', [
                'exists' => ! is_null($penarikanTerakhir),
                'tanggal' => $penarikanTerakhir ? $penarikanTerakhir->tanggal_penarikan : null,
            ]);

            if ($penarikanTerakhir && $penarikanTerakhir->tanggal_penarikan) {
                return response()->json([
                    'success' => true,
                    'tanggal_penarikan' => $penarikanTerakhir->tanggal_penarikan->format('Y-m-d'),
                    'formatted_date' => $penarikanTerakhir->tanggal_penarikan->format('d F Y'),
                    'debug' => [
                        VariantConfig::penganggaranFk($this->variant) => $penganggaran_id,
                        'found' => true,
                    ],
                ]);
            }

            return response()->json([
                'success' => true,
                'tanggal_penarikan' => null,
                'formatted_date' => null,
                'debug' => [
                    VariantConfig::penganggaranFk($this->variant) => $penganggaran_id,
                    'found' => false,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting tanggal penarikan: '.$e->getMessage());
            Log::error('Error trace: '.$e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tanggal penarikan: '.$e->getMessage(),
                'debug' => [
                    VariantConfig::penganggaranFk($this->variant) => $penganggaran_id,
                    'error' => $e->getMessage(),
                ],
            ], 500);
        }
    }

    /**
     * Get data BKP Pembantu untuk tampilan web - METHOD BARU
     */
    public function getBkpPembantuData(Request $request)
    {
        $isArkasMode = app(BkuArkasDisplayService::class)->isArkasMode($request);
        $data = $this->getBkpPembantuDataInternal($request->input('tahun'), $request->input('bulan'), $isArkasMode);

        if (! $data) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan',
            ], 404);
        }

        return response()->json(array_merge(['success' => true], $data));
    }

    /**
     * Generate PDF BKP Pembantu Tunai - VERSI DIPERBAIKI
     */
    /**
     * Generate PDF BKP Pembantu Tunai - VERSI DIPERBAIKI FULL FEATURE
     */
    public function generateBkuPembantuTunaiPdf(Request $request)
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
                // Reuse existing getBkpPembantuData logic but we need the internal data array, not JSON response.
                // Since getBkpPembantuData returns JSON response, we should refactor or call an internal method.
                // For simplicity, let's extract the logic to internal method like BKU Bank.

                $data = $this->getBkpPembantuDataInternal($tahun, $m, $isArkasMode);

                if ($data) {
                    $bulanAngka = $this->convertBulanToNumber($m);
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
                        'formatAkhirBulanLengkapHari' => $this->formatAkhirBulanLengkapHari($tahun, $m),
                        'formatTanggalAkhirBulanLengkap' => $this->formatTanggalAkhirBulanLengkap($tahun, $m),
                    ];
                }
            }

            if (empty($reportData)) {
                return response('Data tidak ditemukan', 404);
            }

            $pdf = Pdf::loadView('laporan.bkp_pembantu_tunai_pdf', [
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

            return $pdf->stream("BKP_Pembantu_Tunai_{$bulan}_{$tahun}.pdf");
        } catch (\Exception $e) {
            Log::error('Error generating BKP Pembantu Tunai PDF: '.$e->getMessage());

            return response('Gagal generate PDF: '.$e->getMessage(), 500);
        }
    }

    /**
     * Generate Excel BKP Pembantu Tunai
     */
    public function generateBkuPembantuTunaiExcel(Request $request)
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
                $data = $this->getBkpPembantuDataInternal($tahun, $m, $isArkasMode);

                if ($data) {
                    $bulanAngka = $this->convertBulanToNumber($m);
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
                        'formatAkhirBulanLengkapHari' => $this->formatAkhirBulanLengkapHari($tahun, $m),
                        'formatTanggalAkhirBulanLengkap' => $this->formatTanggalAkhirBulanLengkap($tahun, $m),
                    ];
                }
            }

            if (empty($reportData)) {
                return response('Data tidak ditemukan', 404);
            }

            return Excel::download(new BkpPembantuTunaiExport($reportData, VariantConfig::title($this->variant)), "BKP_Pembantu_Tunai_{$bulan}_{$tahun}.xlsx");

        } catch (\Exception $e) {
            Log::error('Error generating BKP Pembantu Tunai Excel: '.$e->getMessage());

            return response('Gagal generate Excel: '.$e->getMessage(), 500);
        }
    }

    /**
     * Internal helper specific for logic extraction
     */
    public function getBkpPembantuDataInternal($tahun, $bulan, bool $isArkasMode = false)
    {
        $displayService = app(BkuArkasDisplayService::class);
        $penganggaran = ($this->Penganggaran)::query()->where('tahun_anggaran', $tahun)->first();
        if (! $penganggaran) {
            return null;
        }

        $bulanAngka = $this->convertBulanToNumber($bulan);

        // Reuse the logic from getBkpPembantuData but return array
        // Copying essential parts
        $penarikanTunais = ($this->PenarikanTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_penarikan', $bulanAngka)
            ->whereYear('tanggal_penarikan', $tahun)
            ->orderBy('tanggal_penarikan', 'asc')
            ->get();

        $setorTunais = ($this->SetorTunai)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_setor', $bulanAngka)
            ->whereYear('tanggal_setor', $tahun)
            ->orderBy('tanggal_setor', 'asc')
            ->get();

        $bkuDataTunai = ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
            ->whereMonth('tanggal_transaksi', $bulanAngka)
            ->whereYear('tanggal_transaksi', $tahun)
            ->where('is_bunga_record', false)
            ->where('jenis_transaksi', 'tunai')
            ->with(['kodeKegiatan', 'rekeningBelanja', 'uraianDetails.kodeKegiatan', 'uraianDetails.rekeningBelanja'])
            ->orderBy('tanggal_transaksi', 'asc')
            ->orderBy('id_transaksi', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $pajakSetting = app(RekapPajakSettingService::class);
        $hidePajakTunai = $pajakSetting->isHidePajakBkpTunai();
        $setorDateCol = $pajakSetting->setorPajakDateColumn();
        $setorDateColDaerah = $pajakSetting->setorPajakDaerahDateColumn();

        $bkuPajakPusatDisetorTunai = $hidePajakTunai
            ? collect()
            : ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                ->with(['rekeningBelanja'])
                ->whereMonth($setorDateCol, $bulanAngka)
                ->whereYear($setorDateCol, $tahun)
                ->where('total_pajak', '>', 0)
                ->whereNotNull('ntpn')
                ->whereRaw("TRIM(COALESCE(ntpn, '')) != ''")
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'tunai')
                ->orderBy($setorDateCol, 'asc')
                ->get();

        $bkuPajakDaerahDisetorTunai = $hidePajakTunai
            ? collect()
            : ($this->BukuKasUmum)::query()->where(VariantConfig::penganggaranFk($this->variant), $penganggaran->id)
                ->with(['rekeningBelanja'])
                ->whereMonth($setorDateColDaerah, $bulanAngka)
                ->whereYear($setorDateColDaerah, $tahun)
                ->where('total_pajak_daerah', '>', 0)
                ->whereNotNull('nomor_bukti_lapor_pajak_daerah')
                ->whereRaw("TRIM(COALESCE(nomor_bukti_lapor_pajak_daerah, '')) != ''")
                ->where('is_bunga_record', false)
                ->where('jenis_transaksi', 'tunai')
                ->orderBy($setorDateColDaerah, 'asc')
                ->get();

        $saldoAwalTunai = $this->bukuKasService->hitungSaldoTunaiSebelumBulan($penganggaran->id, $bulanAngka);
        $totalPenerimaan = $saldoAwalTunai + $penarikanTunais->sum('jumlah_penarikan');

        $pajakPenerimaan = 0;
        $pajakPengeluaran = 0;
        $pajakDaerahPenerimaan = 0;
        $pajakDaerahPengeluaran = 0;

        if (! $hidePajakTunai) {
            foreach ($bkuDataTunai as $transaksi) {
                if ($transaksi->total_pajak > 0) {
                    $pajakPenerimaan += $transaksi->total_pajak;
                }
                if ($transaksi->total_pajak_daerah > 0) {
                    $pajakDaerahPenerimaan += $transaksi->total_pajak_daerah;
                }
            }

            foreach ($bkuPajakPusatDisetorTunai as $transaksi) {
                if ($transaksi->total_pajak > 0) {
                    $pajakPengeluaran += $transaksi->total_pajak;
                }
            }

            foreach ($bkuPajakDaerahDisetorTunai as $transaksi) {
                if ($transaksi->total_pajak_daerah > 0) {
                    $pajakDaerahPengeluaran += $transaksi->total_pajak_daerah;
                }
            }
        }

        $totalPenerimaan += $pajakPenerimaan + $pajakDaerahPenerimaan;
        $totalPengeluaran = $setorTunais->sum('jumlah_setor')
            + $bkuDataTunai->sum('total_transaksi_kotor')
            + $pajakPengeluaran + $pajakDaerahPengeluaran;

        $currentSaldo = $totalPenerimaan - $totalPengeluaran;

        $items = [];

        // Hitung total penarikan tunai
        $totalPenarikanTunai = $penarikanTunais->sum('jumlah_penarikan');

        $blockCounter = 100;

        foreach ($penarikanTunais as $p) {
            $items[] = [
                'tanggal' => $p->tanggal_penarikan,
                'uraian' => 'Tarik Tunai',
                'no_bukti' => '',
                'kode_rekening' => '-',
                'penerimaan' => $p->jumlah_penarikan,
                'pengeluaran' => 0,
                'sort_order' => 4,
                'group_id' => 0,
            ];
        }

        foreach ($setorTunais as $s) {
            $items[] = [
                'tanggal' => $s->tanggal_setor,
                'uraian' => 'Setor Tunai',
                'no_bukti' => '',
                'kode_rekening' => '-',
                'penerimaan' => 0,
                'pengeluaran' => $s->jumlah_setor,
                'sort_order' => 5,
                'group_id' => 0,
            ];
        }

        $groupMap = [];
        $rkasMaps = $isArkasMode ? $displayService->loadRkasArkasMaps($this->variant, $penganggaran->id) : null;

        foreach ($bkuDataTunai as $bku) {
            $blockCounter++;
            $groupMap[$bku->id] = $blockCounter;
            $noBukti = $displayService->resolveNoBukti($bku, $isArkasMode);
            $uraianBelanja = $displayService->resolveHeaderUraian($bku, $isArkasMode);

            if ($isArkasMode) {
                $expandedItems = $displayService->expandArkasItems($bku, $rkasMaps);
                foreach ($expandedItems as $expItem) {
                    $items[] = [
                        'tanggal' => $bku->tanggal_transaksi,
                        'uraian' => $expItem['uraian'],
                        'no_bukti' => $noBukti,
                        'kode_rekening' => $expItem['kode_rekening'],
                        'penerimaan' => 0,
                        'pengeluaran' => $expItem['jumlah'],
                        'sort_order' => 10,
                        'group_id' => $blockCounter,
                    ];
                }
            } else {
                $items[] = [
                    'tanggal' => $bku->tanggal_transaksi,
                    'uraian' => $uraianBelanja,
                    'no_bukti' => $noBukti,
                    'kode_rekening' => $bku->rekeningBelanja ? $bku->rekeningBelanja->kode_rekening : '-',
                    'penerimaan' => 0,
                    'pengeluaran' => $bku->total_transaksi_kotor,
                    'sort_order' => 10,
                    'group_id' => $blockCounter,
                ];
            }

            if (! $hidePajakTunai) {
                if ($bku->total_pajak > 0) {
                    $items[] = [
                        'tanggal' => $bku->tanggal_transaksi,
                        'uraian' => trim('Terima Pajak '.$bku->pajak.' '.((float) $bku->persen_pajak).'% '.$uraianBelanja),
                        'no_bukti' => $bku->kode_masa_pajak ?? ($isArkasMode ? $noBukti : null),
                        'kode_rekening' => '-',
                        'penerimaan' => $bku->total_pajak,
                        'pengeluaran' => 0,
                        'sort_order' => 11,
                        'group_id' => $blockCounter,
                    ];
                }
                if ($bku->total_pajak_daerah > 0) {
                    $items[] = [
                        'tanggal' => $bku->tanggal_transaksi,
                        'uraian' => trim('Terima Pajak '.$bku->pajak_daerah.' '.((float) $bku->persen_pajak_daerah).'% '.$uraianBelanja),
                        'no_bukti' => '-',
                        'kode_rekening' => '-',
                        'penerimaan' => $bku->total_pajak_daerah,
                        'pengeluaran' => 0,
                        'sort_order' => 11,
                        'group_id' => $blockCounter,
                    ];
                }
            }
        }

        foreach ($bkuPajakPusatDisetorTunai as $bku) {
            if ($bku->total_pajak <= 0) {
                continue;
            }
            $currentGroupId = $groupMap[$bku->id] ?? null;
            if (! $currentGroupId) {
                $blockCounter++;
                $currentGroupId = $blockCounter;
                $groupMap[$bku->id] = $currentGroupId;
            }
            $uraianBelanja = $displayService->resolveHeaderUraian($bku, $isArkasMode);
            $items[] = [
                'tanggal' => $bku->{$setorDateCol},
                'uraian' => trim('Setor Pajak '.$bku->pajak.' '.((float) $bku->persen_pajak).'%'.' '.$uraianBelanja),
                'no_bukti' => $bku->ntpn,
                'kode_rekening' => '-',
                'penerimaan' => 0,
                'pengeluaran' => $bku->total_pajak,
                'sort_order' => 12,
                'group_id' => $currentGroupId,
            ];
        }

        foreach ($bkuPajakDaerahDisetorTunai as $bku) {
            if ($bku->total_pajak_daerah <= 0) {
                continue;
            }
            $currentGroupId = $groupMap[$bku->id] ?? null;
            if (! $currentGroupId) {
                $blockCounter++;
                $currentGroupId = $blockCounter;
                $groupMap[$bku->id] = $currentGroupId;
            }
            $uraianBelanja = $displayService->resolveHeaderUraian($bku, $isArkasMode);
            $items[] = [
                'tanggal' => $bku->{$setorDateColDaerah},
                'uraian' => trim('Setor Pajak '.($bku->pajak_daerah ?: 'PB1').' '.((float) $bku->persen_pajak_daerah).'%'.' '.$uraianBelanja),
                'no_bukti' => trim((string) ($bku->nomor_bukti_lapor_pajak_daerah ?? '')) ?: '-',
                'kode_rekening' => '-',
                'penerimaan' => 0,
                'pengeluaran' => $bku->total_pajak_daerah,
                'sort_order' => 12,
                'group_id' => $currentGroupId,
            ];
        }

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

        $uraianSaldoAwalTunai = $this->buildUraianSaldoAwalTunai($tahun, $bulanAngka);

        return [
            'items' => $items,
            'data' => [
                'saldoAwalTunai' => $saldoAwalTunai,
                'uraianSaldoAwalTunai' => $uraianSaldoAwalTunai,
                'uraian_saldo_awal_tunai' => $uraianSaldoAwalTunai,
                'totalPenerimaan' => $totalPenerimaan,
                'totalPengeluaran' => $totalPengeluaran,
                'currentSaldo' => $currentSaldo,
                'totalPenarikan' => $totalPenarikanTunai,
            ],
            'sekolah' => [
                'nama_sekolah' => $penganggaran->sekolah->nama_sekolah,
                'npsn' => $penganggaran->sekolah->npsn,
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

    // Helper methods
    private function buildUraianSaldoAwalTunai(int|string $tahun, int $bulanAngka): string
    {
        $bulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        if ($bulanAngka <= 1) {
            $suffix = 'Desember '.((int) $tahun - 1);
        } else {
            $suffix = ($bulanList[$bulanAngka - 1] ?? 'Desember').' '.$tahun;
        }

        return 'Saldo Tunai Bulan '.$suffix;
    }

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

    private function getHariAkhirBulan($tahun, $bulan)
    {
        $tanggalAkhirBulan = $this->getTanggalAkhirBulan($tahun, $bulan);

        return $tanggalAkhirBulan->locale('id')->dayName;
    }

    private function formatAkhirBulanLengkapHari($tahun, $bulan)
    {
        $tanggalAkhirBulan = $this->getTanggalAkhirBulan($tahun, $bulan);

        return $tanggalAkhirBulan->locale('id')->translatedFormat('l, j F Y');
    }

    private function formatAkhirBulanSingkat($tahun, $bulan)
    {
        $tanggalAkhirBulan = $this->getTanggalAkhirBulan($tahun, $bulan);

        return $tanggalAkhirBulan->format('d/m/Y');
    }

    private function formatTanggalAkhirBulanLengkap($tahun, $bulan)
    {
        $tanggalAkhirBulan = $this->getTanggalAkhirBulan($tahun, $bulan);

        return $tanggalAkhirBulan->locale('id')->translatedFormat('j F Y');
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
