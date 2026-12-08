<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const TABLES = [
        'penerimaan_danas',
        'kinerja_penerimaan_danas',
        'silpa_penerimaan_danas',
        'kinerja_silpa_penerimaan_danas',
        'bosda_penerimaan_danas',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'is_dana_lainnya')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->boolean('is_dana_lainnya')->default(false)->after('sumber_dana');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'is_dana_lainnya')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('is_dana_lainnya');
                });
            }
        }
    }
};
