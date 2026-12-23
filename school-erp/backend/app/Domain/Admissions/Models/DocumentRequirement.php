<?php

declare(strict_types=1);

namespace App\Domain\Admissions\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A paper the school asks for, such as a birth certificate, for some or all classes (FR-ADM2-2). */
class DocumentRequirement extends Model
{
    use BelongsToSchool;

    protected $table = 'admission_document_requirements';

    protected $fillable = ['school_id', 'name', 'from_level', 'to_level', 'is_mandatory'];

    protected $casts = ['is_mandatory' => 'boolean'];

    /** @return Builder<self> */
    public static function forLevel(int $level): Builder
    {
        return self::query()->where('from_level', '<=', $level)->where('to_level', '>=', $level)->orderByDesc('is_mandatory')->orderBy('name');
    }
}
