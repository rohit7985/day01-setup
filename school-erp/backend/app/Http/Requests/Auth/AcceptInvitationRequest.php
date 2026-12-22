<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;

class AcceptInvitationRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:128'],
            'locale' => ['string', 'in:en,hi'],
        ];
    }
}
