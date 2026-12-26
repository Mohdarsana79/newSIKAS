<?php

namespace App\Http\Controllers;

use App\Services\Canvas\CanvasDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CanvasController extends Controller
{
    public function __construct(
        private readonly CanvasDataService $canvasDataService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Canvas/Index', $this->canvasDataService->getInitialMeta());
    }

    public function block(Request $request, string $blockKey): JsonResponse
    {
        if (! in_array($blockKey, CanvasDataService::VALID_BLOCKS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Blok presentasi tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'variant' => ['nullable', 'string', 'max:40'],
            'rkas_mode' => ['nullable', 'string', 'in:awal,perubahan'],
            'tahap' => ['nullable', 'string', 'in:all,1,2'],
            'bulan' => ['nullable', 'string', 'max:20'],
            'periode_type' => ['nullable', 'string', 'in:bulanan,tahap,tahunan'],
            'tahapan_format' => ['nullable', 'string', 'in:tahapan,tahapan_v1,tahapan_v2'],
            'program_code' => ['nullable', 'string', 'max:20'],
            'uraian_mode' => ['nullable', 'string', 'in:sikas,arkas'],
        ]);

        return response()->json(
            $this->canvasDataService->getBlockData($blockKey, $validated)
        );
    }
}
