<?php

namespace App\Services\Pbd;

use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RaporPendidikanExcelParser
{
    /**
     * Mem-parsing file Excel unduhan Rapor Pendidikan & PBD menjadi struktur siap simpan.
     *
     * @return array{
     *   meta: array{tahun_rapor: int, nama_satuan: ?string, tanggal_update_rapor: ?string},
     *   indicators: array<int, array<string, mixed>>,
     *   recommendations: array<int, array<string, mixed>>,
     *   existing_rkjp: array<int, array<string, mixed>>,
     *   existing_arkas: array<int, array<string, mixed>>
     * }
     */
    public function parse(string $filePath): array
    {
        if (! is_file($filePath)) {
            throw new InvalidArgumentException('File Excel Rapor Pendidikan tidak ditemukan.');
        }

        $spreadsheet = IOFactory::load($filePath);

        $raporSheet = $this->findSheet($spreadsheet, ['LAPORAN RAPOR'], ['PANDUAN']);
        if (! $raporSheet) {
            throw new InvalidArgumentException('Sheet "2. LAPORAN RAPOR" tidak ditemukan pada file Excel yang diunggah.');
        }

        $meta = $this->extractMeta($raporSheet);
        $indicators = $this->parseIndicators($raporSheet, $meta);

        $recommendations = [];
        $prioritasSheet = $this->findSheet($spreadsheet, ['PRIORITAS']);
        if ($prioritasSheet) {
            $recommendations = array_merge(
                $recommendations,
                $this->parseRecommendations($prioritasSheet, PbdRaporRecommendation::SHEET_PRIORITAS)
            );
        }

        $keseluruhanSheet = $this->findSheet($spreadsheet, ['KESELURUHAN']);
        if ($keseluruhanSheet) {
            $recommendations = array_merge(
                $recommendations,
                $this->parseRecommendations($keseluruhanSheet, PbdRaporRecommendation::SHEET_KESELURUHAN)
            );
        }

        $rkjpSheet = $this->findSheet($spreadsheet, ['LEMBAR KERJA RKJP'])
            ?? $this->findSheet($spreadsheet, ['RKJP'], ['PANDUAN', 'REKOM']);
        $existingRkjp = $rkjpSheet ? $this->parseExistingRkjp($rkjpSheet) : [];

        $arkasSheet = $this->findSheet($spreadsheet, ['LEMBAR KERJA ARKAS'])
            ?? $this->findSheet($spreadsheet, ['ARKAS'], ['PANDUAN', 'REKOM']);
        $existingArkas = $arkasSheet ? $this->parseExistingArkas($arkasSheet) : [];

        return [
            'meta' => $meta,
            'indicators' => $indicators,
            'recommendations' => $recommendations,
            'existing_rkjp' => $existingRkjp,
            'existing_arkas' => $existingArkas,
        ];
    }

    private function findSheet(Spreadsheet $spreadsheet, array $mustContain, array $mustExclude = []): ?Worksheet
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $title = strtoupper(trim($sheet->getTitle()));
            $matched = true;

            foreach ($mustContain as $needle) {
                if (! str_contains($title, strtoupper($needle))) {
                    $matched = false;
                    break;
                }
            }

            if (! $matched) {
                continue;
            }

            foreach ($mustExclude as $bad) {
                if (str_contains($title, strtoupper($bad))) {
                    $matched = false;
                    break;
                }
            }

            if ($matched) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * @return array{tahun_rapor: int, nama_satuan: ?string, tanggal_update_rapor: ?string}
     */
    private function extractMeta(Worksheet $sheet): array
    {
        $title = $this->cellText($sheet, 'A1');
        $tahunRapor = null;
        $namaSatuan = null;
        $tanggalUpdate = null;

        if ($title !== '' && preg_match('/TAHUN\s+(\d{4})/i', $title, $m)) {
            $tahunRapor = (int) $m[1];
        }

        if ($title !== '' && preg_match('/RAPOR\s+PENDIDIKAN\s+(.+?)\s+TAHUN\s+\d{4}/i', $title, $m)) {
            $namaSatuan = trim($m[1]);
        }

        for ($r = 1; $r <= 10; $r++) {
            for ($c = 1; $c <= 12; $c++) {
                $val = $this->cellText($sheet, $this->colLetter($c).$r);
                if ($val !== '' && stripos($val, 'diperbarui') !== false) {
                    $tanggalUpdate = $val;
                }
                if ($tahunRapor === null && preg_match('/Skor\s+Rapor\s+(\d{4})/i', $val, $tm)) {
                    $tahunRapor = (int) $tm[1];
                }
            }
        }

        return [
            'tahun_rapor' => $tahunRapor ?: (int) date('Y'),
            'nama_satuan' => $namaSatuan ?: null,
            'tanggal_update_rapor' => $tanggalUpdate,
        ];
    }

    /**
     * @param  array{tahun_rapor: int, nama_satuan: ?string, tanggal_update_rapor: ?string}  $meta
     * @return array<int, array<string, mixed>>
     */
    private function parseIndicators(Worksheet $sheet, array &$meta): array
    {
        $headerRow = $this->findHeaderRow($sheet, 1, 15, [
            'A' => 'No',
            'B' => 'Indikator',
            'C' => 'Capaian',
        ]);

        if (! $headerRow) {
            return [];
        }

        // Fallback tahun dari kolom D header ("Skor Rapor YYYY")
        $headerD = $this->cellText($sheet, 'D'.$headerRow);
        if ($headerD !== '' && preg_match('/(\d{4})/', $headerD, $dm)) {
            $meta['tahun_rapor'] = (int) $dm[1];
        }

        $highestRow = $sheet->getHighestDataRow();
        $rows = [];
        $lastParentKode = null;
        $urutan = 0;

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $kode = $this->cellText($sheet, 'A'.$r);
            $indikatorRaw = $this->cellText($sheet, 'B'.$r);

            if ($kode === '' && $indikatorRaw === '') {
                continue;
            }

            [$namaIndikator, $deskripsiIndikator] = $this->splitTitleAndDescription($indikatorRaw);
            if ($namaIndikator === '') {
                continue;
            }

            $capaianLabel = $this->cellText($sheet, 'C'.$r);
            $fillArgb = $this->getCellFillArgb($sheet, 'C'.$r);
            $capaianLevel = $this->detectCapaianLevel($capaianLabel, $fillArgb);

            $skorSekarang = $this->cellText($sheet, 'D'.$r);
            $definisiCapaian = $this->cellText($sheet, 'E'.$r);
            $perubahanLabel = $this->cellText($sheet, 'F'.$r);
            $skorLalu = $this->cellText($sheet, 'G'.$r);
            $peringkatKab = $this->cellText($sheet, 'H'.$r);
            $peringkatNas = $this->cellText($sheet, 'I'.$r);
            $sumberData = $this->cellText($sheet, 'J'.$r);

            $isParent = false;
            $parentKode = null;
            $dimensi = null;

            if ($kode !== '') {
                $dimensi = strtoupper(substr($kode, 0, 1));
                $isParent = (bool) preg_match('/^[A-Z]\.\d+$/i', $kode);
                if ($isParent) {
                    $lastParentKode = $kode;
                } elseif (preg_match('/^([A-Z]\.\d+)\./i', $kode, $pm)) {
                    $parentKode = $pm[1];
                }
            } else {
                $parentKode = $lastParentKode;
                $dimensi = $lastParentKode ? strtoupper(substr($lastParentKode, 0, 1)) : null;
            }

            $urutan++;
            $rows[] = [
                'kode_indikator' => $kode !== '' ? $kode : null,
                'parent_kode' => $parentKode,
                'dimensi' => $dimensi,
                'is_parent' => $isParent,
                'nama_indikator' => $namaIndikator,
                'deskripsi_indikator' => $deskripsiIndikator,
                'capaian_label' => $capaianLabel !== '' ? $capaianLabel : null,
                'capaian_level' => $capaianLevel,
                'skor_sekarang' => $skorSekarang !== '' ? $skorSekarang : null,
                'skor_sekarang_numeric' => $this->parseNumericScore($skorSekarang),
                'definisi_capaian' => $definisiCapaian !== '' ? $definisiCapaian : null,
                'perubahan_skor_label' => $perubahanLabel !== '' ? $perubahanLabel : null,
                'perubahan_arah' => $this->detectPerubahanArah($perubahanLabel),
                'skor_tahun_lalu' => $skorLalu !== '' ? $skorLalu : null,
                'peringkat_kab_kota' => $peringkatKab !== '' ? $peringkatKab : null,
                'peringkat_nasional' => $peringkatNas !== '' ? $peringkatNas : null,
                'sumber_data' => $sumberData !== '' ? $sumberData : null,
                'urutan' => $urutan,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseRecommendations(Worksheet $sheet, string $sumberSheet): array
    {
        $headerRow = $this->findHeaderRow($sheet, 1, 15, [
            'A' => 'No',
            'B' => 'Identifikasi',
        ]);

        if (! $headerRow) {
            return [];
        }

        $highestRow = $sheet->getHighestDataRow();
        $rows = [];

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $noText = $this->cellText($sheet, 'A'.$r);
            $identifikasiNama = $this->cellText($sheet, 'B'.$r);

            // Lewati sub-header (baris "Level 1 / Level 2") dan baris kosong
            if ($noText === '' || ! is_numeric($noText) || $identifikasiNama === '') {
                continue;
            }

            $capaianLabel = $this->cellText($sheet, 'C'.$r);
            $fillArgb = $this->getCellFillArgb($sheet, 'C'.$r);
            $capaianLevel = $this->detectCapaianLevel($capaianLabel, $fillArgb);

            $identifikasiKode = null;
            if (preg_match('/^([A-Z]\.\d+(?:\.\d+)?)\b/i', $identifikasiNama, $km)) {
                $identifikasiKode = strtoupper($km[1]);
            }

            $kegiatanArkasRaw = $this->cellText($sheet, 'J'.$r);
            $kegiatanArkasList = $this->extractArkasActivitiesList($kegiatanArkasRaw);

            $rows[] = [
                'sumber_sheet' => $sumberSheet,
                'no_urut' => (int) $noText,
                'identifikasi_kode' => $identifikasiKode,
                'identifikasi_nama' => $identifikasiNama,
                'capaian_label' => $capaianLabel !== '' ? $capaianLabel : null,
                'capaian_level' => $capaianLevel,
                'skor' => $this->nullableText($this->cellText($sheet, 'D'.$r)),
                'akar_masalah_l1' => $this->nullableText($this->cellText($sheet, 'E'.$r)),
                'akar_masalah_l2' => $this->nullableText($this->cellText($sheet, 'F'.$r)),
                'kegiatan_benahi' => $this->cellText($sheet, 'G'.$r),
                'inspirasi_kegiatan_benahi' => $this->nullableText($this->cellText($sheet, 'H'.$r)),
                'tautan_referensi' => $this->nullableText($this->cellText($sheet, 'I'.$r)),
                'kegiatan_arkas_raw' => $this->nullableText($kegiatanArkasRaw),
                'kegiatan_arkas_list' => $kegiatanArkasList,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseExistingRkjp(Worksheet $sheet): array
    {
        $headerRow = $this->findHeaderRow($sheet, 1, 20, [
            'A' => 'No',
            'B' => 'Identifikasi',
            'C' => 'Akar Masalah',
        ]);

        if (! $headerRow) {
            return [];
        }

        $highestRow = $sheet->getHighestDataRow();
        $items = [];
        $urutan = 0;

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $identifikasi = $this->cellText($sheet, 'B'.$r);
            $akarMasalah = $this->cellText($sheet, 'C'.$r);
            $kegiatanBenahi = $this->cellText($sheet, 'D'.$r);
            $penjelasan = $this->cellText($sheet, 'E'.$r);
            $biayaRaw = $this->cellText($sheet, 'F'.$r);

            $combined = $identifikasi.' '.$akarMasalah.' '.$kegiatanBenahi.' '.$penjelasan;
            if (stripos($combined, '[CONTOH]') !== false) {
                continue;
            }
            if (stripos($this->cellText($sheet, 'A'.$r), 'Silakan tambahkan') !== false) {
                break;
            }
            if ($identifikasi === '' && $kegiatanBenahi === '' && $penjelasan === '') {
                continue;
            }

            $kodeIndikator = null;
            if (preg_match('/^([A-Z]\.\d+(?:\.\d+)?)\b/i', $identifikasi, $km)) {
                $kodeIndikator = strtoupper($km[1]);
            }

            $urutan++;
            $items[] = [
                'kode_indikator' => $kodeIndikator,
                'identifikasi' => $identifikasi !== '' ? $identifikasi : '-',
                'akar_masalah' => $akarMasalah !== '' ? $akarMasalah : '-',
                'kegiatan_benahi' => $kegiatanBenahi !== '' ? $kegiatanBenahi : '-',
                'penjelasan_implementasi' => $penjelasan !== '' ? $penjelasan : '-',
                'butuh_biaya' => strcasecmp($biayaRaw, 'ya') === 0 || strcasecmp($biayaRaw, 'iya') === 0,
                'sumber_input' => 'import_excel',
                'urutan' => $urutan,
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseExistingArkas(Worksheet $sheet): array
    {
        $headerRow = $this->findHeaderRow($sheet, 1, 20, [
            'A' => 'No',
            'B' => 'Kegiatan Benahi',
            'D' => 'Kegiatan ARKAS',
        ]);

        if (! $headerRow) {
            return [];
        }

        $highestRow = $sheet->getHighestDataRow();
        $items = [];
        $urutan = 0;

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $kegiatanBenahi = $this->cellText($sheet, 'B'.$r);
            $penjelasan = $this->cellText($sheet, 'C'.$r);
            $kegiatanArkas = $this->cellText($sheet, 'D'.$r);
            $uraianArkas = $this->cellText($sheet, 'E'.$r);
            $bulan = $this->cellText($sheet, 'F'.$r);
            $jumlahRaw = $this->cellText($sheet, 'G'.$r);
            $satuan = $this->cellText($sheet, 'H'.$r);
            $hargaRaw = $this->cellText($sheet, 'I'.$r);

            $combined = $kegiatanBenahi.' '.$kegiatanArkas.' '.$uraianArkas;
            if (stripos($combined, '[CONTOH]') !== false) {
                continue;
            }
            if (stripos($this->cellText($sheet, 'A'.$r), 'Silakan tambahkan') !== false) {
                break;
            }
            if ($kegiatanBenahi === '' && $kegiatanArkas === '' && $uraianArkas === '') {
                continue;
            }

            $jumlah = $this->parseNumericScore($jumlahRaw) ?? 1.0;
            $hargaSatuan = $this->parseNumericScore($hargaRaw) ?? 0.0;

            $urutan++;
            $items[] = [
                'kegiatan_benahi' => $kegiatanBenahi !== '' ? $kegiatanBenahi : '-',
                'penjelasan_implementasi' => $penjelasan !== '' ? $penjelasan : '-',
                'kegiatan_arkas' => $kegiatanArkas !== '' ? $kegiatanArkas : '-',
                'uraian_kegiatan_arkas' => $uraianArkas !== '' ? $uraianArkas : '-',
                'bulan_dianggarkan' => $bulan !== '' ? $bulan : 'Januari',
                'jumlah' => max(0.01, $jumlah),
                'satuan' => $satuan !== '' ? $satuan : 'unit',
                'harga_satuan' => max(0.0, $hargaSatuan),
                'sumber_input' => 'import_excel',
                'urutan' => $urutan,
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, string>  $expectedCols
     */
    private function findHeaderRow(Worksheet $sheet, int $minRow, int $maxRow, array $expectedCols): ?int
    {
        for ($r = $minRow; $r <= $maxRow; $r++) {
            $ok = true;
            foreach ($expectedCols as $col => $needle) {
                $val = $this->cellText($sheet, $col.$r);
                if ($val === '' || stripos($val, $needle) === false) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return $r;
            }
        }

        return null;
    }

    private function cellText(Worksheet $sheet, string $coordinate): string
    {
        $cell = $sheet->getCell($coordinate);
        $value = $cell->getValue();

        if (is_string($value) && str_starts_with($value, '=')) {
            $calculated = $cell->getCalculatedValue();
            $value = $calculated;
        }

        if ($value === null) {
            return '';
        }

        return trim((string) $value);
    }

    private function nullableText(string $val): ?string
    {
        return $val === '' ? null : $val;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function splitTitleAndDescription(string $raw): array
    {
        $lines = preg_split("/\r\n|\r|\n/", trim($raw), 2);
        $title = trim((string) ($lines[0] ?? ''));
        $desc = isset($lines[1]) ? trim((string) $lines[1]) : null;

        return [$title, ($desc !== null && $desc !== '') ? $desc : null];
    }

    private function getCellFillArgb(Worksheet $sheet, string $coordinate): ?string
    {
        $fill = $sheet->getStyle($coordinate)->getFill();
        if ($fill->getFillType() === Fill::FILL_NONE) {
            return null;
        }

        $argb = strtoupper((string) $fill->getStartColor()->getARGB());

        return $argb !== '' ? $argb : null;
    }

    public function detectCapaianLevel(string $label, ?string $fillArgb = null): string
    {
        $normalized = strtolower(trim($label));

        if (str_contains($normalized, 'tidak tersedia') || str_contains($normalized, 'belum tersedia')) {
            return PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA;
        }

        if (str_contains($normalized, 'belum memadai')) {
            return PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI;
        }

        if (preg_match('/^kurang\b/i', $normalized)) {
            return PbdRaporIndicator::CAPAIAN_KURANG;
        }
        if (preg_match('/^sedang\b/i', $normalized)) {
            return PbdRaporIndicator::CAPAIAN_SEDANG;
        }
        if (preg_match('/^baik\b/i', $normalized)) {
            return PbdRaporIndicator::CAPAIAN_BAIK;
        }

        // Cross-check warna fill resmi Rapor Pendidikan jika label tidak diawali kata standar
        if ($fillArgb && strlen($fillArgb) >= 6) {
            $rgb = substr($fillArgb, -6);

            if ($rgb === 'EED0D3') {
                return PbdRaporIndicator::CAPAIAN_KURANG;
            }
            if ($rgb === 'EED1A0') {
                return PbdRaporIndicator::CAPAIAN_SEDANG;
            }
            if ($rgb === 'CEE0D6') {
                return PbdRaporIndicator::CAPAIAN_BAIK;
            }

            if ($rgb !== 'FFFFFF' && $rgb !== '000000' && $rgb !== 'D9D9D9' && $rgb !== 'F2F2F2') {
                $r = hexdec(substr($rgb, 0, 2));
                $g = hexdec(substr($rgb, 2, 2));
                $b = hexdec(substr($rgb, 4, 2));
                $spread = max($r, $g, $b) - min($r, $g, $b);

                if ($spread >= 14) {
                    if ($r > $g + 12 && $r > $b + 12) {
                        return PbdRaporIndicator::CAPAIAN_KURANG;
                    }
                    if ($r >= $g && $g > $b + 12) {
                        return PbdRaporIndicator::CAPAIAN_SEDANG;
                    }
                    if ($g > $r && $g >= $b) {
                        return PbdRaporIndicator::CAPAIAN_BAIK;
                    }
                }
            }
        }

        return PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA;
    }

    private function parseNumericScore(string $raw): ?float
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        $clean = str_replace(['%', ' '], '', $clean);

        // Tangani format angka Indonesia ("49,53" atau "1.000.000,50")
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        }

        if (! is_numeric($clean)) {
            return null;
        }

        return round((float) $clean, 2);
    }

    private function detectPerubahanArah(string $label): string
    {
        $low = strtolower(trim($label));
        if (str_starts_with($low, 'naik')) {
            return 'naik';
        }
        if (str_starts_with($low, 'turun')) {
            return 'turun';
        }
        if (str_contains($low, 'tidak berubah')) {
            return 'tetap';
        }

        return 'tidak_tersedia';
    }

    /**
     * Memecah kolom "Kegiatan ARKAS" menjadi daftar item bersih.
     *
     * @return array<int, string>
     */
    public function extractArkasActivitiesList(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        $lines = preg_split("/\r\n|\r|\n/", $raw) ?: [];
        $list = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^kegiatan\s+bosp?\s+reguler\b/i', $trimmed)) {
                continue;
            }
            $trimmed = ltrim($trimmed, "-•* \t");
            $trimmed = trim($trimmed);
            if ($trimmed === '' || strlen($trimmed) < 4) {
                continue;
            }
            $list[] = $trimmed;
        }

        return array_values(array_unique($list));
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }
}
