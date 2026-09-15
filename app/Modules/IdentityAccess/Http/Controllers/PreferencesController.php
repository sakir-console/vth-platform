<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\UpdatePreferences;
use App\Modules\IdentityAccess\Http\Requests\UpdatePreferencesRequest;
use App\Modules\IdentityAccess\Http\Resources\MeResource;
use App\Modules\IdentityAccess\Models\User;

final class PreferencesController extends Controller
{
    public function __invoke(UpdatePreferencesRequest $request, UpdatePreferences $updatePreferences): MeResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{locale?: string} $preferences */
        $preferences = $request->validated();

        return new MeResource($updatePreferences->handle($user, $preferences));
    }
}
