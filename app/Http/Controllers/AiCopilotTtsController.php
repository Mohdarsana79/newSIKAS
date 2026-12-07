<?php

namespace App\Http\Controllers;

use App\Config\TtsVoiceCatalog;
use App\Services\Ai\NeuralTtsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiCopilotTtsController extends Controller
{
    public function __construct(
        protected NeuralTtsService $ttsService,
    ) {}

    /**
     * Mengembalikan status konfigurasi TTS aktif pengguna + katalog suara & gaya bicara
     * (tidak pernah membocorkan API Key).
     */
    public function config(Request $request)
    {
        $user = $request->user();
        $activeProvider = $user->resolvedTtsProvider();

        return response()->json([
            'provider' => $activeProvider,
            'configured_provider' => $user->tts_provider ?: 'browser',
            'has_gemini_key' => $user->hasGeminiKey(),
            'has_openai_key' => $user->hasOpenAiKey(),
            'default_voice' => TtsVoiceCatalog::DEFAULT_VOICE[$activeProvider] ?? '',
            'default_style' => TtsVoiceCatalog::DEFAULT_STYLE,
            'voices' => TtsVoiceCatalog::voicesForProvider($activeProvider),
            'styles' => array_values(TtsVoiceCatalog::styles()),
        ]);
    }

    /**
     * Mensintesis teks Copilot menjadi audio (WAV untuk Gemini / MP3 untuk OpenAI).
     */
    public function synthesize(Request $request)
    {
        $validated = $request->validate([
            'text' => 'required|string|max:1200',
            'voice' => 'nullable|string|max:50',
            'style' => 'nullable|string|max:30',
            'speed' => 'nullable|numeric|min:0.75|max:1.5',
        ]);

        $user = $request->user();
        $provider = $user->resolvedTtsProvider();

        if ($provider === 'browser') {
            return response()->json([
                'success' => false,
                'code' => 'NEURAL_TTS_NOT_CONFIGURED',
                'message' => 'Neural TTS belum diaktifkan pada profil pengguna.',
            ], 422);
        }

        $apiKey = match ($provider) {
            'gemini' => (string) $user->gemini_api_key,
            'openai' => (string) $user->openai_api_key,
            default => '',
        };

        $result = $this->ttsService->synthesize(
            provider: $provider,
            apiKey: $apiKey,
            text: $validated['text'],
            voiceId: $validated['voice'] ?? null,
            styleId: $validated['style'] ?? null,
            speed: isset($validated['speed']) ? (float) $validated['speed'] : 1.0,
        );

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal memproses audio Neural TTS.',
            ], $result['status'] ?? 502);
        }

        return response($result['audio'], 200, [
            'Content-Type' => $result['mime'] ?? 'audio/wav',
            'Content-Length' => (string) strlen($result['audio']),
            'Cache-Control' => 'private, max-age=3600',
            'X-Tts-Provider' => $provider,
            'X-Tts-Cached' => ($result['cached'] ?? false) ? '1' : '0',
        ]);
    }

    /**
     * Mengalirkan raw PCM 24kHz 16-bit LE mono secara real-time (low time-to-first-audio)
     * untuk Gemini SSE maupun OpenAI PCM.
     */
    public function stream(Request $request)
    {
        $validated = $request->validate([
            'text' => 'required|string|max:1200',
            'voice' => 'nullable|string|max:50',
            'style' => 'nullable|string|max:30',
            'speed' => 'nullable|numeric|min:0.75|max:1.5',
        ]);

        $user = $request->user();
        $provider = $user->resolvedTtsProvider();

        if ($provider === 'browser') {
            return response()->json([
                'success' => false,
                'code' => 'NEURAL_TTS_NOT_CONFIGURED',
                'message' => 'Neural TTS belum diaktifkan pada profil pengguna.',
            ], 422);
        }

        $apiKey = match ($provider) {
            'gemini' => (string) $user->gemini_api_key,
            'openai' => (string) $user->openai_api_key,
            default => '',
        };

        $opened = $this->ttsService->openPcmStream(
            provider: $provider,
            apiKey: $apiKey,
            text: $validated['text'],
            voiceId: $validated['voice'] ?? null,
            styleId: $validated['style'] ?? null,
            speed: isset($validated['speed']) ? (float) $validated['speed'] : 1.0,
        );

        if (! $opened['success'] || ! isset($opened['stream'])) {
            return response()->json([
                'success' => false,
                'message' => $opened['message'] ?? 'Gagal membuka aliran audio Neural TTS.',
            ], $opened['status'] ?? 502);
        }

        $streamFn = $opened['stream'];
        $isUnitTest = app()->runningUnitTests();

        return new StreamedResponse(
            function () use ($streamFn, $isUnitTest): void {
                if (! $isUnitTest) {
                    while (ob_get_level() > 0) {
                        @ob_end_flush();
                    }
                }

                $streamFn(static function (string $chunk) use ($isUnitTest): void {
                    if ($chunk === '') {
                        return;
                    }
                    echo $chunk;
                    if (! $isUnitTest) {
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        flush();
                    }
                });
            },
            200,
            [
                'Content-Type' => 'application/octet-stream',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
                'X-Tts-Sample-Rate' => '24000',
                'X-Tts-Provider' => $provider,
                'X-Tts-Cached' => ($opened['cached'] ?? false) ? '1' : '0',
            ],
        );
    }
}
