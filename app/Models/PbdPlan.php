<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PbdPlan extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_FINAL = 'final';

    protected $table = 'pbd_plans';

    protected $fillable = [
        'tahun_rapor',
        'tahun_perencanaan',
        'nama_satuan',
        'npsn',
        'tanggal_update_rapor',
        'file_rapor_path',
        'file_rapor_original_name',
        'dapodik_file_path',
        'dapodik_file_original_name',
        'dapodik_downloaded_at',
        'dapodik_profile_json',
        'dapodik_uploaded_at',
        'sumber_dana_acuan',
        'target_pagu_anggaran',
        'status',
        'ai_analysis_json',
        'ai_analyzed_at',
        'tanggal_pengesahan',
        'tempat_pengesahan',
        'mengetahui_jabatan',
        'mengetahui_nama',
        'mengesahkan_nama',
        'mengesahkan_nip',
        'mengesahkan_jenis_nip',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun_rapor' => 'integer',
            'tahun_perencanaan' => 'integer',
            'target_pagu_anggaran' => 'float',
            'ai_analysis_json' => 'array',
            'ai_analyzed_at' => 'datetime',
            'dapodik_profile_json' => 'array',
            'dapodik_uploaded_at' => 'datetime',
            'tanggal_pengesahan' => 'date:Y-m-d',
        ];
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_FINAL;
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(PbdRaporIndicator::class, 'pbd_plan_id')->orderBy('urutan');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(PbdRaporRecommendation::class, 'pbd_plan_id')->orderBy('no_urut');
    }

    public function rkjpItems(): HasMany
    {
        return $this->hasMany(PbdRkjpItem::class, 'pbd_plan_id')->orderBy('urutan')->orderBy('id');
    }

    public function arkasItems(): HasMany
    {
        return $this->hasMany(PbdArkasItem::class, 'pbd_plan_id')->orderBy('urutan')->orderBy('id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(PbdReport::class, 'pbd_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
