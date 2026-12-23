<?php

namespace App\Services;

use App\Config\VariantConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SuratPesananBkuService extends BastBkuService
{
    public function resolveTokoPenerima(?Model $bku): string
    {
        if (! $bku) {
            return '-';
        }

        $namaToko = trim((string) ($bku->nama_toko ?? ''));
        if ($namaToko !== '') {
            return $namaToko;
        }

        $namaPenerima = trim((string) ($bku->nama_penerima_pembayaran ?? ''));

        return $namaPenerima !== '' ? $namaPenerima : '-';
    }

    public function collectCombinedData(Model $sp): array
    {
        $combined = parent::collectCombinedData($sp);
        $bkusById = $combined['bkus']->keyBy(static fn ($bku) => (int) $bku->getKey());

        $combined['bku_items'] = array_map(function (array $item) use ($bkusById) {
            $bku = $bkusById->get((int) ($item['id'] ?? 0));
            $item['toko_penerima'] = $this->resolveTokoPenerima($bku);

            return $item;
        }, $combined['bku_items']);

        return $combined;
    }

    /**
     * Return all BKU IDs (from given filter list if provided) that are already attached to a Surat Pesanan
     * via either the primary *_surat_pesanans.<bku_fk> column or the variant pivot table.
     *
     * @param  array<int, int|string>  $bkuIds
     * @return array<int, int>
     */
    public function existingSuratPesananBkuIds(string $variant, array $bkuIds = [], ?int $excludeSpId = null): array
    {
        $spClass = VariantConfig::getModelClass('surat_pesanan', $variant);
        if (! $spClass) {
            return [];
        }

        $bkuFk = VariantConfig::bkuFk($variant);
        $spFk = VariantConfig::suratPesananFk($variant);
        $pivotTable = VariantConfig::suratPesananPivotTable($variant);

        $normalizedFilterIds = collect($bkuIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $primaryQuery = $spClass::query()->whereNotNull($bkuFk);
        if ($normalizedFilterIds !== []) {
            $primaryQuery->whereIn($bkuFk, $normalizedFilterIds);
        }
        if ($excludeSpId !== null) {
            $primaryQuery->where('id', '!=', $excludeSpId);
        }
        $primaryIds = $primaryQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();

        $pivotIds = [];
        if (Schema::hasTable($pivotTable)) {
            $pivotQuery = DB::table($pivotTable);
            if ($normalizedFilterIds !== []) {
                $pivotQuery->whereIn($bkuFk, $normalizedFilterIds);
            }
            if ($excludeSpId !== null) {
                $pivotQuery->where($spFk, '!=', $excludeSpId);
            }
            $pivotIds = $pivotQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();
        }

        return array_values(array_unique(array_merge($primaryIds, $pivotIds)));
    }
}
