<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'password_setup_pending')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('password_setup_pending')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'password_setup_pending')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_setup_pending');
        });
    }
};