<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Domain\Academics\Models\SchoolClass;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class RenameClassRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $class = SchoolClass::query()->findOrFail($this->route('schoolClass'));

        return ['name' => ['required', 'string', 'max:32', Rule::unique('classes', 'name')->where('academic_session_id', $class->academic_session_id)->ignore($class->id)]];
    }
}
