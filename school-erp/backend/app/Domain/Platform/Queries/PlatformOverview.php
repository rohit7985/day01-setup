<?php

declare(strict_types=1);

namespace App\Domain\Platform\Queries;

use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\Subscription;

/** Aggregates for the platform dashboard. Counts only: no tenant records are exposed (FR-ADM-1). */
final class PlatformOverview
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $subscriptions = Subscription::acrossSchools()->with('plan')->get();
        $statuses = $subscriptions->countBy(static fn (Subscription $s): string => $s->effectiveStatus());
        $byStatus = School::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $mrr = '0.00';
        $unpriced = 0;

        foreach ($subscriptions as $subscription) {
            if (! in_array($subscription->effectiveStatus(), ['active', 'past_due'], true)) {
                continue;
            }

            if ($subscription->price === null) {
                $unpriced++;

                continue;
            }

            $monthly = $subscription->billing_cycle === 'monthly' ? $subscription->price : bcdiv($subscription->price, '12', 6);
            $mrr = bcadd($mrr, $monthly, 6);
        }

        return [
            'schools' => [
                'total' => (int) $byStatus->sum(),
                'by_status' => collect(School::STATUSES)->mapWithKeys(static fn (string $s): array => [$s => (int) ($byStatus[$s] ?? 0)])->all(),
            ],
            'subscriptions' => collect(Subscription::STATUSES)->mapWithKeys(static fn (string $s): array => [$s => (int) ($statuses[$s] ?? 0)])->all(),
            'trials_ending_soon' => $subscriptions->filter(static fn (Subscription $s): bool => $s->effectiveStatus() === 'trial'
                && $s->trial_ends_at !== null && $s->trial_ends_at->isBefore(now()->addDays(7)))->count(),
            'members' => SchoolMembership::acrossSchools()->where('status', SchoolMembership::STATUS_ACTIVE)->count(),
            'monthly_recurring_revenue' => bcround($mrr, 2),
            'subscriptions_without_price' => $unpriced,
            'open_tickets' => SupportTicket::acrossSchools()->whereIn('status', ['open', 'pending'])->count(),
        ];
    }
}
