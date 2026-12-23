<?php

declare(strict_types=1);

namespace App\Domain\Students\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One uploaded student list: checked first, added only when someone confirms. */
class StudentImport extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'academic_session_id', 'file_path', 'status', 'total_rows', 'valid_rows', 'created_rows', 'created_by'];

    protected $attributes = ['status' => 'previewed', 'created_rows' => 0];

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }
}
