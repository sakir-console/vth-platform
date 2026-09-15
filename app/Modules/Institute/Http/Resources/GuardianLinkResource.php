<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\GuardianStudentLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A guardian link for the guardian (own links) or, under an institute path,
 * for that institute's reviewers.
 *
 * @mixin GuardianStudentLink
 */
final class GuardianLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GuardianStudentLink $link */
        $link = $this->resource;
        /** @var User $user */
        $user = $request->user();

        return $request->route('institute') !== null && app()->bound(CurrentInstitute::class)
            ? StudentGuardianPresenter::linkForInstitute($link, $user, app(CurrentInstitute::class))
            : StudentGuardianPresenter::linkForGuardian($link);
    }
}
