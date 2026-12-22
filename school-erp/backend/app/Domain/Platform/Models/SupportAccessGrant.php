<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time-boxed, read-only platform access to one school (R-SUP, USER_ROLES_PERMISSIONS §6.6). */
class SupportAccessGrant extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'school_id', 'granted_to_user_id', 'granted_by', 'permissions', 'justification', 'expires_at', 'revoked_at',
    ];

    protected $casts = [
        'permissions' => 'array',
        'expires_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function grantee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_to_user_id');
    }

    /** @param Builder<static> $query */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }
}
