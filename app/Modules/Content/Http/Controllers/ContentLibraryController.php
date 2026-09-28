<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Enums\AcademicSessionStatus;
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
 * The Institute Admin's lesson library (routes 32–35): the class subjects of
 * the institute's draft and active sessions with their current published
 * curriculum, one class subject's curriculum and placed lessons, one placed
 * lesson and its media. Authorization runs first (academics, then the
 * library permission); anything outside LibraryScope answers 404.
 */
final class ContentLibraryController extends Controller
{
    public function __construct(
        private readonly LibraryScope $scope,
        private readonly LessonPlacement $placement,
    ) {}

    public function index(Request $request, CurrentInstitute $context): JsonResponse
    {
        LibraryScope::authorizeLibrary($context);

        $locale = app()->getLocale();
        // The curriculum part of a row is computed once per level and
        // subject: several sessions and classes share one curriculum.
        /** @var array<string, array<string, mixed>|null> $curricula */
        $curricula = [];

        $rows = $this->scope->adminClassSubjects($context)
            ->with(['subject', 'sessionClass.level', 'sessionClass.session'])
            ->get()
            ->sortBy(fn (ClassSubject $classSubject): array => [
                $classSubject->sessionClass->session->status === AcademicSessionStatus::Active ? 0 : 1,
                $classSubject->sessionClass->session->starts_on->toDateString(),
                $classSubject->sessionClass->level->sort_order,
                $classSubject->subject->sort_order,
                $classSubject->id,
            ])
            ->map(function (ClassSubject $classSubject) use (&$curricula, $locale): array {
                $key = $classSubject->academic_level_id.'|'.$classSubject->subject_id;

                if (! array_key_exists($key, $curricula)) {
                    $curriculum = $this->scope->curriculum($classSubject);
                    $curricula[$key] = LibraryPresenter::rowCurriculum($curriculum, $this->scope->currentVersion($curriculum), $locale, $this->placement);
                }

                return ['class_subject' => LibraryPresenter::classSubject($classSubject), 'curriculum' => $curricula[$key]];
            })
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
    }

    public function subject(LibraryPageRequest $request, CurrentInstitute $context): JsonResponse
    {
        LibraryScope::authorizeLibrary($context);

        $classSubject = $this->scope->adminClassSubject($context, (string) $request->route('classSubject'));
        $curriculum = $this->scope->curriculum($classSubject);

        return response()->json(['data' => LibraryPresenter::subject(
            LibraryPresenter::classSubject($classSubject),
            null,
            $request->textbookPage(),
            $curriculum,
            $this->scope->currentVersion($curriculum),
            app()->getLocale(),
            $this->placement,
        )]);
    }

    public function lesson(Request $request, CurrentInstitute $context): JsonResponse
    {
        LibraryScope::authorizeLibrary($context);

        $classSubject = $this->scope->adminClassSubject($context, (string) $request->route('classSubject'));
        $placed = $this->scope->lesson($classSubject, (string) $request->route('content'));

        return response()->json(['data' => LibraryPresenter::lesson(
            $placed,
            app()->getLocale(),
            fn (MediaAsset $asset): string => route('api.v1.institutes.content-library.lessons.media', [
                'institute' => $context->institute->id,
                'classSubject' => $classSubject->id,
                'content' => $placed['version']->content_id,
                'mediaAsset' => $asset->id,
            ], false),
        )]);
    }

    public function media(Request $request, CurrentInstitute $context): Response
    {
        LibraryScope::authorizeLibrary($context);

        $classSubject = $this->scope->adminClassSubject($context, (string) $request->route('classSubject'));
        $asset = $this->scope->media($classSubject, (string) $request->route('content'), (string) $request->route('mediaAsset'));

        return MediaStream::response($asset, $request);
    }
}
