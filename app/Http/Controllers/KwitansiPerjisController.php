<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\KwitansiPerjis;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\Sppd;
use App\Services\PerjisCalculatorService;
use App\Services\SpjTemplateService;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class KwitansiPerjisController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    protected string $BukuKasUmum;

    public function __construct(private readonly PerjisCalculatorService $calculator)
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);
            $this->BukuKasUmum = VariantConfig::getModelClass('bku', $this->variant);

            return $next($request);
        });
    }

    public function search(Request $request)
    {
        try {
            $baseQuery = $this->buildFilteredQuery($request);

            $summaryRow = (clone $baseQuery)
                ->selectRaw('
                    COUNT(*) as total_dokumen,
                    COALESCE(SUM(jumlah_biaya), 0) as total_biaya,
                    COALESCE(SUM(total_uang_harian), 0) as total_uang_harian,
                    COALESCE(SUM(total_transportasi), 0) as total_transportasi,
                    COALESCE(SUM(total_penginapan), 0) as total_penginapan,
                    COALESCE(SUM(total_lainnya), 0) as total_lainnya
                ')
                ->first();

            $records = (clone $baseQuery)
                ->orderByDesc('tanggal_kwitansi')
                ->orderByDesc('tanggal_berangkat')
                ->orderByDesc('id')
                ->paginate(10);

            $bkuComparisons = [];

            $formatted = $records->map(function (KwitansiPerjis $perjis, int $index) use ($records, &$bkuComparisons) {
                $number = ($records->currentPage() - 1) * $records->perPage() + $index + 1;

                $bkuComp = null;
                if ($perjis->buku_kas_umum_id) {
                    if (! array_key_exists($perjis->buku_kas_umum_id, $bkuComparisons)) {
                        $bkuComparisons[$perjis->buku_kas_umum_id] = $this->calculator->evaluateBkuComparison(
                            $this->variant,
                            $perjis->buku_kas_umum_id
                        );
                    }
                    $bkuComp = $bkuComparisons[$perjis->buku_kas_umum_id];
                }

                return [
                    'id' => $perjis->id,
                    'number' => $number,
                    'variant' => $perjis->variant,
                    'tahun_anggaran' => (int) $perjis->tahun_anggaran,
                    'penganggaran_id' => $perjis->penganggaran_id,
                    'buku_kas_umum_id' => $perjis->buku_kas_umum_id,
                    'sppd_id' => $perjis->sppd_id,
                    'sppd_nomor' => $perjis->sppd?->nomor_sppd,
                    'nomor_rincian' => $perjis->nomor_rincian,
                    'kode_sub_kegiatan' => $perjis->kode_sub_kegiatan,
                    'kode_rekening' => $perjis->kode_rekening,
                    'no_bukti' => $perjis->no_bukti,
                    'terima_dari' => $perjis->terima_dari,
                    'peserta_nama' => $perjis->peserta_nama,
                    'peserta_nip' => $perjis->peserta_nip,
                    'peserta_jabatan' => $perjis->peserta_jabatan,
                    'peserta_pangkat_golongan' => $perjis->peserta_pangkat_golongan,
                    'tempat_tujuan' => $perjis->tempat_tujuan,
                    'tujuan_singkat' => $perjis->tujuan_singkat,
                    'maksud_perjalanan' => $perjis->maksud_perjalanan,
                    'tanggal_berangkat_raw' => $perjis->tanggal_berangkat ? Carbon::parse($perjis->tanggal_berangkat)->format('Y-m-d') : '',
                    'tanggal_kembali_raw' => $perjis->tanggal_kembali ? Carbon::parse($perjis->tanggal_kembali)->format('Y-m-d') : '',
                    'tanggal_tugas_display' => $this->calculator->formatRentangTanggal($perjis->tanggal_berangkat, $perjis->tanggal_kembali),
                    'lama_dinas' => (int) $perjis->lama_dinas,
                    'tingkat_perjalanan' => $perjis->tingkat_perjalanan,
                    'uraian_keperluan_override' => $perjis->uraian_keperluan_override,
                    'untuk_keperluan' => $this->calculator->composeUntukKeperluan($perjis->toArray()),
                    'rincian_biaya' => is_array($perjis->rincian_biaya) ? array_values($perjis->rincian_biaya) : [],
                    'total_uang_harian' => (float) $perjis->total_uang_harian,
                    'total_transportasi' => (float) $perjis->total_transportasi,
                    'total_penginapan' => (float) $perjis->total_penginapan,
                    'total_lainnya' => (float) $perjis->total_lainnya,
                    'jumlah_biaya' => (float) $perjis->jumlah_biaya,
                    'terbilang' => $perjis->terbilang,
                    'tanggal_kwitansi_raw' => $perjis->tanggal_kwitansi ? Carbon::parse($perjis->tanggal_kwitansi)->format('Y-m-d') : '',
                    'tanggal_kwitansi_display' => $this->calculator->formatTanggalIndonesia($perjis->tanggal_kwitansi),
                    'kpa_jabatan' => $perjis->kpa_jabatan,
                    'kpa_nama' => $perjis->kpa_nama,
                    'kpa_nip' => $perjis->kpa_nip,
                    'bendahara_jabatan' => $perjis->bendahara_jabatan,
                    'bendahara_nama' => $perjis->bendahara_nama,
                    'bendahara_nip' => $perjis->bendahara_nip,
                    'penerima_jabatan' => $perjis->penerima_jabatan,
                    'custom_variables' => is_array($perjis->custom_variables) ? $perjis->custom_variables : [],
                    'bku_comparison' => $bkuComp,
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'kwitansi-perjis.preview'), $perjis->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'kwitansi-perjis.pdf'), $perjis->id),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $records->total(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'summary' => [
                    'total_dokumen' => (int) ($summaryRow->total_dokumen ?? 0),
                    'total_biaya' => (float) ($summaryRow->total_biaya ?? 0),
                    'total_uang_harian' => (float) ($summaryRow->total_uang_harian ?? 0),
                    'total_transportasi' => (float) ($summaryRow->total_transportasi ?? 0),
                    'total_penginapan' => (float) ($summaryRow->total_penginapan ?? 0),
                    'total_lainnya' => (float) ($summaryRow->total_lainnya ?? 0),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Error searching Kwitansi Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data Kwitansi Perjis.',
            ], 500);
        }
    }

    public function getSppdOptions(Request $request)
    {
        try {
            $tahun = $request->input('tahun');

            $query = Sppd::query()
                ->forVariant($this->variant)
                ->orderByDesc('tanggal_berangkat')
                ->orderByDesc('id');

            if ($tahun !== null && $tahun !== '' && is_numeric($tahun)) {
                $query->where('tahun_anggaran', (int) $tahun);
            }

            $sppds = $query->limit(100)->get()->map(function (Sppd $sppd) {
                $bku = $sppd->resolveBukuKasUmum();
                $pesertaChoices = [
                    [
                        'key' => 'utama',
                        'label' => "{$sppd->pegawai_nama} (Pegawai Utama)",
                        'nama' => (string) $sppd->pegawai_nama,
                        'nip' => (string) ($sppd->pegawai_nip ?? ''),
                        'jabatan' => (string) ($sppd->pegawai_jabatan ?? ''),
                        'pangkat_golongan' => (string) ($sppd->pegawai_pangkat_golongan ?? '-'),
                    ],
                ];

                $pengikut = is_array($sppd->pengikut) ? array_values($sppd->pengikut) : [];
                foreach ($pengikut as $idx => $p) {
                    $nama = trim((string) ($p['nama'] ?? ''));
                    if ($nama === '') {
                        continue;
                    }
                    $ket = trim((string) ($p['keterangan'] ?? ''));
                    $pesertaChoices[] = [
                        'key' => 'pengikut_'.$idx,
                        'label' => "{$nama} (Pengikut".($ket !== '' ? " - {$ket}" : '').')',
                        'nama' => $nama,
                        'nip' => '',
                        'jabatan' => $ket,
                        'pangkat_golongan' => '-',
                    ];
                }

                return [
                    'id' => (int) $sppd->id,
                    'tahun_anggaran' => (int) $sppd->tahun_anggaran,
                    'buku_kas_umum_id' => $sppd->buku_kas_umum_id ? (int) $sppd->buku_kas_umum_id : null,
                    'kode_sub_kegiatan' => (string) ($bku?->kodeKegiatan?->kode ?? ''),
                    'kode_rekening' => (string) ($bku?->rekeningBelanja?->kode_rekening ?? ''),
                    'no_bukti' => (string) ($bku?->id_transaksi ?? ''),
                    'nomor_sppd' => (string) $sppd->nomor_sppd,
                    'tempat_tujuan' => (string) $sppd->tempat_tujuan,
                    'maksud_perjalanan' => (string) $sppd->maksud_perjalanan,
                    'tanggal_berangkat' => $sppd->tanggal_berangkat ? Carbon::parse($sppd->tanggal_berangkat)->format('Y-m-d') : '',
                    'tanggal_kembali' => $sppd->tanggal_kembali ? Carbon::parse($sppd->tanggal_kembali)->format('Y-m-d') : '',
                    'lama_perjalanan' => (int) $sppd->lama_perjalanan,
                    'tingkat_biaya' => (string) ($sppd->tingkat_biaya ?? ''),
                    'ppk_jabatan' => (string) ($sppd->ppk_jabatan ?? ''),
                    'ppk_nama' => (string) ($sppd->ppk_nama ?? ''),
                    'ppk_nip' => (string) ($sppd->ppk_nip ?? ''),
                    'peserta_choices' => $pesertaChoices,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $sppds,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error getting SPPD options for Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar SPPD.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $this->validatePerjisPayload($request);
            $sekolah = SekolahProfile::first();
            $attributes = $this->buildAttributes($validated, $request, $sekolah, null, true);

            $perjis = KwitansiPerjis::create($attributes);
            $bkuComparison = $this->calculator->evaluateBkuComparison(
                $this->variant,
                $perjis->buku_kas_umum_id
            );

            return response()->json([
                'success' => true,
                'message' => 'Kwitansi Perjis berhasil disimpan.',
                'data' => $perjis,
                'bku_comparison' => $bkuComparison,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data Kwitansi Perjis tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error storing Kwitansi Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan Kwitansi Perjis.',
            ], 500);
        }
    }

    public function update(Request $request, int $id)
    {
        try {
            $perjis = KwitansiPerjis::query()->forVariant($this->variant)->findOrFail($id);
            $validated = $this->validatePerjisPayload($request);
            $sekolah = $perjis->sekolah ?: SekolahProfile::first();
            $attributes = $this->buildAttributes($validated, $request, $sekolah, $perjis, false);

            $perjis->update($attributes);
            $bkuComparison = $this->calculator->evaluateBkuComparison(
                $this->variant,
                $perjis->buku_kas_umum_id
            );

            return response()->json([
                'success' => true,
                'message' => 'Kwitansi Perjis berhasil diperbarui.',
                'data' => $perjis->fresh(),
                'bku_comparison' => $bkuComparison,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data Kwitansi Perjis tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error updating Kwitansi Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui Kwitansi Perjis.',
            ], 500);
        }
    }

    public function destroy(int $id)
    {
        try {
            $perjis = KwitansiPerjis::query()->forVariant($this->variant)->findOrFail($id);
            $perjis->delete();

            return response()->json([
                'success' => true,
                'message' => 'Kwitansi Perjis berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error deleting Kwitansi Perjis: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus Kwitansi Perjis.',
            ], 500);
        }
    }

    public function previewPdf(Request $request, int $id)
    {
        return $this->renderPdf($request, [$id], true);
    }

    public function generatePdf(Request $request, int $id)
    {
        return $this->renderPdf($request, [$id], false);
    }

    public function downloadAll(Request $request)
    {
        $ids = $this->buildFilteredQuery($request)
            ->orderBy('tanggal_kwitansi')
            ->orderBy('tanggal_berangkat')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data Kwitansi Perjis yang sesuai dengan filter.',
            ], 404);
        }

        return $this->renderPdf($request, $ids, false, true);
    }

    public function previewCustomPdf(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_KWITANSI_PERJIS,
            $template,
            $templateService,
            fn () => KwitansiPerjis::query()->forVariant($this->variant)->with(['sekolah', 'sppd'])->findOrFail($id),
            fn (SpjTemplate $tpl, KwitansiPerjis $record, string $ext) => $this->sanitizeCustomFilename('Perjis', $record->peserta_nama ?: (string) $record->id, $ext),
            true
        );
    }

    public function generateCustomPdf(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_KWITANSI_PERJIS,
            $template,
            $templateService,
            fn () => KwitansiPerjis::query()->forVariant($this->variant)->with(['sekolah', 'sppd'])->findOrFail($id),
            fn (SpjTemplate $tpl, KwitansiPerjis $record, string $ext) => $this->sanitizeCustomFilename('Perjis', $record->peserta_nama ?: (string) $record->id, $ext),
            false
        );
    }

    public function generateCustomDocx(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_KWITANSI_PERJIS,
            $template,
            $templateService,
            fn () => KwitansiPerjis::query()->forVariant($this->variant)->with(['sekolah', 'sppd'])->findOrFail($id),
            fn (SpjTemplate $tpl, KwitansiPerjis $record, string $ext) => $this->sanitizeCustomFilename('Perjis', $record->peserta_nama ?: (string) $record->id, $ext)
        );
    }

    public function downloadAllCustom(Request $request, SpjTemplate $template, SpjTemplateService $templateService)
    {
        if ($template->document_type !== SpjTemplate::TYPE_KWITANSI_PERJIS) {
            return response()->json([
                'success' => false,
                'message' => 'Template tidak sesuai untuk dokumen Kwitansi Perjis.',
            ], 404);
        }

        $output = strtolower((string) $request->input('output', 'docx'));
        if (! in_array($output, ['docx', 'pdf'], true)) {
            $output = 'docx';
        }

        if ($output === 'pdf' && ! $templateService->isLibreOfficeAvailable()) {
            return response()->json([
                'success' => false,
                'message' => 'LibreOffice tidak ditemukan di sistem. Gunakan opsi unduh DOCX Gabungan.',
            ], 422);
        }

        $mergedDocxPath = null;
        $pdfPath = null;
        $handedOff = false;

        try {
            $records = $this->buildFilteredQuery($request)
                ->orderBy('tanggal_kwitansi')
                ->orderBy('tanggal_berangkat')
                ->orderBy('id')
                ->get();

            if ($records->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data Kwitansi Perjis yang sesuai dengan filter.',
                ], 404);
            }

            $mergedDocxPath = $templateService->compileBulkDocx($template, $records, $this->variant);

            if ($output === 'pdf') {
                $pdfPath = $templateService->convertDocxToPdf($mergedDocxPath);
                $response = response()
                    ->download($pdfPath, 'Kwitansi_Perjis_Gabungan.pdf', ['Content-Type' => 'application/pdf'])
                    ->deleteFileAfterSend(true);
                $handedOff = true;

                return $response;
            }

            $response = response()
                ->download(
                    $mergedDocxPath,
                    'Kwitansi_Perjis_Gabungan.docx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
                )
                ->deleteFileAfterSend(true);
            $handedOff = true;

            return $response;
        } catch (KwitansiTemplateException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error downloading bulk custom Kwitansi Perjis: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengunduh Kwitansi Perjis gabungan.'], 500);
        } finally {
            if ($output === 'pdf') {
                if ($mergedDocxPath !== null && is_file($mergedDocxPath)) {
                    @unlink($mergedDocxPath);
                }
                if (! $handedOff && $pdfPath !== null && is_file($pdfPath)) {
                    @unlink($pdfPath);
                }
            } elseif (! $handedOff && $mergedDocxPath !== null && is_file($mergedDocxPath)) {
                @unlink($mergedDocxPath);
            }
        }
    }

    private function buildFilteredQuery(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $tahun = trim((string) $request->input('tahun', ''));
        $sppdId = trim((string) $request->input('sppd_id', ''));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));

        $query = KwitansiPerjis::query()
            ->with(['sekolah', 'sppd'])
            ->forVariant($this->variant);

        if ($tahun !== '' && is_numeric($tahun)) {
            $query->where('tahun_anggaran', (int) $tahun);
        }

        if ($sppdId !== '' && is_numeric($sppdId)) {
            $query->where('sppd_id', (int) $sppdId);
        }

        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $query->where(function ($q) use ($startDate) {
                $q->whereDate('tanggal_kwitansi', '>=', $startDate)
                    ->orWhere(function ($q2) use ($startDate) {
                        $q2->whereNull('tanggal_kwitansi')->whereDate('tanggal_berangkat', '>=', $startDate);
                    });
            });
        }

        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $query->where(function ($q) use ($endDate) {
                $q->whereDate('tanggal_kwitansi', '<=', $endDate)
                    ->orWhere(function ($q2) use ($endDate) {
                        $q2->whereNull('tanggal_kwitansi')->whereDate('tanggal_berangkat', '<=', $endDate);
                    });
            });
        }

        if ($search !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('nomor_rincian', $likeOp, "%{$search}%")
                    ->orWhere('peserta_nama', $likeOp, "%{$search}%")
                    ->orWhere('tempat_tujuan', $likeOp, "%{$search}%")
                    ->orWhere('no_bukti', $likeOp, "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePerjisPayload(Request $request): array
    {
        return $request->validate([
            'tahun_anggaran' => 'required|integer|min:2000|max:2100',
            'buku_kas_umum_id' => 'nullable|integer',
            'sppd_id' => 'nullable|integer',
            'nomor_rincian' => 'required|string|max:120',
            'kode_sub_kegiatan' => 'nullable|string|max:100',
            'kode_rekening' => 'nullable|string|max:100',
            'no_bukti' => 'nullable|string|max:100',
            'terima_dari' => 'required|string|max:255',
            'peserta_nama' => 'required|string|max:160',
            'peserta_nip' => 'nullable|string|max:60',
            'peserta_jabatan' => 'nullable|string|max:160',
            'peserta_pangkat_golongan' => 'nullable|string|max:120',
            'tempat_tujuan' => 'required|string|max:255',
            'tujuan_singkat' => 'nullable|string|max:160',
            'maksud_perjalanan' => 'nullable|string|max:3000',
            'tanggal_berangkat' => 'required|date',
            'tanggal_kembali' => 'required|date|after_or_equal:tanggal_berangkat',
            'tingkat_perjalanan' => 'nullable|string|max:60',
            'uraian_keperluan_override' => 'nullable|string|max:3000',
            'rincian_biaya' => 'required|array|min:1|max:100',
            'rincian_biaya.*.kategori' => 'required|string|in:uang_harian,transportasi,penginapan,lainnya',
            'rincian_biaya.*.uraian' => 'nullable|string|max:255',
            'rincian_biaya.*.qty' => 'required|numeric|min:0',
            'rincian_biaya.*.satuan' => 'nullable|string|max:60',
            'rincian_biaya.*.tarif' => 'required|numeric|min:0',
            'tanggal_kwitansi' => 'nullable|date',
            'kpa_jabatan' => 'nullable|string|max:160',
            'kpa_nama' => 'nullable|string|max:160',
            'kpa_nip' => 'nullable|string|max:60',
            'bendahara_jabatan' => 'nullable|string|max:160',
            'bendahara_nama' => 'nullable|string|max:160',
            'bendahara_nip' => 'nullable|string|max:60',
            'penerima_jabatan' => 'nullable|string|max:160',
            'custom_variables' => 'nullable',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildAttributes(
        array $validated,
        Request $request,
        ?SekolahProfile $sekolah,
        ?KwitansiPerjis $existing,
        bool $isCreate
    ): array {
        $bkuId = ! empty($validated['buku_kas_umum_id']) ? (int) $validated['buku_kas_umum_id'] : null;
        $bku = null;
        if ($bkuId !== null) {
            $bku = ($this->BukuKasUmum)::find($bkuId);
            if (! $bku) {
                throw ValidationException::withMessages([
                    'buku_kas_umum_id' => ['Transaksi BKU tidak ditemukan pada varian ini.'],
                ]);
            }
        }

        $sppdId = ! empty($validated['sppd_id']) ? (int) $validated['sppd_id'] : null;
        if ($sppdId !== null) {
            $sppd = Sppd::query()->forVariant($this->variant)->find($sppdId);
            if (! $sppd) {
                throw ValidationException::withMessages([
                    'sppd_id' => ['SPPD tidak ditemukan pada varian ini.'],
                ]);
            }
        }

        $penganggaran = null;
        if ($bku) {
            $fk = VariantConfig::penganggaranFk($this->variant);
            if ($bku->$fk) {
                $penganggaran = ($this->Penganggaran)::find($bku->$fk);
            }
        }
        if (! $penganggaran) {
            $penganggaran = ($this->Penganggaran)::where('tahun_anggaran', (int) $validated['tahun_anggaran'])->first();
        }

        $lamaDinas = $this->calculator->calculateLamaDinas(
            $validated['tanggal_berangkat'],
            $validated['tanggal_kembali']
        );

        $calculated = $this->calculator->normalizeAndCalculateRincian($validated['rincian_biaya']);
        if ($calculated['items'] === []) {
            throw ValidationException::withMessages([
                'rincian_biaya' => ['Minimal 1 baris rincian biaya yang valid harus diisi.'],
            ]);
        }

        $attributes = [
            'variant' => $this->variant,
            'tahun_anggaran' => (int) $validated['tahun_anggaran'],
            'sekolah_id' => $sekolah?->id,
            'penganggaran_id' => $penganggaran?->id,
            'buku_kas_umum_id' => $bkuId,
            'sppd_id' => $sppdId,
            'nomor_rincian' => trim((string) $validated['nomor_rincian']),
            'kode_sub_kegiatan' => $validated['kode_sub_kegiatan'] ?? null,
            'kode_rekening' => $validated['kode_rekening'] ?? null,
            'no_bukti' => $validated['no_bukti'] ?? null,
            'terima_dari' => trim((string) $validated['terima_dari']),
            'peserta_nama' => trim((string) $validated['peserta_nama']),
            'peserta_nip' => $validated['peserta_nip'] ?? null,
            'peserta_jabatan' => $validated['peserta_jabatan'] ?? null,
            'peserta_pangkat_golongan' => trim((string) ($validated['peserta_pangkat_golongan'] ?? '')) ?: '-',
            'tempat_tujuan' => trim((string) $validated['tempat_tujuan']),
            'tujuan_singkat' => $validated['tujuan_singkat'] ?? null,
            'maksud_perjalanan' => $validated['maksud_perjalanan'] ?? null,
            'tanggal_berangkat' => $validated['tanggal_berangkat'],
            'tanggal_kembali' => $validated['tanggal_kembali'],
            'lama_dinas' => $lamaDinas,
            'tingkat_perjalanan' => $validated['tingkat_perjalanan'] ?? null,
            'uraian_keperluan_override' => $validated['uraian_keperluan_override'] ?? null,
            'rincian_biaya' => $calculated['items'],
            'total_uang_harian' => $calculated['total_uang_harian'],
            'total_transportasi' => $calculated['total_transportasi'],
            'total_penginapan' => $calculated['total_penginapan'],
            'total_lainnya' => $calculated['total_lainnya'],
            'jumlah_biaya' => $calculated['jumlah_biaya'],
            'terbilang' => $calculated['terbilang'],
            'tanggal_kwitansi' => $validated['tanggal_kwitansi'] ?? $validated['tanggal_kembali'],
            'kpa_jabatan' => trim((string) ($validated['kpa_jabatan'] ?? '')) ?: 'Kuasa Pengguna Anggaran',
            'kpa_nama' => $validated['kpa_nama'] ?? null,
            'kpa_nip' => $validated['kpa_nip'] ?? null,
            'bendahara_jabatan' => trim((string) ($validated['bendahara_jabatan'] ?? '')) ?: 'Bendahara Pengeluaran Pembantu',
            'bendahara_nama' => $validated['bendahara_nama'] ?? null,
            'bendahara_nip' => $validated['bendahara_nip'] ?? null,
            'penerima_jabatan' => trim((string) ($validated['penerima_jabatan'] ?? '')) ?: 'Peserta Perjalanan Dinas',
            'custom_variables' => $this->sanitizeCustomVariables($request->input('custom_variables')),
        ];

        if ($isCreate) {
            $attributes['created_by'] = Auth::id();
        }

        return $attributes;
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function renderPdf(Request $request, array $ids, bool $isPreview, bool $isBulk = false)
    {
        $records = KwitansiPerjis::query()
            ->with(['sekolah', 'sppd'])
            ->forVariant($this->variant)
            ->whereIn('id', $ids)
            ->orderBy('tanggal_kwitansi')
            ->orderBy('tanggal_berangkat')
            ->orderBy('id')
            ->get();

        if ($records->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Data Kwitansi Perjis tidak ditemukan.'], 404);
        }

        $sekolah = $records->first()->sekolah ?: SekolahProfile::first();
        $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', $request->query('font_size', '10pt')), '10pt');
        $paperSize = $request->query('paperSize', $request->query('paper_size', 'F4'));
        $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
        $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'F4');
        $cssPaperSize = PdfPaperHelper::resolveCssPaperSize($paperSize, 'F4');

        $prepared = $records->map(function (KwitansiPerjis $perjis) {
            $items = is_array($perjis->rincian_biaya) ? $perjis->rincian_biaya : [];
            $grouped = [
                PerjisCalculatorService::KATEGORI_UANG_HARIAN => [],
                PerjisCalculatorService::KATEGORI_TRANSPORTASI => [],
                PerjisCalculatorService::KATEGORI_PENGINAPAN => [],
                PerjisCalculatorService::KATEGORI_LAINNYA => [],
            ];
            foreach ($items as $item) {
                $kat = $item['kategori'] ?? PerjisCalculatorService::KATEGORI_LAINNYA;
                if (! isset($grouped[$kat])) {
                    $kat = PerjisCalculatorService::KATEGORI_LAINNYA;
                }
                $grouped[$kat][] = $item;
            }

            return [
                'perjis' => $perjis,
                'grouped' => $grouped,
                'tanggal_tugas_fmt' => $this->calculator->formatRentangTanggal($perjis->tanggal_berangkat, $perjis->tanggal_kembali),
                'tanggal_kwitansi_fmt' => $this->calculator->formatTanggalIndonesia($perjis->tanggal_kwitansi ?: $perjis->tanggal_kembali),
                'untuk_keperluan' => $this->calculator->composeUntukKeperluan($perjis->toArray()),
            ];
        });

        $pdf = Pdf::loadView('pelengkap.kwitansi_perjis_pdf', [
            'items' => $prepared,
            'sekolah' => $sekolah,
            'fontSize' => $fontSize,
            'cssPaperSize' => $cssPaperSize,
            'variantTitle' => VariantConfig::title($this->variant),
        ]);
        $pdf->setPaper($paperConfig, $orientation);

        if ($isPreview) {
            return response($pdf->output(), 200)->header('Content-Type', 'application/pdf');
        }

        if ($isBulk) {
            return $pdf->stream('Kwitansi_Perjis_Gabungan.pdf');
        }

        $first = $records->first();
        $safeNama = str_replace(['/', '\\', ' '], '_', (string) ($first->peserta_nama ?: $first->id));

        return $pdf->stream("Kwitansi_Perjis_{$safeNama}.pdf");
    }
}
