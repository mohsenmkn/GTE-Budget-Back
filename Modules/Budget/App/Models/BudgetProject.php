<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Morilog\Jalali\Jalalian;

class BudgetProject extends Model
{
    protected $fillable = ['program_id', 'code', 'title', 'description', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function getStartsOnJalaliAttribute(): ?string { return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null; }
    public function getEndsOnJalaliAttribute(): ?string { return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null; }

    public function program(): BelongsTo
    {
        return $this->belongsTo(BudgetProgram::class, 'program_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(BudgetActivity::class, 'project_id')->orderBy('id');
    }
}
