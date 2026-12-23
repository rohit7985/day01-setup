<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Support\StudentFields;
use App\Http\Requests\StrictRequest;

class UpdateGuardianRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...StudentFields::guardian(creating: false), 'is_primary' => ['boolean'], 'is_emergency_contact' => ['boolean']];
    }
}
