<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SchoolBranch extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'name', 'code', 'address_line1', 'address_line2', 'city', 'state',
        'pin_code', 'udise_code', 'is_primary', 'status',
    ];

    protected $casts = ['is_primary' => 'boolean'];
}
