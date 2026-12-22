<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;

class UpdateProfileRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:125'],
            'phone' => ['sometimes', 'nullable', new PhoneNumber],
            'locale' => ['sometimes', 'required', 'in:en,hi'],
        ];
    }
}
