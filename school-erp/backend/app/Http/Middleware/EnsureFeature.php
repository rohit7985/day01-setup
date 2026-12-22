<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\Support\SubscriptionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureFeature
{
    public function __construct(private readonly SubscriptionAccess $access) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $this->access->assertModule($module);

        return $next($request);
    }
}
