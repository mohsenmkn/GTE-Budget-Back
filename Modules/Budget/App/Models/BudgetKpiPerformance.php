<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetKpiPerformance extends Model
{
    protected $fillable = ['budget_cycle_id', 'organizational_unit_id', 'kpi_id', 'period_number', 'actual_value', 'note', 'recorded_by'];
    protected $casts = ['actual_value' => 'decimal:3'];

    public function kpi(): BelongsTo { return $this->belongsTo(BudgetKpi::class, 'kpi_id'); }
}
