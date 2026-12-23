<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\SpjTemplateService;
use App\Services\SuratPesananBkuService;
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

class SuratPesananController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $SuratPesanan;

    protected SuratPesananBkuService $suratPesananBkuService;

    public function __construct(?SuratPesananBkuService $suratPesananBkuService = null)
    {
        $this->suratPesananBkuService = $suratPesananBkuService ?? app(SuratPesananBkuService::class);

        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->SuratPesanan = VariantConfig::getModelClass('surat_pesanan', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/SuratPesanan/Index');
    }

    public function search(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

            $query = ($this->SuratPesanan)::with([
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
                        ->orWhere('nomor_nota_arkas', $like, "%{$search}%")
                        ->orWhere('nama_toko', $like, "%{$search}%")
                        ->orWhere('nama_penerima_pembayaran', $like, "%{$search}%");
                };

                $query->where(function ($q) use ($search, $like, $applyBkuSearch) {
                    $q->where('nomor_sp', $like, "%{$search}%")
                        ->orWhere('pihak_kedua_nama_perusahaan', $like, "%{$search}%")
                        ->orWhereHas('bukuKasUmum', $applyBkuSearch)
                        ->orWhereHas('bukuKasUmums', $applyBkuSearch);
                });
            }

            $suratPesanans = $query->latest()->paginate(10);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $formatted = $suratPesanans->map(function ($sp, $index) use ($suratPesanans, $penganggaranFk) {
                $number = ($suratPesanans->currentPage() - 1) * $suratPesanans->perPage() + $index + 1;
                $combined = $this->suratPesananBkuService->collectCombinedData($sp);
                $primaryBku = $sp->bukuKasUmum ?? $combined['bkus']->first();
                $fallbackTanggal = $primaryBku?->tanggal_transaksi;
                $tanggalRaw = $sp->tanggal_sp
                    ? Carbon::parse($sp->tanggal_sp)->format('Y-m-d')
                    : ($fallbackTanggal ? Carbon::parse($fallbackTanggal)->format('Y-m-d') : '');
                $tanggalDisplay = $sp->tanggal_sp
                    ? Carbon::parse($sp->tanggal_sp)->format('d/m/Y')
                    : ($fallbackTanggal ? Carbon::parse($fallbackTanggal)->format('d/m/Y') : '-');

                return [
                    'id' => $sp->id,
                    'number' => $number,
                    'nomor_sp' => $sp->nomor_sp,
                    'uraian' => $combined['uraian_summary'],
                    'nomor_nota_list' => $combined['nomor_nota_list'],
                    'nomor_nota_display' => $combined['nomor_nota_display'],
                    'bku_count' => count($combined['bku_ids']),
                    'bku_ids' => $combined['bku_ids'],
                    'bku_items' => $combined['bku_items'],
                    'total_nominal' => $combined['total'],
                    'tahun_anggaran_id' => $sp->$penganggaranFk,
                    'tahun_anggaran' => $sp->penganggaran?->tahun_anggaran ? (string) $sp->penganggaran->tahun_anggaran : '',
                    'tanggal' => $tanggalDisplay,
                    'tanggal_sp_raw' => $tanggalRaw,
                    'pihak_kesatu_nama' => $sp->pihak_kesatu_nama,
                    'pihak_kesatu_nip' => $sp->pihak_kesatu_nip,
                    'pihak_kesatu_jabatan' => $sp->pihak_kesatu_jabatan,
                    'pihak_kesatu_instansi' => $sp->pihak_kesatu_instansi,
                    'pihak_kesatu_alamat' => $sp->pihak_kesatu_alamat,
                    'pihak_kedua_nama_perusahaan' => $sp->pihak_kedua_nama_perusahaan,
                    'pihak_kedua_penanggung_jawab' => $sp->pihak_kedua_penanggung_jawab,
                    'pihak_kedua_alamat' => $sp->pihak_kedua_alamat,
                    'pihak_kedua_npwp' => $sp->pihak_kedua_npwp,
                    'pihak_kedua_platform' => $sp->pihak_kedua_platform,
                    'waktu_pengiriman' => $sp->waktu_pengiriman,
                    'kondisi_barang' => $sp->kondisi_barang,
                    'ketentuan_pembayaran' => $sp->ketentuan_pembayaran,
                    'sumber_dana' => $sp->sumber_dana,
                    'custom_variables' => is_array($sp->custom_variables) ? $sp->custom_variables : [],
                    'buku_kas_umum_id' => $sp->buku_kas_umum_id,
                    'kinerja_buku_kas_umum_id' => $sp->kinerja_buku_kas_umum_id ?? null,
                    'silpa_buku_kas_umum_id' => $sp->silpa_buku_kas_umum_id ?? null,
                    'kinerja_silpa_buku_kas_umum_id' => $sp->kinerja_silpa_buku_kas_umum_id ?? null,
                    'bosda_buku_kas_umum_id' => $sp->bosda_buku_kas_umum_id ?? null,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'surat-pesanan.preview'), $sp->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'surat-pesanan.pdf'), $sp->id),
                    'uraian_details' => $combined['uraian_details'],
                    'combined_items' => $combined['items'],
                    'delete_data' => [
                        'id' => $sp->id,
                        'uraian' => 'Surat Pesanan '.($sp->nomor_sp ?? 'Tanpa Nomor'),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $suratPesanans->total(),
                'pagination' => [
                    'current_page' => $suratPesanans->currentPage(),
                    'last_page' => $suratPesanans->lastPage(),
                    'per_page' => $suratPesanans->perPage(),
                    'total' => $suratPesanans->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching Surat Pesanan: '.$e->getMessage());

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
                'nomor_sp' => 'nullable|string',
                'tanggal_sp' => 'nullable|date',
                'pihak_kesatu_nama' => 'nullable|string',
                'pihak_kesatu_nip' => 'nullable|string',
                'pihak_kesatu_jabatan' => 'nullable|string',
                'pihak_kesatu_instansi' => 'nullable|string',
                'pihak_kesatu_alamat' => 'nullable|string',
                'pihak_kedua_nama_perusahaan' => 'nullable|string',
                'pihak_kedua_penanggung_jawab' => 'nullable|string',
                'pihak_kedua_alamat' => 'nullable|string',
                'pihak_kedua_npwp' => 'nullable|string',
                'pihak_kedua_platform' => 'nullable|string',
                'waktu_pengiriman' => 'nullable|string',
                'kondisi_barang' => 'nullable|string',
                'ketentuan_pembayaran' => 'nullable|string',
                'sumber_dana' => 'nullable|string',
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

            if ($bkuModels->pluck($penganggaranFk)->unique()->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Semua transaksi BKU yang digabungkan harus berasal dari tahun anggaran yang sama.',
                ], 422);
            }

            $conflictingBkuIds = $this->suratPesananBkuService->existingSuratPesananBkuIds($this->variant, $bkuIds);
            if ($conflictingBkuIds !== []) {
                $message = count($bkuIds) === 1
                    ? 'Surat Pesanan untuk transaksi ini sudah ada'
                    : 'Salah satu atau lebih transaksi BKU sudah terdaftar pada Surat Pesanan lain.';

                return response()->json(['success' => false, 'message' => $message], 422);
            }

            $bukuKasUmum = $bkuModels->get($bkuIds[0]);
            $sekolahId = $bukuKasUmum->penganggaran?->sekolah_id ?: (SekolahProfile::first()->id ?? null);

            $sp = DB::transaction(function () use ($validated, $bukuKasUmum, $bkuIds, $sekolahId, $penganggaranFk, $bkuFk) {
                $sp = new ($this->SuratPesanan);
                $sp->sekolah_id = $sekolahId;
                $sp->$penganggaranFk = $bukuKasUmum->$penganggaranFk;
                $sp->$bkuFk = $bukuKasUmum->id;
                $sp->nomor_sp = $validated['nomor_sp'] ?? null;
                $sp->tanggal_sp = $validated['tanggal_sp'] ?? null;

                $sp->pihak_kesatu_nama = $validated['pihak_kesatu_nama'] ?? null;
                $sp->pihak_kesatu_nip = array_key_exists('pihak_kesatu_nip', $validated)
                    ? $validated['pihak_kesatu_nip']
                    : ($bukuKasUmum->penganggaran->nip_kepala_sekolah ?? null);
                $sp->pihak_kesatu_jabatan = $validated['pihak_kesatu_jabatan'] ?? null;
                $sp->pihak_kesatu_instansi = $validated['pihak_kesatu_instansi'] ?? null;
                $sp->pihak_kesatu_alamat = $validated['pihak_kesatu_alamat'] ?? null;

                $sp->pihak_kedua_nama_perusahaan = $validated['pihak_kedua_nama_perusahaan'] ?? null;
                $sp->pihak_kedua_penanggung_jawab = $validated['pihak_kedua_penanggung_jawab'] ?? null;
                $sp->pihak_kedua_alamat = $validated['pihak_kedua_alamat'] ?? null;
                $sp->pihak_kedua_npwp = $validated['pihak_kedua_npwp'] ?? null;
                $sp->pihak_kedua_platform = $validated['pihak_kedua_platform'] ?? null;

                $sp->waktu_pengiriman = $validated['waktu_pengiriman'] ?? 'Barang harus dikirimkan selambat-lambatnya setelah Surat Pesanan ini disetujui.';
                $sp->kondisi_barang = $validated['kondisi_barang'] ?? 'Barang yang dikirim harus dalam keadaan baru, tidak cacat, dan sesuai dengan spesifikasi yang tertera. PIHAK KESATU berhak menolak barang yang tidak sesuai.';
                $sp->ketentuan_pembayaran = $validated['ketentuan_pembayaran'] ?? 'Pembayaran akan ditransfer ke rekening PIHAK KEDUA setelah seluruh barang diterima dengan baik yang dibuktikan dengan penandatanganan Berita Acara Serah Terima (BAST).';
                $defaultSumberDanaLabel = $this->variant === VariantConfig::BOSDA
                    ? 'dana Bantuan Operasional Sekolah Daerah (BOS Daerah)'
                    : 'dana Bantuan Operasional Satuan Pendidikan (BOSP)';
                $sp->sumber_dana = $validated['sumber_dana'] ?? 'Pembiayaan pengadaan barang ini dibebankan pada '.$defaultSumberDanaLabel.' Tahun Anggaran '.($bukuKasUmum->penganggaran->tahun_anggaran ?? date('Y')).'.';
                $sp->custom_variables = $this->sanitizeCustomVariables($validated['custom_variables'] ?? null);

                $sp->save();
                $sp->syncBukuKasUmums($bkuIds);

                return $sp;
            });

            $responseData = $sp->toArray();
            $responseData['bku_ids'] = $bkuIds;

            return response()->json(['success' => true, 'message' => 'Surat Pesanan berhasil dibuat!', 'data' => $responseData]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error creating Surat Pesanan: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal membuat Surat Pesanan'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $sp = ($this->SuratPesanan)::findOrFail($id);
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);
            $bkuTable = (new $this->BukuKasUmum)->getTable();

            $validated = $request->validate([
                'bku_ids' => 'sometimes|array|min:1',
                'bku_ids.*' => 'integer|distinct|exists:'.$bkuTable.',id',
                'nomor_sp' => 'nullable|string',
                'tanggal_sp' => 'nullable|date',
                'pihak_kesatu_nama' => 'nullable|string',
                'pihak_kesatu_nip' => 'nullable|string',
                'pihak_kesatu_jabatan' => 'nullable|string',
                'pihak_kesatu_instansi' => 'nullable|string',
                'pihak_kesatu_alamat' => 'nullable|string',
                'pihak_kedua_nama_perusahaan' => 'nullable|string',
                'pihak_kedua_penanggung_jawab' => 'nullable|string',
                'pihak_kedua_alamat' => 'nullable|string',
                'pihak_kedua_npwp' => 'nullable|string',
                'pihak_kedua_platform' => 'nullable|string',
                'waktu_pengiriman' => 'nullable|string',
                'kondisi_barang' => 'nullable|string',
                'ketentuan_pembayaran' => 'nullable|string',
                'sumber_dana' => 'nullable|string',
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

                $conflictingBkuIds = $this->suratPesananBkuService->existingSuratPesananBkuIds($this->variant, $bkuIds, (int) $sp->id);
                if ($conflictingBkuIds !== []) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Salah satu atau lebih transaksi BKU sudah terdaftar pada Surat Pesanan lain.',
                    ], 422);
                }

                $primaryBku = $bkuModels->get($bkuIds[0]);
            }

            if (array_key_exists('custom_variables', $validated)) {
                $validated['custom_variables'] = $this->sanitizeCustomVariables($validated['custom_variables']);
            }

            unset($validated['bku_ids']);

            DB::transaction(function () use ($sp, $validated, $bkuIds, $primaryBku, $bkuFk, $penganggaranFk) {
                if ($bkuIds !== null && $primaryBku) {
                    $validated[$bkuFk] = $primaryBku->id;
                    $validated[$penganggaranFk] = $primaryBku->$penganggaranFk;
                }

                $sp->update($validated);

                if ($bkuIds !== null) {
                    $sp->syncBukuKasUmums($bkuIds);
                }
            });

            return response()->json(['success' => true, 'message' => 'Surat Pesanan berhasil diubah!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating Surat Pesanan: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengubah Surat Pesanan'], 500);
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
            Log::error('Error getting tahun anggaran Surat Pesanan: '.$e->getMessage());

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
            $excludeSpId = $request->filled('surat_pesanan_id') ? (int) $request->input('surat_pesanan_id') : null;
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $query = ($this->BukuKasUmum)::with('penganggaran.sekolah')
                ->withoutSuratPesanan($excludeSpId)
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
                    'nomor_nota' => $this->suratPesananBkuService->resolveNomorNota($bku),
                    'toko_penerima' => $this->suratPesananBkuService->resolveTokoPenerima($bku),
                    'uraian' => $this->suratPesananBkuService->resolveUraian($bku),
                    'tanggal' => $tanggalCarbon ? $tanggalCarbon->format('Y-m-d') : '',
                    'tahap' => $tanggalCarbon ? ($tanggalCarbon->month <= 6 ? 'Tahap 1' : 'Tahap 2') : '',
                    'nominal' => $this->suratPesananBkuService->resolveBkuNominal($bku),
                    'penganggaran_id' => $bku->$penganggaranFk,
                    'tahun_anggaran' => $bku->penganggaran?->tahun_anggaran ? (string) $bku->penganggaran->tahun_anggaran : '',
                    'pihak_kedua_nama_perusahaan' => $bku->nama_toko ?? $bku->nama_penerima_pembayaran ?? '',
                    'pihak_kedua_alamat' => $bku->alamat_toko ?? '',
                    'pihak_kesatu_nama' => $bku->penganggaran->kepala_sekolah ?? '',
                    'pihak_kesatu_nip' => $bku->penganggaran->nip_kepala_sekolah ?? '',
                    'pihak_kesatu_instansi' => $bku->penganggaran->sekolah->nama_sekolah ?? 'Sekolah',
                    'pihak_kesatu_alamat' => $bku->penganggaran->sekolah->alamat ?? '',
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
            $sp = ($this->SuratPesanan)::findOrFail($id);
            $sp->delete();

            return response()->json(['success' => true, 'message' => 'Surat Pesanan berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting Surat Pesanan: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus Surat Pesanan'], 500);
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
            $sp = ($this->SuratPesanan)::with([
                'bukuKasUmum.uraianDetails',
                'bukuKasUmums.uraianDetails',
                'penganggaran.sekolah',
                'sekolah',
            ])->findOrFail($id);

            $combined = $this->suratPesananBkuService->collectCombinedData($sp);
            $uraianDetails = $combined['uraian_details'];
            $combinedItems = $combined['items'];
            $totalKeseluruhan = $combined['total'];
            $primaryBku = $sp->bukuKasUmum ?? $combined['bkus']->first();

            $terbilangText = ucwords($this->convertToText($totalKeseluruhan).' Rupiah');

            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '11pt'), '11pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $tanggalBku = $primaryBku?->tanggal_transaksi
                ? Carbon::parse($primaryBku->tanggal_transaksi)->locale('id')
                : null;
            $tanggalSp = $sp->tanggal_sp
                ? Carbon::parse($sp->tanggal_sp)->locale('id')
                : ($tanggalBku ?? Carbon::now()->locale('id'));

            $data = [
                'suratPesanan' => $sp,
                'bku' => $primaryBku,
                'jenisNipKepalaSekolah' => OfficialIdLabel::normalize($sp->penganggaran?->jenis_nip_kepala_sekolah ?? $primaryBku?->penganggaran?->jenis_nip_kepala_sekolah ?? null),
                'uraianDetails' => $uraianDetails,
                'combinedItems' => $combinedItems,
                'tanggalBku' => $tanggalBku,
                'tanggalSp' => $tanggalSp,
                'totalKeseluruhan' => $totalKeseluruhan,
                'terbilangText' => $terbilangText,
                'fontSize' => $fontSize,
            ];

            $pdf = Pdf::loadView('pelengkap.surat_pesanan_pdf', $data);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }
            $safeName = str_replace(['/', '\\'], '_', $sp->nomor_sp ?? $sp->id);

            return $pdf->stream('Surat_Pesanan_'.$safeName.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering Surat Pesanan PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF Surat Pesanan');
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
            SpjTemplate::TYPE_SURAT_PESANAN,
            $template,
            $templateService,
            fn () => $this->loadSuratPesananForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Surat_Pesanan_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sp ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SURAT_PESANAN,
            $template,
            $templateService,
            fn () => $this->loadSuratPesananForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Surat_Pesanan_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sp ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_SURAT_PESANAN,
            $template,
            $templateService,
            fn () => $this->loadSuratPesananForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Surat_Pesanan_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_sp ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadSuratPesananForCustom($id)
    {
        return ($this->SuratPesanan)::with([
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
