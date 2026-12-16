<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('name', 80);
            $table->string('symbol', 12)->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_money_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('default_currency_id')->constrained('budget_currencies')->restrictOnDelete();
            $table->unsignedBigInteger('display_scale')->default(1000000);
            $table->string('scale_label', 40)->default('میلیون');
            $table->timestamps();
        });

        $currencyId = DB::table('budget_currencies')->insertGetId([
            'code' => 'IRR', 'name' => 'ریال', 'symbol' => 'ریال', 'decimal_places' => 0,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('budget_money_settings')->insert([
            'default_currency_id' => $currencyId, 'display_scale' => 1000000, 'scale_label' => 'میلیون',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('budget_cycles', function (Blueprint $table) {
            $table->foreignId('currency_id')->nullable()->after('fiscal_year')->constrained('budget_currencies')->restrictOnDelete();
        });
        DB::table('budget_cycles')->update(['currency_id' => $currencyId]);
    }

    public function down(): void
    {
        Schema::table('budget_cycles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
        Schema::dropIfExists('budget_money_settings');
        Schema::dropIfExists('budget_currencies');
    }
};
