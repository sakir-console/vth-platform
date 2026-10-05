<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\PracticeSheetRequest;
use App\Modules\Assessment\Http\Resources\PrintPresenter;
use App\Modules\Assessment\Support\PracticeSheetQuery;
use App\Modules\Assessment\Support\TeachingScope;
use Illuminate\Http\JsonResponse;

/**
 * The printable practice sheet of a misconception for the teacher (T3,
 * spec §5.6, C10): the assignment in scope (404), then the misconception in
 * the class subject's current catalogue with practice material (404). No
 * child data, not audited.
 */
final class PracticeSheetController extends Controller
{
    /**
     * T3: GET …/my-classes/{instructorAssignment}/misconceptions/{learningMisconception}/practice-sheet.
     */
    public function show(PracticeSheetRequest $request, TeachingScope $scope, PracticeSheetQuery $query): JsonResponse
    {
        $assignment = $scope->assignment($request->context(), (string) $request->route('instructorAssignment'));

        return PrivateJson::respond(PrintPresenter::practiceSheet(
            $query->for($assignment, (string) $request->route('learningMisconception'), app()->getLocale()),
        ));
    }
}
