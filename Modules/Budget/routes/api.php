<?php

use Illuminate\Support\Facades\Route;
use Modules\Budget\App\Http\Controllers\BudgetCycleController;
use Modules\Budget\App\Http\Controllers\BudgetPerformanceController;
use Modules\Budget\App\Http\Controllers\BudgetPlanningController;
use Modules\Budget\App\Http\Controllers\BudgetStrategyController;
use Modules\Budget\App\Http\Controllers\BudgetMoneySettingsController;
use Modules\Budget\App\Http\Middleware\ScaleBudgetMoney;

Route::middleware(['auth:sanctum', 'user.can_login', 'permission:budget.access.enter', 'budget.position', ScaleBudgetMoney::class])
    ->prefix('v1/budget')
    ->name('budget.')
    ->group(function () {
        Route::get('/dashboard', [BudgetPlanningController::class, 'dashboard'])
            ->middleware('permission:budget.planning.read');
        Route::get('/money-settings', [BudgetMoneySettingsController::class, 'show'])
            ->middleware('permission:budget.planning.read');
        Route::get('/currency-assets', [BudgetMoneySettingsController::class, 'assets'])
            ->middleware('permission:budget.planning.read');
        Route::put('/money-settings', [BudgetMoneySettingsController::class, 'update'])
            ->middleware('permission:budget.cycles.update');
        Route::post('/currencies', [BudgetMoneySettingsController::class, 'storeCurrency'])
            ->middleware('permission:budget.cycles.update');
        Route::get('/reports/{cycle}', [BudgetPlanningController::class, 'report'])
            ->middleware('permission:budget.reports.read');
        Route::get('/reports/{cycle}/export', [BudgetPlanningController::class, 'exportReport'])
            ->middleware('permission:budget.reports.read');
        Route::get('/strategic-plans/tree', [BudgetStrategyController::class, 'tree'])
            ->middleware('permission:budget.strategy.read');
        Route::get('/strategic-plans/{entity}/next-code', [BudgetStrategyController::class, 'nextCode'])
            ->middleware('permission:budget.strategy.create');
        Route::post('/strategic-plans/{entity}', [BudgetStrategyController::class, 'store'])
            ->middleware('permission:budget.strategy.create');
        Route::put('/strategic-plans/{entity}/{record}', [BudgetStrategyController::class, 'update'])
            ->middleware('permission:budget.strategy.update');
        Route::delete('/strategic-plans/{entity}/{record}', [BudgetStrategyController::class, 'destroy'])
            ->middleware('permission:budget.strategy.delete');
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

        Route::get('/cycles/{cycle}/versions', [BudgetPlanningController::class, 'versions'])
            ->middleware('permission:budget.planning.read');
        Route::get('/cycles/{cycle}/periods', [BudgetPlanningController::class, 'periods'])
            ->middleware('permission:budget.planning.read');
        Route::post('/cycles/{cycle}/versions', [BudgetPlanningController::class, 'storeVersion'])
            ->middleware('permission:budget.planning.create');
        Route::post('/cycles/{cycle}/versions/{version}/scenarios', [BudgetPlanningController::class, 'storeScenario'])
            ->middleware('permission:budget.planning.create');
        Route::get('/cycles/{cycle}/proposals', [BudgetPlanningController::class, 'proposals'])
            ->middleware('permission:budget.planning.read');
        Route::post('/cycles/{cycle}/proposals', [BudgetPlanningController::class, 'storeProposal'])
            ->middleware('permission:budget.proposals.create');
        Route::put('/cycles/{cycle}/proposals/{proposal}', [BudgetPlanningController::class, 'updateProposal'])
            ->middleware('permission:budget.proposals.update');
        Route::post('/cycles/{cycle}/proposals/{proposal}/submit', [BudgetPlanningController::class, 'submitProposal'])
            ->middleware('permission:budget.proposals.submit');
        Route::post('/cycles/{cycle}/proposals/{proposal}/review', [BudgetPlanningController::class, 'startProposalReview'])
            ->middleware('permission:budget.proposals.review');
        Route::post('/cycles/{cycle}/proposals/{proposal}/decision', [BudgetPlanningController::class, 'decideProposal'])
            ->middleware('permission:budget.proposals.decide');
        Route::get('/proposal-experts', [BudgetPlanningController::class, 'expertReviewers'])
            ->middleware('permission:budget.proposals.decide');
        Route::post('/cycles/{cycle}/proposals/{proposal}/experts', [BudgetPlanningController::class, 'assignProposalExperts'])
            ->middleware('permission:budget.proposals.decide');
        Route::get('/proposal-experts', [BudgetPlanningController::class, 'expertReviewers'])
            ->middleware('permission:budget.proposals.decide');
        Route::post('/cycles/{cycle}/proposals/{proposal}/experts', [BudgetPlanningController::class, 'assignProposalExperts'])
            ->middleware('permission:budget.proposals.decide');
        Route::get('/organizational-units', [BudgetPlanningController::class, 'units'])
            ->middleware('permission:budget.planning.read');
        Route::get('/activities', [BudgetPlanningController::class, 'activities'])
            ->middleware('permission:budget.planning.read');
        Route::get('/performance/worklist', [BudgetPerformanceController::class, 'worklist'])
            ->middleware('permission:budget.performance.read');
        Route::get('/performance/{cycle}/summary', [BudgetPerformanceController::class, 'summary'])
            ->middleware('permission:budget.performance.read');
        Route::get('/performance/{cycle}/summary/export', [BudgetPerformanceController::class, 'exportSummaryExcel'])
            ->middleware('permission:budget.performance.read');
        Route::get('/performance/{cycle}', [BudgetPerformanceController::class, 'show'])
            ->middleware('permission:budget.performance.read');
        Route::post('/performance/{cycle}/activities', [BudgetPerformanceController::class, 'saveActivity'])
            ->middleware('permission:budget.performance.create|budget.performance.update');
        Route::post('/performance/{cycle}/kpis', [BudgetPerformanceController::class, 'saveKpi'])
            ->middleware('permission:budget.performance.create|budget.performance.update');
        Route::post('/performance/{cycle}/submit', [BudgetPerformanceController::class, 'submit'])
            ->middleware('permission:budget.performance.submit');
        Route::post('/performance/{cycle}/review', [BudgetPerformanceController::class, 'startReview'])
            ->middleware('permission:budget.performance.review');
        Route::post('/performance/{cycle}/decision', [BudgetPerformanceController::class, 'decide'])
            ->middleware('permission:budget.performance.decide');
    });
