<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One student's place in one year. Promotion adds a row; rows of a closed year can never change (W2). */
class StudentEnrollment extends Model
{
    use BelongsToSchool;

    public const NEW = 'new';

    public const PROMOTED = 'promoted';

    public const RETAINED = 'retained';

    protected $fillable = [
        'school_id', 'student_id', 'academic_session_id', 'class_id', 'section_id', 'roll_no', 'entry_type', 'starts_on', 'ends_on', 'promoted_from_id', 'created_by',
    ];

    protected $casts = ['starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d'];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Enrolments are history and are never deleted.'));
        static::updating(static function (self $row): void {
            if ($row->academicSession()->value('status') === AcademicSession::CLOSED) {
                throw new LogicException('Enrolments of a closed year cannot change.');
            }
        });
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
