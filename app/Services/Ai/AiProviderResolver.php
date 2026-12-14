<?php

namespace App\Services\Ai;

use App\Config\AiProviderCatalog;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Menentukan rantai provider AI aktif (user sendiri -> akun Bendahara) beserta fallback opsional.
 */
class AiProviderResolver
{
    /**
     * Mengembalikan daftar konfigurasi siap pakai (0..2 item): [primary] atau [primary, fallback].
     *
     * @return list<ResolvedAiConfig>
     */
    public function resolveChainFor(?User $user): array
    {
        $resolvedSource = $this->resolveSourceUser($user);
        if ($resolvedSource === null) {
            return [];
        }

        [$sourceUser, $source] = $resolvedSource;

        $primaryProvider = $sourceUser->ai_provider ?: AiProviderCatalog::PROVIDER_DEEPSEEK;
        $primary = $this->buildConfig($sourceUser, $primaryProvider, $source, false);
        if ($primary === null) {
            return [];
        }

        $chain = [$primary];

        $fallbackProvider = $sourceUser->ai_fallback_provider;
        if (
            ! empty($fallbackProvider)
            && in_array($fallbackProvider, AiProviderCatalog::PROVIDERS, true)
            && $fallbackProvider !== $primaryProvider
            && $sourceUser->hasProviderConfigured($fallbackProvider)
        ) {
            $fallback = $this->buildConfig($sourceUser, $fallbackProvider, $source, true);
            if ($fallback !== null) {
                $chain[] = $fallback;
            }
        }

        return $chain;
    }

    public function isConfiguredFor(?User $user): bool
    {
        return ! empty($this->resolveChainFor($user));
    }

    /**
     * Ringkasan aman konfigurasi AI aktif untuk kebutuhan UI tanpa menyertakan API key.
     *
     * @return array{
     *   configured: bool,
     *   provider: ?string,
     *   label: ?string,
     *   source: ?string,
     *   chat_model: ?string,
     *   reasoner_model: ?string,
     *   fallback_provider: ?string,
     *   fallback_label: ?string
     * }
     */
    public function activeSummaryFor(?User $user): array
    {
        $chain = $this->resolveChainFor($user);
        if (empty($chain)) {
            return [
                'configured' => false,
                'provider' => null,
                'label' => null,
                'source' => null,
                'chat_model' => null,
                'reasoner_model' => null,
                'fallback_provider' => null,
                'fallback_label' => null,
            ];
        }

        $primary = $chain[0];
        $fallback = $chain[1] ?? null;

        return [
            'configured' => true,
            'provider' => $primary->provider,
            'label' => $primary->label,
            'source' => $primary->source,
            'chat_model' => $primary->chatModel,
            'reasoner_model' => $primary->reasonerModel,
            'fallback_provider' => $fallback?->provider,
            'fallback_label' => $fallback?->label,
        ];
    }

    /**
     * @return array{0: User, 1: string}|null
     */
    protected function resolveSourceUser(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        if ($user->hasOwnAiLlmConfigured()) {
            return [$user, 'self'];
        }

        if ($user->role !== 'bendahara') {
            $bendahara = $this->findConfiguredBendaharaUser($user->id);
            if ($bendahara !== null) {
                return [$bendahara, 'bendahara'];
            }
        }

        return null;
    }

    public function savedApiKeyFor(User $user, string $provider): string
    {
        return match ($provider) {
            AiProviderCatalog::PROVIDER_DEEPSEEK => (string) $user->deepseek_api_key,
            AiProviderCatalog::PROVIDER_GEMINI => (string) $user->gemini_api_key,
            AiProviderCatalog::PROVIDER_LOCAL => (string) $user->local_ai_api_key,
            default => '',
        };
    }

    protected function findConfiguredBendaharaUser(?int $excludeUserId = null): ?User
    {
        try {
            if (! Schema::hasTable('users')) {
                return null;
            }

            $candidates = User::query()
                ->where('role', 'bendahara')
                ->when($excludeUserId !== null, fn ($q) => $q->where('id', '!=', $excludeUserId))
                ->orderBy('id')
                ->get();

            foreach ($candidates as $candidate) {
                if ($candidate->hasOwnAiLlmConfigured()) {
                    return $candidate;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    protected function buildConfig(User $user, string $provider, string $source, bool $isFallback): ?ResolvedAiConfig
    {
        if (! in_array($provider, AiProviderCatalog::PROVIDERS, true)) {
            return null;
        }

        if ($provider === AiProviderCatalog::PROVIDER_DEEPSEEK) {
            return $this->buildCloudConfig(
                $provider,
                (string) $user->deepseek_api_key,
                (string) $user->deepseek_model_chat,
                (string) $user->deepseek_model_reasoner,
                $source,
                $isFallback,
            );
        }

        if ($provider === AiProviderCatalog::PROVIDER_GEMINI) {
            return $this->buildCloudConfig(
                $provider,
                (string) $user->gemini_api_key,
                (string) $user->gemini_model_chat,
                (string) $user->gemini_model_reasoner,
                $source,
                $isFallback,
            );
        }

        $baseUrl = AiLlmService::normalizeAndValidateBaseUrl($user->local_ai_base_url);
        $chatModel = trim((string) $user->local_ai_model_chat);
        if ($baseUrl === null || $chatModel === '') {
            return null;
        }

        $reasonerModel = trim((string) $user->local_ai_model_reasoner) ?: $chatModel;
        $rawLocalKey = trim((string) $user->local_ai_api_key);

        return new ResolvedAiConfig(
            provider: $provider,
            label: AiProviderCatalog::providerLabel($provider, $user->local_ai_preset),
            baseUrl: $baseUrl,
            apiKey: $rawLocalKey !== '' ? $rawLocalKey : null,
            chatModel: $chatModel,
            reasonerModel: $reasonerModel,
            source: $source,
            isFallback: $isFallback,
        );
    }

    protected function buildCloudConfig(
        string $provider,
        string $rawApiKey,
        string $rawChatModel,
        string $rawReasonerModel,
        string $source,
        bool $isFallback,
    ): ?ResolvedAiConfig {
        $apiKey = trim($rawApiKey);
        if ($apiKey === '') {
            return null;
        }

        return new ResolvedAiConfig(
            provider: $provider,
            label: AiProviderCatalog::providerLabel($provider),
            baseUrl: AiProviderCatalog::baseUrlFor($provider),
            apiKey: $apiKey,
            chatModel: trim($rawChatModel) ?: AiProviderCatalog::defaultChatModel($provider),
            reasonerModel: trim($rawReasonerModel) ?: AiProviderCatalog::defaultReasonerModel($provider),
            source: $source,
            isFallback: $isFallback,
        );
    }
}
