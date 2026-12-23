<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\BastBkuService;
use App\Services\SpjTemplateService;
use App\Support\IndonesianDateTextHelper;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BastController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $Bast;

    protected BastBkuService $bastBkuService;

    public function __construct(?BastBkuService $bastBkuService = null)
    {
        $this->bastBkuService = $bastBkuService ?? app(BastBkuService::class);

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->Bast = VariantConfig::getModelClass('bast', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/Bast/Index');
    }

    public function search(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query = ($this->Bast)::with([
                'penganggaran',
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
            ]);

            if ($tahun && is_numeric($tahun)) {
                $query->where(VariantConfig::penganggaranFk($this->variant), $tahun);
            } elseif ($tahun && strlen($tahun) == 4) {
                $p = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
                if ($p) {
                    $query->where(VariantConfig::penganggaranFk($this->variant), $p->id);
                }
            }

            if ($startDate) {
                $query->where(function ($q) use ($startDate) {
                    $q->whereHas('bukuKasUmum', function ($sub) use ($startDate) {
                        $sub->whereDate('tanggal_transaksi', '>=', $startDate);
                    })->orWhereHas('bukuKasUmums', function ($sub) use ($startDate) {
                        $sub->whereDate('tanggal_transaksi', '>=', $startDate);
                    });
                });
            }

            if ($endDate) {
                $query->where(function ($q) use ($endDate) {
                    $q->whereHas('bukuKasUmum', function ($sub) use ($endDate) {
                        $sub->whereDate('tanggal_transaksi', '<=', $endDate);
                    })->orWhereHas('bukuKasUmums', function ($sub) use ($endDate) {
                        $sub->whereDate('tanggal_transaksi', '<=', $endDate);
                    });
                });
            }

            if ($search) {
                $applyBkuSearch = function ($q2) use ($search, $like) {
                    $q2->where('uraian', $like, "%{$search}%")
                        ->orWhere('uraian_opsional', $like, "%{$search}%")
                        ->orWhere('id_transaksi', $like, "%{$search}%")
                        ->orWhere('nomor_nota_arkas', $like, "%{$search}%");
                };

                $query->where(function ($q) use ($search, $like, $applyBkuSearch) {
                    $q->where('nomor_bast', $like, "%{$search}%")
                        ->orWhere('pihak_pertama_nama', $like, "%{$search}%")
                        ->orWhereHas('bukuKasUmum', $applyBkuSearch)
                        ->orWhereHas('bukuKasUmums', $applyBkuSearch);
                });
            }

            $basts = $query->latest()->paginate(10);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $formattedBasts = $basts->map(function ($bast, $index) use ($basts, $penganggaranFk) {
                $number = ($basts->currentPage() - 1) * $basts->perPage() + $index + 1;
                $combined = $this->bastBkuService->collectCombinedData($bast);
                $primaryBku = $bast->bukuKasUmum ?? $combined['bkus']->first();
                $fallbackTanggal = $primaryBku?->tanggal_transaksi;
                $tanggalRaw = $bast->tanggal_bast
                    ? Carbon::parse($bast->tanggal_bast)->format('Y-m-d')
                    : ($fallbackTanggal ? Carbon::parse($fallbackTanggal)->format('Y-m-d') : '');
                $tanggalDisplay = $bast->tanggal_bast
                    ? Carbon::parse($bast->tanggal_bast)->format('d/m/Y')
                    : ($fallbackTanggal ? Carbon::parse($fallbackTanggal)->format('d/m/Y') : '-');

                return [
                    'id' => $bast->id,
                    'number' => $number,
                    'nomor_bast' => $bast->nomor_bast,
                    'uraian' => $combined['uraian_summary'],
                    'nomor_nota_list' => $combined['nomor_nota_list'],
                    'nomor_nota_display' => $combined['nomor_nota_display'],
                    'bku_count' => count($combined['bku_ids']),
                    'bku_ids' => $combined['bku_ids'],
                    'bku_items' => $combined['bku_items'],
                    'total_nominal' => $combined['total'],
                    'tahun_anggaran_id' => $bast->$penganggaranFk,
                    'tahun_anggaran' => $bast->penganggaran?->tahun_anggaran ? (string) $bast->penganggaran->tahun_anggaran : '',
                    'tanggal' => $tanggalDisplay,
                    'tanggal_bast_raw' => $tanggalRaw,
                    'kosongkan_tanggal_pdf' => (bool) ($bast->kosongkan_tanggal_pdf ?? false),
                    'kosongkan_ttd_pdf' => (bool) ($bast->kosongkan_ttd_pdf ?? false),
                    'pihak_pertama_nama' => $bast->pihak_pertama_nama,
                    'pihak_pertama_jabatan' => $bast->pihak_pertama_jabatan,
                    'pihak_pertama_instansi' => $bast->pihak_pertama_instansi,
                    'pihak_pertama_alamat' => $bast->pihak_pertama_alamat,
                    'pihak_kedua_nama' => $bast->pihak_kedua_nama,
                    'pihak_kedua_nip' => $bast->pihak_kedua_nip ?? ($bast->penganggaran->nip_kepala_sekolah ?? ''),
                    'pihak_kedua_jabatan' => $bast->pihak_kedua_jabatan,
                    'pihak_kedua_instansi' => $bast->pihak_kedua_instansi,
                    'pihak_kedua_alamat' => $bast->pihak_kedua_alamat,
                    'custom_variables' => is_array($bast->custom_variables) ? $bast->custom_variables : [],
                    'buku_kas_umum_id' => $bast->buku_kas_umum_id,
                    'kinerja_buku_kas_umum_id' => $bast->kinerja_buku_kas_umum_id ?? null,
                    'silpa_buku_kas_umum_id' => $bast->silpa_buku_kas_umum_id ?? null,
                    'kinerja_silpa_buku_kas_umum_id' => $bast->kinerja_silpa_buku_kas_umum_id ?? null,
                    'bosda_buku_kas_umum_id' => $bast->bosda_buku_kas_umum_id ?? null,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'bast.preview'), $bast->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'bast.pdf'), $bast->id),
                    'uraian_details' => $combined['uraian_details'],
                    'combined_items' => $combined['items'],
                    'delete_data' => [
                        'id' => $bast->id,
                        'uraian' => 'BAST '.($bast->nomor_bast ?? 'Tanpa Nomor'),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedBasts,
                'total' => $basts->total(),
                'pagination' => [
                    'current_page' => $basts->currentPage(),
                    'last_page' => $basts->lastPage(),
                    'per_page' => $basts->perPage(),
                    'total' => $basts->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching bast: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari data',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();

            $validated = $request->validate([
                $bkuFk => 'required_without:bku_ids|nullable|exists:'.$bkuTable.',id',
                'bku_ids' => 'nullable|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_bast' => 'nullable|string',
                'tanggal_bast' => 'nullable|date',
                'kosongkan_tanggal_pdf' => 'nullable|boolean',
                'kosongkan_ttd_pdf' => 'nullable|boolean',
                'pihak_pertama_nama' => 'nullable|string',
                'pihak_pertama_jabatan' => 'nullable|string',
                'pihak_pertama_instansi' => 'nullable|string',
                'pihak_pertama_alamat' => 'nullable|string',
                'pihak_kedua_nama' => 'nullable|string',
                'pihak_kedua_nip' => 'nullable|string|max:100',
                'pihak_kedua_jabatan' => 'nullable|string',
                'pihak_kedua_instansi' => 'nullable|string',
                'pihak_kedua_alamat' => 'nullable|string',
                'custom_variables' => 'nullable|array',
                'custom_variables.*' => 'nullable|string|max:5000',
            ]);

            $bkuIds = $this->resolveValidatedBkuIds($validated, $bkuFk);
            if ($bkuIds === []) {
                return response()->json(['success' => false, 'message' => 'Minimal 1 transaksi BKU harus dipilih'], 422);
            }

            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuModels = ($this->BukuKasUmum)::with('penganggaran.sekolah')
                ->whereIn('id', $bkuIds)
                ->get()
                ->keyBy('id');

            if ($bkuModels->count() !== count($bkuIds)) {
                return response()->json(['success' => false, 'message' => 'BKU tidak ditemukan'], 404);
            }

            $penganggaranIds = $bkuModels->pluck($penganggaranFk)->unique()->values();
            if ($penganggaranIds->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Semua transaksi BKU yang digabungkan harus berasal dari tahun anggaran yang sama.',
                ], 422);
            }

            $conflictingBkuIds = $this->bastBkuService->existingBastBkuIds($this->variant, $bkuIds);
            if ($conflictingBkuIds !== []) {
                $message = count($bkuIds) === 1
                    ? 'BAST untuk transaksi ini sudah ada'
                    : 'Salah satu atau lebih transaksi BKU sudah terdaftar pada BAST lain.';

                return response()->json(['success' => false, 'message' => $message], 422);
            }

            $bukuKasUmum = $bkuModels->get($bkuIds[0]);
            $sekolahId = $bukuKasUmum->penganggaran?->sekolah_id ?: (SekolahProfile::first()->id ?? null);

            $bast = DB::transaction(function () use ($validated, $bukuKasUmum, $bkuIds, $sekolahId, $penganggaranFk, $bkuFk) {
                $bast = new ($this->Bast);
                $bast->sekolah_id = $sekolahId;
                $bast->$penganggaranFk = $bukuKasUmum->$penganggaranFk;
                $bast->$bkuFk = $bukuKasUmum->id;
                $bast->nomor_bast = array_key_exists('nomor_bast', $validated) ? $validated['nomor_bast'] : null;
                $bast->tanggal_bast = array_key_exists('tanggal_bast', $validated) ? $validated['tanggal_bast'] : null;
                $bast->kosongkan_tanggal_pdf = (bool) ($validated['kosongkan_tanggal_pdf'] ?? false);
                $bast->kosongkan_ttd_pdf = (bool) ($validated['kosongkan_ttd_pdf'] ?? false);

                $bast->pihak_pertama_nama = array_key_exists('pihak_pertama_nama', $validated) ? $validated['pihak_pertama_nama'] : ($bukuKasUmum->nama_toko ?? $bukuKasUmum->nama_penerima_pembayaran);
                $bast->pihak_pertama_jabatan = array_key_exists('pihak_pertama_jabatan', $validated) ? $validated['pihak_pertama_jabatan'] : 'Pimpinan';
                $bast->pihak_pertama_instansi = array_key_exists('pihak_pertama_instansi', $validated) ? $validated['pihak_pertama_instansi'] : ($bukuKasUmum->nama_toko ?? null);
                $bast->pihak_pertama_alamat = array_key_exists('pihak_pertama_alamat', $validated) ? $validated['pihak_pertama_alamat'] : ($bukuKasUmum->alamat_toko ?? null);

                $bast->pihak_kedua_nama = array_key_exists('pihak_kedua_nama', $validated) ? $validated['pihak_kedua_nama'] : ($bukuKasUmum->penganggaran->kepala_sekolah ?? null);
                $bast->pihak_kedua_nip = array_key_exists('pihak_kedua_nip', $validated) ? $validated['pihak_kedua_nip'] : ($bukuKasUmum->penganggaran->nip_kepala_sekolah ?? null);
                $bast->pihak_kedua_jabatan = array_key_exists('pihak_kedua_jabatan', $validated) ? $validated['pihak_kedua_jabatan'] : 'Kepala Sekolah';
                $bast->pihak_kedua_instansi = array_key_exists('pihak_kedua_instansi', $validated) ? $validated['pihak_kedua_instansi'] : ($bukuKasUmum->penganggaran->sekolah->nama_sekolah ?? 'Sekolah');
                $bast->pihak_kedua_alamat = array_key_exists('pihak_kedua_alamat', $validated) ? $validated['pihak_kedua_alamat'] : ($bukuKasUmum->penganggaran->sekolah->alamat ?? '-');
                $bast->custom_variables = $this->sanitizeCustomVariables($validated['custom_variables'] ?? null);

                $bast->save();
                $bast->syncBukuKasUmums($bkuIds);

                return $bast;
            });

            $responseData = $bast->toArray();
            $responseData['bku_ids'] = $bkuIds;

            return response()->json(['success' => true, 'message' => 'BAST berhasil dibuat!', 'data' => $responseData]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error creating bast: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal membuat BAST'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $bast = ($this->Bast)::findOrFail($id);
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();

            $validated = $request->validate([
                'bku_ids' => 'sometimes|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_bast' => 'nullable|string',
                'tanggal_bast' => 'nullable|date',
                'kosongkan_tanggal_pdf' => 'nullable|boolean',
                'kosongkan_ttd_pdf' => 'nullable|boolean',
                'pihak_pertama_nama' => 'nullable|string',
                'pihak_pertama_jabatan' => 'nullable|string',
                'pihak_pertama_instansi' => 'nullable|string',
                'pihak_pertama_alamat' => 'nullable|string',
                'pihak_kedua_nama' => 'nullable|string',
                'pihak_kedua_nip' => 'nullable|string|max:100',
                'pihak_kedua_jabatan' => 'nullable|string',
                'pihak_kedua_instansi' => 'nullable|string',
                'pihak_kedua_alamat' => 'nullable|string',
                'custom_variables' => 'nullable|array',
                'custom_variables.*' => 'nullable|string|max:5000',
            ]);

            $bkuIds = null;
            $primaryBku = null;

            if ($request->has('bku_ids')) {
                $bkuIds = $this->resolveValidatedBkuIds($validated, $bkuFk);
                if ($bkuIds === []) {
                    return response()->json(['success' => false, 'message' => 'Minimal 1 transaksi BKU harus dipilih'], 422);
                }

                $bkuModels = ($this->BukuKasUmum)::whereIn('id', $bkuIds)->get()->keyBy('id');
                if ($bkuModels->count() !== count($bkuIds)) {
                    return response()->json(['success' => false, 'message' => 'BKU tidak ditemukan'], 404);
                }

                if ($bkuModels->pluck($penganggaranFk)->unique()->count() > 1) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Semua transaksi BKU yang digabungkan harus berasal dari tahun anggaran yang sama.',
                    ], 422);
                }

                $conflictingBkuIds = $this->bastBkuService->existingBastBkuIds($this->variant, $bkuIds, (int) $bast->id);
                if ($conflictingBkuIds !== []) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu atau lebih transaksi BKU sudah terdaftar pada BAST lain.',
                    ], 422);
                }

                $primaryBku = $bkuModels->get($bkuIds[0]);
            }

            if (array_key_exists('custom_variables', $validated)) {
                $validated['custom_variables'] = $this->sanitizeCustomVariables($validated['custom_variables']);
            }

            unset($validated['bku_ids']);

            DB::transaction(function () use ($bast, $validated, $bkuIds, $primaryBku, $bkuFk, $penganggaranFk) {
                if ($bkuIds !== null && $primaryBku) {
                    $validated[$bkuFk] = $primaryBku->id;
                    $validated[$penganggaranFk] = $primaryBku->$penganggaranFk;
                }

                $bast->update($validated);

                if ($bkuIds !== null) {
                    $bast->syncBukuKasUmums($bkuIds);
                }
            });

            return response()->json(['success' => true, 'message' => 'BAST berhasil diubah!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating bast: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengubah BAST'], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, int>
     */
    private function resolveValidatedBkuIds(array $validated, string $bkuFk): array
    {
        if (! empty($validated['bku_ids']) && is_array($validated['bku_ids'])) {
            return collect($validated['bku_ids'])
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();
        }

        if (! empty($validated[$bkuFk])) {
            return [(int) $validated[$bkuFk]];
        }

        return [];
    }

    public function updateKondisi(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'kondisi' => 'required|string|max:255',
            ]);

            $modelClass = VariantConfig::getModelClass('bku_uraian_detail', $this->variant);
            if (! $modelClass) {
                // If variant is reguler, the model is BukuKasUmumUraianDetail
                $modelClass = BukuKasUmumUraianDetail::class;
            }

            $detail = $modelClass::findOrFail($id);
            $detail->kondisi = $validated['kondisi'];
            $detail->save();

            return response()->json(['success' => true, 'message' => 'Kondisi barang berhasil disimpan']);
        } catch (\Exception $e) {
            Log::error('Error updating kondisi barang: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengubah kondisi barang'], 500);
        }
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
                        'tahun_anggaran' => $penganggaran->tahun_anggaran,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $tahunAnggaran,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting tahun anggaran BAST: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tahun anggaran.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function getAvailableBku(Request $request)
    {
        try {
            $tahun = $request->input('tahun');
            $excludeBastId = $request->filled('bast_id') ? (int) $request->input('bast_id') : null;
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $query = ($this->BukuKasUmum)::with('penganggaran.sekolah')
                ->withoutBast($excludeBastId)
                ->where(function ($q) {
                    $q->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                });

            if ($tahun !== null && trim((string) $tahun) !== '') {
                $tahunStr = trim((string) $tahun);
                if (is_numeric($tahunStr) && strlen($tahunStr) < 4) {
                    $query->where($penganggaranFk, (int) $tahunStr);
                } else {
                    $p = ($this->Penganggaran)::where('tahun_anggaran', $tahunStr)->first();
                    if ($p) {
                        $query->where($penganggaranFk, $p->id);
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                }
            }

            $tahap = strtolower(trim((string) $request->input('tahap', '')));
            if (in_array($tahap, ['tahap 1', '1'], true)) {
                $query->whereMonth('tanggal_transaksi', '>=', 1)->whereMonth('tanggal_transaksi', '<=', 6);
            } elseif (in_array($tahap, ['tahap 2', '2'], true)) {
                $query->whereMonth('tanggal_transaksi', '>=', 7)->whereMonth('tanggal_transaksi', '<=', 12);
            }

            $bkuItems = $query->orderBy('tanggal_transaksi', 'desc')->get();

            $formatted = $bkuItems->map(function ($bku) use ($penganggaranFk) {
                $tanggalCarbon = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi) : null;

                return [
                    'id' => $bku->id,
                    'nomor_nota' => $this->bastBkuService->resolveNomorNota($bku),
                    'uraian' => $this->bastBkuService->resolveUraian($bku),
                    'tanggal' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                    'tahap' => $tanggalCarbon ? ($tanggalCarbon->month <= 6 ? 'Tahap 1' : 'Tahap 2') : '',
                    'nominal' => $this->bastBkuService->resolveBkuNominal($bku),
                    'penganggaran_id' => $bku->$penganggaranFk,
                    'tahun_anggaran' => $bku->penganggaran?->tahun_anggaran ? (string) $bku->penganggaran->tahun_anggaran : '',
                    'pihak_pertama_nama' => $bku->nama_toko ?? $bku->nama_penerima_pembayaran ?? '',
                    'pihak_pertama_alamat' => $bku->alamat_toko ?? '',
                    'pihak_pertama_instansi' => $bku->nama_toko ?? '',
                    'pihak_kedua_nama' => $bku->penganggaran->kepala_sekolah ?? '',
                    'pihak_kedua_nip' => $bku->penganggaran->nip_kepala_sekolah ?? '',
                    'pihak_kedua_instansi' => $bku->penganggaran->sekolah->nama_sekolah ?? 'Sekolah',
                    'pihak_kedua_alamat' => $bku->penganggaran->sekolah->alamat ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting available BKU: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengambil data BKU yang tersedia']);
        }
    }

    public function destroy($id)
    {
        try {
            $bast = ($this->Bast)::findOrFail($id);
            $bast->delete();

            return response()->json(['success' => true, 'message' => 'BAST berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting bast: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus BAST'], 500);
        }
    }

    public function generatePdf(Request $request, $id)
    {
        return $this->renderPdf($request, $id, false);
    }

    public function previewPdf(Request $request, $id)
    {
        return $this->renderPdf($request, $id, true);
    }

    private function renderPdf(Request $request, $id, $isPreview = false)
    {
        try {
            $bast = ($this->Bast)::with([
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
                'penganggaran.sekolah',
                'sekolah',
            ])->findOrFail($id);

            $combined = $this->bastBkuService->collectCombinedData($bast);
            $uraianDetails = $combined['uraian_details'];
            $combinedItems = $combined['items'];
            $totalKeseluruhan = $combined['total'];
            $primaryBku = $bast->bukuKasUmum ?? $combined['bkus']->first();

            $terbilangText = ucwords($this->convertToText($totalKeseluruhan).' Rupiah');

            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '11pt'), '11pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $tanggalRaw = $bast->tanggal_bast ?: $primaryBku?->tanggal_transaksi;
            $tanggalBastObj = $tanggalRaw ? Carbon::parse($tanggalRaw) : null;

            $kosongkanParam = $request->query('kosongkanTanggal');
            $kosongkanTanggal = ($kosongkanParam !== null && $kosongkanParam !== '')
                ? filter_var($kosongkanParam, FILTER_VALIDATE_BOOLEAN)
                : (bool) ($bast->kosongkan_tanggal_pdf ?? false);

            if (! $tanggalBastObj) {
                $kosongkanTanggal = true;
            }

            $dateParts = $tanggalBastObj
                ? IndonesianDateTextHelper::openingDateParts($tanggalBastObj)
                : [
                    'hari' => '________________',
                    'tanggal_terbilang' => '________________',
                    'bulan' => '________________',
                    'tahun_terbilang' => '________________',
                ];

            $kosongkanTtdParam = $request->query('kosongkanTtd');
            $kosongkanTtd = ($kosongkanTtdParam !== null && $kosongkanTtdParam !== '')
                ? filter_var($kosongkanTtdParam, FILTER_VALIDATE_BOOLEAN)
                : (bool) ($bast->kosongkan_ttd_pdf ?? false);

            $ttdPihakPertamaNama = trim((string) ($bast->pihak_pertama_nama ?? ''));
            $ttdPihakKeduaNama = trim((string) ($bast->pihak_kedua_nama ?? ''))
                ?: trim((string) ($bast->penganggaran?->kepala_sekolah ?? ''));
            $resolvedKeduaNip = $bast->pihak_kedua_nip !== null
                ? trim((string) $bast->pihak_kedua_nip)
                : trim((string) ($bast->penganggaran?->nip_kepala_sekolah ?? ''));
            $ttdPihakKeduaNip = ($resolvedKeduaNip !== '' && $resolvedKeduaNip !== '-')
                ? OfficialIdLabel::format($bast->penganggaran?->jenis_nip_kepala_sekolah, $resolvedKeduaNip)
                : '';

            $data = [
                'bast' => $bast,
                'bku' => $primaryBku,
                'uraianDetails' => $uraianDetails,
                'combinedItems' => $combinedItems,
                'tanggalBku' => $primaryBku?->tanggal_transaksi
                    ? Carbon::parse($primaryBku->tanggal_transaksi)->locale('id')
                    : null,
                'tanggalBast' => $tanggalBastObj ? $tanggalBastObj->copy()->locale('id') : null,
                'kosongkanTanggal' => $kosongkanTanggal,
                'kosongkanTtd' => $kosongkanTtd,
                'ttdPihakPertamaNama' => $ttdPihakPertamaNama,
                'ttdPihakKeduaNama' => $ttdPihakKeduaNama,
                'ttdPihakKeduaNip' => $ttdPihakKeduaNip,
                'hariBast' => $dateParts['hari'],
                'tanggalTerbilang' => $dateParts['tanggal_terbilang'],
                'bulanBast' => $dateParts['bulan'],
                'tahunTerbilang' => $dateParts['tahun_terbilang'],
                'totalKeseluruhan' => $totalKeseluruhan,
                'terbilangText' => $terbilangText,
                'fontSize' => $fontSize,
            ];

            $pdf = Pdf::loadView('pelengkap.bast_pdf', $data);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }

            $safeNomorBast = str_replace(['/', '\\'], '_', $bast->nomor_bast ?? $bast->id);

            return $pdf->stream('BAST_'.$safeNomorBast.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering BAST PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF BAST');
        }
    }

    private function convertToText($number)
    {
        $number = (int) $number;
        $units = ['', 'ribu', 'juta', 'miliar', 'triliun'];
        $words = [];

        if ($number == 0) {
            return 'nol';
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

        $result = implode(' ', $words);
        $result = str_replace('satu ratus', 'seratus', $result);
        $result = str_replace('satu ribu', 'seribu', $result);

        return trim($result);
    }

    private function convertChunk($number)
    {
        $ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($number < 12) {
            return $ones[$number];
        } elseif ($number < 20) {
            return $ones[$number - 10].' belas';
        } elseif ($number < 100) {
            return $ones[floor($number / 10)].' puluh '.$ones[$number % 10];
        } else {
            return $ones[floor($number / 100)].' ratus '.$this->convertChunk($number % 100);
        }
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_BAST,
            $template,
            $templateService,
            fn () => $this->loadBastForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAST_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bast ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_BAST,
            $template,
            $templateService,
            fn () => $this->loadBastForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAST_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bast ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_BAST,
            $template,
            $templateService,
            fn () => $this->loadBastForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAST_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bast ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadBastForCustom($id)
    {
        return ($this->Bast)::with([
            'sekolah',
            'penganggaran.sekolah',
            'bukuKasUmum' => function ($q) {
                $q->with(['uraianDetails']);
            },
            'bukuKasUmums' => function ($q) {
                $q->with(['uraianDetails']);
            },
        ])->findOrFail($id);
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
