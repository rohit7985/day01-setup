<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per school. trial → active → past_due → expired → suspended (WORKFLOWS W11).
 * Expiry never deletes data: the school becomes read-only.
 */
class Subscription extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['trial', 'active', 'past_due', 'expired', 'suspended'];

    protected $fillable = [
        'school_id', 'plan_id', 'status', 'billing_cycle', 'price', 'started_at', 'trial_ends_at',
        'current_period_start', 'current_period_end', 'grace_ends_at', 'cancelled_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'started_at' => 'immutable_datetime',
        'trial_ends_at' => 'immutable_datetime',
        'current_period_start' => 'immutable_datetime',
        'current_period_end' => 'immutable_datetime',
        'grace_ends_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /**
     * The status the dates imply right now. Enforcement reads this, so a stopped
     * scheduler cannot keep an expired school writable; the scheduler persists it.
     */
    public function effectiveStatus(?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();

        if (! in_array($this->status, ['trial', 'active', 'past_due'], true)) {
            return $this->status;
        }

        $endsAt = $this->status === 'trial' ? $this->trial_ends_at : $this->current_period_end;

        if ($endsAt === null || $endsAt->isAfter($now)) {
            return $this->status;
        }

        return $this->graceEndsAt($endsAt)->isAfter($now) ? 'past_due' : 'expired';
    }

    public function graceEndsAt(CarbonImmutable $endsAt): CarbonImmutable
    {
        return $this->grace_ends_at ?? $endsAt->addDays($this->plan->grace_days);
    }

    public function isWritable(): bool
    {
        return in_array($this->effectiveStatus(), ['trial', 'active', 'past_due'], true);
    }
}
