<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Content\Http\Requests\LibraryPageRequest;
use App\Modules\Content\Http\Resources\LibraryPresenter;
use App\Modules\Content\Media\MediaStream;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Content\Support\LibraryScope;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An instructor's curriculum and lessons for one of their own classes
 * (routes 36–38). Authorization runs first (assigned classes, then assigned
 * content); the assignment is resolved exactly as the roster resolves it
 * (InstructorClassScope), and anything outside it answers 404.
 */
final class AssignedContentController extends Controller
{
    public function __construct(
        private readonly LibraryScope $scope,
        private readonly LessonPlacement $placement,
    ) {}

    public function curriculum(LibraryPageRequest $request, CurrentInstitute $context): JsonResponse
    {
        LibraryScope::authorizeAssigned($context);

        $assignment = $this->scope->assignment($context, (string) $request->route('instructorAssignment'));
        /** @var ClassSubject $classSubject */
        $classSubject = $assignment->classSubject;
        $curriculum = $this->scope->curriculum($classSubject);

        return response()->json(['data' => LibraryPresenter::subject(
            LibraryPresenter::classSubject($classSubject),
            $assignment,
            $request->textbookPage(),
            $curriculum,
            $this->scope->currentVersion($curriculum),
            app()->getLocale(),
            $this->placement,
        )]);
    }

    public function lesson(Request $request, CurrentInstitute $context): JsonResponse
    {
        LibraryScope::authorizeAssigned($context);

        $assignment = $this->scope->assignment($context, (string) $request->route('instructorAssignment'));
        /** @var ClassSubject $classSubject */
        $classSubject = $assignment->classSubject;
        $placed = $this->scope->lesson($classSubject, (string) $request->route('content'));

        return response()->json(['data' => LibraryPresenter::lesson(
            $placed,
            app()->getLocale(),
            fn (MediaAsset $asset): string => route('api.v1.institutes.my-classes.lessons.media', [
                'institute' => $context->institute->id,
                'instructorAssignment' => $assignment->id,
                'content' => $placed['version']->content_id,
                'mediaAsset' => $asset->id,
            ], false),
        )]);
    }

    public function media(Request $request, CurrentInstitute $context): Response
    {
        LibraryScope::authorizeAssigned($context);

        $assignment = $this->scope->assignment($context, (string) $request->route('instructorAssignment'));
        /** @var ClassSubject $classSubject */
        $classSubject = $assignment->classSubject;
        $asset = $this->scope->media($classSubject, (string) $request->route('content'), (string) $request->route('mediaAsset'));

        return MediaStream::response($asset, $request);
    }
}
