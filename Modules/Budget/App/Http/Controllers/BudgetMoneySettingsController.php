<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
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
            'manual_dollar_rate_irr' => ['nullable', 'numeric', 'min:0'],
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

    public function assets(): JsonResponse
    {
        $settings = BudgetMoneySettings::current();
        $apiKey = (string) config('services.arzdigital.api_key');
        if ($apiKey === '') {
            return response()->json(['message' => 'کلید API ارزدیجیتال در تنظیمات سرور ثبت نشده است.'], 503);
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-API-Key' => $apiKey])
                ->timeout(20)
                ->get(config('services.arzdigital.assets_url'), ['slugs' => 'united-states-dollar']);
        } catch (\Throwable $exception) {
            return response()->json(['message' => 'ارتباط با سرویس مبنای ارزی برقرار نشد.'], 502);
        }

        if ($response->failed()) {
            return response()->json(['message' => 'سرویس مبنای ارزی پاسخ معتبر نداد.'], 502);
        }

        $payload = $response->json();
        $market = is_array($payload['data'] ?? null) ? $payload['data'] : (is_array($payload) ? $payload : []);
        $assets = array_values(array_filter($market, 'is_array'));
        if (isset($market['assets']) && is_array($market['assets'])) $assets = array_values(array_filter($market['assets'], 'is_array'));
        if (isset($market['prices']) && is_array($market['prices'])) $assets = array_values(array_filter($market['prices'], 'is_array'));
        if (isset($market['items']) && is_array($market['items'])) $assets = array_values(array_filter($market['items'], 'is_array'));
        $asset = $assets[0] ?? [];
        $dollarRate = $asset['price_irr'] ?? $asset['price'] ?? $asset['value'] ?? $asset['current_price'] ?? null;
        return response()->json([
            'data' => [
                'assets' => $assets,
                'dollar_rate_irr' => $this->effectiveDollarRate($settings ?? null, $dollarRate),
                'dollar_rate_source' => $this->manualDollarRate($settings ?? null) !== null ? 'manual' : 'api',
                'currency_base' => 'IRR',
                'freshness' => $asset['updated_at'] ?? $asset['last_updated'] ?? null,
                'sources' => [],
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
    }

    private function payload(): array
    {
        $settings = BudgetMoneySettings::current();
        return [
            'display_scale' => $settings->display_scale,
            'scale_label' => $settings->scale_label,
            'manual_dollar_rate_irr' => $settings->manual_dollar_rate_irr,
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

    private function manualDollarRate(?BudgetMoneySettings $settings): ?float
    {
        return $settings && $settings->manual_dollar_rate_irr !== null
            ? (float) $settings->manual_dollar_rate_irr
            : null;
    }

    private function effectiveDollarRate(?BudgetMoneySettings $settings, mixed $apiRate): ?float
    {
        return $this->manualDollarRate($settings) ?? (is_numeric($apiRate) ? (float) $apiRate : null);
    }
}
