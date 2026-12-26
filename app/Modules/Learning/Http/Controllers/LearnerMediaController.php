<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Media\MediaStream;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Support\LearnerScope;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Media of a run (L10, spec §8.2): only a stored medium that the run's
 * pinned content version references (block pictures and narration, slide
 * pictures, Lottie data and narration), while that version is not
 * withdrawn and the run is in the student's scope. Anything else answers
 * 404 before any stream. Streams keep the Phase 3 MediaStream headers.
 */
final class LearnerMediaController extends Controller
{
    /**
     * L10: GET …/learning/runs/{learningRun}/media/{mediaAsset}.
     */
    public function show(LearnerReadRequest $request, LearnerScope $scope): Response
    {
        $studentId = $request->student()->id;
        $run = $scope->run($studentId, $request->instituteId(), $scope->currentEnrollment($studentId, $request->instituteId()), (string) $request->route('learningRun'));
        $version = ContentVersion::query()->find($run->content_version_id);

        if ($version === null || $version->status === ContentVersionStatus::Withdrawn) {
            throw new NotFoundHttpException;
        }

        $mediaId = strtolower((string) $request->route('mediaAsset'));

        // The version's media closure may be remembered (a final version never changes); the checks above and below never are.
        if (! isset(ContentSnapshot::mediaIdSet($version)[$mediaId])) {
            throw new NotFoundHttpException;
        }

        $asset = MediaAsset::query()->whereKey($mediaId)->where('status', MediaStatus::Stored)->first() ?? throw new NotFoundHttpException;

        return MediaStream::response($asset, $request);
    }
}
