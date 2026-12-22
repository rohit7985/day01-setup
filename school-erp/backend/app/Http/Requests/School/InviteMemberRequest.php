<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;

class InviteMemberRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:125'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', new PhoneNumber],
            'role_ids' => ['required', 'array', 'min:1', 'max:10'],
            'role_ids.*' => ['integer', 'distinct'],
        ];
    }
}
