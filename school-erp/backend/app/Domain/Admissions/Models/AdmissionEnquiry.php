<?php

declare(strict_types=1);

namespace App\Domain\Admissions\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A family that asked about a place (W3.1). */
class AdmissionEnquiry extends Model
{
    use BelongsToSchool;

    public const SOURCES = ['walk_in', 'phone', 'website', 'referral', 'other'];

    protected $fillable = ['school_id', 'academic_session_id', 'class_level', 'source', 'child_name', 'dob', 'guardian_name', 'mobile', 'email', 'notes', 'follow_up_on', 'status', 'created_by'];

    protected $casts = ['dob' => 'immutable_date:Y-m-d', 'follow_up_on' => 'immutable_date:Y-m-d'];

    protected $attributes = ['status' => 'open'];

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * Open enquiries whose follow-up day has come.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', 'open')->where('follow_up_on', '<=', now(config('erp.timezone'))->toDateString());
    }
}
