<?php

use App\Modules\Academic\AcademicServiceProvider;
use App\Modules\Analytics\AnalyticsServiceProvider;
use App\Modules\Assessment\AssessmentServiceProvider;
use App\Modules\Content\ContentServiceProvider;
use App\Modules\Curriculum\CurriculumServiceProvider;
use App\Modules\IdentityAccess\IdentityAccessServiceProvider;
use App\Modules\Institute\InstituteServiceProvider;
use App\Modules\Learning\LearningServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityAccessServiceProvider::class,
    InstituteServiceProvider::class,
    AcademicServiceProvider::class,
    // Curriculum before Content: route patterns are copied when a route is defined.
    CurriculumServiceProvider::class,
    ContentServiceProvider::class,
    // Learning after Content: it reuses the Content patterns and presenters.
    LearningServiceProvider::class,
    // Phase 5, after Learning: Assessment registers both Phase 5 limiters and the
    // route patterns Analytics reuses, so Analytics comes last.
    AssessmentServiceProvider::class,
    AnalyticsServiceProvider::class,
];
