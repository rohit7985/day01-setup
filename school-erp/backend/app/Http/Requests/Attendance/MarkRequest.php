<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Domain\Attendance\Models\StudentAttendance;
use Illuminate\Validation\Rule;

class MarkRequest extends DayRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'marks' => ['required', 'array', 'list', 'max:300'],
            'marks.*' => ['required', 'array:enrollment_id,status'],
            'marks.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'marks.*.status' => ['required', Rule::in(StudentAttendance::STATUSES)],
        ];
    }

    /** @return array<int, string> */
    public function marks(): array
    {
        return array_column($this->validated('marks'), 'status', 'enrollment_id');
    }
}
