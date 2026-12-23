<?php

declare(strict_types=1);

namespace App\Domain\Attendance\Models;

use App\Domain\Students\Models\StudentEnrollment;
use App\Models\User;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request to change a locked day. Keeps what stood before, who asked, who decided, and why. */
class AttendanceCorrection extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'enrollment_id', 'date', 'from_status', 'to_status', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['date' => 'immutable_date:Y-m-d', 'decided_at' => 'immutable_datetime'];

    protected $attributes = ['status' => 'pending'];

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'enrollment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
