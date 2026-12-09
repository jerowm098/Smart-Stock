<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_ins') && ! Schema::hasColumn('stock_ins', 'po_number')) {
            Schema::table('stock_ins', function (Blueprint $table) {
                $table->string('po_number', 64)->nullable()->after('supplier_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_ins') && Schema::hasColumn('stock_ins', 'po_number')) {
            Schema::table('stock_ins', function (Blueprint $table) {
                $table->dropColumn('po_number');
            });
        }
    }
};
