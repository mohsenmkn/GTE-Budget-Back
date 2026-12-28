<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_money_settings', function (Blueprint $table) {
            $table->decimal('manual_dollar_rate_irr', 20, 2)->nullable()->after('scale_label');
        });
    }

    public function down(): void
    {
        Schema::table('budget_money_settings', function (Blueprint $table) {
            $table->dropColumn('manual_dollar_rate_irr');
        });
    }
};
