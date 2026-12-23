<?php

namespace App\Services\Pbd;

use App\Models\PbdPlan;
use App\Models\PbdReport;
use App\Models\SekolahProfile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;
use PhpOffice\PhpWord\Style\Frame;
use PhpOffice\PhpWord\Style\TOC;

class PbdReportDocxBuilder
{
    private const FONT = 'Arial Narrow';

    private const A4_PORTRAIT_W = 11906;

    private const A4_PORTRAIT_H = 16838;

    private const HEADER_FILL = 'DCE6F1';

    private const HEADER_TEXT = '0F294A';

    private const ZEBRA_FILL = 'F8FAFC';

    private const BORDER_COLOR = '64748B';

    private const NAVY = '0F294A';

    private int $tableRowCounter = 0;

    private string $runningHeaderTitle = '';

    private string $runningHeaderSchool = '';

    private string $runningFooterLeft = '';

    /** @var array<int, string> */
    private array $tempFiles = [];

    public function __construct(
        protected PbdChartImageGenerator $chartGenerator,
    ) {}

    /**
     * Build standalone DOCX file for 'pbd', 'rkjm', or 'rkts' and return temp file path.
     *
     * @param  array<string, mixed>  $paired
     * @param  array<string, mixed>|null  $lampiranOverride
     */
    public function build(PbdPlan $plan, PbdReport $report, array $paired, string $docType, ?array $lampiranOverride = null): string
    {
        $this->tempFiles = [];

        Settings::setOutputEscapingEnabled(true);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName(self::FONT);
        $phpWord->setDefaultFontSize(10.5);
        $phpWord->getCompatibility()->setOoxmlVersion(15);
        $phpWord->getSettings()->setUpdateFields(true);
        $phpWord->addTitleStyle(
            1,
            ['name' => self::FONT, 'size' => 13, 'bold' => true, 'color' => self::NAVY],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 160, 'borderBottomSize' => 12, 'borderBottomColor' => self::NAVY]
        );
        $phpWord->addTitleStyle(
            2,
            ['name' => self::FONT, 'size' => 11, 'bold' => true, 'color' => self::NAVY],
            ['spaceBefore' => 120, 'spaceAfter' => 60]
        );

        $sections = is_array($report->sections_json) ? $report->sections_json : [];
        $lampiranConfig = $report->resolvedLampiranConfig($lampiranOverride);
        $school = $paired['school'];
        $rapor = $paired['rapor'];
        $rkas = $paired['rkas_summary'];
        $intro = $sections['intro_analysis'] ?? [];
        $rkjm = $sections['rkjm'] ?? [];
        $rkt = $sections['rkt_programs'] ?? [];
        $monev = $sections['monev_closing'] ?? [];

        $this->runningHeaderTitle = match ($docType) {
            PbdReport::DOC_RKJM => "Laporan RKJM {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}",
            PbdReport::DOC_RKTS => "Laporan RKTS/RKT {$plan->tahun_perencanaan}",
            default => "Laporan PBD {$plan->tahun_perencanaan}",
        };
        $this->runningHeaderSchool = (string) ($school['nama_sekolah'] ?? '');
        $this->runningFooterLeft = 'Dokumen Resmi Perencanaan Satuan Pendidikan • NPSN '.($school['npsn'] ?? '-');

        // Cover section: Pixel-Perfect full-bleed PNG or double-bordered Classic Arial Narrow
        $coverMode = ($report->cover_mode ?? PbdReport::COVER_MODE_INTERACTIVE) === PbdReport::COVER_MODE_CLASSIC
            ? PbdReport::COVER_MODE_CLASSIC
            : PbdReport::COVER_MODE_INTERACTIVE;
        $coverImgPath = null;
        if ($coverMode === PbdReport::COVER_MODE_INTERACTIVE) {
            $coverImages = is_array($report->cover_images_json) ? $report->cover_images_json : [];
            $relPath = is_string($coverImages[$docType] ?? null) ? trim($coverImages[$docType]) : '';
            if ($relPath !== '' && Storage::disk('local')->exists($relPath)) {
                $coverImgPath = Storage::disk('local')->path($relPath);
            }
        }

        if ($coverImgPath && is_file($coverImgPath)) {
            $cover = $phpWord->addSection([
                'orientation' => 'portrait',
                'pageSizeW' => self::A4_PORTRAIT_W,
                'pageSizeH' => self::A4_PORTRAIT_H,
                'marginTop' => 0,
                'marginBottom' => 0,
                'marginLeft' => 0,
                'marginRight' => 0,
                'headerHeight' => 0,
                'footerHeight' => 0,
            ]);
            $cover->addImage($coverImgPath, [
                'width' => 595,
                'height' => 842,
                'wrappingStyle' => Frame::WRAP_BEHIND,
                'positioning' => Frame::POS_ABSOLUTE,
                'posHorizontal' => Frame::POS_LEFT,
                'posHorizontalRel' => Frame::POS_RELTO_PAGE,
                'posVertical' => Frame::POS_TOP,
                'posVerticalRel' => Frame::POS_RELTO_PAGE,
                'marginLeft' => 0,
                'marginTop' => 0,
            ]);
        } else {
            $cover = $phpWord->addSection([
                'orientation' => 'portrait',
                'pageSizeW' => self::A4_PORTRAIT_W,
                'pageSizeH' => self::A4_PORTRAIT_H,
                'marginTop' => 850,
                'marginBottom' => 850,
                'marginLeft' => 850,
                'marginRight' => 850,
                'borderSize' => 18,
                'borderColor' => self::NAVY,
            ]);
            $this->renderCover($cover, $plan, $report, $school, $docType);
        }

        // Front matter (Pengesahan, Kata Pengantar, Daftar Isi) — Roman page numbers
        $front = $this->newPortraitSection($phpWord, true, 'roman', 1);
        $this->renderPengesahan($front, $plan, $report, $paired, $docType);
        $front->addPageBreak();
        $this->renderKataPengantar($front, $plan, $school, $paired, $intro, $docType);
        $front->addPageBreak();
        $this->renderDaftarIsi($front, $plan, $report, $docType, $lampiranConfig);

        // Main Body — Arabic page numbers restarting at 1
        $body = $this->newPortraitSection($phpWord, true, 'arabic', 1);

        if ($docType === PbdReport::DOC_PBD) {
            $this->renderBabPendahuluan($body, $plan, $school, $intro, $docType);
            $body->addPageBreak();
            $this->renderBabAnalisisRapor($body, $plan, $rapor, $intro, true, 'ANALISIS RAPOR PENDIDIKAN DAN IRB');
            $body->addPageBreak();
            $this->renderBabRkjm($body, $report, $rkjm, 'BAB III');
            $body->addPageBreak();
            $this->renderBabRkt($phpWord, $body, $plan, $paired, $rkt, 'BAB IV');

            $body2 = $this->newPortraitSection($phpWord, true);
            $this->renderBabMonev($body2, $plan, $paired, $monev, $rkt, 'BAB V', true);
            $body2->addPageBreak();
            $this->renderBabPenutup($body2, $monev, 'BAB VI');

            $this->renderLampiran($phpWord, $plan, $paired, $school, $lampiranConfig);
        } elseif ($docType === PbdReport::DOC_RKJM) {
            $this->renderBabPendahuluan($body, $plan, $school, $intro, $docType);
            $body->addPageBreak();
            $this->renderBabAnalisisRapor($body, $plan, $rapor, $intro, false, 'ANALISIS KONDISI SEKOLAH DAN SWOT');
            $body->addTextBreak(1);
            $this->renderSwotBlock($body, $rkjm);
            $body->addPageBreak();
            $this->renderVisiMisiTujuanSasaran($body, $report, $rkjm, 'BAB III');
            $body->addPageBreak();
            $this->renderPetaJalanAnggaran($body, $report, $rkjm, 'BAB IV');
            $body->addPageBreak();
            $this->renderBabMonev($body, $plan, $paired, $monev, $rkt, 'BAB V', false);
            $body->addPageBreak();
            $this->renderBabPenutup($body, $monev, 'BAB VI');
        } else {
            // DOC_RKTS
            $this->renderBabPendahuluan($body, $plan, $school, $intro, $docType);
            $body->addPageBreak();
            $this->renderBabPrioritasRingkas($body, $plan, $rapor, $intro, 'BAB II');
            $body->addPageBreak();
            $this->renderMatriksDanLembarProgram($body, $plan, $paired, $rkt, 'BAB III');
            $this->renderRkasDanKalenderLandscape($phpWord, $plan, $rkas, 'BAB IV');

            $body2 = $this->newPortraitSection($phpWord, true);
            $this->renderBabMonev($body2, $plan, $paired, $monev, $rkt, 'BAB V', true);
            $body2->addPageBreak();
            $this->renderBabPenutup($body2, $monev, 'BAB VI');
        }

        $tmpDir = storage_path('app/temp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        $label = strtoupper($docType);
        $outputPath = $tmpDir.DIRECTORY_SEPARATOR."PBD_{$label}_{$plan->tahun_perencanaan}_".uniqid('', true).'.docx';
        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($outputPath);

        foreach ($this->tempFiles as $tmpFile) {
            if (is_file($tmpFile)) {
                @unlink($tmpFile);
            }
        }

        return $outputPath;
    }

    private function newPortraitSection(PhpWord $phpWord, bool $withFooter = true, string $pageFormat = 'arabic', ?int $startPage = null): Section
    {
        $props = [
            'orientation' => 'portrait',
            'pageSizeW' => self::A4_PORTRAIT_W,
            'pageSizeH' => self::A4_PORTRAIT_H,
            'marginTop' => 1247,
            'marginBottom' => 1190,
            'marginLeft' => 1417,
            'marginRight' => 1134,
            'headerHeight' => 500,
            'footerHeight' => 500,
        ];
        if ($startPage !== null) {
            $props['pageNumberingStart'] = $startPage;
        }
        $section = $phpWord->addSection($props);

        if ($withFooter) {
            $header = $section->addHeader();
            $hTable = $header->addTable(['width' => 9350, 'unit' => 'dxa', 'borderBottomSize' => 4, 'borderBottomColor' => 'CBD5E1']);
            $hTable->addRow();
            $hTable->addCell(5000)->addText($this->safe($this->runningHeaderTitle), ['name' => self::FONT, 'size' => 8, 'bold' => true, 'color' => self::NAVY], ['spaceAfter' => 20]);
            $hTable->addCell(4350)->addText($this->safe($this->runningHeaderSchool), ['name' => self::FONT, 'size' => 8, 'color' => '475569'], ['alignment' => Jc::END, 'spaceAfter' => 20]);

            $footer = $section->addFooter();
            $fTable = $footer->addTable(['width' => 9350, 'unit' => 'dxa', 'borderTopSize' => 4, 'borderTopColor' => 'CBD5E1']);
            $fTable->addRow();
            $fTable->addCell(6850)->addText($this->safe($this->runningFooterLeft), ['name' => self::FONT, 'size' => 8, 'color' => '475569'], ['spaceBefore' => 20, 'spaceAfter' => 0]);
            $pageExpr = $pageFormat === 'roman' ? 'Halaman {PAGE \* roman}' : 'Halaman {PAGE}';
            $fTable->addCell(2500)->addPreserveText($pageExpr, ['name' => self::FONT, 'size' => 8, 'bold' => true, 'color' => self::NAVY], ['alignment' => Jc::END, 'spaceBefore' => 20, 'spaceAfter' => 0]);
        }

        return $section;
    }

    private function newLandscapeSection(PhpWord $phpWord): Section
    {
        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'pageSizeW' => self::A4_PORTRAIT_H,
            'pageSizeH' => self::A4_PORTRAIT_W,
            'marginTop' => 950,
            'marginBottom' => 900,
            'marginLeft' => 1134,
            'marginRight' => 900,
            'headerHeight' => 450,
            'footerHeight' => 450,
        ]);
        $header = $section->addHeader();
        $hTable = $header->addTable(['width' => 14800, 'unit' => 'dxa', 'borderBottomSize' => 4, 'borderBottomColor' => 'CBD5E1']);
        $hTable->addRow();
        $hTable->addCell(8000)->addText($this->safe($this->runningHeaderTitle), ['name' => self::FONT, 'size' => 8, 'bold' => true, 'color' => self::NAVY], ['spaceAfter' => 20]);
        $hTable->addCell(6800)->addText($this->safe($this->runningHeaderSchool), ['name' => self::FONT, 'size' => 8, 'color' => '475569'], ['alignment' => Jc::END, 'spaceAfter' => 20]);

        $footer = $section->addFooter();
        $fTable = $footer->addTable(['width' => 14800, 'unit' => 'dxa', 'borderTopSize' => 4, 'borderTopColor' => 'CBD5E1']);
        $fTable->addRow();
        $fTable->addCell(11000)->addText($this->safe($this->runningFooterLeft), ['name' => self::FONT, 'size' => 8, 'color' => '475569'], ['spaceBefore' => 20, 'spaceAfter' => 0]);
        $fTable->addCell(3800)->addPreserveText('Halaman {PAGE}', ['name' => self::FONT, 'size' => 8, 'bold' => true, 'color' => self::NAVY], ['alignment' => Jc::END, 'spaceBefore' => 20, 'spaceAfter' => 0]);

        return $section;
    }

    private function renderCover(Section $section, PbdPlan $plan, PbdReport $report, array $school, string $docType): void
    {
        $titles = match ($docType) {
            PbdReport::DOC_RKJM => [
                'LAPORAN',
                'RENCANA KERJA JANGKA MENENGAH (RKJM)',
                "Periode Tahun {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}",
                "Berdasarkan Rapor Pendidikan Tahun {$plan->tahun_rapor}",
            ],
            PbdReport::DOC_RKTS => [
                'LAPORAN',
                'RENCANA KERJA TAHUNAN SEKOLAH (RKTS / RKT)',
                "DAN RANCANGAN RKAS TAHUN ANGGARAN {$plan->tahun_perencanaan}",
                "Berdasarkan Rapor Pendidikan Tahun {$plan->tahun_rapor}",
            ],
            default => [
                'LAPORAN',
                'PERENCANAAN BERBASIS DATA (PBD)',
                'Identifikasi – Refleksi – Benahi, RKJM, RKTS/RKT, dan Rancangan RKAS',
                "Berdasarkan Rapor Pendidikan Tahun {$plan->tahun_rapor}",
            ],
        };

        $section->addTextBreak(1);
        $sekolah = SekolahProfile::first();
        $logoDaerah = $sekolah?->logo_daerah ? Storage::disk('public')->path($sekolah->logo_daerah) : null;
        $logoSekolah = $sekolah?->logo_sekolah ? Storage::disk('public')->path($sekolah->logo_sekolah) : null;
        if (($logoDaerah && is_file($logoDaerah)) || ($logoSekolah && is_file($logoSekolah))) {
            $logoTbl = $this->createBorderlessTable($section, 9000);
            $logoTbl->addRow();
            $cL = $logoTbl->addCell(2000, ['valign' => 'center']);
            if ($logoDaerah && is_file($logoDaerah)) {
                $cL->addImage($logoDaerah, ['width' => 58, 'alignment' => Jc::CENTER]);
            }
            $cM = $logoTbl->addCell(5000, ['valign' => 'center']);
            $cM->addText($this->safe('PEMERINTAH '.strtoupper((string) $school['kabupaten_clean'])), ['bold' => true, 'size' => 10, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 20]);
            $cM->addText($this->safe(strtoupper($report->nama_dinas_kabupaten ?: 'DINAS PENDIDIKAN DAN KEBUDAYAAN')), ['bold' => true, 'size' => 10, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $cR = $logoTbl->addCell(2000, ['valign' => 'center']);
            if ($logoSekolah && is_file($logoSekolah)) {
                $cR->addImage($logoSekolah, ['width' => 58, 'alignment' => Jc::CENTER]);
            }
            $section->addTextBreak(2);
        } else {
            $section->addTextBreak(3);
        }

        $section->addText($this->safe($titles[0]), ['bold' => true, 'size' => 16, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 100]);
        $section->addText($this->safe($titles[1]), ['bold' => true, 'size' => 17, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 140]);
        $section->addText($this->safe($titles[2]), ['size' => 12, 'color' => '334155'], ['alignment' => Jc::CENTER, 'spaceAfter' => 90]);
        $section->addText($this->safe($titles[3]), ['size' => 11, 'color' => '334155'], ['alignment' => Jc::CENTER, 'spaceAfter' => 260]);

        $section->addTextBreak(2);
        $section->addText($this->safe("TAHUN ANGGARAN {$plan->tahun_perencanaan}"), ['bold' => true, 'size' => 13, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 80]);
        if (! empty($report->tahun_ajaran_label)) {
            $section->addText($this->safe("Tahun Ajaran {$report->tahun_ajaran_label}"), ['size' => 11, 'color' => '475569'], ['alignment' => Jc::CENTER, 'spaceAfter' => 240]);
        }

        $section->addTextBreak(4);
        $section->addText($this->safe(strtoupper((string) $school['nama_sekolah'])), ['bold' => true, 'size' => 15, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 70]);
        $section->addText($this->safe("NPSN {$school['npsn']}"), ['bold' => true, 'size' => 12, 'color' => '334155'], ['alignment' => Jc::CENTER, 'spaceAfter' => 260]);

        $section->addTextBreak(4);
        $dinas = $report->nama_dinas_kabupaten ?: 'DINAS PENDIDIKAN DAN KEBUDAYAAN';
        $section->addText($this->safe('PEMERINTAH '.strtoupper((string) $school['kabupaten_clean'])), ['bold' => true, 'size' => 11.5, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText($this->safe(strtoupper($dinas)), ['bold' => true, 'size' => 11.5, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText($this->safe('PROVINSI '.strtoupper((string) $school['provinsi_clean'])), ['bold' => true, 'size' => 11.5, 'color' => self::NAVY], ['alignment' => Jc::CENTER, 'spaceAfter' => 60]);
        $section->addText($this->safe((string) $plan->tahun_rapor), ['bold' => true, 'size' => 11.5, 'color' => self::NAVY], ['alignment' => Jc::CENTER]);
    }

    private function renderPengesahan(Section $section, PbdPlan $plan, PbdReport $report, array $paired, string $docType): void
    {
        $school = $paired['school'];
        $p = $paired['penganggaran'];

        $section->addTitle('LEMBAR PENGESAHAN', 1);

        $docLabel = match ($docType) {
            PbdReport::DOC_RKJM => "Rencana Kerja Jangka Menengah (RKJM) Tahun {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}",
            PbdReport::DOC_RKTS => "Rencana Kerja Tahunan Sekolah (RKTS/RKT) dan Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan}",
            default => "Laporan Perencanaan Berbasis Data (PBD) sebagai dasar penyusunan RKJM {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}, RKTS/RKT {$plan->tahun_perencanaan}, dan Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan}",
        };

        $section->addText(
            $this->safe("Dokumen {$docLabel} pada:"),
            ['size' => 11],
            ['alignment' => Jc::BOTH, 'spaceAfter' => 120]
        );

        $infoTable = $this->createBorderlessTable($section);
        $this->addKeyValueRow($infoTable, 'Nama Satuan Pendidikan', (string) $school['nama_sekolah']);
        $this->addKeyValueRow($infoTable, 'NPSN', (string) $school['npsn']);
        $this->addKeyValueRow($infoTable, 'Status', (string) $school['status']);
        $this->addKeyValueRow($infoTable, 'Alamat', (string) $school['alamat_lengkap']);
        $this->addKeyValueRow($infoTable, 'Tahun Anggaran', (string) $plan->tahun_perencanaan);

        $pengesahan = $paired['pengesahan'] ?? [];
        $tempat = $pengesahan['tempat'] ?? ($plan->tempat_pengesahan ?: $school['kecamatan_clean']);
        $tglPengesahan = $pengesahan['tanggal_formatted'] ?? '.................................. 20....';
        $section->addText(
            $this->safe("Ditetapkan di {$tempat} pada tanggal {$tglPengesahan}"),
            ['size' => 11],
            ['alignment' => Jc::CENTER, 'spaceBefore' => 200, 'spaceAfter' => 180]
        );

        $sigTable = $this->createBorderlessTable($section, 9600);
        $sigTable->addRow();
        $c1 = $sigTable->addCell(4800);
        $c1->addText('Menyetujui,', ['size' => 10], ['alignment' => Jc::CENTER]);
        $c1->addText($this->safe((string) ($p['komite_jabatan'] ?: 'Ketua Komite Sekolah')), ['size' => 10], ['alignment' => Jc::CENTER]);
        $c1->addTextBreak(3);
        $c1->addText($this->safe($p['komite'] ? (string) $p['komite'] : '(........................................)'), ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);

        $c2 = $sigTable->addCell(4800);
        $c2->addText('Kepala Sekolah,', ['size' => 10], ['alignment' => Jc::CENTER]);
        $c2->addTextBreak(4);
        $c2->addText($this->safe((string) ($p['kepala_sekolah'] ?: '(........................................)')), ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
        if (! empty($p['nip_kepala_sekolah'])) {
            $c2->addText($this->safe("{$p['jenis_nip_kepala_sekolah']} {$p['nip_kepala_sekolah']}"), ['size' => 10], ['alignment' => Jc::CENTER]);
        }

        $sigTable->addRow();
        $c3 = $sigTable->addCell(4800);
        $c3->addTextBreak(2);
        $c3->addText('Mengetahui,', ['size' => 10], ['alignment' => Jc::CENTER]);
        $c3->addText('Pengawas Sekolah', ['size' => 10], ['alignment' => Jc::CENTER]);
        $c3->addTextBreak(3);
        $c3->addText($this->safe($report->pengawas_nama ?: '(........................................)'), ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
        $c3->addText($this->safe('NIP '.($report->pengawas_nip ?: '..............................')), ['size' => 10], ['alignment' => Jc::CENTER]);

        $c4 = $sigTable->addCell(4800);
        $c4->addTextBreak(2);
        $c4->addText('Mengesahkan,', ['size' => 10], ['alignment' => Jc::CENTER]);
        $c4->addText($this->safe('Kepala '.($report->nama_dinas_kabupaten ?: 'Dinas Pendidikan dan Kebudayaan')), ['size' => 10], ['alignment' => Jc::CENTER]);
        $c4->addText($this->safe((string) $school['kabupaten_kota']), ['size' => 10], ['alignment' => Jc::CENTER]);
        $c4->addTextBreak(2);
        $c4->addText($this->safe($report->kadis_nama ?: '(........................................)'), ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
        $c4->addText($this->safe('NIP '.($report->kadis_nip ?: '..............................')), ['size' => 10], ['alignment' => Jc::CENTER]);
    }

    private function renderKataPengantar(Section $section, PbdPlan $plan, array $school, array $paired, array $intro, string $docType): void
    {
        unset($plan, $docType);
        $section->addTitle('KATA PENGANTAR', 1);

        foreach ($intro['kata_pengantar'] ?? [] as $para) {
            $section->addText($this->safe((string) $para), ['size' => 11], ['alignment' => Jc::BOTH, 'spaceAfter' => 120, 'indentation' => ['firstLine' => 450]]);
        }

        $p = $paired['penganggaran'];
        $pengesahan = $paired['pengesahan'] ?? [];
        $tempat = $pengesahan['tempat'] ?? ($school['kecamatan_clean'] ?? '');
        $tglPengesahan = $pengesahan['tanggal_formatted'] ?? '............................ 20....';
        $section->addTextBreak(2);
        $section->addText($this->safe("{$tempat}, {$tglPengesahan}"), ['size' => 11], ['alignment' => Jc::END]);
        $section->addText('Kepala Sekolah,', ['size' => 11], ['alignment' => Jc::END, 'spaceAfter' => 500]);
        $section->addText($this->safe((string) ($p['kepala_sekolah'] ?: '................................')), ['bold' => true, 'size' => 11], ['alignment' => Jc::END]);
        if (! empty($p['nip_kepala_sekolah'])) {
            $section->addText($this->safe("{$p['jenis_nip_kepala_sekolah']} {$p['nip_kepala_sekolah']}"), ['size' => 10], ['alignment' => Jc::END]);
        }
    }

    private function renderDaftarIsi(Section $section, PbdPlan $plan, PbdReport $report, string $docType, array $lampiranConfig): void
    {
        unset($plan, $report, $docType, $lampiranConfig);
        $section->addTitle('DAFTAR ISI', 1);
        $section->addTOC(
            ['name' => self::FONT, 'size' => 10.5, 'color' => '0F172A'],
            ['tabLeader' => TOC::TAB_LEADER_DOT, 'tabPos' => 9350, 'indent' => 360],
            1,
            2
        );
        $section->addText(
            'Catatan: Saat membuka dokumen di Microsoft Word, pilih "Yes" pada dialog pembaruan field (atau klik kanan Daftar Isi → Update Field) agar nomor halaman otomatis menyesuaikan tata letak halaman.',
            ['size' => 8, 'italic' => true, 'color' => '64748B'],
            ['spaceBefore' => 140, 'spaceAfter' => 0]
        );
    }

    private function renderBabPendahuluan(Section $section, PbdPlan $plan, array $school, array $intro, string $docType): void
    {
        $this->addChapterHeading($section, 'BAB I', 'PENDAHULUAN');

        $this->addSubHeading($section, 'A. Latar Belakang');
        foreach ($intro['latar_belakang'] ?? [] as $para) {
            $section->addText($this->safe((string) $para), ['size' => 11], ['alignment' => Jc::BOTH, 'spaceAfter' => 100, 'indentation' => ['firstLine' => 450]]);
        }

        $this->addSubHeading($section, 'B. Dasar Hukum');
        foreach ($intro['dasar_hukum'] ?? [] as $idx => $item) {
            $section->addText($this->safe(($idx + 1).'. '.$item), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 40, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }

        $this->addSubHeading($section, 'C. Tujuan');
        foreach ($intro['tujuan_pbd'] ?? [] as $idx => $item) {
            $section->addText($this->safe(($idx + 1).'. '.$item), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 40, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }

        $this->addSubHeading($section, 'D. Manfaat');
        foreach ($intro['manfaat_pbd'] ?? [] as $item) {
            $section->addText($this->safe('• '.$item), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 40, 'indentation' => ['left' => 360, 'hanging' => 180]]);
        }

        $this->addSubHeading($section, 'E. Metode dan Sumber Data');
        $srcTable = $this->createDataTable($section);
        $this->addTableHeader($srcTable, [['No', 600], ['Sumber', 3400], ['Isi yang digunakan', 5600]]);
        $this->addTableRow($srcTable, [['1', Jc::CENTER], "Unduhan Rapor Pendidikan {$plan->tahun_rapor}", 'Capaian indikator, rekomendasi prioritas dan keseluruhan, lembar kerja RKJP & ARKAS']);
        $this->addTableRow($srcTable, [['2', Jc::CENTER], $school['source'] === 'dapodik' ? 'Profil Satuan Pendidikan (Dapodik)'.($school['downloaded_at'] ? ', '.$school['downloaded_at'] : '') : 'Profil Sekolah & Referensi SIKAS', 'Identitas, PTK, murid, rombongan belajar, sarana, prasarana, sanitasi']);
        $this->addTableRow($srcTable, [['3', Jc::CENTER], 'Refleksi warga sekolah', 'Dilengkapi pada rapat PBD (format pada Lampiran)']);

        $this->addSubHeading($section, 'F. Profil Singkat Satuan Pendidikan');
        $idTable = $this->createDataTable($section);
        $this->addTableHeader($idTable, [['Komponen', 3200], ['Keterangan', 6400]]);
        $this->addTableRow($idTable, ['Nama sekolah', (string) $school['nama_sekolah']]);
        $this->addTableRow($idTable, ['NPSN / Jenjang / Status', "{$school['npsn']} / {$school['jenjang']} / {$school['status']}"]);
        $this->addTableRow($idTable, ['Alamat', (string) $school['alamat_lengkap']]);
        if (! empty($school['lintang']) || ! empty($school['bujur'])) {
            $this->addTableRow($idTable, ['Koordinat', "{$school['lintang']} (lintang); {$school['bujur']} (bujur)"]);
        }
        $this->addTableRow($idTable, ['Kepala sekolah', (string) ($school['kepala_sekolah_nama'] ?: '-')]);
        $this->addTableRow($idTable, ['Kurikulum', (string) ($school['kurikulum'] ?: 'Kurikulum Merdeka')]);
        $this->addTableRow($idTable, ['Listrik / Daya', trim(($school['periodik']['sumber_listrik'] ?? '-').' / '.($school['periodik']['daya_listrik'] ?? '-').' watt')]);
        $this->addTableRow($idTable, ['Sumber air', (string) ($school['sanitasi']['sumber_air'] ?? '-')]);
        $this->addTableRow($idTable, ['Kontak', trim(($school['kontak']['nomor_telepon'] ?? '-').'; '.($school['kontak']['email'] ?? '-'))]);

        // Table Murid per tingkat
        if (! empty($school['murid_per_tingkat'])) {
            $section->addText('Jumlah Murid per Tingkat', ['bold' => true, 'size' => 10.5], ['spaceBefore' => 120, 'spaceAfter' => 60]);
            $mTable = $this->createDataTable($section);
            $this->addTableHeader($mTable, [['Tingkat', 1800], ['L', 1000], ['P', 1000], ['Total', 1200], ['Wali Kelas', 4600]]);
            $totL = 0;
            $totP = 0;
            $totAll = 0;
            foreach ($school['murid_per_tingkat'] as $row) {
                $totL += (int) $row['l'];
                $totP += (int) $row['p'];
                $totAll += (int) $row['total'];
                $this->addTableRow($mTable, [(string) $row['label'], [(string) $row['l'], Jc::CENTER], [(string) $row['p'], Jc::CENTER], [(string) $row['total'], Jc::CENTER], (string) ($row['wali_kelas'] ?? '-')]);
            }
            $this->addTableRow($mTable, ['Total', [(string) $totL, Jc::CENTER], [(string) $totP, Jc::CENTER], [(string) $totAll, Jc::CENTER], '-'], true);
        }

        // Table PTK
        if (! empty($school['ptk'])) {
            $section->addText('Daftar Pendidik dan Tenaga Kependidikan (PTK)', ['bold' => true, 'size' => 10.5], ['spaceBefore' => 120, 'spaceAfter' => 60]);
            $ptkTable = $this->createDataTable($section);
            $this->addTableHeader($ptkTable, [['No', 500], ['Nama', 2600], ['Status', 1300], ['Jenis PTK', 1300], ['Pendidikan', 1700], ['Mengajar', 2200]]);
            foreach ($school['ptk'] as $i => $p) {
                $this->addTableRow($ptkTable, [
                    [(string) ($i + 1), Jc::CENTER],
                    (string) ($p['nama_lengkap'] ?: $p['nama']),
                    (string) ($p['status_kepegawaian'] ?: '-'),
                    (string) ($p['jenis_ptk'] ?: '-'),
                    trim(($p['jenjang'] ?? '').' '.($p['jurusan'] ?? '')),
                    (string) ($p['mengajar'] ?: '-'),
                ], false, 8.5);
            }
        }

        // Prasarana groups
        $groups = $school['prasarana_groups'] ?? [];
        if (array_filter($groups) !== []) {
            $section->addText('Ringkasan Prasarana Sekolah', ['bold' => true, 'size' => 10.5], ['spaceBefore' => 120, 'spaceAfter' => 60]);
            $prTable = $this->createDataTable($section);
            $this->addTableHeader($prTable, [['Kelompok', 2200], ['Ruang / Prasarana', 7400]]);
            foreach (['pembelajaran' => 'Pembelajaran', 'pengelolaan' => 'Pengelolaan', 'penunjang' => 'Penunjang', 'sanitasi' => 'Sanitasi', 'lainnya' => 'Lainnya'] as $gk => $gl) {
                if (! empty($groups[$gk])) {
                    $this->addTableRow($prTable, [$gl, implode(', ', $groups[$gk])]);
                }
            }
        }

        // Validation notes from Dapodik
        $notes = $intro['catatan_validasi_dapodik'] ?? $school['validation_notes'] ?? [];
        if ($notes !== []) {
            $section->addText('Catatan Validasi Data Dapodik:', ['bold' => true, 'size' => 10.5], ['spaceBefore' => 100, 'spaceAfter' => 40]);
            foreach ($notes as $note) {
                $section->addText($this->safe('• '.$note), ['size' => 9.5, 'italic' => true], ['alignment' => Jc::BOTH, 'spaceAfter' => 30, 'indentation' => ['left' => 300]]);
            }
        }
        unset($docType);
    }

    private function renderBabAnalisisRapor(Section $section, PbdPlan $plan, array $rapor, array $intro, bool $includeIrb, string $babTitle = 'ANALISIS RAPOR PENDIDIKAN DAN IRB'): void
    {
        $this->addChapterHeading($section, 'BAB II', $babTitle);
        $this->addSubHeading($section, 'A. Ringkasan Capaian Indikator Utama');

        $t = $this->createDataTable($section);
        $this->addTableHeader($t, [
            ['Kode', 900],
            ['Indikator', 3700],
            ['Capaian', 1400],
            ["Skor {$plan->tahun_rapor}", 1150],
            ['Skor Lalu', 1150],
            ['Perubahan', 1300],
        ]);
        foreach ($rapor['main_indicators'] ?? [] as $ind) {
            $this->addTableRow($t, [
                [(string) ($ind['kode_indikator'] ?? '-'), Jc::CENTER],
                (string) ($ind['nama_indikator'] ?? '-'),
                [(string) ($ind['capaian_label'] ?? '-'), Jc::CENTER],
                [(string) ($ind['skor_sekarang'] ?? '-'), Jc::CENTER],
                [(string) ($ind['skor_tahun_lalu'] ?? '-'), Jc::CENTER],
                [(string) ($ind['perubahan_skor_label'] ?? '-'), Jc::CENTER],
            ], false, 8.5);
        }

        // Chart PNG
        $chartItems = $rapor['chart_items'] ?? [];
        $pngPath = $this->chartGenerator->generatePngFile($chartItems, "Skor/Persentase Indikator Utama {$plan->tahun_rapor}");
        if ($pngPath && is_file($pngPath)) {
            $this->tempFiles[] = $pngPath;
            $section->addTextBreak(1);
            $section->addImage($pngPath, ['width' => 450, 'alignment' => Jc::CENTER]);
            $section->addText("Gambar 2.1 Skor/persentase indikator utama {$plan->tahun_rapor}", ['bold' => true, 'size' => 9.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);
        }

        $this->addSubHeading($section, 'B. Analisis per Indikator Utama');
        $analysisByKode = [];
        foreach ($intro['indicator_analyses'] ?? [] as $a) {
            $analysisByKode[$a['kode']] = $a;
        }
        $subMap = $rapor['sub_indicators_map'] ?? [];

        foreach ($rapor['main_indicators'] ?? [] as $idx => $ind) {
            $kode = (string) ($ind['kode_indikator'] ?? '-');
            if (($ind['capaian_level'] ?? '') === 'tidak_tersedia') {
                continue;
            }
            $section->addText($this->safe(($idx + 1).". {$ind['nama_indikator']} ({$kode})"), ['bold' => true, 'size' => 10.5], ['spaceBefore' => 100, 'spaceAfter' => 40]);

            $subTable = $this->createDataTable($section);
            $this->addTableHeader($subTable, [['Kode', 950], ['Indikator / Subindikator', 4450], ['Capaian', 1400], ['Skor', 1200], ['Perubahan', 1600]]);
            $this->addTableRow($subTable, [
                [$kode, Jc::CENTER],
                (string) $ind['nama_indikator'],
                [(string) ($ind['capaian_label'] ?? '-'), Jc::CENTER],
                [(string) ($ind['skor_sekarang'] ?? '-'), Jc::CENTER],
                [(string) ($ind['perubahan_skor_label'] ?? '-'), Jc::CENTER],
            ], false, 8.5);
            foreach ($subMap[$kode] ?? [] as $sub) {
                $this->addTableRow($subTable, [
                    [(string) ($sub['kode_indikator'] ?? '-'), Jc::CENTER],
                    (string) ($sub['nama_indikator'] ?? '-'),
                    [(string) ($sub['capaian_label'] ?? '-'), Jc::CENTER],
                    [(string) ($sub['skor_sekarang'] ?? '-'), Jc::CENTER],
                    [(string) ($sub['perubahan_skor_label'] ?? '-'), Jc::CENTER],
                ], false, 8.5);
            }

            if (isset($analysisByKode[$kode])) {
                $an = $analysisByKode[$kode];
                $section->addText($this->safe('Identifikasi: '.$an['identifikasi']), ['size' => 10], ['alignment' => Jc::BOTH, 'spaceBefore' => 50, 'spaceAfter' => 30]);
                $section->addText($this->safe('Refleksi: '.$an['refleksi']), ['size' => 10], ['alignment' => Jc::BOTH, 'spaceAfter' => 30]);
                if (! empty($an['arah_benahi'])) {
                    $section->addText('Arah Benahi:', ['bold' => true, 'size' => 10], ['spaceAfter' => 20]);
                    foreach ($an['arah_benahi'] as $ab) {
                        $section->addText($this->safe('• '.$ab), ['size' => 9.5], ['indentation' => ['left' => 300], 'spaceAfter' => 20]);
                    }
                }
            }
        }

        // Priority table
        $this->addSubHeading($section, 'C. Penetapan Prioritas Pembenahan');
        $prTable = $this->createDataTable($section);
        $this->addTableHeader($prTable, [['Urutan', 1000], ['Prioritas', 3400], ['Alasan Utama', 5200]]);
        foreach ($intro['priority_table'] ?? [] as $p) {
            $this->addTableRow($prTable, [[(string) $p['urutan'], Jc::CENTER], (string) $p['prioritas'], (string) $p['alasan_utama']], false, 9);
        }

        if ($includeIrb && ! empty($rapor['irb_pairs'])) {
            $section->addPageBreak();
            $this->addSubHeading($section, 'D. Tabel Identifikasi, Refleksi, dan Benahi (IRB)');
            $irbTable = $this->createDataTable($section);
            $this->addTableHeader($irbTable, [['No', 500], ['Identifikasi', 2200], ['Akar Level 1', 1800], ['Akar Level 2', 1900], ['Inti Pembenahan', 3200]]);
            foreach ($rapor['irb_pairs'] as $pair) {
                $this->addTableRow($irbTable, [
                    [(string) $pair['no'], Jc::CENTER],
                    "{$pair['identifikasi_nama']} ({$pair['capaian_label']}; {$pair['skor']})",
                    (string) $pair['akar_masalah_l1'],
                    (string) $pair['akar_masalah_l2'],
                    mb_substr((string) ($pair['rkjp_kegiatan'] ?: $pair['kegiatan_benahi']), 0, 220),
                ], false, 8.5);
            }
        }
    }

    private function renderBabPrioritasRingkas(Section $section, PbdPlan $plan, array $rapor, array $intro, string $babLabel): void
    {
        unset($plan);
        $this->addChapterHeading($section, $babLabel, 'RINGKASAN PRIORITAS PBD DAN IRB');
        $prTable = $this->createDataTable($section);
        $this->addTableHeader($prTable, [['Urutan', 1000], ['Prioritas', 3400], ['Alasan Utama', 5200]]);
        foreach ($intro['priority_table'] ?? [] as $p) {
            $this->addTableRow($prTable, [[(string) $p['urutan'], Jc::CENTER], (string) $p['prioritas'], (string) $p['alasan_utama']], false, 9);
        }

        if (! empty($rapor['irb_pairs'])) {
            $section->addTextBreak(1);
            $irbTable = $this->createDataTable($section);
            $this->addTableHeader($irbTable, [['No', 500], ['Identifikasi', 2200], ['Akar Masalah', 2800], ['Kegiatan Benahi', 4100]]);
            foreach ($rapor['irb_pairs'] as $pair) {
                $this->addTableRow($irbTable, [
                    [(string) $pair['no'], Jc::CENTER],
                    "{$pair['identifikasi_nama']} ({$pair['skor']})",
                    (string) ($pair['akar_masalah_l2'] ?: $pair['akar_masalah_l1']),
                    mb_substr((string) ($pair['rkjp_kegiatan'] ?: $pair['kegiatan_benahi']), 0, 240),
                ], false, 8.5);
            }
        }
    }

    private function renderBabRkjm(Section $section, PbdReport $report, array $rkjm, string $babLabel): void
    {
        $this->addChapterHeading($section, $babLabel, "RENCANA KERJA JANGKA MENENGAH (RKJM) {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}");
        $this->renderVisiMisiTujuanSasaran($section, $report, $rkjm, '');
        $this->renderSwotBlock($section, $rkjm);
        $this->renderPetaJalanAnggaran($section, $report, $rkjm, '');
    }

    private function renderVisiMisiTujuanSasaran(Section $section, PbdReport $report, array $rkjm, string $babLabel): void
    {
        $isStandalone = $babLabel !== '';
        if ($isStandalone) {
            $this->addChapterHeading($section, $babLabel, "VISI, MISI, TUJUAN, DAN SASARAN {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}");
        }
        $this->addSubHeading($section, 'A. Visi');
        $section->addText($this->safe('"'.($rkjm['visi'] ?? '-').'"'), ['bold' => true, 'italic' => true, 'size' => 11], ['alignment' => Jc::CENTER, 'spaceAfter' => 100]);

        $this->addSubHeading($section, 'B. Misi');
        foreach ($rkjm['misi'] ?? [] as $i => $m) {
            $section->addText($this->safe(($i + 1).'. '.$m), ['size' => 10.5], ['spaceAfter' => 30, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }

        $this->addSubHeading($section, 'C. Tujuan Empat Tahun');
        foreach ($rkjm['tujuan_empat_tahun'] ?? [] as $i => $tj) {
            $section->addText($this->safe(($i + 1).'. '.$tj), ['size' => 10.5], ['spaceAfter' => 30, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }

        if (! empty($rkjm['sasaran_empat_tahun'])) {
            $sasaranLetter = $isStandalone ? 'D.' : 'E.';
            $this->addSubHeading($section, "{$sasaranLetter} Sasaran dan Indikator Kinerja {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}");
            $sTable = $this->createDataTable($section);
            $y1 = $report->tahun_rkjm_mulai;
            $this->addTableHeader($sTable, [
                ['Kode', 850], ['Indikator', 3750], ['Baseline', 1100],
                [(string) $y1, 975], [(string) ($y1 + 1), 975], [(string) ($y1 + 2), 975], [(string) ($y1 + 3), 975],
            ]);
            foreach ($rkjm['sasaran_empat_tahun'] as $row) {
                $this->addTableRow($sTable, [
                    [(string) $row['kode'], Jc::CENTER],
                    (string) $row['indikator'],
                    [(string) $row['baseline'], Jc::CENTER],
                    [(string) $row['y1'], Jc::CENTER],
                    [(string) $row['y2'], Jc::CENTER],
                    [(string) $row['y3'], Jc::CENTER],
                    [(string) $row['y4'], Jc::CENTER],
                ], false, 8.5);
            }
        }
    }

    private function renderSwotBlock(Section $section, array $rkjm): void
    {
        $swot = $rkjm['swot'] ?? [];
        $this->addSubHeading($section, 'D. Analisis Lingkungan Strategis (SWOT)');
        $st = $this->createDataTable($section);
        $this->addTableHeader($st, [['Kekuatan (Strengths)', 4800], ['Kelemahan (Weaknesses)', 4800]]);
        $this->addTableRow($st, [
            implode("\n", array_map(static fn ($x) => '• '.$x, $swot['kekuatan'] ?? [])),
            implode("\n", array_map(static fn ($x) => '• '.$x, $swot['kelemahan'] ?? [])),
        ], false, 9);
        $this->addTableHeader($st, [['Peluang (Opportunities)', 4800], ['Ancaman (Threats)', 4800]]);
        $this->addTableRow($st, [
            implode("\n", array_map(static fn ($x) => '• '.$x, $swot['peluang'] ?? [])),
            implode("\n", array_map(static fn ($x) => '• '.$x, $swot['ancaman'] ?? [])),
        ], false, 9);

        if (! empty($rkjm['strategi_swot'])) {
            $section->addText('Strategi Pengembangan Berdasarkan SWOT', ['bold' => true, 'size' => 10.5], ['spaceBefore' => 100, 'spaceAfter' => 40]);
            $sr = $this->createDataTable($section);
            $this->addTableHeader($sr, [['Strategi', 2800], ['Arah Pengembangan', 6800]]);
            foreach ($rkjm['strategi_swot'] as $row) {
                $this->addTableRow($sr, [(string) $row['label'], (string) $row['arah']], false, 9);
            }
        }
    }

    private function renderPetaJalanAnggaran(Section $section, PbdReport $report, array $rkjm, string $babLabel): void
    {
        $isStandalone = $babLabel !== '';
        $hasSasaran = ! empty($rkjm['sasaran_empat_tahun']);
        if ($isStandalone) {
            $this->addChapterHeading($section, $babLabel, "PETA JALAN PROGRAM DAN ARAH ANGGARAN {$report->tahun_rkjm_mulai}–{$report->tahun_rkjm_selesai}");
        }
        $petaLetter = $isStandalone ? 'A.' : ($hasSasaran ? 'F.' : 'E.');
        $arahLetter = $isStandalone ? 'B.' : ($hasSasaran ? 'G.' : 'F.');
        $this->addSubHeading($section, "{$petaLetter} Peta Jalan Program");
        $y1 = $report->tahun_rkjm_mulai;
        $pj = $this->createDataTable($section);
        $this->addTableHeader($pj, [
            ['Bidang', 2000], [(string) $y1, 1900], [(string) ($y1 + 1), 1900], [(string) ($y1 + 2), 1900], [(string) ($y1 + 3), 1900],
        ]);
        foreach ($rkjm['peta_jalan'] ?? [] as $row) {
            $this->addTableRow($pj, [(string) $row['bidang'], (string) $row['y1'], (string) $row['y2'], (string) $row['y3'], (string) $row['y4']], false, 8.5);
        }

        $this->addSubHeading($section, "{$arahLetter} Arah Anggaran Jangka Menengah");
        $section->addText($this->safe((string) ($rkjm['arah_anggaran'] ?? '')), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 100]);
    }

    private function renderBabRkt(PhpWord $phpWord, Section $section, PbdPlan $plan, array $paired, array $rkt, string $babLabel): void
    {
        $this->renderMatriksDanLembarProgram($section, $plan, $paired, $rkt, $babLabel);
        $this->renderRkasDanKalenderLandscape($phpWord, $plan, $paired['rkas_summary'], '');
    }

    private function renderMatriksDanLembarProgram(Section $section, PbdPlan $plan, array $paired, array $rkt, string $babLabel): void
    {
        $this->addChapterHeading($section, $babLabel, "RENCANA KERJA TAHUNAN (RKTS/RKT) DAN ANGGARAN {$plan->tahun_perencanaan}");
        $this->addSubHeading($section, 'A. Prinsip Penyusunan');
        $section->addText($this->safe((string) ($rkt['prinsip_penyusunan'] ?? '')), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 100]);

        $pairedByKode = [];
        foreach ($paired['programs'] ?? [] as $p) {
            $pairedByKode[$p['kode']] = $p;
        }

        $this->addSubHeading($section, "B. Matriks Rencana Kerja Tahunan {$plan->tahun_perencanaan}");
        $mt = $this->createDataTable($section);
        $this->addTableHeader($mt, [['Kode', 650], ['Program/Kegiatan', 2650], ['Jadwal', 1400], ['Penanggung Jawab', 1800], ['Indikator', 1700], ['Biaya (Rp)', 1400]]);
        foreach ($rkt['programs'] ?? [] as $prog) {
            $biaya = (float) ($pairedByKode[$prog['kode']]['total_biaya'] ?? 0);
            $this->addTableRow($mt, [
                [(string) $prog['kode'], Jc::CENTER],
                (string) $prog['nama_program'],
                (string) $prog['waktu'],
                (string) $prog['penanggung_jawab'],
                (string) $prog['indikator_keberhasilan'],
                [$biaya > 0 ? number_format($biaya, 0, ',', '.') : 'Non-anggaran', Jc::END],
            ], false, 8);
        }

        $this->addSubHeading($section, 'C. Lembar Program Kegiatan');
        foreach ($rkt['programs'] ?? [] as $prog) {
            $pData = $pairedByKode[$prog['kode']] ?? null;
            $section->addText($this->safe("{$prog['kode']}. {$prog['nama_program']}"), ['bold' => true, 'size' => 10.5], ['spaceBefore' => 140, 'spaceAfter' => 40]);

            $info = $this->createDataTable($section);
            $this->addTableHeader($info, [['Komponen', 2600], ['Uraian', 7000]]);
            $this->addTableRow($info, ['Dasar masalah', (string) $prog['dasar_masalah']], false, 8.5);
            $this->addTableRow($info, ['Tujuan', (string) $prog['tujuan']], false, 8.5);
            $this->addTableRow($info, ['Sasaran', (string) $prog['sasaran']], false, 8.5);
            $this->addTableRow($info, ['Waktu', (string) $prog['waktu']], false, 8.5);
            $this->addTableRow($info, ['Penanggung jawab', (string) $prog['penanggung_jawab']], false, 8.5);
            $this->addTableRow($info, ['Indikator keberhasilan', (string) $prog['indikator_keberhasilan']], false, 8.5);
            $this->addTableRow($info, ['Sumber dana', (string) $prog['sumber_dana']], false, 8.5);

            if (! empty($prog['tahapan'])) {
                $section->addText('Tahapan Pelaksanaan:', ['bold' => true, 'size' => 9.5], ['spaceBefore' => 60, 'spaceAfter' => 30]);
                $tt = $this->createDataTable($section);
                $this->addTableHeader($tt, [['No', 550], ['Langkah Kegiatan', 5450], ['Bukti', 2400], ['Status', 1200]]);
                foreach ($prog['tahapan'] as $si => $step) {
                    $this->addTableRow($tt, [[(string) ($si + 1), Jc::CENTER], (string) $step['langkah'], (string) ($step['bukti'] ?? ''), ''], false, 8);
                }
            }

            if ($pData && ! empty($pData['arkas_items'])) {
                $section->addText('Rincian Anggaran:', ['bold' => true, 'size' => 9.5], ['spaceBefore' => 60, 'spaceAfter' => 30]);
                $at = $this->createDataTable($section);
                $this->addTableHeader($at, [['Uraian', 4200], ['Vol', 800], ['Satuan', 1300], ['Harga (Rp)', 1600], ['Jumlah (Rp)', 1700]]);
                foreach ($pData['arkas_items'] as $item) {
                    $this->addTableRow($at, [
                        (string) $item['uraian'],
                        [$this->fmtQty($item['jumlah']), Jc::CENTER],
                        [$item['satuan'], Jc::CENTER],
                        [number_format($item['harga_satuan'], 0, ',', '.'), Jc::END],
                        [number_format($item['total'], 0, ',', '.'), Jc::END],
                    ], false, 8);
                }
                $this->addTableRow($at, ['Jumlah', '', '', '', [number_format((float) $pData['total_biaya'], 0, ',', '.'), Jc::END]], true, 8.5);
            }

            if (! empty($prog['risiko_antisipasi'])) {
                $section->addText($this->safe('Risiko dan antisipasi: '.$prog['risiko_antisipasi']), ['size' => 9, 'italic' => true], ['alignment' => Jc::BOTH, 'spaceBefore' => 40, 'spaceAfter' => 80]);
            }
        }
    }

    private function renderRkasDanKalenderLandscape(PhpWord $phpWord, PbdPlan $plan, array $rkas, string $babLabel): void
    {
        $land = $this->newLandscapeSection($phpWord);
        $isStandalone = $babLabel !== '';
        if ($isStandalone) {
            $this->addChapterHeading($land, $babLabel, "RANCANGAN RKAS DAN KALENDER KEGIATAN {$plan->tahun_perencanaan}");
        }
        $l1 = $isStandalone ? 'A.' : 'D.';
        $l2 = $isStandalone ? 'B.' : 'E.';
        $l3 = $isStandalone ? 'C.' : 'F.';
        $l4 = $isStandalone ? 'D.' : 'G.';
        $this->addSubHeading($land, "{$l1} Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan}");

        $rt = $this->createDataTable($land, 14900);
        $this->addTableHeader($rt, [
            ['No', 550], ['Kode', 750], ['Uraian Belanja', 5000], ['Volume', 950],
            ['Satuan', 1400], ['Harga Satuan (Rp)', 1800], ['Jumlah (Rp)', 1850], ['Bulan', 2600],
        ]);
        foreach ($rkas['items'] ?? [] as $i => $item) {
            $this->addTableRow($rt, [
                [(string) ($i + 1), Jc::CENTER],
                [(string) $item['program_kode'], Jc::CENTER],
                (string) $item['uraian'],
                [$this->fmtQty($item['jumlah']), Jc::CENTER],
                [$item['satuan'], Jc::CENTER],
                [number_format($item['harga_satuan'], 0, ',', '.'), Jc::END],
                [number_format($item['total'], 0, ',', '.'), Jc::END],
                (string) $item['bulan_dianggarkan'],
            ], false, 8);
        }
        $this->addTableRow($rt, ['', '', 'TOTAL', '', '', '', [number_format((float) $rkas['grand_total'], 0, ',', '.'), Jc::END], ''], true, 8.5);

        $this->addSubHeading($land, "{$l2} Rekapitulasi dan Uji Batas Komponen Dana BOSP");
        $ut = $this->createDataTable($land, 14900);
        $this->addTableHeader($ut, [['Komponen', 4900], ['Ketentuan', 3200], ['Anggaran (Rp)', 2600], ['Persentase', 1800], ['Hasil', 2400]]);
        foreach ($rkas['uji_batas_komponen'] ?? [] as $u) {
            $this->addTableRow($ut, [
                (string) $u['komponen'],
                (string) $u['ketentuan'],
                [number_format((float) $u['anggaran'], 0, ',', '.'), Jc::END],
                [number_format((float) $u['persentase'], 1, ',', '.').'%', Jc::CENTER],
                [(string) $u['hasil'], Jc::CENTER],
            ], false, 8.5);
        }

        $this->addSubHeading($land, "{$l3} Perkiraan Kebutuhan Kas per Bulan (Rp)");
        $kt = $this->createDataTable($land, 14900);
        $cols = [['Bulan', 1400]];
        for ($m = 1; $m <= 12; $m++) {
            $cols[] = [PbdReportDataPairingService::MONTH_LABELS[$m], 1125];
        }
        $this->addTableHeader($kt, $cols);
        $vals = ['Rp'];
        for ($m = 1; $m <= 12; $m++) {
            $vals[] = [number_format((float) ($rkas['monthly_cash'][$m] ?? 0), 0, ',', '.'), Jc::END];
        }
        $this->addTableRow($kt, $vals, false, 7);

        $land->addPageBreak();
        $this->addSubHeading($land, "{$l4} Kalender Kegiatan RKTS/RKT {$plan->tahun_perencanaan}");
        $ct = $this->createDataTable($land, 14900);
        $calCols = [['Kode', 750], ['Program', 5150]];
        for ($m = 1; $m <= 12; $m++) {
            $calCols[] = [PbdReportDataPairingService::MONTH_LABELS[$m], 750];
        }
        $this->addTableHeader($ct, $calCols);
        foreach ($rkas['calendar_rows'] ?? [] as $row) {
            $cells = [[(string) $row['kode'], Jc::CENTER], (string) $row['nama']];
            for ($m = 1; $m <= 12; $m++) {
                $cells[] = [in_array($m, $row['months'], true) ? '●' : '', Jc::CENTER];
            }
            $this->addTableRow($ct, $cells, false, 8);
        }
    }

    private function renderBabMonev(Section $section, PbdPlan $plan, array $paired, array $monev, array $rkt, string $babLabel, bool $includeAktualisasi): void
    {
        unset($plan, $paired);
        $this->addChapterHeading($section, $babLabel, $includeAktualisasi ? 'RENCANA MONITORING, EVALUASI, DAN AKTUALISASI' : 'RENCANA MONITORING, EVALUASI, DAN MANAJEMEN RISIKO');

        $this->addSubHeading($section, 'A. Tujuan dan Mekanisme');
        $section->addText($this->safe((string) ($monev['monev_tujuan'] ?? '')), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 60]);
        foreach ($monev['monev_mekanisme'] ?? [] as $i => $mk) {
            $section->addText($this->safe(($i + 1).'. '.$mk), ['size' => 10], ['spaceAfter' => 30, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }

        $this->addSubHeading($section, 'B. Susunan Tim Monitoring dan Evaluasi');
        $tt = $this->createDataTable($section);
        $this->addTableHeader($tt, [['Peran', 2400], ['Nama', 3600], ['Tugas', 3600]]);
        foreach ($monev['tim_monev'] ?? [] as $tm) {
            $this->addTableRow($tt, [(string) $tm['peran'], (string) $tm['nama'], (string) $tm['tugas']], false, 9);
        }

        $this->addSubHeading($section, 'C. Jadwal Monitoring dan Evaluasi');
        $jt = $this->createDataTable($section);
        $this->addTableHeader($jt, [['Waktu', 2400], ['Agenda', 4200], ['Keluaran', 3000]]);
        foreach ($monev['jadwal_monev'] ?? [] as $jm) {
            $this->addTableRow($jt, [(string) $jm['waktu'], (string) $jm['agenda'], (string) $jm['keluaran']], false, 9);
        }

        $this->addSubHeading($section, 'D. Manajemen Risiko');
        $rt = $this->createDataTable($section);
        $this->addTableHeader($rt, [['Risiko', 2400], ['Dampak', 2200], ['Mitigasi', 3200], ['Pemilik', 1800]]);
        foreach ($monev['manajemen_risiko'] ?? [] as $mr) {
            $this->addTableRow($rt, [(string) $mr['risiko'], (string) $mr['dampak'], (string) $mr['mitigasi'], (string) $mr['pemilik']], false, 8.5);
        }

        if ($includeAktualisasi && ! empty($rkt['programs'])) {
            $section->addPageBreak();
            $this->addSubHeading($section, 'E. Format Aktualisasi dan Dokumentasi Pelaksanaan');
            foreach ($rkt['programs'] as $prog) {
                $section->addText($this->safe("Lembar Aktualisasi {$prog['kode']}: {$prog['nama_program']}"), ['bold' => true, 'size' => 10], ['spaceBefore' => 100, 'spaceAfter' => 30]);
                $at = $this->createDataTable($section);
                $this->addTableHeader($at, [['Uraian', 3000], ['Catatan Pelaksanaan', 6600]]);
                foreach (['Tanggal dan tempat', 'Jumlah peserta', 'Ringkasan pelaksanaan', 'Capaian terhadap indikator', 'Realisasi anggaran (Rp)', 'Kendala dan tindak lanjut', 'Dokumentasi (tempel foto)', 'Paraf penanggung jawab'] as $lbl) {
                    $this->addTableRow($at, [$lbl, ' '], false, 8.5);
                }
            }
        }
    }

    private function renderBabPenutup(Section $section, array $monev, string $babLabel): void
    {
        $this->addChapterHeading($section, $babLabel, 'PENUTUP');
        $this->addSubHeading($section, 'A. Kesimpulan');
        foreach ($monev['kesimpulan'] ?? [] as $i => $k) {
            $section->addText($this->safe(($i + 1).'. '.$k), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 40, 'indentation' => ['left' => 360, 'hanging' => 220]]);
        }
        $this->addSubHeading($section, 'B. Rekomendasi');
        foreach ($monev['rekomendasi'] ?? [] as $r) {
            $section->addText($this->safe('• '.$r), ['size' => 10.5], ['alignment' => Jc::BOTH, 'spaceAfter' => 40, 'indentation' => ['left' => 360, 'hanging' => 180]]);
        }
        $this->addSubHeading($section, 'C. Penutup');
        $section->addText($this->safe((string) ($monev['penutup'] ?? '')), ['size' => 11], ['alignment' => Jc::BOTH, 'indentation' => ['firstLine' => 450]]);
    }

    private function renderLampiran(PhpWord $phpWord, PbdPlan $plan, array $paired, array $school, array $cfg): void
    {
        $rapor = $paired['rapor'];
        $rkas = $paired['rkas_summary'];

        if (! empty($cfg['lampiran_1'])) {
            $s = $this->newLandscapeSection($phpWord);
            $this->addChapterHeading($s, 'LAMPIRAN 1', "DATA LENGKAP RAPOR PENDIDIKAN {$plan->tahun_rapor}");
            $t = $this->createDataTable($s, 14900);
            $this->addTableHeader($t, [['Kode', 900], ['Indikator / Subindikator', 4700], ['Capaian', 1400], ["Skor {$plan->tahun_rapor}", 1200], ['Skor Lalu', 1200], ['Perubahan', 1700], ['Kab/Kota', 1900], ['Nasional', 1900]]);
            foreach ($rapor['all_indicators'] ?? [] as $ind) {
                $this->addTableRow($t, [
                    [(string) ($ind['kode_indikator'] ?? '-'), Jc::CENTER],
                    (string) ($ind['nama_indikator'] ?? '-'),
                    [(string) ($ind['capaian_label'] ?? '-'), Jc::CENTER],
                    [(string) ($ind['skor_sekarang'] ?? '-'), Jc::CENTER],
                    [(string) ($ind['skor_tahun_lalu'] ?? '-'), Jc::CENTER],
                    [(string) ($ind['perubahan_skor_label'] ?? '-'), Jc::CENTER],
                    (string) ($ind['peringkat_kab_kota'] ?? '-'),
                    (string) ($ind['peringkat_nasional'] ?? '-'),
                ], false, 7.5);
            }
        }

        if (! empty($cfg['lampiran_2'])) {
            $s = $this->newLandscapeSection($phpWord);
            $this->addChapterHeading($s, 'LAMPIRAN 2', 'REKOMENDASI KESELURUHAN PBD');
            $t = $this->createDataTable($s, 14900);
            $this->addTableHeader($t, [['No', 600], ['Indikator Prioritas', 2600], ['Skor', 900], ['Akar Level 1', 2400], ['Akar Level 2', 2700], ['Kegiatan Benahi', 5700]]);
            foreach ($rapor['all_recommendations'] ?? [] as $i => $rec) {
                $this->addTableRow($t, [
                    [(string) ($i + 1), Jc::CENTER],
                    (string) ($rec['identifikasi_nama'] ?? '-'),
                    [(string) ($rec['skor'] ?? '-'), Jc::CENTER],
                    (string) ($rec['akar_masalah_l1'] ?? '-'),
                    (string) ($rec['akar_masalah_l2'] ?? '-'),
                    (string) ($rec['kegiatan_benahi'] ?? '-'),
                ], false, 7.5);
            }
        }

        if (! empty($cfg['lampiran_3'])) {
            $s = $this->newLandscapeSection($phpWord);
            $this->addChapterHeading($s, 'LAMPIRAN 3', 'LEMBAR KERJA RKJP');
            $t = $this->createDataTable($s, 14900);
            $this->addTableHeader($t, [['No', 600], ['Identifikasi', 2600], ['Akar Masalah', 2500], ['Kegiatan Benahi', 3400], ['Penjelasan Implementasi', 4700], ['Biaya?', 1100]]);
            foreach ($plan->rkjpItems as $i => $item) {
                $this->addTableRow($t, [
                    [(string) ($i + 1), Jc::CENTER],
                    (string) $item->identifikasi,
                    (string) $item->akar_masalah,
                    (string) $item->kegiatan_benahi,
                    (string) $item->penjelasan_implementasi,
                    [$item->butuh_biaya ? 'Ya' : 'Tidak', Jc::CENTER],
                ], false, 8);
            }
        }

        if (! empty($cfg['lampiran_4'])) {
            $s = $this->newLandscapeSection($phpWord);
            $this->addChapterHeading($s, 'LAMPIRAN 4', 'LEMBAR KERJA RANCANGAN ARKAS');
            $t = $this->createDataTable($s, 14900);
            $this->addTableHeader($t, [['No', 550], ['Kegiatan Benahi', 2800], ['Kegiatan ARKAS', 2800], ['Uraian Belanja', 3200], ['Bulan', 1450], ['Vol', 800], ['Satuan', 1100], ['Total (Rp)', 2200]]);
            foreach ($rkas['items'] ?? [] as $i => $item) {
                $this->addTableRow($t, [
                    [(string) ($i + 1), Jc::CENTER],
                    (string) $item['kegiatan_benahi'],
                    (string) $item['kegiatan_arkas'],
                    (string) $item['uraian'],
                    (string) $item['bulan_dianggarkan'],
                    [$this->fmtQty($item['jumlah']), Jc::CENTER],
                    [$item['satuan'], Jc::CENTER],
                    [number_format($item['total'], 0, ',', '.'), Jc::END],
                ], false, 7.5);
            }
            $this->addTableRow($t, ['', '', '', 'TOTAL', '', '', '', [number_format((float) $rkas['grand_total'], 0, ',', '.'), Jc::END]], true, 8);
        }

        if (! empty($cfg['lampiran_5'])) {
            $s = $this->newPortraitSection($phpWord, true);
            $this->addChapterHeading($s, 'LAMPIRAN 5', 'INSTRUMEN REFLEKSI DAN PENGUMPULAN DATA');
            $this->addSubHeading($s, 'A. Angket Refleksi Murid (Anonim)');
            $this->renderLikertTable($s, [
                'Saya merasa aman berada di sekolah.',
                'Saya tahu kepada siapa melapor bila ada yang mengganggu saya.',
                'Guru mendengarkan pendapat saya.',
                'Aturan kelas jelas dan diterapkan adil.',
                'Saya berani bertanya saat belum mengerti.',
                'Matematika dikaitkan dengan kehidupan sehari-hari.',
                'Saya membaca buku selain buku pelajaran.',
                'Teman berbeda agama/budaya dihargai.',
                'Laki-laki dan perempuan mendapat kesempatan sama.',
                'Saya tahu jalur evakuasi bencana.',
            ]);
            $s->addPageBreak();
            $this->addSubHeading($s, 'B. Angket Refleksi Pendidik');
            $this->renderLikertTable($s, [
                'Saya menyusun kesepakatan kelas bersama murid.',
                'Saya menggunakan asesmen awal untuk merancang pembelajaran.',
                'Saya memberi umpan balik yang spesifik.',
                'Saya mengintegrasikan literasi dan numerasi dalam pembelajaran.',
                'Saya melakukan refleksi mengajar secara rutin.',
                'Saya memahami alur penanganan kekerasan.',
                'Saya menghindari hukuman fisik dan mempermalukan murid.',
            ]);
            $s->addPageBreak();
            $this->addSubHeading($s, 'C. Daftar Hadir Rapat Penyusunan PBD');
            $ht = $this->createDataTable($s);
            $this->addTableHeader($ht, [['No', 600], ['Nama', 3800], ['Unsur / Jabatan', 2800], ['Tanda Tangan', 2400]]);
            for ($i = 1; $i <= 15; $i++) {
                $this->addTableRow($ht, [[(string) $i, Jc::CENTER], ' ', ' ', ' '], false, 9);
            }
        }

        if (! empty($cfg['lampiran_6'])) {
            $pengesahan = $paired['pengesahan'] ?? [];
            $peng = $paired['penganggaran'] ?? [];
            $s = $this->newPortraitSection($phpWord, true);
            $this->addChapterHeading($s, 'LAMPIRAN 6', 'BERITA ACARA PENYUSUNAN PBD');
            $baDateText = ! empty($pengesahan['tanggal_formatted'])
                ? "Pada hari ini, {$pengesahan['hari']} tanggal {$pengesahan['tanggal_angka']} bulan {$pengesahan['bulan']} tahun {$pengesahan['tahun']}"
                : 'Pada hari ini, .................... tanggal .......... bulan .................... tahun ..........';
            $s->addText(
                $this->safe("{$baDateText}, bertempat di {$school['nama_sekolah']}, telah dilaksanakan Rapat Penyusunan Laporan Perencanaan Berbasis Data (PBD), RKJM, RKTS/RKT, dan Rancangan RKAS Tahun Anggaran {$plan->tahun_perencanaan} yang dihadiri oleh kepala sekolah, pendidik, tenaga kependidikan, serta komite sekolah."),
                ['size' => 11],
                ['alignment' => Jc::BOTH, 'spaceAfter' => 140, 'indentation' => ['firstLine' => 450]]
            );
            $s->addText('Demikian berita acara ini dibuat dengan sebenar-benarnya untuk dipergunakan sebagaimana mestinya.', ['size' => 11], ['alignment' => Jc::BOTH, 'spaceAfter' => 400]);

            $sig = $this->createBorderlessTable($s);
            $sig->addRow();
            $c1 = $sig->addCell(4800);
            $c1->addText('Ketua Komite Sekolah', ['size' => 10.5], ['alignment' => Jc::CENTER]);
            $c1->addTextBreak(3);
            $c1->addText($this->safe((string) ($peng['komite'] ?: '(........................................)')), ['bold' => true, 'size' => 10.5], ['alignment' => Jc::CENTER]);
            $c2 = $sig->addCell(4800);
            $c2->addText('Kepala Sekolah', ['size' => 10.5], ['alignment' => Jc::CENTER]);
            $c2->addTextBreak(3);
            $c2->addText($this->safe((string) ($peng['kepala_sekolah'] ?: '(........................................)')), ['bold' => true, 'size' => 10.5], ['alignment' => Jc::CENTER]);
            if (! empty($peng['nip_kepala_sekolah'])) {
                $c2->addText($this->safe("{$peng['jenis_nip_kepala_sekolah']} {$peng['nip_kepala_sekolah']}"), ['size' => 10], ['alignment' => Jc::CENTER]);
            }
        }
    }

    private function renderLikertTable(Section $section, array $statements): void
    {
        $t = $this->createDataTable($section);
        $this->addTableHeader($t, [['No', 600], ['Pernyataan', 6200], ['1', 700], ['2', 700], ['3', 700], ['4', 700]]);
        foreach ($statements as $i => $stmt) {
            $this->addTableRow($t, [[(string) ($i + 1), Jc::CENTER], $stmt, '', '', '', ''], false, 9);
        }
    }

    private function addChapterHeading(Section $section, string $bab, string $title): void
    {
        $section->addTitle($this->safe("{$bab} – {$title}"), 1);
    }

    private function addSubHeading(Section $section, string $title): void
    {
        $section->addTitle($this->safe($title), 2);
    }

    private function createDataTable(Section $section, int $width = 9350): Table
    {
        $this->tableRowCounter = 0;

        return $section->addTable([
            'borderSize' => 4,
            'borderColor' => self::BORDER_COLOR,
            'cellMarginTop' => 55,
            'cellMarginBottom' => 55,
            'cellMarginLeft' => 80,
            'cellMarginRight' => 80,
            'alignment' => JcTable::CENTER,
            'width' => $width,
            'unit' => 'dxa',
        ]);
    }

    private function createBorderlessTable(Section $section, int $width = 9350): Table
    {
        return $section->addTable([
            'borderSize' => 0,
            'borderColor' => 'FFFFFF',
            'cellMargin' => 40,
            'alignment' => JcTable::CENTER,
            'width' => $width,
            'unit' => 'dxa',
        ]);
    }

    private function addKeyValueRow(Table $table, string $label, string $value): void
    {
        $table->addRow();
        $table->addCell(3000)->addText($this->safe($label), ['size' => 10.5]);
        $table->addCell(300)->addText(':', ['size' => 10.5], ['alignment' => Jc::CENTER]);
        $table->addCell(6050)->addText($this->safe($value), ['size' => 10.5]);
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $columns
     */
    private function addTableHeader(Table $table, array $columns): void
    {
        $this->tableRowCounter = 0;
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach ($columns as [$label, $width]) {
            $table->addCell($width, ['bgColor' => self::HEADER_FILL, 'valign' => 'center'])
                ->addText($this->safe($label), ['bold' => true, 'size' => 8.5, 'color' => self::HEADER_TEXT], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }
    }

    /**
     * @param  array<int, string|array{0: string, 1: string}>  $cells
     */
    private function addTableRow(Table $table, array $cells, bool $bold = false, float $fontSize = 8.5): void
    {
        $this->tableRowCounter++;
        $bg = $bold ? 'E2E8F0' : ($this->tableRowCounter % 2 === 0 ? self::ZEBRA_FILL : 'FFFFFF');
        $table->addRow(null, ['cantSplit' => true]);
        foreach ($cells as $cell) {
            $text = is_array($cell) ? $cell[0] : $cell;
            $align = is_array($cell) ? $cell[1] : Jc::START;
            $table->addCell(null, ['valign' => 'center', 'bgColor' => $bg])
                ->addText($this->safe((string) $text), ['bold' => $bold, 'size' => $fontSize, 'color' => $bold ? self::NAVY : '0F172A'], ['alignment' => $align, 'spaceAfter' => 0]);
        }
    }

    private function fmtQty(float $val): string
    {
        return floor($val) == $val
            ? number_format($val, 0, ',', '.')
            : rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',');
    }

    private function safe(?string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) ($text ?? '')) ?? '';

        return trim($clean);
    }
}
