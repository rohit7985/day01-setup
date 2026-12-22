<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Http\Requests\StrictRequest;

class UpdateMemberStatusRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,suspended'],
        ];
    }
}
