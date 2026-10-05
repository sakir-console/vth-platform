<?php

/*
| The Assessment module writes the child's own attempt rows like learner
| rows (spec §3.0, §3.6, D-208): a source scan of app/Modules/Assessment
| finds no update, upsert, delete, truncate, forceFill, updateOrInsert,
| increment or decrement on `assessment_answers` (append-only, one final
| answer per item), and on `assessment_attempts` only the one update of
| `status`, `last_activity_at`, `submitted_at` and `updated_at`, in
| AnswerAttemptItem and SubmitAttempt, and never a delete or upsert.
*/

const P5_ATTEMPT_UPDATE_FILES = ['Actions/AnswerAttemptItem.php', 'Actions/SubmitAttempt.php'];

const P5_ATTEMPT_COLUMNS = ['status', 'last_activity_at', 'submitted_at', 'updated_at'];

const P5_MUTATIONS = '(update|upsert|delete|truncate|forceFill|updateOrInsert|increment|decrement|save|forceDelete)\s*\(';

/**
 * @return array<string, string> path relative to the module => source
 */
function p5AssessmentSources(): array
{
    $root = dirname(__DIR__, 3).'/app/Modules/Assessment';
    $sources = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $sources[$path] = (string) file_get_contents($file->getPathname());
        }
    }

    ksort($sources);

    return $sources;
}

it('scans the Assessment module', function () {
    expect(p5AssessmentSources())->toHaveKeys(['Actions/AnswerAttemptItem.php', 'Actions/SubmitAttempt.php', 'Actions/StartAttempt.php', 'Models/AssessmentAnswer.php']);
});

it('never mutates an assessment answer', function () {
    foreach (p5AssessmentSources() as $path => $source) {
        expect(preg_match('/(table|from)\(\s*[\'"]assessment_answers[\'"]\s*\)[^;]*?->\s*'.P5_MUTATIONS.'/s', $source))->toBe(0, "{$path} mutates assessment_answers")
            ->and(preg_match('/\bAssessmentAnswer::[^;]*?->\s*'.P5_MUTATIONS.'/s', $source))->toBe(0, "{$path} mutates AssessmentAnswer");
    }
});

it('updates an attempt only in AnswerAttemptItem and SubmitAttempt, and only its status and instants', function () {
    $updates = [];

    foreach (p5AssessmentSources() as $path => $source) {
        expect(preg_match('/(table|from)\(\s*[\'"]assessment_attempts[\'"]\s*\)[^;]*?->\s*(upsert|delete|truncate|forceFill|updateOrInsert|increment|decrement|forceDelete)\s*\(/s', $source))->toBe(0, "{$path} deletes or upserts assessment_attempts")
            ->and(preg_match('/\bAssessmentAttempt::[^;]*?->\s*'.P5_MUTATIONS.'/s', $source))->toBe(0, "{$path} mutates AssessmentAttempt through the model")
            ->and(preg_match('/\$attempt->\s*(update|save|forceFill|delete|increment|decrement)\s*\(/', $source))->toBe(0, "{$path} mutates an attempt model");

        preg_match_all('/table\(\s*[\'"]assessment_attempts[\'"]\s*\)[^;]*?->\s*update\(\s*\[(?<columns>[^\]]*)\]/s', $source, $matches);

        foreach ($matches['columns'] as $columns) {
            preg_match_all('/[\'"](\w+)[\'"]\s*=>/', $columns, $keys);
            $updates[] = ['path' => $path, 'columns' => $keys[1]];
        }
    }

    expect(array_values(array_unique(array_column($updates, 'path'))))->toBe(P5_ATTEMPT_UPDATE_FILES);

    foreach ($updates as $update) {
        expect($update['columns'])->not->toBeEmpty()
            ->and(array_diff($update['columns'], P5_ATTEMPT_COLUMNS))->toBe([], $update['path'].' updates another attempt column');
    }
});

it('detects a mutation of an answer and an attempt column outside the list', function () {
    $answer = "DB::table('assessment_answers')\n    ->where('id', \$id)\n    ->update(['is_correct' => true]);";
    $attempt = "DB::table('assessment_attempts')->where('id', \$id)->update(['status' => 'open', 'student_user_id' => \$x]);";

    expect(preg_match('/(table|from)\(\s*[\'"]assessment_answers[\'"]\s*\)[^;]*?->\s*'.P5_MUTATIONS.'/s', $answer))->toBe(1)
        ->and(preg_match('/(table|from)\(\s*[\'"]assessment_answers[\'"]\s*\)[^;]*?->\s*'.P5_MUTATIONS.'/s', "DB::table('assessment_answers')->insert(\$row);"))->toBe(0);

    preg_match('/table\(\s*[\'"]assessment_attempts[\'"]\s*\)[^;]*?->\s*update\(\s*\[(?<columns>[^\]]*)\]/s', $attempt, $match);
    preg_match_all('/[\'"](\w+)[\'"]\s*=>/', $match['columns'], $keys);

    expect(array_values(array_diff($keys[1], P5_ATTEMPT_COLUMNS)))->toBe(['student_user_id']);
});
