<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;
use App\Rules\StrongPassword;

class ChangePasswordRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'different:current_password', new StrongPassword([$this->actor()->name, $this->actor()->email])],
        ];
    }
}
