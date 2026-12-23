<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Support\StudentFields;
use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;

class UpdateStudentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            ...StudentFields::child(false),
            ...StudentFields::register(),
            'admission_number' => ['sometimes', 'required', ...StudentFields::admissionNumber($school, (int) $this->route('student'))],
            'admitted_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'after:dob'],
        ];
    }
}
