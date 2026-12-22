<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Platform\Models\SupportAccessGrant;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/** R-SUP: explicit, time-limited, read-only and audited (USER_ROLES_PERMISSIONS §6.6). */
final class ManageSupportAccess
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<string> $permissions */
    public function grant(User $admin, int $schoolId, array $permissions, string $justification, int $minutes): SupportAccessGrant
    {
        return DB::transaction(function () use ($admin, $schoolId, $permissions, $justification, $minutes): SupportAccessGrant {
            $grant = SupportAccessGrant::query()->create([
                'school_id' => $schoolId, 'granted_to_user_id' => $admin->id, 'granted_by' => $admin->id,
                'permissions' => $permissions, 'justification' => $justification, 'expires_at' => now()->addMinutes($minutes),
            ]);
            // Recorded against the school, so its owner sees who asked for access and why.
            $this->audit->record('support.granted', $grant, after: [
                'permissions' => $permissions, 'justification' => $justification, 'minutes' => $minutes,
            ], schoolId: $schoolId);

            return $grant;
        });
    }

    /** Point the admin's current session at the school covered by the grant. */
    public function activate(User $admin, int $grantId): SupportAccessGrant
    {
        $grant = SupportAccessGrant::acrossSchools()->with('school')->where('granted_to_user_id', $admin->id)->findOrFail($grantId);

        if ($grant->revoked_at !== null || $grant->expires_at->isPast()) {
            throw ProblemException::forbidden('support-grant-expired');
        }

        /** @var PersonalAccessToken $token */
        $token = $admin->currentAccessToken();
        $token->forceFill(['active_school_id' => $grant->school_id])->save();

        return $grant;
    }

    public function revoke(int $grantId): void
    {
        $grant = SupportAccessGrant::acrossSchools()->findOrFail($grantId);

        if ($grant->revoked_at !== null) {
            return;
        }

        DB::transaction(function () use ($grant): void {
            $grant->update(['revoked_at' => now()]);
            PersonalAccessToken::query()->where('tokenable_id', $grant->granted_to_user_id)
                ->where('tokenable_type', (new User)->getMorphClass())
                ->where('active_school_id', $grant->school_id)->update(['active_school_id' => null]);
            $this->audit->record('support.revoked', $grant, schoolId: $grant->school_id);
        });
    }
}
