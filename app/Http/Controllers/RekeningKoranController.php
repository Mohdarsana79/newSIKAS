<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\ExternalStorageNotReadyException;
use App\Http\Controllers\Concerns\HandlesSpjCustomTemplates;
use App\Models\RekeningKoran;
use App\Models\RekeningKoranArsip;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Services\ExternalStorageService;
use App\Services\ImageOptimizationService;
use App\Services\SpjTemplateService;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RekeningKoranController extends Controller
{
    use HandlesSpjCustomTemplates;

    protected string $variant;

    protected string $Penganggaran;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : 'reguler';
            $this->Penganggaran = VariantConfig::getModelClass('penganggaran', $this->variant);

            return $next($request);
        });
    }

    public function index()
    {
        return $this->renderVariant('FiturPelengkap/RekeningKoran/Index');
    }

    public function getTahunAnggaran()
    {
        try {
            $years = ($this->Penganggaran)::select('id', 'tahun_anggaran')
                ->orderBy('tahun_anggaran', 'desc')
                ->get()
                ->map(fn ($p) => [
                    'id' => (int) $p->tahun_anggaran,
                    'penganggaran_id' => $p->id,
                    'tahun_anggaran' => (string) $p->tahun_anggaran,
                ]);

            return response()->json([
                'success' => true,
                'data' => $years,
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting tahun anggaran Rekening Koran: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data tahun anggaran.',
            ], 500);
        }
    }

    public function getDefaults()
    {
        try {
            $sekolah = SekolahProfile::first();
            $latestPenganggaran = ($this->Penganggaran)::orderBy('tahun_anggaran', 'desc')->first();
            $tahun = $latestPenganggaran?->tahun_anggaran ? (int) $latestPenganggaran->tahun_anggaran : (int) date('Y');

            $namaNasabah = trim(implode(' ', array_filter([
                $sekolah?->npsn,
                $sekolah?->nama_sekolah,
            ])));

            $alamatNasabah = trim(implode(' ', array_filter([
                $sekolah?->kelurahan_desa ? 'DESA/KEL. '.strtoupper((string) $sekolah->kelurahan_desa) : null,
                $sekolah?->alamat,
            ])));

            return response()->json([
                'success' => true,
                'data' => [
                    'tahun_anggaran' => $tahun,
                    'nama_bank' => '',
                    'kantor_cabang' => '',
                    'alamat_bank' => '',
                    'nama_nasabah' => $namaNasabah ?: ($sekolah?->nama_sekolah ?? ''),
                    'alamat_nasabah' => $alamatNasabah ?: ($sekolah?->alamat ?? ''),
                    'mata_uang' => 'IDR - INDONESIAN RUPIAH',
                    'kota_cetak' => $sekolah?->kecamatan ? strtoupper((string) $sekolah->kecamatan) : '',
                    'nama_penandatangan' => '',
                    'jabatan_penandatangan' => '',
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting Rekening Koran defaults: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal memuat nilai default.'], 500);
        }
    }

    public function search(Request $request)
    {
        try {
            $search = trim((string) $request->input('search', ''));
            $tahun = $request->input('tahun', '');

            $query = RekeningKoran::query()
                ->with('sekolah')
                ->where('variant', $this->variant);

            if ($tahun !== '' && is_numeric($tahun)) {
                $query->where('tahun_anggaran', (int) $tahun);
            }

            if ($search !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $query->where(function ($q) use ($search, $likeOp) {
                    $q->where('nama_bank', $likeOp, "%{$search}%")
                        ->orWhere('kantor_cabang', $likeOp, "%{$search}%")
                        ->orWhere('nomor_rekening', $likeOp, "%{$search}%")
                        ->orWhere('nama_nasabah', $likeOp, "%{$search}%");
                });
            }

            $records = $query->orderByDesc('tahun_anggaran')->orderByDesc('id')->paginate(10);

            $formatted = $records->map(function (RekeningKoran $rk, $index) use ($records) {
                $number = ($records->currentPage() - 1) * $records->perPage() + $index + 1;
                $items = is_array($rk->mutasi_items) ? array_values($rk->mutasi_items) : [];
                $periodeAwalFmt = $rk->periode_awal ? Carbon::parse($rk->periode_awal)->format('d/m/Y') : '-';
                $periodeAkhirFmt = $rk->periode_akhir ? Carbon::parse($rk->periode_akhir)->format('d/m/Y') : '-';

                return [
                    'id' => $rk->id,
                    'number' => $number,
                    'tahun_anggaran' => (int) $rk->tahun_anggaran,
                    'nama_bank' => $rk->nama_bank,
                    'kantor_cabang' => $rk->kantor_cabang,
                    'alamat_bank' => $rk->alamat_bank,
                    'logo_bank_path' => $rk->logo_bank_path,
                    'logo_bank_url' => $rk->logo_bank_path
                        ? route('rekening-koran-media.show', ['filename' => basename($rk->logo_bank_path)])
                        : null,
                    'nama_nasabah' => $rk->nama_nasabah,
                    'alamat_nasabah' => $rk->alamat_nasabah,
                    'nomor_rekening' => $rk->nomor_rekening,
                    'mata_uang' => $rk->mata_uang ?: 'IDR - INDONESIAN RUPIAH',
                    'npwp' => $rk->npwp,
                    'periode_awal_raw' => $rk->periode_awal ? Carbon::parse($rk->periode_awal)->format('Y-m-d') : '',
                    'periode_akhir_raw' => $rk->periode_akhir ? Carbon::parse($rk->periode_akhir)->format('Y-m-d') : '',
                    'periode_display' => ($rk->periode_awal || $rk->periode_akhir)
                        ? "{$periodeAwalFmt} s.d {$periodeAkhirFmt}"
                        : '-',
                    'saldo_awal' => (float) $rk->saldo_awal,
                    'total_mutasi_debet' => (float) $rk->total_mutasi_debet,
                    'total_mutasi_kredit' => (float) $rk->total_mutasi_kredit,
                    'saldo_akhir' => (float) $rk->saldo_akhir,
                    'saldo_akhir_dk' => $rk->saldo_akhir_dk ?: ((float) $rk->saldo_akhir >= 0 ? 'K' : 'D'),
                    'mutasi_items' => $items,
                    'mutasi_count' => count($items),
                    'kota_cetak' => $rk->kota_cetak,
                    'tanggal_cetak_raw' => $rk->tanggal_cetak ? Carbon::parse($rk->tanggal_cetak)->format('Y-m-d') : '',
                    'nama_penandatangan' => $rk->nama_penandatangan,
                    'jabatan_penandatangan' => $rk->jabatan_penandatangan,
                    'custom_variables' => is_array($rk->custom_variables) ? $rk->custom_variables : [],
                    'preview_url' => route(VariantConfig::routeName($this->variant, 'rekening-koran.preview'), $rk->id),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'rekening-koran.pdf'), $rk->id),
                    'uraian' => trim(($rk->nama_bank ?: 'Rekening Koran').' • '.($rk->nomor_rekening ?: '-')),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $records->total(),
                'pagination' => [
                    'current_page' => $records->currentPage(),
                    'last_page' => $records->lastPage(),
                    'per_page' => $records->perPage(),
                    'total' => $records->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error searching Rekening Koran: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal mencari data Rekening Koran.'], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'tahun_anggaran' => 'required|integer|min:2000|max:2100',
                'nama_bank' => 'required|string|max:255',
                'kantor_cabang' => 'nullable|string|max:255',
                'alamat_bank' => 'nullable|string|max:1000',
                'logo_bank' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
                'nama_nasabah' => 'nullable|string|max:255',
                'alamat_nasabah' => 'nullable|string|max:1000',
                'nomor_rekening' => 'required|string|max:100',
                'mata_uang' => 'nullable|string|max:100',
                'npwp' => 'nullable|string|max:100',
                'periode_awal' => 'nullable|date',
                'periode_akhir' => 'nullable|date',
                'saldo_awal' => 'nullable|numeric',
                'mutasi_items' => 'nullable',
                'kota_cetak' => 'nullable|string|max:255',
                'tanggal_cetak' => 'nullable|date',
                'nama_penandatangan' => 'nullable|string|max:255',
                'jabatan_penandatangan' => 'nullable|string|max:255',
                'custom_variables' => 'nullable',
            ]);

            $sekolah = SekolahProfile::first();
            $saldoAwal = (float) ($validated['saldo_awal'] ?? 0);
            $rawItems = $this->decodeJsonOrArray($request->input('mutasi_items'));
            $ledger = $this->computeMutasiLedger($saldoAwal, $rawItems);

            $logoPath = null;
            if ($request->hasFile('logo_bank')) {
                $logoResult = app(ImageOptimizationService::class)->storeWithPreset(
                    $request->file('logo_bank'),
                    'rekening_koran_logos',
                    'public',
                    ImageOptimizationService::PRESET_KOP_AND_LOGO,
                );
                $logoPath = $logoResult['path'];
            }

            $rk = RekeningKoran::create([
                'variant' => $this->variant,
                'sekolah_id' => $sekolah?->id,
                'tahun_anggaran' => (int) $validated['tahun_anggaran'],
                'nama_bank' => $validated['nama_bank'],
                'kantor_cabang' => $validated['kantor_cabang'] ?? null,
                'alamat_bank' => $validated['alamat_bank'] ?? null,
                'logo_bank_path' => is_string($logoPath) ? $logoPath : null,
                'nama_nasabah' => $validated['nama_nasabah'] ?? null,
                'alamat_nasabah' => $validated['alamat_nasabah'] ?? null,
                'nomor_rekening' => $validated['nomor_rekening'],
                'mata_uang' => ($validated['mata_uang'] ?? '') !== '' ? $validated['mata_uang'] : 'IDR - INDONESIAN RUPIAH',
                'npwp' => $validated['npwp'] ?? null,
                'periode_awal' => $validated['periode_awal'] ?? null,
                'periode_akhir' => $validated['periode_akhir'] ?? null,
                'saldo_awal' => $saldoAwal,
                'total_mutasi_debet' => $ledger['total_mutasi_debet'],
                'total_mutasi_kredit' => $ledger['total_mutasi_kredit'],
                'saldo_akhir' => $ledger['saldo_akhir'],
                'saldo_akhir_dk' => $ledger['saldo_akhir_dk'],
                'mutasi_items' => $ledger['items'],
                'kota_cetak' => $validated['kota_cetak'] ?? null,
                'tanggal_cetak' => $validated['tanggal_cetak'] ?? null,
                'nama_penandatangan' => $validated['nama_penandatangan'] ?? null,
                'jabatan_penandatangan' => $validated['jabatan_penandatangan'] ?? null,
                'custom_variables' => $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables'))),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Catatan Rekening Koran berhasil disimpan!',
                'data' => $rk,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data Rekening Koran tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error storing Rekening Koran: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menyimpan Rekening Koran.'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $rk = RekeningKoran::where('variant', $this->variant)->findOrFail($id);

            $validated = $request->validate([
                'tahun_anggaran' => 'sometimes|required|integer|min:2000|max:2100',
                'nama_bank' => 'sometimes|required|string|max:255',
                'kantor_cabang' => 'nullable|string|max:255',
                'alamat_bank' => 'nullable|string|max:1000',
                'logo_bank' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
                'remove_logo_bank' => 'nullable',
                'nama_nasabah' => 'nullable|string|max:255',
                'alamat_nasabah' => 'nullable|string|max:1000',
                'nomor_rekening' => 'sometimes|required|string|max:100',
                'mata_uang' => 'nullable|string|max:100',
                'npwp' => 'nullable|string|max:100',
                'periode_awal' => 'nullable|date',
                'periode_akhir' => 'nullable|date',
                'saldo_awal' => 'nullable|numeric',
                'mutasi_items' => 'nullable',
                'kota_cetak' => 'nullable|string|max:255',
                'tanggal_cetak' => 'nullable|date',
                'nama_penandatangan' => 'nullable|string|max:255',
                'jabatan_penandatangan' => 'nullable|string|max:255',
                'custom_variables' => 'nullable',
            ]);

            $updateData = collect($validated)->only([
                'tahun_anggaran',
                'nama_bank',
                'kantor_cabang',
                'alamat_bank',
                'nama_nasabah',
                'alamat_nasabah',
                'nomor_rekening',
                'mata_uang',
                'npwp',
                'periode_awal',
                'periode_akhir',
                'kota_cetak',
                'tanggal_cetak',
                'nama_penandatangan',
                'jabatan_penandatangan',
            ])->all();

            $saldoAwal = array_key_exists('saldo_awal', $validated) && $validated['saldo_awal'] !== null
                ? (float) $validated['saldo_awal']
                : (float) $rk->saldo_awal;

            $rawItems = $request->has('mutasi_items')
                ? $this->decodeJsonOrArray($request->input('mutasi_items'))
                : (is_array($rk->mutasi_items) ? $rk->mutasi_items : []);

            $ledger = $this->computeMutasiLedger($saldoAwal, $rawItems);
            $updateData['saldo_awal'] = $saldoAwal;
            $updateData['total_mutasi_debet'] = $ledger['total_mutasi_debet'];
            $updateData['total_mutasi_kredit'] = $ledger['total_mutasi_kredit'];
            $updateData['saldo_akhir'] = $ledger['saldo_akhir'];
            $updateData['saldo_akhir_dk'] = $ledger['saldo_akhir_dk'];
            $updateData['mutasi_items'] = $ledger['items'];

            $removeLogo = filter_var($request->input('remove_logo_bank', false), FILTER_VALIDATE_BOOLEAN);
            if ($request->hasFile('logo_bank')) {
                $this->deleteStoredLogo($rk->logo_bank_path);
                $logoResult = app(ImageOptimizationService::class)->storeWithPreset(
                    $request->file('logo_bank'),
                    'rekening_koran_logos',
                    'public',
                    ImageOptimizationService::PRESET_KOP_AND_LOGO,
                );
                $updateData['logo_bank_path'] = $logoResult['path'];
            } elseif ($removeLogo) {
                $this->deleteStoredLogo($rk->logo_bank_path);
                $updateData['logo_bank_path'] = null;
            }

            if ($request->has('custom_variables')) {
                $updateData['custom_variables'] = $this->sanitizeCustomVariables($this->decodeJsonOrArray($request->input('custom_variables')));
            }

            $rk->update($updateData);

            return response()->json(['success' => true, 'message' => 'Catatan Rekening Koran berhasil diperbarui!']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error updating Rekening Koran: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal memperbarui Rekening Koran.'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $rk = RekeningKoran::where('variant', $this->variant)->findOrFail($id);
            $this->deleteStoredLogo($rk->logo_bank_path);
            $rk->delete();

            return response()->json(['success' => true, 'message' => 'Catatan Rekening Koran berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting Rekening Koran: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus Rekening Koran.'], 500);
        }
    }

    public function serveLogoMedia(string $filename)
    {
        $cleanName = basename($filename);
        if ($cleanName === '' || $cleanName !== $filename || ! preg_match('/^[A-Za-z0-9._-]+$/', $cleanName)) {
            abort(404);
        }

        $relativePath = 'rekening_koran_logos/'.$cleanName;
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
            $rk = RekeningKoran::with('sekolah')->where('variant', $this->variant)->findOrFail($id);
            $items = is_array($rk->mutasi_items) ? array_values($rk->mutasi_items) : [];

            $logoDataUri = $this->resolveLogoDataUri($rk->logo_bank_path);
            $periodeAwalFmt = $rk->periode_awal ? Carbon::parse($rk->periode_awal)->format('d/m/Y') : '-';
            $periodeAkhirFmt = $rk->periode_akhir ? Carbon::parse($rk->periode_akhir)->format('d/m/Y') : '-';
            $periodeLabel = ($rk->periode_awal || $rk->periode_akhir)
                ? "{$periodeAwalFmt} s.d {$periodeAkhirFmt}"
                : '-';

            $tanggalCetakFmt = $this->formatTanggalIndonesia($rk->tanggal_cetak);
            $fontSize = PdfPaperHelper::resolveFontSize($request->query('fontSize', '8.5pt'), '8.5pt');
            $paperSize = $request->query('paperSize', 'A4');
            $orientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'portrait');
            $paperConfig = PdfPaperHelper::resolvePaper($paperSize, 'A4');

            $pdf = Pdf::loadView('pelengkap.rekening_koran_pdf', [
                'rk' => $rk,
                'items' => $items,
                'logoDataUri' => $logoDataUri,
                'periodeLabel' => $periodeLabel,
                'tanggalCetakFormatted' => $tanggalCetakFmt,
                'fontSize' => $fontSize,
            ]);
            $pdf->setPaper($paperConfig, $orientation);

            if ($isPreview) {
                return response($pdf->output(), 200)
                    ->header('Content-Type', 'application/pdf');
            }

            $safeNomor = str_replace(['/', '\\', ' '], '_', $rk->nomor_rekening ?: $rk->id);

            return $pdf->stream('Rekening_Koran_'.$safeNomor.'.pdf');
        } catch (\Exception $e) {
            Log::error('Error rendering Rekening Koran PDF: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memuat PDF Rekening Koran');
        }
    }

    public function previewCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_REKENING_KORAN,
            $template,
            $templateService,
            fn () => $this->loadRekeningKoranForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Rekening_Koran_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_rekening ?: $record->getKey()),
                $ext
            ),
            true
        );
    }

    public function generateCustomPdf($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomPdf(
            SpjTemplate::TYPE_REKENING_KORAN,
            $template,
            $templateService,
            fn () => $this->loadRekeningKoranForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Rekening_Koran_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_rekening ?: $record->getKey()),
                $ext
            ),
            false
        );
    }

    public function generateCustomDocx($id, SpjTemplate $template, SpjTemplateService $templateService)
    {
        return $this->respondSpjCustomDocx(
            SpjTemplate::TYPE_REKENING_KORAN,
            $template,
            $templateService,
            fn () => $this->loadRekeningKoranForCustom($id),
            fn (SpjTemplate $tpl, $record, string $ext) => $this->sanitizeCustomFilename(
                'Rekening_Koran_'.(Str::slug($tpl->nama, '_') ?: 'Custom'),
                (string) ($record->nomor_rekening ?: $record->getKey()),
                $ext
            )
        );
    }

    protected function loadRekeningKoranForCustom($id): RekeningKoran
    {
        return RekeningKoran::with('sekolah')
            ->where('variant', $this->variant)
            ->findOrFail($id);
    }

    // -------------------------------------------------------------------------
    // Tab 2: Arsip Rekening Koran (PDF & Gambar)
    // -------------------------------------------------------------------------

    public function arsipIndex(Request $request)
    {
        try {
            $search = trim((string) $request->input('search', ''));
            $tahun = $request->input('tahun', '');
            $fileKind = trim((string) $request->input('file_kind', 'all'));

            $query = RekeningKoranArsip::query()
                ->with('uploader:id,name')
                ->where('variant', $this->variant);

            if ($tahun !== '' && is_numeric($tahun)) {
                $query->where('tahun_anggaran', (int) $tahun);
            }

            if (in_array($fileKind, ['pdf', 'image'], true)) {
                $query->where('file_kind', $fileKind);
            }

            if ($search !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
                $query->where(function ($q) use ($search, $likeOp) {
                    $q->where('judul', $likeOp, "%{$search}%")
                        ->orWhere('nama_bank', $likeOp, "%{$search}%")
                        ->orWhere('nomor_rekening', $likeOp, "%{$search}%")
                        ->orWhere('original_filename', $likeOp, "%{$search}%");
                });
            }

            $arsips = $query->orderByDesc('tahun_anggaran')->orderByDesc('id')->get();

            $formatted = $arsips->map(function (RekeningKoranArsip $arsip, int $idx) {
                $periodeAwalFmt = $arsip->periode_awal ? Carbon::parse($arsip->periode_awal)->format('d/m/Y') : '-';
                $periodeAkhirFmt = $arsip->periode_akhir ? Carbon::parse($arsip->periode_akhir)->format('d/m/Y') : '-';

                return [
                    'id' => $arsip->id,
                    'number' => $idx + 1,
                    'tahun_anggaran' => (int) $arsip->tahun_anggaran,
                    'judul' => $arsip->judul,
                    'nama_bank' => $arsip->nama_bank,
                    'nomor_rekening' => $arsip->nomor_rekening,
                    'periode_awal_raw' => $arsip->periode_awal ? Carbon::parse($arsip->periode_awal)->format('Y-m-d') : '',
                    'periode_akhir_raw' => $arsip->periode_akhir ? Carbon::parse($arsip->periode_akhir)->format('Y-m-d') : '',
                    'periode_display' => ($arsip->periode_awal || $arsip->periode_akhir)
                        ? "{$periodeAwalFmt} s.d {$periodeAkhirFmt}"
                        : '-',
                    'keterangan' => $arsip->keterangan,
                    'original_filename' => $arsip->original_filename,
                    'mime_type' => $arsip->mime_type,
                    'file_kind' => $arsip->file_kind,
                    'file_size' => (int) $arsip->file_size,
                    'uploader_name' => $arsip->uploader?->name ?? '-',
                    'file_url' => route(VariantConfig::routeName($this->variant, 'rekening-koran.arsip.file'), $arsip->id),
                    'download_url' => route(VariantConfig::routeName($this->variant, 'rekening-koran.arsip.file'), ['id' => $arsip->id, 'download' => '1']),
                    'pdf_url' => route(VariantConfig::routeName($this->variant, 'rekening-koran.arsip.pdf'), $arsip->id),
                    'created_at' => $arsip->created_at?->format('d/m/Y H:i') ?? '-',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'total' => $formatted->count(),
            ]);
        } catch (\Exception $e) {
            Log::error('Error listing Rekening Koran arsip: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal memuat arsip Rekening Koran.'], 500);
        }
    }

    public function arsipStore(Request $request)
    {
        try {
            $validated = $request->validate([
                'tahun_anggaran' => 'required|integer|min:2000|max:2100',
                'judul' => 'required|string|max:255',
                'nama_bank' => 'nullable|string|max:255',
                'nomor_rekening' => 'nullable|string|max:100',
                'periode_awal' => 'nullable|date',
                'periode_akhir' => 'nullable|date',
                'keterangan' => 'nullable|string|max:2000',
                'file' => 'required|file|mimes:pdf,png,jpg,jpeg,webp|max:15360',
            ], [
                'file.required' => 'Pilih file PDF atau gambar arsip Rekening Koran.',
                'file.mimes' => 'File arsip harus berformat PDF, PNG, JPG, JPEG, atau WEBP.',
                'file.max' => 'Ukuran file arsip maksimal 15 MB.',
            ]);

            $file = $request->file('file');
            $realPath = $file->getRealPath();
            if (! $realPath || ! is_file($realPath)) {
                return response()->json(['success' => false, 'message' => 'Berkas unggahan tidak terbaca.'], 422);
            }

            $ext = strtolower((string) $file->getClientOriginalExtension());
            $detectedMime = @mime_content_type($realPath) ?: ($file->getMimeType() ?: '');

            $fileKind = null;
            $finalMime = $detectedMime;
            if ($ext === 'pdf' || $detectedMime === 'application/pdf') {
                $fh = @fopen($realPath, 'rb');
                $header = $fh ? fread($fh, 5) : '';
                if ($fh) {
                    fclose($fh);
                }
                if ($header !== '%PDF-') {
                    return response()->json([
                        'success' => false,
                        'message' => 'File PDF tidak valid (signature %PDF- tidak ditemukan).',
                    ], 422);
                }
                $fileKind = 'pdf';
                $finalMime = 'application/pdf';
            } else {
                $imgInfo = @getimagesize($realPath);
                if (! is_array($imgInfo) || empty($imgInfo['mime']) || ! str_starts_with((string) $imgInfo['mime'], 'image/')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'File gambar arsip tidak valid atau rusak.',
                    ], 422);
                }
                $fileKind = 'image';
                $finalMime = (string) $imgInfo['mime'];
            }

            $fileSize = (int) ($file->getSize() ?: filesize($realPath) ?: 0);
            if ($fileKind === 'image') {
                $optimized = app(ImageOptimizationService::class)->storeWithPreset(
                    $file,
                    'rekening_koran_arsip/'.$this->variant,
                    'local',
                    ImageOptimizationService::PRESET_DOCUMENT_PHOTO,
                );
                $storedPath = $optimized['path'];
                $finalMime = $optimized['mime_type'];
                $fileSize = $optimized['size'];
            } else {
                $storedPath = app(ExternalStorageService::class)->storeUploadedFile(
                    $file,
                    'rekening_koran_arsip/'.$this->variant,
                    ExternalStorageService::VISIBILITY_PRIVATE,
                );
            }

            $sekolah = SekolahProfile::first();

            $arsip = RekeningKoranArsip::create([
                'variant' => $this->variant,
                'sekolah_id' => $sekolah?->id,
                'tahun_anggaran' => (int) $validated['tahun_anggaran'],
                'judul' => $validated['judul'],
                'nama_bank' => $validated['nama_bank'] ?? null,
                'nomor_rekening' => $validated['nomor_rekening'] ?? null,
                'periode_awal' => $validated['periode_awal'] ?? null,
                'periode_akhir' => $validated['periode_akhir'] ?? null,
                'keterangan' => $validated['keterangan'] ?? null,
                'file_path' => (string) $storedPath,
                'original_filename' => (string) $file->getClientOriginalName(),
                'mime_type' => $finalMime,
                'file_kind' => $fileKind,
                'file_size' => $fileSize,
                'uploaded_by' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Arsip Rekening Koran berhasil disimpan!',
                'data' => $arsip,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Data arsip tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ExternalStorageNotReadyException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error storing Rekening Koran arsip: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menyimpan arsip Rekening Koran.'], 500);
        }
    }

    public function arsipDestroy($id)
    {
        try {
            $arsip = RekeningKoranArsip::where('variant', $this->variant)->findOrFail($id);
            if ($arsip->file_path) {
                app(ExternalStorageService::class)->delete(ExternalStorageService::VISIBILITY_PRIVATE, $arsip->file_path);
            }
            $arsip->delete();

            return response()->json(['success' => true, 'message' => 'Arsip Rekening Koran berhasil dihapus!']);
        } catch (\Exception $e) {
            Log::error('Error deleting Rekening Koran arsip: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Gagal menghapus arsip Rekening Koran.'], 500);
        }
    }

    public function arsipFile(Request $request, $id)
    {
        $arsip = RekeningKoranArsip::where('variant', $this->variant)->findOrFail($id);
        $fullPath = $arsip->file_path
            ? app(ExternalStorageService::class)->resolveReadPath(ExternalStorageService::VISIBILITY_PRIVATE, $arsip->file_path)
            : null;
        if ($fullPath === null) {
            abort(404);
        }

        $disposition = $request->query('download') === '1' ? 'attachment' : 'inline';
        $safeFilename = str_replace(['"', "\r", "\n"], '_', $arsip->original_filename ?: ('arsip_'.$arsip->id));

        return response()->file($fullPath, [
            'Content-Type' => $arsip->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => $disposition.'; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function arsipPdf(Request $request, $id)
    {
        $arsip = RekeningKoranArsip::where('variant', $this->variant)->findOrFail($id);
        $fullPath = $arsip->file_path
            ? app(ExternalStorageService::class)->resolveReadPath(ExternalStorageService::VISIBILITY_PRIVATE, $arsip->file_path)
            : null;
        if ($fullPath === null) {
            abort(404);
        }

        if ($arsip->file_kind === 'pdf') {
            $safeFilename = Str::slug(pathinfo($arsip->original_filename ?: $arsip->judul, PATHINFO_FILENAME) ?: 'arsip_rekening_koran', '_').'.pdf';

            return response()->file($fullPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $bytes = @file_get_contents($fullPath);
        if ($bytes === false) {
            abort(404);
        }

        $mime = $arsip->mime_type ?: (@mime_content_type($fullPath) ?: 'image/png');
        $imageDataUri = 'data:'.$mime.';base64,'.base64_encode($bytes);
        $periodeAwalFmt = $arsip->periode_awal ? Carbon::parse($arsip->periode_awal)->format('d/m/Y') : '-';
        $periodeAkhirFmt = $arsip->periode_akhir ? Carbon::parse($arsip->periode_akhir)->format('d/m/Y') : '-';

        $pdf = Pdf::loadView('pelengkap.rekening_koran_arsip_image_pdf', [
            'arsip' => $arsip,
            'imageDataUri' => $imageDataUri,
            'periodeDisplay' => ($arsip->periode_awal || $arsip->periode_akhir)
                ? "{$periodeAwalFmt} s.d {$periodeAkhirFmt}"
                : '-',
        ]);
        $pdf->setPaper('A4', 'portrait');

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf');
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Hitung saldo berjalan per baris mutasi sesuai konvensi rekening koran bank:
     * Saldo baru = Saldo sebelumnya + Mutasi Kredit - Mutasi Debet
     *
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   total_mutasi_debet: float,
     *   total_mutasi_kredit: float,
     *   saldo_akhir: float,
     *   saldo_akhir_dk: string
     * }
     */
    public function computeMutasiLedger(float $saldoAwal, array $rawItems): array
    {
        $running = round($saldoAwal, 2);
        $totalDebet = 0.0;
        $totalKredit = 0.0;
        $items = [];

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tgl = trim((string) ($row['tanggal_transaksi'] ?? $row['tanggal'] ?? ''));
            $noArsip = trim((string) ($row['no_arsip'] ?? ''));
            $kode = trim((string) ($row['kode'] ?? ''));
            $ket = trim((string) ($row['keterangan'] ?? $row['uraian'] ?? ''));
            $debet = max(0.0, round((float) ($row['mutasi_debet'] ?? 0), 2));
            $kredit = max(0.0, round((float) ($row['mutasi_kredit'] ?? 0), 2));
            $userId = trim((string) ($row['user_id'] ?? ''));
            $cabLok = trim((string) ($row['cab_lok'] ?? ''));

            if ($tgl === '' && $noArsip === '' && $kode === '' && $ket === '' && $debet <= 0 && $kredit <= 0) {
                continue;
            }

            $totalDebet = round($totalDebet + $debet, 2);
            $totalKredit = round($totalKredit + $kredit, 2);
            $running = round($running + $kredit - $debet, 2);
            $dk = $running >= 0 ? 'K' : 'D';

            $items[] = [
                'tanggal_transaksi' => $tgl,
                'no_arsip' => $noArsip,
                'kode' => $kode,
                'keterangan' => $ket,
                'mutasi_debet' => $debet,
                'mutasi_kredit' => $kredit,
                'saldo' => $running,
                'dk' => $dk,
                'user_id' => $userId,
                'cab_lok' => $cabLok,
            ];
        }

        return [
            'items' => $items,
            'total_mutasi_debet' => $totalDebet,
            'total_mutasi_kredit' => $totalKredit,
            'saldo_akhir' => $running,
            'saldo_akhir_dk' => $running >= 0 ? 'K' : 'D',
        ];
    }

    private function resolveLogoDataUri(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }
        $rel = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }

        $fullPath = app(ExternalStorageService::class)->resolveReadPath(
            ExternalStorageService::VISIBILITY_PUBLIC,
            $rel,
        );

        if ($fullPath === null || ! is_file($fullPath) || ! is_readable($fullPath)) {
            return null;
        }

        $mime = @mime_content_type($fullPath) ?: '';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        $bytes = @file_get_contents($fullPath);

        return $bytes !== false ? 'data:'.$mime.';base64,'.base64_encode($bytes) : null;
    }

    private function deleteStoredLogo(?string $path): void
    {
        if (! is_string($path) || trim($path) === '') {
            return;
        }
        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (! str_starts_with($normalized, 'rekening_koran_logos/')) {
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

    private function formatTanggalIndonesia(mixed $date): string
    {
        if (! $date) {
            return '-';
        }
        $obj = Carbon::parse($date);
        $bulan = match ($obj->format('F')) {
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
            default => $obj->format('F'),
        };

        return $obj->format('d').' '.$bulan.' '.$obj->format('Y');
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
