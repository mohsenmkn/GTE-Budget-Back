<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Auth\App\Models\User;

class BudgetProposalEvent extends Model
{
    protected $fillable = [
        'budget_proposal_id',
        'actor_id',
        'action',
        'from_status',
        'to_status',
        'note',
    ];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(BudgetProposal::class, 'budget_proposal_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
