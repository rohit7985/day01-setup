<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1;

use App\Domain\Tenancy\Actions\ChangeSchoolStatus;
use App\Domain\Tenancy\Actions\UpdateSchool;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Domain\Tenancy\Queries\SetupProgress;
use App\Http\Requests\School\LogoRequest;
use App\Http\Requests\School\UpdateBrandingRequest;
use App\Http\Requests\School\UpdateProfileRequest;
use App\Http\Requests\School\UpdateSettingsRequest;
use App\Http\Resources\SchoolResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** The active school's own profile, settings, branding and setup. */
class SchoolProfileController
{
    public function show(TenantContext $tenant): SchoolResource
    {
        return new SchoolResource(School::query()->findOrFail($tenant->idOrFail()));
    }

    public function update(UpdateProfileRequest $request, UpdateSchool $update): SchoolResource
    {
        return new SchoolResource($update->profile($request->validated()));
    }

    public function branding(UpdateBrandingRequest $request, UpdateSchool $update): SchoolResource
    {
        return new SchoolResource($update->profile($request->validated()));
    }

    public function uploadLogo(LogoRequest $request, UpdateSchool $update): SchoolResource
    {
        /** @var UploadedFile $file */
        $file = $request->file('logo');

        return new SchoolResource($update->logo($file));
    }

    /** The path comes from the active school's own row, never from the request. */
    public function logo(TenantContext $tenant): Response
    {
        $path = School::query()->findOrFail($tenant->idOrFail())->logo_path;
        abort_if($path === null || ! Storage::exists($path), 404);

        return response((string) Storage::get($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function settings(SchoolSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->all()]);
    }

    public function updateSettings(UpdateSettingsRequest $request, UpdateSchool $update): JsonResponse
    {
        return response()->json(['data' => $update->settings($request->settings())]);
    }

    public function setup(SetupProgress $progress): JsonResponse
    {
        return response()->json(['data' => $progress()]);
    }

    /** Marks setup complete and activates the school. Safe to repeat. */
    public function completeSetup(ChangeSchoolStatus $status): SchoolResource
    {
        return new SchoolResource($status->completeSetup());
    }
}
