<?php

namespace Tests\Unit\Services\Ai;

use App\Config\AiProviderCatalog;
use App\Models\User;
use App\Services\Ai\AiLlmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AiLlmServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_and_validate_base_url_accepts_http_https_and_rejects_unsafe_urls(): void
    {
        $this->assertSame(
            'http://localhost:20128/v1',
            AiLlmService::normalizeAndValidateBaseUrl('http://localhost:20128/v1/'),
        );
        $this->assertSame(
            'https://ai.sekolah.sch.id/v1',
            AiLlmService::normalizeAndValidateBaseUrl('  https://ai.sekolah.sch.id/v1///  '),
        );

        $this->assertNull(AiLlmService::normalizeAndValidateBaseUrl('file:///etc/passwd'));
        $this->assertNull(AiLlmService::normalizeAndValidateBaseUrl('ftp://localhost:20128/v1'));
        $this->assertNull(AiLlmService::normalizeAndValidateBaseUrl('http://user:pass@localhost:20128/v1'));
        $this->assertNull(AiLlmService::normalizeAndValidateBaseUrl('http://localhost:20128/v1 with space'));
        $this->assertNull(AiLlmService::normalizeAndValidateBaseUrl(''));
    }

    public function test_test_connection_strips_gemini_models_prefix_and_handles_local_without_auth_header(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/openai/models' => Http::response([
                'data' => [
                    ['id' => 'models/gemini-2.5-flash'],
                    ['id' => 'models/gemini-2.5-pro'],
                ],
            ], 200),
            'http://localhost:11434/v1/models' => Http::response([
                'data' => [
                    ['id' => 'qwen2.5:14b'],
                ],
            ], 200),
        ]);

        $service = app(AiLlmService::class);

        $geminiResult = $service->testConnection(AiProviderCatalog::PROVIDER_GEMINI, [
            'api_key' => 'AIza-test-key',
        ]);
        $this->assertTrue($geminiResult['success']);
        $this->assertSame(['gemini-2.5-flash', 'gemini-2.5-pro'], $geminiResult['models']);

        $ollamaResult = $service->testConnection(AiProviderCatalog::PROVIDER_LOCAL, [
            'preset' => AiProviderCatalog::LOCAL_PRESET_OLLAMA,
            'base_url' => 'http://localhost:11434/v1',
            'api_key' => '',
        ]);
        $this->assertTrue($ollamaResult['success']);
        $this->assertSame(['qwen2.5:14b'], $ollamaResult['models']);

        Http::assertSent(function (ClientRequest $request) {
            if ($request->url() === 'http://localhost:11434/v1/models') {
                return ! $request->hasHeader('Authorization');
            }

            if ($request->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/models') {
                return $request->hasHeader('Authorization', 'Bearer AIza-test-key');
            }

            return false;
        });
    }

    public function test_chat_tools_and_reasoner_work_with_9router_and_gemini(): void
    {
        Http::fake([
            'http://localhost:20128/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => ['name' => 'get_budget_pagu_summary', 'arguments' => '{}'],
                        ]],
                    ],
                    'finish_reason' => 'tool_calls',
                ]],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => '{"compliance_score": 95}',
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $localUser = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_api_key' => 'router-secret',
            'local_ai_model_chat' => 'combo-fast',
        ]);

        $service = app(AiLlmService::class);
        $toolsRes = $service->callChatWithToolsForUser(
            $localUser,
            [['role' => 'user', 'content' => 'Berapa pagu BOSP?']],
            [['type' => 'function', 'function' => ['name' => 'get_budget_pagu_summary']]]
        );

        $this->assertTrue($toolsRes['success']);
        $this->assertSame('local', $toolsRes['provider_used']);
        $this->assertSame('combo-fast', $toolsRes['model_used']);
        $this->assertFalse($toolsRes['used_fallback']);
        $this->assertCount(1, $toolsRes['tool_calls']);

        $geminiUser = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'gemini_api_key' => 'AIza-gemini',
            'gemini_model_reasoner' => 'gemini-2.5-pro',
        ]);

        $reasonerRes = $service->callReasonerForUser(
            $geminiUser,
            [['role' => 'user', 'content' => 'Audit BKU']]
        );

        $this->assertTrue($reasonerRes['success']);
        $this->assertSame('gemini', $reasonerRes['provider_used']);
        $this->assertSame('gemini-2.5-pro', $reasonerRes['model_used']);
        $this->assertNull($reasonerRes['reasoning_content']);
    }

    public function test_fallback_triggers_on_rate_limit_or_connection_exception_when_enabled(): void
    {
        $attemptCount = 0;

        Http::fake([
            'http://localhost:20128/v1/chat/completions' => function () use (&$attemptCount) {
                $attemptCount++;
                if ($attemptCount === 1) {
                    return Http::response(['error' => ['message' => 'Rate limited']], 429);
                }

                throw new ConnectionException('Connection refused');
            },
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Berhasil via fallback Gemini'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $user = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-default',
            'gemini_api_key' => 'AIza-fallback',
        ]);

        $service = app(AiLlmService::class);

        // Attempt 1: 429 -> fallback succeeds
        $res1 = $service->callChatForUser($user, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertTrue($res1['success']);
        $this->assertSame('gemini', $res1['provider_used']);
        $this->assertTrue($res1['used_fallback']);

        // Attempt 2: ConnectionException -> fallback succeeds
        $res2 = $service->callChatForUser($user, [['role' => 'user', 'content' => 'Halo lagi']]);
        $this->assertTrue($res2['success']);
        $this->assertSame('gemini', $res2['provider_used']);
        $this->assertTrue($res2['used_fallback']);
    }

    public function test_fallback_does_not_trigger_on_400_401_or_when_disabled(): void
    {
        Http::fake([
            'http://localhost:20128/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Invalid payload'],
            ], 400),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit reached'],
            ], 429),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Should not be called'],
                ]],
            ], 200),
        ]);

        // HTTP 400 on primary -> must NOT call Gemini fallback
        $user400 = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-default',
            'gemini_api_key' => 'AIza-fallback',
        ]);

        $service = app(AiLlmService::class);
        $res400 = $service->callChatForUser($user400, [['role' => 'user', 'content' => 'Test']]);
        $this->assertFalse($res400['success']);
        $this->assertSame(400, $res400['status_code']);

        // Fallback disabled (null) on 429 -> must NOT call Gemini fallback
        $userNoFallback = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'ai_fallback_provider' => null,
            'deepseek_api_key' => 'sk-deepseek',
            'gemini_api_key' => 'AIza-unused',
        ]);

        $res429 = $service->callChatForUser($userNoFallback, [['role' => 'user', 'content' => 'Test']]);
        $this->assertFalse($res429['success']);
        $this->assertSame(429, $res429['status_code']);

        Http::assertNotSent(fn (ClientRequest $r) => str_contains($r->url(), 'generativelanguage.googleapis.com'));
    }

    public function test_deepseek_test_connection_chat_reasoner_and_tools_work(): void
    {
        Http::fake([
            'https://api.deepseek.com/models' => Http::response([
                'data' => [
                    ['id' => 'deepseek-chat'],
                    ['id' => 'deepseek-reasoner'],
                ],
            ], 200),
            'https://api.deepseek.com/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Halo dari DeepSeek Chat'],
                        'finish_reason' => 'stop',
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => '{"compliance_score": 100}',
                            'reasoning_content' => 'Langkah audit 1...',
                        ],
                        'finish_reason' => 'stop',
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => '',
                            'tool_calls' => [[
                                'id' => 'call_ds_1',
                                'type' => 'function',
                                'function' => ['name' => 'get_budget_pagu_summary', 'arguments' => '{}'],
                            ]],
                        ],
                        'finish_reason' => 'tool_calls',
                    ]],
                ], 200),
        ]);

        $service = app(AiLlmService::class);
        $testRes = $service->testConnection(AiProviderCatalog::PROVIDER_DEEPSEEK, ['api_key' => 'sk-ds']);
        $this->assertTrue($testRes['success']);
        $this->assertSame(['deepseek-chat', 'deepseek-reasoner'], $testRes['models']);

        $user = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => 'sk-ds',
        ]);

        $chatRes = $service->callChatForUser($user, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertTrue($chatRes['success']);
        $this->assertSame('deepseek', $chatRes['provider_used']);
        $this->assertSame('deepseek-chat', $chatRes['model_used']);

        $reasonerRes = $service->callReasonerForUser($user, [['role' => 'user', 'content' => 'Audit']]);
        $this->assertTrue($reasonerRes['success']);
        $this->assertSame('deepseek-reasoner', $reasonerRes['model_used']);
        $this->assertSame('Langkah audit 1...', $reasonerRes['reasoning_content']);

        $toolsRes = $service->callChatWithToolsForUser($user, [['role' => 'user', 'content' => 'Pagu']], [['type' => 'function', 'function' => ['name' => 'get_budget_pagu_summary']]]);
        $this->assertTrue($toolsRes['success']);
        $this->assertCount(1, $toolsRes['tool_calls']);
    }

    public function test_fallback_triggers_on_402_and_500_but_not_on_non_transport_throwable(): void
    {
        $attempt = 0;

        Http::fake([
            'http://localhost:20128/v1/chat/completions' => function () use (&$attempt) {
                $attempt++;
                if ($attempt === 1) {
                    return Http::response(['error' => ['message' => 'Insufficient balance']], 402);
                }
                if ($attempt === 2) {
                    return Http::response(['error' => ['message' => 'Internal error']], 500);
                }

                throw new RuntimeException('Unexpected JSON encoding bug');
            },
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Fallback OK'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $user = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-default',
            'gemini_api_key' => 'AIza-fallback',
        ]);

        $service = app(AiLlmService::class);

        $res402 = $service->callChatForUser($user, [['role' => 'user', 'content' => '1']]);
        $this->assertTrue($res402['success']);
        $this->assertTrue($res402['used_fallback']);

        $res500 = $service->callChatForUser($user, [['role' => 'user', 'content' => '2']]);
        $this->assertTrue($res500['success']);
        $this->assertTrue($res500['used_fallback']);

        $resRuntime = $service->callChatForUser($user, [['role' => 'user', 'content' => '3']]);
        $this->assertFalse($resRuntime['success']);
        $this->assertSame('local', $resRuntime['provider_used']);
    }

    public function test_9router_503_wrapping_404_not_found_returns_friendly_model_unavailable_message_and_can_fallback(): void
    {
        $nineRouterBody = '[antigravity/gemini-3.6-flash-high] [404]: {"error":{"code":404,"message":"Requested entity was not found.","status":"NOT_FOUND"}} (reset after 2m)';

        Http::fake([
            'http://localhost:20128/v1/chat/completions' => Http::response($nineRouterBody, 503),
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Berhasil via Gemini fallback'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $service = app(AiLlmService::class);

        // 1. Tanpa fallback -> error ramah menyebut nama model dan TIDAK membocorkan raw JSON
        $userNoFallback = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => null,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'antigravity/gemini-3.6-flash-high',
        ]);

        $res = $service->callChatForUser($userNoFallback, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertFalse($res['success']);
        $this->assertSame(AiLlmService::ERROR_MODEL_UNAVAILABLE, $res['error_type']);
        $this->assertStringContainsString('antigravity/gemini-3.6-flash-high', $res['message']);
        $this->assertStringContainsString('tidak tersedia lagi atau tidak ditemukan', $res['message']);
        $this->assertStringNotContainsString('Requested entity was not found', $res['message']);

        // 2. Dengan fallback aktif -> otomatis pindah ke Gemini
        $userWithFallback = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'antigravity/gemini-3.6-flash-high',
            'gemini_api_key' => 'AIza-fallback-ok',
        ]);

        $fallbackRes = $service->callChatForUser($userWithFallback, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertTrue($fallbackRes['success']);
        $this->assertTrue($fallbackRes['used_fallback']);
        $this->assertSame('gemini', $fallbackRes['provider_used']);
    }

    public function test_http_404_on_gemini_and_test_model_ping_detect_unavailable_models(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'error' => [
                    'code' => 404,
                    'message' => 'models/gemini-old is not found for API version v1beta',
                    'status' => 'NOT_FOUND',
                ],
            ], 404),
            'http://localhost:20128/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'OK'],
                        'finish_reason' => 'stop',
                    ]],
                ], 200)
                ->push('[antigravity/gemini-3.6-flash-high] [404]: {"error":{"code":404,"message":"Requested entity was not found.","status":"NOT_FOUND"}}', 503),
        ]);

        $service = app(AiLlmService::class);

        $geminiUser = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'gemini_api_key' => 'AIza-test',
            'gemini_model_chat' => 'gemini-old',
        ]);

        $geminiRes = $service->callChatForUser($geminiUser, [['role' => 'user', 'content' => 'Tes']]);
        $this->assertFalse($geminiRes['success']);
        $this->assertSame(AiLlmService::ERROR_MODEL_UNAVAILABLE, $geminiRes['error_type']);
        $this->assertStringContainsString('gemini-old', $geminiRes['message']);

        // testModel() sukses
        $okModel = $service->testModel(AiProviderCatalog::PROVIDER_LOCAL, 'combo-fast', [
            'preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'base_url' => 'http://localhost:20128/v1',
        ]);
        $this->assertTrue($okModel['success']);
        $this->assertStringContainsString('combo-fast', $okModel['message']);

        // testModel() model tidak tersedia
        $missingModel = $service->testModel(AiProviderCatalog::PROVIDER_LOCAL, 'antigravity/gemini-3.6-flash-high', [
            'preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'base_url' => 'http://localhost:20128/v1',
        ]);
        $this->assertFalse($missingModel['success']);
        $this->assertSame(AiLlmService::ERROR_MODEL_UNAVAILABLE, $missingModel['error_type']);
        $this->assertStringContainsString('antigravity/gemini-3.6-flash-high', $missingModel['message']);
    }

    public function test_json_code_and_status_fields_are_inspected_even_when_error_message_is_generic(): void
    {
        Http::fake([
            'http://localhost:20128/v1/chat/completions' => Http::response([
                'error' => [
                    'code' => 404,
                    'status' => 'NOT_FOUND',
                    'message' => 'Entity missing',
                ],
            ], 503),
            'https://api.deepseek.com/chat/completions' => Http::response([
                'error' => [
                    'code' => 'model_not_found',
                    'message' => 'No access',
                ],
            ], 400),
        ]);

        $service = app(AiLlmService::class);

        $localUser = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-missing',
        ]);

        $resLocal = $service->callChatForUser($localUser, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertFalse($resLocal['success']);
        $this->assertSame(AiLlmService::ERROR_MODEL_UNAVAILABLE, $resLocal['error_type']);

        $dsUser = User::factory()->create([
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => 'sk-ds',
            'deepseek_model_chat' => 'deepseek-legacy',
        ]);

        $resDs = $service->callChatForUser($dsUser, [['role' => 'user', 'content' => 'Halo']]);
        $this->assertFalse($resDs['success']);
        $this->assertSame(AiLlmService::ERROR_MODEL_UNAVAILABLE, $resDs['error_type']);
    }
}
