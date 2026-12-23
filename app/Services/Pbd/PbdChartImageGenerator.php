<?php

namespace App\Services\Pbd;

class PbdChartImageGenerator
{
    /**
     * Render horizontal bar chart PNG to a temporary file path.
     *
     * @param  array<int, array{kode?: string, label?: string, score?: float|int, score_label?: string, capaian_level?: string}>  $chartItems
     */
    public function generatePngFile(array $chartItems, string $title = ''): ?string
    {
        if ($chartItems === [] || ! extension_loaded('gd')) {
            return null;
        }

        $items = array_slice(array_values($chartItems), 0, 14);
        $count = count($items);
        $width = 920;
        $barHeight = 24;
        $rowGap = 14;
        $topPad = $title !== '' ? 50 : 24;
        $bottomPad = 42;
        $leftPad = 270;
        $rightPad = 78;
        $height = $topPad + ($count * ($barHeight + $rowGap)) + $bottomPad;

        $img = imagecreatetruecolor($width, $height);
        if (! $img) {
            return null;
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $border = imagecolorallocate($img, 203, 213, 225);
        $grid = imagecolorallocate($img, 226, 232, 240);
        $textDark = imagecolorallocate($img, 15, 41, 74);
        $textMuted = imagecolorallocate($img, 71, 85, 105);
        $barDefault = imagecolorallocate($img, 15, 41, 74);

        imagefill($img, 0, 0, $white);

        $plotWidth = $width - $leftPad - $rightPad;
        $plotTop = $topPad;
        $plotBottom = $height - $bottomPad;

        if ($title !== '') {
            imagestring($img, 4, (int) ($width / 2 - (strlen($title) * 4)), 16, $this->asciiSafe($title), $textDark);
        }

        // Gridlines 0..100
        foreach ([0, 20, 40, 60, 80, 100] as $tick) {
            $x = (int) round($leftPad + ($plotWidth * ($tick / 100)));
            imageline($img, $x, $plotTop, $x, $plotBottom, $tick === 0 ? $border : $grid);
            $tickLabel = (string) $tick;
            imagestring($img, 2, $x - (strlen($tickLabel) * 3), $plotBottom + 8, $tickLabel, $textMuted);
        }

        // Draw bars
        foreach ($items as $idx => $item) {
            $score = max(0.0, min(100.0, (float) ($item['score'] ?? 0)));
            $yTop = $plotTop + ($idx * ($barHeight + $rowGap)) + 4;
            $yBottom = $yTop + $barHeight;
            $barWidth = (int) round($plotWidth * ($score / 100));

            $labelRaw = $this->asciiSafe((string) ($item['label'] ?? $item['kode'] ?? '-'));
            if (strlen($labelRaw) > 38) {
                $labelRaw = substr($labelRaw, 0, 35).'...';
            }
            $labelWidth = strlen($labelRaw) * 6;
            imagestring($img, 2, max(8, $leftPad - $labelWidth - 10), $yTop + 5, $labelRaw, $textDark);

            imagefilledrectangle($img, $leftPad, $yTop, $leftPad + max(2, $barWidth), $yBottom, $barDefault);

            $scoreText = $this->asciiSafe((string) ($item['score_label'] ?? $score));
            imagestring($img, 2, $leftPad + $barWidth + 8, $yTop + 5, $scoreText, $textDark);
        }

        imagerectangle($img, $leftPad, $plotTop, $leftPad + $plotWidth, $plotBottom, $border);

        $tmpDir = storage_path('app/temp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $path = $tmpDir.DIRECTORY_SEPARATOR.'pbd_chart_'.uniqid('', true).'.png';
        $saved = imagepng($img, $path);
        imagedestroy($img);

        return ($saved && is_file($path)) ? $path : null;
    }

    /**
     * Generate base64 PNG data URI for DomPDF embedding.
     *
     * @param  array<int, array{kode?: string, label?: string, score?: float|int, score_label?: string, capaian_level?: string}>  $chartItems
     */
    public function generateDataUri(array $chartItems, string $title = ''): ?string
    {
        $path = $this->generatePngFile($chartItems, $title);
        if (! $path) {
            return null;
        }
        $bytes = @file_get_contents($path);
        @unlink($path);

        if ($bytes === false || $bytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    /**
     * Simple HTML/CSS horizontal bar chart fallback for PDF when GD is absent.
     *
     * @param  array<int, array{kode?: string, label?: string, score?: float|int, score_label?: string, capaian_level?: string}>  $chartItems
     */
    public function generateHtmlBars(array $chartItems): string
    {
        $items = array_slice(array_values($chartItems), 0, 14);
        if ($items === []) {
            return '';
        }

        $rows = '';
        foreach ($items as $item) {
            $score = max(0.0, min(100.0, (float) ($item['score'] ?? 0)));
            $label = e((string) ($item['label'] ?? $item['kode'] ?? '-'));
            $scoreLabel = e((string) ($item['score_label'] ?? $score));
            $pct = round($score, 1);
            $rows .= '<tr>'
                .'<td style="width:36%;text-align:right;padding:3px 6px;border:none;font-size:8.5pt;">'.$label.'</td>'
                .'<td style="width:52%;padding:3px 4px;border:none;">'
                .'<div style="width:100%;background:#eef2f7;height:12px;">'
                .'<div style="width:'.$pct.'%;background:#2F5597;height:12px;"></div>'
                .'</div></td>'
                .'<td style="width:12%;padding:3px 4px;border:none;font-size:8.5pt;font-weight:bold;">'.$scoreLabel.'</td>'
                .'</tr>';
        }

        return '<table style="width:100%;border-collapse:collapse;margin:8px 0;">'.$rows.'</table>';
    }

    private function asciiSafe(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }
}
