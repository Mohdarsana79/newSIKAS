<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
use App\Models\SpjTemplate;
use App\Services\SpjTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class RekapitulasiCustomTemplateController extends Controller
{
    public function __construct(
        protected SpjTemplateService $templateService,
    ) {}

    /**
     * Cetak / Preview PDF dokumen Rekapitulasi menggunakan template Word (.docx) kustom via LibreOffice.
     */
    public function pdf(Request $request, string $type, SpjTemplate $template): Response
    {
        if (! in_array($type, SpjTemplate::REKAPITULASI_TYPES, true) || $template->document_type !== $type) {
            return response('Template kustom tidak ditemukan untuk jenis dokumen Rekapitulasi ini.', 404);
        }

        $variant = app()->bound('variant') ? (string) app('variant') : VariantConfig::REGULER;
        $params = $this->extractParams($request);

        $docxPath = null;
        try {
            $docxPath = $this->templateService->compileRekapitulasiDocx($template, $variant, $params);
            $pdfPath = $this->templateService->convertDocxToPdf($docxPath);
        } catch (KwitansiTemplateException $e) {
            return response($e->getMessage(), 422);
        } catch (\Throwable $e) {
            Log::error("Error compiling custom Rekapitulasi PDF ({$type}): ".$e->getMessage());

            return response('Gagal mencetak PDF dari template kustom: '.$e->getMessage(), 500);
        } finally {
            if ($docxPath !== null && is_file($docxPath)) {
                @unlink($docxPath);
            }
        }

        $filename = $this->buildDownloadFilename($type, $template, $params, 'pdf');
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response()
            ->file($pdfPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Unduh hasil kompilasi dokumen Rekapitulasi dalam format Microsoft Word (.docx).
     */
    public function docx(Request $request, string $type, SpjTemplate $template): BinaryFileResponse|Response
    {
        if (! in_array($type, SpjTemplate::REKAPITULASI_TYPES, true) || $template->document_type !== $type) {
            return response('Template kustom tidak ditemukan untuk jenis dokumen Rekapitulasi ini.', 404);
        }

        $variant = app()->bound('variant') ? (string) app('variant') : VariantConfig::REGULER;
        $params = $this->extractParams($request);

        try {
            $docxPath = $this->templateService->compileRekapitulasiDocx($template, $variant, $params);
        } catch (KwitansiTemplateException $e) {
            return response($e->getMessage(), 422);
        } catch (\Throwable $e) {
            Log::error("Error compiling custom Rekapitulasi DOCX ({$type}): ".$e->getMessage());

            return response('Gagal membuat dokumen Word dari template kustom: '.$e->getMessage(), 500);
        }

        $filename = $this->buildDownloadFilename($type, $template, $params, 'docx');

        return response()
            ->download(
                $docxPath,
                $filename,
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
            )
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractParams(Request $request): array
    {
        return [
            'tahun' => $request->query('tahun'),
            'bulan' => (string) $request->query('bulan', 'januari'),
            'periode' => (string) $request->query('periode', $request->query('bulan', 'januari')),
            'jenis_laporan' => (string) $request->query('jenis_laporan', 'bulanan'),
            'fase' => (string) $request->query('fase', 'Tahunan'),
            'bku_mode' => (string) $request->query('bku_mode', 'sikas'),
            'tanggal_cetak' => (string) $request->query('tanggal_cetak', ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function buildDownloadFilename(string $type, SpjTemplate $template, array $params, string $ext): string
    {
        $tahun = preg_replace('/[^0-9]/', '', (string) ($params['tahun'] ?? date('Y'))) ?: date('Y');
        $periodPart = $type === SpjTemplate::TYPE_REK_REALISASI
            ? (string) ($params['fase'] ?? 'Tahunan')
            : (in_array($type, [SpjTemplate::TYPE_REALISASI, SpjTemplate::TYPE_BHP, SpjTemplate::TYPE_BHM], true)
                ? (string) ($params['periode'] ?? $params['jenis_laporan'] ?? 'Periode')
                : (string) ($params['bulan'] ?? 'Bulan'));

        $slugType = Str::slug(SpjTemplate::labelForType($type), '_');
        $slugPeriode = Str::slug($periodPart, '_') ?: 'periode';
        $slugTpl = Str::slug($template->nama, '_');

        return trim("{$slugType}_{$slugPeriode}_{$tahun}_{$slugTpl}", '_').'.'.$ext;
    }
}
