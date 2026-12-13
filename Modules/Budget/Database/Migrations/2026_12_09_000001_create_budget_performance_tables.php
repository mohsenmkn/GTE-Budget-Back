<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_activity_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_cycle_id')->constrained('budget_cycles')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('activity_id')->constrained('budget_activities')->restrictOnDelete();
            $table->unsignedInteger('period_number');
            $table->decimal('actual_quantity', 18, 3)->nullable();
            $table->decimal('actual_amount', 18, 2)->default(0);
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['budget_cycle_id', 'organizational_unit_id', 'activity_id', 'period_number'], 'budget_act_perf_period_uniq');
        });

        Schema::create('budget_kpi_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_cycle_id')->constrained('budget_cycles')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->constrained('organizational_units')->restrictOnDelete();
            $table->foreignId('kpi_id')->constrained('budget_kpis')->restrictOnDelete();
            $table->unsignedInteger('period_number');
            $table->decimal('actual_value', 18, 3);
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['budget_cycle_id', 'organizational_unit_id', 'kpi_id', 'period_number'], 'budget_kpi_perf_period_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_kpi_performances');
        Schema::dropIfExists('budget_activity_performances');
    }
};
