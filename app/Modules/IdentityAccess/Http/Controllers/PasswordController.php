<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Actions\ChangePassword;
use App\Modules\IdentityAccess\Http\Requests\ChangePasswordRequest;
use App\Modules\IdentityAccess\Http\Resources\MeResource;
use App\Modules\IdentityAccess\Models\User;

final class PasswordController extends Controller
{
    public function __invoke(ChangePasswordRequest $request, ChangePassword $changePassword): MeResource
    {
        /** @var User $user */
        $user = $request->user();

        return new MeResource($changePassword->handle(
            $request,
            $user,
            (string) $request->validated('current_password'),
            (string) $request->validated('password'),
        ));
    }
}
