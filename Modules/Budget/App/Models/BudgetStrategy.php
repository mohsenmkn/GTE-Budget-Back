<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Morilog\Jalali\Jalalian;

class BudgetStrategy extends Model
{
    protected $fillable = ['code', 'title', 'description', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function getStartsOnJalaliAttribute(): ?string { return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null; }
    public function getEndsOnJalaliAttribute(): ?string { return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null; }

    public function objectives(): HasMany
    {
        return $this->hasMany(BudgetObjective::class, 'strategy_id')->orderBy('id');
    }
}
