<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\ApproveApplication;
use App\Modules\Institute\Actions\RejectApplication;
use App\Modules\Institute\Actions\RequestApplicationInformation;
use App\Modules\Institute\Documents\DocumentDownload;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Http\Requests\AdminApplicationIndexRequest;
use App\Modules\Institute\Http\Requests\ReviewDecisionRequest;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use App\Modules\Institute\Http\Resources\ApplicationSummaryResource;
use App\Modules\Institute\Http\Resources\InstitutePresenter;
use App\Modules\Institute\Models\InstituteApplication;
use App\Support\Audit\AuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Global Admin review of institute applications. Every endpoint requires an
 * explicit platform permission, for browser sessions and bearer tokens
 * alike.
 */
final class AdminApplicationController extends Controller
{
    public function index(AdminApplicationIndexRequest $request): AnonymousResourceCollection
    {
        return ApplicationSummaryResource::collection($request->filteredQuery()->paginate($request->perPage()));
    }

    public function show(Request $request, string $application): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformApplicationsView->value);

        return $this->detail($this->reviewable($application), $request);
    }

    public function requestInformation(ReviewDecisionRequest $request, RequestApplicationInformation $action, string $application): JsonResponse
    {
        $this->reviewable($application);
        $updated = $action->handle($this->user($request), $application, $request->version(), (string) $request->visibleNote(), $request->internalNote());

        return $this->detail($updated, $request);
    }

    public function approve(ReviewDecisionRequest $request, ApproveApplication $action, string $application): JsonResponse
    {
        $this->reviewable($application);
        $institute = $action->handle($this->user($request), $application, $request->version(), $request->visibleNote(), $request->internalNote());

        return response()->json(['data' => [
            'application' => ApplicationPresenter::forReviewer(InstituteApplication::query()->findOrFail($application), $this->user($request)),
            'institute' => InstitutePresenter::institute($institute),
        ]]);
    }

    public function reject(ReviewDecisionRequest $request, RejectApplication $action, string $application): JsonResponse
    {
        $this->reviewable($application);
        $updated = $action->handle($this->user($request), $application, $request->version(), (string) $request->visibleNote(), $request->internalNote());

        return $this->detail($updated, $request);
    }

    public function downloadDocument(Request $request, AuditRecorder $audit, string $application, string $document): StreamedResponse
    {
        Gate::authorize(PermissionKey::PlatformApplicationDocumentsView->value);
        $model = InstituteApplication::query()->findOrFail($application);
        Gate::authorize('reviewDocuments', $model);

        $file = $model->documents()->whereKey($document)->where('status', DocumentStatus::Stored)->firstOrFail();
        $audit->record('institute_application_document.downloaded', $this->user($request), 'institute_application_document', $file->id, ['application_id' => $model->id]);

        return DocumentDownload::response($file);
    }

    private function reviewable(string $application): InstituteApplication
    {
        $model = InstituteApplication::query()->findOrFail($application);
        Gate::authorize('review', $model);

        return $model;
    }

    private function detail(InstituteApplication $application, Request $request): JsonResponse
    {
        return response()->json(['data' => ApplicationPresenter::forReviewer($application->fresh() ?? $application, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
