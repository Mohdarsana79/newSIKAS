<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel BKU pada seluruh 5 varian anggaran.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'buku_kas_umums',
        'kinerja_buku_kas_umums',
        'silpa_buku_kas_umums',
        'kinerja_silpa_buku_kas_umums',
        'bosda_buku_kas_umums',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'nomor_telepon')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->string('nomor_telepon', 25)->nullable()->after('alamat_toko');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'nomor_telepon')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('nomor_telepon');
            });
        }
    }
};
