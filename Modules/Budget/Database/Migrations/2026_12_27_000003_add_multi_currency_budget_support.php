<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_cycles', function (Blueprint $table) {
            $table->json('currency_ids')->nullable()->after('currency_id');
        });
        Schema::table('budget_proposal_items', function (Blueprint $table) {
            $table->foreignId('currency_id')->nullable()->after('budget_proposal_id')->constrained('budget_currencies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('budget_proposal_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
        Schema::table('budget_cycles', function (Blueprint $table) {
            $table->dropColumn('currency_ids');
        });
    }
};
