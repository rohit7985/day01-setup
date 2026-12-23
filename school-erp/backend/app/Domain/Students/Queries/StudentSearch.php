<?php

declare(strict_types=1);

namespace App\Domain\Students\Queries;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Students\Models\Student;
use App\Http\Requests\ListRequest;
use Illuminate\Database\Eloquent\Builder;

/** Filters of the student list: status (active unless asked), class, section, and words from a name, number or phone. */
final class StudentSearch
{
    /**
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function apply(Builder $query, ListRequest $request): Builder
    {
        $status = $request->filter('status') ?? Student::ACTIVE;
        $class = $request->filter('class');
        $section = $request->filter('section');

        $query->when($status !== 'all', static fn (Builder $q) => $q->where('status', $status))
            ->when($class !== null || $section !== null, static fn (Builder $q) => $q->whereHas('enrollments', static fn (Builder $e) => $e
                ->whereHas('academicSession', static fn (Builder $s) => $s->where('status', AcademicSession::CURRENT))
                ->when($class, static fn (Builder $e) => $e->where('class_id', $class))
                ->when($section, static fn (Builder $e) => $e->where('section_id', $section))));

        // Every word must match something, so "asha rao" finds Asha Rao and not every Asha.
        foreach (array_slice(preg_split('/\s+/', trim((string) $request->validated('q')), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like, $word): void {
                foreach (['first_name', 'middle_name', 'last_name', 'admission_number'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }

                if (preg_match('/^\d{4,}$/', $word) === 1) {
                    $q->orWhereHas('guardians', static fn (Builder $g) => $g->where('mobile', 'like', $like));
                }
            });
        }

        return $query;
    }
}
