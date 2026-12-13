<?php

namespace Modules\Budget\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Morilog\Jalali\Jalalian;
use Modules\HR\App\Models\OrganizationalUnit;

class BudgetActivity extends Model
{
    protected $fillable = ['project_id', 'organizational_unit_id', 'code', 'title', 'description', 'output_unit', 'planned_quantity', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['planned_quantity' => 'decimal:3', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    protected $appends = ['starts_on_jalali', 'ends_on_jalali'];

    public function getStartsOnJalaliAttribute(): ?string { return $this->starts_on ? Jalalian::fromDateTime($this->starts_on)->format('Y/m/d') : null; }
    public function getEndsOnJalaliAttribute(): ?string { return $this->ends_on ? Jalalian::fromDateTime($this->ends_on)->format('Y/m/d') : null; }

    public function project(): BelongsTo
    {
        return $this->belongsTo(BudgetProject::class, 'project_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }
}
