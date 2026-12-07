<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pbd_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_rapor');
            $table->unsignedSmallInteger('tahun_perencanaan');
            $table->string('nama_satuan')->nullable();
            $table->string('npsn', 32)->nullable();
            $table->string('tanggal_update_rapor', 120)->nullable();
            $table->string('file_rapor_path')->nullable();
            $table->string('file_rapor_original_name')->nullable();
            $table->string('sumber_dana_acuan', 100)->default('BOSP Reguler');
            $table->decimal('target_pagu_anggaran', 15, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->json('ai_analysis_json')->nullable();
            $table->timestamp('ai_analyzed_at')->nullable();
            $table->date('tanggal_pengesahan')->nullable();
            $table->string('tempat_pengesahan')->nullable();
            $table->string('mengetahui_jabatan')->default('Ketua Komite Sekolah');
            $table->string('mengetahui_nama')->nullable();
            $table->string('mengesahkan_nama')->nullable();
            $table->string('mengesahkan_nip', 50)->nullable();
            $table->string('mengesahkan_jenis_nip', 20)->default('NIP');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tahun_rapor', 'tahun_perencanaan'], 'pbd_plans_tahun_unique');
        });

        Schema::create('pbd_rapor_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pbd_plan_id')->constrained('pbd_plans')->cascadeOnDelete();
            $table->string('kode_indikator', 40)->nullable();
            $table->string('parent_kode', 40)->nullable();
            $table->string('dimensi', 10)->nullable();
            $table->boolean('is_parent')->default(false);
            $table->text('nama_indikator');
            $table->text('deskripsi_indikator')->nullable();
            $table->string('capaian_label')->nullable();
            $table->string('capaian_level', 20)->default('tidak_tersedia');
            $table->string('skor_sekarang', 120)->nullable();
            $table->decimal('skor_sekarang_numeric', 8, 2)->nullable();
            $table->text('definisi_capaian')->nullable();
            $table->string('perubahan_skor_label')->nullable();
            $table->string('perubahan_arah', 20)->default('tidak_tersedia');
            $table->string('skor_tahun_lalu', 120)->nullable();
            $table->string('peringkat_kab_kota')->nullable();
            $table->string('peringkat_nasional')->nullable();
            $table->string('sumber_data')->nullable();
            $table->unsignedInteger('urutan')->default(0);
            $table->timestamps();

            $table->index(['pbd_plan_id', 'capaian_level'], 'pbd_ind_plan_level_idx');
            $table->index(['pbd_plan_id', 'dimensi'], 'pbd_ind_plan_dimensi_idx');
            $table->index(['pbd_plan_id', 'urutan'], 'pbd_ind_plan_urutan_idx');
        });

        Schema::create('pbd_rapor_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pbd_plan_id')->constrained('pbd_plans')->cascadeOnDelete();
            $table->string('sumber_sheet', 20);
            $table->unsignedInteger('no_urut')->default(0);
            $table->string('identifikasi_kode', 40)->nullable();
            $table->string('identifikasi_nama');
            $table->string('capaian_label')->nullable();
            $table->string('capaian_level', 20)->default('tidak_tersedia');
            $table->string('skor', 120)->nullable();
            $table->string('akar_masalah_l1')->nullable();
            $table->string('akar_masalah_l2')->nullable();
            $table->text('kegiatan_benahi');
            $table->text('inspirasi_kegiatan_benahi')->nullable();
            $table->text('tautan_referensi')->nullable();
            $table->text('kegiatan_arkas_raw')->nullable();
            $table->json('kegiatan_arkas_list')->nullable();
            $table->timestamps();

            $table->index(['pbd_plan_id', 'sumber_sheet'], 'pbd_rec_plan_sheet_idx');
            $table->index(['pbd_plan_id', 'capaian_level'], 'pbd_rec_plan_level_idx');
        });

        Schema::create('pbd_rkjp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pbd_plan_id')->constrained('pbd_plans')->cascadeOnDelete();
            $table->foreignId('recommendation_id')->nullable()->constrained('pbd_rapor_recommendations')->nullOnDelete();
            $table->string('kode_indikator', 40)->nullable();
            $table->string('capaian_level', 20)->nullable();
            $table->text('identifikasi');
            $table->text('akar_masalah');
            $table->text('kegiatan_benahi');
            $table->text('penjelasan_implementasi');
            $table->boolean('butuh_biaya')->default(false);
            $table->string('sumber_input', 20)->default('manual');
            $table->unsignedInteger('urutan')->default(0);
            $table->timestamps();

            $table->index(['pbd_plan_id', 'butuh_biaya'], 'pbd_rkjp_plan_biaya_idx');
            $table->index(['pbd_plan_id', 'urutan'], 'pbd_rkjp_plan_urutan_idx');
            $table->index('recommendation_id', 'pbd_rkjp_rec_idx');
        });

        Schema::create('pbd_arkas_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pbd_plan_id')->constrained('pbd_plans')->cascadeOnDelete();
            $table->foreignId('rkjp_item_id')->nullable()->constrained('pbd_rkjp_items')->nullOnDelete();
            $table->text('kegiatan_benahi');
            $table->text('penjelasan_implementasi');
            $table->text('kegiatan_arkas');
            $table->string('kode_kegiatan_ref', 50)->nullable();
            $table->text('uraian_kegiatan_arkas');
            $table->string('bulan_dianggarkan', 120);
            $table->decimal('jumlah', 12, 2)->default(1);
            $table->string('satuan', 80);
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('sumber_input', 20)->default('manual');
            $table->unsignedInteger('urutan')->default(0);
            $table->timestamps();

            $table->index(['pbd_plan_id', 'urutan'], 'pbd_arkas_plan_urutan_idx');
            $table->index('rkjp_item_id', 'pbd_arkas_rkjp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pbd_arkas_items');
        Schema::dropIfExists('pbd_rkjp_items');
        Schema::dropIfExists('pbd_rapor_recommendations');
        Schema::dropIfExists('pbd_rapor_indicators');
        Schema::dropIfExists('pbd_plans');
    }
};
