<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every tenant and platform route names its permission; anything unknown is denied. */
final class EnsurePermission
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        /** @var User $user */
        $user = $request->user();
        $grant = $this->context->supportGrant();

        $allowed = $grant !== null
            ? in_array($permission, $grant->permissions, true)
            : $user->checkPermissionTo($permission);

        if (! $allowed) {
            throw ProblemException::forbidden();
        }

        return $next($request);
    }
}
