<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const BKU_TABLES = [
        'buku_kas_umums',
        'kinerja_buku_kas_umums',
        'silpa_buku_kas_umums',
        'kinerja_silpa_buku_kas_umums',
        'bosda_buku_kas_umums',
    ];

    public function up(): void
    {
        foreach (self::BKU_TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $hasTanggal = Schema::hasColumn($tableName, 'tanggal_lapor_pajak_daerah');
            $hasNomorBukti = Schema::hasColumn($tableName, 'nomor_bukti_lapor_pajak_daerah');

            if (! $hasTanggal || ! $hasNomorBukti) {
                Schema::table($tableName, function (Blueprint $table) use ($hasTanggal, $hasNomorBukti) {
                    if (! $hasTanggal) {
                        $table->date('tanggal_lapor_pajak_daerah')->nullable();
                    }
                    if (! $hasNomorBukti) {
                        $table->string('nomor_bukti_lapor_pajak_daerah', 100)->nullable();
                    }
                });
            }

            // Backfill transaksi lama yang memiliki pajak daerah dan sudah memiliki NTPN agar saldo historis tetap konsisten
            DB::table($tableName)
                ->where('total_pajak_daerah', '>', 0)
                ->whereNotNull('ntpn')
                ->whereRaw("TRIM(COALESCE(ntpn, '')) != ''")
                ->whereNull('nomor_bukti_lapor_pajak_daerah')
                ->update([
                    'tanggal_lapor_pajak_daerah' => DB::raw('COALESCE(tanggal_lapor, tanggal_transaksi)'),
                    'nomor_bukti_lapor_pajak_daerah' => DB::raw('ntpn'),
                ]);
        }
    }

    public function down(): void
    {
        foreach (self::BKU_TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $columnsToDrop = array_values(array_filter([
                Schema::hasColumn($tableName, 'tanggal_lapor_pajak_daerah') ? 'tanggal_lapor_pajak_daerah' : null,
                Schema::hasColumn($tableName, 'nomor_bukti_lapor_pajak_daerah') ? 'nomor_bukti_lapor_pajak_daerah' : null,
            ]));

            if ($columnsToDrop !== []) {
                Schema::table($tableName, function (Blueprint $table) use ($columnsToDrop) {
                    $table->dropColumn($columnsToDrop);
                });
            }
        }
    }
};
