<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sekolahs')) {
            return;
        }

        Schema::table('sekolahs', function (Blueprint $table) {
            if (! Schema::hasColumn('sekolahs', 'kop_surat_upload')) {
                $table->string('kop_surat_upload')->nullable()->after('kop_surat');
            }
            if (! Schema::hasColumn('sekolahs', 'kop_surat_builder')) {
                $table->string('kop_surat_builder')->nullable()->after('kop_surat_upload');
            }
        });

        // Backfill data kop eksisting agar tidak hilang saat user berganti mode
        $rows = DB::table('sekolahs')->get(['id', 'kop_surat', 'kop_jenis', 'kop_teks_html', 'kop_surat_upload', 'kop_surat_builder']);
        foreach ($rows as $row) {
            if (empty($row->kop_surat)) {
                continue;
            }
            $jenis = strtolower(trim((string) ($row->kop_jenis ?? '')));
            if ($jenis === 'upload' || ($jenis === '' && empty($row->kop_teks_html))) {
                if (empty($row->kop_surat_upload)) {
                    DB::table('sekolahs')->where('id', $row->id)->update([
                        'kop_surat_upload' => $row->kop_surat,
                        'kop_jenis' => 'upload',
                    ]);
                }
            } else {
                if (empty($row->kop_surat_builder)) {
                    DB::table('sekolahs')->where('id', $row->id)->update([
                        'kop_surat_builder' => $row->kop_surat,
                        'kop_jenis' => 'builder',
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sekolahs')) {
            return;
        }

        Schema::table('sekolahs', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('sekolahs', 'kop_surat_upload')) {
                $cols[] = 'kop_surat_upload';
            }
            if (Schema::hasColumn('sekolahs', 'kop_surat_builder')) {
                $cols[] = 'kop_surat_builder';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
