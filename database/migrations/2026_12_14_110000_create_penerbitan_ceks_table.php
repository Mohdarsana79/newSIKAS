<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PENGANGGARAN_TABLES = [
        'penganggarans',
        'kinerja_penganggarans',
        'silpa_penganggarans',
        'kinerja_silpa_penganggarans',
        'bosda_penganggarans',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::PENGANGGARAN_TABLES as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'is_penerbitan_cek')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->boolean('is_penerbitan_cek')->default(false);
                });
            }
        }

        if (! Schema::hasTable('penerbitan_ceks')) {
            Schema::create('penerbitan_ceks', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 32)->default('reguler');
                $table->unsignedBigInteger('penganggaran_id');
                $table->date('tanggal');
                $table->string('keterangan');
                $table->decimal('mutasi_debit', 15, 2)->default(0);
                $table->decimal('mutasi_kredit', 15, 2)->default(0);
                $table->timestamps();

                $table->index(
                    ['variant', 'penganggaran_id', 'tanggal'],
                    'penerbitan_ceks_variant_penganggaran_tanggal_idx'
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('penerbitan_ceks')) {
            Schema::dropIfExists('penerbitan_ceks');
        }

        foreach (self::PENGANGGARAN_TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'is_penerbitan_cek')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('is_penerbitan_cek');
                });
            }
        }
    }
};
