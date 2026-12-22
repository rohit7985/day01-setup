<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\Support\SubscriptionAccess;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** An expired school keeps reading its data but cannot change it (FR-TEN-6). */
final class EnsureSubscriptionWritable
{
    public function __construct(private readonly SubscriptionAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! $this->access->isWritable()) {
            throw ProblemException::forbidden('subscription-read-only');
        }

        return $next($request);
    }
}
