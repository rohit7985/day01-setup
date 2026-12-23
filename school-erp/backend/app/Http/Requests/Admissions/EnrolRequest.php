<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Domain\Students\Models\ConsentRecord;
use App\Domain\Students\Support\StudentFields;
use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class EnrolRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $school)],
            'roll_no' => ['nullable', 'integer', 'between:1,999'],
            'admission_number' => ['nullable', ...StudentFields::admissionNumber($school)],
            'consents' => ['array'],
            'consents.*' => ['string', 'distinct', Rule::in(ConsentRecord::PURPOSES)],
            'allow_duplicate' => ['boolean'],
        ];
    }
}
