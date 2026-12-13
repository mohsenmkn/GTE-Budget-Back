<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Morilog\Jalali\Jalalian;

class BudgetProgram extends Model
{
    protected $fillable = ['objective_id', 'code', 'title', 'description', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function getStartsOnJalaliAttribute(): ?string { return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null; }
    public function getEndsOnJalaliAttribute(): ?string { return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null; }

    public function objective(): BelongsTo
    {
        return $this->belongsTo(BudgetObjective::class, 'objective_id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(BudgetProject::class, 'program_id')->orderBy('id');
    }
}
