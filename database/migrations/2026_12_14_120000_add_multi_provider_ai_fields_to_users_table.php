<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'ai_provider')) {
                $table->string('ai_provider', 30)->default('deepseek');
            }
            if (! Schema::hasColumn('users', 'ai_fallback_provider')) {
                $table->string('ai_fallback_provider', 30)->nullable();
            }
            if (! Schema::hasColumn('users', 'gemini_model_chat')) {
                $table->string('gemini_model_chat', 100)->nullable();
            }
            if (! Schema::hasColumn('users', 'gemini_model_reasoner')) {
                $table->string('gemini_model_reasoner', 100)->nullable();
            }
            if (! Schema::hasColumn('users', 'local_ai_preset')) {
                $table->string('local_ai_preset', 30)->nullable();
            }
            if (! Schema::hasColumn('users', 'local_ai_base_url')) {
                $table->string('local_ai_base_url', 255)->nullable();
            }
            if (! Schema::hasColumn('users', 'local_ai_api_key')) {
                $table->text('local_ai_api_key')->nullable();
            }
            if (! Schema::hasColumn('users', 'local_ai_model_chat')) {
                $table->string('local_ai_model_chat', 120)->nullable();
            }
            if (! Schema::hasColumn('users', 'local_ai_model_reasoner')) {
                $table->string('local_ai_model_reasoner', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = array_values(array_filter(
                [
                    'ai_provider',
                    'ai_fallback_provider',
                    'gemini_model_chat',
                    'gemini_model_reasoner',
                    'local_ai_preset',
                    'local_ai_base_url',
                    'local_ai_api_key',
                    'local_ai_model_chat',
                    'local_ai_model_reasoner',
                ],
                fn (string $column) => Schema::hasColumn('users', $column),
            ));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
