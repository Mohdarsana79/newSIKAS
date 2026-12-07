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
        if (! Schema::hasTable('laporan_penutupan_kas_settings')) {
            Schema::create('laporan_penutupan_kas_settings', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 32)->default('reguler');
                $table->unsignedBigInteger('penganggaran_id');
                $table->string('bulan', 20);
                $table->string('nomor_surat', 120)->nullable();
                $table->timestamps();

                $table->unique(
                    ['variant', 'penganggaran_id', 'bulan'],
                    'lpkb_settings_variant_penganggaran_bulan_unique'
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('laporan_penutupan_kas_settings');
    }
};
