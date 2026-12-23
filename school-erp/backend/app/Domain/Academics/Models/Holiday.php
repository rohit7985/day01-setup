<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A day or run of days that differs from the school's normal week. */
class Holiday extends Model
{
    use BelongsToSchool;

    /** Opens the school on a day it is usually closed. */
    public const WORKING_DAY = 'working_day';

    /** Listed, but the school stays open. */
    public const OPTIONAL = 'optional';

    public const TYPES = ['national', 'religious', 'school', self::OPTIONAL, self::WORKING_DAY];

    protected $fillable = ['school_id', 'name', 'name_hi', 'starts_on', 'ends_on', 'type'];

    protected $casts = ['starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d'];
}
