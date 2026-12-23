<?php

namespace App\Services\Pbd;

use App\Models\PbdPlan;
use App\Models\PbdReport;

class PbdReportTocBuilder
{
    /**
     * Build ordered, deterministic TOC entries matching the exact sections rendered
     * for the given document type ('pbd', 'rkjm', or 'rkts').
     *
     * @param  array<string, mixed>  $paired
     * @param  array<string, mixed>  $sections
     * @param  array<string, mixed>  $lampiranConfig
     * @return array<int, array{id: string, level: int, label: string, is_front: bool}>
     */
    public function buildEntries(
        PbdPlan $plan,
        PbdReport $report,
        array $paired,
        array $sections,
        string $docType,
        array $lampiranConfig
    ): array {
        $entries = [
            ['id' => 'pengesahan', 'level' => 1, 'label' => 'LEMBAR PENGESAHAN', 'is_front' => true],
            ['id' => 'kata_pengantar', 'level' => 1, 'label' => 'KATA PENGANTAR', 'is_front' => true],
            ['id' => 'daftar_isi', 'level' => 1, 'label' => 'DAFTAR ISI', 'is_front' => true],
            ['id' => 'bab1', 'level' => 1, 'label' => 'BAB I – PENDAHULUAN', 'is_front' => false],
            ['id' => 'bab1_a', 'level' => 2, 'label' => 'A. Latar Belakang', 'is_front' => false],
            ['id' => 'bab1_b', 'level' => 2, 'label' => 'B. Dasar Hukum', 'is_front' => false],
            ['id' => 'bab1_c', 'level' => 2, 'label' => 'C. Tujuan', 'is_front' => false],
            ['id' => 'bab1_d', 'level' => 2, 'label' => 'D. Manfaat', 'is_front' => false],
            ['id' => 'bab1_e', 'level' => 2, 'label' => 'E. Metode dan Sumber Data', 'is_front' => false],
            ['id' => 'bab1_f', 'level' => 2, 'label' => 'F. Profil Singkat Satuan Pendidikan', 'is_front' => false],
        ];

        $y1 = (int) $report->tahun_rkjm_mulai;
        $y4 = (int) $report->tahun_rkjm_selesai;
        $tahun = (int) $plan->tahun_perencanaan;
        $hasIrb = ! empty($paired['rapor']['irb_pairs']);
        $hasSasaran = ! empty($sections['rkjm']['sasaran_empat_tahun']);
        $hasPrograms = ! empty($sections['rkt_programs']['programs']);

        if ($docType === PbdReport::DOC_RKJM) {
            $entries[] = ['id' => 'bab2', 'level' => 1, 'label' => 'BAB II – ANALISIS KONDISI SEKOLAH DAN SWOT', 'is_front' => false];
            $entries[] = ['id' => 'bab2_a', 'level' => 2, 'label' => 'A. Ringkasan Capaian Indikator Utama', 'is_front' => false];
            $entries[] = ['id' => 'bab2_b', 'level' => 2, 'label' => 'B. Analisis per Indikator Utama', 'is_front' => false];
            $entries[] = ['id' => 'bab2_c', 'level' => 2, 'label' => 'C. Penetapan Prioritas Pembenahan', 'is_front' => false];
            $entries[] = ['id' => 'bab2_swot', 'level' => 2, 'label' => 'D. Analisis Lingkungan Strategis (SWOT)', 'is_front' => false];

            $entries[] = ['id' => 'bab3', 'level' => 1, 'label' => "BAB III – VISI, MISI, TUJUAN, DAN SASARAN {$y1}–{$y4}", 'is_front' => false];
            $entries[] = ['id' => 'bab3_a', 'level' => 2, 'label' => 'A. Visi', 'is_front' => false];
            $entries[] = ['id' => 'bab3_b', 'level' => 2, 'label' => 'B. Misi', 'is_front' => false];
            $entries[] = ['id' => 'bab3_c', 'level' => 2, 'label' => 'C. Tujuan Empat Tahun', 'is_front' => false];
            if ($hasSasaran) {
                $entries[] = ['id' => 'bab3_e', 'level' => 2, 'label' => "D. Sasaran dan Indikator Kinerja {$y1}–{$y4}", 'is_front' => false];
            }

            $entries[] = ['id' => 'bab4', 'level' => 1, 'label' => "BAB IV – PETA JALAN PROGRAM DAN ARAH ANGGARAN {$y1}–{$y4}", 'is_front' => false];
            $entries[] = ['id' => 'bab4_peta', 'level' => 2, 'label' => 'A. Peta Jalan Program', 'is_front' => false];
            $entries[] = ['id' => 'bab4_arah', 'level' => 2, 'label' => 'B. Arah Anggaran Jangka Menengah', 'is_front' => false];

            $entries[] = ['id' => 'bab5', 'level' => 1, 'label' => 'BAB V – RENCANA MONITORING, EVALUASI, DAN MANAJEMEN RISIKO', 'is_front' => false];
            $entries[] = ['id' => 'bab5_a', 'level' => 2, 'label' => 'A. Tujuan dan Mekanisme', 'is_front' => false];
            $entries[] = ['id' => 'bab5_b', 'level' => 2, 'label' => 'B. Susunan Tim Monitoring dan Evaluasi', 'is_front' => false];
            $entries[] = ['id' => 'bab5_c', 'level' => 2, 'label' => 'C. Jadwal Monitoring dan Evaluasi', 'is_front' => false];
            $entries[] = ['id' => 'bab5_d', 'level' => 2, 'label' => 'D. Manajemen Risiko', 'is_front' => false];

            $entries[] = ['id' => 'bab6', 'level' => 1, 'label' => 'BAB VI – PENUTUP', 'is_front' => false];
            $entries[] = ['id' => 'bab6_a', 'level' => 2, 'label' => 'A. Kesimpulan', 'is_front' => false];
            $entries[] = ['id' => 'bab6_b', 'level' => 2, 'label' => 'B. Rekomendasi', 'is_front' => false];
            $entries[] = ['id' => 'bab6_c', 'level' => 2, 'label' => 'C. Penutup', 'is_front' => false];

            return $entries;
        }

        if ($docType === PbdReport::DOC_RKTS) {
            $entries[] = ['id' => 'bab2', 'level' => 1, 'label' => 'BAB II – RINGKASAN PRIORITAS PBD DAN IRB', 'is_front' => false];
            $entries[] = ['id' => 'bab2_c', 'level' => 2, 'label' => 'A. Penetapan Prioritas Pembenahan', 'is_front' => false];
            if ($hasIrb) {
                $entries[] = ['id' => 'bab2_d', 'level' => 2, 'label' => 'B. Tabel Identifikasi, Refleksi, dan Benahi (IRB)', 'is_front' => false];
            }

            $entries[] = ['id' => 'bab3', 'level' => 1, 'label' => "BAB III – RENCANA KERJA TAHUNAN (RKTS/RKT) {$tahun}", 'is_front' => false];
            $entries[] = ['id' => 'bab4_a', 'level' => 2, 'label' => 'A. Prinsip Penyusunan', 'is_front' => false];
            $entries[] = ['id' => 'bab4_b', 'level' => 2, 'label' => "B. Matriks Rencana Kerja Tahunan {$tahun}", 'is_front' => false];
            $entries[] = ['id' => 'bab4_c', 'level' => 2, 'label' => 'C. Lembar Program Kegiatan', 'is_front' => false];

            $entries[] = ['id' => 'bab4', 'level' => 1, 'label' => "BAB IV – RANCANGAN RKAS DAN KALENDER KEGIATAN {$tahun}", 'is_front' => false];
            $entries[] = ['id' => 'bab4_d', 'level' => 2, 'label' => "A. Rancangan RKAS Tahun Anggaran {$tahun}", 'is_front' => false];
            $entries[] = ['id' => 'bab4_e', 'level' => 2, 'label' => 'B. Rekapitulasi dan Uji Batas Komponen Dana BOSP', 'is_front' => false];
            $entries[] = ['id' => 'bab4_f', 'level' => 2, 'label' => 'C. Perkiraan Kebutuhan Kas per Bulan', 'is_front' => false];
            $entries[] = ['id' => 'bab4_g', 'level' => 2, 'label' => "D. Kalender Kegiatan RKTS/RKT {$tahun}", 'is_front' => false];

            $entries[] = ['id' => 'bab5', 'level' => 1, 'label' => 'BAB V – RENCANA MONITORING, EVALUASI, DAN AKTUALISASI', 'is_front' => false];
            $entries[] = ['id' => 'bab5_a', 'level' => 2, 'label' => 'A. Tujuan dan Mekanisme', 'is_front' => false];
            $entries[] = ['id' => 'bab5_b', 'level' => 2, 'label' => 'B. Susunan Tim Monitoring dan Evaluasi', 'is_front' => false];
            $entries[] = ['id' => 'bab5_c', 'level' => 2, 'label' => 'C. Jadwal Monitoring dan Evaluasi', 'is_front' => false];
            $entries[] = ['id' => 'bab5_d', 'level' => 2, 'label' => 'D. Manajemen Risiko', 'is_front' => false];
            if ($hasPrograms) {
                $entries[] = ['id' => 'bab5_e', 'level' => 2, 'label' => 'E. Format Aktualisasi dan Dokumentasi Pelaksanaan', 'is_front' => false];
            }

            $entries[] = ['id' => 'bab6', 'level' => 1, 'label' => 'BAB VI – PENUTUP', 'is_front' => false];
            $entries[] = ['id' => 'bab6_a', 'level' => 2, 'label' => 'A. Kesimpulan', 'is_front' => false];
            $entries[] = ['id' => 'bab6_b', 'level' => 2, 'label' => 'B. Rekomendasi', 'is_front' => false];
            $entries[] = ['id' => 'bab6_c', 'level' => 2, 'label' => 'C. Penutup', 'is_front' => false];

            return $entries;
        }

        // Default: PBD full report
        $entries[] = ['id' => 'bab2', 'level' => 1, 'label' => 'BAB II – ANALISIS RAPOR PENDIDIKAN DAN IRB', 'is_front' => false];
        $entries[] = ['id' => 'bab2_a', 'level' => 2, 'label' => 'A. Ringkasan Capaian Indikator Utama', 'is_front' => false];
        $entries[] = ['id' => 'bab2_b', 'level' => 2, 'label' => 'B. Analisis per Indikator Utama', 'is_front' => false];
        $entries[] = ['id' => 'bab2_c', 'level' => 2, 'label' => 'C. Penetapan Prioritas Pembenahan', 'is_front' => false];
        if ($hasIrb) {
            $entries[] = ['id' => 'bab2_d', 'level' => 2, 'label' => 'D. Tabel Identifikasi, Refleksi, dan Benahi (IRB)', 'is_front' => false];
        }

        $entries[] = ['id' => 'bab3', 'level' => 1, 'label' => "BAB III – RENCANA KERJA JANGKA MENENGAH (RKJM) {$y1}–{$y4}", 'is_front' => false];
        $entries[] = ['id' => 'bab3_a', 'level' => 2, 'label' => 'A. Visi', 'is_front' => false];
        $entries[] = ['id' => 'bab3_b', 'level' => 2, 'label' => 'B. Misi', 'is_front' => false];
        $entries[] = ['id' => 'bab3_c', 'level' => 2, 'label' => 'C. Tujuan Empat Tahun', 'is_front' => false];
        $entries[] = ['id' => 'bab3_d', 'level' => 2, 'label' => 'D. Analisis Lingkungan Strategis (SWOT)', 'is_front' => false];
        $petaLetter = $hasSasaran ? 'F' : 'E';
        $arahLetter = $hasSasaran ? 'G' : 'F';
        if ($hasSasaran) {
            $entries[] = ['id' => 'bab3_e', 'level' => 2, 'label' => "E. Sasaran dan Indikator Kinerja {$y1}–{$y4}", 'is_front' => false];
        }
        $entries[] = ['id' => 'bab3_f', 'level' => 2, 'label' => "{$petaLetter}. Peta Jalan Program", 'is_front' => false];
        $entries[] = ['id' => 'bab3_g', 'level' => 2, 'label' => "{$arahLetter}. Arah Anggaran Jangka Menengah", 'is_front' => false];

        $entries[] = ['id' => 'bab4', 'level' => 1, 'label' => "BAB IV – RENCANA KERJA TAHUNAN (RKTS/RKT) DAN RKAS {$tahun}", 'is_front' => false];
        $entries[] = ['id' => 'bab4_a', 'level' => 2, 'label' => 'A. Prinsip Penyusunan', 'is_front' => false];
        $entries[] = ['id' => 'bab4_b', 'level' => 2, 'label' => "B. Matriks Rencana Kerja Tahunan {$tahun}", 'is_front' => false];
        $entries[] = ['id' => 'bab4_c', 'level' => 2, 'label' => 'C. Lembar Program Kegiatan', 'is_front' => false];
        $entries[] = ['id' => 'bab4_d', 'level' => 2, 'label' => "D. Rancangan RKAS Tahun Anggaran {$tahun}", 'is_front' => false];
        $entries[] = ['id' => 'bab4_e', 'level' => 2, 'label' => 'E. Rekapitulasi dan Uji Batas Komponen Dana BOSP', 'is_front' => false];
        $entries[] = ['id' => 'bab4_f', 'level' => 2, 'label' => 'F. Perkiraan Kebutuhan Kas per Bulan', 'is_front' => false];
        $entries[] = ['id' => 'bab4_g', 'level' => 2, 'label' => "G. Kalender Kegiatan RKTS/RKT {$tahun}", 'is_front' => false];

        $entries[] = ['id' => 'bab5', 'level' => 1, 'label' => 'BAB V – RENCANA MONITORING, EVALUASI, DAN AKTUALISASI', 'is_front' => false];
        $entries[] = ['id' => 'bab5_a', 'level' => 2, 'label' => 'A. Tujuan dan Mekanisme', 'is_front' => false];
        $entries[] = ['id' => 'bab5_b', 'level' => 2, 'label' => 'B. Susunan Tim Monitoring dan Evaluasi', 'is_front' => false];
        $entries[] = ['id' => 'bab5_c', 'level' => 2, 'label' => 'C. Jadwal Monitoring dan Evaluasi', 'is_front' => false];
        $entries[] = ['id' => 'bab5_d', 'level' => 2, 'label' => 'D. Manajemen Risiko', 'is_front' => false];
        if ($hasPrograms) {
            $entries[] = ['id' => 'bab5_e', 'level' => 2, 'label' => 'E. Format Aktualisasi dan Dokumentasi Pelaksanaan', 'is_front' => false];
        }

        $entries[] = ['id' => 'bab6', 'level' => 1, 'label' => 'BAB VI – PENUTUP', 'is_front' => false];
        $entries[] = ['id' => 'bab6_a', 'level' => 2, 'label' => 'A. Kesimpulan', 'is_front' => false];
        $entries[] = ['id' => 'bab6_b', 'level' => 2, 'label' => 'B. Rekomendasi', 'is_front' => false];
        $entries[] = ['id' => 'bab6_c', 'level' => 2, 'label' => 'C. Penutup', 'is_front' => false];

        if (! empty($lampiranConfig['lampiran_1'])) {
            $entries[] = ['id' => 'lampiran_1', 'level' => 1, 'label' => "LAMPIRAN 1 – DATA LENGKAP RAPOR PENDIDIKAN {$plan->tahun_rapor}", 'is_front' => false];
        }
        if (! empty($lampiranConfig['lampiran_2'])) {
            $entries[] = ['id' => 'lampiran_2', 'level' => 1, 'label' => 'LAMPIRAN 2 – REKOMENDASI KESELURUHAN PBD', 'is_front' => false];
        }
        if (! empty($lampiranConfig['lampiran_3'])) {
            $entries[] = ['id' => 'lampiran_3', 'level' => 1, 'label' => 'LAMPIRAN 3 – LEMBAR KERJA RKJP', 'is_front' => false];
        }
        if (! empty($lampiranConfig['lampiran_4'])) {
            $entries[] = ['id' => 'lampiran_4', 'level' => 1, 'label' => 'LAMPIRAN 4 – LEMBAR KERJA RANCANGAN ARKAS', 'is_front' => false];
        }
        if (! empty($lampiranConfig['lampiran_5'])) {
            $entries[] = ['id' => 'lampiran_5', 'level' => 1, 'label' => 'LAMPIRAN 5 – INSTRUMEN REFLEKSI DAN PENGUMPULAN DATA', 'is_front' => false];
            $entries[] = ['id' => 'lampiran_5_a', 'level' => 2, 'label' => 'A. Angket Refleksi Murid (Anonim)', 'is_front' => false];
            $entries[] = ['id' => 'lampiran_5_b', 'level' => 2, 'label' => 'B. Angket Refleksi Pendidik', 'is_front' => false];
            $entries[] = ['id' => 'lampiran_5_c', 'level' => 2, 'label' => 'C. Daftar Hadir Rapat Penyusunan PBD', 'is_front' => false];
        }
        if (! empty($lampiranConfig['lampiran_6'])) {
            $entries[] = ['id' => 'lampiran_6', 'level' => 1, 'label' => 'LAMPIRAN 6 – BERITA ACARA PENYUSUNAN PBD', 'is_front' => false];
        }

        return $entries;
    }

    /**
     * Convert a positive integer to lowercase Roman numerals (1 => 'i', 2 => 'ii', ...).
     */
    public function toRoman(int $number): string
    {
        if ($number <= 0) {
            return 'i';
        }

        $map = [
            1000 => 'm', 900 => 'cm', 500 => 'd', 400 => 'cd',
            100 => 'c', 90 => 'xc', 50 => 'l', 40 => 'xl',
            10 => 'x', 9 => 'ix', 5 => 'v', 4 => 'iv', 1 => 'i',
        ];
        $result = '';
        foreach ($map as $value => $symbol) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }

    /**
     * Format physical PDF page numbers (1-indexed including cover) into formal labels:
     * lowercase Roman starting at Page 2 (i, ii, iii, ...) before BAB I, and Arabic (1, 2, 3, ...) from BAB I onward.
     *
     * @param  array<string, int>  $physicalPages
     * @return array<string, string>
     */
    public function formatPageMap(array $physicalPages, int $bab1PhysicalPage): array
    {
        $formatted = [];
        foreach ($physicalPages as $id => $physicalPage) {
            $page = (int) $physicalPage;
            $formatted[$id] = $page < $bab1PhysicalPage
                ? $this->toRoman(max(1, $page - 1))
                : (string) ($page - $bab1PhysicalPage + 1);
        }

        return $formatted;
    }
}
