<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ListRequest;

/**
 * The roster of one class the signed-in instructor teaches. The permission is
 * checked here; the assignment itself is re-resolved for every request.
 */
final class MyClassRosterRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteAssignedClassesView);

        return true;
    }
}
