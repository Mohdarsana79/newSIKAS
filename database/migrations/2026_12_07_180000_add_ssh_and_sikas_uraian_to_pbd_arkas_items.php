<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbd_arkas_items', function (Blueprint $table) {
            $table->string('kode_rekening_ref', 60)->nullable()->after('uraian_kegiatan_arkas');
            $table->string('id_barang_ssh', 120)->nullable()->after('kode_rekening_ref');
            $table->text('uraian_sikas')->nullable()->after('id_barang_ssh');
        });
    }

    public function down(): void
    {
        Schema::table('pbd_arkas_items', function (Blueprint $table) {
            $table->dropColumn(['kode_rekening_ref', 'id_barang_ssh', 'uraian_sikas']);
        });
    }
};
