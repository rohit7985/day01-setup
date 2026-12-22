<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Notifications\ResetPasswordNotification;
use App\Support\Tenancy\SchoolScope;
use App\Support\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/** Platform-wide identity. One email = one account, which may belong to several schools. */
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles, Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'phone', 'password', 'locale'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'mfa_last_step'];

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'locale' => 'en', 'mfa_enabled' => false];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'immutable_datetime',
        'password' => 'hashed',
        'mfa_secret' => 'encrypted',
        'mfa_enabled' => 'boolean',
        'mfa_recovery_codes' => 'array',
    ];

    /**
     * The user's own memberships in every school. Unscoped on purpose: this is how
     * tenant context gets decided in the first place.
     *
     * @return HasMany<SchoolMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class)->withoutGlobalScope(SchoolScope::class);
    }

    /** @param string $token */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function isPlatformAdmin(): bool
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $this->getMorphClass())
            ->where('model_has_roles.model_id', $this->getKey())
            ->where('model_has_roles.school_id', TenantContext::PLATFORM_TEAM)
            ->whereNull('roles.school_id')
            ->where('roles.name', RoleCatalogue::PLATFORM_ADMIN)
            ->exists();
    }
}
