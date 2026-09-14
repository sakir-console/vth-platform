<?php

use App\Http\Controllers\Api\V1\MetaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Loaded by routes/api.php under the /api/v1 prefix and the "api.v1." name
| prefix. Domain modules register their own v1 route files from their
| service providers when their phase starts.
|
*/

Route::get('meta', MetaController::class)->name('meta');
