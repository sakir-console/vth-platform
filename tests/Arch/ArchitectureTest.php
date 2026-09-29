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

arch('no module other than Learning depends on Learning')
    ->expect(['App\Modules\Academic', 'App\Modules\Content', 'App\Modules\Curriculum', 'App\Modules\IdentityAccess', 'App\Modules\Institute', 'App\Support', 'App\Http', 'App\Providers'])
    ->not->toUse('App\Modules\Learning');

arch('Learning models are read-only')
    ->expect('App\Modules\Learning\Models')
    ->classes()
    ->toUseTrait('App\Modules\Learning\Models\Concerns\ReadOnlyModel');

arch('the pure Phase 4 rules use no facade and no config()')
    ->expect(['Illuminate\Support\Facades', 'config', 'app', 'now'])
    ->not->toBeUsedIn([
        'App\Modules\Content\Media\LottieValidator',
        'App\Modules\Content\Slides\SlideDeck',
        'App\Modules\Learning\Support\GameGrader',
        'App\Modules\Learning\Support\ItemOrder',
        'App\Modules\Learning\Support\OptionOrder',
        'App\Modules\Learning\Support\RewardRules',
        'App\Modules\Learning\Support\StreakCalendar',
        'App\Modules\Learning\Support\RoundDraw',
        'App\Modules\Learning\Support\RoundScorer',
        'App\Modules\Learning\Support\MasteryMachine',
        'App\Modules\Learning\Support\RemediationWalker',
        'App\Modules\Learning\Support\VariantSequence',
    ]);
