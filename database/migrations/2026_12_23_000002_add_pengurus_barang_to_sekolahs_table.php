<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sekolahs', function (Blueprint $table): void {
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_ptk_id')) {
                $table->foreignId('pengurus_barang_ptk_id')
                    ->nullable()
                    ->constrained('ref_ptks')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_nama')) {
                $table->string('pengurus_barang_nama', 160)->nullable();
            }
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_nip')) {
                $table->string('pengurus_barang_nip', 50)->nullable();
            }
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_jenis_id')) {
                $table->string('pengurus_barang_jenis_id', 16)->nullable();
            }
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_jabatan')) {
                $table->string('pengurus_barang_jabatan', 120)->nullable();
            }
            if (! Schema::hasColumn('sekolahs', 'pengurus_barang_sk')) {
                $table->string('pengurus_barang_sk', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sekolahs', function (Blueprint $table): void {
            if (Schema::hasColumn('sekolahs', 'pengurus_barang_ptk_id')) {
                $table->dropConstrainedForeignId('pengurus_barang_ptk_id');
            }

            $columns = array_values(array_filter([
                'pengurus_barang_nama',
                'pengurus_barang_nip',
                'pengurus_barang_jenis_id',
                'pengurus_barang_jabatan',
                'pengurus_barang_sk',
            ], static fn (string $col) => Schema::hasColumn('sekolahs', $col)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
