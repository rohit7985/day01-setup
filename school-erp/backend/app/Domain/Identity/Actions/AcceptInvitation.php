<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Identity\Support\LoginLimiter;
use App\Domain\Identity\Support\RoleAssignment;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Turns an emailed invitation into a membership (W1.3). The person signs in afterwards. */
final class AcceptInvitation
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly RoleAssignment $roles,
        private readonly AuditLogger $audit,
        private readonly LoginLimiter $limiter,
    ) {}

    /** The token itself is the credential here, so the lookup is cross-tenant by design. */
    public function find(string $token): UserInvitation
    {
        $invitation = UserInvitation::acrossSchools()->with('school')
            ->where('token_hash', hash('sha256', $token))->first();

        if ($invitation === null || $invitation->state() !== 'pending' || ! $invitation->school->isUsable()) {
            throw new ProblemException('invitation-invalid', 404);
        }

        return $invitation;
    }

    public function __invoke(string $token, string $password, string $locale): User
    {
        $invitation = $this->find($token);

        return $this->tenant->runFor($invitation->school_id, fn (): User => DB::transaction(
            function () use ($invitation, $password, $locale): User {
                // Lock, then re-check: a double click must not accept twice.
                $locked = UserInvitation::query()->lockForUpdate()->findOrFail($invitation->id);

                if ($locked->state() !== 'pending') {
                    throw new ProblemException('invitation-invalid', 404);
                }

                $user = User::query()->where('email', $locked->email)->first();

                if ($user === null) {
                    $user = new User([
                        'name' => $locked->name, 'email' => $locked->email, 'phone' => $locked->phone,
                        'password' => $password, 'locale' => $locale,
                    ]);
                    $user->forceFill(['email_verified_at' => now()])->save();
                } else {
                    $this->confirmExisting($user, $password);
                }

                SchoolMembership::query()->create([
                    'user_id' => $user->id, 'status' => SchoolMembership::STATUS_ACTIVE,
                    'invited_by' => $locked->invited_by, 'joined_at' => now(),
                ]);
                // Roles deleted since the invitation was sent are simply not granted.
                $roles = Role::forSchool($this->tenant->idOrFail())->whereIn('id', $locked->role_ids)->get();
                $this->roles->sync($user->id, $roles);
                $locked->update(['accepted_at' => now(), 'token_hash' => null]);
                $this->audit->record('member.joined', $user, after: ['roles' => $roles->pluck('name')->all()], actorId: $user->id);

                return $user;
            },
        ));
    }

    /** An invitation link must never be able to replace the password of an existing account. */
    private function confirmExisting(User $user, string $password): void
    {
        $this->limiter->ensureAllowed($user->email, request()->ip());

        if ($user->status !== User::STATUS_ACTIVE || ! Hash::check($password, $user->password)) {
            $this->limiter->failed($user->email, request()->ip());
            throw ProblemException::field('password', 'password_wrong');
        }
    }
}
