<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\SchoolMembership;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;

final class SwitchSchool
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(User $user, int $schoolId): void
    {
        $member = $user->memberships()->with('school')
            ->where('school_id', $schoolId)
            ->where('status', SchoolMembership::STATUS_ACTIVE)
            ->first();

        // Same answer for "does not exist" and "not yours".
        if ($member === null) {
            throw ProblemException::forbidden('not-a-member');
        }

        if (! $member->school->isUsable()) {
            throw ProblemException::forbidden('school-suspended');
        }

        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();
        $token->forceFill(['active_school_id' => $schoolId])->save();
        $this->audit->record('auth.switch_school', $member->school, schoolId: $schoolId);
    }
}
