<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\RkasPergeseran;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RkasPergeseranService
{
    public const CATEGORY_OPERASIONAL = 'operasional';

    public const CATEGORY_ALAT_MESIN = 'alat_mesin';

    public const CATEGORY_ASET = 'aset';

    public const CATEGORY_JALAN_JARINGAN = 'jalan_jaringan';

    /** @var array<int, string> */
    public const CATEGORIES = [
        self::CATEGORY_OPERASIONAL,
        self::CATEGORY_ALAT_MESIN,
        self::CATEGORY_ASET,
        self::CATEGORY_JALAN_JARINGAN,
    ];

    /** @var array<string, string> */
    public const CATEGORY_LABELS = [
        self::CATEGORY_OPERASIONAL => 'Total Anggaran Dana Operasional',
        self::CATEGORY_ALAT_MESIN => 'Total Anggaran Dana Alat dan Mesin',
        self::CATEGORY_ASET => 'Total Anggaran Dana Aset',
        self::CATEGORY_JALAN_JARINGAN => 'Total Anggaran Jalan, Jaringan & Irigasi',
    ];

    public function __construct(private readonly PermissionService $permissionService) {}

    /**
     * Satu sumber kebenaran apakah akun memiliki wewenang mengesahkan/merevisi pergeseran
     * (selaras dengan PermissionCatalog ability `rkas_approve`; role kepala_sekolah aktif secara bawaan).
     */
    public function canUserApprove(User $user): bool
    {
        return $this->permissionService->hasAbility($user, 'rkas_approve');
    }

    /**
     * Deteksi apakah sekolah memiliki akun Kepala Sekolah / pengesah (`rkas_approve`).
     * Mengecualikan akun pengaju (bila ada) agar tidak menunggu persetujuan diri sendiri.
     */
    public function hasKepalaSekolahApprover(?int $excludeUserId = null): bool
    {
        if (! Schema::hasTable('users')) {
            return false;
        }

        $candidates = User::query()
            ->when($excludeUserId !== null, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->get(['id', 'role', 'custom_permissions']);

        foreach ($candidates as $candidate) {
            if ($this->canUserApprove($candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kunci mutasi RKAS/RKAS Perubahan di sisi server selama ada pengajuan pergeseran
     * yang sedang menunggu pengesahan Kepala Sekolah.
     */
    public function assertNotPendingApproval(string $variant, string $scope, int $penganggaranId): void
    {
        if ($this->findPendingSession($variant, $scope, $penganggaranId)) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Data anggaran dikunci sementara karena ada pengajuan pergeseran yang sedang menunggu pengesahan Kepala Sekolah. Tarik pengajuan atau tunggu keputusan Kepala Sekolah terlebih dahulu.',
            ]);
        }
    }

    /**
     * Klasifikasi kode rekening belanja ke 4 kategori pergeseran ARKAS/SIKAS:
     * - 5.1.*   (Operasi)                        -> operasional
     * - 5.2.02* (Modal Peralatan dan Mesin)      -> alat_mesin
     * - 5.2.04* (Modal Jalan, Jaringan, Irigasi) -> jalan_jaringan
     * - 5.2.05* (Modal Aset Tetap Lainnya / dll) -> aset
     */
    public function classifyRekening(?string $kodeRekening, ?string $kategori = null): string
    {
        $code = trim((string) $kodeRekening);
        $kat = strtolower(trim((string) $kategori));

        if ($code !== '') {
            if (str_starts_with($code, '5.1')) {
                return self::CATEGORY_OPERASIONAL;
            }
            if (str_starts_with($code, '5.2.02')) {
                return self::CATEGORY_ALAT_MESIN;
            }
            if (str_starts_with($code, '5.2.04')) {
                return self::CATEGORY_JALAN_JARINGAN;
            }
            if (str_starts_with($code, '5.2')) {
                return self::CATEGORY_ASET;
            }
        }

        if ($kat !== '') {
            if (str_contains($kat, 'peralatan') || str_contains($kat, 'mesin')) {
                return self::CATEGORY_ALAT_MESIN;
            }
            if (str_contains($kat, 'jalan') || str_contains($kat, 'jaringan') || str_contains($kat, 'irigasi')) {
                return self::CATEGORY_JALAN_JARINGAN;
            }
            if (str_contains($kat, 'aset') || str_contains($kat, 'modal')) {
                return self::CATEGORY_ASET;
            }
        }

        return self::CATEGORY_OPERASIONAL;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function captureItemsSnapshot(string $variant, string $scope, int $penganggaranId): array
    {
        $items = $this->fetchRows($variant, $scope, $penganggaranId);

        return $items->map(function ($row): array {
            $kodeRek = $row->rekeningBelanja?->kode_rekening ?? '';
            $katRek = $row->rekeningBelanja?->kategori ?? '';
            $rekeningNama = $row->rekeningBelanja
                ? trim(($kodeRek ? $kodeRek.' - ' : '').($row->rekeningBelanja->rincian_objek ?? ''))
                : '-';
            $kegiatanLabel = $row->kodeKegiatan
                ? trim(($row->kodeKegiatan->kode ?? '').' - '.($row->kodeKegiatan->sub_program ?? $row->kodeKegiatan->program ?? ''))
                : '-';
            $jumlah = (int) $row->jumlah;
            $hargaSatuan = (float) $row->harga_satuan;

            return [
                'id' => (int) $row->id,
                'kode_id' => $row->kode_id ? (int) $row->kode_id : null,
                'kode_rekening_id' => $row->kode_rekening_id ? (int) $row->kode_rekening_id : null,
                'kode_rekening' => $kodeRek,
                'rekening_nama' => $rekeningNama,
                'kegiatan_label' => $kegiatanLabel,
                'uraian' => (string) $row->uraian,
                'uraian_arkas' => $row->uraian_arkas,
                'id_barang_arkas' => $row->id_barang_arkas,
                'bulan' => (string) $row->bulan,
                'jumlah' => $jumlah,
                'satuan' => (string) $row->satuan,
                'harga_satuan' => $hargaSatuan,
                'total' => round($jumlah * $hargaSatuan, 2),
                'kategori_key' => $this->classifyRekening($kodeRek, $katRek),
                'raw_attributes' => $row->getAttributes(),
            ];
        })->values()->all();
    }

    /**
     * Memulai sesi pergeseran (idempoten: mengembalikan sesi aktif bila sudah ada).
     */
    public function start(string $variant, string $scope, int $penganggaranId, ?int $userId): RkasPergeseran
    {
        $this->assertValidScope($variant, $scope);
        $this->assertPenganggaranExists($variant, $penganggaranId);

        if ($scope === RkasPergeseran::SCOPE_RKAS) {
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($rkasPerubahanClass && $rkasPerubahanClass::where(VariantConfig::penganggaranFk($variant), $penganggaranId)->exists()) {
                throw ValidationException::withMessages([
                    'pergeseran' => 'RKAS Awal sudah terkunci karena RKAS Perubahan telah dibuat. Lakukan pergeseran pada halaman RKAS Perubahan.',
                ]);
            }
        }

        if ($this->findPendingSession($variant, $scope, $penganggaranId)) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Masih ada pengajuan pergeseran yang menunggu pengesahan Kepala Sekolah. Tarik pengajuan atau tunggu keputusan Kepala Sekolah terlebih dahulu.',
            ]);
        }

        app(PenganggaranApprovalService::class)->assertNotPendingApproval($variant, $penganggaranId, $scope);

        $existing = $this->findActiveSession($variant, $scope, $penganggaranId);
        if ($existing) {
            return $existing;
        }

        $nextUrutan = (int) $this->scopeQuery($variant, $scope, $penganggaranId)
            ->whereIn('status', RkasPergeseran::HISTORY_STATUSES)
            ->max('urutan') + 1;

        $snapshot = $this->captureItemsSnapshot($variant, $scope, $penganggaranId);
        $baselineTotals = $this->sumCategoriesFromSnapshot($snapshot);

        return RkasPergeseran::create([
            'variant' => $variant,
            'scope' => $scope,
            'penganggaran_id' => $penganggaranId,
            'urutan' => $nextUrutan,
            'status' => RkasPergeseran::STATUS_AKTIF,
            'requires_approval' => false,
            'baseline_totals' => $baselineTotals,
            'baseline_items' => $snapshot,
            'started_by' => $userId,
            'started_at' => now(),
        ]);
    }

    /**
     * Mengajukan sesi pergeseran aktif.
     * - Menolak (HTTP 422) jika ada satu pun kategori dengan selisih > 0.01.
     * - Jika terdeteksi ada akun Kepala Sekolah: status -> menunggu_pengesahan.
     * - Jika tidak ada akun Kepala Sekolah: status -> disetujui otomatis tanpa perlu pengesahan Kepsek.
     */
    public function submit(
        string $variant,
        string $scope,
        int $penganggaranId,
        ?string $catatan,
        ?int $userId,
    ): RkasPergeseran {
        $this->assertValidScope($variant, $scope);

        $session = $this->findActiveSession($variant, $scope, $penganggaranId);
        if (! $session) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Tidak ada sesi pergeseran yang sedang aktif.',
            ]);
        }

        $currentSnapshot = $this->captureItemsSnapshot($variant, $scope, $penganggaranId);
        $currentTotals = $this->sumCategoriesFromSnapshot($currentSnapshot);
        $baselineTotals = $this->normalizeTotals($session->baseline_totals ?? []);

        $mismatches = [];
        foreach (self::CATEGORIES as $key) {
            $diff = round($currentTotals[$key] - $baselineTotals[$key], 2);
            if (abs($diff) > 0.01) {
                $sign = $diff > 0 ? '+' : '-';
                $formatted = $sign.'Rp '.number_format(abs($diff), 0, ',', '.');
                $mismatches[$key] = self::CATEGORY_LABELS[$key]." tidak seimbang ({$formatted}). Pergeseran harus tetap di dalam kategori rekening yang sama.";
            }
        }

        if ($mismatches !== []) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Pergeseran belum dapat diajukan karena masih ada kategori anggaran yang tidak seimbang (berwarna merah).',
                'categories' => $mismatches,
            ]);
        }

        $changesSummary = $this->computeDiff(
            is_array($session->baseline_items) ? $session->baseline_items : [],
            $currentSnapshot,
        );

        $requiresApproval = $this->hasKepalaSekolahApprover($userId);
        $now = now();

        $session->update([
            'status' => $requiresApproval
                ? RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN
                : RkasPergeseran::STATUS_DISETUJUI,
            'requires_approval' => $requiresApproval,
            'final_totals' => $currentTotals,
            'changes_summary' => $changesSummary,
            'catatan' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
            'approval_note' => null,
            'submitted_by' => $userId,
            'submitted_at' => $now,
            'approved_by' => null,
            'approved_at' => $requiresApproval ? null : $now,
        ]);

        return $session->fresh(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * Mengesahkan pengajuan pergeseran oleh Kepala Sekolah.
     */
    public function approve(
        string $variant,
        string $scope,
        int $penganggaranId,
        ?string $catatan,
        int $approverId,
    ): RkasPergeseran {
        $this->assertValidScope($variant, $scope);

        $session = $this->findPendingSession($variant, $scope, $penganggaranId);
        if (! $session) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Tidak ada pengajuan pergeseran yang sedang menunggu pengesahan.',
            ]);
        }

        $session->update([
            'status' => RkasPergeseran::STATUS_DISETUJUI,
            'approved_by' => $approverId,
            'approved_at' => now(),
            'approval_note' => $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null,
        ]);

        return $session->fresh(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * Mengembalikan pengajuan pergeseran ke Bendahara (status -> aktif) untuk direvisi
     * tanpa menghapus perubahan yang sudah dibuat Bendahara.
     */
    public function requestRevision(
        string $variant,
        string $scope,
        int $penganggaranId,
        string $catatan,
    ): RkasPergeseran {
        $this->assertValidScope($variant, $scope);

        $session = $this->findPendingSession($variant, $scope, $penganggaranId);
        if (! $session) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Tidak ada pengajuan pergeseran yang sedang menunggu pengesahan.',
            ]);
        }

        $session->update([
            'status' => RkasPergeseran::STATUS_AKTIF,
            'approval_note' => trim($catatan),
            'revision_count' => (int) $session->revision_count + 1,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        return $session->fresh(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * Menarik kembali pengajuan pergeseran yang belum disahkan oleh Kepala Sekolah
     * sehingga sesi kembali menjadi aktif untuk dilanjutkan Bendahara.
     */
    public function withdraw(string $variant, string $scope, int $penganggaranId): RkasPergeseran
    {
        $this->assertValidScope($variant, $scope);

        $session = $this->findPendingSession($variant, $scope, $penganggaranId);
        if (! $session) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Tidak ada pengajuan pergeseran yang dapat ditarik.',
            ]);
        }

        $session->update([
            'status' => RkasPergeseran::STATUS_AKTIF,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        return $session->fresh(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * Membatalkan sesi pergeseran aktif dan mengembalikan baris RKAS/RKAS Perubahan
     * ke snapshot awal secara aman sambil mempertahankan ID asli baris.
     */
    public function cancel(string $variant, string $scope, int $penganggaranId, ?int $userId): RkasPergeseran
    {
        $this->assertValidScope($variant, $scope);

        $session = $this->findActiveSession($variant, $scope, $penganggaranId);
        if (! $session) {
            throw ValidationException::withMessages([
                'pergeseran' => 'Tidak ada sesi pergeseran yang sedang aktif.',
            ]);
        }

        $modelClass = $this->resolveRkasModelClass($variant, $scope);
        $table = (new $modelClass)->getTable();
        $fk = VariantConfig::penganggaranFk($variant);
        $validColumns = array_flip(Schema::getColumnListing($table));
        $baselineItems = is_array($session->baseline_items) ? $session->baseline_items : [];

        DB::transaction(function () use ($table, $fk, $penganggaranId, $validColumns, $baselineItems, $session, $userId): void {
            $currentIds = DB::table($table)
                ->where($fk, $penganggaranId)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $currentIdMap = array_flip($currentIds);

            $baselineById = [];
            foreach ($baselineItems as $item) {
                if (isset($item['id'])) {
                    $baselineById[(int) $item['id']] = $item;
                }
            }

            // 1. Hapus baris yang baru ditambahkan selama sesi pergeseran
            $idsToDelete = array_values(array_diff($currentIds, array_keys($baselineById)));
            if ($idsToDelete !== []) {
                DB::table($table)
                    ->where($fk, $penganggaranId)
                    ->whereIn('id', $idsToDelete)
                    ->delete();
            }

            // 2. Pulihkan baris baseline (update in-place jika ID masih ada, insert ulang jika terhapus)
            $reInsertedAny = false;
            foreach ($baselineById as $id => $item) {
                $raw = is_array($item['raw_attributes'] ?? null) ? $item['raw_attributes'] : [];
                $attrs = array_intersect_key($raw, $validColumns);
                $attrs[$fk] = $penganggaranId;

                if (isset($currentIdMap[$id])) {
                    $updateAttrs = Arr::except($attrs, ['id']);
                    if ($updateAttrs !== []) {
                        DB::table($table)
                            ->where('id', $id)
                            ->where($fk, $penganggaranId)
                            ->update($updateAttrs);
                    }
                } else {
                    $attrs['id'] = $id;
                    DB::table($table)->insert($attrs);
                    $reInsertedAny = true;
                }
            }

            // 3. Sinkronkan sequence PostgreSQL bila ada baris yang di-insert dengan ID eksplisit
            if ($reInsertedAny && DB::getDriverName() === 'pgsql') {
                DB::statement(
                    "SELECT setval(pg_get_serial_sequence(?, 'id'), COALESCE((SELECT MAX(id) FROM \"{$table}\"), 1), true)",
                    [$table],
                );
            }

            $session->update([
                'status' => RkasPergeseran::STATUS_DIBATALKAN,
                'submitted_by' => $userId,
                'submitted_at' => now(),
            ]);
        });

        return $session->fresh(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name']);
    }

    /**
     * Mencatat sesi pergeseran secara adaptif setelah Tarik & Rekonsiliasi Pergeseran dari ARKAS:
     * - Bila versi ARKAS sudah disetujui (is_approve = 1) DAN semua kategori seimbang: langsung simpan
     *   ke Riwayat Pergeseran (disetujui).
     * - Bila masih ada ketimpangan kategori ATAU versi ARKAS berstatus Draf: buka sesi `aktif` baru beserta
     *   snapshot baseline sebelum tarikan agar user bisa meninjau card atau klik Batalkan Pergeseran.
     *
     * @param  array<int, array<string, mixed>>  $baselineSnapshot
     */
    public function recordFromArkasReconcile(
        string $variant,
        string $scope,
        int $penganggaranId,
        array $baselineSnapshot,
        int $isRevisi,
        int $isApprove,
        ?int $userId,
    ): RkasPergeseran {
        $this->assertValidScope($variant, $scope);

        $currentSnapshot = $this->captureItemsSnapshot($variant, $scope, $penganggaranId);
        $baselineTotals = $this->sumCategoriesFromSnapshot($baselineSnapshot);
        $currentTotals = $this->sumCategoriesFromSnapshot($currentSnapshot);
        $changesSummary = $this->computeDiff($baselineSnapshot, $currentSnapshot);

        $allBalanced = true;
        foreach (self::CATEGORIES as $key) {
            if (abs($currentTotals[$key] - $baselineTotals[$key]) > 0.01) {
                $allBalanced = false;
                break;
            }
        }

        $nextUrutan = (int) $this->scopeQuery($variant, $scope, $penganggaranId)
            ->whereIn('status', RkasPergeseran::HISTORY_STATUSES)
            ->max('urutan') + 1;

        $catatan = $scope === RkasPergeseran::SCOPE_RKAS_PERUBAHAN
            ? 'Tarik Pergeseran '.max(1, $isRevisi - 100)." Perubahan dari ARKAS (Revisi {$isRevisi})"
            : "Tarik Pergeseran {$isRevisi} dari ARKAS (Revisi {$isRevisi})";

        $now = now();

        if ($isApprove === 1 && $allBalanced) {
            return RkasPergeseran::create([
                'variant' => $variant,
                'scope' => $scope,
                'penganggaran_id' => $penganggaranId,
                'urutan' => $nextUrutan,
                'status' => RkasPergeseran::STATUS_DISETUJUI,
                'requires_approval' => false,
                'baseline_totals' => $baselineTotals,
                'final_totals' => $currentTotals,
                'baseline_items' => $baselineSnapshot,
                'changes_summary' => $changesSummary,
                'catatan' => $catatan,
                'started_by' => $userId,
                'submitted_by' => $userId,
                'started_at' => $now,
                'submitted_at' => $now,
                'approved_by' => null,
                'approved_at' => $now,
            ]);
        }

        return RkasPergeseran::create([
            'variant' => $variant,
            'scope' => $scope,
            'penganggaran_id' => $penganggaranId,
            'urutan' => $nextUrutan,
            'status' => RkasPergeseran::STATUS_AKTIF,
            'requires_approval' => false,
            'baseline_totals' => $baselineTotals,
            'baseline_items' => $baselineSnapshot,
            'catatan' => $catatan,
            'started_by' => $userId,
            'started_at' => $now,
        ]);
    }

    public function findActiveSession(string $variant, string $scope, int $penganggaranId): ?RkasPergeseran
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return null;
        }

        return $this->scopeQuery($variant, $scope, $penganggaranId)
            ->with('startedBy:id,name')
            ->where('status', RkasPergeseran::STATUS_AKTIF)
            ->latest('id')
            ->first();
    }

    public function findPendingSession(string $variant, string $scope, int $penganggaranId): ?RkasPergeseran
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return null;
        }

        return $this->scopeQuery($variant, $scope, $penganggaranId)
            ->with(['startedBy:id,name', 'submittedBy:id,name'])
            ->where('status', RkasPergeseran::STATUS_MENUNGGU_PENGESAHAN)
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getActivePayload(string $variant, string $scope, int $penganggaranId): ?array
    {
        $session = $this->findActiveSession($variant, $scope, $penganggaranId);
        if (! $session) {
            return null;
        }

        return [
            'id' => $session->id,
            'urutan' => $session->urutan,
            'started_at' => $session->started_at?->format('d/m/Y H:i'),
            'started_by_name' => $session->startedBy?->name ?? 'Bendahara',
            'baseline_totals' => $this->normalizeTotals($session->baseline_totals ?? []),
            'approval_note' => $session->approval_note,
            'revision_count' => (int) ($session->revision_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingPayload(string $variant, string $scope, int $penganggaranId): ?array
    {
        $session = $this->findPendingSession($variant, $scope, $penganggaranId);
        if (! $session) {
            return null;
        }

        return $this->formatRecord($session);
    }

    public function getHistoryCount(string $variant, string $scope, int $penganggaranId): int
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return 0;
        }

        return $this->scopeQuery($variant, $scope, $penganggaranId)
            ->whereIn('status', RkasPergeseran::HISTORY_STATUSES)
            ->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHistory(string $variant, string $scope, int $penganggaranId): array
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return [];
        }

        return $this->scopeQuery($variant, $scope, $penganggaranId)
            ->with(['startedBy:id,name', 'submittedBy:id,name', 'approvedBy:id,name'])
            ->whereIn('status', RkasPergeseran::HISTORY_STATUSES)
            ->orderByDesc('urutan')
            ->orderByDesc('id')
            ->get()
            ->map(fn (RkasPergeseran $session): array => $this->formatRecord($session))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRecord(RkasPergeseran $session): array
    {
        $summary = is_array($session->changes_summary) ? $session->changes_summary : [];

        return [
            'id' => $session->id,
            'urutan' => $session->urutan,
            'status' => $session->status,
            'requires_approval' => (bool) ($session->requires_approval ?? false),
            'catatan' => $session->catatan,
            'approval_note' => $session->approval_note,
            'revision_count' => (int) ($session->revision_count ?? 0),
            'started_at' => $session->started_at?->format('d/m/Y H:i'),
            'submitted_at' => $session->submitted_at?->format('d/m/Y H:i'),
            'approved_at' => $session->approved_at?->format('d/m/Y H:i'),
            'started_by_name' => $session->startedBy?->name ?? 'Bendahara',
            'submitted_by_name' => $session->submittedBy?->name ?? $session->startedBy?->name ?? 'Bendahara',
            'approved_by_name' => $session->approvedBy?->name,
            'baseline_totals' => $this->normalizeTotals($session->baseline_totals ?? []),
            'final_totals' => $this->normalizeTotals($session->final_totals ?? []),
            'changes_summary' => [
                'added' => is_array($summary['added'] ?? null) ? $summary['added'] : [],
                'updated' => is_array($summary['updated'] ?? null) ? $summary['updated'] : [],
                'deleted' => is_array($summary['deleted'] ?? null) ? $summary['deleted'] : [],
                'stats' => [
                    'added' => (int) ($summary['stats']['added'] ?? count($summary['added'] ?? [])),
                    'updated' => (int) ($summary['stats']['updated'] ?? count($summary['updated'] ?? [])),
                    'deleted' => (int) ($summary['stats']['deleted'] ?? count($summary['deleted'] ?? [])),
                ],
            ],
        ];
    }

    /**
     * Menghitung diff item antara baseline snapshot dan snapshot saat ini.
     *
     * @param  array<int, array<string, mixed>>  $baselineItems
     * @param  array<int, array<string, mixed>>  $currentItems
     * @return array<string, mixed>
     */
    private function computeDiff(array $baselineItems, array $currentItems): array
    {
        $baseById = [];
        foreach ($baselineItems as $item) {
            if (isset($item['id'])) {
                $baseById[(int) $item['id']] = $item;
            }
        }

        $currById = [];
        foreach ($currentItems as $item) {
            if (isset($item['id'])) {
                $currById[(int) $item['id']] = $item;
            }
        }

        $added = [];
        $updated = [];
        $deleted = [];

        foreach ($currById as $id => $curr) {
            if (! isset($baseById[$id])) {
                $added[] = $this->stripRawAttributes($curr);

                continue;
            }

            $base = $baseById[$id];
            $changed = (int) ($base['kode_id'] ?? 0) !== (int) ($curr['kode_id'] ?? 0)
                || (int) ($base['kode_rekening_id'] ?? 0) !== (int) ($curr['kode_rekening_id'] ?? 0)
                || (string) ($base['uraian'] ?? '') !== (string) ($curr['uraian'] ?? '')
                || (string) ($base['bulan'] ?? '') !== (string) ($curr['bulan'] ?? '')
                || (int) ($base['jumlah'] ?? 0) !== (int) ($curr['jumlah'] ?? 0)
                || (string) ($base['satuan'] ?? '') !== (string) ($curr['satuan'] ?? '')
                || abs((float) ($base['harga_satuan'] ?? 0) - (float) ($curr['harga_satuan'] ?? 0)) >= 0.01;

            if ($changed) {
                $updated[] = [
                    'id' => $id,
                    'kategori_key' => $curr['kategori_key'] ?? self::CATEGORY_OPERASIONAL,
                    'before' => $this->stripRawAttributes($base),
                    'after' => $this->stripRawAttributes($curr),
                    'delta_total' => round(((float) ($curr['total'] ?? 0)) - ((float) ($base['total'] ?? 0)), 2),
                ];
            }
        }

        foreach ($baseById as $id => $base) {
            if (! isset($currById[$id])) {
                $deleted[] = $this->stripRawAttributes($base);
            }
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'deleted' => $deleted,
            'stats' => [
                'added' => count($added),
                'updated' => count($updated),
                'deleted' => count($deleted),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function stripRawAttributes(array $item): array
    {
        return Arr::except($item, ['raw_attributes']);
    }

    private function scopeQuery(string $variant, string $scope, int $penganggaranId)
    {
        return RkasPergeseran::query()
            ->where('variant', $variant)
            ->where('scope', $scope)
            ->where('penganggaran_id', $penganggaranId);
    }

    /**
     * @return Collection<int, mixed>
     */
    private function fetchRows(string $variant, string $scope, int $penganggaranId): Collection
    {
        $modelClass = $this->resolveRkasModelClass($variant, $scope);
        $fk = VariantConfig::penganggaranFk($variant);

        return $modelClass::with(['kodeKegiatan', 'rekeningBelanja'])
            ->where($fk, $penganggaranId)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int, array<string, mixed>>  $snapshot
     * @return array{operasional: float, alat_mesin: float, aset: float, jalan_jaringan: float}
     */
    private function sumCategoriesFromSnapshot(array $snapshot): array
    {
        $totals = $this->emptyTotals();
        foreach ($snapshot as $item) {
            $key = (string) ($item['kategori_key'] ?? self::CATEGORY_OPERASIONAL);
            if (! array_key_exists($key, $totals)) {
                $key = self::CATEGORY_OPERASIONAL;
            }
            $totals[$key] += (float) ($item['total'] ?? 0);
        }

        return $this->normalizeTotals($totals);
    }

    /**
     * @return array{operasional: float, alat_mesin: float, aset: float, jalan_jaringan: float}
     */
    private function emptyTotals(): array
    {
        return [
            self::CATEGORY_OPERASIONAL => 0.0,
            self::CATEGORY_ALAT_MESIN => 0.0,
            self::CATEGORY_ASET => 0.0,
            self::CATEGORY_JALAN_JARINGAN => 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{operasional: float, alat_mesin: float, aset: float, jalan_jaringan: float}
     */
    private function normalizeTotals(array $raw): array
    {
        return [
            self::CATEGORY_OPERASIONAL => round((float) ($raw[self::CATEGORY_OPERASIONAL] ?? 0), 2),
            self::CATEGORY_ALAT_MESIN => round((float) ($raw[self::CATEGORY_ALAT_MESIN] ?? 0), 2),
            self::CATEGORY_ASET => round((float) ($raw[self::CATEGORY_ASET] ?? 0), 2),
            self::CATEGORY_JALAN_JARINGAN => round((float) ($raw[self::CATEGORY_JALAN_JARINGAN] ?? 0), 2),
        ];
    }

    private function assertValidScope(string $variant, string $scope): void
    {
        VariantConfig::validateVariant($variant);

        if (! in_array($scope, [RkasPergeseran::SCOPE_RKAS, RkasPergeseran::SCOPE_RKAS_PERUBAHAN], true)) {
            throw new InvalidArgumentException("Unknown scope: {$scope}");
        }

        $modelClass = VariantConfig::getModelClass($scope, $variant);
        if (! $modelClass) {
            throw new InvalidArgumentException("Scope '{$scope}' tidak tersedia untuk varian '{$variant}'.");
        }
    }

    private function resolveRkasModelClass(string $variant, string $scope): string
    {
        $this->assertValidScope($variant, $scope);

        return (string) VariantConfig::getModelClass($scope, $variant);
    }

    private function assertPenganggaranExists(string $variant, int $penganggaranId): void
    {
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);
        $penganggaranClass::findOrFail($penganggaranId);
    }
}
