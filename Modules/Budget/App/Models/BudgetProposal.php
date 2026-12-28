<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\HR\App\Models\OrganizationalUnit;

class BudgetProposal extends Model
{
    protected $fillable = [
        'budget_cycle_id', 'budget_version_id', 'budget_scenario_id', 'organizational_unit_id',
        'title', 'description', 'requested_amount', 'status', 'created_by',
        'submitted_at', 'reviewed_at', 'reviewed_by', 'decided_at', 'decided_by', 'decision_note', 'workflow_stage', 'current_approver_id',
    ];

    protected $casts = [
        'requested_amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BudgetCycle::class, 'budget_cycle_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'budget_version_id');
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(BudgetScenario::class, 'budget_scenario_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BudgetProposalItem::class, 'budget_proposal_id')->orderBy('sort_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BudgetProposalEvent::class, 'budget_proposal_id')->orderBy('created_at')->orderBy('id');
    }

    public function expertAssignments(): HasMany
    {
        return $this->hasMany(BudgetProposalExpertAssignment::class, 'budget_proposal_id');
    }

    public function currentApprover(): BelongsTo
    {
        return $this->belongsTo(\Modules\Auth\App\Models\User::class, 'current_approver_id');
    }
}
