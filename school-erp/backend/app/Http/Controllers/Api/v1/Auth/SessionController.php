<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Auth;

use App\Domain\Identity\Actions\Login;
use App\Domain\Identity\Actions\SwitchSchool;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Queries\CurrentUser;
use App\Domain\Identity\Support\Tokens;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\SwitchTenantRequest;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController
{
    /** Sign in. Web clients (X-Client: web) get an HttpOnly cookie; API clients get the token in the body. */
    public function store(LoginRequest $request, Login $login): JsonResponse
    {
        $result = $login(
            $request,
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->validated('mfa_code'),
            $request->validated('recovery_code'),
        );
        $web = Tokens::wantsCookie($request);
        $response = response()->json(['data' => [
            'token' => $web ? null : $result['token']->plainTextToken,
            'expires_at' => $result['token']->accessToken->expires_at?->toIso8601ZuluString(),
            'mfa_setup_required' => $result['mfa_setup_required'],
        ]]);

        return $web ? $response->withCookie(Tokens::cookie($result['token']->plainTextToken)) : $response;
    }

    /** Who am I: profile, schools, active school, permissions and plan modules. */
    public function show(Request $request, CurrentUser $current): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $current($user)]);
    }

    /** Sign out of this session. */
    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();
        $token->delete();

        return response()->json(null, 204)->withCookie(Tokens::forgetCookie());
    }

    /** Sign out everywhere. */
    public function destroyAll(Request $request, Tokens $tokens, AuditLogger $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tokens->revokeAll($user);
        $audit->record('auth.logout_all', $user);

        return response()->json(null, 204)->withCookie(Tokens::forgetCookie());
    }

    /** Make another of the user's schools the active one for this session. */
    public function switchTenant(SwitchTenantRequest $request, SwitchSchool $switch, CurrentUser $current): JsonResponse
    {
        $switch($request->actor(), $request->integer('school_id'));

        return response()->json(['data' => $current($request->actor())]);
    }
}
