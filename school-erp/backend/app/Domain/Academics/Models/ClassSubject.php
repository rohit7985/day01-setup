<?php

declare(strict_types=1);

namespace App\Domain\Academics\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A subject taught in a class, to every stream or to one. */
class ClassSubject extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_id', 'class_id', 'subject_id', 'stream_id', 'is_compulsory'];

    protected $casts = ['is_compulsory' => 'boolean'];

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
