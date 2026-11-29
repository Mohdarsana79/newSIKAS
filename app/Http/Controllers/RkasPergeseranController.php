<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Models\RkasPergeseran;
use App\Services\ActivityLogger;
use App\Services\RkasPergeseranService;
use App\Services\SmartNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RkasPergeseranController extends Controller
{
    public function __construct(
        private readonly RkasPergeseranService $pergeseranService,
        private readonly ActivityLogger $activityLogger,
        private readonly SmartNotificationService $smartNotifications,
    ) {}

    public function startRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleStart($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function submitRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleSubmit($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function cancelRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleCancel($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function withdrawRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleWithdraw($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function approveRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleApprove($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function reviseRkas(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleRevise($request, $id, RkasPergeseran::SCOPE_RKAS);
    }

    public function historyRkas(int $id): JsonResponse
    {
        return $this->handleHistory($id, RkasPergeseran::SCOPE_RKAS);
    }

    public function startRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleStart($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function submitRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleSubmit($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function cancelRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleCancel($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function withdrawRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleWithdraw($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function approveRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleApprove($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function reviseRkasPerubahan(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->handleRevise($request, $id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    public function historyRkasPerubahan(int $id): JsonResponse
    {
        return $this->handleHistory($id, RkasPergeseran::SCOPE_RKAS_PERUBAHAN);
    }

    private function handleStart(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $variant = $this->resolveVariant();
        $session = $this->pergeseranService->start(
            $variant,
            $scope,
            $penganggaranId,
            $request->user()?->id,
        );

        $scopeLabel = $scope === RkasPergeseran::SCOPE_RKAS_PERUBAHAN ? 'RKAS Perubahan' : 'RKAS';
        $this->logActivity(
            $request,
            $variant,
            'create',
            "Memulai sesi Pergeseran ke-{$session->urutan} {$scopeLabel} (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = "Mode Pergeseran ke-{$session->urutan} aktif. Silakan geser anggaran sesuai kategori rekening masing-masing.";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $this->pergeseranService->getActivePayload($variant, $scope, $penganggaranId),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleSubmit(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $variant = $this->resolveVariant();

        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $actor = $request->user();
        $session = $this->pergeseranService->submit(
            $variant,
            $scope,
            $penganggaranId,
            $validated['catatan'] ?? null,
            $actor?->id,
        );

        $scopeLabel = $session->scopeLabel();
        $awaitingApproval = $session->status === RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN;

        $this->smartNotifications->clearNotificationsForPergeseran($session->id);
        if ($awaitingApproval && $actor) {
            $this->smartNotifications->notifyPergeseranSubmitted($actor, $session);
        }

        $this->logActivity(
            $request,
            $variant,
            'update',
            $awaitingApproval
                ? "Mengajukan Pergeseran ke-{$session->urutan} {$scopeLabel} untuk pengesahan Kepala Sekolah (".VariantConfig::title($variant).')'
                : "Mengajukan & mengesahkan otomatis Pergeseran ke-{$session->urutan} {$scopeLabel} (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = $awaitingApproval
            ? "Pergeseran ke-{$session->urutan} berhasil diajukan dan sedang menunggu pengesahan Kepala Sekolah."
            : "Pergeseran ke-{$session->urutan} berhasil diajukan dan langsung disahkan (tidak ada akun Kepala Sekolah).";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'id' => $session->id,
                    'urutan' => $session->urutan,
                    'status' => $session->status,
                    'requires_approval' => (bool) $session->requires_approval,
                    'final_totals' => $session->final_totals,
                    'changes_summary' => $session->changes_summary,
                ],
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleApprove(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->pergeseranService->canUserApprove($user)) {
            abort(403, 'Akun Anda tidak memiliki wewenang untuk mengesahkan pergeseran anggaran.');
        }

        $variant = $this->resolveVariant();
        $pending = $this->pergeseranService->findPendingSession($variant, $scope, $penganggaranId);
        if ($pending && $pending->submitted_by !== null && (int) $pending->submitted_by === (int) $user->id) {
            abort(403, 'Pengaju pergeseran tidak dapat mengesahkan pengajuannya sendiri.');
        }

        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $session = $this->pergeseranService->approve(
            $variant,
            $scope,
            $penganggaranId,
            $validated['catatan'] ?? null,
            $user->id,
        );

        $this->smartNotifications->notifyPergeseranDecision($user, $session, true, $validated['catatan'] ?? null);

        $this->logActivity(
            $request,
            $variant,
            'update',
            "Mengesahkan Pergeseran ke-{$session->urutan} {$session->scopeLabel()} (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = "Pergeseran ke-{$session->urutan} berhasil disahkan oleh Kepala Sekolah.";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'id' => $session->id,
                    'urutan' => $session->urutan,
                    'status' => $session->status,
                    'approved_by_name' => $session->approvedBy?->name,
                    'approved_at' => $session->approved_at?->format('d/m/Y H:i'),
                    'approval_note' => $session->approval_note,
                ],
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleRevise(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->pergeseranService->canUserApprove($user)) {
            abort(403, 'Akun Anda tidak memiliki wewenang untuk meminta revisi pergeseran anggaran.');
        }

        $variant = $this->resolveVariant();
        $pending = $this->pergeseranService->findPendingSession($variant, $scope, $penganggaranId);
        if ($pending && $pending->submitted_by !== null && (int) $pending->submitted_by === (int) $user->id) {
            abort(403, 'Pengaju pergeseran tidak dapat merevisi pengajuannya sendiri melalui jalur pengesahan.');
        }

        $validated = $request->validate([
            'catatan' => ['required', 'string', 'max:1000'],
        ], [
            'catatan.required' => 'Mohon isi catatan revisi agar Bendahara mengetahui hal yang perlu diperbaiki.',
        ]);

        $session = $this->pergeseranService->requestRevision(
            $variant,
            $scope,
            $penganggaranId,
            $validated['catatan'],
        );

        $this->smartNotifications->notifyPergeseranDecision($user, $session, false, $validated['catatan']);

        $this->logActivity(
            $request,
            $variant,
            'update',
            "Meminta revisi Pergeseran ke-{$session->urutan} {$session->scopeLabel()} (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = "Pergeseran ke-{$session->urutan} dikembalikan ke Bendahara untuk direvisi.";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'id' => $session->id,
                    'urutan' => $session->urutan,
                    'status' => $session->status,
                    'approval_note' => $session->approval_note,
                    'revision_count' => $session->revision_count,
                ],
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleWithdraw(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $variant = $this->resolveVariant();
        $session = $this->pergeseranService->withdraw($variant, $scope, $penganggaranId);
        $this->smartNotifications->clearNotificationsForPergeseran($session->id);

        $scopeLabel = $scope === RkasPergeseran::SCOPE_RKAS_PERUBAHAN ? 'RKAS Perubahan' : 'RKAS';
        $this->logActivity(
            $request,
            $variant,
            'update',
            "Menarik kembali pengajuan Pergeseran ke-{$session->urutan} {$scopeLabel} (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = "Pengajuan Pergeseran ke-{$session->urutan} ditarik kembali. Mode Pergeseran aktif kembali untuk diedit.";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $this->pergeseranService->getActivePayload($variant, $scope, $penganggaranId),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleCancel(Request $request, int $penganggaranId, string $scope): JsonResponse|RedirectResponse
    {
        $variant = $this->resolveVariant();

        $session = $this->pergeseranService->cancel(
            $variant,
            $scope,
            $penganggaranId,
            $request->user()?->id,
        );
        $this->smartNotifications->clearNotificationsForPergeseran($session->id);

        $scopeLabel = $scope === RkasPergeseran::SCOPE_RKAS_PERUBAHAN ? 'RKAS Perubahan' : 'RKAS';
        $this->logActivity(
            $request,
            $variant,
            'delete',
            "Membatalkan Pergeseran ke-{$session->urutan} {$scopeLabel} dan mengembalikan data ke kondisi awal (".VariantConfig::title($variant).')',
            Response::HTTP_OK,
        );

        $message = "Pergeseran ke-{$session->urutan} dibatalkan. Data anggaran telah dikembalikan ke kondisi sebelum pergeseran.";

        if ($this->wantsPureJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function handleHistory(int $penganggaranId, string $scope): JsonResponse
    {
        $variant = $this->resolveVariant();
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        $penganggaranClass::findOrFail($penganggaranId);

        return response()->json([
            'success' => true,
            'data' => $this->pergeseranService->getHistory($variant, $scope, $penganggaranId),
        ]);
    }

    private function wantsPureJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    private function resolveVariant(): string
    {
        $bound = app()->bound('variant') ? app('variant') : VariantConfig::REGULER;

        return VariantConfig::isValid((string) $bound) ? (string) $bound : VariantConfig::REGULER;
    }

    private function logActivity(
        Request $request,
        string $variant,
        string $action,
        string $description,
        int $statusCode,
    ): void {
        $this->activityLogger->log([
            'user_id' => $request->user()?->id,
            'actor_name' => $request->user()?->name ?? 'Pengguna',
            'module' => 'penganggaran',
            'variant' => $variant,
            'action' => $action,
            'description' => $description,
            'route_name' => $request->route()?->getName(),
            'http_method' => $request->method(),
            'url_path' => '/'.ltrim($request->path(), '/'),
            'status_code' => $statusCode,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
