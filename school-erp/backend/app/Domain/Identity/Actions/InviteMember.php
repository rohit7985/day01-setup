<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Jobs\SendInvitation;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Runs inside the active school. Callers must have authorised the roles already. */
final class InviteMember
{
    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    /** @param list<int> $roleIds */
    public function __invoke(string $name, string $email, ?string $phone, array $roleIds, ?int $invitedBy): UserInvitation
    {
        $email = mb_strtolower($email);

        return DB::transaction(function () use ($name, $email, $phone, $roleIds, $invitedBy): UserInvitation {
            // Only this school's members are checked: whether the email is known elsewhere is not revealed.
            if (SchoolMembership::query()->whereHas('user', static fn ($q) => $q->where('email', $email))->exists()) {
                throw ProblemException::field('email', 'already_member');
            }

            if (UserInvitation::query()->pending()->where('email', $email)->lockForUpdate()->exists()) {
                throw ProblemException::field('email', 'already_invited');
            }

            $invitation = UserInvitation::query()->create([
                'name' => $name, 'email' => $email, 'phone' => $phone,
                'role_ids' => $roleIds, 'invited_by' => $invitedBy,
            ]);
            $this->audit->record('member.invited', $invitation, after: ['email' => $email, 'role_ids' => $roleIds]);
            SendInvitation::dispatch($this->tenant->idOrFail(), $invitation->id);

            return $invitation;
        });
    }

    public function resend(UserInvitation $invitation): void
    {
        $this->ensurePending($invitation);

        if ($invitation->last_sent_at?->isAfter(now()->subMinute())) {
            throw new ProblemException('rate-limit', 429, headers: ['Retry-After' => '60']);
        }

        SendInvitation::dispatch($this->tenant->idOrFail(), $invitation->id);
        $this->audit->record('member.invitation_resent', $invitation);
    }

    public function revoke(UserInvitation $invitation): void
    {
        $this->ensurePending($invitation);
        $invitation->update(['revoked_at' => now(), 'token_hash' => null]);
        $this->audit->record('member.invitation_revoked', $invitation);
    }

    private function ensurePending(UserInvitation $invitation): void
    {
        if (in_array($invitation->state(), ['accepted', 'revoked'], true)) {
            throw ProblemException::conflict('invitation-closed');
        }
    }
}
