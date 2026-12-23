<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Science, Commerce or whatever the school calls them; never hardcoded (FR-ACA-1). */
class Stream extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'name'];
}
