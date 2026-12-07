<?php

namespace App\Services\Ai;

use App\Config\TtsVoiceCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NeuralTtsService
{
    private const GEMINI_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    private const GEMINI_TTS_MODEL = 'gemini-2.5-flash-preview-tts';

    private const OPENAI_BASE_URL = 'https://api.openai.com/v1';

    private const OPENAI_TTS_MODEL = 'gpt-4o-mini-tts';

    private const CACHE_TTL_SECONDS = 86400; // 24 jam

    /**
     * Menguji validitas API Key provider TTS tanpa menghabiskan kuota sintesis audio.
     *
     * @return array{success: bool, message: string}
     */
    public function testConnection(string $provider, string $apiKey = ''): array
    {
        if ($provider === 'edge') {
            $t0 = microtime(true);
            $probe = $this->synthesizeEdge('Tes suara SIKAS aktif.', 'id-ID-GadisNeural', 'santai', 1.0);
            $elapsedMs = (int) round((microtime(true) - $t0) * 1000);

            if ($probe['success']) {
                return [
                    'success' => true,
                    'message' => "Microsoft Edge Neural TTS aktif & siap digunakan! (12 karakter suara, respons {$elapsedMs} ms).",
                ];
            }

            return [
                'success' => false,
                'message' => $probe['message'] ?? 'Gagal terhubung ke Microsoft Edge Neural TTS.',
            ];
        }

        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            return [
                'success' => false,
                'message' => 'API Key tidak boleh kosong.',
            ];
        }

        if ($provider === 'gemini') {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                    ->timeout(15)
                    ->acceptJson()
                    ->get(self::GEMINI_BASE_URL.'/models/'.self::GEMINI_TTS_MODEL);

                if ($response->successful()) {
                    return [
                        'success' => true,
                        'message' => 'Koneksi ke Google Gemini 2.5 Flash TTS berhasil terhubung! (30 karakter suara siap digunakan).',
                    ];
                }

                $errorMsg = $response->json('error.message') ?? "HTTP {$response->status()}";

                return [
                    'success' => false,
                    'message' => "Gagal terhubung ke Gemini API: {$errorMsg}",
                ];
            } catch (\Throwable $e) {
                Log::warning('Gemini TTS connection test failed: '.$e->getMessage());

                return [
                    'success' => false,
                    'message' => 'Gagal menghubungi server Google Gemini: '.$e->getMessage(),
                ];
            }
        }

        if ($provider === 'openai') {
            try {
                $response = Http::withToken($apiKey)
                    ->timeout(15)
                    ->acceptJson()
                    ->get(self::OPENAI_BASE_URL.'/models/'.self::OPENAI_TTS_MODEL);

                if ($response->successful()) {
                    return [
                        'success' => true,
                        'message' => 'Koneksi ke OpenAI gpt-4o-mini-tts berhasil terhubung! (11 karakter suara siap digunakan).',
                    ];
                }

                $errorMsg = $response->json('error.message') ?? "HTTP {$response->status()}";

                return [
                    'success' => false,
                    'message' => "Gagal terhubung ke OpenAI API: {$errorMsg}",
                ];
            } catch (\Throwable $e) {
                Log::warning('OpenAI TTS connection test failed: '.$e->getMessage());

                return [
                    'success' => false,
                    'message' => 'Gagal menghubungi server OpenAI: '.$e->getMessage(),
                ];
            }
        }

        return [
            'success' => false,
            'message' => 'Provider TTS tidak dikenali.',
        ];
    }

    /**
     * Mensintesis teks menjadi binary audio dengan cache 24 jam.
     *
     * @return array{success: bool, audio?: string, mime?: string, cached?: bool, status?: int, message?: string}
     */
    public function synthesize(
        string $provider,
        string $apiKey,
        string $text,
        ?string $voiceId = null,
        ?string $styleId = null,
        float $speed = 1.0,
    ): array {
        $apiKey = trim($apiKey);
        $text = trim($text);

        if ($provider !== 'edge' && $apiKey === '') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'API Key Neural TTS belum dikonfigurasi pada profil Anda.',
            ];
        }

        if ($text === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Teks yang akan dibacakan tidak boleh kosong.',
            ];
        }

        $voice = TtsVoiceCatalog::resolveVoice($provider, $voiceId);
        $style = TtsVoiceCatalog::resolveStyle($styleId);
        $clampedSpeed = round(max(0.75, min(1.5, $speed)), 2);

        $cacheKey = 'copilot_tts:v1:'.hash('sha256', implode('|', [
            $provider,
            $voice,
            $style,
            (string) $clampedSpeed,
            $text,
        ]));

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['audio_base64'], $cached['mime'])) {
            $decoded = base64_decode($cached['audio_base64'], true);
            if ($decoded !== false) {
                return [
                    'success' => true,
                    'audio' => $decoded,
                    'mime' => $cached['mime'],
                    'cached' => true,
                ];
            }
        }

        $result = match ($provider) {
            'edge' => $this->synthesizeEdge($text, $voice, $style, $clampedSpeed),
            'gemini' => $this->synthesizeGemini($apiKey, $text, $voice, $style, $clampedSpeed),
            'openai' => $this->synthesizeOpenAi($apiKey, $text, $voice, $style, $clampedSpeed),
            default => [
                'success' => false,
                'status' => 422,
                'message' => 'Provider Neural TTS tidak didukung.',
            ],
        };

        if ($result['success'] && isset($result['audio'], $result['mime'])) {
            Cache::put($cacheKey, [
                'audio_base64' => base64_encode($result['audio']),
                'mime' => $result['mime'],
            ], self::CACHE_TTL_SECONDS);
        }

        return $result;
    }

    /**
     * Membuka aliran (stream) raw PCM 24kHz 16-bit signed LE mono dari Gemini SSE atau OpenAI PCM.
     * Memverifikasi status HTTP upstream terlebih dahulu sebelum mengembalikan closure stream,
     * sehingga error kuota (429) atau kunci salah dapat langsung dikembalikan sebagai JSON error.
     *
     * @return array{success: bool, cached?: bool, stream?: callable(callable(string): void): void, status?: int, message?: string}
     */
    public function openPcmStream(
        string $provider,
        string $apiKey,
        string $text,
        ?string $voiceId = null,
        ?string $styleId = null,
        float $speed = 1.0,
    ): array {
        $apiKey = trim($apiKey);
        $text = trim($text);

        if ($apiKey === '') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'API Key Neural TTS belum dikonfigurasi pada profil Anda.',
            ];
        }

        if ($text === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Teks yang akan dibacakan tidak boleh kosong.',
            ];
        }

        $voice = TtsVoiceCatalog::resolveVoice($provider, $voiceId);
        $style = TtsVoiceCatalog::resolveStyle($styleId);
        $clampedSpeed = round(max(0.75, min(1.5, $speed)), 2);

        $cacheKey = 'copilot_tts_pcm:v1:'.hash('sha256', implode('|', [
            $provider,
            $voice,
            $style,
            (string) $clampedSpeed,
            $text,
        ]));

        $cachedBase64 = Cache::get($cacheKey);
        if (is_string($cachedBase64) && $cachedBase64 !== '') {
            $cachedPcm = base64_decode($cachedBase64, true);
            if ($cachedPcm !== false && $cachedPcm !== '') {
                return [
                    'success' => true,
                    'cached' => true,
                    'stream' => static function (callable $emit) use ($cachedPcm): void {
                        foreach (str_split($cachedPcm, 16384) as $chunk) {
                            $emit($chunk);
                        }
                    },
                ];
            }
        }

        return match ($provider) {
            'gemini' => $this->openGeminiPcmStream($apiKey, $text, $voice, $style, $clampedSpeed, $cacheKey),
            'openai' => $this->openOpenAiPcmStream($apiKey, $text, $voice, $style, $clampedSpeed, $cacheKey),
            default => [
                'success' => false,
                'status' => 422,
                'message' => 'Provider Neural TTS tidak didukung.',
            ],
        };
    }

    /**
     * @return array{success: bool, cached?: bool, stream?: callable(callable(string): void): void, status?: int, message?: string}
     */
    private function openGeminiPcmStream(
        string $apiKey,
        string $text,
        string $voice,
        string $style,
        float $speed,
        string $cacheKey,
    ): array {
        $instruction = TtsVoiceCatalog::styleInstruction($style);
        $paceHint = match (true) {
            $speed <= 0.9 => 'Tempo agak pelan.',
            $speed >= 1.12 => 'Tempo agak cepat namun jelas.',
            default => '',
        };

        $prompt = trim("{$instruction} {$paceHint}")."\n\n{$text}";

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->withOptions(['stream' => true])
                ->timeout(60)
                ->post(self::GEMINI_BASE_URL.'/models/'.self::GEMINI_TTS_MODEL.':streamGenerateContent?alt=sse', [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['AUDIO'],
                        'speechConfig' => [
                            'voiceConfig' => [
                                'prebuiltVoiceConfig' => [
                                    'voiceName' => $voice,
                                ],
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                $status = $response->status();
                $errorBody = $response->body();
                $decodedErr = json_decode($errorBody, true);
                $errorMsg = $decodedErr['error']['message'] ?? "HTTP {$status}";

                return [
                    'success' => false,
                    'status' => $status === 429 ? 429 : 502,
                    'message' => $status === 429
                        ? 'Kuota sementara Gemini TTS tercapai. Beralih otomatis ke suara browser.'
                        : "Gemini TTS gagal: {$errorMsg}",
                ];
            }

            $body = $response->toPsrResponse()->getBody();

            return [
                'success' => true,
                'cached' => false,
                'stream' => static function (callable $emit) use ($body, $cacheKey): void {
                    $lineBuffer = '';
                    $fullPcm = '';

                    $processLine = static function (string $line) use ($emit, &$fullPcm): void {
                        $trimmed = trim($line);
                        if (! str_starts_with($trimmed, 'data:')) {
                            return;
                        }

                        $jsonStr = trim(substr($trimmed, 5));
                        if ($jsonStr === '' || $jsonStr === '[DONE]') {
                            return;
                        }

                        $payload = json_decode($jsonStr, true);
                        if (! is_array($payload)) {
                            return;
                        }

                        $parts = $payload['candidates'][0]['content']['parts'] ?? [];
                        if (! is_array($parts)) {
                            return;
                        }

                        foreach ($parts as $part) {
                            $b64 = $part['inlineData']['data'] ?? null;
                            if (! is_string($b64) || $b64 === '') {
                                continue;
                            }
                            $rawPcm = base64_decode($b64, true);
                            if ($rawPcm !== false && $rawPcm !== '') {
                                $fullPcm .= $rawPcm;
                                $emit($rawPcm);
                            }
                        }
                    };

                    while (! $body->eof()) {
                        $chunk = $body->read(8192);
                        if ($chunk === '') {
                            break;
                        }
                        $lineBuffer .= $chunk;

                        while (($newlinePos = strpos($lineBuffer, "\n")) !== false) {
                            $line = substr($lineBuffer, 0, $newlinePos);
                            $lineBuffer = substr($lineBuffer, $newlinePos + 1);
                            $processLine($line);
                        }
                    }

                    if (trim($lineBuffer) !== '') {
                        $processLine($lineBuffer);
                    }

                    if ($fullPcm !== '') {
                        Cache::put($cacheKey, base64_encode($fullPcm), self::CACHE_TTL_SECONDS);
                    }
                },
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini TTS stream exception: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Gagal menghubungi stream Gemini TTS: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{success: bool, cached?: bool, stream?: callable(callable(string): void): void, status?: int, message?: string}
     */
    private function openOpenAiPcmStream(
        string $apiKey,
        string $text,
        string $voice,
        string $style,
        float $speed,
        string $cacheKey,
    ): array {
        $instruction = TtsVoiceCatalog::styleInstruction($style);

        try {
            $response = Http::withToken($apiKey)
                ->withOptions(['stream' => true])
                ->timeout(60)
                ->post(self::OPENAI_BASE_URL.'/audio/speech', [
                    'model' => self::OPENAI_TTS_MODEL,
                    'input' => $text,
                    'voice' => $voice,
                    'instructions' => $instruction,
                    'speed' => $speed,
                    'response_format' => 'pcm',
                ]);

            if (! $response->successful()) {
                $status = $response->status();
                $errorBody = $response->body();
                $decodedErr = json_decode($errorBody, true);
                $errorMsg = $decodedErr['error']['message'] ?? "HTTP {$status}";

                return [
                    'success' => false,
                    'status' => $status === 429 ? 429 : 502,
                    'message' => $status === 429
                        ? 'Kuota OpenAI TTS tercapai. Beralih otomatis ke suara browser.'
                        : "OpenAI TTS gagal: {$errorMsg}",
                ];
            }

            $body = $response->toPsrResponse()->getBody();

            return [
                'success' => true,
                'cached' => false,
                'stream' => static function (callable $emit) use ($body, $cacheKey): void {
                    $fullPcm = '';
                    while (! $body->eof()) {
                        $chunk = $body->read(8192);
                        if ($chunk === '') {
                            break;
                        }
                        $fullPcm .= $chunk;
                        $emit($chunk);
                    }

                    if ($fullPcm !== '') {
                        Cache::put($cacheKey, base64_encode($fullPcm), self::CACHE_TTL_SECONDS);
                    }
                },
            ];
        } catch (\Throwable $e) {
            Log::warning('OpenAI TTS stream exception: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Gagal menghubungi stream OpenAI TTS: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{success: bool, audio?: string, mime?: string, cached?: bool, status?: int, message?: string}
     */
    private function synthesizeGemini(
        string $apiKey,
        string $text,
        string $voice,
        string $style,
        float $speed,
    ): array {
        $instruction = TtsVoiceCatalog::styleInstruction($style);
        $paceHint = match (true) {
            $speed <= 0.9 => 'Bicara sedikit lebih pelan dan santai.',
            $speed >= 1.12 => 'Bicara sedikit lebih cepat namun tetap jelas dan alami.',
            default => 'Bicara dengan tempo normal yang nyaman.',
        };

        $prompt = "{$instruction} {$paceHint} Bacakan kalimat berikut apa adanya tanpa menambahkan komentar lain:\n\n{$text}";

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->timeout(45)
                ->acceptJson()
                ->post(self::GEMINI_BASE_URL.'/models/'.self::GEMINI_TTS_MODEL.':generateContent', [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['AUDIO'],
                        'speechConfig' => [
                            'voiceConfig' => [
                                'prebuiltVoiceConfig' => [
                                    'voiceName' => $voice,
                                ],
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                $status = $response->status();
                $errorMsg = $response->json('error.message') ?? "HTTP {$status}";

                return [
                    'success' => false,
                    'status' => $status === 429 ? 429 : 502,
                    'message' => $status === 429
                        ? 'Kuota sementara Gemini TTS tercapai. Beralih otomatis ke suara browser.'
                        : "Gemini TTS gagal: {$errorMsg}",
                ];
            }

            $parts = $response->json('candidates.0.content.parts', []);
            $inlineData = null;
            foreach ($parts as $part) {
                if (isset($part['inlineData']['data'])) {
                    $inlineData = $part['inlineData'];
                    break;
                }
            }

            if (! is_array($inlineData) || empty($inlineData['data'])) {
                return [
                    'success' => false,
                    'status' => 502,
                    'message' => 'Gemini TTS tidak mengembalikan data audio.',
                ];
            }

            $rawBytes = base64_decode((string) $inlineData['data'], true);
            if ($rawBytes === false || $rawBytes === '') {
                return [
                    'success' => false,
                    'status' => 502,
                    'message' => 'Data audio dari Gemini TTS tidak valid.',
                ];
            }

            $mimeType = strtolower((string) ($inlineData['mimeType'] ?? 'audio/l16;codec=pcm;rate=24000'));
            if (str_contains($mimeType, 'wav')) {
                return [
                    'success' => true,
                    'audio' => $rawBytes,
                    'mime' => 'audio/wav',
                    'cached' => false,
                ];
            }

            if (str_contains($mimeType, 'mpeg') || str_contains($mimeType, 'mp3')) {
                return [
                    'success' => true,
                    'audio' => $rawBytes,
                    'mime' => 'audio/mpeg',
                    'cached' => false,
                ];
            }

            $sampleRate = 24000;
            if (preg_match('/rate=(\d+)/i', $mimeType, $matches)) {
                $sampleRate = max(8000, min(48000, (int) $matches[1]));
            }

            return [
                'success' => true,
                'audio' => self::wrapPcmAsWav($rawBytes, $sampleRate, 1, 16),
                'mime' => 'audio/wav',
                'cached' => false,
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini TTS synthesize exception: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Gagal menghubungi server Gemini TTS: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{success: bool, audio?: string, mime?: string, cached?: bool, status?: int, message?: string}
     */
    private function synthesizeOpenAi(
        string $apiKey,
        string $text,
        string $voice,
        string $style,
        float $speed,
    ): array {
        $instruction = TtsVoiceCatalog::styleInstruction($style);

        try {
            $response = Http::withToken($apiKey)
                ->timeout(45)
                ->post(self::OPENAI_BASE_URL.'/audio/speech', [
                    'model' => self::OPENAI_TTS_MODEL,
                    'input' => $text,
                    'voice' => $voice,
                    'instructions' => $instruction,
                    'speed' => $speed,
                    'response_format' => 'mp3',
                ]);

            if (! $response->successful()) {
                $status = $response->status();
                $errorMsg = $response->json('error.message') ?? "HTTP {$status}";

                return [
                    'success' => false,
                    'status' => $status === 429 ? 429 : 502,
                    'message' => $status === 429
                        ? 'Kuota OpenAI TTS tercapai. Beralih otomatis ke suara browser.'
                        : "OpenAI TTS gagal: {$errorMsg}",
                ];
            }

            $binary = $response->body();
            if ($binary === '') {
                return [
                    'success' => false,
                    'status' => 502,
                    'message' => 'OpenAI TTS mengembalikan audio kosong.',
                ];
            }

            return [
                'success' => true,
                'audio' => $binary,
                'mime' => 'audio/mpeg',
                'cached' => false,
            ];
        } catch (\Throwable $e) {
            Log::warning('OpenAI TTS synthesize exception: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Gagal menghubungi server OpenAI TTS: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Mensintesis audio MP3 via klien PHP murni Microsoft Edge Neural TTS
     * (gratis, cepat, tanpa API Key, dan tanpa spawn proses Node.js).
     *
     * @return array{success: bool, audio?: string, mime?: string, cached?: bool, status?: int, message?: string}
     */
    protected function synthesizeEdge(
        string $text,
        string $voice,
        string $style,
        float $speed,
    ): array {
        $prosody = TtsVoiceCatalog::edgeStyleProsody($style);
        $ratePct = (int) round(($speed - 1.0) * 100) + $prosody['rate_delta'];
        $ratePct = max(-40, min(60, $ratePct));
        $rateStr = ($ratePct >= 0 ? '+' : '').$ratePct.'%';

        try {
            $client = app(EdgeTtsClient::class);
            $audioBytes = $client->synthesize(
                text: $text,
                voice: $voice,
                rate: $rateStr,
                pitch: $prosody['pitch'],
                timeoutSeconds: 20,
            );

            if ($audioBytes === '') {
                return [
                    'success' => false,
                    'status' => 502,
                    'message' => 'Microsoft Edge Neural TTS mengembalikan audio kosong.',
                ];
            }

            return [
                'success' => true,
                'audio' => $audioBytes,
                'mime' => 'audio/mpeg',
                'cached' => false,
            ];
        } catch (\Throwable $e) {
            Log::warning('Edge Neural TTS exception: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Microsoft Edge Neural TTS sedang terkendala. Beralih otomatis ke suara browser.',
            ];
        }
    }

    /**
     * Membungkus raw PCM 16-bit Little-Endian (output standar Gemini TTS)
     * menjadi berkas WAV dengan header RIFF 44-byte agar bisa diputar langsung di semua browser.
     */
    public static function wrapPcmAsWav(
        string $pcmData,
        int $sampleRate = 24000,
        int $channels = 1,
        int $bitsPerSample = 16,
    ): string {
        $dataLength = strlen($pcmData);
        $byteRate = (int) ($sampleRate * $channels * ($bitsPerSample / 8));
        $blockAlign = (int) ($channels * ($bitsPerSample / 8));
        $chunkSize = 36 + $dataLength;

        $header = pack(
            'A4VA4A4VvvVVvvA4V',
            'RIFF',
            $chunkSize,
            'WAVE',
            'fmt ',
            16, // Subchunk1Size untuk PCM
            1,  // AudioFormat = 1 (PCM)
            $channels,
            $sampleRate,
            $byteRate,
            $blockAlign,
            $bitsPerSample,
            'data',
            $dataLength,
        );

        return $header.$pcmData;
    }
}
