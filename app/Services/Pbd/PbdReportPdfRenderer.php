<?php

namespace App\Services\Pbd;

use App\Models\PbdPlan;
use App\Models\PbdReport;
use App\Models\SekolahProfile;
use App\Services\ExternalStorageService;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

class PbdReportPdfRenderer
{
    public function __construct(
        protected PbdChartImageGenerator $chartGenerator,
        protected PbdReportTocBuilder $tocBuilder,
    ) {}

    /**
     * Render standalone PDF response for 'pbd', 'rkjm', or 'rkts'.
     *
     * @param  array<string, mixed>  $paired
     * @param  array<string, mixed>|null  $lampiranOverride
     */
    public function render(PbdPlan $plan, PbdReport $report, array $paired, string $docType, ?array $lampiranOverride = null): Response
    {
        $sections = is_array($report->sections_json) ? $report->sections_json : [];
        $lampiranConfig = $report->resolvedLampiranConfig($lampiranOverride);
        $chartItems = $paired['rapor']['chart_items'] ?? [];
        $chartDataUri = $this->chartGenerator->generateDataUri(
            $chartItems,
            "Skor/Persentase Indikator Utama {$plan->tahun_rapor}"
        );
        $chartHtmlFallback = $chartDataUri === null
            ? $this->chartGenerator->generateHtmlBars($chartItems)
            : '';

        $coverMode = ($report->cover_mode ?? PbdReport::COVER_MODE_INTERACTIVE) === PbdReport::COVER_MODE_CLASSIC
            ? PbdReport::COVER_MODE_CLASSIC
            : PbdReport::COVER_MODE_INTERACTIVE;

        $coverImageDataUri = null;
        if ($coverMode === PbdReport::COVER_MODE_INTERACTIVE) {
            $coverImages = is_array($report->cover_images_json) ? $report->cover_images_json : [];
            $path = is_string($coverImages[$docType] ?? null) ? trim($coverImages[$docType]) : '';
            if ($path !== '' && Storage::disk('local')->exists($path)) {
                $bytes = Storage::disk('local')->get($path);
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';
                if ($bytes !== '') {
                    $coverImageDataUri = "data:{$mime};base64,".base64_encode($bytes);
                }
            }
        }

        $sekolah = SekolahProfile::first();
        $logoDaerahDataUri = ExternalStorageService::resolvePublicImageDataUri($sekolah?->logo_daerah);
        $logoSekolahDataUri = ExternalStorageService::resolvePublicImageDataUri($sekolah?->logo_sekolah);
        $useKopSurat = $report->useKopSuratPengesahan();

        $arialNarrowFonts = $this->resolveArialNarrowFontUris();

        $docTitleLabel = match ($docType) {
            PbdReport::DOC_RKJM => "Laporan RKJM {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}",
            PbdReport::DOC_RKTS => "Laporan RKTS/RKT {$plan->tahun_perencanaan}",
            default => "Laporan PBD {$plan->tahun_perencanaan}",
        };

        $viewName = match ($docType) {
            PbdReport::DOC_RKJM => 'pbd.reports.rkjm_pdf',
            PbdReport::DOC_RKTS => 'pbd.reports.rkts_pdf',
            default => 'pbd.reports.pbd_pdf',
        };

        $tocEntries = $this->tocBuilder->buildEntries($plan, $report, $paired, $sections, $docType, $lampiranConfig);

        $viewData = [
            'plan' => $plan,
            'report' => $report,
            'paired' => $paired,
            'school' => $paired['school'],
            'sekolah' => $sekolah,
            'rapor' => $paired['rapor'],
            'rkas' => $paired['rkas_summary'],
            'intro' => $sections['intro_analysis'] ?? [],
            'rkjm' => $sections['rkjm'] ?? [],
            'rkt' => $sections['rkt_programs'] ?? [],
            'monev' => $sections['monev_closing'] ?? [],
            'lampiranConfig' => $lampiranConfig,
            'chartDataUri' => $chartDataUri,
            'chartHtmlFallback' => $chartHtmlFallback,
            'docType' => $docType,
            'docTitleLabel' => $docTitleLabel,
            'coverMode' => $coverMode,
            'coverImageDataUri' => $coverImageDataUri,
            'logoDaerahDataUri' => $logoDaerahDataUri,
            'logoSekolahDataUri' => $logoSekolahDataUri,
            'useKopSurat' => $useKopSurat,
            'arialNarrowFonts' => $arialNarrowFonts,
            'tocEntries' => $tocEntries,
            'tocPages' => [],
            'useFormalFooterPageNumbers' => true,
        ];

        $filename = sprintf('Laporan_%s_%d.pdf', strtoupper($docType), $plan->tahun_perencanaan);

        // Preserve mocked Pdf facade compatibility in unit/feature tests
        if (Pdf::getFacadeRoot() instanceof MockInterface) {
            $pdf = Pdf::loadView($viewName, $viewData);
            $pdf->setPaper('A4', 'portrait');
            $pdf->setOption('isRemoteEnabled', false);
            $pdf->setOption('isPhpEnabled', false);
            $pdf->setOption('defaultFont', 'Arial Narrow');

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        // Pass 1: Measure exact physical page numbers for every section/sub-section
        $physicalPages = $this->measurePhysicalTocPages($viewName, $viewData);
        $bab1PhysicalPage = $physicalPages['bab1'] ?? 5;
        $tocPages = $this->tocBuilder->formatPageMap($physicalPages, $bab1PhysicalPage);

        // Pass 2: Render final PDF with populated TOC page numbers and formal Roman/Arabic footer
        $viewData['tocPages'] = $tocPages;
        $pdf = Pdf::loadView($viewName, $viewData);
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isPhpEnabled', false);
        $pdf->setOption('defaultFont', 'Arial Narrow');

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        $tocBuilder = $this->tocBuilder;
        $dompdf->getCanvas()->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($bab1PhysicalPage, $tocBuilder): void {
            unset($pageCount);
            if ($pageNumber === 1) {
                return;
            }

            $label = $pageNumber < $bab1PhysicalPage
                ? 'Halaman '.$tocBuilder->toRoman(max(1, $pageNumber - 1))
                : 'Halaman '.($pageNumber - $bab1PhysicalPage + 1);

            $font = $fontMetrics->getFont('Arial Narrow', 'bold') ?: $fontMetrics->getFont('Helvetica', 'bold');
            $size = 8;
            $textWidth = $fontMetrics->getTextWidth($label, $font, $size);
            $x = $canvas->get_width() - 56.693 - $textWidth;
            $y = $canvas->get_height() - 40.5;

            $canvas->text($x, $y, $label, $font, $size, [0.059, 0.161, 0.290]);
        });

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Perform a silent first DomPDF render pass to capture the physical page number
     * of every element annotated with data-toc-id.
     *
     * @param  array<string, mixed>  $viewData
     * @return array<string, int>
     */
    private function measurePhysicalTocPages(string $viewName, array $viewData): array
    {
        $html = view($viewName, $viewData)->render();
        $dompdf = new Dompdf;
        $options = $dompdf->getOptions();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('Arial Narrow');

        $physicalPages = [];
        $dompdf->setCallbacks([
            'capture_toc_pages' => [
                'event' => 'begin_frame',
                'f' => static function ($frame) use (&$physicalPages, $dompdf): void {
                    $node = $frame->get_node();
                    if ($node instanceof \DOMElement && $node->hasAttribute('data-toc-id')) {
                        $id = trim($node->getAttribute('data-toc-id'));
                        if ($id !== '' && ! isset($physicalPages[$id])) {
                            $physicalPages[$id] = (int) $dompdf->getCanvas()->get_page_number();
                        }
                    }
                },
            ],
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $physicalPages;
    }

    /**
     * @return array<string, string>
     */
    private function resolveArialNarrowFontUris(): array
    {
        $map = [
            'regular' => 'ARIALN.TTF',
            'bold' => 'ARIALNB.TTF',
            'italic' => 'ARIALNI.TTF',
            'bold_italic' => 'ARIALNBI.TTF',
        ];
        $uris = [];
        foreach ($map as $key => $file) {
            $path = storage_path('fonts'.DIRECTORY_SEPARATOR.$file);
            if (is_file($path)) {
                $uris[$key] = 'file:///'.ltrim(str_replace('\\', '/', $path), '/');
            }
        }

        return $uris;
    }
}
