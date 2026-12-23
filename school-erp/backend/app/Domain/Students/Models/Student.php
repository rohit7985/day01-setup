<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A child on the school's register. Leaving changes the status; the record is never deleted (W9). */
class Student extends Model
{
    use BelongsToSchool;

    public const ACTIVE = 'active';

    /** What a student can become when they leave. */
    public const LEFT = ['inactive', 'transferred', 'withdrawn', 'graduated'];

    public const GENDERS = ['male', 'female', 'transgender', 'other'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected $fillable = [
        'school_id', 'admission_number', 'first_name', 'middle_name', 'last_name', 'dob', 'gender', 'blood_group', 'mobile', 'email',
        'address_line1', 'address_line2', 'city', 'state', 'pin_code', 'previous_school_name', 'admitted_on', 'created_by',
    ];

    protected $casts = ['dob' => 'immutable_date:Y-m-d', 'admitted_on' => 'immutable_date:Y-m-d', 'left_on' => 'immutable_date:Y-m-d'];

    protected $attributes = ['status' => self::ACTIVE];

    public function name(): string
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }

    /** @return HasMany<StudentEnrollment, $this> newest year first */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->latest('starts_on')->latest('id');
    }

    /** @return HasOne<StudentEnrollment, $this> the place in the running year */
    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)
            ->whereHas('academicSession', static fn (Builder $q) => $q->where('status', AcademicSession::CURRENT));
    }

    /** @return BelongsToMany<Guardian, $this, StudentGuardian> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')->using(StudentGuardian::class)
            ->withPivot(['id', 'relation', 'is_primary', 'is_emergency_contact'])->withTimestamps()
            ->orderByDesc('student_guardians.is_primary')->orderBy('student_guardians.id');
    }

    /** @return HasMany<ConsentRecord, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(ConsentRecord::class)->orderBy('id');
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class)->orderBy('id');
    }
}
