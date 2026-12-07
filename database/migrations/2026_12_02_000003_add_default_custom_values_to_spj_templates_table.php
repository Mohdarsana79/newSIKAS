<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('spj_templates') && ! Schema::hasColumn('spj_templates', 'default_custom_values')) {
            Schema::table('spj_templates', function (Blueprint $table) {
                $table->json('default_custom_values')->nullable()->after('has_item_table');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('spj_templates') && Schema::hasColumn('spj_templates', 'default_custom_values')) {
            Schema::table('spj_templates', function (Blueprint $table) {
                $table->dropColumn('default_custom_values');
            });
        }
    }
};
