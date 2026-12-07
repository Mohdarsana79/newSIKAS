<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rekening_korans')) {
            Schema::create('rekening_korans', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 30)->default('reguler');
                $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->nullOnDelete();
                $table->integer('tahun_anggaran');

                // Header Bank & Nasabah
                $table->string('nama_bank')->nullable();
                $table->string('kantor_cabang')->nullable();
                $table->text('alamat_bank')->nullable();
                $table->string('logo_bank_path')->nullable();
                $table->string('nama_nasabah')->nullable();
                $table->text('alamat_nasabah')->nullable();

                // Informasi Rekening & Periode
                $table->string('nomor_rekening')->nullable();
                $table->string('mata_uang')->default('IDR - INDONESIAN RUPIAH');
                $table->string('npwp')->nullable();
                $table->date('periode_awal')->nullable();
                $table->date('periode_akhir')->nullable();

                // Saldo & Mutasi
                $table->decimal('saldo_awal', 18, 2)->default(0);
                $table->decimal('total_mutasi_debet', 18, 2)->default(0);
                $table->decimal('total_mutasi_kredit', 18, 2)->default(0);
                $table->decimal('saldo_akhir', 18, 2)->default(0);
                $table->string('saldo_akhir_dk', 4)->default('K');
                $table->json('mutasi_items')->nullable();

                // Footer & Tanda Tangan
                $table->string('kota_cetak')->nullable();
                $table->date('tanggal_cetak')->nullable();
                $table->string('nama_penandatangan')->nullable();
                $table->string('jabatan_penandatangan')->nullable();

                $table->json('custom_variables')->nullable();
                $table->timestamps();

                $table->index(['variant', 'tahun_anggaran'], 'rekening_korans_variant_tahun_idx');
            });
        }

        if (! Schema::hasTable('rekening_koran_arsips')) {
            Schema::create('rekening_koran_arsips', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 30)->default('reguler');
                $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->nullOnDelete();
                $table->integer('tahun_anggaran');

                $table->string('judul');
                $table->string('nama_bank')->nullable();
                $table->string('nomor_rekening')->nullable();
                $table->date('periode_awal')->nullable();
                $table->date('periode_akhir')->nullable();
                $table->text('keterangan')->nullable();

                $table->string('file_path');
                $table->string('original_filename');
                $table->string('mime_type', 100);
                $table->string('file_kind', 20)->default('pdf');
                $table->unsignedBigInteger('file_size')->default(0);
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

                $table->timestamps();

                $table->index(['variant', 'tahun_anggaran'], 'rekening_koran_arsips_variant_tahun_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rekening_koran_arsips');
        Schema::dropIfExists('rekening_korans');
    }
};
