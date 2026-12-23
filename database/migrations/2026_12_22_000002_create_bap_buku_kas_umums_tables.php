<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Variant configurations for BAP <-> BKU pivot tables.
     *
     * @var array<int, array{
     *     pivot: string,
     *     bap_table: string,
     *     bap_fk: string,
     *     bku_table: string,
     *     bku_fk: string,
     *     bap_fk_name: string,
     *     bku_fk_name: string,
     *     unique_name: string,
     *     index_name: string
     * }>
     */
    private array $configs = [
        [
            'pivot' => 'bap_buku_kas_umums',
            'bap_table' => 'baps',
            'bap_fk' => 'bap_id',
            'bku_table' => 'buku_kas_umums',
            'bku_fk' => 'buku_kas_umum_id',
            'bap_fk_name' => 'bap_bku_bap_fk',
            'bku_fk_name' => 'bap_bku_bku_fk',
            'unique_name' => 'bap_bku_bku_uq',
            'index_name' => 'bap_bku_bap_ord_idx',
        ],
        [
            'pivot' => 'kinerja_bap_buku_kas_umums',
            'bap_table' => 'kinerja_baps',
            'bap_fk' => 'kinerja_bap_id',
            'bku_table' => 'kinerja_buku_kas_umums',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'bap_fk_name' => 'kin_bap_bku_bap_fk',
            'bku_fk_name' => 'kin_bap_bku_bku_fk',
            'unique_name' => 'kin_bap_bku_bku_uq',
            'index_name' => 'kin_bap_bku_bap_ord_idx',
        ],
        [
            'pivot' => 'silpa_bap_buku_kas_umums',
            'bap_table' => 'silpa_baps',
            'bap_fk' => 'silpa_bap_id',
            'bku_table' => 'silpa_buku_kas_umums',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'bap_fk_name' => 'silpa_bap_bku_bap_fk',
            'bku_fk_name' => 'silpa_bap_bku_bku_fk',
            'unique_name' => 'silpa_bap_bku_bku_uq',
            'index_name' => 'silpa_bap_bku_bap_ord_idx',
        ],
        [
            'pivot' => 'kinerja_silpa_bap_buku_kas_umums',
            'bap_table' => 'kinerja_silpa_baps',
            'bap_fk' => 'kinerja_silpa_bap_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'bap_fk_name' => 'ks_bap_bku_bap_fk',
            'bku_fk_name' => 'ks_bap_bku_bku_fk',
            'unique_name' => 'ks_bap_bku_bku_uq',
            'index_name' => 'ks_bap_bku_bap_ord_idx',
        ],
        [
            'pivot' => 'bosda_bap_buku_kas_umums',
            'bap_table' => 'bosda_baps',
            'bap_fk' => 'bosda_bap_id',
            'bku_table' => 'bosda_buku_kas_umums',
            'bku_fk' => 'bosda_buku_kas_umum_id',
            'bap_fk_name' => 'bosda_bap_bku_bap_fk',
            'bku_fk_name' => 'bosda_bap_bku_bku_fk',
            'unique_name' => 'bosda_bap_bku_bku_uq',
            'index_name' => 'bosda_bap_bku_bap_ord_idx',
        ],
    ];

    public function up(): void
    {
        foreach ($this->configs as $cfg) {
            if (! Schema::hasTable($cfg['bap_table']) || ! Schema::hasTable($cfg['bku_table'])) {
                continue;
            }

            if (! Schema::hasTable($cfg['pivot'])) {
                Schema::create($cfg['pivot'], function (Blueprint $table) use ($cfg) {
                    $table->id();
                    $table->unsignedBigInteger($cfg['bap_fk']);
                    $table->unsignedBigInteger($cfg['bku_fk']);
                    $table->unsignedSmallInteger('urutan')->default(0);
                    $table->timestamps();

                    $table->foreign($cfg['bap_fk'], $cfg['bap_fk_name'])
                        ->references('id')
                        ->on($cfg['bap_table'])
                        ->cascadeOnDelete();
                    $table->foreign($cfg['bku_fk'], $cfg['bku_fk_name'])
                        ->references('id')
                        ->on($cfg['bku_table'])
                        ->cascadeOnDelete();

                    $table->unique($cfg['bku_fk'], $cfg['unique_name']);
                    $table->index([$cfg['bap_fk'], 'urutan'], $cfg['index_name']);
                });
            }

            $existingRows = DB::table($cfg['bap_table'])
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
                    $cfg['bap_fk'] => (int) $row->id,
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
