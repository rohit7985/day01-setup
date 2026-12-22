<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Http\Requests\StrictRequest;

class SuspendSchoolRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
