<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SPA Shell
|--------------------------------------------------------------------------
|
| Every browser route is rendered by the Vue application. API, Sanctum,
| health-check and static asset paths are excluded so they are never
| answered with HTML.
|
*/

Route::view('/{path?}', 'app')
    ->where('path', '(?!api(?:/|$)|sanctum(?:/|$)|up$|build/|storage/).*')
    ->name('spa');
