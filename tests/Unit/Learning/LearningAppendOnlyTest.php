<?php

/*
| The Learning module writes its append-only tables by insert only
| (spec §3.0, §11.1): a source scan of app/Modules/Learning (the reserved
| erasure home app/Modules/Learning/Erasure/ excepted) finds no update,
| upsert, delete, truncate or forceFill on them, no insertOrIgnore outside
| LearnerLocks::ensureProfile, and every Learning model uses ReadOnlyModel.
*/

const P4_APPEND_ONLY_TABLES = [
    'learning_run_questions', 'learning_responses', 'learning_confusions', 'learning_concept_evidence',
    'learning_remediation_steps', 'learning_star_events', 'learning_badge_awards',
    // Phase 5 (D-204): the misconception observations.
    'learning_misconception_observations',
];

/**
 * @return array<string, string> path => source, outside the Erasure directory
 */
function learningSources(): array
{
    $root = dirname(__DIR__, 3).'/app/Modules/Learning';
    $sources = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if ($file->getExtension() !== 'php' || str_contains($path, '/app/Modules/Learning/Erasure/')) {
            continue;
        }

        $sources[$path] = (string) file_get_contents($path);
    }

    ksort($sources);

    return $sources;
}

/**
 * The model classes of the append-only tables, whose names may also start
 * a mutating Eloquent call.
 *
 * @return list<string>
 */
function appendOnlyModelNames(): array
{
    return ['LearningRunQuestion', 'LearningResponse', 'LearningConfusion', 'LearningConceptEvidence', 'LearningRemediationStep', 'LearningStarEvent', 'LearningBadgeAward', 'LearningMisconceptionObservation'];
}

it('scans the Learning module', function () {
    expect(learningSources())->not->toBeEmpty()
        ->and(array_keys(learningSources()))->each->toEndWith('.php');
});

it('never updates, upserts, deletes, truncates or force-fills an append-only table', function () {
    $mutations = '(update|upsert|delete|truncate|forceFill|updateOrInsert|increment|decrement)\s*\(';

    foreach (learningSources() as $path => $source) {
        foreach (P4_APPEND_ONLY_TABLES as $table) {
            // A query on the table (DB::table('…') or ->from('…')) followed by a mutation in the same statement.
            $pattern = '/(table|from)\(\s*[\'"]'.preg_quote($table, '/').'[\'"]\s*\)[^;]*?->\s*'.$mutations.'/s';

            expect(preg_match($pattern, $source))->toBe(0, "{$path} mutates {$table}");
        }

        foreach (appendOnlyModelNames() as $model) {
            $pattern = '/\b'.$model.'::[^;]*?->\s*'.$mutations.'/s';

            expect(preg_match($pattern, $source))->toBe(0, "{$path} mutates {$model}");
        }
    }
});

it('uses insertOrIgnore only in LearnerLocks::ensureProfile', function () {
    foreach (learningSources() as $path => $source) {
        $count = preg_match_all('/insertOrIgnore\s*\(/', $source);

        if (str_ends_with($path, '/app/Modules/Learning/Support/LearnerLocks.php')) {
            if ($count > 0) {
                // The one call sits between ensureProfile's signature and the next method.
                $start = (int) strpos($source, 'function ensureProfile');
                $next = preg_match('/\bfunction\s+\w+\s*\(/', $source, $match, PREG_OFFSET_CAPTURE, $start + 1) === 1 ? $match[0][1] : strlen($source);
                $call = (int) strpos($source, 'insertOrIgnore');

                expect($count)->toBe(1)
                    ->and($start)->toBeGreaterThan(0)
                    ->and($call > $start && $call < $next)->toBeTrue();
            }

            continue;
        }

        expect($count)->toBe(0, "{$path} uses insertOrIgnore");
    }
});

it('makes every Learning model read-only', function () {
    $models = glob(dirname(__DIR__, 3).'/app/Modules/Learning/Models/*.php') ?: [];

    // Eleven Phase 4 models and the Phase 5 LearningMisconceptionObservation (B1).
    expect($models)->toHaveCount(12);

    foreach ($models as $path) {
        $source = (string) file_get_contents($path);

        expect($source)->toContain('use App\Modules\Learning\Models\Concerns\ReadOnlyModel;')
            ->and(preg_match('/class\s+\w+\s+extends\s+Model\s*\{\s*use\s+ReadOnlyModel;/', $source))->toBe(1, $path);
    }
});

it('detects a mutation of an append-only table', function () {
    $source = "DB::table('learning_responses')\n    ->where('id', \$id)\n    ->update(['is_correct' => true]);";
    $pattern = '/(table|from)\(\s*[\'"]learning_responses[\'"]\s*\)[^;]*?->\s*(update|upsert|delete|truncate|forceFill|updateOrInsert|increment|decrement)\s*\(/s';

    expect(preg_match($pattern, $source))->toBe(1)
        ->and(preg_match($pattern, "DB::table('learning_responses')->insert(\$row);"))->toBe(0);
});
