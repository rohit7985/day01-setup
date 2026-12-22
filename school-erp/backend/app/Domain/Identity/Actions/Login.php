<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Support\LoginLimiter;
use App\Domain\Identity\Support\Mfa;
use App\Domain\Identity\Support\Tokens;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

final class Login
{
    public function __construct(
        private readonly LoginLimiter $limiter,
        private readonly Mfa $mfa,
        private readonly Tokens $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{user: User, token: NewAccessToken, mfa_setup_required: bool} */
    public function __invoke(Request $request, string $email, string $password, ?string $mfaCode, ?string $recoveryCode): array
    {
        $this->limiter->ensureAllowed($email, $request->ip());

        $user = User::query()->where('email', $email)->first();
        // Always do one hash check, so response time does not reveal whether the email exists.
        $hash = $user->password ?? Cache::rememberForever('auth:decoy-hash', static fn (): string => Hash::make(Str::random(40)));

        if (! Hash::check($password, $hash) || $user === null || $user->status !== User::STATUS_ACTIVE) {
            $this->fail($request, $email, $user, 'invalid-credentials');
        }

        if ($user->email_verified_at === null) {
            throw ProblemException::forbidden('email-unverified');
        }

        if ($user->mfa_enabled) {
            if ($mfaCode === null && $recoveryCode === null) {
                throw new ProblemException('mfa-required', 401);
            }

            $valid = $recoveryCode !== null
                ? $this->mfa->consumeRecoveryCode($user, $recoveryCode)
                : $this->mfa->consumeCode($user, (string) $mfaCode);

            if (! $valid) {
                $this->fail($request, $email, $user, 'mfa-invalid');
            }
        }

        $this->limiter->succeeded($email);

        if (Hash::needsRehash($user->password)) {
            $user->password = $password;
        }

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        $setupRequired = ! $user->mfa_enabled && $user->isPlatformAdmin();
        $token = $this->tokens->issue($user, $request, $setupRequired ? Tokens::MFA_SETUP : Tokens::ACCESS);
        $this->audit->record('auth.login', $user, schoolId: $token->accessToken->getAttribute('active_school_id'), actorId: $user->id);

        return ['user' => $user, 'token' => $token, 'mfa_setup_required' => $setupRequired];
    }

    private function fail(Request $request, string $email, ?User $user, string $problem): never
    {
        $this->limiter->failed($email, $request->ip());

        if ($user !== null) {
            $this->audit->record('auth.login_failed', $user, after: ['reason' => $problem], actorId: $user->id);
        }

        throw new ProblemException($problem, 401);
    }
}
