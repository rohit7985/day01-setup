<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Support\Tokens;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Password;

final class ResetPassword
{
    public function __construct(private readonly Tokens $tokens, private readonly AuditLogger $audit) {}

    /** The caller always gets the same answer, whether or not the account exists. */
    public function sendLink(string $email): void
    {
        Password::sendResetLink(['email' => $email, 'status' => User::STATUS_ACTIVE]);
    }

    public function reset(string $email, string $token, string $password): void
    {
        $status = Password::reset(
            ['email' => $email, 'token' => $token, 'password' => $password, 'status' => User::STATUS_ACTIVE],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    // Using the emailed link proves control of the mailbox.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                $this->tokens->revokeAll($user);
                $this->audit->record('auth.password_reset', $user, actorId: $user->id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ProblemException::field('token', 'reset_link_invalid');
        }
    }
}
