<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Models\User;
use App\Support\AppendOnly;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only. school_id is nullable (platform actions), so this model carries the
 * SchoolScope directly instead of BelongsToSchool, which demands a school on create.
 */
class AuditLog extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'school_id', 'actor_user_id', 'actor_type', 'action', 'entity_type', 'entity_id',
        'before_json', 'after_json', 'ip_address', 'user_agent', 'correlation_id', 'created_at',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new SchoolScope);
    }

    /** @return Builder<static> */
    public static function acrossSchools(): Builder
    {
        return static::query()->withoutGlobalScope(SchoolScope::class);
    }

    protected $casts = ['before_json' => 'array', 'after_json' => 'array', 'created_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
