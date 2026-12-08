<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
use App\Models\Kwitansi;
use App\Models\KwitansiTemplate;
use App\Models\PelengkapPrintSetting;
use App\Models\SekolahProfile;
use App\Services\KwitansiTemplateService;
use App\Support\PdfHtmlSanitizer;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class KwitansiController extends Controller
{
    protected string $variant;

    protected string $Penganggaran;

    protected string $PenerimaanDana;

    protected string $BukuKasUmum;

    protected string $BukuKasUmumUraianDetail;

    protected string $Kwitansi;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->PenerimaanDana = VariantConfig::getModelClass('penerimaan_dana', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->BukuKasUmumUraianDetail = VariantConfig::getModelClass('bku_uraian_detail', $this->variant);
            $this->Kwitansi = VariantConfig::getModelClass('kwitansi', $this->variant);

            return $next($request);
        });
    }

    public function getTahunAnggaran()
    {
        try {
            $tahunAnggaran = ($this->Penganggaran)::select('id', 'tahun_anggaran')
                ->orderBy('tahun_anggaran', 'desc')
                ->get()
                ->map(function ($penganggaran) {
                    return [
                        'id' => $penganggaran->id,
                        'tahun' => $penganggaran->tahun_anggaran,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $tahunAnggaran,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting tahun anggaran: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tahun anggaran',
            ], 500);
        }
    }

    public function index(Request $request)
    {
        return $this->renderVariant('FiturPelengkap/Kwitansi/Index', [
            'showTokoPenerima' => PelengkapPrintSetting::showTokoPenerimaForKwitansi(),
        ]);
    }

    public function getPrintSettings()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'show_toko_penerima' => PelengkapPrintSetting::showTokoPenerimaForKwitansi(),
            ],
        ]);
    }

    public function savePrintSettings(Request $request)
    {
        $validated = $request->validate([
            'show_toko_penerima' => 'required|boolean',
        ]);

        $enabled = (bool) $validated['show_toko_penerima'];
        PelengkapPrintSetting::updateFlag(PelengkapPrintSetting::COLUMN_KWITANSI, $enabled);

        return response()->json([
            'success' => true,
            'message' => $enabled
                ? 'Nama toko dan penerima pada PDF Kwitansi diaktifkan.'
                : 'Nama toko dan penerima pada PDF Kwitansi dinonaktifkan.',
            'data' => [
                'show_toko_penerima' => $enabled,
            ],
        ]);
    }

    public function search(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');

            // Query dengan filter tahun
            $query = ($this->Kwitansi)::with([
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'bukuKasUmum',
            ]);

            if ($tahun && is_numeric($tahun)) {
                $query->where(VariantConfig::penganggaranFk($this->variant), $tahun);
            } elseif ($tahun && strlen($tahun) == 4) {
                $p = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
                if ($p) {
                    $query->where(VariantConfig::penganggaranFk($this->variant), $p->id);
                }
            }

            // Filter berdasarkan tanggal
            if ($startDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            // Filter pencarian
            if ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereHas('bukuKasUmum', function ($q) use ($search) {
                        $q->where('uraian', 'ILIKE', "%{$search}%")
                            ->orWhere('uraian_opsional', 'ILIKE', "%{$search}%");
                    })
                        ->orWhereHas('rekeningBelanja', function ($q) use ($search) {
                            $q->where('kode_rekening', 'ILIKE', "%{$search}%");
                        });
                });
            }

            $kwitansis = $query->latest()->paginate(10);

            // Format data untuk response JSON
            $formattedKwitansis = $kwitansis->map(function ($kwitansi, $index) use ($kwitansis) {
                $number = ($kwitansis->currentPage() - 1) * $kwitansis->perPage() + $index + 1;

                return [
                    'id' => $kwitansi->id,
                    'number' => $number,
                    'kode_rekening' => $kwitansi->rekeningBelanja->kode_rekening ?? '-',
                    'uraian' => $kwitansi->bukuKasUmum->uraian_opsional ?? $kwitansi->bukuKasUmum->uraian,
                    'tanggal' => Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->format('d/m/Y'),
                    'jumlah' => 'Rp '.number_format($kwitansi->bukuKasUmum->total_transaksi_kotor, 0, ',', '.'),
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'kwitansi.preview'), $kwitansi->id),
                    'preview_url_2' => route(VariantConfig::routeName($this->variant, 'kwitansi.preview2'), $kwitansi->id),
                    'preview_url_3' => route(VariantConfig::routeName($this->variant, 'kwitansi.preview3'), $kwitansi->id),
                    'preview_url_4' => route(VariantConfig::routeName($this->variant, 'kwitansi.preview4'), $kwitansi->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'kwitansi.pdf'), $kwitansi->id),
                    'pdf_url_2' => route(VariantConfig::routeName($this->variant, 'kwitansi.pdf2'), $kwitansi->id),
                    'pdf_url_3' => route(VariantConfig::routeName($this->variant, 'kwitansi.pdf3'), $kwitansi->id),
                    'pdf_url_4' => route(VariantConfig::routeName($this->variant, 'kwitansi.pdf4'), $kwitansi->id),
                    'delete_data' => [
                        'id' => $kwitansi->id,
                        'uraian' => $kwitansi->bukuKasUmum->uraian_opsional ?? $kwitansi->bukuKasUmum->uraian,
                    ],
                ];
            });

            $filterInfo = [
                'search' => $search,
                'tahun' => $tahun,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'has_filters' => $search || $tahun || $startDate || $endDate,
            ];

            return response()->json([
                'success' => true,
                'data' => $formattedKwitansis,
                'total' => $kwitansis->total(),
                'search_term' => $search,
                'selected_tahun' => $tahun,
                'filter_info' => $filterInfo,
                'pagination' => [
                    'current_page' => $kwitansis->currentPage(),
                    'last_page' => $kwitansis->lastPage(),
                    'per_page' => $kwitansis->perPage(),
                    'total' => $kwitansis->total(),
                    'has_more' => $kwitansis->hasMorePages(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari data',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function create()
    {
        return redirect()->route('kwitansi.index');
    }

    public function store(Request $request)
    {
        try {
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $detailFk = VariantConfig::bkuUraianDetailFk($this->variant);
            $detailTable = (new $this->BukuKasUmumUraianDetail)->getTable();
            $detailIdInput = $request->input($detailFk) ?? $request->input('bku_uraian_detail_id');
            $request->merge([$detailFk => $detailIdInput]);

            $validated = $request->validate([
                $bkuFk => 'required|exists:'.(new $this->BukuKasUmum)->getTable().',id',
                $detailFk => 'required|exists:'.$detailTable.',id',
            ]);

            $bukuKasUmum = ($this->BukuKasUmum)::with(['penganggaran.sekolah', 'kodeKegiatan', 'rekeningBelanja'])->find($validated[$bkuFk]);
            $bkuUraianDetail = ($this->BukuKasUmumUraianDetail)::find($validated[$detailFk]);

            $existingKwitansi = ($this->Kwitansi)::where($detailFk, $validated[$detailFk])->first();

            if ($existingKwitansi) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kwitansi untuk detail uraian ini sudah ada',
                ], 422);
            }

            $penerimaanDana = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $bukuKasUmum->{VariantConfig::penganggaranFk($this->variant)})
                ->orderBy('is_dana_lainnya', 'asc')
                ->orderBy('id', 'asc')
                ->first();

            if (! $penerimaanDana) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data penerimaan dana tidak ditemukan untuk penganggaran ini',
                ], 404);
            }

            $sekolahId = $bukuKasUmum->penganggaran->sekolah_id;

            if (! $sekolahId) {
                $sekolah = SekolahProfile::first();
                if ($sekolah) {
                    $sekolahId = $sekolah->id;
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data sekolah tidak ditemukan',
                    ], 404);
                }
            }

            $kwitansi = new ($this->Kwitansi);
            $kwitansi->sekolah_id = $sekolahId;
            $kwitansi->{VariantConfig::penganggaranFk($this->variant)} = $bukuKasUmum->{VariantConfig::penganggaranFk($this->variant)};
            $kwitansi->kode_kegiatan_id = $bukuKasUmum->kode_kegiatan_id;
            $kwitansi->kode_rekening_id = $bukuKasUmum->rekening_belanja_id;
            $kwitansi->{VariantConfig::penerimaanDanaFk($this->variant)} = $penerimaanDana->id;
            $kwitansi->{VariantConfig::bkuFk($this->variant)} = $bukuKasUmum->id;
            $kwitansi->{VariantConfig::bkuUraianDetailFk($this->variant)} = $bkuUraianDetail->id;
            $kwitansi->save();

            return response()->json([
                'success' => true,
                'message' => 'Kwitansi berhasil dibuat!',
                'data' => $kwitansi,
            ]);
        } catch (\Exception $e) {
            Log::error('Error creating kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat kwitansi: '.$e->getMessage(),
            ], 500);
        }
    }

    public function show(Kwitansi $kwitansi)
    {
        // unused
    }

    private function calculateTotalFromUraianDetails($bukuKasUmum)
    {
        $total = 0;
        if ($bukuKasUmum->uraianDetails && $bukuKasUmum->uraianDetails->count() > 0) {
            $total = $bukuKasUmum->uraianDetails->sum('jumlah');
        }

        return $total > 0 ? $total : ($bukuKasUmum->total_transaksi_kotor ?? 0);
    }

    private function parseKodeKegiatan($kodeKegiatan)
    {
        $defaultProgram = '-';
        $defaultSubProgram = '-';
        $defaultUraian = '-';

        if (! $kodeKegiatan) {
            return [
                'kode_full' => '06.05.01',
                'kode_program' => '06',
                'kode_sub_program' => '06.05',
                'kode_uraian' => '06.05.01',
                'program' => $defaultProgram,
                'sub_program' => $defaultSubProgram,
                'uraian' => $defaultUraian,
            ];
        }

        $kode = $kodeKegiatan->kode ?? '-';
        $kodeParts = explode('.', $kode);
        $kodeProgram = $kodeParts[0] ?? '-';
        $kodeSubProgram = ($kodeParts[0] ?? '-').'.'.($kodeParts[1] ?? '-');
        $kodeUraian = $kode;

        return [
            'kode_full' => $kode,
            'kode_program' => $kodeProgram,
            'kode_sub_program' => $kodeSubProgram,
            'kode_uraian' => $kodeUraian,
            'program' => $kodeKegiatan->program ?? $defaultProgram,
            'sub_program' => $kodeKegiatan->sub_program ?? $defaultSubProgram,
            'uraian' => $kodeKegiatan->uraian ?? $defaultUraian,
        ];
    }

    public function generatePdf($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);

            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);

            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters (Need to use global request() helper or inject Request)
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_pdf', $data, $paperSize, $orientation);

            $filename = $this->buildKwitansiUraianFilename('Kwitansi', $kwitansi);

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error generating kwitansi PDF: '.$e->getMessage());

            return redirect()->route('kwitansi.index')->with('error', 'Gagal generate PDF: '.$e->getMessage());
        }
    }

    public function downloadAll(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');

            $query = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ]);

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            if ($startDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            if ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereHas('bukuKasUmum', function ($q) use ($search) {
                        $q->where('uraian', 'ILIKE', "%{$search}%")
                            ->orWhere('uraian_opsional', 'ILIKE', "%{$search}%");
                    })
                        ->orWhereHas('rekeningBelanja', function ($q) use ($search) {
                            $q->where('kode_rekening', 'ILIKE', "%{$search}%");
                        });
                });
            }

            $kwitansis = $query->latest()->get();

            if ($kwitansis->isEmpty()) {
                return redirect()->route('kwitansi.index')
                    ->with('error', 'Tidak ada data kwitansi untuk diunduh dengan filter yang dipilih');
            }

            $kwitansiData = [];
            foreach ($kwitansis as $kwitansi) {
                $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
                $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
                $jumlahUang = $this->convertToText($totalAmount);
                $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

                // Calculate Tahap Roman for each
                $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
                $tahap = $bulan <= 6 ? 'THP-I' : 'THP-II';

                $kwitansiData[] = [
                    'kwitansi' => $kwitansi,
                    'parsedKode' => $parsedKode,
                    'jumlahUangText' => $jumlahUang,
                    'totalAmount' => $totalAmount,
                    'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                    'pajakData' => $pajakData,
                    'sekolah' => $kwitansi->sekolah,
                    'tahapRoman' => $tahap,
                ];
            }

            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansis' => $kwitansiData,
                'totalKwitansi' => $kwitansis->count(),
                'tanggalDownload' => now()->format('d/m/Y H:i'),
                'fontSize' => $fontSize,
                'filterInfo' => [
                    'search' => $search,
                    'tahun' => $tahun,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'has_filter' => $search || $tahun || $startDate || $endDate,
                ],
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.download_all_pdf', $data, $paperSize, $orientation);

            $filename = $this->generateDownloadFilename($search, $tahun, $startDate, $endDate, $kwitansis->count());

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error downloading all kwitansi: '.$e->getMessage());

            return redirect()->route('kwitansi.index')
                ->with('error', 'Gagal mengunduh semua kwitansi: '.$e->getMessage());
        }
    }

    private function generateDownloadFilename($search, $tahun, $startDate, $endDate, $count)
    {
        $baseName = 'Kwitansi';
        $parts = [];
        $parts[] = $count.'data';

        if ($tahun) {
            $tahunSelect = ($this->Penganggaran)::find($tahun);
            if ($tahunSelect) {
                $parts[] = 'Tahun_'.$tahunSelect->tahun_anggaran;
            }
        }

        if ($startDate && $endDate) {
            $start = Carbon::parse($startDate)->format('d-m-Y');
            $end = Carbon::parse($endDate)->format('d-m-Y');
            $parts[] = $start.'_sd_'.$end;
        } elseif ($startDate) {
            $parts[] = 'dari_'.Carbon::parse($startDate)->format('d-m-Y');
        } elseif ($endDate) {
            $parts[] = 'sampai_'.Carbon::parse($endDate)->format('d-m-Y');
        }

        $parts[] = now()->format('Y-m-d_H-i-s');
        $filename = $baseName.'_'.implode('_', $parts).'.pdf';

        return preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    }

    private function klasifikasiPajak($bukuKasUmum, $totalAmount = 0)
    {
        $pajakName = strtolower($bukuKasUmum->pajak ?? '');
        $pajakDaerahName = strtolower($bukuKasUmum->pajak_daerah ?? '');

        $pajakData = [
            'ppn' => 0,
            'pph' => 0,
            'pb1' => 0,
        ];

        if ($bukuKasUmum->total_pajak > 0) {
            if (strpos($pajakName, 'pph') !== false) {
                $pajakData['pph'] = $bukuKasUmum->total_pajak;
            } elseif (strpos($pajakName, 'ppn') !== false) {
                $pajakData['ppn'] = $bukuKasUmum->total_pajak;
            } else {
                $pajakData['ppn'] = $bukuKasUmum->total_pajak;
            }
        }

        if ($bukuKasUmum->total_pajak_daerah > 0) {
            $pajakData['pb1'] = $bukuKasUmum->total_pajak_daerah;
        }

        if ($bukuKasUmum->total_pajak == 0 && $bukuKasUmum->pajak) {
            $pajakValue = $this->extractPajakValueFromName($bukuKasUmum->pajak, $totalAmount);
            if ($pajakValue > 0) {
                if (strpos($pajakName, 'pph') !== false) {
                    $pajakData['pph'] = $pajakValue;
                } else {
                    $pajakData['ppn'] = $pajakValue;
                }
            }
        }

        return $pajakData;
    }

    private function extractPajakValueFromName($pajakName, $totalAmount = 0)
    {
        // Hilangkan kata-kata yang mengandung angka pasal/jenis pajak (misal "pph 21", "pasal 22", "pb1")
        $cleanName = preg_replace('/(?:pph|pasal|pb)\s*\d+/i', '', $pajakName);

        // Cari persentase terlebih dahulu (misal "10%", "5.5%", "0%")
        if (preg_match('/(\d+(?:\.\d+)?)\s*%/', $cleanName, $percentMatches)) {
            $percentage = (float) $percentMatches[1];

            return ($percentage / 100) * $totalAmount;
        }

        // Hilangkan titik atau koma yang biasa dipakai untuk ribuan/desimal agar bisa diconvert ke float utuh
        $cleanName = str_replace(['.', ','], '', $cleanName);

        // Ambil angka yang tersisa sebagai nominal uang
        preg_match_all('/\d+/', $cleanName, $matches);

        if (! empty($matches[0])) {
            // Cari angka terbesar dari semua angka yang tersisa sebagai asumsi nominal uang
            $maxVal = 0;
            foreach ($matches[0] as $match) {
                if ((float) $match > $maxVal) {
                    $maxVal = (float) $match;
                }
            }

            return $maxVal;
        }

        return 0;
    }

    public function previewPdf($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);
            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_pdf', $data, $paperSize, $orientation);

            return $pdf->stream('Kwitansi_Preview_'.$kwitansi->id.'.pdf', [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating preview PDF for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal generate preview PDF: '.$e->getMessage(),
            ], 500);
        }
    }

    public function generatePdf2($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);

            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);

            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters (Need to use global request() helper or inject Request)
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_dua_pdf', $data, $paperSize, $orientation);

            $filename = $this->buildKwitansiUraianFilename('Kwitansi', $kwitansi);

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error generating kwitansi PDF: '.$e->getMessage());

            return redirect()->route('kwitansi.index')->with('error', 'Gagal generate PDF: '.$e->getMessage());
        }
    }

    public function downloadAll2(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');

            $query = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ]);

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            if ($startDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            if ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereHas('bukuKasUmum', function ($q) use ($search) {
                        $q->where('uraian', 'ILIKE', "%{$search}%")
                            ->orWhere('uraian_opsional', 'ILIKE', "%{$search}%");
                    })
                        ->orWhereHas('rekeningBelanja', function ($q) use ($search) {
                            $q->where('kode_rekening', 'ILIKE', "%{$search}%");
                        });
                });
            }

            $kwitansis = $query->latest()->get();

            if ($kwitansis->isEmpty()) {
                return redirect()->route('kwitansi.index')
                    ->with('error', 'Tidak ada data kwitansi untuk diunduh dengan filter yang dipilih');
            }

            $kwitansiData = [];
            foreach ($kwitansis as $kwitansi) {
                $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
                $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
                $jumlahUang = $this->convertToText($totalAmount);
                $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

                // Calculate Tahap Roman for each
                $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
                $tahap = $bulan <= 6 ? 'THP-I' : 'THP-II';

                $kwitansiData[] = [
                    'kwitansi' => $kwitansi,
                    'parsedKode' => $parsedKode,
                    'jumlahUangText' => $jumlahUang,
                    'totalAmount' => $totalAmount,
                    'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                    'pajakData' => $pajakData,
                    'sekolah' => $kwitansi->sekolah,
                    'tahapRoman' => $tahap,
                ];
            }

            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansis' => $kwitansiData,
                'totalKwitansi' => $kwitansis->count(),
                'tanggalDownload' => now()->format('d/m/Y H:i'),
                'fontSize' => $fontSize,
                'filterInfo' => [
                    'search' => $search,
                    'tahun' => $tahun,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'has_filter' => $search || $tahun || $startDate || $endDate,
                ],
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.download_all_dua_pdf', $data, $paperSize, $orientation);

            $filename = $this->generateDownloadFilename($search, $tahun, $startDate, $endDate, $kwitansis->count());

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error downloading all kwitansi: '.$e->getMessage());

            return redirect()->route('kwitansi.index')
                ->with('error', 'Gagal mengunduh semua kwitansi: '.$e->getMessage());
        }
    }

    public function previewPdf2($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);
            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_dua_pdf', $data, $paperSize, $orientation);

            return $pdf->stream('Kwitansi_Preview_'.$kwitansi->id.'.pdf', [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating preview PDF for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal generate preview PDF: '.$e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with(['bukuKasUmum'])->find($id);

            if (! $kwitansi) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kwitansi tidak ditemukan',
                ], 404);
            }

            $uraian = $kwitansi->bukuKasUmum->uraian_opsional ?? $kwitansi->bukuKasUmum->uraian;
            $kwitansi->delete();

            return response()->json([
                'success' => true,
                'message' => "Kwitansi untuk '{$uraian}' berhasil dihapus!",
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus kwitansi: '.$e->getMessage(),
            ], 500);
        }
    }

    public function checkAvailableData(Request $request)
    {
        try {
            $tahun = $request->input('tahun');

            $query = ($this->BukuKasUmum)::whereDoesntHave('kwitansi')
                ->where('is_bunga_record', false);

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            $availableCount = $query->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'available_count' => $availableCount,
                    'pending_count' => 0,
                    'failed_count' => 0,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error checking available data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function generateBatch(Request $request)
    {
        try {
            $limit = $request->input('limit', 20);
            $offset = $request->input('offset', 0); // Add offset support
            $tahun = $request->input('tahun');

            if ($limit > 100) {
                $limit = 100;
            }

            Log::info("Starting batch generation chunk with limit {$limit} offset {$offset}");

            $query = ($this->BukuKasUmum)::with([
                'penganggaran.sekolah',
                'kodeKegiatan',
                'rekeningBelanja',
                'uraianDetails',
            ])
                ->whereDoesntHave('kwitansi')
                ->where('is_bunga_record', false)
                ->orderBy('id');

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            $totalWithoutKwitansi = $query->count(); // Count total matching query

            // Get only the chunk with offset
            $bukuKasUmums = $query
                ->offset($offset)
                ->limit($limit)
                ->get();

            $success = 0;
            $failed = 0;

            // Removed global transaction to allow partial success
            foreach ($bukuKasUmums as $bukuKasUmum) {
                $result = $this->processSingleItem($bukuKasUmum);

                if ($result['status'] === 'success') {
                    $success++;
                } else {
                    $failed++;
                    // Log failure reason
                    Log::warning("Failed to generate kwitansi for BKU ID {$bukuKasUmum->id}: {$result['message']}");
                }
            }

            return response()->json([
                'success' => true,
                'message' => "Proses chunk selesai. Berhasil: {$success}, Gagal: {$failed}",
                'data' => [
                    'processed' => $bukuKasUmums->count(),
                    'success' => $success,
                    'failed' => $failed,
                    'remaining' => $totalWithoutKwitansi, // Just for info
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error in generateBatch: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat proses generate: '.$e->getMessage(),
            ], 500);
        }
    }

    private function processSingleItem($bukuKasUmum)
    {
        $itemResult = [
            VariantConfig::bkuFk($this->variant) => $bukuKasUmum->id,
            'kode_rekening' => $bukuKasUmum->rekeningBelanja->kode_rekening ?? '-',
            'uraian' => $bukuKasUmum->uraian_opsional ?? $bukuKasUmum->uraian,
            'status' => 'pending',
            'message' => '',
        ];

        try {
            $existingKwitansi = ($this->Kwitansi)::where(VariantConfig::bkuFk($this->variant), $bukuKasUmum->id)->first();

            if (! $existingKwitansi) {
                $penerimaanDana = ($this->PenerimaanDana)::where(VariantConfig::penganggaranFk($this->variant), $bukuKasUmum->{VariantConfig::penganggaranFk($this->variant)})
                    ->orderBy('is_dana_lainnya', 'asc')
                    ->orderBy('id', 'asc')
                    ->first();

                if ($penerimaanDana) {
                    $sekolahId = $bukuKasUmum->penganggaran->sekolah_id;
                    if (! $sekolahId) {
                        $sekolah = SekolahProfile::first();
                        $sekolahId = $sekolah->id ?? null;
                    }

                    // Validation for kode_rekening_id (using rekening_belanja_id from BKU)
                    if (is_null($bukuKasUmum->rekening_belanja_id)) {
                        $itemResult['status'] = 'failed';
                        $itemResult['message'] = 'Kode Rekening ID tidak ditemukan (null), pastikan BKU memiliki rekening belanja.';

                        return $itemResult;
                    }

                    if ($sekolahId) {
                        $bkuUraianDetail = $bukuKasUmum->uraianDetails->first();

                        if ($bkuUraianDetail) {
                            $kwitansi = new ($this->Kwitansi);
                            $kwitansi->sekolah_id = $sekolahId;
                            $kwitansi->{VariantConfig::penganggaranFk($this->variant)} = $bukuKasUmum->{VariantConfig::penganggaranFk($this->variant)};
                            $kwitansi->kode_kegiatan_id = $bukuKasUmum->kode_kegiatan_id;
                            $kwitansi->kode_rekening_id = $bukuKasUmum->rekening_belanja_id; // Map from BKU's rekening_belanja_id
                            $kwitansi->{VariantConfig::penerimaanDanaFk($this->variant)} = $penerimaanDana->id;
                            $kwitansi->{VariantConfig::bkuFk($this->variant)} = $bukuKasUmum->id;
                            // Make sure 'bku_uraian_detail_id' matches migration
                            $kwitansi->{VariantConfig::bkuUraianDetailFk($this->variant)} = $bkuUraianDetail->id;
                            $kwitansi->save();
                            $itemResult['status'] = 'success';
                            $itemResult['message'] = 'Kwitansi berhasil dibuat';
                        } else {
                            $itemResult['status'] = 'failed';
                            $itemResult['message'] = 'Tidak ada detail uraian';
                        }
                    } else {
                        $itemResult['status'] = 'failed';
                        $itemResult['message'] = 'ID Sekolah tidak ditemukan';
                    }
                } else {
                    $itemResult['status'] = 'failed';
                    $itemResult['message'] = 'Data penerimaan dana tidak ditemukan';
                }
            } else {
                $itemResult['status'] = 'skipped';
                $itemResult['message'] = 'Kwitansi sudah ada';
            }
        } catch (\Exception $e) {
            $itemResult['status'] = 'error';
            $itemResult['message'] = 'Error: '.$e->getMessage();
        }

        return $itemResult;
    }

    public function deleteAll(Request $request)
    {
        try {

            $totalKwitansi = ($this->Kwitansi)::count();

            if ($totalKwitansi === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data kwitansi yang dapat dihapus',
                ], 404);
            }

            $deletedCount = ($this->Kwitansi)::query()->delete();

            return response()->json([
                'success' => true,
                'message' => "Berhasil menghapus {$deletedCount} data kwitansi",
                'data' => [
                    'deleted_count' => $deletedCount,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting all kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus semua data kwitansi: '.$e->getMessage(),
            ], 500);
        }
    }

    public function debugDataCount()
    {
        try {
            $totalBukuKasUmum = ($this->BukuKasUmum)::where('is_bunga_record', false)->count();
            $totalWithoutKwitansi = ($this->BukuKasUmum)::whereDoesntHave('kwitansi')
                ->where('is_bunga_record', false)
                ->count();
            $totalWithKwitansi = ($this->BukuKasUmum)::whereHas('kwitansi')
                ->where('is_bunga_record', false)
                ->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_buku_kas_umum' => $totalBukuKasUmum,
                    'without_kwitansi' => $totalWithoutKwitansi,
                    'with_kwitansi' => $totalWithKwitansi,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error in debugDataCount: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function convertToText($number)
    {
        $number = (int) $number;
        $units = ['', 'ribu', 'juta', 'miliar', 'triliun'];
        $words = [];

        if ($number == 0) {
            return 'nol Rupiah';
        }

        $unitIndex = 0;
        while ($number > 0) {
            $chunk = $number % 1000;
            if ($chunk != 0) {
                $chunkWords = $this->convertChunk($chunk);
                if ($unitIndex > 0) {
                    $chunkWords .= ' '.$units[$unitIndex];
                }
                array_unshift($words, $chunkWords);
            }
            $number = floor($number / 1000);
            $unitIndex++;
        }

        $result = implode(' ', $words).' Rupiah';

        return ucfirst(strtolower($result));
    }

    private function convertChunk($number)
    {
        $ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
        $tens = ['', '', 'dua puluh', 'tiga puluh', 'empat puluh', 'lima puluh', 'enam puluh', 'tujuh puluh', 'delapan puluh', 'sembilan puluh'];
        $teens = ['sepuluh', 'sebelas', 'dua belas', 'tiga belas', 'empat belas', 'lima belas', 'enam belas', 'tujuh belas', 'delapan belas', 'sembilan belas'];

        $words = [];
        $hundreds = floor($number / 100);
        if ($hundreds > 0) {
            if ($hundreds == 1) {
                $words[] = 'seratus';
            } else {
                $words[] = $ones[$hundreds].' ratus';
            }
            $number %= 100;
        }

        if ($number >= 10 && $number <= 19) {
            $words[] = $teens[$number - 10];
        } else {
            $tensDigit = floor($number / 10);
            $onesDigit = $number % 10;
            if ($tensDigit > 0) {
                $words[] = $tens[$tensDigit];
            }
            if ($onesDigit > 0) {
                $words[] = $ones[$onesDigit];
            }
        }

        return implode(' ', $words);
    }

    private function formatTanggalLunas($tanggal)
    {
        $bulanIndonesia = [
            'January' => 'Januari',
            'February' => 'Februari',
            'March' => 'Maret',
            'April' => 'April',
            'May' => 'Mei',
            'June' => 'Juni',
            'July' => 'Juli',
            'August' => 'Agustus',
            'September' => 'September',
            'October' => 'Oktober',
            'November' => 'November',
            'December' => 'Desember',
        ];

        $tanggalObj = Carbon::parse($tanggal);
        $bulan = $bulanIndonesia[$tanggalObj->format('F')] ?? $tanggalObj->format('F');

        return "Lunas Bayar, {$tanggalObj->format('d')} {$bulan} {$tanggalObj->format('Y')}";
    }

    public function generatePdf3($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);

            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);

            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_tiga_pdf', $data, $paperSize, $orientation);

            $filename = $this->buildKwitansiUraianFilename('Kwitansi_BOSP', $kwitansi);

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error generating kwitansi PDF: '.$e->getMessage());

            return redirect()->route('kwitansi.index')->with('error', 'Gagal generate PDF: '.$e->getMessage());
        }
    }

    public function downloadAll3(Request $request)
    {
        try {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '300');

            $query = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($q) {
                    $q->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ]);

            $search = $request->input('search');
            $tahun = $request->input('tahun');
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');

            if ($search) {
                $query->whereHas('bukuKasUmum', function ($q) use ($search) {
                    $q->where('uraian', 'like', '%'.$search.'%')
                        ->orWhere('uraian_opsional', 'like', '%'.$search.'%');
                })->orWhereHas('rekeningBelanja', function ($q) use ($search) {
                    $q->where('kode_rekening', 'like', '%'.$search.'%')
                        ->orWhere('rincian_objek', 'like', '%'.$search.'%');
                });
            }

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            if ($startDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            $kwitansis = $query->get();

            if ($kwitansis->isEmpty()) {
                return redirect()->route('kwitansi.index')->with('error', 'Tidak ada data kwitansi untuk diunduh dengan filter tersebut.');
            }

            $processedData = [];
            foreach ($kwitansis as $kwitansi) {
                $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
                $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
                $jumlahUang = $this->convertToText($totalAmount);
                $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

                // Calculate Tahap Roman
                $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
                $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

                $processedData[] = [
                    'kwitansi' => $kwitansi,
                    'parsedKode' => $parsedKode,
                    'jumlahUangText' => $jumlahUang,
                    'totalAmount' => $totalAmount,
                    'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                    'pajakData' => $pajakData,
                    'sekolah' => $kwitansi->sekolah,
                    'tahapRoman' => $tahapRoman,
                ];
            }

            $paperSize = $request->input('paper_size', 'Folio');
            $fontSize = $request->input('font_size', '11pt');
            $orientation = $request->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansis' => $processedData,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_tiga_pdf_all', $data, $paperSize, $orientation);

            $filename = 'Kwitansi_BOSP_All_'.date('Ymd_His').'.pdf';

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error downloading all kwitansi 3: '.$e->getMessage());

            return redirect()->route('kwitansi.index')
                ->with('error', 'Gagal mengunduh semua kwitansi: '.$e->getMessage());
        }
    }

    public function previewPdf3($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);
            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_tiga_pdf', $data, $paperSize, $orientation);

            $output = $pdf->output();

            return response($output, 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="preview_3.pdf"');

        } catch (\Exception $e) {
            Log::error('Error generating preview PDF 3: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal generate preview PDF: '.$e->getMessage(),
            ], 500);
        }
    }

    public function generatePdf4($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);

            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);

            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_empat_pdf', $data, $paperSize, $orientation);

            $filename = $this->buildKwitansiUraianFilename('Kwitansi_Format_4', $kwitansi);

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error generating kwitansi PDF 4: '.$e->getMessage());

            return redirect()->route('kwitansi.index')->with('error', 'Gagal generate PDF: '.$e->getMessage());
        }
    }

    public function downloadAll4(Request $request)
    {
        try {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '300');

            $query = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($q) {
                    $q->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ]);

            $search = $request->input('search');
            $tahun = $request->input('tahun');
            $startDate = $request->input('start_date');
            $endDate = $request->input('end_date');

            if ($search) {
                $query->whereHas('bukuKasUmum', function ($q) use ($search) {
                    $q->where('uraian', 'like', '%'.$search.'%')
                        ->orWhere('uraian_opsional', 'like', '%'.$search.'%');
                })->orWhereHas('rekeningBelanja', function ($q) use ($search) {
                    $q->where('kode_rekening', 'like', '%'.$search.'%')
                        ->orWhere('rincian_objek', 'like', '%'.$search.'%');
                });
            }

            if ($tahun) {
                $this->applyTahunFilter($query, $tahun);
            }

            if ($startDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            $kwitansis = $query->get();

            if ($kwitansis->isEmpty()) {
                return redirect()->route('kwitansi.index')->with('error', 'Tidak ada data kwitansi untuk diunduh dengan filter tersebut.');
            }

            $processedData = [];
            foreach ($kwitansis as $kwitansi) {
                $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
                $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
                $jumlahUang = $this->convertToText($totalAmount);
                $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

                // Calculate Tahap Roman
                $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
                $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

                $processedData[] = [
                    'kwitansi' => $kwitansi,
                    'parsedKode' => $parsedKode,
                    'jumlahUangText' => $jumlahUang,
                    'totalAmount' => $totalAmount,
                    'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                    'pajakData' => $pajakData,
                    'sekolah' => $kwitansi->sekolah,
                    'tahapRoman' => $tahapRoman,
                ];
            }

            $paperSize = $request->input('paper_size', 'Folio');
            $fontSize = $request->input('font_size', '11pt');
            $orientation = $request->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansis' => $processedData,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_empat_pdf_all', $data, $paperSize, $orientation);

            $filename = 'Kwitansi_Format_4_All_'.date('Ymd_His').'.pdf';

            return $pdf->stream($filename);
        } catch (\Exception $e) {
            Log::error('Error downloading all kwitansi 4: '.$e->getMessage());

            return redirect()->route('kwitansi.index')
                ->with('error', 'Gagal mengunduh semua kwitansi: '.$e->getMessage());
        }
    }

    public function previewPdf4($id)
    {
        try {
            $kwitansi = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($query) {
                    $query->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ])->findOrFail($id);

            $parsedKode = $this->parseKodeKegiatan($kwitansi->kodeKegiatan);
            $totalAmount = $this->calculateTotalFromUraianDetails($kwitansi->bukuKasUmum);
            $jumlahUang = $this->convertToText($totalAmount);
            $pajakData = $this->klasifikasiPajak($kwitansi->bukuKasUmum, $totalAmount);

            // Calculate Tahap Roman
            $bulan = Carbon::parse($kwitansi->bukuKasUmum->tanggal_transaksi)->month;
            $tahapRoman = $bulan <= 6 ? 'THP-I' : 'THP-II';

            // Get Request Parameters
            $paperSize = request()->input('paper_size', 'Folio');
            $fontSize = request()->input('font_size', '11pt');
            $orientation = request()->input('orientation', 'portrait');

            $data = [
                'sumberDana' => VariantConfig::title($this->variant),
                'kwitansi' => $kwitansi,
                'parsedKode' => $parsedKode,
                'jumlahUangText' => $jumlahUang,
                'totalAmount' => $totalAmount,
                'tanggalLunas' => $this->formatTanggalLunas($kwitansi->bukuKasUmum->tanggal_transaksi),
                'pajakData' => $pajakData,
                'sekolah' => $kwitansi->sekolah,
                'tahapRoman' => $tahapRoman,
                'fontSize' => $fontSize,
            ];

            $pdf = $this->loadSanitizedPdf('pelengkap.kwitansi_empat_pdf', $data, $paperSize, $orientation);

            $output = $pdf->output();

            return response($output, 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="preview_4.pdf"');

        } catch (\Exception $e) {
            Log::error('Error generating preview PDF 4: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal generate preview PDF: '.$e->getMessage(),
            ], 500);
        }
    }

    public function previewCustomPdf($id, KwitansiTemplate $template, KwitansiTemplateService $templateService)
    {
        return $this->streamCustomPdf($id, $template, $templateService, true);
    }

    public function generateCustomPdf($id, KwitansiTemplate $template, KwitansiTemplateService $templateService)
    {
        return $this->streamCustomPdf($id, $template, $templateService, false);
    }

    public function generateCustomDocx($id, KwitansiTemplate $template, KwitansiTemplateService $templateService)
    {
        try {
            $kwitansi = $this->loadKwitansiForCustom($id);
            $docxPath = $templateService->compileSingleDocx($template, $kwitansi, $this->variant);
            $filename = $this->buildCustomSingleFilename($template, $kwitansi, 'docx');

            return response()
                ->download(
                    $docxPath,
                    $filename,
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
                )
                ->deleteFileAfterSend(true);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kwitansi tidak ditemukan.',
            ], 404);
        } catch (KwitansiTemplateException $e) {
            Log::warning('Error generating custom kwitansi DOCX for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error generating custom kwitansi DOCX for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat membuat dokumen DOCX kwitansi.',
            ], 500);
        }
    }

    public function downloadAllCustom(Request $request, KwitansiTemplate $template, KwitansiTemplateService $templateService)
    {
        $output = strtolower((string) $request->input('output', 'docx'));
        if (! in_array($output, ['docx', 'pdf'], true)) {
            $output = 'docx';
        }

        if ($output === 'pdf' && ! $templateService->isLibreOfficeAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'LibreOffice tidak ditemukan di sistem. Gunakan opsi unduh DOCX Gabungan atau pastikan LibreOffice portable/sistem tersedia.',
            ], 422);
        }

        try {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '300');

            $search = trim((string) $request->input('search', ''));
            $tahun = trim((string) $request->input('tahun', ''));
            $startDate = trim((string) $request->input('start_date', ''));
            $endDate = trim((string) $request->input('end_date', ''));

            $query = ($this->Kwitansi)::with([
                'sekolah',
                'penganggaran',
                'kodeKegiatan',
                'rekeningBelanja',
                'penerimaanDana',
                'bukuKasUmum' => function ($q) {
                    $q->with(['uraianDetails']);
                },
                'bkuUraianDetail',
            ]);

            if ($tahun !== '' && ctype_digit($tahun)) {
                $tahunInt = (int) $tahun;
                if (strlen($tahun) === 4 && $tahunInt >= 2000 && $tahunInt <= 2100) {
                    $query->whereHas('penganggaran', function ($pq) use ($tahunInt) {
                        $pq->where('tahun_anggaran', $tahunInt);
                    });
                } else {
                    $query->where(VariantConfig::penganggaranFk($this->variant), $tahunInt);
                }
            }

            if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
                $query->whereHas('bukuKasUmum', function ($q) use ($startDate) {
                    $q->whereDate('tanggal_transaksi', '>=', $startDate);
                });
            }

            if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
                $query->whereHas('bukuKasUmum', function ($q) use ($endDate) {
                    $q->whereDate('tanggal_transaksi', '<=', $endDate);
                });
            }

            if ($search !== '') {
                $lowerSearch = '%'.mb_strtolower($search).'%';
                $query->where(function ($outer) use ($lowerSearch) {
                    $outer->whereHas('bukuKasUmum', function ($q) use ($lowerSearch) {
                        $q->whereRaw('LOWER(COALESCE(uraian, \'\')) LIKE ?', [$lowerSearch])
                            ->orWhereRaw('LOWER(COALESCE(uraian_opsional, \'\')) LIKE ?', [$lowerSearch]);
                    })->orWhereHas('rekeningBelanja', function ($q) use ($lowerSearch) {
                        $q->whereRaw('LOWER(COALESCE(kode_rekening, \'\')) LIKE ?', [$lowerSearch]);
                    });
                });
            }

            $kwitansis = $query->latest()->get();

            if ($kwitansis->isEmpty()) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Tidak ada data kwitansi untuk diunduh dengan filter yang dipilih.',
                    ], 404);
                }

                return redirect()
                    ->route(VariantConfig::routePrefix($this->variant).'kwitansi.index')
                    ->with('error', 'Tidak ada data kwitansi untuk diunduh dengan filter yang dipilih.');
            }

            $mergedDocxPath = $templateService->compileBulkDocx($template, $kwitansis, $this->variant);
            $slugName = Str::slug($template->nama ?: 'template', '_') ?: 'template';
            $baseFileName = "Kwitansi_{$slugName}_{$kwitansis->count()}data_".now()->format('Ymd_His');

            if ($output === 'docx') {
                return response()
                    ->download(
                        $mergedDocxPath,
                        "{$baseFileName}.docx",
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
                    )
                    ->deleteFileAfterSend(true);
            }

            try {
                $pdfPath = $templateService->convertDocxToPdf($mergedDocxPath);

                return response()
                    ->file($pdfPath, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="'.$baseFileName.'.pdf"',
                    ])
                    ->deleteFileAfterSend(true);
            } finally {
                if (is_file($mergedDocxPath)) {
                    @unlink($mergedDocxPath);
                }
            }
        } catch (KwitansiTemplateException $e) {
            Log::warning('Error downloading all custom kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error downloading all custom kwitansi: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengunduh semua kwitansi kustom.',
            ], 500);
        }
    }

    protected function streamCustomPdf($id, KwitansiTemplate $template, KwitansiTemplateService $templateService, bool $isPreview)
    {
        if (! $templateService->isLibreOfficeAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'LibreOffice tidak ditemukan di sistem. Silakan gunakan tombol unduh DOCX atau pastikan LibreOffice portable/sistem tersedia.',
            ], 422);
        }

        $docxPath = null;

        try {
            $kwitansi = $this->loadKwitansiForCustom($id);
            $docxPath = $templateService->compileSingleDocx($template, $kwitansi, $this->variant);
            $pdfPath = $templateService->convertDocxToPdf($docxPath);

            $filename = $isPreview
                ? "Kwitansi_Custom_Preview_{$kwitansi->id}.pdf"
                : $this->buildCustomSingleFilename($template, $kwitansi, 'pdf');

            return response()
                ->file($pdfPath, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$filename.'"',
                ])
                ->deleteFileAfterSend(true);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Data kwitansi tidak ditemukan.',
            ], 404);
        } catch (KwitansiTemplateException $e) {
            Log::warning('Error generating custom kwitansi PDF for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error generating custom kwitansi PDF for ID '.$id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat membuat PDF kwitansi kustom.',
            ], 500);
        } finally {
            if ($docxPath !== null && is_file($docxPath)) {
                @unlink($docxPath);
            }
        }
    }

    protected function loadKwitansiForCustom($id)
    {
        return ($this->Kwitansi)::with([
            'sekolah',
            'penganggaran',
            'kodeKegiatan',
            'rekeningBelanja',
            'penerimaanDana',
            'bukuKasUmum' => function ($query) {
                $query->with(['uraianDetails']);
            },
            'bkuUraianDetail',
        ])->findOrFail($id);
    }

    protected function buildCustomSingleFilename(KwitansiTemplate $template, $kwitansi, string $extension): string
    {
        $templateSlug = Str::slug($template->nama ?: 'Custom', '_') ?: 'Custom';
        $uraianSlug = Str::slug(
            Str::limit((string) ($kwitansi->bukuKasUmum?->uraian_opsional ?: $kwitansi->bukuKasUmum?->uraian ?: 'kwitansi_'.$kwitansi->id), 45, ''),
            '_'
        ) ?: 'kwitansi_'.$kwitansi->id;

        return "Kwitansi_{$templateSlug}_{$uraianSlug}.{$extension}";
    }

    /**
     * Buat nama file PDF kwitansi standar dengan fallback ke uraian BKU dan sanitasi karakter path.
     */
    private function buildKwitansiUraianFilename(string $prefix, $kwitansi): string
    {
        $rawUraian = trim((string) ($kwitansi->bukuKasUmum?->uraian_opsional ?: $kwitansi->bukuKasUmum?->uraian ?: ''));
        $safeUraian = trim((string) preg_replace('/[\/\\\\:*?"<>|]+/', '-', $rawUraian), ' ._-');
        if ($safeUraian === '') {
            $safeUraian = (string) ($kwitansi->id ?? 'dokumen');
        }

        return "{$prefix}_{$safeUraian}.pdf";
    }

    /**
     * Render Blade view ke HTML bersih (tanpa BOM/karakter tak terlihat penyebab '?' di DomPDF)
     * lalu muat ke DomPDF dengan ukuran dan orientasi kertas yang diminta.
     *
     * @param  array<string, mixed>  $data
     */
    protected function loadSanitizedPdf(string $view, array $data, mixed $paperSize = 'Folio', mixed $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        $resolvedPaper = PdfPaperHelper::resolvePaper($paperSize, 'Folio');
        $resolvedOrientation = PdfPaperHelper::resolveOrientation($orientation, 'portrait');
        if (array_key_exists('fontSize', $data)) {
            $data['fontSize'] = PdfPaperHelper::resolveFontSize($data['fontSize'], '11pt');
        }
        $data['showTokoPenerima'] ??= PelengkapPrintSetting::showTokoPenerimaForKwitansi();

        $html = PdfHtmlSanitizer::sanitizeHtml(view($view, $data)->render());
        $pdf = Pdf::loadHTML($html, 'UTF-8');
        $pdf->setPaper($resolvedPaper, $resolvedOrientation);

        return $pdf;
    }

    protected function applyTahunFilter($query, mixed $tahun): void
    {
        $raw = trim((string) $tahun);
        if ($raw === '' || ! ctype_digit($raw)) {
            return;
        }

        $tahunInt = (int) $raw;
        if (strlen($raw) === 4 && $tahunInt >= 2000 && $tahunInt <= 2100) {
            $query->whereHas('penganggaran', function ($pq) use ($tahunInt) {
                $pq->where('tahun_anggaran', $tahunInt);
            });
        } else {
            $query->where(VariantConfig::penganggaranFk($this->variant), $tahunInt);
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
