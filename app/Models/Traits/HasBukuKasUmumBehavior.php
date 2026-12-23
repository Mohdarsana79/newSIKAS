<?php

namespace App\Models\Traits;

use App\Config\VariantConfig;
use App\Models\KodeKegiatan;
use App\Models\RekeningBelanja;
use Illuminate\Support\Facades\Schema;

/**
 * Shared behavior for all BukuKasUmum model variants.
 *
 * Used by: BukuKasUmum, KinerjaBukuKasUmum, SilpaBukuKasUmum, KinerjaSilpaBukuKasUmum
 */
trait HasBukuKasUmumBehavior
{
    // ─── Abstract methods: each model MUST override ────────────────

    abstract protected function penganggaranModelClass(): string;

    abstract protected function penganggaranForeignKey(): string;

    abstract protected function uraianDetailModelClass(): string;

    abstract protected function bkuForeignKey(): string; // foreign key on uraian, kwitansi, etc pointing to this BKU

    abstract protected function kwitansiModelClass(): string;

    abstract protected function tandaTerimaModelClass(): string;

    abstract protected function dokumenModelClass(): string;

    abstract protected function bastModelClass(): string;

    abstract protected function suratPesananModelClass(): string;

    abstract protected function bapModelClass(): string;

    abstract protected function shpModelClass(): string;

    abstract protected function spkModelClass(): string;

    // ─── Fillable & Casts ──────────────────────────────────────────

    public function initializeHasBukuKasUmumBehavior(): void
    {
        // Many variants just use $guarded = ['id'] which is fine,
        // we'll just merge casts.
        $this->casts = array_merge($this->casts ?? [], [
            'tanggal_transaksi' => 'date',
            'is_bunga_record' => 'boolean',
            'is_siplah' => 'boolean',
            'anggaran' => 'decimal:2',
            'total_transaksi_kotor' => 'decimal:2',
            'total_pajak' => 'decimal:2',
            'total_pajak_daerah' => 'decimal:2',
            'bunga_bank' => 'decimal:2',
            'pajak_bunga_bank' => 'decimal:2',
        ]);
    }

    // ─── Shared Relationships ──────────────────────────────────────

    public function kodeKegiatan()
    {
        return $this->belongsTo(KodeKegiatan::class);
    }

    public function rekeningBelanja()
    {
        return $this->belongsTo(RekeningBelanja::class);
    }

    // ─── Variant-Aware Relationships ───────────────────────────────

    public function uraianDetails()
    {
        return $this->hasMany($this->uraianDetailModelClass(), $this->bkuForeignKey());
    }

    // Standardized name across variants
    public function penganggaran()
    {
        return $this->belongsTo($this->penganggaranModelClass(), $this->penganggaranForeignKey());
    }

    // Standardized name across variants
    public function kwitansi()
    {
        return $this->hasOne($this->kwitansiModelClass(), $this->bkuForeignKey());
    }

    // Standardized name across variants
    public function tandaTerima()
    {
        return $this->hasOne($this->tandaTerimaModelClass(), $this->bkuForeignKey());
    }

    // Standardized name across variants
    public function dokumen()
    {
        return $this->hasOne($this->dokumenModelClass(), $this->bkuForeignKey());
    }

    // Standardized name across variants
    public function bast()
    {
        return $this->hasOne($this->bastModelClass(), $this->bkuForeignKey());
    }

    public function bastLinks()
    {
        $variant = $this->resolveVariantFromBkuFk();

        return $this->belongsToMany(
            $this->bastModelClass(),
            VariantConfig::bastPivotTable($variant),
            $this->bkuForeignKey(),
            VariantConfig::bastFk($variant)
        )->withPivot('urutan');
    }

    public function resolvedBast()
    {
        $primary = $this->relationLoaded('bast') ? $this->bast : $this->bast()->first();
        if ($primary) {
            return $primary;
        }

        if ($this->relationLoaded('bastLinks')) {
            return $this->bastLinks->first();
        }

        return $this->bastLinks()->first();
    }

    public function scopeWithoutBast($query, ?int $excludeBastId = null)
    {
        $variant = $this->resolveVariantFromBkuFk();
        $hasPivot = Schema::hasTable(VariantConfig::bastPivotTable($variant));

        return $query->where(function ($q) use ($excludeBastId, $hasPivot) {
            $q->whereDoesntHave('bast', function ($bastQuery) use ($excludeBastId) {
                if ($excludeBastId !== null) {
                    $bastQuery->where('id', '!=', $excludeBastId);
                }
            });

            if ($hasPivot) {
                $q->whereDoesntHave('bastLinks', function ($linkQuery) use ($excludeBastId) {
                    if ($excludeBastId !== null) {
                        $bastTable = $linkQuery->getModel()->getTable();
                        $linkQuery->where("{$bastTable}.id", '!=', $excludeBastId);
                    }
                });
            }
        });
    }

    protected function resolveVariantFromBkuFk(): string
    {
        return match ($this->bkuForeignKey()) {
            'kinerja_buku_kas_umum_id' => VariantConfig::KINERJA,
            'silpa_buku_kas_umum_id' => VariantConfig::SILPA,
            'kinerja_silpa_buku_kas_umum_id' => VariantConfig::KINERJA_SILPA,
            'bosda_buku_kas_umum_id' => VariantConfig::BOSDA,
            default => VariantConfig::REGULER,
        };
    }

    // Standardized name across variants
    public function suratPesanan()
    {
        return $this->hasOne($this->suratPesananModelClass(), $this->bkuForeignKey());
    }

    public function suratPesananLinks()
    {
        $variant = $this->resolveVariantFromBkuFk();

        return $this->belongsToMany(
            $this->suratPesananModelClass(),
            VariantConfig::suratPesananPivotTable($variant),
            $this->bkuForeignKey(),
            VariantConfig::suratPesananFk($variant)
        )->withPivot('urutan');
    }

    public function resolvedSuratPesanan()
    {
        $primary = $this->relationLoaded('suratPesanan') ? $this->suratPesanan : $this->suratPesanan()->first();
        if ($primary) {
            return $primary;
        }

        if ($this->relationLoaded('suratPesananLinks')) {
            return $this->suratPesananLinks->first();
        }

        return $this->suratPesananLinks()->first();
    }

    public function scopeWithoutSuratPesanan($query, ?int $excludeSpId = null)
    {
        $variant = $this->resolveVariantFromBkuFk();
        $hasPivot = Schema::hasTable(VariantConfig::suratPesananPivotTable($variant));

        return $query->where(function ($q) use ($excludeSpId, $hasPivot) {
            $q->whereDoesntHave('suratPesanan', function ($spQuery) use ($excludeSpId) {
                if ($excludeSpId !== null) {
                    $spQuery->where('id', '!=', $excludeSpId);
                }
            });

            if ($hasPivot) {
                $q->whereDoesntHave('suratPesananLinks', function ($linkQuery) use ($excludeSpId) {
                    if ($excludeSpId !== null) {
                        $spTable = $linkQuery->getModel()->getTable();
                        $linkQuery->where("{$spTable}.id", '!=', $excludeSpId);
                    }
                });
            }
        });
    }

    // Standardized name across variants
    public function bap()
    {
        return $this->hasOne($this->bapModelClass(), $this->bkuForeignKey());
    }

    public function bapLinks()
    {
        $variant = $this->resolveVariantFromBkuFk();

        return $this->belongsToMany(
            $this->bapModelClass(),
            VariantConfig::bapPivotTable($variant),
            $this->bkuForeignKey(),
            VariantConfig::bapFk($variant)
        )->withPivot('urutan');
    }

    public function resolvedBap()
    {
        $primary = $this->relationLoaded('bap') ? $this->bap : $this->bap()->first();
        if ($primary) {
            return $primary;
        }

        if ($this->relationLoaded('bapLinks')) {
            return $this->bapLinks->first();
        }

        return $this->bapLinks()->first();
    }

    public function scopeWithoutBap($query, ?int $excludeBapId = null)
    {
        $variant = $this->resolveVariantFromBkuFk();
        $hasPivot = Schema::hasTable(VariantConfig::bapPivotTable($variant));

        return $query->where(function ($q) use ($excludeBapId, $hasPivot) {
            $q->whereDoesntHave('bap', function ($bapQuery) use ($excludeBapId) {
                if ($excludeBapId !== null) {
                    $bapQuery->where('id', '!=', $excludeBapId);
                }
            });

            if ($hasPivot) {
                $q->whereDoesntHave('bapLinks', function ($linkQuery) use ($excludeBapId) {
                    if ($excludeBapId !== null) {
                        $bapTable = $linkQuery->getModel()->getTable();
                        $linkQuery->where("{$bapTable}.id", '!=', $excludeBapId);
                    }
                });
            }
        });
    }

    // Standardized name across variants
    public function shp()
    {
        return $this->hasOne($this->shpModelClass(), $this->bkuForeignKey());
    }

    public function shpLinks()
    {
        $variant = $this->resolveVariantFromBkuFk();

        return $this->belongsToMany(
            $this->shpModelClass(),
            VariantConfig::shpPivotTable($variant),
            $this->bkuForeignKey(),
            VariantConfig::shpFk($variant)
        )->withPivot('urutan');
    }

    public function resolvedShp()
    {
        $primary = $this->relationLoaded('shp') ? $this->shp : $this->shp()->first();
        if ($primary) {
            return $primary;
        }

        if ($this->relationLoaded('shpLinks')) {
            return $this->shpLinks->first();
        }

        return $this->shpLinks()->first();
    }

    public function scopeWithoutShp($query, ?int $excludeShpId = null)
    {
        $variant = $this->resolveVariantFromBkuFk();
        $hasPivot = Schema::hasTable(VariantConfig::shpPivotTable($variant));

        return $query->where(function ($q) use ($excludeShpId, $hasPivot) {
            $q->whereDoesntHave('shp', function ($shpQuery) use ($excludeShpId) {
                if ($excludeShpId !== null) {
                    $shpQuery->where('id', '!=', $excludeShpId);
                }
            });

            if ($hasPivot) {
                $q->whereDoesntHave('shpLinks', function ($linkQuery) use ($excludeShpId) {
                    if ($excludeShpId !== null) {
                        $shpTable = $linkQuery->getModel()->getTable();
                        $linkQuery->where("{$shpTable}.id", '!=', $excludeShpId);
                    }
                });
            }
        });
    }

    // Standardized name across variants
    public function spk()
    {
        return $this->hasOne($this->spkModelClass(), $this->bkuForeignKey());
    }
}
