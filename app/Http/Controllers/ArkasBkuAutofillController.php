<?php

namespace App\Http\Controllers;

use App\Services\ArkasBkuAutofillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ArkasBkuAutofillController extends Controller
{
    public function options(ArkasBkuAutofillService $service): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            ...$service->getOptions(),
        ]);
    }

    public function queue(Request $request, ArkasBkuAutofillService $service): JsonResponse
    {
        $validated = $request->validate([
            'variant' => ['required', 'string', Rule::in(ArkasBkuAutofillService::SUPPORTED_VARIANTS)],
            'penganggaran_id' => ['required', 'integer', 'min:1'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $queue = $service->getQueue(
            (string) $validated['variant'],
            (int) $validated['penganggaran_id'],
            (int) $validated['bulan']
        );

        return response()->json([
            'status' => 'ok',
            ...$queue,
        ]);
    }

    public function progress(Request $request, ArkasBkuAutofillService $service): JsonResponse
    {
        $validated = $request->validate([
            'variant' => ['required', 'string', Rule::in(ArkasBkuAutofillService::SUPPORTED_VARIANTS)],
            'penganggaran_id' => ['required', 'integer', 'min:1'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'item_key' => ['required', 'string', 'size:64'],
            'item_fingerprint' => ['required', 'string', 'size:64'],
            'status' => ['required', 'string', 'in:pending,done,skipped'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json($service->saveProgress($validated));
    }
}
