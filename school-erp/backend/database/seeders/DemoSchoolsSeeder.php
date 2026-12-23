<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Academics\Actions\AssignTeacher;
use App\Domain\Academics\Actions\ManageClass;
use App\Domain\Academics\Actions\ManageSession;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Holiday;
use App\Domain\Academics\Models\Subject;
use App\Domain\Identity\Actions\ProvisionRoles;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Students\Actions\AdmitStudent;
use App\Domain\Students\Actions\PlaceStudent;
use App\Domain\Students\Models\Student;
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
                $this->academics($spec['domain']);
                $this->students($spec['domain']);
            });
        }
    }

    /** The same running year, classes and subjects in both schools. */
    private function academics(string $domain): void
    {
        if (AcademicSession::query()->exists()) {
            return;
        }

        $owner = $this->user('owner@'.$domain, '')->id;
        $today = now(config('erp.timezone'));
        $year = $today->month >= 4 ? $today->year : $today->year - 1;
        $session = app(ManageSession::class)->create([
            'name' => $year.'-'.substr((string) ($year + 1), 2), 'start_date' => "$year-04-01", 'end_date' => ($year + 1).'-03-31',
        ], $owner);
        $subjects = collect([['English', 'अंग्रेज़ी', 'ENG', 'Languages'], ['Hindi', 'हिन्दी', 'HIN', 'Languages'], ['Mathematics', 'गणित', 'MAT', null], ['Science', 'विज्ञान', 'SCI', null]])
            ->map(static fn (array $s) => Subject::query()->create(['name' => $s[0], 'name_hi' => $s[1], 'code' => $s[2], 'group_name' => $s[3]]));
        $rows = $subjects->map(static fn (Subject $s): array => ['subject_id' => $s->id, 'is_compulsory' => true])->values()->all();
        $classes = app(ManageClass::class);

        foreach ($classes->createMany($session, [6, 7, 8], ['A', 'B']) as $class) {
            $classes->setSubjects($class, $rows);
        }

        app(ManageSession::class)->activate($session);
        Holiday::query()->create(['name' => 'Republic Day', 'name_hi' => 'गणतंत्र दिवस', 'starts_on' => ($year + 1).'-01-26', 'ends_on' => ($year + 1).'-01-26', 'type' => 'national']);
        $section = $session->classes()->where('numeric_level', 6)->firstOrFail()->sections()->firstOrFail();
        app(AssignTeacher::class)->classTeacher($section, $this->user('teacher@'.$domain, '')->id, $owner);
    }

    /** Invented children; the phone numbers are from the unassigned 90000 range used across the demo data. */
    private function students(string $domain): void
    {
        if (Student::query()->exists()) {
            return;
        }

        $owner = $this->user('owner@'.$domain, '')->id;
        $year = AcademicSession::query()->where('status', AcademicSession::CURRENT)->firstOrFail();
        $girls = ['Aditi', 'Kavya', 'Pooja', 'Nisha', 'Ritu', 'Sana'];
        $boys = ['Arjun', 'Dev', 'Imran', 'Karan', 'Mohit', 'Rahul'];
        $families = ['Yadav', 'Khan', 'Singh', 'Gupta', 'Maurya', 'Pandey'];
        $place = app(PlaceStudent::class);
        $child = 0;

        foreach ($year->classes()->orderBy('numeric_level')->with('sections')->get() as $class) {
            foreach ($class->sections as $section) {
                for ($i = 0; $i < 5; $i++, $child++) {
                    $girl = $child % 2 === 0;
                    // Every sixth family has a second child here, which links brothers and sisters.
                    $family = $child % 24;
                    app(AdmitStudent::class)([
                        'first_name' => ($girl ? $girls : $boys)[intdiv($child, 2) % 6], 'last_name' => $families[$family % 6],
                        'dob' => ($year->start_date->year - 5 - $class->numeric_level).sprintf('-%02d-%02d', 1 + $child % 12, 1 + $child % 28),
                        'gender' => $girl ? 'female' : 'male', 'section_id' => $section->id, 'admitted_on' => $year->start_date->toDateString(),
                        'address_line1' => 'House '.(10 + $family), 'city' => 'Mariahu', 'state' => 'Uttar Pradesh', 'pin_code' => '222161',
                        'guardians' => [['name' => 'Parent '.chr(65 + $family).' '.$families[$family % 6], 'mobile' => sprintf('90000%05d', 100 + $family), 'relation' => $family % 3 === 0 ? 'mother' : 'father']],
                        'consents' => ['school_record', 'photo', 'messages'],
                    ], $owner);
                }

                $place->numberByName($section);
            }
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
