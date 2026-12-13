<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_proposal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_proposal_id')->constrained('budget_proposals')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['budget_proposal_id', 'created_at'], 'budget_proposal_events_timeline_idx');
        });

        DB::table('budget_proposals')->orderBy('id')->chunk(200, function ($proposals) {
            foreach ($proposals as $proposal) {
                if ($proposal->submitted_at) {
                    DB::table('budget_proposal_events')->insert([
                        'budget_proposal_id' => $proposal->id,
                        'actor_id' => null,
                        'action' => 'submitted',
                        'from_status' => 'draft',
                        'to_status' => 'submitted',
                        'created_at' => $proposal->submitted_at,
                        'updated_at' => $proposal->submitted_at,
                    ]);
                }
                if ($proposal->reviewed_at) {
                    DB::table('budget_proposal_events')->insert([
                        'budget_proposal_id' => $proposal->id,
                        'actor_id' => $proposal->reviewed_by,
                        'action' => 'review_started',
                        'from_status' => 'submitted',
                        'to_status' => 'under_review',
                        'created_at' => $proposal->reviewed_at,
                        'updated_at' => $proposal->reviewed_at,
                    ]);
                }
                if ($proposal->decided_at) {
                    $action = match ($proposal->status) {
                        'approved' => 'approved',
                        'rejected' => 'rejected',
                        default => 'returned',
                    };
                    DB::table('budget_proposal_events')->insert([
                        'budget_proposal_id' => $proposal->id,
                        'actor_id' => $proposal->decided_by,
                        'action' => $action,
                        'from_status' => 'under_review',
                        'to_status' => $proposal->status,
                        'note' => $proposal->decision_note,
                        'created_at' => $proposal->decided_at,
                        'updated_at' => $proposal->decided_at,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_proposal_events');
    }
};
