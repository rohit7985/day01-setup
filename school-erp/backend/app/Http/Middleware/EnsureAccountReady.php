<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Support\Tokens;
use App\Models\User;
use App\Support\Http\ProblemException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks disabled accounts, and keeps an MFA-setup token out of everything but MFA setup. */
final class EnsureAccountReady
{
    public function handle(Request $request, Closure $next, string $allow = ''): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->status !== User::STATUS_ACTIVE) {
            $user->tokens()->delete();
            throw new AuthenticationException;
        }

        if ($allow !== Tokens::MFA_SETUP && ! $user->tokenCan(Tokens::ACCESS)) {
            throw ProblemException::forbidden('mfa-setup-required');
        }

        if (! $request->headers->has('Accept-Language')) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}
