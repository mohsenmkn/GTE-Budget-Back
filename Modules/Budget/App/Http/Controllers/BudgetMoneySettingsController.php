<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Budget\App\Models\BudgetCurrency;
use Modules\Budget\App\Models\BudgetMoneySettings;

class BudgetMoneySettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'default_currency_id' => ['required', 'integer', Rule::exists('budget_currencies', 'id')->where('is_active', true)],
            'display_scale' => ['required', 'integer', Rule::in([1, 1000, 1000000, 1000000000])],
        ]);
        $data['scale_label'] = [
            1 => 'واحد اصلی', 1000 => 'هزار', 1000000 => 'میلیون', 1000000000 => 'میلیارد',
        ][$data['display_scale']];
        BudgetMoneySettings::query()->firstOrFail()->update($data);

        return response()->json(['data' => $this->payload()]);
    }

    public function storeCurrency(Request $request): JsonResponse
    {
        $request->merge(['code' => strtoupper((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:8', 'alpha_dash', 'unique:budget_currencies,code'],
            'name' => ['required', 'string', 'max:80'],
            'symbol' => ['nullable', 'string', 'max:12'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:4'],
        ]);
        $currency = BudgetCurrency::query()->create($data + ['is_active' => true]);

        return response()->json(['data' => $currency], 201);
    }

    private function payload(): array
    {
        $settings = BudgetMoneySettings::current();
        return [
            'display_scale' => $settings->display_scale,
            'scale_label' => $settings->scale_label,
            'default_currency' => $settings->defaultCurrency,
            'currencies' => BudgetCurrency::query()->where('is_active', true)->orderBy('name')->get(),
            'available_scales' => [
                ['factor' => 1, 'label' => 'واحد اصلی'],
                ['factor' => 1000, 'label' => 'هزار'],
                ['factor' => 1000000, 'label' => 'میلیون'],
                ['factor' => 1000000000, 'label' => 'میلیارد'],
            ],
        ];
    }
}
