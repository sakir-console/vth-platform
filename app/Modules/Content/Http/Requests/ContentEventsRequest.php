<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The history of a lesson version, newest first.
 */
final class ContentEventsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentView->value);
    }
}
