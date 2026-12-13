<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Morilog\Jalali\Jalalian;

class BudgetProposalItemPeriod extends Model
{
    protected $fillable = ['budget_proposal_item_id', 'period_number', 'starts_on', 'ends_on', 'amount'];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(BudgetProposalItem::class, 'budget_proposal_item_id');
    }

    public function getStartsOnJalaliAttribute(): ?string
    {
        return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null;
    }

    public function getEndsOnJalaliAttribute(): ?string
    {
        return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null;
    }
}
