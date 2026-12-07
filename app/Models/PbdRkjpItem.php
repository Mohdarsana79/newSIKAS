<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PbdRkjpItem extends Model
{
    use HasFactory;

    protected $table = 'pbd_rkjp_items';

    protected $fillable = [
        'pbd_plan_id',
        'recommendation_id',
        'kode_indikator',
        'capaian_level',
        'identifikasi',
        'akar_masalah',
        'kegiatan_benahi',
        'penjelasan_implementasi',
        'butuh_biaya',
        'sumber_input',
        'urutan',
    ];

    protected function casts(): array
    {
        return [
            'butuh_biaya' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(PbdRaporRecommendation::class, 'recommendation_id');
    }

    public function arkasItems(): HasMany
    {
        return $this->hasMany(PbdArkasItem::class, 'rkjp_item_id')->orderBy('urutan')->orderBy('id');
    }
}
