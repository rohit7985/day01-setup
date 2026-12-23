<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Models\ConsentRecord;
use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Support\StudentFields;
use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class AdmitStudentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            ...StudentFields::child(),
            ...StudentFields::register(),
            'admission_number' => ['nullable', ...StudentFields::admissionNumber($school)],
            'admitted_on' => ['nullable', 'date_format:Y-m-d', 'after:dob', 'before_or_equal:'.now(config('erp.timezone'))->addYear()->toDateString()],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', $school)],
            'roll_no' => ['nullable', 'integer', 'between:1,999'],
            'guardians' => ['required', 'array', 'min:1', 'max:4'],
            'guardians.*' => ['array:guardian_id,name,mobile,email,relation,is_emergency_contact'],
            'guardians.*.guardian_id' => ['nullable', 'integer', 'distinct', Rule::exists('guardians', 'id')->where('school_id', $school)],
            'guardians.*.name' => ['required_without:guardians.*.guardian_id', 'nullable', 'string', 'max:255'],
            'guardians.*.mobile' => ['required_without:guardians.*.guardian_id', 'nullable', new PhoneNumber],
            'guardians.*.email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'guardians.*.relation' => ['required', Rule::in(Guardian::RELATIONS)],
            'guardians.*.is_emergency_contact' => ['boolean'],
            'consents' => ['array'],
            'consents.*' => ['string', 'distinct', Rule::in(ConsentRecord::PURPOSES)],
            'allow_duplicate' => ['boolean'],
        ];
    }
}
