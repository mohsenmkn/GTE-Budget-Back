<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Morilog\Jalali\Jalalian;
use Modules\Auth\App\Models\User;

class BudgetCycle extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = ['name', 'fiscal_year', 'currency_id', 'currency_ids', 'starts_on', 'ends_on', 'status', 'created_by'];

    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'currency_ids' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(BudgetVersion::class, 'budget_cycle_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(BudgetCurrency::class, 'currency_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(BudgetProposal::class, 'budget_cycle_id');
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
