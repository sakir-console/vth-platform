<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\CreateInstructorApplication;
use App\Modules\Institute\Actions\ResubmitInstructorApplication;
use App\Modules\Institute\Actions\WithdrawInstructorApplication;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Http\Requests\ResubmitInstructorApplicationRequest;
use App\Modules\Institute\Http\Requests\StoreInstructorApplicationRequest;
use App\Modules\Institute\Http\Requests\WithdrawApplicationRequest;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use App\Modules\Institute\Http\Resources\InstructorApplicationSummaryResource;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in person's own instructor applications. Another person's
 * application answers 404.
 */
final class InstructorApplicationController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return InstructorApplicationSummaryResource::collection(
            InstructorApplication::query()
                ->where('applicant_user_id', $this->user($request)->id)
                ->with('institute')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($request->perPage()),
        );
    }

    public function store(StoreInstructorApplicationRequest $request, CreateInstructorApplication $create): JsonResponse
    {
        return $this->detail($create->handle($this->user($request), $request->instituteId(), $request->values()), 201);
    }

    public function show(Request $request, string $application): JsonResponse
    {
        return $this->detail(InstructorApplication::query()->where('applicant_user_id', $this->user($request)->id)->findOrFail($application));
    }

    public function resubmit(ResubmitInstructorApplicationRequest $request, ResubmitInstructorApplication $resubmit, string $application): JsonResponse
    {
        return $this->detail($resubmit->handle($this->user($request), $application, $request->version(), $request->responseNote(), $request->values()));
    }

    public function withdraw(WithdrawApplicationRequest $request, WithdrawInstructorApplication $withdraw, string $application): JsonResponse
    {
        return $this->detail($withdraw->handle($this->user($request), $application, $request->version(), $request->reason()));
    }

    private function detail(InstructorApplication $application, int $status = 200): JsonResponse
    {
        return response()->json(['data' => InstructorApplicationPresenter::forApplicant($application->fresh() ?? $application)], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
