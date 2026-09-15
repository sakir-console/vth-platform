<?php

use App\Modules\IdentityAccess\Http\Controllers\CurrentTokenController;
use App\Modules\IdentityAccess\Http\Controllers\MeController;
use App\Modules\IdentityAccess\Http\Controllers\PasswordController;
use App\Modules\IdentityAccess\Http\Controllers\PreferencesController;
use App\Modules\IdentityAccess\Http\Controllers\SessionController;
use App\Modules\IdentityAccess\Http\Controllers\TokenController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| IdentityAccess API v1
|--------------------------------------------------------------------------
|
| Loaded under /api/v1 with the "api" middleware group and the "api.v1."
| name prefix. Sign-in routes have per-IP throttles; per-identifier limits
| are applied inside the authentication action.
|
*/

Route::post('auth/session', [SessionController::class, 'store'])
    ->middleware('throttle:auth-session')
    ->name('auth.session.store');

Route::post('auth/tokens', [TokenController::class, 'store'])
    ->middleware('throttle:auth-token')
    ->name('auth.tokens.store');

Route::middleware(['auth:sanctum', 'account.active', 'account.locale'])->group(function (): void {
    // Always available, even when a password change is required.
    Route::delete('auth/session', [SessionController::class, 'destroy'])->name('auth.session.destroy');
    Route::delete('auth/tokens/current', CurrentTokenController::class)->name('auth.tokens.current.destroy');

    Route::get('me', MeController::class)->middleware('ability:account:read')->name('me.show');
    Route::put('me/password', PasswordController::class)->middleware('ability:account:password')->name('me.password.update');
    Route::patch('me/preferences', PreferencesController::class)->middleware('ability:account:update')->name('me.preferences.update');

    Route::middleware(['password.current', 'ability:tokens:manage'])->group(function (): void {
        Route::get('auth/tokens', [TokenController::class, 'index'])->name('auth.tokens.index');
        Route::delete('auth/tokens/{token}', [TokenController::class, 'destroy'])->whereNumber('token')->name('auth.tokens.destroy');
    });
});
