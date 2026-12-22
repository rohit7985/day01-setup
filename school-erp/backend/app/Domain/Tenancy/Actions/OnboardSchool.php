<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Actions\ProvisionRoles;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\SchoolBranch;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates a complete tenant in one transaction, then emails the owner (WORKFLOWS W1.1–W1.3). */
final class OnboardSchool
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ProvisionRoles $roles,
        private readonly InviteMember $invite,
        private readonly SubscriptionLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $profile
     * @param  array{name: string, email: string, phone?: string|null}|null  $owner
     */
    public function __invoke(array $profile, ?array $owner, int $planId, string $billingCycle, ?int $actorId): School
    {
        return DB::transaction(function () use ($profile, $owner, $planId, $billingCycle, $actorId): School {
            $plan = SubscriptionPlan::query()->findOrFail($planId);
            $school = School::query()->create([
                'code' => $profile['code'] ?? $this->uniqueCode($profile['name']),
                'slug' => $profile['slug'] ?? $this->uniqueSlug($profile['name']),
                'status' => School::STATUS_ONBOARDING,
                'created_by' => $actorId,
            ] + $profile);

            return $this->tenant->runFor($school->id, function () use ($school, $owner, $plan, $billingCycle, $actorId): School {
                SchoolBranch::query()->create([
                    'name' => 'Main Campus', 'code' => 'MAIN', 'is_primary' => true, 'status' => 'active',
                    'city' => $school->city, 'state' => $school->state, 'pin_code' => $school->pin_code,
                ]);
                $this->roles->forSchool($school->id);

                $trialEnds = now()->addDays($plan->trial_days);
                $subscription = Subscription::query()->create([
                    'plan_id' => $plan->id, 'status' => 'trial', 'billing_cycle' => $billingCycle,
                    'price' => $billingCycle === 'monthly' ? $plan->price_monthly : $plan->price_annual,
                    'started_at' => now(), 'trial_ends_at' => $trialEnds,
                ]);
                $this->ledger->event($subscription, 'created', ['plan' => $plan->code, 'trial_ends_at' => $trialEnds->toIso8601ZuluString()]);
                $this->audit->record('school.created', $school, after: ['code' => $school->code, 'name' => $school->name]);

                if ($owner !== null) {
                    $role = Role::forSchool($school->id)->where('name', RoleCatalogue::OWNER)->firstOrFail();
                    ($this->invite)($owner['name'], $owner['email'], $owner['phone'] ?? null, [$role->id], $actorId);
                }

                return $school;
            });
        });
    }

    private function uniqueCode(string $name): string
    {
        $initials = Str::upper(Str::substr((string) preg_replace('/[^A-Za-z]/', '', Str::initials(Str::ascii($name))), 0, 4)) ?: 'SCH';

        do {
            $code = $initials.random_int(1000, 9999);
        } while (School::query()->where('code', $code)->exists());

        return $code;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'school';
        $slug = $base;

        while (School::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }
}
