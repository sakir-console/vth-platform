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
