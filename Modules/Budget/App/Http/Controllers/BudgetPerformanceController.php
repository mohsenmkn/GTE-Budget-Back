<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Budget\App\Models\BudgetActivity;
use Modules\Budget\App\Models\BudgetActivityPerformance;
use Modules\Budget\App\Models\BudgetCycle;
use Modules\Budget\App\Models\BudgetKpi;
use Modules\Budget\App\Models\BudgetKpiPerformance;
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
        $activities = BudgetActivity::query()->with('project.program.objective')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('organizational_unit_id')->orWhere('organizational_unit_id', $unitId))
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
        $kpis = BudgetKpi::query()->with('objective:id,title')->where('is_active', true)->orderBy('code')->get()
            ->map(fn (BudgetKpi $kpi) => [
                'id' => $kpi->id,
                'code' => $kpi->code,
                'title' => $kpi->title,
                'objective_title' => $kpi->objective?->title,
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
            'cycle' => ['id' => $cycle->id, 'name' => $cycle->name],
            'unit_id' => (int) $unitId,
            'periods' => $periods,
            'activities' => $activities,
            'kpis' => $kpis,
        ]]);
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
        if ($activity->organizational_unit_id !== null && (int) $activity->organizational_unit_id !== (int) $data['organizational_unit_id']) {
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

        $entry = DB::transaction(function () use ($request, $cycle, $data) {
            $this->assertPeriodWritable($cycle, $data['organizational_unit_id'], $data['period_number']);
            return BudgetKpiPerformance::query()->updateOrCreate(
                ['budget_cycle_id' => $cycle->id, 'organizational_unit_id' => $data['organizational_unit_id'], 'kpi_id' => $data['kpi_id'], 'period_number' => $data['period_number']],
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
