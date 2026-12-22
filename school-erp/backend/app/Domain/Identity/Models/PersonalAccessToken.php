<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * @property int|null $active_school_id
 * @property string|null $ip_address
 */
class PersonalAccessToken extends SanctumToken
{
    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'active_school_id', 'ip_address'];
}
