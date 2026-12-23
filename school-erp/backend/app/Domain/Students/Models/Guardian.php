<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A parent or other carer. Brothers and sisters share one row (FR-STU-4). */
class Guardian extends Model
{
    use BelongsToSchool;

    public const RELATIONS = ['father', 'mother', 'guardian', 'other'];

    protected $fillable = ['school_id', 'name', 'mobile', 'email'];

    /** @return BelongsToMany<Student, $this, StudentGuardian> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians')->using(StudentGuardian::class)->withPivot(['relation']);
    }
}
