<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Domain\Identity\Support\Tokens;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Role and status changes for a member of the active school. Either one ends that person's sessions here. */
final class ManageMember
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly RoleAssignment $roles,
        private readonly Tokens $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** @param list<int> $roleIds */
    public function changeRoles(User $actor, SchoolMembership $member, array $roleIds): void
    {
        DB::transaction(function () use ($actor, $member, $roleIds): void {
            $this->roles->authorizeTarget($actor, $member);
            $new = $this->roles->authorizeRoles($actor, $roleIds);
            $old = $this->roles->rolesOf($member->user_id);

            if ($old->contains('name', RoleCatalogue::OWNER) && ! $new->contains('name', RoleCatalogue::OWNER)) {
                $this->roles->ensureAnotherOwner($member->user_id);
            }

            $this->roles->sync($member->user_id, $new);
            $this->tokens->revokeForSchool($member->user_id, $this->tenant->idOrFail());
            $this->audit->record('member.roles_changed', $member,
                ['roles' => $old->pluck('name')->all()], ['roles' => $new->pluck('name')->all()]);
        });
    }

    public function changeStatus(User $actor, SchoolMembership $member, string $status): void
    {
        DB::transaction(function () use ($actor, $member, $status): void {
            $this->roles->authorizeTarget($actor, $member);

            if ($status === SchoolMembership::STATUS_SUSPENDED) {
                if ($this->roles->rolesOf($member->user_id)->contains('name', RoleCatalogue::OWNER)) {
                    $this->roles->ensureAnotherOwner($member->user_id);
                }

                $this->tokens->revokeForSchool($member->user_id, $this->tenant->idOrFail());
            }

            $member->status = $status;
            $this->audit->saveWithAudit($member, 'member.status_changed');
        });
    }
}
