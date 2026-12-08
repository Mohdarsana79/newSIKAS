<?php

namespace App\Models;

use App\Config\VariantConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sppd extends Model
{
    use HasFactory;

    public const DEFAULT_PERHATIAN_VISUM = 'PPK yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, para pejabat yang mengesahkan tanggal berangkat/tiba, serta bendahara pengeluaran bertanggung jawab berdasarkan peraturan-peraturan Keuangan Negara apabila negara menderita rugi akibat kesalahan, kelalaian, dan kealpaannya.';

    protected $table = 'sppds';

    protected $guarded = ['id'];

    protected $casts = [
        'tahun_anggaran' => 'integer',
        'penganggaran_id' => 'integer',
        'buku_kas_umum_id' => 'integer',
        'lama_perjalanan' => 'integer',
        'pengikut' => 'array',
        'custom_variables' => 'array',
        'tanggal_berangkat' => 'date',
        'tanggal_kembali' => 'date',
        'tanggal_dikeluarkan' => 'date',
    ];

    public function scopeForVariant(Builder $query, string $variant): Builder
    {
        return $query->where('variant', $variant);
    }

    public function kwitansiPerjis(): HasMany
    {
        return $this->hasMany(KwitansiPerjis::class, 'sppd_id');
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
