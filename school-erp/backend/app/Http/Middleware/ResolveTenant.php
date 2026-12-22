<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Platform\Models\SupportAccessGrant;
use App\Domain\Tenancy\Models\School;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides the active school from the session token and re-checks it on every request
 * (ADR-002). The choice lives on the server; a school_id from the client can only
 * confirm it, never change it. Switching is an explicit call to /auth/switch-tenant.
 */
final class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        $schoolId = $user->currentAccessToken()->active_school_id;

        if ($schoolId === null) {
            throw ProblemException::forbidden('no-active-school');
        }

        $sent = $request->input('school_id');

        if ($sent !== null && (string) $sent !== (string) $schoolId) {
            throw ProblemException::forbidden('tenant-mismatch');
        }

        $grant = null;
        $isMember = $user->memberships()
            ->where('school_id', $schoolId)
            ->where('status', SchoolMembership::STATUS_ACTIVE)
            ->exists();

        if (! $isMember) {
            $grant = $user->isPlatformAdmin()
                ? SupportAccessGrant::acrossSchools()->usable()
                    ->where('school_id', $schoolId)->where('granted_to_user_id', $user->id)->latest('id')->first()
                : null;

            if ($grant === null) {
                throw ProblemException::forbidden('no-active-school');
            }
        }

        if ($grant === null && ! School::query()->findOrFail($schoolId)->isUsable()) {
            throw ProblemException::forbidden('school-suspended');
        }

        $this->context->set($schoolId, $grant);
        // Roles may have been loaded under another team; force a reload inside this school.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        if ($grant === null) {
            return $next($request);
        }

        // R-SUP: read-only, visible, and every request leaves an audit row.
        $this->audit->record('support.access', $grant, after: [
            'method' => $request->method(), 'path' => $request->getPathInfo(),
        ]);

        if (! $request->isMethodSafe()) {
            throw ProblemException::forbidden('support-read-only');
        }

        $response = $next($request);
        $response->headers->set('X-Support-Grant', $grant->id.'; expires='.$grant->expires_at->toIso8601ZuluString());

        return $response;
    }

    public function terminate(): void
    {
        $this->context->clear();
    }
}
