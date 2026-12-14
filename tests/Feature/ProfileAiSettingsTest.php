<?php

namespace Tests\Feature;

use App\Config\AiProviderCatalog;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfileAiSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_gemini_and_9router_settings_with_shared_tts_key(): void
    {
        $user = User::factory()->create([
            'role' => 'bendahara',
            'tts_provider' => 'gemini',
        ]);

        $response = $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'gemini_api_key' => 'AIzaSharedSecretKey123',
            'gemini_model_chat' => 'gemini-2.5-flash',
            'gemini_model_reasoner' => 'gemini-2.5-pro',
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1/',
            'local_ai_api_key' => 'local-router-secret',
            'local_ai_model_chat' => 'combo-sikas',
            'local_ai_model_reasoner' => 'combo-audit',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', 'ai-settings-updated');

        $user->refresh();

        $this->assertSame('local', $user->ai_provider);
        $this->assertSame('gemini', $user->ai_fallback_provider);
        $this->assertSame('http://localhost:20128/v1', $user->local_ai_base_url);
        $this->assertSame('combo-sikas', $user->local_ai_model_chat);
        $this->assertSame('combo-audit', $user->local_ai_model_reasoner);
        $this->assertSame('AIzaSharedSecretKey123', $user->gemini_api_key);
        $this->assertSame('local-router-secret', $user->local_ai_api_key);

        // Shared key langsung aktif untuk Gemini TTS
        $this->assertTrue($user->hasGeminiKey());
        $this->assertSame('gemini', $user->resolvedTtsProvider());

        // Tersimpan terenkripsi di database dan tersembunyi di toArray()
        $rawRow = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotSame('local-router-secret', $rawRow->local_ai_api_key);
        $this->assertArrayNotHasKey('local_ai_api_key', $user->toArray());
        $this->assertArrayNotHasKey('gemini_api_key', $user->toArray());

        // ActivityLogger menyensor API key pada metadata log jika tercatat
        $latestLog = ActivityLog::latest('id')->first();
        if ($latestLog) {
            $encoded = json_encode($latestLog->metadata ?? []);
            $this->assertStringNotContainsString('AIzaSharedSecretKey123', (string) $encoded);
            $this->assertStringNotContainsString('local-router-secret', (string) $encoded);
        }

        // Hapus gemini_api_key membersihkan untuk LLM dan TTS
        $clearResponse = $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-sikas',
            'clear_gemini_key' => true,
        ]);

        $clearResponse->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertFalse($user->hasGeminiKey());
        $this->assertSame('browser', $user->resolvedTtsProvider());
    }

    public function test_rejects_unsafe_local_ai_base_url(): void
    {
        $user = User::factory()->create(['role' => 'bendahara']);

        $response1 = $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_base_url' => 'file:///etc/passwd',
            'local_ai_model_chat' => 'llama3',
        ]);
        $response1->assertSessionHasErrors('local_ai_base_url');

        $response2 = $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_base_url' => 'http://admin:pass@localhost:20128/v1',
            'local_ai_model_chat' => 'llama3',
        ]);
        $response2->assertSessionHasErrors('local_ai_base_url');
    }

    public function test_profile_ai_test_endpoint_returns_models_from_provider(): void
    {
        Http::fake([
            'http://localhost:20128/v1/models' => Http::response([
                'data' => [
                    ['id' => 'combo-smart'],
                    ['id' => 'combo-fast'],
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'bendahara']);

        $response = $this->actingAs($user)->postJson(route('profile.ai-test'), [
            'provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'base_url' => 'http://localhost:20128/v1',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'models' => ['combo-fast', 'combo-smart'],
            ]);
    }

    public function test_deepseek_save_clear_profile_props_and_tts_config_sync(): void
    {
        $user = User::factory()->create([
            'role' => 'bendahara',
            'tts_provider' => 'gemini',
        ]);

        $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => 'sk-deepseek-secret-99',
            'deepseek_model_chat' => 'deepseek-chat',
            'deepseek_model_reasoner' => 'deepseek-reasoner',
            'gemini_api_key' => 'AIzaSyncTts99',
            'local_ai_api_key' => 'router-key-99',
        ])->assertSessionHasNoErrors();

        $profilePage = $this->actingAs($user->fresh())->get(route('profile.edit'));
        $profilePage->assertOk();
        $profilePage->assertInertia(fn ($page) => $page
            ->component('Profile/Edit')
            ->where('hasDeepSeekKey', true)
            ->where('hasGeminiKey', true)
            ->where('aiLlmConfig.provider', 'deepseek')
            ->where('aiLlmConfig.localHasKey', true)
            ->where('aiLlmConfig.isConfigured', true)
        );

        // Shared gemini_api_key langsung aktif pada endpoint konfigurasi TTS Copilot
        $this->actingAs($user->fresh())
            ->getJson(route('api.ai.copilot.tts-config'))
            ->assertOk()
            ->assertJson([
                'provider' => 'gemini',
                'has_gemini_key' => true,
            ]);

        // Hapus DeepSeek API key
        $this->actingAs($user)->post(route('profile.ai-settings'), [
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'clear_deepseek_key' => true,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->hasDeepSeekKey());
    }

    public function test_profile_ai_test_supports_specific_model_ping_and_unavailable_model_error(): void
    {
        Http::fake([
            'http://localhost:20128/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'OK'],
                    ]],
                ], 200)
                ->push('[antigravity/gemini-3.6-flash-high] [404]: {"error":{"code":404,"message":"Requested entity was not found.","status":"NOT_FOUND"}} (reset after 2m)', 503),
        ]);

        $user = User::factory()->create(['role' => 'bendahara']);

        $okRes = $this->actingAs($user)->postJson(route('profile.ai-test'), [
            'provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'mode' => 'model',
            'model' => 'combo-fast',
            'preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'base_url' => 'http://localhost:20128/v1',
        ]);

        $okRes->assertOk()
            ->assertJson([
                'success' => true,
                'model' => 'combo-fast',
            ]);

        $failRes = $this->actingAs($user)->postJson(route('profile.ai-test'), [
            'provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'mode' => 'model',
            'model' => 'antigravity/gemini-3.6-flash-high',
            'preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'base_url' => 'http://localhost:20128/v1',
        ]);

        $failRes->assertOk()
            ->assertJson([
                'success' => false,
                'error_type' => 'MODEL_UNAVAILABLE',
            ]);
        $this->assertStringContainsString('tidak tersedia lagi atau tidak ditemukan', (string) $failRes->json('message'));

        // Uji langsung HTTP 404 pada Gemini dengan fallback model chat tersimpan (parameter model dikosongkan)
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'error' => ['message' => 'Model not found'],
            ], 404),
        ]);

        $geminiUser = User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'gemini_api_key' => 'AIza-test-key',
            'gemini_model_chat' => 'gemini-saved-missing',
        ]);

        $geminiFailRes = $this->actingAs($geminiUser)->postJson(route('profile.ai-test'), [
            'provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'mode' => 'model',
        ]);

        $geminiFailRes->assertOk()
            ->assertJson([
                'success' => false,
                'error_type' => 'MODEL_UNAVAILABLE',
            ]);
        $this->assertStringContainsString('gemini-saved-missing', (string) $geminiFailRes->json('message'));
    }
}
