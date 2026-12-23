<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who teaches a section. No subject = class teacher. Drives what a teacher may touch (R-CT). */
class TeacherAssignment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'section_id', 'subject_id', 'user_id', 'from_date', 'to_date', 'assigned_by'];

    protected $casts = ['from_date' => 'immutable_date:Y-m-d', 'to_date' => 'immutable_date:Y-m-d'];

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
