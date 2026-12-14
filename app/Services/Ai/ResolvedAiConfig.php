<?php

namespace App\Services\Ai;

/**
 * Representasi immutable konfigurasi provider AI yang telah diresolusi untuk satu pemanggilan LLM.
 */
final readonly class ResolvedAiConfig
{
    public function __construct(
        public string $provider,
        public string $label,
        public string $baseUrl,
        public ?string $apiKey,
        public string $chatModel,
        public string $reasonerModel,
        public string $source,
        public bool $isFallback = false,
    ) {}
}
