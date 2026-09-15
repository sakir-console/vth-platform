<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\CreateApplicationDraft;
use App\Modules\Institute\Actions\SubmitApplication;
use App\Modules\Institute\Actions\UpdateApplicationDraft;
use App\Modules\Institute\Actions\WithdrawApplication;
use App\Modules\Institute\Http\Requests\ApplicationFieldsRequest;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Http\Requests\SubmitApplicationRequest;
use App\Modules\Institute\Http\Requests\UpdateApplicationRequest;
use App\Modules\Institute\Http\Requests\WithdrawApplicationRequest;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use App\Modules\Institute\Http\Resources\ApplicationSummaryResource;
use App\Modules\Institute\Models\InstituteApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The signed-in applicant's own applications. Records of other applicants
 * answer 404.
 */
final class ApplicantApplicationController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return ApplicationSummaryResource::collection(
            InstituteApplication::query()
                ->where('applicant_user_id', $this->user($request)->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($request->perPage()),
        );
    }

    public function store(ApplicationFieldsRequest $request, CreateApplicationDraft $create): JsonResponse
    {
        $application = $create->handle($this->user($request), $request->values());

        return $this->detail($application, 201);
    }

    public function show(Request $request, string $application): JsonResponse
    {
        $model = InstituteApplication::query()->findOrFail($application);
        Gate::authorize('applicantView', $model);

        return $this->detail($model);
    }

    public function update(UpdateApplicationRequest $request, UpdateApplicationDraft $update, string $application): JsonResponse
    {
        return $this->detail($update->handle($this->user($request), $application, $request->values(), $request->version()));
    }

    public function submit(SubmitApplicationRequest $request, SubmitApplication $submit, string $application): JsonResponse
    {
        return $this->detail($submit->handle($this->user($request), $application, $request->version(), $request->responseNote()));
    }

    public function withdraw(WithdrawApplicationRequest $request, WithdrawApplication $withdraw, string $application): JsonResponse
    {
        return $this->detail($withdraw->handle($this->user($request), $application, $request->version(), $request->reason()));
    }

    private function detail(InstituteApplication $application, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ApplicationPresenter::forApplicant($application->fresh() ?? $application)], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
