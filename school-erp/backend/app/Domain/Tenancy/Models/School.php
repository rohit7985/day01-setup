<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Identity\Models\SchoolMembership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Tenant master (platform root, no school_id). */
class School extends Model
{
    public const STATUS_ONBOARDING = 'onboarding';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_OFFBOARDING = 'offboarding';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_ONBOARDING, self::STATUS_ACTIVE, self::STATUS_SUSPENDED,
        self::STATUS_OFFBOARDING, self::STATUS_ARCHIVED,
    ];

    public const BOARDS = ['cbse', 'icse', 'up_board', 'state_other'];

    protected $fillable = [
        'code', 'slug', 'name', 'name_hi', 'logo_path', 'primary_color', 'secondary_color',
        'board', 'udise_code', 'affiliation_no', 'registration_no',
        'address_line1', 'address_line2', 'city', 'state', 'district', 'pin_code',
        'contact_email', 'contact_phone', 'website', 'lat', 'lng',
        'principal_name', 'principal_phone',
        'status', 'suspension_reason', 'established_on', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'lat' => 'decimal:7',
        'lng' => 'decimal:7',
        'established_on' => 'date',
    ];

    /** Suspended, offboarding and archived schools cannot be used by their members. */
    public function isUsable(): bool
    {
        return in_array($this->status, [self::STATUS_ONBOARDING, self::STATUS_ACTIVE], true);
    }

    /** @return HasMany<SchoolBranch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(SchoolBranch::class);
    }

    /** @return HasMany<SchoolMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }
}
