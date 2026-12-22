<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\School;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin School */
class SchoolResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'slug' => $this->slug,
            'name' => $this->name,
            'name_hi' => $this->name_hi,
            'board' => $this->board,
            'status' => $this->status,
            'udise_code' => $this->udise_code,
            'affiliation_no' => $this->affiliation_no,
            'registration_no' => $this->registration_no,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'city' => $this->city,
            'district' => $this->district,
            'state' => $this->state,
            'pin_code' => $this->pin_code,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'website' => $this->website,
            'principal_name' => $this->principal_name,
            'principal_phone' => $this->principal_phone,
            'established_on' => $this->established_on?->toDateString(),
            'primary_color' => $this->primary_color,
            'secondary_color' => $this->secondary_color,
            'has_logo' => $this->logo_path !== null,
            // Changes with every upload, so browsers refetch the logo.
            'logo_version' => $this->logo_path === null ? null : substr(sha1($this->logo_path), 0, 8),
        ];
    }
}
