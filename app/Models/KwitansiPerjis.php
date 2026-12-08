<?php

namespace App\Models;

use App\Config\VariantConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KwitansiPerjis extends Model
{
    use HasFactory;

    protected $table = 'kwitansi_perjis';

    protected $guarded = ['id'];

    protected $casts = [
        'tahun_anggaran' => 'integer',
        'penganggaran_id' => 'integer',
        'buku_kas_umum_id' => 'integer',
        'sppd_id' => 'integer',
        'lama_dinas' => 'integer',
        'rincian_biaya' => 'array',
        'custom_variables' => 'array',
        'total_uang_harian' => 'float',
        'total_transportasi' => 'float',
        'total_penginapan' => 'float',
        'total_lainnya' => 'float',
        'jumlah_biaya' => 'float',
        'tanggal_berangkat' => 'date',
        'tanggal_kembali' => 'date',
        'tanggal_kwitansi' => 'date',
    ];

    public function scopeForVariant(Builder $query, string $variant): Builder
    {
        return $query->where('variant', $variant);
    }

    public function sppd(): BelongsTo
    {
        return $this->belongsTo(Sppd::class, 'sppd_id');
    }

    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolvePenganggaran(): ?Model
    {
        if (! $this->penganggaran_id || ! VariantConfig::isValid((string) $this->variant)) {
            return null;
        }

        $modelClass = VariantConfig::getModelClass('penganggaran', (string) $this->variant);

        return $modelClass ? $modelClass::query()->find($this->penganggaran_id) : null;
    }

    public function resolveBukuKasUmum(): ?Model
    {
        if (! $this->buku_kas_umum_id || ! VariantConfig::isValid((string) $this->variant)) {
            return null;
        }

        $modelClass = VariantConfig::getModelClass('bku', (string) $this->variant);

        return $modelClass ? $modelClass::query()->with(['kodeKegiatan', 'rekeningBelanja'])->find($this->buku_kas_umum_id) : null;
    }
}
