<?php

namespace App\Modules\Institute\Policies;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteApplication;
use Illuminate\Auth\Access\Response;

/**
 * Applicants reach only their own applications; another applicant's record
 * answers 404. Reviewers need explicit platform permissions and never see
 * applications that were never submitted.
 */
final class InstituteApplicationPolicy
{
    public function __construct(private readonly PlatformAccess $platform) {}

    public function applicantView(User $user, InstituteApplication $application): Response
    {
        return $application->applicant_user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function review(User $user, InstituteApplication $application): Response
    {
        if (! $this->platform->has($user, PermissionKey::PlatformApplicationsView)) {
            return Response::deny();
        }

        return $application->submission_count > 0 ? Response::allow() : Response::denyAsNotFound();
    }

    public function reviewDocuments(User $user, InstituteApplication $application): Response
    {
        if (! $this->platform->has($user, PermissionKey::PlatformApplicationDocumentsView)) {
            return Response::deny();
        }

        return $this->review($user, $application);
    }
}
