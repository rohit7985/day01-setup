<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Http\Requests\StrictRequest;

class StepRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Only a refusal must give a reason; it is what the family is told.
        return ['remarks' => [str_ends_with($this->path(), '/reject') ? 'required' : 'nullable', 'string', 'max:255']];
    }
}
