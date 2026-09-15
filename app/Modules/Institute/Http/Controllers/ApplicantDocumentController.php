<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\DeleteApplicationDocument;
use App\Modules\Institute\Actions\UploadApplicationDocument;
use App\Modules\Institute\Documents\DocumentDownload;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Http\Requests\UploadDocumentRequest;
use App\Modules\Institute\Http\Resources\ApplicationPresenter;
use App\Modules\Institute\Models\InstituteApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents of the applicant's own application. Documents follow the same
 * ownership rule as the application: anything else answers 404.
 */
final class ApplicantDocumentController extends Controller
{
    public function index(Request $request, string $application): JsonResponse
    {
        $model = $this->ownApplication($application);
        $editable = $model->status->isEditableByApplicant();

        return response()->json([
            'data' => $model->documents()
                ->where('status', DocumentStatus::Stored)
                ->whereNull('removed_at')
                ->orderBy('id')
                ->get()
                ->map(fn ($document) => ApplicationPresenter::document($document, reviewer: false, deletable: $editable))
                ->all(),
            'meta' => ApplicationPresenter::limits(),
        ]);
    }

    public function store(UploadDocumentRequest $request, UploadApplicationDocument $upload, string $application): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $document = $upload->handle($user, $application, $request->uploadedFile(), $request->inspected());

        return response()->json(['data' => ApplicationPresenter::document($document, reviewer: false, deletable: true)], 201);
    }

    public function destroy(Request $request, DeleteApplicationDocument $delete, string $application, string $document): Response
    {
        /** @var User $user */
        $user = $request->user();
        $delete->handle($user, $application, $document);

        return response()->noContent();
    }

    public function download(Request $request, string $application, string $document): StreamedResponse
    {
        $model = $this->ownApplication($application);

        return DocumentDownload::response(
            $model->documents()->whereKey($document)->where('status', DocumentStatus::Stored)->whereNull('removed_at')->firstOrFail(),
        );
    }

    private function ownApplication(string $application): InstituteApplication
    {
        $model = InstituteApplication::query()->findOrFail($application);
        Gate::authorize('applicantView', $model);

        return $model;
    }
}
