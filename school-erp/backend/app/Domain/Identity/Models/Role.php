<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * `name` is the immutable slug. Rows with school_id NULL are platform roles.
 * Spatie resolves roles by team, so this model has no SchoolScope: tenant code
 * must start from forSchool().
 *
 * @property int|null $school_id
 * @property string|null $display_name
 * @property string|null $description
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    protected $fillable = ['name', 'guard_name', 'school_id', 'display_name', 'description', 'is_system'];

    protected $casts = ['is_system' => 'boolean'];

    /** @return Builder<static> */
    public static function forSchool(int $schoolId): Builder
    {
        return static::query()->where('school_id', $schoolId);
    }
}
