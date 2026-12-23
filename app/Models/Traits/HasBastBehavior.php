<?php

namespace App\Models\Traits;

use App\Config\VariantConfig;
use App\Models\SekolahProfile;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * Shared behavior for all BAST model variants (single & multi-BKU).
 */
trait HasBastBehavior
{
    abstract protected function bastVariantKey(): string;

    public function initializeHasBastBehavior(): void
    {
        $this->casts = array_merge($this->casts ?? [], [
            'custom_variables' => 'array',
            'kosongkan_tanggal_pdf' => 'boolean',
            'kosongkan_ttd_pdf' => 'boolean',
        ]);
    }

    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(SekolahProfile::class, 'sekolah_id');
    }

    public function penganggaran(): BelongsTo
    {
        $variant = $this->bastVariantKey();

        return $this->belongsTo(
            VariantConfig::getModelClass('penganggaran', $variant),
            VariantConfig::penganggaranFk($variant)
        );
    }

    public function bukuKasUmum(): BelongsTo
    {
        $variant = $this->bastVariantKey();

        return $this->belongsTo(
            VariantConfig::getModelClass('bku', $variant),
            VariantConfig::bkuFk($variant)
        );
    }

    public function bukuKasUmums(): BelongsToMany
    {
        $variant = $this->bastVariantKey();
        $pivotTable = VariantConfig::bastPivotTable($variant);

        return $this->belongsToMany(
            VariantConfig::getModelClass('bku', $variant),
            $pivotTable,
            VariantConfig::bastFk($variant),
            VariantConfig::bkuFk($variant)
        )
            ->withPivot('urutan')
            ->withTimestamps()
            ->orderByPivot('urutan')
            ->orderByPivot('id');
    }

    /**
     * Resolve all linked BKU records in display order, falling back to primary bukuKasUmum
     * for records created before pivot backfill or via direct Eloquent create().
     */
    public function resolvedBukuKasUmums(): Collection
    {
        $linked = $this->relationLoaded('bukuKasUmums')
            ? $this->bukuKasUmums
            : $this->bukuKasUmums()->get();

        if ($linked->isNotEmpty()) {
            return $linked->values();
        }

        $primary = $this->relationLoaded('bukuKasUmum')
            ? $this->bukuKasUmum
            : $this->bukuKasUmum()->first();

        return $primary ? collect([$primary]) : collect();
    }

    /**
     * Sync ordered BKU IDs into the variant pivot table while preserving selection order.
     *
     * @param  array<int, int|string>  $bkuIds
     */
    public function syncBukuKasUmums(array $bkuIds): void
    {
        $orderedIds = collect($bkuIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values();

        $syncPayload = [];
        foreach ($orderedIds as $index => $bkuId) {
            $syncPayload[$bkuId] = ['urutan' => $index];
        }

        $this->bukuKasUmums()->sync($syncPayload);
    }
}
