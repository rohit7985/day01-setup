<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Support\LoginLimiter;
use App\Domain\Identity\Support\Mfa;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Hash;

final class ManageMfa
{
    public function __construct(
        private readonly Mfa $mfa,
        private readonly AuditLogger $audit,
        private readonly LoginLimiter $limiter,
    ) {}

    /** @return array{secret: string, otpauth_uri: string} */
    public function begin(User $user): array
    {
        if ($user->mfa_enabled) {
            throw ProblemException::conflict('mfa-already-enabled');
        }

        $secret = $this->mfa->newSecret();
        $user->forceFill(['mfa_secret' => $secret, 'mfa_last_step' => null])->save();

        return ['secret' => $secret, 'otpauth_uri' => $this->mfa->uri($user, $secret)];
    }

    /** @return list<string> recovery codes, shown once */
    public function enable(User $user, string $code): array
    {
        if ($user->mfa_enabled) {
            throw ProblemException::conflict('mfa-already-enabled');
        }

        if (! $this->mfa->consumeCode($user, $code)) {
            throw ProblemException::field('code', 'mfa_code_wrong');
        }

        $user->forceFill(['mfa_enabled' => true])->save();
        $codes = $this->mfa->issueRecoveryCodes($user);
        $this->audit->record('auth.mfa_enabled', $user);

        return $codes;
    }

    public function disable(User $user, string $password): void
    {
        $this->confirmPassword($user, $password);

        if ($user->isPlatformAdmin()) {
            throw ProblemException::forbidden('mfa-mandatory');
        }

        $user->forceFill([
            'mfa_enabled' => false, 'mfa_secret' => null, 'mfa_recovery_codes' => null, 'mfa_last_step' => null,
        ])->save();
        $this->audit->record('auth.mfa_disabled', $user);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        $this->confirmPassword($user, $password);

        if (! $user->mfa_enabled) {
            throw ProblemException::conflict('mfa-not-enabled');
        }

        $codes = $this->mfa->issueRecoveryCodes($user);
        $this->audit->record('auth.mfa_recovery_regenerated', $user);

        return $codes;
    }

    private function confirmPassword(User $user, string $password): void
    {
        $this->limiter->ensureAllowed($user->email, request()->ip());

        if (! Hash::check($password, $user->password)) {
            $this->limiter->failed($user->email, request()->ip());
            throw ProblemException::field('password', 'password_wrong');
        }
    }
}
