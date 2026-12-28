<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_proposal_expert_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_proposal_id')->constrained('budget_proposals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('assigned');
            $table->text('note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['budget_proposal_id', 'user_id'], 'budget_proposal_expert_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposal_expert_assignments');
    }
};
