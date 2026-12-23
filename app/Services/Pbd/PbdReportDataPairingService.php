<?php

namespace App\Services\Pbd;

use App\Models\PbdArkasItem;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use App\Models\PbdRkjpItem;
use App\Models\Penganggaran;
use App\Models\RefPtk;
use App\Models\SekolahProfile;
use App\Services\ExternalStorageService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PbdReportDataPairingService
{
    /** @var array<int, string> */
    public const MONTH_LABELS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /** @var array<string, int> */
    private const MONTH_NAME_MAP = [
        'jan' => 1, 'januari' => 1, 'january' => 1,
        'feb' => 2, 'februari' => 2, 'february' => 2,
        'mar' => 3, 'maret' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6, 'june' => 6,
        'jul' => 7, 'juli' => 7, 'july' => 7,
        'agu' => 8, 'ags' => 8, 'agt' => 8, 'agustus' => 8, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10, 'october' => 10,
        'nov' => 11, 'nop' => 11, 'november' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12, 'december' => 12,
    ];

    /**
     * Build complete deterministic paired data for reports (DOCX, PDF, Template, AI).
     *
     * @return array<string, mixed>
     */
    public function pair(PbdPlan $plan): array
    {
        $plan->loadMissing([
            'indicators',
            'recommendations',
            'rkjpItems.arkasItems',
            'arkasItems',
            'report',
        ]);

        $sekolah = SekolahProfile::first();
        $penganggaran = Penganggaran::query()
            ->where('tahun_anggaran', $plan->tahun_perencanaan)
            ->first()
            ?? Penganggaran::query()->orderByDesc('tahun_anggaran')->first();

        $refPtks = RefPtk::query()->forYear($plan->tahun_perencanaan)->where('is_active', true)->get();
        if ($refPtks->isEmpty()) {
            $latestPtkYear = RefPtk::query()->max('tahun');
            if ($latestPtkYear) {
                $refPtks = RefPtk::query()->forYear($latestPtkYear)->where('is_active', true)->get();
            }
        }

        $indicators = $plan->indicators;
        $recommendations = $plan->recommendations;
        $rkjpItems = $plan->rkjpItems;
        $arkasItems = $plan->arkasItems;

        $readiness = $this->buildReadiness($plan, $indicators, $rkjpItems, $arkasItems);
        $school = $this->buildSchoolProfile($plan, $sekolah, $penganggaran, $refPtks);
        $rapor = $this->buildRaporBlock($indicators, $recommendations, $rkjpItems);
        $programs = $this->buildPrograms($rkjpItems, $arkasItems);
        $rkasSummary = $this->buildRkasSummary($plan, $school, $arkasItems, $programs);
        $timMonev = $this->buildTimMonevDefault($plan, $school, $penganggaran);

        return [
            'readiness' => $readiness,
            'school' => $school,
            'rapor' => $rapor,
            'programs' => $programs,
            'rkas_summary' => $rkasSummary,
            'tim_monev_default' => $timMonev,
            'pengesahan' => $this->buildPengesahanDate($plan, $school),
            'penganggaran' => [
                'kepala_sekolah' => $plan->mengesahkan_nama ?: ($school['kepala_sekolah_nama'] ?: ($penganggaran?->kepala_sekolah ?? '')),
                'nip_kepala_sekolah' => $plan->mengesahkan_nip ?: ($school['kepala_sekolah_nip'] ?: ($penganggaran?->nip_kepala_sekolah ?? '')),
                'jenis_nip_kepala_sekolah' => $plan->mengesahkan_jenis_nip ?: ($penganggaran?->jenis_nip_kepala_sekolah ?? 'NIP'),
                'bendahara' => $school['bendahara_nama'] ?: ($penganggaran?->bendahara ?? ''),
                'komite' => $plan->mengetahui_nama ?: ($penganggaran?->komite ?? ''),
                'komite_jabatan' => $plan->mengetahui_jabatan ?: 'Ketua Komite Sekolah',
            ],
        ];
    }

    /**
     * Format tanggal_pengesahan & tempat_pengesahan into locale-independent Indonesian strings.
     *
     * @param  array<string, mixed>  $school
     * @return array<string, string|null>
     */
    private function buildPengesahanDate(PbdPlan $plan, array $school): array
    {
        $tempat = trim((string) ($plan->tempat_pengesahan ?: ($school['kecamatan_clean'] ?? '')));
        $dt = $plan->tanggal_pengesahan;

        if (! $dt) {
            return [
                'tempat' => $tempat,
                'tanggal_raw' => null,
                'hari' => null,
                'tanggal_angka' => null,
                'bulan' => null,
                'tahun' => null,
                'tanggal_formatted' => null,
            ];
        }

        $weekdays = [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $hari = $weekdays[(int) $dt->dayOfWeek] ?? '';
        $bulan = $months[(int) $dt->month] ?? '';
        $tanggalAngka = (string) $dt->day;
        $tahun = (string) $dt->year;

        return [
            'tempat' => $tempat,
            'tanggal_raw' => $dt->format('Y-m-d'),
            'hari' => $hari,
            'tanggal_angka' => $tanggalAngka,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'tanggal_formatted' => trim("{$tanggalAngka} {$bulan} {$tahun}"),
        ];
    }

    /**
     * Lightweight summary payload for Inertia page props (omits large raw sarana/indicator lists).
     *
     * @return array<string, mixed>
     */
    public function buildUiSummary(PbdPlan $plan): array
    {
        $paired = $this->pair($plan);
        $school = $paired['school'];
        $rkas = $paired['rkas_summary'];

        return [
            'readiness' => $paired['readiness'],
            'source' => $school['source'],
            'downloaded_at' => $school['downloaded_at'],
            'school_name' => $school['nama_sekolah'],
            'npsn' => $school['npsn'],
            'status' => $school['status'],
            'counts' => [
                'ptk' => count($school['ptk']),
                'murid' => (int) ($school['peserta_didik']['jenis_kelamin']['total'] ?? 0),
                'rombel' => count($school['rombels']),
                'prasarana' => count($school['prasarana']),
                'sarana_tidak_laik' => (int) ($school['sarana_summary']['total_tidak_laik'] ?? 0),
                'programs' => count($paired['programs']),
                'main_indicators' => count($paired['rapor']['main_indicators']),
            ],
            'validation_notes' => $school['validation_notes'],
            'grand_total' => $rkas['grand_total'],
            'uji_batas_komponen' => $rkas['uji_batas_komponen'],
            'monthly_cash' => $rkas['monthly_cash'],
            'cover_assets' => $this->buildCoverAssets($plan),
        ];
    }

    /**
     * Resolve school logos, cover photo data URI, and pre-rendered cover readiness.
     *
     * @return array{logo_daerah_data_uri: ?string, logo_sekolah_data_uri: ?string, foto_sekolah_data_uri: ?string, cover_images_ready: array{pbd: bool, rkjm: bool, rkts: bool}}
     */
    public function buildCoverAssets(PbdPlan $plan): array
    {
        $sekolah = SekolahProfile::first();
        $report = $plan->report;
        $coverCfg = is_array($report?->cover_config_json) ? $report->cover_config_json : [];
        $coverImages = is_array($report?->cover_images_json) ? $report->cover_images_json : [];

        $logoDaerahUri = ExternalStorageService::resolvePublicImageDataUri($sekolah?->logo_daerah);
        $logoSekolahUri = ExternalStorageService::resolvePublicImageDataUri($sekolah?->logo_sekolah);

        $fotoUri = null;
        $customPhotoPath = is_string($coverCfg['photo_path'] ?? null) ? trim($coverCfg['photo_path']) : '';
        if ($customPhotoPath !== '' && Storage::disk('local')->exists($customPhotoPath)) {
            $bytes = Storage::disk('local')->get($customPhotoPath);
            $ext = strtolower(pathinfo($customPhotoPath, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'image/png',
            };
            if ($bytes !== '') {
                $fotoUri = "data:{$mime};base64,".base64_encode($bytes);
            }
        }
        if ($fotoUri === null && ! empty($sekolah?->foto_sekolah)) {
            $fotoUri = ExternalStorageService::resolvePublicImageDataUri($sekolah->foto_sekolah);
        }

        $hasCoverFile = static function (string $docType) use ($coverImages): bool {
            $path = is_string($coverImages[$docType] ?? null) ? trim($coverImages[$docType]) : '';

            return $path !== '' && Storage::disk('local')->exists($path);
        };

        return [
            'logo_daerah_data_uri' => $logoDaerahUri,
            'logo_sekolah_data_uri' => $logoSekolahUri,
            'foto_sekolah_data_uri' => $fotoUri,
            'cover_images_ready' => [
                'pbd' => $hasCoverFile('pbd'),
                'rkjm' => $hasCoverFile('rkjm'),
                'rkts' => $hasCoverFile('rkts'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReadiness(PbdPlan $plan, Collection $indicators, Collection $rkjpItems, Collection $arkasItems): array
    {
        $hasRapor = $indicators->isNotEmpty();
        $hasRkjp = $rkjpItems->isNotEmpty();
        $hasArkas = $arkasItems->isNotEmpty();
        $hasDapodik = is_array($plan->dapodik_profile_json) && $plan->dapodik_profile_json !== [];

        $missing = [];
        if (! $hasRapor) {
            $missing[] = 'Data Rapor Pendidikan (Tab 1)';
        }
        if (! $hasRkjp) {
            $missing[] = 'Lembar Kerja RKJP (Tab 2)';
        }
        if (! $hasArkas) {
            $missing[] = 'Lembar Kerja ARKAS (Tab 3)';
        }

        return [
            'has_rapor' => $hasRapor,
            'has_rkjp' => $hasRkjp,
            'has_arkas' => $hasArkas,
            'has_dapodik' => $hasDapodik,
            'rapor_count' => $indicators->count(),
            'rkjp_count' => $rkjpItems->count(),
            'arkas_count' => $arkasItems->count(),
            'can_generate' => $hasRapor && $hasRkjp && $hasArkas,
            'missing_requirements' => $missing,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSchoolProfile(PbdPlan $plan, ?SekolahProfile $sekolah, ?Penganggaran $penganggaran, Collection $refPtks): array
    {
        $dapodik = is_array($plan->dapodik_profile_json) ? $plan->dapodik_profile_json : null;
        $hasDapodik = $dapodik !== null && $dapodik !== [];

        $identitas = $dapodik['identitas'] ?? [];
        $pelengkap = $dapodik['pelengkap'] ?? [];
        $kontak = $dapodik['kontak'] ?? [];
        $periodik = $dapodik['periodik'] ?? [];
        $sanitasi = $dapodik['sanitasi'] ?? [];
        $ptk = $dapodik['ptk'] ?? [];
        $ptkSummary = $dapodik['ptk_summary'] ?? [];
        $pd = $dapodik['peserta_didik'] ?? ['jenis_kelamin' => ['l' => 0, 'p' => 0, 'total' => 0], 'usia' => [], 'agama' => [], 'penghasilan_ortu' => [], 'tingkat' => []];
        $rombels = $dapodik['rombels'] ?? [];
        $prasarana = $dapodik['prasarana'] ?? [];
        $prasaranaGroups = $dapodik['prasarana_groups'] ?? ['pembelajaran' => [], 'pengelolaan' => [], 'penunjang' => [], 'sanitasi' => [], 'lainnya' => []];
        $saranaSummary = $dapodik['sarana_summary'] ?? ['total_jenis' => 0, 'total_unit' => 0, 'total_laik' => 0, 'total_tidak_laik' => 0, 'sarana_utama' => [], 'sarana_tidak_laik' => []];
        $blockgrants = $dapodik['blockgrants'] ?? [];
        $validationNotes = $dapodik['validation_notes'] ?? [];

        // Fallback PTK from RefPtk when Dapodik not uploaded
        if (! $hasDapodik && $refPtks->isNotEmpty()) {
            $ptk = $refPtks->map(static fn (RefPtk $r) => [
                'nama' => $r->nama,
                'nama_lengkap' => $r->nama,
                'nuptk' => $r->nuptk ?? '',
                'jk' => $r->jenis_kelamin ?? '',
                'nip' => '',
                'status_kepegawaian' => $r->jenis_label,
                'jenis_ptk' => $r->jenis_label,
                'jenjang' => '-',
                'jurusan' => '-',
                'tugas_tambahan' => '',
                'mengajar' => '',
                'jabatan_ptk' => $r->jenis_label,
            ])->values()->all();
            $ptkSummary = [
                'total' => count($ptk),
                'kepala_sekolah' => null,
                'by_status' => [],
                'kualifikasi_s1_plus' => 0,
                'has_tenaga_admin' => false,
                'has_pustakawan' => false,
                'has_laboran' => false,
            ];
        }

        // Pair wali kelas from rombels onto tingkat table
        $waliByTingkat = [];
        foreach ($rombels as $rombel) {
            $t = (int) ($rombel['tingkat'] ?? 0);
            $wali = trim((string) ($rombel['wali_kelas'] ?? ''));
            if ($t > 0 && $wali !== '') {
                $waliByTingkat[$t][] = $wali;
            }
        }
        $muridPerTingkat = [];
        foreach ($pd['tingkat'] ?? [] as $row) {
            $t = (int) ($row['tingkat_num'] ?? 0);
            $waliNames = isset($waliByTingkat[$t]) ? implode(', ', array_unique($waliByTingkat[$t])) : '-';
            $muridPerTingkat[] = array_merge($row, ['wali_kelas' => $waliNames]);
        }

        $ksDapodik = $ptkSummary['kepala_sekolah'] ?? null;
        $bendaharaNama = $penganggaran?->bendahara ?? '';
        foreach ($ptk as $p) {
            if (str_contains(strtolower((string) ($p['tugas_tambahan'] ?? '')), 'bendahara')) {
                $bendaharaNama = (string) ($p['nama_lengkap'] ?: $p['nama']);
                break;
            }
        }

        $namaSekolah = ($identitas['nama_sekolah'] ?? '') ?: ($plan->nama_satuan ?: ($sekolah?->nama_sekolah ?? 'Satuan Pendidikan'));
        $npsn = ($identitas['npsn'] ?? '') ?: ($plan->npsn ?: ($sekolah?->npsn ?? '-'));
        $jenjang = ($identitas['jenjang'] ?? '') ?: ($sekolah?->jenjang_sekolah ?? '-');
        $status = ($identitas['status'] ?? '') ?: ($sekolah?->status_sekolah ?? 'Negeri');
        $alamat = ($identitas['alamat'] ?? '') ?: ($sekolah?->alamat ?? '-');
        $kelurahan = ($identitas['kelurahan'] ?? '') ?: ($sekolah?->kelurahan_desa ?? '-');
        $kecamatan = ($identitas['kecamatan'] ?? '') ?: ($sekolah?->kecamatan ?? '-');
        $kabKota = ($identitas['kabupaten_kota'] ?? '') ?: ($sekolah?->kabupaten_kota ?? '-');
        $provinsi = ($identitas['provinsi'] ?? '') ?: ($sekolah?->provinsi ?? '-');
        $kodePos = ($identitas['kode_pos'] ?? '');

        $alamatParts = array_filter([
            $alamat !== '-' ? $alamat : '',
            (($identitas['rt'] ?? '') !== '' || ($identitas['rw'] ?? '') !== '')
                ? 'RT '.($identitas['rt'] ?: '-').'/RW '.($identitas['rw'] ?: '-')
                : '',
            $kelurahan !== '-' ? 'Kel. '.$kelurahan : '',
            $kecamatan !== '-' ? $kecamatan : '',
            $kabKota !== '-' ? $kabKota : '',
            trim($provinsi.' '.$kodePos),
        ]);

        return [
            'source' => $hasDapodik ? 'dapodik' : 'sikas_fallback',
            'downloaded_at' => $plan->dapodik_downloaded_at ?: ($dapodik['downloaded_at'] ?? null),
            'nama_sekolah' => $namaSekolah,
            'npsn' => $npsn,
            'jenjang' => $jenjang,
            'status' => $status,
            'is_swasta' => str_contains(strtolower($status), 'swasta'),
            'alamat' => $alamat,
            'alamat_lengkap' => implode(', ', $alamatParts) ?: '-',
            'rt' => $identitas['rt'] ?? '',
            'rw' => $identitas['rw'] ?? '',
            'kode_pos' => $kodePos,
            'kelurahan' => $kelurahan,
            'kecamatan' => $kecamatan,
            'kecamatan_clean' => preg_replace('/^Kec\.?\s*/i', '', trim($kecamatan)) ?: $kecamatan,
            'kabupaten_kota' => $kabKota,
            'kabupaten_clean' => preg_replace('/^Kab\.?\s*/i', '', trim($kabKota)) ?: $kabKota,
            'provinsi' => $provinsi,
            'provinsi_clean' => preg_replace('/^Prov\.?\s*/i', '', trim($provinsi)) ?: $provinsi,
            'lintang' => $identitas['lintang'] ?? '',
            'bujur' => $identitas['bujur'] ?? '',
            'pelengkap' => $pelengkap,
            'kontak' => $kontak,
            'periodik' => $periodik,
            'sanitasi' => $sanitasi,
            'kurikulum' => ($dapodik['rombel_summary']['kurikulum_utama'] ?? '') ?: 'Kurikulum Merdeka',
            'kepala_sekolah_nama' => is_array($ksDapodik) ? ($ksDapodik['nama_lengkap'] ?: $ksDapodik['nama']) : ($penganggaran?->kepala_sekolah ?? ''),
            'kepala_sekolah_nip' => is_array($ksDapodik) ? ($ksDapodik['nip'] ?: '') : ($penganggaran?->nip_kepala_sekolah ?? ''),
            'bendahara_nama' => $bendaharaNama,
            'ptk' => $ptk,
            'ptk_summary' => $ptkSummary,
            'peserta_didik' => $pd,
            'murid_per_tingkat' => $muridPerTingkat,
            'rombels' => $rombels,
            'prasarana' => $prasarana,
            'prasarana_groups' => $prasaranaGroups,
            'sarana_summary' => $saranaSummary,
            'blockgrants' => $blockgrants,
            'validation_notes' => $validationNotes,
            'logo_daerah_path' => $sekolah?->logo_daerah ?: null,
            'logo_sekolah_path' => $sekolah?->logo_sekolah ?: null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRaporBlock(Collection $indicators, Collection $recommendations, Collection $rkjpItems): array
    {
        $mainIndicators = $indicators->where('is_parent', true)->values();
        if ($mainIndicators->isEmpty()) {
            $mainIndicators = $indicators->filter(
                static fn (PbdRaporIndicator $i) => $i->parent_kode === null || trim((string) $i->parent_kode) === ''
            )->values();
        }

        $subIndicatorsMap = [];
        foreach ($indicators as $ind) {
            if ($ind->is_parent) {
                continue;
            }
            $parentKode = trim((string) ($ind->parent_kode ?? ''));
            if ($parentKode === '' && preg_match('/^([A-Z]\.\d+)\./', (string) $ind->kode_indikator, $m)) {
                $parentKode = $m[1];
            }
            if ($parentKode !== '') {
                $subIndicatorsMap[$parentKode][] = $ind->toArray();
            }
        }

        // Chart items: main indicators with numeric score (up to 14 key items)
        $chartItems = [];
        foreach ($mainIndicators as $ind) {
            if ($ind->skor_sekarang_numeric === null) {
                continue;
            }
            // Skip D.19 scale mismatch if max score > 10 and D.19 <= 10? Keep as-is or cap label cleanly
            $scoreVal = (float) $ind->skor_sekarang_numeric;
            if ($ind->kode_indikator === 'D.19' && $scoreVal <= 10) {
                continue;
            }
            $chartItems[] = [
                'kode' => (string) ($ind->kode_indikator ?: '-'),
                'label' => mb_substr((string) $ind->nama_indikator, 0, 42),
                'score' => round($scoreVal, 2),
                'score_label' => (string) ($ind->skor_sekarang ?: $scoreVal),
                'capaian_level' => (string) $ind->capaian_level,
            ];
            if (count($chartItems) >= 12) {
                break;
            }
        }

        $priorityRecs = $recommendations->where('sumber_sheet', PbdRaporRecommendation::SHEET_PRIORITAS)->values();
        $allRecs = $recommendations->values();

        // Build priority order from recommendations + kurang / steepest drops
        $priorityCodes = [];
        $priorityIndicators = [];
        foreach ($priorityRecs as $rec) {
            $kode = trim((string) ($rec->identifikasi_kode ?? ''));
            if ($kode === '' || in_array($kode, $priorityCodes, true)) {
                continue;
            }
            $priorityCodes[] = $kode;
            $matchedInd = $indicators->firstWhere('kode_indikator', $kode);
            $priorityIndicators[] = [
                'kode' => $kode,
                'nama' => $matchedInd?->nama_indikator ?: $rec->identifikasi_nama,
                'capaian_label' => $matchedInd?->capaian_label ?: ($rec->capaian_label ?: '-'),
                'capaian_level' => $matchedInd?->capaian_level ?: ($rec->capaian_level ?: 'sedang'),
                'skor' => $matchedInd?->skor_sekarang ?: ($rec->skor ?: '-'),
                'perubahan_skor_label' => $matchedInd?->perubahan_skor_label ?: '-',
                'akar_masalah' => $rec->akar_masalah_l2 ?: ($rec->akar_masalah_l1 ?: '-'),
            ];
        }

        // Pair IRB (priority recommendations matched with RKJP items)
        $rkjpByRecId = $rkjpItems->whereNotNull('recommendation_id')->keyBy('recommendation_id');
        $irbPairs = [];
        foreach ($priorityRecs as $idx => $rec) {
            $rkjp = $rkjpByRecId->get($rec->id);
            if (! $rkjp) {
                $rkjp = $rkjpItems->first(
                    static fn (PbdRkjpItem $r) => $r->kode_indikator && $rec->identifikasi_kode && $r->kode_indikator === $rec->identifikasi_kode
                );
            }
            $irbPairs[] = [
                'no' => $idx + 1,
                'recommendation_id' => $rec->id,
                'identifikasi_kode' => $rec->identifikasi_kode ?: '-',
                'identifikasi_nama' => $rec->identifikasi_nama,
                'capaian_label' => $rec->capaian_label ?: '-',
                'skor' => $rec->skor ?: '-',
                'akar_masalah_l1' => $rec->akar_masalah_l1 ?: '-',
                'akar_masalah_l2' => $rec->akar_masalah_l2 ?: '-',
                'kegiatan_benahi' => $rec->kegiatan_benahi,
                'inspirasi_kegiatan_benahi' => $rec->inspirasi_kegiatan_benahi ?: '',
                'rkjp_kegiatan' => $rkjp?->kegiatan_benahi ?? '',
                'rkjp_penjelasan' => $rkjp?->penjelasan_implementasi ?? '',
                'butuh_biaya' => $rkjp ? (bool) $rkjp->butuh_biaya : true,
            ];
        }

        return [
            'counts' => [
                'total' => $indicators->count(),
                'belum_memadai' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI)->count(),
                'kurang' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_KURANG)->count(),
                'sedang' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_SEDANG)->count(),
                'baik' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_BAIK)->count(),
            ],
            'main_indicators' => $mainIndicators->map(static fn (PbdRaporIndicator $i) => $i->toArray())->all(),
            'sub_indicators_map' => $subIndicatorsMap,
            'chart_items' => $chartItems,
            'priority_indicators' => $priorityIndicators,
            'irb_pairs' => $irbPairs,
            'all_indicators' => $indicators->map(static fn (PbdRaporIndicator $i) => $i->toArray())->all(),
            'priority_recommendations' => $priorityRecs->map(static fn (PbdRaporRecommendation $r) => $r->toArray())->all(),
            'all_recommendations' => $allRecs->map(static fn (PbdRaporRecommendation $r) => $r->toArray())->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildPrograms(Collection $rkjpItems, Collection $arkasItems): array
    {
        $programs = [];
        $linkedArkasIds = [];
        $counter = 1;

        foreach ($rkjpItems as $rkjp) {
            $kode = 'P'.str_pad((string) $counter++, 2, '0', STR_PAD_LEFT);
            $relatedArkas = $rkjp->relationLoaded('arkasItems')
                ? $rkjp->arkasItems
                : $arkasItems->where('rkjp_item_id', $rkjp->id)->values();

            $activeMonths = [];
            $arkasList = [];
            $totalBiaya = 0.0;

            foreach ($relatedArkas as $item) {
                $linkedArkasIds[] = $item->id;
                $months = $this->parseMonths((string) $item->bulan_dianggarkan);
                $activeMonths = array_merge($activeMonths, $months);
                $totalBiaya += (float) $item->total;
                $arkasList[] = $this->formatArkasRow($item, $kode, $months);
            }

            $activeMonths = array_values(array_unique($activeMonths));
            sort($activeMonths);

            $programs[] = [
                'kode' => $kode,
                'rkjp_item_id' => $rkjp->id,
                'kode_indikator' => $rkjp->kode_indikator ?: '',
                'nama' => $rkjp->kegiatan_benahi,
                'identifikasi' => $rkjp->identifikasi,
                'akar_masalah' => $rkjp->akar_masalah,
                'penjelasan_implementasi' => $rkjp->penjelasan_implementasi,
                'butuh_biaya' => (bool) $rkjp->butuh_biaya || $totalBiaya > 0,
                'arkas_items' => $arkasList,
                'total_biaya' => round($totalBiaya, 2),
                'active_months' => $activeMonths,
                'waktu_label' => $this->formatMonthsLabel($activeMonths),
            ];
        }

        // Orphan ARKAS items not tied to any RKJP item
        $orphans = $arkasItems->reject(static fn (PbdArkasItem $a) => in_array($a->id, $linkedArkasIds, true));
        if ($orphans->isNotEmpty()) {
            $grouped = $orphans->groupBy(static fn (PbdArkasItem $a) => trim((string) $a->kegiatan_benahi) ?: 'Program Operasional Sekolah');
            foreach ($grouped as $groupName => $groupItems) {
                $kode = 'P'.str_pad((string) $counter++, 2, '0', STR_PAD_LEFT);
                $activeMonths = [];
                $arkasList = [];
                $totalBiaya = 0.0;

                foreach ($groupItems as $item) {
                    $months = $this->parseMonths((string) $item->bulan_dianggarkan);
                    $activeMonths = array_merge($activeMonths, $months);
                    $totalBiaya += (float) $item->total;
                    $arkasList[] = $this->formatArkasRow($item, $kode, $months);
                }
                $activeMonths = array_values(array_unique($activeMonths));
                sort($activeMonths);

                $programs[] = [
                    'kode' => $kode,
                    'rkjp_item_id' => null,
                    'kode_indikator' => '',
                    'nama' => (string) $groupName,
                    'identifikasi' => 'Operasional dan pemenuhan standar layanan pendidikan',
                    'akar_masalah' => 'Kebutuhan operasional rutin dan pendukung mutu sekolah',
                    'penjelasan_implementasi' => (string) ($groupItems->first()->penjelasan_implementasi ?? ''),
                    'butuh_biaya' => true,
                    'arkas_items' => $arkasList,
                    'total_biaya' => round($totalBiaya, 2),
                    'active_months' => $activeMonths,
                    'waktu_label' => $this->formatMonthsLabel($activeMonths),
                ];
            }
        }

        return $programs;
    }

    /**
     * @param  array<int, array<string, mixed>>  $programs
     * @return array<string, mixed>
     */
    private function buildRkasSummary(PbdPlan $plan, array $school, Collection $arkasItems, array $programs): array
    {
        $grandTotal = round((float) $arkasItems->sum('total'), 2);
        $bukuTotal = 0.0;
        $sarprasTotal = 0.0;
        $honorTotal = 0.0;

        $monthlyCash = array_fill(1, 12, 0.0);
        $allRows = [];
        $codeByArkasId = [];
        foreach ($programs as $prog) {
            foreach ($prog['arkas_items'] as $a) {
                $codeByArkasId[$a['id']] = $prog['kode'];
            }
        }

        foreach ($arkasItems as $item) {
            $total = (float) $item->total;
            $rek = trim((string) ($item->kode_rekening_ref ?? ''));
            $blob = strtolower("{$item->kegiatan_arkas} {$item->uraian_kegiatan_arkas} {$item->uraian_sikas} {$item->kegiatan_benahi}");

            if (str_starts_with($rek, '5.2.05.01') || str_contains($blob, 'buku') || str_contains($blob, 'perpustakaan')) {
                $bukuTotal += $total;
            }
            if (
                str_starts_with($rek, '5.1.02.03')
                || preg_match('/\b(pemeliharaan|perbaikan|servis|sarana|prasarana|jamban|renovasi)\b/', $blob)
            ) {
                $sarprasTotal += $total;
            }
            if (
                str_starts_with($rek, '5.1.02.02.01.0013')
                || str_starts_with($rek, '5.1.02.02.01.0014')
                || (str_contains($blob, 'honor') && ! str_contains($blob, 'narasumber'))
            ) {
                $honorTotal += $total;
            }

            $months = $this->parseMonths((string) $item->bulan_dianggarkan);
            if ($months === []) {
                $months = [1];
            }
            $countM = count($months);
            $perMonth = floor(($total / $countM) * 100) / 100;
            $remainder = round($total - ($perMonth * $countM), 2);
            foreach ($months as $i => $m) {
                $monthlyCash[$m] = round($monthlyCash[$m] + $perMonth + ($i === 0 ? $remainder : 0), 2);
            }

            $allRows[] = $this->formatArkasRow($item, $codeByArkasId[$item->id] ?? '-', $months);
        }

        $isSwasta = (bool) ($school['is_swasta'] ?? false);
        $honorLimit = $isSwasta ? 40.0 : 20.0;
        $honorKetentuan = $isSwasta ? 'Maksimal 40% (swasta)' : 'Maksimal 20% (negeri)';

        $pct = static fn (float $val) => $grandTotal > 0 ? round(($val / $grandTotal) * 100, 1) : 0.0;
        $bukuPct = $pct($bukuTotal);
        $sarprasPct = $pct($sarprasTotal);
        $honorPct = $pct($honorTotal);

        $ujiBatas = [
            [
                'komponen' => 'Penyediaan buku',
                'ketentuan' => 'Minimal 10%',
                'anggaran' => round($bukuTotal, 2),
                'persentase' => $bukuPct,
                'memenuhi' => $grandTotal > 0 && $bukuPct >= 10.0,
                'hasil' => ($grandTotal > 0 && $bukuPct >= 10.0) ? 'Memenuhi' : 'Perlu Disesuaikan',
            ],
            [
                'komponen' => 'Pemeliharaan sarana dan prasarana',
                'ketentuan' => 'Maksimal 20%',
                'anggaran' => round($sarprasTotal, 2),
                'persentase' => $sarprasPct,
                'memenuhi' => $sarprasPct <= 20.0,
                'hasil' => $sarprasPct <= 20.0 ? 'Memenuhi' : 'Melebihi Batas',
            ],
            [
                'komponen' => 'Pembayaran honor (guru/tendik non-ASN)',
                'ketentuan' => $honorKetentuan,
                'anggaran' => round($honorTotal, 2),
                'persentase' => $honorPct,
                'memenuhi' => $honorPct <= $honorLimit,
                'hasil' => $honorPct <= $honorLimit ? 'Memenuhi' : 'Melebihi Batas',
            ],
        ];

        $calendarRows = array_map(static fn (array $p) => [
            'kode' => $p['kode'],
            'nama' => $p['nama'],
            'months' => $p['active_months'],
        ], $programs);

        return [
            'target_pagu' => (float) $plan->target_pagu_anggaran,
            'grand_total' => $grandTotal,
            'selisih_pagu' => round((float) $plan->target_pagu_anggaran - $grandTotal, 2),
            'items' => $allRows,
            'uji_batas_komponen' => $ujiBatas,
            'monthly_cash' => $monthlyCash,
            'calendar_rows' => $calendarRows,
        ];
    }

    /**
     * @return array<int, array{peran: string, nama: string, tugas: string}>
     */
    private function buildTimMonevDefault(PbdPlan $plan, array $school, ?Penganggaran $penganggaran): array
    {
        $ptk = $school['ptk'] ?? [];
        $findByTugas = static function (array $keywords) use ($ptk): string {
            foreach ($ptk as $person) {
                $blob = strtolower(($person['tugas_tambahan'] ?? '').' '.($person['jabatan_ptk'] ?? '').' '.($person['jenis_ptk'] ?? ''));
                foreach ($keywords as $kw) {
                    if (str_contains($blob, $kw)) {
                        return (string) ($person['nama_lengkap'] ?: $person['nama']);
                    }
                }
            }

            return '';
        };

        $ksNama = $plan->mengesahkan_nama ?: ($school['kepala_sekolah_nama'] ?: ($penganggaran?->kepala_sekolah ?? ''));
        $kurikulumNama = $findByTugas(['kurikulum', 'wakil kepala sekolah kurikulum', 'wakasek kurikulum']);
        $kesiswaanNama = $findByTugas(['kesiswaan', 'wakil kepala sekolah kesiswaan', 'wakasek kesiswaan']);
        $sarprasNama = $findByTugas(['sarpras', 'sarana', 'prasarana']);
        $bendaharaNama = $findByTugas(['bendahara']) ?: ($penganggaran?->bendahara ?? '');
        $komiteNama = $plan->mengetahui_nama ?: ($penganggaran?->komite ?? '');

        return [
            ['peran' => 'Penanggung jawab', 'nama' => $ksNama ?: '.......................', 'tugas' => 'Mengarahkan dan mengesahkan'],
            ['peran' => 'Koordinator kurikulum', 'nama' => $kurikulumNama ?: '.......................', 'tugas' => 'Pembelajaran dan komunitas belajar'],
            ['peran' => 'Kesiswaan', 'nama' => $kesiswaanNama ?: '.......................', 'tugas' => 'Keamanan, karakter, kebinekaan'],
            ['peran' => 'Sarana prasarana', 'nama' => $sarprasNama ?: '.......................', 'tugas' => 'Sarpras dan kesiapsiagaan'],
            ['peran' => 'Bendahara BOS', 'nama' => $bendaharaNama ?: '.......................', 'tugas' => 'RKAS, realisasi, dan bukti'],
            ['peran' => 'Unsur komite', 'nama' => $komiteNama ?: '.......................', 'tugas' => 'Pengawasan partisipatif'],
        ];
    }

    /**
     * @param  array<int, int>  $months
     * @return array<string, mixed>
     */
    private function formatArkasRow(PbdArkasItem $item, string $programKode, array $months): array
    {
        return [
            'id' => $item->id,
            'program_kode' => $programKode,
            'kegiatan_benahi' => $item->kegiatan_benahi,
            'kegiatan_arkas' => $item->kegiatan_arkas,
            'kode_kegiatan_ref' => $item->kode_kegiatan_ref,
            'uraian' => $item->resolvedUraianSikas(),
            'uraian_arkas' => $item->uraian_kegiatan_arkas,
            'kode_rekening_ref' => $item->kode_rekening_ref,
            'jumlah' => (float) $item->jumlah,
            'satuan' => (string) $item->satuan,
            'harga_satuan' => (float) $item->harga_satuan,
            'total' => (float) $item->total,
            'bulan_dianggarkan' => (string) $item->bulan_dianggarkan,
            'months' => $months,
        ];
    }

    /**
     * Parse strings like "Jan-Des", "Feb, Agu", "Jan, Jun, Jul, Des" into sorted ints 1..12.
     *
     * @return array<int, int>
     */
    public function parseMonths(string $raw): array
    {
        $text = strtolower(trim($raw));
        if ($text === '') {
            return [];
        }

        // Normalize unicode dashes
        $text = str_replace(['–', '—', ' s/d ', ' s.d. ', ' s.d ', ' sampai ', ' hingga '], '-', $text);

        if (str_contains($text, 'setiap bulan') || str_contains($text, 'sepanjang tahun')) {
            return range(1, 12);
        }

        $months = [];
        $parts = preg_split('/[,;&]+/', $text) ?: [$text];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (str_contains($part, '-')) {
                [$startRaw, $endRaw] = array_pad(explode('-', $part, 2), 2, '');
                $start = $this->monthNameToNumber($startRaw);
                $end = $this->monthNameToNumber($endRaw);
                if ($start && $end) {
                    if ($start <= $end) {
                        for ($m = $start; $m <= $end; $m++) {
                            $months[] = $m;
                        }
                    } else {
                        for ($m = $start; $m <= 12; $m++) {
                            $months[] = $m;
                        }
                        for ($m = 1; $m <= $end; $m++) {
                            $months[] = $m;
                        }
                    }

                    continue;
                }
            }

            $single = $this->monthNameToNumber($part);
            if ($single) {
                $months[] = $single;
            }
        }

        $months = array_values(array_unique($months));
        sort($months);

        return $months;
    }

    private function monthNameToNumber(string $raw): ?int
    {
        $clean = preg_replace('/[^a-z]/', '', strtolower(trim($raw))) ?? '';
        if ($clean === '') {
            return null;
        }
        if (isset(self::MONTH_NAME_MAP[$clean])) {
            return self::MONTH_NAME_MAP[$clean];
        }
        $prefix = substr($clean, 0, 3);

        return self::MONTH_NAME_MAP[$prefix] ?? null;
    }

    /**
     * @param  array<int, int>  $months
     */
    public function formatMonthsLabel(array $months): string
    {
        if ($months === []) {
            return 'Januari–Desember';
        }
        sort($months);
        $count = count($months);
        if ($count === 12) {
            return 'Januari–Desember';
        }
        if ($count > 2 && ($months[$count - 1] - $months[0] + 1) === $count) {
            return self::MONTH_LABELS[$months[0]].'–'.self::MONTH_LABELS[$months[$count - 1]];
        }

        return implode(', ', array_map(static fn (int $m) => self::MONTH_LABELS[$m], $months));
    }
}
