<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PbdRaporRecommendation extends Model
{
    use HasFactory;

    public const SHEET_PRIORITAS = 'prioritas';

    public const SHEET_KESELURUHAN = 'keseluruhan';

    protected $table = 'pbd_rapor_recommendations';

    protected $fillable = [
        'pbd_plan_id',
        'sumber_sheet',
        'no_urut',
        'identifikasi_kode',
        'identifikasi_nama',
        'capaian_label',
        'capaian_level',
        'skor',
        'akar_masalah_l1',
        'akar_masalah_l2',
        'kegiatan_benahi',
        'inspirasi_kegiatan_benahi',
        'tautan_referensi',
        'kegiatan_arkas_raw',
        'kegiatan_arkas_list',
    ];

    protected function casts(): array
    {
        return [
            'no_urut' => 'integer',
            'kegiatan_arkas_list' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }

    public function rkjpItems(): HasMany
    {
        return $this->hasMany(PbdRkjpItem::class, 'recommendation_id');
    }
}
