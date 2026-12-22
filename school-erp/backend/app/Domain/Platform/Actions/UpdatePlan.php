<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Domain\Tenancy\Support\ModuleCatalogue;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Edits a plan. Prices already agreed with schools live on their subscriptions and do not move. */
final class UpdatePlan
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function __invoke(SubscriptionPlan $plan, array $data): SubscriptionPlan
    {
        $modules = $data['modules'] ?? null;
        unset($data['modules']);

        DB::transaction(function () use ($plan, $data, $modules): void {
            $plan->fill($data);
            $this->audit->saveWithAudit($plan, 'plan.updated');

            if ($modules !== null) {
                $before = $plan->load('modules')->enabledModules();

                foreach (ModuleCatalogue::ENTERPRISE as $module) {
                    $plan->modules()->updateOrCreate(['module_code' => $module], ['is_enabled' => in_array($module, $modules, true)]);
                }

                $after = $plan->load('modules')->enabledModules();

                if ($before !== $after) {
                    $this->audit->record('plan.modules_changed', $plan, ['modules' => $before], ['modules' => $after]);
                }
            }
        });

        return $plan->load('modules');
    }
}
