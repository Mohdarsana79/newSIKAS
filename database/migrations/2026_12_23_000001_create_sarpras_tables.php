<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sarpras_ruangans', function (Blueprint $table) {
            $table->id();
            $table->string('kode_ruangan', 40)->unique();
            $table->string('nama_ruangan', 160)->index();
            $table->string('jenis_ruangan', 40)->default('lainnya');
            $table->string('gedung', 80)->nullable();
            $table->string('lantai', 20)->nullable();
            $table->decimal('panjang_m', 8, 2)->nullable();
            $table->decimal('lebar_m', 8, 2)->nullable();
            $table->decimal('luas_m2', 10, 2)->nullable();
            $table->string('kondisi_ruangan', 25)->default('baik');
            $table->foreignId('penanggung_jawab_ptk_id')->nullable()->constrained('ref_ptks')->nullOnDelete();
            $table->string('penanggung_jawab_nama', 160)->nullable();
            $table->string('penanggung_jawab_nip', 50)->nullable();
            $table->string('dapodik_signature', 64)->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sarpras_barangs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ruangan_id')->nullable()->constrained('sarpras_ruangans')->nullOnDelete();
            $table->string('kode_barang', 60)->index();
            $table->string('kategori_kib', 25)->default('kib_b')->index();
            $table->string('tracking_mode', 15)->default('batch');
            $table->unsignedInteger('register_awal')->default(1);
            $table->unsignedInteger('register_akhir')->default(1);
            $table->string('nama_barang', 255)->index();
            $table->string('merk_model', 160)->nullable();
            $table->string('no_seri_pabrik', 120)->nullable();
            $table->string('ukuran', 100)->nullable();
            $table->string('bahan', 100)->nullable();
            $table->unsignedSmallInteger('tahun_perolehan')->index();
            $table->string('asal_perolehan', 40)->default('bosp_reguler')->index();
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->decimal('total_harga', 15, 2)->default(0);
            $table->unsignedInteger('jumlah_total')->default(1);
            $table->unsignedInteger('jumlah_baik')->default(1);
            $table->unsignedInteger('jumlah_rusak_ringan')->default(0);
            $table->unsignedInteger('jumlah_rusak_berat')->default(0);
            $table->string('status_aset', 25)->default('aktif')->index();
            $table->string('qr_token', 32)->unique();
            $table->string('foto_path', 255)->nullable();
            $table->string('source_type', 20)->default('manual')->index();
            $table->string('source_variant', 25)->nullable()->index();
            $table->unsignedBigInteger('source_bku_id')->nullable()->index();
            $table->unsignedBigInteger('source_bku_detail_id')->nullable()->index();
            $table->string('no_bukti_perolehan', 120)->nullable();
            $table->string('dapodik_signature', 64)->nullable()->index();
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['source_variant', 'source_bku_detail_id'], 'sarpras_barangs_source_bku_idx');
            $table->index(['kode_barang', 'tahun_perolehan', 'register_akhir'], 'sarpras_barangs_register_idx');
        });

        Schema::create('sarpras_mutasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_id')->constrained('sarpras_barangs')->cascadeOnDelete();
            $table->foreignId('barang_tujuan_id')->nullable()->constrained('sarpras_barangs')->nullOnDelete();
            $table->string('jenis_mutasi', 30)->index();
            $table->date('tanggal_mutasi')->index();
            $table->foreignId('dari_ruangan_id')->nullable()->constrained('sarpras_ruangans')->nullOnDelete();
            $table->foreignId('ke_ruangan_id')->nullable()->constrained('sarpras_ruangans')->nullOnDelete();
            $table->unsignedInteger('jumlah_diproses')->default(1);
            $table->string('kondisi_sebelum', 120)->nullable();
            $table->string('kondisi_sesudah', 120)->nullable();
            $table->decimal('biaya_perbaikan', 15, 2)->nullable();
            $table->string('no_dokumen', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sarpras_kebutuhans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun_rencana')->index();
            $table->foreignId('ruangan_id')->nullable()->constrained('sarpras_ruangans')->nullOnDelete();
            $table->foreignId('barang_referensi_id')->nullable()->constrained('sarpras_barangs')->nullOnDelete();
            $table->string('jenis_kebutuhan', 30)->index();
            $table->string('kategori_kib', 25)->default('kib_b');
            $table->string('nama_kebutuhan', 255);
            $table->text('spesifikasi')->nullable();
            $table->decimal('volume', 10, 2)->default(1);
            $table->string('satuan', 50)->default('unit');
            $table->decimal('estimasi_harga_satuan', 15, 2)->default(0);
            $table->decimal('estimasi_total', 15, 2)->default(0);
            $table->string('id_barang_ssh', 80)->nullable();
            $table->string('kode_rekening_ref', 60)->nullable();
            $table->string('sumber_dana_rencana', 50)->default('BOSP Reguler');
            $table->string('prioritas', 15)->default('sedang')->index();
            $table->text('alasan_kebutuhan')->nullable();
            $table->string('foto_kondisi_path', 255)->nullable();
            $table->string('status', 25)->default('usulan')->index();
            $table->foreignId('pbd_plan_id')->nullable()->constrained('pbd_plans')->nullOnDelete();
            $table->foreignId('pbd_arkas_item_id')->nullable()->constrained('pbd_arkas_items')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sarpras_kebutuhans');
        Schema::dropIfExists('sarpras_mutasis');
        Schema::dropIfExists('sarpras_barangs');
        Schema::dropIfExists('sarpras_ruangans');
    }
};
