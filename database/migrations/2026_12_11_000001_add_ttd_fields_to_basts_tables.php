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
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'pihak_kedua_nip')) {
                    $table->string('pihak_kedua_nip', 100)->nullable()->after('pihak_kedua_nama');
                }
                if (! Schema::hasColumn($tableName, 'kosongkan_ttd_pdf')) {
                    $table->boolean('kosongkan_ttd_pdf')->default(false)->after('kosongkan_tanggal_pdf');
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $colsToDrop = [];
                if (Schema::hasColumn($tableName, 'pihak_kedua_nip')) {
                    $colsToDrop[] = 'pihak_kedua_nip';
                }
                if (Schema::hasColumn($tableName, 'kosongkan_ttd_pdf')) {
                    $colsToDrop[] = 'kosongkan_ttd_pdf';
                }
                if ($colsToDrop !== []) {
                    $table->dropColumn($colsToDrop);
                }
            });
        }
    }
};
