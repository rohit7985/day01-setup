<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\School;

use App\Domain\Tenancy\Actions\SaveBranch;
use App\Domain\Tenancy\Models\SchoolBranch;
use App\Http\Requests\ListRequest;
use App\Http\Requests\School\SaveBranchRequest;
use App\Http\Resources\BranchResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BranchController
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return BranchResource::collection($request->paginate(SchoolBranch::query(), ['name', 'code'], ['name', 'created_at'], 'created_at'));
    }

    public function store(SaveBranchRequest $request, SaveBranch $save): JsonResponse
    {
        return (new BranchResource($save->create($request->validated())->refresh()))->response()->setStatusCode(201);
    }

    public function update(SaveBranchRequest $request, int $branch, SaveBranch $save): BranchResource
    {
        return new BranchResource($save->update(SchoolBranch::query()->findOrFail($branch), $request->validated()));
    }
}
