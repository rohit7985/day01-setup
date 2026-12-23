<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Http\Requests\StrictRequest;

class DecisionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'approve' => ['required', 'boolean'],
            'note' => ['required_if_declined:approve', 'nullable', 'string', 'max:255'],
        ];
    }
}
