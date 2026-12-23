<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'name', 'name_hi', 'code', 'group_name'];
}
