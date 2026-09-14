<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Every endpoint is versioned. The framework applies the "/api" prefix and
| the "api" middleware group; each version lives in its own file so a future
| v2 can coexist with v1 for older Flutter releases.
|
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api/v1.php'));
