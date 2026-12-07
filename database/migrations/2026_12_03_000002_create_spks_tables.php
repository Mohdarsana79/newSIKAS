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
            'table' => 'spks',
            'penganggaran_fk' => 'penganggaran_id',
            'penganggaran_table' => 'penganggarans',
            'bku_fk' => 'buku_kas_umum_id',
            'bku_table' => 'buku_kas_umums',
        ],
        [
            'table' => 'kinerja_spks',
            'penganggaran_fk' => 'kinerja_penganggaran_id',
            'penganggaran_table' => 'kinerja_penganggarans',
            'bku_fk' => 'kinerja_buku_kas_umum_id',
            'bku_table' => 'kinerja_buku_kas_umums',
        ],
        [
            'table' => 'silpa_spks',
            'penganggaran_fk' => 'silpa_penganggaran_id',
            'penganggaran_table' => 'silpa_penganggarans',
            'bku_fk' => 'silpa_buku_kas_umum_id',
            'bku_table' => 'silpa_buku_kas_umums',
        ],
        [
            'table' => 'kinerja_silpa_spks',
            'penganggaran_fk' => 'kinerja_silpa_penganggaran_id',
            'penganggaran_table' => 'kinerja_silpa_penganggarans',
            'bku_fk' => 'kinerja_silpa_buku_kas_umum_id',
            'bku_table' => 'kinerja_silpa_buku_kas_umums',
        ],
        [
            'table' => 'bosda_spks',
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
                $table->foreignId($cfg['bku_fk'])->unique()->constrained($cfg['bku_table'])->cascadeOnDelete();

                $table->string('nomor_spk')->nullable();
                $table->date('tanggal_spk')->nullable();
                $table->string('nama_satuan_pendidikan')->nullable();
                $table->string('nama_paket')->nullable();
                $table->text('uraian_paket')->nullable();
                $table->string('sumber_dana')->nullable();
                $table->text('keterangan_berlaku')->nullable();
                $table->date('waktu_pelaksana')->nullable();
                $table->date('waktu_penyelesaian')->nullable();
                $table->text('instruksi_penyedia')->nullable();

                // Rincian Pekerjaan & Pajak PMK 131/2024
                $table->json('rincian_items')->nullable();
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('dpp_nilai_lain', 15, 2)->default(0);
                $table->decimal('ppn_12', 15, 2)->default(0);
                $table->decimal('dpp_pph', 15, 2)->default(0);
                $table->decimal('total_harga', 15, 2)->default(0);
                $table->boolean('tampilkan_pajak')->default(true);
                $table->boolean('auto_hitung_pajak')->default(true);

                // Pihak Pertama (Kuasa Pengguna Anggaran / Kepala Sekolah)
                $table->string('pihak_pertama_nama')->nullable();
                $table->string('pihak_pertama_nip')->nullable();
                $table->string('pihak_pertama_jabatan')->nullable();
                $table->string('pihak_pertama_instansi')->nullable();

                // Pihak Kedua (Penyedia)
                $table->string('pihak_kedua_nama')->nullable();
                $table->string('pihak_kedua_jabatan')->nullable();
                $table->string('pihak_kedua_instansi')->nullable();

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
