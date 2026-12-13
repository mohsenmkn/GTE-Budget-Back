<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Morilog\Jalali\Jalalian;

class BudgetObjective extends Model
{
    protected $fillable = ['strategy_id', 'code', 'title', 'description', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function getStartsOnJalaliAttribute(): ?string { return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null; }
    public function getEndsOnJalaliAttribute(): ?string { return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null; }

    public function strategy(): BelongsTo
    {
        return $this->belongsTo(BudgetStrategy::class, 'strategy_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(BudgetKpi::class, 'objective_id')->orderBy('id');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(BudgetProgram::class, 'objective_id')->orderBy('id');
    }
}
