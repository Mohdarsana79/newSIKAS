<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pelengkap_print_settings')) {
            return;
        }

        Schema::create('pelengkap_print_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('kwitansi_show_toko_penerima')->default(false);
            $table->boolean('tanda_terima_show_toko_penerima')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pelengkap_print_settings');
    }
};
