<?php

declare(strict_types=1);

namespace App\Domain\Students\Queries;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Domain\Students\Models\Student;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which students a person may see (R-CT). The route has already checked the permission; this decides
 * the rows. Someone whose permission comes only from a teacher role is limited to their own sections.
 */
final class StudentAccess
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return list<int>|null section ids in the running year, or null for the whole school */
    public function sections(User $user, string $permission, bool $classTeacherOnly = false): ?array
    {
        $wholeSchool = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.school_id', $this->tenant->idOrFail())->where('roles.school_id', $this->tenant->idOrFail())
            ->where('permissions.name', $permission)->whereNotIn('roles.name', RoleCatalogue::TEACHERS)
            ->exists();

        if ($wholeSchool) {
            return null;
        }

        return array_values(TeacherAssignment::query()->where('user_id', $user->id)->whereNull('to_date')
            ->when($classTeacherOnly, static fn (Builder $q) => $q->whereNull('subject_id'))
            ->whereHas('section.schoolClass.academicSession', static fn (Builder $q) => $q->where('status', AcademicSession::CURRENT))
            ->distinct()->pluck('section_id')->all());
    }

    /** @return Builder<Student> */
    public function visible(User $user, string $permission = 'student.view'): Builder
    {
        $sections = $this->sections($user, $permission);

        return Student::query()->when($sections !== null, static fn (Builder $q) => $q->whereHas('enrollments',
            static fn (Builder $e) => $e->whereIn('section_id', $sections ?? [])->whereNull('ends_on')));
    }

    /** Office staff and the child's own teachers see the full record; a librarian or driver manager sees the basics. */
    public function seesDetails(User $user): bool
    {
        return $user->checkPermissionTo('student.update') || $user->checkPermissionTo('student.export')
            || $this->sections($user, 'student.view') !== null;
    }
}
