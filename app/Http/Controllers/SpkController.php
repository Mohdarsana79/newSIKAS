<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\SpjTemplateService;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SpkController extends Controller
{
    use HandlesSpjCustomTemplates;

    public const DEFAULT_KETERANGAN_BERLAKU = 'SPK ini mulai berlaku efektif terhitung sejak tanggal di tetapkan dan penyelesaian keseluruhan pekerjaan sebagaimana di maksud dalam SPK ini.';

    public const DEFAULT_INSTRUKSI_PENYEDIA = 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang di perintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.';

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    protected string $Spk;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);
            $this->Spk = VariantConfig::getModelClass('spk', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/Spk/Index');
    }

    public function search(Request $request)
    {
        try {
            $search = trim((string) $request->input('search', ''));
            $tahun = $request->input('tahun', '');
            $startDate = $request->input('start_date', '');
            $endDate = $request->input('end_date', '');

            $query = ($this->Spk)::with(['penganggaran', 'sekolah', 'bukuKasUmum.uraianDetails']);

            if ($tahun && is_numeric($tahun)) {
                $query->where(VariantConfig::penganggaranFk($this->variant), $tahun);
            } elseif ($tahun && strlen((string) $tahun) === 4) {
                $p = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
                if ($p) {
                    $query->where(VariantConfig::penganggaranFk($this->variant), $p->id);
                }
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

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('nomor_spk', 'ILIKE', "%{$search}%")
                        ->orWhere('nama_paket', 'ILIKE', "%{$search}%")
                        ->orWhere('uraian_paket', 'ILIKE', "%{$search}%")
                        ->orWhere('pihak_kedua_nama', 'ILIKE', "%{$search}%")
                        ->orWhere('pihak_kedua_instansi', 'ILIKE', "%{$search}%")
                        ->orWhereHas('bukuKasUmum', function ($q2) use ($search) {
                            $q2->where('uraian', 'ILIKE', "%{$search}%")
                                ->orWhere('uraian_opsional', 'ILIKE', "%{$search}%");
                        });
                });
            }

            $spks = $query->latest()->paginate(10);

            $formatted = $spks->map(function ($spk, $index) use ($spks) {
                $number = ($spks->currentPage() - 1) * $spks->perPage() + $index + 1;
                $bku = $spk->bukuKasUmum;
                $items = $this->normalizeRincianItems($spk->rincian_items);
                $subTotal = (float) ($spk->sub_total ?? 0);
                if ($subTotal <= 0 && count($items) > 0) {
                    $subTotal = (float) array_sum(array_column($items, 'subtotal'));
                }
                $totalHarga = (float) ($spk->total_harga ?? 0) > 0 ? (float) $spk->total_harga : $subTotal;

                return [
                    'id' => $spk->id,
                    'number' => $number,
                    'nomor_spk' => $spk->nomor_spk,
                    'uraian' => $spk->uraian_paket ?: ($bku?->uraian_opsional ?? $bku?->uraian ?? '-'),
                    'nama_satuan_pendidikan' => $spk->nama_satuan_pendidikan,
                    'nama_paket' => $spk->nama_paket,
                    'uraian_paket' => $spk->uraian_paket,
                    'sumber_dana' => $spk->sumber_dana,
                    'keterangan_berlaku' => $spk->keterangan_berlaku ?: self::DEFAULT_KETERANGAN_BERLAKU,
                    'tanggal' => $spk->tanggal_spk
                        ? Carbon::parse($spk->tanggal_spk)->format('d/m/Y')
                        : ($bku?->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('d/m/Y') : '-'),
                    'tanggal_spk_raw' => $spk->tanggal_spk
                        ? Carbon::parse($spk->tanggal_spk)->format('Y-m-d')
                        : ($bku?->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('Y-m-d') : ''),
                    'waktu_pelaksana_raw' => $spk->waktu_pelaksana ? Carbon::parse($spk->waktu_pelaksana)->format('Y-m-d') : '',
                    'waktu_penyelesaian_raw' => $spk->waktu_penyelesaian ? Carbon::parse($spk->waktu_penyelesaian)->format('Y-m-d') : '',
                    'instruksi_penyedia' => $spk->instruksi_penyedia ?: self::DEFAULT_INSTRUKSI_PENYEDIA,
                    'rincian_items' => $items,
                    'item_count' => count($items),
                    'sub_total' => $subTotal,
                    'dpp_nilai_lain' => (float) ($spk->dpp_nilai_lain ?? 0),
                    'ppn_12' => (float) ($spk->ppn_12 ?? 0),
                    'dpp_pph' => (float) ($spk->dpp_pph ?? 0),
                    'total_harga' => $totalHarga,
                    'tampilkan_pajak' => (bool) $spk->tampilkan_pajak,
                    'auto_hitung_pajak' => (bool) $spk->auto_hitung_pajak,
                    'terbilang' => ucwords($this->convertToText($totalHarga).' Rupiah'),
                    'pihak_pertama_nama' => $spk->pihak_pertama_nama,
                    'pihak_pertama_nip' => $spk->pihak_pertama_nip,
                    'pihak_pertama_jabatan' => $spk->pihak_pertama_jabatan,
                    'pihak_pertama_instansi' => $spk->pihak_pertama_instansi,
                    'pihak_kedua_nama' => $spk->pihak_kedua_nama,
                    'pihak_kedua_jabatan' => $spk->pihak_kedua_jabatan,
                    'pihak_kedua_instansi' => $spk->pihak_kedua_instansi,
                    'custom_variables' => is_array($spk->custom_variables) ? $spk->custom_variables : [],
                    'buku_kas_umum_id' => $spk->buku_kas_umum_id,
                    'kinerja_buku_kas_umum_id' => $spk->kinerja_buku_kas_umum_id ?? null,
                    'silpa_buku_kas_umum_id' => $spk->silpa_buku_kas_umum_id ?? null,
                    'kinerja_silpa_buku_kas_umum_id' => $spk->kinerja_silpa_buku_kas_umum_id ?? null,
                    'bosda_buku_kas_umum_id' => $spk->bosda_buku_kas_umum_id ?? null,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'spk.preview'), $spk->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'spk.pdf'), $spk->id),
                    'delete_data' => [
                        'id' => $spk->id,
                        'uraian' => 'SPK '.($spk->nomor_spk ?: 'Tanpa Nomor'),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $spks->total(),
                'pagination' => [
                    'current_page' => $spks->currentPage(),
                    'last_page' => $spks->lastPage(),
                    'per_page' => $spks->perPage(),
                    'total' => $spks->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching SPK: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari data SPK.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $bkuFk = VariantConfig::bkuFk($this->variant);
            $validated = $request->validate([
                $bkuFk => 'required|exists:'.(new $this->BukuKasUmum)->getTable().',id',
                'nomor_spk' => 'nullable|string|max:255',
                'tanggal_spk' => 'nullable|date',
                'nama_satuan_pendidikan' => 'nullable|string|max:255',
                'nama_paket' => 'nullable|string|max:500',
                'uraian_paket' => 'nullable|string|max:2000',
                'sumber_dana' => 'nullable|string|max:255',
                'keterangan_berlaku' => 'nullable|string|max:2000',
                'waktu_pelaksana' => 'nullable|date',
                'waktu_penyelesaian' => 'nullable|date',
                'instruksi_penyedia' => 'nullable|string|max:2000',
                'rincian_items' => 'nullable',
                'sub_total' => 'nullable|numeric|min:0',
                'dpp_nilai_lain' => 'nullable|numeric|min:0',
                'ppn_12' => 'nullable|numeric|min:0',
                'dpp_pph' => 'nullable|numeric|min:0',
                'total_harga' => 'nullable|numeric|min:0',
                'tampilkan_pajak' => 'nullable',
                'auto_hitung_pajak' => 'nullable',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_nip' => 'nullable|string|max:100',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_instansi' => 'nullable|string|max:255',
                'pihak_kedua_nama' => 'nullable|string|max:255',
                'pihak_kedua_jabatan' => 'nullable|string|max:255',
                'pihak_kedua_instansi' => 'nullable|string|max:255',
                'custom_variables' => 'nullable',
            ]);

            $bukuKasUmum = ($this->BukuKasUmum)::with(['penganggaran.sekolah', 'kodeKegiatan', 'uraianDetails', 'suratPesanan', 'bast'])
                ->find($validated[$bkuFk]);

            if (! $bukuKasUmum) {
                return response()->json(['success' => false, 'message' => 'Transaksi BKU tidak ditemukan.'], 404);
            }

            if (($this->Spk)::where($bkuFk, $validated[$bkuFk])->exists()) {
                return response()->json(['success' => false, 'message' => 'SPK untuk transaksi BKU ini sudah ada.'], 422);
            }

            $sekolah = $bukuKasUmum->penganggaran?->sekolah ?: SekolahProfile::first();
            $sekolahId = $bukuKasUmum->penganggaran?->sekolah_id ?: ($sekolah?->id ?? null);
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $rawItems = $this->decodeJsonOrArray($request->input('rincian_items'));
            $items = $rawItems !== []
                ? $this->normalizeRincianItems($rawItems)
                : $this->buildDefaultItemsFromBku($bukuKasUmum);

            $subTotal = count($items) > 0
                ? (float) array_sum(array_column($items, 'subtotal'))
                : (float) ($validated['sub_total'] ?? $this->resolveBkuTotal($bukuKasUmum));

            $autoHitung = $request->has('auto_hitung_pajak')
                ? filter_var($request->input('auto_hitung_pajak'), FILTER_VALIDATE_BOOLEAN)
                : true;
            $tampilkanPajak = $request->has('tampilkan_pajak')
                ? filter_var($request->input('tampilkan_pajak'), FILTER_VALIDATE_BOOLEAN)
                : true;

            $tax = $this->resolveTaxValues(
                $subTotal,
                $autoHitung,
                $validated['dpp_nilai_lain'] ?? null,
                $validated['ppn_12'] ?? null,
                $validated['dpp_pph'] ?? null,
                $validated['total_harga'] ?? null
            );

            $sp = $bukuKasUmum->suratPesanan;
            $bast = $bukuKasUmum->resolvedBast();
            $bkuDate = $bukuKasUmum->tanggal_transaksi ? Carbon::parse($bukuKasUmum->tanggal_transaksi)->format('Y-m-d') : null;
            $uraianDefault = $bukuKasUmum->uraian_opsional ?: ($bukuKasUmum->uraian ?: null);

            $spk = new ($this->Spk);
            $spk->sekolah_id = $sekolahId;
            $spk->$penganggaranFk = $bukuKasUmum->$penganggaranFk;
            $spk->$bkuFk = $bukuKasUmum->id;
            $spk->nomor_spk = $validated['nomor_spk'] ?? null;
            $spk->tanggal_spk = $validated['tanggal_spk'] ?? $bkuDate;
            $spk->nama_satuan_pendidikan = ($validated['nama_satuan_pendidikan'] ?? '') !== ''
                ? $validated['nama_satuan_pendidikan']
                : ($sekolah?->nama_sekolah ?? null);
            $spk->nama_paket = ($validated['nama_paket'] ?? '') !== ''
                ? $validated['nama_paket']
                : ($bukuKasUmum->kodeKegiatan?->program ?: 'Pengelolaan Pendidikan');
            $spk->uraian_paket = ($validated['uraian_paket'] ?? '') !== ''
                ? $validated['uraian_paket']
                : $uraianDefault;
            $spk->sumber_dana = ($validated['sumber_dana'] ?? '') !== ''
                ? $validated['sumber_dana']
                : VariantConfig::title($this->variant);
            $spk->keterangan_berlaku = ($validated['keterangan_berlaku'] ?? '') !== ''
                ? $validated['keterangan_berlaku']
                : self::DEFAULT_KETERANGAN_BERLAKU;
            $spk->waktu_pelaksana = $validated['waktu_pelaksana'] ?? ($validated['tanggal_spk'] ?? $bkuDate);
            $spk->waktu_penyelesaian = $validated['waktu_penyelesaian'] ?? ($validated['tanggal_spk'] ?? $bkuDate);
            $spk->instruksi_penyedia = ($validated['instruksi_penyedia'] ?? '') !== ''
                ? $validated['instruksi_penyedia']
                : self::DEFAULT_INSTRUKSI_PENYEDIA;

            $spk->rincian_items = $items;
            $spk->sub_total = $tax['sub_total'];
            $spk->dpp_nilai_lain = $tax['dpp_nilai_lain'];
            $spk->ppn_12 = $tax['ppn_12'];
            $spk->dpp_pph = $tax['dpp_pph'];
            $spk->total_harga = $tax['total_harga'];
            $spk->tampilkan_pajak = $tampilkanPajak;
            $spk->auto_hitung_pajak = $autoHitung;

            $spk->pihak_pertama_nama = $validated['pihak_pertama_nama'] ?? ($bukuKasUmum->penganggaran?->kepala_sekolah ?? null);
            $spk->pihak_pertama_nip = $validated['pihak_pertama_nip'] ?? ($bukuKasUmum->penganggaran?->nip_kepala_sekolah ?? null);
            $spk->pihak_pertama_jabatan = ($validated['pihak_pertama_jabatan'] ?? '') !== ''
                ? $validated['pihak_pertama_jabatan']
                : 'Kepala Sekolah';
            $spk->pihak_pertama_instansi = ($validated['pihak_pertama_instansi'] ?? '') !== ''
                ? $validated['pihak_pertama_instansi']
                : ($sekolah?->nama_sekolah ?? null);

            $spk->pihak_kedua_nama = $validated['pihak_kedua_nama'] ?? ($sp?->pihak_kedua_penanggung_jawab ?: $bast?->pihak_pertama_nama ?: ($bukuKasUmum->nama_penerima_pembayaran ?? $bukuKasUmum->nama_toko ?? null));
            $spk->pihak_kedua_jabatan = ($validated['pihak_kedua_jabatan'] ?? '') !== ''
                ? $validated['pihak_kedua_jabatan']
                : ($bast?->pihak_pertama_jabatan ?: 'Direktur');
            $spk->pihak_kedua_instansi = $validated['pihak_kedua_instansi'] ?? ($sp?->pihak_kedua_nama_perusahaan ?: $bast?->pihak_pertama_instansi ?: ($bukuKasUmum->nama_toko ?? null));

            $spk->custom_variables = $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables')));
            $spk->save();

            return response()->json([
                'success' => true,
                'message' => 'SPK berhasil dibuat!',
                'data' => $spk,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data SPK tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error creating SPK: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan saat menyimpan SPK.'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $spk = ($this->Spk)::findOrFail($id);

            $validated = $request->validate([
                'nomor_spk' => 'nullable|string|max:255',
                'tanggal_spk' => 'nullable|date',
                'nama_satuan_pendidikan' => 'nullable|string|max:255',
                'nama_paket' => 'nullable|string|max:500',
                'uraian_paket' => 'nullable|string|max:2000',
                'sumber_dana' => 'nullable|string|max:255',
                'keterangan_berlaku' => 'nullable|string|max:2000',
                'waktu_pelaksana' => 'nullable|date',
                'waktu_penyelesaian' => 'nullable|date',
                'instruksi_penyedia' => 'nullable|string|max:2000',
                'rincian_items' => 'nullable',
                'sub_total' => 'nullable|numeric|min:0',
                'dpp_nilai_lain' => 'nullable|numeric|min:0',
                'ppn_12' => 'nullable|numeric|min:0',
                'dpp_pph' => 'nullable|numeric|min:0',
                'total_harga' => 'nullable|numeric|min:0',
                'tampilkan_pajak' => 'nullable',
                'auto_hitung_pajak' => 'nullable',
                'pihak_pertama_nama' => 'nullable|string|max:255',
                'pihak_pertama_nip' => 'nullable|string|max:100',
                'pihak_pertama_jabatan' => 'nullable|string|max:255',
                'pihak_pertama_instansi' => 'nullable|string|max:255',
                'pihak_kedua_nama' => 'nullable|string|max:255',
                'pihak_kedua_jabatan' => 'nullable|string|max:255',
                'pihak_kedua_instansi' => 'nullable|string|max:255',
                'custom_variables' => 'nullable',
            ]);

            $updateData = collect($validated)->only([
                'nomor_spk',
                'tanggal_spk',
                'nama_satuan_pendidikan',
                'nama_paket',
                'uraian_paket',
                'sumber_dana',
                'keterangan_berlaku',
                'waktu_pelaksana',
                'waktu_penyelesaian',
                'instruksi_penyedia',
                'pihak_pertama_nama',
                'pihak_pertama_nip',
                'pihak_pertama_jabatan',
                'pihak_pertama_instansi',
                'pihak_kedua_nama',
                'pihak_kedua_jabatan',
                'pihak_kedua_instansi',
            ])->all();

            if ($request->has('rincian_items')) {
                $items = $this->normalizeRincianItems($this->decodeJsonOrArray($request->input('rincian_items')));
                $updateData['rincian_items'] = $items;
                $subTotal = count($items) > 0
                    ? (float) array_sum(array_column($items, 'subtotal'))
                    : (float) ($validated['sub_total'] ?? 0);
            } else {
                $items = $this->normalizeRincianItems($spk->rincian_items);
                $subTotal = array_key_exists('sub_total', $validated) && $validated['sub_total'] !== null
                    ? (float) $validated['sub_total']
                    : (float) ($spk->sub_total ?? 0);
            }

            $autoHitung = $request->has('auto_hitung_pajak')
                ? filter_var($request->input('auto_hitung_pajak'), FILTER_VALIDATE_BOOLEAN)
                : (bool) $spk->auto_hitung_pajak;

            if ($request->has('tampilkan_pajak')) {
                $updateData['tampilkan_pajak'] = filter_var($request->input('tampilkan_pajak'), FILTER_VALIDATE_BOOLEAN);
            }

            $tax = $this->resolveTaxValues(
                $subTotal,
                $autoHitung,
                array_key_exists('dpp_nilai_lain', $validated) ? $validated['dpp_nilai_lain'] : $spk->dpp_nilai_lain,
                array_key_exists('ppn_12', $validated) ? $validated['ppn_12'] : $spk->ppn_12,
                array_key_exists('dpp_pph', $validated) ? $validated['dpp_pph'] : $spk->dpp_pph,
                array_key_exists('total_harga', $validated) ? $validated['total_harga'] : $spk->total_harga
            );

            $updateData['sub_total'] = $tax['sub_total'];
            $updateData['dpp_nilai_lain'] = $tax['dpp_nilai_lain'];
            $updateData['ppn_12'] = $tax['ppn_12'];
            $updateData['dpp_pph'] = $tax['dpp_pph'];
            $updateData['total_harga'] = $tax['total_harga'];
            $updateData['auto_hitung_pajak'] = $autoHitung;

            if ($request->has('custom_variables')) {
                $updateData['custom_variables'] = $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables')));
            }

            $spk->update($updateData);

            return response()->json(['success' => true, 'message' => 'SPK berhasil diperbarui!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data SPK tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating SPK: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal memperbarui SPK'], 500);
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
            Log::error('Error getting tahun anggaran SPK: '.$e->getMessage());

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
            $penganggaranFk = VariantConfig::penganggaranFk($this->variant);

            $query = ($this->BukuKasUmum)::with([
                'penganggaran.sekolah',
                'kodeKegiatan',
                'uraianDetails',
                'suratPesanan',
                'bast',
            ])
                ->whereDoesntHave('spk')
                ->where(function ($q) {
                    $q->where('is_bunga_record', false)->orWhereNull('is_bunga_record');
                });

            if ($tahun) {
                if (is_numeric($tahun) && strlen((string) $tahun) < 4) {
                    $query->where($penganggaranFk, $tahun);
                } else {
                    $p = ($this->Penganggaran)::where('tahun_anggaran', $tahun)->first();
                    if ($p) {
                        $query->where($penganggaranFk, $p->id);
                    }
                }
            }

            $tahap = $request->input('tahap');
            if ($tahap === 'Tahap 1') {
                $query->whereMonth('tanggal_transaksi', '>=', 1)->whereMonth('tanggal_transaksi', '<=', 6);
            } elseif ($tahap === 'Tahap 2') {
                $query->whereMonth('tanggal_transaksi', '>=', 7)->whereMonth('tanggal_transaksi', '<=', 12);
            }

            $sekolahFallback = SekolahProfile::first();
            $sumberDanaDefault = VariantConfig::title($this->variant);
            $bkuItems = $query->orderBy('tanggal_transaksi', 'desc')->get();

            $formatted = $bkuItems->map(function ($bku) use ($sekolahFallback, $sumberDanaDefault) {
                $penganggaran = $bku->penganggaran;
                $sekolah = $penganggaran?->sekolah ?: $sekolahFallback;
                $sp = $bku->suratPesanan;
                $bast = $bku->resolvedBast();
                $items = $this->buildDefaultItemsFromBku($bku);
                $subTotal = count($items) > 0
                    ? (float) array_sum(array_column($items, 'subtotal'))
                    : $this->resolveBkuTotal($bku);
                $tax = $this->calculatePmkTax($subTotal);
                $uraian = $bku->uraian_opsional ?: ($bku->uraian ?: '-');
                $tanggalYmd = $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('Y-m-d') : '';

                return [
                    'id' => $bku->id,
                    'uraian' => $uraian,
                    'tanggal' => $tanggalYmd,
                    'nominal' => $subTotal,
                    'prefill' => [
                        'tanggal_spk' => $tanggalYmd,
                        'nama_satuan_pendidikan' => $sekolah?->nama_sekolah ?? '',
                        'nama_paket' => $bku->kodeKegiatan?->program ?: 'Pengelolaan Pendidikan',
                        'uraian_paket' => $uraian,
                        'sumber_dana' => $sumberDanaDefault,
                        'keterangan_berlaku' => self::DEFAULT_KETERANGAN_BERLAKU,
                        'waktu_pelaksana' => $tanggalYmd,
                        'waktu_penyelesaian' => $tanggalYmd,
                        'instruksi_penyedia' => self::DEFAULT_INSTRUKSI_PENYEDIA,
                        'rincian_items' => $items,
                        'sub_total' => $tax['sub_total'],
                        'dpp_nilai_lain' => $tax['dpp_nilai_lain'],
                        'ppn_12' => $tax['ppn_12'],
                        'dpp_pph' => $tax['dpp_pph'],
                        'total_harga' => $tax['total_harga'],
                        'tampilkan_pajak' => true,
                        'auto_hitung_pajak' => true,
                        'pihak_pertama_nama' => $penganggaran?->kepala_sekolah ?? '',
                        'pihak_pertama_nip' => $penganggaran?->nip_kepala_sekolah ?? '',
                        'pihak_pertama_jabatan' => 'Kepala Sekolah',
                        'pihak_pertama_instansi' => $sekolah?->nama_sekolah ?? '',
                        'pihak_kedua_nama' => $sp?->pihak_kedua_penanggung_jawab
                            ?: $bast?->pihak_pertama_nama
                            ?: ($bku->nama_penerima_pembayaran ?? $bku->nama_toko ?? ''),
                        'pihak_kedua_jabatan' => $bast?->pihak_pertama_jabatan ?: 'Direktur',
                        'pihak_kedua_instansi' => $sp?->pihak_kedua_nama_perusahaan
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
            Log::error('Error getting available BKU for SPK: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengambil data BKU yang tersedia.'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $spk = ($this->Spk)::findOrFail($id);
            $spk->delete();

            return response()->json(['success' => true, 'message' => 'SPK berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting SPK: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus SPK'], 500);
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
            $spk = ($this->Spk)::with([
                'bukuKasUmum.uraianDetails',
                'bukuKasUmum.kodeKegiatan',
                'penganggaran.sekolah',
                'sekolah',
            ])->findOrFail($id);

            $bku = $spk->bukuKasUmum;
            $sekolah = $spk->sekolah ?? $spk->penganggaran?->sekolah ?? SekolahProfile::first();

            $rincianItems = $this->normalizeRincianItems($spk->rincian_items);
            if ($rincianItems === [] && $bku) {
                $rincianItems = $this->buildDefaultItemsFromBku($bku);
            }

            $subTotal = (float) ($spk->sub_total ?? 0);
            if ($subTotal <= 0 && $rincianItems !== []) {
                $subTotal = (float) array_sum(array_column($rincianItems, 'subtotal'));
            }

            $dppNilaiLain = (float) ($spk->dpp_nilai_lain ?? 0);
            $ppn12 = (float) ($spk->ppn_12 ?? 0);
            $dppPph = (float) ($spk->dpp_pph ?? 0);
            $totalHarga = (float) ($spk->total_harga ?? 0) > 0 ? (float) $spk->total_harga : $subTotal;

            $tampilkanPajak = (bool) $spk->tampilkan_pajak;
            if ($request->query('includeTax') === '0') {
                $tampilkanPajak = false;
            } elseif ($request->query('includeTax') === '1') {
                $tampilkanPajak = true;
            }

            $terbilangText = ucwords($this->convertToText($totalHarga).' Rupiah');
            $tanggalSpkFormatted = $this->formatTanggalIndonesia($spk->tanggal_spk ?: $bku?->tanggal_transaksi);
            $waktuPelaksanaFormatted = $this->formatHariTanggalIndonesia($spk->waktu_pelaksana ?: $spk->tanggal_spk ?: $bku?->tanggal_transaksi);
            $waktuPenyelesaianFormatted = $this->formatHariTanggalIndonesia($spk->waktu_penyelesaian ?: $spk->tanggal_spk ?: $bku?->tanggal_transaksi);

            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '10.5pt'), '10.5pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $data = [
                'spk' => $spk,
                'bku' => $bku,
                'sekolah' => $sekolah,
                'rincianItems' => $rincianItems,
                'subTotal' => $subTotal,
                'dppNilaiLain' => $dppNilaiLain,
                'ppn12' => $ppn12,
                'dppPph' => $dppPph,
                'totalHarga' => $totalHarga,
                'tampilkanPajak' => $tampilkanPajak,
                'terbilangText' => $terbilangText,
                'tanggalSpkFormatted' => $tanggalSpkFormatted,
                'waktuPelaksanaFormatted' => $waktuPelaksanaFormatted,
                'waktuPenyelesaianFormatted' => $waktuPenyelesaianFormatted,
                'defaultKeteranganBerlaku' => self::DEFAULT_KETERANGAN_BERLAKU,
                'defaultInstruksiPenyedia' => self::DEFAULT_INSTRUKSI_PENYEDIA,
                'fontSize' => $fontSize,
            ];

            $pdf = Pdf::loadView('pelengkap.spk_pdf', $data);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }

            $safeNomor = str_replace(['/', '\\'], '_', $spk->nomor_spk ?: $spk->id);

            return $pdf->stream('SPK_'.$safeNomor.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering SPK PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF SPK');
        }
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPK,
            $template,
            $templateService,
            fn () => $this->loadSpkForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPK_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_spk ?: $record->uraian_paket ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPK,
            $template,
            $templateService,
            fn () => $this->loadSpkForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPK_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_spk ?: $record->uraian_paket ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_SPK,
            $template,
            $templateService,
            fn () => $this->loadSpkForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'SPK_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_spk ?: $record->uraian_paket ?: $record->bukuKasUmum?->uraian ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadSpkForCustom($id)
    {
        return ($this->Spk)::with([
            'sekolah',
            'penganggaran.sekolah',
            'bukuKasUmum' => function ($q) {
                $q->with(['uraianDetails', 'kodeKegiatan']);
            },
        ])->findOrFail($id);
    }

    /**
     * Hitung pajak inklusif sesuai PMK 131/2024:
     * DPP PPH = Sub Total / 1,11
     * DPP Nilai Lain = (11 / 12) * (Sub Total / 1,11)
     * PPN 12% = 12% * DPP Nilai Lain
     * Total Harga = Sub Total
     *
     * @return array{sub_total: float, dpp_nilai_lain: float, ppn_12: float, dpp_pph: float, total_harga: float}
     */
    public function calculatePmkTax(float $subTotal): array
    {
        $subTotalClean = max(0.0, round($subTotal));
        if ($subTotalClean <= 0.0) {
            return [
                'sub_total' => 0.0,
                'dpp_nilai_lain' => 0.0,
                'ppn_12' => 0.0,
                'dpp_pph' => 0.0,
                'total_harga' => 0.0,
            ];
        }

        $dppPphRaw = $subTotalClean / 1.11;
        $dppNilaiLainRaw = (11 / 12) * $dppPphRaw;
        $ppn12Raw = 0.12 * $dppNilaiLainRaw;

        return [
            'sub_total' => $subTotalClean,
            'dpp_nilai_lain' => round($dppNilaiLainRaw),
            'ppn_12' => round($ppn12Raw),
            'dpp_pph' => round($dppPphRaw),
            'total_harga' => $subTotalClean,
        ];
    }

    /**
     * @return array{sub_total: float, dpp_nilai_lain: float, ppn_12: float, dpp_pph: float, total_harga: float}
     */
    private function resolveTaxValues(
        float $subTotal,
        bool $autoHitung,
        mixed $dppNilaiLain,
        mixed $ppn12,
        mixed $dppPph,
        mixed $totalHarga
    ): array {
        if ($autoHitung) {
            return $this->calculatePmkTax($subTotal);
        }

        $subClean = max(0.0, round($subTotal));

        return [
            'sub_total' => $subClean,
            'dpp_nilai_lain' => $dppNilaiLain !== null ? max(0.0, round((float) $dppNilaiLain)) : 0.0,
            'ppn_12' => $ppn12 !== null ? max(0.0, round((float) $ppn12)) : 0.0,
            'dpp_pph' => $dppPph !== null ? max(0.0, round((float) $dppPph)) : 0.0,
            'total_harga' => $totalHarga !== null && (float) $totalHarga > 0 ? round((float) $totalHarga) : $subClean,
        ];
    }

    /**
     * @return array<int, array{uraian: string, spesifikasi: string, qty: float, satuan: string, harga_satuan: float, subtotal: float}>
     */
    private function normalizeRincianItems(mixed $rawItems): array
    {
        if (! is_array($rawItems)) {
            return [];
        }

        $result = [];
        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            $uraian = trim((string) ($item['uraian'] ?? ''));
            $spesifikasi = trim((string) ($item['spesifikasi'] ?? ''));
            $qty = max(0.0, (float) ($item['qty'] ?? $item['volume'] ?? 0));
            $satuan = trim((string) ($item['satuan'] ?? ''));
            $hargaSatuan = max(0.0, (float) ($item['harga_satuan'] ?? 0));
            $subtotal = round($qty * $hargaSatuan, 2);

            if ($uraian === '' && $spesifikasi === '' && $qty <= 0 && $hargaSatuan <= 0) {
                continue;
            }

            $result[] = [
                'uraian' => $uraian,
                'spesifikasi' => $spesifikasi,
                'qty' => $qty > 0 ? $qty : 1.0,
                'satuan' => $satuan !== '' ? $satuan : 'Unit',
                'harga_satuan' => $hargaSatuan,
                'subtotal' => $qty > 0 ? $subtotal : round($hargaSatuan, 2),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{uraian: string, spesifikasi: string, qty: float, satuan: string, harga_satuan: float, subtotal: float}>
     */
    private function buildDefaultItemsFromBku(object $bku): array
    {
        $details = $bku->uraianDetails ?? collect();
        if ($details->isNotEmpty()) {
            $items = [];
            foreach ($details as $detail) {
                $qty = max(0.0, (float) ($detail->volume ?? 0));
                $harga = max(0.0, (float) ($detail->harga_satuan ?? 0));
                $items[] = [
                    'uraian' => trim((string) ($detail->uraian ?? ($bku->uraian_opsional ?? $bku->uraian ?? '-'))),
                    'spesifikasi' => '',
                    'qty' => $qty > 0 ? $qty : 1.0,
                    'satuan' => trim((string) ($detail->satuan ?? 'Unit')) ?: 'Unit',
                    'harga_satuan' => $harga,
                    'subtotal' => $qty > 0 ? round($qty * $harga, 2) : round($harga, 2),
                ];
            }

            return $items;
        }

        $total = $this->resolveBkuTotal($bku);
        $uraian = trim((string) ($bku->uraian_opsional ?: ($bku->uraian ?: 'Belanja Barang / Jasa')));

        return [
            [
                'uraian' => $uraian,
                'spesifikasi' => '',
                'qty' => 1.0,
                'satuan' => 'Paket',
                'harga_satuan' => $total,
                'subtotal' => round($total, 2),
            ],
        ];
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
                return round($sum, 2);
            }
        }

        return round((float) ($bku->total_transaksi_kotor ?? $bku->dibelanjakan ?? 0), 2);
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

    private function formatHariTanggalIndonesia(mixed $date): string
    {
        if (! $date) {
            return '-';
        }
        $obj = Carbon::parse($date);
        $hari = $this->formatHariIndonesia($obj->format('l'));
        $bulan = $this->formatBulanIndonesia($obj->format('F'));

        return $hari.', '.$obj->format('d').' '.$bulan.' '.$obj->format('Y');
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
