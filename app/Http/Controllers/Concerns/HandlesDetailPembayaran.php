<?php

namespace App\Http\Controllers\Concerns;

use App\Exports\DetailPembayaranExport;
use App\Services\RkasPaymentDetailService;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

trait HandlesDetailPembayaran
{
    public function detailPembayaran(Request $request, $id, RkasPaymentDetailService $paymentDetailService)
    {
        $payload = $this->buildDetailPembayaranPayload(
            $request,
            $id,
            $paymentDetailService,
            applyClientQueryFilters: false,
        );

        return $this->renderVariant('Penganggaran/DetailPembayaran', $payload);
    }

    public function exportDetailPembayaranPdf(Request $request, $id, RkasPaymentDetailService $paymentDetailService)
    {
        $payload = $this->buildDetailPembayaranPayload(
            $request,
            $id,
            $paymentDetailService,
            applyClientQueryFilters: true,
        );

        $resolvedOrientation = PdfPaperHelper::resolveOrientation($request->query('orientation'), 'landscape');
        $pdf = Pdf::loadView('laporan.detail_pembayaran', array_merge($payload, [
            'paper_size' => PdfPaperHelper::resolveCssPaperSize($request->query('paper_size'), 'A4'),
            'orientation' => $resolvedOrientation,
            'font_size' => PdfPaperHelper::resolveFontSize($request->query('font_size'), '9pt'),
        ]))->setPaper(
            PdfPaperHelper::resolvePaper($request->query('paper_size'), 'A4'),
            $resolvedOrientation,
        );

        return $pdf->stream($this->buildDetailPembayaranFilename($payload, 'pdf'));
    }

    public function exportDetailPembayaranExcel(Request $request, $id, RkasPaymentDetailService $paymentDetailService)
    {
        $payload = $this->buildDetailPembayaranPayload(
            $request,
            $id,
            $paymentDetailService,
            applyClientQueryFilters: true,
        );

        return Excel::download(
            new DetailPembayaranExport($payload),
            $this->buildDetailPembayaranFilename($payload, 'xlsx'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDetailPembayaranPayload(
        Request $request,
        $id,
        RkasPaymentDetailService $paymentDetailService,
        bool $applyClientQueryFilters,
    ): array {
        return $paymentDetailService->build(
            variant: $this->variant,
            penganggaranId: $id,
            isPerubahan: $this->isDetailPembayaranPerubahan(),
            requestedTahap: $request->filled('tahap') ? (int) $request->query('tahap') : null,
            requestedBulan: $request->query('bulan'),
            includeUnassigned: $applyClientQueryFilters ? $request->boolean('include_unassigned', true) : true,
            bankFilter: $applyClientQueryFilters ? $request->query('bank') : null,
            searchFilter: $applyClientQueryFilters ? $request->query('search') : null,
            useArkasUraian: $this->isArkasUraianMode($request),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildDetailPembayaranFilename(array $payload, string $extension): string
    {
        $tahap = $payload['filters']['tahap'];
        $bulan = $payload['filters']['bulan'];
        $suffixPerubahan = ! empty($payload['filters']['is_perubahan']) ? '_perubahan' : '';
        $suffixBulan = $bulan !== 'Semua' ? '_'.strtolower((string) $bulan) : '';
        $tahun = $payload['anggaran']['tahun_anggaran'] ?? '';

        return 'detail_pembayaran'.$suffixPerubahan.'_tahap'.$tahap.$suffixBulan.'_'.$tahun.'.'.$extension;
    }

    abstract protected function isDetailPembayaranPerubahan(): bool;

    abstract protected function isArkasUraianMode(Request $request): bool;
}
