<?php

/*
| Misconception observations (Phase 5, spec §5.3, §5.4 example 11, D-204):
| AnswerQuestion writes, for evidence answers only, one `hit` row per link
| the wrong answer matches and one `clean` row per distinct misconception
| linked on a correctly answered question (naming its lowest-id link);
| nothing for an unmatched wrong answer or a non-evidence answer; every row
| carries its run's institute, class subject and subject; lesson, review
| and practice runs alike; the Asia/Dhaka date split at 18:00Z.
*/

require_once __DIR__.'/PracticeHelpers.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p5LearnerWorld();
    $this->catalogue = $this->world['catalogue'];
});

/**
 * The observations of a run as [prompt-less question position, misconception key, outcome].
 *
 * @return list<array{0: int, 1: string, 2: string}>
 */
function p5ObservationsOf(string $runId): array
{
    return DB::table('learning_misconception_observations as o')
        ->join('content_check_questions as q', 'q.id', '=', 'o.content_check_question_id')
        ->join('learning_misconceptions as m', 'm.id', '=', 'o.learning_misconception_id')
        ->where('o.learning_run_id', $runId)
        ->orderBy('q.position')
        ->orderBy('m.key')
        ->get(['q.position', 'm.key', 'o.outcome'])
        ->map(fn (object $row): array => [(int) $row->position, (string) $row->key, (string) $row->outcome])
        ->all();
}

it('writes a hit for a linked wrong answer and a clean row for each misconception of a right answer', function () {
    $runId = p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১', 'পাঠ প্রশ্ন ২']);

    // Q1 and Q2 were answered with their linked wrong answer (M1 twice); Q3 right (M2 clean).
    expect(p5ObservationsOf($runId))->toBe([[1, 'p5_m1', 'hit'], [2, 'p5_m1', 'hit'], [3, 'p5_m2', 'clean']]);

    $row = DB::table('learning_misconception_observations')->where('learning_run_id', $runId)->where('content_check_question_id', $this->world['questions'][0]->id)->first();
    $response = DB::table('learning_responses')->where('id', $row->learning_response_id)->first();

    expect($row->institute_id)->toBe($this->world['institute']->id)
        ->and($row->class_subject_id)->toBe($this->world['classSubject']->id)
        ->and($row->subject_id)->toBe($this->world['classSubject']->subject_id)
        ->and($row->content_version_id)->toBe($this->world['version']->id)
        ->and($row->content_check_misconception_link_id)->toBe($this->world['links']['q1']->id)
        ->and($row->question_lineage_id)->toBe($this->world['questions'][0]->lineage_id)
        ->and((bool) $row->response_correct)->toBeFalse()
        ->and((bool) $response->is_evidence)->toBeTrue()
        ->and((string) $row->local_date)->toBe((string) $response->answered_on)
        ->and((string) $row->occurred_at)->toBe((string) $response->occurred_at);
});

it('writes nothing for a wrong answer that matches no link', function () {
    // The second wrong option of Q1 is not linked: pick it by answering with the option shown as "ভুল ১খ".
    $runId = p4OpenRound($this, $this->world);
    $round = p4ShowRun($this, $this->world, $runId)->json('data.round.questions');

    foreach ($round as $question) {
        $answer = $question['prompt'] === 'পাঠ প্রশ্ন ১'
            ? ['option_key' => collect($question['options'])->firstWhere('text', 'ভুল 1খ')['key']]
            : p4AnswerFor($question, $question['prompt'] !== 'পাঠ প্রশ্ন ৩');
        p4Answer($this, $this->world, $runId, $question['id'], $answer)->assertOk();
    }

    // Q1 unmatched wrong: nothing; Q2 right: M1 clean; Q3 wrong on the linked option: M2 hit.
    expect(p5ObservationsOf($runId))->toBe([[2, 'p5_m1', 'clean'], [3, 'p5_m2', 'hit']]);
});

it('writes one clean row per misconception with its lowest-id link', function () {
    // Q1 gains a second link to M1 on its other wrong option.
    $second = p5LinkFor($this->world['questions'][0], $this->catalogue['m1'], p5Option($this->world['questions'][0], 3));
    $runId = p5LessonDay($this, $this->world);

    $rows = DB::table('learning_misconception_observations')->where('learning_run_id', $runId)->where('content_check_question_id', $this->world['questions'][0]->id)->get();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->outcome)->toBe('clean')
        ->and($rows[0]->content_check_misconception_link_id)->toBe(min($this->world['links']['q1']->id, $second->id));
});

it('writes nothing for answers that are not evidence', function () {
    $this->travelTo('2026-10-07 04:00:00');
    p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১']);

    // The same lineages again on the same date: not evidence, no observation.
    $this->travelTo('2026-10-07 05:00:00');
    $again = p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১']);

    expect(DB::table('learning_responses')->where('learning_run_id', $again)->where('is_evidence', true)->count())->toBe(0)
        ->and(p5ObservationsOf($again))->toBe([])
        ->and(DB::table('learning_misconception_observations')->count())->toBe(3);
});

it('observes review answers', function () {
    $this->travelTo('2026-10-07 04:00:00');
    p5LessonDay($this, $this->world);

    // The next day the passed concept is due: a check-only review of it draws the lesson's questions.
    $this->travelTo('2026-10-08 04:00:00');
    $reviewId = p4StartReview($this, $this->world, $this->world['outline']['concepts']['first']->id)->assertCreated()->assertJsonPath('data.mode', 'check_only')->json('data.id');
    p5AnswerRound($this, $this->world, $reviewId, ['পাঠ প্রশ্ন ৩']);

    expect(p5ObservationsOf($reviewId))->toBe([[1, 'p5_m1', 'clean'], [2, 'p5_m1', 'clean'], [3, 'p5_m2', 'hit']]);
});

it('observes practice answers', function () {
    // A practice run of M1 (made recurring, with a practice set).
    p5MakeRecurring($this, $this->world);
    $set = p5PracticeSet($this->world, $this->catalogue['m1']);
    $practiceId = p5StartPractice($this, $this->world, $this->catalogue['m1']->learning_misconception_id)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $practiceId, 1)->assertOk();
    p5AnswerRound($this, $this->world, $practiceId, ['অনুশীলন প্রশ্ন 1']);

    $rows = DB::table('learning_misconception_observations')->where('learning_run_id', $practiceId)->orderBy('occurred_at')->get();
    expect($rows->pluck('outcome')->sort()->values()->all())->toBe(['clean', 'clean', 'hit'])
        ->and($rows->pluck('learning_misconception_id')->unique()->values()->all())->toBe([$this->catalogue['m1']->learning_misconception_id])
        ->and($rows->pluck('content_version_id')->unique()->values()->all())->toBe([$set['version']->id]);
});

it('dates observations by the Asia/Dhaka date of the answer', function () {
    // 17:59:59Z is 23:59:59 in Dhaka on D; 18:00:00Z is 00:00:00 on D + 1.
    // Learner instants only move forward (D-170) and the world's profile was stamped when it was made, on the real
    // clock: stamp it before D first, as p5MakeRecurring does, or a run after D would date both answers by today.
    DB::table('learning_profiles')->where('student_user_id', $this->world['student']->id)->update(['updated_at' => learningStamp(new DateTimeImmutable('2026-10-06 17:00:00'))]);
    $this->travelTo('2026-10-06 17:59:59');
    $first = p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১']);
    $this->travelTo('2026-10-06 18:00:00');
    $second = p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ২']);

    expect(DB::table('learning_misconception_observations')->where('learning_run_id', $first)->where('outcome', 'hit')->value('local_date'))->toBe('2026-10-06')
        ->and(DB::table('learning_misconception_observations')->where('learning_run_id', $second)->where('outcome', 'hit')->value('local_date'))->toBe('2026-10-07');
});

it('never writes an observation outside AnswerQuestion', function () {
    $sources = [];
    $root = dirname(__DIR__, 3).'/app';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "table('learning_misconception_observations')->insert")) {
            $sources[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }

    expect($sources)->toBe(['Modules/Learning/Support/MisconceptionObservations.php']);
});
