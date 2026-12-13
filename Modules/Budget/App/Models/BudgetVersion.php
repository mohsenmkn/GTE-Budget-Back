<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetVersion extends Model
{
    protected $fillable = ['budget_cycle_id', 'name', 'code', 'status', 'description', 'created_by'];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BudgetCycle::class, 'budget_cycle_id');
    }

    public function scenarios(): HasMany
    {
        return $this->hasMany(BudgetScenario::class, 'budget_version_id')->orderBy('id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(BudgetProposal::class, 'budget_version_id');
    }
}
