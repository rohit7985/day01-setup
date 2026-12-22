<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Domain\Tenancy\Support\ModuleCatalogue;
use Illuminate\Database\Seeder;

/**
 * The three tiers of ADR-014. Prices stay NULL until the owner decides them (open question Q1);
 * limits are starting values the platform admin can edit. Existing plans are left untouched.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['starter', 'Starter', ['students' => 500, 'staff' => 50, 'branches' => 1], ModuleCatalogue::STARTER],
            ['professional', 'Professional', ['students' => 2000, 'staff' => 200, 'branches' => 1], ModuleCatalogue::PROFESSIONAL],
            ['enterprise', 'Enterprise', ['students' => null, 'staff' => null, 'branches' => 10], ModuleCatalogue::ENTERPRISE],
        ];

        foreach ($plans as $order => [$code, $name, $limits, $modules]) {
            $plan = SubscriptionPlan::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'tier' => $code, 'limits' => $limits, 'sort_order' => $order + 1,
                'trial_days' => 30, 'grace_days' => 15, 'is_active' => true,
            ]);

            if ($plan->wasRecentlyCreated) {
                foreach (ModuleCatalogue::ENTERPRISE as $module) {
                    $plan->modules()->create(['module_code' => $module, 'is_enabled' => in_array($module, $modules, true)]);
                }
            }
        }
    }
}
