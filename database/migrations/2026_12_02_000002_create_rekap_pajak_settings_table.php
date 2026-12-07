<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rekap_pajak_settings')) {
            return;
        }

        Schema::create('rekap_pajak_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('nonaktifkan_pajak_bkp_tunai')->default(false);
            $table->boolean('nonaktifkan_pajak_bkp_bank')->default(false);
            $table->boolean('sesuaikan_setor_pajak_tanggal_belanja')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rekap_pajak_settings');
    }
};
