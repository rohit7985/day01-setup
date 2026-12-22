<?php

declare(strict_types=1);

namespace App\Domain\Platform\Queries;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Tenancy\Models\SchoolBranch;

/** Per-tenant usage figures for the platform console (FR-ADM-3): counts and dates only. */
final class SchoolUsage
{
    /** @return array{members: int, branches: int, last_activity_at: string|null} */
    public function __invoke(int $schoolId): array
    {
        /** @var AuditLog|null $last */
        $last = AuditLog::acrossSchools()->where('school_id', $schoolId)->where('actor_type', 'user')->latest('created_at')->first();

        return [
            'members' => SchoolMembership::acrossSchools()->where('school_id', $schoolId)->count(),
            'branches' => SchoolBranch::acrossSchools()->where('school_id', $schoolId)->count(),
            'last_activity_at' => $last?->created_at->toIso8601ZuluString(),
        ];
    }

    public function pendingOwnerInvitation(int $schoolId): ?UserInvitation
    {
        $ownerRole = Role::forSchool($schoolId)->where('name', RoleCatalogue::OWNER)->firstOrFail();

        return UserInvitation::acrossSchools()->pending()->where('school_id', $schoolId)
            ->whereJsonContains('role_ids', $ownerRole->id)->oldest('id')->first();
    }
}
