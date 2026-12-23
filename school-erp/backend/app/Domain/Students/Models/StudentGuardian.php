<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $relation
 * @property bool $is_primary
 * @property bool $is_emergency_contact
 */
class StudentGuardian extends Pivot
{
    use BelongsToSchool;

    protected $table = 'student_guardians';

    public $incrementing = true;

    protected $fillable = ['school_id', 'student_id', 'guardian_id', 'relation', 'is_primary', 'is_emergency_contact'];

    protected $casts = ['is_primary' => 'boolean', 'is_emergency_contact' => 'boolean'];
}
