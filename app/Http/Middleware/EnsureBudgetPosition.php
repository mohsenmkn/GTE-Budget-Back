<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\BudgetAccessService;
use Symfony\Component\HttpFoundation\Response;

class EnsureBudgetPosition
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(BudgetAccessService::class)->canEnter($request->user()), 403, 'برای ورود به سامانه بودجه‌ریزی مجوز یا سمت سازمانی مجاز ندارید.');

        return $next($request);
    }
}
