<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\SchoolMembership;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpFoundation\Cookie;

/** Issues and revokes Sanctum tokens; carries them in an HttpOnly cookie for the web app (ADR-005). */
final class Tokens
{
    public const COOKIE = 'erp_token';

    /** Normal session. */
    public const ACCESS = 'access';

    /** Can do nothing except enrol MFA (platform admins before enrolment). */
    public const MFA_SETUP = 'mfa-setup';

    public function issue(User $user, Request $request, string $ability = self::ACCESS): NewAccessToken
    {
        $minutes = $ability === self::MFA_SETUP ? 15 : (int) config('erp.token_ttl_minutes');
        $name = mb_substr($request->string('device_name')->toString() ?: (string) $request->userAgent() ?: 'API client', 0, 190);
        $token = $user->createToken($name, [$ability], now()->addMinutes($minutes));

        /** @var PersonalAccessToken $model */
        $model = $token->accessToken;
        $model->forceFill([
            'active_school_id' => $this->defaultSchool($user),
            'ip_address' => $request->ip(),
        ])->save();

        return $token;
    }

    public static function wantsCookie(Request $request): bool
    {
        return $request->header('X-Client') === 'web';
    }

    public static function cookie(string $token): Cookie
    {
        return Cookie::create(self::COOKIE, $token, now()->addMinutes((int) config('erp.token_ttl_minutes')),
            '/api', null, (bool) config('erp.secure_cookies'), true, false, Cookie::SAMESITE_STRICT);
    }

    public static function forgetCookie(): Cookie
    {
        return Cookie::create(self::COOKIE, '', 1, '/api', null, (bool) config('erp.secure_cookies'), true, false, Cookie::SAMESITE_STRICT);
    }

    /**
     * Bearer header first. The cookie is honoured for writes only with a custom header,
     * which a cross-site form cannot send (CSRF defence on top of SameSite=Strict).
     */
    public static function fromRequest(Request $request): ?string
    {
        if ($request->bearerToken() !== null) {
            return $request->bearerToken();
        }

        $cookie = $request->cookies->get(self::COOKIE);

        if (! is_string($cookie) || $cookie === '') {
            return null;
        }

        return $request->isMethodSafe() || self::wantsCookie($request) ? $cookie : null;
    }

    public function revokeAll(User $user, ?int $exceptTokenId = null): int
    {
        return $user->tokens()->when($exceptTokenId, static fn ($q, $id) => $q->whereKeyNot($id))->delete();
    }

    /** End a user's sessions in one school without touching their other schools. */
    public function revokeForSchool(int $userId, int $schoolId): void
    {
        PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('tokenable_id', $userId)
            ->where('active_school_id', $schoolId)
            ->delete();
    }

    private function defaultSchool(User $user): ?int
    {
        return $user->memberships()
            ->where('status', SchoolMembership::STATUS_ACTIVE)
            ->whereHas('school', static fn ($q) => $q->whereIn('status', ['onboarding', 'active']))
            ->orderBy('id')
            ->value('school_id');
    }
}
