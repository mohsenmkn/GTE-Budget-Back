<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // پاکسازی کش برای اطمینان از اعمال تغییرات
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('rbac.guard', 'web');
        $allPermissions = Permission::where('guard_name', $guard)->get();

        // 1. نقش Super Admin (دسترسی به همه چیز)
        $superAdmin = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => $guard]);
        $superAdmin->syncPermissions($allPermissions);

        $budgetRoles = [
            'بودجه - مشاهده و گزارش واحد' => [
                'budget.access.enter',
                'budget.cycles.read',
                'budget.planning.read',
                'budget.reports.read',
                'budget.strategy.read',
                'budget.performance.read',
            ],
            'بودجه - ثبت پیشنهاد واحد' => [
                'budget.access.enter',
                'budget.cycles.read',
                'budget.planning.read',
                'budget.proposals.create',
                'budget.proposals.update',
                'budget.proposals.submit',
                'budget.reports.read',
                'budget.strategy.read',
                'budget.performance.read',
                'budget.performance.create',
                'budget.performance.update',
                'budget.performance.submit',
            ],
            'بودجه - مدیریت دوره، نسخه و سناریو' => [
                'budget.access.enter',
                'budget.access.manage',
                'budget.cycles.read',
                'budget.cycles.create',
                'budget.cycles.update',
                'budget.planning.read',
                'budget.planning.create',
                'budget.planning.update',
                'budget.reports.read',
                'budget.strategy.read',
                'budget.strategy.create',
                'budget.strategy.update',
                'budget.strategy.delete',
                'budget.performance.read',
                'budget.performance.create',
                'budget.performance.update',
                'budget.performance.submit',
            ],
            'بودجه - بررسی پیشنهادها' => [
                'budget.access.enter',
                'budget.access.manage',
                'budget.cycles.read',
                'budget.planning.read',
                'budget.proposals.review',
                'budget.reports.read',
                'budget.strategy.read',
                'budget.performance.read',
                'budget.performance.create',
                'budget.performance.update',
                'budget.performance.review',
            ],
            'بودجه - تصویب پیشنهادها' => [
                'budget.access.enter',
                'budget.access.manage',
                'budget.cycles.read',
                'budget.planning.read',
                'budget.proposals.decide',
                'budget.reports.read',
                'budget.strategy.read',
                'budget.performance.read',
                'budget.performance.create',
                'budget.performance.update',
                'budget.performance.decide',
            ],
        ];

        $budgetRoles['بودجه - برنامه‌ریزی راهبردی'] = [
            'budget.access.enter',
            'budget.access.manage',
            'budget.cycles.read',
            'budget.planning.read',
            'budget.reports.read',
            'budget.strategy.read',
            'budget.strategy.create',
            'budget.strategy.update',
            'budget.strategy.delete',
            'budget.performance.read',
            'budget.performance.create',
            'budget.performance.update',
            'budget.performance.submit',
            'budget.performance.review',
            'budget.performance.decide',
        ];

        foreach ($budgetRoles as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => $guard]);
            $role->syncPermissions(array_values(array_intersect($rolePermissions, $allPermissions->pluck('name')->all())));
        }

        // 2. نقش Admin (دسترسی به همه چیز جز مدیریت کاربران و بخش Auth)
//        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => $guard]);
//        $adminPermissions = $allPermissions->filter(function ($permission) {
//            return !str_starts_with($permission->name, 'auth.') &&
//                !str_starts_with($permission->name, 'users.');
//        });
//        $admin->syncPermissions($adminPermissions);

        // 3. نقش Manager (دسترسی کامل به عملیات ماژول‌ها، بدون حذف و بخش مالی حساس)
//        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => $guard]);
//        $managerPermissions = $allPermissions->filter(function ($permission) {
//            $isDangerous = str_contains($permission->name, 'delete') ||
//                str_contains($permission->name, 'approve') ||
//                str_starts_with($permission->name, 'auth.');
//            return !$isDangerous;
//        });
//        $manager->syncPermissions($managerPermissions);

        // 4. نقش Viewer (فقط مشاهده)
//        $viewer = Role::firstOrCreate(['name' => 'viewer', 'guard_name' => $guard]);
//        $viewerPermissions = $allPermissions->filter(function ($permission) {
//            return str_contains($permission->name, '.read') ||
//                str_contains($permission->name, '.view');
//        });
//        $viewer->syncPermissions($viewerPermissions);

//        // ✅ 5. نقش Employee (پرسنل عادی: فقط داشبورد و مشاهده فیش حقوقی)
//        $employee = Role::firstOrCreate(['name' => 'پرسنل', 'guard_name' => $guard]);
//        $employeePermissions = $allPermissions->filter(function ($permission) {
//            return $permission->name === 'dashboard.view' ||
//                $permission->name === 'Payroll.view';
//        });
//        $employee->syncPermissions($employeePermissions);

        $this->command->info('✅ نقش‌ها و دسترسی‌ها با موفقیت به‌روزرسانی شدند.');
    }
}
