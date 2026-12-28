<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Modules\Budget\App\Models\BudgetCycle;
use Modules\Budget\App\Models\BudgetCurrency;
use Modules\Budget\App\Models\BudgetMoneySettings;
use Morilog\Jalali\Jalalian;
use Throwable;

class BudgetCycleController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => BudgetCycle::query()->with('currency:id,code,name,symbol,decimal_places')
                ->orderByDesc('fiscal_year')
                ->orderByDesc('id')
                ->get()->map(fn ($cycle) => $this->withCurrencies($cycle)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'starts_on' => $this->normalizeDateDigits($request->input('starts_on')),
            'ends_on' => $this->normalizeDateDigits($request->input('ends_on')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'currency_id' => ['nullable', 'integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'currency_ids' => ['nullable', 'array', 'min:1'],
            'currency_ids.*' => ['integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'starts_on' => ['required', 'string', 'regex:/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/'],
            'ends_on' => ['required', 'string', 'regex:/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/'],
        ]);

        [$startsOn, $startYear] = $this->toGregorianDate($data['starts_on'], 'starts_on');
        [$endsOn, $endYear] = $this->toGregorianDate($data['ends_on'], 'ends_on');
        if ($endsOn <= $startsOn) {
            throw ValidationException::withMessages(['ends_on' => 'تاریخ پایان باید پس از تاریخ شروع باشد.']);
        }

        $currencyIds = array_values(array_unique(array_map('intval', $data['currency_ids'] ?? [])));
        $primaryCurrencyId = $data['currency_id'] ?? ($currencyIds[0] ?? BudgetMoneySettings::current()->default_currency_id);
        if (!in_array((int) $primaryCurrencyId, $currencyIds, true)) $currencyIds[] = (int) $primaryCurrencyId;
        $cycle = BudgetCycle::create([
            'name' => $data['name'],
            'currency_id' => $primaryCurrencyId,
            'currency_ids' => $currencyIds,
            'fiscal_year' => $startYear . '-' . $endYear,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'status' => BudgetCycle::STATUS_DRAFT,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->withCurrencies($cycle->load('currency:id,code,name,symbol,decimal_places'))], 201);
    }

    public function show(BudgetCycle $cycle): JsonResponse
    {
        return response()->json(['data' => $this->withCurrencies($cycle->load('currency:id,code,name,symbol,decimal_places'))]);
    }

    public function update(Request $request, BudgetCycle $cycle): JsonResponse
    {
        if ($cycle->status === BudgetCycle::STATUS_CLOSED) {
            return response()->json(['message' => 'دوره بسته‌شده قابل ویرایش نیست.'], 422);
        }

        $allowedTransitions = $cycle->status === BudgetCycle::STATUS_DRAFT
            ? [BudgetCycle::STATUS_DRAFT, BudgetCycle::STATUS_OPEN]
            : [BudgetCycle::STATUS_OPEN, BudgetCycle::STATUS_CLOSED];

        $normalizedDates = [];
        foreach (['starts_on', 'ends_on'] as $field) {
            if ($request->exists($field)) {
                $normalizedDates[$field] = $this->normalizeDateDigits($request->input($field));
            }
        }
        $request->merge($normalizedDates);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'currency_id' => ['sometimes', 'required', 'integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'currency_ids' => ['sometimes', 'array', 'min:1'],
            'currency_ids.*' => ['integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'starts_on' => ['sometimes', 'required', 'string', 'regex:/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/'],
            'ends_on' => ['sometimes', 'required', 'string', 'regex:/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/'],
            'status' => ['sometimes', Rule::in($allowedTransitions)],
        ]);

        if (isset($data['currency_id']) && (int) $data['currency_id'] !== (int) $cycle->currency_id) {
            $hasFinancialData = $cycle->proposals()->exists()
                || DB::table('budget_activity_performances')->where('budget_cycle_id', $cycle->id)->exists()
                || DB::table('budget_kpi_performances')->where('budget_cycle_id', $cycle->id)->exists();
            if ($hasFinancialData) {
                throw ValidationException::withMessages(['currency_id' => 'پس از ثبت پیشنهاد یا عملکرد، ارز دوره قابل تغییر نیست.']);
            }
        }
        if (isset($data['currency_ids'])) {
            $data['currency_ids'] = array_values(array_unique(array_map('intval', $data['currency_ids'])));
            $primary = (int) ($data['currency_id'] ?? $cycle->currency_id);
            if (!in_array($primary, $data['currency_ids'], true)) $data['currency_ids'][] = $primary;
        }

        $startYear = (int) Jalalian::fromDateTime($cycle->starts_on)->getYear();
        $endYear = (int) Jalalian::fromDateTime($cycle->ends_on)->getYear();
        if (array_key_exists('starts_on', $data)) {
            [$data['starts_on'], $startYear] = $this->toGregorianDate($data['starts_on'], 'starts_on');
        }
        if (array_key_exists('ends_on', $data)) {
            [$data['ends_on'], $endYear] = $this->toGregorianDate($data['ends_on'], 'ends_on');
        }

        $startsOn = $data['starts_on'] ?? $cycle->starts_on->toDateString();
        $endsOn = $data['ends_on'] ?? $cycle->ends_on->toDateString();
        if ($endsOn <= $startsOn) {
            throw ValidationException::withMessages(['ends_on' => 'تاریخ پایان باید پس از تاریخ شروع باشد.']);
        }
        if ((array_key_exists('starts_on', $data) || array_key_exists('ends_on', $data))
            && $cycle->proposals()->exists()
            && ($startsOn !== $cycle->starts_on->toDateString() || $endsOn !== $cycle->ends_on->toDateString())) {
            throw ValidationException::withMessages(['starts_on' => 'پس از ثبت پیشنهاد در دوره، بازه مالی قابل تغییر نیست.']);
        }
        if (array_key_exists('starts_on', $data) || array_key_exists('ends_on', $data)) {
            $data['fiscal_year'] = $startYear . '-' . $endYear;
        }

        $cycle->update($data);

        return response()->json(['data' => $this->withCurrencies($cycle->fresh()->load('currency:id,code,name,symbol,decimal_places'))]);
    }

    public function destroy(BudgetCycle $cycle): JsonResponse
    {
        if ($cycle->status !== BudgetCycle::STATUS_DRAFT) {
            return response()->json(['message' => 'فقط دوره پیش‌نویس قابل حذف است.'], 422);
        }

        $cycle->delete();

        return response()->json([], 204);
    }

    private function normalizeDateDigits(mixed $date): mixed
    {
        if (!is_string($date)) {
            return null;
        }

        return strtr($date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function toGregorianDate(string $date, string $field): array
    {
        $parts = preg_split('/[\/-]/', $date);

        try {
            $jalali = new Jalalian((int) $parts[0], (int) $parts[1], (int) $parts[2]);
            return [$jalali->toCarbon()->toDateString(), $jalali->getYear()];
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی واردشده معتبر نیست.']);
        }
    }

    private function withCurrencies(BudgetCycle $cycle): BudgetCycle
    {
        $ids = $cycle->currency_ids ?: [$cycle->currency_id];
        $cycle->setAttribute('currencies', BudgetCurrency::query()->whereIn('id', $ids)->where('is_active', true)->get(['id', 'code', 'name', 'symbol', 'decimal_places']));
        return $cycle;
    }
}
