<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;

class DocumentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file', 'mimetypes:application/pdf,image/png,image/jpeg', 'max:5120', ...($this->file('file')?->getMimeType() === 'application/pdf' ? [] : ['dimensions:max_width=8000,max_height=8000'])],
        ];
    }
}
