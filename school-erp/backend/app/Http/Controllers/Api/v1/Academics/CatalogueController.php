<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Academics;

use App\Domain\Academics\Actions\ManageCatalogue;
use App\Domain\Academics\Models\Holiday;
use App\Domain\Academics\Models\Stream;
use App\Domain\Academics\Models\Subject;
use App\Http\Requests\Academics\SaveHolidayRequest;
use App\Http\Requests\Academics\SaveStreamRequest;
use App\Http\Requests\Academics\SaveSubjectRequest;
use App\Http\Requests\ListRequest;
use App\Http\Resources\HolidayResource;
use App\Http\Resources\StreamResource;
use App\Http\Resources\SubjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** School-wide lists: subjects, streams and holidays. */
class CatalogueController
{
    public function subjects(ListRequest $request): AnonymousResourceCollection
    {
        return SubjectResource::collection($request->paginate(Subject::query(), ['name', 'code', 'group_name'], ['name'], 'name'));
    }

    public function storeSubject(SaveSubjectRequest $request, ManageCatalogue $manage): JsonResponse
    {
        return (new SubjectResource($manage->save(new Subject, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateSubject(SaveSubjectRequest $request, int $subject, ManageCatalogue $manage): SubjectResource
    {
        return new SubjectResource($manage->save(Subject::query()->findOrFail($subject), $request->validated()));
    }

    public function destroySubject(int $subject, ManageCatalogue $manage): Response
    {
        $manage->delete(Subject::query()->findOrFail($subject));

        return response()->noContent();
    }

    public function streams(): AnonymousResourceCollection
    {
        return StreamResource::collection(Stream::query()->orderBy('name')->get());
    }

    public function storeStream(SaveStreamRequest $request, ManageCatalogue $manage): JsonResponse
    {
        return (new StreamResource($manage->save(new Stream, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateStream(SaveStreamRequest $request, int $stream, ManageCatalogue $manage): StreamResource
    {
        return new StreamResource($manage->save(Stream::query()->findOrFail($stream), $request->validated()));
    }

    public function destroyStream(int $stream, ManageCatalogue $manage): Response
    {
        $manage->delete(Stream::query()->findOrFail($stream));

        return response()->noContent();
    }

    public function holidays(ListRequest $request): AnonymousResourceCollection
    {
        return HolidayResource::collection($request->paginate(Holiday::query()
            ->when($request->filter('from'), static fn ($q, $from) => $q->where('ends_on', '>=', $from))
            ->when($request->filter('to'), static fn ($q, $to) => $q->where('starts_on', '<=', $to)), ['name', 'name_hi'], ['starts_on'], 'starts_on'));
    }

    public function storeHoliday(SaveHolidayRequest $request, ManageCatalogue $manage): JsonResponse
    {
        return (new HolidayResource($manage->save(new Holiday, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateHoliday(SaveHolidayRequest $request, int $holiday, ManageCatalogue $manage): HolidayResource
    {
        return new HolidayResource($manage->save(Holiday::query()->findOrFail($holiday), $request->validated()));
    }

    public function destroyHoliday(int $holiday, ManageCatalogue $manage): Response
    {
        $manage->delete(Holiday::query()->findOrFail($holiday));

        return response()->noContent();
    }
}
