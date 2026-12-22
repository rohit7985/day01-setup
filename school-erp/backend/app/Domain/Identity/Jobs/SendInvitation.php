<?php

declare(strict_types=1);

namespace App\Domain\Identity\Jobs;

use App\Domain\Identity\Models\UserInvitation;
use App\Notifications\InvitationNotification;
use App\Support\Tenancy\InSchool;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Mints the invitation token while sending, so the plain token never sits in the queue
 * or the database. The invitation is loaded inside the school's scope.
 */
final class SendInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $schoolId, public readonly int $invitationId)
    {
        $this->afterCommit();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InSchool($this->schoolId)];
    }

    public function handle(): void
    {
        $invitation = UserInvitation::query()->with('school')->findOrFail($this->invitationId);

        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            return;
        }

        $token = Str::random(64);
        $invitation->update([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(UserInvitation::VALID_DAYS),
            'last_sent_at' => now(),
        ]);

        Notification::route('mail', [$invitation->email => $invitation->name])
            ->notifyNow(new InvitationNotification($invitation->school->name, $token));
    }
}
