<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. bosda_penganggarans
        Schema::create('bosda_penganggarans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->cascadeOnDelete();
            $table->boolean('is_trk_saldo_awal')->default(false);
            $table->date('tanggal_trk_saldo_awal')->nullable();
            $table->decimal('jumlah_trk_saldo_awal', 15, 2)->nullable();
            $table->bigInteger('pagu_anggaran');
            $table->year('tahun_anggaran');
            $table->string('kepala_sekolah');
            $table->string('sk_kepala_sekolah');
            $table->string('bendahara');
            $table->string('sk_bendahara');
            $table->string('komite');
            $table->string('nip_kepala_sekolah');
            $table->string('nip_bendahara');
            $table->date('tanggal_sk_kepala_sekolah');
            $table->date('tanggal_sk_bendahara');
            $table->date('tanggal_cetak')->nullable();
            $table->date('tanggal_perubahan')->nullable();

            // Workflow persetujuan RKAS Murni
            $table->string('status_persetujuan')->default('draft')->index();
            $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tanggal_pengajuan')->nullable();
            $table->text('catatan_pengajuan')->nullable();
            $table->foreignId('persetujuan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tanggal_persetujuan')->nullable();
            $table->text('catatan_persetujuan')->nullable();
            $table->boolean('disahkan_otomatis')->default(false);

            // Workflow persetujuan RKAS Perubahan
            $table->string('status_persetujuan_perubahan', 32)->default('draft')->index();
            $table->foreignId('diajukan_perubahan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tanggal_pengajuan_perubahan')->nullable();
            $table->text('catatan_pengajuan_perubahan')->nullable();
            $table->foreignId('persetujuan_perubahan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tanggal_persetujuan_perubahan')->nullable();
            $table->text('catatan_persetujuan_perubahan')->nullable();
            $table->boolean('disahkan_otomatis_perubahan')->default(false);

            $table->timestamps();
        });

        // 2. bosda_rkas
        $createRkasSchema = function (Blueprint $table) {
            $table->id();
            $table->foreignId('kode_id')->constrained('kode_kegiatans')->cascadeOnDelete();
            $table->foreignId('kode_rekening_id')->constrained('rekening_belanjas')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->string('uraian');
            $table->text('uraian_arkas')->nullable();
            $table->string('id_barang_arkas', 100)->nullable();
            $table->string('uraian_gabungan')->nullable();
            $table->decimal('harga_satuan', 15, 2);
            $table->enum('bulan', [
                'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
            ]);
            $table->integer('jumlah');
            $table->string('satuan');
            $table->string('nama_penerima')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('nomor_rekening')->nullable();
            $table->string('bank')->nullable();
            $table->boolean('ada_npwp')->default(false);
            $table->decimal('pot_ppn', 15, 2)->nullable();
            $table->decimal('pot_pph23', 15, 2)->nullable();
            $table->decimal('pot_pph21', 15, 2)->nullable();
            $table->decimal('pot_pph21_narasumber', 15, 2)->nullable();
            $table->enum('status_penerima', ['pns', 'non_asn'])->nullable();
            $table->enum('golongan', ['I', 'II', 'III', 'IV'])->nullable();
            $table->text('nomor_kwitansi')->nullable();
            $table->timestamps();
        };

        Schema::create('bosda_rkas', $createRkasSchema);

        // 3. bosda_rkas_perubahans
        Schema::create('bosda_rkas_perubahans', $createRkasSchema);

        // 4. bosda_rekaman_perubahans
        Schema::create('bosda_rekaman_perubahans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->string('action');
            $table->text('description');
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->timestamps();
        });

        // 5. bosda_penerimaan_danas
        Schema::create('bosda_penerimaan_danas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->decimal('saldo_awal', 15, 2)->nullable();
            $table->date('tanggal_saldo_awal')->nullable();
            $table->string('sumber_dana');
            $table->decimal('jumlah_dana', 15, 2);
            $table->date('tanggal_terima')->nullable();
            $table->timestamps();
        });

        // 6. bosda_penarikan_tunais
        Schema::create('bosda_penarikan_tunais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->date('tanggal_penarikan');
            $table->decimal('jumlah_penarikan', 20, 2);
            $table->timestamps();
        });

        // 7. bosda_setor_tunais
        Schema::create('bosda_setor_tunais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->date('tanggal_setor');
            $table->decimal('jumlah_setor', 20, 2);
            $table->timestamps();
        });

        // 8. bosda_status_sts_giros
        Schema::create('bosda_status_sts_giros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->string('nomor_sts');
            $table->decimal('jumlah_sts', 15, 2);
            $table->date('tanggal_bayar')->nullable();
            $table->boolean('is_bkp')->default(false);
            $table->decimal('jumlah_bayar', 15, 2)->default(0);
            $table->timestamps();
        });

        // 9. bosda_buku_kas_umums
        Schema::create('bosda_buku_kas_umums', function (Blueprint $table) {
            $table->id();
            $table->string('id_transaksi')->nullable();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->date('tanggal_transaksi');
            $table->foreignId('kode_kegiatan_id')->nullable()->constrained('kode_kegiatans')->nullOnDelete();
            $table->foreignId('rekening_belanja_id')->nullable()->constrained('rekening_belanjas')->nullOnDelete();
            $table->text('uraian')->nullable();
            $table->text('uraian_opsional')->nullable();
            $table->enum('jenis_transaksi', ['tunai', 'non-tunai']);
            $table->decimal('anggaran', 20, 2)->default(0);
            $table->decimal('dibelanjakan', 20, 2)->default(0);
            $table->decimal('total_transaksi_kotor', 20, 2)->default(0);
            $table->string('pajak')->nullable();
            $table->decimal('persen_pajak', 5, 2)->nullable();
            $table->decimal('total_pajak', 20, 2)->default(0);
            $table->string('pajak_daerah')->nullable();
            $table->decimal('persen_pajak_daerah', 5, 2)->nullable();
            $table->decimal('total_pajak_daerah', 20, 2)->default(0);
            $table->date('tanggal_lapor')->nullable();
            $table->string('kode_masa_pajak')->nullable();
            $table->string('ntpn')->nullable();
            $table->date('tanggal_tutup')->nullable();
            $table->boolean('is_bunga_record')->default(false);
            $table->decimal('bunga_bank', 20, 2)->default(0);
            $table->decimal('pajak_bunga_bank', 20, 2)->default(0);
            $table->string('nama_toko')->nullable();
            $table->string('nama_penerima_pembayaran')->nullable();
            $table->string('alamat_toko')->nullable();
            $table->string('npwp')->nullable();
            $table->string('nomor_nota')->nullable();
            $table->string('id_transaksi_arkas')->nullable();
            $table->string('nomor_nota_arkas')->nullable();
            $table->text('uraian_arkas')->nullable();
            $table->timestamps();
        });

        // 10. bosda_buku_kas_umum_uraian_details
        Schema::create('bosda_buku_kas_umum_uraian_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->text('uraian');
            $table->text('uraian_arkas')->nullable();
            $table->integer('volume')->default(0);
            $table->string('satuan')->nullable();
            $table->decimal('harga_satuan', 20, 2)->default(0);
            $table->decimal('jumlah', 20, 2)->default(0);
            $table->string('kondisi')->nullable()->default('Baik');
            $table->foreignId('kode_kegiatan_id')->nullable()->constrained('kode_kegiatans');
            $table->foreignId('rekening_belanja_id')->nullable()->constrained('rekening_belanjas');
            $table->unsignedBigInteger('bosda_rkas_id')->nullable();
            $table->unsignedBigInteger('bosda_rkas_perubahan_id')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('
                CREATE OR REPLACE FUNCTION bosda_auto_hitung_jumlah_bku()
                RETURNS TRIGGER AS $$
                BEGIN
                    IF NEW.jumlah IS NULL OR NEW.jumlah = 0 THEN
                        NEW.jumlah := COALESCE(NEW.volume, 0) * COALESCE(NEW.harga_satuan, 0);
                    END IF;
                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql;

                DROP TRIGGER IF EXISTS trg_bosda_auto_hitung_jumlah_bku ON bosda_buku_kas_umum_uraian_details;

                CREATE TRIGGER trg_bosda_auto_hitung_jumlah_bku
                BEFORE INSERT OR UPDATE ON bosda_buku_kas_umum_uraian_details
                FOR EACH ROW
                EXECUTE FUNCTION bosda_auto_hitung_jumlah_bku();
            ');
        }

        // 11. bosda_kwitansis
        Schema::create('bosda_kwitansis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('kode_kegiatan_id')->constrained('kode_kegiatans')->cascadeOnDelete();
            $table->foreignId('kode_rekening_id')->constrained('rekening_belanjas')->cascadeOnDelete();
            $table->foreignId('bosda_penerimaan_dana_id')->constrained('bosda_penerimaan_danas')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->foreignId('bosda_bku_uraian_detail_id')->constrained('bosda_buku_kas_umum_uraian_details')->cascadeOnDelete();
            $table->timestamps();
        });

        // 12. bosda_tanda_terimas
        Schema::create('bosda_tanda_terimas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('kode_kegiatan_id')->constrained('kode_kegiatans')->cascadeOnDelete();
            $table->foreignId('kode_rekening_id')->constrained('rekening_belanjas')->cascadeOnDelete();
            $table->foreignId('bosda_penerimaan_dana_id')->constrained('bosda_penerimaan_danas')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->timestamps();
        });

        // 13. bosda_dokumens
        Schema::create('bosda_dokumens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->string('nama_dokumen');
            $table->string('link_drive');
            $table->timestamps();
        });

        // 14. bosda_surat_pesanans
        Schema::create('bosda_surat_pesanans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->string('nomor_sp')->nullable();
            $table->date('tanggal_sp')->nullable();
            $table->string('pihak_kesatu_nama')->nullable();
            $table->string('pihak_kesatu_nip')->nullable();
            $table->string('pihak_kesatu_jabatan')->nullable();
            $table->string('pihak_kesatu_instansi')->nullable();
            $table->string('pihak_kesatu_alamat')->nullable();
            $table->string('pihak_kedua_nama_perusahaan')->nullable();
            $table->string('pihak_kedua_penanggung_jawab')->nullable();
            $table->string('pihak_kedua_alamat')->nullable();
            $table->string('pihak_kedua_npwp')->nullable();
            $table->string('pihak_kedua_platform')->nullable();
            $table->text('waktu_pengiriman')->nullable();
            $table->text('kondisi_barang')->nullable();
            $table->text('ketentuan_pembayaran')->nullable();
            $table->string('sumber_dana')->nullable();
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });

        // 15. bosda_basts
        Schema::create('bosda_basts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->string('nomor_bast')->nullable();
            $table->date('tanggal_bast')->nullable();
            $table->string('pihak_pertama_nama')->nullable();
            $table->string('pihak_pertama_jabatan')->nullable();
            $table->string('pihak_pertama_instansi')->nullable();
            $table->string('pihak_pertama_alamat')->nullable();
            $table->string('pihak_kedua_nama')->nullable();
            $table->string('pihak_kedua_jabatan')->nullable();
            $table->string('pihak_kedua_instansi')->nullable();
            $table->string('pihak_kedua_alamat')->nullable();
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });

        // 16. bosda_spmths
        Schema::create('bosda_spmths', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_surat');
            $table->date('tanggal_spmth')->nullable();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->nullable()->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->foreignId('bosda_penerimaan_dana_id')->nullable()->constrained('bosda_penerimaan_danas')->cascadeOnDelete();
            $table->enum('tahap', ['1', '2']);
            $table->decimal('realisasi_lalu', 15, 2)->default(0);
            $table->decimal('realisasi_ini', 15, 2)->default(0);
            $table->decimal('sisa', 15, 2)->default(0);
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });

        // 17. bosda_sptjs
        Schema::create('bosda_sptjs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->foreignId('bosda_penerimaan_dana_id')->nullable()->constrained('bosda_penerimaan_danas')->cascadeOnDelete();
            $table->foreignId('bosda_buku_kas_umum_id')->nullable()->constrained('bosda_buku_kas_umums')->cascadeOnDelete();
            $table->string('nomor_sptj')->unique();
            $table->date('tanggal_sptj');
            $table->enum('tahap', ['1', '2']);
            $table->decimal('tahap_satu', 15, 2)->default(0);
            $table->decimal('tahap_dua', 15, 2)->default(0);
            $table->decimal('jenis_belanja_pegawai', 15, 2)->default(0);
            $table->decimal('jenis_belanja_barang_jasa', 15, 2)->default(0);
            $table->decimal('jenis_belanja_modal', 15, 2)->default(0);
            $table->decimal('sisa_kas_tunai', 15, 2)->default(0);
            $table->decimal('sisa_dana_di_bank', 15, 2)->default(0);
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });

        // 18. bosda_sp2bs
        Schema::create('bosda_sp2bs', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_sp2b');
            $table->date('tanggal_sp2b')->nullable();
            $table->string('jenis_periode')->default('tahap');
            $table->integer('bulan')->nullable();
            $table->enum('tahap', ['1', '2']);
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->decimal('saldo_awal', 15, 2)->default(0);
            $table->decimal('pendapatan', 15, 2)->default(0);
            $table->decimal('belanja', 15, 2)->default(0);
            $table->decimal('belanja_pegawai', 15, 2)->default(0);
            $table->decimal('belanja_barang_jasa', 15, 2)->default(0);
            $table->decimal('belanja_modal', 15, 2)->default(0);
            $table->decimal('belanja_modal_peralatan_mesin', 15, 2)->default(0);
            $table->decimal('belanja_modal_aset_tetap_lainnya', 15, 2)->default(0);
            $table->decimal('belanja_modal_tanah_bangunan', 15, 2)->default(0);
            $table->decimal('saldo_akhir', 15, 2)->default(0);
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });

        // 19. bosda_lphs
        Schema::create('bosda_lphs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sekolah_id')->constrained('sekolahs')->cascadeOnDelete();
            $table->foreignId('bosda_penganggaran_id')->constrained('bosda_penganggarans')->cascadeOnDelete();
            $table->enum('semester', ['1', '2']);
            $table->date('tanggal_lph')->nullable();
            $table->decimal('penerimaan_anggaran', 15, 2)->default(0);
            $table->decimal('penerimaan_realisasi', 15, 2)->default(0);
            $table->decimal('penerimaan_selisih', 15, 2)->default(0);
            $table->decimal('belanja_operasi_anggaran', 15, 2)->default(0);
            $table->decimal('belanja_operasi_realisasi', 15, 2)->default(0);
            $table->decimal('belanja_operasi_selisih', 15, 2)->default(0);
            $table->decimal('belanja_modal_peralatan_anggaran', 15, 2)->default(0);
            $table->decimal('belanja_modal_peralatan_realisasi', 15, 2)->default(0);
            $table->decimal('belanja_modal_peralatan_selisih', 15, 2)->default(0);
            $table->decimal('belanja_modal_aset_anggaran', 15, 2)->default(0);
            $table->decimal('belanja_modal_aset_realisasi', 15, 2)->default(0);
            $table->decimal('belanja_modal_aset_selisih', 15, 2)->default(0);
            $table->json('custom_variables')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('
                DROP TRIGGER IF EXISTS trg_bosda_auto_hitung_jumlah_bku ON bosda_buku_kas_umum_uraian_details;
                DROP FUNCTION IF EXISTS bosda_auto_hitung_jumlah_bku();
            ');
        }

        Schema::dropIfExists('bosda_lphs');
        Schema::dropIfExists('bosda_sp2bs');
        Schema::dropIfExists('bosda_sptjs');
        Schema::dropIfExists('bosda_spmths');
        Schema::dropIfExists('bosda_basts');
        Schema::dropIfExists('bosda_surat_pesanans');
        Schema::dropIfExists('bosda_dokumens');
        Schema::dropIfExists('bosda_tanda_terimas');
        Schema::dropIfExists('bosda_kwitansis');
        Schema::dropIfExists('bosda_buku_kas_umum_uraian_details');
        Schema::dropIfExists('bosda_buku_kas_umums');
        Schema::dropIfExists('bosda_status_sts_giros');
        Schema::dropIfExists('bosda_setor_tunais');
        Schema::dropIfExists('bosda_penarikan_tunais');
        Schema::dropIfExists('bosda_penerimaan_danas');
        Schema::dropIfExists('bosda_rekaman_perubahans');
        Schema::dropIfExists('bosda_rkas_perubahans');
        Schema::dropIfExists('bosda_rkas');
        Schema::dropIfExists('bosda_penganggarans');
    }
};
