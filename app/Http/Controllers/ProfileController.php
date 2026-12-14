<?php

namespace App\Http\Controllers;

use App\Config\AiProviderCatalog;
use App\Config\TtsVoiceCatalog;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Ai\AiLlmService;
use App\Services\Ai\AiProviderResolver;
use App\Services\Ai\DeepSeekService;
use App\Services\Ai\NeuralTtsService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, AiProviderResolver $resolver): Response
    {
        $user = $request->user();
        $activeProvider = $user->ai_provider ?: AiProviderCatalog::PROVIDER_DEEPSEEK;
        $localPreset = $user->local_ai_preset ?: AiProviderCatalog::LOCAL_PRESET_9ROUTER;

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'hasDeepSeekKey' => $user->hasDeepSeekKey(),
            'deepseekModelReasoner' => $user->deepseek_model_reasoner ?: AiProviderCatalog::defaultReasonerModel(AiProviderCatalog::PROVIDER_DEEPSEEK),
            'deepseekModelChat' => $user->deepseek_model_chat ?: AiProviderCatalog::defaultChatModel(AiProviderCatalog::PROVIDER_DEEPSEEK),
            'ttsProvider' => $user->tts_provider ?: 'browser',
            'hasGeminiKey' => $user->hasGeminiKey(),
            'hasOpenAiKey' => $user->hasOpenAiKey(),
            'aiLlmConfig' => [
                'provider' => $activeProvider,
                'fallbackProvider' => $user->ai_fallback_provider,
                'hasDeepSeekKey' => $user->hasDeepSeekKey(),
                'deepseekModelChat' => $user->deepseek_model_chat ?: AiProviderCatalog::defaultChatModel(AiProviderCatalog::PROVIDER_DEEPSEEK),
                'deepseekModelReasoner' => $user->deepseek_model_reasoner ?: AiProviderCatalog::defaultReasonerModel(AiProviderCatalog::PROVIDER_DEEPSEEK),
                'hasGeminiKey' => $user->hasGeminiKey(),
                'geminiModelChat' => $user->gemini_model_chat ?: AiProviderCatalog::defaultChatModel(AiProviderCatalog::PROVIDER_GEMINI),
                'geminiModelReasoner' => $user->gemini_model_reasoner ?: AiProviderCatalog::defaultReasonerModel(AiProviderCatalog::PROVIDER_GEMINI),
                'localPreset' => $localPreset,
                'localBaseUrl' => $user->local_ai_base_url ?: AiProviderCatalog::localPresetBaseUrl($localPreset),
                'localHasKey' => $user->hasLocalAiKey(),
                'localModelChat' => $user->local_ai_model_chat ?: '',
                'localModelReasoner' => $user->local_ai_model_reasoner ?: '',
                'hasLocalConfig' => $user->hasLocalAiConfig(),
                'isConfigured' => $resolver->isConfiguredFor($user),
                'activeSummary' => $resolver->activeSummaryFor($user),
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    /**
     * DELETE functionality is disabled/replaced by Security features as per request.
     */
    // public function destroy(Request $request): RedirectResponse
    // ...

    /**
     * Toggle Security Code Feature.
     */
    public function toggleSecurity(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->is_security_code_enabled = ! $user->is_security_code_enabled;

        // If disabling, also clear the code? Maybe not, just keep it but ignore.
        // If enabling, assume they will generate one.

        $user->save();

        return Redirect::back();
    }

    /**
     * Generate a new Security Code.
     */
    public function generateSecurityCode(Request $request)
    {
        $user = $request->user();

        // Generate cryptographically secure 6-digit numeric code and store hashed copy
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->security_code = Hash::make($code);
        $user->save();

        return response()->json([
            'code' => $code,
            'message' => 'Kode keamanan berhasil digenerate.',
        ]);
    }

    /**
     * Memperbarui pengaturan DeepSeek API Key dan preferensi model.
     */
    public function updateDeepSeekSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'deepseek_api_key' => 'nullable|string',
            'deepseek_model_reasoner' => 'required|string|max:50',
            'deepseek_model_chat' => 'required|string|max:50',
        ]);

        $user = $request->user();

        if ($request->has('deepseek_api_key') && $request->filled('deepseek_api_key')) {
            $user->deepseek_api_key = trim($validated['deepseek_api_key']);
        } elseif ($request->has('clear_api_key') && $request->boolean('clear_api_key')) {
            $user->deepseek_api_key = null;
        }

        $user->deepseek_model_reasoner = $validated['deepseek_model_reasoner'];
        $user->deepseek_model_chat = $validated['deepseek_model_chat'];
        $user->save();

        return Redirect::back()->with('status', 'deepseek-settings-updated');
    }

    /**
     * Menguji validitas koneksi ke DeepSeek API.
     */
    public function testDeepSeekConnection(Request $request, DeepSeekService $deepSeekService)
    {
        $apiKey = $request->input('deepseek_api_key');
        if (empty($apiKey)) {
            $apiKey = $request->user()->deepseek_api_key;
        }

        $result = $deepSeekService->testConnection($apiKey ?? '');

        return response()->json($result);
    }

    /**
     * Memperbarui pengaturan Multi-Provider AI LLM (DeepSeek, Google Gemini, dan 9router/AI Lokal).
     */
    public function updateAiSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ai_provider' => 'required|string|in:'.implode(',', AiProviderCatalog::PROVIDERS),
            'ai_fallback_provider' => 'nullable|string|in:'.implode(',', AiProviderCatalog::PROVIDERS),
            'deepseek_api_key' => 'nullable|string',
            'clear_deepseek_key' => 'nullable|boolean',
            'deepseek_model_chat' => 'nullable|string|max:100',
            'deepseek_model_reasoner' => 'nullable|string|max:100',
            'gemini_api_key' => 'nullable|string',
            'clear_gemini_key' => 'nullable|boolean',
            'gemini_model_chat' => 'nullable|string|max:100',
            'gemini_model_reasoner' => 'nullable|string|max:100',
            'local_ai_preset' => 'nullable|string|in:'.implode(',', AiProviderCatalog::LOCAL_PRESETS),
            'local_ai_base_url' => 'nullable|string|max:255',
            'local_ai_api_key' => 'nullable|string',
            'clear_local_ai_key' => 'nullable|boolean',
            'local_ai_model_chat' => 'nullable|string|max:120',
            'local_ai_model_reasoner' => 'nullable|string|max:120',
        ]);

        $rawLocalBaseUrl = trim((string) ($validated['local_ai_base_url'] ?? ''));
        $normalizedLocalBaseUrl = null;
        if ($rawLocalBaseUrl !== '') {
            $normalizedLocalBaseUrl = AiLlmService::normalizeAndValidateBaseUrl($rawLocalBaseUrl);
            if ($normalizedLocalBaseUrl === null) {
                throw ValidationException::withMessages([
                    'local_ai_base_url' => 'URL endpoint AI lokal tidak valid. Gunakan skema http:// atau https:// tanpa kredensial tertanam.',
                ]);
            }
        }

        $activeProvider = $validated['ai_provider'];
        $localModelChat = trim((string) ($validated['local_ai_model_chat'] ?? ''));
        if ($activeProvider === AiProviderCatalog::PROVIDER_LOCAL) {
            $errors = [];
            if ($normalizedLocalBaseUrl === null) {
                $errors['local_ai_base_url'] = 'Base URL endpoint wajib diisi saat memilih 9router / AI Lokal.';
            }
            if ($localModelChat === '') {
                $errors['local_ai_model_chat'] = 'Nama model chat wajib diisi saat memilih 9router / AI Lokal.';
            }
            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
        }

        $fallbackProvider = $validated['ai_fallback_provider'] ?? null;
        if ($fallbackProvider === '' || $fallbackProvider === $activeProvider) {
            $fallbackProvider = null;
        }

        $user = $request->user();
        $user->ai_provider = $activeProvider;
        $user->ai_fallback_provider = $fallbackProvider;

        $this->applyApiKeyUpdate($user, $request, 'deepseek_api_key', 'clear_deepseek_key');
        $this->applyApiKeyUpdate($user, $request, 'gemini_api_key', 'clear_gemini_key');
        $this->applyApiKeyUpdate($user, $request, 'local_ai_api_key', 'clear_local_ai_key');

        $user->deepseek_model_chat = trim((string) ($validated['deepseek_model_chat'] ?? '')) ?: AiProviderCatalog::defaultChatModel(AiProviderCatalog::PROVIDER_DEEPSEEK);
        $user->deepseek_model_reasoner = trim((string) ($validated['deepseek_model_reasoner'] ?? '')) ?: AiProviderCatalog::defaultReasonerModel(AiProviderCatalog::PROVIDER_DEEPSEEK);
        $user->gemini_model_chat = trim((string) ($validated['gemini_model_chat'] ?? '')) ?: AiProviderCatalog::defaultChatModel(AiProviderCatalog::PROVIDER_GEMINI);
        $user->gemini_model_reasoner = trim((string) ($validated['gemini_model_reasoner'] ?? '')) ?: AiProviderCatalog::defaultReasonerModel(AiProviderCatalog::PROVIDER_GEMINI);

        $user->local_ai_preset = $validated['local_ai_preset'] ?? ($user->local_ai_preset ?: AiProviderCatalog::LOCAL_PRESET_9ROUTER);
        $user->local_ai_base_url = $normalizedLocalBaseUrl;
        $user->local_ai_model_chat = $localModelChat !== '' ? $localModelChat : null;
        $localModelReasoner = trim((string) ($validated['local_ai_model_reasoner'] ?? ''));
        $user->local_ai_model_reasoner = $localModelReasoner !== '' ? $localModelReasoner : null;

        $user->save();

        return Redirect::back()->with('status', 'ai-settings-updated');
    }

    /**
     * Menguji koneksi dan memuat daftar model (atau menguji 1 model spesifik) dari provider AI LLM yang dipilih.
     */
    public function testAiConnection(Request $request, AiLlmService $aiLlmService, AiProviderResolver $resolver)
    {
        $validated = $request->validate([
            'provider' => 'required|string|in:'.implode(',', AiProviderCatalog::PROVIDERS),
            'mode' => 'nullable|string|in:models,model',
            'model' => 'nullable|string|max:120',
            'api_key' => 'nullable|string',
            'base_url' => 'nullable|string|max:255',
            'preset' => 'nullable|string|in:'.implode(',', AiProviderCatalog::LOCAL_PRESETS),
        ]);

        $user = $request->user();
        $provider = $validated['provider'];
        $apiKey = trim((string) ($validated['api_key'] ?? ''));

        if ($apiKey === '') {
            $apiKey = $resolver->savedApiKeyFor($user, $provider);
        }

        $baseUrl = trim((string) ($validated['base_url'] ?? ''));
        if ($provider === AiProviderCatalog::PROVIDER_LOCAL && $baseUrl === '') {
            $baseUrl = (string) ($user->local_ai_base_url ?: AiProviderCatalog::localPresetBaseUrl($validated['preset'] ?? AiProviderCatalog::LOCAL_PRESET_9ROUTER));
        }

        $params = [
            'api_key' => $apiKey,
            'base_url' => $baseUrl,
            'preset' => $validated['preset'] ?? $user->local_ai_preset,
        ];

        if (($validated['mode'] ?? 'models') === 'model') {
            $model = trim((string) ($validated['model'] ?? ''));
            if ($model === '') {
                $model = match ($provider) {
                    AiProviderCatalog::PROVIDER_DEEPSEEK => (string) ($user->deepseek_model_chat ?: AiProviderCatalog::defaultChatModel($provider)),
                    AiProviderCatalog::PROVIDER_GEMINI => (string) ($user->gemini_model_chat ?: AiProviderCatalog::defaultChatModel($provider)),
                    AiProviderCatalog::PROVIDER_LOCAL => (string) ($user->local_ai_model_chat ?? ''),
                    default => '',
                };
            }

            return response()->json($aiLlmService->testModel($provider, $model, $params));
        }

        return response()->json($aiLlmService->testConnection($provider, $params));
    }

    protected function applyApiKeyUpdate($user, Request $request, string $attribute, string $clearFlag): void
    {
        if ($request->filled($attribute)) {
            $user->{$attribute} = trim((string) $request->input($attribute));
        } elseif ($request->boolean($clearFlag)) {
            $user->{$attribute} = null;
        }
    }

    /**
     * Memperbarui pengaturan provider dan API Key Neural TTS (Gemini / OpenAI) per pengguna.
     */
    public function updateTtsSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tts_provider' => 'required|string|in:'.implode(',', TtsVoiceCatalog::PROVIDERS),
            'gemini_api_key' => 'nullable|string',
            'openai_api_key' => 'nullable|string',
        ]);

        $user = $request->user();
        $user->tts_provider = $validated['tts_provider'];

        if ($request->filled('gemini_api_key')) {
            $user->gemini_api_key = trim((string) $validated['gemini_api_key']);
        } elseif ($request->boolean('clear_gemini_key')) {
            $user->gemini_api_key = null;
        }

        if ($request->filled('openai_api_key')) {
            $user->openai_api_key = trim((string) $validated['openai_api_key']);
        } elseif ($request->boolean('clear_openai_key')) {
            $user->openai_api_key = null;
        }

        $user->save();

        return Redirect::back()->with('status', 'tts-settings-updated');
    }

    /**
     * Menguji validitas koneksi API Key Neural TTS (Gemini / OpenAI).
     */
    public function testTtsConnection(Request $request, NeuralTtsService $ttsService)
    {
        $validated = $request->validate([
            'provider' => 'required|string|in:edge,gemini,openai',
            'api_key' => 'nullable|string',
        ]);

        $provider = $validated['provider'];
        $apiKey = trim((string) ($validated['api_key'] ?? ''));

        if ($provider !== 'edge' && $apiKey === '') {
            $user = $request->user();
            $apiKey = $provider === 'gemini'
                ? (string) $user->gemini_api_key
                : (string) $user->openai_api_key;
        }

        return response()->json($ttsService->testConnection($provider, $apiKey));
    }
}
