<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('refunded_at')->nullable()->index();
            $table->unsignedBigInteger('refunded_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['refunded_at']);
            $table->dropColumn(['refunded_at', 'refunded_by']);
        });
    }
};
