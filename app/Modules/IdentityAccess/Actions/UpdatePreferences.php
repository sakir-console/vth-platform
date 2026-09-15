<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\App;

final class UpdatePreferences
{
    /**
     * @param  array{locale?: string}  $preferences
     */
    public function handle(User $user, array $preferences): User
    {
        if (isset($preferences['locale'])) {
            $user->forceFill(['locale' => $preferences['locale']])->save();
            App::setLocale($preferences['locale']);
        }

        return $user;
    }
}
