<?php

use Illuminate\Support\Facades\Route;
use Modules\Budget\App\Http\Controllers\BudgetCycleController;

Route::middleware(['auth:sanctum', 'user.can_login'])
    ->prefix('v1/budget')
    ->name('budget.')
    ->group(function () {
        Route::get('/cycles', [BudgetCycleController::class, 'index'])
            ->middleware('permission:budget.cycles.read');
        Route::post('/cycles', [BudgetCycleController::class, 'store'])
            ->middleware('permission:budget.cycles.create');
        Route::get('/cycles/{cycle}', [BudgetCycleController::class, 'show'])
            ->middleware('permission:budget.cycles.read');
        Route::put('/cycles/{cycle}', [BudgetCycleController::class, 'update'])
            ->middleware('permission:budget.cycles.update');
        Route::delete('/cycles/{cycle}', [BudgetCycleController::class, 'destroy'])
            ->middleware('permission:budget.cycles.delete');
    });
