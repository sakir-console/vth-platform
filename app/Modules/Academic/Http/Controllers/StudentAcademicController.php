<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Http\Resources\StudentAcademicPresenter;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A student's own enrollment, and a guardian's view of a child's enrollment
 * at the institute of their verified link. Both are reads of the person's
 * own records, so they keep working while the academics feature is paused
 * for staff. The guardian route resolves the child through the verified link
 * (ResolveGuardianChild); no client-supplied institute is ever trusted.
 */
final class StudentAcademicController extends Controller
{
    public function own(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteStudentWorkspaceView);

        /** @var User $student */
        $student = $request->user();

        return response()->json(['data' => StudentAcademicPresenter::forStudent($context->institute->id, $student->id)]);
    }

    public function child(CurrentGuardianChild $child): JsonResponse
    {
        Gate::authorize(PermissionKey::GuardianChildrenView->value);

        return response()->json(['data' => StudentAcademicPresenter::forStudent($child->link->institute_id, $child->student->id)]);
    }
}
