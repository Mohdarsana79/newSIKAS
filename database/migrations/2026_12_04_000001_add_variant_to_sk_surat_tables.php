<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sk_folders', function (Blueprint $table) {
            $table->string('variant', 32)->default('reguler')->after('id');
            $table->index(['variant', 'updated_at'], 'sk_folders_variant_updated_idx');
        });

        Schema::table('sk_templates', function (Blueprint $table) {
            $table->string('variant', 32)->default('reguler')->after('id');
            $table->index(['variant', 'folder_id'], 'sk_templates_variant_folder_idx');
        });

        Schema::table('sk_dokumens', function (Blueprint $table) {
            $table->string('variant', 32)->default('reguler')->after('id');
            $table->index(['variant', 'folder_id', 'created_at'], 'sk_dokumens_variant_folder_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sk_dokumens', function (Blueprint $table) {
            $table->dropIndex('sk_dokumens_variant_folder_created_idx');
            $table->dropColumn('variant');
        });

        Schema::table('sk_templates', function (Blueprint $table) {
            $table->dropIndex('sk_templates_variant_folder_idx');
            $table->dropColumn('variant');
        });

        Schema::table('sk_folders', function (Blueprint $table) {
            $table->dropIndex('sk_folders_variant_updated_idx');
            $table->dropColumn('variant');
        });
    }
};
