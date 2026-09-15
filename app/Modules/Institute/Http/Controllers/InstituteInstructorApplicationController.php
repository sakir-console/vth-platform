<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Actions\ApproveInstructorApplication;
use App\Modules\Institute\Actions\RejectInstructorApplication;
use App\Modules\Institute\Actions\RequestInstructorApplicationInformation;
use App\Modules\Institute\Http\Requests\InstituteInstructorApplicationIndexRequest;
use App\Modules\Institute\Http\Requests\InstructorReviewDecisionRequest;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use App\Modules\Institute\Http\Resources\InstructorApplicationSummaryResource;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Institute Admin review of instructor applications for the institute in the
 * path. Applications of other institutes answer 404. The application ID is
 * read from the route by name: the {institute} segment precedes it and is
 * only ever resolved by ResolveInstituteMembership.
 */
final class InstituteInstructorApplicationController extends Controller
{
    public function index(InstituteInstructorApplicationIndexRequest $request, CurrentInstitute $context): AnonymousResourceCollection
    {
        return InstructorApplicationSummaryResource::collection($request->filteredQuery($context->institute->id)->paginate($request->perPage()));
    }

    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteInstructorApplicationsView);

        $application = InstructorApplication::query()->where('institute_id', $context->institute->id)->findOrFail($this->applicationId($request));

        return $this->detail($application, $request, $context);
    }

    public function requestInformation(InstructorReviewDecisionRequest $request, CurrentInstitute $context, RequestInstructorApplicationInformation $action): JsonResponse
    {
        return $this->detail($action->handle($this->user($request), $context, $this->applicationId($request), $request->version(), (string) $request->visibleNote(), $request->internalNote()), $request, $context);
    }

    public function approve(InstructorReviewDecisionRequest $request, CurrentInstitute $context, ApproveInstructorApplication $action): JsonResponse
    {
        return $this->detail($action->handle($this->user($request), $context, $this->applicationId($request), $request->version(), $request->visibleNote(), $request->internalNote()), $request, $context);
    }

    public function reject(InstructorReviewDecisionRequest $request, CurrentInstitute $context, RejectInstructorApplication $action): JsonResponse
    {
        return $this->detail($action->handle($this->user($request), $context, $this->applicationId($request), $request->version(), (string) $request->visibleNote(), $request->internalNote()), $request, $context);
    }

    private function applicationId(Request $request): string
    {
        return (string) $request->route('application');
    }

    private function detail(InstructorApplication $application, Request $request, CurrentInstitute $context): JsonResponse
    {
        return response()->json(['data' => InstructorApplicationPresenter::forReviewer($application->fresh() ?? $application, $this->user($request), $context)]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
