<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\CreateStudentApplication;
use App\Modules\Institute\Actions\ResubmitStudentApplication;
use App\Modules\Institute\Actions\SetStudentFirstPassword;
use App\Modules\Institute\Actions\WithdrawStudentApplication;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Http\Requests\ResubmitStudentApplicationRequest;
use App\Modules\Institute\Http\Requests\SetStudentPasswordRequest;
use App\Modules\Institute\Http\Requests\StoreStudentApplicationRequest;
use App\Modules\Institute\Http\Requests\WithdrawApplicationRequest;
use App\Modules\Institute\Http\Resources\StudentApplicationSummaryResource;
use App\Modules\Institute\Http\Resources\StudentGuardianPresenter;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in guardian's own student applications. Another person's
 * application answers 404.
 */
final class StudentApplicationController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return StudentApplicationSummaryResource::collection(
            StudentApplication::query()->where('applicant_user_id', $this->user($request)->id)->with('institute')->orderByDesc('created_at')->orderByDesc('id')->paginate($request->perPage()),
        );
    }

    public function store(StoreStudentApplicationRequest $request, CreateStudentApplication $create): JsonResponse
    {
        [$application, $created] = $create->handle($this->user($request), $request->instituteId(), $request->values(), $request->submissionKey());

        return $this->detail($request, $application, $created ? 201 : 200)->header('Idempotent-Replayed', $created ? 'false' : 'true');
    }

    public function show(Request $request, string $application): JsonResponse
    {
        return $this->detail($request, StudentApplication::query()->where('applicant_user_id', $this->user($request)->id)->findOrFail($application));
    }

    public function resubmit(ResubmitStudentApplicationRequest $request, ResubmitStudentApplication $resubmit, string $application): JsonResponse
    {
        return $this->detail($request, $resubmit->handle($this->user($request), $application, $request->version(), $request->responseNote(), $request->values()));
    }

    public function withdraw(WithdrawApplicationRequest $request, WithdrawStudentApplication $withdraw, string $application): JsonResponse
    {
        return $this->detail($request, $withdraw->handle($this->user($request), $application, $request->version(), $request->reason()));
    }

    public function studentPassword(SetStudentPasswordRequest $request, SetStudentFirstPassword $set, string $application): JsonResponse
    {
        $set->handle($this->user($request), $application, $request->currentPassword(), $request->password());

        return $this->detail($request, StudentApplication::query()->findOrFail($application));
    }

    private function detail(Request $request, StudentApplication $application, int $status = 200): JsonResponse
    {
        return response()->json(['data' => StudentGuardianPresenter::forApplicant($application->fresh() ?? $application, $this->user($request))], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
