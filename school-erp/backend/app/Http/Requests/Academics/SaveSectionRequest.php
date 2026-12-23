<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveSectionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $section = $creating ? null : Section::query()->findOrFail($this->route('section'));
        $classId = $section === null ? SchoolClass::query()->findOrFail($this->route('schoolClass'))->id : $section->class_id;

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:16', Rule::unique('sections', 'name')->where('class_id', $classId)->ignore($section?->id)],
            'stream_id' => ['nullable', 'integer', Rule::exists('streams', 'id')->where('school_id', app(TenantContext::class)->idOrFail())],
            'capacity' => ['nullable', 'integer', 'between:1,500'],
            'room' => ['nullable', 'string', 'max:32'],
        ];
    }
}
