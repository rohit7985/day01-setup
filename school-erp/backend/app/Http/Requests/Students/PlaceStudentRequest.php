<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class PlaceStudentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $school)],
            'roll_no' => ['present', 'nullable', 'integer', 'between:1,999'],
        ];
    }
}
