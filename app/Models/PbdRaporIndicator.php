<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PbdRaporIndicator extends Model
{
    use HasFactory;

    public const CAPAIAN_BELUM_MEMADAI = 'belum_memadai';

    public const CAPAIAN_KURANG = 'kurang';

    public const CAPAIAN_SEDANG = 'sedang';

    public const CAPAIAN_BAIK = 'baik';

    public const CAPAIAN_TIDAK_TERSEDIA = 'tidak_tersedia';

    /** @var array<int, string> */
    public const CAPAIAN_LEVELS = [
        self::CAPAIAN_BELUM_MEMADAI,
        self::CAPAIAN_KURANG,
        self::CAPAIAN_SEDANG,
        self::CAPAIAN_BAIK,
        self::CAPAIAN_TIDAK_TERSEDIA,
    ];

    protected $table = 'pbd_rapor_indicators';

    protected $fillable = [
        'pbd_plan_id',
        'kode_indikator',
        'parent_kode',
        'dimensi',
        'is_parent',
        'nama_indikator',
        'deskripsi_indikator',
        'capaian_label',
        'capaian_level',
        'skor_sekarang',
        'skor_sekarang_numeric',
        'definisi_capaian',
        'perubahan_skor_label',
        'perubahan_arah',
        'skor_tahun_lalu',
        'peringkat_kab_kota',
        'peringkat_nasional',
        'sumber_data',
        'urutan',
    ];

    protected function casts(): array
    {
        return [
            'is_parent' => 'boolean',
            'skor_sekarang_numeric' => 'float',
            'urutan' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PbdPlan::class, 'pbd_plan_id');
    }
}
