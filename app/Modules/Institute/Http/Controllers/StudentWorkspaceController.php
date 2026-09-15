<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Resources\StudentGuardianPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The student's own panel for the institute in the path. It never takes
 * another student's identifier, so a student can read only their own
 * workspace. No academic data exists before Phase 2.
 */
final class StudentWorkspaceController extends Controller
{
    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteStudentWorkspaceView);

        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => StudentGuardianPresenter::studentWorkspace($context, $user)]);
    }
}
