<?php

namespace App\Services;

use App\Config\VariantConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShpBkuService extends SuratPesananBkuService
{
    /**
     * Return all BKU IDs (from given filter list if provided) that are already attached to a SHP
     * via either the primary *_shps.<bku_fk> column or the variant pivot table.
     *
     * @param  array<int, int|string>  $bkuIds
     * @return array<int, int>
     */
    public function existingShpBkuIds(string $variant, array $bkuIds = [], ?int $excludeShpId = null): array
    {
        $shpClass = VariantConfig::getModelClass('shp', $variant);
        if (! $shpClass) {
            return [];
        }

        $bkuFk = VariantConfig::bkuFk($variant);
        $shpFk = VariantConfig::shpFk($variant);
        $pivotTable = VariantConfig::shpPivotTable($variant);

        $normalizedFilterIds = collect($bkuIds)
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $primaryQuery = $shpClass::query()->whereNotNull($bkuFk);
        if ($normalizedFilterIds !== []) {
            $primaryQuery->whereIn($bkuFk, $normalizedFilterIds);
        }
        if ($excludeShpId !== null) {
            $primaryQuery->where('id', '!=', $excludeShpId);
        }
        $primaryIds = $primaryQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();

        $pivotIds = [];
        if (Schema::hasTable($pivotTable)) {
            $pivotQuery = DB::table($pivotTable);
            if ($normalizedFilterIds !== []) {
                $pivotQuery->whereIn($bkuFk, $normalizedFilterIds);
            }
            if ($excludeShpId !== null) {
                $pivotQuery->where($shpFk, '!=', $excludeShpId);
            }
            $pivotIds = $pivotQuery->pluck($bkuFk)->map(static fn ($id) => (int) $id)->all();
        }

        return array_values(array_unique(array_merge($primaryIds, $pivotIds)));
    }

    /**
     * Map combined BKU line items into editable SHP inspection rows.
     *
     * @param  array<int, array<string, mixed>>  $combinedItems
     * @return array<int, array{nama: string, jumlah: float, satuan: string, spesifikasi: string, kondisi: string, bku_id: int|null, bku_nomor_nota: string}>
     */
    public function buildDefaultRincianItems(array $combinedItems): array
    {
        $rows = [];
        foreach ($combinedItems as $item) {
            $nama = trim((string) ($item['uraian'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $kondisi = trim((string) ($item['kondisi'] ?? ''));
            $rows[] = [
                'nama' => $nama,
                'jumlah' => (float) ($item['volume'] ?? 1),
                'satuan' => trim((string) ($item['satuan'] ?? 'Paket')) ?: 'Paket',
                'spesifikasi' => 'Sesuai',
                'kondisi' => $kondisi !== '' ? $kondisi : 'Baik',
                'bku_id' => isset($item['bku_id']) ? (int) $item['bku_id'] : null,
                'bku_nomor_nota' => (string) ($item['bku_nomor_nota'] ?? '-'),
            ];
        }

        return $rows;
    }

    /**
     * Sanitize user-submitted rincian_items JSON array.
     *
     * @return array<int, array{nama: string, jumlah: float, satuan: string, spesifikasi: string, kondisi: string, bku_id: int|null, bku_nomor_nota: string}>
     */
    public function sanitizeRincianItems(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $sanitized = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $nama = trim((string) ($row['nama'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $jumlah = is_numeric($row['jumlah'] ?? null) ? max(0.0, (float) $row['jumlah']) : 0.0;
            $satuan = trim((string) ($row['satuan'] ?? ''));
            $spesifikasi = trim((string) ($row['spesifikasi'] ?? ''));
            $kondisi = trim((string) ($row['kondisi'] ?? ''));
            $bkuId = isset($row['bku_id']) && is_numeric($row['bku_id']) && (int) $row['bku_id'] > 0
                ? (int) $row['bku_id']
                : null;

            $sanitized[] = [
                'nama' => mb_substr($nama, 0, 500),
                'jumlah' => $jumlah,
                'satuan' => mb_substr($satuan !== '' ? $satuan : 'Unit', 0, 100),
                'spesifikasi' => mb_substr($spesifikasi !== '' ? $spesifikasi : 'Sesuai', 0, 255),
                'kondisi' => mb_substr($kondisi !== '' ? $kondisi : 'Baik', 0, 255),
                'bku_id' => $bkuId,
                'bku_nomor_nota' => mb_substr(trim((string) ($row['bku_nomor_nota'] ?? '-')) ?: '-', 0, 100),
            ];
        }

        return $sanitized;
    }

    /**
     * Resolve effective inspection items: stored rincian_items if non-empty, else default from BKU.
     *
     * @param  array<string, mixed>  $combined
     * @return array<int, array{nama: string, jumlah: float, satuan: string, spesifikasi: string, kondisi: string, bku_id: int|null, bku_nomor_nota: string}>
     */
    public function resolveEffectiveItems(Model $shp, array $combined): array
    {
        $stored = is_array($shp->rincian_items) ? $this->sanitizeRincianItems($shp->rincian_items) : [];
        if ($stored !== []) {
            return $stored;
        }

        return $this->buildDefaultRincianItems($combined['items'] ?? []);
    }
}
