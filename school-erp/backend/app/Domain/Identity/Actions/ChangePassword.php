<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Support\LoginLimiter;
use App\Domain\Identity\Support\Tokens;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Hash;

final class ChangePassword
{
    public function __construct(
        private readonly Tokens $tokens,
        private readonly AuditLogger $audit,
        private readonly LoginLimiter $limiter,
    ) {}

    public function __invoke(User $user, string $current, string $new, ?int $keepTokenId): void
    {
        $this->limiter->ensureAllowed($user->email, request()->ip());

        if (! Hash::check($current, $user->password)) {
            $this->limiter->failed($user->email, request()->ip());
            throw ProblemException::field('current_password', 'password_wrong');
        }

        $user->update(['password' => $new]);
        $this->tokens->revokeAll($user, $keepTokenId);
        $this->audit->record('auth.password_changed', $user);
    }
}
