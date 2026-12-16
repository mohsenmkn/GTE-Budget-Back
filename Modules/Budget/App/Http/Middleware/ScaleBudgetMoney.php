<?php

namespace Modules\Budget\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Budget\App\Models\BudgetMoneySettings;
use Symfony\Component\HttpFoundation\Response;

class ScaleBudgetMoney
{
    private const MONEY_KEYS = ['amount', 'unit_price', 'actual_amount', 'approved_amount', 'requested_amount', 'approved_budget', 'actual_expense', 'monthly_amounts'];

    public function handle(Request $request, Closure $next): Response
    {
        $scale = (float) (BudgetMoneySettings::query()->value('display_scale') ?: 1000000);
        $request->replace($this->transform($request->all(), $scale, true));

        $response = $next($request);
        if ($response instanceof JsonResponse && $response->getStatusCode() !== 204) {
            $data = $response->getData(true);
            $response->setData($this->transform($data, $scale, false));
        }

        return $response;
    }

    private function transform(mixed $value, float $scale, bool $toStorage, ?string $key = null): mixed
    {
        if ($this->isMoneyKey($key)) {
            if (is_array($value)) {
                return array_map(fn ($item) => $this->transformMoneyValue($item, $scale, $toStorage), $value);
            }
            return $this->transformMoneyValue($value, $scale, $toStorage);
        }

        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $childKey => $child) {
            $result[$childKey] = $this->transform($child, $scale, $toStorage, (string) $childKey);
        }
        return $result;
    }

    private function transformMoneyValue(mixed $value, float $scale, bool $toStorage): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->transformMoneyValue($item, $scale, $toStorage), $value);
        }
        if (!is_numeric($value)) {
            return $value;
        }
        $number = (float) $value;
        if ($toStorage && $number * $scale > 9999999999999999.99) {
            throw ValidationException::withMessages(['amount' => 'مبلغ واردشده پس از تبدیل از ظرفیت ذخیره‌سازی سامانه بیشتر است.']);
        }
        return $toStorage ? round($number * $scale, 2) : round($number / $scale, 6);
    }

    private function isMoneyKey(?string $key): bool
    {
        return $key !== null && (in_array($key, self::MONEY_KEYS, true) || str_ends_with($key, '_amount'));
    }
}
