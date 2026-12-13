<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetProposalItem extends Model
{
    protected $fillable = [
        'budget_proposal_id', 'activity_id', 'sort_order', 'title', 'description', 'unit',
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

    public function activity(): BelongsTo
    {
        return $this->belongsTo(BudgetActivity::class, 'activity_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(BudgetProposalItemPeriod::class, 'budget_proposal_item_id')->orderBy('period_number');
    }
}
