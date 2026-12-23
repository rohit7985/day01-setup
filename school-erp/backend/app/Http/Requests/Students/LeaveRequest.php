<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Models\Student;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class LeaveRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(Student::LEFT)],
            'left_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('erp.timezone'))->toDateString()],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
