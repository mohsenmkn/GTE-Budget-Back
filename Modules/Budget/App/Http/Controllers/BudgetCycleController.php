<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Budget\App\Models\BudgetCycle;

class BudgetCycleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => BudgetCycle::query()
                ->orderByDesc('fiscal_year')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'fiscal_year' => ['required', 'string', 'max:10'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $cycle = BudgetCycle::create($data + [
            'status' => BudgetCycle::STATUS_DRAFT,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $cycle], 201);
    }

    public function show(BudgetCycle $cycle): JsonResponse
    {
        return response()->json(['data' => $cycle]);
    }

    public function update(Request $request, BudgetCycle $cycle): JsonResponse
    {
        if ($cycle->status === BudgetCycle::STATUS_CLOSED) {
            return response()->json(['message' => 'دوره بسته‌شده قابل ویرایش نیست.'], 422);
        }

        $allowedTransitions = $cycle->status === BudgetCycle::STATUS_DRAFT
            ? [BudgetCycle::STATUS_DRAFT, BudgetCycle::STATUS_OPEN]
            : [BudgetCycle::STATUS_OPEN, BudgetCycle::STATUS_CLOSED];

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'fiscal_year' => ['sometimes', 'required', 'string', 'max:10'],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['sometimes', Rule::in($allowedTransitions)],
        ]);

        $cycle->update($data);

        return response()->json(['data' => $cycle->fresh()]);
    }

    public function destroy(BudgetCycle $cycle): JsonResponse
    {
        if ($cycle->status !== BudgetCycle::STATUS_DRAFT) {
            return response()->json(['message' => 'فقط دوره پیش‌نویس قابل حذف است.'], 422);
        }

        $cycle->delete();

        return response()->json([], 204);
    }
}
