<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('sekolahs', 'kop_border_upload')) {
            Schema::table('sekolahs', function (Blueprint $table) {
                $table->string('kop_border_upload', 20)->default('none')->after('kop_border');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('sekolahs', 'kop_border_upload')) {
            Schema::table('sekolahs', function (Blueprint $table) {
                $table->dropColumn('kop_border_upload');
            });
        }
    }
};
