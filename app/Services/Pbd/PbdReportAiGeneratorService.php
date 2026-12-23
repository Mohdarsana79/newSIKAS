<?php

namespace App\Services\Pbd;

use App\Models\PbdPlan;
use App\Models\PbdReport;
use App\Models\User;
use App\Services\Ai\AiLlmService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PbdReportAiGeneratorService
{
    public function __construct(
        protected AiLlmService $aiLlm,
        protected PbdReportTemplateBuilder $templateBuilder,
    ) {}

    /**
     * Generate one narrative section with AI, grounded strictly on deterministic paired data,
     * and deep-merge into the template fallback so every required field is guaranteed present.
     *
     * @param  array<string, mixed>  $paired
     * @return array{success: bool, section_key?: string, data?: array<string, mixed>, message?: string}
     */
    public function generateSection(User $user, PbdPlan $plan, string $sectionKey, array $paired): array
    {
        if (! in_array($sectionKey, PbdReport::SECTION_KEYS, true)) {
            throw new InvalidArgumentException("Seksi laporan tidak dikenal: {$sectionKey}");
        }

        $fallback = $this->templateBuilder->buildSection($sectionKey, $plan, $paired);
        [$systemPrompt, $userPrompt] = $this->buildPrompts($plan, $sectionKey, $paired, $fallback);

        $response = $this->aiLlm->callChatForUser($user, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ], [
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.35,
            'max_tokens' => 4096,
            'timeout' => 90,
        ]);

        if (! ($response['success'] ?? false)) {
            return [
                'success' => false,
                'message' => (string) ($response['message'] ?? 'Gagal menghasilkan narasi laporan dengan AI.'),
            ];
        }

        $parsed = $this->extractJson((string) ($response['content'] ?? ''));
        if ($parsed === []) {
            Log::warning('PBD Report AI returned empty/invalid JSON', [
                'plan_id' => $plan->id,
                'section_key' => $sectionKey,
            ]);

            return [
                'success' => false,
                'message' => 'Respons AI tidak berupa JSON valid. Silakan coba ulangi seksi ini.',
            ];
        }

        $merged = $this->mergeWithFallback($sectionKey, $fallback, $parsed);

        return [
            'success' => true,
            'section_key' => $sectionKey,
            'data' => $merged,
        ];
    }

    /**
     * @param  array<string, mixed>  $paired
     * @param  array<string, mixed>  $fallback
     * @return array{0: string, 1: string}
     */
    private function buildPrompts(PbdPlan $plan, string $sectionKey, array $paired, array $fallback): array
    {
        $school = $paired['school'];
        $rapor = $paired['rapor'];
        $rkas = $paired['rkas_summary'];
        $tahunRapor = $plan->tahun_rapor;
        $tahunPlan = $plan->tahun_perencanaan;

        $baseFacts = "Satuan Pendidikan: {$school['nama_sekolah']} (NPSN: {$school['npsn']}, Jenjang: {$school['jenjang']}, Status: {$school['status']})\n"
            ."Wilayah: {$school['kecamatan_clean']}, {$school['kabupaten_clean']}, {$school['provinsi_clean']}\n"
            ."Rapor Pendidikan Tahun: {$tahunRapor} -> Tahun Perencanaan: {$tahunPlan}\n"
            .'PTK: '.count($school['ptk'] ?? []).' orang | Murid: '.($school['peserta_didik']['jenis_kelamin']['total'] ?? 0).' orang | Rombel: '.count($school['rombels'] ?? [])."\n"
            .'Sarana Tidak Laik: '.($school['sarana_summary']['total_tidak_laik'] ?? 0)." unit\n"
            .'Total Rancangan RKAS: Rp '.number_format((float) $rkas['grand_total'], 0, ',', '.')." ({$plan->sumber_dana_acuan})\n";

        $commonRules = 'Anda adalah Konsultan Ahli Perencanaan Berbasis Data (PBD), RKJM, dan RKTS/RKT Kemendikdasmen RI. '
            .'Tulis dalam bahasa Indonesia formal, ringkas, tajam, dan siap cetak untuk dokumen dinas. '
            .'DILARANG mengarang angka skor, jumlah murid, atau nominal Rupiah selain fakta yang diberikan. '
            .'Balas HANYA dalam JSON valid tanpa markdown fence.';

        if ($sectionKey === 'intro_analysis') {
            $indicatorLines = collect($rapor['main_indicators'] ?? [])
                ->take(18)
                ->map(static fn (array $i) => "- {$i['kode_indikator']} {$i['nama_indikator']}: {$i['capaian_label']} (skor {$i['skor_sekarang']}, {$i['perubahan_skor_label']})")
                ->implode("\n");

            $validasiLines = implode('; ', $school['validation_notes'] ?? []);

            $system = $commonRules."\nStruktur JSON:\n"
                .'{"kata_pengantar":["paragraf 1","paragraf 2","paragraf 3"],"latar_belakang":["paragraf 1","paragraf 2","paragraf 3"],"tujuan_pbd":["..."],"manfaat_pbd":["..."],"indicator_analyses":[{"kode":"A.1","nama":"...","identifikasi":"...","refleksi":"...","arah_benahi":["..."],"posisi_relatif":"..."}]}';

            $user = $baseFacts
                ."\nCATATAN VALIDASI DAPODIK: ".($validasiLines ?: 'Tidak ada catatan khusus')
                ."\n\nINDIKATOR UTAMA RAPOR PENDIDIKAN:\n{$indicatorLines}";

            return [$system, $user];
        }

        if ($sectionKey === 'rkjm') {
            $rkjmStart = $plan->report?->tahun_rkjm_mulai ?? $tahunPlan;
            $rkjmEnd = $plan->report?->tahun_rkjm_selesai ?? ($tahunPlan + 3);
            $priorities = collect($rapor['priority_indicators'] ?? [])
                ->map(static fn (array $p) => "- {$p['kode']} {$p['nama']} ({$p['capaian_label']}, skor {$p['skor']})")
                ->implode("\n");

            $system = $commonRules."\nStruktur JSON:\n"
                .'{"visi":"...","misi":["5 poin"],"tujuan_empat_tahun":["5 poin"],"swot":{"kekuatan":["..."],"kelemahan":["..."],"peluang":["..."],"ancaman":["..."]},"strategi_swot":[{"label":"Kekuatan–Peluang (SO)","arah":"..."},{"label":"Kelemahan–Peluang (WO)","arah":"..."},{"label":"Kekuatan–Ancaman (ST)","arah":"..."},{"label":"Kelemahan–Ancaman (WT)","arah":"..."}],"arah_anggaran":"..."}';

            $user = $baseFacts
                ."Periode RKJM: {$rkjmStart}–{$rkjmEnd}\n"
                ."PRIORITAS PEMBENAHAN:\n{$priorities}\n"
                .'Catatan Validasi Dapodik: '.implode('; ', $school['validation_notes'] ?? []);

            return [$system, $user];
        }

        if ($sectionKey === 'rkt_programs') {
            $progLines = collect($paired['programs'] ?? [])
                ->take(20)
                ->map(static fn (array $p) => "- {$p['kode']}: {$p['nama']} | Akar: {$p['akar_masalah']} | Waktu: {$p['waktu_label']} | Biaya: Rp ".number_format((float) $p['total_biaya'], 0, ',', '.'))
                ->implode("\n");

            $system = $commonRules."\nStruktur JSON:\n"
                .'{"prinsip_penyusunan":"...","programs":[{"kode":"P01","dasar_masalah":"...","tujuan":"...","sasaran":"...","indikator_keberhasilan":"...","tahapan":[{"langkah":"...","bukti":"..."}],"risiko_antisipasi":"..."}]}'
                ."\nPertahankan kode program (P01, P02, dst.) persis seperti input.";

            $user = $baseFacts
                ."\nDAFTAR PROGRAM RKT DARI RKJP & ARKAS:\n{$progLines}";

            return [$system, $user];
        }

        // monev_closing
        $summaryCount = count($fallback['kesimpulan'] ?? []);
        $system = $commonRules."\nStruktur JSON:\n"
            .'{"monev_tujuan":"...","monev_mekanisme":["4 poin"],"manajemen_risiko":[{"risiko":"...","dampak":"...","mitigasi":"...","pemilik":"..."}],"kesimpulan":["'.$summaryCount.' poin"],"rekomendasi":["4 poin"],"penutup":"..."}';

        $user = $baseFacts
            .'Jumlah Program RKT: '.count($paired['programs'] ?? [])."\n"
            .'Indikator Baik: '.$rapor['counts']['baik'].', Sedang: '.$rapor['counts']['sedang'].', Kurang: '.$rapor['counts']['kurang'].', Belum Memadai: '.$rapor['counts']['belum_memadai']."\n"
            .'Catatan Validasi Dapodik: '.implode('; ', $school['validation_notes'] ?? []);

        return [$system, $user];
    }

    /**
     * @param  array<string, mixed>  $fallback
     * @param  array<string, mixed>  $ai
     * @return array<string, mixed>
     */
    private function mergeWithFallback(string $sectionKey, array $fallback, array $ai): array
    {
        $merged = $fallback;

        if ($sectionKey === 'intro_analysis') {
            foreach (['kata_pengantar', 'latar_belakang', 'tujuan_pbd', 'manfaat_pbd'] as $listKey) {
                if (! empty($ai[$listKey]) && is_array($ai[$listKey])) {
                    $clean = array_values(array_filter(array_map('strval', $ai[$listKey])));
                    if ($clean !== []) {
                        $merged[$listKey] = $clean;
                    }
                }
            }
            if (! empty($ai['indicator_analyses']) && is_array($ai['indicator_analyses'])) {
                $aiByKode = [];
                foreach ($ai['indicator_analyses'] as $row) {
                    if (is_array($row) && ! empty($row['kode'])) {
                        $aiByKode[trim((string) $row['kode'])] = $row;
                    }
                }
                foreach ($merged['indicator_analyses'] as $idx => $baseRow) {
                    $kode = $baseRow['kode'];
                    if (! isset($aiByKode[$kode])) {
                        continue;
                    }
                    $inc = $aiByKode[$kode];
                    $merged['indicator_analyses'][$idx]['identifikasi'] = trim((string) ($inc['identifikasi'] ?? '')) ?: $baseRow['identifikasi'];
                    $merged['indicator_analyses'][$idx]['refleksi'] = trim((string) ($inc['refleksi'] ?? '')) ?: $baseRow['refleksi'];
                    if (! empty($inc['arah_benahi']) && is_array($inc['arah_benahi'])) {
                        $arah = array_values(array_filter(array_map('strval', $inc['arah_benahi'])));
                        if ($arah !== []) {
                            $merged['indicator_analyses'][$idx]['arah_benahi'] = $arah;
                        }
                    }
                }
            }

            return $merged;
        }

        if ($sectionKey === 'rkjm') {
            if (! empty($ai['visi']) && is_string($ai['visi'])) {
                $merged['visi'] = trim($ai['visi']);
            }
            foreach (['misi', 'tujuan_empat_tahun'] as $listKey) {
                if (! empty($ai[$listKey]) && is_array($ai[$listKey])) {
                    $clean = array_values(array_filter(array_map('strval', $ai[$listKey])));
                    if ($clean !== []) {
                        $merged[$listKey] = $clean;
                    }
                }
            }
            if (! empty($ai['swot']) && is_array($ai['swot'])) {
                foreach (['kekuatan', 'kelemahan', 'peluang', 'ancaman'] as $quad) {
                    if (! empty($ai['swot'][$quad]) && is_array($ai['swot'][$quad])) {
                        $clean = array_values(array_filter(array_map('strval', $ai['swot'][$quad])));
                        if ($clean !== []) {
                            $merged['swot'][$quad] = $clean;
                        }
                    }
                }
            }
            if (! empty($ai['strategi_swot']) && is_array($ai['strategi_swot'])) {
                $cleanStrat = [];
                foreach ($ai['strategi_swot'] as $row) {
                    if (is_array($row) && ! empty($row['label']) && ! empty($row['arah'])) {
                        $cleanStrat[] = ['label' => (string) $row['label'], 'arah' => (string) $row['arah']];
                    }
                }
                if ($cleanStrat !== []) {
                    $merged['strategi_swot'] = $cleanStrat;
                }
            }
            if (! empty($ai['arah_anggaran']) && is_string($ai['arah_anggaran'])) {
                $merged['arah_anggaran'] = trim($ai['arah_anggaran']);
            }

            return $merged;
        }

        if ($sectionKey === 'rkt_programs') {
            if (! empty($ai['prinsip_penyusunan']) && is_string($ai['prinsip_penyusunan'])) {
                $merged['prinsip_penyusunan'] = trim($ai['prinsip_penyusunan']);
            }
            if (! empty($ai['programs']) && is_array($ai['programs'])) {
                $aiByKode = [];
                foreach ($ai['programs'] as $row) {
                    if (is_array($row) && ! empty($row['kode'])) {
                        $aiByKode[strtoupper(trim((string) $row['kode']))] = $row;
                    }
                }
                foreach ($merged['programs'] as $idx => $baseProg) {
                    $kode = strtoupper($baseProg['kode']);
                    if (! isset($aiByKode[$kode])) {
                        continue;
                    }
                    $inc = $aiByKode[$kode];
                    foreach (['dasar_masalah', 'tujuan', 'sasaran', 'indikator_keberhasilan', 'risiko_antisipasi'] as $field) {
                        if (! empty($inc[$field]) && is_string($inc[$field])) {
                            $merged['programs'][$idx][$field] = trim($inc[$field]);
                        }
                    }
                    if (! empty($inc['tahapan']) && is_array($inc['tahapan'])) {
                        $tahapan = [];
                        foreach ($inc['tahapan'] as $step) {
                            if (is_array($step) && ! empty($step['langkah'])) {
                                $tahapan[] = [
                                    'langkah' => (string) $step['langkah'],
                                    'bukti' => (string) ($step['bukti'] ?? 'Dokumen / foto kegiatan'),
                                ];
                            }
                        }
                        if ($tahapan !== []) {
                            $merged['programs'][$idx]['tahapan'] = $tahapan;
                        }
                    }
                }
            }

            return $merged;
        }

        // monev_closing
        foreach (['monev_tujuan', 'penutup'] as $textKey) {
            if (! empty($ai[$textKey]) && is_string($ai[$textKey])) {
                $merged[$textKey] = trim($ai[$textKey]);
            }
        }
        foreach (['monev_mekanisme', 'kesimpulan', 'rekomendasi'] as $listKey) {
            if (! empty($ai[$listKey]) && is_array($ai[$listKey])) {
                $clean = array_values(array_filter(array_map('strval', $ai[$listKey])));
                if ($clean !== []) {
                    $merged[$listKey] = $clean;
                }
            }
        }
        if (! empty($ai['manajemen_risiko']) && is_array($ai['manajemen_risiko'])) {
            $risks = [];
            foreach ($ai['manajemen_risiko'] as $row) {
                if (is_array($row) && ! empty($row['risiko'])) {
                    $risks[] = [
                        'risiko' => (string) $row['risiko'],
                        'dampak' => (string) ($row['dampak'] ?? '-'),
                        'mitigasi' => (string) ($row['mitigasi'] ?? '-'),
                        'pemilik' => (string) ($row['pemilik'] ?? 'Kepala Sekolah'),
                    ];
                }
            }
            if ($risks !== []) {
                $merged['manajemen_risiko'] = $risks;
            }
        }

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJson(string $raw): array
    {
        $clean = trim($raw);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/im', '', $clean) ?? $clean;
        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
