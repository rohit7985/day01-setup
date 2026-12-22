<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Auth;

use App\Domain\Identity\Actions\AcceptInvitation;
use App\Domain\Identity\Actions\ResetPassword;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\InvitationTokenRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

/** Public endpoints that work from an emailed link. */
class RecoveryController
{
    /** Always 202, so the answer does not reveal whether the account exists. */
    public function forgot(ForgotPasswordRequest $request, ResetPassword $reset): JsonResponse
    {
        $reset->sendLink($request->string('email')->toString());

        return response()->json(['data' => ['message' => __('api.reset_sent')]], 202);
    }

    public function reset(ResetPasswordRequest $request, ResetPassword $reset): JsonResponse
    {
        $reset->reset(
            $request->string('email')->toString(),
            $request->string('token')->toString(),
            $request->string('password')->toString(),
        );

        return response()->json(null, 204);
    }

    /** What the invitation is for. POST keeps the token out of URLs and access logs. */
    public function invitation(InvitationTokenRequest $request, AcceptInvitation $accept): JsonResponse
    {
        $invitation = $accept->find($request->string('token')->toString());

        return response()->json(['data' => [
            'name' => $invitation->name,
            'email' => $invitation->email,
            'school' => $invitation->school->name,
            'existing_account' => User::query()->where('email', $invitation->email)->exists(),
        ]]);
    }

    /** New people choose a password; people with an account confirm their existing one. */
    public function accept(AcceptInvitationRequest $request, AcceptInvitation $accept): JsonResponse
    {
        $token = $request->string('token')->toString();
        $invitation = $accept->find($token);

        if (User::query()->where('email', $invitation->email)->doesntExist()) {
            Validator::make($request->only('password'), [
                'password' => [new StrongPassword([$invitation->name, $invitation->email, $invitation->school->name])],
            ])->validate();
        }

        $user = $accept($token, $request->string('password')->toString(), $request->validated('locale') ?? app()->getLocale());

        return response()->json(['data' => ['email' => $user->email]], 201);
    }
}
