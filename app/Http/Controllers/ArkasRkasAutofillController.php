<?php

namespace App\Http\Controllers;

use App\Services\ArkasRkasAutofillService;
use App\Services\ArkasStateStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class ArkasRkasAutofillController extends Controller
{
    public function pair(Request $request, ArkasStateStore $stateStore): JsonResponse
    {
        $rateKey = 'arkas-helper-pair:'.($request->ip() ?: 'unknown');
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $retryAfter = RateLimiter::availableIn($rateKey);

            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak percobaan pairing gagal. Coba lagi dalam {$retryAfter} detik.",
                'retry_after' => $retryAfter,
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        $validated = $request->validate([
            'pairing_code' => ['required', 'string', 'max:16'],
            'pin' => ['required', 'string', 'min:4', 'max:6'],
        ]);

        $token = $stateStore->exchangeHelperPairingCode(
            (string) $validated['pairing_code'],
            (string) $validated['pin']
        );

        if ($token === null) {
            RateLimiter::hit($rateKey, 600);

            return response()->json([
                'status' => 'error',
                'message' => 'Kode Pairing tidak valid/kedaluwarsa atau PIN salah.',
            ], 401);
        }

        RateLimiter::clear($rateKey);

        return response()->json([
            'status' => 'ok',
            'sync_token' => $token,
        ]);
    }

    public function options(ArkasRkasAutofillService $service): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            ...$service->getOptions(),
        ]);
    }

    public function queue(Request $request, ArkasRkasAutofillService $service): JsonResponse
    {
        $validated = $request->validate([
            'variant' => ['required', 'string', Rule::in(ArkasRkasAutofillService::SUPPORTED_VARIANTS)],
            'penganggaran_id' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'string', Rule::in(ArkasRkasAutofillService::SUPPORTED_MODES)],
            'pergeseran_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $queue = $service->getQueue(
            (string) $validated['variant'],
            (int) $validated['penganggaran_id'],
            (string) $validated['mode'],
            (int) ($validated['pergeseran_id'] ?? 0)
        );

        return response()->json([
            'status' => 'ok',
            ...$queue,
        ]);
    }

    public function progress(Request $request, ArkasRkasAutofillService $service): JsonResponse
    {
        $validated = $request->validate([
            'variant' => ['required', 'string', Rule::in(ArkasRkasAutofillService::SUPPORTED_VARIANTS)],
            'penganggaran_id' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'string', Rule::in(ArkasRkasAutofillService::SUPPORTED_MODES)],
            'pergeseran_id' => ['nullable', 'integer', 'min:0'],
            'item_key' => ['required', 'string', 'size:64'],
            'item_fingerprint' => ['required', 'string', 'size:64'],
            'status' => ['required', 'string', 'in:pending,done,skipped'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json($service->saveProgress($validated));
    }

    public function profile(Request $request, ArkasRkasAutofillService $service): JsonResponse
    {
        $version = $request->query('arkas_version');

        return response()->json($service->getProfile(is_string($version) ? $version : null));
    }
}
