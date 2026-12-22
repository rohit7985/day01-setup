<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;
use App\Rules\StrongPassword;

class ResetPasswordRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:190'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', new StrongPassword([$this->string('email')->toString()])],
        ];
    }
}
