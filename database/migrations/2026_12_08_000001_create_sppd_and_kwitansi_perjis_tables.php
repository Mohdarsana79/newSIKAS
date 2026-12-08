<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sppds')) {
            Schema::create('sppds', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 32)->default('reguler');
                $table->unsignedSmallInteger('tahun_anggaran');
                $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->nullOnDelete();
                $table->unsignedBigInteger('penganggaran_id')->nullable();
                $table->unsignedBigInteger('buku_kas_umum_id')->nullable();

                // Header Surat
                $table->string('lembar_ke', 60)->nullable();
                $table->string('kode_no', 100)->nullable();
                $table->string('nomor_sppd', 120);

                // Poin 1: Pejabat Pembuat Komitmen (PPK)
                $table->string('ppk_jabatan', 160)->default('Pejabat Pembuat Komitmen (PPK)');
                $table->string('ppk_nama', 160);
                $table->string('ppk_nip', 60)->nullable();

                // Poin 2-3: Pegawai yang melaksanakan perjalanan dinas
                $table->string('pegawai_nama', 160);
                $table->string('pegawai_nip', 60)->nullable();
                $table->string('pegawai_pangkat_golongan', 120)->nullable();
                $table->string('pegawai_jabatan', 160)->nullable();
                $table->string('tingkat_biaya', 60)->nullable();

                // Poin 4-7: Maksud, Angkutan, Tempat, Tanggal & Lama Dinas
                $table->text('maksud_perjalanan');
                $table->string('alat_angkutan', 160)->nullable();
                $table->string('tempat_berangkat', 160);
                $table->string('tempat_tujuan', 255);
                $table->date('tanggal_berangkat');
                $table->date('tanggal_kembali');
                $table->unsignedSmallInteger('lama_perjalanan')->default(1);

                // Poin 8: Pengikut
                $table->json('pengikut')->nullable();

                // Poin 9-10: Pembebanan Anggaran & Keterangan Lain
                $table->string('instansi_pembebanan', 200)->nullable();
                $table->string('akun_mak', 160)->nullable();
                $table->text('keterangan_lain')->nullable();

                // Penutup & Visum (Halaman 2)
                $table->string('dikeluarkan_di', 120)->nullable();
                $table->date('tanggal_dikeluarkan')->nullable();
                $table->string('visum_berangkat_jabatan', 160)->nullable();
                $table->string('visum_berangkat_nama', 160)->nullable();
                $table->string('visum_berangkat_nip', 60)->nullable();
                $table->text('catatan_lain_visum')->nullable();
                $table->text('perhatian_visum')->nullable();

                // Ekstensi & Audit
                $table->json('custom_variables')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['variant', 'tahun_anggaran'], 'sppds_variant_tahun_idx');
                $table->index(['variant', 'buku_kas_umum_id'], 'sppds_variant_bku_idx');
                $table->index(['variant', 'tanggal_berangkat'], 'sppds_variant_tgl_berangkat_idx');
            });
        }

        if (! Schema::hasTable('kwitansi_perjis')) {
            Schema::create('kwitansi_perjis', function (Blueprint $table) {
                $table->id();
                $table->string('variant', 32)->default('reguler');
                $table->unsignedSmallInteger('tahun_anggaran');
                $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->nullOnDelete();
                $table->unsignedBigInteger('penganggaran_id')->nullable();
                $table->unsignedBigInteger('buku_kas_umum_id')->nullable();
                $table->foreignId('sppd_id')->nullable()->constrained('sppds')->nullOnDelete();

                // Header & Anggaran
                $table->string('nomor_rincian', 120);
                $table->string('kode_sub_kegiatan', 100)->nullable();
                $table->string('kode_rekening', 100)->nullable();
                $table->string('no_bukti', 100)->nullable();
                $table->string('terima_dari', 255);

                // Peserta & Tugas
                $table->string('peserta_nama', 160);
                $table->string('peserta_nip', 60)->nullable();
                $table->string('peserta_jabatan', 160)->nullable();
                $table->string('peserta_pangkat_golongan', 120)->nullable();
                $table->string('tempat_tujuan', 255);
                $table->string('tujuan_singkat', 160)->nullable();
                $table->text('maksud_perjalanan')->nullable();
                $table->date('tanggal_berangkat');
                $table->date('tanggal_kembali');
                $table->unsignedSmallInteger('lama_dinas')->default(1);
                $table->string('tingkat_perjalanan', 60)->nullable();
                $table->text('uraian_keperluan_override')->nullable();

                // Rincian Biaya Otomatis
                $table->json('rincian_biaya');
                $table->decimal('total_uang_harian', 15, 2)->default(0);
                $table->decimal('total_transportasi', 15, 2)->default(0);
                $table->decimal('total_penginapan', 15, 2)->default(0);
                $table->decimal('total_lainnya', 15, 2)->default(0);
                $table->decimal('jumlah_biaya', 15, 2)->default(0);
                $table->string('terbilang', 500)->default('');

                // Penandatangan (3 Kolom)
                $table->date('tanggal_kwitansi')->nullable();
                $table->string('kpa_jabatan', 160)->nullable();
                $table->string('kpa_nama', 160)->nullable();
                $table->string('kpa_nip', 60)->nullable();
                $table->string('bendahara_jabatan', 160)->nullable();
                $table->string('bendahara_nama', 160)->nullable();
                $table->string('bendahara_nip', 60)->nullable();
                $table->string('penerima_jabatan', 160)->nullable();

                // Ekstensi & Audit
                $table->json('custom_variables')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['variant', 'tahun_anggaran'], 'kwitansi_perjis_variant_tahun_idx');
                $table->index(['variant', 'buku_kas_umum_id'], 'kwitansi_perjis_variant_bku_idx');
                $table->index(['sppd_id'], 'kwitansi_perjis_sppd_idx');
                $table->index(['variant', 'tanggal_kwitansi'], 'kwitansi_perjis_variant_tgl_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kwitansi_perjis');
        Schema::dropIfExists('sppds');
    }
};
