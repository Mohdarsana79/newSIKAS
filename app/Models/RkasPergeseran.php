<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RkasPergeseran extends Model
{
    use HasFactory;

    public const SCOPE_RKAS = 'rkas';

    public const SCOPE_RKAS_PERUBAHAN = 'rkas_perubahan';

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_MENUNGGU_PENGESAHAN = 'menunggu_pengesahan';

    public const STATUS_DISETUJUI = 'disetujui';

    /** Status lama sebelum fitur pengesahan Kepsek (tetap didukung di riwayat). */
    public const STATUS_DIAJUKAN = 'diajukan';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    /** @var list<string> */
    public const HISTORY_STATUSES = [
        self::STATUS_MENUNGGU_PENGESAHAN,
        self::STATUS_DISETUJUI,
        self::STATUS_DIAJUKAN,
    ];

    protected $table = 'rkas_pergeserans';

    protected $fillable = [
        'variant',
        'scope',
        'penganggaran_id',
        'urutan',
        'status',
        'requires_approval',
        'baseline_totals',
        'final_totals',
        'baseline_items',
        'changes_summary',
        'catatan',
        'approval_note',
        'revision_count',
        'started_by',
        'submitted_by',
        'approved_by',
        'started_at',
        'submitted_at',
        'approved_at',
    ];

    protected $casts = [
        'penganggaran_id' => 'integer',
        'urutan' => 'integer',
        'requires_approval' => 'boolean',
        'revision_count' => 'integer',
        'baseline_totals' => 'array',
        'final_totals' => 'array',
        'baseline_items' => 'array',
        'changes_summary' => 'array',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeLabel(): string
    {
        return $this->scope === self::SCOPE_RKAS_PERUBAHAN ? 'RKAS Perubahan' : 'RKAS';
    }
}
