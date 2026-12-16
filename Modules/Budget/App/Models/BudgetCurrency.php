<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetCurrency extends Model
{
    protected $table = 'budget_currencies';
    protected $fillable = ['code', 'name', 'symbol', 'decimal_places', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'decimal_places' => 'integer'];

    public function cycles(): HasMany
    {
        return $this->hasMany(BudgetCycle::class, 'currency_id');
    }
}
