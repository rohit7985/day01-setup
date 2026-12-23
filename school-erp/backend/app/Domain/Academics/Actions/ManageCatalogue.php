<?php

declare(strict_types=1);

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\ClassSubject;
use App\Domain\Academics\Models\Holiday;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\Stream;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Subjects, streams and holidays: school-wide lists that classes refer to. */
final class ManageCatalogue
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @template T of Subject|Stream|Holiday
     *
     * @param  T  $item  new or existing
     * @param  array<string, mixed>  $data
     * @return T
     */
    public function save(Subject|Stream|Holiday $item, array $data): Subject|Stream|Holiday
    {
        $name = Str::snake(class_basename($item));
        $item->fill($data);

        if ($item->exists) {
            $this->audit->saveWithAudit($item, $name.'.updated');
        } else {
            $item->save();
            $this->audit->record($name.'.created', $item, after: $data);
        }

        return $item;
    }

    public function delete(Subject|Stream|Holiday $item): void
    {
        DB::transaction(function () use ($item): void {
            $used = match (true) {
                $item instanceof Subject => ClassSubject::query()->where('subject_id', $item->id)->exists() || TeacherAssignment::query()->where('subject_id', $item->id)->exists(),
                $item instanceof Stream => ClassSubject::query()->where('stream_id', $item->id)->exists() || Section::query()->where('stream_id', $item->id)->exists(),
                $item instanceof Holiday => false,
            };

            if ($used) {
                throw ProblemException::conflict('item-in-use');
            }

            $this->audit->record(Str::snake(class_basename($item)).'.deleted', $item, before: ['name' => $item->name]);
            $item->delete();
        });
    }
}
