<?php

namespace App\Services\Ai;

use App\Config\AiProviderCatalog;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan LLM terpadu berbasis protokol OpenAI-compatible untuk DeepSeek, Google Gemini, dan 9router/AI Lokal.
 */
class AiLlmService
{
    public const ERROR_NO_API_KEY = 'NO_API_KEY';

    public const ERROR_MODEL_UNAVAILABLE = 'MODEL_UNAVAILABLE';

    public function __construct(
        protected AiProviderResolver $resolver,
    ) {}

    /**
     * Memvalidasi dan menormalkan Base URL endpoint (hanya http/https tanpa kredensial tertanam).
     */
    public static function normalizeAndValidateBaseUrl(?string $rawUrl): ?string
    {
        $url = trim((string) $rawUrl);
        if ($url === '' || preg_match('/\s/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return rtrim($url, '/');
    }

    /**
     * Menguji koneksi dan mengambil daftar model dari endpoint /models provider terkait.
     *
     * @param  array{api_key?: ?string, base_url?: ?string, preset?: ?string}  $params
     * @return array{success: bool, message: string, models?: list<string>}
     */
    public function testConnection(string $provider, array $params = []): array
    {
        $resolved = $this->resolveTestEndpoint($provider, $params);
        if (! $resolved['success']) {
            return ['success' => false, 'message' => $resolved['message']];
        }

        ['label' => $label, 'baseUrl' => $baseUrl, 'apiKey' => $apiKey] = $resolved;

        try {
            $response = $this->httpClient($apiKey !== '' ? $apiKey : null, 15)
                ->get("{$baseUrl}/models");

            if ($response->successful()) {
                $data = $response->json();
                $modelIds = collect($data['data'] ?? [])
                    ->pluck('id')
                    ->filter(fn ($id) => is_string($id) && trim($id) !== '')
                    ->map(fn (string $id) => $this->normalizeModelId($provider, $id))
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                return [
                    'success' => true,
                    'message' => "Koneksi ke {$label} berhasil terhubung!",
                    'models' => $modelIds,
                ];
            }

            $rawError = (string) ($response->json('error.message') ?? $response->body());

            return [
                'success' => false,
                'message' => $this->formatHttpErrorMessage($provider, $label, $baseUrl, $response->status(), $rawError),
            ];
        } catch (ConnectionException $e) {
            Log::warning("AI connection test network error ({$provider}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => $this->formatConnectionErrorMessage($provider, $label, $baseUrl, $e->getMessage()),
            ];
        } catch (\Throwable $e) {
            Log::error("AI connection test error ({$provider}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => "Gagal menghubungi server {$label}: ".$e->getMessage(),
            ];
        }
    }

    /**
     * Menguji ketersediaan model spesifik melalui ping ringan ke endpoint /chat/completions.
     *
     * @param  array{api_key?: ?string, base_url?: ?string, preset?: ?string}  $params
     * @return array{success: bool, message: string, model?: string, error_type?: string}
     */
    public function testModel(string $provider, string $model, array $params = []): array
    {
        $model = trim($model);
        if ($model === '') {
            return [
                'success' => false,
                'message' => 'Nama model yang akan diuji tidak boleh kosong.',
            ];
        }

        $resolved = $this->resolveTestEndpoint($provider, $params);
        if (! $resolved['success']) {
            return ['success' => false, 'message' => $resolved['message']];
        }

        ['label' => $label, 'baseUrl' => $baseUrl, 'apiKey' => $apiKey] = $resolved;

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'user', 'content' => 'Balas singkat: OK'],
            ],
            'max_tokens' => 16,
            'temperature' => 0,
        ];

        try {
            $response = $this->httpClient($apiKey !== '' ? $apiKey : null, 20)
                ->post("{$baseUrl}/chat/completions", $payload);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => "Model \"{$model}\" pada {$label} tersedia dan siap digunakan!",
                    'model' => $model,
                ];
            }

            $statusCode = $response->status();
            $rawBody = (string) $response->body();
            $rawError = (string) ($response->json('error.message') ?? $rawBody);

            Log::warning("AI model test error ({$provider}, HTTP {$statusCode}, model={$model}): {$rawBody}");

            if ($this->isModelUnavailableError($statusCode, $rawBody)) {
                return [
                    'success' => false,
                    'error_type' => self::ERROR_MODEL_UNAVAILABLE,
                    'message' => $this->formatModelUnavailableMessage($label, $model),
                ];
            }

            return [
                'success' => false,
                'message' => $this->formatHttpErrorMessage($provider, $label, $baseUrl, $statusCode, $rawError),
            ];
        } catch (ConnectionException $e) {
            Log::warning("AI model test network error ({$provider}/{$model}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => $this->formatConnectionErrorMessage($provider, $label, $baseUrl, $e->getMessage()),
            ];
        } catch (\Throwable $e) {
            Log::error("AI model test error ({$provider}/{$model}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => "Gagal menguji model \"{$model}\" pada {$label}: ".$e->getMessage(),
            ];
        }
    }

    /**
     * @param  array{api_key?: ?string, base_url?: ?string, preset?: ?string}  $params
     * @return array{success: bool, message?: string, label?: string, baseUrl?: string, apiKey?: string}
     */
    protected function resolveTestEndpoint(string $provider, array $params): array
    {
        if (! in_array($provider, AiProviderCatalog::PROVIDERS, true)) {
            return [
                'success' => false,
                'message' => 'Provider AI tidak dikenali.',
            ];
        }

        $preset = $params['preset'] ?? null;
        $label = AiProviderCatalog::providerLabel($provider, is_string($preset) ? $preset : null);
        $apiKey = trim((string) ($params['api_key'] ?? ''));

        if ($provider === AiProviderCatalog::PROVIDER_LOCAL) {
            $baseUrl = self::normalizeAndValidateBaseUrl($params['base_url'] ?? null);
            if ($baseUrl === null) {
                return [
                    'success' => false,
                    'message' => 'URL endpoint AI lokal tidak valid. Gunakan skema http:// atau https:// tanpa kredensial tertanam.',
                ];
            }
        } else {
            if ($apiKey === '') {
                return [
                    'success' => false,
                    'message' => "API Key {$label} tidak boleh kosong.",
                ];
            }
            $baseUrl = AiProviderCatalog::baseUrlFor($provider);
        }

        return [
            'success' => true,
            'label' => $label,
            'baseUrl' => $baseUrl,
            'apiKey' => $apiKey,
        ];
    }

    public function callChatForUser(User $user, array $messages, array $options = []): array
    {
        return $this->executeForUser($user, 'chat', $messages, [], $options);
    }

    public function callReasonerForUser(User $user, array $messages, array $options = []): array
    {
        return $this->executeForUser($user, 'reasoner', $messages, [], $options);
    }

    public function callChatWithToolsForUser(User $user, array $messages, array $tools = [], array $options = []): array
    {
        return $this->executeForUser($user, 'tools', $messages, $tools, $options);
    }

    protected function executeForUser(User $user, string $mode, array $messages, array $tools = [], array $options = []): array
    {
        $chain = $this->resolver->resolveChainFor($user);
        if (empty($chain)) {
            return [
                'success' => false,
                'error_type' => self::ERROR_NO_API_KEY,
                'message' => 'Provider AI belum dikonfigurasi pada profil Anda maupun akun Bendahara. Silakan atur DeepSeek, Google Gemini, atau 9router/AI Lokal di menu Profil Pengguna.',
            ];
        }

        $lastFailure = null;
        $totalConfigs = count($chain);

        foreach ($chain as $index => $config) {
            $hasNextFallback = ($index + 1) < $totalConfigs;
            $attempt = $this->sendCompletionRequest($config, $mode, $messages, $tools, $options);

            if ($attempt['success']) {
                return $attempt;
            }

            $lastFailure = $attempt;
            $retryable = (bool) ($attempt['retryable'] ?? false);

            if ($retryable && $hasNextFallback) {
                Log::warning("AI provider '{$config->provider}' failed ({$attempt['message']}). Retrying with fallback '{$chain[$index + 1]->provider}'.");

                continue;
            }

            unset($attempt['retryable']);

            return $attempt;
        }

        if (is_array($lastFailure)) {
            unset($lastFailure['retryable']);

            return $lastFailure;
        }

        return [
            'success' => false,
            'message' => 'Gagal menghubungi layanan AI.',
        ];
    }

    protected function sendCompletionRequest(
        ResolvedAiConfig $config,
        string $mode,
        array $messages,
        array $tools,
        array $options,
    ): array {
        $model = trim((string) ($options['model'] ?? ''));
        if ($model === '') {
            $model = $mode === 'reasoner' ? $config->reasonerModel : $config->chatModel;
        }

        $timeout = (int) ($options['timeout'] ?? ($mode === 'reasoner' ? 90 : 45));
        $payload = $this->buildCompletionPayload($mode, $model, $messages, $tools, $options);

        try {
            $response = $this->httpClient($config->apiKey, $timeout)
                ->post("{$config->baseUrl}/chat/completions", $payload);

            if ($response->successful()) {
                $data = $response->json();
                $choiceData = $data['choices'][0] ?? [];
                $choice = $choiceData['message'] ?? [];

                return [
                    'success' => true,
                    'message' => $choice,
                    'content' => $this->normalizeMessageContent($choice['content'] ?? ''),
                    'reasoning_content' => isset($choice['reasoning_content'])
                        ? $this->normalizeReasoningContent($choice['reasoning_content'])
                        : null,
                    'tool_calls' => $choice['tool_calls'] ?? [],
                    'finish_reason' => $choiceData['finish_reason'] ?? null,
                    'usage' => $data['usage'] ?? [],
                    'provider_used' => $config->provider,
                    'provider_label' => $config->label,
                    'model_used' => $model,
                    'used_fallback' => $config->isFallback,
                ];
            }

            $statusCode = $response->status();
            $rawBody = (string) $response->body();
            $rawError = (string) ($response->json('error.message') ?? $rawBody);
            $isModelUnavailable = $this->isModelUnavailableError($statusCode, $rawBody);

            Log::warning("AI API error ({$config->provider}, HTTP {$statusCode}, model={$model}): {$rawBody}");

            if ($isModelUnavailable) {
                return [
                    'success' => false,
                    'error_type' => self::ERROR_MODEL_UNAVAILABLE,
                    'message' => $this->formatModelUnavailableMessage($config->label, $model),
                    'status_code' => $statusCode,
                    'provider_used' => $config->provider,
                    'model_used' => $model,
                    'retryable' => true,
                ];
            }

            $formattedMessage = $this->formatHttpErrorMessage($config->provider, $config->label, $config->baseUrl, $statusCode, $rawError);

            return [
                'success' => false,
                'message' => $formattedMessage,
                'status_code' => $statusCode,
                'provider_used' => $config->provider,
                'retryable' => $this->isRetryableStatus($statusCode),
            ];
        } catch (ConnectionException $e) {
            Log::warning("AI network error ({$config->provider}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => $this->formatConnectionErrorMessage($config->provider, $config->label, $config->baseUrl, $e->getMessage()),
                'provider_used' => $config->provider,
                'retryable' => true,
            ];
        } catch (RequestException $e) {
            $statusCode = $e->response?->status();
            Log::warning("AI request exception ({$config->provider}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => $statusCode !== null
                    ? $this->formatHttpErrorMessage($config->provider, $config->label, $config->baseUrl, $statusCode, $e->getMessage())
                    : $this->formatConnectionErrorMessage($config->provider, $config->label, $config->baseUrl, $e->getMessage()),
                'status_code' => $statusCode,
                'provider_used' => $config->provider,
                'retryable' => $statusCode !== null ? $this->isRetryableStatus($statusCode) : true,
            ];
        } catch (\Throwable $e) {
            Log::error("AI call exception ({$config->provider}): ".$e->getMessage());

            return [
                'success' => false,
                'message' => "Terjadi kesalahan saat menghubungi {$config->label}: ".$e->getMessage(),
                'provider_used' => $config->provider,
                'retryable' => false,
            ];
        }
    }

    protected function buildCompletionPayload(string $mode, string $model, array $messages, array $tools, array $options): array
    {
        $extra = $options;
        unset($extra['timeout'], $extra['model'], $extra['tools'], $extra['tool_choice']);

        if ($mode === 'reasoner') {
            return array_merge([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => $options['max_tokens'] ?? 4096,
            ], $extra);
        }

        if ($mode === 'tools') {
            $payload = array_merge([
                'model' => $model,
                'messages' => $messages,
                'temperature' => $options['temperature'] ?? 0.3,
                'max_tokens' => $options['max_tokens'] ?? 8192,
            ], $extra);

            if (! empty($tools)) {
                $payload['tools'] = $tools;
                $payload['tool_choice'] = $options['tool_choice'] ?? 'auto';
            }

            return $payload;
        }

        return array_merge([
            'model' => $model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.7,
        ], $extra);
    }

    protected function httpClient(?string $apiKey, int $timeout): PendingRequest
    {
        $request = Http::timeout($timeout)->acceptJson();

        if (! empty($apiKey)) {
            $request = $request->withToken($apiKey);
        }

        return $request;
    }

    protected function normalizeModelId(string $provider, string $id): string
    {
        $trimmed = trim($id);
        if ($provider === AiProviderCatalog::PROVIDER_GEMINI) {
            return preg_replace('#^models/#', '', $trimmed) ?: $trimmed;
        }

        return $trimmed;
    }

    /**
     * Normalize OpenAI-compatible message.content (string or content-block array) to plain text.
     */
    protected function normalizeMessageContent(mixed $rawContent): string
    {
        if (is_string($rawContent)) {
            return $rawContent;
        }

        if (! is_array($rawContent)) {
            return '';
        }

        $chunks = [];
        foreach ($rawContent as $part) {
            if (is_string($part)) {
                $chunks[] = $part;

                continue;
            }
            if (! is_array($part)) {
                continue;
            }
            $type = strtolower(trim((string) ($part['type'] ?? 'text')));
            if ($type === 'thinking' || $type === 'reasoning') {
                continue;
            }
            if (is_string($part['text'] ?? null)) {
                $chunks[] = $part['text'];
            } elseif (is_string($part['content'] ?? null)) {
                $chunks[] = $part['content'];
            }
        }

        return implode('', $chunks);
    }

    /**
     * Normalize reasoning_content (string or array of thinking blocks) to plain text.
     */
    protected function normalizeReasoningContent(mixed $rawReasoning): ?string
    {
        if (is_string($rawReasoning)) {
            return $rawReasoning;
        }

        if (! is_array($rawReasoning)) {
            return null;
        }

        $chunks = [];
        foreach ($rawReasoning as $part) {
            if (is_string($part)) {
                $chunks[] = $part;
            } elseif (is_array($part)) {
                $text = $part['text'] ?? $part['thinking'] ?? $part['content'] ?? null;
                if (is_string($text)) {
                    $chunks[] = $text;
                }
            }
        }

        $joined = implode('', $chunks);

        return $joined !== '' ? $joined : null;
    }

    protected function isRetryableStatus(int $statusCode): bool
    {
        return $statusCode === 402 || $statusCode === 429 || $statusCode >= 500;
    }

    /**
     * Mendeteksi error ketersediaan model di seluruh provider, termasuk error upstream 404/NOT_FOUND
     * yang dibungkus menjadi HTTP 503/400/422 oleh gateway seperti 9router.
     */
    protected function isModelUnavailableError(int $statusCode, string $rawError): bool
    {
        if (! in_array($statusCode, [400, 404, 422, 500, 503], true)) {
            return false;
        }

        $lower = strtolower($rawError);

        if ($statusCode === 404) {
            $looksLikeHtmlPage = str_contains($lower, '<!doctype html') || str_contains($lower, '<html');

            return ! $looksLikeHtmlPage;
        }

        if (
            str_contains($lower, 'requested entity was not found')
            || str_contains($lower, 'model_not_found')
            || str_contains($lower, 'unknown model')
            || str_contains($lower, 'no such model')
        ) {
            return true;
        }

        if (preg_match('/\[404\]|"code"\s*:\s*404|"status"\s*:\s*"not_found"|\bnot_found\b/', $lower) === 1) {
            return true;
        }

        return preg_match('/model\b.{0,80}\b(not found|does not exist|unavailable|not available|not supported|deprecated|removed)/', $lower) === 1;
    }

    protected function formatModelUnavailableMessage(string $label, ?string $model): string
    {
        $cleanModel = trim((string) $model);
        if ($cleanModel !== '') {
            return "Model \"{$cleanModel}\" tidak tersedia lagi atau tidak ditemukan pada {$label}. Silakan pilih atau cari model lain yang tersedia di menu Profil Pengguna.";
        }

        return "Model yang dipilih tidak tersedia lagi atau tidak ditemukan pada {$label}. Silakan pilih atau cari model lain yang tersedia di menu Profil Pengguna.";
    }

    protected function formatHttpErrorMessage(string $provider, string $label, string $baseUrl, int $statusCode, string $rawError): string
    {
        if ($statusCode === 401 || $statusCode === 403) {
            return "Kunci API {$label} tidak valid atau akses ditolak (HTTP {$statusCode}).";
        }

        if ($statusCode === 402) {
            return "Saldo atau kuota API {$label} telah habis.";
        }

        if ($statusCode === 429) {
            return "Batas laju permintaan (Rate Limit) {$label} tercapai. Mohon tunggu beberapa saat atau aktifkan provider cadangan.";
        }

        if ($provider === AiProviderCatalog::PROVIDER_LOCAL && $statusCode === 404) {
            return "Endpoint atau model {$label} di {$baseUrl} tidak ditemukan (HTTP 404). Pastikan URL berakhiran /v1 dan nama model sudah tersedia.";
        }

        $detail = trim($rawError) !== '' ? trim($rawError) : "HTTP {$statusCode}";

        return "{$label} error (HTTP {$statusCode}): {$detail}";
    }

    protected function formatConnectionErrorMessage(string $provider, string $label, string $baseUrl, string $detail): string
    {
        if ($provider === AiProviderCatalog::PROVIDER_LOCAL) {
            return "Gagal terhubung ke {$label} di {$baseUrl} — pastikan service lokal (seperti 9router/Ollama/LM Studio) sudah berjalan dan dapat diakses. ({$detail})";
        }

        return "Terjadi kesalahan jaringan saat menghubungi {$label}: {$detail}";
    }
}
