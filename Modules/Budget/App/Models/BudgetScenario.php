<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetScenario extends Model
{
    protected $fillable = ['budget_version_id', 'name', 'status', 'assumptions'];

    public function version(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'budget_version_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(BudgetProposal::class, 'budget_scenario_id');
    }
}
