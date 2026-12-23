<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Models\Guardian;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class LinkGuardianRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['relation' => ['required', Rule::in(Guardian::RELATIONS)], 'is_emergency_contact' => ['boolean']];
    }
}
