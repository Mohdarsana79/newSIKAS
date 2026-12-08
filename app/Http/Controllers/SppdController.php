<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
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

class SppdController extends Controller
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
            $query = $this->buildFilteredQuery($request);
            $records = $query->orderByDesc('tanggal_berangkat')->orderByDesc('id')->paginate(10);

            $formatted = $records->map(function (Sppd $sppd, int $index) use ($records) {
                $number = ($records->currentPage() - 1) * $records->perPage() + $index + 1;
                $bku = $sppd->resolveBukuKasUmum();
                $pengikut = is_array($sppd->pengikut) ? array_values($sppd->pengikut) : [];

                return [
                    'id' => $sppd->id,
                    'number' => $number,
                    'variant' => $sppd->variant,
                    'tahun_anggaran' => (int) $sppd->tahun_anggaran,
                    'penganggaran_id' => $sppd->penganggaran_id,
                    'buku_kas_umum_id' => $sppd->buku_kas_umum_id,
                    'bku_label' => $bku ? (($bku->id_transaksi ?: 'BKU').' — '.($bku->uraian_opsional ?: $bku->uraian)) : null,
                    'lembar_ke' => $sppd->lembar_ke,
                    'kode_no' => $sppd->kode_no,
                    'nomor_sppd' => $sppd->nomor_sppd,
                    'ppk_jabatan' => $sppd->ppk_jabatan,
                    'ppk_nama' => $sppd->ppk_nama,
                    'ppk_nip' => $sppd->ppk_nip,
                    'pegawai_nama' => $sppd->pegawai_nama,
                    'pegawai_nip' => $sppd->pegawai_nip,
                    'pegawai_pangkat_golongan' => $sppd->pegawai_pangkat_golongan,
                    'pegawai_jabatan' => $sppd->pegawai_jabatan,
                    'tingkat_biaya' => $sppd->tingkat_biaya,
                    'maksud_perjalanan' => $sppd->maksud_perjalanan,
                    'alat_angkutan' => $sppd->alat_angkutan,
                    'tempat_berangkat' => $sppd->tempat_berangkat,
                    'tempat_tujuan' => $sppd->tempat_tujuan,
                    'tanggal_berangkat_raw' => $sppd->tanggal_berangkat ? Carbon::parse($sppd->tanggal_berangkat)->format('Y-m-d') : '',
                    'tanggal_kembali_raw' => $sppd->tanggal_kembali ? Carbon::parse($sppd->tanggal_kembali)->format('Y-m-d') : '',
                    'tanggal_display' => $this->calculator->formatRentangTanggal($sppd->tanggal_berangkat, $sppd->tanggal_kembali),
                    'lama_perjalanan' => (int) $sppd->lama_perjalanan,
                    'pengikut' => $pengikut,
                    'pengikut_count' => count($pengikut),
                    'instansi_pembebanan' => $sppd->instansi_pembebanan,
                    'akun_mak' => $sppd->akun_mak,
                    'keterangan_lain' => $sppd->keterangan_lain,
                    'dikeluarkan_di' => $sppd->dikeluarkan_di,
                    'tanggal_dikeluarkan_raw' => $sppd->tanggal_dikeluarkan ? Carbon::parse($sppd->tanggal_dikeluarkan)->format('Y-m-d') : '',
                    'visum_berangkat_jabatan' => $sppd->visum_berangkat_jabatan,
                    'visum_berangkat_nama' => $sppd->visum_berangkat_nama,
                    'visum_berangkat_nip' => $sppd->visum_berangkat_nip,
                    'catatan_lain_visum' => $sppd->catatan_lain_visum,
                    'perhatian_visum' => $sppd->perhatian_visum ?: Sppd::DEFAULT_PERHATIAN_VISUM,
                    'custom_variables' => is_array($sppd->custom_variables) ? $sppd->custom_variables : [],
                    'kwitansi_count' => (int) ($sppd->kwitansi_perjis_count ?? 0),
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'sppd.preview'), $sppd->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'sppd.pdf'), $sppd->id),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $records->total(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error searching SPPD: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data SPPD.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $this->validateSppdPayload($request);
            $sekolah = SekolahProfile::first();
            $penganggaran = $this->resolvePenganggaranForRequest(
                (int) $validated['tahun_anggaran'],
                $validated['buku_kas_umum_id'] ?? null
            );

            $sppd = Sppd::create($this->buildAttributes($validated, $request, $sekolah, $penganggaran, true));

            return response()->json([
                'success' => true,
                'message' => 'SPPD berhasil disimpan.',
                'data' => $sppd,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data SPPD tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error storing SPPD: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan SPPD.',
            ], 500);
        }
    }

    public function update(Request $request, int $id)
    {
        try {
            $sppd = Sppd::query()->forVariant($this->variant)->findOrFail($id);
            $validated = $this->validateSppdPayload($request);
            $sekolah = $sppd->sekolah ?: SekolahProfile::first();
            $penganggaran = $this->resolvePenganggaranForRequest(
                (int) $validated['tahun_anggaran'],
                $validated['buku_kas_umum_id'] ?? null
            );

            $sppd->update($this->buildAttributes($validated, $request, $sekolah, $penganggaran, false));

            return response()->json([
                'success' => true,
                'message' => 'SPPD berhasil diperbarui.',
                'data' => $sppd->fresh(),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data SPPD tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error updating SPPD: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui SPPD.',
            ], 500);
        }
    }

    public function destroy(int $id)
    {
        try {
            $sppd = Sppd::query()->forVariant($this->variant)->findOrFail($id);
            $sppd->delete();

            return response()->json([
                'success' => true,
                'message' => 'SPPD berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error deleting SPPD: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus SPPD.',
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
            ->orderBy('tanggal_berangkat')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data SPPD yang sesuai dengan filter.',
            ], 404);
        }

        return $this->renderPdf($request, $ids, false, true);
    }

    public function previewCustomPdf(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPPD,
            $template,
            $templateService,
            fn () => Sppd::query()->forVariant($this->variant)->with('sekolah')->findOrFail($id),
            fn (SpjTemplate $tpl, Sppd $record, string $ext) => $this->sanitizeCustomFilename('SPPD', $record->nomor_sppd ?: (string) $record->id, $ext),
            true
        );
    }

    public function generateCustomPdf(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_SPPD,
            $template,
            $templateService,
            fn () => Sppd::query()->forVariant($this->variant)->with('sekolah')->findOrFail($id),
            fn (SpjTemplate $tpl, Sppd $record, string $ext) => $this->sanitizeCustomFilename('SPPD', $record->nomor_sppd ?: (string) $record->id, $ext),
            false
        );
    }

    public function generateCustomDocx(int $id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_SPPD,
            $template,
            $templateService,
            fn () => Sppd::query()->forVariant($this->variant)->with('sekolah')->findOrFail($id),
            fn (SpjTemplate $tpl, Sppd $record, string $ext) => $this->sanitizeCustomFilename('SPPD', $record->nomor_sppd ?: (string) $record->id, $ext)
        );
    }

    public function downloadAllCustom(Request $request, SpjTemplate $template, SpjTemplateService $templateService)
    {
        if ($template->document_type !== SpjTemplate::TYPE_SPPD) {
            return response()->json([
                'success' => false,
                'message' => 'Template tidak sesuai untuk dokumen SPPD.',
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
                ->orderBy('tanggal_berangkat')
                ->orderBy('id')
                ->get();

            if ($records->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data SPPD yang sesuai dengan filter.',
                ], 404);
            }

            $mergedDocxPath = $templateService->compileBulkDocx($template, $records, $this->variant);

            if ($output === 'pdf') {
                $pdfPath = $templateService->convertDocxToPdf($mergedDocxPath);
                $response = response()
                    ->download($pdfPath, 'SPPD_Gabungan.pdf', ['Content-Type' => 'application/pdf'])
                    ->deleteFileAfterSend(true);
                $handedOff = true;

                return $response;
            }

            $response = response()
                ->download(
                    $mergedDocxPath,
                    'SPPD_Gabungan.docx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
                )
                ->deleteFileAfterSend(true);
            $handedOff = true;

            return $response;
        } catch (KwitansiTemplateException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error downloading bulk custom SPPD: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mengunduh SPPD gabungan.'], 500);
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
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));

        $query = Sppd::query()
            ->with(['sekolah'])
            ->withCount('kwitansiPerjis')
            ->forVariant($this->variant);

        if ($tahun !== '' && is_numeric($tahun)) {
            $query->where('tahun_anggaran', (int) $tahun);
        }

        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $query->whereDate('tanggal_berangkat', '>=', $startDate);
        }

        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $query->whereDate('tanggal_berangkat', '<=', $endDate);
        }

        if ($search !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($search, $likeOp) {
                $q->where('nomor_sppd', $likeOp, "%{$search}%")
                    ->orWhere('pegawai_nama', $likeOp, "%{$search}%")
                    ->orWhere('tempat_tujuan', $likeOp, "%{$search}%")
                    ->orWhere('maksud_perjalanan', $likeOp, "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSppdPayload(Request $request): array
    {
        return $request->validate([
            'tahun_anggaran' => 'required|integer|min:2000|max:2100',
            'buku_kas_umum_id' => 'nullable|integer',
            'lembar_ke' => 'nullable|string|max:60',
            'kode_no' => 'nullable|string|max:100',
            'nomor_sppd' => 'required|string|max:120',
            'ppk_jabatan' => 'nullable|string|max:160',
            'ppk_nama' => 'required|string|max:160',
            'ppk_nip' => 'nullable|string|max:60',
            'pegawai_nama' => 'required|string|max:160',
            'pegawai_nip' => 'nullable|string|max:60',
            'pegawai_pangkat_golongan' => 'nullable|string|max:120',
            'pegawai_jabatan' => 'nullable|string|max:160',
            'tingkat_biaya' => 'nullable|string|max:60',
            'maksud_perjalanan' => 'required|string|max:3000',
            'alat_angkutan' => 'nullable|string|max:160',
            'tempat_berangkat' => 'required|string|max:160',
            'tempat_tujuan' => 'required|string|max:255',
            'tanggal_berangkat' => 'required|date',
            'tanggal_kembali' => 'required|date|after_or_equal:tanggal_berangkat',
            'lama_perjalanan' => 'nullable|integer|min:1|max:366',
            'pengikut' => 'nullable|array|max:30',
            'pengikut.*.nama' => 'nullable|string|max:160',
            'pengikut.*.tanggal_lahir' => 'nullable|string|max:60',
            'pengikut.*.keterangan' => 'nullable|string|max:160',
            'instansi_pembebanan' => 'nullable|string|max:200',
            'akun_mak' => 'nullable|string|max:160',
            'keterangan_lain' => 'nullable|string|max:2000',
            'dikeluarkan_di' => 'nullable|string|max:120',
            'tanggal_dikeluarkan' => 'nullable|date',
            'visum_berangkat_jabatan' => 'nullable|string|max:160',
            'visum_berangkat_nama' => 'nullable|string|max:160',
            'visum_berangkat_nip' => 'nullable|string|max:60',
            'catatan_lain_visum' => 'nullable|string|max:2000',
            'perhatian_visum' => 'nullable|string|max:3000',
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
        $penganggaran,
        bool $isCreate
    ): array {
        $bkuId = ! empty($validated['buku_kas_umum_id']) ? (int) $validated['buku_kas_umum_id'] : null;
        if ($bkuId !== null) {
            $bku = ($this->BukuKasUmum)::find($bkuId);
            if (! $bku) {
                throw ValidationException::withMessages([
                    'buku_kas_umum_id' => ['Transaksi BKU tidak ditemukan pada varian ini.'],
                ]);
            }
        }

        $lamaPerjalanan = $this->calculator->calculateLamaDinas(
            $validated['tanggal_berangkat'],
            $validated['tanggal_kembali'],
            ! empty($validated['lama_perjalanan']) ? (int) $validated['lama_perjalanan'] : null
        );

        $pengikut = [];
        foreach (($validated['pengikut'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $nama = trim((string) ($item['nama'] ?? ''));
            $tglLahir = trim((string) ($item['tanggal_lahir'] ?? ''));
            $ket = trim((string) ($item['keterangan'] ?? ''));
            if ($nama === '' && $tglLahir === '' && $ket === '') {
                continue;
            }
            $pengikut[] = [
                'nama' => $nama,
                'tanggal_lahir' => $tglLahir,
                'keterangan' => $ket,
            ];
        }

        $attributes = [
            'variant' => $this->variant,
            'tahun_anggaran' => (int) $validated['tahun_anggaran'],
            'sekolah_id' => $sekolah?->id,
            'penganggaran_id' => $penganggaran?->id,
            'buku_kas_umum_id' => $bkuId,
            'lembar_ke' => $validated['lembar_ke'] ?? null,
            'kode_no' => $validated['kode_no'] ?? null,
            'nomor_sppd' => trim((string) $validated['nomor_sppd']),
            'ppk_jabatan' => trim((string) ($validated['ppk_jabatan'] ?? '')) ?: 'Pejabat Pembuat Komitmen (PPK)',
            'ppk_nama' => trim((string) $validated['ppk_nama']),
            'ppk_nip' => $validated['ppk_nip'] ?? null,
            'pegawai_nama' => trim((string) $validated['pegawai_nama']),
            'pegawai_nip' => $validated['pegawai_nip'] ?? null,
            'pegawai_pangkat_golongan' => $validated['pegawai_pangkat_golongan'] ?? null,
            'pegawai_jabatan' => $validated['pegawai_jabatan'] ?? null,
            'tingkat_biaya' => $validated['tingkat_biaya'] ?? null,
            'maksud_perjalanan' => trim((string) $validated['maksud_perjalanan']),
            'alat_angkutan' => $validated['alat_angkutan'] ?? null,
            'tempat_berangkat' => trim((string) $validated['tempat_berangkat']),
            'tempat_tujuan' => trim((string) $validated['tempat_tujuan']),
            'tanggal_berangkat' => $validated['tanggal_berangkat'],
            'tanggal_kembali' => $validated['tanggal_kembali'],
            'lama_perjalanan' => $lamaPerjalanan,
            'pengikut' => $pengikut,
            'instansi_pembebanan' => $validated['instansi_pembebanan'] ?? ($sekolah?->nama_sekolah ?? null),
            'akun_mak' => $validated['akun_mak'] ?? null,
            'keterangan_lain' => $validated['keterangan_lain'] ?? null,
            'dikeluarkan_di' => $validated['dikeluarkan_di'] ?? null,
            'tanggal_dikeluarkan' => $validated['tanggal_dikeluarkan'] ?? $validated['tanggal_berangkat'],
            'visum_berangkat_jabatan' => trim((string) ($validated['visum_berangkat_jabatan'] ?? '')) ?: 'Kepala / Atasan Langsung',
            'visum_berangkat_nama' => $validated['visum_berangkat_nama'] ?? trim((string) $validated['ppk_nama']),
            'visum_berangkat_nip' => $validated['visum_berangkat_nip'] ?? ($validated['ppk_nip'] ?? null),
            'catatan_lain_visum' => $validated['catatan_lain_visum'] ?? null,
            'perhatian_visum' => trim((string) ($validated['perhatian_visum'] ?? '')) ?: Sppd::DEFAULT_PERHATIAN_VISUM,
            'custom_variables' => $this->sanitizeCustomVariables($request->input('custom_variables')),
        ];

        if ($isCreate) {
            $attributes['created_by'] = Auth::id();
        }

        return $attributes;
    }

    private function resolvePenganggaranForRequest(int $tahunAnggaran, ?int $bkuId)
    {
        if ($bkuId) {
            $bku = ($this->BukuKasUmum)::find($bkuId);
            if ($bku) {
                $fk = VariantConfig::penganggaranFk($this->variant);
                if ($bku->$fk) {
                    $p = ($this->Penganggaran)::find($bku->$fk);
                    if ($p) {
                        return $p;
                    }
                }
            }
        }

        return ($this->Penganggaran)::where('tahun_anggaran', $tahunAnggaran)->first();
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function renderPdf(Request $request, array $ids, bool $isPreview, bool $isBulk = false)
    {
        $records = Sppd::query()
            ->with('sekolah')
            ->forVariant($this->variant)
            ->whereIn('id', $ids)
            ->orderBy('tanggal_berangkat')
            ->orderBy('id')
            ->get();

        if ($records->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Data SPPD tidak ditemukan.'], 404);
        }

        $sekolah = $records->first()->sekolah ?: SekolahProfile::first();
        $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', $request->query('font_size', '10pt')), '10pt');
        $paperSize = $request->query('paperSize', $request->query('paper_size', 'F4'));
        $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
        $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'F4');
        $cssPaperSize = PdfPaperHelper::resolveCssPaperSize($paperSize, 'F4');

        $prepared = $records->map(function (Sppd $sppd) {
            $pengikut = is_array($sppd->pengikut) ? array_values($sppd->pengikut) : [];

            return [
                'sppd' => $sppd,
                'pengikut' => $pengikut,
                'lama_terbilang' => $this->calculator->terbilangAngka((int) $sppd->lama_perjalanan),
                'tanggal_berangkat_fmt' => $this->calculator->formatTanggalIndonesia($sppd->tanggal_berangkat),
                'tanggal_kembali_fmt' => $this->calculator->formatTanggalIndonesia($sppd->tanggal_kembali),
                'tanggal_dikeluarkan_fmt' => $this->calculator->formatTanggalIndonesia($sppd->tanggal_dikeluarkan ?: $sppd->tanggal_berangkat),
            ];
        });

        $pdf = Pdf::loadView('pelengkap.sppd_pdf', [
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
            return $pdf->stream('SPPD_Gabungan.pdf');
        }

        $first = $records->first();
        $safeNomor = str_replace(['/', '\\', ' '], '_', (string) ($first->nomor_sppd ?: $first->id));

        return $pdf->stream("SPPD_{$safeNomor}.pdf");
    }
}
