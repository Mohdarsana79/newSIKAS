<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\ShpBkuService;
use App\Services\SpjTemplateService;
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

class ShpController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $Shp;

    protected ShpBkuService $shpBkuService;

    public function __construct(?ShpBkuService $shpBkuService = null)
    {
        $this->shpBkuService = $shpBkuService ?? app(ShpBkuService::class);

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->Shp = VariantConfig::getModelClass('shp', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/Shp/Index');
    }

    public function search(Request $request)
    {
        try {
            $search = trim((string) $request->input('search', ''));
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query = ($this->Shp)::with([
                'penganggaran',
                'sekolah',
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
            ]);

            if ($tahun && is_numeric($tahun)) {
                $query->where(VariantConfig::penganggaranFk($this->variant), $tahun);
            } elseif ($tahun && strlen((string) $tahun) === 4) {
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

            if ($search !== '') {
                $applyBkuSearch = function ($q2) use ($search, $like) {
                    $q2->where('uraian', $like, "%{$search}%")
                        ->orWhere('uraian_opsional', $like, "%{$search}%")
                        ->orWhere('id_transaksi', $like, "%{$search}%")
                        ->orWhere('nomor_nota_arkas', $like, "%{$search}%")
                        ->orWhere('nama_toko', $like, "%{$search}%")
                        ->orWhere('nama_penerima_pembayaran', $like, "%{$search}%");
                };

                $query->where(function ($q) use ($search, $like, $applyBkuSearch) {
                    $q->where('nomor_shp', $like, "%{$search}%")
                        ->orWhere('nomor_sp', $like, "%{$search}%")
                        ->orWhere('nama_pekerjaan', $like, "%{$search}%")
                        ->orWhere('pemeriksa_nama', $like, "%{$search}%")
                        ->orWhere('pihak_pertama_nama', $like, "%{$search}%")
                        ->orWhere('pihak_pertama_instansi', $like, "%{$search}%")
                        ->orWhereHas('bukuKasUmum', $applyBkuSearch)
                        ->orWhereHas('bukuKasUmums', $applyBkuSearch);
                });
            }

            $shps = $query->latest()->paginate(10);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $formatted = $shps->map(function ($shp, $index) use ($shps, $penganggaranFk) {
                $number = ($shps->currentPage() - 1) * $shps->perPage() + $index + 1;
                $combined = $this->shpBkuService->collectCombinedData($shp);
                $primaryBku = $shp->bukuKasUmum ?? $combined['bkus']->first();
                $effectiveItems = $this->shpBkuService->resolveEffectiveItems($shp, $combined);
                $jenisNipKs = OfficialIdLabel::normalize($shp->penganggaran?->jenis_nip_kepala_sekolah ?? null);

                return [
                    'id' => $shp->id,
                    'number' => $number,
                    'nomor_shp' => $shp->nomor_shp,
                    'uraian' => $shp->nama_pekerjaan ?: $combined['uraian_summary'],
                    'nomor_nota_list' => $combined['nomor_nota_list'],
                    'nomor_nota_display' => $combined['nomor_nota_display'],
                    'bku_count' => count($combined['bku_ids']),
                    'bku_ids' => $combined['bku_ids'],
                    'bku_items' => $combined['bku_items'],
                    'total_nominal' => $combined['total'],
                    'tahun_anggaran_id' => $shp->$penganggaranFk,
                    'tahun_anggaran' => $shp->penganggaran?->tahun_anggaran ? (string) $shp->penganggaran->tahun_anggaran : '',
                    'tanggal' => $shp->tanggal_shp
                        ? Carbon::parse($shp->tanggal_shp)->format('d/m/Y')
                        : ($primaryBku?->tanggal_transaksi ? Carbon::parse($primaryBku->tanggal_transaksi)->format('d/m/Y') : '-'),
                    'tanggal_shp_raw' => $shp->tanggal_shp
                        ? Carbon::parse($shp->tanggal_shp)->format('Y-m-d')
                        : ($primaryBku?->tanggal_transaksi ? Carbon::parse($primaryBku->tanggal_transaksi)->format('Y-m-d') : ''),
                    'nomor_sp' => $shp->nomor_sp,
                    'tanggal_sp_raw' => $shp->tanggal_sp ? Carbon::parse($shp->tanggal_sp)->format('Y-m-d') : '',
                    'nama_pekerjaan' => $shp->nama_pekerjaan,
                    'alokasi_anggaran' => $shp->alokasi_anggaran ?: VariantConfig::title($this->variant),
                    'pemeriksa_nama' => $shp->pemeriksa_nama,
                    'pemeriksa_nip' => $shp->pemeriksa_nip,
                    'pemeriksa_jabatan' => $shp->pemeriksa_jabatan,
                    'nama_satuan_pendidikan' => $shp->nama_satuan_pendidikan,
                    'pemeriksa_alamat' => $shp->pemeriksa_alamat,
                    'pemeriksa_telepon' => $shp->pemeriksa_telepon,
                    'jenis_nip_kepala_sekolah' => $jenisNipKs,
                    'pihak_pertama_nama' => $shp->pihak_pertama_nama,
                    'pihak_pertama_jabatan' => $shp->pihak_pertama_jabatan,
                    'pihak_pertama_instansi' => $shp->pihak_pertama_instansi,
                    'rincian_items' => $effectiveItems,
                    'items_count' => count($effectiveItems),
                    'custom_variables' => is_array($shp->custom_variables) ? $shp->custom_variables : [],
                    'buku_kas_umum_id' => $shp->buku_kas_umum_id,
                    'kinerja_buku_kas_umum_id' => $shp->kinerja_buku_kas_umum_id ?? null,
                    'silpa_buku_kas_umum_id' => $shp->silpa_buku_kas_umum_id ?? null,
                    'kinerja_silpa_buku_kas_umum_id' => $shp->kinerja_silpa_buku_kas_umum_id ?? null,
                    'bosda_buku_kas_umum_id' => $shp->bosda_buku_kas_umum_id ?? null,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'shp.preview'), $shp->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'shp.pdf'), $shp->id),
                    'delete_data' => [
                        'id' => $shp->id,
                        'uraian' => 'SHP '.($shp->nomor_shp ?: 'Tanpa Nomor'),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $shps->total(),
                'pagination' => [
                    'current_page' => $shps->currentPage(),
                    'last_page' => $shps->lastPage(),
                    'per_page' => $shps->perPage(),
                    'total' => $shps->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching SHP: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari data SHP.',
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
                'nomor_shp' => 'nullable|string|max:255',
                'tanggal_shp' => 'nullable|date',
                'nomor_sp' => 'nullable|string|max:255',
                'tanggal_sp' => 'nullable|date',
                'nama_pekerjaan' => 'nullable|string|max:2000',
                'alokasi_anggaran' => 'nullable|string|max:255',
                'pemeriksa_nama' => 'nullable|string|max:255',
                'pemeriksa_nip' => 'nullable|string|max:100',
                'pemeriksa_jabatan' => 'nullable|string|max:255',
                'nama_satuan_pendidikan' => 'nullable|string|max:255',
                'pemeriksa_alamat' => 'nullable|string|max:1000',
                'pemeriksa_telepon' => 'nullable|string|max:100',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_instansi' => 'nullable|string|max:255',
                'rincian_items' => 'nullable|array',
                'custom_variables' => 'nullable|array',
                'custom_variables.*' => 'nullable|string|max:5000',
            ]);

            $bkuIds = $this->resolveValidatedBkuIds($validated, $bkuFk);
            if ($bkuIds === []) {
                return response()->json(['success' => false, 'message' => 'Minimal 1 transaksi BKU harus dipilih.'], 422);
            }

            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuModels = ($this->BukuKasUmum)::with([
                'penganggaran.sekolah',
                'uraianDetails',
                'suratPesanan',
                'suratPesananLinks',
                'bast',
                'bastLinks',
            ])
                ->whereIn('id', $bkuIds)
                ->get()
                ->keyBy('id');

            if ($bkuModels->count() !== count($bkuIds)) {
                return response()->json(['success' => false, 'message' => 'Transaksi BKU tidak ditemukan.'], 404);
            }

            if ($bkuModels->pluck($penganggaranFk)->unique()->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Semua transaksi BKU yang digabungkan harus berasal dari tahun anggaran yang sama.',
                ], 422);
            }

            $conflictingBkuIds = $this->shpBkuService->existingShpBkuIds($this->variant, $bkuIds);
            if ($conflictingBkuIds !== []) {
                $message = count($bkuIds) === 1
                    ? 'SHP untuk transaksi BKU ini sudah ada.'
                    : 'Salah satu atau lebih transaksi BKU sudah terdaftar pada SHP lain.';

                return response()->json(['success' => false, 'message' => $message], 422);
            }

            $orderedBkus = collect($bkuIds)
                ->map(static fn (int $id) => $bkuModels->get($id))
                ->filter()
                ->values();
            $bukuKasUmum = $orderedBkus->first();

            $combinedUraian = $orderedBkus
                ->map(fn ($bku) => $this->shpBkuService->resolveUraian($bku))
                ->filter(static fn (string $u) => $u !== '' && $u !== '-')
                ->unique()
                ->implode(', ');

            $sekolah = $bukuKasUmum->penganggaran?->sekolah ?: SekolahProfile::first();
            $sekolahId = $bukuKasUmum->penganggaran?->sekolah_id ?: ($sekolah?->id ?? null);
            $sp = $bukuKasUmum->resolvedSuratPesanan();
            $bast = $bukuKasUmum->resolvedBast();

            $rincianItems = $request->has('rincian_items')
                ? $this->shpBkuService->sanitizeRincianItems($request->input('rincian_items'))
                : [];

            $shp = DB::transaction(function () use ($validated, $bukuKasUmum, $bkuIds, $orderedBkus, $sekolah, $sekolahId, $penganggaranFk, $bkuFk, $sp, $bast, $combinedUraian, $rincianItems) {
                $shp = new ($this->Shp);
                $shp->sekolah_id = $sekolahId;
                $shp->$penganggaranFk = $bukuKasUmum->$penganggaranFk;
                $shp->$bkuFk = $bukuKasUmum->id;
                $shp->nomor_shp = $validated['nomor_shp'] ?? null;
                $shp->tanggal_shp = $validated['tanggal_shp'] ?? ($bukuKasUmum->tanggal_transaksi ? Carbon::parse($bukuKasUmum->tanggal_transaksi)->format('Y-m-d') : null);

                $shp->nomor_sp = $validated['nomor_sp'] ?? ($sp?->nomor_sp ?? null);
                $shp->tanggal_sp = $validated['tanggal_sp'] ?? ($sp?->tanggal_sp ?? null);
                $shp->nama_pekerjaan = ($validated['nama_pekerjaan'] ?? '') !== ''
                    ? $validated['nama_pekerjaan']
                    : ($combinedUraian !== '' ? $combinedUraian : null);
                $shp->alokasi_anggaran = ($validated['alokasi_anggaran'] ?? '') !== ''
                    ? $validated['alokasi_anggaran']
                    : VariantConfig::title($this->variant);

                $shp->pemeriksa_nama = $validated['pemeriksa_nama'] ?? ($bukuKasUmum->penganggaran?->kepala_sekolah ?? null);
                $shp->pemeriksa_nip = array_key_exists('pemeriksa_nip', $validated)
                    ? $validated['pemeriksa_nip']
                    : ($bukuKasUmum->penganggaran?->nip_kepala_sekolah ?? null);
                $shp->pemeriksa_jabatan = ($validated['pemeriksa_jabatan'] ?? '') !== '' ? $validated['pemeriksa_jabatan'] : 'Kepala Sekolah';
                $shp->nama_satuan_pendidikan = ($validated['nama_satuan_pendidikan'] ?? '') !== ''
                    ? $validated['nama_satuan_pendidikan']
                    : ($sekolah?->nama_sekolah ?? null);
                $shp->pemeriksa_alamat = $validated['pemeriksa_alamat'] ?? ($sekolah?->alamat ?? null);
                $shp->pemeriksa_telepon = $validated['pemeriksa_telepon'] ?? null;

                $shp->pihak_pertama_nama = $validated['pihak_pertama_nama'] ?? (
                    $sp?->pihak_kedua_penanggung_jawab
                    ?: $bast?->pihak_pertama_nama
                    ?: ($bukuKasUmum->nama_penerima_pembayaran ?? $bukuKasUmum->nama_toko ?? null)
                );
                $shp->pihak_pertama_jabatan = $validated['pihak_pertama_jabatan'] ?? ($bast?->pihak_pertama_jabatan ?? null);
                $shp->pihak_pertama_instansi = $validated['pihak_pertama_instansi'] ?? (
                    $sp?->pihak_kedua_nama_perusahaan
                    ?: $bast?->pihak_pertama_instansi
                    ?: ($bukuKasUmum->nama_toko ?? null)
                );

                if ($rincianItems === []) {
                    $shp->setRelation('bukuKasUmums', $orderedBkus);
                    $combined = $this->shpBkuService->collectCombinedData($shp);
                    $shp->rincian_items = $this->shpBkuService->buildDefaultRincianItems($combined['items']);
                } else {
                    $shp->rincian_items = $rincianItems;
                }

                $shp->custom_variables = $this->sanitizeCustomVariables($validated['custom_variables'] ?? null);
                $shp->save();
                $shp->syncBukuKasUmums($bkuIds);

                return $shp;
            });

            $responseData = $shp->toArray();
            $responseData['bku_ids'] = $bkuIds;

            return response()->json([
                'success' => true,
                'message' => 'SHP berhasil dibuat!',
                'data' => $responseData,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error creating SHP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal membuat SHP'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $shp = ($this->Shp)::findOrFail($id);
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();

            $validated = $request->validate([
                'bku_ids' => 'sometimes|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_shp' => 'nullable|string|max:255',
                'tanggal_shp' => 'nullable|date',
                'nomor_sp' => 'nullable|string|max:255',
                'tanggal_sp' => 'nullable|date',
                'nama_pekerjaan' => 'nullable|string|max:2000',
                'alokasi_anggaran' => 'nullable|string|max:255',
                'pemeriksa_nama' => 'nullable|string|max:255',
                'pemeriksa_nip' => 'nullable|string|max:100',
                'pemeriksa_jabatan' => 'nullable|string|max:255',
                'nama_satuan_pendidikan' => 'nullable|string|max:255',
                'pemeriksa_alamat' => 'nullable|string|max:1000',
                'pemeriksa_telepon' => 'nullable|string|max:100',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_instansi' => 'nullable|string|max:255',
                'rincian_items' => 'nullable|array',
                'custom_variables' => 'nullable|array',
                'custom_variables.*' => 'nullable|string|max:5000',
            ]);

            $bkuIds = null;
            $primaryBku = null;

            if ($request->has('bku_ids')) {
                $bkuIds = $this->resolveValidatedBkuIds($validated, $bkuFk);
                if ($bkuIds === []) {
                    return response()->json(['success' => false, 'message' => 'Minimal 1 transaksi BKU harus dipilih.'], 422);
                }

                $bkuModels = ($this->BukuKasUmum)::whereIn('id', $bkuIds)->get()->keyBy('id');
                if ($bkuModels->count() !== count($bkuIds)) {
                    return response()->json(['success' => false, 'message' => 'Transaksi BKU tidak ditemukan.'], 404);
                }

                if ($bkuModels->pluck($penganggaranFk)->unique()->count() > 1) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Semua transaksi BKU yang digabungkan harus berasal dari tahun anggaran yang sama.',
                    ], 422);
                }

                $conflictingBkuIds = $this->shpBkuService->existingShpBkuIds($this->variant, $bkuIds, (int) $shp->id);
                if ($conflictingBkuIds !== []) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu atau lebih transaksi BKU sudah terdaftar pada SHP lain.',
                    ], 422);
                }

                $primaryBku = $bkuModels->get($bkuIds[0]);
            }

            if ($request->has('rincian_items')) {
                $validated['rincian_items'] = $this->shpBkuService->sanitizeRincianItems($request->input('rincian_items'));
            }

            if (array_key_exists('custom_variables', $validated)) {
                $validated['custom_variables'] = $this->sanitizeCustomVariables($validated['custom_variables']);
            }

            unset($validated['bku_ids']);

            DB::transaction(function () use ($shp, $validated, $bkuIds, $primaryBku, $bkuFk, $penganggaranFk) {
                if ($bkuIds !== null && $primaryBku) {
                    $validated[$bkuFk] = $primaryBku->id;
                    $validated[$penganggaranFk] = $primaryBku->$penganggaranFk;
                }

                $shp->update($validated);

                if ($bkuIds !== null) {
                    $shp->syncBukuKasUmums($bkuIds);
                }
            });

            return response()->json(['success' => true, 'message' => 'SHP berhasil diperbarui!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating SHP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengubah SHP'], 500);
        }
    }

    public function getTahunAnggaran()
    {
        try {
            $tahunAnggaran = ($this->Penganggaran)::select('id', 'tahun_anggaran')
                ->orderBy('tahun_anggaran', 'desc')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'tahun_anggaran' => $p->tahun_anggaran,
                ]);

            return response()->json([
                'success' => true,
                'data' => $tahunAnggaran,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting tahun anggaran SHP: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tahun anggaran.',
            ], 500);
        }
    }

    public function getAvailableBku(Request $request)
    {
        try {
            $tahun = $request->input('tahun');
            $excludeShpId = $request->filled('shp_id') ? (int) $request->input('shp_id') : null;
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $query = ($this->BukuKasUmum)::with([
                'penganggaran.sekolah',
                'uraianDetails',
                'suratPesanan',
                'suratPesananLinks',
                'bast',
                'bastLinks',
            ])
                ->withoutShp($excludeShpId)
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

            $sekolahFallback = SekolahProfile::first();
            $variantTitle = VariantConfig::title($this->variant);
            $bkuItems = $query->orderBy('tanggal_transaksi', 'desc')->get();

            $formatted = $bkuItems->map(function ($bku) use ($sekolahFallback, $penganggaranFk, $variantTitle) {
                $penganggaran = $bku->penganggaran;
                $sekolah = $penganggaran?->sekolah ?: $sekolahFallback;
                $sp = $bku->resolvedSuratPesanan();
                $bast = $bku->resolvedBast();
                $nomorNota = $this->shpBkuService->resolveNomorNota($bku);
                $uraian = $this->shpBkuService->resolveUraian($bku);
                $nominal = $this->shpBkuService->resolveBkuNominal($bku);
                $tanggalCarbon = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi) : null;
                $jenisNipKs = OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null);

                $details = $bku->uraianDetails ?? collect();
                $defaultItems = [];
                if ($details->isNotEmpty()) {
                    foreach ($details as $detail) {
                        $kondisi = trim((string) ($detail->kondisi ?? ''));
                        $defaultItems[] = [
                            'nama' => (string) ($detail->uraian ?? '-'),
                            'jumlah' => (float) ($detail->volume ?? 1),
                            'satuan' => (string) ($detail->satuan ?? 'Unit'),
                            'spesifikasi' => 'Sesuai',
                            'kondisi' => $kondisi !== '' ? $kondisi : 'Baik',
                            'bku_id' => (int) $bku->id,
                            'bku_nomor_nota' => $nomorNota,
                        ];
                    }
                } else {
                    $defaultItems[] = [
                        'nama' => $uraian,
                        'jumlah' => 1.0,
                        'satuan' => 'Paket',
                        'spesifikasi' => 'Sesuai',
                        'kondisi' => 'Baik',
                        'bku_id' => (int) $bku->id,
                        'bku_nomor_nota' => $nomorNota,
                    ];
                }

                return [
                    'id' => $bku->id,
                    'nomor_nota' => $nomorNota,
                    'toko_penerima' => $this->shpBkuService->resolveTokoPenerima($bku),
                    'uraian' => $uraian,
                    'tanggal' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                    'tahap' => $tanggalCarbon ? ($tanggalCarbon->month <= 6 ? 'Tahap 1' : 'Tahap 2') : '',
                    'nominal' => $nominal,
                    'penganggaran_id' => $bku->$penganggaranFk,
                    'tahun_anggaran' => $penganggaran?->tahun_anggaran ? (string) $penganggaran->tahun_anggaran : '',
                    'jenis_nip_kepala_sekolah' => $jenisNipKs,
                    'items' => $defaultItems,
                    'prefill' => [
                        'tanggal_shp' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                        'nomor_sp' => $sp?->nomor_sp ?? '',
                        'tanggal_sp' => $sp?->tanggal_sp ? Carbon::parse($sp->tanggal_sp)->format('Y-m-d') : '',
                        'nama_pekerjaan' => $uraian,
                        'alokasi_anggaran' => $variantTitle,
                        'pemeriksa_nama' => $penganggaran?->kepala_sekolah ?? '',
                        'pemeriksa_nip' => $penganggaran?->nip_kepala_sekolah ?? '',
                        'pemeriksa_jabatan' => 'Kepala Sekolah',
                        'nama_satuan_pendidikan' => $sekolah?->nama_sekolah ?? '',
                        'pemeriksa_alamat' => $sekolah?->alamat ?? '',
                        'pemeriksa_telepon' => '',
                        'pihak_pertama_nama' => $sp?->pihak_kedua_penanggung_jawab
                            ?: $bast?->pihak_pertama_nama
                            ?: ($bku->nama_penerima_pembayaran ?? $bku->nama_toko ?? ''),
                        'pihak_pertama_jabatan' => $bast?->pihak_pertama_jabatan ?? '',
                        'pihak_pertama_instansi' => $sp?->pihak_kedua_nama_perusahaan
                            ?: $bast?->pihak_pertama_instansi
                            ?: ($bku->nama_toko ?? ''),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting available BKU for SHP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengambil data BKU yang tersedia.'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $shp = ($this->Shp)::findOrFail($id);
            $shp->delete();

            return response()->json(['success' => true, 'message' => 'SHP berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting SHP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus SHP'], 500);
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

    private function renderPdf(Request $request, $id, bool $isPreview = false)
    {
        try {
            $shp = ($this->Shp)::with([
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
                'penganggaran.sekolah',
                'sekolah',
            ])->findOrFail($id);

            $combined = $this->shpBkuService->collectCombinedData($shp);
            $primaryBku = $shp->bukuKasUmum ?? $combined['bkus']->first();
            $sekolah = $shp->sekolah ?? $shp->penganggaran?->sekolah ?? SekolahProfile::first();
            $items = $this->shpBkuService->resolveEffectiveItems($shp, $combined);

            $tanggalShpObj = $shp->tanggal_shp
                ? Carbon::parse($shp->tanggal_shp)
                : ($primaryBku?->tanggal_transaksi ? Carbon::parse($primaryBku->tanggal_transaksi) : Carbon::now());

            $hariShp = $this->formatHariIndonesia($tanggalShpObj->format('l'));
            $tanggalTerbilang = ucwords($this->convertToText((int) $tanggalShpObj->format('j')));
            $bulanShp = $this->formatBulanIndonesia($tanggalShpObj->format('F'));
            $tahunTerbilang = ucwords($this->convertToText((int) $tanggalShpObj->format('Y')));

            $tanggalSpFormatted = $this->formatTanggalIndonesia($shp->tanggal_sp);
            $labelIdPemeriksa = OfficialIdLabel::forKepalaSekolah($shp->penganggaran);

            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '11pt'), '11pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $data = [
                'shp' => $shp,
                'bku' => $primaryBku,
                'sekolah' => $sekolah,
                'items' => $items,
                'hariShp' => $hariShp,
                'tanggalTerbilang' => $tanggalTerbilang,
                'bulanShp' => $bulanShp,
                'tahunTerbilang' => $tahunTerbilang,
                'tanggalShpObj' => $tanggalShpObj,
                'tanggalSpFormatted' => $tanggalSpFormatted,
                'labelIdPemeriksa' => $labelIdPemeriksa,
                'alokasiAnggaran' => $shp->alokasi_anggaran ?: VariantConfig::title($this->variant),
                'namaPekerjaan' => $shp->nama_pekerjaan ?: $combined['uraian_summary'],
                'fontSize' => $fontSize,
            ];

            $pdf = Pdf::loadView('pelengkap.shp_pdf', $data);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }

            $safeNomor = str_replace(['/', '\\'], '_', $shp->nomor_shp ?: $shp->id);

            return $pdf->stream('SHP_'.$safeNomor.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering SHP PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF SHP');
        }
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SHP,
            $template,
            $templateService,
            fn () => $this->loadShpForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SHP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_shp ?: $record->nama_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SHP,
            $template,
            $templateService,
            fn () => $this->loadShpForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SHP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_shp ?: $record->nama_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_SHP,
            $template,
            $templateService,
            fn () => $this->loadShpForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SHP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_shp ?: $record->nama_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadShpForCustom($id)
    {
        return ($this->Shp)::with([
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

    private function formatTanggalIndonesia(mixed $date): string
    {
        if (! $date) {
            return '-';
        }
        $obj = Carbon::parse($date);
        $bulan = $this->formatBulanIndonesia($obj->format('F'));

        return $obj->format('d').' '.$bulan.' '.$obj->format('Y');
    }

    private function formatHariIndonesia(string $dayEnglish): string
    {
        return match ($dayEnglish) {
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
            default => $dayEnglish,
        };
    }

    private function formatBulanIndonesia(string $monthEnglish): string
    {
        return match ($monthEnglish) {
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
            default => $monthEnglish,
        };
    }

    private function convertToText($number): string
    {
        $number = (int) round((float) $number);
        $units = ['', 'ribu', 'juta', 'miliar', 'triliun'];
        $words = [];

        if ($number === 0) {
            return 'nol';
        }

        $unitIndex = 0;
        while ($number > 0) {
            $chunk = $number % 1000;
            if ($chunk !== 0) {
                $chunkWords = $this->convertChunk($chunk);
                if ($unitIndex > 0) {
                    $chunkWords .= ' '.$units[$unitIndex];
                }
                array_unshift($words, $chunkWords);
            }
            $number = (int) floor($number / 1000);
            $unitIndex++;
        }

        $result = implode(' ', $words);
        $result = str_replace('satu ratus', 'seratus', $result);
        $result = preg_replace('/\bsatu ribu\b/', 'seribu', $result) ?? $result;

        return trim(preg_replace('/\s+/', ' ', $result) ?? $result);
    }

    private function convertChunk(int $number): string
    {
        $ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($number < 12) {
            return $ones[$number];
        }
        if ($number < 20) {
            return $ones[$number - 10].' belas';
        }
        if ($number < 100) {
            return trim($ones[(int) floor($number / 10)].' puluh '.$ones[$number % 10]);
        }

        return trim($ones[(int) floor($number / 100)].' ratus '.$this->convertChunk($number % 100));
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
