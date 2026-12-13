<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_performance_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_cycle_id');
            $table->foreign('budget_cycle_id', 'budget_perf_sub_cycle_fk')->references('id')->on('budget_cycles')->restrictOnDelete();
            $table->foreignId('organizational_unit_id');
            $table->foreign('organizational_unit_id', 'budget_perf_sub_unit_fk')->references('id')->on('organizational_units')->restrictOnDelete();
            $table->unsignedInteger('period_number');
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('submitted_by')->nullable();
            $table->foreign('submitted_by', 'budget_perf_sub_submitter_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable();
            $table->foreign('reviewed_by', 'budget_perf_sub_reviewer_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->foreign('decided_by', 'budget_perf_sub_decider_fk')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->unique(['budget_cycle_id', 'organizational_unit_id', 'period_number'], 'budget_perf_submission_uniq');
        });

        Schema::create('budget_performance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_performance_submission_id');
            $table->foreign('budget_performance_submission_id', 'budget_perf_event_submission_fk')->references('id')->on('budget_performance_submissions')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable();
            $table->foreign('actor_id', 'budget_perf_event_actor_fk')->references('id')->on('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['budget_performance_submission_id', 'created_at'], 'budget_perf_event_timeline_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_performance_events');
        Schema::dropIfExists('budget_performance_submissions');
    }
};
