<?php

use App\Http\Controllers\Web\SpaPageController;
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
| Known routes render the Vue shell with route metadata. The shell needs no
| session, so page loads never create one: sign-in happens through the API.
| Account pages are guarded by the client and every account API request is
| authorised by Laravel. Unknown paths receive a real 404.
|
*/

$stateless = [StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, AddQueuedCookiesToResponse::class];

Route::withoutMiddleware($stateless)->group(function () {
    Route::get('/', [SpaPageController::class, 'home'])->name('home');
    Route::get('/login', [SpaPageController::class, 'login'])->name('login');
    Route::get('/staff/login', [SpaPageController::class, 'staffLogin'])->name('staff.login');
    Route::get('/account', [SpaPageController::class, 'account'])->name('account');
    Route::get('/account/password', [SpaPageController::class, 'accountPassword'])->name('account.password');

    // Addresses of the original static design.
    Route::permanentRedirect('/index.html', '/');
    Route::permanentRedirect('/login.html', '/login');
});

Route::fallback([SpaPageController::class, 'notFound'])->withoutMiddleware($stateless);
