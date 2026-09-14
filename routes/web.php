<?php

use App\Http\Controllers\Web\SpaPageController;
use App\Http\Middleware\EnsureVisualFixturesEnabled;
use App\Support\Web\VisualFixtures;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Public Pages
|--------------------------------------------------------------------------
|
| Known public routes render the Vue shell with route metadata. The shell
| needs no session, so page loads never create one. Unknown paths receive a
| real 404 (the shell with not-found metadata; JSON under /api).
|
*/

$stateless = [StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, AddQueuedCookiesToResponse::class];

Route::withoutMiddleware($stateless)->group(function () {
    Route::get('/', [SpaPageController::class, 'home'])->name('home');
    Route::get('/login', [SpaPageController::class, 'login'])->name('login');

    // Addresses of the original static design.
    Route::permanentRedirect('/index.html', '/');
    Route::permanentRedirect('/login.html', '/login');

    // Visual fixtures: registered only for local and testing environments.
    if (VisualFixtures::enabled()) {
        Route::get('/__visual/login/{state}', [SpaPageController::class, 'visualLogin'])
            ->where('state', VisualFixtures::loginStatePattern())
            ->middleware(EnsureVisualFixturesEnabled::class)
            ->name('visual.login');
    }
});

Route::fallback([SpaPageController::class, 'notFound'])->withoutMiddleware($stateless);
