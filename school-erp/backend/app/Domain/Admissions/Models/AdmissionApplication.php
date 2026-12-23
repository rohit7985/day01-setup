<?php

declare(strict_types=1);

namespace App\Domain\Admissions\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Students\Models\StudentDocument;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One request for a place in one class and year. NEXT is the whole life of it (W3). */
class AdmissionApplication extends Model
{
    use BelongsToSchool;

    /** @var array<string, list<string>> */
    public const NEXT = [
        'draft' => ['submitted', 'withdrawn'],
        'submitted' => ['verified', 'rejected', 'withdrawn'],
        'verified' => ['assessed', 'approved', 'rejected', 'withdrawn'],
        'assessed' => ['approved', 'rejected', 'withdrawn'],
        'approved' => ['enrolled', 'withdrawn'],
        'rejected' => [], 'withdrawn' => [], 'enrolled' => [],
    ];

    /** Details may still be corrected in these states; after a decision they are what was decided on. */
    public const EDITABLE = ['draft', 'submitted', 'verified', 'assessed'];

    protected $fillable = [
        'school_id', 'enquiry_id', 'academic_session_id', 'application_no', 'class_level', 'first_name', 'middle_name', 'last_name', 'dob', 'gender',
        'guardian_name', 'guardian_relation', 'mobile', 'email', 'address_line1', 'address_line2', 'city', 'state', 'pin_code', 'previous_school_name', 'created_by',
    ];

    protected $casts = ['dob' => 'immutable_date:Y-m-d', 'decided_at' => 'immutable_datetime'];

    protected $attributes = ['status' => 'draft'];

    public function name(): string
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class, 'application_id')->orderBy('id');
    }

    /** @return HasMany<AdmissionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(AdmissionEvent::class, 'application_id')->orderBy('id');
    }
}
