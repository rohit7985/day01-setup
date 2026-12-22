<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Http\Requests\StrictRequest;

class LogoRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // No SVG: it can carry scripts. Dimensions are capped so decoding stays cheap.
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:1024', 'dimensions:min_width=32,min_height=32,max_width=3000,max_height=3000'],
        ];
    }
}
