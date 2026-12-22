<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The only legitimate source of tenant access for a school user (ADR-002). */
class SchoolMembership extends Model
{
    use BelongsToSchool;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'school_id', 'user_id', 'status', 'primary_branch_id', 'invited_by', 'joined_at',
    ];

    protected $casts = ['joined_at' => 'immutable_datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
