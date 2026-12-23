<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Domain\Attendance\Models\StudentAttendance;
use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class CorrectionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', Rule::exists('student_enrollments', 'id')->where('school_id', app(TenantContext::class)->idOrFail())],
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(StudentAttendance::STATUSES)],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
