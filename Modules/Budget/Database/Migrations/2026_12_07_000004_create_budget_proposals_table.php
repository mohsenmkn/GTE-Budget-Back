<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_cycle_id')->constrained('budget_cycles')->cascadeOnDelete();
            $table->foreignId('budget_version_id')->constrained('budget_versions')->cascadeOnDelete();
            $table->foreignId('budget_scenario_id')->constrained('budget_scenarios')->cascadeOnDelete();
            $table->foreignId('organizational_unit_id')->constrained('organizational_units')->restrictOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->decimal('requested_amount', 18, 2);
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['budget_cycle_id', 'organizational_unit_id']);
            $table->index(['budget_version_id', 'budget_scenario_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposals');
    }
};
