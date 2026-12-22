<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\SubscriptionEvent;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** The only code that changes a subscription. Each change leaves an append-only event (W11). */
final class SubscriptionLedger
{
    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $payload */
    public function event(Subscription $subscription, string $event, array $payload = []): void
    {
        SubscriptionEvent::query()->create([
            'school_id' => $subscription->school_id,
            'subscription_id' => $subscription->id,
            'event' => $event,
            'payload' => $payload,
            'actor_type' => Auth::id() === null ? 'system' : 'platform_admin',
            'actor_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Platform admin changes a school's plan, period or status.
     *
     * @param  array{plan_id?: int, status?: string, billing_cycle?: string, price?: string|null, trial_ends_at?: string|null, current_period_end?: string|null}  $changes
     */
    public function change(int $schoolId, array $changes): Subscription
    {
        return $this->tenant->runFor($schoolId, fn (): Subscription => DB::transaction(function () use ($changes): Subscription {
            $subscription = Subscription::query()->with('plan')->lockForUpdate()->firstOrFail();
            [$oldPlan, $oldStatus] = [$subscription->plan, $subscription->status];
            $subscription->fill($changes);

            // A new end date restarts the grace calculation.
            if ($subscription->isDirty(['trial_ends_at', 'current_period_end', 'status'])) {
                $subscription->grace_ends_at = null;
            }

            if ($subscription->status === 'active' && $subscription->current_period_start === null) {
                $subscription->current_period_start = now()->toImmutable();
            }

            $dirty = array_keys($subscription->getDirty());
            $this->audit->saveWithAudit($subscription, 'subscription.changed');

            if ($dirty !== []) {
                $newPlan = SubscriptionPlan::query()->findOrFail($subscription->plan_id);
                $event = match (true) {
                    $newPlan->sort_order > $oldPlan->sort_order => 'upgraded',
                    $newPlan->sort_order < $oldPlan->sort_order => 'downgraded',
                    $subscription->status !== $oldStatus => $subscription->status === 'active' ? 'renewed' : $subscription->status,
                    default => 'updated',
                };
                $this->event($subscription, $event, ['plan' => $newPlan->code, 'status' => $subscription->status, 'changed' => $dirty]);
            }

            return $subscription->load('plan.modules');
        }));
    }

    /** Scheduler: persist the status that the dates imply. Never deletes anything. Returns the number changed. */
    public function advanceAll(): int
    {
        $changed = 0;

        Subscription::acrossSchools()->with('plan')->whereIn('status', ['trial', 'active', 'past_due'])
            ->chunkById(200, function ($subscriptions) use (&$changed): void {
                foreach ($subscriptions as $subscription) {
                    $next = $subscription->effectiveStatus();

                    if ($next === $subscription->status) {
                        continue;
                    }

                    $this->tenant->runFor($subscription->school_id, function () use ($subscription, $next): void {
                        DB::transaction(function () use ($subscription, $next): void {
                            $endsAt = $subscription->status === 'trial' ? $subscription->trial_ends_at : $subscription->current_period_end;
                            // past_due is judged by current_period_end, so a finished trial records its end there.
                            $subscription->fill([
                                'status' => $next,
                                'current_period_end' => $endsAt,
                                'grace_ends_at' => $subscription->graceEndsAt($endsAt),
                            ]);
                            $this->audit->saveWithAudit($subscription, 'subscription.'.$next);
                            $this->event($subscription, $next);
                        });
                    });
                    $changed++;
                }
            });

        return $changed;
    }
}
