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
        if (Schema::hasTable('rkas_pergeserans')) {
            return;
        }

        Schema::create('rkas_pergeserans', function (Blueprint $table) {
            $table->id();
            $table->string('variant', 32);
            $table->string('scope', 24);
            $table->unsignedBigInteger('penganggaran_id');
            $table->unsignedInteger('urutan')->default(1);
            $table->string('status', 20)->default('aktif');
            $table->json('baseline_totals');
            $table->json('final_totals')->nullable();
            $table->json('baseline_items');
            $table->json('changes_summary')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(
                ['variant', 'scope', 'penganggaran_id', 'status'],
                'rkas_pergeserans_lookup_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rkas_pergeserans');
    }
};
