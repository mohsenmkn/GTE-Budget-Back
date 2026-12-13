<?php

namespace App\Services;

use Modules\Auth\App\Models\User;

class BudgetAccessService
{
    public function canEnter(User $user): bool
    {
        return $user->can('budget.access.enter')
            && ($user->can('budget.access.manage') || $this->hasEligiblePosition($user));
    }

    private function hasEligiblePosition(User $user): bool
    {
        $position = $user->employeePosition;
        if (!$position || !$position->organizational_unit_id || !$position->unit?->is_active) {
            return false;
        }

        $title = $this->normalize($position->post_title ?: $position->job_title ?: '');
        if (str_contains($title, 'کارشناس') || str_contains($title, 'کاردان')) {
            return false;
        }

        foreach (['سرپرست', 'رئیس', 'رییس', 'مدیر', 'معاون'] as $allowedTitle) {
            if (str_contains($title, $allowedTitle)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace(['ي', 'ك', "\u{200c}", "\u{200f}"], ['ی', 'ک', '', ''], $value);

        return preg_replace('/\s+/u', '', $value) ?? $value;
    }
}
