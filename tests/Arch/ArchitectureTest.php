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

// Phase 5 (spec §10.1, D-200): Assessment and Analytics sit on top of the
// older modules, and Analytics on top of Assessment, never the reverse.
arch('no older module depends on Assessment or Analytics')
    ->expect(['App\Modules\Academic', 'App\Modules\Content', 'App\Modules\Curriculum', 'App\Modules\IdentityAccess', 'App\Modules\Institute', 'App\Modules\Learning', 'App\Support', 'App\Http', 'App\Providers'])
    ->not->toUse(['App\Modules\Assessment', 'App\Modules\Analytics']);

arch('Assessment never depends on Analytics')
    ->expect('App\Modules\Assessment')
    ->not->toUse('App\Modules\Analytics');

arch('the Assessment learner models are read-only')
    ->expect(['App\Modules\Assessment\Models\AssessmentAttempt', 'App\Modules\Assessment\Models\AssessmentAnswer'])
    ->toUseTrait('App\Modules\Learning\Models\Concerns\ReadOnlyModel');

arch('the pure Phase 5 rules use no facade and no config()')
    ->expect(['Illuminate\Support\Facades', 'config', 'app', 'now'])
    ->not->toBeUsedIn([
        'App\Modules\Learning\Support\MisconceptionTracker',
        'App\Modules\Learning\Support\RoundDraw',
        'App\Modules\Assessment\Support\AssessmentPhase',
        'App\Modules\Assessment\Support\PaperAnswer',
        'App\Modules\Analytics\Support\SmallCount',
        'App\Modules\Analytics\Support\SchoolWeek',
        'App\Modules\Assessment\Support\RosterOrder',
    ]);

if (! function_exists('p5ModuleSources')) {
    /**
     * @return array<string, string> path => source of every PHP file of a module
     */
    function p5ModuleSources(string $module): array
    {
        $root = dirname(__DIR__, 2).'/app/Modules/'.$module;
        $sources = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[strtr($file->getPathname(), DIRECTORY_SEPARATOR, '/')] = (string) file_get_contents($file->getPathname());
            }
        }

        return $sources;
    }
}

test('Analytics writes nothing but its audit rows (through AuditRecorder)', function () {
    $sources = p5ModuleSources('Analytics');
    expect($sources)->not->toBeEmpty();

    foreach ($sources as $path => $source) {
        expect(preg_match('/->\s*(insert|insertOrIgnore|insertUsing|insertGetId|update|updateOrInsert|delete|upsert|truncate|increment|decrement|save|forceFill|forceDelete)\s*\(|DB::(statement|unprepared|insert|update|delete)\s*\(|::(create|updateOrCreate|firstOrCreate|destroy)\s*\(/', $source))
            ->toBe(0, "{$path} writes");
    }
});

test('Assessment never names learning_profiles and never writes a learning_* table', function () {
    $sources = p5ModuleSources('Assessment');
    expect($sources)->not->toBeEmpty();

    foreach ($sources as $path => $source) {
        expect($source)->not->toContain('learning_profiles', $path)
            ->and(preg_match('/(table|from)\(\s*[\'"]learning_\w+[\'"]\s*\)[^;]*?->\s*(insert\w*|update\w*|upsert|delete|truncate|increment|decrement)\s*\(/s', $source))->toBe(0, "{$path} writes a learning_* table")
            ->and(preg_match('/\bLearning\w*::[^;]*?->\s*(insert\w*|update\w*|upsert|delete|truncate|increment|decrement|save|forceFill)\s*\(/s', $source))->toBe(0, "{$path} writes a Learning model");
    }
});
