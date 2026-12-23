<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\ExternalStorageNotReadyException;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\BapBkuService;
use App\Services\ExternalStorageService;
use App\Services\ImageOptimizationService;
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

class BapController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $Bap;

    protected BapBkuService $bapBkuService;

    public function __construct(?BapBkuService $bapBkuService = null)
    {
        $this->bapBkuService = $bapBkuService ?? app(BapBkuService::class);

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->Bap = VariantConfig::getModelClass('bap', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/Bap/Index');
    }

    public function search(Request $request)
    {
        try {
            $search = trim((string) $request->input('search', ''));
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query = ($this->Bap)::with([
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
                    $q->where('nomor_bap', $like, "%{$search}%")
                        ->orWhere('pihak_pertama_nama', $like, "%{$search}%")
                        ->orWhere('pihak_kedua_nama', $like, "%{$search}%")
                        ->orWhere('pihak_kedua_instansi', $like, "%{$search}%")
                        ->orWhere('uraian_pekerjaan', $like, "%{$search}%")
                        ->orWhereHas('bukuKasUmum', $applyBkuSearch)
                        ->orWhereHas('bukuKasUmums', $applyBkuSearch);
                });
            }

            $baps = $query->latest()->paginate(10);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $formatted = $baps->map(function ($bap, $index) use ($baps, $penganggaranFk) {
                $number = ($baps->currentPage() - 1) * $baps->perPage() + $index + 1;
                $combined = $this->bapBkuService->collectCombinedData($bap);
                $primaryBku = $bap->bukuKasUmum ?? $combined['bkus']->first();
                $nominal = $bap->nominal !== null ? (float) $bap->nominal : (float) $combined['total'];
                $fotos = $this->formatPhotosForClient($bap->foto_dokumentasi);
                $jenisNipKs = OfficialIdLabel::normalize($bap->penganggaran?->jenis_nip_kepala_sekolah ?? null);

                return [
                    'id' => $bap->id,
                    'number' => $number,
                    'nomor_bap' => $bap->nomor_bap,
                    'uraian' => $bap->uraian_pekerjaan ?: $combined['uraian_summary'],
                    'nomor_nota_list' => $combined['nomor_nota_list'],
                    'nomor_nota_display' => $combined['nomor_nota_display'],
                    'bku_count' => count($combined['bku_ids']),
                    'bku_ids' => $combined['bku_ids'],
                    'bku_items' => $combined['bku_items'],
                    'total_nominal' => $combined['total'],
                    'combined_items' => $combined['items'],
                    'tahun_anggaran_id' => $bap->$penganggaranFk,
                    'tahun_anggaran' => $bap->penganggaran?->tahun_anggaran ? (string) $bap->penganggaran->tahun_anggaran : '',
                    'tanggal' => $bap->tanggal_bap
                        ? Carbon::parse($bap->tanggal_bap)->format('d/m/Y')
                        : ($primaryBku?->tanggal_transaksi ? Carbon::parse($primaryBku->tanggal_transaksi)->format('d/m/Y') : '-'),
                    'tanggal_bap_raw' => $bap->tanggal_bap
                        ? Carbon::parse($bap->tanggal_bap)->format('Y-m-d')
                        : ($primaryBku?->tanggal_transaksi ? Carbon::parse($primaryBku->tanggal_transaksi)->format('Y-m-d') : ''),
                    'pihak_pertama_nama' => $bap->pihak_pertama_nama,
                    'pihak_pertama_nip' => $bap->pihak_pertama_nip,
                    'pihak_pertama_jabatan' => $bap->pihak_pertama_jabatan,
                    'pihak_pertama_alamat' => $bap->pihak_pertama_alamat,
                    'jenis_nip_kepala_sekolah' => $jenisNipKs,
                    'pihak_kedua_nama' => $bap->pihak_kedua_nama,
                    'pihak_kedua_jabatan' => $bap->pihak_kedua_jabatan,
                    'pihak_kedua_instansi' => $bap->pihak_kedua_instansi,
                    'pihak_kedua_alamat' => $bap->pihak_kedua_alamat,
                    'nomor_sp' => $bap->nomor_sp,
                    'tanggal_sp_raw' => $bap->tanggal_sp ? Carbon::parse($bap->tanggal_sp)->format('Y-m-d') : '',
                    'uraian_pekerjaan' => $bap->uraian_pekerjaan,
                    'nomor_pemeriksaan' => $bap->nomor_pemeriksaan,
                    'tanggal_pemeriksaan_raw' => $bap->tanggal_pemeriksaan ? Carbon::parse($bap->tanggal_pemeriksaan)->format('Y-m-d') : '',
                    'persentase_pekerjaan' => $bap->persentase_pekerjaan ?: '100%',
                    'nama_kegiatan' => $bap->nama_kegiatan,
                    'nominal' => $nominal,
                    'terbilang' => ucwords($this->convertToText($nominal).' Rupiah'),
                    'foto_dokumentasi' => $fotos,
                    'foto_count' => count($fotos),
                    'tampilkan_foto_pdf' => (bool) $bap->tampilkan_foto_pdf,
                    'custom_variables' => is_array($bap->custom_variables) ? $bap->custom_variables : [],
                    'buku_kas_umum_id' => $bap->buku_kas_umum_id,
                    'kinerja_buku_kas_umum_id' => $bap->kinerja_buku_kas_umum_id ?? null,
                    'silpa_buku_kas_umum_id' => $bap->silpa_buku_kas_umum_id ?? null,
                    'kinerja_silpa_buku_kas_umum_id' => $bap->kinerja_silpa_buku_kas_umum_id ?? null,
                    'bosda_buku_kas_umum_id' => $bap->bosda_buku_kas_umum_id ?? null,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'bap.preview'), $bap->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'bap.pdf'), $bap->id),
                    'delete_data' => [
                        'id' => $bap->id,
                        'uraian' => 'BAP '.($bap->nomor_bap ?: 'Tanpa Nomor'),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $baps->total(),
                'pagination' => [
                    'current_page' => $baps->currentPage(),
                    'last_page' => $baps->lastPage(),
                    'per_page' => $baps->perPage(),
                    'total' => $baps->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching BAP: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari data BAP.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();
            $validated = $request->validate(array_merge([
                $bkuFk => 'required_without:bku_ids|nullable|exists:'.$bkuTable.',id',
                'bku_ids' => 'nullable|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_bap' => 'nullable|string|max:255',
                'tanggal_bap' => 'nullable|date',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_nip' => 'nullable|string|max:100',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_alamat' => 'nullable|string|max:1000',
                'pihak_kedua_nama' => 'nullable|string|max:255',
                'pihak_kedua_jabatan' => 'nullable|string|max:255',
                'pihak_kedua_instansi' => 'nullable|string|max:255',
                'pihak_kedua_alamat' => 'nullable|string|max:1000',
                'nomor_sp' => 'nullable|string|max:255',
                'tanggal_sp' => 'nullable|date',
                'uraian_pekerjaan' => 'nullable|string|max:2000',
                'nomor_pemeriksaan' => 'nullable|string|max:255',
                'tanggal_pemeriksaan' => 'nullable|date',
                'persentase_pekerjaan' => 'nullable|string|max:50',
                'nama_kegiatan' => 'nullable|string|max:1000',
                'nominal' => 'nullable|numeric|min:0',
                'tampilkan_foto_pdf' => 'nullable',
                'custom_variables' => 'nullable',
            ], $this->photoValidationRules()), $this->photoValidationMessages());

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
                'shp',
                'shpLinks',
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

            $conflictingBkuIds = $this->bapBkuService->existingBapBkuIds($this->variant, $bkuIds);
            if ($conflictingBkuIds !== []) {
                $message = count($bkuIds) === 1
                    ? 'BAP untuk transaksi BKU ini sudah ada.'
                    : 'Salah satu atau lebih transaksi BKU sudah terdaftar pada BAP lain.';

                return response()->json(['success' => false, 'message' => $message], 422);
            }

            $orderedBkus = collect($bkuIds)
                ->map(static fn (int $id) => $bkuModels->get($id))
                ->filter()
                ->values();
            $bukuKasUmum = $orderedBkus->first();

            $combinedTotal = (float) $orderedBkus->sum(fn ($bku) => $this->resolveBkuTotal($bku));
            $combinedUraian = $orderedBkus
                ->map(fn ($bku) => $this->bapBkuService->resolveUraian($bku))
                ->filter(static fn (string $u) => $u !== '' && $u !== '-')
                ->unique()
                ->implode(', ');

            $sekolah = $bukuKasUmum->penganggaran?->sekolah ?: SekolahProfile::first();
            $sekolahId = $bukuKasUmum->penganggaran?->sekolah_id ?: ($sekolah?->id ?? null);

            $sp = $bukuKasUmum->resolvedSuratPesanan();
            $shp = $bukuKasUmum->resolvedShp();
            $bast = $bukuKasUmum->resolvedBast();

            // Simpan foto hanya setelah seluruh validasi BKU/konflik lulus
            $uploadedFiles = $request->file('foto_files', []);
            $captions = $request->input('foto_captions', []);
            $fotos = $this->storeUploadedPhotos(
                is_array($uploadedFiles) ? $uploadedFiles : [],
                is_array($captions) ? $captions : [],
            );

            $bap = DB::transaction(function () use ($request, $validated, $bukuKasUmum, $bkuIds, $sekolah, $sekolahId, $penganggaranFk, $bkuFk, $sp, $shp, $bast, $combinedTotal, $combinedUraian, $fotos) {
                $bap = new ($this->Bap);
                $bap->sekolah_id = $sekolahId;
                $bap->$penganggaranFk = $bukuKasUmum->$penganggaranFk;
                $bap->$bkuFk = $bukuKasUmum->id;
                $bap->nomor_bap = $validated['nomor_bap'] ?? null;
                $bap->tanggal_bap = $validated['tanggal_bap'] ?? ($bukuKasUmum->tanggal_transaksi ? Carbon::parse($bukuKasUmum->tanggal_transaksi)->format('Y-m-d') : null);

                $bap->pihak_pertama_nama = $validated['pihak_pertama_nama'] ?? ($bukuKasUmum->penganggaran?->kepala_sekolah ?? null);
                $bap->pihak_pertama_nip = $validated['pihak_pertama_nip'] ?? ($bukuKasUmum->penganggaran?->nip_kepala_sekolah ?? null);
                $bap->pihak_pertama_jabatan = $validated['pihak_pertama_jabatan'] ?? ('Kepala Sekolah '.($sekolah?->nama_sekolah ?? '')) ?: 'Kepala Sekolah';
                $bap->pihak_pertama_alamat = $validated['pihak_pertama_alamat'] ?? ($sekolah?->alamat ?? null);

                $bap->pihak_kedua_nama = $validated['pihak_kedua_nama'] ?? ($sp?->pihak_kedua_penanggung_jawab ?: $bast?->pihak_pertama_nama ?: ($bukuKasUmum->nama_penerima_pembayaran ?? $bukuKasUmum->nama_toko ?? null));
                $bap->pihak_kedua_jabatan = $validated['pihak_kedua_jabatan'] ?? ($bast?->pihak_pertama_jabatan ?? 'Direktur / Pimpinan');
                $bap->pihak_kedua_instansi = $validated['pihak_kedua_instansi'] ?? ($sp?->pihak_kedua_nama_perusahaan ?: $bast?->pihak_pertama_instansi ?: ($bukuKasUmum->nama_toko ?? null));
                $bap->pihak_kedua_alamat = $validated['pihak_kedua_alamat'] ?? ($sp?->pihak_kedua_alamat ?: $bast?->pihak_pertama_alamat ?: ($bukuKasUmum->alamat_toko ?? null));

                $bap->nomor_sp = $validated['nomor_sp'] ?? ($sp?->nomor_sp ?? null);
                $bap->tanggal_sp = $validated['tanggal_sp'] ?? ($sp?->tanggal_sp ?? null);
                $bap->uraian_pekerjaan = ($validated['uraian_pekerjaan'] ?? '') !== ''
                    ? $validated['uraian_pekerjaan']
                    : ($combinedUraian !== '' ? $combinedUraian : null);

                $bap->nomor_pemeriksaan = $validated['nomor_pemeriksaan'] ?? ($shp?->nomor_shp ?: $bast?->nomor_bast);
                $bap->tanggal_pemeriksaan = $validated['tanggal_pemeriksaan'] ?? ($shp?->tanggal_shp ?: $bast?->tanggal_bast);
                $bap->persentase_pekerjaan = ($validated['persentase_pekerjaan'] ?? '') !== '' ? $validated['persentase_pekerjaan'] : '100%';
                $bap->nama_kegiatan = ($validated['nama_kegiatan'] ?? '') !== '' ? $validated['nama_kegiatan'] : 'Kegiatan Biaya Operasional Sekolah';

                $bap->nominal = array_key_exists('nominal', $validated) && $validated['nominal'] !== null
                    ? (float) $validated['nominal']
                    : $combinedTotal;
                $bap->foto_dokumentasi = $fotos;
                $bap->tampilkan_foto_pdf = $request->has('tampilkan_foto_pdf')
                    ? filter_var($request->input('tampilkan_foto_pdf'), FILTER_VALIDATE_BOOLEAN)
                    : true;
                $bap->custom_variables = $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables')));

                $bap->save();
                $bap->syncBukuKasUmums($bkuIds);

                return $bap;
            });

            $responseData = $bap->toArray();
            $responseData['bku_ids'] = $bkuIds;

            return response()->json([
                'success' => true,
                'message' => 'BAP berhasil dibuat!',
                'data' => $responseData,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error creating BAP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal membuat BAP'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $bap = ($this->Bap)::findOrFail($id);
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();

            $validated = $request->validate(array_merge([
                'bku_ids' => 'sometimes|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_bap' => 'nullable|string|max:255',
                'tanggal_bap' => 'nullable|date',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_nip' => 'nullable|string|max:100',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_alamat' => 'nullable|string|max:1000',
                'pihak_kedua_nama' => 'nullable|string|max:255',
                'pihak_kedua_jabatan' => 'nullable|string|max:255',
                'pihak_kedua_instansi' => 'nullable|string|max:255',
                'pihak_kedua_alamat' => 'nullable|string|max:1000',
                'nomor_sp' => 'nullable|string|max:255',
                'tanggal_sp' => 'nullable|date',
                'uraian_pekerjaan' => 'nullable|string|max:2000',
                'nomor_pemeriksaan' => 'nullable|string|max:255',
                'tanggal_pemeriksaan' => 'nullable|date',
                'persentase_pekerjaan' => 'nullable|string|max:50',
                'nama_kegiatan' => 'nullable|string|max:1000',
                'nominal' => 'nullable|numeric|min:0',
                'tampilkan_foto_pdf' => 'nullable',
                'existing_fotos' => 'nullable',
                'custom_variables' => 'nullable',
            ], $this->photoValidationRules()), $this->photoValidationMessages());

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

                $conflictingBkuIds = $this->bapBkuService->existingBapBkuIds($this->variant, $bkuIds, (int) $bap->id);
                if ($conflictingBkuIds !== []) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu atau lebih transaksi BKU sudah terdaftar pada BAP lain.',
                    ], 422);
                }

                $primaryBku = $bkuModels->get($bkuIds[0]);
            }

            $oldPhotos = is_array($bap->foto_dokumentasi) ? $bap->foto_dokumentasi : [];
            $oldPathsByKey = [];
            foreach ($oldPhotos as $item) {
                if (is_array($item) && ! empty($item['path'])) {
                    $oldPathsByKey[$item['path']] = $item;
                }
            }

            $retainedPhotos = [];
            if ($request->has('existing_fotos')) {
                $existingRaw = $this->decodeJsonOrArray($request->input('existing_fotos'));
                foreach ($existingRaw as $item) {
                    if (! is_array($item) || empty($item['path']) || ! isset($oldPathsByKey[$item['path']])) {
                        continue;
                    }
                    $retainedPhotos[] = [
                        'path' => $item['path'],
                        'caption' => trim((string) ($item['caption'] ?? '')),
                        'original_name' => (string) ($oldPathsByKey[$item['path']]['original_name'] ?? basename($item['path'])),
                    ];
                }
            } else {
                $retainedPhotos = $oldPhotos;
            }

            $uploadedFiles = $request->file('foto_files', []);
            $captions = $request->input('foto_captions', []);
            $newPhotos = $this->storeUploadedPhotos(
                is_array($uploadedFiles) ? $uploadedFiles : [],
                is_array($captions) ? $captions : [],
            );

            $finalPhotos = array_merge($retainedPhotos, $newPhotos);
            $retainedPathLookup = array_fill_keys(array_column($retainedPhotos, 'path'), true);

            $updateData = collect($validated)->only([
                'nomor_bap',
                'tanggal_bap',
                'pihak_pertama_nama',
                'pihak_pertama_nip',
                'pihak_pertama_jabatan',
                'pihak_pertama_alamat',
                'pihak_kedua_nama',
                'pihak_kedua_jabatan',
                'pihak_kedua_instansi',
                'pihak_kedua_alamat',
                'nomor_sp',
                'tanggal_sp',
                'uraian_pekerjaan',
                'nomor_pemeriksaan',
                'tanggal_pemeriksaan',
                'persentase_pekerjaan',
                'nama_kegiatan',
                'nominal',
            ])->all();

            $updateData['foto_dokumentasi'] = $finalPhotos;
            if ($request->has('tampilkan_foto_pdf')) {
                $updateData['tampilkan_foto_pdf'] = filter_var($request->input('tampilkan_foto_pdf'), FILTER_VALIDATE_BOOLEAN);
            }
            if ($request->has('custom_variables')) {
                $updateData['custom_variables'] = $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables')));
            }

            DB::transaction(function () use ($bap, $updateData, $bkuIds, $primaryBku, $bkuFk, $penganggaranFk) {
                if ($bkuIds !== null && $primaryBku) {
                    $updateData[$bkuFk] = $primaryBku->id;
                    $updateData[$penganggaranFk] = $primaryBku->$penganggaranFk;
                }

                $bap->update($updateData);

                if ($bkuIds !== null) {
                    $bap->syncBukuKasUmums($bkuIds);
                }
            });

            foreach (array_keys($oldPathsByKey) as $oldPath) {
                if (! isset($retainedPathLookup[$oldPath])) {
                    $this->deleteStoredBapPhoto($oldPath);
                }
            }

            return response()->json(['success' => true, 'message' => 'BAP berhasil diperbarui!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error updating BAP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengubah BAP'], 500);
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

    /**
     * @return array<string, string>
     */
    protected function photoValidationRules(): array
    {
        return [
            'foto_files' => 'nullable|array',
            'foto_files.*' => 'image|mimes:jpeg,png,jpg,webp|max:4096',
            'foto_captions' => 'nullable|array',
            'foto_captions.*' => 'nullable|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function photoValidationMessages(): array
    {
        return [
            'foto_files.*.image' => 'Setiap berkas dokumentasi harus berupa gambar.',
            'foto_files.*.mimes' => 'Format foto dokumentasi harus PNG, JPG, JPEG, atau WEBP.',
            'foto_files.*.max' => 'Ukuran setiap foto dokumentasi maksimal 4 MB.',
        ];
    }

    /**
     * @param  array<int|string, mixed>  $uploadedFiles
     * @param  array<int|string, mixed>  $captions
     * @return array<int, array{path: string, caption: string, original_name: string}>
     */
    protected function storeUploadedPhotos(array $uploadedFiles, array $captions): array
    {
        $imageOptimizer = app(ImageOptimizationService::class);
        $stored = [];

        foreach ($uploadedFiles as $idx => $file) {
            if (! $file) {
                continue;
            }

            $optimized = $imageOptimizer->storeWithPreset(
                $file,
                'bap_dokumentasi',
                'public',
                ImageOptimizationService::PRESET_DOCUMENT_PHOTO,
            );
            $path = $optimized['path'];
            if (is_string($path) && $path !== '') {
                $stored[] = [
                    'path' => $path,
                    'caption' => trim((string) ($captions[$idx] ?? '')),
                    'original_name' => (string) $file->getClientOriginalName(),
                ];
            }
        }

        return $stored;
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
            Log::error('Error getting tahun anggaran BAP: '.$e->getMessage());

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
            $excludeBapId = $request->filled('bap_id') ? (int) $request->input('bap_id') : null;
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $query = ($this->BukuKasUmum)::with([
                'penganggaran.sekolah',
                'uraianDetails',
                'suratPesanan',
                'suratPesananLinks',
                'shp',
                'shpLinks',
                'bast',
                'bastLinks',
            ])
                ->withoutBap($excludeBapId)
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
            $bkuItems = $query->orderBy('tanggal_transaksi', 'desc')->get();

            $formatted = $bkuItems->map(function ($bku) use ($sekolahFallback, $penganggaranFk) {
                $penganggaran = $bku->penganggaran;
                $sekolah = $penganggaran?->sekolah ?: $sekolahFallback;
                $sp = $bku->resolvedSuratPesanan();
                $shp = $bku->resolvedShp();
                $bast = $bku->resolvedBast();
                $nominal = $this->resolveBkuTotal($bku);
                $uraian = $this->bapBkuService->resolveUraian($bku);
                $tanggalCarbon = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi) : null;
                $jenisNipKs = OfficialIdLabel::normalize($penganggaran?->jenis_nip_kepala_sekolah ?? null);

                return [
                    'id' => $bku->id,
                    'nomor_nota' => $this->bapBkuService->resolveNomorNota($bku),
                    'toko_penerima' => $this->bapBkuService->resolveTokoPenerima($bku),
                    'uraian' => $uraian,
                    'tanggal' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                    'tahap' => $tanggalCarbon ? ($tanggalCarbon->month <= 6 ? 'Tahap 1' : 'Tahap 2') : '',
                    'nominal' => $nominal,
                    'penganggaran_id' => $bku->$penganggaranFk,
                    'tahun_anggaran' => $penganggaran?->tahun_anggaran ? (string) $penganggaran->tahun_anggaran : '',
                    'jenis_nip_kepala_sekolah' => $jenisNipKs,
                    'prefill' => [
                        'tanggal_bap' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                        'pihak_pertama_nama' => $penganggaran?->kepala_sekolah ?? '',
                        'pihak_pertama_nip' => $penganggaran?->nip_kepala_sekolah ?? '',
                        'pihak_pertama_jabatan' => trim('Kepala Sekolah '.($sekolah?->nama_sekolah ?? '')),
                        'pihak_pertama_alamat' => $sekolah?->alamat ?? '',
                        'pihak_kedua_nama' => $sp?->pihak_kedua_penanggung_jawab
                            ?: $bast?->pihak_pertama_nama
                            ?: ($bku->nama_penerima_pembayaran ?? $bku->nama_toko ?? ''),
                        'pihak_kedua_jabatan' => $bast?->pihak_pertama_jabatan ?: 'Direktur',
                        'pihak_kedua_instansi' => $sp?->pihak_kedua_nama_perusahaan
                            ?: $bast?->pihak_pertama_instansi
                            ?: ($bku->nama_toko ?? ''),
                        'pihak_kedua_alamat' => $sp?->pihak_kedua_alamat
                            ?: $bast?->pihak_pertama_alamat
                            ?: ($bku->alamat_toko ?? ''),
                        'nomor_sp' => $sp?->nomor_sp ?? '',
                        'tanggal_sp' => $sp?->tanggal_sp ? Carbon::parse($sp->tanggal_sp)->format('Y-m-d') : '',
                        'uraian_pekerjaan' => $uraian,
                        'nomor_pemeriksaan' => $shp?->nomor_shp ?: ($bast?->nomor_bast ?? ''),
                        'tanggal_pemeriksaan' => $shp?->tanggal_shp
                            ? Carbon::parse($shp->tanggal_shp)->format('Y-m-d')
                            : ($bast?->tanggal_bast ? Carbon::parse($bast->tanggal_bast)->format('Y-m-d') : ''),
                        'persentase_pekerjaan' => '100%',
                        'nama_kegiatan' => 'Kegiatan Biaya Operasional Sekolah',
                        'nominal' => $nominal,
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting available BKU for BAP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengambil data BKU yang tersedia.'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $bap = ($this->Bap)::findOrFail($id);
            $fotos = is_array($bap->foto_dokumentasi) ? $bap->foto_dokumentasi : [];
            foreach ($fotos as $item) {
                if (is_array($item) && ! empty($item['path'])) {
                    $this->deleteStoredBapPhoto($item['path']);
                }
            }
            $bap->delete();

            return response()->json(['success' => true, 'message' => 'BAP berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting BAP: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus BAP'], 500);
        }
    }

    /**
     * Serve foto dokumentasi pembayaran BAP secara aman langsung dari disk public.
     */
    public function serveBapMedia(string $filename)
    {
        $cleanName = basename($filename);
        if ($cleanName === '' || $cleanName !== $filename || ! preg_match('/^[A-Za-z0-9._-]+$/', $cleanName)) {
            abort(404);
        }

        $relativePath = 'bap_dokumentasi/'.$cleanName;
        $fullPath = app(ExternalStorageService::class)->resolveReadPath(
            ExternalStorageService::VISIBILITY_PUBLIC,
            $relativePath,
        );

        if ($fullPath === null || ! is_file($fullPath) || ! is_readable($fullPath)) {
            abort(404);
        }

        $mime = @mime_content_type($fullPath) ?: 'application/octet-stream';
        if (! str_starts_with($mime, 'image/')) {
            abort(404);
        }

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
            $bap = ($this->Bap)::with([
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
                'penganggaran.sekolah',
                'sekolah',
            ])->findOrFail($id);

            $combined = $this->bapBkuService->collectCombinedData($bap);
            $bku = $bap->bukuKasUmum ?? $combined['bkus']->first();
            $sekolah = $bap->sekolah ?? $bap->penganggaran?->sekolah ?? SekolahProfile::first();
            $nominal = $bap->nominal !== null ? (float) $bap->nominal : (float) $combined['total'];
            $terbilangText = ucwords($this->convertToText($nominal).' Rupiah');

            $tanggalBapObj = $bap->tanggal_bap
                ? Carbon::parse($bap->tanggal_bap)
                : ($bku?->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi) : Carbon::now());

            $hariBap = $this->formatHariIndonesia($tanggalBapObj->format('l'));
            $tanggalTerbilang = ucwords($this->convertToText((int) $tanggalBapObj->format('j')));
            $bulanBap = $this->formatBulanIndonesia($tanggalBapObj->format('F'));
            $tahunTerbilang = ucwords($this->convertToText((int) $tanggalBapObj->format('Y')));

            $tanggalSpFormatted = $this->formatTanggalIndonesia($bap->tanggal_sp);
            $tanggalPemeriksaanFormatted = $this->formatTanggalIndonesia($bap->tanggal_pemeriksaan);

            $labelIdPihakPertama = OfficialIdLabel::forKepalaSekolah($bap->penganggaran);

            $namaSekolahParts = array_filter([
                $sekolah?->nama_sekolah,
                $sekolah?->kecamatan,
            ]);
            $namaSekolahLengkap = $namaSekolahParts !== []
                ? implode(' - ', $namaSekolahParts)
                : 'Sekolah';

            $includePhotos = (bool) $bap->tampilkan_foto_pdf && $request->query('includePhotos', '1') !== '0';
            $fotoDataUris = $includePhotos ? $this->buildPhotoDataUris($bap->foto_dokumentasi) : [];

            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '11pt'), '11pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $data = [
                'bap' => $bap,
                'bku' => $bku,
                'sekolah' => $sekolah,
                'hariBap' => $hariBap,
                'tanggalTerbilang' => $tanggalTerbilang,
                'bulanBap' => $bulanBap,
                'tahunTerbilang' => $tahunTerbilang,
                'tanggalSpFormatted' => $tanggalSpFormatted,
                'tanggalPemeriksaanFormatted' => $tanggalPemeriksaanFormatted,
                'labelIdPihakPertama' => $labelIdPihakPertama,
                'namaSekolahLengkap' => $namaSekolahLengkap,
                'nominal' => $nominal,
                'terbilangText' => $terbilangText,
                'fotoDataUris' => $fotoDataUris,
                'fontSize' => $fontSize,
            ];

            $pdf = Pdf::loadView('pelengkap.bap_pdf', $data);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }

            $safeNomor = str_replace(['/', '\\'], '_', $bap->nomor_bap ?: $bap->id);

            return $pdf->stream('BAP_'.$safeNomor.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering BAP PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF BAP');
        }
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_BAP,
            $template,
            $templateService,
            fn () => $this->loadBapForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bap ?: $record->uraian_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_BAP,
            $template,
            $templateService,
            fn () => $this->loadBapForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bap ?: $record->uraian_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_BAP,
            $template,
            $templateService,
            fn () => $this->loadBapForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'BAP_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_bap ?: $record->uraian_pekerjaan ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadBapForCustom($id)
    {
        return ($this->Bap)::with([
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
     * @return array<int, array{path: string, url: string, caption: string, original_name: string}>
     */
    private function formatPhotosForClient(mixed $rawPhotos): array
    {
        if (! is_array($rawPhotos)) {
            return [];
        }

        $result = [];
        foreach ($rawPhotos as $item) {
            if (! is_array($item) || empty($item['path'])) {
                continue;
            }
            $filename = basename((string) $item['path']);
            $result[] = [
                'path' => (string) $item['path'],
                'url' => route('bap-media.show', ['filename' => $filename]),
                'caption' => (string) ($item['caption'] ?? ''),
                'original_name' => (string) ($item['original_name'] ?? $filename),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{data_uri: string, caption: string}>
     */
    private function buildPhotoDataUris(mixed $rawPhotos): array
    {
        if (! is_array($rawPhotos)) {
            return [];
        }

        $uris = [];
        foreach ($rawPhotos as $item) {
            if (! is_array($item) || empty($item['path'])) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', (string) $item['path']), '/');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }

            $fullPath = app(ExternalStorageService::class)->resolveReadPath(
                ExternalStorageService::VISIBILITY_PUBLIC,
                $rel,
            );

            if ($fullPath === null || ! is_file($fullPath) || ! is_readable($fullPath)) {
                continue;
            }

            $mime = @mime_content_type($fullPath) ?: '';
            if (! str_starts_with($mime, 'image/')) {
                continue;
            }

            $bytes = @file_get_contents($fullPath);
            if ($bytes === false) {
                continue;
            }

            $uris[] = [
                'data_uri' => 'data:'.$mime.';base64,'.base64_encode($bytes),
                'caption' => (string) ($item['caption'] ?? ''),
            ];
        }

        return $uris;
    }

    private function deleteStoredBapPhoto(?string $path): void
    {
        if (! is_string($path) || trim($path) === '') {
            return;
        }
        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (! str_starts_with($normalized, 'bap_dokumentasi/')) {
            return;
        }
        app(ExternalStorageService::class)->delete(ExternalStorageService::VISIBILITY_PUBLIC, $normalized);
    }

    private function decodeJsonOrArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function resolveBkuTotal(?object $bku): float
    {
        if (! $bku) {
            return 0.0;
        }
        $details = $bku->uraianDetails ?? collect();
        if ($details->isNotEmpty()) {
            $sum = 0.0;
            foreach ($details as $detail) {
                $sum += ((float) ($detail->volume ?? 0) * (float) ($detail->harga_satuan ?? 0));
            }
            if ($sum > 0) {
                return $sum;
            }
        }

        return (float) ($bku->total_transaksi_kotor ?? $bku->dibelanjakan ?? 0);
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
