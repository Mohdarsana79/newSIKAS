<?php

use App\Models\PbdRaporIndicator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'pbd_rapor_indicators',
        'pbd_rapor_recommendations',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)
                ->where('capaian_level', PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA)
                ->whereRaw("LOWER(COALESCE(capaian_label, '')) LIKE ?", ['%belum memadai%'])
                ->update(['capaian_level' => PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)
                ->where('capaian_level', PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI)
                ->whereRaw("LOWER(COALESCE(capaian_label, '')) LIKE ?", ['%belum memadai%'])
                ->update(['capaian_level' => PbdRaporIndicator::CAPAIAN_TIDAK_TERSEDIA]);
        }
    }
};
