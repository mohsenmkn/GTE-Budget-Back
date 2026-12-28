<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Budget\App\Models\BudgetCurrency;
use Modules\Budget\App\Models\BudgetMoneySettings;

class BudgetProposalItem extends Model
{
    protected $appends = ['amount_irr'];
    protected $fillable = [
        'budget_proposal_id', 'currency_id', 'activity_id', 'sort_order', 'title', 'description', 'unit',
        'quantity', 'unit_price', 'amount',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(BudgetProposal::class, 'budget_proposal_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(BudgetCurrency::class, 'currency_id');
    }

    public function getAmountIrrAttribute(): ?float
    {
        if ($this->amount === null) return null;
        if (($this->currency?->code ?? 'IRR') === 'IRR') return (float) $this->amount;
        $rate = BudgetMoneySettings::current()->manual_dollar_rate_irr;
        return $rate === null ? null : round((float) $this->amount * (float) $rate, 2);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(BudgetActivity::class, 'activity_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(BudgetProposalItemPeriod::class, 'budget_proposal_item_id')->orderBy('period_number');
    }
}
