<?php

namespace App\Modules\Assessment\Http\Requests\Concerns;

use App\Modules\Assessment\Support\ChildDataChannel;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;

/**
 * The Form Request authorisation of the Phase 5 staff and student routes
 * (spec §4.2, §4.5), before any lookup:
 *
 * 1. (child-level staff data only, D-233) a request authenticated by a
 *    personal access token → 403 auth.forbidden, whatever its abilities;
 * 2. the route's own permission (403 auth.forbidden, or 403
 *    institute.feature_disabled + `feature` while its feature is paused);
 * 3. the permission that reads the institute's classes (teacher routes:
 *    `institute.assigned_classes.view`; Institute Admin routes:
 *    `institute.academic_structure.view`), with the same codes.
 *
 * The scope checks (404) follow in the controller or the Action.
 */
trait AuthorizesPhase5Access
{
    protected function authorizePhase5(PermissionKey $permission, ?PermissionKey $classes = null, bool $browserOnly = false): bool
    {
        if ($browserOnly) {
            ChildDataChannel::ensureBrowserSession($this->user());
        }

        $this->context()->authorize($permission);

        if ($classes !== null) {
            $this->context()->authorize($classes);
        }

        return true;
    }

    public function context(): CurrentInstitute
    {
        return app(CurrentInstitute::class);
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    public function instituteId(): string
    {
        return $this->context()->institute->id;
    }
}
