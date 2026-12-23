<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Variant configurations for Surat Pesanan <-> BKU pivot tables.
     *
     * @var array<int, array{
     *     pivot: string,
     *     sp_table: string,
     *     sp_fk: string,
     *     bku_table: string,
     *     bku_fk: string,
     *     sp_fk_name: string,
     *     bku_fk_name: string,
     *     unique_name: string,
     *     index_name: string
     * }>
     */
    private array $configs = [
        [
            'pivot' => 'surat_pesanan_buku_kas_umums',
            'sp_table' => 'surat_pesanans',
            'sp_fk' => 'surat_pesanan_id',
            'bku_table' => 'buku_kas_umums',
            'bku_fk' => 'buku_kas_umum_id',
            'sp_fk_name' => 'sp_bku_sp_fk',
            'bku_fk_name' => 'sp_bku_bku_fk',
            'unique_name' => 'sp_bku_bku_uq',
            'index_name' => 'sp_bku_sp_ord_idx',
        ],
        [
            'pivot' => 'kinerja_surat_pesanan_buku_kas_umums',
            'sp_table' => 'kinerja_surat_pesanans',
            'sp_fk' => 'kinerja_surat_pesanan_id',
            'bku_table' => 'kinerja_buku_kas_umums',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'sp_fk_name' => 'kin_sp_bku_sp_fk',
            'bku_fk_name' => 'kin_sp_bku_bku_fk',
            'unique_name' => 'kin_sp_bku_bku_uq',
            'index_name' => 'kin_sp_bku_sp_ord_idx',
        ],
        [
            'pivot' => 'silpa_surat_pesanan_buku_kas_umums',
            'sp_table' => 'silpa_surat_pesanans',
            'sp_fk' => 'silpa_surat_pesanan_id',
            'bku_table' => 'silpa_buku_kas_umums',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'sp_fk_name' => 'silpa_sp_bku_sp_fk',
            'bku_fk_name' => 'silpa_sp_bku_bku_fk',
            'unique_name' => 'silpa_sp_bku_bku_uq',
            'index_name' => 'silpa_sp_bku_sp_ord_idx',
        ],
        [
            'pivot' => 'kinerja_silpa_surat_pesanan_buku_kas_umums',
            'sp_table' => 'kinerja_silpa_surat_pesanans',
            'sp_fk' => 'kinerja_silpa_surat_pesanan_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'sp_fk_name' => 'ks_sp_bku_sp_fk',
            'bku_fk_name' => 'ks_sp_bku_bku_fk',
            'unique_name' => 'ks_sp_bku_bku_uq',
            'index_name' => 'ks_sp_bku_sp_ord_idx',
        ],
        [
            'pivot' => 'bosda_surat_pesanan_buku_kas_umums',
            'sp_table' => 'bosda_surat_pesanans',
            'sp_fk' => 'bosda_surat_pesanan_id',
            'bku_table' => 'bosda_buku_kas_umums',
            'bku_fk' => 'bosda_buku_kas_umum_id',
            'sp_fk_name' => 'bosda_sp_bku_sp_fk',
            'bku_fk_name' => 'bosda_sp_bku_bku_fk',
            'unique_name' => 'bosda_sp_bku_bku_uq',
            'index_name' => 'bosda_sp_bku_sp_ord_idx',
        ],
    ];

    public function up(): void
    {
        foreach ($this->configs as $cfg) {
            if (! Schema::hasTable($cfg['sp_table']) || ! Schema::hasTable($cfg['bku_table'])) {
                continue;
            }

            if (! Schema::hasTable($cfg['pivot'])) {
                Schema::create($cfg['pivot'], function (Blueprint $table) use ($cfg) {
                    $table->id();
                    $table->unsignedBigInteger($cfg['sp_fk']);
                    $table->unsignedBigInteger($cfg['bku_fk']);
                    $table->unsignedSmallInteger('urutan')->default(0);
                    $table->timestamps();

                    $table->foreign($cfg['sp_fk'], $cfg['sp_fk_name'])
                        ->references('id')
                        ->on($cfg['sp_table'])
                        ->cascadeOnDelete();
                    $table->foreign($cfg['bku_fk'], $cfg['bku_fk_name'])
                        ->references('id')
                        ->on($cfg['bku_table'])
                        ->cascadeOnDelete();

                    $table->unique($cfg['bku_fk'], $cfg['unique_name']);
                    $table->index([$cfg['sp_fk'], 'urutan'], $cfg['index_name']);
                });
            }

            $existingRows = DB::table($cfg['sp_table'])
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
                    $cfg['sp_fk'] => (int) $row->id,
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
