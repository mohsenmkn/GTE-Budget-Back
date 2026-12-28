<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetMoneySettings extends Model
{
    protected $table = 'budget_money_settings';
    protected $fillable = ['default_currency_id', 'display_scale', 'scale_label', 'manual_dollar_rate_irr'];
    protected $casts = ['display_scale' => 'integer', 'manual_dollar_rate_irr' => 'decimal:2'];

    public static function current(): self
    {
        return static::query()->with('defaultCurrency')->firstOrFail();
    }

    public function defaultCurrency(): BelongsTo
    {
        return $this->belongsTo(BudgetCurrency::class, 'default_currency_id');
    }
}
