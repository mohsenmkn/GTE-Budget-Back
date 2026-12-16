<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\HR\App\Models\OrganizationalUnit;

class BudgetKpi extends Model
{
    protected $fillable = ['objective_id', 'organizational_unit_id', 'code', 'title', 'description', 'unit_of_measure', 'baseline_value', 'target_value', 'frequency', 'data_source', 'is_active'];

    protected $casts = ['baseline_value' => 'decimal:3', 'target_value' => 'decimal:3', 'is_active' => 'boolean'];

    public function objective(): BelongsTo
    {
        return $this->belongsTo(BudgetObjective::class, 'objective_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }
}
