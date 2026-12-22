<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Models\User;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** TOTP (RFC 6238) and single-use recovery codes. */
final class Mfa
{
    public function __construct(private readonly Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    public function uri(User $user, string $secret): string
    {
        return $this->totp->getQRCodeUrl((string) config('app.name'), $user->email, $secret);
    }

    /** Checks a TOTP code and burns its time step, so an observed code cannot be replayed. */
    public function consumeCode(User $user, string $code): bool
    {
        if ($user->mfa_secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $step = $this->totp->verifyKeyNewer($user->mfa_secret, $code, $user->mfa_last_step ?? 0, 1);

        if (! is_int($step)) {
            return false;
        }

        // Conditional update: of two concurrent requests with one code, only one succeeds.
        return User::query()->whereKey($user->id)
            ->where(static fn ($q) => $q->whereNull('mfa_last_step')->orWhere('mfa_last_step', '<', $step))
            ->update(['mfa_last_step' => $step]) === 1;
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', Str::upper(trim($code)));
        $codes = $user->mfa_recovery_codes ?? [];

        if (! in_array($hash, $codes, true)) {
            return false;
        }

        $user->forceFill(['mfa_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();

        return true;
    }

    /** @return list<string> plain codes, shown once; only hashes are stored */
    public function issueRecoveryCodes(User $user): array
    {
        $codes = array_map(static fn (): string => Str::upper(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['mfa_recovery_codes' => array_map(static fn (string $c): string => hash('sha256', $c), $codes)])->save();

        return $codes;
    }
}
