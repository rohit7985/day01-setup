<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\SchoolSetting;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Support\Audit\AuditLogger;
use App\Support\ImageCleaner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Profile, settings and logo of the active school. */
final class UpdateSchool
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SchoolSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function profile(array $data): School
    {
        $school = $this->school();
        $school->fill($data + ['updated_by' => Auth::id()]);
        $this->audit->saveWithAudit($school, 'school.profile_updated');

        return $school;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function settings(array $values): array
    {
        $before = array_intersect_key($this->settings->all(), $values);

        DB::transaction(function () use ($values, $before): void {
            foreach ($values as $key => $value) {
                SchoolSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => Auth::id()]);
            }

            if ($before !== $values) {
                $this->audit->record('school.settings_updated', $this->school(), $before, $values);
            }
        });

        $this->settings->forget();

        return $this->settings->all();
    }

    public function logo(UploadedFile $file): School
    {
        $school = $this->school();
        $old = $school->logo_path;
        $path = $this->tenant->storagePath('branding/'.Str::ulid().'.png');
        Storage::put($path, ImageCleaner::png($file->getContent(), 512));
        $school->logo_path = $path;
        $this->audit->saveWithAudit($school, 'school.logo_updated');

        if ($old !== null) {
            Storage::delete($old);
        }

        return $school;
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->tenant->idOrFail());
    }
}
