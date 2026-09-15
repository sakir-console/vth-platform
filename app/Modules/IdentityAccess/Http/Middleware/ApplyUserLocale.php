<?php

namespace App\Modules\IdentityAccess\Http\Middleware;

use App\Modules\IdentityAccess\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * For signed-in requests, the account's stored language wins over
 * Accept-Language. Guests keep the negotiated language.
 */
final class ApplyUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && array_key_exists($user->locale, (array) config('vth.locales'))) {
            App::setLocale($user->locale);
        }

        return $next($request);
    }
}
