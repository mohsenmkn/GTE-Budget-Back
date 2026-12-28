<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Budget\App\Models\BudgetCycle;
use Modules\Budget\App\Models\BudgetMoneySettings;
use Modules\Budget\App\Models\BudgetActivity;
use Modules\Budget\App\Models\BudgetProposal;
use Modules\Budget\App\Models\BudgetScenario;
use Modules\Budget\App\Models\BudgetVersion;
use Modules\HR\App\Models\OrganizationalUnit;
use Modules\HR\App\Models\EmployeePosition;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BudgetPlanningController extends Controller
{
    public function periods(BudgetCycle $cycle): JsonResponse
    {
        return response()->json(['data' => $this->buildCyclePeriods($cycle)]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $proposals = BudgetProposal::query();
        if (!$this->canViewAllUnits($request->user())) {
            $unitId = $request->user()->employeePosition?->organizational_unit_id;
            $proposals->where('organizational_unit_id', $unitId ?: 0);
        }

        $cycleTotals = (clone $proposals)
            ->selectRaw('budget_cycle_id, COUNT(*) as proposal_count, COALESCE(SUM(requested_amount), 0) as requested_amount')
            ->groupBy('budget_cycle_id')
            ->get()->keyBy('budget_cycle_id');
        $statusCounts = (clone $proposals)
            ->selectRaw('status, COUNT(*) as proposal_count')
            ->groupBy('status')
            ->pluck('proposal_count', 'status');
        $cycles = BudgetCycle::query()->with('currency:id,code,name,symbol,decimal_places')
            ->orderByDesc('fiscal_year')->orderByDesc('id')
            ->get(['id', 'name', 'fiscal_year', 'currency_id', 'starts_on', 'ends_on', 'status'])
            ->map(function (BudgetCycle $cycle) use ($cycleTotals) {
                $summary = $cycleTotals->get($cycle->id);
                $cycle->setAttribute('proposal_count', (int) ($summary?->proposal_count ?? 0));
                $cycle->setAttribute('requested_amount', (float) ($summary?->requested_amount ?? 0));
                return $cycle;
            });

        $amountsByCurrency = $cycles->groupBy('currency_id')->map(function ($currencyCycles) {
            $currency = $currencyCycles->first()->currency;
            return [
                'currency' => $currency,
                'requested_amount' => (float) $currencyCycles->sum('requested_amount'),
            ];
        })->values();

        return response()->json(['data' => [
            'unit_title' => $this->canViewAllUnits($request->user()) ? null : $request->user()->employeePosition?->unit?->title,
            'proposal_count' => (int) $cycleTotals->sum('proposal_count'),
            'requested_amounts' => $amountsByCurrency,
            'statuses' => $statusCounts,
            'cycles' => $cycles,
        ]]);
    }

    public function report(Request $request, BudgetCycle $cycle): JsonResponse
    {
        return response()->json(['data' => $this->buildBudgetReport($request, $cycle)]);
    }

    public function exportReport(Request $request, BudgetCycle $cycle): StreamedResponse
    {
        $report = $this->buildBudgetReport($request, $cycle);
        $moneySettings = BudgetMoneySettings::current();
        $scale = (float) $moneySettings->display_scale;
        $currency = $cycle->currency()->first(['id', 'code', 'name', 'symbol']);
        $moneyUnit = trim($moneySettings->scale_label . ' ' . ($currency?->symbol ?: $currency?->code));
        $headers = array_merge(
            ['ظˆط§ط­ط¯ ط³ط§ط²ظ…ط§ظ†غŒ', 'ط¹ظ†ظˆط§ظ† ظ¾غŒط´ظ†ظ‡ط§ط¯', 'ظˆط¶ط¹غŒطھ', 'ظ†ط³ط®ظ‡', 'ط³ظ†ط§ط±غŒظˆ', 'ظ…ط¨ظ„ط؛ ع©ظ„'],
            array_map(fn ($period) => 'ظ…ط§ظ‡ ' . $period['period_number'] . ' (' . $period['starts_on_jalali'] . ')', $report['periods'])
        );

        $headers[5] .= ' (' . $moneyUnit . ')';
        foreach (array_keys($report['periods']) as $index) {
            $headers[6 + $index] .= ' (' . $moneyUnit . ')';
        }

        return response()->streamDownload(function () use ($report, $headers, $scale) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers);
            foreach ($report['proposals'] as $proposal) {
                $row = [
                    $this->safeCsvText($proposal['unit_title']),
                    $this->safeCsvText($proposal['title']),
                    $this->safeCsvText($proposal['status_label']),
                    $this->safeCsvText($proposal['version_name']),
                    $this->safeCsvText($proposal['scenario_name']),
                    $proposal['requested_amount'] / $scale,
                ];
                foreach ($report['periods'] as $period) {
                    $row[] = ($proposal['monthly_amounts'][$period['period_number']] ?? 0) / $scale;
                }
                fputcsv($output, $row);
            }
            $totalRow = ['ط¬ظ…ط¹ ع©ظ„', '', '', '', '', $report['summary']['requested_amount'] / $scale];
            foreach ($report['periods'] as $period) {
                $totalRow[] = ($report['summary']['monthly_amounts'][$period['period_number']] ?? 0) / $scale;
            }
            fputcsv($output, $totalRow);
            fclose($output);
        }, 'budget-report-cycle-' . $cycle->id . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildBudgetReport(Request $request, BudgetCycle $cycle): array
    {
        $filters = $request->validate([
            'version_id' => ['nullable', 'integer', Rule::exists('budget_versions', 'id')->where('budget_cycle_id', $cycle->id)],
            'scenario_id' => ['nullable', 'integer', 'exists:budget_scenarios,id'],
            'unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'status' => ['nullable', Rule::in(['all', 'draft', 'submitted', 'under_review', 'approved', 'rejected'])],
        ]);

        if (!empty($filters['scenario_id']) && !empty($filters['version_id'])) {
            $this->ensureScenarioMatchesVersion($filters['scenario_id'], $filters['version_id']);
        }
        if (!empty($filters['scenario_id']) && !BudgetScenario::query()
            ->whereKey($filters['scenario_id'])
            ->whereHas('version', fn ($q) => $q->where('budget_cycle_id', $cycle->id))
            ->exists()) {
            throw ValidationException::withMessages(['scenario_id' => 'ط³ظ†ط§ط±غŒظˆغŒ ط§ظ†طھط®ط§ط¨â€Œط´ط¯ظ‡ ظ…طھط¹ظ„ظ‚ ط¨ظ‡ ط§غŒظ† ط¯ظˆط±ظ‡ ظ…ط§ظ„غŒ ظ†غŒط³طھ.']);
        }

        $requestedUnitId = $filters['unit_id'] ?? null;
        if ($requestedUnitId) {
            $this->authorizeProposalUnit($request, $requestedUnitId);
        }
        $visibleUnitId = $this->canViewAllUnits($request->user())
            ? $requestedUnitId
            : ($request->user()->employeePosition?->organizational_unit_id ?: 0);

        $query = $cycle->proposals()
            ->with(['unit:id,title,code', 'version:id,name', 'scenario:id,name', 'items.periods'])
            ->when($filters['version_id'] ?? null, fn ($q, $versionId) => $q->where('budget_version_id', $versionId))
            ->when($filters['scenario_id'] ?? null, fn ($q, $scenarioId) => $q->where('budget_scenario_id', $scenarioId))
            ->when(($filters['status'] ?? 'approved') !== 'all', fn ($q) => $q->where('status', $filters['status'] ?? 'approved'))
            ->orderBy('organizational_unit_id')->orderBy('id');
        if ($visibleUnitId !== null) {
            $query->where('organizational_unit_id', $visibleUnitId);
        }

        $proposals = $query->get();
        $periods = $this->buildCyclePeriods($cycle);
        $periodNumbers = array_column($periods, 'period_number');
        $units = [];
        $rows = [];
        $totalCents = 0;
        $approvedCents = 0;
        $monthlyCents = array_fill_keys($periodNumbers, 0);

        foreach ($proposals as $proposal) {
            $amountCents = $this->moneyToCents($proposal->requested_amount);
            $unitKey = (string) $proposal->organizational_unit_id;
            if (!isset($units[$unitKey])) {
                $units[$unitKey] = [
                    'unit_id' => $proposal->organizational_unit_id,
                    'unit_title' => $proposal->unit?->title,
                    'proposal_count' => 0,
                    'requested_amount' => 0,
                    'approved_amount' => 0,
                    'monthly_amounts' => array_fill_keys($periodNumbers, 0),
                ];
            }

            $proposalMonths = array_fill_keys($periodNumbers, 0);
            foreach ($proposal->items as $item) {
                foreach ($item->periods as $allocation) {
                    $number = (int) $allocation->period_number;
                    if (array_key_exists($number, $proposalMonths)) {
                        $proposalMonths[$number] += $this->moneyToCents($allocation->amount);
                    }
                }
            }

            $units[$unitKey]['proposal_count']++;
            $units[$unitKey]['requested_amount'] += $amountCents;
            if ($proposal->status === 'approved') {
                $units[$unitKey]['approved_amount'] += $amountCents;
                $approvedCents += $amountCents;
            }
            foreach ($periodNumbers as $number) {
                $units[$unitKey]['monthly_amounts'][$number] += $proposalMonths[$number];
                $monthlyCents[$number] += $proposalMonths[$number];
            }
            $totalCents += $amountCents;

            $rows[] = [
                'id' => $proposal->id,
                'unit_title' => $proposal->unit?->title ?? 'â€”',
                'title' => $proposal->title,
                'status' => $proposal->status,
                'status_label' => $this->proposalStatusLabel($proposal->status),
                'version_name' => $proposal->version?->name ?? 'â€”',
                'scenario_name' => $proposal->scenario?->name ?? 'â€”',
                'requested_amount' => $proposal->requested_amount,
                'monthly_amounts' => array_map(fn ($cents) => round($cents / 100, 2), $proposalMonths),
            ];
        }

        return [
            'cycle' => ['id' => $cycle->id, 'name' => $cycle->name, 'fiscal_year' => $cycle->fiscal_year, 'currency' => $cycle->currency()->first(['id', 'code', 'name', 'symbol', 'decimal_places'])],
            'filters' => ['version_id' => $filters['version_id'] ?? null, 'scenario_id' => $filters['scenario_id'] ?? null, 'unit_id' => $visibleUnitId ?: null, 'status' => $filters['status'] ?? 'approved'],
            'periods' => $periods,
            'summary' => [
                'proposal_count' => count($rows),
                'requested_amount' => round($totalCents / 100, 2),
                'approved_amount' => round($approvedCents / 100, 2),
                'monthly_amounts' => array_map(fn ($cents) => round($cents / 100, 2), $monthlyCents),
            ],
            'units' => array_values(array_map(function ($unit) {
                $unit['requested_amount'] = round($unit['requested_amount'] / 100, 2);
                $unit['approved_amount'] = round($unit['approved_amount'] / 100, 2);
                $unit['monthly_amounts'] = array_map(fn ($cents) => round($cents / 100, 2), $unit['monthly_amounts']);
                return $unit;
            }, $units)),
            'proposals' => $rows,
        ];
    }

    private function proposalStatusLabel(string $status): string
    {
        return [
            'draft' => 'ظ¾غŒط´â€Œظ†ظˆغŒط³',
            'submitted' => 'ط§ط±ط³ط§ظ„â€Œط´ط¯ظ‡',
            'under_review' => 'ط¯ط± ط­ط§ظ„ ط¨ط±ط±ط³غŒ',
            'approved' => 'طھط£غŒغŒط¯ط´ط¯ظ‡',
            'rejected' => 'ط±ط¯ط´ط¯ظ‡',
        ][$status] ?? $status;
    }

    private function safeCsvText(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/u', $value) ? "'" . $value : $value;
    }

    public function versions(BudgetCycle $cycle): JsonResponse
    {
        return response()->json(['data' => $cycle->versions()->with('scenarios')->withCount('proposals')->orderBy('id')->get()]);
    }

    public function storeVersion(Request $request, BudgetCycle $cycle): JsonResponse
    {
        abort_if($cycle->status === BudgetCycle::STATUS_CLOSED, 422, 'ط¨ط±ط§غŒ ط¯ظˆط±ظ‡ ط¨ط³طھظ‡â€Œط´ط¯ظ‡ ظ†ظ…غŒâ€Œطھظˆط§ظ† ظ†ط³ط®ظ‡ ط¬ط¯غŒط¯ ط³ط§ط®طھ.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('budget_versions', 'code')->where('budget_cycle_id', $cycle->id)],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $version = $cycle->versions()->create($data + ['created_by' => $request->user()->id]);
        return response()->json(['data' => $version->load('scenarios')], 201);
    }

    public function storeScenario(Request $request, BudgetCycle $cycle, BudgetVersion $version): JsonResponse
    {
        abort_unless($version->budget_cycle_id === $cycle->id, 404);
        abort_if($cycle->status === BudgetCycle::STATUS_CLOSED, 422, 'ط¨ط±ط§غŒ ط¯ظˆط±ظ‡ ط¨ط³طھظ‡â€Œط´ط¯ظ‡ ظ†ظ…غŒâ€Œطھظˆط§ظ† ط³ظ†ط§ط±غŒظˆ ط³ط§ط®طھ.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('budget_scenarios', 'name')->where('budget_version_id', $version->id)],
            'assumptions' => ['nullable', 'string', 'max:5000'],
        ]);

        return response()->json(['data' => $version->scenarios()->create($data)], 201);
    }

    public function proposals(Request $request, BudgetCycle $cycle): JsonResponse
    {
        $query = $cycle->proposals();
        if (!$this->canViewAllUnits($request->user())) {
            $unitId = $request->user()->employeePosition?->organizational_unit_id;
            $userId = $request->user()->id;
            $query->where(function ($q) use ($unitId, $userId) {
                $q->where('organizational_unit_id', $unitId ?: 0)
                    ->orWhere('current_approver_id', $userId)
                    ->orWhereHas('expertAssignments', fn ($experts) => $experts->where('user_id', $userId));
            });
        }

        $proposals = $query
            ->with(['version:id,name,code', 'scenario:id,name', 'unit:id,title,code', 'currentApprover:id,name', 'items.currency:id,code,name,symbol,decimal_places', 'items.periods', 'items.activity.project.program.objective', 'events.actor:id,name', 'expertAssignments.user:id,name', 'expertAssignments.assigner:id,name'])
            ->orderByDesc('id')->get();

        return response()->json([
            'data' => $proposals,
            'summary' => ['count' => $proposals->count(), 'requested_amount' => $proposals->sum('requested_amount')],
        ]);
    }

    public function storeProposal(Request $request, BudgetCycle $cycle): JsonResponse
    {
        abort_if($cycle->status !== BudgetCycle::STATUS_OPEN, 422, 'ط«ط¨طھ ظ¾غŒط´ظ†ظ‡ط§ط¯ ظپظ‚ط· ط¯ط± ط¯ظˆط±ظ‡ ط¨ط§ط² ط§ظ…ع©ط§ظ†â€Œظ¾ط°غŒط± ط§ط³طھ.');
        $data = $this->validateProposal($request, $cycle);
        $this->authorizeProposalUnit($request, $data['organizational_unit_id']);
        $this->ensureScenarioMatchesVersion($data['budget_scenario_id'], $data['budget_version_id']);
        $items = $data['items'];
        unset($data['items']);

        $proposal = DB::transaction(function () use ($cycle, $request, $data, $items) {
            $proposal = $cycle->proposals()->create($data + [
                'requested_amount' => 0,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $this->replaceProposalItems($proposal, $cycle, $items);
            return $proposal;
        });

        return response()->json(['data' => $proposal->load(['version:id,name,code', 'scenario:id,name', 'unit:id,title,code', 'items.currency:id,code,name,symbol,decimal_places', 'items.periods', 'items.activity.project.program.objective'])], 201);
    }

    public function updateProposal(Request $request, BudgetCycle $cycle, BudgetProposal $proposal): JsonResponse
    {
        $this->ensureProposalBelongsToCycle($cycle, $proposal);
        $this->authorizeProposalUnit($request, $proposal->organizational_unit_id);
        abort_if($cycle->status !== BudgetCycle::STATUS_OPEN || $proposal->status !== 'draft', 422, 'ظپظ‚ط· ظ¾غŒط´ظ†ظ‡ط§ط¯ ظ¾غŒط´â€Œظ†ظˆغŒط³ ط¯ط± ط¯ظˆط±ظ‡ ط¨ط§ط² ظ‚ط§ط¨ظ„ ظˆغŒط±ط§غŒط´ ط§ط³طھ.');

        $data = $this->validateProposal($request, $cycle);
        $this->authorizeProposalUnit($request, $data['organizational_unit_id']);
        $this->ensureScenarioMatchesVersion($data['budget_scenario_id'], $data['budget_version_id']);
        $items = $data['items'];
        unset($data['items']);

        DB::transaction(function () use ($proposal, $cycle, $data, $items) {
            $proposal->update($data);
            $this->replaceProposalItems($proposal, $cycle, $items);
        });

        return response()->json(['data' => $proposal->fresh()->load(['version:id,name,code', 'scenario:id,name', 'unit:id,title,code', 'items.periods', 'items.activity.project.program.objective'])]);
    }

    public function submitProposal(Request $request, BudgetCycle $cycle, BudgetProposal $proposal): JsonResponse
    {
        $this->ensureProposalBelongsToCycle($cycle, $proposal);
        $this->authorizeProposalUnit($request, $proposal->organizational_unit_id);
        abort_if($cycle->status !== BudgetCycle::STATUS_OPEN, 422, 'چرخه بودجه باز نیست.');
        DB::transaction(function () use ($request, $proposal) {
            $locked = BudgetProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_if($locked->status !== 'draft', 422, 'فقط پیش‌نویس قابل ارسال است.');
            $this->assertItemAllocationsMatchTotals($locked);
            $approver = $this->nextHierarchyApprover((int) $request->user()->id);
            abort_unless($approver, 422, 'مسئول بالادستی فعال در چارت سازمانی پیدا نشد.');
            $this->recordWorkflowTransition($locked, $request->user()->id, 'submitted', 'submitted', null, [
                'submitted_at' => now(), 'workflow_stage' => 'unit_approval', 'current_approver_id' => $approver->id,
            ]);
        });
        return response()->json(['data' => $proposal->fresh()->load(['currentApprover:id,name', 'events.actor:id,name'])]);
    }

    public function startProposalReview(Request $request, BudgetCycle $cycle, BudgetProposal $proposal): JsonResponse
    {
        $this->ensureProposalBelongsToCycle($cycle, $proposal);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(function () use ($request, $proposal, $data) {
            $locked = BudgetProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_if($locked->status !== 'submitted' || (int) $locked->current_approver_id !== (int) $request->user()->id, 403, 'این پیشنهاد در کارتابل شما نیست.');
            $this->recordWorkflowTransition($locked, $request->user()->id, 'review_started', 'under_review', $data['note'] ?? null, [
                'reviewed_at' => now(), 'reviewed_by' => $request->user()->id,
            ]);
        });
        return response()->json(['data' => $proposal->fresh()->load(['currentApprover:id,name', 'events.actor:id,name'])]);
    }

    public function decideProposal(Request $request, BudgetCycle $cycle, BudgetProposal $proposal): JsonResponse
    {
        $this->ensureProposalBelongsToCycle($cycle, $proposal);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'returned'])],
            'note' => ['nullable', 'required_if:decision,rejected,returned', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($request, $proposal, $data) {
            $locked = BudgetProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_if($locked->status !== 'under_review' || (int) $locked->current_approver_id !== (int) $request->user()->id, 403, 'این پیشنهاد در حال بررسی شما نیست.');
            $attributes = ['decided_at' => now(), 'decided_by' => $request->user()->id, 'decision_note' => $data['note'] ?? null];
            $status = $data['decision'] === 'returned' ? 'draft' : $data['decision'];
            if ($data['decision'] === 'approved' && $locked->workflow_stage === 'unit_approval') {
                $next = $this->nextHierarchyApprover((int) $request->user()->id);
                if ($next) {
                    $attributes['current_approver_id'] = $next->id;
                    $status = 'submitted';
                } else {
                    $manager = $this->budgetOfficeManager((int) $request->user()->id);
                    abort_unless($manager, 422, 'مدیر برنامه و بودجه فعال پیدا نشد.');
                    $attributes['workflow_stage'] = 'budget_office';
                    $attributes['current_approver_id'] = $manager->id;
                    $status = 'submitted';
                }
            } elseif ($data['decision'] === 'approved' && $locked->workflow_stage === 'budget_office') {
                $attributes['workflow_stage'] = 'expert_assignment';
                $attributes['current_approver_id'] = $request->user()->id;
                $status = 'submitted';
            } elseif ($data['decision'] === 'approved') {
                abort(422, 'این پیشنهاد در مرحله قابل تصویب نیست.');
            } else {
                $attributes['current_approver_id'] = null;
                if ($data['decision'] === 'returned') $attributes['workflow_stage'] = null;
            }
            $this->recordWorkflowTransition($locked, $request->user()->id, $data['decision'], $status, $data['note'] ?? null, $attributes);
        });
        return response()->json(['data' => $proposal->fresh()->load(['currentApprover:id,name', 'events.actor:id,name', 'expertAssignments.user:id,name'])]);
    }

    public function expertReviewers(Request $request): JsonResponse
    {
        $users = \Modules\Auth\App\Models\User::query()->active()->with('employeePosition.unit:id,title')->orderBy('name')->get()
            ->filter(fn ($user) => $user->can('budget.proposals.review'))
            ->map(fn ($user) => ['id' => $user->id, 'name' => $user->name, 'personnel_code' => $user->personnel_code, 'post_title' => $user->employeePosition?->post_title, 'unit_title' => $user->employeePosition?->unit?->title])->values();
        return response()->json(['data' => $users]);
    }

    public function assignProposalExperts(Request $request, BudgetCycle $cycle, BudgetProposal $proposal): JsonResponse
    {
        $this->ensureProposalBelongsToCycle($cycle, $proposal);
        $data = $request->validate(['expert_user_ids' => ['required', 'array', 'min:1', 'max:20'], 'expert_user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:5000']]);
        DB::transaction(function () use ($request, $proposal, $data) {
            $locked = BudgetProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            abort_if($locked->status !== 'submitted' || $locked->workflow_stage !== 'expert_assignment' || (int) $locked->current_approver_id !== (int) $request->user()->id, 403, 'این پیشنهاد در انتظار ارجاع شما نیست.');
            $experts = \Modules\Auth\App\Models\User::query()->active()->whereIn('id', $data['expert_user_ids'])->get();
            abort_unless($experts->count() === count($data['expert_user_ids']), 422, 'یکی از کارشناسان غیرفعال است.');
            foreach ($experts as $expert) {
                abort_unless($expert->can('budget.proposals.review'), 422, 'کارشناس انتخاب‌شده مجوز بررسی ندارد.');
                $locked->expertAssignments()->create(['user_id' => $expert->id, 'assigned_by' => $request->user()->id, 'status' => 'assigned', 'note' => $data['note'] ?? null]);
            }
            $this->recordWorkflowTransition($locked, $request->user()->id, 'experts_assigned', 'submitted', $data['note'] ?? null, ['workflow_stage' => 'expert_review', 'current_approver_id' => null]);
        });
        return response()->json(['data' => $proposal->fresh()->load(['events.actor:id,name', 'expertAssignments.user:id,name', 'expertAssignments.assigner:id,name'])]);
    }

    private function nextHierarchyApprover(int $userId): ?\Modules\Auth\App\Models\User
    {
        $position = EmployeePosition::query()->where('user_id', $userId)->first();
        if (!$position?->reports_to_user_id) return null;
        return \Modules\Auth\App\Models\User::query()->active()->find($position->reports_to_user_id);
    }

    private function budgetOfficeManager(int $excludeUserId): ?\Modules\Auth\App\Models\User
    {
        $configuredId = config('services.external_hr.budget_manager_user_id');
        if ($configuredId) return \Modules\Auth\App\Models\User::query()->active()->whereKey($configuredId)->where('id', '!=', $excludeUserId)->first();
        return EmployeePosition::query()->with('user')->where('user_id', '!=', $excludeUserId)->get()->first(function ($position) {
            $title = $this->normalizeWorkflowTitle(($position->post_title ?: '') . ' ' . ($position->job_title ?: ''));
            return $position->user?->is_active && str_contains($title, $this->normalizeWorkflowTitle('مدیر')) && str_contains($title, $this->normalizeWorkflowTitle('بودجه'));
        })?->user;
    }

    private function normalizeWorkflowTitle(string $title): string
    {
        return str_replace(['ي', 'ك', '‌', ' '], ['ی', 'ک', '', ''], mb_strtolower($title, 'UTF-8'));
    }
    private function recordWorkflowTransition(BudgetProposal $proposal, int $actorId, string $action, string $toStatus, ?string $note, array $attributes = []): void
    {
        $fromStatus = $proposal->status;
        $proposal->update($attributes + ['status' => $toStatus]);
        $proposal->events()->create([
            'actor_id' => $actorId,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
        ]);
    }

    private function ensureProposalBelongsToCycle(BudgetCycle $cycle, BudgetProposal $proposal): void
    {
        abort_unless($proposal->budget_cycle_id === $cycle->id, 404);
    }

    private function validateProposal(Request $request, BudgetCycle $cycle): array
    {
        $data = $request->validate([
            'budget_version_id' => ['required', 'integer', Rule::exists('budget_versions', 'id')->where('budget_cycle_id', $cycle->id)],
            'budget_scenario_id' => ['required', 'integer', 'exists:budget_scenarios,id'],
            'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.title' => ['required', 'string', 'max:180'],
            'items.*.activity_id' => ['required', 'integer', Rule::exists('budget_activities', 'id')->where('is_active', true)],
            'items.*.currency_id' => ['nullable', 'integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'items.*.description' => ['nullable', 'string', 'max:5000'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999999.999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'items.*.periods' => ['required', 'array', 'min:1', 'max:1200'],
            'items.*.periods.*.period_number' => ['required', 'integer', 'min:1', 'max:1200'],
            'items.*.periods.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
        ]);

        $activityUnits = BudgetActivity::query()
            ->whereIn('id', collect($data['items'])->pluck('activity_id')->unique())
            ->pluck('organizational_unit_id', 'id');
        foreach ($data['items'] as $index => $item) {
            if (!empty($item['currency_id']) && !in_array((int) $item['currency_id'], array_map('intval', $cycle->currency_ids ?: [$cycle->currency_id]), true)) {
                throw ValidationException::withMessages(["items.{$index}.currency_id" => 'ارز این ردیف در ارزهای دوره مالی انتخاب نشده است.']);
            }
            $activityUnitId = $activityUnits->get($item['activity_id']);
            if ($activityUnitId === null || (int) $activityUnitId !== (int) $data['organizational_unit_id']) {
                throw ValidationException::withMessages(["items.{$index}.activity_id" => 'ظپط¹ط§ظ„غŒطھ ط§ظ†طھط®ط§ط¨â€Œط´ط¯ظ‡ ط¨ظ‡ ظˆط§ط­ط¯ ط³ط§ط²ظ…ط§ظ†غŒ ط¯غŒع¯ط±غŒ طھط¹ظ„ظ‚ ط¯ط§ط±ط¯.']);
            }
        }

        return $data;
    }

    private function ensureScenarioMatchesVersion(int|string $scenarioId, int|string $versionId): void
    {
        $belongs = BudgetScenario::query()->whereKey($scenarioId)->where('budget_version_id', $versionId)->exists();
        if (!$belongs) {
            throw ValidationException::withMessages(['budget_scenario_id' => 'ط³ظ†ط§ط±غŒظˆغŒ ط§ظ†طھط®ط§ط¨â€Œط´ط¯ظ‡ ظ…طھط¹ظ„ظ‚ ط¨ظ‡ ظ†ط³ط®ظ‡ ط§ظ†طھط®ط§ط¨غŒ ظ†غŒط³طھ.']);
        }
    }

    private function replaceProposalItems(BudgetProposal $proposal, BudgetCycle $cycle, array $items): void
    {
        $proposal->items()->delete();
        $total = 0.0;
        $cyclePeriods = $this->buildCyclePeriods($cycle);

        foreach ($items as $index => $item) {
            $allocations = $item['periods'];
            unset($item['periods']);
            if (count($allocations) !== count($cyclePeriods)) {
                throw ValidationException::withMessages(["items.{$index}.periods" => 'ط¨ط±ط§غŒ ظ‡ط± ط±ط¯غŒظپ ط¨ط§غŒط¯ ط¨ظ‡ طھط¹ط¯ط§ط¯ ظ…ط§ظ‡â€Œظ‡ط§غŒ ط¯ظˆط±ظ‡طŒ ظ…ط¨ظ„ط؛ ظˆط§ط±ط¯ ط´ظˆط¯.']);
            }

            $allocationsByNumber = collect($allocations)->keyBy('period_number');
            if ($allocationsByNumber->count() !== count($cyclePeriods)) {
                throw ValidationException::withMessages(["items.{$index}.periods" => 'ط´ظ…ط§ط±ظ‡ ظ…ط§ظ‡â€Œظ‡ط§ ط¨ط§غŒط¯ ع©ط§ظ…ظ„ ظˆ ط¨ط¯ظˆظ† طھع©ط±ط§ط± ط¨ط§ط´ظ†ط¯.']);
            }

            $amount = round((float) $item['quantity'] * (float) $item['unit_price'], 2);
            if (!is_finite($amount) || $amount > 9999999999999999.99) {
                throw ValidationException::withMessages(["items.{$index}.unit_price" => 'ظ…ط¨ظ„ط؛ ط§غŒظ† ط±ط¯غŒظپ ط§ط² ط­ط¯ ظ…ط¬ط§ط² ط¨غŒط´طھط± ط§ط³طھ.']);
            }
            $total += $amount;
            $proposalItem = $proposal->items()->create([
                'sort_order' => $index,
                'currency_id' => $item['currency_id'] ?? $cycle->currency_id,
                'activity_id' => $item['activity_id'],
                'title' => $item['title'],
                'description' => $item['description'] ?? null,
                'unit' => $item['unit'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'amount' => number_format($amount, 2, '.', ''),
            ]);

            foreach ($cyclePeriods as $period) {
                $allocation = $allocationsByNumber->get($period['period_number']);
                if (!$allocation) {
                    throw ValidationException::withMessages(["items.{$index}.periods" => 'طھط®طµغŒطµ ظ…ط¨ظ„ط؛ ط¨ط±ط§غŒ ظ‡ظ…ظ‡ ظ…ط§ظ‡â€Œظ‡ط§غŒ ط¯ظˆط±ظ‡ ط§ظ„ط²ط§ظ…غŒ ط§ط³طھ.']);
                }
                $proposalItem->periods()->create([
                    'period_number' => $period['period_number'],
                    'starts_on' => $period['starts_on'],
                    'ends_on' => $period['ends_on'],
                    'amount' => number_format((float) $allocation['amount'], 2, '.', ''),
                ]);
            }
        }

        if (!is_finite($total) || $total > 9999999999999999.99) {
            throw ValidationException::withMessages(['items' => 'ط¬ظ…ط¹ ط±ط¯غŒظپâ€Œظ‡ط§ ط§ط² ط­ط¯ ظ…ط¬ط§ط² ظ…ط¨ظ„ط؛ ظ¾غŒط´ظ†ظ‡ط§ط¯ ط¨غŒط´طھط± ط§ط³طھ.']);
        }

        $proposal->update(['requested_amount' => number_format($total, 2, '.', '')]);
    }

    private function assertItemAllocationsMatchTotals(BudgetProposal $proposal): void
    {
        $items = $proposal->items()->with('periods')->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'ظ¾غŒط´ظ†ظ‡ط§ط¯ ط¨ط§غŒط¯ ط¯ط³طھâ€Œع©ظ… غŒع© ط±ط¯غŒظپ ط¬ط²ط¦غŒط§طھ ط¯ط§ط´طھظ‡ ط¨ط§ط´ط¯.']);
        }

        $proposalItemsTotal = 0;
        foreach ($items as $item) {
            $proposalItemsTotal += $this->moneyToCents($item->amount);
            $allocatedCents = $item->periods->sum(fn ($period) => $this->moneyToCents($period->amount));
            if ($allocatedCents !== $this->moneyToCents($item->amount)) {
                throw ValidationException::withMessages([
                    'items' => "ط¬ظ…ط¹ طھط®طµغŒطµâ€Œظ‡ط§غŒ ظ…ط§ظ‡ط§ظ†ظ‡ ط±ط¯غŒظپ آ«{$item->title}آ» ط¨ط§غŒط¯ ط¨ط§ ظ…ط¨ظ„ط؛ ظ‡ظ…ط§ظ† ط±ط¯غŒظپ ط¨ط±ط§ط¨ط± ط¨ط§ط´ط¯.",
                ]);
            }
        }

        if ($proposalItemsTotal !== $this->moneyToCents($proposal->requested_amount)) {
            throw ValidationException::withMessages(['items' => 'ط¬ظ…ط¹ ط±ط¯غŒظپâ€Œظ‡ط§ ط¨ط§ ظ…ط¨ظ„ط؛ ع©ظ„ ظ¾غŒط´ظ†ظ‡ط§ط¯ ط³ط§ط²ع¯ط§ط± ظ†غŒط³طھ.']);
        }
    }

    private function moneyToCents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function buildCyclePeriods(BudgetCycle $cycle): array
    {
        $base = Jalalian::fromDateTime($cycle->starts_on);
        $startGregorian = $cycle->starts_on->toDateString();
        $endGregorian = $cycle->ends_on->toDateString();
        if ($endGregorian <= $startGregorian) {
            throw ValidationException::withMessages(['ends_on' => 'طھط§ط±غŒط® ظ¾ط§غŒط§ظ† ط¨ط§غŒط¯ ط¨ط¹ط¯ ط§ط² طھط§ط±غŒط® ط´ط±ظˆط¹ ط¨ط§ط´ط¯ طھط§ ط¨ط§ط²ظ‡â€Œظ‡ط§غŒ ظ…ط§ظ‡ط§ظ†ظ‡ ط³ط§ط®طھظ‡ ط´ظˆظ†ط¯.']);
        }

        $periods = [];
        for ($number = 1; ; $number++) {
            $periodStart = $this->jalaliMonthFromAnchor($base, $number - 1)->toCarbon()->toDateString();
            if ($periodStart >= $endGregorian) {
                break;
            }
            $nextBoundary = $this->jalaliMonthFromAnchor($base, $number)->toCarbon()->toDateString();
            $periodEnd = min($nextBoundary, $endGregorian);
            $periods[] = [
                'period_number' => $number,
                'starts_on' => $periodStart,
                'ends_on' => $periodEnd,
                'starts_on_jalali' => Jalalian::fromDateTime($periodStart)->format('Y/m/d'),
                'ends_on_jalali' => Jalalian::fromDateTime($periodEnd)->format('Y/m/d'),
            ];
        }

        return $periods;
    }

    private function jalaliMonthFromAnchor(Jalalian $base, int $offset): Jalalian
    {
        $monthIndex = ($base->getYear() * 12) + ($base->getMonth() - 1) + $offset;
        $year = intdiv($monthIndex, 12);
        $month = ($monthIndex % 12) + 1;
        $firstDay = new Jalalian($year, $month, 1);
        $day = min($base->getDay(), $firstDay->getMonthDays());

        return new Jalalian($year, $month, $day);
    }

    public function units(Request $request): JsonResponse
    {
        $query = OrganizationalUnit::query()
            ->select('id', 'title', 'code', 'level', 'parent_id')
            ->where('is_active', true);
        if (!$this->canViewAllUnits($request->user())) {
            $unitId = $request->user()->employeePosition?->organizational_unit_id;
            $query->whereKey($unitId ?: 0);
        }
        $units = $query->orderBy('path')->orderBy('title')->get();

        return response()->json(['data' => $units]);
    }

    public function activities(Request $request): JsonResponse
    {
        $unitId = $request->query('unit_id');
        if ($unitId !== null) {
            $request->validate(['unit_id' => ['required', 'integer', 'exists:organizational_units,id']]);
            $this->authorizeProposalUnit($request, $unitId);
        } elseif (!$this->canViewAllUnits($request->user())) {
            $unitId = $request->user()->employeePosition?->organizational_unit_id;
        }

        $activities = BudgetActivity::query()
            ->with('project.program.objective')
            ->where('is_active', true)
            ->when(!$unitId, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($unitId, fn ($query) => $query->where('organizational_unit_id', $unitId))
            ->orderBy('code')
            ->get()
            ->map(fn (BudgetActivity $activity) => [
                'id' => $activity->id,
                'code' => $activity->code,
                'title' => $activity->title,
                'organizational_unit_id' => $activity->organizational_unit_id,
                'project_title' => $activity->project?->title,
                'program_title' => $activity->project?->program?->title,
                'objective_title' => $activity->project?->program?->objective?->title,
            ]);

        return response()->json(['data' => $activities]);
    }

    private function canViewAllUnits($user): bool
    {
        return $user->can('budget.access.manage')
            || $user->can('budget.proposals.review')
            || $user->can('budget.proposals.decide');
    }

    private function authorizeProposalUnit(Request $request, int|string $unitId): void
    {
        if ($this->canViewAllUnits($request->user())) {
            return;
        }

        $assignedUnitId = $request->user()->employeePosition?->organizational_unit_id;
        abort_unless($assignedUnitId && (int) $assignedUnitId === (int) $unitId, 403, 'ظپظ‚ط· ط¨ط±ط§غŒ ظˆط§ط­ط¯ ط³ط§ط²ظ…ط§ظ†غŒ ط®ظˆط¯طھط§ظ† ظ…غŒâ€Œطھظˆط§ظ†غŒط¯ ظ¾غŒط´ظ†ظ‡ط§ط¯ ط«ط¨طھ غŒط§ ظˆغŒط±ط§غŒط´ ع©ظ†غŒط¯.');
    }
}
