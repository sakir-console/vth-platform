<?php

use App\Modules\IdentityAccess\IdentityAccessServiceProvider;
use App\Modules\Institute\InstituteServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityAccessServiceProvider::class,
    InstituteServiceProvider::class,
];
