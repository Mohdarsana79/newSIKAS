<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables for the 4 budget variants.
     */
    protected array $tables = [
        'penganggarans',
        'kinerja_penganggarans',
        'silpa_penganggarans',
        'kinerja_silpa_penganggarans',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'diajukan_oleh')) {
                    $table->foreignId('diajukan_oleh')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'tanggal_pengajuan')) {
                    $table->timestamp('tanggal_pengajuan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'catatan_pengajuan')) {
                    $table->text('catatan_pengajuan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'disahkan_otomatis')) {
                    $table->boolean('disahkan_otomatis')->default(false);
                }

                if (! Schema::hasColumn($tableName, 'status_persetujuan_perubahan')) {
                    $table->string('status_persetujuan_perubahan', 32)->default('draft')->index();
                }
                if (! Schema::hasColumn($tableName, 'diajukan_perubahan_oleh')) {
                    $table->foreignId('diajukan_perubahan_oleh')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'tanggal_pengajuan_perubahan')) {
                    $table->timestamp('tanggal_pengajuan_perubahan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'catatan_pengajuan_perubahan')) {
                    $table->text('catatan_pengajuan_perubahan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'persetujuan_perubahan_oleh')) {
                    $table->foreignId('persetujuan_perubahan_oleh')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'tanggal_persetujuan_perubahan')) {
                    $table->timestamp('tanggal_persetujuan_perubahan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'catatan_persetujuan_perubahan')) {
                    $table->text('catatan_persetujuan_perubahan')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'disahkan_otomatis_perubahan')) {
                    $table->boolean('disahkan_otomatis_perubahan')->default(false);
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach (['diajukan_oleh', 'diajukan_perubahan_oleh', 'persetujuan_perubahan_oleh'] as $fkCol) {
                    if (Schema::hasColumn($tableName, $fkCol)) {
                        $table->dropConstrainedForeignId($fkCol);
                    }
                }
                if (Schema::hasColumn($tableName, 'status_persetujuan_perubahan')) {
                    $table->dropIndex(['status_persetujuan_perubahan']);
                }
                $dropCols = array_values(array_filter([
                    'tanggal_pengajuan',
                    'catatan_pengajuan',
                    'disahkan_otomatis',
                    'status_persetujuan_perubahan',
                    'tanggal_pengajuan_perubahan',
                    'catatan_pengajuan_perubahan',
                    'tanggal_persetujuan_perubahan',
                    'catatan_persetujuan_perubahan',
                    'disahkan_otomatis_perubahan',
                ], fn (string $col) => Schema::hasColumn($tableName, $col)));

                if ($dropCols !== []) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
