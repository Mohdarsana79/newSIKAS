<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pbd_reports', function (Blueprint $table) {
            $table->string('cover_mode', 20)->default('interactive')->after('generation_mode');
            $table->json('cover_config_json')->nullable()->after('lampiran_config_json');
            $table->json('cover_images_json')->nullable()->after('cover_config_json');
        });
    }

    public function down(): void
    {
        Schema::table('pbd_reports', function (Blueprint $table) {
            $table->dropColumn([
                'cover_mode',
                'cover_config_json',
                'cover_images_json',
            ]);
        });
    }
};
