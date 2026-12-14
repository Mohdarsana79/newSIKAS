<?php

namespace App\Config;

/**
 * Sumber kebenaran tunggal untuk daftar provider AI LLM, preset lokal, dan model default.
 */
class AiProviderCatalog
{
    public const PROVIDER_DEEPSEEK = 'deepseek';

    public const PROVIDER_GEMINI = 'gemini';

    public const PROVIDER_LOCAL = 'local';

    public const PROVIDERS = [
        self::PROVIDER_DEEPSEEK,
        self::PROVIDER_GEMINI,
        self::PROVIDER_LOCAL,
    ];

    public const LOCAL_PRESET_9ROUTER = '9router';

    public const LOCAL_PRESET_OLLAMA = 'ollama';

    public const LOCAL_PRESET_LMSTUDIO = 'lmstudio';

    public const LOCAL_PRESET_CUSTOM = 'custom';

    public const LOCAL_PRESETS = [
        self::LOCAL_PRESET_9ROUTER,
        self::LOCAL_PRESET_OLLAMA,
        self::LOCAL_PRESET_LMSTUDIO,
        self::LOCAL_PRESET_CUSTOM,
    ];

    public static function defaultChatModel(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_DEEPSEEK => 'deepseek-chat',
            self::PROVIDER_GEMINI => 'gemini-2.5-flash',
            default => '',
        };
    }

    public static function defaultReasonerModel(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_DEEPSEEK => 'deepseek-reasoner',
            self::PROVIDER_GEMINI => 'gemini-2.5-pro',
            default => '',
        };
    }

    public static function localPresetBaseUrl(string $preset): string
    {
        return match ($preset) {
            self::LOCAL_PRESET_9ROUTER => 'http://localhost:20128/v1',
            self::LOCAL_PRESET_OLLAMA => 'http://localhost:11434/v1',
            self::LOCAL_PRESET_LMSTUDIO => 'http://localhost:1234/v1',
            default => '',
        };
    }

    public static function providerLabel(string $provider, ?string $localPreset = null): string
    {
        if ($provider === self::PROVIDER_DEEPSEEK) {
            return 'DeepSeek';
        }

        if ($provider === self::PROVIDER_GEMINI) {
            return 'Google Gemini';
        }

        if ($provider === self::PROVIDER_LOCAL) {
            return match ($localPreset) {
                self::LOCAL_PRESET_9ROUTER => '9router (Proxy AI Lokal)',
                self::LOCAL_PRESET_OLLAMA => 'Ollama (AI Lokal Offline)',
                self::LOCAL_PRESET_LMSTUDIO => 'LM Studio (AI Lokal Offline)',
                default => 'AI Lokal / Custom Endpoint',
            };
        }

        return ucfirst($provider);
    }

    public static function baseUrlFor(string $provider, ?string $customBaseUrl = null): string
    {
        return match ($provider) {
            self::PROVIDER_DEEPSEEK => rtrim((string) config('services.deepseek.base_url', 'https://api.deepseek.com'), '/'),
            self::PROVIDER_GEMINI => rtrim((string) config('services.gemini.openai_base_url', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/'),
            self::PROVIDER_LOCAL => rtrim(trim((string) ($customBaseUrl ?: config('services.local_ai.default_base_url', 'http://localhost:20128/v1'))), '/'),
            default => '',
        };
    }
}
