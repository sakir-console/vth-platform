<?php

arch('application code follows the PHP preset (no debugging helpers)')
    ->preset()
    ->php();

arch('application code avoids insecure functions')
    ->preset()
    ->security();

arch('env() is only read inside configuration files')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('controllers are suffixed and thin HTTP adapters')
    ->expect('App\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('support classes do not depend on the HTTP layer')
    ->expect('App\Support\Database')
    ->not->toUse('App\Http');

arch('module controllers are suffixed')
    ->expect('App\Modules\*\Http\Controllers')
    ->classes()
    ->toHaveSuffix('Controller');

arch('curriculum never depends on content (the only extension point is a tagged contract)')
    ->expect('App\Modules\Curriculum')
    ->not->toUse('App\Modules\Content');

arch('content media handling does not depend on the HTTP layer')
    ->expect('App\Modules\Content\Media')
    ->not->toUse('App\Http');
