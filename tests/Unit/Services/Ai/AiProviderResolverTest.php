<?php

namespace Tests\Unit\Services\Ai;

use App\Config\AiProviderCatalog;
use App\Models\User;
use App\Services\Ai\AiProviderResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiProviderResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_users_own_configured_provider_as_self(): void
    {
        $user = User::factory()->create([
            'role' => 'kepala_sekolah',
            'ai_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'gemini_api_key' => 'gemini-secret-key',
            'gemini_model_chat' => 'gemini-2.5-flash',
            'gemini_model_reasoner' => 'gemini-2.5-pro',
        ]);

        $resolver = app(AiProviderResolver::class);
        $chain = $resolver->resolveChainFor($user);

        $this->assertCount(1, $chain);
        $this->assertSame('gemini', $chain[0]->provider);
        $this->assertSame('self', $chain[0]->source);
        $this->assertFalse($chain[0]->isFallback);
        $this->assertSame('gemini-2.5-flash', $chain[0]->chatModel);
        $this->assertSame('gemini-2.5-pro', $chain[0]->reasonerModel);
        $this->assertSame('gemini-secret-key', $chain[0]->apiKey);
    }

    public function test_unconfigured_user_inherits_configured_bendahara_settings(): void
    {
        User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-default',
            'local_ai_model_reasoner' => '',
        ]);

        $kepsek = User::factory()->create([
            'role' => 'kepala_sekolah',
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => null,
        ]);

        $resolver = app(AiProviderResolver::class);
        $chain = $resolver->resolveChainFor($kepsek);

        $this->assertCount(1, $chain);
        $this->assertSame('local', $chain[0]->provider);
        $this->assertSame('bendahara', $chain[0]->source);
        $this->assertSame('http://localhost:20128/v1', $chain[0]->baseUrl);
        $this->assertNull($chain[0]->apiKey);
        $this->assertSame('combo-default', $chain[0]->chatModel);
        $this->assertSame('combo-default', $chain[0]->reasonerModel);

        $summary = $resolver->activeSummaryFor($kepsek);
        $this->assertTrue($summary['configured']);
        $this->assertSame('bendahara', $summary['source']);
        $this->assertSame('local', $summary['provider']);
    }

    public function test_unconfigured_bendahara_does_not_inherit_from_another_bendahara(): void
    {
        User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => 'sk-bendahara-lain',
        ]);

        $bendaharaKosong = User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_DEEPSEEK,
            'deepseek_api_key' => null,
        ]);

        $resolver = app(AiProviderResolver::class);

        $this->assertFalse($resolver->isConfiguredFor($bendaharaKosong));
        $this->assertSame([], $resolver->resolveChainFor($bendaharaKosong));
    }

    public function test_optional_fallback_provider_is_included_only_when_valid_distinct_and_configured(): void
    {
        $user = User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_GEMINI,
            'local_ai_preset' => AiProviderCatalog::LOCAL_PRESET_9ROUTER,
            'local_ai_base_url' => 'http://localhost:20128/v1',
            'local_ai_model_chat' => 'combo-primary',
            'gemini_api_key' => 'gemini-fallback-key',
        ]);

        $resolver = app(AiProviderResolver::class);
        $chain = $resolver->resolveChainFor($user);

        $this->assertCount(2, $chain);
        $this->assertSame('local', $chain[0]->provider);
        $this->assertFalse($chain[0]->isFallback);
        $this->assertSame('gemini', $chain[1]->provider);
        $this->assertTrue($chain[1]->isFallback);
        $this->assertSame('gemini-fallback-key', $chain[1]->apiKey);

        // Fallback tidak disertakan bila belum terkonfigurasi
        $user->update(['gemini_api_key' => null]);
        $this->assertCount(1, $resolver->resolveChainFor($user->fresh()));

        // Fallback tidak disertakan bila sama dengan primary
        $user->update([
            'ai_fallback_provider' => AiProviderCatalog::PROVIDER_LOCAL,
        ]);
        $this->assertCount(1, $resolver->resolveChainFor($user->fresh()));
    }

    public function test_invalid_local_base_url_prevents_resolution(): void
    {
        $user = User::factory()->create([
            'role' => 'bendahara',
            'ai_provider' => AiProviderCatalog::PROVIDER_LOCAL,
            'local_ai_base_url' => 'file:///etc/passwd',
            'local_ai_model_chat' => 'llama3',
        ]);

        $resolver = app(AiProviderResolver::class);

        $this->assertFalse($resolver->isConfiguredFor($user));
        $this->assertSame([], $resolver->resolveChainFor($user));
    }
}
