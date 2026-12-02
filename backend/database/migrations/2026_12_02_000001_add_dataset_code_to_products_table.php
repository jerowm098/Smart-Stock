<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'dataset_code')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('dataset_code', 50)->nullable()->after('sku');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'dataset_code')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('dataset_code');
            });
        }
    }
};
