<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Auth\App\Models\User;

class BudgetPerformanceEvent extends Model
{
    protected $fillable = ['budget_performance_submission_id', 'actor_id', 'action', 'from_status', 'to_status', 'note'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
