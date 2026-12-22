<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\RateLimiter;

/** Counts failed credential checks per account and per IP (SEC-1, SEC-11). */
final class LoginLimiter
{
    public function ensureAllowed(string $email, ?string $ip): void
    {
        foreach ($this->buckets($email, $ip) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = max(1, RateLimiter::availableIn($key));

                throw new ProblemException('login-locked', 429, ['minutes' => (int) ceil($seconds / 60)], ['Retry-After' => (string) $seconds]);
            }
        }
    }

    public function failed(string $email, ?string $ip): void
    {
        foreach ($this->buckets($email, $ip) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    public function succeeded(string $email): void
    {
        RateLimiter::clear($this->buckets($email, null)[0][0]);
    }

    /** @return list<array{string, int, int}> */
    private function buckets(string $email, ?string $ip): array
    {
        $config = config('erp.login');

        return [
            ['login-account:'.sha1(mb_strtolower($email)), $config['max_failures_per_account'], $config['account_lock_seconds']],
            ['login-ip:'.$ip, $config['max_failures_per_ip'], $config['ip_lock_seconds']],
        ];
    }
}
