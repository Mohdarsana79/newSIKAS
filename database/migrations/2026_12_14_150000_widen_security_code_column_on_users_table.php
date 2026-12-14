<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Memperlebar kolom security_code agar mampu menyimpan hash Bcrypt/Argon2.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('security_code', 255)->nullable()->change();
        });
    }

    /**
     * Tidak memangkas balik ke 6 karakter karena akan merusak hash 2FA yang tersimpan.
     */
    public function down(): void
    {
        // Intentional no-op: shrinking column to 6 chars would truncate hashed 2FA codes.
    }
};
