<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetActivityPerformance extends Model
{
    protected $fillable = ['budget_cycle_id', 'organizational_unit_id', 'activity_id', 'period_number', 'actual_quantity', 'actual_amount', 'note', 'recorded_by'];
    protected $casts = ['actual_quantity' => 'decimal:3', 'actual_amount' => 'decimal:2'];

    public function activity(): BelongsTo { return $this->belongsTo(BudgetActivity::class, 'activity_id'); }
}
