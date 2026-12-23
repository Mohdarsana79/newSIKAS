<?php

namespace App\Services;

use App\Config\VariantConfig;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BastBkuService
{
    public function resolveNomorNota(?Model $bku): string
    {
        if (! $bku) {
            return '-';
        }

        $idTransaksi = trim((string) ($bku->id_transaksi ?? ''));
        if ($idTransaksi !== '') {
            return $idTransaksi;
        }

        $notaArkas = trim((string) ($bku->nomor_nota_arkas ?? ''));
        if ($notaArkas !== '') {
            return $notaArkas;
        }

        return '-';
    }

    public function resolveUraian(?Model $bku): string
    {
        if (! $bku) {
            return '-';
        }

        $opsional = trim((string) ($bku->uraian_opsional ?? ''));
        if ($opsional !== '') {
            return $opsional;
        }

        $uraian = trim((string) ($bku->uraian ?? ''));

        return $uraian !== '' ? $uraian : '-';
    }

    public function resolveBkuNominal(?Model $bku): float
    {
        if (! $bku) {
            return 0.0;
        }

        return (float) ($bku->total_transaksi_kotor ?? $bku->dibelanjakan ?? 0);
    }

    /**
     * Collect combined BKU metadata, itemized rows (with fallback 1 Paket per detail-less BKU),
     * real uraianDetails, total nominal, and display summaries for a BAST record.
     *
     * @return array{
     *     bkus: Collection,
     *     bku_ids: array<int, int>,
     *     bku_items: array<int, array<string, mixed>>,
     *     items: array<int, array<string, mixed>>,
     *     uraian_details: Collection,
     *     total: float,
     *     nomor_nota_list: array<int, string>,
     *     nomor_nota_display: string,
     *     uraian_summary: string
     * }
     */
    public function collectCombinedData(Model $bast): array
    {
        $bkus = method_exists($bast, 'resolvedBukuKasUmums')
            ? $bast->resolvedBukuKasUmums()
            : collect([$bast->bukuKasUmum])->filter()->values();

        if ($bkus->isNotEmpty() && method_exists($bkus, 'loadMissing')) {
            $bkus->loadMissing('uraianDetails');
        }

        $bkuIds = [];
        $bkuItems = [];
        $items = [];
        $uraianDetails = collect();
        $total = 0.0;
        $nomorNotaList = [];
        $uraianList = [];

        foreach ($bkus as $bku) {
            $bkuId = (int) $bku->getKey();
            $bkuIds[] = $bkuId;

            $nomorNota = $this->resolveNomorNota($bku);
            $uraian = $this->resolveUraian($bku);
            $nominal = $this->resolveBkuNominal($bku);

            if ($nomorNota !== '-' && ! in_array($nomorNota, $nomorNotaList, true)) {
                $nomorNotaList[] = $nomorNota;
            }
            if ($uraian !== '-' && ! in_array($uraian, $uraianList, true)) {
                $uraianList[] = $uraian;
            }

            $bkuItems[] = [
                'id' => $bkuId,
                'nomor_nota' => $nomorNota,
                'tanggal' => $bku->tanggal_transaksi ? Carbon::parse($bku->tanggal_transaksi)->format('Y-m-d') : '',
                'uraian' => $uraian,
                'nominal' => $nominal,
            ];

            if (! $bku->relationLoaded('uraianDetails')) {
                $bku->load('uraianDetails');
            }
            $details = $bku->uraianDetails ?? collect();

            if ($details->isEmpty()) {
                $items[] = [
                    'detail_id' => null,
                    'bku_id' => $bkuId,
                    'bku_nomor_nota' => $nomorNota,
                    'bku_uraian' => $uraian,
                    'uraian' => $uraian,
                    'volume' => 1.0,
                    'satuan' => 'Paket',
                    'kondisi' => 'Baik',
                    'harga_satuan' => $nominal,
                    'subtotal' => $nominal,
                    'is_fallback' => true,
                ];
                $total += $nominal;

                continue;
            }

            foreach ($details as $detail) {
                $volume = (float) ($detail->volume ?? 0);
                $hargaSatuan = (float) ($detail->harga_satuan ?? 0);
                $subtotal = $volume * $hargaSatuan;
                $kondisi = trim((string) ($detail->kondisi ?? '')) !== '' ? (string) $detail->kondisi : 'Baik';

                $detail->setAttribute('bku_id', $bkuId);
                $detail->setAttribute('bku_nomor_nota', $nomorNota);
                $detail->setAttribute('bku_uraian', $uraian);
                $uraianDetails->push($detail);

                $items[] = [
                    'detail_id' => (int) $detail->getKey(),
                    'bku_id' => $bkuId,
                    'bku_nomor_nota' => $nomorNota,
                    'bku_uraian' => $uraian,
                    'uraian' => (string) ($detail->uraian ?? '-'),
                    'volume' => $volume,
                    'satuan' => (string) ($detail->satuan ?? '-'),
                    'kondisi' => $kondisi,
                    'harga_satuan' => $hargaSatuan,
                    'subtotal' => $subtotal,
                    'is_fallback' => false,
                ];
                $total += $subtotal;
            }
        }

        $nomorNotaDisplay = count($nomorNotaList) > 0 ? implode(', ', $nomorNotaList) : '-';
        $uraianSummary = count($uraianList) > 0 ? implode(' • ', $uraianList) : '-';

        return [
            'bkus' => $bkus,
            'bku_ids' => $bkuIds,
            'bku_items' => $bkuItems,
            'items' => $items,
            'uraian_details' => $uraianDetails->values(),
            'total' => $total,
            'nomor_nota_list' => $nomorNotaList,
            'nomor_nota_display' => $nomorNotaDisplay,
            'uraian_summary' => $uraianSummary,
        ];
    }

    /**
     * Return all BKU IDs (from given filter list if provided) that are already attached to a BAST
     * via either the primary *_basts.<bku_fk> column or the variant pivot table.
     *
     * @param  array<int, int|string>  $bkuIds
     * @return array<int, int>
     */
    public function existingBastBkuIds(string $variant, array $bkuIds = [], ?int $excludeBastId = null): array
    {
        $bastClass = VariantConfig::getModelClass('bast', $variant);
        if (! $bastClass) {
            return [];
        }

        $bkuFk = VariantConfig::bkuFk($variant);
        $bastFk = VariantConfig::bastFk($variant);
        $pivotTable = VariantConfig::bastPivotTable($variant);

        $normalizedFilterIds = collect($bkuIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $primaryQuery = $bastClass::query()->whereNotNull($bkuFk);
        if ($normalizedFilterIds !== []) {
            $primaryQuery->whereIn($bkuFk, $normalizedFilterIds);
        }
        if ($excludeBastId !== null) {
            $primaryQuery->where('id', '!=', $excludeBastId);
        }
        $primaryIds = $primaryQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();

        $pivotIds = [];
        if (Schema::hasTable($pivotTable)) {
            $pivotQuery = DB::table($pivotTable);
            if ($normalizedFilterIds !== []) {
                $pivotQuery->whereIn($bkuFk, $normalizedFilterIds);
            }
            if ($excludeBastId !== null) {
                $pivotQuery->where($bastFk, '!=', $excludeBastId);
            }
            $pivotIds = $pivotQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();
        }

        return array_values(array_unique(array_merge($primaryIds, $pivotIds)));
    }
}
