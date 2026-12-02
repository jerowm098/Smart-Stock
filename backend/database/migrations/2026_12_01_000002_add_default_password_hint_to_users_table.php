<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store a non-reversible masked preview (first 4 chars + bullets) of an
     * auto-generated default password so Admins can identify it in User
     * account details without ever storing plaintext passwords.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'default_password_hint')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('default_password_hint', 32)->nullable()->after('password');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'default_password_hint')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_password_hint');
        });
    }
};
