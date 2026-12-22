<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictRequest;

class SwitchTenantRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
