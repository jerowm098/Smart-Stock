<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SS-198 / D1: Align the deployed session driver with the Tech Spec.
 *
 * Tech Spec says sessions are stored in the single relational database.
 * The app previously used the `file` driver, which works while Render runs
 * ONE container but does not match the documented architecture. This
 * migration creates the standard Laravel `sessions` table so the app can
 * use SESSION_DRIVER=database in every environment.
 *
 * The entrypoint runs `php artisan migrate --force` on every deploy, so
 * production (Supabase PostgreSQL) picks this up automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sessions')) {
            return;
        }

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
