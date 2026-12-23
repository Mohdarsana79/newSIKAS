<?php

namespace App\Services;

use App\Config\VariantConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BapBkuService extends SuratPesananBkuService
{
    public function resolveBkuTotal(?Model $bku): float
    {
        if (! $bku) {
            return 0.0;
        }

        if (! $bku->relationLoaded('uraianDetails')) {
            $bku->load('uraianDetails');
        }

        $details = $bku->uraianDetails ?? collect();
        if ($details->isNotEmpty()) {
            $sum = 0.0;
            foreach ($details as $detail) {
                $sum += ((float) ($detail->volume ?? 0) * (float) ($detail->harga_satuan ?? 0));
            }
            if ($sum > 0) {
                return $sum;
            }
        }

        return (float) ($bku->total_transaksi_kotor ?? $bku->dibelanjakan ?? 0);
    }

    public function collectCombinedData(Model $bap): array
    {
        return parent::collectCombinedData($bap);
    }

    /**
     * Return all BKU IDs (from given filter list if provided) that are already attached to a BAP
     * via either the primary *_baps.<bku_fk> column or the variant pivot table.
     *
     * @param  array<int, int|string>  $bkuIds
     * @return array<int, int>
     */
    public function existingBapBkuIds(string $variant, array $bkuIds = [], ?int $excludeBapId = null): array
    {
        $bapClass = VariantConfig::getModelClass('bap', $variant);
        if (! $bapClass) {
            return [];
        }

        $bkuFk = VariantConfig::bkuFk($variant);
        $bapFk = VariantConfig::bapFk($variant);
        $pivotTable = VariantConfig::bapPivotTable($variant);

        $normalizedFilterIds = collect($bkuIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $primaryQuery = $bapClass::query()->whereNotNull($bkuFk);
        if ($normalizedFilterIds !== []) {
            $primaryQuery->whereIn($bkuFk, $normalizedFilterIds);
        }
        if ($excludeBapId !== null) {
            $primaryQuery->where('id', '!=', $excludeBapId);
        }
        $primaryIds = $primaryQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();

        $pivotIds = [];
        if (Schema::hasTable($pivotTable)) {
            $pivotQuery = DB::table($pivotTable);
            if ($normalizedFilterIds !== []) {
                $pivotQuery->whereIn($bkuFk, $normalizedFilterIds);
            }
            if ($excludeBapId !== null) {
                $pivotQuery->where($bapFk, '!=', $excludeBapId);
            }
            $pivotIds = $pivotQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();
        }

        return array_values(array_unique(array_merge($primaryIds, $pivotIds)));
    }
}
