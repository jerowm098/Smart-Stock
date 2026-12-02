<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'payment_method')) {
                $table->string('payment_method', 20)->default('cash')->after('channel')->index();
            }
            if (! Schema::hasColumn('sales', 'payment_reference')) {
                $table->string('payment_reference', 120)->nullable()->after('payment_method')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'payment_reference')) {
                $table->dropIndex(['payment_reference']);
                $table->dropColumn('payment_reference');
            }
            if (Schema::hasColumn('sales', 'payment_method')) {
                $table->dropIndex(['payment_method']);
                $table->dropColumn('payment_method');
            }
        });
    }
};
