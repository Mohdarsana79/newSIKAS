<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> */
    private const TABLES = [
        'penganggarans',
        'kinerja_penganggarans',
        'silpa_penganggarans',
        'kinerja_silpa_penganggarans',
        'bosda_penganggarans',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'jenis_nip_kepala_sekolah')) {
                    $table->string('jenis_nip_kepala_sekolah', 10)->default('NIP')->after('nip_kepala_sekolah');
                }
                if (! Schema::hasColumn($tableName, 'jenis_nip_bendahara')) {
                    $table->string('jenis_nip_bendahara', 10)->default('NIP')->after('nip_bendahara');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $cols = [];
                if (Schema::hasColumn($tableName, 'jenis_nip_kepala_sekolah')) {
                    $cols[] = 'jenis_nip_kepala_sekolah';
                }
                if (Schema::hasColumn($tableName, 'jenis_nip_bendahara')) {
                    $cols[] = 'jenis_nip_bendahara';
                }
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
