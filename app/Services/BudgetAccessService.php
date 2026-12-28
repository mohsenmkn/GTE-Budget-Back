<?php

namespace App\Services;

use Modules\Auth\App\Models\User;
use Modules\HR\App\Models\EmployeePosition;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class BudgetAccessService
{
    public function canEnter(User $user): bool
    {
        return $user->can('budget.access.enter')
            && ($user->can('budget.access.manage') || $this->hasEligiblePosition($user));
    }

    /** ورود و بازیابی رمز برای پیشنهاد بودجه فقط برای سرپرستان واحد مجاز است. */
    public function canUseSupervisorAuth(User $user): bool
    {
        if (!$user->is_active || $user->isContractor()) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        $position = $this->resolvePosition($user);
        if (!$position || !$position->organizational_unit_id || !$position->unit?->is_active) {
            return false;
        }

        $title = $this->normalize($position->post_title ?: $position->job_title ?: '');

        return str_contains($title, 'سرپرست');
    }

    public function ensureProposalRole(User $user): void
    {
        $guard = config('rbac.guard', 'web');
        $roleName = 'بودجه - ثبت پیشنهاد واحد';
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => $guard]);

        $permissionNames = [
            'budget.access.enter', 'budget.cycles.read', 'budget.planning.read',
            'budget.proposals.create', 'budget.proposals.update', 'budget.proposals.submit',
            'budget.reports.read', 'budget.strategy.read', 'budget.performance.read',
            'budget.performance.create', 'budget.performance.update', 'budget.performance.submit',
        ];
        $permissions = Permission::query()
            ->where('guard_name', $guard)
            ->whereIn('name', $permissionNames)
            ->get();
        if ($permissions->isNotEmpty() && $role->permissions()->count() === 0) {
            $role->syncPermissions($permissions);
        }

        if (!$user->hasRole($roleName, $guard)) {
            $user->assignRole($role);
        }
    }

    private function resolvePosition(User $user): ?EmployeePosition
    {
        $position = $user->employeePosition()->with('unit')->first();
        if ($position) {
            return $position;
        }

        if (!$user->personnel_code) {
            return null;
        }

        $position = EmployeePosition::query()
            ->with('unit')
            ->where('personnel_code', $user->personnel_code)
            ->first();
        if ($position && !$position->user_id) {
            $position->forceFill(['user_id' => $user->id])->save();
        }

        return $position;
    }

    private function hasEligiblePosition(User $user): bool
    {
        $position = $this->resolvePosition($user);
        if (!$position || !$position->organizational_unit_id || !$position->unit?->is_active) {
            return false;
        }

        $title = $this->normalize($position->post_title ?: $position->job_title ?: '');
        if (str_contains($title, 'کارشناس') || str_contains($title, 'کارمند')) {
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
        $value = str_replace(['ي', 'ى', 'ئ', 'ك', 'ة', 'ۀ', "\u{200c}", "\u{200f}"], ['ی', 'ی', 'ی', 'ک', 'ه', 'ه', '', ''], $value);

        return preg_replace('/\s+/u', '', $value) ?? $value;
    }
}
