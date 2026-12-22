<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Auth;

use App\Domain\Identity\Actions\ChangePassword;
use App\Domain\Identity\Actions\ManageMfa;
use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Support\Tokens;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Http\Requests\Auth\MfaCodeRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController
{
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $request->actor()->update($request->validated());

        return response()->json(['data' => $request->actor()->only(['id', 'name', 'phone', 'locale'])]);
    }

    /** Change password. Every other session is signed out. */
    public function changePassword(ChangePasswordRequest $request, ChangePassword $change): JsonResponse
    {
        $change($request->actor(), $request->string('current_password')->toString(),
            $request->string('password')->toString(), $this->token($request)->id);

        return response()->json(null, 204);
    }

    /** Start MFA enrolment: returns the secret and otpauth URI for an authenticator app. */
    public function mfaSetup(Request $request, ManageMfa $mfa): JsonResponse
    {
        return response()->json(['data' => $mfa->begin($this->user($request))]);
    }

    /** Confirm enrolment. An MFA-setup session is replaced by a full one. */
    public function mfaEnable(MfaCodeRequest $request, ManageMfa $mfa, Tokens $tokens): JsonResponse
    {
        $user = $request->actor();
        $setupOnly = ! $user->tokenCan(Tokens::ACCESS);
        $codes = $mfa->enable($user, $request->string('code')->toString());
        $plain = null;

        if ($setupOnly) {
            $this->token($request)->delete();
            $plain = $tokens->issue($user, $request)->plainTextToken;
        }

        $web = Tokens::wantsCookie($request);
        $response = response()->json(['data' => ['recovery_codes' => $codes, 'token' => $web ? null : $plain]]);

        return $web && $plain !== null ? $response->withCookie(Tokens::cookie($plain)) : $response;
    }

    public function mfaDisable(ConfirmPasswordRequest $request, ManageMfa $mfa): JsonResponse
    {
        $mfa->disable($request->actor(), $request->string('password')->toString());

        return response()->json(null, 204);
    }

    /** Replace all recovery codes. The old ones stop working. */
    public function mfaRecoveryCodes(ConfirmPasswordRequest $request, ManageMfa $mfa): JsonResponse
    {
        return response()->json(['data' => [
            'recovery_codes' => $mfa->regenerateRecoveryCodes($request->actor(), $request->string('password')->toString()),
        ]]);
    }

    /** Signed-in devices. */
    public function sessions(Request $request): JsonResponse
    {
        $currentId = $this->token($request)->id;

        return response()->json(['data' => $this->user($request)->tokens()->latest('last_used_at')->get()
            ->map(static fn (PersonalAccessToken $t): array => [
                'id' => $t->id, 'device' => $t->name, 'ip_address' => $t->ip_address, 'current' => $t->id === $currentId,
                'last_used_at' => $t->last_used_at?->toIso8601ZuluString(), 'expires_at' => $t->expires_at?->toIso8601ZuluString(),
            ])->all()]);
    }

    public function revokeSession(Request $request, int $session): JsonResponse
    {
        $this->user($request)->tokens()->findOrFail($session)->delete();

        return response()->json(null, 204);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function token(Request $request): PersonalAccessToken
    {
        /** @var PersonalAccessToken $token */
        $token = $this->user($request)->currentAccessToken();

        return $token;
    }
}
