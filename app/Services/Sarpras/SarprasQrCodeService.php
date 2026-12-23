<?php

namespace App\Services\Sarpras;

/**
 * Pure-PHP offline ISO/IEC 18004 QR Code generator (Byte mode, ECC Level L, Versions 1–8).
 * Produces crisp monochrome PNG (via GD for DomPDF) or SVG without external API calls.
 */
class SarprasQrCodeService
{
    /** @var array<int, array{data: int, ecc: int, blocks: int, align: array<int, int>}> */
    private const VERSION_SPECS = [
        1 => ['data' => 19, 'ecc' => 7, 'blocks' => 1, 'align' => []],
        2 => ['data' => 34, 'ecc' => 10, 'blocks' => 1, 'align' => [6, 18]],
        3 => ['data' => 55, 'ecc' => 15, 'blocks' => 1, 'align' => [6, 22]],
        4 => ['data' => 80, 'ecc' => 20, 'blocks' => 1, 'align' => [6, 26]],
        5 => ['data' => 108, 'ecc' => 26, 'blocks' => 1, 'align' => [6, 30]],
        6 => ['data' => 136, 'ecc' => 18, 'blocks' => 2, 'align' => [6, 34]],
        7 => ['data' => 156, 'ecc' => 20, 'blocks' => 2, 'align' => [6, 22, 38]],
        8 => ['data' => 194, 'ecc' => 24, 'blocks' => 2, 'align' => [6, 24, 42]],
    ];

    public function toSvg(string $text, int $size = 120, int $quietZone = 2): string
    {
        $matrix = $this->encodeMatrix($text);
        $n = count($matrix);
        $total = $n + ($quietZone * 2);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$total.' '.$total.'" width="'.$size.'" height="'.$size.'" shape-rendering="crispEdges">';
        $svg .= '<rect width="'.$total.'" height="'.$total.'" fill="#FFFFFF"/>';
        $path = '';
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $path .= 'M'.($x + $quietZone).','.($y + $quietZone).'h1v1h-1z';
                }
            }
        }
        $svg .= '<path d="'.$path.'" fill="#0F172A"/>';
        $svg .= '</svg>';

        return $svg;
    }

    public function toDataUri(string $text, int $size = 160, int $quietZone = 2): string
    {
        if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
            $matrix = $this->encodeMatrix($text);
            $n = count($matrix);
            $total = $n + ($quietZone * 2);
            $scale = max(2, (int) floor($size / $total));
            $imgSize = $total * $scale;

            $img = imagecreatetruecolor($imgSize, $imgSize);
            $white = imagecolorallocate($img, 255, 255, 255);
            $black = imagecolorallocate($img, 15, 23, 42);
            imagefilledrectangle($img, 0, 0, $imgSize, $imgSize, $white);

            for ($y = 0; $y < $n; $y++) {
                for ($x = 0; $x < $n; $x++) {
                    if ($matrix[$y][$x] === 1) {
                        $px = ($x + $quietZone) * $scale;
                        $py = ($y + $quietZone) * $scale;
                        imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $black);
                    }
                }
            }

            ob_start();
            imagepng($img);
            $png = (string) ob_get_clean();
            imagedestroy($img);

            return 'data:image/png;base64,'.base64_encode($png);
        }

        return 'data:image/svg+xml;base64,'.base64_encode($this->toSvg($text, $size, $quietZone));
    }

    /**
     * @return array<int, array<int, int>>
     */
    public function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = 1;
        foreach (self::VERSION_SPECS as $v => $spec) {
            // Byte mode overhead: 4 bits mode + 8 bits len + 4 bits terminator -> max bytes = data - 2
            if ($len <= $spec['data'] - 2) {
                $version = $v;
                break;
            }
            $version = $v;
        }
        $spec = self::VERSION_SPECS[$version];
        if ($len > $spec['data'] - 2) {
            $bytes = array_slice($bytes, 0, $spec['data'] - 2);
            $len = count($bytes);
        }

        // Build bitstream (Byte mode: 0100)
        $bits = '0100'.str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $capacityBits = $spec['data'] * 8;
        $bits .= str_repeat('0', min(4, max(0, $capacityBits - strlen($bits))));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = (int) bindec(substr($bits, $i, 8));
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $spec['data']) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // Split into blocks and compute Reed-Solomon ECC
        $blockCount = $spec['blocks'];
        $blockSize = (int) ($spec['data'] / $blockCount);
        $dataBlocks = [];
        $eccBlocks = [];
        for ($b = 0; $b < $blockCount; $b++) {
            $block = array_slice($dataCodewords, $b * $blockSize, $blockSize);
            $dataBlocks[] = $block;
            $eccBlocks[] = $this->rsComputeEcc($block, $spec['ecc']);
        }

        // Interleave data and ECC codewords
        $codewords = [];
        for ($i = 0; $i < $blockSize; $i++) {
            for ($b = 0; $b < $blockCount; $b++) {
                $codewords[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $spec['ecc']; $i++) {
            for ($b = 0; $b < $blockCount; $b++) {
                $codewords[] = $eccBlocks[$b][$i];
            }
        }

        $allBits = '';
        foreach ($codewords as $cw) {
            $allBits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        $size = 17 + 4 * $version;
        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        $this->drawFinder($matrix, $reserved, 0, 0, $size);
        $this->drawFinder($matrix, $reserved, $size - 7, 0, $size);
        $this->drawFinder($matrix, $reserved, 0, $size - 7, $size);

        // Alignment patterns
        $align = $spec['align'];
        if ($align !== []) {
            foreach ($align as $ax) {
                foreach ($align as $ay) {
                    if ($reserved[$ay][$ax]) {
                        continue;
                    }
                    $this->drawAlignment($matrix, $reserved, $ax, $ay);
                }
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $matrix[6][$i] = $bit;
            $reserved[6][$i] = true;
            $matrix[$i][6] = $bit;
            $reserved[$i][6] = true;
        }

        // Dark module
        $matrix[4 * $version + 9][8] = 1;
        $reserved[4 * $version + 9][8] = true;

        // Reserve format info cells
        for ($i = 0; $i <= 8; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Reserve version info for version >= 7
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$i][$size - 11 + $j] = true;
                    $reserved[$size - 11 + $j][$i] = true;
                }
            }
            $this->drawVersionInfo($matrix, $version, $size);
        }

        // Place data bits in zig-zag order + apply mask 0: (row + col) % 2 === 0
        $bitIdx = 0;
        $totalBits = strlen($allBits);
        $upward = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col = 5;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if ($reserved[$row][$c]) {
                        continue;
                    }
                    $bit = $bitIdx < $totalBits ? (int) $allBits[$bitIdx] : 0;
                    $bitIdx++;
                    if (($row + $c) % 2 === 0) {
                        $bit ^= 1;
                    }
                    $matrix[$row][$c] = $bit;
                }
            }
            $upward = ! $upward;
        }

        // Draw format info for ECC Level L (01) + Mask 0 (000) -> 0x77C4
        $formatBits = '111011111000100';
        for ($i = 0; $i <= 5; $i++) {
            $matrix[8][$i] = (int) $formatBits[$i];
        }
        $matrix[8][7] = (int) $formatBits[6];
        $matrix[8][8] = (int) $formatBits[7];
        $matrix[7][8] = (int) $formatBits[8];
        for ($i = 0; $i < 6; $i++) {
            $matrix[5 - $i][8] = (int) $formatBits[9 + $i];
        }
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = (int) $formatBits[$i];
        }
        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 8 + $i] = (int) $formatBits[7 + $i];
        }

        return $matrix;
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function drawFinder(array &$matrix, array &$reserved, int $startX, int $startY, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $startX + $dx;
                $y = $startY + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inPattern = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                $isDark = $inPattern && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 ||
                    ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $matrix[$y][$x] = $isDark ? 1 : 0;
                $reserved[$y][$x] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function drawAlignment(array &$matrix, array &$reserved, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                $isDark = max(abs($dx), abs($dy)) !== 1;
                $matrix[$y][$x] = $isDark ? 1 : 0;
                $reserved[$y][$x] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function drawVersionInfo(array &$matrix, int $version, int $size): void
    {
        $rem = $version << 12;
        $gen = 0x1F25;
        for ($i = 17; $i >= 12; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= $gen << ($i - 12);
            }
        }
        $bits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $row = (int) floor($i / 3);
            $col = $size - 11 + ($i % 3);
            $matrix[$row][$col] = $bit;
            $matrix[$col][$row] = $bit;
        }
    }

    /**
     * Compute Reed-Solomon error correction codewords over GF(256) poly 0x11D.
     *
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function rsComputeEcc(array $data, int $degree): array
    {
        $generator = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);
            foreach ($generator as $j => $coef) {
                $next[$j] ^= $coef;
                $next[$j + 1] ^= $this->gfMul($coef, $root);
            }
            $generator = $next;
            $root = $this->gfMul($root, 2);
        }

        $ecc = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $ecc[0];
            array_shift($ecc);
            $ecc[] = 0;
            for ($i = 0; $i < $degree; $i++) {
                $ecc[$i] ^= $this->gfMul($generator[$i + 1], $factor);
            }
        }

        return $ecc;
    }

    private function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $res;
    }
}
