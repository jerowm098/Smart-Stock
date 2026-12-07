<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'refund_method')) {
                $table->string('refund_method', 20)->nullable()->after('refunded_by');
            }
            if (! Schema::hasColumn('sales', 'refund_reason')) {
                $table->string('refund_reason', 255)->nullable()->after('refund_method');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('sales', 'refund_method') ? 'refund_method' : null,
                Schema::hasColumn('sales', 'refund_reason') ? 'refund_reason' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
