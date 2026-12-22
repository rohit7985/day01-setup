<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Actions\ProvisionRoles;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Tenancy\Actions\OnboardSchool;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Two fictional schools with deliberately overlapping data (same staff names, same branch
 * code), so a missing school filter shows up at once (TESTING_STRATEGY §3). Repeatable.
 */
class DemoSchoolsSeeder extends Seeder
{
    /** Published on purpose. The seeder refuses to run in production. */
    public const PASSWORD = 'Chalk-Board-2026';

    public const PLATFORM_ADMIN = 'admin@platform.test';

    /** Principal in Sunrise and subject teacher in Green Valley. */
    public const SHARED_USER = 'shared@demo.test';

    public const SUNRISE = 'sunrise';

    public const GREEN_VALLEY = 'green-valley';

    private const SCHOOLS = [
        self::SUNRISE => ['code' => 'SUN', 'name' => 'Sunrise Public School', 'name_hi' => 'सनराइज़ पब्लिक स्कूल', 'board' => 'cbse', 'domain' => 'sunrise.test', 'plan' => 'enterprise', 'shared_role' => 'principal'],
        self::GREEN_VALLEY => ['code' => 'GVM', 'name' => 'Green Valley Vidya Mandir', 'name_hi' => 'ग्रीन वैली विद्या मंदिर', 'board' => 'up_board', 'domain' => 'greenvalley.test', 'plan' => 'starter', 'shared_role' => 'subject_teacher'],
    ];

    /** Same names in both schools. Email = key@school-domain. */
    private const PEOPLE = [
        'owner' => ['Anita Verma', 'school_owner'],
        'admin' => ['Ravi Kumar', 'school_admin'],
        'principal' => ['Sunita Singh', 'principal'],
        'hr' => ['Deepak Mishra', 'hr_manager'],
        'accounts' => ['Pooja Gupta', 'accountant'],
        'teacher' => ['Amit Yadav', 'class_teacher'],
        'parent' => ['Kiran Patel', 'parent_guardian'],
    ];

    public function run(OnboardSchool $onboard, ProvisionRoles $roles, RoleAssignment $assignment, TenantContext $tenant): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be seeded in production.');
        }

        $roles->assignPlatformAdmin($this->user(self::PLATFORM_ADMIN, 'Platform Admin'));

        foreach (self::SCHOOLS as $slug => $spec) {
            $profile = [
                'slug' => $slug, 'code' => $spec['code'], 'name' => $spec['name'], 'name_hi' => $spec['name_hi'], 'board' => $spec['board'],
                'address_line1' => 'Station Road', 'city' => 'Mariahu', 'district' => 'Jaunpur', 'state' => 'Uttar Pradesh',
                'pin_code' => '222161', 'contact_phone' => '9000000000', 'contact_email' => 'office@'.$spec['domain'],
            ];
            $school = School::query()->where('slug', $slug)->first();

            // A bare row left by an interrupted earlier seed has no subscription; adopt its place.
            if ($school !== null && $school->subscription()->withoutGlobalScopes()->doesntExist()) {
                $school->delete();
                $school = null;
            }

            $school ??= $onboard($profile, null, SubscriptionPlan::query()->where('code', $spec['plan'])->firstOrFail()->id, 'annual', null);
            $school->update(['status' => School::STATUS_ACTIVE]);

            $tenant->runFor($school->id, function () use ($spec, $school, $assignment): void {
                foreach (self::PEOPLE as $key => [$name, $role]) {
                    $this->join($this->user($key.'@'.$spec['domain'], $name), $school, $role, $assignment);
                }

                $this->join($this->user(self::SHARED_USER, 'Meera Joshi'), $school, $spec['shared_role'], $assignment);
            });
        }
    }

    private function user(string $email, string $name): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->fill(['name' => $name, 'password' => self::PASSWORD]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    private function join(User $user, School $school, string $role, RoleAssignment $assignment): void
    {
        SchoolMembership::query()->firstOrCreate(['user_id' => $user->id], [
            'status' => SchoolMembership::STATUS_ACTIVE, 'joined_at' => now(),
        ]);
        $assignment->sync($user->id, Role::forSchool($school->id)->where('name', $role)->get());
    }
}
