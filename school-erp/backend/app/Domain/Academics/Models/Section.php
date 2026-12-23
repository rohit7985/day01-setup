<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'class_id', 'stream_id', 'name', 'capacity', 'room'];

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<Stream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /** @return HasMany<TeacherAssignment, $this> */
    public function teachers(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class)->whereNull('to_date')->orderBy('id');
    }
}
