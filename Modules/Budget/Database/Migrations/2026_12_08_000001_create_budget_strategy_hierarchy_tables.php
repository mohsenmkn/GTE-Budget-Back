<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_strategies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('strategy_id')->constrained('budget_strategies')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('objective_id')->constrained('budget_objectives')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('unit_of_measure', 50)->nullable();
            $table->decimal('baseline_value', 18, 3)->nullable();
            $table->decimal('target_value', 18, 3)->nullable();
            $table->string('frequency', 50)->nullable();
            $table->string('data_source', 180)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('objective_id')->constrained('budget_objectives')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('budget_programs')->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('budget_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('budget_projects')->restrictOnDelete();
            $table->foreignId('organizational_unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $table->string('code', 50)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('output_unit', 50)->nullable();
            $table->decimal('planned_quantity', 18, 3)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_activities');
        Schema::dropIfExists('budget_projects');
        Schema::dropIfExists('budget_programs');
        Schema::dropIfExists('budget_kpis');
        Schema::dropIfExists('budget_objectives');
        Schema::dropIfExists('budget_strategies');
    }
};
