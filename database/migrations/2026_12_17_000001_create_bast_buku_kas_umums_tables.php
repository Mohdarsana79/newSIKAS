<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Variant configurations for BAST <-> BKU pivot tables.
     *
     * @var array<int, array{
     *     pivot: string,
     *     bast_table: string,
     *     bast_fk: string,
     *     bku_table: string,
     *     bku_fk: string,
     *     unique_name: string,
     *     index_name: string
     * }>
     */
    private array $configs = [
        [
            'pivot' => 'bast_buku_kas_umums',
            'bast_table' => 'basts',
            'bast_fk' => 'bast_id',
            'bku_table' => 'buku_kas_umums',
            'bku_fk' => 'buku_kas_umum_id',
            'unique_name' => 'bast_bku_bku_uq',
            'index_name' => 'bast_bku_bast_ord_idx',
        ],
        [
            'pivot' => 'kinerja_bast_buku_kas_umums',
            'bast_table' => 'kinerja_basts',
            'bast_fk' => 'kinerja_bast_id',
            'bku_table' => 'kinerja_buku_kas_umums',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'unique_name' => 'kin_bast_bku_bku_uq',
            'index_name' => 'kin_bast_bku_bast_ord_idx',
        ],
        [
            'pivot' => 'silpa_bast_buku_kas_umums',
            'bast_table' => 'silpa_basts',
            'bast_fk' => 'silpa_bast_id',
            'bku_table' => 'silpa_buku_kas_umums',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'unique_name' => 'silpa_bast_bku_bku_uq',
            'index_name' => 'silpa_bast_bku_bast_ord_idx',
        ],
        [
            'pivot' => 'kinerja_silpa_bast_buku_kas_umums',
            'bast_table' => 'kinerja_silpa_basts',
            'bast_fk' => 'kinerja_silpa_bast_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'unique_name' => 'ks_bast_bku_bku_uq',
            'index_name' => 'ks_bast_bku_bast_ord_idx',
        ],
        [
            'pivot' => 'bosda_bast_buku_kas_umums',
            'bast_table' => 'bosda_basts',
            'bast_fk' => 'bosda_bast_id',
            'bku_table' => 'bosda_buku_kas_umums',
            'bku_fk' => 'bosda_buku_kas_umum_id',
            'unique_name' => 'bosda_bast_bku_bku_uq',
            'index_name' => 'bosda_bast_bku_bast_ord_idx',
        ],
    ];

    public function up(): void
    {
        foreach ($this->configs as $cfg) {
            if (! Schema::hasTable($cfg['bast_table']) || ! Schema::hasTable($cfg['bku_table'])) {
                continue;
            }

            if (! Schema::hasTable($cfg['pivot'])) {
                Schema::create($cfg['pivot'], function (Blueprint $table) use ($cfg) {
                    $table->id();
                    $table->foreignId($cfg['bast_fk'])->constrained($cfg['bast_table'])->cascadeOnDelete();
                    $table->foreignId($cfg['bku_fk'])->constrained($cfg['bku_table'])->cascadeOnDelete();
                    $table->unsignedSmallInteger('urutan')->default(0);
                    $table->timestamps();

                    $table->unique($cfg['bku_fk'], $cfg['unique_name']);
                    $table->index([$cfg['bast_fk'], 'urutan'], $cfg['index_name']);
                });
            }

            $existingRows = DB::table($cfg['bast_table'])
                ->select('id', $cfg['bku_fk'], 'created_at', 'updated_at')
                ->whereNotNull($cfg['bku_fk'])
                ->orderBy('id')
                ->get();

            $seenBkuIds = DB::table($cfg['pivot'])->pluck($cfg['bku_fk'])->flip()->all();
            $now = now();
            $inserts = [];

            foreach ($existingRows as $row) {
                $bkuId = (int) $row->{$cfg['bku_fk']};
                if ($bkuId <= 0 || isset($seenBkuIds[$bkuId])) {
                    continue;
                }
                $seenBkuIds[$bkuId] = true;
                $inserts[] = [
                    $cfg['bast_fk'] => (int) $row->id,
                    $cfg['bku_fk'] => $bkuId,
                    'urutan' => 0,
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at ?? $now,
                ];
            }

            foreach (array_chunk($inserts, 200) as $chunk) {
                DB::table($cfg['pivot'])->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->configs) as $cfg) {
            Schema::dropIfExists($cfg['pivot']);
        }
    }
};
