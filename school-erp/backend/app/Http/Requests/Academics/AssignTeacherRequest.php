<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Http\Requests\StrictRequest;

/** Whether the person is a teacher here, and the subject is taught, is checked by the action. */
class AssignTeacherRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->isMethod('put')
            ? ['user_id' => ['present', 'nullable', 'integer']]
            : ['user_id' => ['required', 'integer'], 'subject_id' => ['required', 'integer']];
    }
}
