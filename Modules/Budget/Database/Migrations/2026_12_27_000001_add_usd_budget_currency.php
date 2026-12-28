<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('budget_currencies')->where('code', 'USD')->exists()) {
            DB::table('budget_currencies')->insert([
                'code' => 'USD',
                'name' => 'دلار آمریکا',
                'symbol' => '$',
                'decimal_places' => 2,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('budget_currencies')->where('code', 'USD')->delete();
    }
};
