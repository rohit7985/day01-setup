<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserInvitation extends Model
{
    use BelongsToSchool;

    public const VALID_DAYS = 7;

    protected $fillable = [
        'school_id', 'name', 'email', 'phone', 'role_ids', 'token_hash', 'expires_at',
        'last_sent_at', 'accepted_at', 'revoked_at', 'invited_by',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'role_ids' => 'array',
        'expires_at' => 'immutable_datetime',
        'last_sent_at' => 'immutable_datetime',
        'accepted_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    /** @param Builder<static> $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public function state(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }
}
