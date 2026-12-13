<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('budget_proposal_item_periods')) {
            Schema::create('budget_proposal_item_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('budget_proposal_item_id')->constrained('budget_proposal_items')->cascadeOnDelete();
                $table->unsignedSmallInteger('period_number');
                $table->date('starts_on');
                $table->date('ends_on');
                $table->decimal('amount', 18, 2)->default(0);
                $table->timestamps();
            });
        }

        // Explicit short name stays within MySQL's 64-character identifier limit.
        Schema::table('budget_proposal_item_periods', function (Blueprint $table) {
            $table->unique(['budget_proposal_item_id', 'period_number'], 'bpip_item_period_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposal_item_periods');
    }
};
