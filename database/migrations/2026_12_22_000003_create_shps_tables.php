<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<int, array{
     *     table: string,
     *     pivot: string,
     *     penganggaran_fk: string,
     *     penganggaran_table: string,
     *     bku_fk: string,
     *     bku_table: string,
     *     shp_fk: string,
     *     sekolah_fk_name: string,
     *     peng_fk_name: string,
     *     bku_fk_name: string,
     *     peng_bku_idx_name: string,
     *     pivot_shp_fk_name: string,
     *     pivot_bku_fk_name: string,
     *     pivot_unique_name: string,
     *     pivot_index_name: string
     * }>
     */
    private array $variantTables = [
        [
            'table' => 'shps',
            'pivot' => 'shp_buku_kas_umums',
            'penganggaran_fk' => 'penganggaran_id',
            'penganggaran_table' => 'penganggarans',
            'bku_fk' => 'buku_kas_umum_id',
            'bku_table' => 'buku_kas_umums',
            'shp_fk' => 'shp_id',
            'sekolah_fk_name' => 'shp_sekolah_fk',
            'peng_fk_name' => 'shp_peng_fk',
            'bku_fk_name' => 'shp_bku_fk',
            'peng_bku_idx_name' => 'shp_peng_bku_idx',
            'pivot_shp_fk_name' => 'shp_bku_shp_fk',
            'pivot_bku_fk_name' => 'shp_bku_bku_fk',
            'pivot_unique_name' => 'shp_bku_bku_uq',
            'pivot_index_name' => 'shp_bku_shp_ord_idx',
        ],
        [
            'table' => 'kinerja_shps',
            'pivot' => 'kinerja_shp_buku_kas_umums',
            'penganggaran_fk' => 'kinerja_penganggaran_id',
            'penganggaran_table' => 'kinerja_penganggarans',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'bku_table' => 'kinerja_buku_kas_umums',
            'shp_fk' => 'kinerja_shp_id',
            'sekolah_fk_name' => 'kin_shp_sekolah_fk',
            'peng_fk_name' => 'kin_shp_peng_fk',
            'bku_fk_name' => 'kin_shp_bku_fk',
            'peng_bku_idx_name' => 'kin_shp_peng_bku_idx',
            'pivot_shp_fk_name' => 'kin_shp_bku_shp_fk',
            'pivot_bku_fk_name' => 'kin_shp_bku_bku_fk',
            'pivot_unique_name' => 'kin_shp_bku_bku_uq',
            'pivot_index_name' => 'kin_shp_bku_shp_ord_idx',
        ],
        [
            'table' => 'silpa_shps',
            'pivot' => 'silpa_shp_buku_kas_umums',
            'penganggaran_fk' => 'silpa_penganggaran_id',
            'penganggaran_table' => 'silpa_penganggarans',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'bku_table' => 'silpa_buku_kas_umums',
            'shp_fk' => 'silpa_shp_id',
            'sekolah_fk_name' => 'silpa_shp_sekolah_fk',
            'peng_fk_name' => 'silpa_shp_peng_fk',
            'bku_fk_name' => 'silpa_shp_bku_fk',
            'peng_bku_idx_name' => 'silpa_shp_peng_bku_idx',
            'pivot_shp_fk_name' => 'silpa_shp_bku_shp_fk',
            'pivot_bku_fk_name' => 'silpa_shp_bku_bku_fk',
            'pivot_unique_name' => 'silpa_shp_bku_bku_uq',
            'pivot_index_name' => 'silpa_shp_bku_shp_ord_idx',
        ],
        [
            'table' => 'kinerja_silpa_shps',
            'pivot' => 'kinerja_silpa_shp_buku_kas_umums',
            'penganggaran_fk' => 'kinerja_silpa_penganggaran_id',
            'penganggaran_table' => 'kinerja_silpa_penganggarans',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
            'shp_fk' => 'kinerja_silpa_shp_id',
            'sekolah_fk_name' => 'ks_shp_sekolah_fk',
            'peng_fk_name' => 'ks_shp_peng_fk',
            'bku_fk_name' => 'ks_shp_bku_fk',
            'peng_bku_idx_name' => 'ks_shp_peng_bku_idx',
            'pivot_shp_fk_name' => 'ks_shp_bku_shp_fk',
            'pivot_bku_fk_name' => 'ks_shp_bku_bku_fk',
            'pivot_unique_name' => 'ks_shp_bku_bku_uq',
            'pivot_index_name' => 'ks_shp_bku_shp_ord_idx',
        ],
        [
            'table' => 'bosda_shps',
            'pivot' => 'bosda_shp_buku_kas_umums',
            'penganggaran_fk' => 'bosda_penganggaran_id',
            'penganggaran_table' => 'bosda_penganggarans',
            'bku_fk' => 'bosda_buku_kas_umum_id',
            'bku_table' => 'bosda_buku_kas_umums',
            'shp_fk' => 'bosda_shp_id',
            'sekolah_fk_name' => 'bosda_shp_sekolah_fk',
            'peng_fk_name' => 'bosda_shp_peng_fk',
            'bku_fk_name' => 'bosda_shp_bku_fk',
            'peng_bku_idx_name' => 'bosda_shp_peng_bku_idx',
            'pivot_shp_fk_name' => 'bosda_shp_bku_shp_fk',
            'pivot_bku_fk_name' => 'bosda_shp_bku_bku_fk',
            'pivot_unique_name' => 'bosda_shp_bku_bku_uq',
            'pivot_index_name' => 'bosda_shp_bku_shp_ord_idx',
        ],
    ];

    public function up(): void
    {
        foreach ($this->variantTables as $cfg) {
            if (! Schema::hasTable($cfg['penganggaran_table']) || ! Schema::hasTable($cfg['bku_table'])) {
                continue;
            }

            if (! Schema::hasTable($cfg['table'])) {
                Schema::create($cfg['table'], function (Blueprint $table) use ($cfg) {
                    $table->id();
                    $table->unsignedBigInteger('sekolah_id')->nullable();
                    $table->unsignedBigInteger($cfg['penganggaran_fk']);
                    $table->unsignedBigInteger($cfg['bku_fk']);

                    $table->string('nomor_shp')->nullable();
                    $table->date('tanggal_shp')->nullable();

                    // Referensi Surat Pemesanan
                    $table->string('nomor_sp')->nullable();
                    $table->date('tanggal_sp')->nullable();
                    $table->text('nama_pekerjaan')->nullable();
                    $table->string('alokasi_anggaran')->nullable();

                    // Pemeriksa / PIHAK KEDUA (Kepala Sekolah / Satuan Pendidikan)
                    $table->string('pemeriksa_nama')->nullable();
                    $table->string('pemeriksa_nip')->nullable();
                    $table->string('pemeriksa_jabatan')->nullable();
                    $table->string('nama_satuan_pendidikan')->nullable();
                    $table->text('pemeriksa_alamat')->nullable();
                    $table->string('pemeriksa_telepon')->nullable();

                    // PIHAK PERTAMA (Penyedia / Toko)
                    $table->string('pihak_pertama_nama')->nullable();
                    $table->string('pihak_pertama_jabatan')->nullable();
                    $table->string('pihak_pertama_instansi')->nullable();

                    // Rincian Barang / Jasa & Variabel Kustom
                    $table->json('rincian_items')->nullable();
                    $table->json('custom_variables')->nullable();

                    $table->timestamps();

                    $table->foreign('sekolah_id', $cfg['sekolah_fk_name'])
                        ->references('id')
                        ->on('sekolahs')
                        ->nullOnDelete();
                    $table->foreign($cfg['penganggaran_fk'], $cfg['peng_fk_name'])
                        ->references('id')
                        ->on($cfg['penganggaran_table'])
                        ->cascadeOnDelete();
                    $table->foreign($cfg['bku_fk'], $cfg['bku_fk_name'])
                        ->references('id')
                        ->on($cfg['bku_table'])
                        ->cascadeOnDelete();

                    $table->index([$cfg['penganggaran_fk'], $cfg['bku_fk']], $cfg['peng_bku_idx_name']);
                });
            }

            if (! Schema::hasTable($cfg['pivot'])) {
                Schema::create($cfg['pivot'], function (Blueprint $table) use ($cfg) {
                    $table->id();
                    $table->unsignedBigInteger($cfg['shp_fk']);
                    $table->unsignedBigInteger($cfg['bku_fk']);
                    $table->unsignedSmallInteger('urutan')->default(0);
                    $table->timestamps();

                    $table->foreign($cfg['shp_fk'], $cfg['pivot_shp_fk_name'])
                        ->references('id')
                        ->on($cfg['table'])
                        ->cascadeOnDelete();
                    $table->foreign($cfg['bku_fk'], $cfg['pivot_bku_fk_name'])
                        ->references('id')
                        ->on($cfg['bku_table'])
                        ->cascadeOnDelete();

                    $table->unique($cfg['bku_fk'], $cfg['pivot_unique_name']);
                    $table->index([$cfg['shp_fk'], 'urutan'], $cfg['pivot_index_name']);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->variantTables) as $cfg) {
            Schema::dropIfExists($cfg['pivot']);
            Schema::dropIfExists($cfg['table']);
        }
    }
};
