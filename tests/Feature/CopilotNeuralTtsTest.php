<?php

namespace Tests\Feature;

use App\Config\TtsVoiceCatalog;
use App\Models\User;
use App\Services\Ai\EdgeTtsClient;
use App\Services\Ai\NeuralTtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CopilotNeuralTtsTest extends TestCase
{
    use RefreshDatabase;

    public function test_edge_tts_client_computes_exact_sec_ms_gec_v2_hash(): void
    {
        $hash = EdgeTtsClient::hashSecMsGecV2('1341000000000000006A5AA1D4EAFF4E9FB37E23D68491D6F4');

        $this->assertSame(
            'EE3CF9BF299EE422-2797E8D573751A462719521052AC4F3E438DB01B47D53D8DA1A4FCCE4EE08C80',
            $hash,
        );
    }

    public function test_wrap_pcm_as_wav_produces_valid_riff_wave_header(): void
    {
        $pcm = str_repeat("\x01\x02", 100); // 200 bytes PCM
        $wav = NeuralTtsService::wrapPcmAsWav($pcm, 24000, 1, 16);

        $this->assertSame(44 + 200, strlen($wav));
        $this->assertSame('RIFF', substr($wav, 0, 4));
        $this->assertSame('WAVE', substr($wav, 8, 4));
        $this->assertSame('fmt ', substr($wav, 12, 4));
        $this->assertSame('data', substr($wav, 36, 4));

        $unpacked = unpack('VdataLen', substr($wav, 40, 4));
        $this->assertSame(200, $unpacked['dataLen']);
    }

    public function test_user_can_save_encrypted_tts_keys_and_config_never_leaks_secrets(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.tts-settings'), [
                'tts_provider' => 'gemini',
                'gemini_api_key' => 'AIzaSy-secret-test-key-123',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('gemini', $user->tts_provider);
        $this->assertTrue($user->hasGeminiKey());
        $this->assertSame('AIzaSy-secret-test-key-123', $user->gemini_api_key);
        $this->assertArrayNotHasKey('gemini_api_key', $user->toArray());
        $this->assertArrayNotHasKey('openai_api_key', $user->toArray());

        $response = $this->actingAs($user)
            ->getJson(route('api.ai.copilot.tts-config'))
            ->assertOk();

        $response->assertJson([
            'provider' => 'gemini',
            'configured_provider' => 'gemini',
            'has_gemini_key' => true,
            'has_openai_key' => false,
            'default_voice' => TtsVoiceCatalog::DEFAULT_VOICE['gemini'],
        ]);

        $this->assertCount(30, $response->json('voices'));
        $this->assertCount(4, $response->json('styles'));
        $this->assertStringNotContainsString('AIzaSy-secret-test-key-123', $response->getContent());
    }

    public function test_gemini_tts_synthesizes_wav_and_caches_repeat_requests(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'gemini',
            'gemini_api_key' => 'AIzaSy-fake-gemini-key',
        ]);

        $fakePcm = str_repeat("\x10\x20", 120);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'inlineData' => [
                                        'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                                        'data' => base64_encode($fakePcm),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $payload = [
            'text' => 'Halo Om, saldo BOSP bulan ini aman.',
            'voice' => 'Sulafat',
            'style' => 'santai',
            'speed' => 1,
        ];

        $first = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/wav')
            ->assertHeader('X-Tts-Provider', 'gemini')
            ->assertHeader('X-Tts-Cached', '0');

        $this->assertSame('RIFF', substr($first->getContent(), 0, 4));

        // Permintaan identik kedua harus dilayani dari cache (tanpa memanggil HTTP lagi)
        $second = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/wav')
            ->assertHeader('X-Tts-Cached', '1');

        $this->assertSame($first->getContent(), $second->getContent());
        Http::assertSentCount(1);
    }

    public function test_openai_tts_synthesizes_mp3_with_instructions_and_caches(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'openai',
            'openai_api_key' => 'sk-fake-openai-key',
        ]);

        $fakeMp3 = "ID3\x03\x00fake-mp3-audio-bytes";

        Http::fake([
            'https://api.openai.com/v1/audio/speech' => Http::response(
                $fakeMp3,
                200,
                ['Content-Type' => 'audio/mpeg'],
            ),
        ]);

        $payload = [
            'text' => 'Realisasi belanja RKAS tahap satu sudah 65 persen.',
            'voice' => 'coral',
            'style' => 'profesional',
            'speed' => 1.15,
        ];

        $first = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg')
            ->assertHeader('X-Tts-Provider', 'openai')
            ->assertHeader('X-Tts-Cached', '0');

        $this->assertSame($fakeMp3, $first->getContent());

        // Permintaan kedua dari cache
        $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('X-Tts-Cached', '1');

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.openai.com/v1/audio/speech'
                && $request['model'] === 'gpt-4o-mini-tts'
                && $request['voice'] === 'coral'
                && ! empty($request['instructions']);
        });
    }

    public function test_synthesize_returns_422_when_neural_tts_is_not_configured(): void
    {
        $user = User::factory()->create([
            'tts_provider' => 'browser',
        ]);

        $this->actingAs($user)
            ->postJson(route('api.ai.copilot.tts'), [
                'text' => 'Halo dunia',
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'code' => 'NEURAL_TTS_NOT_CONFIGURED',
            ]);
    }

    public function test_profile_tts_connection_test_supports_gemini_and_openai(): void
    {
        $user = User::factory()->create();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['name' => 'models/gemini-2.5-flash-preview-tts'], 200),
            'https://api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-4o-mini-tts'], 200),
        ]);

        $this->actingAs($user)
            ->postJson(route('profile.tts-test'), [
                'provider' => 'gemini',
                'api_key' => 'AIzaSy-test',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($user)
            ->postJson(route('profile.tts-test'), [
                'provider' => 'openai',
                'api_key' => 'sk-test',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_gemini_tts_stream_emits_multi_chunk_pcm_and_caches(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'gemini',
            'gemini_api_key' => 'AIzaSy-stream-key',
        ]);

        $chunk1 = str_repeat("\x01\x02", 80);
        $chunk2 = str_repeat("\x03\x04", 80);

        $ssePayload = implode("\n\n", [
            'data: '.json_encode([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'inlineData' => [
                            'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                            'data' => base64_encode($chunk1),
                        ],
                    ]]],
                ]],
            ]),
            'data: '.json_encode([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'inlineData' => [
                            'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                            'data' => base64_encode($chunk2),
                        ],
                    ]]],
                ]],
            ]),
        ])."\n\n";

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $ssePayload,
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $payload = [
            'text' => 'Saldo kas bulan ini sudah seimbang dan siap tutup buku.',
            'voice' => 'Sulafat',
            'style' => 'santai',
            'speed' => 1,
        ];

        $first = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts-stream'), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Tts-Sample-Rate', '24000')
            ->assertHeader('X-Tts-Provider', 'gemini')
            ->assertHeader('X-Tts-Cached', '0');

        $this->assertSame($chunk1.$chunk2, $first->streamedContent());

        // Permintaan kedua harus dilayani dari cache PCM tanpa panggilan HTTP tambahan
        $second = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts-stream'), $payload)
            ->assertOk()
            ->assertHeader('X-Tts-Cached', '1');

        $this->assertSame($chunk1.$chunk2, $second->streamedContent());
        Http::assertSentCount(1);
    }

    public function test_openai_tts_stream_emits_pcm_and_caches(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'openai',
            'openai_api_key' => 'sk-stream-openai-key',
        ]);

        $rawPcm = str_repeat("\x11\x22", 200);

        Http::fake([
            'https://api.openai.com/v1/audio/speech' => Http::response(
                $rawPcm,
                200,
                ['Content-Type' => 'application/octet-stream'],
            ),
        ]);

        $payload = [
            'text' => 'Semua pajak bulan Maret sudah disetor tepat waktu.',
            'voice' => 'coral',
            'style' => 'profesional',
            'speed' => 1.15,
        ];

        $first = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts-stream'), $payload)
            ->assertOk()
            ->assertHeader('X-Tts-Provider', 'openai')
            ->assertHeader('X-Tts-Cached', '0');

        $this->assertSame($rawPcm, $first->streamedContent());

        $second = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts-stream'), $payload)
            ->assertOk()
            ->assertHeader('X-Tts-Cached', '1');

        $this->assertSame($rawPcm, $second->streamedContent());
        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req['response_format'] === 'pcm' && $req['voice'] === 'coral');
    }

    public function test_stream_returns_429_json_when_upstream_rate_limited(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'gemini',
            'gemini_api_key' => 'AIzaSy-rate-limited',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Resource has been exhausted'],
            ], 429),
        ]);

        $this->actingAs($user)
            ->postJson(route('api.ai.copilot.tts-stream'), [
                'text' => 'Tes limit kuota',
            ])
            ->assertStatus(429)
            ->assertJson(['success' => false]);
    }

    public function test_edge_provider_works_without_api_key_and_exposes_12_voices(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.tts-settings'), [
                'tts_provider' => 'edge',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('edge', $user->resolvedTtsProvider());

        $response = $this->actingAs($user)
            ->getJson(route('api.ai.copilot.tts-config'))
            ->assertOk()
            ->assertJson([
                'provider' => 'edge',
                'default_voice' => TtsVoiceCatalog::DEFAULT_VOICE['edge'],
            ]);

        $this->assertCount(12, $response->json('voices'));
    }

    public function test_edge_tts_synthesizes_mp3_and_caches_without_api_key(): void
    {
        Cache::flush();

        $user = User::factory()->create([
            'tts_provider' => 'edge',
        ]);

        $fakeMp3 = "ID3\x03\x00edge-neural-mp3-audio";
        $calls = 0;

        $mockService = new class($fakeMp3, $calls) extends NeuralTtsService
        {
            public function __construct(
                private string $fakeMp3,
                private int &$calls,
            ) {}

            protected function synthesizeEdge(
                string $text,
                string $voice,
                string $style,
                float $speed,
            ): array {
                $this->calls++;

                return [
                    'success' => true,
                    'audio' => $this->fakeMp3,
                    'mime' => 'audio/mpeg',
                    'cached' => false,
                ];
            }
        };

        $this->app->instance(NeuralTtsService::class, $mockService);

        $payload = [
            'text' => 'Halo Om, suara Edge Neural sudah aktif.',
            'voice' => 'id-ID-GadisNeural',
            'style' => 'santai',
            'speed' => 1,
        ];

        $first = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg')
            ->assertHeader('X-Tts-Provider', 'edge')
            ->assertHeader('X-Tts-Cached', '0');

        $this->assertSame($fakeMp3, $first->getContent());

        // Permintaan kedua harus dilayani dari cache Laravel (0 pemanggilan worker tambahan)
        $second = $this->actingAs($user)
            ->post(route('api.ai.copilot.tts'), $payload)
            ->assertOk()
            ->assertHeader('X-Tts-Cached', '1');

        $this->assertSame($fakeMp3, $second->getContent());
        $this->assertSame(1, $calls);
    }
}
