<?php

namespace App\Services\Pbd;

use App\Models\KodeKegiatan;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use App\Models\PbdRkjpItem;
use App\Models\RefBarang;
use App\Models\RefSatuan;
use App\Models\User;
use App\Services\Ai\AiLlmService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PbdAiPlannerService
{
    public function __construct(
        protected AiLlmService $aiLlm,
    ) {}

    /**
     * Menganalisis capaian Rapor Pendidikan (Merah/Kuning/Hijau) dan menyusun ringkasan eksekutif PBD.
     *
     * @return array{success: bool, data?: array<string, mixed>, message?: string}
     */
    public function analyzeRapor(User $user, PbdPlan $plan): array
    {
        $indicators = $plan->indicators()->get();
        $recommendations = $plan->recommendations()
            ->where('sumber_sheet', PbdRaporRecommendation::SHEET_PRIORITAS)
            ->orderBy('no_urut')
            ->get();

        if ($indicators->isEmpty() && $recommendations->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Data indikator Rapor Pendidikan belum tersedia. Silakan unggah file Excel Rapor Pendidikan terlebih dahulu.',
            ];
        }

        $counts = [
            'belum_memadai' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI)->count(),
            'kurang' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_KURANG)->count(),
            'sedang' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_SEDANG)->count(),
            'baik' => $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_BAIK)->count(),
            'total' => $indicators->count(),
        ];

        $kurangLines = $indicators->whereIn('capaian_level', [
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            PbdRaporIndicator::CAPAIAN_KURANG,
        ])
            ->map(fn ($i) => sprintf('- [%s] %s | Skor: %s | Perubahan: %s', $i->kode_indikator ?? '-', $i->nama_indikator, $i->skor_sekarang ?? '-', $i->perubahan_skor_label ?? '-'))
            ->take(25)
            ->implode("\n");

        $sedangTurunLines = $indicators->filter(fn ($i) => $i->capaian_level === PbdRaporIndicator::CAPAIAN_SEDANG || $i->perubahan_arah === 'turun')
            ->map(fn ($i) => sprintf('- [%s] %s (%s) | Skor: %s | Perubahan: %s', $i->kode_indikator ?? '-', $i->nama_indikator, strtoupper($i->capaian_level), $i->skor_sekarang ?? '-', $i->perubahan_skor_label ?? '-'))
            ->take(20)
            ->implode("\n");

        $baikLines = $indicators->where('capaian_level', PbdRaporIndicator::CAPAIAN_BAIK)
            ->where('is_parent', true)
            ->map(fn ($i) => sprintf('- [%s] %s | Skor: %s', $i->kode_indikator ?? '-', $i->nama_indikator, $i->skor_sekarang ?? '-'))
            ->take(10)
            ->implode("\n");

        $rekomLines = $recommendations->take(12)
            ->map(fn ($r) => sprintf('%d. %s (%s, skor %s) -> Akar: %s -> Benahi: %s', $r->no_urut, $r->identifikasi_nama, $r->capaian_label ?: strtoupper($r->capaian_level), $r->skor ?? '-', $r->akar_masalah_l2 ?? $r->akar_masalah_l1 ?? '-', mb_substr($r->kegiatan_benahi, 0, 180)))
            ->implode("\n");

        $systemPrompt = <<<'PROMPT'
Anda adalah Konsultan Ahli Perencanaan Berbasis Data (PBD) & Penganggaran BOSP Kemendikdasmen RI.
Analisis data Rapor Pendidikan sekolah secara tajam, realistis, dan terstruktur untuk perencanaan tahun anggaran berikutnya.
Balas HANYA dalam format JSON valid tanpa markdown tambahan dengan struktur tepat:
{
  "ringkasan_eksekutif": "string (2-3 kalimat kondisi menyeluruh sekolah)",
  "kekuatan_utama": ["string (3-4 poin indikator baik/unggul)"],
  "masalah_prioritas": [
    {
      "kode": "string (misal A.3 atau D.1.5)",
      "nama": "string",
      "capaian": "belum_memadai|kurang|sedang|baik",
      "skor": "string",
      "alasan_prioritas": "string (1-2 kalimat mengapa mendesak dibenahi)"
    }
  ],
  "strategi_benahi": ["string (4-6 langkah strategis konkret tahun depan)"],
  "catatan_penganggaran": "string (arahan proporsi kegiatan tanpa biaya vs kegiatan berbiaya BOSP)"
}
PROMPT;

        $userPrompt = "Satuan Pendidikan: {$plan->nama_satuan} (NPSN: {$plan->npsn})\n"
            ."Rapor Pendidikan Tahun: {$plan->tahun_rapor} -> Untuk Perencanaan Tahun: {$plan->tahun_perencanaan}\n"
            ."Sumber Dana Acuan: {$plan->sumber_dana_acuan} | Target Pagu: Rp ".number_format($plan->target_pagu_anggaran, 0, ',', '.')."\n"
            ."Statistik Capaian: Belum Memadai={$counts['belum_memadai']}, Kurang (Merah)={$counts['kurang']}, Sedang (Kuning)={$counts['sedang']}, Baik (Hijau)={$counts['baik']}, Total={$counts['total']}\n\n"
            ."INDIKATOR CAPAIAN BELUM MEMADAI / KURANG (MERAH):\n".($kurangLines ?: '- Tidak ada')."\n\n"
            ."INDIKATOR SEDANG / MENGALAMI PENURUNAN:\n".($sedangTurunLines ?: '- Tidak ada')."\n\n"
            ."INDIKATOR UTAMA CAPAIAN BAIK (HIJAU):\n".($baikLines ?: '- Tidak ada')."\n\n"
            ."REKOMENDASI PRIORITAS KEMENDIKDASMEN (2.2):\n".($rekomLines ?: '- Tidak tersedia');

        $res = $this->aiLlm->callChatForUser($user, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ], [
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.3,
            'max_tokens' => 4096,
            'timeout' => 90,
        ]);

        if (! ($res['success'] ?? false)) {
            return [
                'success' => false,
                'message' => $res['message'] ?? 'Gagal menganalisis Rapor Pendidikan dengan AI.',
            ];
        }

        $parsed = $this->extractJsonPayload((string) ($res['content'] ?? ''));
        if (empty($parsed['ringkasan_eksekutif']) && ! empty($res['reasoning_content'])) {
            $parsed = $this->extractJsonPayload((string) $res['reasoning_content']);
        }
        if (empty($parsed['ringkasan_eksekutif'])) {
            $finishReason = $res['finish_reason'] ?? null;
            Log::warning('PBD AI analyzeRapor invalid JSON payload', [
                'plan_id' => $plan->id,
                'provider_used' => $res['provider_used'] ?? null,
                'model_used' => $res['model_used'] ?? null,
                'finish_reason' => $finishReason,
                'content_length' => strlen((string) ($res['content'] ?? '')),
                'reasoning_length' => strlen((string) ($res['reasoning_content'] ?? '')),
            ]);

            $message = $this->isTruncatedFinishReason($finishReason)
                ? 'Respons AI terpotong (batas token model tercapai sebelum output selesai). Silakan coba ulangi atau gunakan model AI yang lebih ringan.'
                : 'Respons AI tidak sesuai format JSON yang diharapkan. Silakan coba lagi.';

            return [
                'success' => false,
                'message' => $message,
            ];
        }

        $normalized = [
            'ringkasan_eksekutif' => (string) ($parsed['ringkasan_eksekutif'] ?? ''),
            'kekuatan_utama' => array_values(array_filter(array_map('strval', (array) ($parsed['kekuatan_utama'] ?? [])))),
            'masalah_prioritas' => array_values(array_map(fn ($m): array => [
                'kode' => (string) ($m['kode'] ?? '-'),
                'nama' => (string) ($m['nama'] ?? '-'),
                'capaian' => $this->normalizeAiCapaianLevel($m['capaian'] ?? null),
                'skor' => (string) ($m['skor'] ?? '-'),
                'alasan_prioritas' => (string) ($m['alasan_prioritas'] ?? ''),
            ], array_filter((array) ($parsed['masalah_prioritas'] ?? []), 'is_array'))),
            'strategi_benahi' => array_values(array_filter(array_map('strval', (array) ($parsed['strategi_benahi'] ?? [])))),
            'catatan_penganggaran' => (string) ($parsed['catatan_penganggaran'] ?? ''),
        ];

        return [
            'success' => true,
            'data' => $normalized,
        ];
    }

    /**
     * Menghasilkan draf RKJP/RKT untuk pratinjau (BELUM disimpan ke database).
     *
     * @param  array{focus?: string, max_items?: int, catatan_sekolah?: string}  $options
     * @return array{success: bool, items?: array<int, array<string, mixed>>, message?: string}
     */
    public function suggestRkjpDraft(User $user, PbdPlan $plan, array $options = []): array
    {
        $focus = in_array(($options['focus'] ?? ''), ['kurang', 'kurang_sedang', 'semua'], true)
            ? $options['focus']
            : 'kurang_sedang';
        $maxItems = max(3, min(20, (int) ($options['max_items'] ?? 8)));
        $catatanSekolah = trim((string) ($options['catatan_sekolah'] ?? ''));

        $allowedLevels = match ($focus) {
            'kurang' => [PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI, PbdRaporIndicator::CAPAIAN_KURANG],
            'kurang_sedang' => [PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI, PbdRaporIndicator::CAPAIAN_KURANG, PbdRaporIndicator::CAPAIAN_SEDANG],
            default => [PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI, PbdRaporIndicator::CAPAIAN_KURANG, PbdRaporIndicator::CAPAIAN_SEDANG, PbdRaporIndicator::CAPAIAN_BAIK],
        };

        $rekomQuery = $plan->recommendations()
            ->reorder()
            ->whereIn('capaian_level', $allowedLevels)
            ->orderByRaw("CASE WHEN sumber_sheet = 'prioritas' THEN 0 ELSE 1 END")
            ->orderBy('no_urut');

        $rekom = $rekomQuery->take(24)->get();
        if ($rekom->isEmpty()) {
            $rekom = $plan->recommendations()
                ->reorder()
                ->orderByRaw("CASE WHEN sumber_sheet = 'prioritas' THEN 0 ELSE 1 END")
                ->orderBy('no_urut')
                ->take(20)
                ->get();
        }

        $contextBlock = '';
        if ($rekom->isNotEmpty()) {
            $contextBlock = $rekom->map(function ($r) {
                $arkasHint = ! empty($r->kegiatan_arkas_list) ? implode('; ', array_slice($r->kegiatan_arkas_list, 0, 4)) : '-';

                return sprintf(
                    'ID:%d | Sheet:%s | Kode:%s | Identifikasi:%s | Capaian:%s (%s) | Akar_L2:%s | Benahi:%s | Inspirasi:%s | Contoh_ARKAS:%s',
                    $r->id,
                    $r->sumber_sheet,
                    $r->identifikasi_kode ?? '-',
                    $r->identifikasi_nama,
                    $r->capaian_level,
                    $r->skor ?? '-',
                    $r->akar_masalah_l2 ?? $r->akar_masalah_l1 ?? '-',
                    mb_substr($r->kegiatan_benahi, 0, 220),
                    mb_substr((string) $r->inspirasi_kegiatan_benahi, 0, 320),
                    mb_substr($arkasHint, 0, 220)
                );
            })->implode("\n");
        } else {
            $indicators = $plan->indicators()
                ->whereIn('capaian_level', $allowedLevels)
                ->take(25)
                ->get();

            if ($indicators->isEmpty()) {
                return [
                    'success' => false,
                    'message' => 'Tidak ada indikator atau rekomendasi yang cocok untuk dijadikan draf RKJP.',
                ];
            }

            $contextBlock = $indicators->map(fn ($i) => sprintf(
                'ID:null | Kode:%s | Indikator:%s | Capaian:%s (%s) | Definisi:%s',
                $i->kode_indikator ?? '-',
                $i->nama_indikator,
                $i->capaian_level,
                $i->skor_sekarang ?? '-',
                mb_substr((string) $i->definisi_capaian, 0, 200)
            ))->implode("\n");
        }

        $systemPrompt = <<<'PROMPT'
Anda adalah perencana PBD sekolah Indonesia untuk menyusun Lembar Kerja RKJP/RKT (Rencana Kerja Jangka Pendek) berdasarkan Rapor Pendidikan.
Ketentuan penting:
1. Prioritaskan indikator Capaian "belum_memadai" (Belum Memadai) dan "kurang" (Merah), lalu "sedang" (Kuning), lalu penguatan indikator "baik" sesuai fokus yang diminta.
2. Kombinasikan kegiatan yang membutuhkan biaya ("butuh_biaya": true, misal pengadaan buku/alat, honor narasumber, pelatihan) dan kegiatan tanpa biaya ("butuh_biaya": false, misal komunitas belajar mingguan, supervisi internal, pembiasaan kelas) secara realistis.
3. Jika merujuk data rekomendasi dengan ID angka, sertakan "recommendation_id" yang tepat.
4. Tulis setiap field secara ringkas, jelas, dan padat (maksimal 1-2 kalimat per field) agar seluruh item JSON selesai utuh tanpa terpotong.
Balas HANYA dalam JSON valid tanpa markdown dengan format:
{
  "items": [
    {
      "recommendation_id": 123,
      "kode_indikator": "A.3",
      "capaian_level": "kurang",
      "identifikasi": "A.3 Karakter",
      "akar_masalah": "A.3.12 Kemandirian",
      "kegiatan_benahi": "Ringkasan kegiatan benahi yang jelas",
      "penjelasan_implementasi": "Rincian langkah implementasi konkret di sekolah",
      "butuh_biaya": true,
      "alasan": "Penjelasan singkat mengapa prioritas & butuh/tidak butuh biaya"
    }
  ]
}
PROMPT;

        $userPrompt = "Sekolah: {$plan->nama_satuan} | Rapor {$plan->tahun_rapor} -> Rencana {$plan->tahun_perencanaan}\n"
            ."Fokus Capaian: {$focus} | Jumlah Maksimal Baris: {$maxItems}\n"
            .($catatanSekolah !== '' ? "Catatan Khusus Sekolah: {$catatanSekolah}\n" : '')
            ."\nDATA REKOMENDASI & INDIKATOR RAPOR:\n{$contextBlock}";

        $res = $this->aiLlm->callChatForUser($user, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ], [
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.35,
            'max_tokens' => 12288,
            'timeout' => 120,
        ]);

        if (! ($res['success'] ?? false)) {
            return [
                'success' => false,
                'message' => $res['message'] ?? 'Gagal membuat draf RKJP dengan AI.',
            ];
        }

        $rawItems = $this->extractItemsFromAiResult($res, ['items', 'rkjp_items', 'data']);

        if (empty($rawItems) && $this->isTruncatedFinishReason($res['finish_reason'] ?? null)) {
            $retryRes = $this->aiLlm->callChatForUser($user, [
                ['role' => 'system', 'content' => $systemPrompt."\nKeluarkan JSON valid saja tanpa penjelasan atau teks tambahan."],
                ['role' => 'user', 'content' => $userPrompt],
            ], [
                'temperature' => 0.25,
                'max_tokens' => 16384,
                'timeout' => 120,
            ]);
            if ($retryRes['success'] ?? false) {
                $res = $retryRes;
                $rawItems = $this->extractItemsFromAiResult($res, ['items', 'rkjp_items', 'data']);
            }
        }

        if (empty($rawItems)) {
            $finishReason = $res['finish_reason'] ?? null;
            Log::warning('PBD AI suggestRkjpDraft returned empty items', [
                'plan_id' => $plan->id,
                'provider_used' => $res['provider_used'] ?? null,
                'model_used' => $res['model_used'] ?? null,
                'finish_reason' => $finishReason,
                'content_preview' => mb_substr((string) ($res['content'] ?? ''), 0, 500),
                'reasoning_length' => strlen((string) ($res['reasoning_content'] ?? '')),
            ]);

            $message = $this->isTruncatedFinishReason($finishReason)
                ? 'Respons AI terpotong karena jumlah baris terlalu banyak. Coba kurangi Jumlah Usulan Baris (misal 8–12) lalu ulangi.'
                : 'AI tidak mengembalikan item RKJP. Silakan coba ulangi.';

            return [
                'success' => false,
                'message' => $message,
            ];
        }

        $validRecIds = $rekom->pluck('id')->all();
        $items = [];

        foreach (array_slice($rawItems, 0, $maxItems) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $recId = isset($row['recommendation_id']) && is_numeric($row['recommendation_id'])
                ? (int) $row['recommendation_id']
                : null;
            if ($recId !== null && ! in_array($recId, $validRecIds, true)) {
                $recId = null;
            }

            $capaian = $this->normalizeAiCapaianLevel($row['capaian_level'] ?? null);

            $items[] = [
                'recommendation_id' => $recId,
                'kode_indikator' => trim((string) ($row['kode_indikator'] ?? '')) ?: null,
                'capaian_level' => $capaian,
                'identifikasi' => trim((string) ($row['identifikasi'] ?? '-')) ?: '-',
                'akar_masalah' => trim((string) ($row['akar_masalah'] ?? '-')) ?: '-',
                'kegiatan_benahi' => trim((string) ($row['kegiatan_benahi'] ?? '-')) ?: '-',
                'penjelasan_implementasi' => trim((string) ($row['penjelasan_implementasi'] ?? '-')) ?: '-',
                'butuh_biaya' => (bool) ($row['butuh_biaya'] ?? false),
                'alasan' => trim((string) ($row['alasan'] ?? '')),
            ];
        }

        return [
            'success' => true,
            'items' => $items,
        ];
    }

    /**
     * Merinci item RKJP berbiaya menjadi draf Lembar Kerja ARKAS untuk pratinjau (BELUM disimpan ke database).
     * Otomatis membagi permintaan per batch kecil (maks. 3 item RKJP) dan melakukan retry saat token terpotong.
     *
     * @param  array<int, int>  $rkjpItemIds
     * @param  array{catatan_anggaran?: string}  $options
     * @return array{success: bool, items?: array<int, array<string, mixed>>, total_estimasi?: float, warnings?: array<int, string>, message?: string}
     */
    public function suggestArkasDraft(User $user, PbdPlan $plan, array $rkjpItemIds = [], array $options = []): array
    {
        $query = $plan->rkjpItems()
            ->with('recommendation')
            ->where('butuh_biaya', true);

        if (! empty($rkjpItemIds)) {
            $query->whereIn('id', $rkjpItemIds);
        }

        $rkjpItems = $query->get();
        if ($rkjpItems->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Tidak ada item RKJP bertanda "Membutuhkan Biaya = Ya" untuk dirincikan.',
            ];
        }

        $existingTotal = (float) $plan->arkasItems()->sum('total');
        $targetPagu = (float) $plan->target_pagu_anggaran;
        $runningSisaPagu = $targetPagu > 0 ? max(0.0, $targetPagu - $existingTotal) : 0.0;

        $allKodeRefs = KodeKegiatan::query()
            ->where('tahun', $plan->tahun_perencanaan)
            ->orderBy('kode')
            ->take(100)
            ->get(['kode', 'uraian']);

        if ($allKodeRefs->isEmpty()) {
            $allKodeRefs = KodeKegiatan::query()
                ->orderByDesc('tahun')
                ->orderBy('kode')
                ->take(100)
                ->get(['kode', 'uraian']);
        }

        $satuanList = array_slice(RefSatuan::activeOptions(), 0, 35);
        $catatanAnggaran = trim((string) ($options['catatan_anggaran'] ?? ''));

        $systemPrompt = <<<'PROMPT'
Anda adalah Bendahara BOSP berpengalaman di aplikasi ARKAS Kemendikdasmen.
Ubah setiap item RKJP berbiaya menjadi rincian belanja di Lembar Kerja Rancangan ARKAS yang logis, hemat, wajar, dan patuh aturan BOSP.
Aturan:
1. Pilih nama "kegiatan_arkas" yang paling cocok dengan Padanan ARKAS resmi dari Rapor Pendidikan (atau referensi kode kegiatan ARKAS).
2. Jika tersedia referensi kode di daftar "REFERENSI KODE KEGIATAN", isi "kode_kegiatan_ref" dengan kodenya; jika tidak yakin isi null.
3. Bila daftar "KATALOG SSH ARKAS RESMI" tersedia, pilih barang/jasa yang paling sesuai dari katalog tersebut:
   - Salin PERSIS "id_barang_ssh" (SSH_ID), "uraian_kegiatan_arkas" (Uraian SSH), dan kode rekening SSH menjadi field "kode_rekening_ref".
   - Gunakan satuan dari katalog SSH tersebut dan pastikan "harga_satuan" TIDAK MELEBIHI "Batas_Atas" SSH (bila Batas_Atas > 0).
4. Wajib isi juga "uraian_sikas": uraian belanja bahasa Indonesia singkat, jelas, spesifik kegiatan sekolah, dan tidak rancu.
5. "bulan_dianggarkan" gunakan nama bulan Indonesia yang wajar (misal "Maret" atau "April, Oktober").
6. Jika sisa target pagu anggaran > 0, jaga agar total keseluruhan TIDAK melebihi sisa pagu tersebut.
7. Tulis uraian dan penjelasan secara ringkas (maksimal 1-2 kalimat) agar seluruh item JSON selesai utuh tanpa terpotong.
Balas HANYA dalam JSON valid tanpa markdown dengan format:
{
  "items": [
    {
      "rkjp_item_id": 12,
      "kegiatan_benahi": "string",
      "penjelasan_implementasi": "string",
      "kegiatan_arkas": "string",
      "kode_kegiatan_ref": "07.05.01",
      "id_barang_ssh": "string SSH_ID atau null",
      "uraian_kegiatan_arkas": "string",
      "kode_rekening_ref": "5.1.02.02.01.0003",
      "uraian_sikas": "string",
      "bulan_dianggarkan": "Mei",
      "jumlah": 2,
      "satuan": "Orang/Kali",
      "harga_satuan": 250000
    }
  ]
}
PROMPT;

        $chunks = $rkjpItems->chunk(3);
        $validRkjpIds = $rkjpItems->pluck('id')->all();
        $normalizedItems = [];
        $totalEstimasi = 0.0;
        $warnings = [];
        $lastError = null;
        $lastTruncated = false;

        foreach ($chunks as $chunkIndex => $chunk) {
            $chunk = $chunk->values();
            $batchResult = $this->requestArkasChunk(
                $user,
                $plan,
                $chunk,
                $allKodeRefs,
                $satuanList,
                $catatanAnggaran,
                $targetPagu,
                $existingTotal + $totalEstimasi,
                $runningSisaPagu,
                $systemPrompt,
                $validRkjpIds,
                25,
                true
            );

            // Auto-retry when empty and truncated
            if (! ($batchResult['success'] ?? false) && ($batchResult['truncated'] ?? false)) {
                if ($chunk->count() > 1) {
                    $subItems = [];
                    $subWarnings = [];
                    $subLastErr = null;
                    $subLastTrunc = false;

                    foreach ($chunk as $singleItem) {
                        $singleRes = $this->requestArkasChunk(
                            $user,
                            $plan,
                            collect([$singleItem]),
                            $allKodeRefs,
                            $satuanList,
                            $catatanAnggaran,
                            $targetPagu,
                            $existingTotal + $totalEstimasi,
                            $runningSisaPagu,
                            $systemPrompt,
                            $validRkjpIds,
                            15,
                            true
                        );

                        if (! ($singleRes['success'] ?? false) && ($singleRes['truncated'] ?? false)) {
                            $singleRes = $this->requestArkasChunk(
                                $user,
                                $plan,
                                collect([$singleItem]),
                                $allKodeRefs,
                                $satuanList,
                                $catatanAnggaran,
                                $targetPagu,
                                $existingTotal + $totalEstimasi,
                                $runningSisaPagu,
                                $systemPrompt."\nKeluarkan JSON valid saja tanpa teks pengantar.",
                                $validRkjpIds,
                                15,
                                false
                            );
                        }

                        if ($singleRes['success'] ?? false) {
                            foreach ($singleRes['items'] as $it) {
                                $subItems[] = $it;
                                $totalEstimasi += (float) $it['total'];
                                if ($targetPagu > 0) {
                                    $runningSisaPagu = max(0.0, $runningSisaPagu - (float) $it['total']);
                                }
                            }
                        } else {
                            $subLastErr = $singleRes['message'] ?? null;
                            $subLastTrunc = (bool) ($singleRes['truncated'] ?? false);
                            $subWarnings[] = "Item \"{$singleItem->kegiatan_benahi}\" gagal dirincikan: ".($subLastErr ?: 'Output kosong');
                        }
                    }

                    if ($subItems !== []) {
                        array_push($normalizedItems, ...$subItems);
                        array_push($warnings, ...$subWarnings);

                        continue;
                    }

                    $lastError = $subLastErr ?? $batchResult['message'] ?? null;
                    $lastTruncated = $subLastTrunc || (bool) ($batchResult['truncated'] ?? false);
                    $warnings[] = 'Batch '.($chunkIndex + 1).' gagal: '.($lastError ?: 'Output kosong');

                    continue;
                }

                // Single-item chunk: retry once omitting response_format
                $batchResult = $this->requestArkasChunk(
                    $user,
                    $plan,
                    $chunk,
                    $allKodeRefs,
                    $satuanList,
                    $catatanAnggaran,
                    $targetPagu,
                    $existingTotal + $totalEstimasi,
                    $runningSisaPagu,
                    $systemPrompt."\nKeluarkan JSON valid saja tanpa teks pengantar.",
                    $validRkjpIds,
                    15,
                    false
                );
            }

            if ($batchResult['success'] ?? false) {
                foreach ($batchResult['items'] as $it) {
                    $normalizedItems[] = $it;
                    $totalEstimasi += (float) $it['total'];
                    if ($targetPagu > 0) {
                        $runningSisaPagu = max(0.0, $runningSisaPagu - (float) $it['total']);
                    }
                }
            } else {
                $lastError = $batchResult['message'] ?? $lastError;
                $lastTruncated = $lastTruncated || (bool) ($batchResult['truncated'] ?? false);
                if ($chunks->count() > 1) {
                    $warnings[] = 'Batch '.($chunkIndex + 1).' gagal dirincikan: '.($batchResult['message'] ?? 'Output kosong');
                }
            }
        }

        if ($normalizedItems === []) {
            $message = $lastTruncated
                ? 'Respons AI terpotong (batas token model tercapai sebelum output selesai). Coba pilih lebih sedikit item RKJP atau ganti model AI yang tidak kehabisan token thinking.'
                : ($lastError ?: 'AI tidak menghasilkan rincian Lembar Kerja ARKAS. Silakan coba ulangi.');

            return [
                'success' => false,
                'message' => $message,
            ];
        }

        $response = [
            'success' => true,
            'items' => $normalizedItems,
            'total_estimasi' => round($totalEstimasi, 2),
        ];

        if ($warnings !== []) {
            $response['warnings'] = $warnings;
        }

        return $response;
    }

    /**
     * Execute one ARKAS draft LLM request for a small chunk of RKJP items and normalize output rows.
     *
     * @param  Collection<int, PbdRkjpItem>  $chunk
     * @param  Collection<int, KodeKegiatan>  $allKodeRefs
     * @param  array<int, string>  $satuanList
     * @param  array<int, int>  $validRkjpIds
     * @return array{success: bool, items?: array<int, array<string, mixed>>, truncated?: bool, message?: string}
     */
    private function requestArkasChunk(
        User $user,
        PbdPlan $plan,
        Collection $chunk,
        Collection $allKodeRefs,
        array $satuanList,
        string $catatanAnggaran,
        float $targetPagu,
        float $alreadyBudgeted,
        float $sisaPagu,
        string $systemPrompt,
        array $validRkjpIds,
        int $sshMaxItems,
        bool $useJsonResponseFormat,
    ): array {
        $sshCandidates = $this->collectRelevantSshCandidates((int) $plan->tahun_perencanaan, $chunk, $catatanAnggaran, $sshMaxItems);
        $sshById = $sshCandidates->keyBy('id_barang');

        $chunkHaystack = mb_strtolower($chunk->map(fn (PbdRkjpItem $i) => "{$i->identifikasi} {$i->kegiatan_benahi} {$i->penjelasan_implementasi}")->implode(' '));
        $kodeRefs = $allKodeRefs->sortByDesc(function (KodeKegiatan $k) use ($chunkHaystack): int {
            $words = array_filter(preg_split('/\s+/', mb_strtolower((string) $k->uraian)) ?: [], static fn (string $w) => mb_strlen($w) >= 4);
            $score = 0;
            foreach ($words as $w) {
                if (str_contains($chunkHaystack, $w)) {
                    $score++;
                }
            }

            return $score;
        })->take(25)->values();

        $rkjpLines = $chunk->map(function (PbdRkjpItem $item) {
            $arkasList = $item->recommendation?->kegiatan_arkas_list ?? [];

            return sprintf(
                'RKJP_ID:%d | Identifikasi:%s | Benahi:%s | Implementasi:%s | Padanan_ARKAS:%s',
                $item->id,
                $item->identifikasi,
                $item->kegiatan_benahi,
                $item->penjelasan_implementasi,
                ! empty($arkasList) ? implode('; ', array_slice($arkasList, 0, 5)) : '-'
            );
        })->implode("\n");

        $kodeRefBlock = $kodeRefs->map(fn ($k) => "{$k->kode} - {$k->uraian}")->implode("\n");
        $sshCatalogBlock = $sshCandidates->map(fn (RefBarang $b) => sprintf(
            'SSH_ID:%s | Uraian:%s | Rek:%s | Satuan:%s | Batas_Atas:%s',
            $b->id_barang,
            $b->nama_barang,
            $b->kode_rekening ?: '-',
            $b->satuan ?: 'unit',
            $b->batas_atas ? (string) ((int) round((float) $b->batas_atas)) : '0'
        ))->implode("\n");

        $paguNote = $targetPagu > 0
            ? sprintf('Target Pagu Total: Rp %s | Sudah Dianggarkan: Rp %s | Sisa Pagu Tersedia: Rp %s', number_format($targetPagu, 0, ',', '.'), number_format($alreadyBudgeted, 0, ',', '.'), number_format($sisaPagu, 0, ',', '.'))
            : 'Target Pagu belum ditetapkan (gunakan estimasi harga satuan wajar standar sekolah Indonesia).';

        $userPrompt = "Sekolah: {$plan->nama_satuan} | Tahun Perencanaan: {$plan->tahun_perencanaan} | Sumber Dana: {$plan->sumber_dana_acuan}\n"
            ."{$paguNote}\n"
            .($catatanAnggaran !== '' ? "Catatan Penganggaran Sekolah: {$catatanAnggaran}\n" : '')
            .'SATUAN BAKU: '.implode(', ', $satuanList)."\n\n"
            ."DAFTAR ITEM RKJP YANG PERLU DIRINCI:\n{$rkjpLines}\n\n"
            .($sshCatalogBlock !== '' ? "KATALOG SSH ARKAS RESMI (GUNAKAN SEBAGAI ACUAN URAIAN ARKAS, KODE REKENING & BATAS ATAS):\n{$sshCatalogBlock}\n\n" : '')
            .($kodeRefBlock !== '' ? "REFERENSI KODE KEGIATAN ARKAS:\n{$kodeRefBlock}" : '');

        $options = [
            'temperature' => 0.3,
            'max_tokens' => 16384,
            'timeout' => 120,
        ];
        if ($useJsonResponseFormat) {
            $options['response_format'] = ['type' => 'json_object'];
        }

        $res = $this->aiLlm->callChatForUser($user, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ], $options);

        if (! ($res['success'] ?? false)) {
            return [
                'success' => false,
                'truncated' => false,
                'message' => (string) ($res['message'] ?? 'Gagal merincikan Lembar Kerja ARKAS dengan AI.'),
            ];
        }

        $rawItems = $this->extractItemsFromAiResult($res, ['items', 'arkas_items', 'data']);
        if (empty($rawItems)) {
            $finishReason = $res['finish_reason'] ?? null;
            $truncated = $this->isTruncatedFinishReason($finishReason);

            Log::warning('PBD AI suggestArkasDraft returned empty items', [
                'plan_id' => $plan->id,
                'provider_used' => $res['provider_used'] ?? null,
                'model_used' => $res['model_used'] ?? null,
                'finish_reason' => $finishReason,
                'content_length' => strlen((string) ($res['content'] ?? '')),
                'reasoning_length' => strlen((string) ($res['reasoning_content'] ?? '')),
                'content_preview' => mb_substr((string) ($res['content'] ?? ''), 0, 500),
            ]);

            return [
                'success' => false,
                'truncated' => $truncated,
                'message' => $truncated
                    ? 'Respons AI terpotong (batas token model tercapai sebelum output selesai). Coba pilih lebih sedikit item RKJP atau gunakan model AI yang tidak kehabisan token thinking.'
                    : 'AI tidak menghasilkan rincian Lembar Kerja ARKAS. Silakan coba ulangi.',
            ];
        }

        $items = [];
        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rkjpId = isset($row['rkjp_item_id']) && is_numeric($row['rkjp_item_id'])
                ? (int) $row['rkjp_item_id']
                : null;
            if ($rkjpId !== null && ! in_array($rkjpId, $validRkjpIds, true)) {
                $rkjpId = null;
            }

            $jumlah = max(0.01, (float) ($row['jumlah'] ?? 1));
            $hargaSatuan = max(0.0, (float) ($row['harga_satuan'] ?? 0));
            $satuan = trim((string) ($row['satuan'] ?? 'unit')) ?: 'unit';
            $uraianArkas = trim((string) ($row['uraian_kegiatan_arkas'] ?? '-')) ?: '-';
            $kodeRekening = trim((string) ($row['kode_rekening_ref'] ?? '')) ?: null;
            $idBarangSsh = trim((string) ($row['id_barang_ssh'] ?? '')) ?: null;
            $batasAtasSsh = null;

            if ($idBarangSsh !== null) {
                $sshRow = $sshById->get($idBarangSsh) ?? RefBarang::query()->where('id_barang', $idBarangSsh)->first();
                if ($sshRow instanceof RefBarang) {
                    $idBarangSsh = $sshRow->id_barang;
                    $uraianArkas = trim((string) $sshRow->nama_barang) ?: $uraianArkas;
                    $kodeRekening = trim((string) ($sshRow->kode_rekening ?? '')) ?: $kodeRekening;
                    if (trim((string) $sshRow->satuan) !== '') {
                        $satuan = trim((string) $sshRow->satuan);
                    }
                    $batasAtas = (float) $sshRow->batas_atas;
                    $batasAtasSsh = $batasAtas > 0 ? $batasAtas : null;
                    if ($batasAtas > 0 && ($hargaSatuan <= 0 || $hargaSatuan > $batasAtas)) {
                        $hargaSatuan = $batasAtas;
                    }
                } else {
                    $idBarangSsh = null;
                }
            }

            $uraianSikas = trim((string) ($row['uraian_sikas'] ?? ''));
            if ($uraianSikas === '') {
                $uraianSikas = $uraianArkas;
            }

            $total = round($jumlah * $hargaSatuan, 2);

            $items[] = [
                'rkjp_item_id' => $rkjpId,
                'kegiatan_benahi' => trim((string) ($row['kegiatan_benahi'] ?? '-')) ?: '-',
                'penjelasan_implementasi' => trim((string) ($row['penjelasan_implementasi'] ?? '-')) ?: '-',
                'kegiatan_arkas' => trim((string) ($row['kegiatan_arkas'] ?? '-')) ?: '-',
                'kode_kegiatan_ref' => trim((string) ($row['kode_kegiatan_ref'] ?? '')) ?: null,
                'id_barang_ssh' => $idBarangSsh,
                'uraian_kegiatan_arkas' => $uraianArkas,
                'kode_rekening_ref' => $kodeRekening,
                'uraian_sikas' => $uraianSikas,
                'batas_atas_ssh' => $batasAtasSsh,
                'bulan_dianggarkan' => trim((string) ($row['bulan_dianggarkan'] ?? 'Januari')) ?: 'Januari',
                'jumlah' => $jumlah,
                'satuan' => $satuan,
                'harga_satuan' => $hargaSatuan,
                'total' => $total,
            ];
        }

        return [
            'success' => $items !== [],
            'items' => $items,
            'truncated' => false,
        ];
    }

    /**
     * Mengumpulkan kandidat katalog SSH aktif dari RefBarang yang relevan dengan daftar kegiatan RKJP.
     *
     * @param  Collection<int, PbdRkjpItem>  $rkjpItems
     * @return Collection<int, RefBarang>
     */
    private function collectRelevantSshCandidates(int $tahunPerencanaan, Collection $rkjpItems, string $catatanAnggaran, int $maxItems = 75): Collection
    {
        $sshYear = RefBarang::query()
            ->where('tahun', $tahunPerencanaan)
            ->where('is_expired', false)
            ->exists()
            ? $tahunPerencanaan
            : RefBarang::query()->where('is_expired', false)->max('tahun');

        if (! $sshYear) {
            return collect();
        }

        $haystack = mb_strtolower(
            $rkjpItems->map(fn (PbdRkjpItem $i) => implode(' ', [
                $i->identifikasi,
                $i->kegiatan_benahi,
                $i->penjelasan_implementasi,
                implode(' ', $i->recommendation?->kegiatan_arkas_list ?? []),
            ]))->implode(' ').' '.$catatanAnggaran
        );

        $keywordMap = [
            'narasumber' => ['Narasumber', 'Moderator'],
            'moderator' => ['Moderator', 'Narasumber'],
            'pembinaan' => ['Narasumber', 'Pelatihan'],
            'pelatihan' => ['Narasumber', 'Bimbingan Teknis', 'Honorarium'],
            'workshop' => ['Narasumber', 'Konsumsi'],
            'kombel' => ['Narasumber', 'Konsumsi', 'Kertas'],
            'rapat' => ['Konsumsi Rapat', 'SNACK', 'MAKAN'],
            'konsumsi' => ['Konsumsi', 'SNACK', 'MAKAN'],
            'snack' => ['SNACK', 'Konsumsi'],
            'makan' => ['MAKAN', 'Konsumsi'],
            'buku' => ['Buku', 'Cetak'],
            'literasi' => ['Buku', 'Kertas', 'Cetak'],
            'numerasi' => ['Narasumber', 'Buku', 'Alat Peraga'],
            'pramuka' => ['Pramuka', 'Pelatih', 'Spanduk'],
            'ekstrakurikuler' => ['Pelatih', 'Pramuka', 'Olahraga'],
            'olahraga' => ['Olahraga', 'Bola'],
            'uks' => ['P3K', 'Obat', 'Kesehatan'],
            'kesehatan' => ['P3K', 'Kebersihan'],
            'kebersihan' => ['Kebersihan', 'Sapu'],
            'sanitasi' => ['Kebersihan', 'Pemeliharaan'],
            'atk' => ['Alat Tulis Kantor', 'Kertas HVS', 'Spidol'],
            'cetak' => ['Bahan Cetak', 'Spanduk', 'Fotocopy'],
            'spanduk' => ['Spanduk', 'Baliho'],
            'komputer' => ['Komputer', 'Laptop', 'Tinta'],
            'tik' => ['Laptop', 'Proyektor', 'Tinta'],
            'internet' => ['Internet', 'Pulsa', 'Data'],
            'pemeliharaan' => ['Pemeliharaan', 'Cat'],
        ];

        $searchTerms = ['Narasumber', 'Konsumsi', 'Kertas HVS', 'Alat Tulis Kantor'];
        foreach ($keywordMap as $trigger => $terms) {
            if (str_contains($haystack, $trigger)) {
                array_push($searchTerms, ...$terms);
            }
        }
        $searchTerms = array_values(array_unique($searchTerms));

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $collected = collect();

        foreach (array_slice($searchTerms, 0, 14) as $term) {
            if ($collected->count() >= $maxItems) {
                break;
            }
            $rows = RefBarang::query()
                ->where('tahun', (int) $sshYear)
                ->where('is_expired', false)
                ->whereNotNull('kode_rekening')
                ->where('kode_rekening', '<>', '')
                ->where(function ($q) use ($term, $likeOp): void {
                    $q->where('nama_barang', $likeOp, "%{$term}%")
                        ->orWhere('rekening', $likeOp, "%{$term}%");
                })
                ->orderBy('nama_barang')
                ->take(6)
                ->get(['id_barang', 'nama_barang', 'kode_rekening', 'satuan', 'batas_atas']);

            foreach ($rows as $row) {
                if ($collected->count() >= $maxItems) {
                    break;
                }
                if (! $collected->has($row->id_barang)) {
                    $collected->put($row->id_barang, $row);
                }
            }
        }

        $fallbackThreshold = min(20, $maxItems);
        $fallbackCap = min(50, $maxItems);
        if ($collected->count() < $fallbackThreshold) {
            $fallbackRows = RefBarang::query()
                ->where('tahun', (int) $sshYear)
                ->where('is_expired', false)
                ->whereNotNull('kode_rekening')
                ->where('kode_rekening', '<>', '')
                ->orderBy('nama_barang')
                ->take($fallbackCap)
                ->get(['id_barang', 'nama_barang', 'kode_rekening', 'satuan', 'batas_atas']);

            foreach ($fallbackRows as $row) {
                if ($collected->count() >= $fallbackCap) {
                    break;
                }
                if (! $collected->has($row->id_barang)) {
                    $collected->put($row->id_barang, $row);
                }
            }
        }

        return $collected->values();
    }

    private function isTruncatedFinishReason(mixed $reason): bool
    {
        if (! is_string($reason)) {
            return false;
        }

        return in_array(strtolower(trim($reason)), ['length', 'max_tokens', 'max_output_tokens'], true);
    }

    /**
     * Ekstrak item dari content terlebih dahulu, lalu fallback ke reasoning_content bila ada JSON valid di sana.
     *
     * @param  array<string, mixed>  $res
     * @param  array<int, string>  $candidateKeys
     * @return array<int, array<string, mixed>>
     */
    private function extractItemsFromAiResult(array $res, array $candidateKeys = ['items']): array
    {
        $items = $this->extractItemsFromResponse((string) ($res['content'] ?? ''), $candidateKeys);
        if ($items !== []) {
            return $items;
        }

        $reasoning = (string) ($res['reasoning_content'] ?? '');
        if ($reasoning !== '') {
            return $this->extractItemsFromResponse($reasoning, $candidateKeys);
        }

        return [];
    }

    /**
     * Mengekstrak array item dari respons JSON AI, dengan pemulihan jika output terpotong di tengah jalan.
     *
     * @param  array<int, string>  $candidateKeys
     * @return array<int, array<string, mixed>>
     */
    private function extractItemsFromResponse(string $content, array $candidateKeys = ['items']): array
    {
        $parsed = $this->extractJsonPayload($content);
        if (! empty($parsed)) {
            if (array_is_list($parsed)) {
                return array_values(array_filter($parsed, 'is_array'));
            }

            foreach ($candidateKeys as $key) {
                if (is_array($parsed[$key] ?? null) && ! empty($parsed[$key])) {
                    return array_values(array_filter($parsed[$key], 'is_array'));
                }
            }
        }

        return $this->recoverTruncatedItemsArray($content);
    }

    /**
     * Memulihkan objek item lengkap dari array JSON yang terpotong sebelum tutup kurung siku.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recoverTruncatedItemsArray(string $content): array
    {
        $trimmed = trim($content);
        if (preg_match('/```(?:json)?\s*(.*)/s', $trimmed, $m)) {
            $trimmed = trim($m[1]);
            $trimmed = preg_replace('/```\s*$/', '', $trimmed) ?? $trimmed;
        }

        $startPos = false;
        if (preg_match('/"(?:items|rkjp_items|arkas_items|data)"\s*:\s*\[/', $trimmed, $keyMatch, PREG_OFFSET_CAPTURE)) {
            $startPos = $keyMatch[0][1] + strlen($keyMatch[0][0]) - 1;
        } else {
            $startPos = strpos($trimmed, '[');
        }

        if ($startPos === false) {
            return [];
        }

        $len = strlen($trimmed);
        $items = [];
        $depth = 0;
        $inString = false;
        $escape = false;
        $objStart = null;

        for ($i = $startPos + 1; $i < $len; $i++) {
            $ch = $trimmed[$i];

            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($ch === '\\') {
                    $escape = true;
                } elseif ($ch === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($ch === '"') {
                $inString = true;

                continue;
            }

            if ($ch === '{') {
                if ($depth === 0) {
                    $objStart = $i;
                }
                $depth++;
            } elseif ($ch === '}') {
                if ($depth > 0) {
                    $depth--;
                    if ($depth === 0 && $objStart !== null) {
                        $slice = substr($trimmed, $objStart, $i - $objStart + 1);
                        $decoded = json_decode($slice, true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            $items[] = $decoded;
                        }
                        $objStart = null;
                    }
                }
            } elseif ($ch === ']' && $depth === 0) {
                break;
            }
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonPayload(string $content): array
    {
        $trimmed = trim($content);
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $trimmed, $m)) {
            $trimmed = $m[1];
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        // Fallback jika model menambahkan teks pengantar di luar blok JSON
        $firstBrace = strpos($trimmed, '{');
        $lastBrace = strrpos($trimmed, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($trimmed, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    private function normalizeAiCapaianLevel(mixed $level): string
    {
        $allowed = [
            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI,
            PbdRaporIndicator::CAPAIAN_KURANG,
            PbdRaporIndicator::CAPAIAN_SEDANG,
            PbdRaporIndicator::CAPAIAN_BAIK,
        ];

        return is_string($level) && in_array($level, $allowed, true)
            ? $level
            : PbdRaporIndicator::CAPAIAN_KURANG;
    }
}
