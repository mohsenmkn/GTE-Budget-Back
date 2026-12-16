<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Budget\App\Exports\BudgetPerformanceExport;
use Modules\Budget\App\Models\BudgetActivity;
use Modules\Budget\App\Models\BudgetActivityPerformance;
use Modules\Budget\App\Models\BudgetCycle;
use Modules\Budget\App\Models\BudgetKpi;
use Modules\Budget\App\Models\BudgetKpiPerformance;
use Modules\Budget\App\Models\BudgetMoneySettings;
use Modules\Budget\App\Models\BudgetPerformanceEvent;
use Modules\Budget\App\Models\BudgetPerformanceSubmission;
use Modules\Budget\App\Models\BudgetProposalItem;

class BudgetPerformanceController extends Controller
{
    public function worklist(Request $request): JsonResponse
    {
        $user = $request->user();
        $tasks = collect();
        $baseQuery = fn () => DB::table('budget_performance_submissions as submissions')
            ->join('budget_cycles as cycles', 'cycles.id', '=', 'submissions.budget_cycle_id')
            ->join('organizational_units as units', 'units.id', '=', 'submissions.organizational_unit_id')
            ->whereNull('cycles.deleted_at')
            ->leftJoin('users as submitters', 'submitters.id', '=', 'submissions.submitted_by')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'submissions.reviewed_by')
            ->select([
                'submissions.id', 'submissions.budget_cycle_id as cycle_id', 'cycles.name as cycle_name',
                'cycles.fiscal_year', 'submissions.organizational_unit_id', 'units.title as unit_title',
                'submissions.period_number', 'submissions.status', 'submissions.submitted_at',
                'submissions.reviewed_at', 'submissions.decision_note', 'submissions.submitted_by',
                'submissions.reviewed_by', 'submitters.name as submitter_name', 'reviewers.name as reviewer_name',
            ]);

        if ($user->can('budget.performance.review')) {
            $items = $baseQuery()->where('submissions.status', 'submitted')
                ->where(function ($query) use ($user) {
                    $query->whereNull('submissions.submitted_by')->orWhere('submissions.submitted_by', '!=', $user->id);
                })->get()->each(fn ($item) => $item->action = 'review');
            $tasks = $tasks->concat($items);
        }

        if ($user->can('budget.performance.decide')) {
            $items = $baseQuery()->where('submissions.status', 'under_review')
                ->where(function ($query) use ($user) {
                    $query->whereNull('submissions.reviewed_by')->orWhere('submissions.reviewed_by', '!=', $user->id);
                })->get()->each(fn ($item) => $item->action = 'decide');
            $tasks = $tasks->concat($items);
        }

        if ($user->can('budget.performance.submit')) {
            $query = $baseQuery()->where('submissions.status', 'returned')
                ->where('submissions.submitted_by', $user->id);
            if (!$this->canViewAllUnits($user)) {
                $assignedUnitId = $user->employeePosition?->organizational_unit_id;
                $query->where('submissions.organizational_unit_id', $assignedUnitId ?: 0);
            }
            $items = $query->get()->each(fn ($item) => $item->action = 'correct');
            $tasks = $tasks->concat($items);
        }

        $tasks = $tasks->sortByDesc('submitted_at')->values();
        return response()->json(['data' => [
            'items' => $tasks,
            'counts' => [
                'total' => $tasks->count(),
                'review' => $tasks->where('action', 'review')->count(),
                'decide' => $tasks->where('action', 'decide')->count(),
                'correct' => $tasks->where('action', 'correct')->count(),
            ],
        ]]);
    }

    public function show(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $unitId = $this->unitId($request, $request->query('unit_id'));
        $periods = app(BudgetPlanningController::class)->buildCyclePeriods($cycle);
        $activityBudget = BudgetProposalItem::query()
            ->join('budget_proposals', 'budget_proposals.id', '=', 'budget_proposal_items.budget_proposal_id')
            ->join('budget_proposal_item_periods', 'budget_proposal_item_periods.budget_proposal_item_id', '=', 'budget_proposal_items.id')
            ->where('budget_proposals.budget_cycle_id', $cycle->id)
            ->where('budget_proposals.organizational_unit_id', $unitId)
            ->where('budget_proposals.status', 'approved')
            ->select('budget_proposal_items.activity_id', 'budget_proposal_item_periods.period_number')
            ->selectRaw('SUM(budget_proposal_item_periods.amount) as approved_amount')
            ->groupBy('budget_proposal_items.activity_id', 'budget_proposal_item_periods.period_number')
            ->get()->keyBy(fn ($row) => $row->activity_id . ':' . $row->period_number);

        $activityEntries = BudgetActivityPerformance::query()->where('budget_cycle_id', $cycle->id)
            ->where('organizational_unit_id', $unitId)->get()->keyBy(fn ($row) => $row->activity_id . ':' . $row->period_number);
        $activities = BudgetActivity::query()->with(['unit:id,title', 'project.program.objective'])
            ->where('is_active', true)
            ->where('organizational_unit_id', $unitId)
            ->orderBy('code')->get()->map(function (BudgetActivity $activity) use ($periods, $activityBudget, $activityEntries) {
                return [
                    'id' => $activity->id,
                    'code' => $activity->code,
                    'title' => $activity->title,
                    'output_unit' => $activity->output_unit,
                    'planned_quantity' => $activity->planned_quantity,
                    'objective_title' => $activity->project?->program?->objective?->title,
                    'program_title' => $activity->project?->program?->title,
                    'project_title' => $activity->project?->title,
                    'periods' => array_map(function ($period) use ($activity, $activityBudget, $activityEntries) {
                        $key = $activity->id . ':' . $period['period_number'];
                        $entry = $activityEntries->get($key);
                        return $period + [
                            'approved_amount' => (float) ($activityBudget->get($key)?->approved_amount ?? 0),
                            'actual_amount' => $entry ? (float) $entry->actual_amount : null,
                            'actual_quantity' => $entry?->actual_quantity,
                            'note' => $entry?->note,
                        ];
                    }, $periods),
                ];
            });

        $kpiEntries = BudgetKpiPerformance::query()->where('budget_cycle_id', $cycle->id)
            ->where('organizational_unit_id', $unitId)->get()->keyBy(fn ($row) => $row->kpi_id . ':' . $row->period_number);
        $submissions = BudgetPerformanceSubmission::query()->with('events.actor:id,name')
            ->where('budget_cycle_id', $cycle->id)->where('organizational_unit_id', $unitId)
            ->get()->keyBy('period_number');
        $periods = array_map(function ($period) use ($submissions) {
            $submission = $submissions->get($period['period_number']);
            $period['workflow'] = [
                'status' => $submission?->status ?? 'draft',
                'submitted_at' => $submission?->submitted_at,
                'reviewed_at' => $submission?->reviewed_at,
                'decided_at' => $submission?->decided_at,
                'decision_note' => $submission?->decision_note,
                'events' => $submission?->events ?? [],
            ];
            return $period;
        }, $periods);
        $kpis = BudgetKpi::query()->with(['objective:id,title', 'unit:id,title'])
            ->where('is_active', true)->where('organizational_unit_id', $unitId)->orderBy('code')->get()
            ->map(fn (BudgetKpi $kpi) => [
                'id' => $kpi->id,
                'code' => $kpi->code,
                'title' => $kpi->title,
                'objective_title' => $kpi->objective?->title,
                'organizational_unit_id' => $kpi->organizational_unit_id,
                'unit_title' => $kpi->unit?->title,
                'unit_of_measure' => $kpi->unit_of_measure,
                'baseline_value' => $kpi->baseline_value,
                'target_value' => $kpi->target_value,
                'frequency' => $kpi->frequency,
                'periods' => array_map(function ($period) use ($kpi, $kpiEntries) {
                    $entry = $kpiEntries->get($kpi->id . ':' . $period['period_number']);
                    return $period + ['actual_value' => $entry?->actual_value, 'note' => $entry?->note];
                }, $periods),
            ]);

        return response()->json(['data' => [
            'cycle' => ['id' => $cycle->id, 'name' => $cycle->name, 'currency' => $cycle->currency()->first(['id', 'code', 'name', 'symbol', 'decimal_places'])],
            'unit_id' => (int) $unitId,
            'periods' => $periods,
            'activities' => $activities,
            'kpis' => $kpis,
        ]]);
    }

    public function summary(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $filters = $request->validate([
            'unit_id' => ['nullable', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
            'version_id' => ['nullable', 'integer', Rule::exists('budget_versions', 'id')->where('budget_cycle_id', $cycle->id)],
            'scenario_id' => ['nullable', 'integer', 'exists:budget_scenarios,id'],
        ]);
        if (!empty($filters['scenario_id'])) {
            $scenarioQuery = DB::table('budget_scenarios as scenarios')
                ->join('budget_versions as versions', 'versions.id', '=', 'scenarios.budget_version_id')
                ->where('scenarios.id', $filters['scenario_id'])
                ->where('versions.budget_cycle_id', $cycle->id);
            if (!empty($filters['version_id'])) {
                $scenarioQuery->where('versions.id', $filters['version_id']);
            }
            if (!$scenarioQuery->exists()) {
                throw ValidationException::withMessages(['scenario_id' => 'سناریوی انتخاب‌شده با نسخه یا دوره مالی هم‌خوانی ندارد.']);
            }
        }
        $canViewAll = $this->canViewAllUnits($request->user());
        $selectedUnitId = $canViewAll
            ? (!empty($filters['unit_id']) ? $this->unitId($request, $filters['unit_id']) : null)
            : $this->unitId($request, $filters['unit_id'] ?? null);

        $units = DB::table('organizational_units')->where('is_active', true)
            ->when($selectedUnitId, fn ($query) => $query->where('id', $selectedUnitId))
            ->orderBy('title')->get(['id', 'title'])->keyBy('id');
        $unitIds = $units->keys()->map(fn ($id) => (int) $id)->all();
        $periods = app(BudgetPlanningController::class)->buildCyclePeriods($cycle);

        $activities = BudgetActivity::query()->with(['unit:id,title', 'project.program.objective'])
            ->where('is_active', true)->whereIn('organizational_unit_id', $unitIds)->orderBy('code')->get();
        $activityEntries = BudgetActivityPerformance::query()->where('budget_cycle_id', $cycle->id)
            ->whereIn('organizational_unit_id', $unitIds)->get()
            ->keyBy(fn ($entry) => $entry->organizational_unit_id . ':' . $entry->activity_id . ':' . $entry->period_number);
        $approvedAmounts = DB::table('budget_proposals as proposals')
            ->join('budget_proposal_items as items', 'items.budget_proposal_id', '=', 'proposals.id')
            ->join('budget_proposal_item_periods as allocations', 'allocations.budget_proposal_item_id', '=', 'items.id')
            ->where('proposals.budget_cycle_id', $cycle->id)->where('proposals.status', 'approved')
            ->when($filters['version_id'] ?? null, fn ($query, $versionId) => $query->where('proposals.budget_version_id', $versionId))
            ->when($filters['scenario_id'] ?? null, fn ($query, $scenarioId) => $query->where('proposals.budget_scenario_id', $scenarioId))
            ->whereIn('proposals.organizational_unit_id', $unitIds)
            ->select('proposals.organizational_unit_id', 'items.activity_id', 'allocations.period_number')
            ->selectRaw('SUM(allocations.amount) as approved_amount')
            ->groupBy('proposals.organizational_unit_id', 'items.activity_id', 'allocations.period_number')
            ->get()->keyBy(fn ($row) => $row->organizational_unit_id . ':' . $row->activity_id . ':' . $row->period_number);

        $kpis = BudgetKpi::query()->with(['objective:id,title', 'unit:id,title'])
            ->where('is_active', true)->whereIn('organizational_unit_id', $unitIds)->orderBy('code')->get();
        $kpiEntries = BudgetKpiPerformance::query()->where('budget_cycle_id', $cycle->id)
            ->whereIn('organizational_unit_id', $unitIds)->get()
            ->keyBy(fn ($entry) => $entry->organizational_unit_id . ':' . $entry->kpi_id . ':' . $entry->period_number);
        $submissions = BudgetPerformanceSubmission::query()->with('events.actor:id,name')
            ->where('budget_cycle_id', $cycle->id)->whereIn('organizational_unit_id', $unitIds)->get()
            ->keyBy(fn ($submission) => $submission->organizational_unit_id . ':' . $submission->period_number);

        $unitSummaries = $units->map(fn ($unit) => [
            'unit_id' => (int) $unit->id,
            'unit_title' => $unit->title,
            'approved_budget' => 0,
            'actual_expense' => 0,
            'activity_count' => 0,
            'activity_entries' => 0,
            'kpi_count' => 0,
            'kpi_entries' => 0,
            'periods' => array_fill_keys(array_column($periods, 'period_number'), [
                'approved_budget' => 0, 'actual_expense' => 0, 'activity_entries' => 0,
                'kpi_entries' => 0, 'workflow_status' => 'draft',
            ]),
        ])->all();

        $activityRows = $activities->map(function (BudgetActivity $activity) use ($periods, $activityEntries, $approvedAmounts, &$unitSummaries) {
            $unitId = (int) $activity->organizational_unit_id;
            $unitSummaries[$unitId]['activity_count']++;
            $logged = false;
            $activityPeriods = array_map(function ($period) use ($activity, $unitId, $activityEntries, $approvedAmounts, &$unitSummaries, &$logged) {
                $periodNumber = (int) $period['period_number'];
                $key = $unitId . ':' . $activity->id . ':' . $periodNumber;
                $entry = $activityEntries->get($key);
                $approved = (float) ($approvedAmounts->get($key)?->approved_amount ?? 0);
                $actual = $entry ? (float) $entry->actual_amount : null;
                if ($entry) {
                    $logged = true;
                    $unitSummaries[$unitId]['activity_entries']++;
                    $unitSummaries[$unitId]['periods'][$periodNumber]['activity_entries']++;
                }
                $unitSummaries[$unitId]['approved_budget'] += $approved;
                $unitSummaries[$unitId]['periods'][$periodNumber]['approved_budget'] += $approved;
                if ($actual !== null) {
                    $unitSummaries[$unitId]['actual_expense'] += $actual;
                    $unitSummaries[$unitId]['periods'][$periodNumber]['actual_expense'] += $actual;
                }
                return $period + [
                    'approved_amount' => $approved,
                    'actual_amount' => $actual,
                    'actual_quantity' => $entry?->actual_quantity,
                    'note' => $entry?->note,
                ];
            }, $periods);
            return [
                'id' => $activity->id,
                'code' => $activity->code,
                'title' => $activity->title,
                'unit_id' => $unitId,
                'unit_title' => $activity->unit?->title,
                'objective_title' => $activity->project?->program?->objective?->title,
                'program_title' => $activity->project?->program?->title,
                'project_title' => $activity->project?->title,
                'planned_quantity' => $activity->planned_quantity,
                'output_unit' => $activity->output_unit,
                'has_entries' => $logged,
                'periods' => $activityPeriods,
            ];
        })->values();

        $kpiRows = $kpis->map(function (BudgetKpi $kpi) use ($periods, $kpiEntries, &$unitSummaries) {
            $unitId = (int) $kpi->organizational_unit_id;
            $unitSummaries[$unitId]['kpi_count']++;
            $logged = false;
            $kpiPeriods = array_map(function ($period) use ($kpi, $unitId, $kpiEntries, &$unitSummaries, &$logged) {
                $periodNumber = (int) $period['period_number'];
                $entry = $kpiEntries->get($unitId . ':' . $kpi->id . ':' . $periodNumber);
                if ($entry) {
                    $logged = true;
                    $unitSummaries[$unitId]['kpi_entries']++;
                    $unitSummaries[$unitId]['periods'][$periodNumber]['kpi_entries']++;
                }
                $actual = $entry ? (float) $entry->actual_value : null;
                return $period + [
                    'actual_value' => $actual,
                    'note' => $entry?->note,
                ];
            }, $periods);
            return [
                'id' => $kpi->id,
                'code' => $kpi->code,
                'title' => $kpi->title,
                'objective_title' => $kpi->objective?->title,
                'unit_id' => $unitId,
                'unit_title' => $kpi->unit?->title,
                'unit_of_measure' => $kpi->unit_of_measure,
                'baseline_value' => $kpi->baseline_value,
                'target_value' => $kpi->target_value,
                'has_entries' => $logged,
                'periods' => $kpiPeriods,
            ];
        })->values();

        foreach ($unitSummaries as $unitId => &$summary) {
            foreach ($periods as $period) {
                $number = (int) $period['period_number'];
                $submission = $submissions->get($unitId . ':' . $number);
                $summary['periods'][$number]['workflow_status'] = $submission?->status ?? 'draft';
                $summary['periods'][$number]['decision_note'] = $submission?->decision_note;
            }
            $summary['approved_budget'] = round($summary['approved_budget'], 2);
            $summary['actual_expense'] = round($summary['actual_expense'], 2);
            foreach ($summary['periods'] as &$periodSummary) {
                $periodSummary['approved_budget'] = round($periodSummary['approved_budget'], 2);
                $periodSummary['actual_expense'] = round($periodSummary['actual_expense'], 2);
            }
            unset($periodSummary);
        }
        unset($summary);

        return response()->json(['data' => [
            'cycle' => ['id' => $cycle->id, 'name' => $cycle->name, 'fiscal_year' => $cycle->fiscal_year, 'currency' => $cycle->currency()->first(['id', 'code', 'name', 'symbol', 'decimal_places'])],
            'unit_id' => $selectedUnitId,
            'version_id' => $filters['version_id'] ?? null,
            'scenario_id' => $filters['scenario_id'] ?? null,
            'periods' => $periods,
            'summary' => array_values($unitSummaries),
            'activities' => $activityRows,
            'kpis' => $kpiRows,
        ]]);
    }

    public function exportSummaryExcel(Request $request, BudgetCycle $cycle)
    {
        [$data, $periods, $quarterNumber] = $this->quarterReportData($request, $cycle);
        $data['periods'] = $periods;
        foreach (['activities', 'kpis'] as $key) {
            $data[$key] = array_map(function ($row) use ($periods) {
                $allowed = array_column($periods, 'period_number');
                $row['periods'] = array_values(array_filter($row['periods'], fn ($period) => in_array($period['period_number'], $allowed, true)));
                return $row;
            }, $data[$key]);
        }
        foreach ($data['summary'] as &$unit) {
            $unit['periods'] = array_intersect_key($unit['periods'], array_flip(array_column($periods, 'period_number')));
        }
        unset($unit);

        $versionName = !empty($request->query('version_id'))
            ? DB::table('budget_versions')->where('id', $request->query('version_id'))->value('name')
            : 'همه نسخه‌ها';
        $scenarioName = !empty($request->query('scenario_id'))
            ? DB::table('budget_scenarios')->where('id', $request->query('scenario_id'))->value('name')
            : 'همه سناریوها';
        $moneySettings = BudgetMoneySettings::current();
        $currency = $cycle->currency()->first(['id', 'code', 'name', 'symbol', 'decimal_places']);

        return Excel::download(
            new BudgetPerformanceExport($data, [
                'version' => $versionName, 'scenario' => $scenarioName,
                'scale' => $moneySettings->display_scale,
                'money_unit' => trim($moneySettings->scale_label . ' ' . ($currency?->symbol ?: $currency?->code)),
            ]),
            'budget-performance-cycle-' . $cycle->id . '-q' . $quarterNumber . '.xlsx'
        );
    }

    private function quarterReportData(Request $request, BudgetCycle $cycle): array
    {
        $data = $this->summary($request, $cycle)->getData(true)['data'];
        $validated = $request->validate(['quarter_number' => ['required', 'integer', 'min:1']]);
        $quarterNumber = (int) $validated['quarter_number'];
        $quarters = array_chunk($data['periods'], 3);
        if (!isset($quarters[$quarterNumber - 1])) {
            throw ValidationException::withMessages(['quarter_number' => 'بازه سه‌ماهه انتخاب‌شده در این دوره مالی وجود ندارد.']);
        }

        return [$data, $quarters[$quarterNumber - 1], $quarterNumber];
    }

    public function saveActivity(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $data = $request->validate([
            'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
            'activity_id' => ['required', 'integer', Rule::exists('budget_activities', 'id')->where('is_active', true)],
            'period_number' => ['required', 'integer', 'min:1', 'max:1200'],
            'actual_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999999.999'],
            'actual_amount' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->unitId($request, $data['organizational_unit_id']);
        $this->assertValidPeriod($cycle, $data['period_number']);
        $activity = BudgetActivity::query()->findOrFail($data['activity_id']);
        if ((int) $activity->organizational_unit_id !== (int) $data['organizational_unit_id']) {
            throw ValidationException::withMessages(['activity_id' => 'فعالیت به واحد سازمانی انتخاب‌شده تعلق ندارد.']);
        }

        $entry = DB::transaction(function () use ($request, $cycle, $data, $activity) {
            $this->assertPeriodWritable($cycle, $data['organizational_unit_id'], $data['period_number']);
            return BudgetActivityPerformance::query()->updateOrCreate(
                ['budget_cycle_id' => $cycle->id, 'organizational_unit_id' => $data['organizational_unit_id'], 'activity_id' => $activity->id, 'period_number' => $data['period_number']],
                ['actual_quantity' => $data['actual_quantity'] ?? null, 'actual_amount' => $data['actual_amount'], 'note' => $data['note'] ?? null, 'recorded_by' => $request->user()->id],
            );
        });
        return response()->json(['data' => $entry]);
    }

    public function saveKpi(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $data = $request->validate([
            'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
            'kpi_id' => ['required', 'integer', Rule::exists('budget_kpis', 'id')->where('is_active', true)],
            'period_number' => ['required', 'integer', 'min:1', 'max:1200'],
            'actual_value' => ['required', 'numeric', 'min:0', 'max:999999999999999.999'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->unitId($request, $data['organizational_unit_id']);
        $this->assertValidPeriod($cycle, $data['period_number']);
        $kpi = BudgetKpi::query()->findOrFail($data['kpi_id']);
        if ((int) $kpi->organizational_unit_id !== (int) $data['organizational_unit_id']) {
            throw ValidationException::withMessages(['kpi_id' => 'این شاخص به واحد سازمانی انتخاب‌شده تعلق ندارد.']);
        }

        $entry = DB::transaction(function () use ($request, $cycle, $data, $kpi) {
            $this->assertPeriodWritable($cycle, $data['organizational_unit_id'], $data['period_number']);
            return BudgetKpiPerformance::query()->updateOrCreate(
                ['budget_cycle_id' => $cycle->id, 'organizational_unit_id' => $data['organizational_unit_id'], 'kpi_id' => $kpi->id, 'period_number' => $data['period_number']],
                ['actual_value' => $data['actual_value'], 'note' => $data['note'] ?? null, 'recorded_by' => $request->user()->id],
            );
        });
        return response()->json(['data' => $entry]);
    }

    public function submit(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $data = $request->validate(['organizational_unit_id' => ['required', 'integer'], 'period_number' => ['required', 'integer', 'min:1', 'max:1200']]);
        $unitId = $this->unitId($request, $data['organizational_unit_id']);
        $this->assertValidPeriod($cycle, $data['period_number']);

        $submission = DB::transaction(function () use ($request, $cycle, $data, $unitId) {
            $this->assertHasPerformanceData($cycle, $unitId, $data['period_number']);
            $submission = BudgetPerformanceSubmission::query()->where('budget_cycle_id', $cycle->id)
                ->where('organizational_unit_id', $unitId)->where('period_number', $data['period_number'])->lockForUpdate()->first();
            $from = $submission?->status;
            abort_if($from && !in_array($from, ['draft', 'returned'], true), 422, 'این گزارش در وضعیت فعلی قابل ارسال نیست.');
            $submission ??= new BudgetPerformanceSubmission(['budget_cycle_id' => $cycle->id, 'organizational_unit_id' => $unitId, 'period_number' => $data['period_number']]);
            $submission->fill(['status' => 'submitted', 'submitted_by' => $request->user()->id, 'submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null]);
            $submission->save();
            $this->recordEvent($submission, $request->user()->id, 'submitted', $from, 'submitted');
            return $submission;
        });

        return response()->json(['data' => $submission->load('events.actor:id,name')]);
    }

    public function startReview(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $data = $request->validate(['organizational_unit_id' => ['required', 'integer'], 'period_number' => ['required', 'integer', 'min:1', 'max:1200'], 'note' => ['nullable', 'string', 'max:5000']]);
        $unitId = $this->unitId($request, $data['organizational_unit_id']);
        $submission = DB::transaction(function () use ($request, $cycle, $data, $unitId) {
            $submission = BudgetPerformanceSubmission::query()->where('budget_cycle_id', $cycle->id)->where('organizational_unit_id', $unitId)
                ->where('period_number', $data['period_number'])->lockForUpdate()->firstOrFail();
            abort_if($submission->status !== 'submitted', 422, 'فقط گزارش ارسال‌شده وارد مرحلهٔ بررسی می‌شود.');
            abort_if((int) $submission->submitted_by === (int) $request->user()->id, 403, 'ثبت‌کننده نمی‌تواند گزارش خودش را بررسی کند.');
            $submission->update(['status' => 'under_review', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            $this->recordEvent($submission, $request->user()->id, 'review_started', 'submitted', 'under_review', $data['note'] ?? null);
            return $submission;
        });
        return response()->json(['data' => $submission->load('events.actor:id,name')]);
    }

    public function decide(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $data = $request->validate([
            'organizational_unit_id' => ['required', 'integer'],
            'period_number' => ['required', 'integer', 'min:1', 'max:1200'],
            'decision' => ['required', Rule::in(['approved', 'returned'])],
            'note' => [Rule::requiredIf(fn () => $request->input('decision') === 'returned'), 'nullable', 'string', 'max:5000'],
        ]);
        $unitId = $this->unitId($request, $data['organizational_unit_id']);
        $submission = DB::transaction(function () use ($request, $cycle, $data, $unitId) {
            $submission = BudgetPerformanceSubmission::query()->where('budget_cycle_id', $cycle->id)->where('organizational_unit_id', $unitId)
                ->where('period_number', $data['period_number'])->lockForUpdate()->firstOrFail();
            abort_if($submission->status !== 'under_review', 422, 'برای تصمیم‌گیری، گزارش باید در حال بررسی باشد.');
            abort_if((int) $submission->reviewed_by === (int) $request->user()->id, 403, 'بررسی‌کننده نمی‌تواند تصمیم نهایی همان گزارش را ثبت کند.');
            $submission->update(['status' => $data['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['note'] ?? null]);
            $this->recordEvent($submission, $request->user()->id, $data['decision'], 'under_review', $data['decision'], $data['note'] ?? null);
            return $submission;
        });
        return response()->json(['data' => $submission->load('events.actor:id,name')]);
    }

    private function assertPeriodWritable(BudgetCycle $cycle, int|string $unitId, int $periodNumber): void
    {
        $submission = BudgetPerformanceSubmission::query()->where('budget_cycle_id', $cycle->id)
            ->where('organizational_unit_id', $unitId)->where('period_number', $periodNumber)->lockForUpdate()->first();
        abort_if($submission && !in_array($submission->status, ['draft', 'returned'], true), 422, 'این ماه ارسال شده و تا زمان بازگشت برای اصلاح قابل ویرایش نیست.');
    }

    private function assertHasPerformanceData(BudgetCycle $cycle, int $unitId, int $periodNumber): void
    {
        $hasActivity = BudgetActivityPerformance::query()->where('budget_cycle_id', $cycle->id)->where('organizational_unit_id', $unitId)->where('period_number', $periodNumber)->exists();
        $hasKpi = BudgetKpiPerformance::query()->where('budget_cycle_id', $cycle->id)->where('organizational_unit_id', $unitId)->where('period_number', $periodNumber)->exists();
        abort_unless($hasActivity || $hasKpi, 422, 'برای این ماه هنوز عملکردی ثبت نشده است.');
    }

    private function recordEvent(BudgetPerformanceSubmission $submission, int $actorId, string $action, ?string $from, string $to, ?string $note = null): void
    {
        $submission->events()->create(['actor_id' => $actorId, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'note' => $note]);
    }

    private function unitId(Request $request, int|string|null $requested): int
    {
        if ($this->canViewAllUnits($request->user())) {
            if (!$requested) {
                throw ValidationException::withMessages(['unit_id' => 'انتخاب واحد سازمانی برای گزارش عملکرد الزامی است.']);
            }
            abort_unless(DB::table('organizational_units')->where('id', $requested)->where('is_active', true)->exists(), 422, 'واحد سازمانی معتبر نیست.');
            return (int) $requested;
        }

        $assigned = $request->user()->employeePosition?->organizational_unit_id;
        abort_unless($assigned, 403, 'برای حساب کاربری شما واحد سازمانی ثبت نشده است.');
        abort_if($requested && (int) $requested !== (int) $assigned, 403, 'فقط به اطلاعات واحد سازمانی خود دسترسی دارید.');
        return (int) $assigned;
    }

    private function assertValidPeriod(BudgetCycle $cycle, int $periodNumber): void
    {
        $periods = app(BudgetPlanningController::class)->buildCyclePeriods($cycle);
        if (!in_array($periodNumber, array_column($periods, 'period_number'), true)) {
            throw ValidationException::withMessages(['period_number' => 'ماه انتخاب‌شده خارج از دوره مالی است.']);
        }
    }

    private function canViewAllUnits($user): bool
    {
        return $user->can('budget.access.manage') || $user->can('budget.proposals.review') || $user->can('budget.proposals.decide');
    }
}
