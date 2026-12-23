<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Students;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Students\Actions\PromoteStudents;
use App\Http\Requests\Students\PromoteRequest;
use App\Http\Requests\Students\ProposePromotionRequest;
use Illuminate\Http\JsonResponse;

/** Moving a class into the next year (W2.3): look at a proposal, then run it. */
class PromotionController
{
    public function __construct(private readonly PromoteStudents $promote) {}

    public function propose(ProposePromotionRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->promote->propose($this->from($request), $this->to($request))]);
    }

    public function run(PromoteRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->promote->run($this->from($request), $this->to($request), $request->validated('rows'), $request->actor()->id)]);
    }

    private function from(ProposePromotionRequest $request): SchoolClass
    {
        return SchoolClass::query()->with('academicSession')->findOrFail($request->integer('class_id'));
    }

    private function to(ProposePromotionRequest $request): AcademicSession
    {
        return AcademicSession::query()->findOrFail($request->integer('to_session_id'));
    }
}
