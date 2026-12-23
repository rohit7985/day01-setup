<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Support\StudentFields;
use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveApplicationRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $needed = $creating ? 'required' : 'sometimes';

        return [
            ...StudentFields::child($creating),
            'academic_session_id' => [$needed, 'required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', app(TenantContext::class)->idOrFail())->whereNot('status', 'closed')],
            'class_level' => [$needed, 'required', 'integer', 'between:1,12'],
            'guardian_name' => [$needed, 'required', 'string', 'max:255'],
            'guardian_relation' => [$needed, 'required', Rule::in(Guardian::RELATIONS)],
            'mobile' => [$needed, 'required', new PhoneNumber],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }
}
