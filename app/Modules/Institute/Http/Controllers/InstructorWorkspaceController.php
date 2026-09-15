<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Http\Resources\InstructorApplicationPresenter;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The instructor panel for the institute in the path: institute, own
 * profile, membership and approval. No class or student data exists before
 * Phase 2 assignments.
 */
final class InstructorWorkspaceController extends Controller
{
    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteInstructorWorkspaceView);

        /** @var User $user */
        $user = $request->user();

        $approval = InstructorApplication::query()
            ->where('membership_id', $context->membership->id)
            ->where('applicant_user_id', $user->id)
            ->where('status', InstructorApplicationStatus::Approved)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->first();

        return response()->json(['data' => InstructorApplicationPresenter::workspace($context, $user, $approval)]);
    }
}
