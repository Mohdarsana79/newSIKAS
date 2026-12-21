<?php

namespace App\Http\Controllers;

use App\Services\ArkasRkasAutofillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ArkasRkasAutofillController extends Controller
{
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
