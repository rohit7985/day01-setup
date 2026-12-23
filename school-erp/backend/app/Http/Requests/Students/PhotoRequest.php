<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;

class PhotoRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'mimetypes:image/png,image/jpeg,image/webp', 'max:5120', 'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000']];
    }
}
