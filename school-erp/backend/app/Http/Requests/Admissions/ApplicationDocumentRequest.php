<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Http\Requests\StrictRequest;
use App\Http\Requests\Students\DocumentRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class ApplicationDocumentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return (new DocumentRequest)->fileRules($this->file('file')) + [
            'requirement_id' => ['nullable', 'integer', Rule::exists('admission_document_requirements', 'id')->where('school_id', app(TenantContext::class)->idOrFail())],
        ];
    }
}
