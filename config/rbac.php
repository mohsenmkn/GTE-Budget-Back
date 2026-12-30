<?php

return array (
  'guard' => 'web',
  'modules' =>
  array (
    'budget.access' =>
    array (
      0 => 'enter',
      1 => 'manage',
    ),
    'budget.cycles' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
    ),
    'budget.planning' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
    ),
    'budget.proposals' =>
    array (
      0 => 'create',
      1 => 'update',
      2 => 'submit',
      3 => 'review',
      4 => 'decide',
    ),
    'budget.reports' =>
    array (
      0 => 'read',
    ),
    'budget.strategy' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
    ),
    'budget.performance' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'submit',
      4 => 'review',
      5 => 'decide',
    ),
    'dashboard' =>
    array (
      0 => 'view',
    ),
    'auth' =>
    array (
      0 => 'manage',
      1 => 'view_users',
    ),
    'users' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
    ),
    'roles' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
    ),
    'permissions' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
    ),
    'AdminHr' =>
    array (
      0 => 'view',
    ),
    'hr' =>
    array (
      0 => 'view',
      1 => 'manage',
    ),
    'groups' =>
    array (
      0 => 'read',
      1 => 'create',
      2 => 'update',
      3 => 'delete',
      4 => 'assign_users',
    ),
      'acl' =>
          array (
              0 => 'read',
              1 => 'create',
              2 => 'update',
              3 => 'delete',
          ),
  ),
  'labels' =>
  array (
    'module_names' =>
    array (
      'budget.access' => 'دسترسی به سامانه بودجه‌ریزی',
      'budget.cycles' => 'دوره‌های بودجه‌ریزی',
      'budget.planning' => 'نسخه‌ها، سناریوها و پیشنهادهای بودجه',
      'budget.proposals' => 'گردش بررسی پیشنهادهای بودجه',
      'budget.reports' => 'گزارش‌های بودجه',
      'budget.strategy' => 'استراتژی، اهداف، شاخص‌ها، برنامه‌ها، پروژه‌ها و فعالیت‌ها',
      'budget.performance' => 'ثبت و گزارش عملکرد فعالیت‌ها و شاخص‌ها',
      'dashboard' => 'داشبورد',
      'auth' => 'احراز هویت',
      'permissions' => 'دسترسی ها',
      'users' => 'مدیریت کاربران',
      'roles' => 'نقش‌ها و دسترسی‌ها',
      'AdminPayroll' => 'مدیر فیش حقوقی',
      'Payroll' => 'فیش حقوقی',
      'AdminHr' => 'مدیریت کنترل تردد',
      'hr' => 'منابع انسانی',
      'groups' => 'گروه‌های کاربری',
    ),
    'actions' =>
    array (
      'read' => 'مشاهده',
      'create' => 'ایجاد',
      'update' => 'ویرایش',
      'delete' => 'حذف',
      'view' => 'نمایش',
      'manage' => 'مدیریت کل',
      'enter' => 'ورود به',
      'view_users' => 'مشاهده کاربران',
      'assign_users' => 'اختصاص کاربران',
      'submit' => 'ارسال',
      'review' => 'بررسی',
      'decide' => 'تصمیم‌گیری',
    ),
  ),
);
