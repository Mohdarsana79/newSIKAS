<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return;
        }

        Schema::table('rkas_pergeserans', function (Blueprint $table) {
            if (! Schema::hasColumn('rkas_pergeserans', 'requires_approval')) {
                $table->boolean('requires_approval')->default(false)->after('status');
            }
            if (! Schema::hasColumn('rkas_pergeserans', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('submitted_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('rkas_pergeserans', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('rkas_pergeserans', 'approval_note')) {
                $table->text('approval_note')->nullable()->after('catatan');
            }
            if (! Schema::hasColumn('rkas_pergeserans', 'revision_count')) {
                $table->unsignedInteger('revision_count')->default(0)->after('approval_note');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('rkas_pergeserans')) {
            return;
        }

        Schema::table('rkas_pergeserans', function (Blueprint $table) {
            if (Schema::hasColumn('rkas_pergeserans', 'approved_by')) {
                $table->dropConstrainedForeignId('approved_by');
            }
            foreach (['requires_approval', 'approved_at', 'approval_note', 'revision_count'] as $col) {
                if (Schema::hasColumn('rkas_pergeserans', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
