<?php

namespace App\Services\RekapitulasiTemplates;

use App\Models\SpjTemplate;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;

class RekapitulasiStarterDocxFactory
{
    public function generate(string $type, string $tempDir): string
    {
        if ($type === SpjTemplate::TYPE_LPKB) {
            return $this->generateLpkbStarter($tempDir);
        }

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Times New Roman');
        $phpWord->setDefaultFontSize(10);

        $isLandscape = in_array($type, [
            SpjTemplate::TYPE_BKP_PEMBANTU,
            SpjTemplate::TYPE_BKP_UMUM,
            SpjTemplate::TYPE_BKP_PAJAK,
            SpjTemplate::TYPE_ROB,
            SpjTemplate::TYPE_REALISASI,
            SpjTemplate::TYPE_BHP,
            SpjTemplate::TYPE_BHM,
        ], true);

        $section = $phpWord->addSection([
            'orientation' => $isLandscape ? 'landscape' : 'portrait',
            'marginTop' => 720,
            'marginBottom' => 720,
            'marginLeft' => 720,
            'marginRight' => 720,
        ]);

        // Kop Surat placeholder
        $section->addText('${kop_surat}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);

        // Judul Laporan
        $title = $this->titleForType($type);
        $section->addText($title, ['bold' => true, 'size' => 12], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('${sumber_dana_upper} — ${periode_label}', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        // Identitas ringkas
        $metaTable = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30]);
        $this->addMetaRow($metaTable, 'Nama Sekolah', '${nama_sekolah} (NPSN: ${npsn})');
        $this->addMetaRow($metaTable, 'Desa / Kecamatan', '${kelurahan_desa}, Kec. ${kecamatan}');
        $this->addMetaRow($metaTable, 'Kabupaten / Provinsi', '${kabupaten_kota}, ${provinsi}');
        $this->addMetaRow($metaTable, 'Periode / Sumber Dana', '${periode_label} (${sumber_dana})');

        $section->addTextBreak(1);

        // Isi dokumen spesifik jenis laporan
        match ($type) {
            SpjTemplate::TYPE_BKP_BANK,
            SpjTemplate::TYPE_BKP_PEMBANTU,
            SpjTemplate::TYPE_BKP_UMUM => $this->appendStandardBkpTable($section, $type),
            SpjTemplate::TYPE_BKP_PAJAK => $this->appendBkpPajakTable($section),
            SpjTemplate::TYPE_ROB => $this->appendRobTable($section),
            SpjTemplate::TYPE_REG => $this->appendRegBody($section),
            SpjTemplate::TYPE_BA => $this->appendBaBody($section),
            SpjTemplate::TYPE_REALISASI => $this->appendRealisasiBody($section),
            SpjTemplate::TYPE_REK_REALISASI => $this->appendRekRealisasiBody($section),
            SpjTemplate::TYPE_BHP,
            SpjTemplate::TYPE_BHM => $this->appendBhpBhmTable($section),
            default => null,
        };

        $section->addTextBreak(1);

        // Blok Tanda Tangan
        $sigTable = $section->addTable([
            'borderSize' => 0,
            'borderColor' => 'FFFFFF',
            'alignment' => JcTable::CENTER,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $sigRow = $sigTable->addRow();
        $left = $sigRow->addCell(5000);
        $left->addText('Mengetahui,', ['size' => 10], ['alignment' => Jc::CENTER]);
        $left->addText('Kepala Sekolah', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 600]);
        $left->addText('${kepala_sekolah}', ['bold' => true, 'underline' => 'single', 'size' => 10], ['alignment' => Jc::CENTER]);
        $left->addText('${label_nip_kepala_sekolah}. ${nip_kepala_sekolah}', ['size' => 9], ['alignment' => Jc::CENTER]);

        $right = $sigRow->addCell(5000);
        $right->addText('${kecamatan}, ${tanggal_cetak}', ['size' => 10], ['alignment' => Jc::CENTER]);
        $right->addText('Bendahara ${sumber_dana}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 600]);
        $right->addText('${bendahara}', ['bold' => true, 'underline' => 'single', 'size' => 10], ['alignment' => Jc::CENTER]);
        $right->addText('${label_nip_bendahara}. ${nip_bendahara}', ['size' => 9], ['alignment' => Jc::CENTER]);

        $outputPath = $tempDir.DIRECTORY_SEPARATOR.'sample_'.$type.'_'.Str::uuid().'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($outputPath);

        return $outputPath;
    }

    private function titleForType(string $type): string
    {
        return match ($type) {
            SpjTemplate::TYPE_BKP_BANK => 'BUKU PEMBANTU BANK',
            SpjTemplate::TYPE_BKP_PEMBANTU => 'BUKU PEMBANTU KAS TUNAI',
            SpjTemplate::TYPE_BKP_UMUM => 'BUKU KAS UMUM (BKU)',
            SpjTemplate::TYPE_BKP_PAJAK => 'BUKU PEMBANTU PAJAK',
            SpjTemplate::TYPE_ROB => 'BUKU RINCIAN OBJEK BELANJA (ROB)',
            SpjTemplate::TYPE_REG => 'REGISTER PENUTUPAN KAS',
            SpjTemplate::TYPE_BA => 'BERITA ACARA PEMERIKSAAN KAS',
            SpjTemplate::TYPE_REALISASI => 'REKAPITULASI REALISASI PENGGUNAAN DANA',
            SpjTemplate::TYPE_REK_REALISASI => 'REKAPITULASI REALISASI PER REKENING BELANJA',
            SpjTemplate::TYPE_BHP => 'BUKU BARANG HABIS PAKAI (BHP)',
            SpjTemplate::TYPE_BHM => 'BUKU BARANG HARTA MODAL (BHM)',
            default => strtoupper(SpjTemplate::labelForType($type)),
        };
    }

    private function addMetaRow(object $table, string $label, string $value): void
    {
        $row = $table->addRow();
        $row->addCell(2800)->addText($label, ['size' => 9.5]);
        $row->addCell(250)->addText(':', ['size' => 9.5]);
        $row->addCell(7500)->addText($value, ['bold' => true, 'size' => 9.5]);
    }

    /**
     * @return array<string, mixed>
     */
    private function borderedTableStyle(): array
    {
        return [
            'borderSize' => 6,
            'borderColor' => '334155',
            'cellMargin' => 60,
            'alignment' => JcTable::CENTER,
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: int, 2?: string}>  $columns
     */
    private function addHeaderRow(object $table, array $columns): void
    {
        $row = $table->addRow(null, ['tblHeader' => true]);
        foreach ($columns as $col) {
            $cell = $row->addCell($col[1], ['bgColor' => 'E2E8F0']);
            $cell->addText($col[0], ['bold' => true, 'size' => 8.5], ['alignment' => Jc::CENTER]);
        }
    }

    /**
     * @param  array<int, array{0: string, 1: int, 2?: string}>  $cells
     */
    private function addDataRow(object $table, array $cells, bool $bold = false, ?string $bgColor = null): void
    {
        $row = $table->addRow();
        foreach ($cells as $cellDef) {
            $style = $bgColor ? ['bgColor' => $bgColor] : [];
            $align = $cellDef[2] ?? Jc::LEFT;
            $row->addCell($cellDef[1], $style)->addText($cellDef[0], ['bold' => $bold, 'size' => 8.5], ['alignment' => $align]);
        }
    }

    private function appendStandardBkpTable(object $section, string $type): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 550],
            ['Tanggal', 1200],
            ['Kode Keg.', 1100],
            ['Kode Rek.', 1500],
            ['No. Bukti', 1100],
            ['Uraian', 3600],
            ['Penerimaan', 1400],
            ['Pengeluaran', 1400],
            ['Saldo', 1400],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 550, Jc::CENTER],
            ['${item_tanggal}', 1200, Jc::CENTER],
            ['${item_kode_kegiatan}', 1100, Jc::CENTER],
            ['${item_kode_rekening}', 1500, Jc::CENTER],
            ['${item_no_bukti}', 1100, Jc::CENTER],
            ['${item_uraian}', 3600, Jc::LEFT],
            ['${item_penerimaan}', 1400, Jc::END],
            ['${item_pengeluaran}', 1400, Jc::END],
            ['${item_saldo}', 1400, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 550],
            ['', 1200],
            ['', 1100],
            ['', 1500],
            ['', 1100],
            ['JUMLAH / SALDO AKHIR', 3600, Jc::END],
            ['${total_penerimaan}', 1400, Jc::END],
            ['${total_pengeluaran}', 1400, Jc::END],
            ['${saldo_akhir}', 1400, Jc::END],
        ], true, 'F1F5F9');

        if ($type === SpjTemplate::TYPE_BKP_UMUM) {
            $section->addTextBreak(1);
            $section->addText('Saldo Kas di Bank: ${saldo_bank_rupiah} | Saldo Kas Tunai: ${saldo_tunai_rupiah} | Total Saldo BKU: ${saldo_akhir_rupiah}', ['size' => 9]);
        }
    }

    private function appendBkpPajakTable(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 500],
            ['Tanggal', 1100],
            ['No. Bukti', 1100],
            ['Uraian', 3200],
            ['PPN', 1100],
            ['PPh 21', 1100],
            ['PPh 22', 1100],
            ['PPh 23', 1100],
            ['Pajak Daerah', 1100],
            ['Setor', 1200],
            ['Saldo', 1200],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 500, Jc::CENTER],
            ['${item_tanggal}', 1100, Jc::CENTER],
            ['${item_no_bukti}', 1100, Jc::CENTER],
            ['${item_uraian}', 3200, Jc::LEFT],
            ['${item_ppn}', 1100, Jc::END],
            ['${item_pph21}', 1100, Jc::END],
            ['${item_pph22}', 1100, Jc::END],
            ['${item_pph23}', 1100, Jc::END],
            ['${item_pajak_daerah}', 1100, Jc::END],
            ['${item_pengeluaran}', 1200, Jc::END],
            ['${item_saldo}', 1200, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 500],
            ['', 1100],
            ['', 1100],
            ['JUMLAH', 3200, Jc::END],
            ['${total_ppn}', 1100, Jc::END],
            ['${total_pph21}', 1100, Jc::END],
            ['${total_pph22}', 1100, Jc::END],
            ['${total_pph23}', 1100, Jc::END],
            ['${total_pajak_daerah}', 1100, Jc::END],
            ['${total_pengeluaran}', 1200, Jc::END],
            ['${saldo_akhir}', 1200, Jc::END],
        ], true, 'F1F5F9');
    }

    private function appendRobTable(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 600],
            ['Tanggal', 1300],
            ['No. Bukti', 1300],
            ['Kode Rekening', 1800],
            ['Uraian / Nama Rekening', 4800],
            ['Realisasi', 1700],
            ['Jumlah', 1700],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 600, Jc::CENTER],
            ['${item_tanggal}', 1300, Jc::CENTER],
            ['${item_no_bukti}', 1300, Jc::CENTER],
            ['${item_kode_rekening}', 1800, Jc::CENTER],
            ['${item_uraian}', 4800, Jc::LEFT],
            ['${item_realisasi}', 1700, Jc::END],
            ['${item_jumlah}', 1700, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 600],
            ['', 1300],
            ['', 1300],
            ['', 1800],
            ['TOTAL REALISASI ROB', 4800, Jc::END],
            ['${total_realisasi}', 1700, Jc::END],
            ['${sisa_anggaran}', 1700, Jc::END],
        ], true, 'F1F5F9');
    }

    private function appendRegBody(object $section): void
    {
        $summary = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30]);
        $this->addMetaRow($summary, 'Tanggal Penutupan Kas', '${tanggal_penutupan}');
        $this->addMetaRow($summary, 'Tanggal Penutupan Lalu', '${tanggal_penutupan_lalu}');
        $this->addMetaRow($summary, 'Nama Pemegang Kas', '${nama_pemegang_kas}');
        $this->addMetaRow($summary, 'Jumlah Penerimaan', '${jumlah_penerimaan_rupiah}');
        $this->addMetaRow($summary, 'Jumlah Pengeluaran', '${jumlah_pengeluaran_rupiah}');
        $this->addMetaRow($summary, 'Saldo Buku (A)', '${saldo_buku_rupiah}');
        $this->addMetaRow($summary, 'Saldo Kas Tunai (B)', '${saldo_kas_rupiah}');
        $this->addMetaRow($summary, 'Saldo Bank', '${saldo_bank_rupiah}');
        $this->addMetaRow($summary, 'Total Kas Fisik', '${total_kas_fisik_rupiah}');
        $this->addMetaRow($summary, 'Perbedaan / Selisih Kas', '${selisih_kas_rupiah}');

        $section->addTextBreak(1);
        $this->appendDenominasiTable($section);
        $section->addTextBreak(1);
        $section->addText('Penjelasan Perbedaan: ${penjelasan_selisih}', ['size' => 9.5]);
    }

    private function appendBaBody(object $section): void
    {
        $section->addText(
            'Pada hari ini ${hari_penutupan} tanggal ${tanggal_penutupan}, yang bertanda tangan di bawah ini Kepala Sekolah ${nama_sekolah} (${kepala_sekolah}, NIP. ${nip_kepala_sekolah}) telah melakukan pemeriksaan kas terhadap Bendahara ${sumber_dana} (${bendahara}, NIP. ${nip_bendahara}).',
            ['size' => 10],
            ['spaceAfter' => 120]
        );

        $summary = $section->addTable(['borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 30]);
        $this->addMetaRow($summary, 'Saldo Buku (BKU)', '${saldo_buku_rupiah}');
        $this->addMetaRow($summary, 'Uang Tunai (Kertas + Logam)', '${uang_tunai_rupiah}');
        $this->addMetaRow($summary, 'Saldo Kas di Bank', '${saldo_bank_rupiah}');
        $this->addMetaRow($summary, 'Total Kas Fisik', '${total_kas_fisik_rupiah}');
        $this->addMetaRow($summary, 'Selisih Kas', '${selisih_kas_rupiah}');

        $section->addTextBreak(1);
        $this->appendDenominasiTable($section);
        $section->addTextBreak(1);
        $section->addText('Catatan / Penjelasan: ${penjelasan_selisih}', ['size' => 9.5]);
    }

    /**
     * Starter Word (.docx) khusus Laporan Penutupan Kas Bulanan (LPKB)
     * mengikuti struktur resmi contoh PDF agar mudah dikustom di MS Word.
     */
    private function generateLpkbStarter(string $tempDir): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'orientation' => 'portrait',
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1000,
            'marginRight' => 1000,
        ]);

        // Kop Surat opsional
        $section->addText('${kop_surat}', ['size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 120]);

        // Judul Tengah
        $section->addText('LAPORAN PENUTUPAN KAS BULANAN', ['bold' => true, 'size' => 11.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('BULAN : ${bulan_upper} ${tahun_anggaran}', ['bold' => true, 'size' => 10.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('NOMOR : ${nomor_surat}', ['bold' => true, 'size' => 10.5], ['alignment' => Jc::CENTER, 'spaceAfter' => 220]);

        // Paragraf Pembuka
        $section->addText('${teks_pembuka}', ['size' => 10], ['alignment' => Jc::BOTH, 'spaceAfter' => 220, 'lineHeight' => 1.3]);

        // Kotak Tunggal Berbingkai Luar Tebal untuk Bagian A & B
        $boxTable = $section->addTable([
            'borderTopSize' => 16,
            'borderTopColor' => '000000',
            'borderBottomSize' => 16,
            'borderBottomColor' => '000000',
            'borderLeftSize' => 16,
            'borderLeftColor' => '000000',
            'borderRightSize' => 16,
            'borderRightColor' => '000000',
            'borderInsideHSize' => 0,
            'borderInsideHColor' => 'FFFFFF',
            'borderInsideVSize' => 0,
            'borderInsideVColor' => 'FFFFFF',
            'cellMarginTop' => 70,
            'cellMarginBottom' => 70,
            'cellMarginLeft' => 100,
            'cellMarginRight' => 100,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);

        $addSectionHeader = static function ($table, string $letter, string $title, bool $withTopSpacer = false): void {
            if ($withTopSpacer) {
                $spacer = $table->addRow();
                $spacer->addCell(9600, ['gridSpan' => 5])->addText('', ['size' => 8]);
            }
            $row = $table->addRow();
            $row->addCell(500)->addText($letter, ['bold' => true, 'size' => 10]);
            $row->addCell(9100, ['gridSpan' => 4])->addText($title, ['bold' => true, 'size' => 10]);
        };

        $addItemRow = static function ($table, string $code, string $label, string $amountTag, bool $isTotal = false): void {
            $row = $table->addRow();
            $font = ['size' => 10, 'bold' => $isTotal];
            $totalBorder = $isTotal ? ['borderTopSize' => 12, 'borderTopColor' => '000000'] : [];

            $row->addCell(500)->addText('', $font);
            $row->addCell(800)->addText($code, $font);
            $row->addCell(5900)->addText($label, $font);
            $row->addCell(600, $totalBorder)->addText('Rp', $font);
            $row->addCell(1800, $totalBorder)->addText($amountTag, $font, ['alignment' => Jc::END]);
        };

        $addSectionHeader($boxTable, 'A', 'Kas di Bendahara ${nama_dana_bendahara}');
        $addItemRow($boxTable, 'A.1', 'Saldo awal bulan tanggal ${tanggal_awal_bulan}', '${saldo_awal}');
        $addItemRow($boxTable, 'A.2', 'Jumlah Penerimaan', '${jumlah_penerimaan}');
        $addItemRow($boxTable, 'A.3', 'Jumlah Pengeluaran', '${jumlah_pengeluaran}');
        $addItemRow($boxTable, 'A.4', 'Saldo Akhir bulan tanggal ${tanggal_akhir_bulan}', '${saldo_akhir}', true);

        $addSectionHeader($boxTable, 'B', 'Rekapitulasi Posisi Kas di Bendahara ${nama_dana_bendahara}', true);
        $addItemRow($boxTable, 'B.1', 'Saldo di Kas Tunai', '${saldo_kas_tunai}');
        $addItemRow($boxTable, 'B.2', 'Saldo di Bank', '${saldo_bank}');
        $addItemRow($boxTable, 'B.3', 'Pajak yang belum di setorkan', '${pajak_belum_disetor}');
        $addItemRow($boxTable, 'B.4', 'Saldo Total', '${saldo_total}', true);

        $section->addTextBreak(2);

        // Blok Tanda Tangan 2 Kolom
        $sigTable = $section->addTable([
            'borderSize' => 0,
            'borderColor' => 'FFFFFF',
            'alignment' => JcTable::CENTER,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $sigRow = $sigTable->addRow();
        $left = $sigRow->addCell(5200);
        $left->addText('', ['size' => 10], ['spaceAfter' => 60]);
        $left->addText('Mengetahui', ['size' => 10], ['spaceAfter' => 40]);
        $left->addText('Kepala ${nama_sekolah}', ['size' => 10], ['spaceAfter' => 700]);
        $left->addText('${kepala_sekolah}', ['bold' => true, 'underline' => 'single', 'size' => 10]);
        $left->addText('${nip_kepala_sekolah_lengkap}', ['size' => 9.5]);

        $right = $sigRow->addCell(4800);
        $right->addText('${kabupaten_kota}, ${tanggal_penutupan}', ['size' => 10], ['spaceAfter' => 100]);
        $right->addText('Bendahara ${nama_dana_bendahara}', ['size' => 10], ['spaceAfter' => 700]);
        $right->addText('${bendahara}', ['bold' => true, 'underline' => 'single', 'size' => 10]);
        $right->addText('${nip_bendahara_lengkap}', ['size' => 9.5]);

        $outputPath = $tempDir.DIRECTORY_SEPARATOR.'sample_lpkb_'.Str::uuid().'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($outputPath);

        return $outputPath;
    }

    private function appendDenominasiTable(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 600],
            ['Jenis Uang', 2000],
            ['Pecahan', 2000],
            ['Jumlah', 1600],
            ['Satuan', 1400],
            ['Total Nilai (Rp)', 2400],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 600, Jc::CENTER],
            ['${item_jenis_uang}', 2000, Jc::LEFT],
            ['${item_pecahan_rupiah}', 2000, Jc::END],
            ['${item_jumlah_satuan}', 1600, Jc::CENTER],
            ['${item_satuan}', 1400, Jc::CENTER],
            ['${item_nilai_rupiah}', 2400, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 600],
            ['Sub Jumlah Uang Kertas', 2000, Jc::LEFT],
            ['', 2000],
            ['', 1600],
            ['', 1400],
            ['${total_uang_kertas_rupiah}', 2400, Jc::END],
        ], true, 'F8FAFC');
        $this->addDataRow($table, [
            ['', 600],
            ['Sub Jumlah Uang Logam', 2000, Jc::LEFT],
            ['', 2000],
            ['', 1600],
            ['', 1400],
            ['${total_uang_logam_rupiah}', 2400, Jc::END],
        ], true, 'F8FAFC');
    }

    private function appendRealisasiBody(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $headers = [
            ['No', 450],
            ['Program / 8 SNP', 2600],
        ];
        $rowCells = [
            ['${item_no}', 450, Jc::CENTER],
            ['${item_program_kegiatan}', 2600, Jc::LEFT],
        ];
        $totalCells = [
            ['', 450],
            ['JUMLAH', 2600, Jc::END],
        ];

        for ($i = 1; $i <= 12; $i++) {
            $headers[] = ["K{$i}", 760];
            $rowCells[] = ['${item_komponen_'.$i.'}', 760, Jc::END];
            $totalCells[] = ['${total_komponen_'.$i.'}', 760, Jc::END];
        }

        $headers[] = ['Jumlah', 1100];
        $rowCells[] = ['${item_jumlah}', 1100, Jc::END];
        $totalCells[] = ['${total_penggunaan}', 1100, Jc::END];

        $this->addHeaderRow($table, $headers);
        $this->addDataRow($table, $rowCells);
        $this->addDataRow($table, $totalCells, true, 'F1F5F9');

        $section->addTextBreak(1);
        $section->addText(
            'Saldo Periode Sebelumnya: ${saldo_periode_sebelumnya_rupiah} | Total Penerimaan: ${total_penerimaan_rupiah} | Total Penggunaan: ${total_penggunaan_rupiah} | Saldo Akhir: ${akhir_saldo_rupiah}',
            ['size' => 9]
        );
    }

    private function appendRekRealisasiBody(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 700],
            ['Kelompok Belanja', 3800],
            ['Kode Rekening', 2100],
            ['Realisasi (Rp)', 2200],
            ['Persentase', 1200],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 700, Jc::CENTER],
            ['${item_kategori}', 3800, Jc::LEFT],
            ['${item_kode_kelompok}', 2100, Jc::CENTER],
            ['${item_realisasi_rupiah}', 2200, Jc::END],
            ['${item_persentase}', 1200, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 700],
            ['TOTAL REALISASI (${fase_label})', 3800, Jc::END],
            ['', 2100],
            ['${total_realisasi_rupiah}', 2200, Jc::END],
            ['100,00%', 1200, Jc::END],
        ], true, 'F1F5F9');
    }

    private function appendBhpBhmTable(object $section): void
    {
        $table = $section->addTable($this->borderedTableStyle());
        $this->addHeaderRow($table, [
            ['No', 550],
            ['Tanggal', 1150],
            ['Kode Rek.', 1650],
            ['No. Bukti', 1100],
            ['Nama / Uraian Barang', 4100],
            ['Vol', 750],
            ['Satuan', 950],
            ['Harga Satuan', 1500],
            ['Jumlah', 1550],
        ]);
        $this->addDataRow($table, [
            ['${item_no}', 550, Jc::CENTER],
            ['${item_tanggal}', 1150, Jc::CENTER],
            ['${item_kode_rekening}', 1650, Jc::CENTER],
            ['${item_no_bukti}', 1100, Jc::CENTER],
            ['${item_uraian}', 4100, Jc::LEFT],
            ['${item_volume}', 750, Jc::CENTER],
            ['${item_satuan}', 950, Jc::CENTER],
            ['${item_harga_satuan}', 1500, Jc::END],
            ['${item_jumlah}', 1550, Jc::END],
        ]);
        $this->addDataRow($table, [
            ['', 550],
            ['', 1150],
            ['', 1650],
            ['', 1100],
            ['TOTAL NILAI (${jumlah_item} item)', 4100, Jc::END],
            ['${total_volume}', 750, Jc::CENTER],
            ['', 950],
            ['', 1500],
            ['${total_nilai}', 1550, Jc::END],
        ], true, 'F1F5F9');
    }
}
