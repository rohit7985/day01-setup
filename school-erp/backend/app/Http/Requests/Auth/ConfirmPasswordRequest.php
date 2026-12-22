<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;

class ConfirmPasswordRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:128'],
        ];
    }
}
