<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables across all 5 budget variants storing BAST records.
     *
     * @var string[]
     */
    private array $tables = [
        'basts',
        'kinerja_basts',
        'silpa_basts',
        'kinerja_silpa_basts',
        'bosda_basts',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'kosongkan_tanggal_pdf')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('kosongkan_tanggal_pdf')->default(false)->after('tanggal_bast');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'kosongkan_tanggal_pdf')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('kosongkan_tanggal_pdf');
            });
        }
    }
};
