<?php

declare(strict_types=1);

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ManageClass
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Adds several classes at once, each with the same sections.
     *
     * @param  list<int>  $levels
     * @param  list<string>  $sections
     * @return Collection<int, SchoolClass>
     */
    public function createMany(AcademicSession $session, array $levels, array $sections): Collection
    {
        return DB::transaction(function () use ($session, $levels, $sections): Collection {
            $session->assertOpen();
            $names = array_map(static fn (int $level): string => 'Class '.$level, $levels);
            $taken = $session->classes()->whereIn('name', $names)->orderBy('numeric_level')->pluck('name')->all();

            if ($taken !== []) {
                throw ProblemException::field('levels', 'classes_exist', ['names' => implode(', ', $taken)]);
            }

            $created = new Collection;

            foreach ($levels as $level) {
                $class = SchoolClass::query()->create(['academic_session_id' => $session->id, 'name' => 'Class '.$level, 'numeric_level' => $level]);

                foreach ($sections as $name) {
                    $class->sections()->create(['name' => $name]);
                }

                $this->audit->record('class.created', $class, after: ['name' => $class->name, 'sections' => $sections]);
                $created->push($class);
            }

            return $created;
        });
    }

    public function rename(SchoolClass $class, string $name): SchoolClass
    {
        $class->academicSession->assertOpen();
        $class->name = $name;
        $this->audit->saveWithAudit($class, 'class.updated');

        return $class;
    }

    public function delete(SchoolClass $class): void
    {
        DB::transaction(function () use ($class): void {
            $class->academicSession->assertOpen();

            if ($class->sections()->exists()) {
                throw ProblemException::conflict('class-in-use');
            }

            $this->audit->record('class.deleted', $class, before: ['name' => $class->name]);
            $class->delete();
        });
    }

    /** @param list<array{subject_id: int, stream_id?: int|null, is_compulsory: bool}> $rows */
    public function setSubjects(SchoolClass $class, array $rows): SchoolClass
    {
        return DB::transaction(function () use ($class, $rows): SchoolClass {
            $class->academicSession->assertOpen();
            $key = static fn (array $row): string => $row['subject_id'].':'.($row['stream_id'] ?? 0);
            $wanted = collect($rows)->keyBy($key);

            if ($wanted->count() !== count($rows)) {
                throw ProblemException::field('subjects', 'subject_twice');
            }

            $existing = $class->classSubjects()->lockForUpdate()->get()->keyBy(static fn ($row): string => $row->subject_id.':'.($row->stream_id ?? 0));
            $before = $existing->map->only(['subject_id', 'stream_id', 'is_compulsory'])->values()->all();
            $existing->diffKeys($wanted)->each->delete();

            foreach ($wanted as $id => $row) {
                $current = $existing[$id] ?? $class->classSubjects()->make(['subject_id' => $row['subject_id'], 'stream_id' => $row['stream_id'] ?? null]);
                $current->fill(['is_compulsory' => $row['is_compulsory']])->save();
            }

            // A subject cannot disappear from under the teacher who is teaching it.
            foreach (TeacherAssignment::query()->whereNull('to_date')->whereNotNull('subject_id')
                ->whereIn('section_id', $class->sections()->pluck('id'))->with('section')->get() as $teaching) {
                $kept = $wanted->has($teaching->subject_id.':0')
                    || ($teaching->section->stream_id !== null && $wanted->has($teaching->subject_id.':'.$teaching->section->stream_id));

                if (! $kept) {
                    throw ProblemException::conflict('subject-has-teacher');
                }
            }

            $this->audit->record('class.subjects_changed', $class, ['subjects' => $before], ['subjects' => $rows]);

            return $class;
        });
    }

    /** @param array<string, mixed> $data */
    public function createSection(SchoolClass $class, array $data): Section
    {
        $class->academicSession->assertOpen();
        $section = $class->sections()->create($data);
        $this->audit->record('section.created', $section, after: $data);

        return $section;
    }

    /** @param array<string, mixed> $data */
    public function updateSection(Section $section, array $data): Section
    {
        $section->schoolClass->academicSession->assertOpen();
        $section->fill($data);
        $this->audit->saveWithAudit($section, 'section.updated');

        return $section;
    }

    public function deleteSection(Section $section): void
    {
        DB::transaction(function () use ($section): void {
            $section->schoolClass->academicSession->assertOpen();

            if (TeacherAssignment::query()->where('section_id', $section->id)->exists() || StudentEnrollment::query()->where('section_id', $section->id)->exists()) {
                throw ProblemException::conflict('section-in-use');
            }

            $this->audit->record('section.deleted', $section, before: ['name' => $section->name]);
            $section->delete();
        });
    }
}
