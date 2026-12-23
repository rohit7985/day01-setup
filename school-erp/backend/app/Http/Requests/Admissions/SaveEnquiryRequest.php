<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Domain\Admissions\Models\AdmissionEnquiry;
use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveEnquiryRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'academic_session_id' => [$needed, 'required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', app(TenantContext::class)->idOrFail())->whereNot('status', 'closed')],
            'class_level' => [$needed, 'required', 'integer', 'between:1,12'],
            'source' => [$needed, 'required', Rule::in(AdmissionEnquiry::SOURCES)],
            'child_name' => [$needed, 'required', 'string', 'max:255'],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'guardian_name' => [$needed, 'required', 'string', 'max:255'],
            'mobile' => [$needed, 'required', new PhoneNumber],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['open', 'closed'])],
        ];
    }
}
