<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Http\ProblemException;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One school year. draft -> current -> closed (W2); a closed year is read-only history. */
class AcademicSession extends Model
{
    use BelongsToSchool;

    public const DRAFT = 'draft';

    public const CURRENT = 'current';

    public const CLOSED = 'closed';

    protected $fillable = ['school_id', 'name', 'start_date', 'end_date', 'status', 'created_by'];

    protected $casts = ['start_date' => 'immutable_date:Y-m-d', 'end_date' => 'immutable_date:Y-m-d'];

    protected $attributes = ['status' => self::DRAFT];

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function assertOpen(): void
    {
        if ($this->status === self::CLOSED) {
            throw ProblemException::conflict('session-closed');
        }
    }
}
