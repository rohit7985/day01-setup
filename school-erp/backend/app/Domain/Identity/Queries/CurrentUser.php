<?php

declare(strict_types=1);

namespace App\Domain\Identity\Queries;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Platform\Models\SupportAccessGrant;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Http\Resources\SchoolResource;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Everything the app shell needs after sign-in. Mirrors server rules for display; it grants nothing. */
final class CurrentUser
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly RoleAssignment $roles,
        private readonly SchoolSettings $settings,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(User $user): array
    {
        $isPlatformAdmin = $user->isPlatformAdmin();
        $activeSchoolId = $user->currentAccessToken()->active_school_id;

        return [
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'locale' => $user->locale, 'mfa_enabled' => $user->mfa_enabled,
                'last_login_at' => $user->last_login_at?->toIso8601ZuluString(),
            ],
            'is_platform_admin' => $isPlatformAdmin,
            'mfa_setup_required' => $isPlatformAdmin && ! $user->mfa_enabled,
            'platform_permissions' => $isPlatformAdmin ? PermissionCatalogue::PLATFORM : [],
            'schools' => $user->memberships()->with('school')
                ->where('status', SchoolMembership::STATUS_ACTIVE)->get()
                ->map(static fn (SchoolMembership $m): array => [
                    'id' => $m->school_id, 'name' => $m->school->name, 'code' => $m->school->code, 'status' => $m->school->status,
                ])->all(),
            'active_school' => $activeSchoolId === null ? null : $this->activeSchool($user, $activeSchoolId),
        ];
    }

    /** @return array<string, mixed>|null */
    private function activeSchool(User $user, int $schoolId): ?array
    {
        $isMember = $user->memberships()->where('school_id', $schoolId)->where('status', SchoolMembership::STATUS_ACTIVE)->exists();
        $grant = $isMember || ! $user->isPlatformAdmin() ? null : SupportAccessGrant::acrossSchools()->usable()
            ->where('school_id', $schoolId)->where('granted_to_user_id', $user->id)->latest('id')->first();

        if (! $isMember && $grant === null) {
            return null;
        }

        return $this->tenant->runFor($schoolId, function () use ($user, $schoolId, $grant): array {
            $school = School::query()->findOrFail($schoolId);
            $roles = $grant === null ? $this->roles->rolesOf($user->id) : collect();
            $subscription = Subscription::query()->with('plan.modules')->first();

            return [
                'school' => (new SchoolResource($school))->resolve(),
                'usable' => $school->isUsable() || $grant !== null,
                'roles' => $roles->map(static fn (Role $r): array => ['slug' => $r->name, 'name' => $r->display_name])->values()->all(),
                'permissions' => $grant !== null ? $grant->permissions : DB::table('role_has_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->whereIn('role_id', $roles->pluck('id'))->distinct()->orderBy('name')->pluck('name')->all(),
                'modules' => $subscription?->plan->enabledModules() ?? [],
                'subscription_status' => $subscription?->effectiveStatus(),
                'writable' => $grant === null && ($subscription?->isWritable() ?? false),
                'default_locale' => $this->settings->all()['locale.default'],
                'support_expires_at' => $grant?->expires_at->toIso8601ZuluString(),
            ];
        });
    }
}
