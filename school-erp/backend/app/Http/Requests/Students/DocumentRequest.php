<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;
use Illuminate\Http\UploadedFile;

class DocumentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->fileRules($this->file('file'));
    }

    /**
     * @param  UploadedFile|array<mixed>|null  $file
     * @return array<string, mixed>
     */
    public function fileRules(UploadedFile|array|null $file): array
    {
        $isPdf = $file instanceof UploadedFile && $file->getMimeType() === 'application/pdf';

        return [
            'title' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file', 'mimetypes:application/pdf,image/png,image/jpeg', 'max:5120', ...($isPdf ? [] : ['dimensions:max_width=8000,max_height=8000'])],
        ];
    }
}
