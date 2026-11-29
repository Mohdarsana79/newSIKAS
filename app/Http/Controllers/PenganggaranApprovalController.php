<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Services\ActivityLogger;
use App\Services\PenganggaranApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PenganggaranApprovalController extends Controller
{
    protected string $variant;

    public function __construct(
        private readonly PenganggaranApprovalService $approvalService,
        private readonly ActivityLogger $activityLogger,
    ) {
        $this->middleware(function ($request, $next) {
            $this->variant = app()->bound('variant') ? app('variant') : VariantConfig::REGULER;

            return $next($request);
        });
    }

    /**
     * Bendahara mengajukan RKAS Awal atau RKAS Perubahan untuk disahkan.
     */
    public function submit(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $result = $this->approvalService->submit(
            $this->variant,
            $id,
            $scope,
            $validated['catatan'] ?? null,
            $user,
        );

        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = $result['auto_approved']
            ? "{$scopeLabel} berhasil diajukan dan langsung disahkan otomatis (tidak ada akun Kepala Sekolah)."
            : "{$scopeLabel} berhasil diajukan dan sedang menunggu pengesahan Kepala Sekolah.";

        $this->logActivity(
            $request,
            'update',
            $result['auto_approved']
                ? "Mengajukan & mengesahkan otomatis {$scopeLabel} (".VariantConfig::title($this->variant).')'
                : "Mengajukan {$scopeLabel} untuk pengesahan Kepala Sekolah (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'status' => $result['status'],
                'auto_approved' => $result['auto_approved'],
                'penganggaran' => $result['penganggaran'],
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Bendahara menarik kembali pengajuan RKAS Awal / RKAS Perubahan yang belum disahkan.
     */
    public function withdraw(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $penganggaran = $this->approvalService->withdraw($this->variant, $id, $scope);
        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = "Pengajuan {$scopeLabel} berhasil ditarik kembali ke status draft.";

        $this->logActivity(
            $request,
            'update',
            "Menarik kembali pengajuan {$scopeLabel} (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'penganggaran' => $penganggaran,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Bendahara membuka kembali dokumen yang disahkan otomatis (tanpa akun Kepala Sekolah) menjadi draft.
     */
    public function reopen(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $penganggaran = $this->approvalService->reopenAutoApproved($this->variant, $id, $scope);
        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = "{$scopeLabel} berhasil dibuka kembali ke status draft.";

        $this->logActivity(
            $request,
            'update',
            "Membuka kembali draft {$scopeLabel} yang disahkan otomatis (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'penganggaran' => $penganggaran,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Berikan stempel persetujuan penganggaran RKAS Awal / RKAS Perubahan oleh Kepala Sekolah.
     */
    public function approve(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();

        if (! $user || ! $this->approvalService->canUserApprove($user)) {
            abort(403, 'Akun Anda tidak memiliki wewenang untuk menyetujui anggaran.');
        }

        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
            'catatan_persetujuan' => ['nullable', 'string', 'max:1000'],
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $penganggaran = $this->approvalService->approve(
            $this->variant,
            $id,
            $scope,
            $validated['catatan_persetujuan'] ?? null,
            $user,
        );

        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = "Penganggaran {$scopeLabel} berhasil disahkan / disetujui oleh Kepala Sekolah.";

        $this->logActivity(
            $request,
            'update',
            "Mengesahkan {$scopeLabel} (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => "{$scopeLabel} berhasil disetujui.",
                'penganggaran' => $penganggaran,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Kepala Sekolah mengembalikan pengajuan RKAS Awal / RKAS Perubahan untuk direvisi Bendahara.
     */
    public function revise(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();

        if (! $user || ! $this->approvalService->canUserApprove($user)) {
            abort(403, 'Akun Anda tidak memiliki wewenang untuk meminta revisi pengajuan anggaran.');
        }

        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
            'catatan' => ['required', 'string', 'max:1000'],
        ], [
            'catatan.required' => 'Mohon isi catatan revisi agar Bendahara mengetahui hal yang perlu diperbaiki.',
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $penganggaran = $this->approvalService->requestRevision(
            $this->variant,
            $id,
            $scope,
            $validated['catatan'],
            $user,
        );

        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = "Pengajuan {$scopeLabel} dikembalikan ke Bendahara untuk direvisi.";

        $this->logActivity(
            $request,
            'update',
            "Meminta revisi pengajuan {$scopeLabel} (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'penganggaran' => $penganggaran,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Batalkan status persetujuan penganggaran RKAS Awal / RKAS Perubahan.
     */
    public function unapprove(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();

        if (! $user || ! $this->approvalService->canUserApprove($user)) {
            abort(403, 'Akun Anda tidak memiliki wewenang untuk membatalkan persetujuan anggaran.');
        }

        $validated = $request->validate([
            'scope' => ['nullable', 'in:rkas,rkas_perubahan'],
        ]);

        $scope = (string) ($validated['scope'] ?? PenganggaranApprovalService::SCOPE_RKAS);
        $penganggaran = $this->approvalService->unapprove($this->variant, $id, $scope, $user);
        $scopeLabel = $this->approvalService->scopeLabel($scope);
        $message = "Persetujuan {$scopeLabel} berhasil dibatalkan.";

        $this->logActivity(
            $request,
            'update',
            "Membatalkan pengesahan {$scopeLabel} (".VariantConfig::title($this->variant).')',
        );

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'penganggaran' => $penganggaran,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function wantsPureJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    private function logActivity(Request $request, string $action, string $description): void
    {
        $this->activityLogger->log([
            'user_id' => $request->user()?->id,
            'actor_name' => $request->user()?->name ?? 'Pengguna',
            'module' => 'penganggaran',
            'variant' => $this->variant,
            'action' => $action,
            'description' => $description,
            'route_name' => $request->route()?->getName(),
            'http_method' => $request->method(),
            'url_path' => '/'.ltrim($request->path(), '/'),
            'status_code' => Response::HTTP_OK,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
