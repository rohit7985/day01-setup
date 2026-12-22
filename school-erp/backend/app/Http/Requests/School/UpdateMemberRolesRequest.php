<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Http\Requests\StrictRequest;

class UpdateMemberRolesRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_ids' => ['required', 'array', 'min:1', 'max:10'],
            'role_ids.*' => ['integer', 'distinct'],
        ];
    }
}
