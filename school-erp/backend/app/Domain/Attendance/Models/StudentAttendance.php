<?php

declare(strict_types=1);

namespace App\Domain\Attendance\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One student on one school day. */
class StudentAttendance extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['present', 'absent', 'late', 'half_day', 'on_leave'];

    protected $fillable = ['school_id', 'enrollment_id', 'section_id', 'date', 'status', 'marked_by'];

    protected $casts = ['date' => 'immutable_date:Y-m-d'];
}
