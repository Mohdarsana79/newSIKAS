<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<int, array{table: string, penganggaran_fk: string, penganggaran_table: string, bku_fk: string, bku_table: string}>
     */
    private array $variantTables = [
        [
            'table' => 'baps',
            'penganggaran_fk' => 'penganggaran_id',
            'penganggaran_table' => 'penganggarans',
            'bku_fk' => 'buku_kas_umum_id',
            'bku_table' => 'buku_kas_umums',
        ],
        [
            'table' => 'kinerja_baps',
            'penganggaran_fk' => 'kinerja_penganggaran_id',
            'penganggaran_table' => 'kinerja_penganggarans',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'bku_table' => 'kinerja_buku_kas_umums',
        ],
        [
            'table' => 'silpa_baps',
            'penganggaran_fk' => 'silpa_penganggaran_id',
            'penganggaran_table' => 'silpa_penganggarans',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'bku_table' => 'silpa_buku_kas_umums',
        ],
        [
            'table' => 'kinerja_silpa_baps',
            'penganggaran_fk' => 'kinerja_silpa_penganggaran_id',
            'penganggaran_table' => 'kinerja_silpa_penganggarans',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
        ],
        [
            'table' => 'bosda_baps',
            'penganggaran_fk' => 'bosda_penganggaran_id',
            'penganggaran_table' => 'bosda_penganggarans',
            'bku_fk' => 'bosda_buku_kas_umum_id',
            'bku_table' => 'bosda_buku_kas_umums',
        ],
    ];

    public function up(): void
    {
        foreach ($this->variantTables as $cfg) {
            if (Schema::hasTable($cfg['table'])) {
                continue;
            }

            Schema::create($cfg['table'], function (Blueprint $table) use ($cfg) {
                $table->id();
                $table->foreignId('sekolah_id')->nullable()->constrained('sekolahs')->nullOnDelete();
                $table->foreignId($cfg['penganggaran_fk'])->constrained($cfg['penganggaran_table'])->cascadeOnDelete();
                $table->foreignId($cfg['bku_fk'])->constrained($cfg['bku_table'])->cascadeOnDelete();

                $table->string('nomor_bap')->nullable();
                $table->date('tanggal_bap')->nullable();

                // Pihak Pertama (Kuasa Pengguna Anggaran / Kepala Sekolah)
                $table->string('pihak_pertama_nama')->nullable();
                $table->string('pihak_pertama_nip')->nullable();
                $table->string('pihak_pertama_jabatan')->nullable();
                $table->text('pihak_pertama_alamat')->nullable();

                // Pihak Kedua (Penyedia / Yang Menerima)
                $table->string('pihak_kedua_nama')->nullable();
                $table->string('pihak_kedua_jabatan')->nullable();
                $table->string('pihak_kedua_instansi')->nullable();
                $table->text('pihak_kedua_alamat')->nullable();

                // Dasar 1: Surat Pesanan
                $table->string('nomor_sp')->nullable();
                $table->date('tanggal_sp')->nullable();
                $table->text('uraian_pekerjaan')->nullable();

                // Dasar 2: Berita Acara Pemeriksaan Hasil Pekerjaan / BAST
                $table->string('nomor_pemeriksaan')->nullable();
                $table->date('tanggal_pemeriksaan')->nullable();
                $table->string('persentase_pekerjaan')->nullable()->default('100%');
                $table->text('nama_kegiatan')->nullable();

                // Nilai Pembayaran & Dokumentasi
                $table->decimal('nominal', 15, 2)->nullable();
                $table->json('foto_dokumentasi')->nullable();
                $table->boolean('tampilkan_foto_pdf')->default(true);
                $table->json('custom_variables')->nullable();

                $table->timestamps();

                $table->index([$cfg['penganggaran_fk'], $cfg['bku_fk']], $cfg['table'].'_peng_bku_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->variantTables) as $cfg) {
            Schema::dropIfExists($cfg['table']);
        }
    }
};
