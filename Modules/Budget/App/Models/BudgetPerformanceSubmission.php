<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetPerformanceSubmission extends Model
{
    protected $fillable = ['budget_cycle_id', 'organizational_unit_id', 'period_number', 'status', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'decided_by', 'decided_at', 'decision_note'];
    protected $casts = ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'decided_at' => 'datetime'];

    public function events(): HasMany
    {
        return $this->hasMany(BudgetPerformanceEvent::class, 'budget_performance_submission_id')->orderBy('created_at')->orderBy('id');
    }
}
