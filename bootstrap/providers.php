<?php

use App\Modules\Academic\AcademicServiceProvider;
use App\Modules\Content\ContentServiceProvider;
use App\Modules\Curriculum\CurriculumServiceProvider;
use App\Modules\IdentityAccess\IdentityAccessServiceProvider;
use App\Modules\Institute\InstituteServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityAccessServiceProvider::class,
    InstituteServiceProvider::class,
    AcademicServiceProvider::class,
    // Curriculum before Content: route patterns are copied when a route is defined.
    CurriculumServiceProvider::class,
    ContentServiceProvider::class,
];
