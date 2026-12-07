<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'tts_provider')) {
                $table->string('tts_provider', 20)->default('browser');
            }
            if (! Schema::hasColumn('users', 'gemini_api_key')) {
                $table->text('gemini_api_key')->nullable();
            }
            if (! Schema::hasColumn('users', 'openai_api_key')) {
                $table->text('openai_api_key')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['tts_provider', 'gemini_api_key', 'openai_api_key'],
                fn (string $column) => Schema::hasColumn('users', $column),
            ));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
