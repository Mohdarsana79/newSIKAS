<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backup_settings')) {
            Schema::table('backup_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('backup_settings', 'backup_mode')) {
                    $table->string('backup_mode', 16)->default('light')->after('day_of_month');
                }
                if (! Schema::hasColumn('backup_settings', 'sync_media_incremental')) {
                    $table->boolean('sync_media_incremental')->default(false)->after('sync_apply_retention');
                }
                if (! Schema::hasColumn('backup_settings', 'gdrive_apply_retention')) {
                    $table->boolean('gdrive_apply_retention')->default(true)->after('gdrive_folder_id');
                }
            });
        }

        if (Schema::hasTable('backup_runs')) {
            Schema::table('backup_runs', function (Blueprint $table) {
                if (! Schema::hasColumn('backup_runs', 'backup_mode')) {
                    $table->string('backup_mode', 16)->default('light')->after('trigger');
                }
                if (! Schema::hasColumn('backup_runs', 'gdrive_pruned_count')) {
                    $table->unsignedInteger('gdrive_pruned_count')->default(0)->after('pruned_count');
                }
                if (! Schema::hasColumn('backup_runs', 'media_synced_count')) {
                    $table->unsignedInteger('media_synced_count')->default(0)->after('gdrive_pruned_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('backup_settings')) {
            Schema::table('backup_settings', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('backup_settings', 'backup_mode') ? 'backup_mode' : null,
                    Schema::hasColumn('backup_settings', 'sync_media_incremental') ? 'sync_media_incremental' : null,
                    Schema::hasColumn('backup_settings', 'gdrive_apply_retention') ? 'gdrive_apply_retention' : null,
                ]));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('backup_runs')) {
            Schema::table('backup_runs', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('backup_runs', 'backup_mode') ? 'backup_mode' : null,
                    Schema::hasColumn('backup_runs', 'gdrive_pruned_count') ? 'gdrive_pruned_count' : null,
                    Schema::hasColumn('backup_runs', 'media_synced_count') ? 'media_synced_count' : null,
                ]));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
