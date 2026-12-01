<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_default')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_default')->default(false)->after('is_active');
            });
        }

        // Flag the existing default cashier account (jjjjema09@gmail.com) so it
        // is relocated to Settings -> Account -> Cashier Default and protected
        // from Clear All Data and Users Delete All.
        DB::table('users')
            ->whereRaw('LOWER(TRIM(email)) = ?', ['jjjjema09@gmail.com'])
            ->update([
                'is_default' => true,
                'role' => 'cashier',
                'is_active' => true,
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_default')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_default');
            });
        }
    }
};
