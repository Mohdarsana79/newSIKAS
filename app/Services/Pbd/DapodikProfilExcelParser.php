<?php

namespace App\Services\Pbd;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DapodikProfilExcelParser
{
    /**
     * Parse 7-sheet Excel export "Profil Sekolah" from Dapodik.
     *
     * @return array<string, mixed>
     */
    public function parse(string $filePath): array
    {
        if (! is_file($filePath)) {
            throw new InvalidArgumentException('File Excel Profil Sekolah Dapodik tidak ditemukan.');
        }

        try {
            $spreadsheet = IOFactory::load($filePath);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Gagal membaca file Excel Dapodik: '.$e->getMessage(), 0, $e);
        }

        $profilSheet = $this->findSheet($spreadsheet, ['PROFIL']);
        $ptkSheet = $this->findSheet($spreadsheet, ['PTK']);
        $pdSheet = $this->findSheet($spreadsheet, ['PESERTA DIDIK']);
        $rombelSheet = $this->findSheet($spreadsheet, ['ROMBONGAN BELAJAR']) ?? $this->findSheet($spreadsheet, ['ROMBEL']);
        $prasaranaSheet = $this->findSheet($spreadsheet, ['PRASARANA']);
        $saranaSheet = $this->findSheet($spreadsheet, ['SARANA'], ['PRASARANA']);
        $blockgrantSheet = $this->findSheet($spreadsheet, ['BLOCKGRANT']) ?? $this->findSheet($spreadsheet, ['BANTUAN']);

        if (! $profilSheet && ! $ptkSheet && ! $pdSheet) {
            throw new InvalidArgumentException(
                'Format Excel tidak dikenali sebagai Profil Sekolah Dapodik (sheet Profil, PTK, atau Peserta Didik tidak ditemukan).'
            );
        }

        if (! $profilSheet) {
            $profilSheet = $spreadsheet->getSheet(0);
        }

        $downloadedAt = $this->extractDownloadTimestamp([$ptkSheet, $pdSheet, $rombelSheet, $prasaranaSheet, $saranaSheet, $blockgrantSheet]);
        $profil = $this->parseProfilSheet($profilSheet);
        $ptkData = $ptkSheet ? $this->parsePtkSheet($ptkSheet) : ['items' => [], 'summary' => $this->emptyPtkSummary()];
        $pdData = $pdSheet ? $this->parsePesertaDidikSheet($pdSheet) : $this->emptyPesertaDidikData();
        $rombelData = $rombelSheet ? $this->parseRombelSheet($rombelSheet) : ['items' => [], 'kurikulum_utama' => '', 'total_rombel' => 0, 'total_siswa' => 0];
        $prasaranaData = $prasaranaSheet ? $this->parsePrasaranaSheet($prasaranaSheet) : ['items' => [], 'groups' => $this->emptyPrasaranaGroups()];
        $saranaData = $saranaSheet ? $this->parseSaranaSheet($saranaSheet) : $this->emptySaranaData();
        $blockgrants = $blockgrantSheet ? $this->parseBlockgrantSheet($blockgrantSheet) : [];

        $result = [
            'downloaded_at' => $downloadedAt,
            'identitas' => $profil['identitas'],
            'pelengkap' => $profil['pelengkap'],
            'kontak' => $profil['kontak'],
            'periodik' => $profil['periodik'],
            'sanitasi' => $profil['sanitasi'],
            'ptk' => $ptkData['items'],
            'ptk_summary' => $ptkData['summary'],
            'peserta_didik' => $pdData,
            'rombels' => $rombelData['items'],
            'rombel_summary' => [
                'kurikulum_utama' => $rombelData['kurikulum_utama'],
                'total_rombel' => $rombelData['total_rombel'],
                'total_siswa' => $rombelData['total_siswa'],
            ],
            'prasarana' => $prasaranaData['items'],
            'prasarana_groups' => $prasaranaData['groups'],
            'sarana_summary' => $saranaData,
            'blockgrants' => $blockgrants,
            'validation_notes' => [],
        ];

        $result['validation_notes'] = $this->detectValidationNotes($result);

        return $result;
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
     * @param  array<int, ?Worksheet>  $sheets
     */
    private function extractDownloadTimestamp(array $sheets): ?string
    {
        foreach ($sheets as $sheet) {
            if (! $sheet) {
                continue;
            }
            $maxRow = min(8, $sheet->getHighestRow());
            for ($r = 1; $r <= $maxRow; $r++) {
                $val = $this->cellText($sheet, "A{$r}");
                if (preg_match('/Tanggal\s+Unduh\s*:\s*(.+)$/i', $val, $m)) {
                    return trim($m[1]);
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function parseProfilSheet(Worksheet $sheet): array
    {
        $identitas = [
            'nama_sekolah' => '',
            'npsn' => '',
            'jenjang' => '',
            'status' => '',
            'alamat' => '',
            'rt' => '',
            'rw' => '',
            'kode_pos' => '',
            'kelurahan' => '',
            'kecamatan' => '',
            'kabupaten_kota' => '',
            'provinsi' => '',
            'negara' => 'Indonesia',
            'lintang' => '',
            'bujur' => '',
        ];

        $pelengkap = [
            'sk_pendirian' => '',
            'tanggal_sk_pendirian' => '',
            'status_kepemilikan' => '',
            'sk_izin_operasional' => '',
            'tanggal_sk_izin_operasional' => '',
            'kebutuhan_khusus' => '',
            'nomor_rekening' => '',
            'nama_bank' => '',
            'cabang_bank' => '',
            'rekening_atas_nama' => '',
            'mbs' => '',
            'nama_wajib_pajak' => '',
            'npwp' => '',
        ];

        $kontak = [
            'nomor_telepon' => '',
            'nomor_fax' => '',
            'email' => '',
            'website' => '',
        ];

        $periodik = [
            'waktu_penyelenggaraan' => '',
            'bersedia_bos' => '',
            'sertifikasi_iso' => '',
            'sumber_listrik' => '',
            'daya_listrik' => '',
            'akses_internet' => '',
        ];

        $sanitasi = [
            'sumber_air' => '',
            'sumber_air_minum' => '',
            'kecukupan_air_bersih' => '',
            'jamban_disabilitas' => '',
            'tipe_jamban' => '',
            'pembalut_cadangan' => '',
            'cuci_tangan_hari' => '',
            'tempat_cuci_tangan' => 0,
            'tempat_cuci_tangan_rusak' => 0,
            'sabun_air_mengalir' => '',
            'saluran_limbah' => '',
            'kuras_tangki_septik' => '',
            'kemitraan' => [],
            'jamban_dapat_digunakan' => ['laki_laki' => 0, 'perempuan' => 0, 'bersama' => 0, 'total' => 0],
            'jamban_tidak_dapat_digunakan' => ['laki_laki' => 0, 'perempuan' => 0, 'bersama' => 0, 'total' => 0],
        ];

        $highestRow = $sheet->getHighestRow();
        $inKemitraan = false;

        for ($r = 1; $r <= $highestRow; $r++) {
            $label = strtolower(trim($this->cellText($sheet, "B{$r}")));
            $valD = $this->cellText($sheet, "D{$r}");
            $valE = $this->cellText($sheet, "E{$r}");
            $valF = $this->cellText($sheet, "F{$r}");
            $valG = $this->cellText($sheet, "G{$r}");
            $valH = $this->cellText($sheet, "H{$r}");

            if ($inKemitraan) {
                if (str_contains($valE, 'Ada,') || str_contains($label, 'jamban dapat')) {
                    if (str_contains($valE, 'Ada,')) {
                        if (trim($valD) !== '' && (str_contains($valD, '✓') || str_contains(strtolower($valD), 'v') || strtolower($valD) === 'ya')) {
                            $sanitasi['kemitraan'][] = $valE;
                        }

                        continue;
                    }
                    $inKemitraan = false;
                } else {
                    $inKemitraan = false;
                }
            }

            if ($label === '') {
                continue;
            }

            match (true) {
                $label === 'nama sekolah' => $identitas['nama_sekolah'] = $valD,
                $label === 'npsn' => $identitas['npsn'] = $valD,
                str_contains($label, 'jenjang pendidikan') => $identitas['jenjang'] = $valD,
                $label === 'status sekolah' => $identitas['status'] = $valD,
                $label === 'alamat sekolah' => $identitas['alamat'] = $valD,
                str_contains($label, 'rt / rw') || $label === 'rt/rw' => (function () use (&$identitas, $valD, $valF) {
                    $identitas['rt'] = $valD;
                    $identitas['rw'] = $valF;
                })(),
                $label === 'kode pos' => $identitas['kode_pos'] = $valD,
                $label === 'kelurahan' || $label === 'kelurahan/desa' => $identitas['kelurahan'] = $valD,
                $label === 'kecamatan' => $identitas['kecamatan'] = $valD,
                str_contains($label, 'kabupaten') => $identitas['kabupaten_kota'] = $valD,
                $label === 'provinsi' => $identitas['provinsi'] = $valD,
                $label === 'negara' => $identitas['negara'] = $valD !== '' ? $valD : 'Indonesia',
                str_contains($label, 'posisi geografis') => (function () use (&$identitas, $sheet, $r, $valD, $valG) {
                    $nextD = $this->cellText($sheet, 'D'.($r + 1));
                    $nextG = $this->cellText($sheet, 'G'.($r + 1));
                    if (stripos($valG, 'bujur') !== false) {
                        $identitas['bujur'] = $valD;
                        $identitas['lintang'] = $nextD;
                    } else {
                        $identitas['lintang'] = $valD;
                        $identitas['bujur'] = $nextD ?: $nextG;
                    }
                })(),
                str_contains($label, 'sk pendirian') => $pelengkap['sk_pendirian'] = $valD,
                str_contains($label, 'tanggal sk pendirian') => $pelengkap['tanggal_sk_pendirian'] = $valD,
                str_contains($label, 'status kepemilikan') => $pelengkap['status_kepemilikan'] = $valD,
                str_contains($label, 'sk izin operasional') => $pelengkap['sk_izin_operasional'] = $valD,
                str_contains($label, 'tgl sk izin operasional') || str_contains($label, 'tanggal sk izin operasional') => $pelengkap['tanggal_sk_izin_operasional'] = $valD,
                str_contains($label, 'kebutuhan khusus') => $pelengkap['kebutuhan_khusus'] = $valD,
                str_contains($label, 'nomor rekening') => $pelengkap['nomor_rekening'] = $valD,
                $label === 'nama bank' => $pelengkap['nama_bank'] = $valD,
                str_contains($label, 'cabang kcp') => $pelengkap['cabang_bank'] = $valD,
                str_contains($label, 'rekening atas nama') => $pelengkap['rekening_atas_nama'] = $valD,
                $label === 'mbs' => $pelengkap['mbs'] = $valD,
                str_contains($label, 'nama wajib pajak') => $pelengkap['nama_wajib_pajak'] = $valD,
                $label === 'npwp' => $pelengkap['npwp'] = $valD,
                str_contains($label, 'nomor telepon') => $kontak['nomor_telepon'] = $valD,
                str_contains($label, 'nomor fax') => $kontak['nomor_fax'] = $valD,
                $label === 'email' => $kontak['email'] = $valD,
                $label === 'website' => $kontak['website'] = $valD,
                str_contains($label, 'waktu penyelenggaraan') => $periodik['waktu_penyelenggaraan'] = $valD,
                str_contains($label, 'bersedia menerima bos') => $periodik['bersedia_bos'] = $valD,
                str_contains($label, 'sertifikasi iso') => $periodik['sertifikasi_iso'] = $valD,
                str_contains($label, 'sumber listrik') => $periodik['sumber_listrik'] = $valD,
                str_contains($label, 'daya listrik') => $periodik['daya_listrik'] = $valD,
                str_contains($label, 'akses internet') => $periodik['akses_internet'] = $valD,
                $label === 'sumber air' => $sanitasi['sumber_air'] = $valD,
                $label === 'sumber air minum' => $sanitasi['sumber_air_minum'] = $valD,
                str_contains($label, 'kecukupan air bersih') => $sanitasi['kecukupan_air_bersih'] = $valD,
                str_contains($label, 'jamban yang dilengkapi') => $sanitasi['jamban_disabilitas'] = $valD,
                $label === 'tipe jamban' => $sanitasi['tipe_jamban'] = $valD,
                str_contains($label, 'pembalut cadangan') => $sanitasi['pembalut_cadangan'] = $valD,
                str_contains($label, 'cuci tangan berkelompok') => $sanitasi['cuci_tangan_hari'] = $valD,
                $label === 'jumlah tempat cuci tangan' => $sanitasi['tempat_cuci_tangan'] = $this->parseInt($valD),
                str_contains($label, 'tempat cuci tangan rusak') => $sanitasi['tempat_cuci_tangan_rusak'] = $this->parseInt($valD),
                str_contains($label, 'sabun dan air mengalir') => $sanitasi['sabun_air_mengalir'] = $valD,
                str_contains($label, 'saluran pembuangan air limbah') => $sanitasi['saluran_limbah'] = $valD,
                str_contains($label, 'menguras tangki septik') => $sanitasi['kuras_tangki_septik'] = $valD,
                str_contains($label, 'kemitraan dengan pihak luar') => (function () use (&$sanitasi, &$inKemitraan, $valD, $valE) {
                    $inKemitraan = true;
                    if (str_contains($valE, 'Ada,') && trim($valD) !== '' && (str_contains($valD, '✓') || str_contains(strtolower($valD), 'v') || strtolower($valD) === 'ya')) {
                        $sanitasi['kemitraan'][] = $valE;
                    }
                })(),
                str_contains($label, 'jumlah jamban dapat digunakan') => (function () use (&$sanitasi, $sheet, $r) {
                    $l = $this->parseInt($this->cellText($sheet, 'D'.($r + 1)));
                    $p = $this->parseInt($this->cellText($sheet, 'F'.($r + 1)));
                    $b = $this->parseInt($this->cellText($sheet, 'H'.($r + 1)));
                    $sanitasi['jamban_dapat_digunakan'] = ['laki_laki' => $l, 'perempuan' => $p, 'bersama' => $b, 'total' => $l + $p + $b];
                })(),
                str_contains($label, 'jumlah jamban tidak dapat digunakan') => (function () use (&$sanitasi, $sheet, $r) {
                    $l = $this->parseInt($this->cellText($sheet, 'D'.($r + 1)));
                    $p = $this->parseInt($this->cellText($sheet, 'F'.($r + 1)));
                    $b = $this->parseInt($this->cellText($sheet, 'H'.($r + 1)));
                    $sanitasi['jamban_tidak_dapat_digunakan'] = ['laki_laki' => $l, 'perempuan' => $p, 'bersama' => $b, 'total' => $l + $p + $b];
                })(),
                default => null,
            };
        }

        // Preserve non-empty sanitation kemitraan duplicates
        $sanitasi['kemitraan'] = array_values(array_unique($sanitasi['kemitraan']));

        return [
            'identitas' => $identitas,
            'pelengkap' => $pelengkap,
            'kontak' => $kontak,
            'periodik' => $periodik,
            'sanitasi' => $sanitasi,
        ];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function parsePtkSheet(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $headerRow = null;
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            $rowText = strtolower($this->cellText($sheet, "B{$r}").' '.$this->cellText($sheet, "H{$r}").' '.$this->cellText($sheet, "I{$r}"));
            if (str_contains($rowText, 'nama') && (str_contains($rowText, 'kepegawaian') || str_contains($rowText, 'jenis ptk'))) {
                $headerRow = $r;
                break;
            }
        }

        if (! $headerRow) {
            return ['items' => [], 'summary' => $this->emptyPtkSummary()];
        }

        // Check if subheader row exists right below (merged A:I, Keterangan split J:V)
        $subRow = $headerRow + 1;
        $subText = strtolower($this->cellText($sheet, "J{$subRow}").' '.$this->cellText($sheet, "L{$subRow}"));
        $dataStart = (str_contains($subText, 'gelar') || str_contains($subText, 'jenjang')) ? $headerRow + 2 : $headerRow + 1;

        $items = [];
        $byStatus = [];
        $s1Plus = 0;
        $hasAdmin = false;
        $hasPustakawan = false;
        $hasLaboran = false;
        $kepalaSekolah = null;

        for ($r = $dataStart; $r <= $highestRow; $r++) {
            $nama = $this->cellText($sheet, "B{$r}");
            if ($nama === '') {
                continue;
            }

            $gelarDepan = trim($this->cleanPlaceholderDash($this->cellText($sheet, "J{$r}")));
            $gelarBelakang = trim($this->cleanPlaceholderDash($this->cellText($sheet, "K{$r}")));
            $namaLengkap = trim(($gelarDepan !== '' ? "{$gelarDepan} " : '').$nama.($gelarBelakang !== '' ? ", {$gelarBelakang}" : ''));
            $status = $this->cellText($sheet, "H{$r}");
            $jenisPtk = $this->cellText($sheet, "I{$r}");
            $jenjang = $this->cellText($sheet, "L{$r}");
            $tugasTambahan = $this->cellText($sheet, "P{$r}");
            $jabatanPtk = $this->cellText($sheet, "X{$r}");

            $row = [
                'nama' => $nama,
                'nama_lengkap' => $namaLengkap,
                'nuptk' => $this->cellText($sheet, "C{$r}"),
                'jk' => $this->cellText($sheet, "D{$r}"),
                'nip' => $this->cellText($sheet, "G{$r}"),
                'status_kepegawaian' => $status,
                'jenis_ptk' => $jenisPtk,
                'gelar_depan' => $gelarDepan,
                'gelar_belakang' => $gelarBelakang,
                'jenjang' => $jenjang,
                'jurusan' => $this->cellText($sheet, "M{$r}"),
                'sertifikasi' => $this->cellText($sheet, "N{$r}"),
                'tugas_tambahan' => $tugasTambahan,
                'mengajar' => $this->cellText($sheet, "Q{$r}"),
                'total_jjm' => $this->parseInt($this->cellText($sheet, "T{$r}")),
                'jabatan_ptk' => $jabatanPtk,
            ];

            $items[] = $row;

            $statusKey = $status !== '' ? $status : 'Lainnya';
            $byStatus[$statusKey] = ($byStatus[$statusKey] ?? 0) + 1;

            if (preg_match('/^(S1|D4|S2|S3)/i', trim($jenjang))) {
                $s1Plus++;
            }

            $roleBlob = strtolower("{$jenisPtk} {$jabatanPtk}");
            if (str_contains($roleBlob, 'tenaga administrasi') || str_contains($roleBlob, 'tata usaha') || str_contains($roleBlob, 'operator')) {
                $hasAdmin = true;
            }
            if (str_contains($roleBlob, 'pustakawan') || str_contains($roleBlob, 'tenaga perpustakaan')) {
                $hasPustakawan = true;
            }
            if (str_contains($roleBlob, 'laboran') || str_contains($roleBlob, 'tenaga laboratorium')) {
                $hasLaboran = true;
            }

            if (
                ! $kepalaSekolah
                && (str_contains(strtolower($jenisPtk), 'kepala sekolah') || str_contains(strtolower($tugasTambahan), 'kepala sekolah') || str_contains(strtolower($jabatanPtk), 'kepala sekolah'))
            ) {
                $kepalaSekolah = [
                    'nama' => $nama,
                    'nama_lengkap' => $namaLengkap,
                    'nip' => $row['nip'],
                    'nuptk' => $row['nuptk'],
                ];
            }
        }

        return [
            'items' => $items,
            'summary' => [
                'total' => count($items),
                'kepala_sekolah' => $kepalaSekolah,
                'by_status' => $byStatus,
                'kualifikasi_s1_plus' => $s1Plus,
                'has_tenaga_admin' => $hasAdmin,
                'has_pustakawan' => $hasPustakawan,
                'has_laboran' => $hasLaboran,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parsePesertaDidikSheet(Worksheet $sheet): array
    {
        $data = $this->emptyPesertaDidikData();
        $highestRow = $sheet->getHighestRow();

        // 1. Jenis kelamin (cols A:C)
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            if (str_contains(strtolower($this->cellText($sheet, "A{$r}")), 'laki-laki') && str_contains(strtolower($this->cellText($sheet, "B{$r}")), 'perempuan')) {
                $l = $this->parseInt($this->cellText($sheet, 'A'.($r + 1)));
                $p = $this->parseInt($this->cellText($sheet, 'B'.($r + 1)));
                $t = $this->parseInt($this->cellText($sheet, 'C'.($r + 1)));
                $data['jenis_kelamin'] = ['l' => $l, 'p' => $p, 'total' => $t > 0 ? $t : ($l + $p)];
                break;
            }
        }

        // 2. Usia & 3. Agama (cols A:D)
        $modeLeft = null;
        for ($r = 1; $r <= $highestRow; $r++) {
            $colA = strtolower($this->cellText($sheet, "A{$r}"));
            if (str_contains($colA, 'berdasarkan usia')) {
                $modeLeft = 'usia';

                continue;
            }
            if (str_contains($colA, 'berdasarkan agama')) {
                $modeLeft = 'agama';

                continue;
            }
            if ($colA === '' || $colA === 'usia' || $colA === 'agama') {
                continue;
            }
            if ($colA === 'total') {
                $modeLeft = null;

                continue;
            }

            if ($modeLeft === 'usia' || $modeLeft === 'agama') {
                $l = $this->parseInt($this->cellText($sheet, "B{$r}"));
                $p = $this->parseInt($this->cellText($sheet, "C{$r}"));
                $t = $this->parseInt($this->cellText($sheet, "D{$r}"));
                $data[$modeLeft][] = [
                    'label' => $this->cellText($sheet, "A{$r}"),
                    'l' => $l,
                    'p' => $p,
                    'total' => $t > 0 ? $t : ($l + $p),
                ];
            }
        }

        // 4. Penghasilan orang tua (cols F:J)
        $inPenghasilan = false;
        for ($r = 1; $r <= $highestRow; $r++) {
            $colF = strtolower($this->cellText($sheet, "F{$r}"));
            if (str_contains($colF, 'penghasilan') && str_contains(strtolower($this->cellText($sheet, "H{$r}")), 'l')) {
                $inPenghasilan = true;

                continue;
            }
            if (! $inPenghasilan) {
                continue;
            }
            if ($colF === '' || $colF === 'total') {
                break;
            }
            $l = $this->parseInt($this->cellText($sheet, "H{$r}"));
            $p = $this->parseInt($this->cellText($sheet, "I{$r}"));
            $t = $this->parseInt($this->cellText($sheet, "J{$r}"));
            $data['penghasilan_ortu'][] = [
                'label' => $this->cellText($sheet, "F{$r}"),
                'l' => $l,
                'p' => $p,
                'total' => $t > 0 ? $t : ($l + $p),
            ];
        }

        // 5. Tingkat pendidikan (cols L:O)
        $inTingkat = false;
        for ($r = 1; $r <= $highestRow; $r++) {
            $colL = strtolower($this->cellText($sheet, "L{$r}"));
            if (str_contains($colL, 'tingkat pendidikan')) {
                $inTingkat = true;

                continue;
            }
            if (! $inTingkat) {
                continue;
            }
            if ($colL === '' || $colL === 'total') {
                break;
            }
            $label = $this->cellText($sheet, "L{$r}");
            $num = preg_match('/(\d+)/', $label, $m) ? (int) $m[1] : 99;
            $l = $this->parseInt($this->cellText($sheet, "M{$r}"));
            $p = $this->parseInt($this->cellText($sheet, "N{$r}"));
            $t = $this->parseInt($this->cellText($sheet, "O{$r}"));
            $data['tingkat'][] = [
                'label' => $label,
                'tingkat_num' => $num,
                'l' => $l,
                'p' => $p,
                'total' => $t > 0 ? $t : ($l + $p),
            ];
        }

        usort($data['tingkat'], static fn (array $a, array $b) => $a['tingkat_num'] <=> $b['tingkat_num']);

        return $data;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, kurikulum_utama: string, total_rombel: int, total_siswa: int}
     */
    private function parseRombelSheet(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $headerRow = null;
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            $colB = strtolower($this->cellText($sheet, "B{$r}"));
            if (str_contains($colB, 'nama rombel') || str_contains($colB, 'rombel')) {
                $headerRow = $r;
                break;
            }
        }

        if (! $headerRow) {
            return ['items' => [], 'kurikulum_utama' => '', 'total_rombel' => 0, 'total_siswa' => 0];
        }

        $subD = strtolower($this->cellText($sheet, 'D'.($headerRow + 1)));
        $dataStart = ($subD === 'l') ? $headerRow + 2 : $headerRow + 1;

        $items = [];
        $kurikulumCount = [];
        $totalSiswa = 0;

        for ($r = $dataStart; $r <= $highestRow; $r++) {
            $nama = $this->cellText($sheet, "B{$r}");
            if ($nama === '') {
                continue;
            }

            $tingkat = $this->parseInt($this->cellText($sheet, "C{$r}"));
            $l = $this->parseInt($this->cellText($sheet, "D{$r}"));
            $p = $this->parseInt($this->cellText($sheet, "E{$r}"));
            $t = $this->parseInt($this->cellText($sheet, "F{$r}"));
            $total = $t > 0 ? $t : ($l + $p);
            $kurikulum = $this->cellText($sheet, "H{$r}");

            $items[] = [
                'nama' => $nama,
                'tingkat' => $tingkat,
                'l' => $l,
                'p' => $p,
                'total' => $total,
                'wali_kelas' => $this->cellText($sheet, "G{$r}"),
                'kurikulum' => $kurikulum,
                'ruangan' => $this->cellText($sheet, "I{$r}"),
            ];

            $totalSiswa += $total;
            if ($kurikulum !== '') {
                $kurikulumCount[$kurikulum] = ($kurikulumCount[$kurikulum] ?? 0) + 1;
            }
        }

        arsort($kurikulumCount);
        $kurikulumUtama = $kurikulumCount !== [] ? (string) array_key_first($kurikulumCount) : '';

        return [
            'items' => $items,
            'kurikulum_utama' => $kurikulumUtama,
            'total_rombel' => count($items),
            'total_siswa' => $totalSiswa,
        ];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, groups: array<string, array<int, string>>}
     */
    private function parsePrasaranaSheet(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $headerRow = null;
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            if (str_contains(strtolower($this->cellText($sheet, "B{$r}")), 'nama prasarana')) {
                $headerRow = $r;
                break;
            }
        }

        if (! $headerRow) {
            return ['items' => [], 'groups' => $this->emptyPrasaranaGroups()];
        }

        $nextNo = strtolower($this->cellText($sheet, 'A'.($headerRow + 1)));
        $dataStart = ($nextNo === '' || $nextNo === 'no') ? $headerRow + 2 : $headerRow + 1;

        $items = [];
        $groups = $this->emptyPrasaranaGroups();

        for ($r = $dataStart; $r <= $highestRow; $r++) {
            $nama = $this->cellText($sheet, "B{$r}");
            if ($nama === '') {
                continue;
            }

            $items[] = [
                'nama' => $nama,
                'keterangan' => $this->cellText($sheet, "C{$r}"),
                'panjang' => $this->parseFloat($this->cellText($sheet, "D{$r}")),
                'lebar' => $this->parseFloat($this->cellText($sheet, "E{$r}")),
                'status_kepemilikan' => $this->cellText($sheet, "F{$r}"),
            ];

            $lower = strtolower($nama);
            if (preg_match('/\b(wc|jamban|toilet|kamar mandi)\b/', $lower)) {
                $groups['sanitasi'][] = $nama;
            } elseif (preg_match('/\b(kelas|laboratorium|lab|perpustakaan|praktek|praktik|bengkel)\b/', $lower)) {
                $groups['pembelajaran'][] = $nama;
            } elseif (preg_match('/\b(kepsek|kepala sekolah|guru|admin|tu|tata usaha|pimpinan)\b/', $lower)) {
                $groups['pengelolaan'][] = $nama;
            } elseif (preg_match('/\b(uks|ibadah|mushola|masjid|dapur|gudang|kantin|osis|bk|aula)\b/', $lower)) {
                $groups['penunjang'][] = $nama;
            } else {
                $groups['lainnya'][] = $nama;
            }
        }

        return ['items' => $items, 'groups' => $groups];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseSaranaSheet(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $headerRow = null;
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            if (str_contains(strtolower($this->cellText($sheet, "B{$r}")), 'jenis sarana')) {
                $headerRow = $r;
                break;
            }
        }

        if (! $headerRow) {
            return $this->emptySaranaData();
        }

        $totalRows = 0;
        $totalUnit = 0;
        $totalLaik = 0;
        $totalTidakLaik = 0;
        $highlights = [];
        $tidakLaikMap = [];
        $rawItems = [];

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $jenis = $this->cellText($sheet, "B{$r}");
            if ($jenis === '') {
                continue;
            }

            $letak = $this->cellText($sheet, "C{$r}");
            $kepemilikan = $this->cellText($sheet, "D{$r}");
            $spesifikasi = $this->cellText($sheet, "E{$r}");
            $jumlah = $this->parseInt($this->cellText($sheet, "F{$r}"));
            $laik = $this->parseInt($this->cellText($sheet, "G{$r}"));
            $tidakLaik = $this->parseInt($this->cellText($sheet, "H{$r}"));

            $rawItems[] = [
                'jenis' => $jenis,
                'letak' => $letak,
                'kepemilikan' => $kepemilikan,
                'spesifikasi' => $spesifikasi,
                'jumlah' => $jumlah,
                'laik' => $laik,
                'tidak_laik' => $tidakLaik,
            ];

            $totalRows++;
            $totalUnit += $jumlah;
            $totalLaik += $laik;
            $totalTidakLaik += $tidakLaik;

            $lower = strtolower($jenis);
            foreach (['laptop', 'komputer', 'projector', 'proyektor', 'printer', 'digitizer', 'papan tulis', 'meja siswa', 'kursi siswa', 'alat peraga'] as $keyword) {
                if (str_contains($lower, $keyword)) {
                    $label = match ($keyword) {
                        'projector', 'proyektor' => 'Proyektor',
                        'digitizer' => 'Papan Digital',
                        default => ucwords($keyword),
                    };
                    if (! isset($highlights[$label])) {
                        $highlights[$label] = ['nama' => $label, 'jumlah' => 0, 'laik' => 0, 'tidak_laik' => 0];
                    }
                    $highlights[$label]['jumlah'] += $jumlah;
                    $highlights[$label]['laik'] += $laik;
                    $highlights[$label]['tidak_laik'] += $tidakLaik;
                    break;
                }
            }

            if ($tidakLaik > 0) {
                $key = strtolower($jenis);
                if (! isset($tidakLaikMap[$key])) {
                    $tidakLaikMap[$key] = ['jenis' => $jenis, 'tidak_laik' => 0, 'lokasi' => []];
                }
                $tidakLaikMap[$key]['tidak_laik'] += $tidakLaik;
                if ($letak !== '' && ! in_array($letak, $tidakLaikMap[$key]['lokasi'], true)) {
                    $tidakLaikMap[$key]['lokasi'][] = $letak;
                }
            }
        }

        return [
            'total_jenis' => $totalRows,
            'total_unit' => $totalUnit,
            'total_laik' => $totalLaik,
            'total_tidak_laik' => $totalTidakLaik,
            'sarana_utama' => array_values($highlights),
            'sarana_tidak_laik' => array_values($tidakLaikMap),
            'items' => $rawItems,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseBlockgrantSheet(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $headerRow = null;
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            if (str_contains(strtolower($this->cellText($sheet, "C{$r}")), 'jenis bantuan')) {
                $headerRow = $r;
                break;
            }
        }

        if (! $headerRow) {
            return [];
        }

        $items = [];
        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $jenis = $this->cellText($sheet, "C{$r}");
            if ($jenis === '') {
                continue;
            }
            $items[] = [
                'tahun' => $this->cellText($sheet, "B{$r}"),
                'jenis_bantuan' => $jenis,
                'sumber_bantuan' => $this->cellText($sheet, "D{$r}"),
                'besar_bantuan' => $this->parseFloat($this->cellText($sheet, "E{$r}")),
                'dana_pendamping' => $this->parseFloat($this->cellText($sheet, "F{$r}")),
                'peruntukan' => $this->cellText($sheet, "G{$r}"),
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function detectValidationNotes(array $data): array
    {
        $notes = [];

        // 1. Discrepancy between Peserta Didik (tingkat) and Rombongan Belajar
        $rombelByTingkat = [];
        foreach ($data['rombels'] ?? [] as $rombel) {
            $t = (int) ($rombel['tingkat'] ?? 0);
            if ($t <= 0) {
                continue;
            }
            if (! isset($rombelByTingkat[$t])) {
                $rombelByTingkat[$t] = ['l' => 0, 'p' => 0, 'total' => 0];
            }
            $rombelByTingkat[$t]['l'] += (int) ($rombel['l'] ?? 0);
            $rombelByTingkat[$t]['p'] += (int) ($rombel['p'] ?? 0);
            $rombelByTingkat[$t]['total'] += (int) ($rombel['total'] ?? 0);
        }

        foreach ($data['peserta_didik']['tingkat'] ?? [] as $pdTingkat) {
            $t = (int) ($pdTingkat['tingkat_num'] ?? 0);
            $pdTotal = (int) ($pdTingkat['total'] ?? 0);
            if (isset($rombelByTingkat[$t]) && $rombelByTingkat[$t]['total'] !== $pdTotal) {
                $rRow = $rombelByTingkat[$t];
                $notes[] = sprintf(
                    'Data rombongan belajar mencatat %s sebanyak %d murid (%d laki-laki, %d perempuan), berbeda dengan rekap tingkat peserta didik sebanyak %d murid; data ini perlu diverifikasi di Dapodik.',
                    $pdTingkat['label'],
                    $rRow['total'],
                    $rRow['l'],
                    $rRow['p'],
                    $pdTotal
                );
            }
        }

        // 2. Jamban sanitasi == 0 while WC rooms exist in prasarana
        $jambanTotal = (int) ($data['sanitasi']['jamban_dapat_digunakan']['total'] ?? 0)
            + (int) ($data['sanitasi']['jamban_tidak_dapat_digunakan']['total'] ?? 0);
        $wcCount = count($data['prasarana_groups']['sanitasi'] ?? []);
        if ($jambanTotal === 0 && $wcCount > 0) {
            $notes[] = "Data sanitasi mencatat jumlah jamban bernilai 0, tidak selaras dengan {$wcCount} ruang WC/jamban pada data prasarana; isian Dapodik perlu diperbaiki.";
        }

        // 3. Tempat cuci tangan == 0 while sabun & air mengalir == Ya
        $cuciTangan = (int) ($data['sanitasi']['tempat_cuci_tangan'] ?? 0);
        $sabun = strtolower(trim((string) ($data['sanitasi']['sabun_air_mengalir'] ?? '')));
        if ($cuciTangan === 0 && $sabun === 'ya') {
            $notes[] = 'Jumlah tempat cuci tangan tercatat 0 meskipun indikator sabun dan air mengalir bernilai Ya; perlu pemutakhiran data sanitasi di Dapodik.';
        }

        // 4. Akses internet kosong atau "-"
        $internet = trim((string) ($data['periodik']['akses_internet'] ?? ''));
        if ($internet === '' || $internet === '-') {
            $notes[] = 'Akses internet sekolah belum tercatat pada data periodik Dapodik.';
        }

        // 5. Sarana tidak laik
        $tidakLaikList = $data['sarana_summary']['sarana_tidak_laik'] ?? [];
        if ($tidakLaikList !== []) {
            $summaryParts = array_map(
                static fn (array $item) => sprintf('%d %s', (int) $item['tidak_laik'], strtolower((string) $item['jenis'])),
                array_slice($tidakLaikList, 0, 6)
            );
            $notes[] = 'Sarana tercatat tidak laik: '.implode(', ', $summaryParts).'.';
        }

        // 6. Tidak ada tenaga admin / pustakawan / laboran tersendiri
        $ptkSum = $data['ptk_summary'] ?? [];
        $missingRoles = [];
        if (empty($ptkSum['has_tenaga_admin'])) {
            $missingRoles[] = 'tenaga administrasi';
        }
        if (empty($ptkSum['has_pustakawan'])) {
            $missingRoles[] = 'pustakawan';
        }
        if (empty($ptkSum['has_laboran'])) {
            $missingRoles[] = 'laboran';
        }
        if ($missingRoles !== [] && (int) ($ptkSum['total'] ?? 0) > 0) {
            $notes[] = 'Data PTK tidak memuat '.implode(', ', $missingRoles).' tersendiri sehingga tugas tambahan tersebut dirangkap oleh guru.';
        }

        return $notes;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPtkSummary(): array
    {
        return [
            'total' => 0,
            'kepala_sekolah' => null,
            'by_status' => [],
            'kualifikasi_s1_plus' => 0,
            'has_tenaga_admin' => false,
            'has_pustakawan' => false,
            'has_laboran' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPesertaDidikData(): array
    {
        return [
            'jenis_kelamin' => ['l' => 0, 'p' => 0, 'total' => 0],
            'usia' => [],
            'agama' => [],
            'penghasilan_ortu' => [],
            'tingkat' => [],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function emptyPrasaranaGroups(): array
    {
        return [
            'pembelajaran' => [],
            'pengelolaan' => [],
            'penunjang' => [],
            'sanitasi' => [],
            'lainnya' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySaranaData(): array
    {
        return [
            'total_jenis' => 0,
            'total_unit' => 0,
            'total_laik' => 0,
            'total_tidak_laik' => 0,
            'sarana_utama' => [],
            'sarana_tidak_laik' => [],
            'items' => [],
        ];
    }

    private function cellText(Worksheet $sheet, string $coordinate): string
    {
        $val = $sheet->getCell($coordinate)->getCalculatedValue();
        if ($val === null) {
            $val = $sheet->getCell($coordinate)->getValue();
        }
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }
        $str = trim((string) ($val ?? ''));

        return preg_replace('/\s+/u', ' ', $str) ?? $str;
    }

    private function cleanPlaceholderDash(string $text): string
    {
        $cleaned = preg_replace('/^[\s,\-]+$/u', '', $text) ?? $text;

        return trim($cleaned);
    }

    private function parseInt(string $raw): int
    {
        $clean = str_replace(['*', ' ', ','], '', trim($raw));
        if ($clean === '' || ! is_numeric($clean)) {
            if (preg_match('/-?\d+/', $clean, $m)) {
                return (int) $m[0];
            }

            return 0;
        }

        return (int) round((float) $clean);
    }

    private function parseFloat(string $raw): float
    {
        $clean = str_replace(['*', ' '], '', trim($raw));
        if ($clean === '') {
            return 0.0;
        }
        if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace(',', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }
}
