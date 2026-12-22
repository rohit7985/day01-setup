<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Support\Http\ProblemException;

/** Answers "does this school's plan allow it?" for the active school (ADR-014). */
final class SubscriptionAccess
{
    public function current(): ?Subscription
    {
        return Subscription::query()->with('plan.modules')->first();
    }

    public function isWritable(): bool
    {
        return $this->current()?->isWritable() ?? false;
    }

    public function assertModule(string $module): void
    {
        if (in_array($module, $this->current()?->plan->enabledModules() ?? [], true)) {
            return;
        }

        $tier = SubscriptionPlan::query()->where('is_active', true)
            ->whereHas('modules', static fn ($q) => $q->where('module_code', $module)->where('is_enabled', true))
            ->orderBy('sort_order')
            ->value('name');

        throw new ProblemException('feature-not-enabled', 403, ['module' => $module, 'plan' => $tier ?? '-']);
    }

    /** @param int $existing how many the school already has */
    public function assertBelowLimit(string $limit, int $existing): void
    {
        $max = $this->current()?->plan->limit($limit);

        if ($max !== null && $existing >= $max) {
            throw new ProblemException('plan-limit-exceeded', 403, ['limit' => __('api.limits.'.$limit), 'max' => $max]);
        }
    }
}
