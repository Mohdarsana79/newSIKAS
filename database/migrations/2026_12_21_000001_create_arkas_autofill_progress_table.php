<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arkas_autofill_progress', function (Blueprint $table) {
            $table->id();
            $table->string('variant', 32);
            $table->unsignedBigInteger('penganggaran_id');
            $table->string('mode', 20);
            // Gunakan 0 (bukan NULL) agar unique index deterministik di PostgreSQL dan SQLite.
            $table->unsignedBigInteger('pergeseran_id')->default(0);
            $table->string('item_key', 64);
            $table->string('item_fingerprint', 64);
            $table->string('status', 16);
            $table->string('device_name', 120)->nullable();
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['variant', 'penganggaran_id', 'mode', 'pergeseran_id', 'item_key'],
                'arkas_autofill_progress_unique'
            );
            $table->index(
                ['variant', 'penganggaran_id', 'mode', 'pergeseran_id'],
                'arkas_autofill_progress_scope_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arkas_autofill_progress');
    }
};
