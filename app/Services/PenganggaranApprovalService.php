<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\RkasPergeseran;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PenganggaranApprovalService
{
    public const SCOPE_RKAS = 'rkas';

    public const SCOPE_RKAS_PERUBAHAN = 'rkas_perubahan';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_MENUNGGU_PENGESAHAN = 'menunggu_pengesahan';

    public const STATUS_DISETUJUI = 'disetujui';

    public function __construct(
        private readonly PermissionService $permissionService,
        private readonly RkasPergeseranService $pergeseranService,
        private readonly SmartNotificationService $smartNotifications,
    ) {}

    public function canUserApprove(User $user): bool
    {
        return $this->permissionService->hasAbility($user, 'rkas_approve');
    }

    public function hasKepalaSekolahApprover(?int $excludeUserId = null): bool
    {
        return $this->pergeseranService->hasKepalaSekolahApprover($excludeUserId);
    }

    public function scopeLabel(string $scope): string
    {
        return $scope === self::SCOPE_RKAS_PERUBAHAN ? 'RKAS Perubahan' : 'RKAS Awal';
    }

    /**
     * @return array{
     *   status: string,
     *   submitted_by: string,
     *   submitted_at: string,
     *   submitted_note: string,
     *   approved_by: string,
     *   approved_at: string,
     *   approved_note: string,
     *   auto_approved: string,
     *   submitted_rel: string,
     *   approved_rel: string
     * }
     */
    public function columnsForScope(string $scope): array
    {
        $this->assertValidScope($scope);

        if ($scope === self::SCOPE_RKAS_PERUBAHAN) {
            return [
                'status' => 'status_persetujuan_perubahan',
                'submitted_by' => 'diajukan_perubahan_oleh',
                'submitted_at' => 'tanggal_pengajuan_perubahan',
                'submitted_note' => 'catatan_pengajuan_perubahan',
                'approved_by' => 'persetujuan_perubahan_oleh',
                'approved_at' => 'tanggal_persetujuan_perubahan',
                'approved_note' => 'catatan_persetujuan_perubahan',
                'auto_approved' => 'disahkan_otomatis_perubahan',
                'submitted_rel' => 'diajukanPerubahanUser',
                'approved_rel' => 'persetujuanPerubahanUser',
            ];
        }

        return [
            'status' => 'status_persetujuan',
            'submitted_by' => 'diajukan_oleh',
            'submitted_at' => 'tanggal_pengajuan',
            'submitted_note' => 'catatan_pengajuan',
            'approved_by' => 'persetujuan_oleh',
            'approved_at' => 'tanggal_persetujuan',
            'approved_note' => 'catatan_persetujuan',
            'auto_approved' => 'disahkan_otomatis',
            'submitted_rel' => 'diajukanUser',
            'approved_rel' => 'persetujuanUser',
        ];
    }

    public function isPendingApproval(string $variant, int $penganggaranId, string $scope): bool
    {
        $this->assertValidScope($scope);
        $modelClass = VariantConfig::getModelClass('penganggaran', $variant);
        if (! $modelClass) {
            return false;
        }

        $table = (new $modelClass)->getTable();
        $cols = $this->columnsForScope($scope);
        if (! Schema::hasColumn($table, $cols['status'])) {
            return false;
        }

        return $modelClass::query()
            ->whereKey($penganggaranId)
            ->value($cols['status']) === self::STATUS_MENUNGGU_PENGESAHAN;
    }

    /**
     * Kunci mutasi RKAS/RKAS Perubahan di sisi server selama pengajuan dokumen sedang menunggu pengesahan Kepsek.
     */
    public function assertNotPendingApproval(string $variant, int $penganggaranId, string $scope): void
    {
        if ($this->isPendingApproval($variant, $penganggaranId, $scope)) {
            $label = $this->scopeLabel($scope);
            throw ValidationException::withMessages([
                'pengajuan' => "Data {$label} dikunci sementara karena sedang menunggu pengesahan Kepala Sekolah. Tarik pengajuan atau tunggu keputusan Kepala Sekolah terlebih dahulu.",
            ]);
        }
    }

    /**
     * Bendahara mengajukan RKAS Awal / RKAS Perubahan.
     * - Jika ada akun Kepala Sekolah (`rkas_approve`): status -> `menunggu_pengesahan`.
     * - Jika tidak ada akun Kepala Sekolah: status langsung -> `disetujui` (`disahkan_otomatis = true`).
     *
     * @return array{penganggaran: Model, auto_approved: bool, status: string}
     */
    public function submit(
        string $variant,
        int $penganggaranId,
        string $scope,
        ?string $catatan,
        User $actor,
    ): array {
        $this->assertValidScope($scope);
        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);
        $label = $this->scopeLabel($scope);

        $currentStatus = (string) ($penganggaran->getAttribute($cols['status']) ?? self::STATUS_DRAFT);
        if ($currentStatus === self::STATUS_MENUNGGU_PENGESAHAN) {
            throw ValidationException::withMessages([
                'pengajuan' => "{$label} sudah diajukan dan sedang menunggu pengesahan Kepala Sekolah.",
            ]);
        }
        if ($currentStatus === self::STATUS_DISETUJUI) {
            throw ValidationException::withMessages([
                'pengajuan' => "{$label} sudah disahkan.",
            ]);
        }

        if ($scope === self::SCOPE_RKAS) {
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($rkasPerubahanClass && $rkasPerubahanClass::where(VariantConfig::penganggaranFk($variant), $penganggaranId)->exists()) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'RKAS Awal sudah terkunci karena RKAS Perubahan telah dibuat. Lakukan pengajuan pada halaman RKAS Perubahan.',
                ]);
            }
        }

        $rkasModelClass = VariantConfig::getModelClass($scope, $variant);
        if (! $rkasModelClass) {
            throw ValidationException::withMessages([
                'pengajuan' => "{$label} tidak tersedia untuk varian ini.",
            ]);
        }

        $itemsCount = $rkasModelClass::where(VariantConfig::penganggaranFk($variant), $penganggaranId)->count();
        if ($itemsCount === 0) {
            throw ValidationException::withMessages([
                'pengajuan' => "{$label} belum memiliki rincian belanja. Tambahkan minimal 1 rincian belanja sebelum mengajukan.",
            ]);
        }

        $pergeseranScope = $scope === self::SCOPE_RKAS_PERUBAHAN
            ? RkasPergeseran::SCOPE_RKAS_PERUBAHAN
            : RkasPergeseran::SCOPE_RKAS;
        if (
            $this->pergeseranService->findActiveSession($variant, $pergeseranScope, $penganggaranId)
            || $this->pergeseranService->findPendingSession($variant, $pergeseranScope, $penganggaranId)
        ) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Selesaikan atau batalkan sesi Pergeseran Anggaran terlebih dahulu sebelum mengajukan dokumen RKAS.',
            ]);
        }

        $requiresApproval = $this->hasKepalaSekolahApprover($actor->id);
        $now = now();
        $cleanCatatan = $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null;

        $penganggaran->update([
            $cols['status'] => $requiresApproval ? self::STATUS_MENUNGGU_PENGESAHAN : self::STATUS_DISETUJUI,
            $cols['submitted_by'] => $actor->id,
            $cols['submitted_at'] => $now,
            $cols['submitted_note'] => $cleanCatatan,
            $cols['auto_approved'] => ! $requiresApproval,
            $cols['approved_by'] => null,
            $cols['approved_at'] => $requiresApproval ? null : $now,
            $cols['approved_note'] => null,
        ]);

        $this->smartNotifications->clearNotificationsForPenganggaranSubmission($variant, $penganggaranId, $scope);
        if ($requiresApproval) {
            $this->smartNotifications->notifyPenganggaranSubmitted($actor, $penganggaran, $variant, $scope, $cleanCatatan);
        }

        return [
            'penganggaran' => $penganggaran->fresh([$cols['submitted_rel'].':id,name,role', $cols['approved_rel'].':id,name,role']),
            'auto_approved' => ! $requiresApproval,
            'status' => $requiresApproval ? self::STATUS_MENUNGGU_PENGESAHAN : self::STATUS_DISETUJUI,
        ];
    }

    /**
     * Bendahara menarik kembali pengajuan yang masih berstatus `menunggu_pengesahan`.
     */
    public function withdraw(string $variant, int $penganggaranId, string $scope): Model
    {
        $this->assertValidScope($scope);
        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);

        if ((string) ($penganggaran->getAttribute($cols['status']) ?? '') !== self::STATUS_MENUNGGU_PENGESAHAN) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Tidak ada pengajuan yang sedang menunggu pengesahan untuk ditarik.',
            ]);
        }

        $penganggaran->update([
            $cols['status'] => self::STATUS_DRAFT,
            $cols['auto_approved'] => false,
        ]);

        $this->smartNotifications->clearNotificationsForPenganggaranSubmission($variant, $penganggaranId, $scope);

        return $penganggaran->fresh();
    }

    /**
     * Bendahara membuka kembali dokumen yang disahkan otomatis (tanpa akun Kepsek) ke status `draft`.
     */
    public function reopenAutoApproved(string $variant, int $penganggaranId, string $scope): Model
    {
        $this->assertValidScope($scope);
        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);

        $status = (string) ($penganggaran->getAttribute($cols['status']) ?? self::STATUS_DRAFT);
        $isAuto = (bool) $penganggaran->getAttribute($cols['auto_approved']);

        if ($status !== self::STATUS_DISETUJUI || ! $isAuto) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Hanya dokumen yang disahkan secara otomatis (tanpa akun Kepala Sekolah) yang dapat dibuka kembali oleh Bendahara.',
            ]);
        }

        if ($scope === self::SCOPE_RKAS) {
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($rkasPerubahanClass && $rkasPerubahanClass::where(VariantConfig::penganggaranFk($variant), $penganggaranId)->exists()) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'RKAS Awal tidak dapat dibuka kembali karena RKAS Perubahan sudah dibuat.',
                ]);
            }
        }

        $pergeseranScope = $scope === self::SCOPE_RKAS_PERUBAHAN
            ? RkasPergeseran::SCOPE_RKAS_PERUBAHAN
            : RkasPergeseran::SCOPE_RKAS;
        if (
            $this->pergeseranService->findActiveSession($variant, $pergeseranScope, $penganggaranId)
            || $this->pergeseranService->findPendingSession($variant, $pergeseranScope, $penganggaranId)
        ) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Selesaikan atau batalkan sesi Pergeseran Anggaran terlebih dahulu sebelum membuka kembali draft.',
            ]);
        }

        $penganggaran->update([
            $cols['status'] => self::STATUS_DRAFT,
            $cols['auto_approved'] => false,
            $cols['approved_by'] => null,
            $cols['approved_at'] => null,
            $cols['approved_note'] => null,
        ]);

        return $penganggaran->fresh();
    }

    /**
     * Kepala Sekolah mengesahkan RKAS Awal / RKAS Perubahan.
     */
    public function approve(
        string $variant,
        int $penganggaranId,
        string $scope,
        ?string $catatan,
        User $approver,
    ): Model {
        $this->assertValidScope($scope);
        if (! VariantConfig::getModelClass($scope, $variant)) {
            throw ValidationException::withMessages([
                'pengajuan' => $this->scopeLabel($scope).' tidak tersedia untuk varian ini.',
            ]);
        }

        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);

        $submittedBy = $penganggaran->getAttribute($cols['submitted_by']);
        if ($submittedBy !== null && (int) $submittedBy === (int) $approver->id) {
            abort(403, 'Pengaju RKAS tidak dapat mengesahkan pengajuannya sendiri.');
        }

        $wasApproved = (string) $penganggaran->getAttribute($cols['status']) === self::STATUS_DISETUJUI;
        $previousNote = (string) ($penganggaran->getAttribute($cols['approved_note']) ?? '');
        $cleanNote = $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null;

        $penganggaran->update([
            $cols['status'] => self::STATUS_DISETUJUI,
            $cols['auto_approved'] => false,
            $cols['approved_by'] => $approver->id,
            $cols['approved_at'] => now(),
            $cols['approved_note'] => $cleanNote,
        ]);

        $this->smartNotifications->clearNotificationsForPenganggaranSubmission($variant, $penganggaranId, $scope);

        if (! $wasApproved || $previousNote !== (string) ($cleanNote ?? '')) {
            $this->smartNotifications->notifyPenganggaranApprovalChanged(
                $approver,
                $penganggaran,
                $variant,
                true,
                $cleanNote,
                $scope,
            );
        }

        return $penganggaran->fresh([$cols['submitted_rel'].':id,name,role', $cols['approved_rel'].':id,name,role']);
    }

    /**
     * Kepala Sekolah mengembalikan pengajuan RKAS Awal / RKAS Perubahan ke status `draft` beserta catatan revisi.
     */
    public function requestRevision(
        string $variant,
        int $penganggaranId,
        string $scope,
        string $catatan,
        User $approver,
    ): Model {
        $this->assertValidScope($scope);
        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);

        if ((string) ($penganggaran->getAttribute($cols['status']) ?? '') !== self::STATUS_MENUNGGU_PENGESAHAN) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Tidak ada pengajuan yang sedang menunggu pengesahan untuk diminta revisi.',
            ]);
        }

        $submittedBy = $penganggaran->getAttribute($cols['submitted_by']);
        if ($submittedBy !== null && (int) $submittedBy === (int) $approver->id) {
            abort(403, 'Pengaju RKAS tidak dapat merevisi pengajuannya sendiri melalui jalur pengesahan.');
        }

        $cleanNote = trim($catatan);

        $penganggaran->update([
            $cols['status'] => self::STATUS_DRAFT,
            $cols['auto_approved'] => false,
            $cols['approved_by'] => null,
            $cols['approved_at'] => null,
            $cols['approved_note'] => $cleanNote,
        ]);

        $this->smartNotifications->clearNotificationsForPenganggaranSubmission($variant, $penganggaranId, $scope);
        $this->smartNotifications->notifyPenganggaranSubmissionRevised($approver, $penganggaran, $variant, $scope, $cleanNote);

        return $penganggaran->fresh([$cols['submitted_rel'].':id,name,role', $cols['approved_rel'].':id,name,role']);
    }

    /**
     * Kepala Sekolah membatalkan pengesahan RKAS Awal / RKAS Perubahan.
     */
    public function unapprove(
        string $variant,
        int $penganggaranId,
        string $scope,
        User $approver,
    ): Model {
        $this->assertValidScope($scope);
        $penganggaran = $this->findPenganggaran($variant, $penganggaranId);
        $cols = $this->columnsForScope($scope);

        $currentStatus = (string) ($penganggaran->getAttribute($cols['status']) ?? self::STATUS_DRAFT);
        if ($currentStatus !== self::STATUS_DISETUJUI) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Hanya dokumen yang sudah disahkan yang dapat dibatalkan pengesahannya.',
            ]);
        }

        $penganggaran->update([
            $cols['status'] => self::STATUS_DRAFT,
            $cols['auto_approved'] => false,
            $cols['approved_by'] => null,
            $cols['approved_at'] => null,
            $cols['approved_note'] => null,
        ]);

        $this->smartNotifications->notifyPenganggaranApprovalChanged(
            $approver,
            $penganggaran,
            $variant,
            false,
            null,
            $scope,
        );

        return $penganggaran->fresh();
    }

    /**
     * Merakit payload persetujuan untuk Inertia (dipakai RkasController & RkasPerubahanController).
     *
     * @return array<string, mixed>
     */
    public function buildBannerPayload(Model $penganggaran, string $scope): array
    {
        $cols = $this->columnsForScope($scope);
        $approvedUser = $penganggaran->{$cols['approved_rel']};
        $submittedUser = $penganggaran->{$cols['submitted_rel']};
        $approvedAt = $penganggaran->getAttribute($cols['approved_at']);
        $submittedAt = $penganggaran->getAttribute($cols['submitted_at']);

        return [
            'status_persetujuan' => (string) ($penganggaran->getAttribute($cols['status']) ?? self::STATUS_DRAFT),
            'disahkan_otomatis' => (bool) ($penganggaran->getAttribute($cols['auto_approved']) ?? false),
            'diajukan_user' => $submittedUser ? [
                'id' => $submittedUser->id,
                'name' => $submittedUser->name,
            ] : null,
            'tanggal_pengajuan' => $submittedAt ? $submittedAt->format('d/m/Y H:i') : null,
            'catatan_pengajuan' => $penganggaran->getAttribute($cols['submitted_note']),
            'persetujuan_user' => $approvedUser ? [
                'id' => $approvedUser->id,
                'name' => $approvedUser->name,
            ] : null,
            'tanggal_persetujuan' => $approvedAt ? $approvedAt->format('d/m/Y H:i') : null,
            'catatan_persetujuan' => $penganggaran->getAttribute($cols['approved_note']),
        ];
    }

    private function assertValidScope(string $scope): void
    {
        if (! in_array($scope, [self::SCOPE_RKAS, self::SCOPE_RKAS_PERUBAHAN], true)) {
            throw new InvalidArgumentException("Unknown approval scope: {$scope}");
        }
    }

    private function findPenganggaran(string $variant, int $penganggaranId): Model
    {
        VariantConfig::validateVariant($variant);
        $modelClass = VariantConfig::getModelClass('penganggaran', $variant);

        return $modelClass::findOrFail($penganggaranId);
    }
}
