<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The history of a curriculum version, newest first.
 */
final class CurriculumEventsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformCurriculumView->value);
    }
}
