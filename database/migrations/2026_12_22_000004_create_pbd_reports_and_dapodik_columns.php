<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbd_plans', function (Blueprint $table) {
            $table->string('dapodik_file_path')->nullable()->after('file_rapor_original_name');
            $table->string('dapodik_file_original_name')->nullable()->after('dapodik_file_path');
            $table->string('dapodik_downloaded_at', 64)->nullable()->after('dapodik_file_original_name');
            $table->json('dapodik_profile_json')->nullable()->after('dapodik_downloaded_at');
            $table->timestamp('dapodik_uploaded_at')->nullable()->after('dapodik_profile_json');
        });

        Schema::create('pbd_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pbd_plan_id')
                ->unique('pbd_reports_plan_unique')
                ->constrained('pbd_plans')
                ->cascadeOnDelete();
            $table->string('generation_mode', 20)->default('template');
            $table->unsignedSmallInteger('tahun_rkjm_mulai');
            $table->unsignedSmallInteger('tahun_rkjm_selesai');
            $table->string('tahun_ajaran_label', 80)->nullable();
            $table->string('nama_dinas_kabupaten', 255)->nullable();
            $table->string('pengawas_nama', 255)->nullable();
            $table->string('pengawas_nip', 60)->nullable();
            $table->string('kadis_nama', 255)->nullable();
            $table->string('kadis_nip', 60)->nullable();
            $table->json('sections_json')->nullable();
            $table->json('lampiran_config_json')->nullable();
            $table->json('ai_generated_sections')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pbd_reports');

        Schema::table('pbd_plans', function (Blueprint $table) {
            $table->dropColumn([
                'dapodik_file_path',
                'dapodik_file_original_name',
                'dapodik_downloaded_at',
                'dapodik_profile_json',
                'dapodik_uploaded_at',
            ]);
        });
    }
};
