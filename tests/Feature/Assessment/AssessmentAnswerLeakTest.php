<?php

/*
| Answer secrecy of class checks (Phase 5, S1–S5, spec §5.6, D-208, D-227):
| no student response (lists, views, starts, answers, hand-ins, replays and
| refusals), before or after the end, ever carries a correctness, a correct
| answer, a feedback, a hint, an explanation, a match text, a staff or
| guardian text, an option row id, a content row id (question, option or
| item) or a lineage. `correct` appears only inside a ResultCount, and a
| misconception only as a practice offer's learner title.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const P5AL_FORBIDDEN_KEYS = ['is_correct', 'number_answer', 'feedback', 'hint', 'explanation', 'match_text', 'teacher_tip', 'guardian_tip', 'option_id', 'lineage_id', 'question_id', 'title_en'];

/**
 * Every violation of the secrecy rules in a JSON document, by path.
 *
 * @param  array<mixed>  $data
 * @return list<string>
 */
function p5alViolations(array $data, string $path = ''): array
{
    $violations = [];

    foreach ($data as $key => $value) {
        $here = $path === '' ? (string) $key : $path.'.'.$key;

        if (is_string($key)) {
            if (in_array($key, P5AL_FORBIDDEN_KEYS, true) || str_starts_with($key, 'correct_')) {
                $violations[] = $here;
            }

            if ($key === 'correct' && ! preg_match('/(^|\.)result$/', $path)) {
                $violations[] = $here;
            }

            if ($key === 'misconception') {
                if (! preg_match('/(^|\.)practice\.\d+$/', $path) || ! is_array($value) || array_keys($value) !== ['learning_misconception_id', 'learner_title', 'lang']) {
                    $violations[] = $here;
                }

                continue;
            }
        }

        if (is_array($value)) {
            array_push($violations, ...p5alViolations($value, $here));
        }
    }

    return $violations;
}

/**
 * Every content row id and lineage of the question world (questions,
 * options, items) that must never reach a child.
 *
 * @return list<string>
 */
function p5alSecretIds(): array
{
    $ids = [];

    foreach (['content_check_questions', 'content_check_options', 'content_check_items'] as $table) {
        foreach (DB::table($table)->get(['id', 'lineage_id']) as $row) {
            $ids[] = (string) $row->id;
            $ids[] = (string) $row->lineage_id;
        }
    }

    return $ids;
}

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    $arranged = p5QuestionSetFor($this->w, ['order', 'match']);
    $this->check = p5aPublished($this->w, ['closes_on' => '2026-10-21'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3], $arranged['questions'][0], $arranged['questions'][1]]);
    p5PracticeVersionFor($this->w, $this->w['catalogue']['m1']);
    p5aRecurring($this->w, 0, $this->w['catalogue']['m1'], '2026-10-18', '2026-10-19');
});

it('never sends a child a correctness, an answer, a staff text or a content row id', function () {
    /** @var list<TestResponse> $responses */
    $responses = [];
    $student = p5aAsStudent($this, $this->w);
    $responses[] = $student->getJson(p5aStudentPath($this->w));
    $responses[] = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$this->check->id));

    $key = learningKey();
    $responses[] = p5aStart($this, $this->w, $this->check->id, 0, $key)->assertCreated();
    $responses[] = p5aStart($this, $this->w, $this->check->id, 0, $key)->assertOk();
    $attemptId = (string) DB::table('assessment_attempts')->value('id');
    [$choice, $number, $blank, $order, $match] = p5aItems($this->check);

    $answerKey = learningKey();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $choice->id, ['option_key' => p5aKeyOf($attemptId, $choice, 2)], 0, $answerKey)->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $choice->id, ['option_key' => p5aKeyOf($attemptId, $choice, 2)], 0, $answerKey)->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $choice->id, ['option_key' => p5aKeyOf($attemptId, $choice, 1)])->assertStatus(409);
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $number->id, ['number' => '7'])->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $blank->id, ['option_key' => 9])->assertStatus(422);
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $blank->id, ['option_key' => p5aKeyOf($attemptId, $blank, 1)])->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $order->id, ['arrangement' => [3, 1, 2]])->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $match->id, ['arrangement' => [1, 2, 3]])->assertOk();
    $responses[] = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$this->check->id))->assertOk();
    $responses[] = p5aSubmit($this, $this->w, $this->check->id)->assertOk();
    $responses[] = p5aSubmit($this, $this->w, $this->check->id)->assertOk();
    $responses[] = p5aAnswer($this, $this->w, $this->check->id, $order->id, ['arrangement' => [1, 2, 3]])->assertStatus(409);

    // After the end: the ended view and the list carry counts and practice offers only.
    $this->travelTo('2026-10-22 06:00:00');
    $ended = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$this->check->id))->assertOk();
    $responses[] = $ended;
    $responses[] = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w))->assertOk();
    $responses[] = p5aStart($this, $this->w, $this->check->id, 1)->assertStatus(409);

    expect($ended->json('data.questions'))->toBe([])
        ->and($ended->json('data.result'))->toMatchArray(['answered' => 5, 'total' => 5])
        ->and($ended->json('data.practice'))->toHaveCount(1);

    $secrets = p5alSecretIds();

    foreach ($responses as $index => $response) {
        $json = $response->json() ?? [];
        $body = (string) $response->getContent();

        expect(p5alViolations($json))->toBe([], "response {$index}");

        foreach ($secrets as $secret) {
            expect(str_contains(strtolower($body), $secret))->toBeFalse("response {$index} carries a content row id");
        }
    }

    // Only the child's own given answer appears, as shown keys.
    $view = $responses[12]->json('data.questions');
    expect(array_column($view, 'answered'))->toBe([true, true, true, true, true])
        ->and($view[3]['given'])->toBe(['option_key' => null, 'number' => null, 'arrangement' => [3, 1, 2]])
        ->and($view[1]['given'])->toBe(['option_key' => null, 'number' => 7, 'arrangement' => null]);
});
