<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Platform-owned plan. A NULL price means the commercial price is not set yet. */
class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code', 'name', 'tier', 'limits', 'price_monthly', 'price_annual',
        'trial_days', 'grace_days', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'limits' => 'array',
        'price_monthly' => 'decimal:2',
        'price_annual' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /** @return HasMany<PlanModule, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(PlanModule::class, 'plan_id');
    }

    /** @return list<string> */
    public function enabledModules(): array
    {
        return $this->modules->where('is_enabled', true)->pluck('module_code')->sort()->values()->all();
    }

    public function limit(string $name): ?int
    {
        $value = $this->limits[$name] ?? null;

        return $value === null ? null : (int) $value;
    }
}
