<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/** Platform console only: requires the platform role and enrolled MFA (FR-AUTH-2). */
final class EnsurePlatformAdmin
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isPlatformAdmin()) {
            throw ProblemException::forbidden();
        }

        if (! $user->mfa_enabled) {
            throw ProblemException::forbidden('mfa-setup-required');
        }

        $this->registrar->setPermissionsTeamId(TenantContext::PLATFORM_TEAM);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }

    public function terminate(): void
    {
        $this->registrar->setPermissionsTeamId(null);
    }
}
